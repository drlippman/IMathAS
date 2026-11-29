<?php

require_once __DIR__ . "/includes/sanitize.php";

if((isset($_SERVER['HTTPS']) && $_SERVER['HTTPS']=='on') || (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && $_SERVER['HTTP_X_FORWARDED_PROTO']=='https'))  {
    $urlmode = 'https://';
} else {
    $urlmode = 'http://';
}

// Load site config.
if (!file_exists(__DIR__ . "/config.php")) {
	header('Location: ' . Sanitize::url($urlmode . $_SERVER['HTTP_HOST'] . rtrim(dirname($_SERVER['PHP_SELF']), '/\\') . "/install.php?r=" . Sanitize::randomQueryStringParam()));
}

require_once __DIR__ . "/config.php";

// define the sandboxbaseurl which will be used for all pages that 
// should be served from sandbox-domain.  Falls back to main site 
// page if sandbox-domain not defined.
if (!isset($GLOBALS['sandboxbaseurl'])) {
	if (!empty($CFG['sandbox-domain'])) {
		$GLOBALS['sandboxbaseurl'] = rtrim($CFG['sandbox-domain'], '/') . $imasroot;
	} else {
		$GLOBALS['sandboxbaseurl'] = $GLOBALS['basesiteurl'];
	}
}
if (!empty($CFG['base-domain'])) {
	$GLOBALS['basesiteurl'] = rtrim($CFG['base-domain'], '/') . $imasroot;
}

require_once __DIR__ . "/i18n/i18n.php";

//Look to see if a hook file is defined, and include if it is
if (isset($CFG['hooks']['init'])) {
	require_once $CFG['hooks']['init'];
}

$lastvueupdate = '20261123';

// setup session stuff
if (!function_exists('disallowsSameSiteNone')) {
function disallowsSameSiteNone () {
	// based on https://devblogs.microsoft.com/aspnet/upcoming-samesite-cookie-changes-in-asp-net-and-asp-net-core/
	if (!isset($_SERVER['HTTP_USER_AGENT'])) { return false; }
    $userAgent = $_SERVER['HTTP_USER_AGENT'];
	if (strpos($userAgent, "CPU iPhone OS 12") !== false ||
		strpos($userAgent, "iPad; CPU OS 12") !== false
	) {
		return true;
	}
	if (strpos($userAgent, "Macintosh; Intel Mac OS X 10_14") !== false &&
		strpos($userAgent, "Version/") !== false &&
		strpos($userAgent, "Safari") !== false
	) {
		return true;
	}
	if (strpos($userAgent, "Chrome/5") !== false ||
		strpos($userAgent, "Chrome/6") !== false
	) {
		return true;
	}

	return false;
}
}
if (isset($sessionpath)) { session_save_path($sessionpath);}
// don't accept client-supplied session ids that don't exist server-side
ini_set('session.use_strict_mode', 1);
ini_set('session.gc_maxlifetime',$CFG['GEN']['sessionmaxlife'] ?? 432000);
if (isset($CFG['GEN']['gc_divisor'])) {
    ini_set('session.gc_divisor', $CFG['GEN']['gc_divisor']);
}
if (isset($CFG['MySQL_ver']) && $CFG['MySQL_ver'] >= 8) {
    define('MYSQL_LEFT_WRDBND', '\\b');
    define('MYSQL_RIGHT_WRDBND', '\\b');
} else {
    define('MYSQL_LEFT_WRDBND', '[[:<:]]');
    define('MYSQL_RIGHT_WRDBND', '[[:>:]]');
}

