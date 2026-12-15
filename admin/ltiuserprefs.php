<?php
//IMathAS:  User preference editing for LTI users

// public mode (standalone/basic assessment): no login, so prefs are kept in the
// embedq2userprefs cookie, set via javascript, rather than in the database
$publicmode = !empty($_GET['public']);
if ($publicmode) {
	$init_skip_csrfp = true;
	require_once '../init_without_validate.php';
} else {
	require_once '../init.php';
}
require_once '../includes/userprefs.php';
$action = "ltiuserprefs.php?";
if ($publicmode) {
	$action .= "public=1";
	// populate form from existing cookie
	$prefdefaults = array('mathdisp' => 6, 'graphdisp' => 1, 'drawentry' => 1, 'useed' => 1, 'useeqed' => 1, 'livepreview' => 1);
	$prefcookie = array();
	if (!empty($_COOKIE["embedq2userprefs"])) {
		$prefcookie = json_decode($_COOKIE["embedq2userprefs"], true);
		if (!is_array($prefcookie)) {
			$prefcookie = array();
		}
	}
	$_SESSION['userprefs'] = array();
	foreach ($prefdefaults as $key => $def) {
		$_SESSION['userprefs'][$key] = isset($prefcookie[$key])
			? filter_var($prefcookie[$key], FILTER_SANITIZE_NUMBER_INT) : $def;
	}
} else {
	$action .= "cid=".Sanitize::courseId($cid);
}
if (isset($_GET['greybox'])) {
	$flexwidth = true;
	$nologo = true;
	$action .= "&greybox=true";
	$greybox = true;
} else {
	$greybox = false;
}
$placeinhead = "<script type=\"text/javascript\" src=\"$staticroot/javascript/jstz_min.js?v=121426\" ></script>";
require_once '../header.php';

if (!$publicmode && isset($_POST['mathdisp'])) {
	storeUserPrefs();
	echo '<p>'._('Preferences saved. Your new preferences will go into effect when you visit a new page or reload the current page.').'</p>';
	if ($greybox) {
		echo '<input type="button" onclick="parent.GB_hide()" value="'._('Done').'" />';
	}
} else {
	echo '<div id="headerforms" class="pagetitle"><h1>'._('User Preferences').'</h1></div>';
	if ($publicmode) {
		$path = 'path=' . ($imasroot == '' ? '/' : $imasroot);
		$secure = ($_SERVER['HTTP_HOST'] == 'localhost') ? '' : '; Secure; SameSite=None;';
		echo '<form id="pageform" onsubmit="savepref(); return false;">';
		showUserPrefsForm(true);
		echo '<div class=submit><input type=submit class="primary" value="'._('Update Info').'"></div>';
		echo '</form>';
		echo '<div id="savenote" aria-live="polite"></div>';
		echo '<div id="donebtn" style="display:none"><button type="button" onclick="parent.GB_hide()">'._('Done').'</div>';
		echo '<script>
		function savepref() {
			var selects = document.getElementById("pageform").getElementsByTagName("select");
			var prefs = {};
			for (var i=0; i<selects.length; i++) {
				prefs[selects[i].id] = selects[i].value;
			}
			var date = new Date();
			date.setFullYear(date.getFullYear() + 10);
			document.cookie = "embedq2userprefs=" + encodeURIComponent(JSON.stringify(prefs))
				+ "; expires=" + date.toUTCString() + "; ' . $path . $secure . '";
			document.getElementById("savenote").innerText = ' . json_encode(_('Preferences saved. Your new preferences will go into effect when you visit a new page or reload the current page.')) . ';';
		if ($greybox) {
			echo '$("#donebtn").show();$("#pageform").hide();parent.$("#GB_footer button.primary").hide();';
		}
		echo '}
		function doSubmit() { savepref();}
		</script>';
	} else {
		echo "<form id=\"pageform\" enctype=\"multipart/form-data\" method=post action=\"$action\">\n";
		showUserPrefsForm();
		echo "<div class=submit><input type=submit class=\"primary\" value='Update Info'></div>\n";
		echo "</form>\n";
		echo '<script>function doSubmit() { document.getElementById("pageform").submit(); parent.$("#GB_footer button.primary").hide();}</script>';
	}
}

require_once '../footer.php';
?>
