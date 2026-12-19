<?php
/*
 * Regression tests for the question sandbox's helpers: the per-owner settings
 * in includes/questionsandbox.php, and QuestionHtmlGenerator's private
 * methods that detect, strip and sandbox question writer scripts and scope
 * their styles. Run: php tests/cli/questionhtml_test.php [-v]
 *
 * The private methods are called through reflection, so renaming one means
 * updating it here. If you change their output on purpose, check each
 * changed output by hand before updating it here.
 * See questionsandbox_e2e_test.php for whole questions.
 */

require __DIR__ . '/testlib.php';

$CFG = ['GEN' => ['noFileBrowser' => 1]];
$userid = 5;
$imasroot = '/imas';
$staticroot = '/static';
$_SERVER['HTTP_HOST'] = 'www.test.localhost';
require IMAS_ROOT . '/includes/sanitize.php';
require IMAS_ROOT . '/assess2/questions/QuestionHtmlGenerator.php';
require_once IMAS_ROOT . '/assess2/questions/models/QuestionParams.php';

use IMathAS\assess2\questions\QuestionHtmlGenerator;
use IMathAS\assess2\questions\models\QuestionParams;

$gen = (new ReflectionClass(QuestionHtmlGenerator::class))->newInstanceWithoutConstructor();
(new ReflectionProperty($gen, 'questionParams'))->setValue($gen, (new QuestionParams())->setQuestionNumber(2));
$usesScripts = t_method($gen, 'usesScripts');
$sanitizeWriterText = t_method($gen, 'sanitizeWriterText');
$scopeStyleBlocks = t_method($gen, 'scopeStyleBlocks');
$sandboxMirrors = t_method($gen, 'sandboxMirrors');
$sandboxPlaceholder = t_method($gen, 'sandboxPlaceholder');
$sandboxJsxBoards = t_method($gen, 'sandboxJsxBoards');
$addPlot3dScripts = t_method($gen, 'addPlot3dScripts');

/*
 * Owner settings: each of allow-question-script (default true),
 * allow-question-script-unsandboxed (default false) and allow-question-style
 * (default true) is true, false, or an array of the owner ids it's on for.
 * The sandbox is in use unless no owner may use scripts, or every owner's
 * scripts run on the page.
 */
t_section('owner settings');
$matrix = [
    // [config, owner, script, unsandboxed, style, sandbox in use]
    [[], 5, true, false, true, true],
    [['allow-question-script' => false], 5, false, false, true, false],
    [['allow-question-script' => [5]], 5, true, false, true, true],
    [['allow-question-script' => [6]], '5', false, false, true, true],
    [['allow-question-script' => ['5', 7]], 5, true, false, true, true],
    [['allow-question-script' => []], 5, false, false, true, false],
    [['allow-question-script-unsandboxed' => true], 5, true, true, true, false],
    [['allow-question-script-unsandboxed' => ['5']], 5, true, true, true, true],
    [['allow-question-script-unsandboxed' => [6]], 5, true, false, true, true],
    [['allow-question-script' => false, 'allow-question-script-unsandboxed' => true], 5, false, true, true, false],
    [['allow-question-script' => false, 'allow-question-script-unsandboxed' => [5]], 5, false, true, true, false],
    [['allow-question-style' => false], 5, true, false, false, true],
    [['allow-question-style' => [5]], 5, true, false, true, true],
    [['allow-question-style' => [5]], 0, true, false, false, true],
];
foreach ($matrix as [$cfg, $owner, $script, $unsb, $style, $enabled]) {
    $CFG = $cfg;
    $label = json_encode($cfg) . " owner $owner";
    t_eq("$label: script", qsandbox_owner_allowed('allow-question-script', true, $owner), $script);
    t_eq("$label: unsandboxed", qsandbox_owner_allowed('allow-question-script-unsandboxed', false, $owner), $unsb);
    t_eq("$label: style", qsandbox_owner_allowed('allow-question-style', true, $owner), $style);
    t_eq("$label: sandbox in use", qsandbox_enabled(), $enabled);
}

