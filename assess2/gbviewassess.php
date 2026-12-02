<?php
// IMathAS: Assess2 gradebook details page
// (c) 2019 David Lippman

// Always served from the main domain. When $CFG['sandbox-domain'] is set,
// question content renders in a sandboxed frame there instead of on this
// page ("framed" mode - see vue-src/src/gbviewassess/GbFramedQuestions.vue
// and gradebook-isolation-plan.md); names, scores and saves stay here.
require_once '../includes/sanitize.php';
require_once '../config.php';
$sandboxDomain = rtrim($CFG['sandbox-domain'] ?? '', '/');
$gbviewFramed = $sandboxDomain !== '';
if ($gbviewFramed && !empty($CFG['base-domain'])) {
  // old links/bookmarks to the sandbox-domain version of this page
  $sandboxHostPort = preg_replace('#^https?://#i', '', $sandboxDomain);
  if (isset($_SERVER['HTTP_HOST']) && strcasecmp($_SERVER['HTTP_HOST'], $sandboxHostPort) === 0) {
    $query = $_GET;
    unset($query['sbsig'], $query['saved']);
    header('Location: ' . rtrim($CFG['base-domain'], '/') . $imasroot . '/assess2/gbviewassess.php?' . http_build_query($query));
    exit;
  }
}
$init_csrfp_scope = 'question';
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

if ($gbviewFramed && empty($CFG['base-domain'])) {
  echo "Configuration error: \$CFG['sandbox-domain'] requires \$CFG['base-domain'] to also be set.";
  exit;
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
if ($gbviewFramed) {
  $sbParts = parse_url($sandboxDomain);
  $gbvSandboxOrigin = $sbParts['scheme'] . '://' . $sbParts['host'] .
    (isset($sbParts['port']) ? ':' . $sbParts['port'] : '');
  $gbvRendererUrl = $GLOBALS['sandboxbaseurl'] . '/assess2/qrender.php?' . http_build_query([
    'mathdisp' => $_SESSION['mathdisp'] ?? 1,
    'graphdisp' => $_SESSION['graphdisp'] ?? 1,
    'theme' => $coursetheme ?? '',
    'ctx' => 'gbv',
  ]);
  // The renderer may only navigate within the sandbox origin (frame-src is
  // checked on child-frame navigations too). The one main-site page allowed
  // is sendmsgmodal.php, which the GB_show modal frames (Message student,
  // Use in message, Message owner). It's listed as an exact path, not the
  // whole main origin, so question script can't navigate its frame to an
  // arbitrary main-site page. That page doesn't run question script: a
  // quoted question goes through printfilter() and into the editor
  // textarea, and the renderer frame has no allow-forms, so it can't send.
  // (CSP ignores paths after a redirect, so validate.php's fixed redirects,
  // e.g. to forms.php for a forced password change, are allowed too.)
  $gbvMsgModalUrl = $linkBaseUrl . '/course/sendmsgmodal.php';
  header("Content-Security-Policy: frame-src $gbvSandboxOrigin $gbvMsgModalUrl");
  $placeinhead .= '<script>var qrenderConfig = ' . json_encode([
    'rendererUrl' => $gbvRendererUrl,
    'sandboxOrigin' => $gbvSandboxOrigin,
    'mqEnabled' => true,
  ]) . ';</script>';
  $placeinhead .= '<script src="'.$staticroot.'/javascript/qrenderhost.js?v=120126i" type="text/javascript"></script>';
}
$placeinhead .= '<link rel="stylesheet" type="text/css" href="'.$staticroot.'/assess2/vue/css/style.css?v=Bs4NPgP0" />';
$placeinhead .= '<link rel="stylesheet" type="text/css" href="'.$staticroot.'/assess2/print.css?v='.$lastvueupdate.'" media="print">';
$placeinhead .= '<script src="'.$staticroot.'/mathquill/mathquill.min.js?v=070726" type="text/javascript"></script>';
$placeinhead .= '<script src="'.$staticroot.'/javascript/assess2_min.js?v='.$lastvueupdate.'" type="text/javascript"></script>';
$placeinhead .= '<script src="'.$staticroot.'/javascript/rubric_min.js?v=102226" type="text/javascript"></script>';
$placeinhead .= '<script src="'.$staticroot.'/javascript/gb-scoretools.js?v=120126" type="text/javascript"></script>';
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
  echo '<script defer="defer" src="'.$staticroot.'/assess2/vue/js/gbviewassess-legacy.js?v=Vp1SvFrb"></script>';
} else {
?>
<script defer="defer" type="module" src="<?php echo $staticroot;?>/assess2/vue/js/gbviewassess.js?v=D_zzWD1y"></script>
<script defer="defer" nomodule src="<?php echo $staticroot;?>/assess2/vue/js/gbviewassess-legacy.js?v=Vp1SvFrb"></script>
<?php
}

$placeinfooter = '<div id="ehdd" class="ehdd" style="display:none;">
  <span id="ehddtext"></span>
  <span onclick="showeh(curehdd);" style="cursor:pointer;">'._('[more..]').'</span>
</div>
<div id="eh" class="eh"></div>';
require_once '../footer.php';
