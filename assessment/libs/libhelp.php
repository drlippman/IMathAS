<?php
require_once "../../includes/helpnav.php";

$lib = isset($_GET['lib']) && is_string($_GET['lib']) ? $_GET['lib'] : '';
$libBody = null;
$libTitle = 'Macro Library Help';
$libExtraHead = '';

if ($lib !== '' && preg_match('/^[a-zA-Z0-9_-]+$/', $lib)) {
	$htmlPath = __DIR__ . '/' . $lib . '.html';
	$phpPath = __DIR__ . '/' . $lib . '.php';
	if (is_file($htmlPath) && is_file($phpPath)) {
		$raw = file_get_contents($htmlPath);
		if ($raw !== false) {
			if (preg_match('/<title>(.*?)<\/title>/is', $raw, $tm)) {
				$libTitle = trim(strip_tags($tm[1]));
			} else {
				$libTitle = $lib . ' help';
			}
			// Preserve any library-specific inline <style> blocks from <head>
			if (preg_match('/<head\b[^>]*>(.*?)<\/head>/is', $raw, $hm)) {
				if (preg_match_all('/<style\b[^>]*>.*?<\/style>/is', $hm[1], $sm)) {
					$libExtraHead = implode("\n", $sm[0]) . "\n";
				}
			}
			// Extract body content
			if (preg_match('/<body\b[^>]*>(.*)<\/body>/is', $raw, $bm)) {
				$body = $bm[1];
			} else {
				$body = $raw;
			}
			// Strip legacy top anchor and #libhelpback bar
			$body = preg_replace('/<a\b[^>]*\bid=["\']?top["\']?[^>]*>\s*<\/a>\s*/i', '', $body);
			$body = preg_replace('/<p\b[^>]*\bid=["\']?libhelpback["\']?[^>]*>.*?<\/p>\s*/is', '', $body);
			$libBody = $body;
		}
	}
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
	<meta charset="utf-8" />
	<meta name="viewport" content="width=device-width, initial-scale=1" />
	<title><?php echo htmlspecialchars($libTitle, ENT_QUOTES, 'UTF-8'); ?></title>
	<link rel="stylesheet" href="help.css?v=121726" type="text/css" />
<?php echo $libExtraHead; ?>
</head>
<body>
<?php
$viewingLib = ($libBody !== null);
renderHelpTopbar('macrolibs', '../../', false, true, $viewingLib);
renderHelpMainOpen('macrolibs', true);

if ($viewingLib) {
	echo '<p class="help-subnotice"><a href="libhelp.php">&laquo; All Macro Libraries</a></p>' . "\n";
	echo $libBody;
} else {
?>
<h1>Macro Libraries</h1>
<p>Load a macro library by entering the line <pre>loadlibrary("list of library names")</pre> at the beginning of the Common Control section.</p>
<p>Examples:</p>
<pre>loadlibrary("stats")
loadlibrary("stats,misc")</pre>
<p>You do not need to load the <a href="../../help.php?section=coremacros">Core Macros</a> (also available in the tab above).</p>
<div class="libhelp-filter-wrap">
	<input type="search" id="libhelp-filter" class="help-filter-input" placeholder="Filter macro libraries..." aria-label="Filter macro libraries" />
	<div id="libhelp-status" class="sr-only" aria-live="polite" aria-atomic="true"></div>
</div>
<ul id="libhelp-list">
<?php
	$path = ".";
	$dir = opendir($path);
	$filearray = array();
	while (($file = readdir($dir)) !== false) {
		$parts = explode('.', $file);
		if (count($parts) > 1 && $parts[1] == "html") {
			if (file_exists($parts[0] . '.php')) {
				$filearray[] = $parts[0];
			}
		}
	}
	closedir($dir);
	natcasesort($filearray);
	foreach ($filearray as $file) {
		$safe = htmlspecialchars($file, ENT_QUOTES, 'UTF-8');
		echo "<li><a href=\"libhelp.php?lib=" . rawurlencode($file) . "\">$safe</a></li>\n";
	}
?>
</ul>
<?php
}
?>
</main>
<script src="../../help/helpnav.js?v=121726"></script>
</body>
</html>
