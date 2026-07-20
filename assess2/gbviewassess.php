<?php
// IMathAS: Assess2 gradebook details page
// (c) 2019 David Lippman

// Peek at $CFG before deciding the CSRF scope below - config.php is
// idempotently required again by init.php right after (same resolved path,
// so require_once dedupes it).
require_once '../includes/sanitize.php';
require_once '../config.php';
$sandboxDomain = rtrim($CFG['sandbox-domain'] ?? '', '/');
// See $CFG['assess2-sandboxed']'s comment in config.php - both the flag and
// the domain are required for sandboxing to activate. Shared with
// assess2/index.php (see that comment too) rather than having its own -
// both pages became sandboxed together as one migration.
$assess2Sandboxed = !empty($CFG['assess2-sandboxed']) && $sandboxDomain !== '';
if ($assess2Sandboxed) {
  // This page renders the Vue app directly, but - unlike the unsandboxed
  // path below - never makes a real network request itself: every
  // save/load call instead goes through a hidden iframe
  // (gbviewassess_conduit.php, served from the *main* site) that holds the
  // real token. See assess2/vue-src/src/sandboxRpc.js.
  $init_skip_csrfp = true;
} else {
  $init_csrfp_scope = 'question';
}
require_once '../init.php';
if ($assess2Sandboxed) {
  require_once '../includes/sandboxdomainredirect.php';
}

if (empty($_GET['cid']) || empty($_GET['aid'])) {
  echo 'Error - need to specify course ID and assessment ID in URL';
  exit;
}
if (!isset($teacherid) && !isset($tutorid) && !isset($studentid)) {
  echo 'Error - you do not have access to this course';
  exit;
}
$cid = Sanitize::onlyInt($_GET['cid']);
$aid = Sanitize::onlyInt($_GET['aid']);
$uid = Sanitize::onlyInt($_GET['uid'] ?? 0);
$stu = Sanitize::onlyInt($_GET['stu'] ?? 0);

$from = $_GET['from'] ?? '';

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
// to build back to the main site (APIbase, exitUrl, the conduit iframe's
// src). $mainBaseUrl is the main-site equivalent, used only when sandboxed.
if ($assess2Sandboxed) {
  $mainBaseUrl = isset($CFG['base-domain']) ? (rtrim($CFG['base-domain'], '/') . $imasroot) : $GLOBALS['basesiteurl'];
  $linkBaseUrl = $mainBaseUrl;
} else {
  $linkBaseUrl = $GLOBALS['basesiteurl'];
}

if ($from=='isolate') {
  $exitUrl =  $linkBaseUrl . "/course/isolateassessgrade.php?stu=$stu&cid=$cid&aid=$aid";
} else if ($from=='gisolate') {
  $exitUrl = $linkBaseUrl . "/course/isolateassessbygroup.php?stu=$stu&cid=$cid&aid=$aid";
} else if ($from=='stugrp') {
  $exitUrl = $linkBaseUrl . "/course/managestugrps.php?cid=$cid&aid=$aid";
} else if ($from=='gbtesting') {
  $exitUrl = $linkBaseUrl . "/course/gb-testing.php?stu=$stu&cid=$cid";
} else {
  $exitUrl = $linkBaseUrl . "/course/gradebook.php?stu=$stu&cid=$cid";
}

$placeinhead = '<script type="text/javascript">var APIbase = "'.$linkBaseUrl.'/assess2/";</script>';
if ($assess2Sandboxed) {
  $placeinhead .= '<script>var imathasSandboxed = true;</script>';
}
$placeinhead .= '<link rel="stylesheet" type="text/css" href="'.$staticroot.'/assess2/vue/css/style.css?v=DeWoS0st" />';
$placeinhead .= '<link rel="stylesheet" type="text/css" href="'.$staticroot.'/assess2/print.css?v='.$lastvueupdate.'" media="print">';
$placeinhead .= '<script src="'.$staticroot.'/mathquill/mathquill.min.js?v=070726" type="text/javascript"></script>';
$placeinhead .= '<script src="'.$staticroot.'/javascript/assess2_min.js?v='.$lastvueupdate.'" type="text/javascript"></script>';
$placeinhead .= '<script src="'.$staticroot.'/javascript/rubric_min.js?v=101025" type="text/javascript"></script>';
$placeinhead .= '<script src="'.$staticroot.'/javascript/gb-scoretools.js?v=022325" type="text/javascript"></script>';
$placeinhead .= '<link rel="stylesheet" type="text/css" href="'.$staticroot.'/mathquill/mathquill-basic.css?v=070726">
  <link rel="stylesheet" type="text/css" href="'.$staticroot.'/mathquill/mqeditor.css?v=020226">';
