<?php
// IMathAS: hidden RPC conduit for the legacy (non-assess2) pages served from
// $CFG['sandbox-domain'] - assessment/showtest.php, course/gb-viewasid.php,
// course/gradeallq.php. Loaded in a hidden iframe by assessment/header.php
// when one of those pages sets $useSandboxConduit and is running on the
// sandbox domain.
//
// Those pages render untrusted, instructor-authored question content and
// only hold a 'questionview'-scoped CSRF token, which tinymce8/
// upload_handler.php doesn't accept. This page runs on the main domain
// with the 'question' scope token upload_handler.php does accept, and relays
// ONLY editor uploads (sandboxAjax('uploadfile')) to it over postMessage -
// everything else those pages do continues to work natively with their own
// token. See course/gradeallq2_conduit.php, which this mirrors. No signed
// cid/aid scope is needed here (unlike that conduit, which guards against
// edits to other assessments): uploads are always scoped to the logged-in
// user. Only a page on the sandbox domain can drive this (origin check in
// sandboxapiconduit.js).

$init_csrfp_scope = 'question';
require_once "../init.php";
if (empty($userid)) {
  echo "You need to log in to access this page";
  exit;
}
$sandboxDomain = rtrim($CFG['sandbox-domain'] ?? '', '/');
?><!DOCTYPE html>
<html>
<head>
<meta charset="utf-8">
<?php
require_once "../includes/jqueryload.php";
if (!empty($CFG['use_csrfp']) && class_exists('csrfProtector')) {
  echo csrfProtector::output_header_code();
}
?>
<script>
var sandboxDomainOrigin = <?php echo json_encode($sandboxDomain); ?>;
</script>
<script src="<?php echo $staticroot;?>/javascript/sandboxapiconduit.js?v=1"></script>
<script>
(function() {
  var endpointMap = {
    'uploadfile': { url: <?php echo json_encode($GLOBALS['basesiteurl'] . '/tinymce8/upload_handler.php'); ?>, dataType: 'json' }
  };
  initSandboxApiConduit(endpointMap, {});
})();
</script>
</head>
<body></body>
</html>
