<?php
// IMathAS: gradeallq2.php sandboxed wrapper - chrome only (breadcrumb, mode/
// version/section-filter/jump-to-student navigation). Required from
// gradeallq2.php (not requested directly), so it shares that file's already-
// computed $cid/$aid/$qid/$ver/$page/$secfilter/$aname/$canedit/$curqloc/
// $submitby/$sections/etc. Hosts a sandboxed iframe (gradeallq2_frame.php)
// for the actual question content/scoring form, and proxies its save calls
// through to this page's own ?update=true handler (above, in gradeallq2.php)
// using this page's own CSRF token, which the frame never has access to.
// See javascript/sandboxproxy.js and the general.js sandbox bridge
// functions (the vanilla-JS equivalent of assess2/vue-src/src/sandboxRpc.js,
// used here since this page has no build step).

// jump-to-student needs a full reload of both this chrome and the frame
// (its links/curqloc would go stale otherwise), so - like the other nav
// controls here - it stays native chrome rather than being bridged from the
// frame.
$stulist = array();
if ($page!=-1) {
	$qarr = array(':courseid'=>$cid, ':assessmentid'=>$aid);
	$query = "SELECT imas_users.LastName,imas_users.FirstName FROM imas_users,imas_assessment_records,imas_students ";
	$query .= "WHERE imas_assessment_records.userid=imas_users.id AND imas_students.userid=imas_users.id AND imas_students.courseid=:courseid AND imas_assessment_records.assessmentid=:assessmentid ";
	if ($hidelocked) {
		$query .= "AND imas_students.locked=0 ";
	}
	if ($submitby == 'by_assessment') {
		$query .= "AND (imas_assessment_records.status & 64)=64 ";
	}
	if ($secfilter != -1) {
		$query .= "AND imas_students.section=:section ";
		$qarr[':section'] = $secfilter;
	}
	$query .= "ORDER BY imas_users.LastName,imas_users.FirstName";
	$stm = $DBH->prepare($query);
	$stm->execute($qarr);
	while ($row = $stm->fetch(PDO::FETCH_NUM)) {
		$stulist[] = $row[0].', '.$row[1];
	}
}

$address = $GLOBALS['basesiteurl'] . "/course/gradeallq2.php?";
$address .= Sanitize::generateQueryStringFromMap(array('stu'=>$stu, 'cid'=>$cid, 'gbmode'=>$gbmode, 'aid'=>$aid, 'qid'=>$qid, 'ver'=>$ver));
$placeinhead = "<script type=\"text/javascript\">";
$placeinhead .= 'function jumptostu() { ';
$placeinhead .= '       var stun = document.getElementById("stusel").value; ';
$placeinhead .= "       var toopen = '$address&page=' + stun;\n";
$placeinhead .= "  	window.location = toopen; \n";
$placeinhead .= "}\n";
$placeinhead .= 'function chgsecfilter() {
	var sec = document.getElementById("secfiltersel").value;
	var toopen = "'.Sanitize::encodeStringForJavascript($address).'&secfilter=" + encodeURIComponent(sec);
	window.location = toopen;
	}';
$placeinhead .= '</script>';

$_SESSION['coursetheme'] = $coursetheme;
$skipMathRendering = true; // pure chrome - the frame does all question/math rendering
$pagetitle = _('Grading a Question');
require_once "../header.php";
echo "<div class=breadcrumb>$breadcrumbbase <a href=\"course.php?cid=".Sanitize::courseId($_GET['cid'])."\">".Sanitize::encodeStringForDisplay($coursename)."</a> ";
echo "&gt; <a href=\"gradebook.php?stu=0&cid=$cid\">Gradebook</a> ";
echo "&gt; <a href=\"gb-itemanalysis2.php?stu=" . Sanitize::encodeUrlParam($stu) . "&cid=$cid&aid=" . Sanitize::onlyInt($aid) . "\">Item Analysis</a> ";
echo "&gt; Grading a Question</div>";
echo "<div id=\"headergradeallq\" class=\"pagetitle\"><h1>";
echo sprintf(_('Grading Question %s in %s'), $curqloc, Sanitize::encodeStringForDisplay($aname));
echo "</h1></div>";

