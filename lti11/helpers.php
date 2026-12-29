<?php
// IMathAS: LTI 1.1 shared helpers (host/HTTPS checks, OAuth param verification,
// key parsing, CSRF postback tokens, LTI 1.1.2 relaunch, and misc utilities)

/**
 * Relative path (including $imasroot) to the active LTI 1.1 launch script: the root-level
 * stub (e.g. bltilaunch.php) that loads lti11/launch.php, so form actions post back to it.
 */
function lti11_self_path(): string {
    global $imasroot;
    return $imasroot . '/' . basename($_SERVER['SCRIPT_NAME']);
}

/**
 * Full URL (using $basesiteurl) to the active LTI 1.1 launch script.
 */
function lti11_self_url(): string {
    return $GLOBALS['basesiteurl'] . '/' . basename($_SERVER['SCRIPT_NAME']);
}

/**
 * Display an error message inside the standard page wrapper and exit.
 */
function lti11_report_error(string $err): void {
    global $imasroot, $staticroot, $installname, $CFG, $coursetheme, $mathimgurl;
    require_once __DIR__ . '/../header.php';
    printf('<p>%s</p>', Sanitize::encodeStringForDisplay($err));
    require_once __DIR__ . '/../footer.php';
    exit;
}

/**
 * Enforce HTTPS on non-localhost launches, giving instructors (and Moodle admins)
 * actionable guidance.
 */
function lti11_require_https(): void {
    global $urlmode, $installname;
    if ((isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] == 'on') ||
        (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && $_SERVER['HTTP_X_FORWARDED_PROTO'] == 'https')
    ) {
        $urlmode = 'https://';
        return;
    }
    if (($_SERVER['HTTP_HOST'] ?? '') === 'localhost') {
        return;
    }
    $urlmode = 'http://';
    $errormsg = _('This launch was made insecurely (using http instead of https). ');
    $errormsg .= sprintf(_('%s requires secure launches to protect student data. '), $installname);
    $ltirole = is_string($_REQUEST['roles'] ?? null) ? strtolower($_REQUEST['roles']) : '';
    if (strpos($ltirole, 'instructor') !== false ||
        strpos($ltirole, 'administrator') !== false ||
        strpos($ltirole, 'contentdeveloper') !== false
    ) {
        $errormsg .= _('Please update the links or tool in the LMS to use https (aka SSL). ');
        if (($_REQUEST['tool_consumer_info_product_family_code'] ?? '') == 'moodle') {
            $errormsg .= _('In Moodle, you can do this by clicking the "Edit preconfigured tool" icon, scrolling down to Privacy, and clicking the Force SSL checkbox. ');
            $errormsg .= _('If you do not have access to do this, you might need to ask your LMS administrator to enable the Force SSL option. ');
        }
    }
    lti11_report_error($errormsg);
}

/**
 * The root domain of a hostname (port ignored): the last two labels, or as
 * many as domainlevel says the site's cookie domain uses, if that's set to
 * a number of labels (rather than 0 or 'host', for the full hostname).
 */
function lti11_root_domain(string $host): string {
    global $CFG;
    $host = strtolower(explode(':', $host)[0]);
    if (filter_var($host, FILTER_VALIDATE_IP)) {
        return $host;
    }
    $level = $CFG['GEN']['domainlevel'] ?? -2;
    $level = (is_numeric($level) && intval($level) != 0) ? abs(intval($level)) : 2;
    return implode('.', array_slice(explode('.', $host), -$level));
}

/**
 * Everything after a launch redirects to basesiteurl, so the session cookie
 * set during the launch has to be one the browser will send there. If the
 * launch came in on a different hostname (e.g. site.com when basesiteurl uses
 * www.site.com) and the cookie domain doesn't span both (domainlevel 0), re-send
 * the request via 307 before starting a session, passing along the original host
 * so OAuth signature verification checks against what the LMS signed.
 *
 * Returns the original URL if this request was re-sent, or null otherwise.
 */
