<?php
// IMathAS: Host page for the standalone, stateless "basic" practice assessment app
// No login required; nothing is saved on the server.
// Usage: basic.php?aid=N
// Build the front-end with `npm run build:basic` in assess2/vue-src

$init_skip_csrfp = true;
require_once '../init_without_validate.php';

if (empty($_GET['aid']) || !is_numeric($_GET['aid']) || empty($_GET['cid']) || !is_numeric($_GET['cid'])) {
  echo 'Error - need to specify course ID and assessment ID in URL';
  exit;
}
$aid = Sanitize::onlyInt($_GET['aid']);
$pubcid = Sanitize::onlyInt($_GET['cid']); // not $cid, which header.php would treat as the current course

// the assessment must be in this course, and in a block that is public for assessments
require_once __DIR__ . '/../includes/publicaccess.php';
if (!assessIsPublic($DBH, $aid, $pubcid)) {
  echo 'This assessment is not publicly accessible.';
  exit;
}

$assessver = 2;
$courseUIver = 2;
$assessUIver = 2;
$_SESSION = array();
$_SESSION['secsalt'] = $CFG['GEN']['embedsecret'] ?? "12345";

// user preferences: same defaults and cookie as the embedded questions
$prefdefaults = array('mathdisp' => 6, 'graphdisp' => 1, 'drawentry' => 1, 'useed' => 1, 'livepreview' => 1);
$prefcookie = array();
if (!empty($_COOKIE["embedq2userprefs"])) {
  $prefcookie = json_decode($_COOKIE["embedq2userprefs"], true);
  if (!is_array($prefcookie)) {
    $prefcookie = array();
  }
}
$_SESSION['userprefs'] = array();
foreach ($prefdefaults as $key => $def) {
  if (isset($prefcookie[$key])) {
    $_SESSION['userprefs'][$key] = filter_var($prefcookie[$key], FILTER_SANITIZE_NUMBER_INT);
  } else {
    $_SESSION['userprefs'][$key] = $def;
  }
}
// no rich text editor in anonymous mode (it allows uploads)
$_SESSION['userprefs']['useed'] = 0;
foreach (array('graphdisp', 'mathdisp', 'useed') as $key) {
  $_SESSION[$key] = $_SESSION['userprefs'][$key];
}

$placeinhead = '<script type="text/javascript">var APIbase = "'.$GLOBALS['basesiteurl'].'/assess2/";';
$placeinhead .= 'var basicApp = true; var inTreeReader = 0; var exiturl = "";</script>';
$placeinhead .= '<link rel="stylesheet" type="text/css" href="'.$staticroot.'/assess2/vue-basic/css/style.css?v=CjEdZfAg" />';
$placeinhead .= '<link rel="stylesheet" type="text/css" href="'.$staticroot.'/assess2/print.css?v='.$lastvueupdate.'" media="print">';
$placeinhead .= '<script src="'.$staticroot.'/mathquill/mathquill.min.js?v=121926" type="text/javascript"></script>';
$placeinhead .= '<script src="'.$staticroot.'/javascript/assess2_min.js?v='.$lastvueupdate.'" type="text/javascript"></script>';
$placeinhead .= '<link rel="stylesheet" type="text/css" href="'.$staticroot.'/mathquill/mathquill-basic.css?v=121926">
  <link rel="stylesheet" type="text/css" href="'.$staticroot.'/mathquill/mqeditor.css?v='.$lastvueupdate.'">';

$flexwidth = true;
$nologo = true;
$pagetitle = _('Practice');
require_once '../header.php';

// if we arrived from the public course page, show a breadcrumb back to it
if (!empty($_SERVER['HTTP_REFERER']) && basename((string) parse_url($_SERVER['HTTP_REFERER'], PHP_URL_PATH)) === 'public.php') {
  $stm = $DBH->prepare('SELECT name FROM imas_courses WHERE id=?');
  $stm->execute(array($pubcid));
  $pubcoursename = $stm->fetchColumn(0);
  if ($pubcoursename !== false) {
    echo '<div class="breadcrumb"><a href="' . $imasroot . '/course/public.php?cid=' . $pubcid . '">'
      . Sanitize::encodeStringForDisplay($pubcoursename) . '</a> &gt; ' . _('Assessment') . '</div>';
  }
}
?>
<noscript>
  <strong>We're sorry but <?php echo $installname; ?> doesn't work properly without JavaScript enabled. Please enable it to continue.</strong>
</noscript>
<div id="app"></div>
<script defer="defer" type="module" src="<?php echo $staticroot;?>/assess2/vue-basic/js/index-basic.js?v=C6UZqOtp"></script>
<script defer="defer" nomodule src="<?php echo $staticroot;?>/assess2/vue-basic/js/index-basic-legacy.js?v=CJda1HDv"></script>
<?php
$placeinfooter = '<div id="ehdd" class="ehdd" style="display:none;">
  <span id="ehddtext"></span>
  <span onclick="showeh(curehdd);" style="cursor:pointer;">'._('[more..]').'</span>
</div>
<div id="eh" class="eh"></div>';
require_once '../footer.php';
