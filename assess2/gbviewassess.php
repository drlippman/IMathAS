<?php
// IMathAS: Assess2 gradebook details page
// (c) 2019 David Lippman

$init_csrfp_scope = 'question';
require_once '../init.php';
if (empty($_GET['cid']) || empty($_GET['aid'])) {
  echo 'Error - need to specify course ID and assessment ID in URL';
  exit;
}
if (!isset($teacherid) && !isset($tutorid) && !isset($studentid)) {
  echo 'Error - you do not have access to this course';
  exit;
}
$cid = Sanitize::onlyInt($_GET['cid']);
$aid = Sanitize::onlyInt($_GET['aid']);
$uid = Sanitize::onlyInt($_GET['uid'] ?? 0);
$stu = Sanitize::onlyInt($_GET['stu'] ?? 0);

$from = $_GET['from'] ?? '';
if ($from=='isolate') {
  $exitUrl =  $GLOBALS['basesiteurl'] . "/course/isolateassessgrade.php?stu=$stu&cid=$cid&aid=$aid";
} else if ($from=='gisolate') {
  $exitUrl = $GLOBALS['basesiteurl'] . "/course/isolateassessbygroup.php?stu=$stu&cid=$cid&aid=$aid";
} else if ($from=='stugrp') {
  $exitUrl = $GLOBALS['basesiteurl'] . "/course/managestugrps.php?cid=$cid&aid=$aid";
} else if ($from=='gbtesting') {
  $exitUrl = $GLOBALS['basesiteurl'] . "/course/gb-testing.php?stu=$stu&cid=$cid";
} else {
  $exitUrl = $GLOBALS['basesiteurl'] . "/course/gradebook.php?stu=$stu&cid=$cid";
}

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
  $placeinhead = '<script type="text/javascript">var APIbase = "'.$GLOBALS['basesiteurl'].'/assess2/";</script>';
  $placeinhead .= '<link rel="stylesheet" type="text/css" href="'.$staticroot.'/assess2/vue/css/style.css?v=DeWoS0st" />';
  $placeinhead .= '<link rel="stylesheet" type="text/css" href="'.$staticroot.'/assess2/print.css?v='.$lastvueupdate.'" media="print">';
  $placeinhead .= '<script src="'.$staticroot.'/mathquill/mathquill.min.js?v=070726" type="text/javascript"></script>';
  $placeinhead .= '<script src="'.$staticroot.'/javascript/assess2_min.js?v='.$lastvueupdate.'" type="text/javascript"></script>';
  $placeinhead .= '<script src="'.$staticroot.'/javascript/rubric_min.js?v=101025" type="text/javascript"></script>';
  $placeinhead .= '<script src="'.$staticroot.'/javascript/gb-scoretools.js?v=022325" type="text/javascript"></script>';
  $placeinhead .= '<link rel="stylesheet" type="text/css" href="'.$staticroot.'/mathquill/mathquill-basic.css?v=070726">
    <link rel="stylesheet" type="text/css" href="'.$staticroot.'/mathquill/mqeditor.css?v=020226">';
  if ($isltilimited || $inTreeReader) {
    $placeinhead .= '<script>var exiturl = "";</script>';
  } else {
    $placeinhead .= '<script>var exiturl = "' . $exitUrl . '";</script>';
  }
  $nologo = true;
  $useeditor = "noinit";
  $pagetitle = _('Assessment Detail');
  require_once '../header.php';

  if ((!$isltilimited || $_SESSION['ltirole']!='learner') && !$inTreeReader && !$isdiag) {
    echo "<div class=breadcrumb>";
    if ($isltilimited) {
      echo "$breadcrumbbase ";
    } else {
      echo $breadcrumbbase . ' <a href="'.$imasroot.'/course/course.php?cid='.$cid.'">';
      echo Sanitize::encodeStringForDisplay($coursename);
      echo '</a> &gt; ';
    }
    if ($stu>0) {
      echo "<a href=\"$imasroot/course/gradebook.php?stu=0&cid=$cid\">"._('Gradebook')."</a> ";
      echo "&gt; <a href=\"$imasroot/course/gradebook.php?stu=$stu&cid=$cid\">"._('Student Detail')."</a> &gt; ";
    } else if ($from=="isolate") {
      echo " <a href=\"$imasroot/course/gradebook.php?stu=0&cid=$cid\">"._('Gradebook')."</a> ";
      echo "&gt; <a href=\"$imasroot/course/isolateassessgrade.php?cid=$cid&aid=$aid\">"._('View Scores')."</a> &gt; ";
    } else if ($from=="gisolate") {
      echo "<a href=\"$imasroot/course/gradebook.php?stu=0&cid=$cid\">"._('Gradebook')."</a> ";
      echo "&gt; <a href=\"$imasroot/course/isolateassessbygroup.php?cid=$cid&aid=$aid\">"._('View Group Scores')."</a> &gt; ";
    } else if ($from=='stugrp') {
      echo "<a href=\"$imasroot/course/managestugrps.php?cid=$cid&aid=$aid\">"._('Student Groups')."</a> &gt; ";
    } else if ($from=='gbtesting') {
      echo "<a href=\"$imasroot/course/gb-testing.php?stu=0&cid=$cid\">"._('Diagnostic Gradebook')."</a> &gt; ";
    } else {
      echo "<a href=\"$imasroot/course/gradebook.php?stu=0&cid=$cid\">"._('Gradebook')."</a> &gt; ";
    }
    echo _('Assessment Detail');
    echo '</div>';
  }
  ?>
  <noscript>
    <strong>We're sorry but <?php echo $installname; ?> doesn't work properly without JavaScript enabled. Please enable it to continue.</strong>
  </noscript>
  <div id="app"></div>

  <script defer="defer" type="module" src="<?php echo $staticroot;?>/assess2/vue/js/gbviewassess.js?v=DJWH8IlD"></script>
  <script defer="defer" nomodule src="<?php echo $staticroot;?>/assess2/vue/js/gbviewassess-legacy.js?v=CvkvSzJz"></script>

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
// iframe (assess2/gbviewassess_frame.php) that does, and proxies that
// frame's API calls through to the real endpoints using this page's own
// CSRF token, which the frame never has access to. See
// javascript/sandboxproxy.js and assess2/vue-src/src/sandboxRpc.js.
//
// The frame is loaded from $CFG['assess2-sandbox-domain'] and given
// allow-same-origin: since its origin is genuinely different from this
// page's (not an opaque one forced by the sandbox attribute alone),
// same-origin access to *itself* is harmless - it still can't reach this
// page's DOM/cookies/CSRF token, while gaining working localStorage/cookies
// for its own preferences (e.g. MathJax's accessibility settings) and,
// importantly, letting TinyMCE's own nested editing iframe work normally
// (an opaque origin here would force that nested iframe opaque too, which
// TinyMCE's own code can't work around). Requires that domain be set up to
// serve the same codebase and share the session cookie (i.e. be a
// subdomain covered by the existing session cookie's Domain scope) -
// that's a deployment prerequisite, not something this code can enforce.
$frameQs = 'cid='.$cid.'&aid='.$aid;
if ($stu > 0) { $frameQs .= '&stu='.$stu; }
if ($uid > 0) { $frameQs .= '&uid='.$uid; }
if ($from !== '') { $frameQs .= '&from='.Sanitize::encodeUrlParam($from); }
// Told to the frame explicitly (as a bare origin, no path) rather than
// having it derive its own wrapper-facing postMessage target from
// $_SERVER['HTTP_HOST'] - once the frame can be loaded from a different
// domain, that self-derivation would compute the frame's own host, not
// this wrapper's.
if (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS']=='on') {
  $wrapUrlmode = 'https://';
} else if (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && $_SERVER['HTTP_X_FORWARDED_PROTO']=='https') {
  $wrapUrlmode = 'https://';
} else {
  $wrapUrlmode = 'http://';
}
$wrapperOrigin = $wrapUrlmode . Sanitize::domainNameWithPort($_SERVER['HTTP_HOST']);
$frameQs .= '&wraporigin='.Sanitize::encodeUrlParam($wrapperOrigin);

