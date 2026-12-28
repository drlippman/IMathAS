<?php

require_once __DIR__ . "/htmLawed.php";

class Sanitize
{
	/*
	private static $blacklistedFilenames = array(
		'/^\./',
		'/\.php\d?$/',
		'/\.phar$/',
		'/\.bat$/',
		'/\.com$/',
		'/\.exe$/',
		'/\.pl$/',
		'/\.ph\d$/',
		'/\.phtml?$/',
		'/\.sh$/',
		'/\.asp$/',
		'/\.p$/'
	);

	private static $localBlacklistedFilenames = array(
		'/\.htm$/',
		'/\.html\d?$/',
		'/\.js$/',
		'/\.xhtml$/',
		'/\.xml$/'
	);
	*/
	private static $whitelistedExtensions = [
		'.jpg', '.jpeg', '.png',  '.gif',  '.webp', '.heic', '.tiff', '.bmp', '.svg',
		'.doc', '.xls',  '.ppt',  '.docx', '.xlsx', '.pptx', '.rtf',  '.csv',  
		'.pdf', '.txt',  '.odt',  '.ods',  '.odp',  '.key',  '.md',   '.epub', '.tex',
		'.zip', '.rar',  '.7z',   '.gz',   
		'.mp4', '.mov',  '.mkv',  '.mp3',  '.m4a',  '.vtt',  '.srt',
		'.nb',  '.nbp',  '.mw',   '.mws',  '.m',    '.mat',  '.mlx',   '.omv',
		'.sas', '.sav',  '.r',    '.rda',  '.rds',  '.dta',  '.rdata', '.rmd', '.spv',
		'.sps', '.qmd',  '.mpx',  '.mpj',  '.mwx',  '.mtw',  '.jmp',   '.jrn', '.jrp', 
		'.dat',  '.json', '.jasp', '.cap', '.cmbl', '.gambl',
		'.imas', '.imscc', '.ggb',
		'.ipynb', '.pages', '.numbers'
	];

	private static $whitelistedNonlocalExtensions = [
		'.htm', '.html', '.js', '.xml', '.xhtml', '.py', '.java', '.css'
	];

	/**
	 * Sanitize a filename and check it against a blacklist. Request processing is halted
	 * if the filename exists in the blacklist.
	 *
	 * @param $uncleanFilename string The filename to sanitize and check.
	 * @return string A sanitized filename.
	 */
	public static function sanitizeFilenameAndCheckBlacklist($uncleanFilename)
	{
		if (!is_scalar($uncleanFilename)) {
			print("Invalid filename used! Halting.\n");
			exit;
		}
		$safeFilename = self::singleExtension(preg_replace('/[^\da-z\._\-]/i', '', (string)$uncleanFilename));

		if (self::isFilenameBlacklisted($safeFilename)) {
			print("Invalid filename used! Halting.\n");
			// Normally, an exception would be thrown here, but we don't have exception handling. Yet! :)
			exit;
		}

		return $safeFilename;
	}


	/**
	 * Sanitize a file path and and check  the filenameagainst a blacklist.
	 * Request processing is halted if the filename exists in the blacklist.
	 *
	 * @param $uncleanPath string The file path to sanitize and check.
	 *   example:  ufiles/1/filename.doc
	 * @param $keepInnerDots bool If true, don't collapse extra periods in the
	 *   filename to underscores. Only use when referencing an already-existing
	 *   file (legacy uploads may be named like a.b.pdf), never for naming new files.
	 * @return string A sanitized file path.
	 */
	public static function sanitizeFilePathAndCheckBlacklist($uncleanPath, $keepInnerDots = false)
	{
		if (!is_scalar($uncleanPath)) {
			print("Invalid filename used! Halting.\n");
			exit;
		}
		$saferFilePath = preg_replace('/[^\da-z\._\-\/]/i', '', (string)$uncleanPath);
		//prevent ../ paths
		$cnt = 1;
		while ($cnt>0) {  //repeat until there are no more
			$saferFilePath = str_replace('../','',$saferFilePath,$cnt);
		}

		if (!$keepInnerDots) {
			$saferFilePath = self::singleExtension($saferFilePath);
		}

		if (self::isFilenameBlacklisted(basename($saferFilePath)) || basename($saferFilePath)=='') {
			print("Invalid filename used! Halting.\n");
			// Normally, an exception would be thrown here, but we don't have exception handling. Yet! :)
			exit;
		}

		return $saferFilePath;
	}

