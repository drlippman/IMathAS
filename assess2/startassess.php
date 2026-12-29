<?php
/*
 * IMathAS: Assessment start endpoint
 * (c) 2019 David Lippman
 *
 * Method: POST
 * Query string parameters:
 *  aid   Assessment ID
 *  cid   Course ID
 *  uid   Optional. Only allowed for teachers, to load student's assessment
 *
 * POST parameters:
 *  password            Password for the assessment, if needed
 *  new_group_members   Comma separated list of userids to add to the group, if allowed
 *  practice            Set true if starting practice
 *
 * Returns: partial assessInfo object, adding question data if launch successful
 *          may also return {error: message} if start fails
 */

$no_session_handler = 'json_error';
$init_csrfp_scope = 'question';
require_once "../init.php";
$skipClaimCheck = true;
require_once "./common_start.php";
require_once "./AssessInfo.php";
require_once "./AssessRecord.php";
require_once './AssessUtils.php';
require_once './AssessClaim.php';

// validate inputs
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

$now = time();

$preview_all = ($canViewAll && !empty($_POST['preview_all']));

// load settings including question info
$assess_info = new AssessInfo($DBH, $aid, $cid, 'all', $preview_all || !empty($_POST['in_print']));
$assess_info->loadException($uid, $isstudent, $studentinfo['latepasses'] , $latepasshrs, $courseenddate, $studentinfo['section']);
if ($isstudent) {
  $assess_info->applyTimelimitMultiplier($studentinfo['timelimitmult']);
}

//check to see if prereq has been met
if ($isstudent) {
  $assess_info->checkPrereq($uid);
}

// reject if not available
if ($assess_info->getSetting('noprint') === 1 && !empty($_POST['in_print']) && !$canViewAll) {
  echo '{"error": "not_ready"}';
  exit;
} else if ($assess_info->getSetting('available') === 'practice' && !empty($_POST['practice'])) {
  $in_practice = true;
} else if ($assess_info->getSetting('available') === 'yes' && !empty($_POST['practice'])) {
  echo '{"error": "not_practice"}';
  exit;
} else if ($assess_info->getSetting('available') === 'yes' || $canViewAll) {
  $in_practice = false;
  if ($canViewAll) {
    $assess_info->overrideAvailable('yes', $uid!=$userid || $preview_all || !empty($_POST['in_print']));
  }
} else {
  echo '{"error": "not_avail"}';
  exit;
}

// reject if no lti_sourcedid and we expect it
if (!$in_practice && !empty($_POST['has_ltisourcedid']) &&
  (empty($_SESSION['lti_lis_result_sourcedid'.$aid]) ||
   empty($_SESSION['lti_outcomeurl'])
  )
) {
  echo '{"error": "need_relaunch"}';
  exit;
}

// check password, if needed
$doCheckPassword = true;
if ($in_practice || $canViewAll) {
    $doCheckPassword = false;
} else if ($assess_info->getSetting('noprint') === 0 && // if print version is allowed
    !empty($_POST['in_print']) && // is print version
    isset($_SESSION['assess2-'.$aid]) && // have session store of PW
    $_SESSION['assess2-'.$aid][0] == $in_practice && // practice setting matches stored PW
    $assess_info->checkPassword($_SESSION['assess2-'.$aid][1]) // stored PW matches
) {
    $doCheckPassword = false;
}
if ($doCheckPassword && !$assess_info->checkPassword(Sanitize::onlyString($_POST['password'] ?? ''))) {
  echo '{"error": "invalid_password"}';
  exit;
}

// only one session at a time may work on a timed or passworded assessment.
// Claim before loadRecord opens its transaction, so the claim commits on its
// own; inside the transaction, its row lock would block other requests'
// claim checks (heartbeats) until the end of this script.
$use_claim = (!$in_practice && $isRealStudent && AssessClaim::applies($assess_info));
$claimResult = $use_claim ? AssessClaim::claim($uid, $aid, true) : 'ok';

// load user's assessment record
$assess_record = new AssessRecord($DBH, $assess_info, $in_practice);
if ($claimResult === 'in_use') {
  // read without locking, just for the attempt number, so the log commits
  $assess_record->loadRecord($uid, false);
  AssessClaim::log($uid, $cid, $aid, 'assessblocked', $assess_record->getCurrentAttemptNum());
  echo '{"error": "attempt_in_use"}';
  exit;
}
$assess_record->loadRecord($uid);
if ($canViewAll) {
    $assess_record->setIncludeErrors(true); //only show errors to teachers/tutors
}
if ($claimResult === 'takeover') {
  AssessClaim::log($uid, $cid, $aid, 'assesstakeover', $assess_record->getCurrentAttemptNum());
}