$frameSrc = $sandboxDomain . $imasroot . '/assess2/gbviewassess_frame.php?' . $frameQs;
$sandboxAttrs = 'allow-scripts allow-forms allow-top-navigation-by-user-activation allow-popups allow-downloads allow-same-origin';

$nologo = true;
$pagetitle = _('Assessment Detail');
// this page is pure chrome around the iframe - the frame does all
// question/math rendering, so the wrapper doesn't need MathJax/ASCIIsvg
$skipMathRendering = true;
require_once '../header.php';

if ((!$isltilimited || $_SESSION['ltirole']!='learner') && !$inTreeReader && !$isdiag) {
  echo "<div class=breadcrumb>";
  if ($isltilimited) {
    echo "$breadcrumbbase ";
  } else {
    echo $breadcrumbbase . ' <a href="'.$imasroot.'/course/course.php?cid='.$cid.'">';
    echo Sanitize::encodeStringForDisplay($coursename);
    echo '</a> &gt; ';
  }
  if ($stu>0) {
    echo "<a href=\"$imasroot/course/gradebook.php?stu=0&cid=$cid\">"._('Gradebook')."</a> ";
    echo "&gt; <a href=\"$imasroot/course/gradebook.php?stu=$stu&cid=$cid\">"._('Student Detail')."</a> &gt; ";
  } else if ($from=="isolate") {
    echo " <a href=\"$imasroot/course/gradebook.php?stu=0&cid=$cid\">"._('Gradebook')."</a> ";
    echo "&gt; <a href=\"$imasroot/course/isolateassessgrade.php?cid=$cid&aid=$aid\">"._('View Scores')."</a> &gt; ";
  } else if ($from=="gisolate") {
    echo "<a href=\"$imasroot/course/gradebook.php?stu=0&cid=$cid\">"._('Gradebook')."</a> ";
    echo "&gt; <a href=\"$imasroot/course/isolateassessbygroup.php?cid=$cid&aid=$aid\">"._('View Group Scores')."</a> &gt; ";
  } else if ($from=='stugrp') {
    echo "<a href=\"$imasroot/course/managestugrps.php?cid=$cid&aid=$aid\">"._('Student Groups')."</a> &gt; ";
  } else if ($from=='gbtesting') {
    echo "<a href=\"$imasroot/course/gb-testing.php?stu=0&cid=$cid\">"._('Diagnostic Gradebook')."</a> &gt; ";
  } else {
    echo "<a href=\"$imasroot/course/gradebook.php?stu=0&cid=$cid\">"._('Gradebook')."</a> &gt; ";
  }
  echo _('Assessment Detail');
  echo '</div>';
}
?>
<noscript>
  <strong>We're sorry but <?php echo $installname; ?> doesn't work properly without JavaScript enabled. Please enable it to continue.</strong>