t_section('sandbox domain');
$CFG = [];
$_SERVER['HTTP_HOST'] = 'www.test.localhost';
t_eq('none set', qsandbox_origin(), '');
t_eq('none set: not sandbox host', qsandbox_is_sandbox_host(), false);
foreach ([
    'https://sb.test.localhost' => 'https://sb.test.localhost',
    'https://SB.test.localhost:8443/some/path' => 'https://sb.test.localhost:8443',
    'http://sb.test.localhost' => 'http://sb.test.localhost',
    'https://www.test.localhost' => '',
    'https://WWW.test.localhost:444' => '',
    'ftp://sb.test.localhost' => '',
    'sb.test.localhost' => '',
    'javascript:alert(1)' => '',
] as $domain => $want) {
    $CFG = ['sandbox-domain' => $domain];
    t_eq("origin for $domain", qsandbox_origin(), $want);
}
$CFG = ['sandbox-domain' => 'https://sb.test.localhost'];
$_SERVER['HTTP_HOST'] = 'SB.test.localhost:443';
t_eq('on sandbox host', qsandbox_is_sandbox_host(), true);
$_SERVER['HTTP_HOST'] = 'www.test.localhost';
t_eq('on main host', qsandbox_is_sandbox_host(), false);

t_section('math shim');
foreach ([[1, 1, true], [1, 2, true], [3, 1, true], [0, 1, false], [2, 1, false], [6, 1, false],
    [1, 0, false], [1, 3, false], ['1', '1', true]] as [$mathdisp, $graphdisp, $want]) {
    t_eq("mathdisp $mathdisp, graphdisp $graphdisp", qsandbox_math_shim_ok($mathdisp, $graphdisp), $want);
}

t_section('head config');
$headcfg = function ($theme) {
    $html = qsandbox_head_config($theme);
    if (!preg_match('~^<script>var qsandboxcfg = (.*);</script>$~s', $html, $m)) {
        return $html;
    }
    return json_decode($m[1], true);
};
$_SESSION = ['mathdisp' => 1, 'graphdisp' => 1, 'useed' => 1];
$lastvueupdate = 'v9';
$CFG = [];
t_eq('sandbox on, no domain', $headcfg('modern.css'), [
    'mathshim' => true,
    'url' => '/imas/assess2/qframe.php?mathdisp=1&graphdisp=1&useed=1&theme=modern.css&v=v9',
    'origin' => null,
    'jsxurl' => '/imas/assess2/jsxframe.php?v=v9',
    'jsxorigin' => null
]);
$CFG = ['sandbox-domain' => 'https://sb.test.localhost'];
$_SESSION['graphdisp'] = 0;
t_eq('sandbox on, domain, bad theme', $headcfg('../x.css'), [
    'mathshim' => false,
    'url' => 'https://sb.test.localhost/imas/assess2/qframe.php?mathdisp=1&graphdisp=0&useed=1&v=v9',
    'origin' => 'https://sb.test.localhost',
    'jsxurl' => 'https://sb.test.localhost/imas/assess2/jsxframe.php?v=v9',
    'jsxorigin' => 'https://sb.test.localhost'
]);
$CFG = ['allow-question-script' => false];
t_eq('sandbox off', $headcfg('modern.css'), [
    'mathshim' => false,
    'jsxurl' => '/imas/assess2/jsxframe.php?v=v9',
    'jsxorigin' => null
]);
$CFG = ['allow-question-script' => false, 'sandbox-domain' => 'https://sb.test.localhost'];
t_eq('sandbox off, domain: jsxgraph frames still use it', $headcfg('modern.css'), [
    'mathshim' => false,
    'jsxurl' => 'https://sb.test.localhost/imas/assess2/jsxframe.php?v=v9',
    'jsxorigin' => 'https://sb.test.localhost'
]);
$lastvueupdate = '</script><script>';
$CFG = [];
t_ok('no tag breakout', strpos(qsandbox_head_config(null), '</script><script>') === false);
$CFG = ['GEN' => ['noFileBrowser' => 1]];

