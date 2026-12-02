<?php

require_once '../init.php';


use \IMSGlobal\LTI;

require_once __DIR__ . '/lib/lti.php';
require_once __DIR__ . '/Database.php';
require_once __DIR__ . '/helpers.php';

//Look to see if a hook file is defined, and include if it is
if (isset($GLOBALS['CFG']['hooks']['lti'])) {
    require_once $CFG['hooks']['lti'];
}

// Bridge for the LTI menu button on pages served from $CFG['sandbox-domain']
// (see general.js's loadLtiMenuViaBridge). The launch id lives in *this*
// origin's sessionStorage (set by show_postback_form.php), which the sandbox
// origin can't read - and must not be handed, since question script runs
// there and the launch id unlocks the lti/ pages' actions (roster pull,
// grade resync) for the instructor's session. So the sandbox page loads this
// as a hidden iframe; it fetches the menu itself, in its launch-id-free
// form (forsandbox), and posts only the HTML up to the sandbox origin.
if (isset($_GET['bridge'])) {
    $bridgeTarget = rtrim($CFG['sandbox-domain'] ?? '', '/');
    if ($bridgeTarget === '') {
        exit;
    }
    header('Cache-Control: no-store');
    ?><!DOCTYPE html>
<html><head><meta charset="utf-8"><title></title></head><body>
<script>
(function() {
    var target = <?php echo json_encode($bridgeTarget); ?>;
    function send(html) {
        window.parent.postMessage({type: 'imathas-ltimenu', html: html}, target);
    }
    var launchid = null;
    try { launchid = window.sessionStorage.getItem('LTI1p3_launchid'); } catch (e) {}
    var xhr = new XMLHttpRequest();
    xhr.open('GET', 'ltimenu.php?forsandbox=1&launchid=' + encodeURIComponent(launchid || ''));
    xhr.onload = function() { send(xhr.responseText); };
    xhr.onerror = function() { send(<?php echo json_encode('<li role="none"><span>' . Sanitize::encodeStringForDisplay(_('Error loading menu')) . '</span></li>'); ?>); };
    xhr.send();
})();
</script>
</body></html>
<?php
    exit;
}
$forSandbox = !empty($_GET['forsandbox']);

// The output is a flat list of <li>s that goes inside validate.php's
// <ul id="ltimenudiv" role="menu">, so it carries its own menu roles:
// <li role="none"><a role="menuitem"> for items, and
// <li role="none" class="dropdown-header"> for section headers. The
// lti_ltimenu and lti_ltimenu_coursemenu hooks must output the same.
function ltimenu_msg($msg) {
    echo '<li role="none"><span>' . Sanitize::encodeStringForDisplay($msg) . '</span></li>';
}

if (!isset($_GET['launchid'])) {
    ltimenu_msg(_('Unable to identify launch information.  Please launch again from the LMS'));
    exit;
}

$db = new Imathas_LTI_Database($DBH);
try {
    $launch = LTI\LTI_Message_Launch::from_cache(Sanitize::simpleASCII($_GET['launchid']), $db);
} catch (\IMSGlobal\LTI\LTI_Exception $e) {
  ltimenu_msg(_('Error.') . ' ' . _('Go back and open from the LMS again. If you continue to get this error, ensure you have 3rd party cookies enabled. If it is an option, try opening in a new tab/window.'));
  exit;
}
$contextid = $launch->get_platform_context_id();
$platform_id = $launch->get_platform_id();
$resource_link = $launch->get_resource_link();
$role = standardize_role($launch->get_roles());
$link = $db->get_link_assoc($resource_link['id'], $contextid, $platform_id);
$chgassess = 'chgassessments2.php';

if ($role != 'Instructor') {
  ltimenu_msg(_('This menu requires instructor access'));
  exit;
}
if ($link === null) {
    ltimenu_msg(_('Missing resource link info'));
    exit;
}
if ($forSandbox) {
    // general.js sets this on the page's own origin after loading the menu,
    // which for a sandbox page isn't where the menu's links go
    setsecurecookie('fromltimenu', 1, 0, false);
}

