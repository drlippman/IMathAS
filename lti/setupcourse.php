<?php
$init_skip_csrfp = true;
require_once '../init.php';

if ($myrights < 20) {
  exit;
}

require_once __DIR__ . '/lib/lti.php';
require_once __DIR__ . '/Database.php';
require_once __DIR__ . '/helpers.php';

if (isset($GLOBALS['CFG']['hooks']['lti/setupcourse'])) {
    require_once $GLOBALS['CFG']['hooks']['lti/setupcourse'];
}

use \IMSGlobal\LTI;

if (!isset($_POST['launchid'])) {
  echo 'Error - missing launch id';
  exit;
}
$db = new Imathas_LTI_Database($DBH);
try {
  $launch = LTI\LTI_Message_Launch::from_cache(Sanitize::simpleASCII($_POST['launchid']), $db);
} catch (\IMSGlobal\LTI\LTI_Exception $e) {
  echoSimplePage(_('Error opening link. Go back and open from the LMS again.'), _('Error'));
  exit;
}

$role = standardize_role($launch->get_roles());
if ($role !== 'Instructor') {
  echo 'Not authorized';
  exit;
}
$contextid = $launch->get_platform_context_id();
$contexttitle = $launch->get_platform_context_title();
$platform_id = $launch->get_platform_id();

// double check course connection not already established
if ($db->get_local_course($contextid, $launch)) {
  echo 'Error: course link already established';
  exit;
}
if (($_POST['linktype'] ?? '') == 'assoc') {
  $destcid = Sanitize::onlyInt($_POST['assocselect'] ?? 0);
  if (!$db->ok_to_associate($destcid, $userid)) {
    echo 'Invalid course to associate';
    exit;
  }
  $prev_copiedfrom = $db->get_previous_copiedfrom($destcid, $platform_id);
  $newlticourseid = $db->add_lti_course($contextid, $platform_id, $destcid, $contexttitle, $prev_copiedfrom);
  $localcourse = LTI\LTI_Localcourse::new()
    ->set_courseid($destcid)
    ->set_copiedfrom($prev_copiedfrom)
    ->set_id($newlticourseid);
} else if ($_POST['linktype'] == 'copy') {
  require_once __DIR__.'/../includes/copycourse.php';
  // TODO: do we want to use the context.title instead of label here? Or both?
  $newUIver = isset($_POST['usenewassess']) ? 2 : 1;
  $tocopycourse = intval($_POST['copyselect']);

  //verify course
  $target = parse_target_link($launch->get_target_link(), $db);
  $sourcecid = $target['refcid'];
  $last_copied_cid = $target['refcid'];

  // Get most recently copied course in LMS if available
  $context_history = $launch->get_platform_context_history();
  if (count($context_history)>0) {
      $cidlookup = $db->get_local_course($context_history[0], $launch);
      if ($cidlookup !== null) {
        $last_copied_cid = $cidlookup->get_courseid();
      }
  }
  list($copycourses,$assoccourses,$sourceUIver) =
        $db->get_potential_courses($target,$last_copied_cid,$userid);
  if (!isset($copycourses[$tocopycourse])) {
    echo 'Invalid course to copy';
    exit;
  }
  $destcid = copycourse($tocopycourse, $contexttitle, $newUIver);

  //call hook, if defined
  if (function_exists('onCopyCourse')) {
    onCopyCourse($destcid, $userid, $myrights, $groupid);
  }

  $newlticourseid = $db->add_lti_course($contextid, $platform_id, $destcid, $contexttitle, $tocopycourse);
  $localcourse = LTI\LTI_Localcourse::new()
    ->set_courseid($destcid)
    ->set_copiedfrom($tocopycourse)
    ->set_UIver($newUIver ? 2 : 1)
    ->set_id($newlticourseid);
} else {
  echo 'Invalid link type';
  exit;
}

if ($launch->is_resource_launch()) {
  require_once __DIR__.'/resourcelink.php';
  link_to_resource($launch, $userid, $localcourse, $db);
} else if ($launch->is_deep_link_launch() && $role == 'Instructor') {
  require_once __DIR__.'/deep_link_form.php';
  deep_link_form($launch, $userid, $localcourse, $db);
}
