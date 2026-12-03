<?php
// IMathAS: Main launch page for assess2 assessment player
// (c) 2019 David Lippman

// Peek at $CFG before deciding the CSRF scope below - config.php is
// idempotently required again by init.php right after (same resolved path,
// so require_once dedupes it).
require_once '../includes/sanitize.php';
require_once '../config.php';
$sandboxDomain = rtrim($CFG['sandbox-domain'] ?? '', '/');
// enable sandboxing by defining the sandbox-domain
$assess2Sandboxed = $sandboxDomain !== '';
if ($assess2Sandboxed) {
  // This page renders the Vue app directly on the sandbox domain, 
  // but - unlike the unsandboxed path below - never makes a real 
  // network request itself: every
  // save/load call instead goes through a hidden iframe
  // (index_conduit.php, served from the main domain) that
  // holds the real token. See assess2/vue-src/src/sandboxRpc.js.
  $init_skip_csrfp = true;
  $init_sandbox_ok = true; // served on the sandbox domain (validate.php)
} else {
  $init_csrfp_scope = 'question';
}
require_once '../init.php';
$common_start_skip_headers = true;
require_once './common_start.php';

if (empty($_GET['cid']) || empty($_GET['aid'])) {
  echo 'Error - need to specify course ID and assessment ID in URL';
  exit;
}
if (!isset($teacherid) && !isset($tutorid) && !isset($studentid) && !isset($instrPreviewId)) { // loaded by a NON-teacher
  echo "You are not enrolled in this course.  Please return to the <a href=\"../index.php\">Home Page</a> and enroll.";
  exit;
}
$cid = Sanitize::onlyInt($_GET['cid']);
$aid = Sanitize::onlyInt($_GET['aid']);

if ($assess2Sandboxed) {
  // uid: the student a teacher is viewing as (0 = own record), signed
  // into the scope so the conduit only acts on that one record
  $sandboxScope = ['cid'=>$cid, 'aid'=>$aid, 'uid'=>intval($_GET['uid'] ?? 0)];
  // Served on the sandbox domain only with a scope signature minted by
  // the main-domain launch - see includes/sandboxconduitscope.php
  require_once '../includes/sandboxconduitscope.php';
  $sandboxSig = sandboxLaunchGate('assess2', $sandboxScope);
}

$isltilimited = (isset($_SESSION['ltiitemtype']) && $_SESSION['ltiitemtype']==0);
$inTreeReader = (strpos($_SERVER['HTTP_REFERER'] ?? '','treereader') !== false) || !empty($_GET['treereader']);
$isdiag = isset($_SESSION['isdiag']);
if ($isdiag) {
  $diagid = Sanitize::onlyInt($_SESSION['isdiag']);
  $hideAllHeaderNav = true;
}

if ($isltilimited || $inTreeReader) {
  $flexwidth = true;
  $hideAllHeaderNav = true;
}

// If $CFG['base-domain'] is set, basesiteurl will be based on that.
// If not sandboxing, basesiteurl should be for the only domain anyway.
// Links are to the main site.
$linkBaseUrl = $GLOBALS['basesiteurl'];

$placeinhead = '<script type="text/javascript">var APIbase = "'.$linkBaseUrl.'/assess2/";';
$placeinhead .= 'var inTreeReader = ' . ($inTreeReader ? 1 : 0) . ';';
if ($assess2Sandboxed) {
  // sandboxSelfQs: appended to links to the other sandboxed assess2 pages
  // for this assessment, so they carry the scope signature along
  $placeinhead .= 'var imathasSandboxed = true; var sandboxSelfQs = ' . json_encode('&sbsig=' . $sandboxSig) . ';';
}
$placeinhead .= '</script>';
$placeinhead .= '<link rel="stylesheet" type="text/css" href="'.$staticroot.'/assess2/vue/css/style.css?v=Bs4NPgP0" />';
$placeinhead .= '<link rel="stylesheet" type="text/css" href="'.$staticroot.'/assess2/print.css?v='.$lastvueupdate.'" media="print">';
$placeinhead .= '<script src="'.$staticroot.'/mathquill/mathquill.min.js?v=070726" type="text/javascript"></script>';
$placeinhead .= '<script src="'.$staticroot.'/javascript/assess2_min.js?v='.$lastvueupdate.'" type="text/javascript"></script>';
$placeinhead .= '<link rel="stylesheet" type="text/css" href="'.$staticroot.'/mathquill/mathquill-basic.css?v=112226">
  <link rel="stylesheet" type="text/css" href="'.$staticroot.'/mathquill/mqeditor.css?v='.$lastvueupdate.'">';
