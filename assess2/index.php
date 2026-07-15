<?php
// IMathAS: Main launch page for assess2 assessment player
// (c) 2019 David Lippman

$init_csrfp_scope = 'question';
require_once '../init.php';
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

$isltilimited = (isset($_SESSION['ltiitemtype']) && $_SESSION['ltiitemtype']==0);
$inTreeReader = (strpos($_SERVER['HTTP_REFERER'] ?? '','treereader') !== false);
$isdiag = isset($_SESSION['isdiag']);
if ($isdiag) {
  $diagid = Sanitize::onlyInt($_SESSION['isdiag']);
  $hideAllHeaderNav = true;
}

if ($isltilimited || $inTreeReader) {
  $flexwidth = true;
  $hideAllHeaderNav = true;
}

// Sandboxed mode requires a real sandbox-serving domain
// ($CFG['assess2-sandbox-domain']) - the frame is always given
// allow-same-origin (see below), which is only safe when that "same
// origin" is a genuinely different domain from this page's; granting it on
// this same domain (no domain configured) would hand the frame full access
// to this page's own DOM/cookies/CSRF token, defeating the isolation
// entirely. So sandboxing simply doesn't activate without a domain
// configured, rather than silently falling back to a same-domain opaque
// origin (which broke TinyMCE - it creates its own nested iframe for
// editing, and sandbox restrictions propagate to force that nested iframe
// opaque too, which TinyMCE's own code can't work around).
$sandboxDomain = rtrim($CFG['assess2-sandbox-domain'] ?? '', '/');

if (empty($CFG['assess2-sandboxed']) || $sandboxDomain === '') {
  // ===== legacy direct-render path (feature flag off, or no sandbox domain configured) =====
  $placeinhead = '<script type="text/javascript">var APIbase = "'.$GLOBALS['basesiteurl'].'/assess2/";';
  $placeinhead .= 'var inTreeReader = ' . ($inTreeReader ? 1 : 0) . ';';
  $placeinhead .= '</script>';
  $placeinhead .= '<link rel="stylesheet" type="text/css" href="'.$staticroot.'/assess2/vue/css/style.css?v=CIlteuka" />';
  $placeinhead .= '<link rel="stylesheet" type="text/css" href="'.$staticroot.'/assess2/print.css?v='.$lastvueupdate.'" media="print">';
  $placeinhead .= '<script src="'.$staticroot.'/mathquill/mathquill.min.js?v=070726" type="text/javascript"></script>';
  $placeinhead .= '<script src="'.$staticroot.'/javascript/assess2_min.js?v='.$lastvueupdate.'" type="text/javascript"></script>';
  $placeinhead .= '<link rel="stylesheet" type="text/css" href="'.$staticroot.'/mathquill/mathquill-basic.css?v=070726">
    <link rel="stylesheet" type="text/css" href="'.$staticroot.'/mathquill/mqeditor.css?v=020226">';
  if ($isltilimited || $inTreeReader) {
    $placeinhead .= '<script>var exiturl = "";</script>';
  } else if ($isdiag) {
    $placeinhead .= '<script>var exiturl = "'.$GLOBALS['basesiteurl'].'/diag/index.php?id='.$diagid.'";</script>';
  } else {
    $placeinhead .= '<script>var exiturl = "'.$GLOBALS['basesiteurl'].'/course/course.php?cid='.$cid.'";</script>';
  }
  $nologo = true;
  $useeditor = "noinit";
  $pagetitle = _('Assessment');
  require_once '../header.php';

  if ((!$isltilimited || $_SESSION['ltirole']!='learner') && !$inTreeReader && !$isdiag) {
    echo "<div class=breadcrumb>";
    if ((!isset($usernameinheader) || $usernameinheader==false) && $userfullname != ' ') {
      echo '<span class="floatright hideinmobile">';
      echo "<span id=\"myname\">".Sanitize::encodeStringForDisplay($userfullname)."</span> ";
      echo '</span>';
    }
    if ($isltilimited) {
      echo "$breadcrumbbase ", _('Assessment'), "</div>";
    } else {
      echo $breadcrumbbase . ' <a href="../course/course.php?cid='.$cid.'">';
      echo Sanitize::encodeStringForDisplay($coursename);
      echo '</a> &gt; ', _('Assessment'), '</div>';
    }
  }
  ?>
  <noscript>
    <strong>We're sorry but <?php echo $installname; ?> doesn't work properly without JavaScript enabled. Please enable it to continue.</strong>
  </noscript>
  <div id="app"></div>

  <script defer="defer" type="module" src="<?php echo $staticroot;?>/assess2/vue/js/index.js?v=CLW46Eey"></script>
  <script defer="defer" nomodule src="<?php echo $staticroot;?>/assess2/vue/js/index-legacy.js?v=D_Xt8ZcT"></script>

  <?php
  $placeinfooter = '<div id="ehdd" class="ehdd" style="display:none;">
    <span id="ehddtext"></span>
    <span onclick="showeh(curehdd);" style="cursor:pointer;">'._('[more..]').'</span>
  </div>
  <div id="eh" class="eh"></div>';
  require_once '../footer.php';
  return;
}