	/**
	 * Check a filename to see if it's blacklisted.
	 *
	 * @param $filenameToCheck string The filename to check.
	 * @return bool False if not blacklisted, true if blacklisted.
	 */
	public static function isFilenameBlacklisted($filenameToCheck)
	{
		$filenameToCheck = strtolower($filenameToCheck);
		$pos = strrpos($filenameToCheck, '.');
		if ($pos === false) {
			$ext = ''; // no extension
		} else {
			$ext = strtolower(substr($filenameToCheck, $pos));
		}
		if (isset($GLOBALS['CFG']['GEN']['filewhitelist'])) {
			if (in_array($ext, $GLOBALS['CFG']['GEN']['filewhitelist'])) {
				return false;
			} 
			
		} else {
			if (in_array($ext, self::$whitelistedExtensions)) {
				return false;
			}
			if (!empty($GLOBALS['CFG']['GEN']['AWSforcoursefiles']) &&
				in_array($ext, self::$whitelistedNonlocalExtensions)
			) {
				return false;
			}
			/*
			// old blacklist method
			$filenameToCheck = strtolower($filenameToCheck);
			foreach (self::$blacklistedFilenames as $blacklistedFilename) {
				if (preg_match($blacklistedFilename, $filenameToCheck)) {
					return true;
				}
			}
			// not using S3 for coursefiles, check local blacklist
			// even though file might get uploaded to S3 if not coursefile
			// this is easier than trying to keep track of what kind of upload it is
			if (empty($GLOBALS['CFG']['GEN']['AWSforcoursefiles'])) {
				foreach (self::$localBlacklistedFilenames as $blacklistedFilename) {
					if (preg_match($blacklistedFilename, $filenameToCheck)) {
						return true;
					}
				}
			}

			return false;
			*/
		}
		return true;
	}

	/**
	 * Get whitelist extensions as string
	 */
	public static function getFileWhitelist() {
		$str = implode(', ', self::$whitelistedExtensions);
		if (!empty($GLOBALS['CFG']['GEN']['AWSforcoursefiles'])) {
			$str .= ', ' . implode(', ', self::$whitelistedNonlocalExtensions);
		}
		return $str;
	}

	/**
	 * Encode a string for display in a web browser. Use for page text and HTML attributes only!
	 *
	 * @see encodeStringForJavascript
	 * @see encodeStringForCSS
	 *
	 * @param $string string The string to encode.
	 * @param $doubleencode boolean whether or not to double-encode existing
	 *                              entities. Optional, default: false
	 * @return string the encoded string.
	 */
	public static function encodeStringForDisplay($string, $doubleencode = false)
	{
        if (!is_scalar($string)) { return '';}
        $string = (string) $string; //force to string type
		return htmlspecialchars($string, ENT_QUOTES | ENT_HTML401, ini_get("default_charset"), $doubleencode);
	}

	/**
	 * Encode a string for use in blocks of JavaScript, or in-line JavaScript.
	 *
	 * @see encodeStringForDisplay
	 * @see encodeStringForCSS
	 *
	 * @param $string string The string to encode.
	 * @return string the encoded string.
	 */
	public static function encodeStringForJavascript($string)
	{
		if (!is_scalar($string)) { return ''; }
		$string = (string) $string; //force to string type
		$string = json_encode($string, JSON_HEX_QUOT | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_TAG | JSON_INVALID_UTF8_IGNORE);
		return mb_substr($string, 1, -1);

		/*$safeString = '';

		$stringLength = strlen($string);
		for ($i = 0; $i < $stringLength; $i++) {
			$char = substr($string, $i, 1);
			$safeString .= preg_match("/[\da-z]/i", $char) ? $char : '\\x' . dechex(ord($char));
		}

		return $safeString;
		*/
	}

