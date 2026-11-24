<?php
/*
 * IMathAS: Gradebook - Get initial assessment data for a student
 * (c) 2019 David Lippman
 *
 * Method: GET
 * Query string parameters:
 *  aid   Assessment ID
 *  cid   Course ID
 *  uid   Student's User ID
 *
 * Returns: assessInfo object
 */


$no_session_handler = 'json_error';
$init_csrfp_scope = 'question';
require_once "../init.php";
require_once "./common_start.php";
require_once "./AssessInfo.php";
require_once "./AssessRecord.php";
require_once './AssessUtils.php';

//validate inputs
check_for_required('GET', array('aid', 'cid'));
$cid = Sanitize::onlyInt($_GET['cid']);
$aid = Sanitize::onlyInt($_GET['aid']);
if ($isRealStudent || empty($_GET['uid'])) {
  $uid = $userid;
} else {
  $uid = Sanitize::onlyInt($_GET['uid']);
  $teacherreview = $uid; // used by setseed('userid')
}
$viewfull = true;
if ($isteacher || $istutor) {
  $stm = $DBH->prepare("SELECT defgbmode,usersort FROM imas_gbscheme WHERE courseid=:courseid");
  $stm->execute(array(':courseid'=>$cid));
  list($defgbmode,$usersort) = $stm->fetch(PDO::FETCH_NUM);
  require_once __DIR__ . '/../includes/gbmode.php';
  $gbmode = loadGbMode($cid, false, false, $defgbmode);
  if (gbmodeGet($gbmode, 'links') == 1) {
    $viewfull = false;
  }
}

$now = time();

//load settings without questions
$assess_info = new AssessInfo($DBH, $aid, $cid, false);
if ($istutor) {
  $tutoredit = $assess_info->getSetting('tutoredit');
  if ($tutoredit == 2) { // no Access
    echo '{"error": "no_access"}';
    exit;
  }
  require_once '../includes/checkdata.php';
  if (!tutor_can_access_user($uid, $cid)) {
    echo '{"error": "no_access"}';
    exit;
  }
}
$viewInGb = $assess_info->getSetting('viewingb');
if ($isstudent && $viewInGb == 'never') {
  echo '{"error": "no_access"}';
  exit;
}

// load question settings and code
$assess_info->loadQuestionSettings('all', true);

// get user info
if (!$isRealStudent) {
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
  $studata['fullname'] = $studata['LastName'].', '.$studata['FirstName'];
} else {
  $studata['latepass'] = $studentinfo['latepasses'];
  $studata['timelimitmult'] = $studentinfo['timelimitmult'];
  $studata['fullname'] = $userfullname;
  $studata['section'] = $studentinfo['section'];
}

$assess_info->loadException($uid, true, $studata['latepass'], $latepasshrs, $courseenddate, $studata['section']);
$assess_info->applyTimelimitMultiplier($studata['timelimitmult']);
$assess_info->getLatePassStatus();

//load user's assessment record - start with scored data
$assess_record = new AssessRecord($DBH, $assess_info, false);
$assess_record->loadRecord($uid);
$assess_record->setInGb(true);
if (!$assess_record->hasRecord()) {
  // if there's no record yet, and we're a teacher, create a record
  if ($isActualTeacher || ($istutor && ($tutoredit&1) == 1)) {
    $isGroup = $assess_info->getSetting('isgroup');

    // Check for LTI 1.3 lineitem
    $lineitemdata = '';
    $ltiorg = '';
    $query = 'SELECT istu.lticourseid,ilc.org,ili.lineitem,ilu.ltiuserid FROM imas_students AS istu
        JOIN imas_lti_courses AS ilc ON ilc.id=istu.lticourseid
        JOIN imas_lti_lineitems AS ili ON istu.lticourseid=ili.lticourseid
        JOIN imas_ltiusers AS ilu ON istu.userid=ilu.userid AND ilu.org=ilc.org
        WHERE istu.userid=? AND istu.courseid=? AND ili.itemtype=0 AND ili.typeid=?';
    $stm = $DBH->prepare($query);
    $stm->execute(array($uid, $cid, $aid));
    $row = $stm->fetch(PDO::FETCH_ASSOC);
    if ($row !== false && substr($row['org'],0,6)=='LTI13-') {
        $lineitemdata = 'LTI1.3:|:' . $row['ltiuserid'] . ':|:' . $row['lineitem'] . ':|:' . substr($row['org'],6);
        $ltiorg = $row['org'];
    }

    if ($isGroup > 0) {
      $groupsetid = $assess_info->getSetting('groupsetid');
      list($stugroupid, $current_members) = AssessUtils::getGroupMembers($uid, $groupsetid);
      if ($stugroupid == 0) {
        if ($isGroup == 3) {
            if ($stugroupid == 0 || count($current_members) == 0) {
                // no group yet - can't do anything
                echo '{"error": "need_group"}';
                exit;
            }
            $current_members = array_keys($current_members); // we just want the user IDs
        } else {
          $current_members = false; // just create for user if no group yet
        }
      } else {
        $current_members = array_keys($current_members); // we just want the user IDs
      }

      if ($current_members === false) {
        // no group; create for self
        $assess_record->createRecord(false, 0, false, $lineitemdata);
      } else {
        $sourcedidarr = [];
        if ($lineitemdata != '') {
            $lineitemparts = explode(':|:', $lineitemdata);
            $ph = Sanitize::generateQueryPlaceholders($current_members);
            $query = "SELECT userid,ltiuserid FROM imas_ltiusers WHERE org=? AND userid IN ($ph)";
            $stm = $DBH->prepare($query);
            $stm->execute(array_merge([$ltiorg], $current_members));
            while ($row = $stm->fetch(PDO::FETCH_ASSOC)) {
                $lineitemparts[1] = $row['ltiuserid'];
                $sourcedidarr[$row['userid']] = implode(':|:', $lineitemparts);
            }
        }
        // creating for group
        $assess_record->createRecord($current_members, $stugroupid, false, $sourcedidarr);
      }
    } else { // not group
      // creating for self
      $assess_record->createRecord(false, 0, false, $lineitemdata);
    }
  } else {
    echo '{"error": "invalid_record"}';
    exit;
  }
} else {
    // retotal assess to make sure nothing's changed
    $orig_gb_score = $assess_record->getGbScore()['gbscore'];
    $assess_record->reTotalAssess();
    $new_gb_score = $assess_record->getGbScore()['gbscore'];
    if ($new_gb_score != $orig_gb_score) {
        $assess_record->saveRecord();
        $assess_record->updateLTIscore(true, false);
    }
}

