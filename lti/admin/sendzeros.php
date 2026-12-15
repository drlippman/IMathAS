<?php
//IMathAS: sends 0's to LMS for incomplete assignments after the due date
//(c) 2020 David Lippman

// Call as a scheduled task, either using cron or
// as a scheduled web call with authcode option.
// For that, use $CFG['LTI']['authcode'] = "thecode";

/*
    TODO:  Adjust to look for course setting enabling send zeros

    Requires indices added by migrations/20261123_sendzeros_indexes.php:
    imas_assessments(enddate), imas_exceptions(enddate),
    imas_section_exceptions(itemtype,enddate)
*/

require_once "../../init_without_validate.php";
ini_set("max_execution_time", "180");

if (php_sapi_name() == "cli") {
	//running command line - no need for auth code
} else if (!isset($CFG['LTI']['authcode'])) {
	echo 'You need to set $CFG[\'LTI\'][\'authcode\'] in config.php';
	exit;
} else if (!isset($_GET['authcode']) || !hash_equals((string) $CFG['LTI']['authcode'], (string) $_GET['authcode'])) {
	echo 'No authcode or invalid authcode provided';
	exit;
}

// Explain mode: print EXPLAIN output for both queries over the last 24 hours,
// without queuing anything or updating the last run time.
//   CLI:  php sendzeros.php explain
//   Web:  sendzeros.php?authcode=...&explain=1
$explainmode = (php_sapi_name() == "cli")
    ? in_array('explain', $argv ?? array(), true)
    : !empty($_GET['explain']);
if ($explainmode && php_sapi_name() != "cli") {
    header('Content-Type: text/plain; charset=utf-8');
}

function explainQuery($label, $query, $params) {
    global $DBH;
    echo "=== $label ===
";
    $stm = $DBH->prepare('EXPLAIN ' . $query);
    $stm->execute($params);
    $rows = $stm->fetchAll(PDO::FETCH_ASSOC);
    foreach ($rows as $row) {
        echo implode(' | ', array_map(function ($v) {
            return $v === null ? 'NULL' : $v;
        }, $row)) . "
";
    }
    echo "
";
}

function addSendsToLTIQueue($values) {
    global $DBH;
    $ph = Sanitize::generateQueryPlaceholdersGrouped($values, 5);
	$query = 'INSERT IGNORE INTO imas_ltiqueue ';
	$query .= "(hash, sourcedid, grade, failures, sendon) VALUES $ph";

	$stm = $DBH->prepare($query);
	$stm->execute($values);
}

// get last run
$stm = $DBH->query('SELECT ver FROM imas_dbschema WHERE id=6');
$lastrun = $stm->fetchColumn(0);
if ($lastrun === null || $lastrun == 0) {
    $lastrun = time() - 24*60*60;
}

$now = time();
if ($explainmode) {
    $lastrun = $now - 24*60*60;
}

// effective due date for a student: section due date if one is set (and the
// assessment's dates aren't set by the LMS), otherwise the assessment's date.
// Section matching uses the table's case-insensitive collation.
$effend = "(CASE WHEN ia.date_by_lti=0 AND ise.enddate IS NOT NULL THEN ise.enddate ELSE ia.enddate END)";
$sectionjoin = "LEFT JOIN imas_section_exceptions AS ise ON ise.itemtype='A' AND
        ise.itemid=ia.id AND ise.courseid=ia.courseid AND ise.section=istu.section";

// Candidate assessments: a due date can only fall in the window via the
// assessment's own enddate or a section row's enddate. Selecting these first
// lets the enddate indices be used; the exact per-student check on $effend
// is still applied below. The queries use SELECT STRAIGHT_JOIN so tables are
// joined in the order written (otherwise the optimizer can start from
// imas_courses and full-scan imas_ltiusers).
$candidates = "(SELECT id FROM imas_assessments
        WHERE enddate > :lastrun1 AND enddate < :now1
    UNION
    SELECT itemid AS id FROM imas_section_exceptions
        WHERE itemtype='A' AND enddate > :lastrun2 AND enddate < :now2) AS cand";

