<?php
/**
 * Builds help/macroindex.json: a search index of core macros (help/coremacros.html),
 * question type variables (help/questiontypes.html), and macro library functions
 * (assessment/libs/*.html), used by the search box in help/helpnav.js.
 *
 * Usage (from anywhere):  php assess2/vue-src/buildmacroindex.php
 * Rerun whenever coremacros.html, questiontypes.html, or a library help file changes.
 *
 * Entry format:
 *   n: function or variable name
 *   d: start of the description, truncated to DESC_MAX chars (may be empty)
 *   l: library name ('' for core macros; omitted for question type variables)
 *   q: question type name (only present for question type variable entries)
 *   a: anchor id on the target page ('' for a library's own entry)
 *
 * Core macros: a macro is a top-level <li> (not nested inside another <li>) whose
 * first element child is <strong>. Names are pulled from the <strong> text.
 * helpnav.js assigns id="fn-NAME" to those same <li> elements at page load;
 * keep coreNamesFromLabel() here in sync with macroNamesFromLabel() there.
 * The description is the inline text after the <strong> (minus a leading colon),
 * or the following <p> if there is no such text.
 *
 * Question type variables: each <dt> under an <h3 id="..."> in questiontypes.html
 * whose label starts with a variable name (or "data-stem (In ...)" / "[SAB#]").
 * helpnav.js assigns id="qt-QTYPE-VAR" to those same <dt> elements at page load;
 * keep qtypeVarsFromLabel() and qtypeAnchorId() here in sync with helpnav.js.
 *
 * Libraries: any <h2>-<h4> with an id. Only .html files with a matching .php
 * (same rule as libhelp.php) are indexed, minus SKIP_LIBS. The description is the
 * text after the <strong> signature in the following <p>, or else the next <p>.
 */

const DESC_MAX = 75;

// Deprecated / not recommended libraries, left out of the search index
const SKIP_LIBS = ['JSXG'];

if (php_sapi_name() !== 'cli') {
	exit;
}

$root = realpath(__DIR__ . '/../..');
$corefile = $root . '/help/coremacros.html';
$qtypefile = $root . '/help/questiontypes.html';
$libdir = $root . '/assessment/libs';
$outfile = $root . '/help/macroindex.json';

function loadDom(string $html): DOMDocument {
	$dom = new DOMDocument();
	libxml_use_internal_errors(true);
	$dom->loadHTML('<?xml encoding="utf-8"?>' . $html, LIBXML_NOERROR | LIBXML_NOWARNING);
	libxml_clear_errors();
	return $dom;
}

function cleanText(string $s): string {
	return trim(preg_replace('/\s+/u', ' ', $s));
}

// Truncate to at most $max chars (including the ellipsis), at a word boundary when possible
function truncateText(string $s, int $max): string {
	if (!preg_match('/^.{' . ($max + 1) . '}/us', $s)) {
		return $s;
	}
	preg_match('/^.{' . ($max - 1) . '}/us', $s, $m);
	$cut = $m[0];
	// back up to the last space, if that doesn't lose too much
	if (preg_match('/^(.{' . (int) floor($max * 0.6) . ',}) /us', $cut, $w)) {
		$cut = $w[1];
	}
	return rtrim($cut, " \t,;:-") . '…';
}

// Strip the separator between a bold label and its description
function stripLeadIn(string $s): string {
	return preg_replace('/^[\s:\x{2013}\x{2014}-]+/u', '', $s);
}

function nextElement(DOMNode $node): ?DOMElement {
	for ($n = $node->nextSibling; $n !== null; $n = $n->nextSibling) {
		if ($n instanceof DOMElement) {
			return $n;
		}
	}
	return null;
}

function isTag(?DOMNode $node, string $tag): bool {
	return $node instanceof DOMElement && strtolower($node->tagName) === $tag;
}

