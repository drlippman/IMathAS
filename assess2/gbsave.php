<?php
/*
 * IMathAS: Gradebook - save score overrides from gbviewassess
 * (c) 2019 David Lippman
 *
 * Method: POST
 * Query string parameters:
 *  aid   Assessment ID
 *  cid   Course ID
 *  uid   Student's User ID
 *
 * POST variables:
 *  scores    JSON string with keys of form av-qn-qv-pn, or gen
 *  feedback  JSON string with keys of the form av-g, or av-qn-qv
 *  unexcuse  (optional) if set, remove the excused status for this assessment
 *  A scores value of "x" for gen excuses the assessment rather than overriding
 *
 * Returns: success or error message
 */


$no_session_handler = 'json_error';
$init_csrfp_scope = 'question';
require_once "../init.php";
require_once "./common_start.php";
require_once "./AssessInfo.php";
require_once "./AssessRecord.php";
require_once './AssessUtils.php';
require_once '../includes/TeacherAuditLog.php';

if (!$isActualTeacher && !$istutor) {
  echo '{"error": "no_access"}';
  exit;
}
//validate inputs
check_for_required('GET', array('aid', 'cid', 'uid'));
check_for_required('POST', array('scores', 'feedback'));
$cid = Sanitize::onlyInt($_GET['cid']);
$aid = Sanitize::onlyInt($_GET['aid']);
$uid = Sanitize::onlyInt($_GET['uid']);
$scores = json_decode(Sanitize::onlyString($_POST['scores']), true);
$feedbacks = json_decode(Sanitize::onlyString($_POST['feedback']), true);
if (!is_array($scores) || !is_array($feedbacks)) {
  echo '{"error": "invalid_params"}';
  exit;
}

//load settings without questions
$assess_info = new AssessInfo($DBH, $aid, $cid, false);
if ($istutor) {
  $tutoredit = $assess_info->getSetting('tutoredit');
  if (($tutoredit&1) != 1) { // no Access for editing scores
    echo '{"error": "no_access"}';
    exit;
  }
  require_once '../includes/checkdata.php';
  if (!tutor_can_access_user($uid, $cid)) {
    echo '{"error": "no_access"}';
    exit;
  }
}

// get user info
$query = 'SELECT iu.FirstName, iu.LastName, istu.latepass, istu.timelimitmult, istu.section ';
$query .= 'FROM imas_users AS iu JOIN imas_students AS istu ON istu.userid=iu.id ';
$query .= 'WHERE iu.id=? AND istu.courseid=?';
$stm = $DBH->prepare($query);
$stm->execute(array($uid, $cid));
$studata = $stm->fetch(PDO::FETCH_ASSOC);
if ($studata === false) {
  echo '{"error": "invalid_uid"}';
  exit;
}
$assess_info->loadException($uid, true, $studata['latepass'], $latepasshrs, $courseenddate, $studata['section']);
$assess_info->applyTimelimitMultiplier($studata['timelimitmult']);

// load question settings
$assess_info->loadQuestionSettings('all', false, false);

//load user's assessment record - start with scored data
$assess_record = new AssessRecord($DBH, $assess_info, false);
$assess_record->loadRecord($uid);
$assess_record->setInGb(true);
if (!$assess_record->hasRecord()) {
  echo '{"error": "invalid_record"}';
  exit;
}

// an assessment override of "x" means excuse the assessment, not an override
$excuseChange = null;
if (isset($scores['gen']) && is_string($scores['gen']) && strtolower(trim($scores['gen'])) === 'x') {
  unset($scores['gen']);
  $stm = $DBH->prepare("INSERT IGNORE INTO imas_excused (userid, courseid, type, typeid, dateset) VALUES (?,?,?,?,?)");
  $stm->execute(array($uid, $cid, 'A', $aid, time()));
  $excuseChange = 1;
} else if (!empty($_POST['unexcuse'])) {
  $stm = $DBH->prepare("DELETE FROM imas_excused WHERE userid=? AND type='A' AND typeid=?");
  $stm->execute(array($uid, $aid));
  $excuseChange = 0;
}

$changes = $assess_record->setGbScoreOverrides($scores);
if ($excuseChange !== null) {
  $changes['excused'] = $excuseChange;
}
$assess_record->setGbFeedbacks($feedbacks);
if (isset($_POST['releasescore'])) {
  if ($assess_record->setManuallyReleased($_POST['releasescore']==1)) {
    $changes['manually_released'] = ($_POST['releasescore']==1)?1:0;
  }
}
$assess_record->saveRecord();

$out = $assess_record->getGbScore();
$out['assess_info'] = $assess_record->getGbAssessScoresAndQVersions();
$out['newscores'] = $assess_record->getScoresAfterOverrides($scores);
if ($excuseChange !== null) {
  $out['assess_excused'] = $excuseChange;
}

if (!empty($changes)) {
  TeacherAuditLog::addTracking(
    $cid,
    "Change Grades",
    $aid,
    array(
      'stu'=>$uid,
      'overrides'=>$changes
    )
  );
}

// update LTI grade. Treat isstu if manually released
$assess_record->updateLTIscore(true, !empty($changes['manually_released']));

echo json_encode($out, JSON_INVALID_UTF8_IGNORE);
