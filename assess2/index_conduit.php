<?php
// IMathAS: hidden RPC conduit for assess2/index.php's sandboxed player.
// Loaded in a hidden iframe by index.php when running sandboxed (see
// $CFG['assess2-sandboxed']). This page holds the *real* CSRF token -
// index.php itself never gets one once sandboxed ($init_skip_csrfp there),
// since it renders untrusted, instructor-authored question content and must
// never be able to forge a request directly. Every load/save/score call
// from the Vue app is proxied here via postMessage instead (see
// assess2/vue-src/src/sandboxRpc.js and javascript/sandboxapiconduit.js).
// Re-runs the same auth checks as index.php independently, since this file
// is reachable directly by URL too.

$init_csrfp_scope = 'question';
require_once '../init.php';
if (empty($_GET['cid']) || empty($_GET['aid'])) {
  echo 'Error - need to specify course ID and assessment ID in URL';
  exit;
}
if (!isset($teacherid) && !isset($tutorid) && !isset($studentid) && !isset($instrPreviewId)) {
  echo "You are not enrolled in this course.  Please return to the <a href=\"../index.php\">Home Page</a> and enroll.";
  exit;
}
$cid = Sanitize::onlyInt($_GET['cid']);
$aid = Sanitize::onlyInt($_GET['aid']);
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
    uploadfile: { url: apibase + '../tinymce8/upload_handler.php', dataType: 'json' }
  };
  initSandboxApiConduit(endpointMap);
})();
</script>
</head>
<body></body>
</html>
