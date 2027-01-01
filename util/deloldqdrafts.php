<?php
//IMathAS: Delete old or orphaned question drafts and clean up unreferenced draft images
//(c) 2026 David Lippman

/*
To use this, set up a cron job or scheduled web call to run:
  util/deloldqdrafts.php

To use this, define in config.php:
$CFG['cleanup']['authcode']: a string to be passed in query string as authcode=
   unless you plan to run via command line / cron
$CFG['cleanup']['oldqdrafts']:
   a number of days since lastmoddate after which a question draft is deleted (def: 90)
$CFG['cleanup']['oldnewqdrafts']:
   optional separate number of days after which unpublished brand-new/templated
   question drafts (qsetid=0) are deleted (def: same as oldqdrafts)
*/

//boost operation time
@set_time_limit(300);

ini_set("max_execution_time", "300");


require_once "../init_without_validate.php";
require_once "../includes/filehandler.php";
require_once "../includes/questiondrafts.php";

if (php_sapi_name() == "cli") {
	//running command line - no need for auth code
} else if (!isset($CFG['cleanup']['authcode'])) {
	echo 'You need to set $CFG[\'cleanup\'][\'authcode\'] in config.php';
	exit;
} else if (!isset($_GET['authcode']) || $CFG['cleanup']['authcode']!=$_GET['authcode']) {
	echo 'No authcode or invalid authcode provided';
	exit;
}

require_once "../includes/AWSSNSutil.php";

$userid = 0;

$starttime = time();
$batchsize = 500;
if (isset($_GET['batchsize']) && is_numeric($_GET['batchsize'])) {
	$batchsize = Sanitize::onlyInt($_GET['batchsize']);
	if ($batchsize < 1) {
		$batchsize = 500;
	}
}

if (isset($CFG['cleanup']['oldqdrafts'])) {
	$olddays = max(1, intval($CFG['cleanup']['oldqdrafts']));
} else {
	$olddays = 90;
}
if (isset($CFG['cleanup']['oldnewqdrafts'])) {
	$oldnewdays = max(1, intval($CFG['cleanup']['oldnewqdrafts']));
} else {
	$oldnewdays = $olddays;
}

$editcutoff = $starttime - $olddays * 24 * 60 * 60;
$newcutoff = $starttime - $oldnewdays * 24 * 60 * 60;

// Select stale drafts, plus any drafts whose owner or parent question no longer exists
$query = "SELECT d.id, d.draftdata
	FROM imas_question_drafts AS d
	LEFT JOIN imas_users AS u ON u.id = d.userid
	LEFT JOIN imas_questionset AS q ON q.id = d.qsetid AND d.qsetid > 0
	WHERE (d.qsetid = 0 AND d.lastmoddate < :newcutoff)
	   OR (d.qsetid > 0 AND d.lastmoddate < :editcutoff)
	   OR u.id IS NULL
	   OR (d.qsetid > 0 AND q.id IS NULL)
	ORDER BY d.lastmoddate ASC
	LIMIT $batchsize";
$stm = $DBH->prepare($query);
$stm->execute(array(
	':newcutoff' => $newcutoff,
	':editcutoff' => $editcutoff
));

$draftIds = array();
$candidateFiles = array();
while ($row = $stm->fetch(PDO::FETCH_ASSOC)) {
	$draftIds[] = (int) $row['id'];
	$hydrated = qdraft_hydrate($row);
	foreach (qdraft_collect_candidate_files($hydrated) as $fn) {
		$candidateFiles[] = $fn;
	}
}

$imgDeleted = 0;
if (count($draftIds) > 0) {
	$ph = Sanitize::generateQueryPlaceholders($draftIds);
	$stmDel = $DBH->prepare("DELETE FROM imas_question_drafts WHERE id IN ($ph)");
	$stmDel->execute($draftIds);

	if (count($candidateFiles) > 0) {
		$imgDeleted = qdraft_cleanup_unused_files($DBH, $candidateFiles, 0);
	}
}

$n = count($draftIds);
$timespent = time() - $starttime;
echo "DONE w $n ($imgDeleted images) in $timespent";
?>