// The first run of text after $start in document order: walks forward (into and
// out of blocks) until it finds text, then stops at the next block boundary.
// Never walks out of $limit, and gives up at lists, examples, headings, etc.
function descriptionAfter(DOMNode $start, ?DOMNode $limit = null): string {
	static $inline = ['a', 'b', 'i', 'em', 'strong', 'code', 'span', 'sub', 'sup', 'var',
		'kbd', 'tt', 'u', 'small', 'big', 'abbr', 'cite', 'q', 'mark', 'font'];
	static $stop = ['h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'ul', 'ol', 'dl', 'details',
		'pre', 'table', 'hr', 'form', 'script', 'style'];
	$text = '';
	$hasText = function () use (&$text) {
		return cleanText(stripLeadIn($text)) !== '';
	};
	$node = $start;
	$descend = false;
	while (true) {
		if ($descend && $node->firstChild !== null) {
			$node = $node->firstChild;
		} else {
			while ($node->nextSibling === null) {
				$node = $node->parentNode;
				if ($node === null || $node === $limit || !($node instanceof DOMElement)) {
					break 2;
				}
				if (!in_array(strtolower($node->tagName), $inline, true) && $hasText()) {
					break 2; // leaving a block that held the text
				}
			}
			$node = $node->nextSibling;
		}
		$descend = false;
		if ($node instanceof DOMText) {
			$text .= $node->nodeValue;
		} elseif ($node instanceof DOMElement) {
			$tag = strtolower($node->tagName);
			if (in_array($tag, $stop, true)) {
				break;
			} elseif ($tag === 'br') {
				$text .= ' ';
			} elseif (!in_array($tag, $inline, true) && $hasText()) {
				break; // entering a new block
			} else {
				$descend = true;
			}
		}
	}
	return cleanText(stripLeadIn(cleanText($text)));
}

function firstElementChild(DOMNode $node): ?DOMElement {
	foreach ($node->childNodes as $c) {
		if ($c instanceof DOMElement) {
			return $c;
		}
		if ($c instanceof DOMText && trim($c->nodeValue) !== '') {
			return null;
		}
	}
	return null;
}

function hasAncestor(DOMNode $node, string $tag): bool {
	for ($p = $node->parentNode; $p !== null; $p = $p->parentNode) {
		if ($p instanceof DOMElement && strtolower($p->tagName) === $tag) {
			return true;
		}
	}
	return false;
}

// Mirror of macroNamesFromLabel() in help/helpnav.js
function coreNamesFromLabel(string $label): array {
	if (preg_match_all('/([A-Za-z_]\w*)\s*\(/', $label, $m)) {
		return array_values(array_unique($m[1]));
	}
	// No parens: allow "name1 and name2" / "name1, name2" style labels of bare identifiers
	$parts = preg_split('/\s*(?:,|\band\b|\bor\b)\s*/', $label);
	$names = [];
	foreach ($parts as $p) {
		if (!preg_match('/^[A-Za-z_]\w*$/', $p)) {
			return [];
		}
		$names[] = $p;
	}
	return count($names) > 1 ? $names : [];
}

// Mirror of qtypeVarsFromLabel() in help/helpnav.js
function qtypeVarsFromLabel(string $label): array {
	if (preg_match('/^(\$[A-Za-z_]\w*)(?:\[[^\]]*\])?(?:\s*\(\s*or\s+(\$[A-Za-z_]\w*)\s*\))?(?:\s*=|\s*\(|\s*$)/', $label, $m)) {
		$vars = [$m[1]];
		if (!empty($m[2]) && $m[2] !== $m[1]) {
			$vars[] = $m[2];
		}
		return $vars;
	}
	if (preg_match('/^([A-Za-z][A-Za-z0-9_-]*)\s*\(In\b/i', $label, $m)) {
		return [$m[1]];
	}
	if (preg_match('/^(\[[A-Za-z0-9#_-]+\])(?:\s*\(|\s*$)/', $label, $m)) {
		return [$m[1]];
	}
	return [];
}

// Mirror of qtypeAnchorId() in help/helpnav.js
function qtypeAnchorId(string $qtypeId, string $varName): string {
	return 'qt-' . $qtypeId . '-' . preg_replace('/[^A-Za-z0-9_-]+/', '', $varName);
}

// Extract text from a <dd> element, keeping spaces across <br> and block boundaries
function nodeTextWithSpaces(DOMNode $node): string {
	static $inline = ['a', 'b', 'i', 'em', 'strong', 'code', 'span', 'sub', 'sup', 'var',
		'kbd', 'tt', 'u', 'small', 'big', 'abbr', 'cite', 'q', 'mark', 'font'];
	$out = '';
	foreach ($node->childNodes as $child) {
		if ($child instanceof DOMText) {
			$out .= $child->nodeValue;
		} elseif ($child instanceof DOMElement) {
			$tag = strtolower($child->tagName);
			if ($tag === 'br') {
				$out .= ' ';
			} elseif (in_array($tag, $inline, true)) {
				$out .= nodeTextWithSpaces($child);
			} else {
				$out .= ' ' . nodeTextWithSpaces($child) . ' ';
			}
		}
	}
	return $out;
}