if (!$in_practice && $assess_info->getSetting('timelimit') > 0 && 
    $assess_info->getSetting('timeext') > 0
) {
    // apply time limit extension
    if ($assess_record->hasActiveAttempt()) {
        // has unsubmitted attempt
        $assess_record->applyTimeLimitExtension($assess_info->getSetting('timeext'));
    } else if (($assess_record->getStatus()&64)==64) {
        // has submitted quiz-style attempt
        // un-submit it
        $assess_record->setStatus(true, true);
        // apply time limit extension
        $assess_record->applyTimeLimitExtension($assess_info->getSetting('timeext'));
    }
}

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

// reject start if retakewait and not waited
if (!$in_practice &&
  !$assess_record->hasActiveAttempt() &&
  $assess_record->getNextRetaketime() > $now
) {
  echo '{"error": "no_retake_wait"}';
  exit;
}

// add any new group members, if allowed
if (!$canViewAll && ($assess_info->getSetting('isgroup') == 2 || $assess_info->getSetting('isgroup') == 4)) {
  $groupsetid = $assess_info->getSetting('groupsetid');
  // get current group and members
  list($stugroupid, $current_members) = AssessUtils::getGroupMembers($uid, $groupsetid);
  if ($_POST['new_group_members'] != '' || !$assess_record->hasRecord() || $stugroupid == 0) {
    $current_members = array_keys($current_members); // we just want the user IDs
    if (trim($_POST['new_group_members']) == '') {
        $potential_group_members = array();
    } else {
        $potential_group_members = array_diff(
            array_map('intval', explode(',', $_POST['new_group_members'])),
            array((int)$uid)
        );
    }
    $reqsection = ($assess_info->getSetting('isgroup') == 4) ? $studentinfo['section'] : null;
    $available_new_members = AssessUtils::checkPotentialGroupMembers($potential_group_members, $groupsetid, $cid, $reqsection);
    $groupmax = intval($assess_info->getSetting('groupmax'));
    if ($groupmax > 0) {
        $max_add = max(0, $groupmax - max(1, count($current_members)));
        $available_new_members = array_slice($available_new_members, 0, $max_add);
    }

    if ($stugroupid == 0) {
        // need to create a new stugroup for user and group
        $stm = $DBH->prepare("INSERT INTO imas_stugroups (name,groupsetid) VALUES ('Unnamed group',?)");
            $stm->execute(array($groupsetid));
        $stugroupid = $DBH->lastInsertId();

        $available_new_members[] = $uid;
    }

    // see if we are starting a new group or adding to existing one.
    // need to check that the user wasn't added to another group since initial launch
    // in which case we won't add the group members
    if ((count($current_members) == 0 || $stugroupid == $_POST['cur_group']) &&
        count($available_new_members) > 0
    ) {
        // Add new members to the group
        $qarr = array();
        $vals = array();
        foreach ($available_new_members as $gm_uid) {
        $vals[] = '(?,?)';
        array_push($qarr, $gm_uid, $stugroupid);
        }
        $query = 'INSERT INTO imas_stugroupmembers (userid,stugroupid) VALUES ';
        $query .= implode(',', $vals);
        $stm = $DBH->prepare($query);

        $stm->execute($qarr);
    }
    $current_members = array_merge($current_members, $available_new_members);

    // if we already have an assess record, need to copy it to new group members
    if ($assess_record->hasRecord() && count($available_new_members) > 0) {
        $sourcedids = AssessUtils::formLTIsourcedId($available_new_members, $aid, true);
        // get current record
        $fieldstocopy = 'assessmentid,agroupid,timeontask,starttime,lastchange,score,status,status2,scoreddata,practicedata,ver';
        $query = "SELECT $fieldstocopy FROM ";
        $query .= "imas_assessment_records WHERE userid=:userid AND assessmentid=:assessmentid";
        $stm = $DBH->prepare($query);
        $stm->execute(array(':userid'=>$userid, ':assessmentid'=>$aid));
        $rowgrpdata = $stm->fetch(PDO::FETCH_NUM);
        // now copy it to others
        $ph = Sanitize::generateQueryPlaceholders($rowgrpdata);
        $query = "REPLACE INTO imas_assessment_records (userid,lti_sourcedid,$fieldstocopy) ";
        $query .= "VALUES (?,?,$ph)";
        $stm = $DBH->prepare($query);
        foreach ($available_new_members as $gm_uid) {
            if (is_array($sourcedids) && isset($sourcedids[$gm_uid])) {
                $thissourcedid = $sourcedids[$gm_uid];
            } else {
                $thissourcedid = '';
            }
            $stm->execute(array_merge(array($gm_uid, $thissourcedid), $rowgrpdata));
        }
    }
  }
}

