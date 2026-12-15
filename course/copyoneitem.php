<?php
//IMathAS:  Copy One Course Item
//(c) 2006 David Lippman

/*** master php includes *******/
require_once "../init.php";
require_once "../includes/copyiteminc.php";
require_once "../includes/htmlutil.php";

if (!isset($teacherid)) {
	echo "You need to log in as a teacher to access this page";
	exit;
}

$cid = Sanitize::courseId($_GET['cid'] ?? 0);
$tocopy = Sanitize::onlyString($_GET['copyid'] ?? '');
$sourcecid = $cid;

if (isset($_GET['backref'])) {
	$backref = '#'.Sanitize::simpleString($_GET['backref']);
} else {
	$backref = '';
}
$btf = isset($_GET['btf']) ? '&folder=' . Sanitize::encodeUrlParam($_GET['btf']) : '';
$returnurl = $GLOBALS['basesiteurl'] . "/course/course.php?cid=$cid$btf$backref";

$stm = $DBH->prepare("SELECT blockcnt,itemorder,dates_by_lti FROM imas_courses WHERE id=:id");
$stm->execute(array(':id'=>$cid));
list($blockcnt, $itemorder, $datesbylti) = $stm->fetch(PDO::FETCH_NUM);
$items = unserialize($itemorder);
if (!is_array($items)) {
	$items = array();
}

// Identify what is being copied, and its current title
$isblock = (strpos($tocopy, '-') !== false);
$origtitle = null; // null means no editable title
$titletable = null;
$titlecol = null;
if ($isblock) {
	$blocktree = explode('-', $tocopy);
	array_shift($blocktree); // leading 0
	$sub = $items;
	$block = null;
	foreach ($blocktree as $i=>$bnum) {
		$bidx = Sanitize::onlyInt($bnum) - 1;
		if (!isset($sub[$bidx]) || !is_array($sub[$bidx])) {
			$block = null;
			break;
		}
		$block = $sub[$bidx];
		$sub = (isset($block['items']) && is_array($block['items'])) ? $block['items'] : array();
	}
	if ($block === null) {
		echo _('Block not found. Please go back and try again');
		exit;
	}
	// block names are stored html-encoded
	$origtitle = html_entity_decode($block['name'], ENT_QUOTES, 'UTF-8');
	$itemtypelabel = _('Block');
} else {
	$stm = $DBH->prepare("SELECT itemtype,typeid FROM imas_items WHERE id=:id AND courseid=:courseid");
	$stm->execute(array(':id'=>$tocopy, ':courseid'=>$cid));
	$row = $stm->fetch(PDO::FETCH_NUM);
	if ($row === false) {
		echo _('Item not found. Please go back and try again');
		exit;
	}
	list($itemtype, $typeid) = $row;
	$titlemap = array(
		'InlineText' => array('imas_inlinetext', 'title', _('Text Item')),
		'LinkedText' => array('imas_linkedtext', 'title', _('Link')),
		'Forum' => array('imas_forums', 'name', _('Forum')),
		'Wiki' => array('imas_wikis', 'name', _('Wiki')),
		'Drill' => array('imas_drillassess', 'name', _('Drill')),
		'Assessment' => array('imas_assessments', 'name', _('Assessment')),
	);
	$itemtypelabel = $itemtype;
	if (isset($titlemap[$itemtype])) {
		list($titletable, $titlecol, $itemtypelabel) = $titlemap[$itemtype];
		$stm = $DBH->prepare("SELECT $titlecol FROM $titletable WHERE id=:id");
		$stm->execute(array(':id'=>$typeid));
		$origtitle = $stm->fetchColumn(0);
		if ($origtitle === false || $origtitle == '##hidden##') {
			// hidden-title text item: keep title as-is
			$origtitle = null;
		}
	}
}

if (isset($_GET['noappend'])) {
	$defaulttitle = $origtitle;
} else {
	$defaulttitle = ($origtitle === null) ? null : $origtitle . ' (Copy)';
}

if (empty($_POST['docopy'])) {
	/******* confirmation page ********/
	$pagetitle = _('Copy Item');
	$curBreadcrumb = "$breadcrumbbase <a href=\"course.php?cid=$cid\">".Sanitize::encodeStringForDisplay($coursename)."</a> &gt; ".$pagetitle;
	require_once "../header.php";

	$actionurl = "copyoneitem.php?cid=$cid&copyid=" . Sanitize::encodeUrlParam($tocopy);
	if (isset($_GET['backref'])) {
		$actionurl .= '&backref=' . Sanitize::encodeUrlParam(Sanitize::simpleString($_GET['backref']));
	}
	$actionurl .= $btf;

	echo '<div class=breadcrumb>' . $curBreadcrumb . '</div>';
	echo '<h1>' . $pagetitle . '</h1>';
	echo '<form method="post" action="' . Sanitize::encodeStringForDisplay($actionurl) . '">';
	echo '<p>' . Sanitize::encodeStringForDisplay($itemtypelabel);
	if ($origtitle !== null) {
		echo ': <strong>' . Sanitize::encodeStringForDisplay($origtitle) . '</strong>';
	}
	echo '</p>';
	if ($defaulttitle !== null) {
		echo '<p><label for="newtitle">' . _('Title for the copy') . '</label>: ';
		echo '<input type="text" size="60" id="newtitle" name="newtitle" required value="' . Sanitize::encodeStringForDisplay($defaulttitle) . '" /></p>';
	}
	if ($isblock) {
		echo '<p><label><input type="checkbox" name="appendinner" value="1" ';
		echo isset($_GET['noappend']) ? '' : 'checked';
		echo ' /> ' . _('Append (Copy) to items in the block') . '</label></p>';
	}
	echo '<p><button type="submit" class="primary" name="docopy" value="1">' . _('Make Copy') . '</button> ';
	echo '<button type="button" class="secondarybtn" onclick="window.location=\'' . Sanitize::encodeStringForJavascript($returnurl) . '\'">' . _('Cancel') . '</button></p>';
	echo '</form>';

	require_once "../footer.php";
	exit;
}