	/**
	 * Encode a string for use in blocks of CSS, or in-line CSS.
	 *
	 * @see encodeStringForDisplay
	 * @see encodeStringForJavascript
	 *
	 * @param $string string The string to encode.
	 * @return string the encoded string.
	 */
	public static function encodeStringForCSS($string)
	{
		if (!is_scalar($string)) { return ''; }
		$string = (string) $string;
		$safeString = '';

		$stringLength = strlen($string);
		for ($i = 0; $i < $stringLength; $i++) {
			$char = substr($string, $i, 1);
			$safeString .= preg_match("/[\da-z\;#]/i", $char) ? $char : '\\' . dechex(ord($char));
		}

		return $safeString;
	}

	/**
	 * Encode a string for use in a URL to be clicked on. Use for query parameters only!
	 *
	 * This method will not double-encode a string.
	 *
	 * @param $string string The string to encode.
	 * @return string The encoded string.
	 */
	public static function encodeUrlParam($string)
	{
		if (!is_scalar($string)) {
			return '';
		}
		$decoded = rawurldecode($string);
		return rawurlencode($decoded);
	}

	/**
	 * Encodes all characters except -_.~/ with %hex
	 * Equivalent to rawurlencode, except it doesn't encode /
	 *
	 * @param $string string The path to sanitize.
	 * @return string The sanitized string.
	 */
	public static function rawurlencodePath($string)
	{
		if (!is_scalar($string)) { return ''; }
		return implode("/", array_map("rawurlencode", explode("/", (string)$string)));
	}

	/**
	* Simple sanitization and escaping of a URL for inclusion in an href
	* Not as in-depth as the url method, but sufficient
	* to ensure basic encoding of quotes and such has been done
	* and basic allowed characters have been checked
	*
	* @param $url the url to sanitize
	* @return string the sanitized url, for inclusion in an href
	*/
	public static function encodeUrlForHref($url)
	{
		if (!is_scalar($url)) { return ''; }
		$url = filter_var((string)$url, FILTER_SANITIZE_URL);
		return htmlspecialchars($url, ENT_QUOTES | ENT_HTML401, ini_get("default_charset"), false);
	}

	/**
	 * An alias for Sanitize::url().
	 * TODO: Remove this after merges between all repos are complete and all references to fullUrl() are removed.
	 *
	 * @param  string $url The full URL string.
	 * @return string A sanitized URL.
	 * @see url
	 */
	public static function fullUrl($url) {
		return self::url($url);
	}

