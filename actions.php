<?php
	//IMathAS:  Basic Actions
	//(c) 2006 David Lippman




//Look to see if a hook file is defined, and include if it is
if (isset($CFG['hooks']['actions'])) {
	require_once $CFG['hooks']['actions'];
}

function obfuscateEmail(string $email): string {
	$emailpts = explode('@', $email);
	if (count($emailpts)!=2) {
		return $email;
	}
    [$user, $domain] = $emailpts;
	$domainpts = explode('.', $domain, 2);
	if (count($domainpts)!=2) {
		return $email;
	}
    [$domainName, $tld] = $domainpts;

    $obfuscatedUser = substr($user, 0, 2) . str_repeat('*', max(0, strlen($user) - 3)) . (strlen($user)>2?substr($user, -1):'');
    $obfuscatedDomain = substr($domainName, 0, 1) . str_repeat('*', max(1, strlen($domainName) - 1));

    return "$obfuscatedUser@$obfuscatedDomain.$tld";
}

require_once "includes/sanitize.php";

function modalDonePostMessageScript(): string {
    // Signals a GB_show iframe's opener that the confirmed action finished,
    // so it can close the modal and refresh. Uses postMessage rather than
    // e.g. parent.GB_hide()/parent.location.reload(), because this page can
    // be opened from course/testquestion2.php or course/testquestion.php,
    // which run on the sandbox domain - a different origin than this page -
    // so directly touching `parent`'s location or calling its functions
    // would throw a SecurityError.
    $originParts = parse_url($GLOBALS['sandboxbaseurl'] ?? $GLOBALS['basesiteurl']);
    $origin = ($originParts['scheme'] ?? 'http') . '://' . ($originParts['host'] ?? '')
        . (isset($originParts['port']) ? ':'.$originParts['port'] : '');
    $originJs = Sanitize::encodeStringForJavascript($origin);
    return '<script>if (window.parent !== window) { window.parent.postMessage("imathas-modal-done", "'.$originJs.'"); }</script>';
}

	// Handle passkey challenges (used during login and registration)
	if (isset($_GET['action']) && $_GET['action'] == 'getPasskeyChallenge') {
		header('Content-Type: application/json');
		
		$input = json_decode(file_get_contents('php://input'), true);
		$passkeyusername = $input['username'] ?? '';

		if ($passkeyusername === 'register') {
			// Handle registration challenge - user must be logged in
			require_once "init.php";
			
			if (empty($userid)) {
				throw new Exception('Must be logged in to register a passkey');
			}
		} else {
			$init_session_start = true;
			require_once "init_without_validate.php";
		}
		require_once __DIR__ . '/includes/passkey.php';
		
		if (empty($passkeyusername)) {
			echo json_encode(['success' => false, 'error' => 'Username required']);
			exit;
		}

		try {
			$rpId = parse_url($GLOBALS['basesiteurl'], PHP_URL_HOST);
			$passkeyMgr = new PasskeyManager($rpId, isset($installname) ? $installname : 'IMathAS');
			if ($passkeyusername === 'register') {
				// Require fresh re-authentication (password + MFA if enabled) before
				// issuing a registration challenge, so a briefly-unattended logged-in
				// session can't be used to silently add persistent passkey access.
				$stm = $DBH->prepare("SELECT id, SID, FirstName, LastName, password, mfa, jsondata FROM imas_users WHERE id = :id");
				$stm->execute([':id' => $userid]);
				$user = $stm->fetch(PDO::FETCH_ASSOC);

				if (!$user) {
					throw new Exception('User not found');
				}

				require_once __DIR__ . '/includes/loginlimit.php';
				if (login_isBlocked($user['jsondata'])) {
					throw new Exception('Too many invalid attempts - please wait a minute before trying again');
				}
				if (empty($input['password']) || !password_verify($input['password'], $user['password'])) {
					login_recordFailure($user['id'], $user['jsondata']);
					throw new Exception('Password verification failed');
				}
				login_resetFailures($user['id'], $user['jsondata']);

				if (!empty($user['mfa'])) {
					$mfadata = json_decode($user['mfa'], true);
					require_once __DIR__ . '/includes/mfa.php';
					if (empty($input['mfatoken']) || !mfa_checkCode($mfadata, $input['mfatoken'], $user['id'])) {
						if (mfa_isLockedOut($mfadata)) {
							throw new Exception('Too many failed attempts.  Wait a minute and try again');
						}
						throw new Exception('2-factor authentication verification failed');
					}
				}

				$options = $passkeyMgr->getRegistrationChallenge($userid, $username, $userfullname);
				echo json_encode($options);
			} else {
				// Handle assertion challenge for login
				$options = $passkeyMgr->getAssertionChallenge($passkeyusername);
				echo json_encode($options);
			}		
		} catch (Exception $e) {
			echo json_encode(['success' => false, 'error' => $e->getMessage()]);
		}
		exit;
	}
	// Handle passkey registration
	if (isset($_GET['action']) && $_GET['action'] == 'registerPasskey') {
		require_once "init.php";
		require_once __DIR__ . '/includes/passkey.php';
		header('Content-Type: application/json');
		
		if (empty($userid)) {
			echo json_encode(['success' => false, 'error' => 'Not logged in']);
			exit;
		}
		
		$input = json_decode(file_get_contents('php://input'), true);
		$attestationObject = $input['response']['attestationObject'] ?? '';
		$clientDataJSON = $input['response']['clientDataJSON'] ?? '';
		
		if (empty($attestationObject) || empty($clientDataJSON)) {
			echo json_encode(['success' => false, 'error' => 'Missing attestation data']);
			exit;
		}
		
		try {
			$rpId = parse_url($GLOBALS['basesiteurl'], PHP_URL_HOST);
			$passkeyMgr = new PasskeyManager($rpId, isset($installname) ? $installname : 'IMathAS');
			$passkeyMgr->verifyRegistration($attestationObject, $clientDataJSON, $userid);
			echo json_encode(['success' => true, 'message' => 'Passkey registered successfully']);
		} catch (Exception $e) {
			echo json_encode(['success' => false, 'error' => $e->getMessage()]);
		}
		exit;
	}

	if (isset($_GET['greybox'])) {
		$isgb = true;
		$gb = '&greybox=true';
		$flexwidth = true;
		$nologo = true;
	} else {
		$isgb = false;
		$gb = '';
	}
	if((isset($_SERVER['HTTPS']) && $_SERVER['HTTPS']=='on') || (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && $_SERVER['HTTP_X_FORWARDED_PROTO']=='https'))  {
		 $urlmode = 'https://';
	} else {
		 $urlmode = 'http://';
	}
	require_once "includes/password.php";

	if (isset($_GET['action']) && $_GET['action']=="newuser") {
		$init_session_start = true;
		require_once "init_without_validate.php";
		require_once "includes/newusercommon.php";
        if (!isset($_SESSION['challenge']) || !isset($_POST['challenge']) || 
            $_POST['challenge'] !== $_SESSION['challenge'] ||
            !empty($_POST['hval']) ||
            !isset($_SESSION['newuserstart']) || (time() - $_SESSION['newuserstart']) < 5
        ) {
            echo "Invalid submission";
            exit;
        }
		$_SESSION['challenge'] = '';
        unset($_SESSION['newuserstart']);

		$error = '';
		if (isset($studentTOS) && !isset($_POST['agree'])) {
			$error = "<p>"._("You must agree to the Terms and Conditions to set up an account")."</p>";
		}

		// Sanitize form data

		$_POST['SID'] = Sanitize::stripHtmlTags(trim($_POST['SID']));
		$_POST['email'] = Sanitize::emailAddress(trim($_POST['email']));
		$_POST['firstname'] = Sanitize::stripHtmlTags(trim($_POST['firstname']));
		$_POST['lastname'] = Sanitize::stripHtmlTags(trim($_POST['lastname']));
		$_POST['courseid'] = Sanitize::courseId(trim($_POST['courseid']));

        $error .= checkNewUserValidation();
        
        if (isset($CFG['GEN']['COPPA']) && empty($_POST['over13'])) {
            if (!is_numeric($_POST['courseid'])) {
                $error = _('Invalid course id');
            } else {
                $query = "SELECT enrollkey,allowunenroll FROM imas_courses WHERE id=:cid AND (available=0 OR available=2)";
                $stm = $DBH->prepare($query);
                $stm->execute(array(':cid'=>$_POST['courseid']));
                $line = $stm->fetch(PDO::FETCH_ASSOC);

                if ($line==false) {
                    $error = _('Course not found');
                } else if (($line['allowunenroll']&2)==2) {
                    $error = _('Course is closed for self enrollment');
                } else if ($_POST['ekey']=="" && $line['enrollkey'] != '') {
                    $error = _('No enrollment key provided');
                } else {
                    $keylist = array_map('trim',explode(';',$line['enrollkey']));
                    if (($p = array_search(strtolower(trim($_POST['ekey'])), array_map('strtolower', $keylist))) === false) {
                        $error = _('Incorrect enrollment key');
                    }
                }
            }
        }

		if ($error != '') {
			require_once "header.php";
			if ($gb == '') {
				echo "<div class=breadcrumb><a href=\"index.php\">Home</a> &gt; ",_("New User Signup"),"</div>\n";
			}
			echo '<div id="headerforms" class="pagetitle"><h1>',_('New User Signup'),'</h1></div>';
			echo $error;
			//call hook, if defined
			if (function_exists('onNewUserError')) {
				onNewUserError();
			} else {
				echo '<p><a href="forms.php?action=newuser">',_('Try Again'),'</a></p>';
			}
			require_once "footer.php";
			exit;
		}

		$pwhash = password_hash($_POST['pw1'], PASSWORD_DEFAULT);

		if ($emailconfirmation) {$initialrights = 0;} else {$initialrights = 10;}
		if (isset($_POST['msgnot'])) {
			$msgnot = 1;
		} else {
			$msgnot = 0;
		}
		if (isset($CFG['GEN']['homelayout'])) {
			$homelayout = $CFG['GEN']['homelayout'];
		} else {
			$homelayout = '|0,1,2||0,1';
		}
		if (isset($_POST['courseselect']) && $_POST['courseselect']>0) {
			$_POST['courseid'] = Sanitize::courseId(trim($_POST['courseselect']));
			$_POST['ekey'] = '';
		}
		if (!isset($_GET['confirmed'])) {
			//look for existing account. ignore any LTI accounts
			$stm = $DBH->prepare("SELECT SID FROM imas_users WHERE email=:email AND SID NOT LIKE 'lti-%'");
			$stm->execute(array(':email'=>$_POST['email']));
			if ($stm->fetch(PDO::FETCH_NUM) !== false) {
				$nologo = true;
                $_SESSION['newuserstart'] = time() - 10;
				require_once "header.php";
				echo '<form method="post" action="actions.php?action=newuser&amp;confirmed=true'.$gb.'">';
				echo '<input type="hidden" name="SID" value="'.Sanitize::encodeStringForDisplay($_POST['SID']).'" />';
				echo '<input type="hidden" name="firstname" value="'.Sanitize::encodeStringForDisplay($_POST['firstname']).'" />';
				echo '<input type="hidden" name="lastname" value="'.Sanitize::encodeStringForDisplay($_POST['lastname']).'" />';
				echo '<input type="hidden" name="email" value="'.Sanitize::encodeStringForDisplay($_POST['email']).'" />';
				echo '<input type="hidden" name="pw1" value="'.Sanitize::encodeStringForDisplay($_POST['pw1']).'" />';
				echo '<input type="hidden" name="pw2" value="'.Sanitize::encodeStringForDisplay($_POST['pw2']).'" />';
				echo '<input type="hidden" name="courseid" value="'.Sanitize::encodeStringForDisplay($_POST['courseid']).'" />';
				echo '<input type="hidden" name="ekey" value="'.Sanitize::encodeStringForDisplay($_POST['ekey']).'" />';
				if (!empty($_POST['fromGoogle'])) {
					echo '<input type="hidden" name="fromGoogle" value="'.Sanitize::encodeStringForDisplay($_POST['fromGoogle']).'" />';
				}
				$_SESSION['challenge'] = bin2hex(random_bytes(16));
				echo '<input type=hidden name=challenge value="'.Sanitize::encodeStringForDisplay($_SESSION['challenge']).'"/>';
				if (isset($_POST['agree'])) {
					echo '<input type="hidden" name="agree" value="1" />';
				}
				echo '<p> </p>';
				echo '<p>',_('It appears an account already exists with the same email address you just entered'),'. ';
				echo sprintf(_('If you are creating an account because you forgot your username, you can %s look up your username %s instead.'),'<a href="forms.php?action=lookupusername">','</a>'),'</p>';
				echo '<input type="submit" value="',_('Create new account anyways'),'"/>';
				echo '</form>';
				require_once "footer.php";
				exit;
			}
		}

        $jsondata = [];
        if (isset($CFG['GEN']['COPPA']) && empty($_POST['over13'])) {
            $jsondata['under13'] = 1;
        }
        if ($emailconfirmation) {
            $confirmtoken = bin2hex(random_bytes(16));
            $jsondata['confirmtoken'] = $confirmtoken;
        }

		$query = "INSERT INTO imas_users (SID, password, rights, FirstName, LastName, email, msgnotify, homelayout, jsondata) ";
		$query .= "VALUES (:SID, :password, :rights, :FirstName, :LastName, :email, :msgnotify, :homelayout, :jsondata)";

		$stm = $DBH->prepare($query);
		$stm->execute(array(
			':SID'=>$_POST['SID'],
			':password'=>$pwhash,
			':rights'=>$initialrights,
			':FirstName'=>Sanitize::stripHtmlTags($_POST['firstname']),
			':LastName'=>Sanitize::stripHtmlTags($_POST['lastname']),
			':email'=>Sanitize::emailAddress($_POST['email']),
			':msgnotify'=>$msgnot,
            ':homelayout'=>$homelayout,
            ':jsondata'=>json_encode($jsondata)
        ));
		$newuserid = $DBH->lastInsertId();

		require_once __DIR__ . '/includes/googleoauth.php';
		$pendingGoogle = !empty($_POST['fromGoogle']) ? GoogleOAuthManager::getPendingProfileForToken($_POST['fromGoogle']) : null;
		if ($pendingGoogle !== null) {
			$googleMgr = new GoogleOAuthManager($CFG['GOOGLE']['client_id'] ?? '', $CFG['GOOGLE']['client_secret'] ?? '', $GLOBALS['basesiteurl'] . '/googlecallback.php');
			try {
				$googleMgr->linkUser($newuserid, $pendingGoogle['sub'], $pendingGoogle['email']);
			} catch (Exception $e) {
				// account creation should still succeed even if the Google link fails
				// (e.g. that Google identity got linked elsewhere in the meantime)
			}
			unset($_SESSION['google_pending_profile']);
		}

		if ($emailconfirmation) {
			$id = $newuserid;
			$message  = "<h3>".sprintf(_("This is an automated message from %s.  Do not respond to this email"),$installname)."</h3>\r\n";
			$message .= "<p>".sprintf(_("To complete your %s registration, please click on the following link, or copy and paste it into your webbrowser:"),$installname)."</p>\r\n";
			$message .= "<a href=\"" . $GLOBALS['basesiteurl'] . "/actions.php?action=confirm&id=$id&code=$confirmtoken\">";
			$message .= $GLOBALS['basesiteurl'] . "/actions.php?action=confirm&id=$id&code=$confirmtoken</a>\r\n";
			require_once "./includes/email.php";
			send_email($_POST['email'], $sendfrom, $installname._(' Confirmation'), $message, array(), array(), 10);

			require_once "header.php";
			if ($gb == '') {
				echo "<div class=breadcrumb><a href=\"index.php\">Home</a> &gt; ",_("New User Signup"),"</div>\n";
			}
			echo '<div id="headerforms" class="pagetitle"><h1>',_('New User Signup'),'</h1></div>';
			echo _("Registration recorded.  You should shortly receive an email with confirmation instructions.");
			echo "<a href=\"$imasroot/index.php\">",_("Back to main login page"),"</a>\n";
			require_once "footer.php";

		} else {
			$pagetitle = _('Account Created');
			require_once "header.php";
			echo "<div class=breadcrumb><a href=\"index.php\">Home</a> &gt; ",_("New User Signup"),"</div>\n";
			echo '<div id="headerforms" class="pagetitle"><h1>',_('New User Signup'),'</h1></div>';
			echo "<p>",sprintf(_("Your account with username %s has been created.  If you forget your password, you can ask your instructor to reset your password or use the forgotten password link on the login page."),"<b>" . Sanitize::encodeStringForDisplay($_POST['SID']) . "</b>"),"</p>\n";
			if (trim($_POST['courseid'])!='') {
				$error = '';

				if (!is_numeric($_POST['courseid'])) {
					$error = _('Invalid course id');
				} else {

					$query = "SELECT enrollkey,allowunenroll,deflatepass,msgset FROM imas_courses WHERE id=:cid AND (available=0 OR available=2)";
					$stm = $DBH->prepare($query);
					$stm->execute(array(':cid'=>$_POST['courseid']));
					$line = $stm->fetch(PDO::FETCH_ASSOC);

					if ($line==null) {
						$error = _('Course not found');
					} else if (($line['allowunenroll']&2)==2) {
						$error = _('Course is closed for self enrollment');
					} else if ($_POST['ekey']=="" && $line['enrollkey'] != '') {
						$error = _('No enrollment key provided');
					} else {
                        $keylist = array_map('trim',explode(';',$line['enrollkey']));
                        if (($p = array_search(strtolower(trim($_POST['ekey'])), array_map('strtolower', $keylist))) === false) {
							$error = _('Incorrect enrollment key');
						} else {
                            $_POST['ekey'] = $keylist[$p];
                            require_once './includes/setSectionGroups.php';
							if (count($keylist)>1) {
								$query = "INSERT INTO imas_students (userid,courseid,section,latepass) VALUES (:uid,:cid,:section,:latepass);";
								$array = array(
									':uid'=>$newuserid,
									':cid'=>$_POST['courseid'],
									':section'=>$_POST['ekey'],
									':latepass'=>$line['deflatepass']
                                );
                                setSectionGroups($newuserid, $_POST['courseid'], $_POST['ekey']);
							} else {
								$query = "INSERT INTO imas_students (userid,courseid,latepass) VALUES (:uid,:cid,:latepass);";
                                $array = array(':uid'=>$newuserid, ':cid'=>$_POST['courseid'], ':latepass'=>$line['deflatepass']);
                                setSectionGroups($newuserid, $_POST['courseid'], '');
							}
							$stm = $DBH->prepare($query);
							$stm->execute($array);
							echo '<p>',sprintf(_("You have been enrolled in course ID %s"),Sanitize::encodeStringForDisplay($_POST['courseid'])),'</p>';

                            sendMsgOnEnroll($line['msgset'], $_POST['courseid'], $newuserid);

						}
					}
				}
				if ($error != '') {
					echo "<p>$error, ",_("so we were not able to enroll you in your course.  After you log in, you can try enrolling again.  You do <b>not</b> need to create another account."),"</p>";
				}
			}


			echo "<p>",sprintf(_("You can now %s return to the login page %s and login with your new username and password"),"<a href=\"" . $GLOBALS['basesiteurl'] . "/index.php\">","</a>"),"</p>";
			require_once "footer.php";
		}
		//header('Location: ' . $urlmode  . $_SERVER['HTTP_HOST'] . rtrim(dirname($_SERVER['PHP_SELF']), '/\\') . "/index.php");
		exit;
	} else if (isset($_GET['action']) && $_GET['action']=="confirm") {
		require_once "init_without_validate.php";

		$confirmed = false;
		$stm = $DBH->prepare("SELECT jsondata FROM imas_users WHERE id=:id AND rights=0");
		$stm->execute(array(':id'=>Sanitize::onlyInt($_GET['id'])));
		$jsondata = $stm->fetchColumn(0);
		if ($jsondata !== false) {
			$jsondata = json_decode($jsondata ?: '', true);
			if (is_array($jsondata) && !empty($jsondata['confirmtoken']) &&
				isset($_GET['code']) && is_string($_GET['code']) &&
				hash_equals($jsondata['confirmtoken'], $_GET['code'])
			) {
				unset($jsondata['confirmtoken']);
				$stm = $DBH->prepare("UPDATE imas_users SET rights=10,jsondata=:jsondata WHERE id=:id AND rights=0");
				$stm->execute(array(':id'=>Sanitize::onlyInt($_GET['id']), ':jsondata'=>json_encode($jsondata)));
				$confirmed = $stm->rowCount()>0;
			}
		}

		if ($confirmed) {
			require_once "header.php";
			echo sprintf(_("Confirmed.  Please %s Log In %s"),"<a href=\"index.php\">","</a>\n");
			require_once "footer.php";
		} else {
			require_once "header.php";
			echo _("Error").".\n";
			require_once "footer.php";
		}
        exit;
	} else if (isset($_GET['action']) && $_GET['action']=="resetpw") {
        $init_session_start = true;
		require_once "init_without_validate.php";
		if (isset($_POST['username'])) {
            if (!isset($_SESSION['challenge']) || $_POST['challenge'] !== $_SESSION['challenge'] ||
                !empty($_POST['terms']) ||
                !isset($_SESSION['resetpwstart']) || (time() - $_SESSION['resetpwstart']) < 1
            ) {
                echo "Invalid submission";
                exit;
            }
            $_SESSION['challenge'] = '';
            unset($_SESSION['resetpwstart']);

			$query = "SELECT id,email,rights,jsondata FROM imas_users WHERE SID=:sid";
			$stm = $DBH->prepare($query);
			$stm->execute(array(':sid'=>$_POST['username']));
			list($id,$email,$rights,$jsondata) = $stm->fetch(PDO::FETCH_NUM) ?: [null,null,null,null];
			if ($id !== null) {
                $jsondata = json_decode($jsondata,true);
				if (isset($jsondata['lastemail']) && time() - $jsondata['lastemail'] < 60) {
					echo 'Please wait and try again';
					exit;
				}
				if (substr($email,0,7)==='BOUNCED') {
					require_once "header.php";
					echo '<p>';
					echo _('The email address on record for this username is invalid.').' ';
					if ($myrights < 20) {
						echo _('Contact your teacher for help resetting your password.');
					} else {
						echo _('Contact the system administrator for help resetting your password:').' ';
						$addr = isset($accountapproval) ? $accountapproval : $sendfrom;
						echo $addr.'.';
					}
					echo '</p>';
					require_once "footer.php";
					exit;
				}

                if (is_array($jsondata)) {
                    $jsondata['lastemail'] = time();
                } else {
                    $jsondata = ['lastemail' => time()];
                }
				$query = "UPDATE imas_users SET jsondata=:jsondata WHERE id=:id";
				$stm = $DBH->prepare($query);
				$stm->execute(array(':jsondata'=>json_encode($jsondata), ':id'=>$id));

                require_once './includes/passwordreset.php';
                $code = make_pwreset_link($id);

				$message  = "<h3>".sprintf(_('This is an automated message from %s. Do not respond to this email'),$installname)."</h3>\r\n";
				$message .= "<p>"._('Your username was entered in the Reset Password page.  If you did not do this, you may ignore and delete this message. ');
				$message .= _("If you did request a password reset, click the link below, or copy and paste it into your browser's address bar.  You will then be prompted to choose a new password.")."</p>";
				$message .= "<a href=\"" . $GLOBALS['basesiteurl'] . "/forms.php?action=resetpw&code=$code\">";
				$message .= $GLOBALS['basesiteurl'] . "/forms.php?action=resetpw&code=$code</a>\r\n";

				require_once "./includes/email.php";
				send_email($email, $sendfrom, $installname._(' Password Reset Request'), $message, array(), array(), 10);

				require_once "header.php";
				echo '<p>',_('An email with a password reset link has been sent your email address on record'),': <b>'.Sanitize::emailAddress(obfuscateEmail($email)).'.</b><br/> ';
				echo _('If you do not see it in a few minutes, check your spam or junk box to see if the email ended up there.'),'<br/>';
				echo sprintf(_('It may help to add %s to your contacts list.'),'<b>'.Sanitize::encodeStringForDisplay($sendfrom).'</b>'),'</p>';
				echo '<p>',_('If you still have trouble or the wrong email address is on file, contact your instructor - they can reset your password for you.'),'</p>';
				if (function_exists('getInstructorSupport')) {
					getInstructorSupport($rights);
				}

				require_once "footer.php";
				exit;
			} else {
				echo _("Invalid Username"),".  <a href=\"index.php$gb\">",_("Try again"),"</a>";
				exit;
			}
			header('Location: ' . $GLOBALS['basesiteurl'] . "/index.php?r=" . Sanitize::randomQueryStringParam());
		} else if (isset($_POST['pw1'])) {
			if ($_POST['pw1']!=$_POST['pw2']) {
				echo _('Passwords do not match'),'.  <a href="forms.php?action=resetpw&code='.Sanitize::encodeUrlParam($_POST['code'])
					.'&id='.Sanitize::encodeUrlParam($_POST['id']).'">',_('Try again'),'</a>';
				exit;
			}

            require_once './includes/newusercommon.php';
            $pwerrors = getPasswordPolicyErrors($_POST['pw1']);
            if (count($pwerrors) > 0) {
                echo '<p>', implode('</p><p>', $pwerrors), '</p>';
                echo '<a href="forms.php?action=resetpw&code='.Sanitize::encodeUrlParam($_POST['code'])
                    .'&id='.Sanitize::encodeUrlParam($_POST['id'] ?? '').'">',_('Try again'),'</a>';
                exit;
            }

            require_once './includes/passwordreset.php';
            $linkdata = verify_pwreset_link($_POST['code']);

			if (isset($linkdata['uid'])) {
                $newpw = password_hash($_POST['pw1'], PASSWORD_DEFAULT);
                
				$stm = $DBH->prepare("SELECT jsondata,email FROM imas_users WHERE id=:id");
				$stm->execute(array(':id'=>$linkdata['uid']));
				list($jsondata,$oldemail) = $stm->fetch(PDO::FETCH_NUM);
				$jsondata = json_decode($jsondata ?: "", true);
				if (!is_array($jsondata)) {
					$jsondata = [];
				}
				// reset secrets are single-use; new ones are made when the next link is requested.
				// A regular reset must not revoke recovery links (they may be the owner's
				// only way back after a hijack).
				unset($jsondata['pwreset']); // single-use: the active reset link is consumed
				unset($jsondata['pwresetsecret']); // legacy JWT-style links
				if ($linkdata['recoverylink']) {
					// revoke this recovery link and any issued after it (not earlier ones)
					require_once './includes/passwordreset.php';
					$jsondata = revoke_recovery_links($jsondata, $linkdata['jti']);
				}

				if (!isset($jsondata['chglog'])) {
					$jsondata['chglog'] = [];
				}
				$now = time();
				$jsondata['chglog'][$now] = ['chgpw' => 1];

				$qarr = array(':id'=>$linkdata['uid'], ':jsondata'=>json_encode($jsondata), 
					':now'=>time(), ':newpw'=>$newpw);
				$query = "UPDATE imas_users SET password=:newpw,jsondata=:jsondata,lastemail=:now WHERE id=:id LIMIT 1";
                
				if ($linkdata['recoverylink'] && !empty($_POST['email'])) {
					$newemail = Sanitize::emailAddress(trim($_POST['email']));
					if ($newemail !== '' && $newemail != $oldemail) {
						$query = "UPDATE imas_users SET password=:newpw,jsondata=:jsondata,lastemail=:now,email=:email WHERE id=:id LIMIT 1";
						$qarr[':email'] = $newemail;
						$jsondata['chglog'][$now]['oldemail'] = $oldemail;
						$jsondata['chglog'][$now]['newemail'] = $newemail;
					}
				} 

	          	$stm = $DBH->prepare($query);
                $stm->execute($qarr);

                // devices trusted to skip MFA may belong to whoever had the account
                require_once './includes/mfa.php';
                mfa_clearTrustedDevices($linkdata['uid']);

                echo _("Password Reset"),".  ";
                echo "<a href=\"index.php\">",_("Login with your new password"),"</a>";
            } else {
                echo _('Invalid code');
            }
		} else if (isset($_GET['code'])) {
			//moved to forms.php - keep redirect for to keep old links working for now.
			header('Location: ' . $GLOBALS['basesiteurl'] . '/forms.php?action=resetpw&code='.Sanitize::encodeUrlParam($_GET['code']) . "&r=" . Sanitize::randomQueryStringParam());
		}
        exit;
	} else if (isset($_GET['action']) && $_GET['action']=="lookupusername") {
        $init_session_start = true;
		require_once "init_without_validate.php";
        if (!isset($_SESSION['challenge']) || !isset($_POST['challenge']) || $_POST['challenge'] !== $_SESSION['challenge'] ||
            !empty($_POST['terms']) ||
            !isset($_SESSION['lookupusernamestart']) || (time() - $_SESSION['lookupusernamestart']) < 3
        ) {
            echo (!isset($_SESSION['challenge']) || !isset($_POST['challenge']) || $_POST['challenge'] !== $_SESSION['challenge']) ? 'challenge bad' : 'challenge ok';
            if (isset($_SESSION['lookupusernamestart']) && (time() - $_SESSION['lookupusernamestart']) < 5) { echo 'time blocked';}

            echo "Invalid submission";
            exit;
        }
        $_SESSION['challenge'] = '';
        unset($_SESSION['lookupusernamestart']);

		$query = "SELECT id,SID,lastaccess,jsondata FROM imas_users WHERE email=:email AND SID NOT LIKE 'lti-%'";
		$stm = $DBH->prepare($query);
		$stm->execute(array(':email'=>$_POST['email']));
		$allrows = $stm->fetchAll(PDO::FETCH_ASSOC);
		if (count($allrows)>0) {
			$cnt = count($allrows);
			$message  = "<h3>".sprintf(_("This is an automated message from %s. Do not respond to this email"),$installname)."</h3>\r\n";
			$message .= "<p>".sprintf(_("Your email was entered in the Username Lookup page on %s.  If you did not do this, you may ignore and delete this message."),$installname)."  ";
			$message .= _("All usernames using this email address are listed below")."</p><p>";
			$ids = array();
			foreach ($allrows as $row) {
                $jsondata = json_decode($row['jsondata'],true);
				if (isset($jsondata['lastemail']) && time() - $jsondata['lastemail'] < 60) {
					echo 'Please wait and try again';
					exit;
				}
				$ids[] = $row['id'];
				if ($row['lastaccess']==0) {
					$lastlogin = _("Never");
				} else {
					$lastlogin = date("n/j/y g:ia",$row['lastaccess']);
				}
				$message .= _("Username").": <b>".Sanitize::encodeStringForDisplay($row['SID'])."</b>.  "._("Last logged in").": " . Sanitize::encodeStringForDisplay($lastlogin). "<br/>";

                if (is_array($jsondata)) {
                    $jsondata['lastemail'] = time();
                } else {
                    $jsondata = ['lastemail' => time()];
                }
                $query = "UPDATE imas_users SET jsondata=:jsondata WHERE id=:id";
                $stm = $DBH->prepare($query);
                $stm->execute(array(':jsondata'=>json_encode($jsondata), ':id'=>$row['id']));
			}
			$message .= "</p><p>"._("If you forgot your password, use the Lost Password link at the login page.")."</p>";

			require_once "./includes/email.php";
			send_email($_POST['email'], $sendfrom, $installname._(' Username Request'), $message, array(), array(), 10);
			echo $cnt . _(" usernames match this email address and were emailed"),".  <a href=\"index.php\">",_("Return to login page"),"</a>";
            
		} else {

			$query = "SELECT SID,lastaccess FROM imas_users WHERE email=:email AND SID LIKE 'lti-%'";
			$stm = $DBH->prepare($query);
			$stm->execute(array(':email'=>$_POST['email']));
			if ($stm->fetchColumn(0) !== false) {
				echo _("Your account can only be accessed through your school's learning management system.")," <a href=\"index.php\">",_("Return to login page"),"</a>";
			} else {
				echo _("No usernames match this email address, or the email address provided is invalid.")," <a href=\"index.php\">",_("Return to login page"),"</a>";
			}
		}
        exit;
	} else if (isset($_GET['action']) && $_GET['action']=="checkusername") {
		require_once "init_without_validate.php";
		if (isset($_GET['originalSID']) && $_GET['originalSID']==$_GET['SID']) {
			echo "true";
			exit;
		} else if (!isset($_GET['SID'])) {
			echo "false";
			exit;
		}
		$stm = $DBH->prepare("SELECT id FROM imas_users WHERE SID=:SID");
		$stm->execute(array(':SID'=>$_GET['SID']));
		if ($stm->fetchColumn(0) !== false) {
			echo "false";
		} else {
			echo "true";
		}
		exit;
	} else if (isset($_GET['action']) && $_GET['action']=='unsubscribe') {
        require_once "init_without_validate.php";
        if (!empty($_GET['email']) && !empty($_GET['ver']) && 
			hash_equals(hash_hmac('sha256', $_GET['email'], $GLOBALS['CFG']['email']['secsalt'] ?? '123'), $_GET['ver'])
		) {
            $stm = $DBH->prepare("UPDATE imas_users SET msgnotify=0 WHERE email=?");
            $stm->execute([$_GET['email']]);
            // also stop diagnostic results emails to this address
            $stm = $DBH->prepare("UPDATE imas_diags SET resultsemail='' WHERE resultsemail=?");
            $stm->execute([$_GET['email']]);
            echo _('The account(s) using this email have been updated to not send email notifications of new messages.  You can re-enable email notifications by editing your user profile.');
            echo ' ' . _('Diagnostic results emails to this address have also been turned off.');
        } else {
            echo 'Invalid link';
        }
        exit;
    }

	require_once "init.php";
	if (isset($_GET['action']) && $_GET['action']=="logout") {
		require_once "assess2/AssessClaim.php";
		AssessClaim::release();
		$_SESSION = array();
		if (isset($_COOKIE[session_name()])) {
			setsecurecookie(session_name(), '', time()-42000, true);
		}
		session_destroy();
	} else if (isset($_GET['action']) && ($_GET['action']=="chgpwd" || $_GET['action']=="forcechgpwd")) {
		$stm = $DBH->prepare("SELECT password,email,jsondata,mfa FROM imas_users WHERE id=:uid");
		$stm->execute(array(':uid'=>$userid));
		$line = $stm->fetch(PDO::FETCH_ASSOC);
        require_once 'includes/loginlimit.php';
        if (login_isBlocked($line['jsondata'])) {
            require_once "header.php";
            echo _("Too many invalid attempts.  Wait a minute and try again");
            require_once "footer.php";
            exit;
        }
        if ($line['mfa'] !== '') {
            $mfadata = json_decode($line['mfa'], true);
            require_once 'includes/mfa.php';

            if (!mfa_checkCode($mfadata, $_POST['mfa'] ?? '', $userid)) {
                require_once "header.php";
                if (mfa_isLockedOut($mfadata)) {
                    echo _("Too many failed attempts.  Wait a minute and try again");
                } else {
                    echo "2-factor authentication verification failed.  <a href=\"forms.php?action=chgpwd$gb\">Try Again</a>\n";
                }
                require_once "footer.php";
                exit;
            }
        }
		$oldpwok = password_verify($_POST['oldpw'] ?? '',$line['password']);
		if (!$oldpwok) {
			login_recordFailure($userid, $line['jsondata']);
		} else {
			// clear in DB, and in $line so later jsondata writes don't restore it
			login_resetFailures($userid, $line['jsondata']);
			$line['jsondata'] = login_clearFailures($line['jsondata']);
		}
		require_once './includes/newusercommon.php';
		$pwerrors = getPasswordPolicyErrors($_POST['pw1'] ?? '');
		if ($_GET['action']=="forcechgpwd" && ($_POST['pw1'] ?? '') === ($_POST['oldpw'] ?? '')) {
			$pwerrors[] = _('The new password must be different from the old password.');
		}
		if ($oldpwok && ($_POST['pw1'] == $_POST['pw2']) && $myrights>5 && count($pwerrors)==0) {
			$newpw = password_hash($_POST['pw1'], PASSWORD_DEFAULT);
			
			$stm = $DBH->prepare("UPDATE imas_users SET password=:newpw,forcepwreset=0 WHERE id=:uid LIMIT 1");
			$stm->execute(array(':uid'=>$userid, ':newpw'=>$newpw));
			if ($_GET['action']=="forcechgpwd") {
				// chgpwd logs below, after reloading jsondata
				require_once './includes/chglog.php';
				addAccountChangeLog($userid, ['chgpw'=>1]);
			}

            require_once 'includes/mfa.php';
            mfa_clearTrustedDevices($userid);

            $jsondata = json_decode($line['jsondata'],true);
			if ($_GET['action']=="chgpwd") {
				require_once "./includes/email.php";
				$message = '<p><b>'._('This is an automated message. Do not reply to this email.').'</b></p>';
				$message .= '<p>'.sprintf(_('Hi, your account details on %s were recently changed.'), $installname).' ';
				$message .= _('Your password was changed.');
				$message .= '</p><p>'._('If this was you, you can disregard this email.').' ';
				$message .= _('If you did not make these changes, please log into your account and correct the changes and change your password.').' ';

                require_once './includes/passwordreset.php';
                $code = make_pwreset_link($userid, true);
                // make_pwreset_link updates jsondata, so reload it
                $stm = $DBH->prepare("SELECT jsondata FROM imas_users WHERE id=?");
                $stm->execute(array($userid));
                $jsondata = json_decode($stm->fetchColumn(0) ?: '', true);

				$message .= _('If you are unable to log into your account, use the following link.'). ' ';
				$message .= '<a href="' . $GLOBALS['basesiteurl'] . "/forms.php?action=resetpw&code=$code\">";
				$message .= _('Reset Password').'</a></p>';

				send_email($line['email'], $sendfrom,
					_('Alert:'). ' '.$installname.' '._('Account Activity'),
					$message, array(), array(), 10
				);

                if (is_array($jsondata)) {
                    $jsondata['lastemail'] = time();
                } else {
                    $jsondata = ['lastemail' => time()];
                }
				if (!isset($jsondata['chglog'])) {
					$jsondata['chglog'] = [];
				}
				$jsondata['chglog'][time()] = ['chgpw' => 1];

                $query = "UPDATE imas_users SET jsondata=:jsondata WHERE id=:id";
                $stm = $DBH->prepare($query);
                $stm->execute(array(':jsondata'=>json_encode($jsondata), ':id'=>$userid));
			}
            // record last password update time
            $query = "UPDATE imas_users SET lastemail=:now WHERE id=:id";
            $stm = $DBH->prepare($query);
            $stm->execute(array(':now'=>time(), ':id'=>$userid));
            $_SESSION['started'] = time()+1;
		} else {
			echoSimplePageStart(_('Error')); 
			echo _("Password change failed"),".";
			if ($oldpwok && count($pwerrors)>0) {
				echo '<p>', implode('</p><p>', $pwerrors), '</p>';
			}
			echo "  <a href=\"forms.php?action=".Sanitize::simpleString($_GET['action']).$gb."\">",_("Try Again"),"</a>\n";
			echoSimplePageEnd();
			exit;
		}

	} else if (isset($_GET['action']) && $_GET['action']=="enroll") {
		if ($myrights < 6) {
			echoSimplePage(_("Error: Guests can't enroll in courses"), _('Error'));
			exit;
		}
		if (isset($_POST['courseselect']) && $_POST['courseselect']>0) {
			$_POST['cid'] = $_POST['courseselect'];
			$_POST['ekey'] = '';
		}
		$pagetopper = '';
		if ($gb == '') {
			$pagetopper .= "<div class=breadcrumb><a href=\"index.php\">"._("Home")."</a> &gt; "._("Enroll in a Course")."</div>\n";
		}
		$pagetopper .= '<div id="headerforms" class="pagetitle"><h1>'._('Enroll in a Course').'</h1></div>';
		if (empty($_POST['cid']) || !is_numeric($_POST['cid'])) {
			require_once "header.php";
			echo $pagetopper;
			echo _("Please include Course ID."),"  <a href=\"forms.php?action=enroll$gb\">",_("Try Again"),"</a>\n";
			require_once "footer.php";
			exit;
		}

		$stm = $DBH->prepare("SELECT enrollkey,allowunenroll,deflatepass,msgset FROM imas_courses WHERE id = :cid AND (available=0 OR available=2)");
		$stm->execute(array(':cid'=>$_POST['cid']));
		$line = $stm->fetch(PDO::FETCH_ASSOC);

		if ($line === false) {
			require_once "header.php";
			echo $pagetopper;
			echo _("Course not found."),"  <a href=\"forms.php?action=enroll$gb\">",_("Try Again"),"</a>\n";
			require_once "footer.php";
			exit;
		} else if (($line['allowunenroll']&2)==2) {
			require_once "header.php";
			echo $pagetopper;
			echo _("Course is closed for self enrollment.  Contact your instructor for access."),"  <a href=\"index.php\">",_("Return to home page."),"</a>\n";
			require_once "footer.php";
			exit;
		} else if ($_POST['ekey']=="" && $line['enrollkey'] != '') {
			require_once "header.php";
			echo $pagetopper;
			echo _("Please include Enrollment Key."),"  <a href=\"forms.php?action=enroll$gb\">",_("Try Again"),"</a>\n";
			require_once "footer.php";
			exit;
		}  else {
			$stm = $DBH->prepare("SELECT id FROM imas_teachers WHERE userid=:uid AND courseid=:cid");
			$stm->execute(array(':uid'=>$userid, ':cid'=>$_POST['cid']));
			if ($stm->fetchColumn(0) !== false) {
				require_once "header.php";
				echo $pagetopper;
				echo _("You are a teacher for this course, and can't enroll as a student.  Use Student View to see the class from a student's perspective, or create a dummy student account.  ");
				echo _("Click on the course name on the <a href=\"index.php\">main page</a> to access the course"),"\n";
				require_once "footer.php";
				exit;
			}
			$stm = $DBH->prepare("SELECT id FROM imas_tutors WHERE userid=:uid AND courseid=:cid");
			$stm->execute(array(':uid'=>$userid, ':cid'=>$_POST['cid']));
			if ($stm->fetchColumn(0) !== false) {
				require_once "header.php";
				echo $pagetopper;
				echo _("You are a tutor for this course, and can't enroll as a student. ");
				echo _("Click on the course name on the <a href=\"index.php\">main page</a> to access the course"),"\n";
				require_once "footer.php";
				exit;
			}
			$stm = $DBH->prepare("SELECT id FROM imas_students WHERE userid=:uid AND courseid=:cid");
			$stm->execute(array(':uid'=>$userid, ':cid'=>$_POST['cid']));
			if ($stm->fetchColumn(0) !== false) {
				require_once "header.php";
				echo $pagetopper;
				echo _("You are already enrolled in the course.  Click on the course name on the <a href=\"index.php\">main page</a> to access the course"),"\n";
				require_once "footer.php";
				exit;
			} else {
                $keylist = array_map('trim',explode(';',$line['enrollkey']));
                if (($p = array_search(strtolower(trim($_POST['ekey'])), array_map('strtolower', $keylist))) === false) {
					require_once "header.php";
					echo $pagetopper;
					echo _("Incorrect Enrollment Key."),"  <a href=\"forms.php?action=enroll$gb\">",_("Try Again"),"</a>\n";
					require_once "footer.php";
					exit;
				} else {
                    $_POST['ekey'] = $keylist[$p];
                    require_once './includes/setSectionGroups.php';
					if (count($keylist)>1) {
						$query = "INSERT INTO imas_students (userid,courseid,section,latepass) VALUES (:uid,:cid,:section,:latepass);";
                        $array = array(':uid'=>$userid, ':cid'=>$_POST['cid'], ':section'=>$_POST['ekey'],':latepass'=>$line['deflatepass']);
                        setSectionGroups($userid, $_POST['cid'], $_POST['ekey']);
					} else {
						$query = "INSERT INTO imas_students (userid,courseid,latepass) VALUES (:uid,:cid,:latepass);";
                        $array = array(':uid'=>$userid, ':cid'=>$_POST['cid'], ':latepass'=>$line['deflatepass']);
                        setSectionGroups($userid, $_POST['cid'], '');
					}
					$stm = $DBH->prepare($query);
                    $stm->execute($array);

                    sendMsgOnEnroll($line['msgset'], $_POST['cid'], $userid);

					//call hook, if defined
					if (function_exists('onEnroll')) {
						onEnroll($_POST['cid']);
					}

					require_once "header.php";
					echo $pagetopper;
					echo '<p>',_('You have been enrolled in course ID ').Sanitize::courseId($_POST['cid']).'</p>';
					echo "<p>",_("Return to the <a href=\"index.php\">main page</a> and click on the course name to access the course"),"</p>";
					require_once "footer.php";
					exit;
				}


				//$query = "INSERT INTO imas_students (userid,courseid) VALUES ('$userid','{$_POST['cid']}');";
				//mysql_query($query) or die("Query failed : " . mysql_error());
			}
		}
	} else if (isset($_POST['action']) && $_POST['action']=="unenroll") {
		if ($myrights < 6) {
			echoSimplePage(_("Error: Guests can't unenroll from courses"), _('Error'));
			exit;
		}
		if (!isset($_GET['cid'])) {
			require_once "header.php";
			echo _("Course ID not specified."),"  <a href=\"index.php\">",_("Try Again"),"</a>\n";
			require_once "footer.php";
			exit;
		}
		$cid = Sanitize::courseId($_GET['cid']);
		$stm = $DBH->prepare("SELECT allowunenroll FROM imas_courses WHERE id=:cid");
		$stm->execute(array(':cid'=>$cid));
		if (($stm->fetchColumn()&1)==1) {
			$stm = $DBH->prepare("DELETE FROM imas_students WHERE userid=:uid AND courseid=:cid");
			$stm->execute(array(':uid'=>$userid,':cid'=>$cid));
			/*
			$stm = $DBH->prepare("SELECT id FROM imas_assessments WHERE courseid=:cid");
			$stm->execute(array(':cid'=>$cid));
			while ($row = $stm->fetch(PDO::FETCH_ASSOC)) {
				$stm = $DBH->prepare("DELETE FROM imas_assessment_sessions WHERE assessmentid=:aid AND userid=:uid");
				$stm->execute(array(':uid'=>$userid,':aid'=>$row['id']));
				$stm = $DBH->prepare("DELETE FROM imas_exceptions WHERE assessmentid=:aid AND itemtype='A' AND userid=:uid");
				$stm->execute(array(':uid'=>$userid,':aid'=>$row['id']));
			}
			*/
			$stm = $DBH->prepare("DELETE FROM imas_assessment_sessions WHERE assessmentid IN (SELECT id FROM imas_assessments WHERE courseid=:cid) AND userid=:uid");
			$stm->execute(array(':uid'=>$userid,':cid'=>$cid));
			$stm = $DBH->prepare("DELETE FROM imas_assessment_records WHERE assessmentid IN (SELECT id FROM imas_assessments WHERE courseid=:cid) AND userid=:uid");
			$stm->execute(array(':uid'=>$userid,':cid'=>$cid));

			$stm = $DBH->prepare("DELETE FROM imas_exceptions WHERE itemtype='A' AND assessmentid IN (SELECT id FROM imas_assessments WHERE courseid=:cid) AND userid=:uid");
			$stm->execute(array(':uid'=>$userid,':cid'=>$cid));
			$stm = $DBH->prepare("DELETE FROM imas_drillassess_sessions WHERE drillassessid IN (SELECT id FROM imas_drillassess WHERE courseid=:cid) AND userid=:uid");
			$stm->execute(array(':uid'=>$userid,':cid'=>$cid));
			//}
			$stm = $DBH->prepare("DELETE FROM imas_grades WHERE gradetype='offline' AND gradetypeid IN (SELECT id FROM imas_gbitems WHERE courseid=:cid) AND userid=:uid");
			$stm->execute(array(':uid'=>$userid,':cid'=>$cid));
			//	}
			//}
			$query = "DELETE FROM imas_forum_views WHERE userid=:uid AND threadid IN ";
			$query .= "(SELECT ifp.threadid FROM imas_forum_posts AS ifp JOIN imas_forums ON ifp.forumid=imas_forums.id WHERE imas_forums.courseid=:cid)";
			$stm = $DBH->prepare($query);
			$stm->execute(array(':uid'=>$userid,':cid'=>$cid));

			$stm = $DBH->prepare("DELETE FROM imas_grades WHERE gradetype='forum' AND gradetypeid IN (SELECT id FROM imas_forums WHERE courseid=:cid) AND userid=:uid");
			$stm->execute(array(':uid'=>$userid,':cid'=>$cid));

			$query = "DELETE FROM imas_exceptions WHERE (itemtype='F' OR itemtype='P' OR itemtype='R') AND userid=:uid AND assessmentid IN ";
			$query .= "(SELECT id FROM imas_forums WHERE courseid=:cid)";
			$stm = $DBH->prepare($query);
			$stm->execute(array(':uid'=>$userid,':cid'=>$cid));

		}
	} else if (isset($_GET['action']) && $_GET['action']=="chguserinfo") {
		$pagetopper = '';
		if ($gb == '') {
			$pagetopper .= "<div class=breadcrumb><a href=\"index.php\">Home</a> &gt; Modify User Profile</div>\n";
		}
		$pagetopper .= '<div id="headerforms" class="pagetitle"><h1>Modify User Profile</h1></div>';
		require_once 'includes/userpics.php';
		if (isset($_POST['msgnot'])) {
			$msgnot = 1;
		} else {
			$msgnot = 0;
		}
		if (isset($_POST['qrd']) || $myrights<20) {
			$qrightsdef = 0;
		} else {
			$qrightsdef = 2;
		}
		if (isset($_POST['usedeflib'])) {
			$usedeflib = 1;
		} else {
			$usedeflib = 0;
		}
		if ($myrights<20) {
			$deflib = 0;
		} else {
			$deflib = $_POST['libs'];
		}
		$homelayout[0] = array();
		$homelayout[1] = array(0,1,2);
		$homelayout[2] = array();
		if (isset($_POST['homelayout10'])) {
			$homelayout[2][] = 10;
		}
		if (isset($_POST['homelayout11'])) {
			$homelayout[2][] = 11;
		}
		$homelayout[3] = array();
		if (isset($_POST['homelayout3-0'])) {
			$homelayout[3][] = 0;
		}
		if (isset($_POST['homelayout3-1'])) {
			$homelayout[3][] = 1;
		}
		foreach ($homelayout as $k=>$v) {
			$homelayout[$k] = implode(',',$v);
		}
		$perpage = intval($_POST['perpage']);
		if (isset($CFG['GEN']['fixedhomelayout']) && $CFG['GEN']['homelayout']) {
			$deflayout = explode('|',$CFG['GEN']['homelayout']);
			foreach ($CFG['GEN']['fixedhomelayout'] as $k) {
				$homelayout[$k] = $deflayout[$k];
			}
		}

		$layoutstr = implode('|',$homelayout);
		$chguserimg = '';
		if (is_uploaded_file($_FILES['stupic']['tmp_name'])) {
			$savedimg = processImage($_FILES['stupic'],$userid,200,200);
			if ($savedimg) {
				processImage($_FILES['stupic'],'sm'.$userid,40,40);
				$chguserimg = ",hasuserimg=1";
			}
		} else if (isset($_POST['removepic'])) {
			deletecoursefile('userimg_'.$userid.'.jpg');
			deletecoursefile('userimg_sm'.$userid.'.jpg');
			$chguserimg = ",hasuserimg=0";
		} 

		$stm = $DBH->prepare("SELECT email,jsondata,mfa,password FROM imas_users WHERE id=?");
		$stm->execute(array($userid));
        list($old_email,$jsondata,$lastmfa,$oldpw) = $stm->fetch(PDO::FETCH_NUM);

        if ($lastmfa !== '') {
            $mfadata = json_decode($lastmfa, true);
            if (!empty($mfadata['mfatype']) && $mfadata['mfatype'] == 'admin') {
                $lastmfatype = 1;
            } else {
                $lastmfatype = 2;
            }
        } else {
            $lastmfatype = 0;
        }
        
        if (isset($_POST['dochgpw']) || 
            $_POST['dochgmfa'] < $lastmfatype ||
            trim($old_email) != trim($_POST['email'])
        ) {
            // these changes require security check
            require_once 'includes/loginlimit.php';
            if (login_isBlocked($jsondata)) {
                require_once "header.php";
                echo $pagetopper;
                echo _("Too many invalid attempts.  Wait a minute and try again");
                require_once "footer.php";
                exit;
            }
            $oldpwok = password_verify($_POST['oldpw'] ?? '',$oldpw);
            if ($oldpwok && $myrights>5) {
                // pw ok; clear in DB, and in $jsondata so the later write doesn't restore it
                login_resetFailures($userid, $jsondata);
                $jsondata = login_clearFailures($jsondata);
            } else {
                if (!$oldpwok) {
                    login_recordFailure($userid, $jsondata);
                }
                require_once "header.php";
                echo $pagetopper;
                echo _("Password verification failed."),"  <a href=\"forms.php?action=chguserinfo$gb\">",_("Try Again"),"</a>\n";
                require_once "footer.php";
                exit;
            }
            if ($lastmfatype > 0) {
                // also check MFA
                require_once 'includes/mfa.php';

                if (!mfa_checkCode($mfadata, $_POST['oldmfa'] ?? '', $userid)) {
                    require_once "header.php";
                    echo $pagetopper;
                    if (mfa_isLockedOut($mfadata)) {
                        echo _("Too many failed attempts.  Wait a minute and try again");
                    } else {
                        echo "2-factor authentication verification failed.  <a href=\"forms.php?action=chguserinfo$gb\">Try Again</a>\n";
                    }
                    require_once "footer.php";
                    exit;
                }
            }
        }
        // if we're here, then security checks for pw, email, and mfa change are OK

        if (isset($_POST['dochgpw'])) {
            require_once './includes/newusercommon.php';
            $pwerrors = getPasswordPolicyErrors($_POST['pw1'] ?? '');
            if (count($pwerrors) > 0) {
                require_once "header.php";
                echo $pagetopper;
                echo _("Password change failed."), '<p>', implode('</p><p>', $pwerrors), '</p>';
                echo "<a href=\"forms.php?action=chguserinfo$gb\">",_("Try Again"),"</a>
";
                require_once "footer.php";
                exit;
            }
        }

		$query = "UPDATE imas_users SET FirstName=:FirstName, LastName=:LastName, email=:email, msgnotify=:msgnotify, qrightsdef=:qrightsdef, deflib=:deflib,";
		$query .= "usedeflib=:usedeflib, homelayout=:homelayout, theme=:theme, listperpage=:listperpage $chguserimg WHERE id=:uid";
		$stm = $DBH->prepare($query);
		$stm->execute(array(':FirstName'=>$_POST['firstname'],
			':LastName'=>$_POST['lastname'], ':email'=>$_POST['email'], ':msgnotify'=>$msgnot, ':homelayout'=>$layoutstr, ':qrightsdef'=>$qrightsdef,
			':deflib'=>$deflib, ':usedeflib'=>$usedeflib, ':theme'=>'', ':listperpage'=>$perpage, ':uid'=>$userid));

		$pwchanged = false;
		$acctchangelog = [];
		if (isset($_POST['dochgpw'])) {
			if ($_POST['pw1'] == $_POST['pw2'] && $myrights>5) {
				$newpw = password_hash($_POST['pw1'], PASSWORD_DEFAULT);
				
				$stm = $DBH->prepare("UPDATE imas_users SET password = :newpw WHERE id = :uid");
				$stm->execute(array(':uid'=>$userid, ':newpw'=>$newpw));
				$pwchanged = true;
				$acctchangelog['chgpw'] = 1;
			} else {
				require_once "header.php";
				echo $pagetopper;
				echo _("Password change failed."),"  <a href=\"forms.php?action=chguserinfo$gb\">",_("Try Again"),"</a>\n";
				require_once "footer.php";
				exit;
			}
		}
		if ($_POST['dochgmfa'] > 0) {
            if ($lastmfatype == 0) {
                //enabling new
                require_once 'includes/GoogleAuthenticator.php';
                $MFA = new GoogleAuthenticator();
                $mfasecret = $_POST['mfasecret'];

                if ($MFA->verifyCode($mfasecret, $_POST['mfaverify'])) {
                    $mfadata = array(
                        'secret'=>$mfasecret, 
                        'last'=>'', 
                        'laston'=>0, 
                        'mfatype'=>($_POST['dochgmfa'] == 1 ? 'admin' : 'all')
                    );
                } else {
                    require_once "header.php";
                    echo $pagetopper;
                    echo "Incorrect 2-factor authentication code.  <a href=\"forms.php?action=chguserinfo$gb\">Try Again</a>\n";
                    require_once "footer.php";
                    exit;
                }
            } else {
                $mfadata['mfatype'] = ($_POST['dochgmfa'] == 1 ? 'admin' : 'all');
            }
            $stm = $DBH->prepare("UPDATE imas_users SET mfa = :mfa WHERE id = :uid");
			$stm->execute(array(':uid'=>$userid, ':mfa'=>json_encode($mfadata)));
		} else {
            // disable MFA
			$stm = $DBH->prepare("UPDATE imas_users SET mfa = '' WHERE id = :uid");
			$stm->execute(array(':uid'=>$userid));
		}
		if ($pwchanged) {
			// after the mfa settings above are saved, so those writes can't restore the list
			require_once 'includes/mfa.php';
			mfa_clearTrustedDevices($userid);
		}
		if ($_POST['dochgmfa'] != $lastmfatype) {
			$acctchangelog['oldmfa'] = $lastmfatype;
		}

		require_once "includes/userprefs.php";
		storeUserPrefs();
		if ($myrights>19) {
			storeQsearchColPrefs();
		}

        $jsondata = json_decode($jsondata,true);

		if ($pwchanged || trim($old_email) != trim($_POST['email'])) {
			require_once "./includes/email.php";
			$message = '<p><b>'._('This is an automated message. Do not reply to this email.').'</b></p>';
			$message .= '<p>'.sprintf(_('Hi, your account details on %s were recently changed.'), $installname).' ';
			if ($old_email != $_POST['email']) {
				$message .= sprintf(_('Your email address was changed to %s.'), Sanitize::encodeStringForDisplay($_POST['email'])).' ';
				$acctchangelog['oldemail'] = $old_email;
			}
			if ($pwchanged) {
				$message .= _('Your password was changed.');
			}
			$message .= '</p><p>'._('If this was you, you can disregard this email.').' ';
			$message .= _('If you did not make these changes, please log into your account and correct the changes and change your password.').' ';

            require_once './includes/passwordreset.php';
            $code = make_pwreset_link($userid, true);
            // make_pwreset_link updates jsondata, so reload it
            $stm = $DBH->prepare("SELECT jsondata FROM imas_users WHERE id=?");
            $stm->execute(array($userid));
            $jsondata = json_decode($stm->fetchColumn(0) ?: '', true);

            $message .= _('If you are unable to log into your account, use the following link.'). ' ';
            $message .= '<a href="' . $GLOBALS['basesiteurl'] . "/forms.php?action=resetpw&code=$code\">";
            $message .= _('Reset Password').'</a></p>';
			

			send_email($old_email, $sendfrom,
				_('Alert:'). ' '.$installname.' '._('Account Activity'),
				$message, array(), array(), 10
			);

            if (is_array($jsondata)) {
                $jsondata['lastemail'] = time();
            } else {
                $jsondata = ['lastemail' => time()];
            }

            if ($pwchanged) {
                // record last password update time
                $query = "UPDATE imas_users SET lastemail=:now WHERE id=:id";
                $stm = $DBH->prepare($query);
                $stm->execute(array(':now'=>time(), ':id'=>$userid));
                $_SESSION['started'] = time()+1;
            }
		}
		if (!empty($acctchangelog)) {
			if (!isset($jsondata['chglog'])) {
				$jsondata['chglog'] = [];
			}
			$jsondata['chglog'][time()] = $acctchangelog;

			$query = "UPDATE imas_users SET jsondata=:jsondata WHERE id=:id";
            $stm = $DBH->prepare($query);
            $stm->execute(array(':jsondata'=>json_encode($jsondata), ':id'=>$userid));
		}

	} else if (isset($_POST['action']) && $_POST['action'] == 'cleartrustedmfa') {
        $stm = $DBH->prepare("SELECT mfa FROM imas_users WHERE id= :uid");
        $stm->execute(array(':uid'=>$userid));
        $mfadata = json_decode($stm->fetchColumn(0), true);
        if ($mfadata !== false) {
            unset($mfadata['trusted']);
            unset($mfadata['logintrusted']);
            $stm = $DBH->prepare("UPDATE imas_users SET mfa=:mfa WHERE id=:uid");
            $stm->execute(array(':mfa'=>json_encode($mfadata), ':uid'=>$userid));
            echo "OK";
            exit;
        }
        echo "FAIL";
        exit;
    } else if (isset($_POST['action']) && $_POST['action'] == 'dellibitems') {
        // Performs the removal confirmed via forms.php?action=dellibitems.
        // Deliberately POST + full init.php (default CSRF scope) so it can
        // only be reached from a page holding a real, non-sandboxed token -
        // see the comment on that forms.php case for why.
        if ($myrights != 100) {
            echo _('Access denied.');
            exit;
        }
        $libid = Sanitize::onlyInt($_POST['libid'] ?? 0);
        $uid = Sanitize::onlyInt($_POST['uid'] ?? 0);

		echo "acting on lib $libid, user $uid";
        $query = 'UPDATE imas_library_items SET deleted=1,lastmoddate=? WHERE libid=? AND ownerid=?';
        $stm = $DBH->prepare($query);
        $stm->execute(array(time(), $libid, $uid));

        //now, resolve any unassigned issues
        //first, try to undelete the unassigned library item for any question with no undeleted library items
        $query = "UPDATE imas_library_items AS ili JOIN (SELECT qsetid FROM imas_library_items GROUP BY qsetid HAVING min(deleted)=1) AS tofix ON ili.qsetid=tofix.qsetid ";
        $query .= "JOIN imas_questionset AS iq ON ili.qsetid=iq.id ";
        $query .= "SET ili.deleted=0,ili.lastmoddate=".time()." WHERE ili.libid=0 AND iq.deleted=0";
        $DBH->query($query);

        //if any still have no undeleted library items, then they must not have an unassigned entry to undelete, so add it
        $query = "INSERT INTO imas_library_items (libid,qsetid,ownerid,junkflag,deleted,lastmoddate) ";
        $query .= "(SELECT 0,ili.qsetid,iq.ownerid,0,0,iq.lastmoddate FROM imas_library_items AS ili JOIN imas_questionset AS iq ON iq.id=ili.qsetid WHERE iq.deleted=0 GROUP BY ili.qsetid HAVING min(ili.deleted)=1)";
        $DBH->query($query);

        echo '<p>',_('Done.'),'</p>';
        echo modalDonePostMessageScript();
        exit;
    } else if (isset($_POST['action']) && $_POST['action'] == 'flagbroken') {
        // Performs the toggle confirmed via forms.php?action=flagbroken.
        // Moved from a GET request (course/savebrokenqflag.php) to this POST
        // action so csrfProtector actually validates it - it only checks
        // POST requests, so as GET it was never protected.
        if ($myrights < 20) {
            echo _('Access denied.');
            exit;
        }
        $qsetid = Sanitize::onlyInt($_POST['qsetid'] ?? 0);
        $flag = !empty($_POST['flag']) ? 1 : 0;
        $stm = $DBH->prepare("UPDATE imas_questionset SET broken=:broken WHERE id=:id");
        $stm->execute(array(':broken'=>$flag, ':id'=>$qsetid));
        if ($stm->rowCount()>0 && $flag==1) {
            $now = time();
            $msg = 'Question '.$qsetid.' marked broken by '.$userfullname;
            $stm = $DBH->prepare("INSERT INTO imas_log (time,log) VALUES(:time, :log)");
            $stm->execute(array(':time'=>$now, ':log'=>$msg));
            if (isset($CFG['GEN']['sendquestionproblemsthroughcourse'])) {
                $stm = $DBH->prepare("SELECT ownerid FROM imas_questionset WHERE id=:id");
                $stm->execute(array(':id'=>$qsetid));
                $row = $stm->fetch(PDO::FETCH_NUM);
                $to = $row[0];
                $query = "INSERT INTO imas_msgs (courseid,title,message,msgto,msgfrom,senddate) VALUES ";
                $query .= "(:courseid,:title,:message,:to,:from,:senddate)";
                $stm = $DBH->prepare($query);
                $stm->execute(array(':courseid'=>$CFG['GEN']['sendquestionproblemsthroughcourse'], ':title'=>'Question #'.$qsetid.' marked as broken',
                    ':message'=>"<p>This is an automated message.  $userfullname has marked question #".$qsetid." as broken. Hopefully they follow up with you about what they think is wrong with it.</p>",
                    ':to'=>$to, ':from'=>$userid, ':senddate'=>$now));
            }
        }
        echo '<p>',_('Done.'),'</p>';
        echo modalDonePostMessageScript();
        exit;
    } else if (isset($_POST['action']) && $_POST['action'] == 'deletePasskey') {
        require_once __DIR__ . '/includes/passkey.php';
        header('Content-Type: application/json');
        
        $passkeyId = intval($_POST['passkeyId'] ?? 0);
        if ($passkeyId <= 0) {
            echo json_encode(['success' => false, 'error' => 'Invalid passkey ID']);
            exit;
        }
        
        try {
            $passkeyMgr = new PasskeyManager(parse_url($GLOBALS['basesiteurl'], PHP_URL_HOST), isset($installname) ? $installname : 'IMathAS');
            if ($passkeyMgr->deletePasskey($passkeyId, $userid)) {
                echo json_encode(['success' => true]);
            } else {
                echo json_encode(['success' => false, 'error' => 'Failed to delete passkey']);
            }
        } catch (Exception $e) {
            echo json_encode(['success' => false, 'error' => $e->getMessage()]);
        }
        exit;
    } else if (isset($_POST['action']) && $_POST['action'] == 'disconnectGoogle') {
        require_once __DIR__ . '/includes/googleoauth.php';
        header('Content-Type: application/json');

        $googleMgr = new GoogleOAuthManager($CFG['GOOGLE']['client_id'] ?? '', $CFG['GOOGLE']['client_secret'] ?? '', $GLOBALS['basesiteurl'] . '/googlecallback.php');
        $googleMgr->unlinkUser($userid);
        echo json_encode(['success' => true]);
        exit;
    } else if (isset($_GET['action']) && $_GET['action']=="forumwidgetsettings") {
		if (empty($_POST['checked'])) {
			$checked = array();
		} else {
			$checked = $_POST['checked'];
		}
		$all = explode(',',$_POST['allcourses']);
		foreach ($all as $k=>$v) {
			$all[$k] = intval($v);
		}
		$tohide = array_diff($all,$checked);
		$hidelist = implode(',', $tohide);
		$stm = $DBH->prepare("UPDATE imas_users SET hideonpostswidget=:hidelist WHERE id= :uid");
		$stm->execute(array(':uid'=>$userid, ':hidelist'=>$hidelist));
	} 
	if ($isgb) {
		echoSimplePageStart(_('Notice')); 
		echo _('Changes Recorded.');
		if ($_GET['action']=="chguserinfo") {
			echo ' ' . _('You may need to refresh the page to have new accessiblity settings applied.');
		}
		echo '<br/><input type="button" onclick="parent.GB_hide()" value="',_('Done'),'" />';
		echo '<script>window.parent.$("#GB_footer button.primary").hide();</script>';
		echoSimplePageEnd();
	} else if (isset($_SESSION['ltiitemtype']) && $_SESSION['ltiitemtype']==0) {
		$stm = $DBH->prepare("SELECT courseid FROM imas_assessments WHERE id=:id");
		$stm->execute(array(':id'=>$_SESSION['ltiitemid']));
		$cid = Sanitize::courseId($stm->fetchColumn(0));
		if (isset($_SESSION['ltiitemver']) && $_SESSION['ltiitemver'] > 1) {
			require_once __DIR__ . '/includes/sandboxconduitscope.php';
			header('Location: ' . assess2LaunchUrl($cid, $_SESSION['ltiitemid'], ['r' => Sanitize::randomQueryStringParam()]));
		} else {
			header('Location: ' . $GLOBALS['sandboxbaseurl'] . "/assessment/showtest.php?cid=$cid&id={$_SESSION['ltiitemid']}&r=".Sanitize::randomQueryStringParam());
		}
	} else {
		header('Location: ' . $GLOBALS['basesiteurl'] . "/index.php?r=" . Sanitize::randomQueryStringParam());
	}




?>
