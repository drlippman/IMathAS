<?php
// IMathAS: hidden RPC conduit for course/gradeallq2.php's sandboxed grading
// page. Loaded in a hidden iframe by gradeallq2.php when running sandboxed
// (see $CFG['gradeallq2-sandboxed']). This page holds the *real* CSRF
// token - gradeallq2.php's own sandboxed, self-redirected instance never
// gets one ($init_skip_csrfp there), since it renders untrusted,
// instructor-authored question content and must never be able to forge a
// request directly. quicksave() and the mainform submit (both in
// javascript/gb-scoretools.js) proxy through here via postMessage instead -
// this just relays to gradeallq2.php's own ?update=true handler on the
// *main* site, using this page's own real token, exactly like an
// unsandboxed page's native form submit already does.
//
// Unlike assess2's conduits, this doesn't need to re-run any per-course
// auth/data-loading logic of its own - it never processes anything itself,
// it only relays to the one real endpoint (gradeallq2.php), which already
// independently re-validates auth/cid/aid/qid/canedit on every request. The
// login check below is just a cheap, no-DB-query sanity gate before
// bothering to embed a live page.

$init_csrfp_scope = 'question';
require_once "../init.php";
if (!isset($teacherid) && !isset($tutorid)) {
  echo "You need to log in as a teacher or tutor to access this page";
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
  var wrapperUrl = <?php echo json_encode($GLOBALS['basesiteurl'] . '/course/gradeallq2.php'); ?>;
  var endpointMap = {
    'update': { url: wrapperUrl, dataType: 'text' },
    'formsubmit': { url: wrapperUrl, dataType: 'text', navigateOnSuccess: true },
    'uploadfile': { url: <?php echo json_encode($GLOBALS['basesiteurl'] . '/tinymce8/upload_handler.php'); ?>, dataType: 'json' }
  };
  initSandboxApiConduit(endpointMap);
})();
</script>
</head>
<body></body>
</html>
