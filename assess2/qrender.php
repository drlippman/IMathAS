<?php
// IMathAS: sandbox-domain question renderer for the gradebook pages.
//
// Loaded in ONE iframe by a main-domain gradebook page (the "shell" - see
// javascript/qrenderhost.js). The shell fetches gradebook data itself and
// postMessages only anonymous render payloads ({id, html, jsparams}) in here;
// this page lays them out as "slots" separated by "spacers" that the shell
// overlays its own (identity/score) UI on. See gradebook-isolation-plan.md.
//
// This page must never see user data:
//  - no session: $init_skip_validate, so validate.php/session_start never run
//  - everything it needs to pick scripts (math/graph display prefs, theme)
//    comes in the query string from the shell, and is validated here
//  - only served on $CFG['sandbox-domain'], so question script in here is
//    never same-origin with the shell
//
// Question script in here still carries the user's sandbox-host cookies on
// any request it makes - that's what the Sec-Fetch-Dest guards on the legacy
// gradebook pages and the sandbox-host audit are for (plan Phases 4/5).

$init_skip_validate = true;
require_once '../init.php';

$sandboxDomain = rtrim($CFG['sandbox-domain'] ?? '', '/');
$sandboxHostPort = preg_replace('#^https?://#i', '', $sandboxDomain);
if ($sandboxDomain === '' || empty($CFG['base-domain']) ||
    !isset($_SERVER['HTTP_HOST']) || strcasecmp($_SERVER['HTTP_HOST'], $sandboxHostPort) !== 0
) {
    // Off the sandbox host, question script would be same-origin with
    // whatever main-domain page framed it. Refuse rather than degrade.
    http_response_code(403);
    echo 'Renderer is only available on the sandbox domain';
    exit;
}

// Origin of the shell. init.php sets basesiteurl from base-domain when set,
// which is required above (otherwise basesiteurl would be the sandbox host).
$mainParts = parse_url($GLOBALS['basesiteurl']);
$mainOrigin = $mainParts['scheme'] . '://' . $mainParts['host'] .
    (isset($mainParts['port']) ? ':' . $mainParts['port'] : '');

// Display prefs - normally from the session; here from the shell.
$mathdisp = isset($_GET['mathdisp']) ? intval($_GET['mathdisp']) : 1;
if (!in_array($mathdisp, [0, 1, 2, 6, 8])) {
    $mathdisp = 1;
}
$graphdisp = (isset($_GET['graphdisp']) && $_GET['graphdisp'] === '0') ? 0 : 1;
// page context, for page-specific display rules ('gaq' = gradeallq2)
$ctx = (isset($_GET['ctx']) && preg_match('/^\w{1,16}$/', $_GET['ctx'])) ? $_GET['ctx'] : '';
$coursetheme = null;
if (!empty($_GET['theme']) && preg_match('/^[\w.-]+\.css$/', $_GET['theme']) &&
    file_exists(__DIR__ . '/../themes/' . str_replace(['_fw1920', '_fw1000', '_fw'], '', $_GET['theme']))
) {
    $coursetheme = $_GET['theme'];
}
require_once '../includes/coursethemesetup.php';
$mathdarkbg = ($coursetheme !== null && strpos($coursetheme, '_dark') !== false);

header('Content-Type: text/html; charset=utf-8');
header('Referrer-Policy: no-referrer');
header('X-Content-Type-Options: nosniff');
// Contains no user data, and only varies by query string.
header('Cache-Control: public, max-age=600');

// Egress CSP (defense in depth; this page holds no identity to leak).
// connect-src keeps question script from fetch/XHR/beacon/WebSocket to
// anywhere but what the question stack needs - in particular never the main
// domain, where requests would carry the user's session (same-site cookies).
// It does NOT cover <img>/<iframe>/<script> loads: questions use arbitrary
// external images, embeds and scripts, so those stay open (see
// gradebook-isolation-plan.md, Phase 5). Sites can add hosts with
// $CFG['qrender-connect-src'] (array of CSP host sources).
$connectSrc = ["'self'", 'https://cdn.jsdelivr.net', 'https://*.geogebra.org', 'https://*.desmos.com'];
if (preg_match('#^https?://#i', $staticroot)) {
    $staticParts = parse_url($staticroot);
    $connectSrc[] = $staticParts['scheme'] . '://' . $staticParts['host'] .
        (isset($staticParts['port']) ? ':' . $staticParts['port'] : '');
}
if (!empty($CFG['S3']['altendpoint'])) {
    $connectSrc[] = 'https://' . $CFG['S3']['altendpoint'];
}
if (!empty($GLOBALS['AWSbucket'])) {
    $connectSrc[] = 'https://' . $GLOBALS['AWSbucket'] . '.s3.' .
        (!empty($CFG['S3']['region']) ? $CFG['S3']['region'] . '.' : '') . 'amazonaws.com';
}
if (!empty($CFG['qrender-connect-src'])) {
    $connectSrc = array_merge($connectSrc, (array)$CFG['qrender-connect-src']);
}
$connectSrc = array_filter(array_unique($connectSrc), function ($v) use ($mainOrigin) {
    // no CR/LF/;/, (would add directives), and never the main origin
    return !preg_match('/[\s;,]/', $v) && strcasecmp(rtrim($v, '/'), $mainOrigin) !== 0;
});
header("Content-Security-Policy: connect-src " . implode(' ', $connectSrc) .
    "; form-action 'none'; base-uri 'none'");