/*
 * Detection: a question is sent to the sandbox if its source or its values
 * have scripts meant to run. Anything missed is stripped, not run.
 */
t_section('usesScripts');
foreach ([
    ['plain text', false],
    ['a < b', false],
    ['<p>once = 3</p>', false],
    ['I know javascript', false],
    [42, false],
    [null, false],
    ['<p onclick="x()">', true],
    ['<P ONCLICK = "x()">', true],
    ['<img src=x onerror=alert(1)>', true],
    ['<script>alert(1)</script>', true],
    ['<SCRIPT src="x.js"></SCRIPT>', true],
    ['<a href="javascript:void(0)">', true],
    ['<a href="JavaScript :void(0)">', true],
    ['<iframe srcdoc="x">', true],
    ['<iframe src="https://x.com">', false],
    ['<svg width="10"><circle r="5"/></svg>', true],
    ['<SVG>', true],
    ['<math><mi>x</mi></math>', true],
    ['<math display="block">', true],
    ['<mathjax>', false],
    ['<svgx>', false],
    ['<img src="a.svg">', false],
    ['x <mathematics', false],
    ["<script data-jsxboard='a'>x</script>", false],
    ['<script src="j.js" data-jsxlib="1"></script><script data-jsxboard="b">y</script>', false],
    ['<script data-jsxboard="b">y</script><script>z</script>', true],
    [['x' => ['<img src=x onerror=alert(1)>']], true],
    [['a', ['b', ['c', '<script>']]], true],
    [[[[[[['<script>']]]]]], false],
    [['a', 'b'], false],
] as [$val, $want]) {
    t_eq('usesScripts ' . json_encode($val), $usesScripts($val), $want);
}

/*
 * Sanitized questions: scripts stripped, style blocks scoped to the question
 * with positioning limited, and moved to the front.
 */
