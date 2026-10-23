<?php
//IMathAS:  User preference editing for LTI users

require_once '../init.php';
require_once '../includes/userprefs.php';
$action = "ltiuserprefs.php?cid=".Sanitize::courseId($cid);
if (isset($_GET['greybox'])) {
	$flexwidth = true; 
	$nologo = true;
	$action .= "&greybox=true";
	$greybox = true;
} else {
	$greybox = false;
}
$placeinhead = "<script type=\"text/javascript\" src=\"$staticroot/javascript/jstz_min.js?v=102226\" ></script>";
require_once '../header.php';

if (isset($_POST['mathdisp'])) {
	storeUserPrefs();
	echo '<p>'._('Preferences saved. Your new preferences will go into effect when you visit a new page or reload the current page.').'</p>';
	if ($greybox) {
		// posts to the GB modal host rather than calling parent.GB_hide()
		// directly - this page can be cross-origin from its opener (e.g.
		// Launch.vue/LtiMenu.vue on assess2-sandboxed) - see general.js
		echo '<input type="button" onclick="parent.postMessage(\'imathas-gb-hide\',\'*\')" value="'._('Done').'" />';
	}
} else {
	echo '<div id="headerforms" class="pagetitle"><h1>'._('User Preferences').'</h1></div>';
	echo "<form id=\"pageform\" enctype=\"multipart/form-data\" method=post action=\"$action\">\n";
	showUserPrefsForm();
	echo "<div class=submit><input type=submit value='Update Info'></div>\n";
	echo "</form>\n";
    // the GB_footer primary button (labeled "Update Info" - see the GB_show
    // calls in Launch.vue/LtiMenu.vue that open this page) invokes doSubmit()
    // via postMessage rather than calling contentWindow.doSubmit() directly,
    // since this page can be cross-origin from its opener - see general.js
    echo '<script>
    function doSubmit() { document.getElementById("pageform").submit(); parent.postMessage("imathas-gb-footer-primary-hide", "*"); }
    window.addEventListener("message", function(e) {
        if (e.source === window.parent && e.data && e.data.type === "imathas-gb-invoke" && e.data.func === "doSubmit") {
            doSubmit();
        }
    });
    </script>';
}

require_once '../footer.php';
?>
