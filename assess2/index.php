<?php
// IMathAS: Main launch page for assess2 assessment player
// (c) 2019 David Lippman

$init_csrfp_scope = 'question';
require_once '../init.php';
$cid = Sanitize::onlyInt($_GET['cid'] ?? 0);
$aid = Sanitize::onlyInt($_GET['aid'] ?? 0);
if ($cid <= 0 || $aid <= 0) {
  echoSimplePage(_('Error - need to specify course ID and assessment ID in URL'), _('Error'));
  exit;
}
if (!isset($teacherid) && !isset($tutorid) && !isset($studentid) && !isset($instrPreviewId)) { // loaded by a NON-teacher
  echoSimplePage("You are not enrolled in this course.  Please return to the <a href=\"../index.php\">Home Page</a> and enroll.", _('Error'));
  exit;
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

$placeinhead = '<script type="text/javascript">var APIbase = "'.$GLOBALS['basesiteurl'].'/assess2/";';
$placeinhead .= 'var inTreeReader = ' . ($inTreeReader ? 1 : 0) . ';';
$placeinhead .= '</script>';
$placeinhead .= '<link rel="stylesheet" type="text/css" href="'.$staticroot.'/assess2/vue/css/style.css?v=CiSlEfnm" />';
$placeinhead .= '<link rel="stylesheet" type="text/css" href="'.$staticroot.'/assess2/print.css?v='.$lastvueupdate.'" media="print">';
$placeinhead .= '<script src="'.$staticroot.'/mathquill/mathquill.min.js?v=070726" type="text/javascript"></script>';
$placeinhead .= '<script src="'.$staticroot.'/javascript/assess2_min.js?v='.$lastvueupdate.'" type="text/javascript"></script>';
$placeinhead .= '<link rel="stylesheet" type="text/css" href="'.$staticroot.'/mathquill/mathquill-basic.css?v=112226">
  <link rel="stylesheet" type="text/css" href="'.$staticroot.'/mathquill/mqeditor.css?v='.$lastvueupdate.'">';
if ($isltilimited || $inTreeReader) {
  $placeinhead .= '<script>var exiturl = "";</script>';
} else if ($isdiag) {
  $placeinhead .= '<script>var exiturl = "'.$GLOBALS['basesiteurl'].'/diag/index.php?id='.$diagid.'";</script>';
} else {
  $placeinhead .= '<script>var exiturl = "'.$GLOBALS['basesiteurl'].'/course/course.php?cid='.$cid.'";</script>';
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
        echo '<a href="../msgs/newmsglist.php?cid=0" class="noticetext" target="_blank">', sprintf(_('New Messages (%d)'), Sanitize::onlyFloat($msgcnt)), '</a> ';
      }
    }
    echo "<span id=\"myname\">".Sanitize::encodeStringForDisplay($userfullname)."</span> ";
    echo '</span>';
  }
  if ($isltilimited) {
    echo "$breadcrumbbase ", _('Assessment'),"</div>";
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

<?php
$isOldChrome = false;

if (preg_match('/Chrome\/(\d+)/', $_SERVER['HTTP_USER_AGENT'] ?? '', $matches)) {
    $chromeVersion = (int)$matches[1];
    $isOldChrome = $chromeVersion < 105;
}
if ($isOldChrome) {
  echo '<script defer="defer" src="'.$staticroot.'/assess2/vue/js/index-legacy.js?v=D1sUFdsY"></script>';
} else {
?>
<script defer="defer" type="module" src="<?php echo $staticroot;?>/assess2/vue/js/index.js?v=B7DBvpG8"></script>
<script defer="defer" nomodule src="<?php echo $staticroot;?>/assess2/vue/js/index-legacy.js?v=D1sUFdsY"></script>
<?php
}
$placeinfooter = '<div id="ehdd" class="ehdd" style="display:none;">
  <span id="ehddtext"></span>
  <span onclick="showeh(curehdd);" style="cursor:pointer;">'._('[more..]').'</span>
</div>
<div id="eh" class="eh"></div>';
require_once '../footer.php';
