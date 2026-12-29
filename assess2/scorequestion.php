<?php
/*
 * IMathAS: Question Scoring Endpoint
 * (c) 2019 David Lippman
 *
 * Method: POST
 * Query string parameters:
 *  aid   Assessment ID
 *  cid   Course ID
 *  uid   Optional. Only allowed for teachers, to load student's assessment
 *
 * POST parameters:
 *  toscoreqn           Question number to score, or array of question numbers
 *  lastloaded          Time the question was last displayed
 *
 * Returns: partial assessInfo object, mainly including the scored question
 *          object, but may also update some assessInfo fields
 */


$no_session_handler = 'json_error';
$init_csrfp_scope = 'question';
require_once "../init.php";
require_once "./common_start.php";
require_once "./AssessInfo.php";
require_once "./AssessRecord.php";
require_once './AssessUtils.php';
require_once './AssessClaim.php';

// validate inputs
check_for_required('GET', array('aid', 'cid'));
if (empty($_POST['endattempt'])) { // skip check for endattempt, as may be no questions changed
    check_for_required('POST', array('lastloaded'));
}
$cid = Sanitize::onlyInt($_GET['cid']);
$aid = Sanitize::onlyInt($_GET['aid']);
if ($isActualTeacher && isset($_GET['uid'])) {
  $uid = Sanitize::onlyInt($_GET['uid']);
} else {
  $uid = $userid;
}
// is teacher/tutor and not acting as student
$isTeacherPreview = ($canViewAll && $uid == $userid);

// if toscoreqn is not an array, make it into one
if (!isset($_POST['toscoreqn']) || $_POST['toscoreqn'] == -1 || $_POST['toscoreqn'] === '') {
  $qns = array();
  $lastloaded = array(Sanitize::onlyInt($_POST['lastloaded'] ?? 0));
  $timeactive = array();
  $verification = array();
} else {
  $qnstoscore = json_decode(Sanitize::onlyString($_POST['toscoreqn']), true);
  if (!is_array($qnstoscore)) {
    echo '{"error": "invalid_params"}';
    exit;
  }
  $qns = array_map('Sanitize::onlyInt',array_keys($qnstoscore));
  $lastloaded = array_map('Sanitize::onlyInt', explode(',', Sanitize::onlyString($_POST['lastloaded'] ?? '')));
  $timeactive = array_map('Sanitize::onlyInt', explode(',', Sanitize::onlyString($_POST['timeactive'] ?? '')));
  $verification = json_decode(Sanitize::onlyString($_POST['verification'] ?? ''), true);
}
$end_attempt = !empty($_POST['endattempt']);

$now = time();

// load settings
$assess_info = new AssessInfo($DBH, $aid, $cid, false);
$assess_info->loadException($uid, $isstudent, $studentinfo['latepasses'] , $latepasshrs, $courseenddate, $studentinfo['section']);
if ($isstudent) {
  $assess_info->applyTimelimitMultiplier($studentinfo['timelimitmult']);
}

$preview_all = ($canViewAll && !empty($_POST['preview_all']));

// reject if not available
if ($assess_info->getSetting('available') === 'practice' && !empty($_POST['practice'])) {
  $in_practice = true;
  $end_attempt = false;
} else if ($assess_info->getSetting('available') === 'yes' && !empty($_POST['practice'])) {
  echo '{"error": "not_practice"}';
  exit;
} else if ($assess_info->getSetting('available') === 'yes' || $canViewAll) {
  $in_practice = false;
  if ($canViewAll) {
    $assess_info->overrideAvailable('yes', $uid!=$userid || $preview_all);
  }
} else {
  echo '{"error": "not_avail"}';
  exit;
}

// load user's assessment record
$assess_record = new AssessRecord($DBH, $assess_info, $in_practice);
$assess_record->loadRecord($uid);
// make sure a record exists
if (!$assess_record->hasRecord() || !$assess_record->hasActiveAttempt()) {
  echo '{"error": "not_ready"}';
  exit;
}

// used to skip LTI update if score is unchanged
$origGbScore = $assess_record->getGbScore()['gbscore'];
$isFirstChange = ($assess_record->getLastChange() == 0);

// reject start if has current attempt, time limit expired, and is kick out
if (!$in_practice &&
  $assess_record->hasActiveAttempt() &&
  $assess_info->getSetting('timelimit') > 0 &&
  (($assess_info->getSetting('timelimit_type') == 'kick_out' &&
    $now > $assess_record->getTimeLimitExpires() + 10) ||
    ($assess_info->getSetting('timelimit_type') == 'allow_overtime' &&
    $now > $assess_record->getTimeLimitGrace() + 10))
) {
  echo '{"error": "timelimit_expired"}';
  exit;
}


