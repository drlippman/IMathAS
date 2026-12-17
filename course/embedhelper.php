<!DOCTYPE html>
<html lang="en">
<head>
    <title>Embedded Content</title>
<style type="text/css">
body,html {
	margin: 0; 
	padding: 0;
}
</style>
</head>
<body>
<?php
require_once "../includes/sanitize.php";
if((isset($_SERVER['HTTPS']) && $_SERVER['HTTPS']=='on') || (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && $_SERVER['HTTP_X_FORWARDED_PROTO']=='https'))  {
 	 $urlmode = 'https://';
} else {
 	 $urlmode = 'http://';
}
$url = Sanitize::onlyString($_GET['url'] ?? '');
$type = Sanitize::onlyString($_GET['type'] ?? '');
$w = Sanitize::onlyInt($_GET['w'] ?? 0);
$h = Sanitize::onlyInt($_GET['h'] ?? 0);
if ($type=='tegrity' && substr($url,0,18)=='https://tegr.it/y/') {
	echo '<script type="text/javascript" src="' . Sanitize::encodeStringForDisplay($url) . '"></script>';
}
?>
</body>
</html>