?><!DOCTYPE html>
<html lang="<?php echo Sanitize::encodeStringForDisplay($CFG['locale'] ?? 'en'); ?>">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Question renderer</title>
<?php require_once '../includes/jqueryload.php'; ?>
<link rel="stylesheet" href="<?php echo $staticroot; ?>/imascore.css?ver=102426" type="text/css">
<link rel="stylesheet" type="text/css" href="<?php echo $staticroot; ?>/assess2/vue/css/style.css?v=Bs4NPgP0" />
<link rel="stylesheet" type="text/css" href="<?php echo $staticroot; ?>/mathquill/mathquill-basic.css?v=112226">
<link rel="stylesheet" type="text/css" href="<?php echo $staticroot; ?>/mathquill/mqeditor.css?v=<?php echo $lastvueupdate; ?>">
<script>
var imasroot = <?php echo json_encode($imasroot); ?>; var cid = 0;
var basesiteurl = <?php echo json_encode($GLOBALS['basesiteurl']); ?>;
var staticroot = <?php echo json_encode($staticroot); ?>;
var sandboxDomainOrigin = <?php echo json_encode($sandboxDomain); ?>;
var uselocaljs = <?php echo !empty($CFG['GEN']['uselocaljs']) ? 'true' : 'false'; ?>;
var usertype = 0;
var imathasSandboxed = true;
var qrenderMainOrigin = <?php echo json_encode($mainOrigin); ?>;
<?php if (!empty($CFG['nocommathousandsseparator'])) { echo 'var commasep = false;'; } ?>
<?php if (isset($CFG['S3']['altendpoint'])) { echo 'var altfilesendpoint = ' . json_encode($CFG['S3']['altendpoint']) . ';'; } ?>
</script>
<script src="<?php echo $staticroot; ?>/javascript/general.js?v=102726"></script>
<?php
if (isset($CFG['GEN']['allowedImgDomains'])) {
    echo '<script>allowedImgDomains = ' . $CFG['GEN']['allowedImgDomains'] . ';</script>';
}
if (isset($CFG['locale'])) {
    $lang = substr($CFG['locale'], 0, 2);
    if (file_exists(__DIR__ . '/../i18n/locale/' . $lang . '/messages.js')) {
        echo '<script src="' . $staticroot . '/i18n/locale/' . $lang . '/messages.js"></script>';
    }
}
// Math renderer - mirrors header.php's $_SESSION['mathdisp'] branches
if ($mathdisp == 6 || $mathdisp == 2) {
    echo '<script>var AMTcgiloc = ' . json_encode($mathimgurl ?? '') . ';';
    if (!empty($CFG['GEN']['mathcgisvg'])) {
        echo 'var AMTcgilocUseSVG = true;';
    }
    if ($mathdisp == 2 && $mathdarkbg) {
        echo 'var mathbg = "dark";';
    }
    echo '</script>';
    echo '<script src="' . $staticroot . '/javascript/ASCIIMathTeXImg_min.js?ver=061426"></script>' . "\n";
}
if ($mathdisp == 6) {
    echo '<script src="' . $staticroot . '/katex/katex.min.js"></script>';
    echo '<link rel="stylesheet" href="' . $staticroot . '/katex/katex.min.css">';
    echo '<script src="' . $staticroot . '/katex/auto-render.js?v=111025"></script>';
    echo '<script>setupKatexAutoRender();</script>';
    echo '<script>noMathRender = false; var usingASCIIMath = true; var AMnoMathML = true; var MathJaxCompatible = true; var mathRenderer = "Katex";</script>';
} else if ($mathdisp == 2) {
    echo "<script>var usingASCIIMath = false; var AMnoMathML=true; var MathJaxCompatible = false; var mathRenderer=\"Image\";function rendermathnode(el,callback) {AMprocessNode(el); if(typeof callback=='function'){callback();}}</script>";
} else if ($mathdisp == 8) {
    echo '<script>var mathjaxdisp = 8;</script>';
    echo '<script src="' . $staticroot . '/javascript/mathjaxconfig.js?ver=061426"></script>' . "\n";
    echo '<script src="https://cdn.jsdelivr.net/npm/mathjax@3/es5/startup.js" id="MathJax-script"></script>';
    echo '<style>span.AM { font-size: 105%;} </style>';
} else if ($mathdisp > 0) {
    echo '<script>var mathjaxdisp = 9;</script>';
    echo '<script nomodule>mathjaxdisp = 8;</script>';
    echo '<script src="' . $staticroot . '/javascript/mathjaxconfig.js?ver=061426"></script>' . "\n";
    if (!empty($CFG['GEN']['uselocaljs'])) {
        echo '<script type="module" src="' . $staticroot . '/javascript/mathjax4/startup.js?ver=020426" id="MathJax-script"></script>';
    } else {
        echo '<script type="module" src="https://cdn.jsdelivr.net/npm/mathjax@4/startup.js" id="MathJax-script"></script>';
    }
    echo '<script nomodule src="https://cdn.jsdelivr.net/npm/mathjax@3/es5/startup.js" id="MathJax-script-fb"></script>';
    echo '<style>span.AM { font-size: 105%;} </style>';
} else {
    echo "<script>var usingASCIIMath = false; var AMnoMathML=true; var MathJaxCompatible = false; var mathRenderer=\"none\";function rendermathnode(el,callback) {if(typeof callback=='function'){callback();}}</script>";
}
echo '<script src="' . $staticroot . '/javascript/mathparser_min.js?v=031126"></script>' . "\n";
if ($graphdisp == 1) {
    echo '<script src="' . $staticroot . '/javascript/ASCIIsvg_min.js?v=102226"></script>' . "\n";
    echo '<script>var usingASCIISvg = true;</script>';
} else {
    echo '<script>var usingASCIISvg = false; var ASnoSVG=true;</script>';
}
?>
<script src="<?php echo $staticroot; ?>/mathquill/mathquill.min.js?v=070726"></script>
<script src="<?php echo $staticroot; ?>/javascript/assess2_min.js?v=<?php echo $lastvueupdate; ?>"></script>
<script src="<?php echo $staticroot; ?>/javascript/gb-scoretools.js?v=120126"></script>
<?php
if ($coursetheme !== null) {
    echo '<link rel="stylesheet" href="' . $staticroot . '/themes/' . Sanitize::encodeStringForDisplay($coursetheme) . '?v=081225" type="text/css">';
}
?>
<link rel="stylesheet" href="<?php echo $staticroot; ?>/handheld.css?v=071320" media="only screen and (max-width:480px)">
<style>
html, body { margin: 0; padding: 0; background: transparent; overflow: hidden; }
/* the shell sizes this frame to the full content height; it never scrolls */
#qrender-root { padding: 0 2px; }
.qrender-spacer { display: block; width: 100%; }
.qrender-slot { display: flow-root; }
.qrender-slot:focus { outline: 2px solid #1a73e8; outline-offset: 2px; }
.qrender-skip { position: absolute; left: -10000px; }
.qrender-skip:focus { position: static; display: inline-block; margin: 2px 0; }
<?php if ($ctx === 'gaq') { ?>
p.tips { display: none; } .hideongradeall { display: none; } .pseudohidden { visibility: hidden; position: absolute; }
<?php } ?>
<?php if ($ctx === 'gaq' || $ctx === 'gbv') { ?>
/* the shell draws each row's top (header) and bottom (scores); close the box */
.qrender-slot { border-left: 1px solid #ccc; border-right: 1px solid #ccc; }
<?php } ?>
</style>
</head>
<body class="qrender">
<div id="qrender-root" role="presentation"></div>
<div id="ehdd" class="ehdd" style="display:none;">
  <span id="ehddtext"></span>
  <span onclick="showeh(curehdd);" style="cursor:pointer;"><?php echo _('[more..]'); ?></span>
</div>
<div id="eh" class="eh"></div>
<script src="<?php echo $staticroot; ?>/javascript/qrenderframe.js?v=120126c"></script>
</body>
</html>