// if there's no active assessment attempt, exit
if (!$assess_record->hasUnsubmittedAttempt()) {
  echo '{"error": "not_ready"}';
  exit;
}

// If in practice, now we overwrite settings
if ($in_practice) {
    $assess_info->overridePracticeSettings();
}

// if livepoll, look up status and verify
if (!$isteacher && $assess_info->getSetting('displaymethod') === 'livepoll') {
  $stm = $DBH->prepare("SELECT * FROM imas_livepoll_status WHERE assessmentid=:assessmentid");
  $stm->execute(array(':assessmentid'=>$aid));
  $livepollStatus = $stm->fetch(PDO::FETCH_ASSOC);
  if ($livepollStatus === false) {
    echo '{"error": "not_ready"}';
    exit;
  } else if ($livepollStatus['curquestion'] - 1 !== $qns[0]) {
    echo '{"error": "livepoll_wrongquestion"}';
    exit;
  } else if ($livepollStatus['curstate'] != 2) {
    echo '{"error": "livepoll_notopen"}';
    exit;
  }
  // override settings to prevent score/key display
  $assess_info->overrideSetting('showscores', 'at_end');
  $assess_info->overrideSetting('showans', 'never');
}

if ($preview_all) {
  $assess_record->setTeacherInGb(true); // enables answers showing
}
if ($isTeacherPreview) {
    $assess_record->setIsTeacherPreview(true); // disables saving student-only data
}
if ($canViewAll) {
    $assess_record->setIncludeErrors(true); //only show errors to teachers/tutors
}

// get settings for LTI if needed
$assess_info->loadLTIMsgPosts($userid, $canViewAll);

// grab any assessment info fields that may have updated:
// has_active_attempt, timelimit_expires,
// prev_attempts (if we just closed out a version?)
// and those not yet loaded:
// help_features, intro, resources, video_id, category_urls
$include_from_assess_info = array(
  'available', 'startdate', 'enddate', 'original_enddate', 'submitby',
  'extended_with', 'allowed_attempts', 'showscores', 'timelimit', 'enddate_in',
  'lti_showmsg', 'lti_msgcnt', 'lti_forumcnt', 'retakewait', 'drillsettings'
);
$assessInfoOut = $assess_info->extractSettings($include_from_assess_info);
//get attempt info
$assessInfoOut['has_active_attempt'] = $assess_record->hasActiveAttempt();
//get time limit expiration of current attempt, if appropriate
if ($assessInfoOut['has_active_attempt'] && $assessInfoOut['timelimit'] > 0) {
  $assessInfoOut['timelimit_expiresin'] = $assess_record->getTimeLimitExpires() - $now;
  $assessInfoOut['timelimit_gracein'] = max($assess_record->getTimeLimitGrace() - $now, 0);
}

$submission = false;

