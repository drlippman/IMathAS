<?php
// lookup users
// IMathAS (c) 2024 David Lippman
// Called via AJAX

require_once "../init.php";

if ($myrights<40) {
	echo "Not authorized to view this page";
	exit;
}

$exclude_userid = $userid;
$doexclude = true;
$lookup_groupid = $groupid;

if (isset($_POST['exclude'])) {
    if ($_POST['exclude'] === 'none') {
        $doexclude = false;
    } else if (is_numeric($_POST['exclude']) && $_POST['exclude'] > 0) {
        $exclude_userid = intval($_POST['exclude']);
        $stm = $DBH->prepare("SELECT groupid FROM imas_users WHERE id=?");
        $stm->execute([$exclude_userid]);
        $res = $stm->fetchColumn(0);
        if ($res === false) {
            $doexclude = false;
        } else {
            $lookup_groupid = $res;
        }
    }
}
if (isset($_POST['loadgroup'])) {
	$stm = $DBH->prepare("SELECT id,LastName,FirstName,rights FROM imas_users WHERE groupid=? AND rights>11 ORDER BY LastName,FirstName");
	$stm->execute(array($lookup_groupid));
	$out = array();
	while ($row = $stm->fetch(PDO::FETCH_ASSOC)) {
        if ($doexclude && $row['id'] == $exclude_userid) { continue; }
		if ($row['rights']==76 || $row['rights']==77) {continue;}
		$out[] = array("id"=>$row['id'], "name"=>$row['LastName'].', '.$row['FirstName']);
	}
    if (isset($_POST['format']) && $_POST['format'] == 'select' && isset($_POST['name'])) {
        $outstr = '<select name="' . Sanitize::encodeStringForDisplay($_POST['name']).'" id="' . Sanitize::encodeStringForDisplay($_POST['name']).'">';
        foreach ($out as $user) {
            $outstr .= '<option value="' . Sanitize::encodeStringForDisplay($user['id']).'">';
            $outstr .= Sanitize::encodeStringForDisplay($user['name']) . '</option>';
        }
        $outstr .= '</select>';
        echo $outstr;
    } else {
        echo json_encode($out, JSON_HEX_TAG);
    }
	exit;
} else if (isset($_POST['search'])) {
	require_once "../includes/userutils.php";
	$search = (string) trim($_POST['search']);
	$possible_teachers = searchForUser($search, true, true);
	$out = array();
	foreach ($possible_teachers as $row) {
		if ($doexclude && $row['id']==$exclude_userid) { continue; }
		$out[] = array("id"=>$row['id'], "name"=>$row['LastName'].', '.$row['FirstName'].' ('.$row['name'].')');
	}
	if (isset($_POST['format']) && $_POST['format'] == 'select' && isset($_POST['name'])) {
        $outstr = '<select name="' . Sanitize::encodeStringForDisplay($_POST['name']).'" id="' . Sanitize::encodeStringForDisplay($_POST['name']).'">';
        foreach ($out as $user) {
            $outstr .= '<option value="' . Sanitize::encodeStringForDisplay($user['id']).'">';
            $outstr .= Sanitize::encodeStringForDisplay($user['name']) . '</option>';
        }
        $outstr .= '</select>';
        echo $outstr;
    } else {
        echo json_encode($out, JSON_HEX_TAG);
    }
	exit;
}