//fields to extract from assess info for inclusion in output
$include_from_assess_info = array(
  'name', 'submitby', 'enddate', 'available', 'can_use_latepass', 'hasexception',
  'original_enddate', 'extended_with', 'latepasses_avail', 'points_possible',
  'latepass_extendto', 'latepass_enddate', 'allowed_attempts', 'keepscore', 'timelimit', 'ver',
  'scoresingb', 'viewingb', 'latepass_status', 'help_features', 'attemptext',
  'displaymethod', 'drillsettings'
);
if (!empty($_REQUEST['loadtexts'])) {
    $include_from_assess_info[] = 'intro';
    $include_from_assess_info[] = 'interquestion_text';
    $include_from_assess_info[] = 'resources';
}
$assessInfoOut = $assess_info->extractSettings($include_from_assess_info);

if ($isstudent && (($viewInGb == 'after_due' && $now < $assessInfoOut['enddate']) ||
    ($viewInGb == 'after_lp' && $now < $assessInfoOut['latepass_enddate'])))  {
  echo '{"error": "not_ready"}';
  exit;
}
if ($isstudent && $now < $assessInfoOut['enddate'] && $assess_info->getSetting('timeext')>0) {
    echo '{"error": "not_ready"}';
    exit;
  }

if ($isstudent) {
  $LPblockingView = true;
  // non-blocking views are ones where viewing work in GB was already allowed by settings
  if ($assessInfoOut['viewingb'] === 'immediately' ||
    ($assessInfoOut['submitby'] === 'by_assessment' && $assessInfoOut['viewingb'] == 'after_take')
  ) {
    // non-blocking views are ones where answers aren't showing or can't resume
    // after_take and manual don't block, since presumably instructor chose to let them
    // view answers before retaking
    $ansingb = $assess_info->getSetting('ansingb');
    if ($ansingb === 'never' || $ansingb === 'after_take' || $ansingb === 'manual') {
      $LPblockingView = false;
    } else if ($ansingb === 'after_due' && $now < $assessInfoOut['enddate']) {
      $LPblockingView = false;
    } else if ($ansingb === 'after_lp' && $now < $assessInfoOut['latepass_enddate']) {
      $LPblockingView = false;
    }
  }
  // log gradebook view
  $query = "INSERT INTO imas_content_track (userid,courseid,type,typeid,viewtime) VALUES ";
  $query .= "(:userid, :courseid, :type, :typeid, :viewtime)";
  $stm = $DBH->prepare($query);
  $stm->execute(array(':userid'=>$userid, ':courseid'=>$cid, ':typeid'=>$aid,
    ':type'=> $LPblockingView ? 'gbviewassess' : 'gbviewsafe', ':viewtime'=>$now));

  if ($LPblockingView) {
      $assess_info->overrideSetting('can_use_latepass', 0);
  }
}

// indicate whether teacher/tutor can see all the answers and such
if ($isActualTeacher || $istutor) {
    $assess_record->setTeacherInGb(true);
}
// indicate whether teacher/tutor can edit scores or not
if ($isActualTeacher || ($istutor && ($tutoredit&1) == 1)) {
  $assessInfoOut['can_edit_scores'] = true;
  $assessInfoOut['can_make_exception'] = ($isActualTeacher || ($istutor && $tutoredit == 3));
  // get rubrics
  $assessInfoOut['rubrics'] = array();
  $query = "SELECT id,rubrictype,rubric FROM imas_rubrics WHERE id IN
	 (SELECT DISTINCT rubric FROM imas_questions WHERE assessmentid=:assessmentid AND rubric>0)";
  $stm = $DBH->prepare($query);
  $stm->execute(array(':assessmentid'=>$aid));
  while ($row = $stm->fetch(PDO::FETCH_ASSOC)) {
    $assessInfoOut['rubrics'][$row['id']] = array(
      'type' => $row['rubrictype'],
      'data' => unserialize($row['rubric'])
    );
  }
  $assessInfoOut['can_message'] = ($coursemsgset < 4);
  // flag access from multiple IPs on timed/passworded assessments
  $multiIP = $assess_record->getMultiIPInfo();
  if ($multiIP !== null) {
    $assessInfoOut['multi_ip'] = $multiIP;
  }
} else {
  $assessInfoOut['can_edit_scores'] = false;
}

