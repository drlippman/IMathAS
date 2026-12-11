<?php
require_once __DIR__ . "/init_without_validate.php";
header('P3P: CP="ALL CUR ADM OUR"');
ini_set('session.gc_maxlifetime', $CFG['GEN']['sessionmaxlife'] ?? 432000);
if ($_SERVER['HTTP_HOST'] != 'localhost') {
	if (isset($CFG['GEN']['domainlevel']) && $CFG['GEN']['domainlevel'] == 0) {
		session_set_cookie_params(0, '/', Sanitize::domainNameWithPort($_SERVER['HTTP_HOST']));
	} else {
		session_set_cookie_params(0, '/', '.'.implode('.',array_slice(explode('.',Sanitize::domainNameWithPort($_SERVER['HTTP_HOST'])),isset($CFG['GEN']['domainlevel'])?$CFG['GEN']['domainlevel']:-2)));
	}
}
session_start();
$redir = Sanitize::url($_GET['redirect_url'] ?? '');
if ($redir !== '' && !preg_match('/^https?:\/\//i', $redir)) {
	$redir = '';
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<script type="text/javascript">
function redirect() {
	window.location = "<?php echo Sanitize::encodeStringForJavascript($redir); ?>";
}
</script>
</head>
<?php
if (empty($redir)) {
	echo '<body>',_('Session established. Go back to your LMS and try again.'),'</body>';
} else {
?>
<body onload="redirect()">
<?php printf(_("Redirecting you back to your LMS...<br/>If you aren't redirected in 5 seconds, %s click here %s."), "<a href=\"" . Sanitize::encodeUrlForHref($redir) . "\">", "</a>"); ?>
</body>
<?php
}
?>
</html>
