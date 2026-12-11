<?php
//IMathAS:  Delete a drill assessment
//(c) 2015 David Lippman

/*** master php includes *******/
require_once "../init.php";
require_once "delitembyid.php";

/*** pre-html data manipulation, including function code *******/

//set some page specific variables and counters
$overwriteBody = 0;
$body = "";
$pagetitle = "Delete Drill";
if (!(isset($_GET['cid'])) || !(isset($_GET['block'])) || !(isset($_GET['id']))) { //if the cid is missing go back to the index page
	$overwriteBody = 1;
	$body = "You need to access this page from the link on the course page";
} elseif (!(isset($teacherid))) {  //there is a cid but the user isn't a teacher
	$overwriteBody = 1;
	$body = "You need to log in as a teacher to access this page";
} elseif (!isset($_REQUEST['remove'])) {
	$overwriteBody = 1;
	$body = "You need to access this page from the link on the course page";
} else { // a valid delete request loaded the page
	$cid = Sanitize::courseId($_GET['cid']);
	$block = Sanitize::stripHtmlTags($_GET['block']);
	$daid = Sanitize::onlyInt($_GET['id']);
	$curBreadcrumb = "$breadcrumbbase <a href=\"course.php?cid=$cid\">".Sanitize::encodeStringForDisplay($coursename)."</a> &gt; Delete Drill";

	if (isset($_POST['remove']) && $_POST['remove']=="really") {
		$stm = $DBH->prepare("SELECT id FROM imas_items WHERE typeid=:typeid AND itemtype='Drill' AND courseid=:courseid");
		$stm->execute(array(':typeid'=>$daid, ':courseid'=>$cid));
		$itemid = $stm->fetchColumn(0);
		if ($itemid !== false) {
			$DBH->beginTransaction();

			delitembyid($itemid);
			removeItemFromItemorder($cid, $itemid, $block);

			$DBH->commit();
		}

		$btf = isset($_GET['btf']) ? '&folder=' . Sanitize::encodeUrlParam($_GET['btf']) : '';
		header('Location: ' . $GLOBALS['basesiteurl'] . "/course/course.php?cid=".$cid .$btf. "&r=" . Sanitize::randomQueryStringParam());

		exit;
	} else {
		$stm = $DBH->prepare("SELECT name FROM imas_drillassess WHERE id=:id AND courseid=:cid");
		$stm->execute(array(':id'=>$daid, ':cid'=>$cid));
		$itemname = $stm->fetchColumn(0);
		if ($itemname === false) {
			$overwriteBody = 1;
			$body = _("Invalid ID");
		}
	}
}

/******* begin html output ********/
require_once "../header.php";

/**** post-html data manipulation ******/
// this page has no post-html data manipulation

/***** page body *****/
/***** php display blocks are interspersed throughout the html as needed ****/
if ($overwriteBody==1) {
	echo $body;
} else {
?>
	<div class=breadcrumb><?php echo $curBreadcrumb ?></div>
	<h2><?php echo Sanitize::encodeStringForDisplay($itemname); ?></h2>
	Are you SURE you want to delete this Drill Assessment and all associated student work?
	<form method="POST" action="deletedrillassess.php?cid=<?php echo $cid; ?>&block=<?php echo Sanitize::encodeUrlParam($block) ?>&id=<?php echo $daid; ?>">
	<p>
	<button type=submit name="remove" value="really">Yes, Delete</button>
	<input type=button value="Nevermind" class="secondarybtn" onClick="window.location='course.php?cid=<?php echo $cid; ?>'">
	</p>
	</form>

<?php
}
	require_once "../footer.php";
?>