$entries = [];

// ---- Core macros ----
$dom = loadDom(file_get_contents($corefile));
foreach ($dom->getElementsByTagName('li') as $li) {
	if (hasAncestor($li, 'li')) {
		continue;
	}
	$first = firstElementChild($li);
	if ($first === null || strtolower($first->tagName) !== 'strong') {
		continue;
	}
	$label = cleanText($first->textContent);
	$names = coreNamesFromLabel($label);
	if (count($names) === 0) {
		continue;
	}
	$desc = truncateText(descriptionAfter($first, $li), DESC_MAX);
	foreach ($names as $name) {
		$entries[] = ['n' => $name, 'd' => $desc, 'l' => '', 'a' => 'fn-' . $name];
	}
}
$corecount = count($entries);

// ---- Question type variables ----
$dom = loadDom(file_get_contents($qtypefile));
$xpath = new DOMXPath($dom);
$curQtypeId = '';
$curQtypeName = '';
$qtypecount = 0;
$qtypesSeen = [];
$seenQtypeAnchors = [];
foreach ($xpath->query('//h3[@id] | //dt') as $node) {
	$tag = strtolower($node->tagName);
	if ($tag === 'h3') {
		$curQtypeId = $node->getAttribute('id');
		$curQtypeName = cleanText(preg_replace('/\s*\([^)]*\)\s*$/', '', cleanText($node->textContent)));
		continue;
	}
	if ($curQtypeId === '') {
		continue;
	}
	$next = nextElement($node);
	if (!isTag($next, 'dd')) {
		continue;
	}
	$vars = qtypeVarsFromLabel(cleanText($node->textContent));
	if (count($vars) === 0) {
		continue;
	}
	$desc = truncateText(cleanText(nodeTextWithSpaces($next)), DESC_MAX);
	foreach ($vars as $var) {
		$anchor = qtypeAnchorId($curQtypeId, $var);
		if (isset($seenQtypeAnchors[$anchor])) {
			continue;
		}
		$seenQtypeAnchors[$anchor] = true;
		$qtypesSeen[$curQtypeId] = true;
		$entries[] = ['n' => $var, 'd' => $desc, 'q' => $curQtypeName, 'a' => $anchor];
		$qtypecount++;
	}
}

// ---- Macro libraries ----
$libfiles = glob($libdir . '/*.html');
natcasesort($libfiles);
$libcount = 0;
foreach ($libfiles as $file) {
	$lib = basename($file, '.html');
	if (!is_file($libdir . '/' . $lib . '.php') || in_array($lib, SKIP_LIBS, true)) {
		continue;
	}
	$libcount++;
	$dom = loadDom(file_get_contents($file));
	$desc = '';
	foreach ($dom->getElementsByTagName('p') as $p) {
		if ($p->getAttribute('id') === 'libhelpback') {
			continue;
		}
		$desc = cleanText($p->textContent);
		break;
	}
	$entries[] = ['n' => $lib, 'd' => truncateText($desc, DESC_MAX), 'l' => $lib, 'a' => ''];

	$xpath = new DOMXPath($dom);
	foreach ($xpath->query('//h2[@id] | //h3[@id] | //h4[@id]') as $h) {
		$id = $h->getAttribute('id');
		$name = cleanText($h->textContent);
		if ($name === '') {
			$name = $id;
		}
		// Usually <p><strong>signature</strong>[: description]</p> then <p>description</p>;
		// start after the signature if there is one, else right after the heading
		$start = $h;
		$next = nextElement($h);
		if (isTag($next, 'strong')) {
			$start = $next;
		} elseif (isTag($next, 'p') || isTag($next, 'div')) {
			$s = firstElementChild($next);
			if (isTag($s, 'strong')) {
				$start = $s;
			}
		}
		$desc = descriptionAfter($start);
		$entries[] = ['n' => $name, 'd' => truncateText($desc, DESC_MAX), 'l' => $lib, 'a' => $id];
	}
}

$json = json_encode($entries, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
file_put_contents($outfile, $json . "\n");
echo "Wrote $outfile\n";
echo "  $corecount core macro entries\n";
echo "  $qtypecount question type variable entries from " . count($qtypesSeen) . " question types\n";
echo "  " . (count($entries) - $corecount - $qtypecount) . " library entries from $libcount libraries\n";