$set_lti_sourcedid = false;
// if there is no active assessment record, time to create one
if (!$assess_record->hasRecord()) {
  // if it's a user-created group, we've already gotten group members above
  // Handle pre-created group case
  if (!$canViewAll && $assess_info->getSetting('isgroup') == 3) {
    $groupsetid = $assess_info->getSetting('groupsetid');
    list($stugroupid, $current_members) = AssessUtils::getGroupMembers($uid, $groupsetid);
    $current_members = array_keys($current_members); // we just want the user IDs
    if ($stugroupid == 0) {
      // no group yet - can't do anything
      echo '{"error": "need_group"}';
      exit;
    }
  }

  // time to create a new record!
  if ($assess_info->getSetting('isgroup') > 0 && !$canViewAll && !empty($current_members)) {
    // creating for group
    $lti_sourcedid = AssessUtils::formLTIsourcedId($current_members, $aid, true);
    $assess_record->createRecord($current_members, $stugroupid, true, $lti_sourcedid);
  } else {
    // creating for self
    $lti_sourcedid = AssessUtils::formLTIsourcedId($uid, $aid);
    $assess_record->createRecord(false, 0, true, $lti_sourcedid);
  }
  $set_lti_sourcedid = true;
}

// if there's no active assessment attempt, generate one
if (!$assess_record->hasUnsubmittedAttempt()) {
  if ($in_practice) {
    // for practice, if we don't have unsubmitted attempt, then
    // we need to create a whole new data
    $assess_record->buildAssessData(true);
  } else if (!($canViewAll && !empty($_POST['in_print']))) { // only mark as started if student
    if ($assess_record->hasUnstartedAttempt()) {
      // has an assessment attempt they haven't started yet
      $assess_record->setStatus(true, true);
    } else if ($assess_record->canMakeNewAttempt()) {
      // if we can make a new one, do it
      $assess_record->buildNewAssessVersion(true);
    } else {
      // if we can't make one, report error
      echo '{"error": "out_of_attempts"}';
      exit;
    }
  }
}

// log access, with the attempt number so multiple IPs can be checked per attempt
if ($isRealStudent) {
  ContentTrack::add($uid, $cid, $in_practice ? 'assessreview' : 'assess', $aid,
    AssessClaim::trackInfo($in_practice ? 0 : $assess_record->getCurrentAttemptNum()));
}

// update lti_sourcedid if needed
if (!$set_lti_sourcedid) {
    $altltisourcedid = AssessUtils::formLTIsourcedId($uid, $aid);
    if ($altltisourcedid != '') {
        $assess_record->updateLTIsourcedId($altltisourcedid);
    }
}

$assessInfoOut = array();

// tell the client to send heartbeats
if ($use_claim) {
  $assessInfoOut['claim_heartbeat'] = AssessClaim::HEARTBEAT_INTERVAL;
  $assessInfoOut['claim_overlay'] = AssessClaim::OVERLAY_AFTER;
}

//get prev attempt info before switching to practice mode
$assessInfoOut['prev_attempts'] = $assess_record->getSubmittedAttempts();
$assessInfoOut['scored_attempt'] = $assess_record->getScoredAttempt();

// If in practice, now we overwrite settings
if ($in_practice) {
  $assess_info->overridePracticeSettings();
  $assessInfoOut['isgroup'] = $assess_info->getSetting('isgroup');
}

// See if we need to do anything to the intro, since we're sending it
$assess_info->processIntro();

// get settings for LTI if needed
$assess_info->loadLTIMsgPosts($userid, $canViewAll);

// grab any assessment info fields that may have updated:
// has_active_attempt, timelimit_expires,
// prev_attempts (if we just closed out a version?)
// and those not yet loaded:
// help_features, intro, resources, video_id, category_urls
$include_from_assess_info = array(
  'available', 'startdate', 'enddate', 'original_enddate', 'submitby',
  'extended_with', 'timelimit', 'timelimit_type', 'allowed_attempts',
  'showscores', 'intro', 'interquestion_text', 'resources', 'category_urls',
  'help_features', 'points_possible', 'showcat', 'enddate_in', 'displaymethod',
  'lti_showmsg', 'lti_msgcnt', 'lti_forumcnt', 'retakewait', 'drillsettings'
);
if ($in_practice) {
  array_push($include_from_assess_info, 'showscores', 'allowed_attempts');
}

$assessInfoOut = array_merge($assessInfoOut, $assess_info->extractSettings($include_from_assess_info));

// handle preview all
if ($preview_all) {
  $assessInfoOut['displaymethod'] = 'full'; // show all q
  $assess_info->overrideSetting('displaymethod','full');
  $assess_record->setTeacherInGb(true); // enables answers showing
  $assessInfoOut['preview_all'] = true;
  foreach ($assessInfoOut['interquestion_text'] as $k=>$v) {
    unset($assessInfoOut['interquestion_text'][$k]['ispage']); // hide pages on preview all
  }
} else {
  $assessInfoOut['preview_all'] = false;
}

