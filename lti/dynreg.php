<?php

require_once "../init_without_validate.php";
require_once __DIR__ . "/helpers.php";
$flexwidth = true;
$nologo = true;
require_once "../header.php";

if (empty($CFG['LTI']['autoreg'])) {
    echo "Dynamic registration is not currently enabled. Contact the system admin.";
    exit;
}

function regerror($err) {
    echo '<p>'.$err.'<p>';
    echo '<p><button type=button onclick="(window.opener || window.parent).postMessage({subject:\'org.imsglobal.lti.close\'},\'*\');">';
    echo _('Close') . '</button></p>';
    exit;
}

// Read configuration endpoint from query string
$configurl = Sanitize::url($_GET['openid_configuration'] ?? '');
if (!lti_is_safe_url($configurl)) {
    echo "Invalid openid_configuration URL";
    exit;
}
$token = $_GET['registration_token'] ?? '';
// token goes into an HTTP header; restrict to printable ASCII (no spaces/CRLF)
if (!is_string($token) || ($token !== '' && !preg_match('/^[\x21-\x7E]+$/', $token))) {
    regerror(_("Invalid registration token"));
}

// Call config endpoint via cURL with strict protocol/redirect/timeout limits
$ch = curl_init($configurl);
curl_setopt($ch, CURLOPT_USERAGENT, Sanitize::simpleASCII($GLOBALS['installname'] ?? 'IMathAS'));
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_FOLLOWLOCATION, false);
curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 10);
curl_setopt($ch, CURLOPT_TIMEOUT, 15);
$allowedProtos = (($_SERVER['HTTP_HOST'] ?? '') === 'localhost') ? (CURLPROTO_HTTPS | CURLPROTO_HTTP) : CURLPROTO_HTTPS;
if (defined('CURLOPT_PROTOCOLS')) {
    curl_setopt($ch, CURLOPT_PROTOCOLS, $allowedProtos);
}
if (!empty($CFG['LTI']['skipsslverify'])) {
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, 0);
    curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 0);
}
$rawconfig = curl_exec($ch);
$configcode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
if (PHP_VERSION_ID >= 80000) {
    unset($ch);
} else {
    curl_close($ch);
}
$configdata = ($rawconfig !== false && $configcode >= 200 && $configcode < 300)
    ? json_decode($rawconfig, true) : null;

if (empty($configdata['issuer']) || 
    empty($configdata['authorization_endpoint']) || 
    empty($configdata['token_endpoint']) || 
    empty($configdata['jwks_uri']) || 
    empty($configdata['registration_endpoint'])
) {
    regerror(_("Invalid configuration data from platform."));
    exit;
}

// TODO: check for scopes_supported are sufficient, messages_supported?
/*
if (empty($configdata['scopes_supported'])) {
    echo "Missing scopes_supported claim";
    exit;
}
*/

$iss = $configdata['issuer'];
$auth_endpoint = $configdata['authorization_endpoint'];
$token_endpoint = $configdata['token_endpoint'];
$jwks = $configdata['jwks_uri'];
$regurl = $configdata['registration_endpoint'];
$auth_server = $configdata['authorization_server'] ?? '';

// check valid configurl; must start with issuer
if (!is_string($iss) || strpos($configurl, $iss) !== 0) {
    regerror(_("Invalid openid_configuration/issuer"));
    exit;
}

// check registration endpoint is safe (per LTI-DR spec, it may be on a different host from issuer)
if (!lti_is_safe_url($regurl)) {
    regerror(_("Invalid registration endpoint"));
    exit;
}

// validate platform endpoints returned in configuration
if (!lti_is_safe_return_url($auth_endpoint) ||
    !lti_is_safe_url($token_endpoint) ||
    !lti_is_safe_url($jwks)
) {
    regerror(_("Invalid endpoint URL in platform configuration."));
    exit;
}

// Submit registration request

$uniqid = uniqid();
$baseurlparts = parse_url($GLOBALS['basesiteurl']);
$domain = $baseurlparts['host'] . (isset($baseurlparts['port']) ? ':' . $baseurlparts['port'] : '');

