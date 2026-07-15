<?php
// IMathAS: Assess2 gradebook details page - sandboxed player content
// Loaded only inside a sandboxed (no allow-same-origin) iframe hosted by
// gbviewassess.php. Renders untrusted, instructor-authored question content,
// so this page must never hold a valid CSRF token and must never make a
// real network request itself - every save/load call is proxied through
// the wrapper via postMessage (see assess2/vue-src/src/sandboxRpc.js and
// javascript/sandboxproxy.js). Re-runs the same auth checks as the wrapper
// independently, since this file is reachable directly by URL too.

$init_skip_csrfp = true;
require_once '../init.php';
// Defense-in-depth alongside the iframe's own sandbox attribute (redundant
// with it, but survives cases where the attribute itself gets stripped or
// misapplied, e.g. by a proxy or a future markup change). Tokens must match
// the iframe's own sandbox="..." attribute exactly - the CSP header and the
// iframe attribute are two separate, intersecting restriction sets, so a
// token missing from either one is not granted. This page's iframe always
// includes allow-same-origin now (sandbox-domain is required - see
// gbviewassess.php), so this header must too, or it would silently revoke it.
header('Content-Security-Policy: sandbox allow-scripts allow-forms allow-top-navigation-by-user-activation allow-popups allow-downloads allow-same-origin');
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
$stu = Sanitize::onlyInt($_GET['stu'] ?? 0);

$from = $_GET['from'] ?? '';
if ($from=='isolate') {
  $exitUrl =  $GLOBALS['basesiteurl'] . "/course/isolateassessgrade.php?stu=$stu&cid=$cid&aid=$aid";
} else if ($from=='gisolate') {
  $exitUrl = $GLOBALS['basesiteurl'] . "/course/isolateassessbygroup.php?stu=$stu&cid=$cid&aid=$aid";
} else if ($from=='stugrp') {
  $exitUrl = $GLOBALS['basesiteurl'] . "/course/managestugrps.php?cid=$cid&aid=$aid";
} else if ($from=='gbtesting') {
  $exitUrl = $GLOBALS['basesiteurl'] . "/course/gb-testing.php?stu=$stu&cid=$cid";
} else {
  $exitUrl = $GLOBALS['basesiteurl'] . "/course/gradebook.php?stu=$stu&cid=$cid";
}

$isltilimited = (isset($_SESSION['ltiitemtype']) && $_SESSION['ltiitemtype']==0);
$inTreeReader = (strpos($_SERVER['HTTP_REFERER'] ?? '','treereader') !== false);

// The wrapper passes its own origin explicitly (see gbviewassess.php) since
// this frame may be served from a different domain than the wrapper (see
// $CFG['assess2-sandbox-domain']), in which case deriving it from this
// request's own HTTP_HOST would compute the frame's host, not the
// wrapper's. Falls back to self-derivation only if it's somehow missing.
if (isset($_GET['wraporigin']) && preg_match('/^https?:\/\/[a-zA-Z0-9.\-]+(:\d+)?$/', $_GET['wraporigin'])) {
  $wrapperOrigin = $_GET['wraporigin'];
} else {
  if (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS']=='on') {
    $urlmode = 'https://';
  } else if (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && $_SERVER['HTTP_X_FORWARDED_PROTO']=='https') {
    $urlmode = 'https://';
  } else {
    $urlmode = 'http://';
  }
  $wrapperOrigin = $urlmode . Sanitize::domainNameWithPort($_SERVER['HTTP_HOST']);
}

