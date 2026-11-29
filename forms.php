<?php
//IMathAS:  Basic forms
//(c) 2006 David Lippman
require_once "includes/newusercommon.php";
if (!isset($_GET['action'])) { exit; }
if ($_GET['action']!="newuser" && $_GET['action']!="resetpw" && $_GET['action']!="lookupusername" && $_GET['action']!="googlelink") {
	require_once "init.php";
} else {
	$init_session_start = true;
	require_once "init_without_validate.php";
	if (isset($CFG['CPS']['theme'])) {
		$defaultcoursetheme = $CFG['CPS']['theme'][0];
	} else if (!isset($defaultcoursetheme)) {
		$defaultcoursetheme = "default.css";
	}
	$coursetheme = $defaultcoursetheme;
}

//Look to see if a hook file is defined, and include if it is
if (isset($CFG['hooks']['forms'])) {
	require_once $CFG['hooks']['forms'];
}

require_once "includes/htmlutil.php";

if (isset($_GET['greybox'])) {
	$gb = '&greybox=true';
	$flexwidth = true;
	$nologo = true;
	$noskipnavlink = true;
} else {
	$gb = '';
}
$placeinhead = '<script type="text/javascript" src="'.$staticroot.'/javascript/jquery.validate.min.js?v=122917"></script><script type="text/javascript" src="'.$staticroot.'/javascript/jquery.validate.a11y.js?v=1"></script>';
if (isset($CFG['locale'])) {
	$placeinhead .= '<script type="text/javascript" src="'.$staticroot.'/javascript/jqvalidatei18n/messages_'.substr($CFG['locale'],0,2).'.min.js"></script>';
}
if ($_GET['action']=='chguserinfo') {
	$placeinhead .= "<script type=\"text/javascript\" src=\"$staticroot/javascript/jstz_min.js?v=102226\" ></script>";
}
switch($_GET['action']) {
	case "newuser":
		$pagetitle = _('New Student Signup');
		break;
	case "googlelink":
		$pagetitle = _('Sign in with Google');
		break;
	case "forcechgpwd":
	case "chgpwd":
		$pagetitle = _('Change Your Password');
		break;
	case "chguserinfo":
		$pagetitle = _('User Profile');
		break;
	case "addpasskey":
		$pagetitle = _('Add Passkey');
		break;
	case "enroll":
		$pagetitle = _('Enroll in a Course');
		break;
	case "unenroll":
		$pagetitle = _('Unenroll');
		break;
	case "resetpw":
		$pagetitle = _('Reset Password');
		break;
	case "lookupusername":
		$pagetitle = _('Lookup Username');
		break;
	case "forumwidgetsettings":
		$pagetitle = _('Forum Widget Settings');
		break;
	case "adminmfanotice":
		$pagetitle = _('Two-Factor Authentication Required');
		break;
}
require_once "header.php";
switch($_GET['action']) {
	case "newuser":
		if ($gb == '') {
			echo "<div class=breadcrumb><a href=\"index.php\">Home</a> &gt; ",_('New Student Signup'),"</div>\n";
		}
		echo '<div id="headerforms" class="pagetitle"><h1>',_('New Student Signup'),'</h1></div>';
		require_once __DIR__ . '/includes/googleoauth.php';
		$googlePending = GoogleOAuthManager::getPendingProfile();
		if ($googlePending) {
			echo '<p>'._('You signed in with Google. Finish creating your account below - your name and email have been filled in for you.')."</p>\n";
		}
		echo "<form id=\"newuserform\" aria-labelledby=\"headerforms\" class=limitaftervalidate method=post action=\"actions.php?action=newuser$gb\">\n";
        echo "<span class=form><label for=\"SID\">$longloginprompt:</label></span> <input class=\"form pii-username\" type=\"text\" size=12 id=SID name=SID><BR class=\"form\">\n";
		echo "<span class=\"form\"><label for=\"pw1\">",_('Choose a password:'),"</label>",getPasswordHintHtml(),"</span><input class=\"form\" type=\"password\" size=20 id=pw1 name=pw1><BR class=\"form\">\n";
		echo "<span class=\"form\"><label for=\"pw2\">",_('Confirm password:'),"</label></span> <input class=\"form\" type=\"password\" size=20 id=pw2 name=pw2><BR class=\"form\">\n";
		echo "<span class=\"form\"><label for=\"firstname\">",_('Enter First Name:'),"</label></span> <input class=\"form pii-first-name\" type=\"text\" size=20 id=firstname name=firstname autocomplete=\"given-name\" value=\"".($googlePending ? Sanitize::encodeStringForDisplay($googlePending['given_name']) : '')."\"><BR class=\"form\">\n";
		echo "<span class=\"form\"><label for=\"lastname\">",_('Enter Last Name:'),"</label></span> <input class=\"form pii-last-name\" type=\"text\" size=20 id=lastname name=lastname autocomplete=\"family-name\" value=\"".($googlePending ? Sanitize::encodeStringForDisplay($googlePending['family_name']) : '')."\"><BR class=\"form\">\n";
		echo "<span class=\"form\"><label for=\"email\">",_('Enter E-mail address:'),"</label></span>  <input class=\"form pii-email\" type=\"text\" size=60 id=email name=email autocomplete=\"email\" value=\"".($googlePending ? Sanitize::encodeStringForDisplay($googlePending['email']) : '')."\"><BR class=\"form\">\n";
		if ($googlePending) {
			echo '<input type="hidden" name="fromGoogle" value="'.Sanitize::encodeStringForDisplay($googlePending['linktoken']).'">'."\n";
		}
		echo "<span class=form>",_('Notifications:'),"</span><span class=formright><label><input type=checkbox id=msgnot name=msgnot checked=\"checked\" /> ",_('Notify me by email when I receive a new message:'),"</label></span><BR class=form>\n";
        if (isset($CFG['GEN']['COPPA'])) {
			echo "<span class=form><label for=\"over13\">",_('I am 13 years old or older'),"</label></span><span class=formright><input type=checkbox name=over13 id=over13 onchange=\"toggleOver13()\"></span><br class=form />\n";
        }
        if (isset($studentTOS)) {
			echo "<span class=form><label for=\"agree\">",_('I have read and agree to the Terms of Use (below)'),"</label></span><span class=formright><input type=checkbox name=agree id=agree></span><br class=form />\n";
		} else if (isset($CFG['GEN']['TOSpage'])) {
			$t1=_('Terms of Use');
			$ta=sprintf("<a href=\"#\" onclick=\"GB_show('%s','".$CFG['GEN']['TOSpage']."',700,500);return false;\">%s</a>",$t1,$t1);
			$tf=_('I have read and agree to the %s');
			$t2=sprintf($tf,$ta);
			echo "<span class=form><label for=\"agree\">".$t2."</label></span><span class=formright><input type=checkbox name=agree id=agree></span><br class=form />\n";
		}

        $extrarequired = [];
        $requiredrules = [];
        if (isset($studentTOS) || isset($CFG['GEN']['TOSpage'])) {
            $extrarequired[] = 'agree';
        }
        if (isset($CFG['GEN']['COPPA'])) {
            $extrarequired[] = 'courseid';
            $requiredrules['courseid'] = '{depends: function(element) {return !document.getElementById("over13").checked}}';
        }
		showNewUserValidation('newuserform', $extrarequired, $requiredrules);

		if (!$emailconfirmation) {
            $doselfenroll = false;
            if (isset($CFG['GEN']['COPPA'])) {
                $fullopt = 'style="display:none;';
            }
			$stm = $DBH->query("SELECT id,name FROM imas_courses WHERE istemplate > 0 AND (istemplate&4)=4 AND available<4 ORDER BY name");
			$row = $stm->fetch(PDO::FETCH_NUM);
			if ($row !== false) {
                $doselfenroll = true;
                if (isset($CFG['GEN']['COPPA'])) {
                    echo '<p class="fullopt" style="display:none">';
                } else {
                    echo '<p>';
                }
				echo '<label for="courseselect">',_('Select the course you\'d like to enroll in'),'</label><br/>';
				echo '<select id="courseselect" name="courseselect" onchange="courseselectupdate(this);">';
				echo '<option value="0" selected="selected">',_('My teacher gave me a course ID (enter below)'),'</option>';
				echo '<optgroup label="Self-study courses">';
				do {
					echo '<option value="'.Sanitize::encodeStringForDisplay($row[0]).'">'.Sanitize::encodeStringForDisplay($row[1]).'</option>';
				} while ($row = $stm->fetch(PDO::FETCH_NUM));
				echo '</optgroup>';
                echo '</select></p>';
                if (isset($CFG['GEN']['COPPA'])) {
                    echo '<p class="limitedopt">'._('Enter the course ID and Key provided by your teacher below').'</p>';
                }
				echo '<div id="courseinfo">';
				echo '<script type="text/javascript"> function courseselectupdate(el) { var c = document.getElementById("courseinfo"); var c2 = document.getElementById("selfenrollwarn"); ';
				echo 'if (el.value==0) {c.style.display="";c2.textContent="";} else {c.style.display="none";c2.textContent=c2.getAttribute("data-msg");}}</script>';
			} else {
                if (isset($CFG['GEN']['COPPA'])) {
                    echo '<p class="fullopt" style="display:none">';
                } else {
                    echo '<p>';
                }
                echo _('If you already know your course ID, you can enter it now.  Otherwise, leave this blank and you can enroll later.'),'</p>';
                if (isset($CFG['GEN']['COPPA'])) {
                    echo '<p class="limitedopt">'._('Enter the course ID and Key provided by your teacher below').'</p>';
                }
            }
            if (isset($CFG['GEN']['COPPA'])) {
                echo '<script type="text/javascript">
                function toggleOver13() {
                    var chked = document.getElementById("over13").checked;
                    $(".fullopt").toggle(chked);
                    $(".limitedopt").toggle(!chked);
                }</script>';
            }

			echo '<span class="form"><label for="courseid">',_('Course ID'),':</label></span><input class="form" type="text" size="20" name="courseid" id="courseid"/><br class="form"/>';
			echo '<span class="form"><label for="ekey">',_('Enrollment Key'),':</label></span><input class="form" type="text" size="20" name="ekey" id="ekey"/><br class="form"/>';
			if ($doselfenroll) {
				echo '</div>';
				echo '<div id="selfenrollwarn" class="noticetext" role="status" data-msg="',Sanitize::encodeStringForDisplay(_('Warning: You have selected a non-credit self-study course. '));
				echo Sanitize::encodeStringForDisplay(sprintf(_('If you are using %s with an instructor-led course, this is NOT what you want; nothing you do in the self-study course will be viewable by your instructor or count towards your course.  For an instructor-led course, you need to enter the course ID and key provided by your instructor.'),$installname));
				echo '"></div>';
			}
		}
		$_SESSION['challenge'] = bin2hex(random_bytes(16));
        $_SESSION['newuserstart'] = time();
		echo '<input type=hidden name=challenge value="'.Sanitize::encodeStringForDisplay($_SESSION['challenge']).'"/>';
		echo '<span class="sr-only"><label aria-hidden=true">Do not fill this out <input name=hval tabindex="-1"></label></span>';
		echo "<div class=submit><input type=submit value='",_('Sign Up'),"'></div>\n";
		echo "</form>\n";
		if (isset($studentTOS)) {
			require_once $studentTOS;
		}
		break;
	case "googlelink":
		require_once __DIR__ . '/includes/googleoauth.php';
		$googlePending = GoogleOAuthManager::getPendingProfile();
		if ($googlePending === null) {
			header('Location: ' . $imasroot . '/index.php');
			exit;
		}
		$googleMgr = new GoogleOAuthManager($CFG['GOOGLE']['client_id'] ?? '', $CFG['GOOGLE']['client_secret'] ?? '', $GLOBALS['basesiteurl'] . '/googlecallback.php');
		$matchingUsernames = $googleMgr->findUsernamesByEmail($googlePending['email']);

		echo "<div class=breadcrumb><a href=\"index.php\">Home</a> &gt; ",_('Sign in with Google'),"</div>\n";
		echo '<div id="headerforms" class="pagetitle"><h1>',_('Sign in with Google'),'</h1></div>';
		echo '<p>'.sprintf(_('We don\'t have a "Sign in with Google" connection yet for %s.'), '<b>'.Sanitize::encodeStringForDisplay($googlePending['email']).'</b>').'</p>';

		if (count($matchingUsernames) > 0) {
			echo '<p>'._('The following existing username(s) use this email address:').'</p><ul>';
			foreach ($matchingUsernames as $mu) {
				echo '<li>'.Sanitize::encodeStringForDisplay($mu).'</li>';
			}
			echo '</ul>';
		} else {
			echo '<p>'._('No existing accounts use this email address.').'</p><ul>';
		}
		echo '<p class="noticetext">'._('Note: any account using any email can be connected to Sign in with Google, but only one account can be connected.').'</p>';
			
		echo '<p>'._('To connect your "Sign in with Google" with an existing account, log in below to connect it:').'</p>';
		$_SESSION['challenge'] = bin2hex(random_bytes(16));
		echo '<form method="post" action="'.$GLOBALS['basesiteurl'].'/index.php">';
		echo '<span class=form><label for="glusername">'.$loginprompt.':</label></span> <input class=form type="text" size=15 id=glusername name=username autocomplete="username"><br class=form>';
		echo '<span class=form><label for="glpassword">'._('Password:').'</label></span> <input class=form type="password" size=15 id=glpassword name=password><br class=form>';
		echo '<input type=hidden id=gltzoffset name=tzoffset value="">';
		echo '<input type=hidden id=gltzname name=tzname value="">';
		echo '<input type=hidden name=challenge value="'.Sanitize::encodeStringForDisplay($_SESSION['challenge']).'">';
		echo '<input type=hidden name=googlelinktoken value="'.Sanitize::encodeStringForDisplay($googlePending['linktoken']).'">';
		echo '<div class=submit><input type=submit value="'._('Log In and Connect').'"></div>';
		echo '</form>';
		echo '<script type="text/javascript" src="'.$staticroot.'/javascript/jstz_min.js?v=102226"></script>';
		echo '<script type="text/javascript">
		$(function() {
			var thedate = new Date();
			document.getElementById("gltzoffset").value = thedate.getTimezoneOffset();
			var tz = jstz.determine();
			document.getElementById("gltzname").value = tz.name();
		});
		</script>';
		

		echo '<p>'._('If you do not have an existing account, you can create a new one:').'</p>';
		echo '<p><a href="forms.php?action=newuser">'._('Sign up as a new student').'</a></p>';
		echo '<p><a href="newinstructor.php">'._('Request a new instructor account').'</a></p>';
		break;
	case "forcechgpwd":
	case "chgpwd":
        $stm = $DBH->prepare("SELECT mfa FROM imas_users WHERE id=:id");
		$stm->execute(array(':id'=>$userid));
        $mfa = $stm->fetchColumn(0);

		if ($gb == '' && $_GET['action']!='forcechgpwd') {
			echo "<div class=breadcrumb><a href=\"index.php\">Home</a> &gt; ",_('Change Password'),"</div>\n";
		}
		echo '<div id="headerforms" class="pagetitle"><h1>',_('Change Your Password'),'</h1></div>';
		if ($_GET['action']=='forcechgpwd') {
			echo '<p>'._('To ensure the security of your account, we are requiring a password change. Please select a new password.').'</p>';
			echo "<form id=\"pageform\" class=limitaftervalidate method=post action=\"actions.php?action=forcechgpwd$gb\">\n";
		} else {
			echo "<form id=\"pageform\" class=limitaftervalidate method=post action=\"actions.php?action=chgpwd$gb\">\n";
		}
		echo "<span class=form><label for=\"oldpw\">",_('Enter old password'),":</label></span> <input class=form type=password id=oldpw name=oldpw size=40 /> <BR class=form>\n";
        if ($mfa !== '') {
            echo "<span class=form><label for=\"mfa\">",_('Enter 2-factor Authentication code'),":</label></span> <input class=form type=text id=mfa name=mfa size=10 /> <BR class=form>\n";
        }
		echo "<span class=form><label for=\"pw1\">",_('Enter new password'),":</label>",getPasswordHintHtml(),"</span>  <input class=form type=password id=pw1 name=pw1 size=40> <BR class=form>\n";
		echo "<span class=form><label for=\"pw2\">",_('Verify new password'),":</label></span>  <input class=form type=password id=pw2 name=pw2 size=40> <BR class=form>\n";

		showNewUserValidation("pageform",array("oldpw"));

		echo "<div class=submit><input type=submit value=",_('Submit'),"></div>";
		echo "</form>\n";
		break;
	case "chguserinfo":
		$stm = $DBH->prepare("SELECT * FROM imas_users WHERE id=:id");
		$stm->execute(array(':id'=>$userid));
		$line = $stm->fetch(PDO::FETCH_ASSOC);
		if ($myrights < 75 && substr($line['email'],0,7)==='BOUNCED') {
			$line['email'] = '';
        }
        $mfatype = 0;
        if ($line['mfa'] !== '') {
            $mfadata = json_decode($line['mfa'], true);
            if (!empty($mfadata['mfatype']) && $mfadata['mfatype'] == 'admin') {
                $mfatype = 1;
            } else {
                $mfatype = 2;
            }
        }
        echo '<script type="text/javascript">
            function togglechgpw(el) {
                document.getElementById("pwinfo").style.display=el.checked?"":"none"; 
                el.setAttribute("aria-expanded", el.checked);
                if (checked) {
                    $("#pwinfo").focus();
                }
            } 
            function togglechgmfa(el) { 
                if (document.getElementById("mfainfo")) {
                    $("#mfainfo").toggle(el.value>0);
                    el.setAttribute("aria-expanded", el.value>0);
                    if (el.value > 0) {
                        $("#mfainfo").focus();
                    }
                }
            }
            var oldemail = "'.Sanitize::encodeStringForJavascript($line['email']).'";
            $(function () {
                $("#dochgpw,#email,#dochgmfa").on("input change keydown paste", function() {
                    var needchk = $("#dochgpw").prop("checked") ||
                        $("#email").val() != oldemail ||
                        ($("#dochgmfa").val() < '.$mfatype.');
                    if (needchk && !$("#seccheck").is(":visible")) {
                      $("#infolive").html("'._('The changes you are making require additional security verification. Re-enter your password later in the form.').'");
                    } else if (!needchk) {
                      $("#infolive").html("");
                    }
                    $("#seccheck").toggle(needchk);
                    $("#oldpw,#oldmfa").prop("required", needchk);
                });
            });
            function cleartrustedmfa(el) {
                $.post("actions.php", {action:"cleartrustedmfa"})
                 .done(function(msg) { if (msg == "OK") { $(el).replaceWith("'._('Cleared').'");}});
            }
			// Passkey management
            $(function() {
                $(".deletePasskeyBtn").click(function() {
                    if (confirm("'._('Are you sure you want to delete this passkey?').'")) {
                        var passkeyId = $(this).data("passkey-id");
                        deletePasskey(passkeyId);
                    }
                });
            });

            function deletePasskey(passkeyId) {
                $.post("actions.php", {
                    action: "deletePasskey",
                    passkeyId: passkeyId
                })
                .done(function(response) {
                    var data = (typeof response === "string") ? JSON.parse(response) : response;
                    if (data.success) {
                        alert("'._('Passkey deleted successfully').'");
                        location.reload();
                    } else {
                        alert("'._('Error deleting passkey').':" + data.error);
                    }
                })
                .fail(function() {
                    alert("'._('Error deleting passkey').'");
                });
            }

            // Google account management
            $(function() {
                $("#disconnectGoogleBtn").click(function() {
                    if (confirm("'._('Are you sure you want to disconnect your Google account?').'")) {
                        $.post("actions.php", {action: "disconnectGoogle"})
                         .done(function(response) {
                             var data = (typeof response === "string") ? JSON.parse(response) : response;
                             if (data.success) {
                                 location.reload();
                             } else {
                                 alert("'._('Error disconnecting Google account').'");
                             }
                         })
                         .fail(function() {
                             alert("'._('Error disconnecting Google account').'");
                         });
                    }
                });
            });

        </script><style>details .formright { width: 480px;}</style>';
		if ($gb == '') {
			echo "<div class=breadcrumb><a href=\"index.php\">Home</a> &gt; ",_('Modify User Profile'),"</div>\n";
		}
		echo '<div id="headerforms" class="pagetitle"><h1>',_('User Profile'),'</h1></div>';

		//call hook, if defined
		if (function_exists('chguserinfoExtras')) {
			chguserinfoExtras($userid, $myrights, $groupid);
		}

		echo "<form id=\"pageform\" class=limitaftervalidate enctype=\"multipart/form-data\" method=post action=\"actions.php?action=chguserinfo$gb\">\n";
		echo '<fieldset id="userinfoprofile"><legend>',_('Profile Settings'),'</legend>';
        echo '<div id="infolive" aria-live="polite" class="sr-only"></div>';
		echo "<span class=form><label for=\"firstname\">",_('Enter First Name'),":</label></span> <input class=\"form pii-first-name\" type=text size=20 id=firstname name=firstname autocomplete=\"given-name\" value=\"".Sanitize::encodeStringForDisplay($line['FirstName'])."\" /><br class=\"form\" />\n";
		echo "<span class=form><label for=\"lastname\">",_('Enter Last Name'),":</label></span> <input class=\"form pii-first-name\" type=text size=20 id=lastname name=lastname autocomplete=\"family-name\" value=\"".Sanitize::encodeStringForDisplay($line['LastName'])."\"><BR class=form>\n";
		if ($myrights>10 && $groupid>0) {
			$stm = $DBH->prepare("SELECT name FROM imas_groups WHERE id=:id");
			$stm->execute(array(':id'=>$groupid));
			$r = $stm->fetch(PDO::FETCH_NUM);
			echo '<span class="form">'._('Group').':</span><span class="formright">'.Sanitize::encodeStringForDisplay($r[0]).'</span><br class="form"/>';
		}
		echo '<span class="form">',_('Password'),'</span> ';
        echo '<span class="formright"><label><input type="checkbox" name="dochgpw" id="dochgpw" onclick="togglechgpw(this)" aria-controls="pwinfo" aria-expanded="false"/> ',_('Change Password?'),'</span><br class="form" />';
		echo '<div style="display:none" id="pwinfo" tabindex="-1">';
		echo "<span class=form><label for=\"pw1\">",_('Enter new password:'),"</label>",getPasswordHintHtml(),"</span>  <input class=form type=password id=pw1 name=pw1 size=40> <BR class=form>\n";
		echo "<span class=form><label for=\"pw2\">",_('Verify new password:'),"</label></span>  <input class=form type=password id=pw2 name=pw2 size=40> <BR class=form>\n";
        echo '</div>';
        echo '<span class=form><label for="dochgmfa">'._('2-factor Authentication').'</label></span>';
        echo '<span class="formright"><select name="dochgmfa" id="dochgmfa" onchange="togglechgmfa(this)" ';
        if ($line['mfa']=='') {
            echo 'aria-controls="mfainfo" aria-expanded=false ';
        }
        echo '/> ';
        echo '<option value=0 '.($mfatype == 0 ? 'selected':'').'>'._('Disable').'</option>';
        if ($line['rights'] > 74) {
            echo '<option value=1 '.($mfatype == 1 ? 'selected':'').'>'._('Enable for admin actions').'</option>';
            echo '<option value=2 '.($mfatype == 2 ? 'selected':'').'>'._('Enable for login and admin actions').'</option>';
        } else {
            echo '<option value=2 '.($mfatype == 2 ? 'selected':'').'>'._('Enable').'</option>';
        }
        echo '</select></span><br class="form" />';
				
        if ($line['mfa']=='') {
            require_once 'includes/GoogleAuthenticator.php';
            $MFA = new GoogleAuthenticator();
            $mfasecret = $MFA->createSecret();
            $mfaurl = $MFA->getOtpauthUrl($installname.':'.$line['SID'], $mfasecret, $installname);
            echo '<div style="display:none" id="mfainfo" tabindex="-1">';
            echo '<script type="text/javascript" src="javascript/jquery.qrcode.min.js"></script>';
            echo '<script type="text/javascript">$(function(){$("#mfaqrcode").qrcode({width:128,height:128,text:"'.Sanitize::encodeStringForJavascript($mfaurl).'"})});</script>';
            echo '<input type=hidden name=mfasecret value="'.Sanitize::encodeStringForDisplay($mfasecret).'" />';
            echo '<span class=form>Instructions:</span><span class=formright>To enable 2-factor authentication, you will need an app compatible with Google Authenticator. <a href="https://authy.com/download/">Authy</a> is recommended. ';
            echo 'Using the app, scan the QR code below, or manually enter the key code. Once it is set up, enter the token code provided in the box.</span><BR class=form>';
            echo '<span class=form>QR Code:</span><span class=formright><span id="mfaqrcode"></span></span><br class=form>';
            echo '<span class=form>Key Code:</span><span class=formright>'.Sanitize::encodeStringForDisplay($mfasecret).'</span><br class=form>';
            echo "<span class=form><label for=\"mfaverify\">Enter token code from app:</label></span> <input class=form id=mfaverify name=mfaverify size=8> <br class=form>\n";
            echo '</div>';
        } else {
            if (!empty($mfadata['trusted']) || !empty($mfadata['logintrusted'])) {
                echo '<span class=form>'._('2-factor authentication trusted devices').':</span><span class=formright>';
                echo '<a href="#" onclick="cleartrustedmfa(this)">'._('Clear trusted devices').'</a></span><br class=form>';
            }
        }

		// Passkey Management
		if (!empty($CFG['allow_passkeys'])) {
			require_once __DIR__ . '/includes/passkey.php';
			$rpId = parse_url($GLOBALS['basesiteurl'], PHP_URL_HOST);
			$passkeyMgr = new PasskeyManager($rpId, isset($installname) ? $installname : 'IMathAS');
			$userPasskeys = $passkeyMgr->getUserPasskeys($userid);
			
			echo '<span class=form><label for="passkeySection">'._('Passkeys').'</label></span>';
			echo '<span class="formright">';
			if (!empty($userPasskeys)) {
				echo '<p>'._('You have registered ').' ' . count($userPasskeys) . ' passkey(s):</p>';
				echo '<div style="margin-left: 20px;">';
				foreach ($userPasskeys as $pk) {
					$addedOn = tzdate('M j, Y', strtotime($pk['created_at']));
					echo '<div style="margin-bottom: 10px;">';
					echo '<span>' . _('Added') . ' ' . htmlspecialchars($addedOn) . '</span>';
					echo ' <button type="button" class="deletePasskeyBtn" data-passkey-id="' . intval($pk['id']) . '" style="padding: 2px 8px;">Delete</button>';
					echo '</div>';
				}
				echo '</div>';
			} else {
				echo '<p>'._('No passkeys registered yet.').'</p>';
			}
			echo '<a href="forms.php?action=addpasskey' . $gb . '" target="_blank">' . _('Add Passkey') . '</a>';
			echo '</span><br class=form>';
		}

		// Google account management
		if (!empty($CFG['allow_google_login'])) {
			require_once __DIR__ . '/includes/googleoauth.php';
			$googleMgr = new GoogleOAuthManager($CFG['GOOGLE']['client_id'] ?? '', $CFG['GOOGLE']['client_secret'] ?? '', $GLOBALS['basesiteurl'] . '/googlecallback.php');
			$linkedGoogle = $googleMgr->getLinkedAccount($userid);

			echo '<span class=form><label for="googleSection">'._('Sign in with Google').'</label></span>';
			echo '<span class="formright">';
			if (!empty($_GET['googlelinked'])) {
				echo '<p class="noticetext">'._('Your Google account has been connected.').'</p>';
			} else if (!empty($_GET['googlelinkerror'])) {
				echo '<p class="noticetext">'.Sanitize::encodeStringForDisplay($_GET['googlelinkerror']).'</p>';
			}
			if ($linkedGoogle) {
				echo '<p>'.sprintf(_('Connected to %s'), '<span class="pii-email">'.Sanitize::encodeStringForDisplay($linkedGoogle['google_email']).'</span>').'</p>';
				echo '<button type="button" id="disconnectGoogleBtn">'._('Disconnect').'</button>';
			} else {
				echo '<p>'._('Not connected. To connect a Google account, sign out and use "Sign in with Google" on the login page.').'</p>';
			}
			echo '</span><br class=form>';
		}

		echo "<span class=form><label for=\"email\">",_('Enter E-mail address:'),"</label></span>  <input class=\"form pii-email\" type=text size=60 id=email name=email autocomplete=\"email\" value=\"".Sanitize::emailAddress($line['email'])."\"><BR class=form>\n";
        
        echo '<div style="display:none" id="seccheck">';
        echo '<p class="noticetext">'._('The changes you are making require additional security verification.').'</p>';
        echo "<span class=form><label for=\"oldpw\">",_('Enter current password:'),"</label></span> <input class=form type=password id=oldpw name=oldpw size=40 /> <BR class=form>\n";
        if ($line['mfa'] != '') {
            echo "<span class=form><label for=\"oldmfa\">",_('Enter 2-factor Authentication code:'),"</label></span> <input class=form type=text id=oldmfa name=oldmfa size=10 /> <BR class=form>\n";
        }
        echo '</div>';

		echo "<span class=form>",_('Notifications:'),"</span><span class=formright><label><input type=checkbox id=msgnot name=msgnot ";

        //echo "<span class=form><label for=\"msgnot\">",_('Notify me by email when I receive a new message:'),"</label></span><span class=formright><input type=checkbox id=msgnot name=msgnot ";
		if ($line['msgnotify']==1) {echo "checked=1";}
		echo " /> ",_('Notify me by email when I receive a new message:'),"</label></span><BR class=form>\n";


		if (isset($CFG['FCM']) && isset($CFG['FCM']['webApiKey'])) {
			echo '<div id=fcmwrap style="display:none">';
			echo '<span class=form>'._('Push notifications:').'</span><span class=formright>';
			echo '<a href="'.$imasroot.'/admin/FCMsetup.php">'.('Setup push notifications on this device').'</a></span><br class=form>';
			echo '</div>';
			echo '<script>$(function() {
					if ("serviceWorker" in navigator && "PushManager" in window && "Notification" in window) {
						$("#fcmwrap").show();
					}
				});</script>';
		}

		echo "<span class=form><label for=\"stupic\">",_('Picture:'),"</label></span>";
		echo "<span class=\"formright\">";
		if ($line['hasuserimg']==1) {
			if(isset($GLOBALS['CFG']['GEN']['AWSforcoursefiles']) && $GLOBALS['CFG']['GEN']['AWSforcoursefiles'] == true) {
				echo "<img class=\"pii-image\" src=\"{$urlmode}{$GLOBALS['AWSbucket']}.s3.amazonaws.com/cfiles/userimg_$userid.jpg\" alt=\"User picture\"/> <input type=\"checkbox\" name=\"removepic\" id=removepic value=\"1\" /> <label for=removepic>Remove</label> ";
			} else {
				$curdir = rtrim(dirname(__FILE__), '/\\');
				$galleryPath = "$curdir/course/files/";
				echo "<img class=\"pii-image\" src=\"$imasroot/course/files/userimg_$userid.jpg\" alt=\"User picture\"/> <input type=\"checkbox\" name=\"removepic\" id=removepic value=\"1\" /> <label for=removepic>Remove</label> ";
			}
		} else {
			echo _("No Pic ");
		}
		echo '<br/><input type="file" name="stupic" id="stupic"/></span><br class="form" />';
		echo '<span class="form"><label for="perpage">',_('Messages/Posts per page:'),'</label></span>';
		echo '<span class="formright"><select name="perpage" id="perpage">';
		for ($i=10;$i<=100;$i+=10) {
			echo '<option value="'.$i.'" ';
			if ($i==$line['listperpage']) {echo 'selected="selected"';}
			echo '>'.$i.'</option>';
		}
		echo '</select></span><br class="form" />';

		$pagelayout = explode('|',$line['homelayout']);
		foreach($pagelayout as $k=>$v) {
			if ($v=='') {
				$pagelayout[$k] = array();
			} else {
				$pagelayout[$k] = explode(',',$v);
			}
		}
		$hpsets = '';
		if (!isset($CFG['GEN']['fixedhomelayout']) || !in_array(2,$CFG['GEN']['fixedhomelayout'])) {
			$hpsets .= '<input type="checkbox" name="homelayout10" id="homelayout10" ';
			if (in_array(10,$pagelayout[2])) {$hpsets .= 'checked="checked"';}
			$hpsets .=  ' /> <label for="homelayout10">'._('New messages widget').'</label><br/>';

			$hpsets .= '<input type="checkbox" name="homelayout11" id="homelayout11" ';
			if (in_array(11,$pagelayout[2])) {$hpsets .= 'checked="checked"';}
			$hpsets .= ' /> <label for="homelayout11">'._('New forum posts widget').'</label><br/>';
		}
		if (!isset($CFG['GEN']['fixedhomelayout']) || !in_array(3,$CFG['GEN']['fixedhomelayout'])) {

			$hpsets .= '<input type="checkbox" name="homelayout3-0" id="homelayout3-0" ';
			if (in_array(0,$pagelayout[3])) {$hpsets .= 'checked="checked"';}
			$hpsets .= ' /> <label for="homelayout3-0">'._('New messages notes on course list').'</label><br/>';

			$hpsets .= '<input type="checkbox" name="homelayout3-1" id="homelayout3-1" ';
			if (in_array(1,$pagelayout[3])) {$hpsets .= 'checked="checked"';}
			$hpsets .= ' /> <label for="homelayout3-1">'._('New posts notes on course list').'</label><br/>';
		}
		if ($hpsets != '') {
			echo '<span class="form">',_('Show on home page:'),'</span><span class="formright">';
			echo $hpsets;
			echo '</span><br class="form" />';

		}
		/*  moved to user prefs
		echo '<span class="form"><label for="theme">'._('Overwrite default course theme on all pages:').'</label></span><span class="formright">';
		echo '<select name="theme" id="theme">';
		echo '<option value="" '.($line['theme']==''?'selected':'').'>'._('Use course default theme').'</option>';
		if (isset($CFG['GEN']['stuthemes'])) {
			foreach ($CFG['GEN']['stuthemes'] as $k=>$v) {
				echo '<option value="'.$k.'" '.($line['theme']==$k?'selected':'').'>'._($v).'</option>';
			}
		} else {
			echo '<option value="highcontrast.css" '.($line['theme']=='highcontrast.css'?'selected':'').'>'._('High contrast, dark on light').'</option>';
			echo '<option value="highcontrast_dark.css" '.($line['theme']=='highcontrast_dark.css'?'selected':'').'>'._('High contrast, light on dark').'</option>';
		}
		echo '</select><br class="form" />';
		*/

		if (isset($CFG['GEN']['translatewidgetID'])) {
			echo '<span class="form">Attempt to translate pages into another language:</span>';
			echo '<span class="formright">';
			echo '<div id="google_translate_element"></div><script type="text/javascript">';
			echo ' function googleTranslateElementInit() {';
			echo '  new google.translate.TranslateElement({pageLanguage: "en", layout: google.translate.TranslateElement.InlineLayout.HORIZONTAL}, "google_translate_element");';
			echo ' }</script><script type="text/javascript" src="//translate.google.com/translate_a/element.js?cb=googleTranslateElementInit"></script>';
			echo '<br class="form"/>';
			unset($CFG['GEN']['translatewidgetID']);
		}
		echo '</fieldset>';

		//show accessibilty and display prefs form
		require_once "includes/userprefs.php";
		showUserPrefsForm();


		if ($myrights>19) {
			echo '<fieldset id="userinfoinstructor"><legend>',_('Instructor Options'),'</legend>';
            // removed 6/7/21
            //echo "<span class=form><label for=\"qrd\">",_('Make new questions private by default?<br/>(recommended for new users):'),"</label></span><span class=formright><input type=checkbox id=qrd name=qrd ";
			//if ($line['qrightsdef']==0) {echo "checked=1";}
			//echo " /></span><BR class=form>\n";
			if ($line['deflib']==0) {
				$lname = "Unassigned";
			} else {
				$stm = $DBH->prepare("SELECT name FROM imas_libraries WHERE id=:id");
				$stm->execute(array(':id'=>$line['deflib']));
				$lname = $stm->fetchColumn(0);
			}

			echo "<script type=\"text/javascript\">";
			echo "var curlibs = '{$line['deflib']}';";
			echo "function libselect() {";
			echo ' GB_show("'. _('Library Select') .'","'.$imasroot.'/course/libtree3.php?libtree=popup&mode=single&selectrights=1&libs="+curlibs,500);';
			echo "}";
			echo "function setlib(libs) {";
			echo "  document.getElementById(\"libs\").value = libs;";
			echo "  curlibs = libs;";
			echo "}";
			echo "function setlibnames(libn) {";
			echo "  document.getElementById(\"libnames\").textContent = libn;";
			echo "}";
			echo "</script>";
			echo "<span class=form>"._('Default question library').":</span><span class=formright> <span id=\"libnames\">".Sanitize::encodeStringForDisplay($lname)."</span><input type=hidden name=\"libs\" id=\"libs\"  value=\"".Sanitize::encodeStringForDisplay($line['deflib'])."\">\n";
			echo " <input type=button value=\"",_('Select Library'),"\" onClick=\"libselect()\"></span><br class=form> ";

			echo "<span class=form>",_('Use on template'),"</span>";
			echo "<span class=formright><label><input type=checkbox name=\"usedeflib\" id=\"usedeflib\"";
			if ($line['usedeflib']==1) {echo "checked=1";}
			echo "> ",_('Use default question library for all templated questions'),'</label>';
			echo "</span><br class=form><p>",_("Default question library is used for all local (assessment-only) copies of questions created when you edit a question (that's not yours) in an assessment.  You can elect to have all templated questions be assigned to this library."),"</p>";
			showQsearchColsForm();
			echo '</fieldset>';

		}
		$requiredrules = array(
			'oldpw'=>'{depends: function(element) {return $("#dochgpw").is(":checked")}}',
			'pw1'=>'{depends: function(element) {return $("#dochgpw").is(":checked")}}',
			'pw2'=>'{depends: function(element) {return $("#dochgpw").is(":checked")}}'
		);
		showNewUserValidation("pageform", array('oldpw'), $requiredrules);

		echo "<div class=submit><input type=submit value='",_('Update Info'),"'></div>\n";
        echo '<script>function doSubmit() { document.getElementById("pageform").submit(); }</script>';
        
		//echo '<p><a href="forms.php?action=googlegadget">Get Google Gadget</a> to monitor your messages and forum posts</p>';
		echo "</form>\n";
		break;
	case "addpasskey":
		if (empty($CFG['allow_passkeys'])) { break; }
		$stm = $DBH->prepare("SELECT mfa FROM imas_users WHERE id=:id");
		$stm->execute(array(':id'=>$userid));
		$usermfa = $stm->fetchColumn(0);

		if ($gb == '') {
			echo "<div class=breadcrumb><a href=\"index.php\">Home</a> &gt; <a href=\"forms.php?action=chguserinfo\">",_('User Profile'),"</a> &gt; ",_('Add Passkey'),"</div>\n";
		}
		echo '<div id="headerforms" class="pagetitle"><h1>',_('Add Passkey'),'</h1></div>';

		echo '<p>'._('A passkey lets you sign in securely without a password using your device. To add a passkey, follow these steps:').'</p>';
		echo '<ol>';
		echo '<li>'._('Confirm your identity below').'</li>';
		echo '<li>'._('Click "Register Passkey"').'</li>';
		echo '<li>'._('Your device will prompt you to set up a passkey').'</li>';
		echo '<li>'._('Follow your device instructions (face/fingerprint scan, PIN, etc)').'</li>';
		echo '</ol>';
		echo '<label for="passkeyOldPw" class="form">'._('Enter current password:').'</label> <input type="password" id="passkeyOldPw" name="passkeyOldPw" size="20" autocomplete="current-password" /><br class=form>';
		if (!empty($usermfa)) {
			echo '<label for="passkeyOldMfa" class="form">'._('Enter 2-factor authentication code:').'</label> <input type="text" id="passkeyOldMfa" name="passkeyOldMfa" size="8" /><br class=form>';
		}
		echo '<span class=form></span><span class=formright><button type="button" id="registerPasskeyBtn">'._('Register Passkey').'</button>';
		echo ' <button type="button" id="cancelPasskeyBtn">'._('Cancel').'</button></span><div class=clear></div>';

		echo '<script type="text/javascript">
			$(function() {
				$("#registerPasskeyBtn").click(function() {
					registerNewPasskey();
				});
				$("#cancelPasskeyBtn").click(function() {
					window.close();
				});
			});

			function bta (o) {
				let pre = "=?BINARY?B?", suf = "?=";
				for (let k of Object.keys(o)) {
					if (typeof o[k] == "string") {
						let s = o[k];
						if (s.startsWith(pre) && s.endsWith(suf)) {
						let raw = window.atob(s.slice(pre.length, -suf.length)),
							u = new Uint8Array(raw.length);
						for (let i = 0; i < raw.length; i++) u[i] = raw.charCodeAt(i);
						o[k] = u.buffer;
						}
					} else {
						bta(o[k]);
					}
				}
			}

			async function registerNewPasskey() {
				try {
					const pwField = document.getElementById("passkeyOldPw");
					const mfaField = document.getElementById("passkeyOldMfa");
					const reauth = { username: "register", password: pwField.value };
					if (mfaField) { reauth.mfatoken = mfaField.value; }

					// Get registration challenge (requires re-entering password/MFA)
					const options = await $.ajax({
						url: "actions.php?action=getPasskeyChallenge",
						method: "POST",
						contentType: "application/json",
						data: JSON.stringify(reauth),
						dataType: "json"
					});
					pwField.value = "";
					if (mfaField) { mfaField.value = ""; }
					if (options.success === false) {
						alert("'._('Passkey registration failed').':" + (options.error || "Unknown error"));
						return;
					}

					// 2. Convert base64 fields back to ArrayBuffers (the native WebAuthn format)
					bta(options);

					// 3. Prompt device biometric/PIN prompt
					const credential = await navigator.credentials.create({ publicKey: options.publicKey });

					// 4. Extract data from credential to send back to server
					const registrationPayload = {
						id: credential.id,
						rawId: btoa(String.fromCharCode(...new Uint8Array(credential.rawId))),
						type: credential.type,
						response: {
							clientDataJSON: btoa(String.fromCharCode(...new Uint8Array(credential.response.clientDataJSON))),
							attestationObject: btoa(String.fromCharCode(...new Uint8Array(credential.response.attestationObject)))
						}
					};

					// Send credential to server for registration
					const registerResult = await $.ajax({
						url: "actions.php?action=registerPasskey",
						method: "POST",
						contentType: "application/json",
						data: JSON.stringify(registrationPayload),
						dataType: "json"
					});

					if (registerResult.success) {
						alert("'._('Passkey registered successfully!').'");
						if (window.opener && !window.opener.closed) {
							window.opener.location.reload();
						}
						window.close();
					} else {
						alert("'._('Passkey registration failed').':" + (registerResult.error || "Unknown error"));
					}

				} catch (error) {
					console.error("Passkey registration error:", error);
					var errMsg = (error && error.responseJSON && error.responseJSON.error) ||
						(error && error.message) || (error && error.statusText) || error;
					alert("'._('Passkey registration failed').':" + errMsg);
				}
			}
		</script>';
		break;
	case "enroll":
		if ($gb == '') {
			echo "<div class=breadcrumb><a href=\"index.php\">Home</a> &gt; ",_('Enroll in a Course'),"</div>\n";
		}
		echo '<div id="headerforms" class="pagetitle"><h1>',_('Enroll in a Course'),'</h1></div>';
		echo "<form id=\"pageform\" method=post action=\"actions.php?action=enroll$gb\">";
		$doselfenroll = false;
        $stm = $DBH->query("SELECT id,name FROM imas_courses WHERE istemplate > 0 AND (istemplate&4)=4 AND available<4 ORDER BY name");
        $row = $stm->fetch(PDO::FETCH_NUM);
        if ($row !== false) {
            $stm2 = $DBH->prepare("SELECT jsondata FROM imas_users WHERE id=?");
            $stm2->execute(array($userid));
            $jsondata = json_decode($stm2->fetchColumn(0), true);
            if (empty($jsondata['under13'])) {
                $doselfenroll = true;
            }
        }
		if ($doselfenroll) {
			echo '<p><label for="courseselect">',_('Select the course you\'d like to enroll in'),'</label></p>';
			echo '<p><select id="courseselect" name="courseselect" onchange="courseselectupdate(this);">';
			echo '<option value="0" selected="selected">',_('My teacher gave me a course ID (enter below)').'</option>';
			echo '<optgroup label="Self-study courses">';
			do {
				echo '<option value="'.Sanitize::encodeStringForDisplay($row[0]).'">'.Sanitize::encodeStringForDisplay($row[1]).'</option>';
			} while ($row = $stm->fetch(PDO::FETCH_NUM));
			echo '</optgroup>';
			echo '</select></p>';
			echo '<div id="courseinfo">';
			echo '<script type="text/javascript"> function courseselectupdate(el) { var c = document.getElementById("courseinfo"); var c2 = document.getElementById("selfenrollwarn"); ';
			echo 'if (el.value==0) {c.style.display="";c2.textContent="";} else {c.style.display="none";c2.textContent=c2.getAttribute("data-msg");}}</script>';
		} else {
			echo '<p>',_('Enter the course ID provided by your teacher.'),'</p>';
			echo '<input type="hidden" name="courseselect" id="courseselect" value="0"/>';
		}
		echo '<span class="form"><label for="cid">',_('Course ID'),':</label></span><input class="form" type="text" size="20" name="cid" id="cid"/><br class="form"/>';
		echo '<span class="form"><label for="ekey">',_('Enrollment Key'),':</label></span><input class="form" type="text" size="20" name="ekey" id="ekey"/><br class="form"/>';
		if ($doselfenroll) {
			echo '</div>';
			echo '<div id="selfenrollwarn" class="noticetext" role="status" data-msg="',Sanitize::encodeStringForDisplay(_('Warning: You have selected a non-credit self-study course. '));
			echo Sanitize::encodeStringForDisplay(sprintf(_('If you are using %s with an instructor-led course, this is NOT what you want; nothing you do in the self-study course will be viewable by your instructor or count towards your course. For an instructor-led course, you need to enter the course ID and key provided by your instructor.'),$installname));
			echo '"></div>';
		}
		echo '<script type="text/javascript">
		$("#pageform").validate({errorElement: "span",
			rules: {
				cid: {
					required: {depends: function(element) {return $("#courseselect").val()==0}}
				}
			},
			invalidHandler: function() {setTimeout(function(){$("#pageform").removeClass("submitted").removeClass("submitted2");}, 100)}}
		);
		</script>';
		echo '<div class=submit><input type=submit value="',_('Sign Up'),'"></div>';
		echo '</form>';
		break;
	case "unenroll":
		if (!isset($_GET['cid'])) { echo _("Course ID not specified")."\n"; break;}
		if ($gb == '') {
			echo "<div class=breadcrumb><a href=\"index.php\">Home</a> &gt; ",_('Unenroll'),"</div>\n";
		}
		echo '<div id="headerforms" class="pagetitle"><h1>',_('Unenroll'),'</h1></div>';

		echo _("Are you SURE you want to unenroll from this course?  All assessment attempts will be deleted."),"\n";
		echo '<form method="post" action="actions.php?cid='.Sanitize::courseId($_GET['cid']).'">';
		echo '<p><button name="action" value="unenroll">'._('Really Unenroll').'</button>';
		echo "<input type=button value=\"Nevermind\" class=\"secondarybtn\" onclick=\"window.location='./course/course.php?cid=".Sanitize::courseId($_GET['cid'])."'\"></p>\n";
		echo '</form>';
		break;
	case "resetpw":
		if ($gb == '') {
			echo "<div class=breadcrumb><a href=\"index.php\">Home</a> &gt; ",_('Password Reset'),"</div>\n";
		}
		echo '<div id="headerforms" class="pagetitle"><h1>',_('Reset Password'),'</h1></div>';
		echo "<form id=\"pageform\" class=limitaftervalidate method=post action=\"actions.php?action=resetpw$gb\">\n";
        if (isset($_GET['code'])) {
            require_once './includes/passwordreset.php';
            // verify reset code
            $linkdata = verify_pwreset_link($_GET['code']);
			if (!empty($linkdata['uid'])) {
				echo '<input type="hidden" name="code" value="'.Sanitize::encodeStringForDisplay($_GET['code']).'"/>';
				echo '<p>',_('Please select a new password'),':</p>';
				echo '<p>',_('Enter new password'),':',getPasswordHintHtml(),'<br/><input type="password" size="25" id=pw1 name="pw1"/><br/>';
				echo '<p>',_('Verify new password'),':  <input type="password" size="25" id=pw2 name="pw2"/></p>';

				if ($linkdata['recoverylink']) {
					$stm = $DBH->prepare("SELECT email FROM imas_users WHERE id=?");
					$stm->execute([$linkdata['uid']]);
					$email = $stm->fetchColumn(0);

					echo '<p>'._('Verify email, and fix if needed').': <input type=text size=40 id=email name=email value="' . 
						Sanitize::encodeStringForDisplay($email) . '" /></p>';
				}

				echo "<p><input type=submit value=\"",_('Submit'),"\" /></p></form>";
				showNewUserValidation("pageform");
			} else {
				echo '<p>',_('Invalid reset code.  If you have requested a password reset multiple times, you need the link from the most recent email.'),'</p>';
			}
		} else {
			echo "<p>",_('Enter your User Name below and click Submit.  An email will be sent to your email address on file.  A link in that email will reset your password.'),"</p>";
			echo "<p><label for=username>",_('User Name'),"</label>: <input type=text class=\"pii-username\" name=\"username\" id=username aria-required=true /></p>";
			echo '<script type="text/javascript">
			$("#pageform").validate({errorElement: "span",
				rules: {
					username: { required: true}
				},
				invalidHandler: function() {setTimeout(function(){$("#pageform").removeClass("submitted").removeClass("submitted2");}, 100)}}
			);
			</script>';
            echo '<p class="sr-only"><label aria-hidden=true>Do not fill this out <input name=terms tabindex="-1" autocomplete="off" /></label></p>';
            $_SESSION['challenge'] = bin2hex(random_bytes(16));
            echo '<input type=hidden name=challenge value="'.Sanitize::encodeStringForDisplay($_SESSION['challenge']).'"/>';
            $_SESSION['resetpwstart'] = time();    
			echo "<p><input type=submit value=\"",_('Submit'),"\" /></p>";
			echo "</form>";
		}

		break;
	case "lookupusername":
		if ($gb == '') {
			echo "<div class=breadcrumb><a href=\"index.php\">Home</a> &gt; ",_('Username Lookup'),"</div>\n";
		}
		echo '<div id="headerforms" class="pagetitle"><h1>',_('Lookup Username'),'</h1></div>';
		echo "<form id=\"pageform\" method=post action=\"actions.php?action=lookupusername$gb\">\n";
		echo _("If you can't remember your username, enter your email address below.  An email will be sent to your email address with your username. ");
		echo "<p><label for=email>",_('Email'),"</label>: <input type=text class=\"pii-email\" name=\"email\" id=email aria-required=true /></p>";
		echo '<script type="text/javascript">
		$("#pageform").validate({errorElement: "span",
			rules: {
				email: { required: true, email: true}
			},
			invalidHandler: function() {setTimeout(function(){$("#pageform").removeClass("submitted").removeClass("submitted2");}, 100)}}
		);
		</script>';
        echo '<p class="sr-only"><label aria-hidden=true>Do not fill this out <input name=terms tabindex="-1" autocomplete="off" /></label></p>';
        $_SESSION['challenge'] = bin2hex(random_bytes(16));
        echo '<input type=hidden name=challenge value="'.Sanitize::encodeStringForDisplay($_SESSION['challenge']).'"/>';
        $_SESSION['lookupusernamestart'] = time();    

		echo "<p><input type=submit value=\"",_('Submit'),"\" /></p>";
		echo "</form>";
		break;
	case "forumwidgetsettings":
		$stm = $DBH->prepare("SELECT hideonpostswidget FROM imas_users WHERE id=:id");
		$stm->execute(array(':id'=>$userid));
		$hidelist = explode(',', $stm->fetchColumn(0));
		if ($gb == '') {
			echo "<div class=breadcrumb><a href=\"index.php\">Home</a> &gt; ",_('Forum Widget Settings'),"</div>\n";
		}
		echo '<div id="headerforms" class="pagetitle"><h1>',_('Forum Widget Settings'),'</h1></div>';
		echo '<p>',_('The most recent 10 posts from each course show in the New Forum Posts widget.  Select the courses you want to show in the widget.'),'</p>';
		echo "<form method=post action=\"actions.php?action=forumwidgetsettings$gb\">\n";
		$allcourses = array();
		$stm = $DBH->prepare("SELECT ic.id,ic.name FROM imas_courses AS ic JOIN imas_teachers AS it ON ic.id=it.courseid WHERE it.userid=:userid ORDER BY ic.name");
		$stm->execute(array(':userid'=>$userid));
		$row = $stm->fetch(PDO::FETCH_NUM);
		if ($row !== false) {
			echo '<p><b>',_('Courses you\'re teaching'),':</b> ',_('Check'),': <a href="#" onclick="$(\'.teaching\').prop(\'checked\',true);return false;">',_('All'),'</a> <a href="#" onclick="$(\'.teaching\').prop(\'checked\',false);return false;">',_('None'),'</a>';
			do {
				$allcourses[] = $row[0];
				echo '<br/><input type="checkbox" name="checked[]" class="teaching" value="'.Sanitize::encodeStringForDisplay($row[0]).'" id="c'.Sanitize::encodeStringForDisplay($row[0]).'"';
				if (!in_array($row[0],$hidelist)) {echo 'checked="checked"';}
				echo '/> <label for="c'.Sanitize::encodeStringForDisplay($row[0]).'">'.Sanitize::encodeStringForDisplay($row[1]).'</label>';
			} while ($row = $stm->fetch(PDO::FETCH_NUM));
			echo '</p>';
		}
		$stm = $DBH->prepare("SELECT ic.id,ic.name FROM imas_courses AS ic JOIN imas_tutors AS it ON ic.id=it.courseid WHERE it.userid=:userid ORDER BY ic.name");
		$stm->execute(array(':userid'=>$userid));
		$row = $stm->fetch(PDO::FETCH_NUM);
		if ($row !== false) {
			echo '<p><b>',_('Courses you\'re tutoring'),':</b> ',_('Check'),': <a href="#" onclick="$(\'.tutoring\').prop(\'checked\',true);return false;">',_('All'),'</a> <a href="#" onclick="$(\'.tutoring\').prop(\'checked\',false);return false;">',_('None'),'</a>';
			do {
				$allcourses[] = Sanitize::encodeStringForDisplay($row[0]);
				echo '<br/><input type="checkbox" name="checked[]" class="tutoring" value="'.Sanitize::encodeStringForDisplay($row[0]).'" id="c'.Sanitize::encodeStringForDisplay($row[0]).'"';
				if (!in_array($row[0],$hidelist)) {echo 'checked="checked"';}
				echo '/> <label for="c'.Sanitize::encodeStringForDisplay($row[0]).'">'.Sanitize::encodeStringForDisplay($row[1]).'</label>';
			} while ($row = $stm->fetch(PDO::FETCH_NUM));
			echo '</p>';
		}
		$stm = $DBH->prepare("SELECT ic.id,ic.name FROM imas_courses AS ic JOIN imas_students AS it ON ic.id=it.courseid WHERE it.userid=:userid ORDER BY ic.name");
		$stm->execute(array(':userid'=>$userid));
		$row = $stm->fetch(PDO::FETCH_NUM);
		if ($row !== false) {
			echo '<p><b>',_('Courses you\'re taking'),':</b> ',_('Check'),': <a href="#" onclick="$(\'.taking\').prop(\'checked\',true);return false;">',_('All'),'</a> <a href="#" onclick="$(\'.taking\').prop(\'checked\',false);return false;">',_('None'),'</a>';
			do {
				$allcourses[] = $row[0];
				echo '<br/><input type="checkbox" name="checked[]" class="taking" value="'.Sanitize::encodeStringForDisplay($row[0]).'" id="c'.Sanitize::encodeStringForDisplay($row[0]).'"';
				if (!in_array($row[0],$hidelist)) {echo 'checked="checked"';}
				echo '/> <label for="c'.Sanitize::encodeStringForDisplay($row[0]).'">'.Sanitize::encodeStringForDisplay($row[1]).'</label>';
			} while ($row = $stm->fetch(PDO::FETCH_NUM));
			echo '</p>';
		}
		echo '<input type="hidden" name="allcourses" value="'.Sanitize::encodeStringForDisplay(implode(',',$allcourses)).'"/>';
		echo '<input type="submit" value="',_('Save Changes'),'"/>';
		echo '</form>';
        break;
    case "dellibitems":
        // Confirm-and-submit page for removing library items, served from
        // the main domain so it can be opened via GB_show from
        // course/testquestion2.php (which runs on the sandbox domain to
        // isolate untrusted question content). The sandboxed page's script
        // can pop this modal open, but can't read into or auto-submit a
        // cross-origin iframe, so it can't forge the actual removal.
        if ($myrights != 100) {
            echo _('Access denied.');
            break;
        }
        $qsetid = Sanitize::onlyInt($_GET['qsetid'] ?? 0);
        $libid = Sanitize::onlyInt($_GET['libid'] ?? 0);
        $uid = Sanitize::onlyInt($_GET['uid'] ?? 0);
        echo '<div id="headerforms" class="pagetitle"><h1>',_('Remove Library Items'),'</h1></div>';
        echo '<p>',_('Remove all questions in this library added by this person? This cannot be undone.'),'</p>';
        echo '<form method="post" action="actions.php?action=dellibitems'.$gb.'">';
		echo '<input type="hidden" name="action" value="dellibitems" />';
        echo '<input type="hidden" name="qsetid" value="'.$qsetid.'" />';
        echo '<input type="hidden" name="libid" value="'.$libid.'" />';
        echo '<input type="hidden" name="uid" value="'.$uid.'" />';
        echo '<div class="submit"><input type="submit" value="',_('Remove'),'" /></div>';
        echo '</form>';
        echo '<p>',_('To cancel, close this window without clicking Remove.'),'</p>';
        break;
    case "flagbroken":
        // Same GB_show-from-main-domain pattern as dellibitems above, for
        // course/testquestion2.php and course/testquestion.php's broken-flag
        // toggle. Also moves the action from GET to POST so it's covered by
        // CSRFP (csrfProtector only validates POST requests).
        if ($myrights < 20) {
            echo _('Access denied.');
            break;
        }
        $qsetid = Sanitize::onlyInt($_GET['qsetid'] ?? 0);
        $flag = !empty($_GET['flag']) ? 1 : 0;
        echo '<div id="headerforms" class="pagetitle"><h1>',($flag ? _('Flag Question as Broken') : _('Clear Broken Flag')),'</h1></div>';
        if ($flag) {
            echo '<p>',_('Are you sure you want to flag this question as broken? This indicates there might be an error with the question, and will be logged. Make sure you also contact the question author or support so they know why you marked it as broken.'),'</p>';
        } else {
            echo '<p>',_('Are you sure you want to clear the broken flag on this question?'),'</p>';
        }
        echo '<form method="post" action="actions.php?action=flagbroken'.$gb.'">';
		echo '<input type="hidden" name="action" value="flagbroken" />';
        echo '<input type="hidden" name="qsetid" value="'.$qsetid.'" />';
        echo '<input type="hidden" name="flag" value="'.$flag.'" />';
        echo '<div class="submit"><input type="submit" value="',_('Confirm'),'" /></div>';
        echo '</form>';
        echo '<p>',_('To cancel, close this window without clicking Confirm.'),'</p>';
        break;
    case "adminmfanotice":
        echo '<p>'._('For security, this site requires all admin-level accounts to enable Two-Factor Authentication. ');
        echo sprintf(_('Please visit the <a href="%s">user profile page</a> and enable 2-factor authentication.'),
            'forms.php?action=chguserinfo');
        echo '</p>';
        break;
	
}
	require_once "footer.php";
?>