	/**
	 * Sanitize a URL string. At minimum, this must contain a path.
	 * Optional URL components: protocol (http/https), hostname authentication, port, query parameters, fragments.
	 *
	 * Only http, https, and relative URLs are allowed; any other protocol returns ''.
	 *
	 * Warning: This method is NOT secure if any part of the URL was generated with data obtained from user input!
	 *
	 * For a more secure result, use generateQueryStringFromMap() with a combination of one of the following:
	 *   - $GLOBALS['basesiteurl']
	 *   - $imasroot
	 *
	 * This method may be used as a last resort, for example, if you have a fully formed URL instead of its parts.
	 *
	 * @param  string $url The full URL string.
	 * @return string A sanitized URL.
	 * @see generateQueryStringFromMap
	 */
	public static function url($url)
	{
		if (!is_scalar($url)) { return ''; }
		// Sanitize url parts
		$parsed_url = parse_url(trim((string)$url));
		$scheme = $parsed_url['scheme'] ?? '';
		if ($scheme !== '' && !in_array(strtolower($scheme), ['http', 'https'], true)) {
			return '';
		}
		$user = isset($parsed_url['user']) ? rawurlencode(rawurldecode($parsed_url['user'])) : '';
		$pass = isset($parsed_url['pass']) ? rawurlencode(rawurldecode($parsed_url['pass'])) : '';
		$host = isset($parsed_url['host'])
			? preg_replace('/[^\da-z\.-]/i', '', $parsed_url['host']) : '';
		$port = isset($parsed_url['port']) ? preg_replace('/[^\d]/', '', $parsed_url['port']) : '';
		$fragment = isset($parsed_url['fragment']) ? rawurlencode(rawurldecode($parsed_url['fragment'])) : '';
        $fragment = str_replace('%3D', '=', $fragment);

        // Sanitize the path
        if (isset($parsed_url['path'])) {
            $path = rawurlencode(rawurldecode($parsed_url['path']));
            $path = preg_replace("/%2F/", "/", $path);
        } else {
            $path = '';
        }

		// Sanitize query string
		$query_map = array();
		if (isset($parsed_url['query'])) {
			parse_str($parsed_url['query'], $query_map);
			$encoded_query = http_build_query($query_map);
		} else {
			$encoded_query = '';
		}

		// Sanitize optional url parts
		$auth = "";
		if ('' != $user || '' != $pass) {
			$auth = sprintf("%s:%s@", $user, $pass);
		}

		$port = '' != $port ? ':' . $port : '';
		$fragment = '' != $fragment ? '#' . $fragment : '';
		$encoded_query = '' != $encoded_query ? '?' . $encoded_query : '';

		// Put it all together.
		$safeUrl = null;
		if ('' != $scheme) {
			// A fully formed URL.
			$safeUrl = sprintf("%s://%s%s%s%s%s%s", $scheme, $auth, $host, $port, $path, $encoded_query, $fragment);
		} elseif ('' != $host) {
			// URL beginning with host:port.
			$safeUrl = sprintf("//%s%s%s%s%s", $host, $port, $path, $encoded_query, $fragment);
		} else {
			// URL beginning with path.
			$safeUrl = sprintf("%s%s%s", $path, $encoded_query, $fragment);
		}

		return $safeUrl;
	}

	/**
	 * Generate a safe query string from a map of query arguments.
	 * It is not necessary to "pre-sanitize" data passed to this method. It will all be URL-encoded.
	 *
	 * Example input: array( 'name' => 'MyName', 'cid' => 994 );
	 *
	 * Note: Usage of this method is strongly preferred over fullQueryString().
	 *
	 * @param $args array The entire query map.
	 * @return string The encoded query string.
	 */
	public static function generateQueryStringFromMap($args)
	{
		return http_build_query($args);
	}

	/**
	 * Convert an array of key=>value pairs into a space-separated string of
	 * attributes that can be added to an HTML element
	 * @param  array $args  key=>value pairs
	 * @return string  of space separated key="value"
	 */
	public static function generateAttributeString($args) {
		$out = '';
		foreach ($args as $k=>$v) {
            if (is_array($v)) { continue; } // skip bad values
			$out .= preg_replace('/[^\w\-_]/','', $k) .
							'="' .
							htmlspecialchars($v, ENT_QUOTES | ENT_HTML401, ini_get("default_charset"), false) .
							'" ';
		}
		return $out;
	}

	/**
	 * Sanitize a complete URL query string. (Everything after and without the '?' character in a URL)
	 *
	 * Example input: "name=MyName&cid=994&color=blue"
	 *
	 * Warning: This method is NOT secure if the query string was generated with data obtained from user input!
	 * Example of insecure input: "name=${POST['name']}&color=${POST['color']}".
	 *
	 * @param $string string The entire query string.
	 * @return string The encoded query string.
	 * @see generateQueryStringFromMap
	 */
	public static function fullQueryString($string)
	{
		if (!is_scalar($string)) { return ''; }
		$query_map = array();
		parse_str((string)$string, $query_map);
		$encoded_query = http_build_query($query_map);

		return $encoded_query;
	}