if ($link->get_placementtype() == 'assess') {
    $typeid = $link->get_typeid();
    $stm = $DBH->prepare("SELECT name,avail,startdate,enddate,date_by_lti,ver,courseid FROM imas_assessments WHERE id=:id");
    $stm->execute(array(':id'=>$typeid));
    $line = $stm->fetch(PDO::FETCH_ASSOC);
    $cid = Sanitize::courseId($line['courseid']);
    echo '<li role="none" class="dropdown-header">';
    echo _("Manage Assessment").': ';
    echo Sanitize::encodeStringForDisplay($line['name']). "</li>";
    if ($line['ver'] > 1) {
        echo "<li role=\"none\"><a role=\"menuitem\" href=\"$basesiteurl/assess2/?cid=" . Sanitize::courseId($cid) . "&aid=" . Sanitize::encodeUrlParam($typeid) . "\">"._("Preview assessment")."</a></li>";
        echo "<li role=\"none\"><a role=\"menuitem\" href=\"$basesiteurl/course/addassessment2.php?cid=" . Sanitize::courseId($cid) . "&id=" . Sanitize::encodeUrlParam($typeid) . "&from=lti\">"._("Settings")."</a></li>";
        echo "<li role=\"none\"><a role=\"menuitem\" href=\"$basesiteurl/course/addquestions2.php?cid=" . Sanitize::courseId($cid) . "&aid=" . Sanitize::encodeUrlParam($typeid) . "&from=lti\">"._("Questions")."</a></li>";
        echo "<li role=\"none\"><a role=\"menuitem\" href=\"$basesiteurl/course/isolateassessgrade.php?cid=" . Sanitize::courseId($cid) . "&aid=" . Sanitize::encodeUrlParam($typeid) . "\">"._("Grade list")."</a></li>";
        echo "<li role=\"none\"><a role=\"menuitem\" href=\"$basesiteurl/course/gb-itemanalysis2.php?cid=" . Sanitize::courseId($cid) . "&aid=" . Sanitize::encodeUrlParam($typeid) . "\">"._("Item Analysis")."</a></li>";
    } else {
        echo "<li role=\"none\"><a role=\"menuitem\" href=\"" . $GLOBALS['sandboxbaseurl'] . "/assessment/showtest.php?cid=" . Sanitize::courseId($cid) . "&id=" . Sanitize::encodeUrlParam($typeid) . "\">"._("Preview assessment")."</a></li>";
        echo "<li role=\"none\"><a role=\"menuitem\" href=\"$basesiteurl/course/addassessment.php?cid=" . Sanitize::courseId($cid) . "&id=" . Sanitize::encodeUrlParam($typeid) . "&from=lti\">"._("Settings")."</a></li>";
        echo "<li role=\"none\"><a role=\"menuitem\" href=\"$basesiteurl/course/addquestions2.php?cid=" . Sanitize::courseId($cid) . "&aid=" . Sanitize::encodeUrlParam($typeid) . "&from=lti\">"._("Questions")."</a></li>";
        echo "<li role=\"none\"><a role=\"menuitem\" href=\"$basesiteurl/course/isolateassessgrade.php?cid=" . Sanitize::courseId($cid) . "&aid=" . Sanitize::encodeUrlParam($typeid) . "\">"._("Grade list")."</a></li>";
        echo "<li role=\"none\"><a role=\"menuitem\" href=\"$basesiteurl/course/gb-itemanalysis.php?cid=" . Sanitize::courseId($cid) . "&asid=average&aid=" . Sanitize::encodeUrlParam($typeid) . "\">"._("Item Analysis")."</a></li>";
        $chgassess = 'chgassessments.php';
    }
    if ($forSandbox) {
        // no launch id for the sandbox origin; ltiassessinfo.php picks it up
        // from the main origin's sessionStorage instead
        echo '<li role="none"><a role="menuitem" href="'.$basesiteurl.'/lti/ltiassessinfo.php">'._('Info and LMS Sync').'</a></li>';
    } else {
        echo '<li role="none"><a role="menuitem" href="'.$basesiteurl.'/lti/ltiassessinfo.php?launchid='. Sanitize::encodeUrlParam($_GET['launchid']).'">'._('Info and LMS Sync').'</a></li>';
    }

} else if (function_exists('lti_can_handle_redirect') &&
    lti_can_handle_redirect($link->get_placementtype()) &&
    function_exists('lti_ltimenu')
) {
    $localcourse = $db->get_local_course($contextid, $launch);
    echo lti_ltimenu($link, $launch, $localcourse, $db);
}

echo '<li role="none" class="dropdown-header">'._('Course Management').'</li>';
echo '<li role="none"><a role="menuitem" href="'.$basesiteurl.'/course/listusers.php?cid='.$cid.'">'._('Roster').'</a></li>';
echo '<li role="none"><a role="menuitem" href="'.$basesiteurl.'/course/gradebook.php?cid='.$cid.'">'._('Gradebook').'</a></li>';
echo '<li role="none"><a role="menuitem" href="'.$basesiteurl.'/course/'.$chgassess.'?cid='.$cid.'">'._('Mass Change Assessments').'</a></li>';
if (function_exists('lti_ltimenu_coursemenu')) {
  lti_ltimenu_coursemenu();
}
if (isset($line['date_by_lti']) && $line['date_by_lti']===0) {
    echo '<li role="none"><a role="menuitem" href="'.$basesiteurl.'/course/masschgdates.php?cid='.$cid.'">'._('Mass Change Dates').'</a></li>';
}
echo '<li role="none"><a role="menuitem" href="'.$basesiteurl.'/admin/forms.php?action=modify&cid='.$cid.'&id='.$cid.'">'._('Course Settings').'</a></li>';
echo '<li role="none"><a role="menuitem" href="'.$basesiteurl.'/course/copyitems.php?cid='.$cid.'">'._('Course Items: Copy').'</a></li>';
echo '<li role="none"><a role="menuitem" href="'.$basesiteurl.'/admin/ccexport.php?cid='.$cid.'">'._('Course Items: Export').'</a></li>';
echo '<li role="none"><a role="menuitem" href="'.$basesiteurl.'/course/course.php?cid='.$cid.'">'._('Full Course Contents').'</a></li>';