function lti11_check_launch_host(): ?string {
    global $urlmode, $hostdomain, $sess_cookie_domain;

    $base = parse_url($GLOBALS['basesiteurl'] ?? '');
    $basehost = strtolower($base['host'] ?? '');

    if (isset($_GET['ltiorighost'])) {
        $orighost = Sanitize::domainNameWithPort($_GET['ltiorighost']);
        $_SERVER['REQUEST_URI'] = preg_replace('/[?&]ltiorighost=[^&]*$/', '', $_SERVER['REQUEST_URI']);
        $_SERVER['QUERY_STRING'] = preg_replace('/(^|&)ltiorighost=[^&]*$/', '', $_SERVER['QUERY_STRING'] ?? '');
        unset($_GET['ltiorighost'], $_REQUEST['ltiorighost']);
        if (empty($orighost) || $basehost === '' ||
            lti11_root_domain($orighost) !== lti11_root_domain($basehost)
        ) {
            return null;
        }
        return $urlmode . $orighost . $_SERVER['REQUEST_URI'];
    }

    if (empty($base['scheme']) || $basehost === '') {
        return null;
    }
    if ($basehost === strtolower($hostdomain[0])) {
        return null;
    }
    if (lti11_root_domain($hostdomain[0]) !== lti11_root_domain($basehost)) {
        return null;
    }
    if (!empty($sess_cookie_domain) && $sess_cookie_domain[0] === '.' &&
        substr('.' . $basehost, -strlen($sess_cookie_domain)) === strtolower($sess_cookie_domain)
    ) {
        return null;
    }

    header('Location: ' . $base['scheme'] . '://' . $base['host']
        . (isset($base['port']) ? ':' . $base['port'] : '')
        . $_SERVER['REQUEST_URI']
        . (strpos($_SERVER['REQUEST_URI'], '?') === false ? '?' : '&')
        . 'ltiorighost=' . rawurlencode(Sanitize::domainNameWithPort($_SERVER['HTTP_HOST'])),
        true, 307);
    exit;
}

/**
 * Adds guidance to an invalid signature error for course-level keys.
 * Only shown for instructor-type roles; roles is unsigned here, but it only gates the hint.
 */
function lti11_sig_error_hint(string $err, string $ltikey): string {
    global $DBH, $installname;
    $ltirole = is_string($_REQUEST['roles'] ?? null) ? strtolower($_REQUEST['roles']) : '';
    $isTeacher = (strpos($ltirole, 'instructor') !== false ||
        strpos($ltirole, 'administrator') !== false ||
        strpos($ltirole, 'contentdeveloper') !== false);
    if (!$isTeacher ||
        strpos($err, 'Invalid signature') !== 0 ||
        !preg_match('/^(?:LTIkey|placein)_(\d+)(?:_[01])?$/', $ltikey, $m)
    ) {
        return $err;
    }
    $cid = intval($m[1]);
    $err .= ' ' . sprintf(_('Make sure the secret you are using in the LMS is the one from the course settings of %s course ID %d.'), $installname, $cid);

    // Check if the course owner's group has a school-wide LTI setup
    $stm = $DBH->prepare("SELECT iu.groupid FROM imas_courses AS ic JOIN imas_users AS iu ON ic.ownerid=iu.id WHERE ic.id=?");
    $stm->execute(array($cid));
    $groupid = $stm->fetchColumn();
    if ($groupid !== false && intval($groupid) > 0) {
        $stm = $DBH->prepare("SELECT id FROM imas_users WHERE (rights=11 OR rights=76 OR rights=77) AND groupid=? LIMIT 1");
        $stm->execute(array($groupid));
        $hasGroupLTI = ($stm->fetchColumn() !== false);
        $stm = $DBH->prepare("SELECT deploymentid FROM imas_lti_groupassoc WHERE groupid=? LIMIT 1");
        $stm->execute(array($groupid));
        $hasLTI13 = ($stm->fetchColumn() !== false);
        if ($hasLTI13) {
            $err .= ' ' . _('Your school may already have a school-wide LTI 1.3 connection established. If so and you want to use that, remove the course-level LTI configuration in your LMS.');
        } else if ($hasGroupLTI) {
            $err .= ' ' . _('Your school may already have a school-wide key and secret established. If so and you want to use that, remove the course-level LTI configuration in your LMS.');
        }
    }

    // Canvas: a second app install with a different secret is a common cause
    $isCanvas = (($_REQUEST['tool_consumer_info_product_family_code'] ?? '') === 'canvas');
    foreach (['tool_consumer_instance_guid', 'launch_presentation_return_url', 'ext_content_return_url'] as $p) {
        if (isset($_REQUEST[$p]) && is_string($_REQUEST[$p]) && stripos($_REQUEST[$p], 'instructure.com') !== false) {
            $isCanvas = true;
        }
    }
    if ($isCanvas) {
        $err .= ' ' . sprintf(_('Also make sure you don\'t have multiple %s "apps" in Canvas Settings -> Apps -> View App Configurations.'), $installname);
    }
    return $err;
}

/**
 * Parse a verified LTI 1.1 consumer key into its structured metadata.
 *
 * @param string $ltikey
 * @return array{type:string, keylookup:string, courseid:?int, authmode:int, shortorg:string}
 */
