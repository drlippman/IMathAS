<?php
require_once __DIR__ . "/init_without_validate.php";
header('P3P: CP="ALL CUR ADM OUR"');
// init.php has set up the session cookie params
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
