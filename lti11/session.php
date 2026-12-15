<?php
// IMathAS: LTI 1.1 session finalization, timezone/timelimit postback, and target redirects

/**
 * Establish (or reuse) the authenticated session with all required LTI session state,
 * then either redirect directly to the target or via ?accessibility=ask to capture
 * browser timezone / display Assess v1 timelimit confirmation.
 */
function lti11_finalize_session_and_redirect(
    int $userid,
    array $target,
    ?array $assessLine,
    ?array $exceptionrow,
    array $enrollInfo,
    bool $atstarthasltiuserid,
    int $now
): void {
    global $DBH, $CFG;

    $SESS = $_SESSION;

    if (!empty($_SESSION['userid'])) {
        if (intval($_SESSION['userid']) !== $userid || !$atstarthasltiuserid) {
            // Different user or switching from non-LTI session -> clean session
            session_destroy();
            session_start();
            session_regenerate_id(true);
            $_SESSION = array();
            $createnewsession = true;
        } else {
            if (!isset($_SESSION['mathdisp'])) {
                require_once __DIR__ . '/../includes/userprefs.php';
                generateuserprefs($userid);
            }
            $createnewsession = false;
        }
    } else {
        session_regenerate_id(true);
        $_SESSION = array();
        $createnewsession = true;
    }

    // Clear stale item/selection fields when reusing an existing session
    unset(
        $_SESSION['ltitlwrds'],
        $_SESSION['lticanuselatepass'],
        $_SESSION['ltiitemcid'],
        $_SESSION['lti_duedate'],
        $_SESSION['lti_selection_return'],
        $_SESSION['lti_selection_targets'],
        $_SESSION['lti_selection_return_format'],
        $_SESSION['lti_selection_type'],
        $_SESSION['lti_selection_data'],
        $_SESSION['lti_launch_get'],
        $_SESSION['open_folder'],
        $_SESSION['stuview']
    );

    $tlwrds = '';
    $aver = 2;

    if ($target['type'] === 'aid') {
        $aid = intval($target['aid']);
        $cid = intval($assessLine['courseid']);
        $stm = $DBH->prepare("SELECT timelimit,ver FROM imas_assessments WHERE id=:id");
        $stm->execute(array(':id' => $aid));
        list($timelimit, $aver) = $stm->fetch(PDO::FETCH_NUM) ?: [0, 1];
        $timelimit = intval(abs($timelimit * $enrollInfo['timelimitmult']));

        if ($timelimit > 0 && $aver == 1) {
            $tlwrds = lti11_format_timelimit($timelimit);
        }

        $_SESSION['ltitlwrds'] = $tlwrds;
        $_SESSION['ltiitemtype'] = 0;
        $_SESSION['ltiitemver'] = $aver;
        $_SESSION['ltiitemid'] = $aid;
        $_SESSION['ltiitemcid'] = $cid;

        $_SESSION['lticanuselatepass'] = false;
        if (($SESS['ltirole'] ?? 'learner') !== 'instructor' && !empty($assessLine['allowlate']) && $aver == 1 && $tlwrds !== '') {
            $stm = $DBH->prepare("SELECT latepasshrs FROM imas_courses WHERE id=:id");
            $stm->execute(array(':id' => $cid));
            $latepasshrs = floatval($stm->fetchColumn(0)) * $enrollInfo['latepassmult'];
            require_once __DIR__ . '/../includes/exceptionfuncs.php';
            $exceptionfuncs = new ExceptionFuncs($userid, $cid, true, $enrollInfo['latepasses'], $latepasshrs);
            if ($exceptionrow !== null) {
                list(, , $canuselatepass) = $exceptionfuncs->getCanUseAssessException($exceptionrow, $assessLine);
            } else {
                $canuselatepass = $exceptionfuncs->getCanUseAssessLatePass($assessLine);
            }
            $_SESSION['lticanuselatepass'] = (bool) $canuselatepass;
        }

        $_SESSION['lti_lis_result_sourcedid' . $aid] = $SESS['lti_lis_result_sourcedid'] ?? '';
    } else if ($target['type'] === 'cid') {
        $_SESSION['ltiitemtype'] = 1;
        $_SESSION['ltiitemid'] = intval($target['cid']);
    } else if ($target['type'] === 'folder') {
        $_SESSION['ltiitemtype'] = 3;
        $_SESSION['ltiitemid'] = [$target['folderid'], $target['loc'], intval($target['cid'])];
    } else {
        $_SESSION['ltiitemtype'] = -1;
        unset($_SESSION['ltiitemid']);
        if (!empty($target['launch_get_cid'])) {
            $_SESSION['lti_launch_get']['cid'] = intval($target['launch_get_cid']);
        }
    }

    // Copy verified LTI context into the authenticated session
    $_SESSION['ltiorg'] = $SESS['ltiorg'];
    $_SESSION['ltirole'] = $SESS['ltirole'];
    $_SESSION['lti_context_id'] = $SESS['lti_context_id'];
    $_SESSION['lti_context_label'] = $SESS['lti_context_label'];
    $_SESSION['lti_resource_link_id'] = $SESS['lti_resource_link_id'] ?? '';
    $_SESSION['lti_outcomeurl'] = $SESS['lti_outcomeurl'] ?? '';
    $_SESSION['lti_key'] = $SESS['lti_key'];
    $_SESSION['lti_origkey'] = $SESS['lti_origkey'];
    $_SESSION['lti_keytype'] = $SESS['lti_keytype'];
    $_SESSION['lti_keyrights'] = $SESS['lti_keyrights'];
    $_SESSION['lti_keygroupid'] = $SESS['lti_keygroupid'];
    $_SESSION['lti_keylookup'] = $SESS['lti_keylookup'];
    $_SESSION['lti_launch_mode'] = $SESS['lti_launch_mode'] ?? 'bare';
    if (isset($SESS['lti_duedate'])) {
        $_SESSION['lti_duedate'] = $SESS['lti_duedate'];
    }
    if (isset($SESS['lti_selection_return'])) {
        $_SESSION['lti_selection_return'] = $SESS['lti_selection_return'];
        $_SESSION['lti_selection_targets'] = $SESS['lti_selection_targets'] ?? '';
        $_SESSION['lti_selection_return_format'] = $SESS['lti_selection_return_format'];
        $_SESSION['lti_selection_type'] = $SESS['lti_selection_type'] ?? 'all';
        $_SESSION['lti_selection_data'] = $SESS['lti_selection_data'] ?? '';
    }
    if (isset($SESS['open_folder'])) {
        $_SESSION['open_folder'] = $SESS['open_folder'];
    }
    if (!empty($enrollInfo['setstuviewon'])) {
        $_SESSION['stuview'] = 0;
    }

    $_SESSION['ltiuserid'] = $SESS['ltiuserid'];
    $_SESSION['userid'] = $userid;
    $_SESSION['lti_launch_complete'] = true;
    $_SESSION['time'] = $now;
    $_SESSION['started'] = $now;

    if ($createnewsession) {
        // Identity here is asserted by the LMS, not by password/MFA; see validate.php
        $_SESSION['is_lti_login'] = true;
        if (isset($CFG['keep_loginlog'])) {
            require_once __DIR__ . '/../includes/LoginLogger.php';
            addLoginLog('login_success', $userid, [
                'via' => 'LTI1.1',
                'ltiuser' => [$_SESSION['ltiuserid'], $_SESSION['lti_key']],
            ]);
        }
    }

    if (!$createnewsession && !($target['type'] === 'aid' && $tlwrds !== '')) {
        $stm = $DBH->prepare("UPDATE imas_users SET lastaccess=:lastaccess WHERE id=:id");
        $stm->execute(array(':lastaccess' => $now, ':id' => $userid));
        lti11_redirect_to_target($_SESSION['ltiitemtype'], $_SESSION['ltiitemid'] ?? null, $userid, $now, true);
    }

    header('Location: ' . lti11_self_url() . '?accessibility=ask');
    exit;
}

