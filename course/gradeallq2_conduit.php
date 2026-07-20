<?php
// IMathAS: hidden RPC conduit for course/gradeallq2.php's sandboxed grading
// page. Loaded in a hidden iframe by gradeallq2.php when running sandboxed
// (see $CFG['sandbox-domain']). This page holds the *real* CSRF
// token - gradeallq2.php itself never gets one ($init_skip_csrfp there),
// since it renders untrusted, instructor-authored question content and must
// never be able to forge a request directly. quicksave() and the mainform
// submit (both in javascript/gb-scoretools.js) proxy through here via
// postMessage instead - this just relays to gradeallq2_update.php's real
// save handler on the *main* site, using this page's own real token, exactly
// like an unsandboxed page's native form submit already does.
//
// Unlike assess2's conduits, this doesn't need to re-run any per-course
// auth/data-loading logic of its own - it never processes anything itself,
// it only relays to the one real endpoint (gradeallq2_update.php), which
// already independently re-validates auth/cid/aid/qid/canedit on every
// request. The login check below is just a cheap, no-DB-query sanity gate
// before bothering to embed a live page.

$init_csrfp_scope = 'question';
require_once "../init.php";
if (!isset($teacherid) && !isset($tutorid)) {
  echo "You need to log in as a teacher or tutor to access this page";
  exit;
}
require_once "../includes/sandboxconduitscope.php";
$conduitScope = verifySandboxConduitScope();
if (!$conduitScope) {
  echo "Invalid or tampered request - please reload the grading page";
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
  var updateUrl = <?php echo json_encode($GLOBALS['basesiteurl'] . '/course/gradeallq2_update.php'); ?>;
  var endpointMap = {
    'update': { url: updateUrl, dataType: 'text' },
    'formsubmit': { url: updateUrl, dataType: 'text', navigateOnSuccess: true },
    'uploadfile': { url: <?php echo json_encode($GLOBALS['basesiteurl'] . '/tinymce8/upload_handler.php'); ?>, dataType: 'json' }
  };
  // The only cid/aid this conduit will ever forward a call against - read
  // from this page's own URL, but only after verifySandboxConduitScope()
  // above confirmed its signature (see includes/sandboxconduitscope.php),
  // so it's still exactly what gradeallq2.php's own render actually signed.
  var conduitScope = <?php echo json_encode(['cid' => (string)$conduitScope['cid'], 'aid' => (string)$conduitScope['aid'], 'qid' => (string)$conduitScope['qid']]); ?>;
  initSandboxApiConduit(endpointMap, conduitScope);
})();
</script>
</head>
<body></body>
</html>