</noscript>
<iframe id="playerframe" title="<?php echo _('Assessment Detail'); ?>"
  sandbox="<?php echo $sandboxAttrs; ?>"
  style="width:100%; border:0;"
  src="<?php echo Sanitize::encodeStringForDisplay($frameSrc); ?>"
></iframe>

<?php
// Rendered here, outside the iframe, rather than inside the sandboxed
// content: position:fixed inside the iframe would pin to the iframe's own
// box, not the real browser viewport. State (canEdit/canSubmit/savedMsg)
// and the click action are bridged via postMessage - see
// sandboxBroadcastState/onSandboxTrigger in sandboxRpc.js and the
// initSandboxProxy(..., onStateMap) call below.
?>
<div id="floatingSaveWrap" class="floatrightbutton" style="display:none; position:fixed; right:10px; bottom:10px; z-index:10; text-align:center;">
  <div id="floatingSaveMsg" class="noticetext"></div>
  <button type="button" id="floatingSaveBtn" class="primary"><?php echo _('Save Changes'); ?></button>
</div>

<script src="<?php echo $staticroot;?>/javascript/sandboxproxy.js?v=1"></script>
<script>
(function() {
  var apibase = <?php echo json_encode($GLOBALS['basesiteurl'].'/assess2/'); ?>;
  var exitUrl = <?php echo ($isltilimited || $inTreeReader) ? '""' : json_encode($exitUrl); ?>;
  var cid = <?php echo json_encode((string)$cid); ?>;
  var aid = <?php echo json_encode((string)$aid); ?>;
  var uid = <?php echo json_encode((string)$uid); ?>;
  var fromQs = <?php echo json_encode($from !== '' ? '&from=' . Sanitize::encodeUrlParam($from) : ''); ?>;
  var endpointMap = {
    gbloadassess: apibase + 'gbloadassess.php',
    gbloadassessver: apibase + 'gbloadassessver.php',
    gbloadtexts: apibase + 'gbloadtexts.php',
    gbloadquestionver: apibase + 'gbloadquestionver.php',
    gbsave: apibase + 'gbsave.php',
    gbsetlast: apibase + 'gbsetlast.php',
    gbclearattempt: apibase + 'gbclearattempt.php',
    endassess: apibase + 'endassess.php'
  };
  var navigateMap = {
    exit: function() { return exitUrl; },
    redeemlatepass: function() {
      return apibase + '../course/redeemlatepass.php?cid=' + cid + '&aid=' + aid;
    },
    exception: function() {
      return apibase + '../course/exception.php?cid=' + cid + '&aid=' + aid + '&uid=' + uid + '&from=gb';
    },
    nextstu: function(params) {
      var nextuid = parseInt(params.uid, 10) || 0;
      var url = 'gbviewassess.php?cid=' + cid + '&aid=' + aid + '&uid=' + nextuid;
      if (/^\w+$/.test(params.from || '')) {
        url += '&from=' + params.from;
      }
      return url;
    }
  };
  var playerframe = document.getElementById('playerframe');
  var floatingSaveWrap = document.getElementById('floatingSaveWrap');
  var floatingSaveMsg = document.getElementById('floatingSaveMsg');
  var floatingSaveBtn = document.getElementById('floatingSaveBtn');
  floatingSaveBtn.addEventListener('click', function() {
    triggerSandboxAction(playerframe, 'quicksave');
  });
  var modalUrlPrefixes = [
    apibase + '../course/sendmsgmodal.php?',
    apibase + '../course/exception.php?'
  ];
  initSandboxProxy(document.getElementById('playerframe'), endpointMap, navigateMap, /^gvaf\d+$/, {
    floatingSave: function(data) {
      floatingSaveWrap.style.display = data.canEdit ? '' : 'none';
      floatingSaveBtn.disabled = !data.canSubmit;
      // data.savedMsg is already the localized display text (from the
      // frame's own $t()-translated computed), not a raw status key
      floatingSaveMsg.textContent = data.savedMsg || '';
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
