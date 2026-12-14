<?php
require_once "../../init.php";

if (empty($_GET['linkid'])) {
	echoSimplePage(_('No link ID provided'), _('Error'));
	exit;
}
if (!isset($teacherid) && !isset($tutorid) && !isset($studentid)) {
	echoSimplePage(_('Invalid link'), _('Error'));
	exit;
}
$linkid = Sanitize::onlyInt($_GET['linkid']);
$stm = $DBH->prepare("SELECT text,title,points FROM imas_linkedtext WHERE id=:id AND courseid=:cid");
$stm->execute(array(':id'=>$linkid, ':cid'=>$cid));
list($text,$title,$points) = $stm->fetch(PDO::FETCH_NUM) ?: [null,null,null];
if ($text === null || substr($text, 0, 8) !== 'exttool:') {
	echoSimplePage(_('Invalid link'), _('Error'));
	exit;
}
$toolparts = explode('~~',substr($text,8));
$tool = $toolparts[0];
$linkcustom = $toolparts[1] ?? '';
if (isset($toolparts[2]) && $toolparts[2]!="") {
	$toolcustomurl = $toolparts[2];
} else {
	$toolcustomurl = '';
}
if (isset($toolparts[3])) {
	$gbcat = $toolparts[3];
	$cntingb = $toolparts[4];
	$tutoredit = $toolparts[5];
	$gradesecret = $toolparts[6];
}
$tool = intval($tool);
$stm = $DBH->prepare("SELECT * from imas_external_tools WHERE id=:id AND (courseid=:courseid OR (courseid=0 AND (groupid=:groupid OR groupid=0)))");
$stm->execute(array(':id'=>$tool, ':courseid'=>$cid, ':groupid'=>$groupid));
$line = $stm->fetch(PDO::FETCH_ASSOC);
if ($line === false) {
	echoSimplePage('Invalid tool', _('Error'));
	exit;
}

require_once "blti_util.php";
$parms = array();

if (trim($line['custom'])!='') {
	$toolcustarr = explode('&',$line['custom']);
	foreach ($toolcustarr as $custbit) {
		$pt = explode('=',$custbit);
		if (count($pt)==2 && trim($pt[0])!='' && trim($pt[1])!='') {
			$pt[0] = map_keyname($pt[0]);
			$parms['custom_'.$pt[0]] = str_replace(array('$cid','$userid','$linkid'),array($cid,$userid,$linkid),$pt[1]);
		}
	}
}
if (trim($linkcustom)!='') {
	$toolcustarr = explode('&',$linkcustom);
	foreach ($toolcustarr as $custbit) {
		$pt = explode('=',$custbit);
		if (count($pt)==2 && trim($pt[0])!='' && trim($pt[1])!='') {
			$pt[0] = map_keyname($pt[0]);
			$parms['custom_'.$pt[0]] = str_replace(array('$cid','$userid','$linkid'),array($cid,$userid,$linkid),$pt[1]);
		}
	}
}
$stm = $DBH->prepare("SELECT FirstName,LastName,email FROM imas_users WHERE id=:id");
$stm->execute(array(':id'=>$userid));
list($firstname,$lastname,$email) = $stm->fetch(PDO::FETCH_NUM);
$parms['user_id'] = $userid;
if (($line['privacy']&1)==1) {
	$parms['lis_person_name_full'] = "$firstname $lastname";
	$parms['lis_person_name_family'] = $lastname;
	$parms['lis_person_name_given'] = $firstname;
}
if (($line['privacy']&2)==2) {
	$parms['lis_person_contact_email_primary'] = $email;
}
if (isset($teacherid)) {
	$parms['roles'] = 'Instructor';
} else {
	$parms['roles'] = 'Learner';
}

$parms['context_id'] = $cid;
$parms['context_title'] = trim($coursename);
$parms['context_label'] = trim($coursename);
$parms['context_type'] = 'CourseSection';
$parms['resource_link_id'] = $cid.'-'.$linkid;

if ($points>0 && isset($studentid) && !isset($_SESSION['stuview'])) {
	$sig = sha1($gradesecret.'::'.$parms['resource_link_id'].'::'.$userid);
	$parms['lis_result_sourcedid'] = $sig.'::'.$parms['resource_link_id'].'::'.$userid;
	$parms['lis_outcome_service_url'] = $GLOBALS['basesiteurl'] . '/admin/ltioutcomeservice.php';
}

$parms['resource_link_title'] = $title;
$parms['tool_consumer_info_product_family_code'] = 'IMathAS';
$parms['tool_consumer_info_version'] = 'LTI 1.0';
if (isset($CFG['GEN']['locale'])) {
	$parms['launch_presentation_locale'] = $CFG['GEN']['locale'];
} else {
	$parms['launch_presentation_locale'] = 'en-US';
}
if (($_GET['target'] ?? '') == 'new') {
	$parms['launch_presentation_document_target'] = 'window';
} else {
	$parms['launch_presentation_document_target'] = 'iframe';
	$parms['launch_presentation_height'] = '500';
	$parms['launch_presentation_width'] = '600';
}
$parms['launch_presentation_return_url'] = $GLOBALS['basesiteurl'] . '/course/course.php?cid=' . $cid;

if (isset($CFG['GEN']['LTIorgid'])) {
	$org_id = $CFG['GEN']['LTIorgid'];
} else {
	$org_id = Sanitize::domainNameWithPort($_SERVER['HTTP_HOST']);
}

$org_desc = $installname;

if ($toolcustomurl!='') {
	$line['url'] = $toolcustomurl;
}

if ($line['url']=='') {
	echoSimplePage('This tool does not have a default launch URL.  Custom launch URL is required.', _('Error'));
	exit;
}

try {
	$parms = signParameters($parms, $line['url'], "POST", $line['ltikey'], $line['secret'], null, $org_id, $org_desc);
	$content = postLaunchHTML($parms, $line['url'], isset($parms['custom_debug']));
	print($content);
} catch (Exception $e) {
	echo "error";
}
?>
