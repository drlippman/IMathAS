<?php
require_once __DIR__.'/OAuth.php';
require_once __DIR__.'/updateptsposs.php';
require_once __DIR__.'/../lti/LTI_Grade_Update.php';

/**
 * Add a grade update to the LTI queue. This only can send updates, not deletes.
 * @param string  $sourcedid a :|: separated string that contains the lti_sourcedid
 *                           as supplied by the LMS, the return URL, the key, and keytype
 * @param string  $key       a unique key for the user/item.
 *                           Assessments use "assessmentid-userid", so other
 *                           types should use something different. Max 32 char.
 * @param float   $grade     The grade to send, either between 0 and 1, or value out of ptsposs
 * @param int     $ptsposs   Points possible
 * @param boolean $sendnow   true to send in the next update, false (default)
 *                           to send after the $CFG-set queuedelay.
 * @param boolean $isstu     whether it was a student initiated grade change
 * @param ?int    $addtime   The time the submission should indicate it was made
 */
function addToLTIQueue($sourcedid, $key, $grade, $ptsposs = 1, $sendnow = false, $isstu = true, $addtime = null) {
	global $DBH, $CFG;

	$LTIdelay = 60 * (isset($CFG['LTI']['queuedelay']) ? $CFG['LTI']['queuedelay'] : 5);

	$query = 'INSERT INTO imas_ltiqueue (hash, sourcedid, grade, ptsposs, failures, sendon, isstu, addedon) ';
	$query .= 'VALUES (:hash, :sourcedid, :grade, :ptsposs, 0, :sendon, :isstu, :addedon) ON DUPLICATE KEY UPDATE ';
	$query .= 'grade=VALUES(grade),ptsposs=VALUES(ptsposs),sendon=VALUES(sendon),sourcedid=VALUES(sourcedid),failures=0,isstu=GREATEST(isstu,VALUES(isstu)),addedon=VALUES(addedon) ';

	$stm = $DBH->prepare($query);
	return $stm->execute(array(
		':hash' => $key,
		':sourcedid' => $sourcedid,
		':grade' => $grade,
		':ptsposs' => $ptsposs,
		':sendon' => (time() + ($sendnow ? 0 : $LTIdelay)),
		':isstu' => $isstu ? 1 : 0,
		':addedon' => $addtime ?? time()
	));
}

$aidtotalpossible = array();
// use this if we don't know the total possible
function calcandupdateLTIgrade($sourcedid, $aid, $uid, $scores, $sendnow = false, $aidposs = -1, $isstu = true, $addtime = null) {
	global $DBH, $aidtotalpossible;
	if ($aidposs == -1) {
		if (isset($aidtotalpossible[$aid])) {
			$aidposs = $aidtotalpossible[$aid];
		} else {
			$stm = $DBH->prepare("SELECT ptsposs,itemorder,defpoints FROM imas_assessments WHERE id=:id");
			$stm->execute(array(':id' => $aid));
			$line = $stm->fetch(PDO::FETCH_ASSOC);
			if ($line === false) {
				return false;
			}
			if ($line['ptsposs'] == -1) {
				$line['ptsposs'] = updatePointsPossible($aid, $line['itemorder'], $line['defpoints']);
			}
			$aidposs = $line['ptsposs'];
			$aidtotalpossible[$aid] = $aidposs;
		}
	}
	$allans = false;
	if (is_array($scores)) {
		// old assesses
		$total = 0;
		$allans = true;
		foreach ($scores as $sc) {
			if ($allans && strpos($sc, '-1') !== false) {
				$allans = false;
			}
			$pts = getpts($sc);
			if ($pts > 0) {
				$total += $pts;
			}
		}
	} else {
		// new assesses
		$total = $scores;
	}

	$grade = max(0, $total);
	return updateLTIgrade('update', $sourcedid, $aid, $uid, $grade, $aidposs, $allans || $sendnow, $isstu, $addtime);
}