function lti11_parse_key(string $ltikey): array {
    if (preg_match('/^(?:LTIkey|placein)_(\d+)(?:_([01]))?$/', $ltikey, $m)) {
        return [
            'type' => 'course',
            'keylookup' => 'c',
            'courseid' => intval($m[1]),
            'authmode' => isset($m[2]) ? intval($m[2]) : 0,
            'shortorg' => $m[1],
        ];
    }
    return [
        'type' => 'global',
        'keylookup' => 'u',
        'courseid' => null,
        'authmode' => 1,
        'shortorg' => $ltikey,
    ];
}

/**
 * Extract the key prefix before ':' from a stored ltiorg string.
 */
function lti11_shortorg(string $ltiorg): string {
    return explode(':', $ltiorg, 2)[0];
}

/**
 * Build an escaped SQL LIKE pattern matching ltiorg prefix "shortorg:%".
 */
function lti11_org_like(string $ltiorg): string {
    return addcslashes(lti11_shortorg($ltiorg), "%_\\") . ':%';
}

/**
 * Standardize an LTI 1.1 roles string to 'instructor' or 'learner'.
 */
function lti11_parse_role(?string $roles): string {
    $ltirole = is_string($roles) ? strtolower($roles) : '';
    if (strpos($ltirole, 'instructor') !== false ||
        strpos($ltirole, 'administrator') !== false ||
        strpos($ltirole, 'contentdeveloper') !== false
    ) {
        return 'instructor';
    }
    return 'learner';
}

/**
 * Check whether an IMathAS user has teaching rights (> 19).
 */
function lti11_user_can_teach(int $userid): bool {
    global $DBH;
    $stm = $DBH->prepare('SELECT rights FROM imas_users WHERE id=?');
    $stm->execute(array($userid));
    return (intval($stm->fetchColumn(0)) > 19);
}

/**
 * Validate a browser-facing return URL (redirect or form action).
 * Requires https:// (or http://localhost when running on localhost) and no embedded credentials.
 */
function lti11_is_safe_return_url($url): bool {
    if (!is_string($url) || trim($url) === '') {
        return false;
    }
    $parts = parse_url(trim($url));
    if ($parts === false || empty($parts['scheme']) || empty($parts['host'])) {
        return false;
    }
    if (isset($parts['user']) || isset($parts['pass'])) {
        return false;
    }
    $scheme = strtolower($parts['scheme']);
    if ($scheme === 'https') {
        return true;
    }
    if ($scheme === 'http' && strtolower($parts['host']) === 'localhost' &&
        (!empty($GLOBALS['CFG']['LTI']['allow_localhost']) || (function_exists('isDevEnvironment') && isDevEnvironment()))
    ) {
        return true;
    }
    return false;
}

/**
 * Get or create the per-session CSRF token for internal LTI postback forms.
 */
function lti11_get_postback_token(): string {
    if (empty($_SESSION['lti_postback_token'])) {
        $_SESSION['lti_postback_token'] = bin2hex(random_bytes(16));
    }
    return $_SESSION['lti_postback_token'];
}

/**
 * Verify the CSRF token on an internal LTI postback form.
 */
function lti11_verify_postback_token(): void {
    if (empty($_SESSION['lti_postback_token']) ||
        !is_string($_POST['lti_csrf_token'] ?? null) ||
        !hash_equals($_SESSION['lti_postback_token'], $_POST['lti_csrf_token'])
    ) {
        lti11_report_error(_('Unable to verify request source. Please go back to your LMS and try again.'));
    }
}

/**
 * Generate a random 64-character hex state token for LTI 1.1.2 relaunch.
 */
function lti11_generate_tool_state(): string {
    return bin2hex(random_bytes(32));
}

/**
 * LTI 1.1.2 cookie-check relaunch step 1: post tool_state + platform_state back to relaunch_url.
 */
function lti11_do_112_relaunch(): void {
    if (!isset($_REQUEST['platform_state']) || !is_string($_REQUEST['platform_state'])) {
        lti11_report_error(_('Missing platform_state'));
    }
    if (!lti11_is_safe_return_url($_REQUEST['relaunch_url'] ?? '')) {
        lti11_report_error(_('Invalid relaunch_url'));
    }

    $_SESSION['lti_tool_state'] = lti11_generate_tool_state();
    echo '<html lang="en"><body><form id="theform" method="POST" action="' . Sanitize::encodeStringForDisplay($_REQUEST['relaunch_url']) . '">
        <input type="hidden" name="tool_state" value="' . Sanitize::encodeStringForDisplay($_SESSION['lti_tool_state']) . '">
        <input type="hidden" name="platform_state" value="' . Sanitize::encodeStringForDisplay($_REQUEST['platform_state']) . '">
        </form><script>document.getElementById("theform").submit();</script></body></html>';
    exit;
}