// Note: the root target_link_uri is set to $basesiteurl because of Moodle's
// link matching, so that the tool will apply to bltilaunch links
$post = [
    'application_type' => 'web',
    'response_types' => ['id_token'],
    'grant_types' => ["implicit", "client_credentials"],
    "initiate_login_uri" => $basesiteurl.'/lti/login.php?u='.$uniqid,
    "redirect_uris" => [$basesiteurl.'/lti/launch.php'],
    "client_name" => $installname,
    "jwks_uri" => $basesiteurl.'/lti/jwks.php',
    "token_endpoint_auth_method" => "private_key_jwt",
    "scope" => "https://purl.imsglobal.org/spec/lti-ags/scope/score https://purl.imsglobal.org/spec/lti-nrps/scope/contextmembership.readonly https://purl.imsglobal.org/spec/lti-ags/scope/lineitem.readonly https://purl.imsglobal.org/spec/lti-ags/scope/lineitem https://purl.imsglobal.org/spec/lti-ags/scope/result.readonly",
    "https://purl.imsglobal.org/spec/lti-tool-configuration" => [
        "domain" => $domain,
        "description" => _("Math Assessment"),
        "target_link_uri" => $basesiteurl,
        "custom_parameters" => [
            "context_history" => '$Context.id.history',
            'link_end_avail_time' => '$ResourceLink.available.endDateTime',
            'link_user_end_avail_time' => '$ResourceLink.available.user.endDateTime',
            'link_end_sub_time' => '$ResourceLink.submission.endDateTime',
            'link_user_end_sub_time' => '$ResourceLink.submission.user.endDateTime',
            'link_history' => '$ResourceLink.id.history'
        ],
        "claims" => ["iss", "sub", "name", "given_name", "family_name"],
        "messages" => [
            [
                "type" => "LtiDeepLinkingRequest",
                "target_link_uri" => $basesiteurl.'/lti/launch.php',
                "label" => sprintf(_("%s Assessment"), $installname)
            ],
            [
                "type" => "LtiResourceLinkRequest",
                "target_link_uri" => $basesiteurl.'/lti/launch.php'
            ]
        ]
    ]
];

if (strpos($iss, '.instructure.com')!==false) {
    $post["https://purl.imsglobal.org/spec/lti-tool-configuration"]["messages"][0]["placements"] = ["assignment_selection"];
    $post["https://purl.imsglobal.org/spec/lti-tool-configuration"]["messages"][1]["placements"] = ["assignment_selection"];
    $post["https://purl.imsglobal.org/spec/lti-tool-configuration"]["https://canvas.instructure.com/lti/privacy_level"] = "public";
}

$ch = curl_init($regurl);
$httpheaders = [];
if (!empty($token)) {
    $httpheaders[] = "Authorization: Bearer ".$token; // Prepare the authorisation token
} 
$httpheaders[] = 'Content-Type: application/json';
curl_setopt($ch, CURLOPT_HTTPHEADER, $httpheaders); // Inject the token into the header
curl_setopt($ch, CURLOPT_USERAGENT, Sanitize::simpleASCII($GLOBALS['installname'] ?? 'IMathAS'));
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_POST, 1); // Specify the request method as POST
curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($post)); // Set the posted fields
curl_setopt($ch, CURLOPT_FOLLOWLOCATION, false); // Do not forward Bearer token to arbitrary redirects
curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 10);
curl_setopt($ch, CURLOPT_TIMEOUT, 15);
if (defined('CURLOPT_PROTOCOLS')) {
    curl_setopt($ch, CURLOPT_PROTOCOLS, $allowedProtos);
}
if (!empty($CFG['LTI']['skipsslverify'])) {
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, 0);
    curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 0);
}

$result = curl_exec($ch); // Execute the cURL statement
if (PHP_VERSION_ID >= 80000) {
    unset($ch);
} else {
    curl_close($ch);
}; // Close the cURL connection

// Get the client_id from the registration result
$regdata = json_decode($result, true); // Return the received data

if (empty($regdata['client_id'])) {
    regerror(_("Registration did not return a client_id.  Aborting."));
    exit;
}
$clientid = $regdata['client_id'];

// record the registration

$stm = $DBH->prepare("SELECT * FROM imas_lti_platforms WHERE issuer=? AND client_id=?");
$stm->execute([$iss, $clientid]);
$existing = $stm->fetch(PDO::FETCH_ASSOC);

echo '<p>';
if ($existing === false) {
    // new registration
    $stm = $DBH->prepare("INSERT INTO imas_lti_platforms (issuer,client_id,auth_login_url,auth_token_url,auth_server,key_set_url,uniqid,created_by) VALUES (?,?,?,?,?,?,?,?)");
    $stm->execute(array(
        trim($iss),
        trim($clientid),
        trim($auth_endpoint),
        trim($token_endpoint),
        trim($auth_server),
        trim($jwks),
        trim($uniqid),
        0
    ));
    echo _("Registration Complete");
} else {
    // existing registration found.  Updating it could allow security holes
    echo sprintf(_("Existing registration on %s found. Tool data was resent to the LMS, but LMS data in %s will not be changed."), $installname, $installname);
}
echo '</p>';
echo '<p><button type=button onclick="(window.opener || window.parent).postMessage({subject:\'org.imsglobal.lti.close\'},\'*\');">';
echo _('Done') . '</button></p>';