	/**
	 * Remove HTML tags from a string.
	 *
	 * @param $string string The string to remove HTML tags from.
	 * @return string The string with HTML tags removed.
	 */
	public static function stripHtmlTags($string)
	{
		if (!is_scalar($string)) { return ''; }
		//changed to strip_tags since FILTER_SANITIZE_STRING removes
		//anything following a < symbol, which is overkill

		//return filter_var($string, FILTER_SANITIZE_STRING);
		return strip_tags((string)$string);
    }

	public static function stripLinks($string) {
		if (!is_scalar($string)) { return ''; }
		return preg_replace('/<\/?a\b[^>]*>/i', '', $string);
	}
    
    /**
     * Remove blank lines the text editor may have inserted
     */
    public static function stripBlankLines($string) 
    {
		if (!is_scalar($string)) { return ''; }
        return preg_replace('/<p[^>]*>(&nbsp;|\s)*<\/p>\s*/','', (string)$string);
    }

	/**
	 * Sanitize data so it only contains an integer value.
	 *
	 * @param $data mixed A variable containing a number.
	 * @return int A sanitized variable containing only an integer.
	 */
	public static function onlyInt($data)
	{
		return (int) filter_var($data, FILTER_SANITIZE_NUMBER_INT);
	}

	/**
	 * Sanitize data so it only contains an integer value or a fixed
	 * set of other strings
	 *
	 * @param $data mixed A variable containing a number.
	 * @param $fixed array An array of allow string values for $data
	 * @return int|string A sanitized variable containing only an integer
	 *                    or allowed string
	 */
	public static function onlyIntOrFixed($data,$fixed=[])
	{
		if (is_string($data) && in_array($data, $fixed)) {
			return $data;
		}
		return (int) filter_var($data, FILTER_SANITIZE_NUMBER_INT);
	}

	/**
	 * Sanitize data so it only contains a float value.
	 *
	 * @param $data mixed A variable containing a number.
	 * @return float A sanitized variable containing only a float.
	 */
	public static function onlyFloat($data)
	{
		return (float) filter_var($data, FILTER_SANITIZE_NUMBER_FLOAT, FILTER_FLAG_ALLOW_FRACTION);
	}

	/**
	 * Sanitize a width or height, like for an iframe's attributes: a whole
	 * number, with % if it has one. A px unit is dropped, as are spaces
	 * (including &nbsp;) around it.
	 *
	 * @param $data mixed A variable containing a size, like 600, 100% or 300px.
	 * @return string|false The sanitized size, or false if it isn't one.
	 */
	public static function sizeStyle($data)
	{
		$data = trim(str_replace(array('&nbsp;', "\xC2\xA0"), '', (string) $data));
		if (preg_match('/^(\d{1,5})(%|px)?$/i', $data, $m)) {
			return $m[1] . ((isset($m[2]) && $m[2] === '%') ? '%' : '');
		}
		return false;
	}

	/**
	 * Ensure data is a scalar string (guards against array/null inputs).
	 *
	 * @param $data mixed A variable expected to be a string.
	 * @param $default string Value to return if $data is not scalar.
	 * @return string
	 */
	public static function onlyString($data, $default = '')
	{
		return is_scalar($data) ? (string) $data : $default;
	}

	/**
	 * Sanitize data so it only contains simple characters: a-zA-Z0-9_-
	 *
	 * @param $data mixed A variable containing a string.
	 * @return string A sanitized variable containing simple characters.
	 */
	public static function simpleString($data)
	{
		if (!is_scalar($data)) { return ''; }
		return preg_replace('/[^\w\-]/','',(string)$data);
	}

