<?php
/*
 * Regression tests for question writer values reaching system-generated
 * markup: answer boxes (whose markup isn't sanitized, as it needs its own ids
 * and handlers) and the graph macros (showplot, addlabel, showasciisvg,
 * plot3d). Hostile values must stay text: no attribute breakouts, no new
 * elements, and labels kept inside the string literals of an ASCIIsvg script.
 * Run: php tests/cli/graph_injection_test.php [-v]
 */

require __DIR__ . '/testlib.php';

chdir(IMAS_ROOT);
$CFG = ['GEN' => ['noFileBrowser' => 1]];
$userid = 5;
$imasroot = '';
$staticroot = '';
$myrights = 10;
$_SESSION = ['graphdisp' => 1, 'mathdisp' => 1, 'userprefs' => ['drawentry' => 1, 'useeqed' => 1, 'graphdisp' => 1]];
$useeqnhelper = 0;
$showtips = 2;
$allowedmacros = [];
$mathfuncs = [];
require_once IMAS_ROOT . '/includes/sanitize.php';
require_once IMAS_ROOT . '/assessment/mathparser.php';
require_once IMAS_ROOT . '/assessment/interpret5.php';
require_once IMAS_ROOT . '/assessment/macros.php';
require_once IMAS_ROOT . '/assessment/libs/plot3d.php';
require_once IMAS_ROOT . '/assess2/questions/answerboxhelpers.php';
require_once IMAS_ROOT . '/assess2/questions/answerboxes/AnswerBoxParams.php';
require_once IMAS_ROOT . '/assess2/questions/answerboxes/AnswerBoxFactory.php';

use IMathAS\assess2\questions\answerboxes\AnswerBoxParams;
use IMathAS\assess2\questions\answerboxes\AnswerBoxFactory;

$RND = new Rand();
$RND->srand(5);

// what the payloads below run, if they get out
const MARK = 'alert(1)';

/**
 * Problems with an ASCIIsvg script: MARK outside a string literal, or an
 * unterminated string. (ASCIIsvg parses the script rather than running it,
 * but a label that gets out of its string is still a breakout.)
 */
function svgScriptProblems(string $script): array
{
    $rest = preg_replace('/"(?:[^"\\\\\n]|\\\\.)*"|\'(?:[^\'\\\\\n]|\\\\.)*\'/s', '""', $script);
    $out = [];
    if (strpos($rest, MARK) !== false) {
        $out[] = 'payload outside a string in script: ' . t_show($script);
    }
    if (strpos($rest, '"') !== false && preg_match('/"[^"]*$/', $rest) && substr_count($rest, '"') % 2) {
        $out[] = 'unterminated string in script: ' . t_show($script);
    }
    return $out;
}

/**
 * Problems with HTML: an attribute holding MARK, other than plain text ones
 * and ASCIIsvg scripts (which must keep it in a string), or a script element.
 */
function htmlProblems(string $html, bool $checkScript = true): array
{
    if (class_exists('\Dom\HTMLDocument')) {
        $doc = \Dom\HTMLDocument::createFromString(
            '<!DOCTYPE html><html><head><meta charset="utf-8"></head><body>' . $html . '</body></html>',
            LIBXML_NOERROR
        );
    } else {
        // before PHP 8.4: libxml's HTML 4 parser, close enough for this
        $doc = new DOMDocument();
        $prev = libxml_use_internal_errors(true);
        $doc->loadHTML('<?xml encoding="utf-8"?><div>' . $html . '</div>', LIBXML_NOERROR);
        libxml_clear_errors();
        libxml_use_internal_errors($prev);
    }
    $out = [];
    foreach ($doc->getElementsByTagName('*') as $el) {
        $tag = strtolower($el->localName);
        if ($tag === 'script') {
            $out[] = 'script element: ' . t_show($el->textContent);
        }
        foreach ($el->attributes as $attr) {
            $name = strtolower($attr->name);
            if (strpos($attr->value, MARK) === false && strpos($name, 'alert') === false) {
                continue;
            }
            if ($name === 'script' || $name === 'data-script') {
                if ($checkScript) {
                    $out = array_merge($out, svgScriptProblems($attr->value));
                }
            } else if (!in_array($name, ['alt', 'title', 'aria-label', 'value', 'data-sscr'], true)) {
                $out[] = "payload in <$tag $name>: " . t_show($attr->value);
            }
        }
    }
    return $out;
}

/**
 * @param bool $checkScript  Whether to check that ASCIIsvg scripts keep the
 *   payload in strings: not where it's meant to be an expression
 */
function t_inert(string $label, string $html, bool $checkScript = true): void
{
    $problems = htmlProblems($html, $checkScript);
    t_ok($label, empty($problems), implode("\n      ", $problems));
}

