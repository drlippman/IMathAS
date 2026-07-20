<?php
// IMathAS: Main launch page for assess2 assessment player
// (c) 2019 David Lippman

// Peek at $CFG before deciding the CSRF scope below - config.php is
// idempotently required again by init.php right after (same resolved path,
// so require_once dedupes it).
require_once '../includes/sanitize.php';
require_once '../config.php';
$sandboxDomain = rtrim($CFG['sandbox-domain'] ?? '', '/');
// See $CFG['assess2-sandboxed']'s comment in config.php - both the flag and
// the domain are required for sandboxing to activate.
$assess2Sandboxed = !empty($CFG['assess2-sandboxed']) && $sandboxDomain !== '';
if ($assess2Sandboxed) {
  // This page renders the Vue app directly, but - unlike the unsandboxed
  // path below - never makes a real network request itself: every
  // load/save/score call instead goes through a hidden iframe
  // (index_conduit.php, served from the *main* site) that holds the real
  // token. See assess2/vue-src/src/sandboxRpc.js.
  $init_skip_csrfp = true;
} else {
  $init_csrfp_scope = 'question';
}
require_once '../init.php';
if ($assess2Sandboxed) {
  require_once '../includes/sandboxdomainredirect.php';
}
$common_start_skip_headers = true;
require_once './common_start.php';

if (empty($_GET['cid']) || empty($_GET['aid'])) {
  echo 'Error - need to specify course ID and assessment ID in URL';
  exit;
}
if (!isset($teacherid) && !isset($tutorid) && !isset($studentid) && !isset($instrPreviewId)) { // loaded by a NON-teacher
  echo "You are not enrolled in this course.  Please return to the <a href=\"../index.php\">Home Page</a> and enroll.";
  exit;
}
$cid = Sanitize::onlyInt($_GET['cid']);
$aid = Sanitize::onlyInt($_GET['aid']);

$isltilimited = (isset($_SESSION['ltiitemtype']) && $_SESSION['ltiitemtype']==0);
$inTreeReader = (strpos($_SERVER['HTTP_REFERER'] ?? '','treereader') !== false);
$isdiag = isset($_SESSION['isdiag']);
if ($isdiag) {
  $diagid = Sanitize::onlyInt($_SESSION['isdiag']);
  $hideAllHeaderNav = true;
}

if ($isltilimited || $inTreeReader) {
  $flexwidth = true;
  $hideAllHeaderNav = true;
}

// $GLOBALS['basesiteurl'] reflects *this* request's own host - correct for
// the unsandboxed path, but once self-redirected to the sandbox domain it
// would point there instead, which is wrong for links this page still needs
// to build back to the main site (APIbase, exiturl, the conduit iframe's
// src). $mainBaseUrl is the main-site equivalent, used only when sandboxed.
if ($assess2Sandboxed) {
  $mainBaseUrl = isset($CFG['base-domain']) ? (rtrim($CFG['base-domain'], '/') . $imasroot) : $GLOBALS['basesiteurl'];
  $linkBaseUrl = $mainBaseUrl;
} else {
  $linkBaseUrl = $GLOBALS['basesiteurl'];
}

$placeinhead = '<script type="text/javascript">var APIbase = "'.$linkBaseUrl.'/assess2/";';
$placeinhead .= 'var inTreeReader = ' . ($inTreeReader ? 1 : 0) . ';';
if ($assess2Sandboxed) {
  $placeinhead .= 'var imathasSandboxed = true;';
}
$placeinhead .= '</script>';
$placeinhead .= '<link rel="stylesheet" type="text/css" href="'.$staticroot.'/assess2/vue/css/style.css?v=CIlteuka" />';
$placeinhead .= '<link rel="stylesheet" type="text/css" href="'.$staticroot.'/assess2/print.css?v='.$lastvueupdate.'" media="print">';
$placeinhead .= '<script src="'.$staticroot.'/mathquill/mathquill.min.js?v=070726" type="text/javascript"></script>';
$placeinhead .= '<script src="'.$staticroot.'/javascript/assess2_min.js?v='.$lastvueupdate.'" type="text/javascript"></script>';
$placeinhead .= '<link rel="stylesheet" type="text/css" href="'.$staticroot.'/mathquill/mathquill-basic.css?v=070726">
  <link rel="stylesheet" type="text/css" href="'.$staticroot.'/mathquill/mqeditor.css?v=020226">';