	/**
	 * Sanitize data so it only contains ASCII 32-127.
	 * Also strips HTML tags and encodes quotes
	 *
	 * @param $data mixed A variable containing a string.
	 * @return string A sanitized variable containing ASCII 32-127.
	 */
	public static function simpleASCII($data)
	{
		if (!is_scalar($data)) { return ''; }
        //return filter_var($data, FILTER_SANITIZE_STRING, FILTER_FLAG_STRIP_LOW | FILTER_FLAG_STRIP_HIGH);
        // FILTER_SANITIZE_STRING is deprecated.
        return htmlspecialchars(preg_replace('/[^\x20-\x7E]/','',strip_tags((string)$data)));
	}
	/**
	 * Sanitize a domain name without a port.
	 *
	 * @see Sanitize::domainNameWithPort()
	 *
	 * @param $domainName string The domain name.
	 * @return string The sanitized domain name.
	 */
	public static function domainNameWithoutPort($domainName)
	{
		if (!is_scalar($domainName)) { return ''; }
		return preg_replace('/[^\da-z\.-]/i', '', (string)$domainName);
	}

	/**
	 * Sanitize a domain name with a port.
	 *
	 * The allowed format is: "domainOrHostname:portNumber"
	 *
	 * @see Sanitize::domainNameWithoutPort()
	 *
	 * @param $domainName string The domain name and port.
	 * @return string The sanitized domain name and port.
	 */
	public static function domainNameWithPort($domainName)
	{
		if (!is_scalar($domainName)) { return null; }
		// Remove non-acceptable characters.
		$cleanDomainName = preg_replace('/[^\da-z\.:-]/i', '', (string)$domainName);

		// Only allow one colon or domain strings without a port.
		$matches = null;
		preg_match('/([\da-z\.-]+:\d+|[\da-z\.-]+)/i', $cleanDomainName, $matches);

		if (null == $matches || 2 != count($matches)) {
			error_log(sprintf("%s: A valid domain string could not be found in \"%s\"",
				__METHOD__, $domainName));
			// Normally, an exception would be thrown here, but we don't have exception handling. Yet! :)
			return null;
		}

		return $matches[1];
	}

	/**
	 * Sanitize an email address.
	 *
	 * @param $address string An email address.
	 * @return string The sanitized email address.
	 */
	public static function emailAddress($address)
	{
		if (!is_scalar($address)) { return ''; }
		return filter_var((string)$address, FILTER_SANITIZE_EMAIL);
	}

	/**
	 * Sanitize an email address, including one with display name.
	 *
	 * @param $address string An email address.
	 * @return string The sanitized email address, or empty string if invalid
	 */
	public static function fullEmailAddress($address)
	{
		if (!is_scalar($address)) { return ''; }
		$address = (string)$address;
		if (preg_match('/^\s*(.*?)\s+<(.*?)>\s*$/', $address, $match)) {
			if (!filter_var($match[2], FILTER_VALIDATE_EMAIL)) {
				return '';
			}
			$displayname = str_replace(array('\\','"'),'',trim($match[1]));
			//$displayname = filter_var($displayname, FILTER_SANITIZE_STRING, FILTER_FLAG_STRIP_LOW | FILTER_FLAG_STRIP_HIGH | FILTER_FLAG_NO_ENCODE_QUOTES);
            $displayname = self::simpleASCII($displayname);
			$email = filter_var($match[2], FILTER_SANITIZE_EMAIL);
			return '"'.$displayname.'" <'.$email.'>';
		} else if (!filter_var($address, FILTER_VALIDATE_EMAIL)) {
			return '';
		} else {
			return filter_var($address, FILTER_SANITIZE_EMAIL);
		}
	}

	/**
	 * Sanitize a course ID. Valid values are either an integer
	 *
	 * @param $courseId mixed A course ID, which may contain an integer or "admin".
	 * @return mixed A sanitized course ID or "admin". An empty string if neither are found.
	 */
	public static function courseId($courseId)
	{
		if (!is_scalar($courseId)) {
			return 0;
		}
		if ("admin" == strtolower(trim($courseId))) {
			return "admin";
		} else {
			return self::onlyInt($courseId);
		}
	}

	/**
	 * Generate a string containing SQL query placeholders based on the number of
	 * elements in an array.
	 *
	 * Example return string: "?, ?, ?, ?, ?" (note the lack of outer parenthesis)
	 *
	 * @see generateQueryPlaceholdersGrouped
	 *
	 * @param $array array The array to count for the number of placeholders to generate.
	 * @return string A string containing question marks, to be used in SQL queries.
	 */
	public static function generateQueryPlaceholders($array)
	{
		$query_placeholders = str_repeat('?, ', count($array) - 1) . '?';

		return $query_placeholders;
	}

