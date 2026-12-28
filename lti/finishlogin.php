<?php

/**
 * After Launch, show_postback_form shows a form which posts back
 * here to complete the login or account creation process 
 *
 */

$init_session_start = true;
$init_skip_csrfp = true;
require_once '../init_without_validate.php';
require_once __DIR__ . '/lib/lti.php';
require_once __DIR__ . '/Database.php';
require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/../includes/password.php';

use \IMSGlobal\LTI;
if (!isset($_POST['launchid'])) {
  echo 'Error - missing launch id';
  exit;
}
$db = new Imathas_LTI_Database($DBH);
try {
  $launch = LTI\LTI_Message_Launch::from_cache(Sanitize::simpleASCII($_POST['launchid']), $db);
} catch (\IMSGlobal\LTI\LTI_Exception $e) {
  echo _('Error opening link.') . ' ';
  echo _('Go back and open from the LMS again. If you continue to get this error, ensure you have 3rd party cookies enabled. If it is an option, try opening in a new tab/window.');
  exit;
}

$role = standardize_role($launch->get_roles());
$contextid = $launch->get_platform_context_id();
$ltiuserid = $launch->get_platform_user_id();
$platform_id = $launch->get_platform_id();

// see if we already know who this person is
$migration_claim = $launch->get_migration_claim();
$localuserid = $db->get_local_userid($launch, $role);
$localcourse = $db->get_local_course($contextid, $launch);

$err = '';

// no local user yet.  Parse submitted info.
if ($localuserid === false) {
  // see if we're trying to login
  if (!empty($_POST['curSID']) && is_string($_POST['curSID']) && (
    ($role=='Learner' && !empty($localcourse->get_allow_direct_login())) ||
    $role=='Instructor'
  )) {
    // check login
    require_once '../includes/loginlimit.php';
    $stm = $DBH->prepare('SELECT password,id,groupid,mfa,jsondata,rights FROM imas_users WHERE SID=:sid');
    $stm->execute(array(':sid'=>$_POST['curSID']));
    $row = $stm->fetch(PDO::FETCH_NUM);
    if ($row === false) {
      $err = _('Existing username or password is not valid');
    } else {
      list($realpw,$tmpuserid,$tmpgroupid,$mfadata,$jsondata,$tmprights) = $row;
      if ($tmprights == 0) {
        $err = _('You have not yet confirmed your registration. You must respond to the email that was sent to you.');
        unset($tmpuserid);
      } else if ($tmprights < 10) {
        $err = _('This account cannot be linked via LTI.');
        unset($tmpuserid);
      } else if (login_isBlocked($jsondata)) {
        $err = _('Too many invalid logins - please wait a minute before trying again, or use the forgot password link to reset your password');
        unset($tmpuserid);
      } else if (password_verify(Sanitize::onlyString($_POST['curPW'] ?? ''), $realpw)) {
        // valid login
        login_resetFailures($tmpuserid, $jsondata);
        if ($mfadata !== '') {
            $mfadata = json_decode($mfadata, true);
            if (empty($mfadata['mfatype']) || $mfadata['mfatype'] == 'all') {
                $flexwidth = true;
                $nologo = true;
                require_once '../includes/mfa.php';
                $formaction = $imasroot."/lti/finishlogin.php";
                if (!isset($_POST['mfatoken'])) {
                    mfa_showLoginEntryForm($formaction, '', false);
                    exit;
                } else if (!mfa_verify($mfadata, $formaction, $tmpuserid, false)) {
                    exit;
                }
            }
        }
        $localuserid = $tmpuserid;
        if ($role == 'Instructor' && $tmprights >= 20 && $tmpgroupid > 0) {
          // if teacher in a group, make sure the deployment is associated with the groupid
          $db->set_group_assoc($platform_id, $launch->get_deployment_id(), $tmpgroupid);
        }
      } else {
        $err = _('Existing username or password is not valid');
        login_recordFailure($tmpuserid, $jsondata);
        if (isset($CFG['keep_loginlog'])) {
            require_once __DIR__.'/../includes/LoginLogger.php';
            addLoginLog('login_failure', $tmpuserid, [
                'reason' => 'bad_pw',
                'via' => 'LTI1.3',
                'ltiuser' => [$ltiuserid, $platform_id]
            ]);
        }
        unset($tmpuserid);
      }
    }
  } else if (!empty($_POST['SID']) && (
    ($role=='Learner' && !empty($localcourse->get_allow_direct_login())) ||
    ($role=='Instructor' && !empty($GLOBALS['CFG']['LTI']['allow_instr_create']))
  )) {
    // create new account
    require_once __DIR__.'/../includes/newusercommon.php';
    $err = checkNewUserValidation();
    if ($role == 'Learner' && studentTOSRequired() && empty($_POST['agree'])) {
      $err .= '<p>' . _('You must agree to the Terms of Use to set up an account.') . '</p>';
    }

    $groupid = 0;
    if ($role == 'Instructor') {
      $rights = isset($CFG['LTI']['instrrights']) ? $CFG['LTI']['instrrights'] : 40;
      $groups = $db->get_groups($platform_id, $launch->get_deployment_id());
      if (count($groups)==1) {
        $groupid = $groups[0]['id'];
      } else if (count($groups)>1 && in_array($_POST['groupid'] ?? '', array_column($groups, 'id'))) {
        $groupid = intval($_POST['groupid']);
      } else {
        $err .= _('Invalid group id');
      }
    } else {
      $rights = 10;
    }

    if ($err == '') {
      $localuserid = $db->create_user_account([
        'SID' => $_POST['SID'],
        'pwhash' => password_hash($_POST['pw1'], PASSWORD_DEFAULT),
        'rights' => $rights,
        'firstname' => $_POST['firstname'],
        'lastname' => $_POST['lastname'],
        'email' => $_POST['email'],
        'msgnot' => isset($_POST['msgnot']) ? 1 : 0,
        'groupid' => $groupid
      ]);
    }
  } else if ($role=='Learner') {
    // create no-direct-login student account
    $email = '';
    require_once __DIR__.'/../includes/newusercommon.php';
    if (studentTOSRequired() && empty($_POST['agree'])) {
      $err = _('You must agree to the Terms of Use to set up an account.');
    } else if (!empty($_POST['firstname'])) {
      $firstname = $_POST['firstname'];
      $lastname = $_POST['lastname'];
    } else if ($name = parse_name_from_launch($launch->get_launch_data())) {
      list($firstname,$lastname) = $name;
      if (!empty($launch->get_launch_data()['email'])) {
        $email = $launch->get_launch_data()['email'];
      }
    } else {
      $err = _('No name provided');
    }

    if ($err == '') {
      $localuserid = $db->create_user_account([
        'SID' => uniqid(), // temporary
        'pwhash' => 'pass',
        'rights' => 10,
        'firstname' => $firstname,
        'lastname' => $lastname,
        'email' => $email,
        'msgnot' => isset($_POST['msgnot']) ? 1 : 0,
        'groupid' => 0
      ]);
      $updateSID = true;
    }
  }

  if ($localuserid !== false) {
    // we've logged into or created a local user account, so now create a
    // ltiuserid link
    $num = $db->create_lti_user($localuserid, $ltiuserid, $platform_id);
    if (!empty($updateSID)) {
      $db->set_user_SID($localuserid, 'lti-'.$num);
    }
  }
}
if ($localuserid === false) {
  // wasn't able to create a new user; redisplay form and try again.
  require_once __DIR__ .'/show_postback_form.php';
  show_postback_form($launch, new Imathas_LTI_Database($DBH), $err);
  exit;
}

