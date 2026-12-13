<?php
//IMathAS:  View content tracking logs
//(c) 2013 David Lippman

require_once "../init.php";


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
$userrow = $stm->fetch(PDO::FETCH_NUM);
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
echo '<h2>Activity Log for <span class="pii-full-name">'.Sanitize::encodeStringForDisplay($userrow[0]).', '.Sanitize::encodeStringForDisplay($userrow[1]).'</span></h2>';


$actions = array();
$lookups = array('as'=>[], 'in'=>[], 'li'=>[], 'ex'=>[], 'wi'=>[], 'fo'=>[], 'forums'=>[], 'dr'=>array(), 'og'=>[], 'ms'=>[]);
$stm = $DBH->prepare("SELECT type,typeid,viewtime,info FROM imas_content_track WHERE userid=:userid AND courseid=:courseid");
$stm->execute(array(':userid'=>$uid, ':courseid'=>$cid));
while ($row = $stm->fetch(PDO::FETCH_NUM)) {
	$actions[] = $row;
	$t = substr($row[0],0,2);
    if ($t == 'gb') {
        $t = 'as'; // gradebook view, need to look up assess
    }
    if ($row[0] == 'foviewfb') {
        $t = 'forums'; // typeid is a forum id, not a post id
    }
	$lookups[$t][] = intval($row[1]);
	if ($t=='fo') {
		$ip = explode(';',$row[3]);
		$lookups['forums'][] = $ip[0];
	}
}
//sort by viewtime desc
usort($actions, function ($a,$b) { 
	return $b[2] <=> $a[2];
});
$asnames = array();
if (count($lookups['as'])>0) {
	$lookuplist = array_map('intval', array_unique($lookups['as']));
	$query_placeholders = Sanitize::generateQueryPlaceholders($lookuplist);
	$stm = $DBH->prepare("SELECT id,name FROM imas_assessments WHERE id IN ($query_placeholders)");
	$stm->execute(array_values($lookuplist));
	while ($row = $stm->fetch(PDO::FETCH_NUM)) {
		$asnames[$row[0]] = $row[1];
	}
}
$innames = array();
if (count($lookups['in'])>0) {
	$lookuplist = array_map('intval', array_unique($lookups['in']));
	$query_placeholders = Sanitize::generateQueryPlaceholders($lookuplist);
	$stm = $DBH->prepare("SELECT id,title FROM imas_inlinetext WHERE id IN ($query_placeholders)");
	$stm->execute(array_values($lookuplist));
	while ($row = $stm->fetch(PDO::FETCH_NUM)) {
		$innames[$row[0]] = $row[1];
	}
}
$linames = array();
if (count($lookups['li'])>0) {
	$lookuplist = array_map('intval', array_unique($lookups['li']));
	$query_placeholders = Sanitize::generateQueryPlaceholders($lookuplist);
	$stm = $DBH->prepare("SELECT id,title FROM imas_linkedtext WHERE id IN ($query_placeholders)");
	$stm->execute(array_values($lookuplist));
	while ($row = $stm->fetch(PDO::FETCH_NUM)) {
		$linames[$row[0]] = $row[1];
	}
}
$winames = array();
if (count($lookups['wi'])>0) {
	$lookuplist = array_map('intval', array_unique($lookups['wi']));
	$query_placeholders = Sanitize::generateQueryPlaceholders($lookuplist);
	$stm = $DBH->prepare("SELECT id,name FROM imas_wikis WHERE id IN ($query_placeholders)");
	$stm->execute(array_values($lookuplist));
	while ($row = $stm->fetch(PDO::FETCH_NUM)) {
		$winames[$row[0]] = $row[1];
	}
}
$exnames = array();
if (count($lookups['ex'])>0) {
	$lookuplist = array_map('intval', array_unique($lookups['ex']));
	$query_placeholders = Sanitize::generateQueryPlaceholders($lookuplist);
	$stm = $DBH->prepare("SELECT iq.id,ia.name FROM imas_questions AS iq JOIN imas_assessments AS ia ON iq.assessmentid=ia.id WHERE iq.id IN ($query_placeholders)");
	$stm->execute(array_values($lookuplist));
	while ($row = $stm->fetch(PDO::FETCH_NUM)) {
		$exnames[$row[0]] = $row[1];
	}
}
$fpnames = array();
if (count($lookups['fo'])>0) {
	$lookuplist = array_map('intval', array_unique($lookups['fo']));
	$query_placeholders = Sanitize::generateQueryPlaceholders($lookuplist);
	$stm = $DBH->prepare("SELECT id,subject FROM imas_forum_posts WHERE id IN ($query_placeholders)");
	$stm->execute(array_values($lookuplist));
	while ($row = $stm->fetch(PDO::FETCH_NUM)) {
		$fpnames[$row[0]] = $row[1];
	}
}
$forumnames = array();
if (count($lookups['forums'])>0) {
	$lookuplist = array_map('intval', array_unique($lookups['forums']));
	$query_placeholders = Sanitize::generateQueryPlaceholders($lookuplist);
	$stm = $DBH->prepare("SELECT id,name FROM imas_forums WHERE id IN ($query_placeholders)");
	$stm->execute(array_values($lookuplist));
	while ($row = $stm->fetch(PDO::FETCH_NUM)) {
		$forumnames[$row[0]] = $row[1];
	}
}
$drnames = array();
if (count($lookups['dr'])>0) {
	$lookuplist = array_map('intval', array_unique($lookups['dr']));
	$query_placeholders = Sanitize::generateQueryPlaceholders($lookuplist);
	$stm = $DBH->prepare("SELECT id,name FROM imas_drillassess WHERE id IN ($query_placeholders)");
	$stm->execute(array_values($lookuplist));
	while ($row = $stm->fetch(PDO::FETCH_NUM)) {
		$drnames[$row[0]] = $row[1];
	}
}
$ognames = array();
if (count($lookups['og'])>0) {
	$lookuplist = array_map('intval', array_unique($lookups['og']));
	$query_placeholders = Sanitize::generateQueryPlaceholders($lookuplist);
	$stm = $DBH->prepare("SELECT id,name FROM imas_gbitems WHERE id IN ($query_placeholders)");
	$stm->execute(array_values($lookuplist));
	while ($row = $stm->fetch(PDO::FETCH_NUM)) {
		$ognames[$row[0]] = $row[1];
	}
}
$msgnames = array();
if (count($lookups['ms'])>0) {
	$lookuplist = array_map('intval', array_unique($lookups['ms']));
	$query_placeholders = Sanitize::generateQueryPlaceholders($lookuplist);
	$stm = $DBH->prepare("SELECT id,title FROM imas_msgs WHERE id IN ($query_placeholders)");
	$stm->execute(array_values($lookuplist));
	while ($row = $stm->fetch(PDO::FETCH_NUM)) {
		$msgnames[$row[0]] = $row[1];
	}
}