// use this if we know the grade, or want to delete
function updateLTIgrade($action, $sourcedid, $aid, $uid, $grade = 0, $aidposs = 1, $sendnow = false, $isstu = true, $addtime = null) {
	global $CFG;

	if (empty($uid) || empty($sourcedid) || is_array($sourcedid)) {
		return false;
	}
	if (isset($CFG['LTI']['logupdate']) && $action == 'update') {
		$logfilename = __DIR__ . '/../admin/import/ltiupdate.log';
		$cleanSourcedid = str_replace(array("\r", "\n"), ' ', $sourcedid);
		$logLine = date("j-m-y,H:i:s", time()) . ",$aid,$uid,$grade,$aidposs,$cleanSourcedid\n";
		$flags = (file_exists($logfilename) && filesize($logfilename) > 100000) ? LOCK_EX : (FILE_APPEND | LOCK_EX);
		@file_put_contents($logfilename, $logLine, $flags);
	}
	// if we're using the LTI message queue, and it's an update, queue it
	if (!empty($CFG['LTI']['usequeue']) && $action == 'update') {
		return addToLTIQueue($sourcedid, $aid.'-'.$uid, $grade, $aidposs, $sendnow, $isstu, $addtime);
	}

	if (substr($sourcedid, 0, 6) == 'LTI1.3') {
		// is an LTI 1.3 grade item
		$ltiparts = explode(':|:', $sourcedid);
		if (count($ltiparts) < 4 || !is_numeric($ltiparts[3])) {
			return false;
		}
		static $updater = null;
		static $updaterDbh = null;
		if ($updater === null || $updaterDbh !== $GLOBALS['DBH']) {
			$updaterDbh = $GLOBALS['DBH'];
			$updater = new LTI_Grade_Update($updaterDbh);
		}
		$token = $updater->get_access_token(intval($ltiparts[3]));
		if ($token === false) {
			return false;
		}
		return $updater->send_update(
			$token,
			$ltiparts[2], // lineitemurl
			$action == 'delete' ? 0 : $grade, // score
			$aidposs, // possible
			$ltiparts[1], // ltiuserid
			$aid.'-'.$uid, // local aid-userid
			$action == 'delete' ? 'Initialized' : 'Submitted', // activityProgress
			$action == 'delete' ? 'NotReady' : 'FullyGraded', // gradingProgress
			$isstu,
			$addtime
		);
	} else {
		$grade = ($aidposs > 0) ? ($grade / $aidposs) : 0;
		return updateLTI1p1grade($action, $sourcedid, $aid, $uid, $grade, $sendnow, false, $isstu ? $addtime : null);
	}
}

/**
 * Look up the LTI 1.1 OAuth consumer secret for a key and keytype.
 * @param string $ltikey
 * @param string $keytype         'c' for course-level keys, otherwise user/global key
 * @param bool   $useSessionCache whether to read/write the PHP session cache
 * @return string secret, or '' if not found
 */
function getLTI1p1Secret($ltikey, $keytype, $useSessionCache = true) {
	global $DBH;
	static $cache = array();

	$cacheKey = $keytype . ':' . $ltikey;
	if (array_key_exists($cacheKey, $cache)) {
		return $cache[$cacheKey];
	}

	$sessionActive = ($useSessionCache && session_status() === PHP_SESSION_ACTIVE);
	$sessionKey = 'lti_secret_' . $cacheKey;
	if ($sessionActive && isset($_SESSION[$sessionKey])) {
		$cache[$cacheKey] = $_SESSION[$sessionKey];
		return $cache[$cacheKey];
	}

	$secret = '';
	if ($keytype == 'c') {
		// Use launched key rather than current course in case someone uses
		// material from multiple IMathAS courses in one LMS course.
		$keyparts = explode('_', $ltikey);
		$courseid = intval($keyparts[1] ?? 0);
		if ($courseid > 0) {
			$stm = $DBH->prepare("SELECT ltisecret FROM imas_courses WHERE id=:id");
			$stm->execute(array(':id' => $courseid));
			$row = $stm->fetchColumn(0);
			if ($row !== false) {
				$secret = $row;
			}
		}
	} else {
		$stm = $DBH->prepare("SELECT password FROM imas_users WHERE SID=:SID AND (rights=11 OR rights=76 OR rights=77)");
		$stm->execute(array(':SID' => $ltikey));
		$row = $stm->fetchColumn(0);
		if ($row !== false) {
			$secret = $row;
		}
	}

	$cache[$cacheKey] = $secret;
	if ($sessionActive && $secret !== '') {
		$_SESSION[$sessionKey] = $secret;
	}
	return $secret;
}

