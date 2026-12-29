<?php

//Adapted from OWASP Foundation's CSRFP Protector
//Licensed under the Apache License, Version 2.0

if (!defined('__CSRF_PROTECTOR__')) {
	define('__CSRF_PROTECTOR__', true); 	// to avoid multiple declaration errors

	// name of HTTP POST variable for authentication
	define("CSRFP_TOKEN","csrfp-token");

	/**
	 * child exception classes
	 */
	class configFileNotFoundException extends \exception {};
	class logDirectoryNotFoundException extends \exception {};
	class jsFileNotFoundException extends \exception {};
	class logFileWriteError extends \exception {};
	class baseJSFileNotFoundExceptio extends \exception {};
	class incompleteConfigurationException extends \exception {};
	class alreadyInitializedException extends \exception {};

	class csrfProtector
	{
		/*
		 * Variable: $isValidHTML
		 * flag to check if output file is a valid HTML or not
		 * @var bool
		 */
		private static $isValidHTML = false;

		/*
		 * Variable: $scope
		 * Which token pool this page's requests are given a token from, and
		 * the primary pool rendered into the page. Pages that render untrusted
		 * (instructor-authored) question content must use a scope other than
		 * 'default' so that the token exposed to that page can never validate
		 * a request against a page of a different scope - eg 'default' scope
		 * endpoints reject a 'question' scoped token, and vice versa. This
		 * keeps script embedded in a question from ever having access to a
		 * token usable to forge requests to privileged, non-question-related
		 * endpoints.
		 * @var string
		 */
		private static $scope = 'default';

		/*
		 * Variable: $acceptScopes
		 * The full list of scopes accepted when validating an incoming
		 * request's token, as passed to init(). The first entry is always
		 * $scope, the primary scope used for the token issued to the page.
		 * Additional scopes let a single endpoint accept posts originating
		 * from pages rendered under a different scope, without widening
		 * what's exposed to any one page.
		 * @var array
		 */
		private static $acceptScopes = array('default');

		public static $config = array(
			'failedAuthAction' => 'block',
			'tokenLength' => 10,
			'logDirectory' => "log",
			'jsUrl' => ''  //set in init, after basesiteurl is defined
		);

		/*
		 * Function: sessionKey
		 * Returns the $_SESSION key holding the token for the given (or
		 * current) scope. Scopes other than 'default' get their own key so
		 * that tokens from different scopes are never interchangeable.
		 */
		private static function sessionKey($scope = null)
		{
			$scope = $scope ?? self::$scope;
			return $scope === 'default' ? CSRFP_TOKEN : CSRFP_TOKEN . '-' . $scope;
		}

		public static function init($length = null, $action = null, $scope = 'default')
		{
			global $userid;
			if (empty($userid)) { //only run if $userid is set
				return;
			}

			$scopeList = array_values(array_filter(array_map('trim', explode(',', $scope ?: 'default')), 'strlen'));
			if (empty($scopeList)) {
				$scopeList = array('default');
			}
			// An 'admin' token is never exposed anywhere a 'default' one isn't
			// (admin-scope pages get extra headers, see includes/scopeheaders.php,
			// and the token is withheld more strictly, see withholdToken),
			// so accept it wherever 'default' is accepted. That lets admin-scope
			// pages post to ordinary endpoints, while admin-only endpoints
			// (scope 'admin') still refuse a default token.
			if (in_array('default', $scopeList, true) && !in_array('admin', $scopeList, true)) {
				$scopeList[] = 'admin';
			}
			self::$scope = $scopeList[0];
			self::$acceptScopes = $scopeList;

			if ($GLOBALS['CFG']['use_csrfp']==='log') {
				self::$config['failedAuthAction'] = 'log';
			}

			self::$config['jsUrl'] = $GLOBALS['basesiteurl'] . "/csrfp/js/simplecsrfprotector.js?v=121926";

			// Authorise the incoming request. Gate on any accepted scope
			// having a session token, not just the primary one, so a request
			// carrying a valid secondary-scope token isn't skipped just
			// because the primary scope hasn't been issued one yet.
			// Scoped endpoints that do not accept 'default' (e.g. 'admin',
			// 'question') always check: otherwise any POST would get through
			// until a page in that scope had issued its token this session.
			$nonDefaultOnly = !in_array('default', self::$acceptScopes, true);
			if ($nonDefaultOnly || self::anyAcceptedSessionTokenSet()) {
				self::authorizePost();
			}

			if (!isset($_SESSION[self::sessionKey()])) {
				self::refreshToken();
			}

			// An admin page loaded by a browser that doesn't send Sec-Fetch
			// headers won't get a token (see withholdToken), so its forms
			// can't be submitted. Say why instead of failing on submit.
			if (self::$scope === 'admin' && self::$config['failedAuthAction'] === 'block' &&
				!isset($_SERVER['HTTP_SEC_FETCH_MODE'])
			) {
				http_response_code(403);
				echo _('Admin pages need a current web browser (one that sends Sec-Fetch headers), on a secure (https) connection.');
				exit;
			}

			// Initialize output buffering handler
			ob_start('csrfProtector::ob_handler');

		}
		public static function authorizePost()
		{
			if ($_SERVER['REQUEST_METHOD'] === 'POST') {

				// look for token in payload else from header
				$token = self::getTokenFromRequest();

				//currently for same origin only
				if (!($token && self::isValidToken($token))) {

					//action in case of failed validation
					self::failedValidationAction();
				}
			}
		}

		/*
		 * Fucntion: getTokenFromRequest
		 * function to get token in case of POST request
		 *
		 * Parameters:
		 * void
		 *
		 * Returns:
		 * any (string / bool) - token retrieved from header or form payload
		 */
		private static function getTokenFromRequest() {
			// look for in $_POST, then header
			if (isset($_POST[CSRFP_TOKEN])) {
				return $_POST[CSRFP_TOKEN];
			}

			if (function_exists('apache_request_headers')) {
				$apache_headers = array_change_key_case(apache_request_headers(), CASE_LOWER);
				$lowertoken = strtolower(CSRFP_TOKEN);
				if (isset($apache_headers[$lowertoken])) {
					return $apache_headers[$lowertoken];
				}
			}

			return false;
		}

		/*
		 * Function: isValidToken
		 * function to check the validity of token in session array
		 * Checks the token against every scope passed to init(), not just
		 * the primary scope, so an endpoint can accept posts originating
		 * from pages rendered under a different (but explicitly listed) scope.
		 *
		 * Parameters:
		 * $token - the token sent with GET or POST payload
		 *
		 * Returns:
		 * bool - true if its valid else false
		 */
		private static function isValidToken($token) {
			foreach (self::$acceptScopes as $scope) {
				$sessKey = self::sessionKey($scope);
				if (isset($_SESSION[$sessKey]) && $_SESSION[$sessKey] == $token) {
					return true;
				}
			}
			return false;
		}

		/*
		 * Function: anyAcceptedSessionTokenSet
		 * Whether any of the accepted scopes (self::$acceptScopes) currently
		 * has a token in the session, ie there's something for an incoming
		 * request to be validated against.
		 *
		 * Returns:
		 * bool
		 */
		private static function anyAcceptedSessionTokenSet() {
			foreach (self::$acceptScopes as $scope) {
				if (isset($_SESSION[self::sessionKey($scope)])) {
					return true;
				}
			}
			return false;
		}

		/*
		 * Function: failedValidationAction
		 * function to be called in case of failed validation
		 * performs logging and take appropriate action
		 *
		 * Parameters:
		 * void
		 *
		 * Returns:
		 * void
		 */
		private static function failedValidationAction()
		{
			if (!file_exists(__DIR__ . '/' . self::$config['logDirectory']))
				throw new logDirectoryNotFoundException("OWASP CSRFProtector: Log Directory Not Found!");

			//call the logging function
			static::logCSRFattack();

			if (self::$config['failedAuthAction']==='log') {
				//just log - no action
			} else {
				if (isset($GLOBALS['CFG']['csrfp_error_message'])) {
					exit($GLOBALS['CFG']['csrfp_error_message']);
				} else if (isset($GLOBALS['no_session_handler']) && $GLOBALS['no_session_handler']=='json_error') {
					echo '{"error":"no_csrfp"}';
					exit;
				} else {
					$err = 'Your submission has been blocked because we were unable to verify it came from a valid source. ';
					$err .= 'This can happen if you have two browser windows open and logged in within one while the other was open, ';
					$err .= 'or for some other reason your browsing session reset.';
					exit($err);
				}
			}
		}

		/*
		 * Function: refreshToken
		 * Function to set auth cookie
		 *
		 * Parameters:
		 * void
		 *
		 * Returns:
		 * void
		 */
		public static function refreshToken()
		{
			$token = self::generateAuthToken();

			$_SESSION[self::sessionKey()] = $token;
		}
		/*
		 * Function: generateAuthToken
		 * function to generate random hash of length as given in parameter
		 * max length = 128
		 *
		 * Parameters:
		 * length to hash required, int
		 *
		 * Returns:
		 * string, token
		 */
		public static function generateAuthToken()
		{
			// todo - make this a member method / configurable
			$randLength = 64;

			$tokenLength = self::$config['tokenLength'];

			//#todo - if $length > 128 throw exception

			if (function_exists("random_bytes")) {
				$token = bin2hex(random_bytes($randLength));
			} elseif (function_exists("openssl_random_pseudo_bytes")) {
				$token = bin2hex(openssl_random_pseudo_bytes($randLength));
			} else {
				$token = '';
				for ($i = 0; $i < 128; ++$i) {
					$r = mt_rand (0, 35);
					if ($r < 26) {
						$c = chr(ord('a') + $r);
					} else {
						$c = chr(ord('0') + $r - 26);
					}
					$token .= $c;
				}
			}
			return substr($token, 0, $tokenLength);
		}

		/*
		 * Function: withholdToken
		 * Whether to leave the token out of this response because it was
		 * requested by script (fetch/XHR) rather than loaded as a page.
		 * Otherwise script in a question-scope page could fetch any page, or
		 * an endpoint that redirects to one, and read that page's token. The
		 * page's own token is still added to forms on submit by the csrfp JS.
		 *
		 * The admin scope fails closed: its token is only given to a top-level
		 * page load, so browsers that don't send Sec-Fetch headers never get
		 * one. Question script can always borrow a same-origin default-scope
		 * page (iframe or window.open) to make requests from, so nothing short
		 * of this keeps an admin token from it in those browsers. Other scopes
		 * fail open: a default token is readable from such a borrowed page
		 * anyway, and students shouldn't need a current browser.
		 *
		 * Returns:
		 * bool
		 */
		private static function withholdToken()
		{
			$mode = $_SERVER['HTTP_SEC_FETCH_MODE'] ?? '';
			if (self::$scope === 'admin') {
				return $mode !== 'navigate' ||
					($_SERVER['HTTP_SEC_FETCH_DEST'] ?? '') !== 'document';
			}
			return $mode !== '' && $mode !== 'navigate';
		}

		/*
		* Function: get_csrf_input_tag
		*
		* Return:
		* string, of HTML input tag containing CSRFP token
		*/
		private static function get_csrf_input_tag()
		{
			$out = '<input type="hidden" name="'.CSRFP_TOKEN.'" ';
			$out .= 'class="'.CSRFP_TOKEN.'" value="'.$_SESSION[self::sessionKey()].'" />';
			return $out;
		}

		/*
		 * Function: output_header_code
		 * outputs the token information and script tag
		 * for placement into the <head>
		 *
		 * Return:
		 * string, for inclusion in <head>
		 */
		public static function output_header_code()
		{
			if (self::withholdToken()) {
				return '';
			}
			$out = '<script type="text/javascript" src="' . self::$config['jsUrl'] . '"></script>';
			$out .= '<script type="text/javascript">';
			$out .= 'CSRFP.setToken("'.$_SESSION[self::sessionKey()].'");</script>';

			return $out;
		}


		/*
		 * Function: ob_handler
		 * Rewrites <form> on the fly to add CSRF tokens to them.
		 *
		 * Parameters:
		 * $buffer - output buffer to which all output are stored
		 * $flag - INT
		 *
		 * Return:
		 * string, complete output buffer
		 */
		public static function ob_handler($buffer, $flags)
		{
			if (self::withholdToken()) {
				return $buffer;
			}
			// Even though the user told us to rewrite, we should do a quick heuristic
		    // to check if the page is *actually* HTML. We don't begin rewriting until
		    // we hit the first <html tag.
		    if (!self::$isValidHTML) {
		        // not HTML until proven otherwise
		        if (stripos($buffer, '<html') !== false) {
		            self::$isValidHTML = true;
		        } else {
		            return $buffer;
		        }
		    }

		    //implant hidden fields with token info into forms
	        $buffer = str_ireplace('</form>', self::get_csrf_input_tag() . '</form>', $buffer);

		    return $buffer;
		}

		/*
		 * Function: logCSRFattack
		 * Function to log CSRF Attack
		 *
		 * Parameters:
		 * void
		 *
		 * Retruns:
		 * void
		 *
		 * Throws:
		 * logFileWriteError - if unable to log an attack
		 */
		protected static function logCSRFattack()
		{
			//miniature version of the log
			$log = array();
			$log['timestamp'] = time();
			$log['HOST'] = $_SERVER['HTTP_HOST'];
			$log['REQUEST_URI'] = $_SERVER['REQUEST_URI'];
			$log['APACHE_HEADERS'] = apache_request_headers();
			$log['user_agent'] = $_SERVER['HTTP_USER_AGENT'];
			$log['query'] = $_POST;
			$log['csrfp_scope'] = self::$scope;

			$sessKey = self::sessionKey();
			if (!isset($_SESSION[$sessKey])) {
				$log['csrfp_token'] = "not set";
			} else {
				$log['csrfp_token'] = $_SESSION[$sessKey];
			}

			$log['session_time'] = $_SESSION['time'];

			//remove password from query
			if (isset($log['query']['password'])) {
				$log['query']['password'] = "l0Lz";
			}

			//convert log array to JSON format to be logged
			$log = json_encode($log) .PHP_EOL;

			if (isset($GLOBALS['CFG']['csrfp_logtype']) && $GLOBALS['CFG']['csrfp_logtype']=='error_log') {
				//log to error log
				error_log($log);
			} else {
				//use default local log

				//if file doesnot exist for, create it
				$logfilename = __DIR__ . '/' .self::$config['logDirectory']	."/csrferrors.log";
				if (file_exists($logfilename) && filesize($logfilename)>1000000) { //restart log if over 1MB
					$logFile = fopen($logfilename, "w+");
				} else {
					$logFile = fopen($logfilename, "a+");
				}

				//throw exception if above fopen fails
				if (!$logFile)
					throw new logFileWriteError("CSRFProtector: Unable to write to the log file");

				//append log to the file
				fwrite($logFile, $log);

				//close the file handler
				fclose($logFile);
			}
		}
	};
}
