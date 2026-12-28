<?php
// IMathAS: LTI 1.1 user resolution, account linking, and account creation

/**
 * Whether learners authenticate purely via the LMS (auto-created lti-<id> accounts,
 * no local username/password prompt).
 * True for learners launching with a college-wide key or LTIkey_<cid>_1.
 */
function lti11_is_name_only(string $ltikey, string $ltirole): bool {
    if ($ltirole !== 'learner') {
        return false;
    }
    $keyinfo = lti11_parse_key($ltikey);
    return ($keyinfo['type'] === 'global' || $keyinfo['authmode'] === 1);
}

/**
 * Whether new local account creation is permitted for this role and key rights.
 */
function lti11_allow_acct_creation(string $ltirole, int $keyrights): bool {
    return ($ltirole === 'learner' || $keyrights === 76 || $keyrights === 77);
}

/**
 * Extract [firstname, lastname] from verified LTI launch parameters, or null if absent.
 */
function lti11_extract_lms_name(array $signedParams): ?array {
    if (!empty($signedParams['lis_person_name_given']) && !empty($signedParams['lis_person_name_family'])) {
        return [
            (string) $signedParams['lis_person_name_given'],
            (string) $signedParams['lis_person_name_family'],
        ];
    }
    if (!empty($signedParams['lis_person_name_full'])) {
        return ['', (string) $signedParams['lis_person_name_full']];
    }
    return null;
}

/**
 * Look up or auto-create a local IMathAS user from a verified fresh LTI launch.
 * Returns the local userid, or null if we need to prompt the user via ?userinfo=ask.
 */