$hostdomain = explode(':', Sanitize::domainNameWithPort($_SERVER['HTTP_HOST']));
$hostparts = explode('.', $hostdomain[0]);
// *.localhost is a reserved special-use domain (RFC 6761) that always
// resolves to loopback - safe to recognize by suffix rather than exact
// match, so multi-host local testing (e.g. app.localhost / sb.localhost for
// a sandbox-domain setup) works the same way plain "localhost" always has.
// Secure/SameSite=None cookies require HTTPS, which local dev typically
// isn't running, so this also has to skip that below, same as the existing
// disallowsSameSiteNone() escape hatch for old browsers.
$isLocalDevDomain = (strtolower(end($hostparts)) === 'localhost');
if ((!function_exists('isDevEnvironment') || !isDevEnvironment())
    && $hostdomain[0] != 'localhost'
    && !is_numeric($hostparts[count($hostparts)-1])
) {
	$path = $imasroot == '' ? '/' : $imasroot;
	if (isset($CFG['GEN']['domainlevel']) && $CFG['GEN']['domainlevel'] == 0) {
		$sess_cookie_domain = implode('.', $hostparts);
	} else {
		$sess_cookie_domain = '.'.implode('.',array_slice($hostparts,isset($CFG['GEN']['domainlevel'])?$CFG['GEN']['domainlevel']:-2));
	}
	if (disallowsSameSiteNone() || $isLocalDevDomain) {
		session_set_cookie_params(0, $path, $sess_cookie_domain, false, true);
	} else {
		session_set_cookie_params(array(
			'lifetime' => 0,
			'path' => $path,
			'domain' => $sess_cookie_domain,
            'secure' => true,
            'httponly' => true,
			'samesite'=>'None'
		));
  }
}
if (!function_exists('setsecurecookie')) {
function setsecurecookie($name, $value, $expires=0, $httponly=true) {
	global $imasroot, $isLocalDevDomain;
	if ($_SERVER['HTTP_HOST'] == 'localhost' || $isLocalDevDomain || disallowsSameSiteNone()) {
		setcookie($name, $value, $expires, $imasroot == '' ? '/' : $imasroot, '', false, $httponly);
	} else {
		setcookie($name, $value, array(
			'expires' => $expires,
			'secure' => true,
			'samesite'=>'None',
			'httponly'=>$httponly,
			'path' => ($imasroot == '' ? '/' : $imasroot)
		));
	}
	$_COOKIE[$name] = $value;
}
}

// prevent errors in PHP < 7.2
if (!defined('JSON_INVALID_UTF8_IGNORE')) {
	define('JSON_INVALID_UTF8_IGNORE', 0);
}

// set default user agent for file_get_contents
ini_set('user_agent', Sanitize::simpleASCII($GLOBALS['installname'] ?? 'IMathAS'));

// Store PHP sessions in the database.
if (!isset($use_local_sessions)) {
  if (!empty($CFG['redis'])) {
		$redispath = $CFG['redis'] . ((strpos($CFG['redis'], '?')===false)?'?':'&')
			. 'prefix='.preg_replace('/\W/','',$installname);
  	ini_set('session.save_handler', 'redis');
  	ini_set('session.save_path', $redispath);
  } else {
	require_once __DIR__ . "/includes/session.php";
	session_set_save_handler(new SessionDBHandler(), true);
  }
}

$staticroot = $imasroot;

// set CORS headers if running on localhost
if ($_SERVER['HTTP_HOST'] == 'localhost') {
  // to help with development, while vue runs on 8080
  // be sure to disable csrfp for vue dev
  if (!empty($CFG['assess2-use-vue-dev'])) {
    header('Access-Control-Allow-Origin: '. $CFG['assess2-use-vue-dev-address']);
  }
  header("Access-Control-Allow-Credentials: true");
  header("Access-Control-Allow-Methods: POST, GET, OPTIONS");
  header("Access-Control-Allow-Headers: Origin");
}

// Load validate.php?
if (!isset($init_skip_validate) || (isset($init_skip_validate) && false == $init_skip_validate)) {
	require_once __DIR__ . "/validate.php";
} else if (!empty($init_session_start)) {
	session_start();
}
if (isset($CFG['static_server']) && !empty($_SESSION['static_ok'])) {
    $staticroot = $CFG['static_server'];
}
/*
if (isset($_SESSION['ratelimiter']) && isset($CFG['GEN']['ratelimit']) &&
	$_SERVER['REQUEST_METHOD'] === 'POST' &&
	microtime(true)-$_SESSION['ratelimiter'] < $CFG['GEN']['ratelimit']
) {
	echo "Slow down: ".(microtime(true)-$_SESSION['ratelimiter']);
	$_SESSION['ratelimiter'] = microtime(true);
	exit;
} else {
	$_SESSION['ratelimiter'] = microtime(true);
}
*/