// get zeros to send, default due dates:
$query = "SELECT STRAIGHT_JOIN ia.id,ilu.ltiuserid,ilu.org,ili.lineitem,iar.status,iar.score,
    istu.userid
    FROM $candidates
    JOIN imas_assessments AS ia ON ia.id=cand.id
    JOIN imas_courses AS ic ON ia.courseid=ic.id AND ic.UIver=2 AND ic.ltisendzeros=1
    JOIN imas_lti_courses AS ilc ON ilc.courseid=ic.id
    JOIN imas_lti_lineitems AS ili ON ili.itemtype=0 AND ili.typeid=ia.id AND ili.lticourseid=ilc.id
    JOIN imas_students AS istu ON ic.id=istu.courseid
    JOIN imas_ltiusers AS ilu ON ilu.userid=istu.userid AND ilu.org=ilc.org
    $sectionjoin
    LEFT JOIN imas_exceptions AS ie ON ie.userid=istu.userid AND
        ie.assessmentid=ia.id AND ie.itemtype='A'
    LEFT JOIN imas_assessment_records AS iar ON iar.userid=istu.userid AND
        iar.assessmentid=ia.id
    WHERE $effend < :now AND $effend > :lastrun AND
        (ie.enddate IS NULL OR (ie.is_lti=1 AND ie.islatepass=0) OR ie.enddate<$effend)
    AND (iar.userid IS NULL OR iar.lastchange=0 OR 
        (ia.submitby='by_assessment' AND (iar.status&64)=0))";

$params = array(':now'=>$now, ':lastrun'=>$lastrun,
    ':now1'=>$now, ':lastrun1'=>$lastrun, ':now2'=>$now, ':lastrun2'=>$lastrun);
if ($explainmode) {
    explainQuery('Query 1: default and section due dates', $query, $params);
} else {
    $stm = $DBH->prepare($query);
    $stm->execute($params);
}
$vals = array();
while (!$explainmode && ($row = $stm->fetch(PDO::FETCH_ASSOC))) {
    $platform_id = substr($row['org'], 6);
    $sourcedid = 'LTI1.3:|:' . $row['ltiuserid'] . 
            ':|:' . $row['lineitem'] . ':|:' . $platform_id;
    // hash/key is aid-userid
    $key = $row['id'].'-'.$row['userid'];
    array_push($vals, $key, $sourcedid, 0, 0, $now);
    if (count($vals)>500) {
        addSendsToLTIQueue($vals);
        $vals = array();
    }
}

// get zeros with exception due dates

// Drive from imas_exceptions (enddate index), then the rest joins by key.
$query = "SELECT STRAIGHT_JOIN ia.id,ilu.ltiuserid,ilu.org,ili.lineitem,iar.status,iar.score,
    istu.userid
    FROM imas_exceptions AS ie
    JOIN imas_assessments AS ia ON ie.assessmentid=ia.id
    JOIN imas_courses AS ic ON ia.courseid=ic.id AND ic.UIver=2 AND ic.ltisendzeros=1
    JOIN imas_lti_courses AS ilc ON ilc.courseid=ic.id
    JOIN imas_lti_lineitems AS ili ON ili.itemtype=0 AND ili.typeid=ia.id AND ili.lticourseid=ilc.id
    JOIN imas_students AS istu ON ia.courseid=istu.courseid AND istu.userid=ie.userid
    JOIN imas_ltiusers AS ilu ON ilu.userid=istu.userid AND ilu.org=ilc.org
    $sectionjoin
    LEFT JOIN imas_assessment_records AS iar ON iar.userid=istu.userid AND
        iar.assessmentid=ia.id
    WHERE ie.enddate < :now AND ie.enddate > :lastrun AND 
        ie.itemtype='A' AND (ie.is_lti=0 OR ie.islatepass>0) AND ie.enddate>$effend
    AND (iar.userid IS NULL OR iar.lastchange=0 OR 
            (ia.submitby='by_assessment' AND (iar.status&64)=0))";

if ($explainmode) {
    explainQuery('Query 2: individual exception due dates', $query,
        array(':now'=>$now, ':lastrun'=>$lastrun));
    exit;
}
$stm = $DBH->prepare($query);
$stm->execute(array(':now'=>$now, ':lastrun'=>$lastrun));
while ($row = $stm->fetch(PDO::FETCH_ASSOC)) {
    $platform_id = substr($row['org'], 6);
    $sourcedid = 'LTI1.3:|:' . $row['ltiuserid'] . 
            ':|:' . $row['lineitem'] . ':|:' . $platform_id;
    // hash/key is aid-userid
    $key = $row['id'].'-'.$row['userid'];
    array_push($vals, $key, $sourcedid, 0, 0, $now);
    if (count($vals)>500) {
        addSendsToLTIQueue($vals);
        $vals = array();
    }
}

if (count($vals) > 0) {
    addSendsToLTIQueue($vals);
}


// update lastrun
$stm = $DBH->prepare('UPDATE imas_dbschema SET ver=? WHERE id=6');
$stm->execute(array($now));