/**
 * Render the ?accessibility=ask page: captures browser timezone (and shows
 * Assess v1 timed-assessment confirmation + optional LatePass link), then posts
 * to ?launch=true.
 */
function lti11_show_accessibility_page(): void {
    global $imasroot, $staticroot, $installname, $CFG, $coursetheme, $mathimgurl;

    if (empty($_SESSION['userid']) || empty($_SESSION['lti_key']) || !isset($_SESSION['ltiitemtype'])) {
        lti11_report_error(_('No authorized session exists. This is most likely caused by your browser blocking third-party cookies.  Please adjust your browser settings and try again. If you are using Safari, you may need to disable Prevent Cross-Site Tracking.'));
    }

    $flexwidth = true;
    $nologo = true;
    $placeinhead = '<script type="text/javascript" src="' . $staticroot . '/javascript/jstz_min.js?v=121426"></script>';
    require_once __DIR__ . '/../header.php';

    $isTimedV1 = ($_SESSION['ltiitemtype'] == 0 && !empty($_SESSION['ltitlwrds']));

    echo '<h3>' . sprintf(_('Connecting to %s'), Sanitize::encodeStringForDisplay($installname)) . '</h3>';
    echo '<form id="postbackform" method="post" action="' . Sanitize::encodeStringForDisplay(lti11_self_path()) . '?launch=true"';
    if ($isTimedV1) {
        $confirmMsg = 'This assessment has a time limit of '
            . Sanitize::encodeStringForJavascript($_SESSION['ltitlwrds'])
            . '.  Click OK to start or continue working on the assessment.';
        echo ' onsubmit="' . Sanitize::encodeStringForDisplay('return confirm("' . $confirmMsg . '")') . '">';
        echo '<p class="noticetext">' . sprintf(_('This assessment has a time limit of %s.'), Sanitize::encodeStringForDisplay($_SESSION['ltitlwrds'])) . '</p>';
        echo '<div class="textright"><input type="submit" class="primary" value="' . _('Continue') . '" /></div>';

        if (!empty($_SESSION['lticanuselatepass']) && !empty($_SESSION['ltiitemcid'])) {
            echo '<p><a href="' . $imasroot . '/course/redeemlatepass.php?from=ltitimelimit&cid='
                . Sanitize::encodeUrlParam($_SESSION['ltiitemcid'])
                . '&aid=' . Sanitize::encodeUrlParam($_SESSION['ltiitemid']) . '">'
                . _('Use LatePass') . '</a></p>';
        }
    } else {
        echo '>';
    }

    echo '<input type="hidden" name="orig_linkid" value="' . Sanitize::encodeStringForDisplay($_SESSION['lti_resource_link_id'] ?? '') . '"/>';
    echo '<input type="hidden" name="lti_csrf_token" value="' . Sanitize::encodeStringForDisplay(lti11_get_postback_token()) . '"/>';
    ?>
    <div id="settings"><noscript><?php echo sprintf(_('JavaScript is not enabled.  JavaScript is required for %s. Please enable JavaScript and reload this page'), Sanitize::encodeStringForDisplay($installname)); ?></noscript></div>
    <input type="hidden" id="tzoffset" name="tzoffset" value="" />
    <input type="hidden" id="tzname" name="tzname" value="" />
    <script type="text/javascript">
        $(function() {
            var thedate = new Date();
            document.getElementById("tzoffset").value = thedate.getTimezoneOffset();
            var tz = jstz.determine();
            document.getElementById("tzname").value = tz.name();
            <?php
            if (!$isTimedV1) {
                echo 'document.getElementById("postbackform").submit();';
            }
            ?>
        });
    </script>
    </form>
    <?php
    require_once __DIR__ . '/../footer.php';
    exit;
}

