<?php
// IMathAS: redirects the current request to $CFG['sandbox-domain'] if it's
// configured and this request isn't already there. Included by
// question-displaying pages that are served directly from the sandbox
// domain (rather than sandboxed in an iframe, like assess2/index.php) -
// isolates them from the main site's cookies/DOM without needing an
// iframe/postMessage bridge (lower isolation than the iframe approach - a
// malicious question can still forge requests to other endpoints also
// served from this domain - but still blocks it from touching the main
// site's non-question pages/cookies/token).
//
// This redirect is defense-in-depth, not the primary mechanism - links to
// these pages should already point at the sandbox domain directly, this just
// catches anything that wasn't updated (an old bookmark, a missed link, a
// direct URL paste, etc).
//
// Only redirects GET requests - redirecting a POST would silently drop the
// request body. By the time a POST hits one of these pages its own form
// action should already target the right domain (forms here post to
// themselves), so this shouldn't come up in normal use.
//
// Must be included after $CFG is loaded (i.e. after init.php/
// init_without_validate.php) and before any output. Only include this from
// the sandbox-domain-served pages themselves - anything that just needs to
// *link* to one of them should use $GLOBALS['sandboxbaseurl'] directly
// instead, not this file (this file's redirect would incorrectly apply to
// whatever page includes it).

if (!empty($CFG['sandbox-domain']) && ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET') {
	$sandboxDomain = rtrim($CFG['sandbox-domain'], '/');
	$sandboxHostPort = preg_replace('#^https?://#i', '', $sandboxDomain);
	if (strcasecmp($_SERVER['HTTP_HOST'], $sandboxHostPort) !== 0) {
		header('Location: ' . $sandboxDomain . $_SERVER['REQUEST_URI']);
		exit;
	}
}
