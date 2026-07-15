<?php
// IMathAS: course theme full-width suffix handling, extracted from
// header.php so it can also run in pages that build their own <head>/<body>
// instead of going through header.php (e.g. sandboxed assessment player
// frames), which otherwise wouldn't apply _fw1920/_fw themes correctly.
// Reads/adjusts $coursetheme in place; sets $isfw for the including page's
// own <body> class and any theme-css link it builds.
$isfw = false;
if (isset($coursetheme)) {
	if (strpos($coursetheme,'_fw1920')!==false) {
		$isfw = 1920;
		$coursetheme = str_replace('_fw1920','',$coursetheme);
	} else if (strpos($coursetheme,'_fw')!==false) {
		$isfw = 1000;
		$coursetheme = str_replace(array('_fw1000','_fw'),'',$coursetheme);
	}
}