// for 1.1, grade is a number 0-1
// if $checkResponse is true, waits for the LMS response and returns array(ok, response text)
// $addtime: unix time of submission to report, or null to omit
function updateLTI1p1grade($action, $sourcedid, $aid, $uid, $grade = 0, $sendnow = false, $checkResponse = false, $addtime = null) {
	$parts = explode(':|:', $sourcedid);
	if (count($parts) < 4) {
		return false;
	}
	list($lti_sourcedid, $ltiurl, $ltikey, $keytype) = $parts;

	if (strlen($lti_sourcedid) <= 1 || strlen($ltiurl) <= 1 || strlen($ltikey) <= 1) {
		return false;
	}

	$secret = getLTI1p1Secret($ltikey, $keytype);
	if ($secret === '') {
		return false;
	}

	if ($action == 'update') {
		return sendLTIOutcome('update', $ltikey, $secret, $ltiurl, $lti_sourcedid, $grade, $checkResponse, $addtime, $aid.'-'.$uid);
	} else if ($action == 'delete') {
		return sendLTIOutcome('delete', $ltikey, $secret, $ltiurl, $lti_sourcedid, 0, $checkResponse);
	}
	return false;
}

if (!function_exists("getpts")) {
	function getpts($sc) {
		if (strpos($sc, '~') === false) {
			if ($sc > 0) {
				return $sc;
			} else {
				return 0;
			}
		} else {
			$sc = explode('~', $sc);
			$tot = 0;
			foreach ($sc as $s) {
				if ($s > 0) {
					$tot += $s;
				}
			}
			return round($tot, 1);
		}
	}
}

function normalizeGrade($grade) {
	$grade = min(max(0.0, (float)$grade), 1.0);
	return number_format($grade, 8, '.', '');
}

// Builds optional LTI 1.1 XML fragments: submission time and submission review URL
// $addtime: unix time of submission, or null to omit
// $hash: aid-uid string for the submission review URL, or null to omit
function getLTI1p1OutcomeExtras($addtime, $hash) {
	$submission = '';
	$resultdata = '';
	if (!empty($addtime)) {
		$submission = '<submissionDetails><submittedAt>'
			. date('Y-m-d\TH:i:s.000P', intval($addtime))
			. '</submittedAt></submissionDetails>';
	}
	/* TODO: Add submission review endpoint for LTI 1.1
	if (!empty($hash) && !empty($GLOBALS['basesiteurl'])) {
		$reviewurl = $GLOBALS['basesiteurl'] . 'TODO?submissionreview=' . $hash;
		$resultdata = '<resultData><ltiLaunchUrl>'
			. htmlspecialchars($reviewurl, ENT_XML1 | ENT_QUOTES, 'UTF-8')
			. '</ltiLaunchUrl></resultData>';
	}
	*/
	return array($submission, $resultdata);
}

/**
 * Build the LTI 1.1 POX XML request body for update, read, or delete.
 * @return string|false XML body, or false for an unknown action
 */
function buildLTI1p1POXBody($action, $sourcedid, $grade = 0, $addtime = null, $hash = null) {
	$operations = array(
		'update' => 'replaceResultRequest',
		'read' => 'readResultRequest',
		'delete' => 'deleteResultRequest',
	);
	if (!isset($operations[$action])) {
		return false;
	}

	$operation = $operations[$action];
	$escapedSourcedId = htmlspecialchars((string)$sourcedid, ENT_XML1 | ENT_QUOTES, 'UTF-8');
	$messageId = str_replace('.', '', uniqid('', true));

	$submission = '';
	$resultXml = '';
	if ($action === 'update') {
		$normGrade = normalizeGrade($grade);
		list($submission, $resultdata) = getLTI1p1OutcomeExtras($addtime, $hash);
		if ($submission !== '') {
			$submission = "\n      " . $submission;
		}
		$resultdataXml = ($resultdata !== '') ? "\n          " . $resultdata : '';
		$resultXml = "\n" . <<<XML
        <result>
          <resultScore>
            <language>en-us</language>
            <textString>{$normGrade}</textString>
          </resultScore>{$resultdataXml}
        </result>
XML;
	}

	return <<<XML
<?xml version="1.0" encoding="UTF-8"?>
<imsx_POXEnvelopeRequest xmlns="http://www.imsglobal.org/services/ltiv1p1/xsd/imsoms_v1p0">
  <imsx_POXHeader>
    <imsx_POXRequestHeaderInfo>
      <imsx_version>V1.0</imsx_version>
      <imsx_messageIdentifier>{$messageId}</imsx_messageIdentifier>
    </imsx_POXRequestHeaderInfo>
  </imsx_POXHeader>
  <imsx_POXBody>
    <{$operation}>{$submission}
      <resultRecord>
        <sourcedGUID>
          <sourcedId>{$escapedSourcedId}</sourcedId>
        </sourcedGUID>{$resultXml}
      </resultRecord>
    </{$operation}>
  </imsx_POXBody>
</imsx_POXEnvelopeRequest>
XML;
}

