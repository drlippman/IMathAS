<?php
//IMathAS:  Add/remove calendar item
//(c) 2006 David Lippman

/*** master php includes *******/
require_once "../init.php";
require_once "../includes/coursecalendars.php";

/*** pre-html data manipulation, including function code *******/

if (!(isset($teacherid))) {
	echo "You need to log in as a teacher to access this page";
	exit;
} elseif (!(isset($_GET['cid']))) {
	echo "You need to access this page from the link on the course page";
	exit;
}

$cid = Sanitize::courseId($_GET['cid']);
$block = Sanitize::onlyString($_GET['block'] ?? '0');
$totb = (isset($_GET['tb']) && $_GET['tb'] == 't') ? 't' : 'b';
$isremove = isset($_GET['remove']);
$itemid = Sanitize::onlyInt($_GET['id'] ?? 0);
$btf = isset($_GET['btf']) ? '&folder=' . Sanitize::encodeUrlParam($_GET['btf']) : '';
$backurl = $GLOBALS['basesiteurl'] . "/course/course.php?cid=$cid$btf";

if ($isremove) {
	$stm = $DBH->prepare("SELECT id FROM imas_items WHERE id=:id AND courseid=:courseid AND itemtype='Calendar'");
	$stm->execute(array(':id'=>$itemid, ':courseid'=>$cid));
	if ($stm->fetchColumn(0) === false) {
		echo _("Invalid ID");
		exit;
	}
}

// Changes are only made on POST, so the CSRF protection applies.
// A GET shows a confirmation form.
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
	$pagetitle = $isremove ? _('Delete Calendar') : _('Add Calendar');
	$curBreadcrumb = "$breadcrumbbase <a href=\"course.php?cid=$cid\">".Sanitize::encodeStringForDisplay($coursename)."</a> ";
	$curBreadcrumb .= " &gt; " . $pagetitle;
	$formaction = "addcalendar.php?cid=$cid&block=" . Sanitize::encodeUrlParam($block) . "&tb=$totb";
	if ($isremove) {
		$formaction .= "&id=$itemid&remove=really";
	}
	if (isset($_GET['btf'])) {
		$formaction .= "&btf=" . Sanitize::encodeUrlParam($_GET['btf']);
	}
	require_once "../header.php";
	echo '<div class=breadcrumb>' . $curBreadcrumb . '</div>';
	echo '<h1>' . $pagetitle . '</h1>';
	if (!$isremove && displayPageHasCalendar($cid, $block)) {
		echo '<p>' . _('This page already has a calendar. Only one calendar can be displayed on a page.') . '</p>';
		echo '<p><a href="' . Sanitize::url($backurl) . '">' . _('Return to course page') . '</a></p>';
	} else {
		echo '<form method="POST" action="' . Sanitize::encodeStringForDisplay($formaction) . '">';
		if ($isremove) {
			echo '<p>' . _('Are you SURE you want to delete this calendar? Calendar events will not be deleted.') . '</p>';
			echo '<p><button type=submit>' . _('Yes, Delete') . '</button> ';
		} else {
			echo '<p>' . _('Add a calendar to this page?') . '</p>';
			echo '<p><button type=submit class="primary">' . _('Add Calendar') . '</button> ';
		}
		echo '<input type=button value="' . _('Nevermind') . '" class="secondarybtn" onClick="window.location=\'course.php?cid=' . $cid . '\'">';
		echo '</p></form>';
	}
	require_once "../footer.php";
	exit;
}

if ($isremove) {
	require_once "delitembyid.php";
	$DBH->beginTransaction();
	delitembyid($itemid);
	removeItemFromItemorder($cid,$itemid,$block);
	$DBH->commit();
} else {
	$DBH->beginTransaction();
	$stm = $DBH->prepare("SELECT itemorder FROM imas_courses WHERE id=:id FOR UPDATE");
	$stm->execute(array(':id'=>$cid));
	$items = unserialize($stm->fetchColumn(0));
	if (!is_array($items)) {
		$items = array();
	}
	// only one calendar can display per page
	if (displayPageHasCalendar($cid, $block, $items)) {
		$DBH->rollBack();
		header('Location: ' . $backurl);
		exit;
	}
	$stm = $DBH->prepare("INSERT INTO imas_items (courseid,itemtype) VALUES (:courseid, 'Calendar')");
	$stm->execute(array(':courseid'=>$cid));
	$itemid = $DBH->lastInsertId();

	$blocktree = explode('-',$block);
	$sub =& $items;
	for ($i=1;$i<count($blocktree);$i++) {
		$bidx = Sanitize::onlyInt($blocktree[$i]) - 1;
		if (!isset($sub[$bidx]) || !is_array($sub[$bidx]) || !isset($sub[$bidx]['items']) || !is_array($sub[$bidx]['items'])) {
			break;
		}
		$sub =& $sub[$bidx]['items']; //-1 to adjust for 1-indexing
	}
	if ($totb=='t') {
		array_unshift($sub,$itemid);
	} else {
		$sub[] = $itemid;
	}
	$itemorder = serialize($items);
	$stm = $DBH->prepare("UPDATE imas_courses SET itemorder=:itemorder WHERE id=:id");
	$stm->execute(array(':itemorder'=>$itemorder, ':id'=>$cid));
	$DBH->commit();
}
header('Location: ' . $backurl);
exit;
