<?php
//Handles the redirect back from Google's OAuth consent screen for "Sign in with Google".
$init_session_start = true;
require_once __DIR__ . '/init_without_validate.php';
require_once __DIR__ . '/includes/googleoauth.php';

if (empty($CFG['allow_google_login'])) {
    header('Location: ' . $GLOBALS['basesiteurl'] . '/index.php');
    exit;
}

$matchedReturnTo = GoogleOAuthManager::consumeAuthorizationState($_GET['state'] ?? null);
$defaultReturn = $GLOBALS['basesiteurl'] . '/index.php';
$returnTo = ($matchedReturnTo !== null && strpos($matchedReturnTo, $GLOBALS['basesiteurl']) === 0)
    ? $matchedReturnTo
    : $defaultReturn;

function googlecallback_error(string $message) {
    global $imasroot, $staticroot, $installname;
    require_once __DIR__ . '/header.php';
    echo '<p class="noticetext">' . Sanitize::encodeStringForDisplay($message) . '</p>';
    echo '<p><a href="' . $GLOBALS['basesiteurl'] . '/index.php">' . _('Return to login') . '</a></p>';
    require_once __DIR__ . '/footer.php';
    exit;
}

if (!empty($_GET['error'])) {
    header('Location: ' . $returnTo);
    exit;
}

if ($matchedReturnTo === null) {
    googlecallback_error(_('Your Google sign-in request could not be verified. Please try again.'));
}

if (empty($_GET['code']) || !is_string($_GET['code'])) {
    googlecallback_error(_('Google did not return an authorization code. Please try again.'));
}

$googleMgr = new GoogleOAuthManager($CFG['GOOGLE']['client_id'] ?? '', $CFG['GOOGLE']['client_secret'] ?? '', $GLOBALS['basesiteurl'] . '/googlecallback.php');

try {
    $tokenData = $googleMgr->exchangeCodeForToken($_GET['code']);
    $profile = $googleMgr->verifyIdToken($tokenData['id_token']);
} catch (Exception $e) {
    googlecallback_error(_('Google sign-in failed: ') . $e->getMessage());
}

$foundUserId = $googleMgr->findLinkedUserBySub($profile['sub']);

if ($foundUserId) {
    $token = GoogleOAuthManager::createLoginPendingToken($foundUserId);
    ?>
<!DOCTYPE html>
<html lang="en"><head><title><?php echo _('Signing in...'); ?></title>
<script type="text/javascript" src="<?php echo $staticroot; ?>/javascript/jstz_min.js?v=121926"></script>
</head>
<body>
<form id="googleLoginBridge" method="post" action="<?php echo Sanitize::encodeStringForDisplay($returnTo); ?>">
<input type="hidden" name="googleLoginToken" value="<?php echo Sanitize::encodeStringForDisplay($token); ?>">
<input type="hidden" id="tzoffset" name="tzoffset" value="">
<input type="hidden" id="tzname" name="tzname" value="">
<noscript><button type="submit" class="primary"><?php echo _('Continue'); ?></button></noscript>
</form>
<script type="text/javascript">
var thedate = new Date();
document.getElementById('tzoffset').value = thedate.getTimezoneOffset();
var tz = jstz.determine();
document.getElementById('tzname').value = tz.name();
document.getElementById('googleLoginBridge').submit();
</script>
</body></html>
    <?php
    exit;
} else {
    GoogleOAuthManager::setPendingProfile($profile);
    header('Location: ' . $imasroot . '/forms.php?action=googlelink');
    exit;
}