t_section('sanitizeWriterText, styles allowed');
$style = [
    'basic' => [
        '<p onclick="x()">Hi</p><style media="print" onload="alert(1)">p, .a:is(b,c) {color:red} @media (max-width:5px){ body div {x:y} }</style><script>alert(1)</script>',
        "<style media=\"print\">.qscope1 p,\n.qscope1 .a:is(b,c) {color:red}\n@media (max-width:5px) {\n.qscope1 div {x:y}\n}\n</style><p>Hi</p>Scripts Disabled"
    ],
    'comment bypass' => [
        '<style>/* { */ body { display:none } /* } */</style><b>t</b>',
        "<style>.qscope1 { display:none }\n</style><b>t</b>"
    ],
    'import' => [
        '<style>@import url(https://evil/x.css);</style><style>@\69mport "y"; p{a:b} @import "z";</style>',
        "<style>.qscope1 p {a:b}\n</style>"
    ],
    'end tag' => [
        '<STYLE>p{content:"</style/><script>alert(1)</script>"}</STYLE >after<style>p{x:y}</style x>tail',
        "<style>.qscope1 p {content:\"\"}\n</style><style>.qscope1 p {x:y}\n</style>Scripts Disabled\"}aftertail"
    ],
    'unclosed' => [
        'text<style>p{color:red}',
        "<style>.qscope1 p {color:red}\n</style>text"
    ],
    'other question' => [
        '<style>.qscope12 p{a:b} .qscope1 p{c:d}</style>',
        "<style>.qscope1 .qscope12 p {a:b}\n.qscope1 p {c:d}\n</style>"
    ],
    'none' => [
        '<p>plain</p>',
        '<p>plain</p>'
    ],
    'unclosed rule' => [
        '<style>body{display:none</style>',
        "<style>.qscope1 {display:none}\n</style>"
    ],
    'nesting' => [
        '<style>body { x; div {display:none} }</style>',
        ''
    ],
    'siblings' => [
        '<style>body ~ div {display:none} .qscope1 ~ div {color:red}</style>',
        ''
    ],
    'at signs' => [
        '<style>.a{background:url(img@2x.png);content:"a@b"} @media print{.b{c:d}} @keyframes k{from{a:b}}</style><p>x</p>',
        "<style>.qscope1 .a {background:url(\"img@2x.png\");content:\"a@b\"}\n@media print {\n.qscope1 .b {c:d}\n}\n@keyframes k-qscope1 {\nfrom {a:b}\n}\n</style><p>x</p>"
    ],
    'media attribute' => [
        '<style media="screen and (min-width:1px)&quot; onload=&quot;x" type="text/css" id="s">p{a:b}</style>',
        "<style media=\"screen and (min-width:1px)&amp;quot; onload=&amp;quot;x\">.qscope1 p {a:b}\n</style>"
    ],
    'positioning' => [
        '<style>p{position:fixed;z-index:999;color:red}</style>',
        "<style>.qscope1 p {color:red}\n</style>"
    ],
    'full' => [
        '<p onclick="go()">Hi</p><style id="s1" media="screen">:root{--c:red} body p, .a{color:var(--c)} .spin{animation:spin 1s} @keyframes spin{from{a:b}to{c:d}} @font-face{font-family:x;src:url(x)} @import url(y); .qscope1 ~ div{bad:1} @media print{.b{c:d}}</style><script>run()</script>',
        "<style media=\"screen\">.qscope1 {}\n.qscope1 p,\n.qscope1 .a {}\n.qscope1 .spin {animation:spin-qscope1 1s}\n@keyframes spin-qscope1 {\nfrom {a:b}\nto {c:d}\n}\n@media print {\n.qscope1 .b {c:d}\n}\n</style><p>Hi</p>Scripts Disabled"
    ],
];
foreach ($style as $label => [$in, $want]) {
    t_eq($label, $sanitizeWriterText($in, 1, true), $want);
}
t_section('sanitizeWriterText, styles not allowed');
$nostyle = [
    'basic' => [
        '<p onclick="x()">Hi</p><style media="print" onload="alert(1)">p, .a:is(b,c) {color:red} @media (max-width:5px){ body div {x:y} }</style><script>alert(1)</script>',
        '<p>Hi</p>Scripts Disabled'
    ],
    'comment bypass' => [
        '<style>/* { */ body { display:none } /* } */</style><b>t</b>',
        '<b>t</b>'
    ],
    'import' => [
        '<style>@import url(https://evil/x.css);</style><style>@\69mport "y"; p{a:b} @import "z";</style>',
        ''
    ],
    'end tag' => [
        '<STYLE>p{content:"</style/><script>alert(1)</script>"}</STYLE >after<style>p{x:y}</style x>tail',
        'after'
    ],
    'unclosed' => [
        'text<style>p{color:red}',
        'text'
    ],
    'other question' => [
        '<style>.qscope12 p{a:b} .qscope1 p{c:d}</style>',
        ''
    ],
    'none' => [
        '<p>plain</p>',
        '<p>plain</p>'
    ],
    'unclosed rule' => [
        '<style>body{display:none</style>',
        ''
    ],
    'nesting' => [
        '<style>body { x; div {display:none} }</style>',
        ''
    ],
    'siblings' => [
        '<style>body ~ div {display:none} .qscope1 ~ div {color:red}</style>',
        ''
    ],
    'at signs' => [
        '<style>.a{background:url(img@2x.png);content:"a@b"} @media print{.b{c:d}} @keyframes k{from{a:b}}</style><p>x</p>',
        '<p>x</p>'
    ],
    'media attribute' => [
        '<style media="screen and (min-width:1px)&quot; onload=&quot;x" type="text/css" id="s">p{a:b}</style>',
        ''
    ],
    'positioning' => [
        '<style>p{position:fixed;z-index:999;color:red}</style>',
        ''
    ],
    'full' => [
        '<p onclick="go()">Hi</p><style id="s1" media="screen">:root{--c:red} body p, .a{color:var(--c)} .spin{animation:spin 1s} @keyframes spin{from{a:b}to{c:d}} @font-face{font-family:x;src:url(x)} @import url(y); .qscope1 ~ div{bad:1} @media print{.b{c:d}}</style><script>run()</script>',
        '<p>Hi</p>Scripts Disabled'
    ],
];
foreach ($nostyle as $label => [$in, $want]) {
    t_eq($label, $sanitizeWriterText($in, 1, false), $want);
}

