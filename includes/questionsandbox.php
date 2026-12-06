<?php
/*
 * Question sandbox: questions that use scripts are shown in a sandboxed
 * iframe (assess2/qframe.php) instead of on the page. See security.md.
 *
 * What a question may do depends on its owner. Each of these is true, false,
 * or an array of the owner user ids it's true for:
 *   $CFG['allow-question-script'] (default true): the question may use
 *     scripts. If not, they're stripped, and the question is shown on the page.
 *   $CFG['allow-question-script-unsandboxed'] (default false): its scripts
 *     run on the page itself, even if allow-question-script doesn't allow
 *     them. If not, a question that uses scripts is shown in the sandbox.
 *   $CFG['allow-question-style'] (default true): the question may use
 *     <style> blocks, which are scoped to the question.
 *
 * If $CFG['sandbox-domain'] is set (like https://sb.site.com: protocol and
 * domain only), the frame is served from there, with allow-same-origin so
 * questions can use localStorage. Otherwise the frame is served from this
 * site, without allow-same-origin, so it gets an opaque origin.
 */

/**
 * Whether a per-owner setting is on for a question's owner. The setting is
 * true, false, or an array of the owner user ids it's on for.
 */
function qsandbox_owner_allowed(string $cfgkey, bool $default, $ownerid): bool {
	global $CFG;
	$val = $CFG[$cfgkey] ?? $default;
	if (is_array($val)) {
		return in_array(intval($ownerid), array_map('intval', $val), true);
	}
	return !empty($val);
}

/**
 * True if any question could be shown in the sandbox: some owners may use
 * scripts, and not everyone's run on the page. (Owners who only get scripts
 * from allow-question-script-unsandboxed don't use the sandbox.)
 */
function qsandbox_enabled(): bool {
	global $CFG;
	if (empty($CFG['allow-question-script'] ?? true)) {
		return false;
	}
	$unsandboxed = $CFG['allow-question-script-unsandboxed'] ?? false;
	return is_array($unsandboxed) || empty($unsandboxed);
}

/**
 * The sandbox domain's origin (scheme://host[:port]), or '' if none is set,
 * or it's not usable: it must be a different host than this one, as
 * allow-same-origin on a frame from this host would undo the sandbox.
 */
function qsandbox_origin(): string {
	global $CFG;
	if (empty($CFG['sandbox-domain'])) {
		return '';
	}
	$parts = parse_url($CFG['sandbox-domain']);
	if (empty($parts['scheme']) || empty($parts['host']) ||
		!in_array(strtolower($parts['scheme']), ['http', 'https'])
	) {
		return '';
	}
	$curhost = strtolower(explode(':', $_SERVER['HTTP_HOST'] ?? '')[0]);
	if (strtolower($parts['host']) === $curhost) {
		return '';
	}
	return strtolower($parts['scheme']) . '://' . strtolower($parts['host']) .
		(isset($parts['port']) ? ':' . intval($parts['port']) : '');
}

/**
 * True if this request came in on the sandbox domain.
 */
function qsandbox_is_sandbox_host(): bool {
	global $CFG;
	if (empty($CFG['sandbox-domain'])) {
		return false;
	}
	$sbhost = parse_url($CFG['sandbox-domain'], PHP_URL_HOST);
	$curhost = explode(':', $_SERVER['HTTP_HOST'] ?? '')[0];
	return !empty($sbhost) && strcasecmp($sbhost, $curhost) === 0;
}

/**
 * The JS config the page needs to build question frames (javascript/AMhelpers2.js),
 * as a <script> tag, or '' if the sandbox is off. The frame doesn't see the
 * session, so the display preferences it needs go in its URL.
 */
function qsandbox_head_config(?string $coursetheme): string {
	global $CFG, $imasroot, $lastvueupdate;
	if (!qsandbox_enabled()) {
		return '';
	}
	$origin = qsandbox_origin();
	$params = array(
		'mathdisp' => intval($_SESSION['mathdisp'] ?? 1),
		'graphdisp' => intval($_SESSION['graphdisp'] ?? 1),
		'useed' => intval($_SESSION['useed'] ?? 1),
	);
	if (!empty($coursetheme) && preg_match('/^[\w\-]+\.css$/', $coursetheme)) {
		$params['theme'] = $coursetheme;
	}
	$params['v'] = $lastvueupdate ?? '';
	$cfg = array(
		'url' => $origin . $imasroot . '/assess2/qframe.php?' . http_build_query($params),
		'origin' => ($origin === '') ? null : $origin
	);
	return '<script>var qsandboxcfg = ' .
		json_encode($cfg, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_SLASHES) . ';</script>';
}
