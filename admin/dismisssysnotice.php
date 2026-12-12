<?php
//IMathAS:  Record system notice read in custominfo

require_once "../init.php";

if (!isset($_GET['n'])) {
    echo 'FAIL';
    exit;
}
$noticeId = Sanitize::onlyInt($_GET['n']);
$stm = $DBH->prepare("SELECT custominfo FROM imas_students WHERE courseid=1 AND userid=:userid");
$stm->execute(array(':userid'=>$userid));
$customcol = $stm->fetchColumn(0);

if ($customcol === false) {
    echo 'FAIL';
    exit;
} else {
    $custominfo = json_decode($customcol, true);
    if (!is_array($custominfo)) {
        $custominfo = array('noticedismiss'=>array($noticeId=>1));
    } else if (!isset($custominfo['noticedismiss'])) {
        $custominfo['noticedismiss'] = array($noticeId=>1);
    } else {
        $custominfo['noticedismiss'][$noticeId]=1;
    }
    $newcustom = json_encode($custominfo);
    $stm = $DBH->prepare("UPDATE imas_students SET custominfo=:custom WHERE courseid=1 AND userid=:userid");
    $stm->execute(array(':userid'=>$userid, ':custom'=>$newcustom));
    echo 'OK';
    exit;
}
?>