/******* do the copy ********/
$newtitle = null;
if ($defaulttitle !== null) {
	$newtitle = trim(Sanitize::stripHtmlTags($_POST['newtitle'] ?? ''));
	if ($newtitle === '') {
		$newtitle = $defaulttitle;
	}
}
if ($isblock) {
	// append applies to the items within the block
	$_POST['append'] = !empty($_POST['appendinner']) ? " (Copy)" : "";
} else {
	// title is set directly after copying
	$_POST['append'] = "";
}
$_POST['ctc'] = $cid;

$gbcats = array();
$stm = $DBH->prepare("SELECT id FROM imas_gbcats WHERE courseid=:courseid");
$stm->execute(array(':courseid'=>$cid));
while ($row = $stm->fetch(PDO::FETCH_NUM)) {
	$gbcats[$row[0]] = $row[0];
}
$outcomes = array();
$stm = $DBH->prepare("SELECT id FROM imas_outcomes WHERE courseid=:courseid");
$stm->execute(array(':courseid'=>$cid));
while ($row = $stm->fetch(PDO::FETCH_NUM)) {
	$outcomes[$row[0]] = $row[0];
}

$newcopyitemid = null;

function copysubone(&$items,$parent,$copyinside,&$addtoarr) {
	global $blockcnt,$tocopy, $gbcats, $outcomes, $blockidmap, $newtitle, $newcopyitemid;
	foreach ($items as $k=>$item) {
		if (is_array($item)) {
			if (($parent.'-'.($k+1)==$tocopy) || $copyinside) { //copy block
				$newblock = array();
				if (!$copyinside && $newtitle !== null) {
					$newblock['name'] = htmlentities($newtitle);
				} else {
					$newblock['name'] = $item['name'].$_POST['append'];
				}
				$newblock['id'] = $blockcnt;
				$blockcnt++;
				$blockidmap[$item['id']] = $newblock['id'];
				$newblock['startdate'] = $item['startdate'];
				$newblock['enddate'] = $item['enddate'];
				$newblock['avail'] = $item['avail'];
				$newblock['SH'] = $item['SH'];
				$newblock['colors'] = $item['colors'];
				$newblock['fixedheight'] = $item['fixedheight'];
				$newblock['grouplimit'] = $item['grouplimit'];
				$newblock['items'] = array();
				if (count($item['items'])>0) {
					copysubone($items[$k]['items'],$parent.'-'.($k+1),true,$newblock['items']);
				}
				if (!$copyinside) {
					array_splice($items,$k+1,0,array($newblock));
					return 0;
				} else {
					$addtoarr[] = $newblock;
				}
			} else {
				if (count($item['items'])>0) {
					$nothin = array();
					copysubone($items[$k]['items'],$parent.'-'.($k+1),false,$nothin);
				}
			}
		} else {
			if ($item==$tocopy || $copyinside) {
				$newitem = copyitem($item,$gbcats);
				if (!$copyinside) {
					$newcopyitemid = $newitem;
					array_splice($items,$k+1,0,$newitem);
					return 0;
				} else {
					$addtoarr[] = $newitem;
				}
			}
		}
	}
}

$DBH->beginTransaction();

$notimportant = array();
copysubone($items,'0',false,$notimportant);
applyCourseLinkRemap($sourcecid);
copyrubrics();

// set the title of a copied single item
if (!$isblock && $newtitle !== null && !empty($newcopyitemid) && $titletable !== null) {
	$stm = $DBH->prepare("SELECT typeid FROM imas_items WHERE id=:id");
	$stm->execute(array(':id'=>$newcopyitemid));
	$newtypeid = $stm->fetchColumn(0);
	if ($newtypeid !== false) {
		$stm = $DBH->prepare("UPDATE $titletable SET $titlecol=:title WHERE id=:id AND courseid=:courseid");
		$stm->execute(array(':title'=>$newtitle, ':id'=>$newtypeid, ':courseid'=>$cid));
	}
}

$itemorder = serialize($items);
$stm = $DBH->prepare("UPDATE imas_courses SET itemorder=:itemorder,blockcnt=:blockcnt WHERE id=:id");
$stm->execute(array(':itemorder'=>$itemorder, ':blockcnt'=>$blockcnt, ':id'=>$cid));
$DBH->commit();

header('Location: ' . $returnurl);