function lti11_resolve_user_from_launch(
    array $signedParams,
    string $ltiuserid,
    string $ltiorg,
    string $ltirole,
    string $ltikey
): ?int {
    global $DBH;

    $orglike = lti11_org_like($ltiorg);
    $query = "SELECT lti.userid,iu.FirstName,iu.LastName,iu.email,lti.id FROM imas_ltiusers AS lti ";
    $query .= "LEFT JOIN imas_users AS iu ON lti.userid=iu.id ";
    $query .= "WHERE lti.org LIKE :org AND lti.ltiuserid=:ltiuserid ";
    // If multiple accounts exist, prefer ones whose imas_users row still exists (MySQL sorts
    // NULLs first, so a stale link would otherwise always win). For instructor launches, prefer
    // teacher-level accounts (rights > 19) without excluding student-level tutor accounts;
    // for learners, prefer student account first; then earliest record.
    if ($ltirole !== 'learner') {
        $query .= "ORDER BY (iu.id IS NULL), (iu.rights > 19) DESC, iu.rights, lti.id";
    } else {
        $query .= "ORDER BY (iu.id IS NULL), iu.rights, lti.id";
    }
    $stm = $DBH->prepare($query);
    $stm->execute(array(':org' => $orglike, ':ltiuserid' => $ltiuserid));
    $userrow = $stm->fetch(PDO::FETCH_ASSOC);

    $nameOnly = lti11_is_name_only($ltikey, $ltirole);
    $lmsName = lti11_extract_lms_name($signedParams);

    if ($userrow !== false) {
        $userid = intval($userrow['userid']);
        if ($nameOnly && $lmsName !== null) {
            $firstname = Sanitize::stripHtmlTags($lmsName[0]);
            $lastname = Sanitize::stripHtmlTags($lmsName[1]);
            if (!empty($signedParams['lis_person_contact_email_primary'])) {
                $email = Sanitize::emailAddress($signedParams['lis_person_contact_email_primary']);
            } else if (!empty($userrow['email'])) {
                $email = $userrow['email'];
            } else {
                $email = 'none@none.com';
            }

            if ($userrow['FirstName'] === null) {
                // Linked imas_users record was accidentally deleted: restore it
                $stm = $DBH->prepare(
                    "INSERT INTO imas_users (id,SID,password,rights,FirstName,LastName,email,msgnotify) "
                    . "VALUES (:userid,:SID,:password,:rights,:FirstName,:LastName,:email,0)"
                );
                $stm->execute(array(
                    ':userid' => $userid,
                    ':SID' => 'lti-' . $userrow['id'],
                    ':password' => 'pass',
                    ':rights' => 10,
                    ':FirstName' => $firstname,
                    ':LastName' => $lastname,
                    ':email' => $email,
                ));
            } else if ($firstname != $userrow['FirstName'] || $lastname != $userrow['LastName'] || $email != $userrow['email']) {
                $stm = $DBH->prepare("UPDATE imas_users SET FirstName=?,LastName=?,email=? WHERE id=?");
                $stm->execute(array($firstname, $lastname, $email, $userid));
            }
            return $userid;
        }
        if ($userrow['FirstName'] !== null) {
            return $userid;
        }
        // Linked imas_users row is missing and cannot be auto-restored; fall through to prompt
    }

    // Unknown user: auto-create only for LMS-authenticated learners with name and no required TOS
    require_once __DIR__ . '/../includes/newusercommon.php';
    if ($nameOnly && $lmsName !== null && !studentTOSRequired()) {
        $firstname = Sanitize::stripHtmlTags($lmsName[0]);
        $lastname = Sanitize::stripHtmlTags($lmsName[1]);
        $email = !empty($signedParams['lis_person_contact_email_primary'])
            ? Sanitize::emailAddress($signedParams['lis_person_contact_email_primary'])
            : 'none@none.com';

        $DBH->beginTransaction();
        $stm = $DBH->prepare('INSERT INTO imas_ltiusers (org,ltiuserid) VALUES (:org,:ltiuserid)');
        $stm->execute(array(':org' => $ltiorg, ':ltiuserid' => $ltiuserid));
        $localltiuser = $DBH->lastInsertId();

        $stm = $DBH->prepare(
            "INSERT INTO imas_users (SID,password,rights,FirstName,LastName,email,msgnotify) "
            . "VALUES (:SID,:password,:rights,:FirstName,:LastName,:email,0)"
        );
        $stm->execute(array(
            ':SID' => 'lti-' . $localltiuser,
            ':password' => 'pass',
            ':rights' => 10,
            ':FirstName' => $firstname,
            ':LastName' => $lastname,
            ':email' => $email,
        ));
        $userid = intval($DBH->lastInsertId());

        $stm = $DBH->prepare('UPDATE imas_ltiusers SET userid=:userid WHERE id=:localltiuser');
        $stm->execute(array(':userid' => $userid, ':localltiuser' => $localltiuser));
        $DBH->commit();

        return $userid;
    }

    // Need to prompt for user info / account link / TOS
    $_SESSION['LMSfirstname'] = $signedParams['lis_person_name_given'] ?? '';
    $_SESSION['LMSlastname'] = $signedParams['lis_person_name_family'] ?? '';
    if (!empty($signedParams['lis_person_contact_email_primary'])) {
        $_SESSION['LMSemail'] = $signedParams['lis_person_contact_email_primary'];
    }
    if (!empty($signedParams['tool_consumer_instance_description'])) {
        $_SESSION['ltiorgname'] = $signedParams['tool_consumer_instance_description'];
    }
    return null;
}

/**
 * Process POST to ?userinfo=set: link an existing IMathAS account, create a new
 * account, or create an LMS-authenticated student account after name/TOS entry.
 * Returns the resolved local userid on success, or re-renders the form with error and exits.
 */