/** Generate an answer box from question writer values. [html, jsParams] */
function answerbox(string $type, array $vars, int $graphdisp = 1, int $drawentry = 1): array
{
    $_SESSION['graphdisp'] = $graphdisp;
    $_SESSION['userprefs']['drawentry'] = $drawentry;
    $p = new AnswerBoxParams();
    $p->setQuestionWriterVars($vars)->setVarsForAnswerBoxGenerator([])->setAnswerType($type)
        ->setQuestionNumber(3)->setQuestionPartCount(1)->setAssessmentId(1);
    $p->setIsMultiPartQuestion(false);
    $p->setIsConditional(false);
    $p->setStudentLastAnswers('');
    $p->setColorboxKeyword('');
    ob_start();
    try {
        $g = AnswerBoxFactory::getAnswerBoxGenerator($p);
        $g->generate();
        $res = [$g->getAnswerBox(), $g->getJsParams()];
    } catch (Throwable $e) {
        $res = ['', [], $e];
    }
    $echoed = ob_get_clean();
    if (isset($res[2])) {
        t_failed("$type answer box threw", $res[2]->getMessage() . ' @' . basename($res[2]->getFile()) . ':' . $res[2]->getLine());
    }
    if ($echoed !== '') {
        t_failed("$type answer box echoed output", t_show(substr($echoed, 0, 300)));
    }
    return [$res[0], $res[1]];
}

t_section('answer boxes');
$attr = '" onmouseover="alert(1)" x="';
$squote = "x' onmouseover='alert(1)//";
$tag = '<img/src/onerror=alert(1)>';
$boxes = [
    'matching displayformat' => ['matching', ['questions' => ['a', 'b'], 'answers' => ['c', 'd'], 'displayformat' => "limwidth100px;$attr"]],
    'draw grid width' => ['draw', ['grid' => "-5,5,-5,5,1,1,300:300:$attr,300", 'answers' => ['x']]],
    'draw grid axis name' => ['draw', ['grid' => "-5,5,-5,5,1:1:$squote,1:1:y,300,300", 'answers' => ['x']]],
    'draw grid axis name, text alternative' => ['draw', ['grid' => "-5,5,-5,5,1:1:$tag,1:1:y,300,300", 'answers' => ['x']], 0, 0],
    'draw background alt, text alternative' => ['draw', ['background' => "draw:line([0,0],[1,1]);alt:$tag", 'answers' => ['x']], 0, 0],
    'draw background draw:' => ['draw', ['background' => "draw:text([0,0],'`$tag`');", 'answers' => ['x']]],
    'draw background text label' => ['draw', ['background' => "text,0,0,$squote", 'answers' => ['x']]],
    'draw answerformat' => ['draw', ['answerformat' => "line,\">$tag", 'answers' => ['x']], 1, 0],
    'number answerboxsize' => ['number', ['answerboxsize' => '10;background:url(https://evil.example/x)" onfocus="alert(1)', 'answer' => 3]],
    'number ansprompt is the writer\'s' => ['number', ['answer' => 3, 'answertitle' => $attr]],
    'choices displayformat' => ['choices', ['questions' => ['a', 'b'], 'answer' => 0, 'displayformat' => $attr]],
    'string answerboxsize' => ['string', ['answer' => 'a', 'answerboxsize' => $attr]],
];
// each: [answer type, question writer values, graphdisp, drawentry]
foreach ($boxes as $label => $box) {
    [$html, $js] = answerbox(...$box);
    t_inert($label, $html);
    // a drawing's background script, as drawing.js gets it
    if (isset($js['canvas'][1]) && is_string($js['canvas'][1]) && strpos($js['canvas'][1], 'initPicture') !== false) {
        $problems = svgScriptProblems($js['canvas'][1]);
        t_ok("$label: canvas script", empty($problems), implode("\n      ", $problems));
    }
}
t_ok('answerboxsize kept out of style', strpos(answerbox('number', ['answerboxsize' => '10;background:url(https://evil.example/x)', 'answer' => 3])[0], 'evil.example') === false);

/*
 * Graph macros. Their output is question writer content, which is sanitized
 * or sandboxed later; these check the macros keep their own markup intact
 * when given values with quotes and tags.
 */
