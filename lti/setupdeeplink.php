<?php
$init_skip_csrfp = true;
require_once '../init.php';

if ($myrights < 20) {
  exit;
}

require_once __DIR__ . '/lib/lti.php';
require_once __DIR__ . '/Database.php';
require_once __DIR__ . '/helpers.php';

use \IMSGlobal\LTI;
if (!isset($_POST['launchid'])) {
  echo 'Error - missing launch id';
  exit;
}
if (empty($_POST['deeplinktarget'])) {
  echo 'No item selected';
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
if ($role !== 'Instructor' || !$launch->is_deep_link_launch()) {
  echo 'Not authorized';
  exit;
}
$contextid = $launch->get_platform_context_id();
$ltiuserid = $launch->get_platform_user_id();
$platform_id = $launch->get_platform_id();

$localcourse = $db->get_local_course($contextid, $launch);
if ($localcourse === null || ($myrights < 100 && !$db->ok_to_associate($localcourse->get_courseid(), $userid))) {
  echo 'Not authorized for this course';
  exit;
}

$deeplink = $launch->get_deep_link();

$dlparts = explode('-', Sanitize::onlyString($_POST['deeplinktarget']));
if (count($dlparts) < 2 || empty($dlparts[1])) {
    echoSimplePage(_('Error: invalid selection'), _('Error'));
    exit;
}
list($type, $typeid) = $dlparts;
if ($type == 'assess') {
    $aid = Sanitize::onlyInt($typeid);
    $stm = $DBH->prepare('SELECT courseid,name,startdate,enddate,ptsposs,ver,date_by_lti FROM imas_assessments WHERE id=?');
    $stm->execute(array($aid));
    $assessinfo = $stm->fetch(PDO::FETCH_ASSOC);
    if ($assessinfo === false || $assessinfo['courseid'] != $localcourse->get_courseid()) {
        echo 'Invalid assessment';
        exit;
    }
    $itemtype = 0; //assessment

    $lineitem = LTI\LTI_Lineitem::new()
        ->set_tag($itemtype.'-'.$aid)
        ->set_score_maximum($assessinfo['ptsposs'])
        ->set_label($assessinfo['name']);
    if (empty($assessinfo['date_by_lti']) && !empty($assessinfo['startdate'])) {
        $lineitem->set_start_date_time(date(DATE_ATOM, $assessinfo['startdate']));
    }
    if (empty($assessinfo['date_by_lti']) && !empty($assessinfo['enddate']) && $assessinfo['enddate'] < 2000000000) {
        $lineitem->set_end_date_time(date(DATE_ATOM, $assessinfo['enddate']));
    }
    $submission_review = LTI\LTI_Grade_Submission_Review::new ()
        ->set_reviewable_status(["Submitted"]);
    $lineitem->set_submission_review($submission_review);

    $resource = LTI\LTI_Deep_Link_Resource::new()
        ->set_url($basesiteurl . '/lti/launch.php?refaid='.$aid.'&refcid='.$assessinfo['courseid'])
        ->set_title($assessinfo['name'])
        ->set_lineitem($lineitem);

    if (empty($assessinfo['date_by_lti']) && !empty($assessinfo['startdate'])) {
        $resource->set_start_date_time(date(DATE_ATOM, $assessinfo['startdate']));
    }
    if (empty($assessinfo['date_by_lti']) && !empty($assessinfo['enddate']) && $assessinfo['enddate'] < 2000000000) {
        $resource->set_end_date_time(date(DATE_ATOM, $assessinfo['enddate']));
    }
} else if ($type == 'course') {
    $resource = LTI\LTI_Deep_Link_Resource::new()
        ->set_url($basesiteurl . '/lti/launch.php?refcid='.$localcourse->get_courseid())
        ->set_title($GLOBALS['installname']);
} else if (function_exists('lti_can_handle_deeplink') && lti_can_handle_deeplink($type)) {
    $resource = lti_get_deeplink_resource($type,$typeid);
} else {
    echo 'Error - cannot handle this target type';
    exit;
}
$deeplink->output_response_form([$resource]);