if (count($qns) > 0) {
  // get current question version ids
  list($qids, $toloadqids) = $assess_record->getQuestionIds($qns);

  // load question settings and code
  $assess_info->loadQuestionSettings($end_attempt ? 'all' : $toloadqids, true, false);

  // Verify confirmation values (to ensure it hasn't been submitted since)
  if (!$assess_record->checkVerification($verification)) {
    // grab question settings data with HTML
    $showscores = $assess_info->showScoresDuring();
    $assessInfoOut['questions'] = array();
    foreach ($qns as $qn) {
      $assessInfoOut['questions'][$qn] = $assess_record->getQuestionObject($qn, $showscores, true, true);
    }
    $assessInfoOut['error'] = "already_submitted";
    echo json_encode($assessInfoOut, JSON_INVALID_UTF8_IGNORE);
    exit;
  }

  // Record a submission
  $submission = $assess_record->addSubmission($now);

  // Handle file autosaves - get file storage string from autosave
  foreach ($_POST as $k => $v) {
    if ($v === 'file-autosave') {
      $qref = substr($k,2);
      if ($qref >= 1000) {
        $qn = floor($qref/1000) - 1;
        $pn = $qref % 1000;
      } else {
        $qn = $qref;
        $pn = 0;
      }
      $autosaves = $assess_record->getAutoSaves($qn);
      if (isset($autosaves['stuans'][$pn])) {
        $_POST[$k] = $autosaves['stuans'][$pn];
      }
    } else if (is_string($v) && (substr($v,0,5) === '@FILE' || strpos($v, '@FILE:') !== false)) {
      unset($_POST[$k]); // prevent faked file autosave loads
    }
  }

  // Score the questions
  $scoreErrors = array();
  foreach ($qns as $k=>$qn) {
    if (!isset($timeactive[$k])) {
      $timeactive[$k] = 0;
    }
    $parts_to_score = $assess_record->isSubmissionAllowed($qn, $qids[$qn], $qnstoscore[$qn]);
    // only score the non-blank ones
    foreach ($parts_to_score as $pn=>$v) {
      if ($v === true && !in_array($pn, $qnstoscore[$qn])) {
        $parts_to_score[$pn] = false;
      }
    }

    $errors = $assess_record->scoreQuestion($qn, $timeactive[$k], $submission, $parts_to_score);
    if (!empty($errors)) {
      $scoreErrors[$qn] = $errors;
    }
    if ($assess_info->getSetting('displaymethod') === 'drill') {
      $assess_record->processDrillProgress($qn);
    }
  }

  // If it's full test, we'll score time at the assessment attempt level
  if ($assess_info->getSetting('displaymethod') === 'full') {
    $minloaded = round(max($lastloaded)/1000); // front end sends milliseconds
    if ($minloaded > 0 && $minloaded < $now) {
      $assess_record->addTotalAttemptTime($now - $minloaded);
    }
  }

  // Update lastchange
  $assess_record->setLastChange($now);

  // Recalculate scores
  $assess_record->reTotalAssess($qns);

} else {
  $assess_info->loadQuestionSettings('all', $end_attempt, false);
}

// Drill mode: make sure the actively-drilling question's timer expiration
// gets checked even if nothing new was actually submitted for it (e.g. a
// client-side timer firing on a blank/unanswered try), and that its
// possibly-updated state ends up in the response. Safe to call even when
// the question was already handled above (finishDrillTimeout no-ops once
// the drill is no longer active).
$activeDrillQn = -1;
if ($assess_info->getSetting('displaymethod') === 'drill') {
  $activeDrillQn = $assess_record->getActiveDrillQuestion();
  if ($activeDrillQn > -1) {
    if (!in_array($activeDrillQn, $qns)) {
      // load all question versions' qids, since reTotalAssess scores them all
      list($activeDrillQid, $activeDrillQidsToload) = $assess_record->getQuestionId($activeDrillQn);
      $assess_info->loadQuestionSettings($activeDrillQidsToload, true, false);
    }
    $assess_record->finishDrillTimeout($activeDrillQn);
    $assess_record->reTotalAssess(array($activeDrillQn));
  }
}

// save autosaves, if set
$assessInfoOut['saved_autosaves'] = false;
if (!empty($_POST['autosave-tosaveqn'])) {
    $autosave_qns = json_decode($_POST['autosave-tosaveqn'], true);
    $autosave_lastloaded = json_decode($_POST['autosave-lastloaded'], true);
    $autosave_verification = json_decode($_POST['autosave-verification'], true);
    if ($_POST['autosave-timeactive'] == '') {
        $autosave_timeactive = [];
    } else {
        $autosave_timeactive = json_decode($_POST['autosave-timeactive'], true);
    }
    if (!empty($autosave_qns) && $autosave_lastloaded !== null && $autosave_timeactive !== null) {
        list($autosave_qids,$autosave_toloadqids) = $assess_record->getQuestionIds(array_keys($autosave_qns));

        // load question settings and code
        $assess_info->loadQuestionSettings($autosave_toloadqids, false, false);
        if ($assess_record->checkVerification($autosave_verification)) {
            // autosave the requested parts
            foreach ($autosave_qns as $qn=>$parts) {
                if (!isset($timeactive[$qn])) {
                    $timeactive[$qn] = 0;
                }
                if ($qn !== 'gen') {
                  $ok_to_save = $assess_record->isSubmissionAllowed($qn, $autosave_qids[$qn], $parts);
                } else {
                  $ok_to_save = false;
                }
                foreach ($parts as $part) {
                    if ($ok_to_save === true || !empty($ok_to_save[$part])) {
                     $assess_record->setAutoSave($now, $autosave_timeactive[$qn] ?? 0, $qn, $part);
                    }
                }
                if (isset($_POST['sw' . $qn])) {  //autosaving work
                    $assess_record->setAutoSave($now, $autosave_timeactive[$qn] ?? 0, $qn, 'work');
                }
            }
            $assessInfoOut['saved_autosaves'] = true;
        }
    }
}


