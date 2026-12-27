<?php
//IMathAS: Repair a course's item order
//Removes broken entries from imas_courses.itemorder, recovers items that
//are missing from it, and renumbers block ids.

require_once "../init.php";

$cid = Sanitize::courseId($_GET['cid'] ?? 0);
if ($myrights === 100 && isset($_POST['cid'])) {
	$cid = intval($_POST['cid']);
}

// validate.php sets $teacherid for course teachers, and for admins and
// group admins who have access to the course
if (empty($cid) || (!isset($teacherid) && $myrights < 100)) {
	echo _('You need to access this page as a teacher of the course');
	exit;
}

$pagetitle = _('Repair Course Item Order');
if ($myrights === 100) {
	$curBreadcrumb = "$breadcrumbbase <a href=\"../util/utils.php\">" .
		_('Utilities') . "</a> &gt; " . $pagetitle;
} else {
	$curBreadcrumb = "$breadcrumbbase <a href=\"../course/course.php?cid=$cid\">" .
		Sanitize::encodeStringForDisplay($coursename) . "</a> &gt; " . $pagetitle;
}

if (($_POST['repair'] ?? '') !== 'confirm') {
	require_once "../header.php";
	echo '<div class=breadcrumb>' . $curBreadcrumb . '</div>';
	echo '<h1>' . $pagetitle . '</h1>';
	echo '<p>' . _('Course') . ': ' . (isset($teacherid) ? $coursename : $cid) . '</p>';
	echo '<p>' . _('This will check the course page layout for problems and repair it. Specifically, it will:') . '</p>';
	echo '<ul>';
	echo '<li>' . _('Remove broken or empty entries in the course layout, including damaged blocks that cannot be displayed.') . '</li>';
	echo '<li>' . _('Remove references to items that no longer exist.') . '</li>';
	echo '<li>' . _('Find any items in the course that are missing from the course page, and put them in a new hidden block named "Recovered items".') . '</li>';
	echo '<li>' . _('Renumber (internally) all blocks. Students\' expanded/collapsed block settings may be reset.') . '</li>';
	echo '</ul>';
	echo '<p>' . _('No assessments, forums, or other items are deleted.') . '</p>';
	echo '<form method="post" action="rescuecourse.php?cid=' . $cid . '">';
	echo '<p><button type="submit" name="repair" value="confirm">' . _('Continue') . '</button> ';
	echo '<button type="button" class="secondarybtn" onclick="window.location=\'../course/course.php?cid=' . $cid . '\'">' . _('Cancel') . '</button></p>';
	echo '</form>';
	require_once "../footer.php";
	exit;
}

$stm = $DBH->prepare("SELECT itemorder,blockcnt FROM imas_courses WHERE id=:id");
$stm->execute(array(':id'=>$cid));
$row = $stm->fetch(PDO::FETCH_NUM);
if ($row === false) {
	echo _('Course not found');
	exit;
}
list($itemorder, $blockcnt) = $row;
$items = unserialize($itemorder);
if (!is_array($items)) {$items = array();}

$allitems = array();
$stm = $DBH->prepare("SELECT id FROM imas_items WHERE courseid=:courseid");
$stm->execute(array(':courseid'=>$cid));
while ($row = $stm->fetch(PDO::FETCH_NUM)) {
	$allitems[] = $row[0];
}

$itemsfnd = array();
$removedblocks = 0;
$removeditems = 0;
function fixsub(&$items) {
	global $allitems,$itemsfnd,$removedblocks,$removeditems;
	foreach($items as $k=>$item) {
		if ($item==null) {
			unset($items[$k]);
		} else if (is_array($item)) {
			if (!isset($item['items']) || !is_array($item['items'])) {
				unset($items[$k]);
				$removedblocks++;
			} else if (count($item['items'])>0) {
				fixsub($items[$k]['items']);
			}
		} else {
			if ($item==null || $item=='') {
				unset($items[$k]);
			} else if (!in_array($item,$allitems)) {
				unset($items[$k]);
				$removeditems++;
			} else {
				$itemsfnd[] = $item;
			}
		}
	}
	$items = array_values($items);
}
fixsub($items);

$recovereditems = array();

foreach ($allitems as $item) {
	if (!in_array($item,$itemsfnd)) {
		$recovereditems[] = $item;
	}
}

if (count($recovereditems)>0) {
	$block = array();
	$block['name'] = "Recovered items";
	$block['id'] = $blockcnt;
	$block['startdate'] = 0;
	$block['enddate'] = 2000000000;
	$block['avail'] = 0;
	$block['SH'] = "HO";
	$block['colors'] = '';
	$block['fixedheight'] = 0;
	$block['public'] = 0;
	$block['innav'] = 0;
	$block['grouplimit'] = array();
	$block['items'] = $recovereditems;
	array_push($items,$block);
}

$blockcnt = 1;

function fixblocks(&$itemlist) {
	global $blockcnt;
	foreach ($itemlist as $k=>$v) {
		if (is_array($v)) { //is block
			$itemlist[$k]['id'] = $blockcnt;
			$blockcnt++;
			fixblocks($itemlist[$k]['items']);
		}
	}
}

fixblocks($items);

$itemorder = serialize($items);
$stm = $DBH->prepare("UPDATE imas_courses SET itemorder=:itemorder,blockcnt=:blockcnt WHERE id=:id");
$stm->execute(array(':itemorder'=>$itemorder, ':blockcnt'=>$blockcnt, ':id'=>$cid));

require_once "../header.php";
echo '<div class=breadcrumb>' . $curBreadcrumb . '</div>';
echo '<h1>' . $pagetitle . '</h1>';
echo '<p>' . _('Repair complete.') . '</p>';
echo '<ul>';
echo '<li>' . sprintf(_('Damaged blocks removed: %d'), $removedblocks) . '</li>';
echo '<li>' . sprintf(_('References to missing items removed: %d'), $removeditems) . '</li>';
echo '<li>' . sprintf(_('Items recovered into the "Recovered items" block: %d'), count($recovereditems)) . '</li>';
echo '</ul>';
echo '<p><a href="../course/course.php?cid=' . $cid . '">' . _('Return to course page') . '</a></p>';
require_once "../footer.php";
