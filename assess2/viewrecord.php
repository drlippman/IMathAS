<?php

require_once "../init.php";
if ($myrights < 100) {
  exit;
}

echo '<pre>';
if (isset($_GET['retotal'])) {
  require_once 'AssessInfo.php';
  require_once 'AssessRecord.php';
  $aid = Sanitize::onlyInt($_GET['aid'] ?? 0);
  $uid = Sanitize::onlyInt($_GET['uid'] ?? 0);
  $assess_info = new AssessInfo($DBH, $aid, $cid, true);
  $assess_record = new AssessRecord($DBH, $assess_info, false);
  $assess_record->loadRecord($uid);
  $assess_record->reTotalAssess();
  $assess_record->saveRecord();
  echo "retotaled";
}
if (isset($_GET['uid']) && isset($_GET['aid'])) {
  $stm = $DBH->prepare("SELECT scoreddata,practicedata,lti_sourcedid FROM imas_assessment_records WHERE userid=? AND assessmentid=? ORDER BY lastchange DESC LIMIT 1");
  $stm->execute(array(Sanitize::onlyInt($_GET['uid']), Sanitize::onlyInt($_GET['aid'])));
} else if (isset($_GET['uid'])) {
  $stm = $DBH->prepare("SELECT scoreddata,practicedata,lti_sourcedid FROM imas_assessment_records WHERE userid=? ORDER BY lastchange DESC LIMIT 1");
  $stm->execute(array(Sanitize::onlyInt($_GET['uid'])));
} else {
  $stm = $DBH->query("SELECT scoreddata,practicedata,lti_sourcedid FROM imas_assessment_records ORDER BY lastchange DESC LIMIT 1");
}

$row = $stm->fetch(PDO::FETCH_ASSOC);
if ($row === false) {
  echo "No record found";
  exit;
}
echo "lti_sourcedid:" . $row['lti_sourcedid']." ;\n";
print_r(Sanitize::gzexpand($row['scoreddata']));
echo "\n";
if (!empty($row['scoreddata'])) {
  print_r(json_decode(Sanitize::gzexpand($row['scoreddata']), true));
}
if (!empty($row['practicedata'])) {
  print_r(json_decode(Sanitize::gzexpand($row['practicedata']), true));
}