if ($isltilimited || $inTreeReader) {
  $placeinhead .= '<script>var exiturl = "";</script>';
} else if ($isdiag) {
  $placeinhead .= '<script>var exiturl = "'.$linkBaseUrl.'/diag/index.php?id='.$diagid.'";</script>';
} else {
  $placeinhead .= '<script>var exiturl = "'.$linkBaseUrl.'/course/course.php?cid='.$cid.'";</script>';
}
$nologo = true;
$useeditor = "noinit";
$editorassessctx = $aid; // assessment id; editor uploads go to a locked folder, see header.php
$pagetitle = _('Assessment');
require_once '../header.php';

if ((!$isltilimited || $_SESSION['ltirole']!='learner') && !$inTreeReader && !$isdiag) {
  echo "<div class=breadcrumb>";
  if ((!isset($usernameinheader) || $usernameinheader==false) && $userfullname != ' ') {
    echo '<span class="floatright hideinmobile">';
    if ($isltilimited && (isset($tutorid) || isset($teacherid))) {
      // is teacher. See if they have new messages 
      $stm = $DBH->prepare("SELECT COUNT(id) FROM imas_msgs WHERE msgto=:msgto AND viewed=0 AND deleted<2");
      $stm->execute(array(':msgto'=>$userid));
      $msgcnt = $stm->fetchColumn(0);
      if ($msgcnt > 0) {
        echo '<a href="'.$linkBaseUrl.'/msgs/newmsglist.php?cid=0" class="noticetext" target="_blank">', sprintf(_('New Messages (%d)'), Sanitize::onlyFloat($msgcnt)), '</a> ';
      }
    }
    echo "<span id=\"myname\">".Sanitize::encodeStringForDisplay($userfullname)."</span> ";
    echo '</span>';
  }
  if ($isltilimited) {
    echo "$breadcrumbbase ", _('Assessment'),"</div>";
  } else {
  // Absolute links; these pages are only ever served from the main site.
    echo $breadcrumbbase . ' <a href="'.$linkBaseUrl.'/course/course.php?cid='.$cid.'">';
    echo Sanitize::encodeStringForDisplay($coursename);
    echo '</a> &gt; ', _('Assessment'), '</div>';
  }
}

// Preload the initial loadassess data. Not when viewing as a student
// (uid given): loadassess.php resolves that uid itself, so let the app
// request it normally.
if (!isset($_GET['uid'])) {
  require_once 'loadassessfunc.php';
  echo '<script>var initassessdata = ' . getloadassessdata($cid, $aid, $userid) . ';</script>';
}

?>
<noscript>
  <strong>We're sorry but <?php echo $installname; ?> doesn't work properly without JavaScript enabled. Please enable it to continue.</strong>
</noscript>
<div id="app"></div>

<?php
$isOldChrome = false;

if (preg_match('/Chrome\/(\d+)/', $_SERVER['HTTP_USER_AGENT'] ?? '', $matches)) {
    $chromeVersion = (int)$matches[1];
    $isOldChrome = $chromeVersion < 105;
}
if ($isOldChrome) {
  echo '<script defer="defer" src="'.$staticroot.'/assess2/vue/js/index-legacy.js?v=Cei9_BdJ"></script>';
} else {
?>
<script defer="defer" type="module" src="<?php echo $staticroot;?>/assess2/vue/js/index.js?v=HG_XVzOq"></script>
<script defer="defer" nomodule src="<?php echo $staticroot;?>/assess2/vue/js/index-legacy.js?v=Cei9_BdJ"></script>
<?php
}

if ($assess2Sandboxed) {
  $conduitParams = issueSandboxConduitScope('assess2', $sandboxScope, $sandboxSig);
  $conduitSrc = $GLOBALS['basesiteurl'] . '/assess2/index_conduit.php?' . http_build_query($conduitParams);
  // general.js's image_upload_handler (used by tinymce's inline image insert)
  // uses its own independent bridge to #apiconduit, separate from the Vue
  // app's sandboxRpc.js - both listen on the same iframe without conflict, but
  // this one still needs to be wired up explicitly, hence the initSandboxBridge call below.
  // See course/gradeallq2.php's identical call.
?>
<iframe id="apiconduit" title="" src="<?php echo Sanitize::encodeStringForDisplay($conduitSrc); ?>" style="display:none;" aria-hidden="true"></iframe>
<script type="text/javascript">
initSandboxBridge();
</script>
<?php } ?>

<?php
$placeinfooter = '<div id="ehdd" class="ehdd" style="display:none;">
  <span id="ehddtext"></span>
  <span onclick="showeh(curehdd);" style="cursor:pointer;">'._('[more..]').'</span>
</div>
<div id="eh" class="eh"></div>';
require_once '../footer.php';