if (isset($CFG['GEN']['sendquestionproblemsthroughcourse'])) {
  $assessInfoOut['qerror_cid'] = $CFG['GEN']['sendquestionproblemsthroughcourse'];
}

// get student's assessment attempt metadata
$assessInfoOut = array_merge($assessInfoOut, $assess_record->getGbAssessMeta());

// see if this assessment has been excused for the student
$stm = $DBH->prepare("SELECT id FROM imas_excused WHERE type='A' AND typeid=? AND userid=?");
$stm->execute(array($aid, $uid));
if ($stm->fetchColumn(0) !== false) {
  $assessInfoOut['assess_excused'] = 1;
}

//get attempt info
$assessInfoOut['has_active_attempt'] = $assess_record->hasActiveAttempt();
//get time limit expiration of current attempt, if appropriate
if ($assessInfoOut['has_active_attempt'] && $assessInfoOut['timelimit'] > 0) {
  $assessInfoOut['timelimit_expires'] = $assess_record->getTimeLimitExpires();
}
// get time limit extension info 
if ($assessInfoOut['timelimit'] > 0 && !empty($assess_info->getSetting('timeext'))) {
    $assessInfoOut['timelimit_ext'] = $assess_info->getSetting('timeext');
}

// if not available, see if there is an unsubmitted scored attempt
if ($assessInfoOut['available'] !== 'yes') {
  $assessInfoOut['has_unsubmitted_scored'] = $assess_record->hasUnsubmittedScored();
}

$assessInfoOut['userfullname'] = $studata['fullname'];

// get records of all previous attempts, as well as HTML for the scored versions
$assessInfoOut['assess_versions'] = $assess_record->getGbAssessData();
$assessInfoOut['has_practice'] = ($assess_record->getStatus()&16)>0;
if ($assessInfoOut['has_practice']) {
  $assessInfoOut['assess_versions'][] = array(
    'status' => 3
  );
}

$assessInfoOut['lti_sourcedid'] = $assess_record->getLTIsourcedId();

// generating answeights may have changed the record; save if needed
$assess_record->saveRecordIfNeeded();

// check to see if qerror
if (isset($CFG['GEN']['qerrorsendto'][2])) {
  $assessInfoOut['qerrortitle'] = $CFG['GEN']['qerrorsendto'][2] .' '._("to report problems");
}

//prep date display
prepDateDisp($assessInfoOut);

// whether to show full gb detail or just summary
$assessInfoOut['viewfull'] = $viewfull;

if ($isActualTeacher || $istutor) {
    // get next student
    if (isset($tutorsection) && $tutorsection!='') {
		$secfilter = $tutorsection;
	} else {
		if (isset($_GET['secfilter'])) {
			$secfilter = $_GET['secfilter'];
			$_SESSION[$cid.'secfilter'] = $secfilter;
		} else if (isset($_SESSION[$cid.'secfilter'])) {
			$secfilter = $_SESSION[$cid.'secfilter'];
		} else {
			$secfilter = -1;
		}
	}
    $query = "SELECT istu.userid FROM imas_students AS istu JOIN imas_users AS iu ON istu.userid=iu.id ";
    $query .= "JOIN imas_assessment_records AS iar ON iar.userid=istu.userid AND iar.assessmentid=? ";
    $query .= "WHERE istu.courseid=? ";
    $qarr = [$aid,$cid];
    if ($secfilter != -1) {
		$query .= " AND istu.section=? ";
        $qarr[] = $secfilter;
	}
    $hidelocked = gbmodeGet($gbmode, 'hidelocked'); //0: show locked, 1: hide locked
	if ($hidelocked) {
		$query .= ' AND istu.locked=0 ';
	}
	if ($usersort==0) {
		 $query .= " ORDER BY istu.section,iu.LastName,iu.FirstName";
	} else {
		 $query .= " ORDER BY iu.LastName,iu.FirstName";
	}
    $stm = $DBH->prepare($query);
    $stm->execute($qarr);
    $stuarr = $stm->fetchAll(PDO::FETCH_COLUMN,0);
    $loc = array_search($uid, $stuarr);
    if ($loc !== false && $loc < count($stuarr) - 1) {
        $assessInfoOut['nextstu'] = $stuarr[$loc+1];
    }
}

//output JSON object
echo json_encode($assessInfoOut, JSON_INVALID_UTF8_IGNORE);