// ===== sandboxed wrapper path (feature flag on, sandbox domain configured) =====
// This page never renders question content directly - it hosts a sandboxed
// iframe (assess2/index_frame.php) that does, and proxies that frame's API
// calls through to the real endpoints using this page's own CSRF token,
// which the frame never has access to. See javascript/sandboxproxy.js and
// assess2/vue-src/src/sandboxRpc.js.
//
// Shares $CFG['assess2-sandboxed']/$CFG['assess2-sandbox-domain'] with
// gbviewassess.php (see config.php's comment on that flag) rather than
// having its own - both pages became sandboxed together as one migration.
$frameQs = 'cid='.$cid.'&aid='.$aid;
// Told to the frame explicitly (as a bare origin, no path) rather than
// having it derive its own wrapper-facing postMessage target from
// $_SERVER['HTTP_HOST'] - the frame is served from a different domain, so
// that self-derivation would compute the frame's own host, not this
// wrapper's.
if (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS']=='on') {
  $wrapUrlmode = 'https://';
} else if (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && $_SERVER['HTTP_X_FORWARDED_PROTO']=='https') {
  $wrapUrlmode = 'https://';
} else {
  $wrapUrlmode = 'http://';
}
$wrapperOrigin = $wrapUrlmode . Sanitize::domainNameWithPort($_SERVER['HTTP_HOST']);
$frameQs .= '&wraporigin='.Sanitize::encodeUrlParam($wrapperOrigin);

$frameSrc = $sandboxDomain . $imasroot . '/assess2/index_frame.php?' . $frameQs;
// allow-same-origin is only safe here because $sandboxDomain is a real,
// different-origin domain (required above) - the frame's "own origin" it
// grants access to is never this wrapper's.
$sandboxAttrs = 'allow-scripts allow-forms allow-top-navigation-by-user-activation allow-popups allow-downloads allow-same-origin';

$nologo = true;
$pagetitle = _('Assessment');
// this page is pure chrome around the iframe - the frame does all
// question/math rendering, so the wrapper doesn't need MathJax/ASCIIsvg
$skipMathRendering = true;
require_once '../header.php';

if ((!$isltilimited || $_SESSION['ltirole']!='learner') && !$inTreeReader && !$isdiag) {
  echo "<div class=breadcrumb>";
  if ((!isset($usernameinheader) || $usernameinheader==false) && $userfullname != ' ') {
    echo '<span class="floatright hideinmobile">';
    echo "<span id=\"myname\">".Sanitize::encodeStringForDisplay($userfullname)."</span> ";
    echo '</span>';
  }
  if ($isltilimited) {
    echo "$breadcrumbbase ", _('Assessment'), "</div>";
  } else {
    echo $breadcrumbbase . ' <a href="../course/course.php?cid='.$cid.'">';
    echo Sanitize::encodeStringForDisplay($coursename);
    echo '</a> &gt; ', _('Assessment'), '</div>';
  }
}
?>
<noscript>
  <strong>We're sorry but <?php echo $installname; ?> doesn't work properly without JavaScript enabled. Please enable it to continue.</strong>
</noscript>
<iframe id="playerframe" title="<?php echo _('Assessment'); ?>"
  sandbox="<?php echo $sandboxAttrs; ?>"
  style="width:100%; border:0;"
  src="<?php echo Sanitize::encodeStringForDisplay($frameSrc); ?>"
></iframe>

<?php
// Rendered here, outside the iframe: position:fixed inside the iframe would
// pin to the iframe's own box, not the real browser viewport, so this
// mirrors the timer's own .sticky behavior (see Timer.vue) using the same
// bridge pattern as gbviewassess's floating Save button - hidden until the
// frame actually has an active timed section to report.
?>
<div id="floatingTimerWrap" class="plain" style="display:none; position:fixed; top:0; right:0; padding:5px; z-index:10; background-color:#fff; border:1px solid #ccc; cursor:pointer;">
  <button type="button" id="floatingTimerBtn" class="plain" style="background:none; border:none; cursor:pointer;"></button>
</div>

<script src="<?php echo $staticroot;?>/javascript/sandboxproxy.js?v=1"></script>
<script>
(function() {
  var apibase = <?php echo json_encode($GLOBALS['basesiteurl'].'/assess2/'); ?>;
  var exitUrl = <?php echo ($isltilimited || $inTreeReader) ? '""' : ($isdiag ? json_encode($GLOBALS['basesiteurl'].'/diag/index.php?id='.$diagid) : json_encode($GLOBALS['basesiteurl'].'/course/course.php?cid='.$cid)); ?>;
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
  var navigateMap = {
    exit: function() { return exitUrl; },
    viewscored: function(params) {
      var uid = parseInt(params.uid, 10) || 0;
      return apibase + 'gbviewassess.php?cid=<?php echo $cid; ?>&aid=<?php echo $aid; ?>&uid=' + uid;
    }
  };
  var playerframe = document.getElementById('playerframe');
  var floatingTimerWrap = document.getElementById('floatingTimerWrap');
  var floatingTimerBtn = document.getElementById('floatingTimerBtn');
  floatingTimerBtn.addEventListener('click', function() {
    triggerSandboxAction(playerframe, 'timertoggle');
  });
  var modalUrlPrefixes = [
    apibase + '../admin/ltiuserprefs.php?'
  ];
  initSandboxProxy(playerframe, endpointMap, navigateMap, null, {
    timer: function(data) {
      if (!data.timeString) {
        floatingTimerWrap.style.display = 'none';
        return;
      }
      floatingTimerWrap.style.display = '';
      floatingTimerBtn.textContent = data.open ? data.timeString : <?php echo json_encode(_('Timer')); ?>;
      floatingTimerBtn.style.color = data.isWarning ? '#c00' : '';
    }
  }, modalUrlPrefixes);
})();
</script>

<?php
$placeinfooter = '<div id="ehdd" class="ehdd" style="display:none;">
  <span id="ehddtext"></span>
  <span onclick="showeh(curehdd);" style="cursor:pointer;">'._('[more..]').'</span>
</div>
<div id="eh" class="eh"></div>';
require_once '../footer.php';