$nologo = true;
$useeditor = "noinit";
?><!DOCTYPE html>
<html lang="<?php echo isset($CFG['locale']) ? $CFG['locale'] : 'en'; ?>">
<head>
<title><?php echo $installname; ?> - <?php echo _('Assessment Detail'); ?></title>
<meta http-equiv="Content-Type" content="text/html;charset=utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<link rel="stylesheet" href="<?php echo $staticroot . "/imascore.css?ver=071226";?>" type="text/css">
<?php
require_once "../includes/coursethemesetup.php";
require_once "../includes/jqueryload.php";
require_once "../includes/assessmentscripts.php";
if (isset($coursetheme)) {
  echo '<link rel="stylesheet" href="'. $staticroot . "/themes/$coursetheme?v=081225\" type=\"text/css\">";
}
?>
<script type="text/javascript">
var imathasSandboxed = true;
var wrapperOrigin = <?php echo json_encode($wrapperOrigin); ?>;
// Built from wrapperOrigin, not $GLOBALS['basesiteurl'] - that's computed
// from *this* request's own HTTP_HOST, which is the sandbox domain here,
// not the wrapper's. Any URL built from a wrong APIbase (e.g. GB_show
// bridging) would silently fail the wrapper's own allowlist checks, which
// are built from the wrapper's own correct basesiteurl.
var APIbase = <?php echo json_encode($wrapperOrigin.$imasroot.'/assess2/'); ?>;
var exiturl = <?php echo ($isltilimited || $inTreeReader) ? '""' : json_encode($exitUrl); ?>;
</script>
<link rel="stylesheet" type="text/css" href="<?php echo $staticroot;?>/assess2/vue/css/style.css?v=DeWoS0st" />
<link rel="stylesheet" type="text/css" href="<?php echo $staticroot;?>/assess2/print.css?v=<?php echo $lastvueupdate;?>" media="print">
<script src="<?php echo $staticroot;?>/mathquill/mathquill.min.js?v=070726" type="text/javascript"></script>
<script src="<?php echo $staticroot;?>/javascript/assess2_min.js?v=<?php echo $lastvueupdate;?>" type="text/javascript"></script>
<script src="<?php echo $staticroot;?>/javascript/rubric_min.js?v=101025" type="text/javascript"></script>
<script src="<?php echo $staticroot;?>/javascript/gb-scoretools.js?v=022325" type="text/javascript"></script>
<link rel="stylesheet" type="text/css" href="<?php echo $staticroot;?>/mathquill/mathquill-basic.css?v=070726">
<link rel="stylesheet" type="text/css" href="<?php echo $staticroot;?>/mathquill/mqeditor.css?v=020226">
</head>
<?php if ($isfw!==false) { ?>
<body class="fw<?php echo $isfw; ?>">
<?php } else { ?>
<body class="notfw">
<?php } ?>
<noscript>
  <strong>We're sorry but <?php echo $installname; ?> doesn't work properly without JavaScript enabled. Please enable it to continue.</strong>
</noscript>
<div id="app"></div>

<script defer="defer" type="module" src="<?php echo $staticroot;?>/assess2/vue/js/gbviewassess.js?v=DRUXi8g0"></script>
<script defer="defer" nomodule src="<?php echo $staticroot;?>/assess2/vue/js/gbviewassess-legacy.js?v=D83SX2RZ"></script>
<div id="ehdd" class="ehdd" style="display:none;">
  <span id="ehddtext"></span>
  <span onclick="showeh(curehdd);" style="cursor:pointer;"><?php echo _('[more..]'); ?></span>
</div>
<div id="eh" class="eh"></div>
<script>
if (typeof ResizeObserver !== 'undefined') {
  new ResizeObserver(function() { if (typeof sendLTIresizemsg === 'function') { sendLTIresizemsg(); } }).observe(document.body);
}
window.addEventListener('load', function() { if (typeof sendLTIresizemsg === 'function') { sendLTIresizemsg(); } });
window.addEventListener('resize', function() { if (typeof sendLTIresizemsg === 'function') { sendLTIresizemsg(); } });
// Same hook header.php wires up for LTI-embedded pages (MathJax/Katex typeset
// asynchronously and can change body height well after load/ResizeObserver's
// first pass) - always needed here since this frame is always embedded,
// unlike header.php's page which only sometimes is.
if (typeof mathRenderer !== "undefined" && mathRenderer === "Katex") {
  window.katexDoneCallback = window.sendLTIresizemsg;
} else if (typeof jQuery !== 'undefined') {
  jQuery(function() { if (typeof sendLTIresizemsg === 'function') { sendLTIresizemsg(); } });
}
</script>
</body>
</html>