t_section('graph macros');
$_SESSION['graphdisp'] = 1;
$p = showplot('x', -5, 5, -5, 5, 1, 1, 300, 300);
$macros = [
    'showplot axis name' => showplot('x^2', -5, 5, -5, 5, "1:1:$squote:y\"<b>", 1, 300, 300),
    'showplot labels' => showplot(['x^2,red', "text,1,1,30&deg; \"q\" km/h θ it's", "dot,1,2,closed,blue,P'<i>,above"], -5, 5, -5, 5, '1:1:θ:km/h', 1, 300, 300),
    'showplot color' => showplot(["x^2,red\";text([0,0],\"`<img src=x onerror=alert(1)>`\");stroke=\"red", "x<3' onx='1"], -5, 5, -5, 5, 1, 1, 300, 300),
    'showplot text function' => showplot("text,0,0,`$tag`"),
    'showplot vertical lines' => showplot(['x<pi,red', "x=2,blue,1' onx='alert(1),sqrt(4)", "x>junk' a='alert(1)"], -5, 5, -5, 5, 1, 1, 300, 300),
    'addlabel text' => addlabel($p, 1, 1, 'say "hi" &deg; it\'s ' . $squote),
    'addlabel all args' => addlabel($p, 'pi/2', '1+1', 'a "q" &deg; \ <b> `x<y`', "red\";text([0,0],\"alert(1)", "above'", 90),
    'addlabel options' => addlabel($p, 1, 1, 'L', ['color' => "red\");text([0,0],\"alert(1)", 'loc' => "above'", 'angle' => 90,
        'size' => "20);alert(1", 'weight' => "bold' onx='1", 'style' => "normal\"<b>"]),
    'addlabelabs options' => addlabelabs($p, 0, 0, 'L', ['color' => 'blue', 'size' => 20, 'weight' => "bold\");alert(1);(\"", 'style' => "it'<i>",
        'background' => "white\");alert(1);(\"<b>"]),
    'addplotborder' => addplotborder($p, "5' onmouseover='alert(1)"),
    'showasciisvg width' => showasciisvg('initPicture(0,1,0,1);', "200' onmouseover='alert(1)"),
    'showasciisvg text' => showasciisvg("text([0,0],'`$tag`')", 200, 200),
];
foreach ($macros as $label => $html) {
    t_inert($label, $html);
    // and after the sanitizer, as in a question whose scripts are stripped
    t_inert("$label, sanitized", Sanitize::outgoingQuestionHtml($html));
}
/*
 * Label coordinates can be expressions (like pi/2), so they go into the
 * script as they are, for ASCIIsvg to parse: they're only encoded for the
 * attribute, which must hold.
 */
t_inert('addlabel x', addlabel($p, "0' onmouseover='alert(1)", 1, 'L'), false);
t_inert('addlabel y', addlabel($p, 1, '0" onmouseover="alert(1)', 'L'), false);
t_inert('addlabelabs x', addlabelabs($p, "0' onmouseover='alert(1)", 1, 'L'), false);
$_SESSION['graphdisp'] = 2;
t_inert('fraction labels, graphdisp 2', showplot('sin(x)', -5, 5, -5, 5, "pi/2:1' onx='alert(1)", 1, 300, 300));

// text alternatives are HTML with the writer's labels in them, so they
// rely on the sanitizer like any other question writer content
$_SESSION['graphdisp'] = 0;
$alt = showplot(['x^2,red', 'text,1,1,<img src=x onerror=alert(1)>'], -5, 5, -5, 5, '1:1:θ<script>:y', 1, 300, 300);
t_inert('text alternative, sanitized', Sanitize::outgoingQuestionHtml($alt));
t_inert('fraction axis labels text alternative, sanitized', Sanitize::outgoingQuestionHtml(addfractionaxislabels('P', $tag)));
$_SESSION['graphdisp'] = 1;

/*
 * plot3d and spacecurve: in the new assessment UI, a canvas with its data
 * in data-plot3d and no script, so they work where scripts are stripped.
 */
t_section('plot3d');
$GLOBALS['assessUIver'] = 2;
$GLOBALS['inquestiondisplay'] = true;
$surface = plot3d('x^2+y^2', -2, 2, -2, 2, 4, 300, '250', '0', 'my <b>alt</b> "q"');
t_ok('surface: no script', stripos($surface, '<script') === false, t_show($surface));
t_ok('surface: canvas', preg_match('/^<canvas [^>]*data-plot3d="([A-Za-z0-9+\/=]+)"/', $surface, $m) === 1, t_show($surface));
$data = json_decode(base64_decode($m[1] ?? ''), true);
t_ok('surface: data is JSON', is_array($data), t_show(base64_decode($m[1] ?? '')));
t_ok('surface: has vertices and faces', isset($data['verts'], $data['faces']), t_show(array_keys($data ?? [])));
// the alt text is HTML, the writer's, sanitized with the rest of the question
t_ok('surface: alt text in an sr-only div', strpos($surface, '<div class="sr-only">my <b>alt</b> "q"') !== false, t_show($surface));
$sanitized = Sanitize::outgoingQuestionHtml($surface);
t_ok('surface: data survives the sanitizer', preg_match('/data-plot3d="([^"]*)"/', $sanitized, $m2) === 1 && $m2[1] === $m[1], t_show($sanitized));
$curve = spacecurve('[cos(t),sin(t),t]', 0, 6.28, 5, 200, 200, 1, -1, 1, -1, 1, 0, 7, 'curve alt');
t_ok('space curve: canvas, no script', strpos($curve, 'data-plot3d="') !== false && stripos($curve, '<script') === false, t_show($curve));
$withAlt = replace3dalttext($curve, '"><img src=x onerror=alert(1)>');
t_inert('replace3dalttext, sanitized', Sanitize::outgoingQuestionHtml($withAlt));
t_ok('replace3dalttext: not in an attribute', preg_match('/<canvas [^>]*"><img/', $withAlt) === 0, t_show($withAlt));
t_ok('replace3dalttext keeps the data', strpos($withAlt, 'data-plot3d="') !== false);
unset($GLOBALS['assessUIver']);
$old = spacecurve('[cos(t),sin(t),t]', 0, 6.28, 3);
t_ok('old UI: still a script', stripos($old, '<script') !== false);

t_done();