// filter interquestion text html
foreach ($assessInfoOut['interquestion_text'] as $k=>$v) {
  $assessInfoOut['interquestion_text'][$k]['text'] = filter($v['text']);
}
$assessInfoOut['intro'] = filter($assessInfoOut['intro']);

$assessInfoOut['show_results'] = !$assess_info->getSetting('istutorial');


//get attempt info
$assessInfoOut['has_active_attempt'] = ($assess_record->hasActiveAttempt() ||
    ($canViewAll && !empty($_POST['in_print']))  // for GB print view, fake an active attempt
  );
//get time limit expiration of current attempt, if appropriate
if ($assessInfoOut['has_active_attempt'] && $assessInfoOut['timelimit'] > 0) {
  // These values are adjusted for timelimit multiplier, but are not limited
  // by the due date
  $assessInfoOut['timelimit_expires'] = $assess_record->getTimeLimitExpires();
  $assessInfoOut['timelimit_expiresin'] = $assessInfoOut['timelimit_expires'] - $now;
  $assessInfoOut['timelimit_grace'] = $assess_record->getTimeLimitGrace();
  $assessInfoOut['timelimit_gracein'] = max($assessInfoOut['timelimit_grace'] - $now, 0);
}

// grab video cues if needed
if ($assessInfoOut['displaymethod'] === 'video_cued') {
  $viddata = $assess_info->getVideoCues();
  if (isset($viddata['vidid'])) {
    $assessInfoOut['videoid'] = $viddata['vidid'];
    $assessInfoOut['videoar'] = $viddata['vidar'];
    $assessInfoOut['videocues'] = $viddata['cues'];
  }
}

// grab livepoll status if needed.  If doesn't exist, create record
if ($assessInfoOut['displaymethod'] === 'livepoll') {
  $stm = $DBH->prepare("SELECT curquestion,curstate,seed,startt FROM imas_livepoll_status WHERE assessmentid=:assessmentid");
  $stm->execute(array(':assessmentid'=>$aid));
  $row = $stm->fetch(PDO::FETCH_ASSOC);
  if ($row === false) {
    $assessInfoOut['livepoll_status'] = array("curquestion"=>0, "curstate"=>0, "seed"=>0, "startt"=>0);
    $stm = $DBH->prepare("INSERT INTO imas_livepoll_status (assessmentid,curquestion,curstate) VALUES (:assessmentid, :curquestion, :curstate) ON DUPLICATE KEY UPDATE curquestion=curquestion");
    $stm->execute(array(':assessmentid'=>$aid, ':curquestion'=>0, ':curstate'=>0));
  } else {
    $assessInfoOut['livepoll_status'] = array_map('intval', $row);

  }
  $livepollroom = $aid.'-'.($isteacher ? 'teachers':'students');
  $assessInfoOut['livepoll_data'] = array(
    'room' => $livepollroom,
    'now' => $now
  );
  if (isset($CFG['GEN']['livepollpassword'])) {
    $livepollsig = base64_encode(hash('sha256',$livepollroom . $CFG['GEN']['livepollpassword'] . $now,true));
    $assessInfoOut['livepoll_data']['sig'] = $livepollsig;
  }
}

// grab question settings data
$showscores = $assess_info->showScoresDuring();
$generate_html = ($assessInfoOut['displaymethod'] == 'full' || !empty($_POST['in_print']));
if (!$generate_html && $assessInfoOut['displaymethod'] == 'skip') {
  $generate_html = [0];
}
$assessInfoOut['questions'] = $assess_record->getAllQuestionObjects($showscores, $generate_html, $generate_html);

// get gen feedback if showing scores
if ($showscores) {
  $assessInfoOut['feedback'] = $assess_record->getGenFeedback();
}

// get single work
if ($assess_info->getSetting('singleshowwork') & 8) {
  [$assessInfoOut['swgen'], $assessInfoOut['swgentime']] = $assess_record->getGenShowwork();
}

// if practice, add that
$assessInfoOut['in_practice'] = $in_practice;

// save record if needed
$assess_record->saveRecordIfNeeded();

// store assessment start in session data, so we know if they've gotten past
// password at some point
$_SESSION['assess2-'.$aid] = [$in_practice, $assess_info->getSetting('password')];

if ($in_practice) {
    $assessInfoOut['showwork_after'] = 0;
    $assessInfoOut['showwork_cutoff'] = 0;
}

//prep date display
prepDateDisp($assessInfoOut);

// 
$assessInfoOut['drawalt'] = (($_SESSION['userprefs']['drawentry'] ?? 1)==0);

//output JSON object
echo json_encode($assessInfoOut, JSON_INVALID_UTF8_IGNORE);