echo '<table><thead><tr><th>Date</th><th>Action</th></tr></thead><tbody>';
foreach ($actions as $r) {
	if ($r[0] !== 'assess') {
		$info = $r[3] ?? '';
		if ($r[0] == 'linkedlink') {
			// rectrack.php appends ::timestamp when the student leaves the page
			$info = preg_replace('/(::\d{10})+$/', '', $info);
		}
		$r3pts = explode('::', $info, 2); // link text may itself contain ::
		if (count($r3pts)==2) {
			$thelink = '<a href="'.Sanitize::url($r3pts[0]).'" target="_blank">'.Sanitize::encodeStringForDisplay($r3pts[1]).'</a>';
			$href = Sanitize::url($r3pts[0]);
		} else {
			$thelink = Sanitize::url($info);
			$href = Sanitize::url($info);
		}
	}
	$actionmsg = '';
	switch ($r[0]) {
	case 'inlinetext':
		$actionmsg =  'In inline text item '.Sanitize::encodeStringForDisplay($innames[$r[1]] ?? '(deleted)').', clicked link to '.$thelink;
		break;
	case 'linkedsum':
		$actionmsg =  'From linked item '.Sanitize::encodeStringForDisplay($linames[$r[1]] ?? '(deleted)').' summary, clicked link to '.$thelink;
		break;
	case 'linkedlink':
		if ($r3pts[0]==$r[1] ||(strpos($href,'showlinkedtext')!==false && strpos($href,'id='.$r[1])!==false)) {
			$actionmsg =  'Opened linked text item '.Sanitize::encodeStringForDisplay($linames[$r[1]] ?? '(deleted)');
		} else {
			$actionmsg =  'Clicked linked item <a target="_blank" href="'.$href.'">'.Sanitize::encodeStringForDisplay($linames[$r[1]] ?? '(deleted)').'</a>';
		}
		break;
	case 'linkedintext':
		$actionmsg =  'In linked text '.Sanitize::encodeStringForDisplay($linames[$r[1]] ?? '(deleted)').', clicked link to '.$thelink;
		break;
	case 'linkedviacal':
		if ($r3pts[0]==$r[1] ||(strpos($href,'showlinkedtext')!==false && strpos($href,'id='.$r[1])!==false)) {
			$actionmsg =  'Via calendar, opened linked text item '.Sanitize::encodeStringForDisplay($linames[$r[1]] ?? '(deleted)');
		} else {
			$actionmsg =  'Via calendar, clicked linked item <a target="_blank" href="'.$href.'">'.Sanitize::encodeStringForDisplay($linames[$r[1]] ?? '(deleted)').'</a>';
		}
		break;
	case 'extref':
		$parts = explode('::', $r[3], 2); // info, button text
		$p = explode(': ', $parts[0], 2);
		$btntext = trim($parts[1] ?? '');
		if ($btntext === '' || $btntext === 'undefined') { // recclick called without text
			$btntext = 'link';
		}
		$label = isset($p[1]) ? $p[0] : $btntext;
		$url = $p[1] ?? $p[0];
		$actionmsg =  'In assessment '.Sanitize::encodeStringForDisplay($exnames[$r[1]] ?? '(deleted)').', clicked help for <a target="_blank" href="'.Sanitize::url($url).'">'.Sanitize::encodeStringForDisplay($label).'</a>';
		break;
	case 'assessintro':
		$actionmsg =  'In assessment '.Sanitize::encodeStringForDisplay($asnames[$r[1]] ?? '(deleted)').' intro, clicked link to '.$thelink;
		break;
	case 'assesssum':
		$actionmsg =  'In assessment '.Sanitize::encodeStringForDisplay($asnames[$r[1]] ?? '(deleted)').' summary, clicked link to '.$thelink;
		break;
	case 'assess':
		$actionmsg =  'Started/resumed assessment '.Sanitize::encodeStringForDisplay($asnames[$r[1]] ?? '(deleted)');
		if ($r[3] !== '') {
			// info is IP identifier, optionally followed by :attempt number
			$infoparts = explode(':', $r[3]);
			$actionmsg .= ' <span class=small>(from ' . Sanitize::encodeStringForDisplay($infoparts[0]);
			if (isset($infoparts[1])) {
				$actionmsg .= ', ' . sprintf(_('attempt %d'), $infoparts[1]);
			}
			$actionmsg .= ')</span>';
		}
		break;
    case 'assessreview':
    case 'assessreviewub':
		$actionmsg =  'Opened in review mode assessment '.Sanitize::encodeStringForDisplay($asnames[$r[1]] ?? '(deleted)');
		break;
	case 'viewallfb':
		$actionmsg =  'Viewed feedback for all items via gradebook';
		break;
	case 'gbviewfb':
		$actionmsg =  'Viewed feedback for assessment '.Sanitize::encodeStringForDisplay($asnames[$r[1]] ?? '(deleted)');
		break;
	case 'liviewfb':
		$actionmsg =  'Viewed feedback for external assignment '.Sanitize::encodeStringForDisplay($linames[$r[1]] ?? '(deleted)');
		break;
	case 'ogviewfb':
		$actionmsg =  'Viewed feedback for offline grade '.Sanitize::encodeStringForDisplay($ognames[$r[1]] ?? '(deleted)');
		break;
	case 'foviewfb':
		$actionmsg =  'Viewed feedback via gradebook for forum posts in '.Sanitize::encodeStringForDisplay($forumnames[$r[1]] ?? '(deleted)');	
		break;
	case 'gbviewassess':
	case 'gbviewsafe':
	case 'gbviewasid':
		$actionmsg =  'Viewed in gradebook assessment '.Sanitize::encodeStringForDisplay($asnames[$r[1]] ?? '(deleted)');
		break;
	case 'assesslti':
		$actionmsg =  'Opened assessment '.Sanitize::encodeStringForDisplay($asnames[$r[1]] ?? '(deleted)').' via LTI';
		break;
	case 'assessviacal':
		$actionmsg =  'Via calendar, opened assessment '.Sanitize::encodeStringForDisplay($asnames[$r[1]] ?? '(deleted)');
		break;
	case 'wiki':
		$actionmsg =  'Opened wiki '.Sanitize::encodeStringForDisplay($winames[$r[1]] ?? '(deleted)');
		break;
	case 'wikiintext':
		$actionmsg =  'In wiki '.Sanitize::encodeStringForDisplay($winames[$r[1]] ?? '(deleted)').', clicked link to '.$thelink;
		break;
	case 'forumpost':
		if (!preg_match('/^\d+(;|$)/', $r[3] ?? '')) { break; } // skip malformed
		$fp = explode(';',$r[3]);
		$actionmsg =  'New post <a target="_blank" href="../forums/posts.php?cid='.$cid.'&forum='.Sanitize::encodeUrlParam($fp[0]).'&thread='.Sanitize::encodeUrlParam($r[1]).'">'.Sanitize::encodeStringForDisplay($fpnames[$r[1]] ?? '(deleted)').'</a> in forum '.Sanitize::encodeStringForDisplay($forumnames[$fp[0]] ?? '(deleted)');
		break;
	case 'forumreply':
		if (!preg_match('/^\d+;\d+$/', $r[3] ?? '')) { break; } // skip malformed
		$fp = explode(';',$r[3]);
		$actionmsg =  'New reply <a target="_blank" href="../forums/posts.php?cid='.$cid.'&forum='.Sanitize::encodeUrlParam($fp[0]).'&thread='.Sanitize::encodeUrlParam($fp[1]).'">'.Sanitize::encodeStringForDisplay($fpnames[$r[1]] ?? '(deleted)').'</a> in forum '.Sanitize::encodeStringForDisplay($forumnames[$fp[0]] ?? '(deleted)');
		break;
	case 'forummod':
		if (!preg_match('/^\d+;\d+$/', $r[3] ?? '')) { break; } // skip malformed
		$fp = explode(';',$r[3]);
		$actionmsg =  'Modified post/reply <a target="_blank" href="../forums/posts.php?cid='.$cid.'&forum='.Sanitize::encodeUrlParam($fp[0]).'&thread='.Sanitize::encodeUrlParam($fp[1]).'">'.Sanitize::encodeStringForDisplay($fpnames[$r[1]] ?? '(deleted)').'</a> in forum '.Sanitize::encodeStringForDisplay($forumnames[$fp[0]] ?? '(deleted)');
		break;
	case 'drill':
		$actionmsg =  'Opened Drill '.Sanitize::encodeStringForDisplay($drnames[$r[1]] ?? '(deleted)');
		break;
	case 'msgview':
		$actionmsg =  'Viewed Message '.Sanitize::encodeStringForDisplay($msgnames[$r[1]] ?? '(deleted)');
		break;
	default:
		if (isset($_GET['showall'])) {
			$actionmsg = 'Type: '.Sanitize::encodeStringForDisplay($r[0]).'. Type ID: '.Sanitize::encodeStringForDisplay($r[1]).'. Info: '.Sanitize::encodeStringForDisplay($r[3]);
		}
	}
	if ($actionmsg != '') {
		echo '<tr>';
		echo '<td>'.tzdate("l, F j, Y, g:i a",$r[2]).'</td>';
		echo '<td>', $actionmsg, '</td>';
		echo '</tr>';
	}
}
echo '</tbody></table>';

echo '<p></p><p class="small">'._('Note: On "started/resumed assessment" records, the "(from ___)" is an identifier based on the IP address of the student\'s computer. Note that this can change if the student switches from a phone to a laptop, from one computer to another, or even if their wifi connection resets, so don\'t put too much weight on this value changing.').'</p>';
require_once "../footer.php";

?>
