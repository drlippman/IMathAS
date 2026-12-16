<?php
require_once "../../includes/helpnav.php";
?>
<!DOCTYPE html>
<html lang="en">
<head>
	<meta charset="utf-8" />
	<meta name="viewport" content="width=device-width, initial-scale=1" />
	<title>Macro Library Help</title>
	<link rel="stylesheet" href="help.css?v=121526" type="text/css" />
</head>
<body>
<?php
renderHelpTopbar('macrolibs', '../../', false, true);
renderHelpMainOpen('macrolibs', true);
?>
<h1>Installed Macro Libraries</h1>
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
natsort($filearray);
foreach ($filearray as $file) {
	$safe = htmlspecialchars($file, ENT_QUOTES, 'UTF-8');
	echo "<li><a href=\"$safe.html\">$safe</a></li>\n";
}
?>
</ul>
</main>
<script src="../../help/helpnav.js?v=121526"></script>
</body>
</html>
