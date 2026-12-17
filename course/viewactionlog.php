<?php
//IMathAS:  View content tracking logs
//(c) 2013 David Lippman

require_once "../init.php";
require_once "../includes/ContentTrack.php";


$cid = Sanitize::onlyInt($_GET['cid'] ?? 0);
if (isset($studentid)) {
	$uid = $userid;
} else if (isset($teacherid) || isset($tutorid)) {
	$uid = Sanitize::onlyInt($_GET['uid'] ?? 0);
} else {
	exit;
}

$stm = $DBH->prepare("SELECT iu.LastName,iu.FirstName FROM imas_users AS iu
	JOIN imas_students AS istu ON istu.userid=iu.id WHERE iu.id=:id AND istu.courseid=:cid");
$stm->execute(array(':id'=>$uid, ':cid'=>$cid));
$userrow = $stm->fetch(PDO::FETCH_ASSOC);
if ($userrow === false) {
	echoSimplePage(_('Invalid user'), _('Error'));
	exit;
}

$curBreadcrumb = $breadcrumbbase;
if (empty($_COOKIE['fromltimenu'])) {
    $curBreadcrumb .= " <a href=\"course.php?cid=$cid\">".Sanitize::encodeStringForDisplay($coursename)."</a> &gt; ";
}
$from = '';
if (isset($teacherid)) {
	if (isset($_GET['from']) && $_GET['from']=='gb') {
		$curBreadcrumb .= " <a href=\"gradebook.php?cid=$cid&stu=0\">Gradebook</a> &gt; ";
		$curBreadcrumb .= " <a href=\"gradebook.php?cid=$cid&stu=$uid\">Student Detail</a> &gt; ";
        $from = '&from=gb';
	} else {
		$curBreadcrumb .= " <a href=\"listusers.php?cid=$cid\">Roster</a> &gt; ";
	}
}
$curBreadcrumb .= "View Activity Log\n";
$pagetitle = "View Activity Log";
require_once "../header.php";
echo "<div class=\"breadcrumb\">$curBreadcrumb</div>";

echo '<div id="headerloginlog" class="pagetitle"><h1>'.$pagetitle. '</h1></div>';

echo '<div class="cpmid"><a href="viewloginlog.php?cid='.$cid.'&uid='.$uid.$from.'">View Login Log</a></div>';
echo '<h2>Activity Log for <span class="pii-full-name">'.Sanitize::encodeStringForDisplay($userrow['LastName']).', '.Sanitize::encodeStringForDisplay($userrow['FirstName']).'</span></h2>';


$actions = array();
$lookups = array('as'=>[], 'in'=>[], 'li'=>[], 'ex'=>[], 'wi'=>[], 'fo'=>[], 'forums'=>[], 'dr'=>array(), 'og'=>[], 'ms'=>[], 'emu'=>[]);
$stm = $DBH->prepare("SELECT type,typeid,viewtime,info FROM imas_content_track WHERE userid=:userid AND courseid=:courseid");
$stm->execute(array(':userid'=>$uid, ':courseid'=>$cid));
while ($row = $stm->fetch(PDO::FETCH_ASSOC)) {
	// split off the id of an admin emulating the student, if any
	list($row['info'], $row['emulatedby']) = ContentTrack::parseInfo($row['info']);
	if ($row['emulatedby'] > 0) {
		$lookups['emu'][] = $row['emulatedby'];
	}
	$actions[] = $row;
	$t = substr($row['type'],0,2);
    if ($t == 'gb') {
        $t = 'as'; // gradebook view, need to look up assess
    }
    if ($row['type'] == 'foviewfb') {
        $t = 'forums'; // typeid is a forum id, not a post id
    }
	$lookups[$t][] = intval($row['typeid']);
	if ($t=='fo') {
		$lookups['forums'][] = explode(';',$row['info'])[0]; // info is forumid, maybe ;threadid
	}
}
//sort by viewtime desc
usort($actions, function ($a,$b) {
	return $b['viewtime'] <=> $a['viewtime'];
});
$asnames = array();
if (count($lookups['as'])>0) {
	$lookuplist = array_map('intval', array_unique($lookups['as']));
	$query_placeholders = Sanitize::generateQueryPlaceholders($lookuplist);
	$stm = $DBH->prepare("SELECT id,name FROM imas_assessments WHERE id IN ($query_placeholders)");
	$stm->execute(array_values($lookuplist));
	$asnames = $stm->fetchAll(PDO::FETCH_KEY_PAIR);
}
$innames = array();
if (count($lookups['in'])>0) {
	$lookuplist = array_map('intval', array_unique($lookups['in']));
	$query_placeholders = Sanitize::generateQueryPlaceholders($lookuplist);
	$stm = $DBH->prepare("SELECT id,title FROM imas_inlinetext WHERE id IN ($query_placeholders)");
	$stm->execute(array_values($lookuplist));
	$innames = $stm->fetchAll(PDO::FETCH_KEY_PAIR);
}
$linames = array();
if (count($lookups['li'])>0) {
	$lookuplist = array_map('intval', array_unique($lookups['li']));
	$query_placeholders = Sanitize::generateQueryPlaceholders($lookuplist);
	$stm = $DBH->prepare("SELECT id,title FROM imas_linkedtext WHERE id IN ($query_placeholders)");
	$stm->execute(array_values($lookuplist));
	$linames = $stm->fetchAll(PDO::FETCH_KEY_PAIR);
}
$winames = array();
if (count($lookups['wi'])>0) {
	$lookuplist = array_map('intval', array_unique($lookups['wi']));
	$query_placeholders = Sanitize::generateQueryPlaceholders($lookuplist);
	$stm = $DBH->prepare("SELECT id,name FROM imas_wikis WHERE id IN ($query_placeholders)");
	$stm->execute(array_values($lookuplist));
	$winames = $stm->fetchAll(PDO::FETCH_KEY_PAIR);
}
$exnames = array();
if (count($lookups['ex'])>0) {
	$lookuplist = array_map('intval', array_unique($lookups['ex']));
	$query_placeholders = Sanitize::generateQueryPlaceholders($lookuplist);
	$stm = $DBH->prepare("SELECT iq.id,ia.name FROM imas_questions AS iq JOIN imas_assessments AS ia ON iq.assessmentid=ia.id WHERE iq.id IN ($query_placeholders)");
	$stm->execute(array_values($lookuplist));
	$exnames = $stm->fetchAll(PDO::FETCH_KEY_PAIR);
}
$fpnames = array();
if (count($lookups['fo'])>0) {
	$lookuplist = array_map('intval', array_unique($lookups['fo']));
	$query_placeholders = Sanitize::generateQueryPlaceholders($lookuplist);
	$stm = $DBH->prepare("SELECT id,subject FROM imas_forum_posts WHERE id IN ($query_placeholders)");
	$stm->execute(array_values($lookuplist));
	$fpnames = $stm->fetchAll(PDO::FETCH_KEY_PAIR);
}
$forumnames = array();
if (count($lookups['forums'])>0) {
	$lookuplist = array_map('intval', array_unique($lookups['forums']));
	$query_placeholders = Sanitize::generateQueryPlaceholders($lookuplist);
	$stm = $DBH->prepare("SELECT id,name FROM imas_forums WHERE id IN ($query_placeholders)");
	$stm->execute(array_values($lookuplist));
	$forumnames = $stm->fetchAll(PDO::FETCH_KEY_PAIR);
}
$drnames = array();
if (count($lookups['dr'])>0) {
	$lookuplist = array_map('intval', array_unique($lookups['dr']));
	$query_placeholders = Sanitize::generateQueryPlaceholders($lookuplist);
	$stm = $DBH->prepare("SELECT id,name FROM imas_drillassess WHERE id IN ($query_placeholders)");
	$stm->execute(array_values($lookuplist));
	$drnames = $stm->fetchAll(PDO::FETCH_KEY_PAIR);
}
$ognames = array();
if (count($lookups['og'])>0) {
	$lookuplist = array_map('intval', array_unique($lookups['og']));
	$query_placeholders = Sanitize::generateQueryPlaceholders($lookuplist);
	$stm = $DBH->prepare("SELECT id,name FROM imas_gbitems WHERE id IN ($query_placeholders)");
	$stm->execute(array_values($lookuplist));
	$ognames = $stm->fetchAll(PDO::FETCH_KEY_PAIR);
}
$msgnames = array();
if (count($lookups['ms'])>0) {
	$lookuplist = array_map('intval', array_unique($lookups['ms']));
	$query_placeholders = Sanitize::generateQueryPlaceholders($lookuplist);
	$stm = $DBH->prepare("SELECT id,title FROM imas_msgs WHERE id IN ($query_placeholders)");
	$stm->execute(array_values($lookuplist));
	$msgnames = $stm->fetchAll(PDO::FETCH_KEY_PAIR);
}
$emunames = array();
if (count($lookups['emu'])>0 && !isset($studentid)) { // students aren't shown who emulated them
	$lookuplist = array_map('intval', array_unique($lookups['emu']));
	$query_placeholders = Sanitize::generateQueryPlaceholders($lookuplist);
	$stm = $DBH->prepare("SELECT id,FirstName,LastName FROM imas_users WHERE id IN ($query_placeholders)");
	$stm->execute(array_values($lookuplist));
	while ($row = $stm->fetch(PDO::FETCH_ASSOC)) {
		$emunames[$row['id']] = $row['FirstName'] . ' ' . $row['LastName'];
	}
}

echo '<table><thead><tr><th>Date</th><th>Action</th></tr></thead><tbody>';
foreach ($actions as $action) {
	if ($action['type'] !== 'assess') {
		$info = $action['info'] ?? '';
		if ($action['type'] == 'linkedlink') {
			// rectrack.php appends ::timestamp when the student leaves the page
			$info = preg_replace('/(::\d{10})+$/', '', $info);
		}
		// info is url, optionally followed by ::link text (which may itself contain ::)
		$linkparts = explode('::', $info, 2);
		$linkurl = $linkparts[0];
		$href = Sanitize::url($linkurl);
		if (isset($linkparts[1])) {
			$thelink = '<a href="'.$href.'" target="_blank" rel="noopener">'.Sanitize::encodeStringForDisplay($linkparts[1]).'</a>';
		} else {
			$thelink = $href;
		}
	}
	$actionmsg = '';
	switch ($action['type']) {
	case 'inlinetext':
		$actionmsg =  'In inline text item '.Sanitize::encodeStringForDisplay($innames[$action['typeid']] ?? '(deleted)').', clicked link to '.$thelink;
		break;
	case 'linkedsum':
		$actionmsg =  'From linked item '.Sanitize::encodeStringForDisplay($linames[$action['typeid']] ?? '(deleted)').' summary, clicked link to '.$thelink;
		break;
	case 'linkedlink':
		if ($linkurl==$action['typeid'] ||(strpos($href,'showlinkedtext')!==false && strpos($href,'id='.$action['typeid'])!==false)) {
			$actionmsg =  'Opened linked text item '.Sanitize::encodeStringForDisplay($linames[$action['typeid']] ?? '(deleted)');
		} else {
			$actionmsg =  'Clicked linked item <a target="_blank" rel="noopener" href="'.$href.'">'.Sanitize::encodeStringForDisplay($linames[$action['typeid']] ?? '(deleted)').'</a>';
		}
		break;
	case 'linkedintext':
		$actionmsg =  'In linked text '.Sanitize::encodeStringForDisplay($linames[$action['typeid']] ?? '(deleted)').', clicked link to '.$thelink;
		break;
	case 'linkedviacal':
		if ($linkurl==$action['typeid'] ||(strpos($href,'showlinkedtext')!==false && strpos($href,'id='.$action['typeid'])!==false)) {
			$actionmsg =  'Via calendar, opened linked text item '.Sanitize::encodeStringForDisplay($linames[$action['typeid']] ?? '(deleted)');
		} else {
			$actionmsg =  'Via calendar, clicked linked item <a target="_blank" rel="noopener" href="'.$href.'">'.Sanitize::encodeStringForDisplay($linames[$action['typeid']] ?? '(deleted)').'</a>';
		}
		break;
	case 'extref':
		$parts = explode('::', $action['info'], 2); // info, button text
		$p = explode(': ', $parts[0], 2);
		$btntext = trim($parts[1] ?? '');
		if ($btntext === '' || $btntext === 'undefined') { // recclick called without text
			$btntext = 'link';
		}
		$label = isset($p[1]) ? $p[0] : $btntext;
		$url = $p[1] ?? $p[0];
		$actionmsg =  'In assessment '.Sanitize::encodeStringForDisplay($exnames[$action['typeid']] ?? '(deleted)').', clicked help for <a target="_blank" rel="noopener" href="'.Sanitize::url($url).'">'.Sanitize::encodeStringForDisplay($label).'</a>';
		break;
	case 'assessintro':
		$actionmsg =  'In assessment '.Sanitize::encodeStringForDisplay($asnames[$action['typeid']] ?? '(deleted)').' intro, clicked link to '.$thelink;
		break;
	case 'assesssum':
		$actionmsg =  'In assessment '.Sanitize::encodeStringForDisplay($asnames[$action['typeid']] ?? '(deleted)').' summary, clicked link to '.$thelink;
		break;
	case 'assess':
		$actionmsg =  'Started/resumed assessment '.Sanitize::encodeStringForDisplay($asnames[$action['typeid']] ?? '(deleted)');
		if ($action['info'] !== '') {
			// info is IP identifier, optionally followed by :attempt number
			$infoparts = explode(':', $action['info']);
			$actionmsg .= ' <span class=small>(from ' . Sanitize::encodeStringForDisplay($infoparts[0]);
			if (isset($infoparts[1])) {
				$actionmsg .= ', ' . sprintf(_('attempt %d'), $infoparts[1]);
			}
			$actionmsg .= ')</span>';
		}
		break;
    case 'assessreview':
    case 'assessreviewub':
		$actionmsg =  'Opened in review mode assessment '.Sanitize::encodeStringForDisplay($asnames[$action['typeid']] ?? '(deleted)');
		break;
	case 'viewallfb':
		$actionmsg =  'Viewed feedback for all items via gradebook';
		break;
	case 'gbviewfb':
		$actionmsg =  'Viewed feedback for assessment '.Sanitize::encodeStringForDisplay($asnames[$action['typeid']] ?? '(deleted)');
		break;
	case 'liviewfb':
		$actionmsg =  'Viewed feedback for external assignment '.Sanitize::encodeStringForDisplay($linames[$action['typeid']] ?? '(deleted)');
		break;
	case 'ogviewfb':
		$actionmsg =  'Viewed feedback for offline grade '.Sanitize::encodeStringForDisplay($ognames[$action['typeid']] ?? '(deleted)');
		break;
	case 'foviewfb':
		$actionmsg =  'Viewed feedback via gradebook for forum posts in '.Sanitize::encodeStringForDisplay($forumnames[$action['typeid']] ?? '(deleted)');	
		break;
	case 'gbviewassess':
	case 'gbviewsafe':
	case 'gbviewasid':
		$actionmsg =  'Viewed in gradebook assessment '.Sanitize::encodeStringForDisplay($asnames[$action['typeid']] ?? '(deleted)');
		break;
	case 'assesslti':
		$actionmsg =  'Opened assessment '.Sanitize::encodeStringForDisplay($asnames[$action['typeid']] ?? '(deleted)').' via LTI';
		break;
	case 'assessviacal':
		$actionmsg =  'Via calendar, opened assessment '.Sanitize::encodeStringForDisplay($asnames[$action['typeid']] ?? '(deleted)');
		break;
	case 'wiki':
		$actionmsg =  'Opened wiki '.Sanitize::encodeStringForDisplay($winames[$action['typeid']] ?? '(deleted)');
		break;
	case 'wikiintext':
		$actionmsg =  'In wiki '.Sanitize::encodeStringForDisplay($winames[$action['typeid']] ?? '(deleted)').', clicked link to '.$thelink;
		break;
	case 'forumpost':
		if (!preg_match('/^\d+(;|$)/', $action['info'] ?? '')) { break; } // skip malformed
		$forumid = explode(';',$action['info'])[0];
		$actionmsg =  'New post <a target="_blank" rel="noopener" href="../forums/posts.php?cid='.$cid.'&forum='.Sanitize::encodeUrlParam($forumid).'&thread='.Sanitize::encodeUrlParam($action['typeid']).'">'.Sanitize::encodeStringForDisplay($fpnames[$action['typeid']] ?? '(deleted)').'</a> in forum '.Sanitize::encodeStringForDisplay($forumnames[$forumid] ?? '(deleted)');
		break;
	case 'forumreply':
		if (!preg_match('/^\d+;\d+$/', $action['info'] ?? '')) { break; } // skip malformed
		list($forumid, $threadid) = explode(';',$action['info']);
		$actionmsg =  'New reply <a target="_blank" rel="noopener" href="../forums/posts.php?cid='.$cid.'&forum='.Sanitize::encodeUrlParam($forumid).'&thread='.Sanitize::encodeUrlParam($threadid).'">'.Sanitize::encodeStringForDisplay($fpnames[$action['typeid']] ?? '(deleted)').'</a> in forum '.Sanitize::encodeStringForDisplay($forumnames[$forumid] ?? '(deleted)');
		break;
	case 'forummod':
		if (!preg_match('/^\d+;\d+$/', $action['info'] ?? '')) { break; } // skip malformed
		list($forumid, $threadid) = explode(';',$action['info']);
		$actionmsg =  'Modified post/reply <a target="_blank" rel="noopener" href="../forums/posts.php?cid='.$cid.'&forum='.Sanitize::encodeUrlParam($forumid).'&thread='.Sanitize::encodeUrlParam($threadid).'">'.Sanitize::encodeStringForDisplay($fpnames[$action['typeid']] ?? '(deleted)').'</a> in forum '.Sanitize::encodeStringForDisplay($forumnames[$forumid] ?? '(deleted)');
		break;
	case 'drill':
		$actionmsg =  'Opened Drill '.Sanitize::encodeStringForDisplay($drnames[$action['typeid']] ?? '(deleted)');
		break;
	case 'msgview':
		$actionmsg =  'Viewed Message '.Sanitize::encodeStringForDisplay($msgnames[$action['typeid']] ?? '(deleted)');
		break;
	default:
		if (isset($_GET['showall'])) {
			$actionmsg = 'Type: '.Sanitize::encodeStringForDisplay($action['type']).'. Type ID: '.Sanitize::encodeStringForDisplay($action['typeid']).'. Info: '.Sanitize::encodeStringForDisplay($action['info']);
		}
	}
	if ($actionmsg != '' && $action['emulatedby'] > 0) {
		if (isset($studentid)) {
			$emunote = _('emulated');
		} else {
			$emunote = sprintf(_('emulated by %s'), Sanitize::encodeStringForDisplay(
				$emunames[$action['emulatedby']] ?? sprintf(_('user %d'), $action['emulatedby'])));
		}
		$actionmsg .= ' <span class="small">(' . $emunote . ')</span>';
	}
	if ($actionmsg != '') {
		echo '<tr>';
		echo '<td>'.tzdate("l, F j, Y, g:i a",$action['viewtime']).'</td>';
		echo '<td>', $actionmsg, '</td>';
		echo '</tr>';
	}
}
echo '</tbody></table>';

echo '<p></p><p class="small">'._('Note: On "started/resumed assessment" records, the "(from ___)" is an identifier based on the IP address of the student\'s computer. Note that this can change if the student switches from a phone to a laptop, from one computer to another, or even if their wifi connection resets, so don\'t put too much weight on this value changing.').'</p>';
require_once "../footer.php";

?>
