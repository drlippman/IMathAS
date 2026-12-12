<?php
//IMathAS.  Records library items junk tag
//(c) 2010 David Lippman

require_once "../init.php";

if ((!isset($_REQUEST['libitemid']) && !isset($_REQUEST['libitemids'])) || $myrights<20) {
	exit;
}

$ischanged = [];
$now = time();

if (isset($_REQUEST['libitemid'])) {
    $libitemids = [Sanitize::onlyInt($_REQUEST['libitemid'])];
    if (!isset($_REQUEST['flag'])) {
        exit;
    }
    $flags = [Sanitize::onlyInt($_REQUEST['flag'])];
} else {
    $libitemids = array_map('Sanitize::onlyInt', explode(',', Sanitize::onlyString($_REQUEST['libitemids'])));
    if (!isset($_REQUEST['flags'])) {
        exit;
    }
    $flags = array_map('Sanitize::onlyInt', explode(',', Sanitize::onlyString($_REQUEST['flags'])));
}

for ($i=0; $i<count($libitemids); $i++) {
    if (!isset($flags[$i])) {
        $ischanged[$i] = 'Error';
        continue;
    }
    $stm = $DBH->prepare("UPDATE imas_library_items SET junkflag=:junkflag,lastmoddate=:lastmoddate WHERE id=:id");
    $stm->execute(array(':junkflag'=>$flags[$i], ':lastmoddate'=>$now, ':id'=>$libitemids[$i]));
    if ($stm->rowCount()>0) {
        $ischanged[$i] = 'OK';
    } else {
        $ischanged[$i] = 'Error';
    }
}

if (isset($_REQUEST['libitemid'])) {
	echo $ischanged[0];
} else {
	echo implode(',', $ischanged);
}


?>
