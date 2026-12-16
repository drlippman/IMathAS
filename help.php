<?php
$section = isset($_GET['section']) && is_string($_GET['section']) ? $_GET['section'] : null;
if ($section === '') {
	$section = null;
}

$init_skip_csrfp = true;
if ($section === null) {
	// Start session and allow DB lookup of user's rights for the Help Index without forcing login
	$init_session_start = true;
} else {
	$dbsetup = true; // prevents connection to database
}
require_once "init_without_validate.php";
require_once "includes/helpnav.php";

// IMathAS: Serves modular help files from help/
// (c) 2006 David Lippman

$bare = isset($_GET['bare']);
if ($section !== null) {
	$section = Sanitize::simpleString($section);
	if ($section === '') {
		$section = null;
	}
}

$myrights = 0;
if ($section === null && !empty($_SESSION['userid']) && isset($DBH)) {
	$stm = $DBH->prepare("SELECT rights FROM imas_users WHERE id=:id");
	$stm->execute([':id' => $_SESSION['userid']]);
	$r = $stm->fetchColumn(0);
	if ($r !== false) {
		$myrights = ($r == 12) ? 5 : (int)$r;
	}
}

$helpFiles = [
	'writingquestions' => ['file' => 'help/writingquestions.html', 'tab' => 'writingquestions', 'title' => 'Writing Questions'],
	'questiontypes'    => ['file' => 'help/questiontypes.html',    'tab' => 'questiontypes',    'title' => 'Question Types'],
	'coremacros'       => ['file' => 'help/coremacros.html',       'tab' => 'coremacros',       'title' => 'Core Macros'],
	'coursemanagement' => ['file' => 'help/coursemanagement.html', 'tab' => '',                 'title' => 'Course Management'],
	'administration'   => ['file' => 'help/administration.html',   'tab' => '',                 'title' => 'Administration'],
	'usingimas'        => ['file' => 'help/usingimas.html',        'tab' => '',                 'title' => 'Using the System'],
];

function applyHelpPlaceholders(string $html, string $basesiteurl, string $installname): string {
	$html = str_replace('https://yourIMathASsite', $basesiteurl, $html);
	$html = str_replace('IMathAS', $installname, $html);
	$html = str_replace('@whitelist@', Sanitize::getFileWhitelist(), $html);
	return $html;
}

function extractHeadings(string $html): array {
	$headings = [];
	if (preg_match_all('/<h([1-6])([^>]*\bid="([^"]+)"[^>]*)>(.*?)<\/h\1>/is', $html, $matches, PREG_SET_ORDER)) {
		foreach ($matches as $m) {
			if (stripos($m[2], 'data-notoc') !== false) {
				continue;
			}
			$headings[] = [
				'level' => (int)$m[1],
				'id'    => $m[3],
				'title' => trim(strip_tags($m[4])),
			];
		}
	}
	return $headings;
}

function buildTocHtml(array $headings, ?string $sectionBase = null): string {
	if (count($headings) < 2) {
		return '';
	}
	// If the first heading is the sole top-level title (strictly higher than all others), skip it in TOC
	$startIdx = 0;
	$firstLevel = $headings[0]['level'];
	$hasSiblingAtFirst = false;
	for ($i = 1; $i < count($headings); $i++) {
		if ($headings[$i]['level'] <= $firstLevel) {
			$hasSiblingAtFirst = true;
			break;
		}
	}
	if (!$hasSiblingAtFirst) {
		$startIdx = 1;
	}
	$items = array_slice($headings, $startIdx);
	if (count($items) < 2) {
		return '';
	}

	$out = "<ul>\n";
	$baseLevel = $items[0]['level'];
	$curLevel = $baseLevel;
	foreach ($items as $idx => $h) {
		$lvl = max($baseLevel, $h['level']);
		if ($idx > 0) {
			if ($lvl > $curLevel) {
				while ($curLevel < $lvl) {
					$out .= "\n<ul>\n";
					$curLevel++;
				}
			} elseif ($lvl < $curLevel) {
				$out .= "</li>\n";
				while ($curLevel > $lvl) {
					$out .= "</ul></li>\n";
					$curLevel--;
				}
			} else {
				$out .= "</li>\n";
			}
		}
		$href = ($sectionBase !== null)
			? 'help.php?section=' . rawurlencode($sectionBase) . '#' . rawurlencode($h['id'])
			: '#' . htmlspecialchars($h['id'], ENT_QUOTES, 'UTF-8');
		$out .= '<li><a href="' . $href . '">' . htmlspecialchars($h['title'], ENT_QUOTES, 'UTF-8') . '</a>';
	}
	$out .= "</li>\n";
	while ($curLevel > $baseLevel) {
		$out .= "</ul></li>\n";
		$curLevel--;
	}
	$out .= "</ul>\n";
	return $out;
}