/*
 * Questions that aren't sanitized (in the sandbox, or an owner trusted with
 * scripts on the page): styles scoped in place, without positioning limits.
 * Keyframes are renamed on the page, not in the frame.
 */
t_section('scopeStyleBlocks, on the page');
$scoped = [
    'basic' => [
        '<p onclick="x()">Hi</p><style media="print" onload="alert(1)">p, .a:is(b,c) {color:red} @media (max-width:5px){ body div {x:y} }</style><script>alert(1)</script>',
        "<p onclick=\"x()\">Hi</p><style media=\"print\" onload=\"alert(1)\">.qscope1 p,\n.qscope1 .a:is(b,c) {color:red}\n@media (max-width:5px) {\n.qscope1 div {x:y}\n}\n</style><script>alert(1)</script>"
    ],
    'end tag' => [
        '<STYLE>p{content:"</style/><script>alert(1)</script>"}</STYLE >after<style>p{x:y}</style x>tail',
        "<style>.qscope1 p {content:\"\"}\n</style><script>alert(1)</script>\"}</STYLE >after<style>.qscope1 p {x:y}\n</style>tail"
    ],
    'unclosed' => [
        'text<style>p{color:red}',
        "text<style>.qscope1 p {color:red}\n</style>"
    ],
    'positioning' => [
        '<style>p{position:fixed;z-index:999;color:red}</style>',
        "<style>.qscope1 p {position:fixed;z-index:999;color:red}\n</style>"
    ],
    'full' => [
        '<p onclick="go()">Hi</p><style id="s1" media="screen">:root{--c:red} body p, .a{color:var(--c)} .spin{animation:spin 1s} @keyframes spin{from{a:b}to{c:d}} @font-face{font-family:x;src:url(x)} @import url(y); .qscope1 ~ div{bad:1} @media print{.b{c:d}}</style><script>run()</script>',
        "<p onclick=\"go()\">Hi</p><style id=\"s1\" media=\"screen\">.qscope1 {--c:red}\n.qscope1 p,\n.qscope1 .a {color:var(--c)}\n.qscope1 .spin {animation:spin-qscope1 1s}\n@keyframes spin-qscope1 {\nfrom {a:b}\nto {c:d}\n}\n@media print {\n.qscope1 .b {c:d}\n}\n</style><script>run()</script>"
    ],
    'none' => [
        '<p>plain</p>',
        '<p>plain</p>'
    ],
];
foreach ($scoped as $label => [$in, $want]) {
    t_eq($label, $scopeStyleBlocks($in, 1, true, true), $want);
}
t_section('scopeStyleBlocks, in the frame');
$scopedframe = [
    'positioning' => [
        '<style>p{position:fixed;z-index:999;color:red}</style>',
        "<style>.qscope1 p {position:fixed;z-index:999;color:red}\n</style>"
    ],
    'full' => [
        '<p onclick="go()">Hi</p><style id="s1" media="screen">:root{--c:red} body p, .a{color:var(--c)} .spin{animation:spin 1s} @keyframes spin{from{a:b}to{c:d}} @font-face{font-family:x;src:url(x)} @import url(y); .qscope1 ~ div{bad:1} @media print{.b{c:d}}</style><script>run()</script>',
        "<p onclick=\"go()\">Hi</p><style id=\"s1\" media=\"screen\">.qscope1 {--c:red}\n.qscope1 p,\n.qscope1 .a {color:var(--c)}\n.qscope1 .spin {animation:spin 1s}\n@keyframes spin {\nfrom {a:b}\nto {c:d}\n}\n@media print {\n.qscope1 .b {c:d}\n}\n</style><script>run()</script>"
    ],
];
foreach ($scopedframe as $label => [$in, $want]) {
    t_eq($label, $scopeStyleBlocks($in, 1, true, false), $want);
}
t_section('scopeStyleBlocks, styles not allowed');
$scopednostyle = [
    'basic' => [
        '<p onclick="x()">Hi</p><style media="print" onload="alert(1)">p, .a:is(b,c) {color:red} @media (max-width:5px){ body div {x:y} }</style><script>alert(1)</script>',
        '<p onclick="x()">Hi</p><script>alert(1)</script>'
    ],
    'unclosed' => [
        'text<style>p{color:red}',
        'text'
    ],
    'full' => [
        '<p onclick="go()">Hi</p><style id="s1" media="screen">:root{--c:red} body p, .a{color:var(--c)} .spin{animation:spin 1s} @keyframes spin{from{a:b}to{c:d}} @font-face{font-family:x;src:url(x)} @import url(y); .qscope1 ~ div{bad:1} @media print{.b{c:d}}</style><script>run()</script>',
        '<p onclick="go()">Hi</p><script>run()</script>'
    ],
];
foreach ($scopednostyle as $label => [$in, $want]) {
    t_eq($label, $scopeStyleBlocks($in, 1, false, true), $want);
}
// a sandboxed question's solution is scoped for the frame, then sanitized
// for the page's copy: the scoper must accept its own output
t_eq('frame copy, then sanitized', $sanitizeWriterText($scopeStyleBlocks($style['full'][0], 1, true, false), 1, true), $style['full'][1]);

