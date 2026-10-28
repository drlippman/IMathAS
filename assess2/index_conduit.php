<?php
// IMathAS: hidden RPC conduit for assess2/index.php's sandboxed player.
// Loaded in a hidden iframe by index.php when running sandboxed (see
// $CFG['sandbox-domain']). This page holds the *real* CSRF token -
// index.php itself never gets one once sandboxed ($init_skip_csrfp there),
// since it renders untrusted, instructor-authored question content and must
// never be able to forge a request directly. Every load/save/score call
// from the Vue app is proxied here via postMessage instead (see
// assess2/vue-src/src/sandboxRpc.js and javascript/sandboxapiconduit.js).
// Re-runs the same auth checks as index.php independently, since this file
// is reachable directly by URL too.

$init_csrfp_scope = 'question';
require_once '../init.php';
if (!isset($teacherid) && !isset($tutorid) && !isset($studentid) && !isset($instrPreviewId)) {
  echo "You are not enrolled in this course.  Please return to the <a href=\"../index.php\">Home Page</a> and enroll.";
  exit;
}
require_once '../includes/sandboxconduitscope.php';
$conduitScope = verifySandboxConduitScope();
if (!$conduitScope) {
  echo 'Invalid or tampered request - please reload the assessment page';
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
    loadassess: apibase + 'loadassess.php',
    startassess: apibase + 'startassess.php',
    loadquestion: { url: apibase + 'loadquestion.php', dataType: 'text' },
    savework: apibase + 'savework.php',
    scorequestion: apibase + 'scorequestion.php',
    autosave: apibase + 'autosave.php',
    endassess: apibase + 'endassess.php',
    getscores: apibase + 'getscores.php',
    getquestions: apibase + 'getquestions.php',
    uselatepass: apibase + 'uselatepass.php',
    livepollstatus: apibase + 'livepollstatus.php',
    heartbeat: apibase + 'heartbeat.php',
    releaseclaim: apibase + 'releaseclaim.php',
    uploadfile: { url: apibase + '../tinymce8/upload_handler.php', dataType: 'json' }
  };
  // The only cid/aid this conduit will ever forward a call against - read
  // from this page's own URL, but only after verifySandboxConduitScope()
  // above confirmed its signature (see includes/sandboxconduitscope.php),
  // so it's still exactly what index.php's own render actually signed.
  var conduitScope = <?php echo json_encode(['cid' => (string)$conduitScope['cid'], 'aid' => (string)$conduitScope['aid']]); ?>;
  initSandboxApiConduit(endpointMap, conduitScope);
})();
</script>
</head>
<body></body>
</html>
