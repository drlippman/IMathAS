<?php
// IMathAS: on $CFG['sandbox-domain'], serve the including page only to
// navigations (a page load, top-level or in an iframe) - not to
// fetch()/XHR or other subresource requests.
//
// For the legacy v1 gradebook pages (course/gb-viewasid.php, gradeallq.php,
// gb-rescoreq.php), which still run on the sandbox domain with the
// instructor's session. Question script on any sandbox page - including the
// gradebook question frame, assess2/qrender.php - is same-origin with them,
// so without this it could fetch() them for any course the instructor
// teaches. See gradebook-isolation-plan.md, Phase 4.
//
// Uses Sec-Fetch-Dest, which the browser sets and page script can't:
// 'document' (including these pages' own form POSTs) and 'iframe'/'frame'
// are allowed; anything else ('empty' for fetch/XHR, object, embed, ...)
// gets a 403. Browsers that don't send Sec-Fetch-Dest are let through.
//
// Iframes stay allowed so these pages keep working inside an LMS, which a
// server can't tell apart from a hidden iframe made by question script. So
// script can still read these pages through a same-origin iframe - accepted,
// since they only show legacy (v1) assessment data (see the asid=new version
// check in gb-viewasid.php), and forms can't be submitted from the question
// frame (its sandbox has no allow-forms, and fetch() POSTs land here).
//
// Include after init.php, before any output.

if (!empty($CFG['sandbox-domain']) && isset($_SERVER['HTTP_SEC_FETCH_DEST'])) {
	$snoHostPort = preg_replace('#^https?://#i', '', rtrim($CFG['sandbox-domain'], '/'));
	if (isset($_SERVER['HTTP_HOST']) && strcasecmp($_SERVER['HTTP_HOST'], $snoHostPort) === 0) {
		$snoDest = strtolower($_SERVER['HTTP_SEC_FETCH_DEST']);
		if ($snoDest !== 'document' && $snoDest !== 'iframe' && $snoDest !== 'frame') {
			http_response_code(403);
			header('Cache-Control: no-store');
			exit;
		}
	}
}
