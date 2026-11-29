<?php
// IMathAS: Assess2 gradebook details page
// (c) 2019 David Lippman

// Peek at $CFG before deciding the CSRF scope below - config.php is
// idempotently required again by init.php right after (same resolved path,
// so require_once dedupes it).
require_once '../includes/sanitize.php';
require_once '../config.php';
$sandboxDomain = rtrim($CFG['sandbox-domain'] ?? '', '/');
// enable sandboxing by defining the sandbox-domain
$assess2Sandboxed = $sandboxDomain !== '';
if ($assess2Sandboxed) {
  // This page renders the Vue app directly on the sandbox domain, 
  // but - unlike the unsandboxed path below - never makes a real 
  // network request itself: every
  // save/load call instead goes through a hidden iframe
  // (gbviewassess_conduit.php, served from the main domain) that 
  // holds the real token. See assess2/vue-src/src/sandboxRpc.js.
  $init_skip_csrfp = true;
} else {
  $init_csrfp_scope = 'question';
}
require_once '../init.php';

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

if ($assess2Sandboxed) {
  // Served on the sandbox domain only with a scope signature minted by
  // the main-domain launch - see includes/sandboxconduitscope.php
  require_once '../includes/sandboxconduitscope.php';
  $sandboxSig = sandboxLaunchGate('assess2', ['cid'=>$cid, 'aid'=>$aid]);
}

$from = $_GET['from'] ?? '';

$isltilimited = (isset($_SESSION['ltiitemtype']) && $_SESSION['ltiitemtype']==0);
$inTreeReader = (strpos($_SERVER['HTTP_REFERER'] ?? '','treereader') !== false) || !empty($_GET['treereader']);
$isdiag = isset($_SESSION['isdiag']);
if ($isdiag) {
  $diagid = Sanitize::onlyInt($_SESSION['isdiag']);
  $hideAllHeaderNav = true;
}

if ($isltilimited || $inTreeReader) {
  $flexwidth = true;
  $hideAllHeaderNav = true;
}

// If $CFG['base-domain'] is set, basesiteurl will be based on that.
// If not sandboxing, basesiteurl should be for the only domain anyway.
// Links are to the main site.
$linkBaseUrl = $GLOBALS['basesiteurl'];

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
  // sandboxSelfQs: appended to links to the other sandboxed assess2 pages
  // for this assessment, so they carry the scope signature along
  $placeinhead .= '<script>var imathasSandboxed = true; var sandboxSelfQs = ' . json_encode('&sbsig=' . $sandboxSig) . ';</script>';
}
$placeinhead .= '<link rel="stylesheet" type="text/css" href="'.$staticroot.'/assess2/vue/css/style.css?v=DeWoS0st" />';
$placeinhead .= '<link rel="stylesheet" type="text/css" href="'.$staticroot.'/assess2/print.css?v='.$lastvueupdate.'" media="print">';
$placeinhead .= '<script src="'.$staticroot.'/mathquill/mathquill.min.js?v=070726" type="text/javascript"></script>';
$placeinhead .= '<script src="'.$staticroot.'/javascript/assess2_min.js?v='.$lastvueupdate.'" type="text/javascript"></script>';
$placeinhead .= '<script src="'.$staticroot.'/javascript/rubric_min.js?v=102226" type="text/javascript"></script>';
$placeinhead .= '<script src="'.$staticroot.'/javascript/gb-scoretools.js?v=092626" type="text/javascript"></script>';
$placeinhead .= '<link rel="stylesheet" type="text/css" href="'.$staticroot.'/mathquill/mathquill-basic.css?v=112226">
  <link rel="stylesheet" type="text/css" href="'.$staticroot.'/mathquill/mqeditor.css?v='.$lastvueupdate.'">';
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
  // Absolute links; these pages are only ever served from the main site.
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
  echo '<script defer="defer" src="'.$staticroot.'/assess2/vue/js/gbviewassess-legacy.js?v=Bb184_nZ"></script>';
} else {
?>
<script defer="defer" type="module" src="<?php echo $staticroot;?>/assess2/vue/js/gbviewassess.js?v=CulROw9R"></script>
<script defer="defer" nomodule src="<?php echo $staticroot;?>/assess2/vue/js/gbviewassess-legacy.js?v=Bb184_nZ"></script>
<?php
}

if ($assess2Sandboxed) {
  $conduitParams = issueSandboxConduitScope('assess2', ['cid'=>$cid, 'aid'=>$aid], $sandboxSig);
  $conduitSrc = $GLOBALS['basesiteurl'] . '/assess2/gbviewassess_conduit.php?' . http_build_query($conduitParams);
  // general.js's image_upload_handler (used by tinymce's inline image insert)
  // uses its own independent bridge to #apiconduit, separate from the Vue
  // app's sandboxRpc.js - both listen on the same iframe without conflict, but
  // this one still needs to be wired up explicitly, hence the initSandboxBridge call below.
  // See course/gradeallq2.php's identical call.
?>
<iframe id="apiconduit" title="" src="<?php echo Sanitize::encodeStringForDisplay($conduitSrc); ?>" style="display:none;" aria-hidden="true"></iframe>
<script type="text/javascript">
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