	/**
	 * Generate a string containing grouped SQL query placeholders based on the number of
	 * elements in an array.
	 *
	 * For null elements, pass in a literal null value. (not a "NULL" string)
	 *
	 * Example return string: "(?, ?, ?), (?, ?, ?), (?, ?, ?)" (note the lack of outer parenthesis)
	 *
	 * @see generateQueryPlaceholders
	 *
	 * @param $array array The array to count for the number of placeholders to generate.
	 *                     This should be a single dimension array.
	 * @param $groupSize integer The size of each group of query placeholders.
	 * @return string A string containing question marks, to be used in SQL queries.
	 *                  Null is returned if the array size is not divisible by $groupSize.
	 */
	public static function generateQueryPlaceholdersGrouped($array, $groupSize)
	{
		if (0 != count($array) % $groupSize) {
			error_log(sprintf(": Array length (%d) is not divisible by group size (%d).",
				__METHOD__, count($array), $groupSize));
			// Normally, an exception would be thrown here, but we don't have exception handling. Yet! :)
			return null;
		}

		$placeholders = "";

		for ($i = 0; $i < count($array); $i += $groupSize) {
			$placeholders .= "(" . str_repeat('?, ', $groupSize - 1) . "?)";
			// Insert a comma between groups.
			if ($i < count($array) - $groupSize) {
				$placeholders .= ", ";
			}
		}

		return $placeholders;
	}

	/**
	 * Sanitize OUTGOING content containing HTML. Use this when you want valid HTML to be passed
	 * through, with evil HTML removed. This will also encode dangerous characters.
	 *
	 * Note: This method currently uses htmLawed.
	 *
	 * @param $unsafeContent string The content to sanitize.
	 * @return string The sanitized content.
	 */
	public static function outgoingHtml($unsafeContent) {
		if (!is_scalar($unsafeContent)) { return ''; }
		// pre-signed private file URLs -> URLs signed for the current viewer
		return signfileurls(myhtmLawed((string)$unsafeContent));
	}

	/**
	 * Sanitize OUTGOING question writer HTML, for a question shown on the page
	 * without its scripts. Like outgoingHtml, but keeps ids, so the question's
	 * CSS can use them, unless they look like ids the system generates (see
	 * imas_question_id_allowed).
	 *
	 * @param $unsafeContent string The content to sanitize.
	 * @param $hadInvalidMarkup bool|null Optional output flag; when passed,
	 *   also checks with keep_bad=6 and sets this to true if stray text inside
	 *   invalid containers (like <ul> or <table>) would have been stripped.
	 * @return string The sanitized content.
	 */
	public static function outgoingQuestionHtml($unsafeContent, &$hadInvalidMarkup = null) {
		$out = myhtmLawed($unsafeContent, imas_question_htmlawed_config(2));
		if (func_num_args() > 1) {
			$hadInvalidMarkup = ($out !== '' && $out !== myhtmLawed($out, imas_question_htmlawed_config(6)));
		}
		return signfileurls($out);
	}