/**
 * Handle POST to ?launch=true from the accessibility/timezone page.
 */
function lti11_handle_launch_postback(int $now): void {
    global $DBH, $CFG;

    if (empty($_SESSION['userid']) || empty($_SESSION['lti_key']) || !isset($_SESSION['ltiitemtype'])) {
        lti11_report_error(_('No authorized session exists. This is most likely caused by your browser blocking third-party cookies.  Please adjust your browser settings and try again. If you are using Safari, you may need to disable Prevent Cross-Site Tracking.'));
    }
    lti11_verify_postback_token();

    $userid = intval($_SESSION['userid']);
    if (empty($_POST['tzname']) && (!isset($_POST['tzoffset']) || $_POST['tzoffset'] === '')) {
        echo _('Uh oh, something went wrong.  Please go back and try again');
        exit;
    }
    if (isset($_POST['tzname']) && is_string($_POST['tzname'])) {
        $_SESSION['logintzname'] = Sanitize::simpleASCII($_POST['tzname']);
    }
    if (($_POST['orig_linkid'] ?? '') != ($_SESSION['lti_resource_link_id'] ?? '')) {
        echo _('Uh oh, something went wrong.  Please go back and try again') . '. ';
        echo _('You may have launched too many assignments too quickly.');
        exit;
    }

    // Note: generateuserprefs() may override $_POST['tzname'] with a saved fixed timezone preference
    require_once __DIR__ . '/../includes/userprefs.php';
    generateuserprefs($userid);

    $stm = $DBH->prepare('UPDATE imas_users SET lastaccess=:lastaccess WHERE id=:id');
    $stm->execute(array(':lastaccess' => $now, ':id' => $userid));

    $_SESSION['tzoffset'] = floatval($_POST['tzoffset'] ?? 0);
    $_SESSION['tzname'] = isset($_POST['tzname']) && is_string($_POST['tzname'])
        ? Sanitize::simpleASCII($_POST['tzname'])
        : '';
    if (isset($CFG['static_server']) && !empty($_POST['static_check'])) {
        $_SESSION['static_ok'] = 1;
    }

    lti11_redirect_to_target($_SESSION['ltiitemtype'], $_SESSION['ltiitemid'] ?? null, $userid, $now, false);
}

