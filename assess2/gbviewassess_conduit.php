<?php
// IMathAS: hidden RPC conduit for assess2/gbviewassess.php's sandboxed
// player. Loaded in a hidden iframe by gbviewassess.php when running
// sandboxed. This page is served on the main domain and holds the *real*
// CSRF token - gbviewassess.php itself never gets one once sandboxed
// ($init_skip_csrfp there), since it renders untrusted, instructor-authored
// question content and must never be able to forge a request directly.
// Every save/load call from the Vue app is proxied here via postMessage
// instead (see assess2/vue-src/src/sandboxRpc.js and
// javascript/sandboxapiconduit.js). Re-runs the same auth checks as
// gbviewassess.php independently, since this file is reachable directly by
// URL too.

$init_csrfp_scope = 'question';
require_once '../init.php';
if (!isset($teacherid) && !isset($tutorid) && !isset($studentid)) {
  echo 'Error - you do not have access to this course';
  exit;
}
require_once '../includes/sandboxconduitscope.php';
$conduitScope = verifySandboxConduitScope();
if (!$conduitScope) {
  echo 'Invalid or tampered request - please reload the grading page';
  exit;
}
$sandboxDomain = rtrim($CFG['sandbox-domain'] ?? '', '/');
?><!DOCTYPE html>
<html>
<head>
<meta charset="utf-8">
<?php
require_once '../includes/jqueryload.php';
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
  var apibase = <?php echo json_encode($GLOBALS['basesiteurl'].'/assess2/'); ?>;
  var endpointMap = {
    gbloadassess: apibase + 'gbloadassess.php',
    gbloadassessver: apibase + 'gbloadassessver.php',
    gbloadtexts: apibase + 'gbloadtexts.php',
    gbloadquestionver: apibase + 'gbloadquestionver.php',
    gbsave: apibase + 'gbsave.php',
    gbsetlast: apibase + 'gbsetlast.php',
    gbclearattempt: apibase + 'gbclearattempt.php',
    endassess: apibase + 'endassess.php',
    uploadfile: { url: apibase + '../tinymce8/upload_handler.php', dataType: 'json' }
  };
  // The only cid/aid/uid this conduit will ever forward a call against -
  // read from this page's own URL, but only after verifySandboxConduitScope()
  // above confirmed its signature (see includes/sandboxconduitscope.php),
  // so it's still exactly what gbviewassess.php's own render actually signed.
  var conduitScope = <?php echo json_encode([
    'cid' => (string)$conduitScope['cid'],
    'aid' => (string)$conduitScope['aid'],
    'uid' => (string)$conduitScope['uid']
  ]); ?>;
  initSandboxApiConduit(endpointMap, conduitScope);
})();
</script>
</head>
<body></body>
</html>