// We have a local userid, so log them in.
if (isset($_SESSION['userid']) && $_SESSION['userid'] != $localuserid) {
  // had existing session, but doesn't match connection userid, so reset session
  $_SESSION = [];
} 
if (!isset($_SESSION['userid'])) {
  // new login; issue a new session id so a pre-login session id can't be reused
  session_regenerate_id(true);
  // identity here is asserted by the LMS, not by password/MFA; see validate.php
  $_SESSION['is_lti_login'] = true;
  if (isset($CFG['keep_loginlog'])) {
      require_once __DIR__.'/../includes/LoginLogger.php';
      addLoginLog('login_success', $localuserid, [
          'via' => 'LTI1.3',
          'ltiuser' => [$ltiuserid, $platform_id]
      ]);
  }
}
$_SESSION['lti_user_id'] = $ltiuserid;
$_SESSION['userid'] = $localuserid;
$_SESSION['ltiver'] = '1.3';
$_SESSION['tzoffset'] = Sanitize::onlyFloat($_POST['tzoffset'] ?? 0);
$_SESSION['time'] = time();
$_SESSION['started'] = time();
$tzname = '';

// don't need cache anymore for students
if ($role !== 'Instructor') {
    unset($_SESSION['lticache'][$launch->get_launch_id()]);
}
require_once __DIR__."/../includes/userprefs.php";
generateuserprefs($localuserid);
if (!empty($_POST['tzname']) && is_string($_POST['tzname'])) {
    $_SESSION['tzname'] = $_POST['tzname'];
 	if (date_default_timezone_set($_SESSION['tzname'])) {
        $tzname = $_SESSION['tzname'];
    }
}

// log lastaccess
$db->set_user_lastaccess($localuserid);

$canTeach = ($role == 'Instructor' && $db->get_user_rights(intval($localuserid)) > 19);

if ($canTeach && $localcourse === null) {
    // try looking it up again, now that user connection is established
    $localcourse = $db->get_local_course($contextid, $launch)
        ?? $db->find_migrated_course_for_teacher($contextid, $launch, intval($localuserid));
}

if ($localcourse === null) {
  if ($canTeach) {
    // no course connection yet
    require_once __DIR__.'/connectcourse.php';
    connect_course($launch, $db, $localuserid);
  } else {
    echo _("Course link not established yet.  Notify your instructor they need to click this assignment to set it up.");
    exit;
  }
} else {

  // enroll student in course if needed
  $sectionlabel = $launch->get_platform_context_label();
  $custom = $launch->get_custom();
  if (!empty($custom['canvas_sections']) && $role != 'Instructor') {
    $canvassections = json_decode($custom['canvas_sections'], true);
    if (is_array($canvassections) && count($canvassections)>0) {
        if (strlen($sectionlabel) + strlen($canvassections[0]) > 37) {
            $sectionlabel = substr($sectionlabel, 0, 37 - strlen($canvassections[0]));
        }
        $sectionlabel .= ' - ' . $canvassections[0];
    }
  }
  $db->enroll_if_needed($localuserid, $role, $localcourse, $sectionlabel);

  // we have a course connection
  if ($launch->is_deep_link_launch() && $role == 'Instructor') {
    if (!$canTeach) {
      echo _('You do not have access to this page');
      exit;
    }
    require_once __DIR__.'/deep_link_form.php';
    deep_link_form($launch, $localuserid, $localcourse, $db);
  } else if ($launch->is_submission_review_launch() || strpos($launch->get_target_link(), 'submissionreview=')!==false) {
    require_once __DIR__.'/submissionlink.php';
    link_to_submission($launch, $localuserid, $localcourse, $db);
  } else if ($launch->is_resource_launch()) {
    require_once __DIR__.'/resourcelink.php';
    link_to_resource($launch, $localuserid, $localcourse, $db);
  } else {
    echo 'Error - invalid launch type';
    exit;
  }
}