/**
 * Redirect to the final destination based on ltiitemtype and ltiitemid.
 */
function lti11_redirect_to_target(int $itemtype, $itemid, int $userid, int $now, bool $direct): void {
    global $DBH;

    if ($itemtype === 0) {
        $aid = intval($itemid);
        $stm = $DBH->prepare('SELECT courseid,ver FROM imas_assessments WHERE id=:aid');
        $stm->execute(array(':aid' => $aid));
        list($cid, $aver) = $stm->fetch(PDO::FETCH_NUM) ?: [false, null];
        if ($cid === false) {
            lti11_report_error(_('This assignment does not appear to exist anymore.') . " (Debug info: 1-$aid)");
        }
        if (($_SESSION['ltirole'] ?? '') === 'learner') {
            require_once __DIR__ . '/../includes/ContentTrack.php';
            ContentTrack::add($userid, $cid, 'assesslti', $aid, '', $now);
        }
        if ($aver > 1) {
            header('Location: ' . $GLOBALS['basesiteurl'] . "/assess2/?cid=$cid&aid=$aid");
        } else {
            $extra = $direct ? '&ltilaunch=true' : '';
            header('Location: ' . $GLOBALS['basesiteurl'] . "/assessment/showtest.php?cid=$cid&id=$aid$extra");
        }
    } else if ($itemtype === 1) {
        $cid = intval($itemid);
        header('Location: ' . $GLOBALS['basesiteurl'] . "/course/course.php?cid=$cid");
    } else if ($itemtype === 3) {
        $cid = intval($itemid[2]);
        $folder = (string) $itemid[1];
        $extra = $direct ? 'checksess=true&' : '';
        header('Location: ' . $GLOBALS['basesiteurl'] . "/course/course.php?{$extra}cid=$cid&folder=" . urlencode($folder));
    } else {
        // Instructors only (content selection / deep linking / unplaced launch)
        header('Location: ' . $GLOBALS['basesiteurl'] . '/ltihome.php');
    }
    exit;
}