	/**
	 * Sanitize INCOMING content containing HTML. Use this when you want valid HTML to be passed
	 * through, with evil HTML removed. This will also encode dangerous characters.
	 *
	 * Note: This method currently uses htmLawed.
	 *
	 * @param $unsafeContent string The content to sanitize.
	 * @param $stricter boolean Strip some attributes from the HTML that might interfere with things,
	 *   remove object/applet and embed src, and replace iframes with a link to their src unless
	 *   their src is on an allowed host ($CFG['GEN']['stricterIframeHosts'])
	 * @param $trim int Trim if over this many characters (0 for no trim)
	 * @return string The sanitized content.
	 */
	public static function incomingHtml($unsafeContent, $stricter = false, $trim = 0) {
		if (!is_scalar($unsafeContent)) { return ''; }
		$unsafeContent = (string)$unsafeContent;
		$NC = 1;
		if ($stricter) {
			$NC = [
				'deny_attribute' => 'on*,data*,aria*,tabindex,id',
				'elements' => '*-script-form-style-link-meta-object-applet',
				'hook_tag' => 'imas_htmlawed_tag_hook_strict'
			];
		}
		$str = myhtmLawed($unsafeContent, $NC);
		if ($trim > 0 && strlen($str) > $trim) {
			$str = substr($str,0,$trim) . ' (remainder truncated due to length)';
            $str = myhtmLawed($str, $NC); // do again to close any truncated tags
		}
		return $str;
	}

	/**
	 * Generate a random string for the query string
	 *
	 * @return string The sanitized content.
	 */
	public static function randomQueryStringParam() {
		return uniqid();
	}

	/**
	 * A function for exporting text within a .imas
	 * export file. Since this format is intended to
	 * be a raw copy of the database data, this
	 * function does nothing.
	 *
	 * @return string The "sanitized" content.
	 */
	public static function forRawExport($str) {
		return $str;
    }
    
    public static function trimEmptyPara($str) {
        if (!is_scalar($str)) { return ''; }
        return preg_replace('/(<p>(&nbsp;)?<\/p>\s*)+$/','', (string)$str);
    }

    public static function gzexpand($data) {
        if (mb_strpos($data , "\x1f" . "\x8b" . "\x08") === 0) {
            return gzdecode($data);
        } else {
            return gzuncompress($data);
        }
    }

    /**
     * Replace "smart quotes" and related "smart" characters with their
     * "normal" equivalents.
     *
     * @param string $text
     * @return string The provided text with "smart" characters removed.
     */
    public static function replaceSmartQuotes(string $text): string
    {
        return str_replace(
            [
                "\xe2\x80\x98", "\xe2\x80\x99", "\xe2\x80\x9c", "\xe2\x80\x9d",
                "\xe2\x80\x93", "\xe2\x80\x94", "\xe2\x80\xa6"
            ],
            [
                "'", "'", '"', '"',
                '-', '--', '...'
            ],
            $text
        );
    }

	/**
	 * adjusts file extensions to a single one.  So file.ext.ex2 would come file_ext.ex2
	 */
	private static function singleExtension(string $filename): string
	{
		// Get the last extension
		$lastDotPos = strrpos($filename, '.');
		
		if ($lastDotPos === false) {
			// No extension found, just replace all dots
			return str_replace('.', '_', $filename);
		}
		
		// Split into name and extension
		$name = substr($filename, 0, $lastDotPos);
		$extension = substr($filename, $lastDotPos); // includes the dot
		
		// Replace all dots in the name part with underscores
		$safeName = str_replace('.', '_', $name);
		
		// Combine back together
		return $safeName . $extension;
	}
}

/**
/**
 * Open a minimal but complete HTML page, for quick error messages.
 * Close with echoSimplePageEnd().
 * @param string|null $title  page title; defaults to the site name
 */
function echoSimplePageStart(?string $title = null): void {
	global $installname, $CFG;
	if ($title === null) {
		$title = $installname ?? 'IMathAS';
	}
	echo '<!DOCTYPE html>';
	if (isset($CFG['locale'])) {
		echo '<html lang="'.$CFG['locale'].'">';
	} else {
		echo '<html lang="en">';
	}
	echo '<head><meta charset="utf-8">';
	echo '<title>' . Sanitize::encodeStringForDisplay($title) . '</title>';
	echo '</head><body>';
}

function echoSimplePageEnd(): void {
	echo "</body></html>\n";
}

/**
 * Output a complete minimal page in one call.
 * $html is trusted markup (callers must encode any user-supplied content).
 */
function echoSimplePage(string $html, ?string $title = null): void {
	echoSimplePageStart($title);
	echo $html;
	echoSimplePageEnd();
}
