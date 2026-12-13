<?php
// IMathAS: sandboxed jsxgraph board frame, on the sandbox domain.
//
// For questions whose scripts are disabled, each jsxgraph board runs in its
// own sandboxed iframe (initJsxSandboxes in javascript/AMhelpers2.js). With
// $CFG['sandbox-domain'] set, the frame is this page, served from there with
// allow-same-origin, as question frames (qframe.php) are, so what it loads is
// cached. Without one, the page builds the frame from a srcdoc instead, with
// an opaque origin, which browsers don't cache for.
//
// This page loads the libraries, then waits for its parent to send the board:
//   frame -> page   {imasjsx: 1, type: 'ready'}
//   page -> frame   {imasjsx: 1, type: 'init', label, code, boxes}
// and runs it as the srcdoc would. javascript/jsxframe.js has the rest of the
// protocol. No login, and nothing of its own to protect: it only knows what
// the page sends it.
//
// math (in the URL) is how the frame's math is rendered:
//   shim   the page renders it (mathjaxshim.js): MathJax with SVG output
//   katex  the page renders it with KaTeX; the frame loads KaTeX's stylesheet
//   mj     the frame loads MathJax
//   none   the board has no math
//
// (c) 2026 David Lippman

$isQuestionFrame = true; // allowed on the sandbox domain; see init.php
$init_skip_csrfp = true;
require_once '../init_without_validate.php';
require_once __DIR__ . '/../includes/questionsandbox.php';

// Only on the sandbox domain: anywhere else allow-same-origin would give the
// board code the main site's origin.
if (!qsandbox_is_sandbox_host()) {
    http_response_code(403);
    echo 'Not available on this domain';
    exit;
}

$math = $_GET['math'] ?? 'none';
if (!in_array($math, ['shim', 'katex', 'mj', 'none'], true)) {
    $math = 'none';
}
$uselocaljs = !empty($CFG['GEN']['uselocaljs']);
$abs = function ($url) use ($urlmode) {
    return preg_match('~^https?://~', $url) ? $url :
        $urlmode . Sanitize::domainNameWithPort($_SERVER['HTTP_HOST']) . $url;
};
// as jsxMathJaxBase in AMhelpers2.js
$mjbase = $uselocaljs ? $abs($staticroot . '/javascript/mathjax4/') : 'https://cdn.jsdelivr.net/npm/mathjax@4/';

// As the srcdoc's CSP (jsxFrameDoc). The browser sandboxes this page however
// it's loaded, not just when framed with a sandbox attribute. The only place
// it may connect to is where MathJax's speech worker gets its rule files,
// when it loads MathJax.
$connect = "'none'";
if ($math === 'mj' && preg_match('~^https?://[^\s;,\'"]+$~', $mjbase)) {
    $connect = $mjbase . 'sre/mathmaps/';
}
header('Content-Security-Policy: sandbox allow-scripts allow-same-origin; ' .
    "connect-src $connect; form-action 'none'; base-uri 'none'; object-src 'none'");
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');

function jsxframe_src(string $url): string {
    return '<script src="' . Sanitize::encodeStringForDisplay($url) . '"></script>';
}
function jsxframe_css(string $url): string {
    return '<link rel="stylesheet" href="' . Sanitize::encodeStringForDisplay($url) . '">';
}

$lib = $staticroot . '/assessment/libs/';
echo '<!DOCTYPE html><html><head><meta charset="utf-8">';
echo '<title>' . Sanitize::encodeStringForDisplay(_('Interactive graph')) . '</title>';
if ($math === 'mj') {
    // as jsxMathJaxHead in AMhelpers2.js, and header.php
    $mj4 = $mjbase . 'startup.js' . ($uselocaljs ? '?ver=020426' : '');
    echo '<script>var mathjaxdisp = 9; var uselocaljs = ' . ($uselocaljs ? 'true' : 'false') .
        '; var staticroot = ' . json_encode($staticroot, JSON_HEX_TAG | JSON_UNESCAPED_SLASHES) .
        '; function sendLTIresizemsg() {}</script>';
    echo '<script nomodule>mathjaxdisp = 8;</script>';
    echo jsxframe_src($staticroot . '/javascript/mathjaxconfig.js?v=121326');
    echo '<script type="module" src="' . Sanitize::encodeStringForDisplay($mj4) . '" id="MathJax-script"></script>';
    echo '<script nomodule id="MathJax-script-fb" src="https://cdn.jsdelivr.net/npm/mathjax@3/es5/startup.js"></script>';
} else if ($math === 'katex') {
    echo jsxframe_css($staticroot . '/katex/katex.min.css');
}
if ($math === 'shim' || $math === 'katex') {
    echo jsxframe_src($staticroot . '/javascript/mathjaxshim.js?v=121326');
}
// keep the versions in step with jsxFrameDoc in AMhelpers2.js
echo jsxframe_css($lib . 'jsxgraph.min.css');
echo '<style>html,body{margin:0;padding:0;height:100%;overflow:hidden;background:#fff}</style>';
echo jsxframe_src($lib . 'jsxgraphcore.js?v=100626');
echo jsxframe_src($staticroot . '/javascript/mathparser_min.js?v=120526');
echo '</head><body>';
// jsxframe.js reads the box snapshot and the page's origin when it loads, so
// it's loaded once the board has come
$frameJs = json_encode($staticroot . '/javascript/jsxframe.js?v=121326', JSON_HEX_TAG | JSON_UNESCAPED_SLASHES);
echo <<<HTML
<script>
(function () {
  'use strict';
  var started = false;
  window.addEventListener('message', function (e) {
    var d = e.data;
    if (started || e.source !== window.parent || !d || typeof d !== 'object' ||
      d.imasjsx !== 1 || d.type !== 'init' || typeof d.label !== 'string' ||
      !/^\\w+$/.test(d.label) || typeof d.code !== 'string'
    ) {
      return;
    }
    started = true;
    window.imasJsxBoxes = (d.boxes && typeof d.boxes === 'object') ? d.boxes : {};
    window.imasJsxHostOrigin = e.origin;
    var board = document.createElement('div');
    board.id = 'jxgboard_' + d.label;
    board.style.cssText = 'width:100%;height:100%';
    document.body.appendChild(board);
    var s = document.createElement('script');
    s.src = $frameJs;
    s.onload = function () {
      var c = document.createElement('script');
      c.textContent = d.code;
      document.body.appendChild(c);
      window.imasJsxRun();
    };
    document.head.appendChild(s);
  });
  // the page's origin isn't known until it answers; this says nothing
  window.parent.postMessage({ imasjsx: 1, type: 'ready' }, '*');
})();
</script>
</body></html>
HTML;
