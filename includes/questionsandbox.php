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
 * Whether, with these display preferences, a question frame may get its math
 * rendered by the page that shows it (javascript/mathjaxshim.js) instead of
 * loading MathJax itself. That leaves out MathJax's expression explorer, so
 * it's not done for the graph display settings that imply a screenreader
 * (0, text alternatives, and 3, text-explorable SVG). The page must also have
 * MathJax with SVG output, which only it knows: see qsbMathHost in AMhelpers2.js.
 */
function qsandbox_math_shim_ok($mathdisp, $graphdisp): bool {
	$mathdisp = intval($mathdisp);
	$graphdisp = intval($graphdisp);
	// mathdisp: 0 is no math rendering, 2 images, 6 Katex; the rest are MathJax
	return $mathdisp > 0 && $mathdisp != 2 && $mathdisp != 6 &&
		($graphdisp == 1 || $graphdisp == 2);
}

/**
 * The JS config the page needs to build its frames (javascript/AMhelpers2.js),
 * as a <script> tag. url and origin are for question frames, and are left
 * out if the sandbox is off; the frame doesn't see the session, so the
 * display preferences it needs go in its URL. mathshim is for those and for
 * sandboxed jsxgraph boards, which are used when a question's scripts are
 * stripped, sandbox or not. jsxurl and jsxorigin are those boards' frame on
 * the sandbox domain, left out if there is none.
 */
function qsandbox_head_config(?string $coursetheme): string {
	global $imasroot, $lastvueupdate;
	$params = array(
		'mathdisp' => intval($_SESSION['mathdisp'] ?? 1),
		'graphdisp' => intval($_SESSION['graphdisp'] ?? 1),
		'useed' => intval($_SESSION['useed'] ?? 1),
	);
	$cfg = array(
		'mathshim' => qsandbox_math_shim_ok($params['mathdisp'], $params['graphdisp'])
	);
	if (qsandbox_enabled()) {
		$origin = qsandbox_origin();
		if (!empty($coursetheme) && preg_match('/^[\w\-]+\.css$/', $coursetheme)) {
			$params['theme'] = $coursetheme;
		}
		$params['v'] = $lastvueupdate ?? '';
		$cfg['url'] = $origin . $imasroot . '/assess2/qframe.php?' . http_build_query($params);
		$cfg['origin'] = ($origin === '') ? null : $origin;
	}
	// sandboxed jsxgraph boards are framed from the sandbox domain, if there
	// is one (assess2/jsxframe.php), whether or not questions use the sandbox
	$jsxorigin = qsandbox_origin();
	if ($jsxorigin !== '') {
		$cfg['jsxurl'] = $jsxorigin . $imasroot . '/assess2/jsxframe.php?' .
			http_build_query(['v' => $lastvueupdate ?? '']);
		$cfg['jsxorigin'] = $jsxorigin;
	}
	return '<script>var qsandboxcfg = ' .
		json_encode($cfg, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_SLASHES) . ';</script>';
}