if ($end_attempt) {
  $assess_record->scoreAutosaves($submission);
  // sets assessment attempt as submitted and updates status
  $assess_record->setStatus(false, true);
  // Recalculate scores based on submitted assessment.
  // Since we already retotaled for newly submitted questions, we can
  // just reuse existing question scores
  $assess_record->reTotalAssess(array());
} else if ($assessInfoOut['submitby'] == 'by_question') {
  // checks to see if all questions are attempted and updates status
  $assess_record->checkByQuestionStatus();
}

if ($end_attempt) {
  // grab all questions settings and scores, based on end-of-assessment settings
  $showscores = $assess_info->showScoresAtEnd();
  $reshowQs = $assess_info->reshowQuestionsAtEnd() && $showscores;
  if ($assess_record->getShowWorkAfter() && !$reshowQs) {
    $reshowQs = $assess_info->reshowQuestionsInGb();
  }
  $assessInfoOut['questions'] = $assess_record->getAllQuestionObjects($showscores, true, $reshowQs, 'last');
  $assessInfoOut['score'] = $assess_record->getAttemptScore();
  $totalScore = $assessInfoOut['score'];
  $assessInfoOut['has_active_attempt'] = false;

  //get prev attempt info
  $assessInfoOut['prev_attempts'] = $assess_record->getSubmittedAttempts();
  $assessInfoOut['scored_attempt'] = $assess_record->getScoredAttempt();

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

} else {
  if ($assess_info->getSetting('displaymethod') === 'livepoll') {
    // don't show scores until question is closed for livepoll
    $showscores = false;

    if (!$isteacher) {
      // call the livepoll server with the result
      // always only one question
      $qn = $qns[0];

      // Get last raw scores and stuans to send to livepoll server
      $lastResults = $assess_record->getLastRawResult($qn);
      //TODO: Need to figure out the format they should be in (for multipart)
      //TODO: Or, just don't support multipart
      $rawscores = json_encode($lastResults['raw'], JSON_INVALID_UTF8_IGNORE);
      $lastAnswer = json_encode($lastResults['stuans'], JSON_INVALID_UTF8_IGNORE);

      $toSign = $aid.$qn.$uid.$rawscores.$lastAnswer;
      $now = time();
      if (isset($CFG['GEN']['livepollpassword'])) {
        $livepollsig = base64_encode(hash('sha256',$toSign . $CFG['GEN']['livepollpassword'] . $now, true));
      }
      $qs = Sanitize::generateQueryStringFromMap(array(
        'aid' => $aid,
        'qn' => Sanitize::onlyInt($qn),
        'user' => $uid,
        'score' => $rawscores,
        'la' => $lastAnswer,
        'now' => $now,
        'sig' => $livepollsig
      ));
      $port = $CFG['GEN']['livepollserverport'] ?? '3000';
      $r = file_get_contents('https://'.$CFG['GEN']['livepollserver'].':'.$port.'/qscored?'.$qs);
      $assessInfoOut['lpres'] = $r;
      $assessInfoOut['lpq'] = 'https://'.$CFG['GEN']['livepollserver'].':'.$port.'/qscored?'.$qs;
    }
  } else {
    // grab question settings data with HTML
    $showscores = $assess_info->showScoresDuring();
  }
  $assessInfoOut['questions'] = array();
  foreach ($qns as $qn) {
    $assessInfoOut['questions'][$qn] = $assess_record->getQuestionObject($qn, $showscores, true, true);
  }
  if ($activeDrillQn > -1 && !in_array($activeDrillQn, $qns)) {
    $assessInfoOut['questions'][$activeDrillQn] = $assess_record->getQuestionObject($activeDrillQn, $showscores, true, true);
  }
  if (!empty($scoreErrors)) {
    $assessInfoOut['scoreerrors'] = $scoreErrors;
  }
}

// Record record
$assess_record->saveRecord();

if ($end_attempt && $isRealStudent && !$in_practice) {
  AssessClaim::release($aid);
}

if ($end_attempt || ($assessInfoOut['submitby'] == 'by_question' && !$in_practice &&
    ($isFirstChange || abs($assess_record->getGbScore()['gbscore'] - $origGbScore) > 1e-9))
) {
    $assess_record->updateLTIscore($end_attempt, true);
}

// get showwork_after, showwork_cutoff (min), showwork_cutoff_in (timestamp)
getShowWorkAfter($assessInfoOut, $assess_record, $assess_info);

//prep date display
prepDateDisp($assessInfoOut);

//output JSON object
echo json_encode($assessInfoOut);