/*
 * The page's hidden inputs mirroring a sandboxed question's answer inputs:
 * only this question's names (qn2, or qn3000-qn3999 for its parts) and ids.
 */
t_section('sandboxMirrors');
$mirrors = [
    'mixed' => [
        '<div><input type="text" name="qn2" id="qn2" value="a&amp;b"><input type=radio name=qn3001 value=1 checked><input type=radio name=qn3001 value=2><select name="qn3002" id="evil"><option value="x">x</option><option value="y" selected>y</option></select><textarea name="qn3003">&lt;p&gt;hi</textarea><input name="qn5" value="other"><input type="file" name="qn3004"><input type=button name=qn3005 value=b><input type=hidden name="qn3006-autosave" id="qn3006-autosave" value="f" disabled></div>',
        '<input type="hidden" name="qn2" id="qn2" value="a&amp;b"><input type="radio" name="qn3001" value="1" checked><input type="radio" name="qn3001" value="2"><input type="file" name="qn3004"><input type="hidden" name="qn3006-autosave" id="qn3006-autosave" disabled value="f"><input type="hidden" name="qn3002" value="y"><textarea name="qn3003">&lt;p&gt;hi</textarea>'
    ],
    'none' => [
        '<p>no inputs</p>',
        ''
    ],
    'ids' => [
        '<input name="qn2" id="qn3"><input name="tc2" id="tc2"><input name="qs2" id="qs2-x"><input name="qn3000" id="qn3000"><input name="qn30000"><input name="qn2x">',
        '<input type="hidden" name="qn2" value=""><input type="hidden" name="tc2" id="tc2" value=""><input type="hidden" name="qs2" id="qs2-x" value=""><input type="hidden" name="qn3000" id="qn3000" value="">'
    ],
    'checkbox, multiple select, no value' => [
        '<input type="checkbox" name="qn3001[]" checked><select name="qn3002" multiple><option>a</option></select><select name="qn3003"><option>first</option><option>  second </option></select><input type="submit" name="qn3004"><input type="IMAGE" name="qn3005">',
        '<input type="checkbox" name="qn3001[]" value="on" checked><input type="hidden" name="qn3003" value="first">'
    ],
    'quotes in values' => [
        '<input name="qn2" value="&quot;&gt;<b>"><textarea name="qn3001"></textarea><b>',
        '<input type="hidden" name="qn2" value="&quot;&gt;&lt;b&gt;"><textarea name="qn3001"></textarea>'
    ],
];
foreach ($mirrors as $label => [$in, $want]) {
    t_eq($label, $sandboxMirrors($in, 2), $want);
}