echo '<div class="cpmid">';
$qsmap = ['stu'=>$stu, 'gbmode'=>$gbmode, 'cid'=>$cid, 'aid'=>$aid, 'qid'=>$qid, 'page'=>$page, 'ver'=>$ver];
if ($page==-1) {
	$qsmap['page'] = 0;
	echo "<a href=\"gradeallq2.php?" . Sanitize::encodeStringForDisplay(Sanitize::generateQueryStringFromMap($qsmap)) . "\">Grade one student at a time</a> (Do not use for group assignments)";
} else {
	$qsmap['page'] = -1;
	echo "<a href=\"gradeallq2.php?" . Sanitize::encodeStringForDisplay(Sanitize::generateQueryStringFromMap($qsmap)) . "\">Grade all students at once</a>";
}
$qsmap['page'] = $page;
echo '<br/>';
if ($ver=='scored') {
	echo "<b>Showing Scored Attempts.</b>  ";
	$qsmap['ver'] = 'last';
	echo "<a href=\"gradeallq2.php?" . Sanitize::encodeStringForDisplay(Sanitize::generateQueryStringFromMap($qsmap)) . "\">Show Last Attempts.</a> ";
	$qsmap['ver'] = 'all';
	echo "<a href=\"gradeallq2.php?" . Sanitize::encodeStringForDisplay(Sanitize::generateQueryStringFromMap($qsmap)) . "\">Show All Attempts.</a> ";
} else if ($ver=='last') {
	$qsmap['ver'] = 'scored';
	echo "<a href=\"gradeallq2.php?" . Sanitize::encodeStringForDisplay(Sanitize::generateQueryStringFromMap($qsmap)) . "\">Show Scored Attempts.</a> ";
	echo "<b>Showing Last Attempts.</b>  ";
	$qsmap['ver'] = 'all';
	echo "<a href=\"gradeallq2.php?" . Sanitize::encodeStringForDisplay(Sanitize::generateQueryStringFromMap($qsmap)) . "\">Show All Attempts.</a> ";
} else {
	$qsmap['ver'] = 'scored';
	echo "<a href=\"gradeallq2.php?" . Sanitize::encodeStringForDisplay(Sanitize::generateQueryStringFromMap($qsmap)) . "\">Show Scored Attempts.</a>  ";
	$qsmap['ver'] = 'last';
	echo "<a href=\"gradeallq2.php?" . Sanitize::encodeStringForDisplay(Sanitize::generateQueryStringFromMap($qsmap)) . "\">Show Last Attempts.</a> ";
	echo "<b>Showing All Attempts.</b>  ";
}
if ($submitby == 'by_assessment') {
	echo 'Note: Only submitted attempts will show here.';
}
if (count($sections)>1) {
	echo '<br/>';
	echo _('Limit to section').': ';
	writeHtmlSelect('secfiltersel', $sections, $sections, $secfilter, _('All'), '-1', 'onchange="chgsecfilter()"');
}
if ($page!=-1) {
	echo '<br/><p>'._('Jump to').' <select id="stusel" onchange="jumptostu()" aria-label="Jump to student">';
	foreach ($stulist as $i=>$st) {
		echo '<option value="'.$i.'" ';
		if ($i==$page) {echo 'selected="selected"';}
		echo '>'.Sanitize::encodeStringForDisplay($st).'</option>';
	}
	echo '</select> ';
	echo sprintf('Grading %d of %d', $page+1, count($stulist));
	echo '</p>';
}
echo '</div>';