function lti11_handle_userinfo_set(int $now): int {
    global $DBH, $CFG, $imasroot, $staticroot, $installname;

    lti11_verify_postback_token();
    require_once __DIR__ . '/../includes/password.php';

    $ltiuserid = $_SESSION['ltiuserid'];
    $ltiorg = $_SESSION['ltiorg'];
    $ltirole = $_SESSION['ltirole'];
    $ltikey = $_SESSION['lti_key'];
    $nameOnly = lti11_is_name_only($ltikey, $ltirole);
    $allowAcctCreation = lti11_allow_acct_creation($ltirole, intval($_SESSION['lti_keyrights'] ?? 11));

    $infoerr = '';
    $userid = null;
    $msgnot = 0;
    $pwhash = 'pass';

    if ($nameOnly) {
        if (empty($_POST['firstname']) || empty($_POST['lastname'])) {
            $infoerr = _('Please provide your name');
        }
        if ($ltirole === 'learner') {
            require_once __DIR__ . '/../includes/newusercommon.php';
            if (studentTOSRequired() && empty($_POST['agree'])) {
                $infoerr = trim($infoerr . ' ' . _('You must agree to the Terms of Use to set up an account.'));
            }
        }
        $_POST['email'] = !empty($_SESSION['LMSemail']) ? $_SESSION['LMSemail'] : 'none@none.com';
        $msgnot = 0;
    } else if (!empty($_POST['curSID']) && !empty($_POST['curPW'])) {
        require_once __DIR__ . '/../includes/loginlimit.php';
        $stm = $DBH->prepare('SELECT password,id,mfa,jsondata,rights FROM imas_users WHERE SID=:sid');
        $stm->execute(array(':sid' => $_POST['curSID']));
        $row = $stm->fetch(PDO::FETCH_NUM);
        if ($row === false) {
            $infoerr = _('Username (key) is not valid');
        } else {
            list($realpw, $tmpuserid, $mfadata, $jsondata, $tmprights) = $row;
            if ($tmprights == 0) {
                $infoerr = _('You have not yet confirmed your registration. You must respond to the email that was sent to you.');
            } else if ($tmprights < 10) {
                $infoerr = _('This account cannot be linked via LTI.');
            } else if (login_isBlocked($jsondata)) {
                $infoerr = _('Too many invalid logins - please wait a minute before trying again, or use the forgot password link to reset your password');
            } else if (password_verify((string) $_POST['curPW'], $realpw)) {
                login_resetFailures($tmpuserid, $jsondata);
                if ($mfadata != '') {
                    $mfadata = json_decode($mfadata, true);
                    if (empty($mfadata['mfatype']) || $mfadata['mfatype'] == 'all') {
                        $GLOBALS['flexwidth'] = true;
                        $GLOBALS['nologo'] = true;
                        require_once __DIR__ . '/../includes/mfa.php';
                        $formaction = lti11_self_path() . '?userinfo=set';
                        if (!isset($_POST['mfatoken'])) {
                            mfa_showLoginEntryForm($formaction, '', false);
                            exit;
                        } else if (!mfa_verify($mfadata, $formaction, $tmpuserid, false)) {
                            $infoerr = _('MFA verification failed');
                        }
                    }
                }
                if ($infoerr === '') {
                    $userid = intval($tmpuserid);
                }
            } else {
                $infoerr = _('Existing username/password provided are not valid.');
                login_recordFailure($tmpuserid, $jsondata);
                if (isset($CFG['keep_loginlog'])) {
                    require_once __DIR__ . '/../includes/LoginLogger.php';
                    addLoginLog('login_failure', $tmpuserid, [
                        'reason' => 'bad_pw',
                        'via' => 'LTI1.1',
                        'ltiuser' => [$ltiuserid, $ltikey],
                    ]);
                }
            }
        }
    } else {
        if (!$allowAcctCreation) {
            $infoerr = _('Must link to an existing account');
        } else {
            require_once __DIR__ . '/../includes/newusercommon.php';
            $infoerr = checkNewUserValidation();
            if ($ltirole === 'learner' && studentTOSRequired() && empty($_POST['agree'])) {
                $infoerr .= ' ' . _('You must agree to the Terms of Use to set up an account.');
            }
            $msgnot = isset($_POST['msgnot']) ? 1 : 0;
            if ($infoerr === '') {
                $pwhash = password_hash((string) ($_POST['pw1'] ?? ''), PASSWORD_DEFAULT);
            }
        }
    }

    if ($infoerr !== '') {
        unset($_SESSION['userid'], $_SESSION['lti_pending_userid'], $_SESSION['lti_launch_complete']);
        lti11_show_userinfo_form($infoerr);
        exit;
    }

    $DBH->beginTransaction();
    $stm = $DBH->prepare('INSERT INTO imas_ltiusers (org,ltiuserid) VALUES (:org,:ltiuserid)');
    $stm->execute(array(':org' => $ltiorg, ':ltiuserid' => $ltiuserid));
    $localltiuser = $DBH->lastInsertId();

    if ($userid === null && $allowAcctCreation) {
        if ($nameOnly) {
            $sid = 'lti-' . $localltiuser;
            $pwhash = 'pass';
        } else {
            $sid = (string) $_POST['SID'];
        }
        $firstname = Sanitize::stripHtmlTags($_POST['firstname'] ?? '');
        $lastname = Sanitize::stripHtmlTags($_POST['lastname'] ?? '');
        $email = Sanitize::emailAddress($_POST['email'] ?? 'none@none.com');

        if ($ltirole === 'instructor') {
            $rights = isset($CFG['LTI']['instrrights']) ? intval($CFG['LTI']['instrrights']) : 40;
            $newgroupid = intval($_SESSION['lti_keygroupid'] ?? 0);
            $stm = $DBH->prepare(
                "INSERT INTO imas_users (SID,password,rights,FirstName,LastName,email,msgnotify,groupid) "
                . "VALUES (:SID,:password,:rights,:FirstName,:LastName,:email,:msgnotify,:groupid)"
            );
            $stm->execute(array(
                ':SID' => $sid,
                ':password' => $pwhash,
                ':rights' => $rights,
                ':FirstName' => $firstname,
                ':LastName' => $lastname,
                ':email' => $email,
                ':msgnotify' => $msgnot,
                ':groupid' => $newgroupid,
            ));
        } else {
            $rights = 10;
            $newgroupid = 0;
            $stm = $DBH->prepare(
                "INSERT INTO imas_users (SID,password,rights,FirstName,LastName,email,msgnotify) "
                . "VALUES (:SID,:password,:rights,:FirstName,:LastName,:email,:msgnotify)"
            );
            $stm->execute(array(
                ':SID' => $sid,
                ':password' => $pwhash,
                ':rights' => $rights,
                ':FirstName' => $firstname,
                ':LastName' => $lastname,
                ':email' => $email,
                ':msgnotify' => $msgnot,
            ));
        }
        $userid = intval($DBH->lastInsertId());

        if ($rights >= 20) {
            $stm = $DBH->prepare("INSERT INTO imas_log (time, log) VALUES (:now, :log)");
            $stm->execute(array(':now' => $now, ':log' => "New Instructor Request: $userid:: Group: $newgroupid, added via LTI"));

            $reqdata = array('added' => $now, 'actions' => array(array('on' => $now, 'status' => 11, 'via' => 'LTI')));
            $stm = $DBH->prepare("INSERT INTO imas_instr_acct_reqs (userid,status,reqdate,reqdata) VALUES (?,11,?,?)");
            $stm->execute(array($userid, $now, json_encode($reqdata)));
        }
    }

    $stm = $DBH->prepare('UPDATE imas_ltiusers SET userid=:userid WHERE id=:localltiuser');
    $stm->execute(array(':userid' => $userid, ':localltiuser' => $localltiuser));
    $DBH->commit();

    return $userid;
}