t_section('sandboxPlaceholder');
$ph = $sandboxPlaceholder('<p>Q <input name="qn2" value="1"></p><script>go()</script>',
    [2 => ['qtype' => 'number', 'tip' => '<b>t</b>'], 'helps' => ['x'], '3001' => ['qtype' => 'choices']]);
t_ok('placeholder shape', preg_match('~^<div class="qsandboxsrc" data-qsb="([A-Za-z0-9+/=]+)"><div class="qsb-mirrors" hidden>(.*)</div><p class="qsb-loading">Loading question...</p></div>$~s', $ph, $m) === 1, t_show($ph));
$data = json_decode(base64_decode($m[1] ?? ''), true);
t_eq('data: question number', $data['qn'] ?? null, 2);
t_eq('data: html, scripts and all', $data['html'] ?? null, '<p>Q <input name="qn2" value="1"></p><script>go()</script>');
t_eq('data: only numbered params', array_keys($data['params'] ?? []), [2, 3001]);
t_eq('mirrors', $m[2] ?? null, '<input type="hidden" name="qn2" value="1">');
$ph = $sandboxPlaceholder('<p>x</p>', []);
t_ok('empty params are an object', strpos(base64_decode(preg_replace('/.*data-qsb="([^"]*)".*/s', '$1', $ph)), '"params":{}') !== false);
$ph = $sandboxPlaceholder("bad utf8 \xff here", []);
t_ok('invalid UTF-8 dropped, not fatal', strpos($ph, 'data-qsb="') !== false && strpos(base64_decode(preg_replace('/.*data-qsb="([^"]*)".*/s', '$1', $ph)), 'bad utf8  here') !== false);

/*
 * jsxgraph boards in questions whose scripts are stripped: board scripts
 * become hidden placeholders that run in their own sandboxed frame, and the
 * library scripts are dropped.
 */
t_section('sandboxJsxBoards');
$jsx = [
    'board and lib' => [
        '<p>a</p><script src="x/jsxgraphcore.js" data-jsxlib="1"></script><div id="jxgboard_a"></div><script type="text/javascript" data-jsxboard="jxgboard_a">var b = JXG.JSXGraph.initBoard("jxgboard_a");</script>',
        '<p>a</p><div id="jxgboard_a"></div><div hidden class="jxgsandboxsrc" data-board="jxgboard_a" data-code="dmFyIGIgPSBKWEcuSlNYR3JhcGguaW5pdEJvYXJkKCJqeGdib2FyZF9hIik7"></div>'
    ],
    'single quotes' => [
        '<script data-jsxboard=\'b1\'>x</script>',
        '<div hidden class="jxgsandboxsrc" data-board="b1" data-code="eA=="></div>'
    ],
    'bad board id' => [
        '<script data-jsxboard="a b">x</script><script data-jsxboard="a&quot;">y</script>',
        '<script data-jsxboard="a b">x</script><script data-jsxboard="a&quot;">y</script>'
    ],
    'other script' => [
        '<script>alert(1)</script>',
        '<script>alert(1)</script>'
    ],
    'none' => [
        '<p>data-jsx</p>',
        '<p>data-jsx</p>'
    ],
];
foreach ($jsx as $label => [$in, $want]) {
    t_eq($label, $sandboxJsxBoards($in), $want);
}

t_section('addPlot3dScripts');
t_eq('no canvas', $addPlot3dScripts('<p>x</p>'), '<p>x</p>');
t_eq('canvas', $addPlot3dScripts('<canvas data-plot3d="e30="></canvas>'),
    '<canvas data-plot3d="e30="></canvas><script src="/static/javascript/3dviewer.js?v=121926"></script><script>Viewer3D.initAll();</script>');

t_done();