function extractSectionFromFile(string $filepath, string $section): ?array {
	$lines = @file($filepath);
	if ($lines === false) {
		return null;
	}
	$pattern = '/<h([1-6])\s+id="?' . preg_quote($section, '/') . '"?(?:[\s>])/i';
	$count = count($lines);
	for ($i = 0; $i < $count; $i++) {
		if (preg_match($pattern, $lines[$i], $m)) {
			$headingLevel = (int)$m[1];
			// Check if the immediately preceding non-empty line opened a <div ...>
			$wrappedInDiv = false;
			for ($p = $i - 1; $p >= max(0, $i - 3); $p--) {
				$trimmed = trim($lines[$p]);
				if ($trimmed === '') {
					continue;
				}
				if (preg_match('/^<div\b/i', $trimmed) && stripos($trimmed, '</div') === false) {
					$wrappedInDiv = true;
				}
				break;
			}

			$out = "<div>\n" . $lines[$i];
			$ndiv = 1;
			for ($j = $i + 1; $j < $count; $j++) {
				$line = $lines[$j];
				if (!$wrappedInDiv && preg_match('/<h([1-6])\b/i', $line, $hm) && (int)$hm[1] <= $headingLevel) {
					$out .= "</div>\n";
					return ['html' => $out, 'level' => $headingLevel];
				}
				$nextNdiv = $ndiv + substr_count($line, '<div') - substr_count($line, '</div');
				if (!$wrappedInDiv && $nextNdiv <= 0) {
					$out .= "</div>\n";
					return ['html' => $out, 'level' => $headingLevel];
				}
				$out .= $line;
				$ndiv = $nextNdiv;
				if ($ndiv <= 0) {
					return ['html' => $out, 'level' => $headingLevel];
				}
			}
			$out .= "</div>\n";
			return ['html' => $out, 'level' => $headingLevel];
		}
	}
	return null;
}

function rewriteInternalLinks(string $html): string {
	$localIds = [];
	if (preg_match_all('/\bid="([^"]+)"/i', $html, $idMatches)) {
		foreach ($idMatches[1] as $id) {
			$localIds[$id] = true;
		}
	}
	return preg_replace_callback('/<a\s+href="#([^"]+)"([^>]*)>/i', function ($m) use ($localIds) {
		$target = $m[1];
		$rest = $m[2];
		if ($target === 'top' || isset($localIds[$target])) {
			return '<a href="#' . $target . '"' . $rest . '>';
		}
		return '<a href="help.php?section=' . rawurlencode($target) . '"' . $rest . '>';
	}, $html);
}

$activeTab = '';
$pageTitle = $installname . ' Help';
$contentHtml = '';
$tocHtml = '';
$parentKey = null;
$parentTitle = null;
$headingLevel = 1;
$notFound = false;