/**
 * Render the user info / account link / account creation form (?userinfo=ask).
 */
function lti11_show_userinfo_form(string $infoerr = ''): void {
    global $imasroot, $staticroot, $installname, $CFG, $coursetheme, $mathimgurl, $loginprompt, $longloginprompt;

    $ltiorg = $_SESSION['ltiorg'] ?? '';
    $ltirole = $_SESSION['ltirole'] ?? 'learner';
    $ltikey = $_SESSION['lti_key'] ?? '';
    $nameOnly = lti11_is_name_only($ltikey, $ltirole);
    $allowAcctCreation = lti11_allow_acct_creation($ltirole, intval($_SESSION['lti_keyrights'] ?? 11));

    $flexwidth = true;
    $nologo = true;
    $placeinhead = '<script type="text/javascript" src="' . $staticroot . '/javascript/jquery.validate.min.js?v=121926"></script>'
        . '<script type="text/javascript" src="' . $staticroot . '/javascript/jquery.validate.a11y.js?v=121926"></script>';
    require_once __DIR__ . '/../header.php';

    echo '<h1>' . sprintf(_('Connecting to %s'), Sanitize::encodeStringForDisplay($installname)) . '</h1>';
    if ($infoerr !== '') {
        echo '<p class="noticetext">' . Sanitize::encodeStringForDisplay(strip_tags($infoerr)) . '</p>';
    }

    echo '<form method="post" id="pageform" class="limitaftervalidate" action="' . Sanitize::encodeStringForDisplay(lti11_self_path()) . '?userinfo=set">';
    echo '<input type="hidden" name="lti_csrf_token" value="' . Sanitize::encodeStringForDisplay(lti11_get_postback_token()) . '" />';

    $needTOS = false;
    if ($nameOnly) {
        require_once __DIR__ . '/../includes/newusercommon.php';
        $needTOS = ($ltirole === 'learner' && studentTOSRequired());
        $hasName = (!empty($_SESSION['LMSfirstname']) && !empty($_SESSION['LMSlastname']));

        if (!$hasName) {
            echo '<p>' . _('Please provide a little information about yourself:') . '</p>';
            echo '<span class="form"><label for="firstname">' . _('Enter First Name (given name):') . '</label></span> '
                . '<input class="form" type="text" size="20" id="firstname" name="firstname" aria-required="true" autocomplete="given-name" value="' . Sanitize::encodeStringForDisplay($_SESSION['LMSfirstname'] ?? '') . '"><br class="form">' . "\n";
            echo '<span class="form"><label for="lastname">' . _('Enter Last Name (surname):') . '</label></span> '
                . '<input class="form" type="text" size="20" id="lastname" name="lastname" aria-required="true" autocomplete="family-name" value="' . Sanitize::encodeStringForDisplay($_SESSION['LMSlastname'] ?? '') . '"><br class="form">' . "\n";
        } else {
            echo '<input type="hidden" name="firstname" value="' . Sanitize::encodeStringForDisplay($_SESSION['LMSfirstname']) . '">';
            echo '<input type="hidden" name="lastname" value="' . Sanitize::encodeStringForDisplay($_SESSION['LMSlastname']) . '">';
        }
        if ($needTOS) {
            echo getStudentTOSAgreeRow(true);
        }
        echo '<div class="submit"><input type="submit" class="primary" value="' . _('Submit') . '"></div>' . "\n";
        echo '<script type="text/javascript"> $(function() {
            $("#pageform").validate({errorElement: "span",
                rules: {
                    firstname: {required: true},
                    lastname: {required: true}' . ($needTOS ? ',
                    agree: {required: true}' : '') . '
                },
                submitHandler: function(el,evt) {return submitlimiter(evt);}
            });
        });</script>';
    } else {
        $deffirst = $_SESSION['LMSfirstname'] ?? '';
        $deflast = $_SESSION['LMSlastname'] ?? '';
        $defemail = $_SESSION['LMSemail'] ?? '';

        if (!empty($_SESSION['ltiorgname'])) {
            $ltiorgname = $_SESSION['ltiorgname'];
        } else {
            // Strip prepended key prefix from stored "shortorg:guid"
            $ltiorgparts = explode(':', $ltiorg, 2);
            $ltiorgname = $ltiorgparts[1] ?? $ltiorg;
        }

        if ($allowAcctCreation) {
            echo '<p>' . sprintf(
                _('If you already have an account on %s, enter your username and password below to enable automated signon from %s'),
                Sanitize::encodeStringForDisplay($installname),
                Sanitize::encodeStringForDisplay($ltiorgname)
            ) . '</p>';
        } else {
            echo '<p>' . sprintf(
                _('Enter your username and password for %s below to enable automated signon from %s'),
                Sanitize::encodeStringForDisplay($installname),
                Sanitize::encodeStringForDisplay($ltiorgname)
            ) . '</p>';
        }

        echo '<span class="form"><label for="curSID">' . Sanitize::encodeStringForDisplay($loginprompt) . ':</label></span> '
            . '<input class="form" type="text" size="12" id="curSID" name="curSID"><br class="form">' . "\n";
        echo '<span class="form"><label for="curPW">' . _('Password:') . '</label></span> '
            . '<input class="form" type="password" size="20" id="curPW" name="curPW"><br class="form">' . "\n";
        echo '<div class="submit"><input type="submit"' . ($allowAcctCreation ? '' : ' class="primary"') . ' value="' . _('Sign In') . '"></div>' . "\n";

        if ($allowAcctCreation) {
            require_once __DIR__ . '/../includes/newusercommon.php';
            echo '<p>' . sprintf(
                _('If you do not already have an account on %s, provide the information below to create an account and enable automated signon from %s'),
                Sanitize::encodeStringForDisplay($installname),
                Sanitize::encodeStringForDisplay($ltiorgname)
            ) . '</p>';
            echo '<span class="form"><label for="SID">' . Sanitize::encodeStringForDisplay($longloginprompt) . ':</label></span> '
                . '<input class="form" type="text" size="12" id="SID" name="SID"><br class="form">' . "\n";
            echo '<span class="form"><label for="pw1">' . _('Choose a password:') . '</label>' . getPasswordHintHtml() . '</span>'
                . '<input class="form" type="password" size="20" id="pw1" name="pw1"><br class="form">' . "\n";
            echo '<span class="form"><label for="pw2">' . _('Confirm password:') . '</label></span> '
                . '<input class="form" type="password" size="20" id="pw2" name="pw2"><br class="form">' . "\n";
            echo '<span class="form"><label for="firstname">' . _('Enter First Name:') . '</label></span> '
                . '<input class="form" type="text" value="' . Sanitize::encodeStringForDisplay($deffirst) . '" size="20" id="firstname" name="firstname" autocomplete="given-name"><br class="form">' . "\n";
            echo '<span class="form"><label for="lastname">' . _('Enter Last Name:') . '</label></span> '
                . '<input class="form" type="text" value="' . Sanitize::encodeStringForDisplay($deflast) . '" size="20" id="lastname" name="lastname" autocomplete="family-name"><br class="form">' . "\n";
            echo '<span class="form"><label for="email">' . _('Enter E-mail address:') . '</label></span> '
                . '<input class="form" type="email" value="' . Sanitize::encodeStringForDisplay($defemail) . '" size="60" id="email" name="email" autocomplete="email"><br class="form">' . "\n";
            echo '<span class="form"><label for="msgnot">' . _('Notify me by email when I receive a new message:') . '</label></span>'
                . '<input class="floatleft" type="checkbox" id="msgnot" name="msgnot" /><br class="form">' . "\n";

            $needTOS = ($ltirole === 'learner' && studentTOSRequired());
            if ($needTOS) {
                echo getStudentTOSAgreeRow();
            }
            echo '<div class="submit"><input type="submit" value="' . _('Create Account') . '"></div>' . "\n";

            $requiredrules = array(
                'curSID' => '{depends: function(element) {return $("#SID").val()==""}}',
                'curPW' => '{depends: function(element) {return $("#SID").val()==""}}',
                'SID' => '{depends: function(element) {return $("#SID").val()!=""}}',
                'pw1' => '{depends: function(element) {return $("#SID").val()!=""}}',
                'pw2' => '{depends: function(element) {return $("#SID").val()!=""}}',
                'firstname' => '{depends: function(element) {return $("#SID").val()!=""}}',
                'lastname' => '{depends: function(element) {return $("#SID").val()!=""}}',
                'email' => '{depends: function(element) {return $("#SID").val()!=""}}',
            );
            $extrareq = array('curSID', 'curPW');
            if ($needTOS) {
                $extrareq[] = 'agree';
                $requiredrules['agree'] = '{depends: function(element) {return $("#SID").val()!=""}}';
            }
            showNewUserValidation('pageform', $extrareq, $requiredrules);
        } else {
            echo '<p>' . sprintf(_('If you do not already have an account on %s, please visit the site to request an account.'), Sanitize::encodeStringForDisplay($installname)) . '</p>';
            echo '<script type="text/javascript"> $(function() {
                $("#pageform").validate({errorElement: "span",
                    rules: {
                        curSID: {required: true},
                        curPW: {required: true}
                    },
                    submitHandler: function(el,evt) {return submitlimiter(evt);}
                });
            });</script>';
        }
    }

    echo "</form>\n";
    if ($needTOS) {
        showStudentTOSText();
    }
    require_once __DIR__ . '/../footer.php';
    exit;
}