$frameQs = Sanitize::generateQueryStringFromMap(array(
	'stu'=>$stu, 'gbmode'=>$gbmode, 'cid'=>$cid, 'aid'=>$aid, 'qid'=>$qid,
	'ver'=>$ver, 'page'=>$page, 'secfilter'=>$secfilter,
	// so the frame knows whether $page is the last student, for the "Save
	// Changes [and Next Student]" label and the islaststu hidden field -
	// computed here already for the jump-to-student dropdown, so passed
	// through rather than having the frame run the same query again
	'stucount'=>count($stulist)
));

if (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS']=='on') {
	$wrapUrlmode = 'https://';
} else if (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && $_SERVER['HTTP_X_FORWARDED_PROTO']=='https') {
	$wrapUrlmode = 'https://';
} else {
	$wrapUrlmode = 'http://';
}
$wrapperOrigin = $wrapUrlmode . Sanitize::domainNameWithPort($_SERVER['HTTP_HOST']);
$frameQs .= '&wraporigin='.Sanitize::encodeUrlParam($wrapperOrigin);
?>
<iframe id="playerframe" title="<?php echo _('Grading a Question'); ?>"
  sandbox="allow-scripts allow-forms allow-top-navigation-by-user-activation allow-popups allow-downloads"
  style="width:100%; border:0;"
  src="<?php echo Sanitize::encodeStringForDisplay('gradeallq2_frame.php?' . $frameQs); ?>"
></iframe>

<?php
// Rendered here, outside the iframe, same reasoning as gbviewassess's
// floating Save button: position:fixed inside the iframe pins to the
// iframe's own box, not the real browser viewport. $page/$canedit are
// static per page load and already known here (same server-side
// computation the frame independently re-runs), so unlike gbviewassess this
// doesn't need a state broadcast just to decide visibility - only the
// Saving/Saved/error text is dynamic and comes from the frame via
// sandboxBroadcastState('quicksave', ...).
if ($page==-1 && $canedit) {
?>
<style type="text/css">
.fixedbottomright {position: fixed; right: 10px; bottom: 10px; z-index:10;}
</style>
<div class="fixedbottomright" id="quicksavewrap" style="display:none;">
  <button type="button" id="quicksavebtn"><?php echo _('Quick Save'); ?></button><br/>
  <span class="noticetext" id="quicksavenotice">&nbsp;</span>
</div>
<?php } ?>

<script src="<?php echo $staticroot;?>/javascript/sandboxproxy.js?v=1"></script>
<script>
(function() {
  var wrapperUrl = 'gradeallq2.php';
  var endpointMap = {
    'update': { url: wrapperUrl, dataType: 'text' },
    'formsubmit': { url: wrapperUrl, dataType: 'text', navigateOnSuccess: true }
  };
  var playerframe = document.getElementById('playerframe');
  var quicksaveWrap = document.getElementById('quicksavewrap');
  var quicksaveBtn = document.getElementById('quicksavebtn');
  var quicksaveNotice = document.getElementById('quicksavenotice');
  if (quicksaveWrap) {
    // stays hidden until the frame document has actually loaded, rather
    // than appearing immediately before there's anything rendered to save
    playerframe.addEventListener('load', function() {
      quicksaveWrap.style.display = '';
    });
  }
  if (quicksaveBtn) {
    quicksaveBtn.addEventListener('click', function() {
      triggerSandboxAction(playerframe, 'quicksave');
    });
  }
  initSandboxProxy(playerframe, endpointMap, {}, /^gaqf\d+$/, {
    quicksave: function(data) {
      if (!quicksaveNotice) { return; }
      quicksaveNotice.textContent = data.text || ' ';
    }
  });
})();
</script>
<?php
// no $placeinfooter here - the #ehdd/#eh equation-help-tooltip markup that
// pattern usually adds has nothing to manage it in this page (pure chrome,
// no math/equations render here; that's all in the frame, which does load
// the JS - eqntips.js/assess2_min.js - that controls it)
require_once "../footer.php";