/**
 * Prepare a signed LTI 1.1 outcomes POST request (body and HTTP headers).
 * @return array|false array('body' => string, 'header' => string[]), or false on invalid action
 */
function prepLTIOutcomePost($action, $key, $secret, $url, $sourcedid, $grade = 0, $addtime = null, $hash = null) {
	$postBody = buildLTI1p1POXBody($action, $sourcedid, $grade, $addtime, $hash);
	if ($postBody === false) {
		return false;
	}

	$bodyHash = base64_encode(sha1($postBody, true));
	$parms = array('oauth_body_hash' => $bodyHash);

	$token = '';
	$hmacMethod = new OAuthSignatureMethod_HMAC_SHA1();
	$consumer = new OAuthConsumer($key, $secret, null, 11);

	$accReq = OAuthRequest::from_consumer_and_token($consumer, $token, 'POST', $url, $parms);
	$accReq->sign_request($hmacMethod, $consumer, $token);

	$header = array(
		$accReq->to_header(),
		'Content-Type: application/xml'
	);

	return array('body' => $postBody, 'header' => $header);
}

/**
 * Send a signed LTI 1.1 POX XML POST request via cURL with SSRF protections.
 * @param string $url
 * @param string $body
 * @param array  $headers
 * @param bool   $checkResponse if true, returns array($ok, $responseBodyOrError)
 * @return array|string|false
 */
function sendLTI1p1Post($url, $body, $headers, $checkResponse = false) {
	if (!lti_is_safe_url($url)) {
		return $checkResponse ? array(false, 'Invalid outcome URL') : false;
	}
	if (!function_exists('curl_init')) {
		return $checkResponse ? array(false, 'cURL extension is not available') : false;
	}

	$ch = curl_init();
	curl_setopt($ch, CURLOPT_URL, $url);
	curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
	curl_setopt($ch, CURLOPT_HEADER, true);
	curl_setopt($ch, CURLOPT_FOLLOWLOCATION, false);
	curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 10);
	curl_setopt($ch, CURLOPT_TIMEOUT, 15);
	curl_setopt($ch, CURLOPT_POST, true);
	curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
	curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
	curl_setopt($ch, CURLOPT_USERAGENT, Sanitize::simpleASCII($GLOBALS['installname'] ?? 'IMathAS'));
	$allowedProtos = (($_SERVER['HTTP_HOST'] ?? '') === 'localhost') ? (CURLPROTO_HTTPS | CURLPROTO_HTTP) : CURLPROTO_HTTPS;
	if (defined('CURLOPT_PROTOCOLS')) {
		curl_setopt($ch, CURLOPT_PROTOCOLS, $allowedProtos);
	}
	if (!empty($GLOBALS['CFG']['LTI']['skipsslverify'])) {
		curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, 0);
		curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 0);
	}

	$chResp = curl_exec($ch);
	$curlErrno = curl_errno($ch);
	$curlError = curl_error($ch);
	$status = intval(curl_getinfo($ch, CURLINFO_HTTP_CODE));
	$headerSize = intval(curl_getinfo($ch, CURLINFO_HEADER_SIZE));
	if (PHP_VERSION_ID >= 80000) {
		unset($ch);
	} else {
		curl_close($ch);
	}

	if ($chResp === false || $curlErrno) {
		return $checkResponse ? array(false, $curlError) : false;
	}
	$respBody = substr($chResp, $headerSize);
	$ok = ($status >= 200 && $status < 300);
	if ($checkResponse) {
		return array($ok, $respBody);
	}
	return $ok ? $respBody : false;
}

function sendLTIOutcome($action, $key, $secret, $url, $sourcedid, $grade = 0, $checkResponse = false, $addtime = null, $hash = null) {
	$post = prepLTIOutcomePost($action, $key, $secret, $url, $sourcedid, $grade, $addtime, $hash);
	if ($post === false) {
		return false;
	}
	return sendLTI1p1Post($url, $post['body'], $post['header'], $checkResponse);
}
