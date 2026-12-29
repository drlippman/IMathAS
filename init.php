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

require_once __DIR__ . "/i18n/i18n.php";

//Look to see if a hook file is defined, and include if it is
if (isset($CFG['hooks']['init'])) {
	require_once $CFG['hooks']['init'];
}

$lastvueupdate = '2026122711e73b';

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

// The question sandbox domain only serves the question frame. Question
// script there can make same-origin requests, so no other page may answer
// on it, even if the session cookie is shared with it.
if (!empty($CFG['sandbox-domain'])) {
	require_once __DIR__ . '/includes/questionsandbox.php';
	if (qsandbox_is_sandbox_host() && empty($isQuestionFrame)) {
		http_response_code(403);
		echo 'Not available on this domain';
		exit;
	}
}

$hostdomain = explode(':', Sanitize::domainNameWithPort($_SERVER['HTTP_HOST']));
$hostparts = explode('.', $hostdomain[0]);
if ((!function_exists('isDevEnvironment') || !isDevEnvironment())
    && $hostdomain[0] != 'localhost'
    && !is_numeric($hostparts[count($hostparts)-1])
) {
	$path = $imasroot == '' ? '/' : $imasroot;
	$domainlevel = $CFG['GEN']['domainlevel'] ?? -2;
	$sess_cookie_hostonly = ($domainlevel === 'host');
	if ($sess_cookie_hostonly) {
		// A __Host- cookie: the browser only accepts it with Secure, Path=/
		// and no Domain, so it's only sent to this exact host, and no other
		// subdomain (like a question sandbox domain) can set one that this
		// host would get. Path has to be /, so the name includes $imasroot
		// to keep installs on the same host apart.
		$sess_cookie_domain = '';
		$path = '/';
		if (strncmp(session_name(), '__Host-', 7) !== 0) {
			session_name('__Host-' . session_name() . preg_replace('/\W+/', '_', rtrim($imasroot, '/')));
		}
	} else if ($domainlevel == 0) {
		$sess_cookie_domain = implode('.', $hostparts);
	} else {
		$sess_cookie_domain = '.'.implode('.',array_slice($hostparts,$domainlevel));
	}
	if (disallowsSameSiteNone()) {
		session_set_cookie_params(0, $path, $sess_cookie_domain, $sess_cookie_hostonly, true);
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
	global $imasroot;
	// a __Host- cookie (the session cookie, when domainlevel is 'host') is
	// only accepted, even to clear it, with Secure and Path=/
	$ishostcookie = (strncmp($name, '__Host-', 7) === 0);
	$path = ($imasroot == '' || $ishostcookie) ? '/' : $imasroot;
	if ($_SERVER['HTTP_HOST'] == 'localhost' || disallowsSameSiteNone()) {
		setcookie($name, $value, $expires, $path, '', $ishostcookie, $httponly);
	} else {
		setcookie($name, $value, array(
			'expires' => $expires,
			'secure' => true,
			'samesite'=>'None',
			'httponly'=>$httponly,
			'path' => $path
		));
	}
	$_COOKIE[$name] = $value;
}
}

if (!function_exists('getClientIP')) {
function getClientIP() {
	global $CFG;
	if (isset($CFG['GEN']) && is_array($CFG['GEN']) && array_key_exists('trusted_ip_header', $CFG['GEN'])) {
		$hdrs = $CFG['GEN']['trusted_ip_header'];
		if ($hdrs === null || $hdrs === false || $hdrs === '' || $hdrs === array()) {
			return $_SERVER['REMOTE_ADDR'] ?? '';
		}
		if (is_string($hdrs)) {
			$hdrs = array($hdrs);
		}
		if (is_array($hdrs)) {
			foreach ($hdrs as $h) {
				if (!is_string($h) || $h === '') { continue; }
				$key = strtoupper(str_replace('-', '_', $h));
				if ($key !== 'REMOTE_ADDR' && strncmp($key, 'HTTP_', 5) !== 0) {
					$key = 'HTTP_' . $key;
				}
				if (!empty($_SERVER[$key])) {
					return $_SERVER[$key];
				}
			}
		}
		return $_SERVER['REMOTE_ADDR'] ?? '';
	}
	return $_SERVER['HTTP_CF_CONNECTING_IP']
		?? $_SERVER['HTTP_X_FORWARDED_FOR']
		?? $_SERVER['REMOTE_ADDR']
		?? $_SERVER['HTTP_CLIENT_IP']
		?? '';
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
  if (!empty($CFG['assess2-use-vue-dev'])) {
    header('Access-Control-Allow-Origin: '. $CFG['assess2-use-vue-dev-address']);
	// need to disable csrfp for vue dev
	$CFG['use_csrfp'] = false;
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
