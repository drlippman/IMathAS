<?php
// IMathAS: question sandbox frame.
//
// Shows one question that uses scripts, in a sandboxed iframe inside the page
// that displays it (see includes/questionsandbox.php). The frame has an opaque
// origin, or the sandbox domain's, never the main site's, so the question's
// scripts can't touch the page, its session or its data.
//
// No login: the page sends the question HTML and params by postMessage
// (javascript/qsandboxframe.js), so this page has nothing of its own to
// protect. Display preferences come in the URL, as there's no session.
//
// (c) 2026 David Lippman

$isQuestionFrame = true; // allowed on the sandbox domain; see init.php
$init_skip_csrfp = true;
require_once '../init_without_validate.php';

require_once __DIR__ . '/../includes/questionsandbox.php';
if (!qsandbox_enabled()) {
    echo 'Question sandbox is not enabled';
    exit;
}

// This page runs whatever HTML it's sent, so the browser must sandbox it
// however it's loaded, not just when our pages frame it with a sandbox
// attribute: another site could frame it without one, or question script
// could load it in a frame of its own. The CSP sandbox does that. Only on
// the sandbox domain does it keep its (real) origin, and with a sandbox
// domain set it isn't served from this site at all, where that origin
// would be the main site's.
$onSandboxHost = qsandbox_is_sandbox_host();
if (!$onSandboxHost && qsandbox_origin() !== '') {
    http_response_code(403);
    echo 'Not available on this domain';
    exit;
}
header('Content-Security-Policy: sandbox allow-scripts allow-popups allow-popups-to-escape-sandbox allow-modals' .
    ($onSandboxHost ? ' allow-same-origin' : ''));
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');

$assessver = 2;
$courseUIver = 2;
$assessUIver = 2;

// no session is started: header.php reads display prefs from here
$_SESSION = array();
$prefs = array(
    'mathdisp' => [1, 0, 9],
    'graphdisp' => [1, 0, 3],
    'useed' => [1, 0, 1],
);
foreach ($prefs as $key => $range) {
    $val = isset($_GET[$key]) ? intval($_GET[$key]) : $range[0];
    if ($val < $range[1] || $val > $range[2]) {
        $val = $range[0];
    }
    $_SESSION[$key] = $val;
}
$_SESSION['userprefs'] = array(
    'mathdisp' => $_SESSION['mathdisp'],
    'graphdisp' => $_SESSION['graphdisp'],
    'useed' => $_SESSION['useed'],
);
if (isset($_GET['theme']) && preg_match('/^[\w\-]+\.css$/', $_GET['theme']) &&
    file_exists(__DIR__ . '/../themes/' . $_GET['theme'])
) {
    $coursetheme = $_GET['theme'];
}
if ($_SESSION['useed'] == 1) {
    $useeditor = 'noinit'; // for essay answer boxes
}
// mjsvg: the page has MathJax with SVG output, and will render this frame's
// math, so header.php loads a stand-in (javascript/mathjaxshim.js) in place
// of MathJax
$mathjaxshim = (($_GET['mjsvg'] ?? '') === '1' &&
    qsandbox_math_shim_ok($_SESSION['mathdisp'], $_SESSION['graphdisp']));

$placeinhead = '<link rel="stylesheet" type="text/css" href="' . $staticroot . '/assess2/vue/css/style.css?v=' . $lastvueupdate . '" />';
$placeinhead .= '<link rel="stylesheet" type="text/css" href="' . $staticroot . '/assess2/print.css?v=' . $lastvueupdate . '" media="print">';
$placeinhead .= '<script src="' . $staticroot . '/mathquill/mathquill.min.js?v=070726" type="text/javascript"></script>';
if (!empty($CFG['assess2-use-vue-dev'])) {
    $placeinhead .= '<script src="' . $staticroot . '/javascript/drawing.js?v=041920" type="text/javascript"></script>';
    $placeinhead .= '<script src="' . $staticroot . '/javascript/AMhelpers2.js?v=052120" type="text/javascript"></script>';
    $placeinhead .= '<script src="' . $staticroot . '/javascript/eqntips.js?v=041920" type="text/javascript"></script>';
    $placeinhead .= '<script src="' . $staticroot . '/mathquill/AMtoMQ.js?v=052120" type="text/javascript"></script>';
    $placeinhead .= '<script src="' . $staticroot . '/mathquill/mqeditor.js?v=041920" type="text/javascript"></script>';
    $placeinhead .= '<script src="' . $staticroot . '/mathquill/mqedlayout.js?v=041920" type="text/javascript"></script>';
} else {
    $placeinhead .= '<script src="' . $staticroot . '/javascript/assess2_min.js?v=' . $lastvueupdate . '" type="text/javascript"></script>';
}
$placeinhead .= '<link rel="stylesheet" type="text/css" href="' . $staticroot . '/mathquill/mathquill-basic.css?v=112226">
  <link rel="stylesheet" type="text/css" href="' . $staticroot . '/mathquill/mqeditor.css?v=' . $lastvueupdate . '">';
$placeinhead .= '<style>
  html, body { margin: 0 !important; padding: 0 !important;
    background-color: transparent !important; min-width: 0 !important; }
  /* the page sizes the frame to fit, so no vertical scrolling; wide content
     can scroll sideways */
  html { overflow-x: auto; overflow-y: hidden; }
  .mainbody { margin: 0 !important; padding: 0 !important; }
  #qsbroot { position: relative; display: flow-root; }
  #qsbroot > .questionpane { margin: 0 !important; padding: 0 !important; }
  #qsbroot .question { margin-top: 0 !important; background-image: none !important; }
  #qsbroot .question > p:first-child { padding-top: 0 !important; }
  /* the essay editor when it is inline (see qsandboxframe.js): toolbar and
     content in one box */
  .qsbed { border: 1px solid #ccc; background-color: #fff; margin: 5px; }
  .qsbed .tox.tox-tinymce-inline .tox-editor-header { border: 0;
    border-bottom: 1px solid #ccc; border-radius: 0; }
  .qsbed-body { padding: 0 5px; outline: 0; }
  .tox .tox-dialog [role="tabpanel"] {
    height: auto !important;
    flex-basis: auto !important;
    max-height: calc(100vh - 50px);
  }
  </style>';

$flexwidth = true;
$nologo = true;
$noskipnavlink = true;
$hideAllHeaderNav = true;
$pagetitle = _('Question');
require_once '../header.php';

echo '<div id="qsbroot" class="questionwrap"><div class="questionpane">';
echo '<div class="question" id="qsbquestion"></div>';
echo '</div></div>';
echo '<div id="ehdd" class="ehdd" style="display:none;">
  <span id="ehddtext"></span>
  <span onclick="showeh(curehdd);" style="cursor:pointer;">' . _('[more..]') . '</span>
</div>
<div id="eh" class="eh"></div>';
echo '</div>'; // .mainbody, from header.php
echo '<span class="sr-only" id="statusmsg" aria-live="polite" aria-atomic="true"></span>';
// Loaded here, not in the head: the parser waits for the stylesheets above a
// script to load before running it, and the last of them (the theme) come
// after every script in the head. Without a script after them, the frame
// could say it's ready, and lay out and measure the question, unstyled.
echo '<script src="' . $staticroot . '/javascript/qsandboxframe.js?v=120726c" type="text/javascript"></script>';
echo '</body></html>';
