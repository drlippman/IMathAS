<?php
/*
 * IMathAS: Assessment after-the-fact submission endpoint
 * (c) 2019 David Lippman
 *
 * Calling this allows submitting a past-due or past-timelimit
 * assessment attempt.
 *
 * Method: POST
 * Query string parameters:
 *  aid   Assessment ID
 *  cid   Course ID
 *  uid   Optional. Only allowed for teachers, to load student's assessment
 *
 * Returns: partial assessInfo object, mainly has_active_attempt
 */


$no_session_handler = 'json_error';
$init_csrfp_scope = 'question';
require_once "../init.php";
require_once "./common_start.php";
require_once "./AssessInfo.php";
require_once "./AssessRecord.php";
require_once './AssessUtils.php';
require_once './AssessClaim.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
  echo '{"error": "invalid_method"}';
  exit;
}
check_for_required('GET', array('aid', 'cid'));
$cid = Sanitize::onlyInt($_GET['cid']);
$aid = Sanitize::onlyInt($_GET['aid']);
if ($isActualTeacher && isset($_GET['uid'])) {
  $uid = Sanitize::onlyInt($_GET['uid']);
} else {
  $uid = $userid;
}
// is teacher/tutor and not acting as student
$isTeacherPreview = ($canViewAll && $uid == $userid);

$now = time();

// load settings
$assess_info = new AssessInfo($DBH, $aid, $cid, false);
$assess_info->loadException($uid, $isstudent, $studentinfo['latepasses'] , $latepasshrs, $courseenddate, $studentinfo['section']);
if ($isstudent) {
  $assess_info->applyTimelimitMultiplier($studentinfo['timelimitmult']);
}

// load user's assessment record - always operating on scored attempt here
$assess_record = new AssessRecord($DBH, $assess_info, false);
$assess_record->loadRecord($uid);

if ($isTeacherPreview) {
    $assess_record->setIsTeacherPreview(true); // disables saving student-only data
}
if ($canViewAll) {
    $assess_record->setIncludeErrors(true); //only show errors to teachers/tutors
}

// grab all questions settings
$assess_info->loadQuestionSettings('all', true);

// if have active scored record end it
if ($assess_record->hasActiveAttempt()) {
  $assess_record->scoreAutosaves();
  $assess_record->setStatus(false, true);
  // Recalculate scores based on submitted assessment.
  // Since we already retotaled for newly submitted questions, we can
  // just reuse existing question scores
  $assess_record->reTotalAssess(array());
  $assess_record->saveRecord();
  if ($isRealStudent) {
    AssessClaim::release($aid);
  }
} else {
  echo '{"error": "no_active_attempt"}';
  exit;
}

// update LTI grade
$assess_record->updateLTIscore(true, true);

// grab any assessment info fields that may have updated:
$include_from_assess_info = array(
  'available', 'startdate', 'enddate', 'original_enddate', 'submitby',
  'extended_with', 'allowed_attempts', 'showscores', 'timelimit', 'points_possible',
  'retakewait'
);
$assessInfoOut = $assess_info->extractSettings($include_from_assess_info);

// grab all questions scores, based on end-of-assessment settings
$showscores = $assess_info->showScoresAtEnd();
$reshowQs = $assess_info->reshowQuestionsAtEnd();
$assessInfoOut['questions'] = $assess_record->getAllQuestionObjects($showscores, true, $reshowQs, 'last', $showscores ? 'scored' : 'last');
$assessInfoOut['score'] = $assess_record->getAttemptScore();
$totalScore = $assessInfoOut['score'];
$assessInfoOut['has_active_attempt'] = false;
$assessInfoOut['has_unsubmitted_scored'] = false;

//get prev attempt info
if ($assessInfoOut['submitby'] == 'by_assessment') {
  $showPrevAttemptScores = ($assessInfoOut['showscores'] != 'none');
  $assessInfoOut['prev_attempts'] = $assess_record->getSubmittedAttempts($showPrevAttemptScores);
  if ($showPrevAttemptScores) {
    $assessInfoOut['scored_attempt'] = $assess_record->getScoredAttempt();
  }
}

if ($assessInfoOut['submitby'] == 'by_question') {
  $assessInfoOut['can_retake'] = false;
} else {
  $assessInfoOut['can_retake'] = (count($assessInfoOut['prev_attempts']) < $assessInfoOut['allowed_attempts']);
  if ($assessInfoOut['retakewait'] > 0) {
      $retaketime = $assess_record->getNextRetaketime();
      if ($retaketime > 0) {
        $assessInfoOut['can_retake'] = false;
        $assessInfoOut['retake_time'] = $retaketime;
        $assessInfoOut['available'] = 'retakewait';
      }
    }
}

// get endmsg
$assessInfoOut['endmsg'] = AssessUtils::getEndMsg(
    $assess_info->getSetting('endmsg'),
    $totalScore,
    $assess_info->getSetting('points_possible')
);

if (isset($_SESSION['isdiag']) && $assessInfoOut['submitby'] == 'by_assessment' && !$canViewAll) {
  AssessUtils::sendDiagResultsEmail(
    Sanitize::onlyInt($_SESSION['isdiag']), $uid, $aid, $totalScore,
    $assess_info->getSetting('points_possible'), $assessInfoOut['endmsg']
  );
}

$assessInfoOut['newexcused'] = $assess_record->get_new_excused();

if (isset($_POST['redirect'])) {
    header('Location: ' . $basesiteurl . '/assess2/index.php?cid='.$cid.'&aid=' . Sanitize::onlyInt($_POST['redirect']));
    exit;
}
// get showwork_after, showwork_cutoff (min), showwork_cutoff_in (timestamp)
getShowWorkAfter($assessInfoOut, $assess_record, $assess_info);

//prep date display
prepDateDisp($assessInfoOut);

//output JSON object
echo json_encode($assessInfoOut, JSON_INVALID_UTF8_IGNORE);