if ($isltilimited || $inTreeReader) {
  $placeinhead .= '<script>var exiturl = "";</script>';
} else {
  $placeinhead .= '<script>var exiturl = "' . $exitUrl . '";</script>';
}
$nologo = true;
$useeditor = "noinit";
$pagetitle = _('Assessment Detail');
require_once '../header.php';

if ((!$isltilimited || $_SESSION['ltirole']!='learner') && !$inTreeReader && !$isdiag) {
  // Absolute (via $linkBaseUrl), not $imasroot-relative like this used
  // before sandboxing existed - relative would stay on sandbox-domain when
  // this page is running there, but these pages are only ever served from
  // the main site.
  echo "<div class=breadcrumb>";
  if ($isltilimited) {
    echo "$breadcrumbbase ";
  } else {
    echo $breadcrumbbase . ' <a href="'.$linkBaseUrl.'/course/course.php?cid='.$cid.'">';
    echo Sanitize::encodeStringForDisplay($coursename);
    echo '</a> &gt; ';
  }
  if ($stu>0) {
    echo "<a href=\"$linkBaseUrl/course/gradebook.php?stu=0&cid=$cid\">"._('Gradebook')."</a> ";
    echo "&gt; <a href=\"$linkBaseUrl/course/gradebook.php?stu=$stu&cid=$cid\">"._('Student Detail')."</a> &gt; ";
  } else if ($from=="isolate") {
    echo " <a href=\"$linkBaseUrl/course/gradebook.php?stu=0&cid=$cid\">"._('Gradebook')."</a> ";
    echo "&gt; <a href=\"$linkBaseUrl/course/isolateassessgrade.php?cid=$cid&aid=$aid\">"._('View Scores')."</a> &gt; ";
  } else if ($from=="gisolate") {
    echo "<a href=\"$linkBaseUrl/course/gradebook.php?stu=0&cid=$cid\">"._('Gradebook')."</a> ";
    echo "&gt; <a href=\"$linkBaseUrl/course/isolateassessbygroup.php?cid=$cid&aid=$aid\">"._('View Group Scores')."</a> &gt; ";
  } else if ($from=='stugrp') {
    echo "<a href=\"$linkBaseUrl/course/managestugrps.php?cid=$cid&aid=$aid\">"._('Student Groups')."</a> &gt; ";
  } else if ($from=='gbtesting') {
    echo "<a href=\"$linkBaseUrl/course/gb-testing.php?stu=0&cid=$cid\">"._('Diagnostic Gradebook')."</a> &gt; ";
  } else {
    echo "<a href=\"$linkBaseUrl/course/gradebook.php?stu=0&cid=$cid\">"._('Gradebook')."</a> &gt; ";
  }
  echo _('Assessment Detail');
  echo '</div>';
}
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
  echo '<script defer="defer" src="'.$staticroot.'/assess2/vue/js/gbviewassess-legacy.js?v=DOYNWvUx"></script>';
} else {
?>
<script defer="defer" type="module" src="<?php echo $staticroot;?>/assess2/vue/js/gbviewassess.js?v=MLKgTldu"></script>
<script defer="defer" nomodule src="<?php echo $staticroot;?>/assess2/vue/js/gbviewassess-legacy.js?v=DOYNWvUx"></script>
<?php
}

if ($assess2Sandboxed) {
  $conduitSrc = $mainBaseUrl . '/assess2/gbviewassess_conduit.php?cid='.$cid.'&aid='.$aid;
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
