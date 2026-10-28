<?php
/*
 * IMathAS: Assessment launch endpoint
 * (c) 2019 David Lippman
 *
 * Method: GET
 * Query string parameters:
 *  aid   Assessment ID
 *  cid   Course ID
 *  uid   Optional. Only allowed for teachers, to load student's assessment
 *
 * Returns: assessInfo object
 */


$no_session_handler = 'json_error';
$init_csrfp_scope = 'question';
require_once "../init.php";
$skipClaimCheck = true;
require_once "./common_start.php";
require_once "./AssessInfo.php";
require_once "./AssessRecord.php";
require_once './AssessUtils.php';
require_once './loadassessfunc.php';

//validate inputs
check_for_required('GET', array('aid', 'cid'));
$cid = Sanitize::onlyInt($_GET['cid']);
$aid = Sanitize::onlyInt($_GET['aid']);
if ($isActualTeacher && isset($_GET['uid'])) {
  $uid = Sanitize::onlyInt($_GET['uid']);
} else {
  $uid = $userid;
}

if (isset($_SESSION['ltiitemtype']) && $_SESSION['ltiitemtype'] == 0
  && $_SESSION['ltiitemid'] != $aid
) {
  echo '{"error": "need_relaunch"}';
  exit;
}

$now = time();

// option to reset assessment entirely
if ($isActualTeacher && $uid == $userid && isset($_GET['reset'])) {
  require_once __DIR__ . '/../includes/filehandler.php';
  deleteAssess2FilesOnUnenroll(array($uid), array($aid), array());
  $stm = $DBH->prepare("DELETE FROM imas_assessment_records WHERE userid=? AND assessmentid=?");
  $stm->execute(array($uid, $aid));
}

echo getloadassessdata($cid, $aid, $uid);