/**
 * LTI 1.1.2 cookie-check relaunch step 2: verify returned tool_state matches session.
 */
function lti11_verify_112_relaunch(): void {
    if (empty($_SESSION['lti_tool_state'])) {
        lti11_report_error(_('Invalid tool_state. May have been unable to set cookie.'));
    } else if (!is_string($_REQUEST['tool_state'] ?? null) ||
        !hash_equals($_SESSION['lti_tool_state'], $_REQUEST['tool_state'])
    ) {
        lti11_report_error(_('Invalid tool_state'));
    }
    unset($_SESSION['lti_tool_state']);
}

/**
 * OAuthRequest::from_request only signs query string, urlencoded POST body,
 * and Authorization header params, while $_REQUEST could include unsigned
 * values (e.g. multipart POST body, cookies). After signature verification,
 * make sure values read before verification weren't different, reject ambiguous
 * duplicate parameter values, replace $_REQUEST with the verified params (for
 * hook compatibility), clear $_POST/$_GET so unsigned inputs cannot be read
 * later, and return the verified params array.
 */
function lti11_use_verified_params(OAuthRequest $request, string $ltiuserid, string $ltikey): array {
    $params = $request->get_parameters();
    foreach ($params as $k => $v) {
        if (is_array($v)) {
            if (count(array_unique($v, SORT_STRING)) !== 1) {
                lti11_report_error(_('Unable to launch - launch parameter sent more than once with different values'));
            }
            $params[$k] = reset($v);
        }
    }
    if (($params['user_id'] ?? null) !== $ltiuserid ||
        ($params['oauth_consumer_key'] ?? null) !== $ltikey ||
        empty($params['context_id']) ||
        empty($params['lti_version'])
    ) {
        lti11_report_error(_('Unable to launch - launch parameters do not match the signed request'));
    }
    $_REQUEST = $params;
    $_POST = array();
    $_GET = array();
    return $params;
}

/**
 * Clear per-launch session fields before recording a new LTI launch, so stale
 * state from an earlier launch in the same browser session cannot leak over.
 */
function lti11_clear_per_launch_session(): void {
    $keys = [
        'place_aid',
        'lti_refcid',
        'open_folder',
        'lti_launch_mode',
        'lti_duedate',
        'lti_selection_return',
        'lti_selection_return_format',
        'lti_selection_targets',
        'lti_selection_type',
        'lti_selection_data',
        'lti_launch_get',
        'ltitlwrds',
        'lticanuselatepass',
        'ltiitemcid',
        'lti_pending_userid',
        'LMSfirstname',
        'LMSlastname',
        'LMSemail',
    ];
    foreach ($keys as $k) {
        unset($_SESSION[$k]);
    }
}

/**
 * Recursively find a folder block ID in an unserialized course itemorder array.
 * Returns the dash-delimited folder location (e.g. '0-2-1') or '' if not found.
 */
function lti11_find_folder(array $items, string $targetId, string $loc = '0'): string {
    foreach ($items as $k => $b) {
        if (is_array($b)) {
            if (isset($b['id']) && (string) $b['id'] === $targetId) {
                return $loc . '-' . ($k + 1);
            }
            if (!empty($b['items']) && is_array($b['items'])) {
                $out = lti11_find_folder($b['items'], $targetId, $loc . '-' . ($k + 1));
                if ($out !== '') {
                    return $out;
                }
            }
        }
    }
    return '';
}

/**
 * Format a duration in seconds as a human-readable string for Assess v1 time limits.
 */
function lti11_format_timelimit(int $timelimit): string {
    if ($timelimit > 3600) {
        $tlhrs = floor($timelimit / 3600);
        $tlrem = $timelimit % 3600;
        $tlmin = floor($tlrem / 60);
        $tlsec = $tlrem % 60;
        $tlwrds = "$tlhrs hour" . ($tlhrs > 1 ? 's' : '');
        if ($tlmin > 0) {
            $tlwrds .= ", $tlmin minute" . ($tlmin > 1 ? 's' : '');
        }
        if ($tlsec > 0) {
            $tlwrds .= ", $tlsec second" . ($tlsec > 1 ? 's' : '');
        }
        return $tlwrds;
    }
    if ($timelimit > 60) {
        $tlmin = floor($timelimit / 60);
        $tlsec = $timelimit % 60;
        $tlwrds = "$tlmin minute" . ($tlmin > 1 ? 's' : '');
        if ($tlsec > 0) {
            $tlwrds .= ", $tlsec second" . ($tlsec > 1 ? 's' : '');
        }
        return $tlwrds;
    }
    return $timelimit . ' second(s)';
}
