<?php
//IMathAS: tag old courses needing course emptying
//(c) 2018 David Lippman

/*
  See runcoursecleanup.php for configuration setup
*/

//boost operation time
@set_time_limit(300);

ini_set("max_execution_time", "300");


require_once "../init_without_validate.php";

if (php_sapi_name() == "cli") { 
	//running command line - no need for auth code
} else if (!isset($CFG['cleanup']['authcode'])) {
	echo 'You need to set $CFG[\'cleanup\'][\'authcode\'] in config.php';
	exit;
} else if (!isset($_GET['authcode']) || $CFG['cleanup']['authcode']!=$_GET['authcode']) {
	echo 'No authcode or invalid authcode provided';
	exit;
}

if (isset($_SERVER['HTTP_X_AMZ_SNS_MESSAGE_TYPE'])) {
	require_once "../includes/AWSSNSutil.php";
	respondOK(); //send 200 response now
}
$now = time();
$old = 24*60*60*(isset($CFG['cleanup']['old'])?$CFG['cleanup']['old']:610);
$clearpw = 24*60*60*(isset($CFG['cleanup']['clearoldpw'])?$CFG['cleanup']['clearoldpw']:365);
$delaudit = 24*60*60*($CFG['cleanup']['deloldaudit'] ?? 0);
$delltiqueue = 24*60*60*($CFG['cleanup']['deloldltiqueue'] ?? 180);

$DBH->beginTransaction();

//lookup the last date search was completed for
$stm = $DBH->query("SELECT ver FROM imas_dbschema WHERE id=5");
$lastrun = $stm->fetchColumn(0);
if ($lastrun === false) {  //run for first time
	$stm = $DBH->query("INSERT INTO imas_dbschema (id,ver) VALUES (5,0)");
	$lastrun = 0;
}

/*
  First run is going to have too many courses to notify at once.
  And, selection query is slow, so we don't want to be running it constantly
*/
$runGroups = array();
if (isset($CFG['cleanup']['groups'])) {
	$query = 'UPDATE imas_courses ic
	JOIN imas_users iu ON ic.ownerid = iu.id AND iu.groupid=?
	SET ic.cleanupdate = 1
	WHERE ic.cleanupdate = 0 AND (
		(ic.enddate > ? AND ic.enddate <= ?) 
		OR 
		(ic.enddate = 2000000000 AND EXISTS (
			SELECT 1 FROM imas_students istu 
			WHERE istu.courseid = ic.id 
			GROUP BY istu.courseid 
			HAVING MAX(istu.lastaccess) > ? AND MAX(istu.lastaccess) <= ?
		))
	)';
	foreach ($CFG['cleanup']['groups'] as $grp=>$grpdet) {
		$grpold = 24*60*60*$grpdet['old'];
		$stm->execute(array($grp, $lastrun-$grpold, $now-$grpold, $lastrun-$grpold, $now-$grpold));
		$runGroups[] = $grp;
	}
}


$query = 'UPDATE imas_courses ic
	JOIN imas_users iu ON ic.ownerid = iu.id
	SET ic.cleanupdate = 1
	WHERE ic.cleanupdate = 0 AND (
		(ic.enddate > ? AND ic.enddate <= ?) 
		OR 
		(ic.enddate = 2000000000 AND EXISTS (
			SELECT 1 FROM imas_students istu 
			WHERE istu.courseid = ic.id 
			GROUP BY istu.courseid 
			HAVING MAX(istu.lastaccess) > ? AND MAX(istu.lastaccess) <= ?
		))
	)';
if (count($runGroups)>0) {
	$grplist = implode(',', array_map('Sanitize::onlyInt', $runGroups));
	$query .= " AND iu.groupid NOT IN ($grplist) ";
}
$stm = $DBH->prepare($query);
$stm->execute(array($lastrun-$old, $now - $old, $lastrun-$old, $now - $old));

$stm = $DBH->prepare("UPDATE imas_dbschema SET ver=? WHERE id=5");
$stm->execute(array($now));
$DBH->commit();

// Moved from runcoursecleanup, as once a day is sufficient for these cleanups
//clear out any old pw
if ($clearpw>0) {
	/*
	As is, this will disable newly created accounts if they're not enrolled in anything,
	which probably isn't ideal

	$query = "UPDATE imas_users SET password=CONCAT('cleared_',MD5(CONCAT(SID, UUID()))) ";
	$query .= "WHERE lastaccess<? AND rights<>11 AND rights<>76 AND rights<>77";
	$stm = $DBH->prepare($query);
	$stm->execute(array($now - $clearpw));
	*/
}

if ($delaudit > 0) {
    $query = "DELETE FROM imas_audit_log WHERE time<?";
	$stm = $DBH->prepare($query);
	$stm->execute(array($now - $delaudit));
}

if ($delltiqueue > 0) {
    $query = "DELETE FROM imas_ltiqueue WHERE failures>6 AND sendon < ?";
    $stm = $DBH->prepare($query);
	$stm->execute(array($now - $delltiqueue));

    $query = "DELETE FROM imas_log WHERE time < ? AND log LIKE 'LTI update giving up%'";
    $stm = $DBH->prepare($query);
	$stm->execute(array($now - $delltiqueue));
}
echo "Done";