if ($isltilimited || $inTreeReader) {
  $placeinhead .= '<script>var exiturl = "";</script>';
} else if ($isdiag) {
  $placeinhead .= '<script>var exiturl = "'.$linkBaseUrl.'/diag/index.php?id='.$diagid.'";</script>';
} else {
  $placeinhead .= '<script>var exiturl = "'.$linkBaseUrl.'/course/course.php?cid='.$cid.'";</script>';
}
$nologo = true;
$useeditor = "noinit";
$pagetitle = _('Assessment');
require_once '../header.php';

if ((!$isltilimited || $_SESSION['ltirole']!='learner') && !$inTreeReader && !$isdiag) {
  echo "<div class=breadcrumb>";
  if ((!isset($usernameinheader) || $usernameinheader==false) && $userfullname != ' ') {
    echo '<span class="floatright hideinmobile">';
    echo "<span id=\"myname\">".Sanitize::encodeStringForDisplay($userfullname)."</span> ";
    echo '</span>';
  }
  if ($isltilimited) {
    echo "$breadcrumbbase ", _('Assessment'), "</div>";
  } else {
    // Absolute (via $linkBaseUrl), not the relative "../course/course.php"
    // this used before sandboxing existed - relative would stay on
    // sandbox-domain when this page is running there, but course.php is
    // only ever served from the main site.
    echo $breadcrumbbase . ' <a href="'.$linkBaseUrl.'/course/course.php?cid='.$cid.'">';
    echo Sanitize::encodeStringForDisplay($coursename);
    echo '</a> &gt; ', _('Assessment'), '</div>';
  }
}

require_once 'loadassessfunc.php';
echo '<script>var initassessdata = ' . getloadassessdata($cid, $aid, $userid) . ';</script>';

?>
<noscript>
  <strong>We're sorry but <?php echo $installname; ?> doesn't work properly without JavaScript enabled. Please enable it to continue.</strong>
</noscript>
<div id="app"></div>

<?php
$isOldChrome = false;

if (preg_match('/Chrome\/(\d+)/', $_SERVER['HTTP_USER_AGENT'] ?? '', $matches)) {
    $chromeVersion = (int)$matches[1];
    $isOldChrome = $chromeVersion < 105;
}
if ($isOldChrome) {
  echo '<script defer="defer" src="'.$staticroot.'/assess2/vue/js/index-legacy.js?v=QBYMfFlO"></script>';
} else {
?>
<script defer="defer" type="module" src="<?php echo $staticroot;?>/assess2/vue/js/index.js?v=BE7_SYHD"></script>
<script defer="defer" nomodule src="<?php echo $staticroot;?>/assess2/vue/js/index-legacy.js?v=QBYMfFlO"></script>
<?php
}

if ($assess2Sandboxed) {
  $conduitSrc = $mainBaseUrl . '/assess2/index_conduit.php?cid='.$cid.'&aid='.$aid;
?>
<iframe id="apiconduit" title="" src="<?php echo Sanitize::encodeStringForDisplay($conduitSrc); ?>" style="display:none;" aria-hidden="true"></iframe>
<script type="text/javascript">
// general.js's image_upload_handler (used by tinymce's inline image insert)
// uses its own independent bridge to #apiconduit, separate from the Vue
// app's sandboxRpc.js - both listen on the same iframe without conflict, but
// this one still needs to be wired up explicitly. See course/gradeallq2.php's
// identical call.
initSandboxBridge();
</script>
<?php } ?>

<?php
$placeinfooter = '<div id="ehdd" class="ehdd" style="display:none;">
  <span id="ehddtext"></span>
  <span onclick="showeh(curehdd);" style="cursor:pointer;">'._('[more..]').'</span>
</div>
<div id="eh" class="eh"></div>';
require_once '../footer.php';