if ($section === null) {
	// Render Help Index page tailored to user's rights
	$indexHtml = '<div class="h1">' . "\n";
	$indexHtml .= '<h1>' . htmlspecialchars($installname, ENT_QUOTES, 'UTF-8') . " Help Documentation</h1>\n";

	if ($myrights >= 20) {
		$indexHtml .= '<div class="help-index-grid">' . "\n";
		$indexHtml .= '<a class="help-index-card" href="help.php?section=writingquestions"><strong>Writing Questions</strong><span>Syntax, variables, math entry, solver, hints, and common options.</span></a>' . "\n";
		$indexHtml .= '<a class="help-index-card" href="help.php?section=questiontypes"><strong>Question Types</strong><span>Options and examples for all question types.</span></a>' . "\n";
		$indexHtml .= '<a class="help-index-card" href="help.php?section=coremacros"><strong>Core Macros</strong><span>Built-in randomizers, graph/table, format, string, array, math, and feedback macros.</span></a>' . "\n";
		$indexHtml .= '<a class="help-index-card" href="assessment/libs/libhelp.php"><strong>Macro Libraries</strong><span>Optional libraries loaded with <code>loadlibrary()</code>.</span></a>' . "\n";
		$indexHtml .= "</div>\n";
		$indexHtml .= "<h2>Other Documentation</h2>\n";
	}

	$visibleSections = ['usingimas'];
	if ($myrights >= 20) {
		$visibleSections[] = 'coursemanagement';
	}
	if ($myrights >= 75) {
		$visibleSections[] = 'administration';
	}

	foreach ($visibleSections as $legacyKey) {
		$meta = $helpFiles[$legacyKey];
		$raw = @file_get_contents($meta['file']);
		if ($raw === false) {
			continue;
		}
		$raw = applyHelpPlaceholders($raw, $basesiteurl, $installname);
		$headings = extractHeadings($raw);
		$legacyToc = buildTocHtml($headings, $legacyKey);

		if ($myrights < 20) {
			// Students only see Using the System, so show it expanded directly
			$indexHtml .= '<h2><a href="help.php?section=' . rawurlencode($legacyKey) . '">'
				. htmlspecialchars($meta['title'], ENT_QUOTES, 'UTF-8') . "</a></h2>\n"
				. $legacyToc;
		} else {
			$indexHtml .= '<details class="help-archive"><summary>'
				. htmlspecialchars($meta['title'], ENT_QUOTES, 'UTF-8')
				. '</summary>' . "\n"
				. '<p><a href="help.php?section=' . rawurlencode($legacyKey) . '">View full '
				. htmlspecialchars($meta['title'], ENT_QUOTES, 'UTF-8') . ' section</a></p>' . "\n"
				. $legacyToc
				. "</details>\n";
		}
	}
	$indexHtml .= "</div>\n";
	$contentHtml = $indexHtml;
} elseif (isset($helpFiles[$section])) {
	$meta = $helpFiles[$section];
	$activeTab = $meta['tab'];
	$pageTitle = $meta['title'] . ' - ' . $installname . ' Help';
	$raw = @file_get_contents($meta['file']);
	if ($raw === false) {
		$notFound = true;
	} else {
		$contentHtml = applyHelpPlaceholders($raw, $basesiteurl, $installname);
		$contentHtml = rewriteInternalLinks($contentHtml);
		$tocHtml = buildTocHtml(extractHeadings($contentHtml), null);
		// On question-writing tab pages, also show an inline TOC directly before the <h1>
		if (!$bare && $activeTab !== '' && $tocHtml !== '') {
			$inlineToc = '<nav class="help-inline-toc" aria-label="In this section">' . "\n" . $tocHtml . "</nav>\n";
			$contentHtml = preg_replace('/(<h1\b[^>]*>)/i', $inlineToc . '$1', $contentHtml, 1);
		}
	}
} else {
	$found = null;
	foreach ($helpFiles as $key => $meta) {
		$res = extractSectionFromFile($meta['file'], $section);
		if ($res !== null) {
			$found = $res;
			$activeTab = $meta['tab'];
			$parentKey = $key;
			$parentTitle = $meta['title'];
			break;
		}
	}
	if ($found === null) {
		$notFound = true;
	} else {
		$headingLevel = $found['level'];
		$contentHtml = applyHelpPlaceholders($found['html'], $basesiteurl, $installname);
		$contentHtml = rewriteInternalLinks($contentHtml);
		$headings = extractHeadings($contentHtml);
		if (!empty($headings)) {
			$pageTitle = $headings[0]['title'] . ' - ' . $installname . ' Help';
		}
		$tocHtml = buildTocHtml($headings, null);
	}
}

$showTabs = ($section === null) ? ($myrights >= 20) : ($activeTab !== '');

if (!$bare) {
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8" />
<meta name="viewport" content="width=device-width, initial-scale=1" />
<title><?php echo htmlspecialchars($pageTitle, ENT_QUOTES, 'UTF-8'); ?></title>
<link rel="stylesheet" href="<?php echo $staticroot; ?>/assessment/libs/help.css?v=121526" type="text/css" />
<link rel="stylesheet" href="<?php echo $staticroot; ?>/iconfonts/style.css?v=121426" type="text/css" />
<link rel="stylesheet" href="<?php echo $staticroot; ?>/tinymce4/skins/lightgray/skin.min.css?v=121426" type="text/css" />
<?php
	if ($section !== null && $headingLevel > 1) {
		echo "<style>\n";
		for ($i = $headingLevel + 1; $i < 5; $i++) {
			echo "div.h$i { margin-left: " . (10 * Sanitize::onlyFloat($i - $headingLevel)) . "px;}\n";
		}
		echo "</style>\n";
	}
?>
</head>
<body>
<?php
	$showDetailsToggle = ($activeTab === 'questiontypes' || $activeTab === 'coremacros');
	renderHelpTopbar($activeTab, '', $tocHtml !== '', $showTabs, $showDetailsToggle);
	$layoutClass = $tocHtml !== '' ? 'help-layout has-toc' : 'help-layout';
	echo '<div class="' . $layoutClass . '">' . "\n";
	renderHelpTocDrawer($tocHtml);
	renderHelpMainOpen($activeTab, $showTabs);
	if ($parentKey !== null && $parentTitle !== null) {
		echo '<p class="help-subnotice">Section of <strong>'
			. htmlspecialchars($parentTitle, ENT_QUOTES, 'UTF-8')
			. '</strong> &mdash; <a href="help.php?section=' . rawurlencode($parentKey) . '#' . rawurlencode($section) . '">View in context</a></p>' . "\n";
	}
}

if ($notFound) {
	echo '<p>Help section not found. ' . ($showTabs ? 'Use the tabs above or visit' : 'Visit') . ' the <a href="help.php">Help Index</a>.</p>' . "\n";
} else {
	echo $contentHtml;
}

if (!$bare) {
	echo "</main>\n</div>\n";
	echo '<script src="' . $staticroot . '/help/helpnav.js?v=121526"></script>' . "\n";
	echo "</body></html>\n";
}
?>
