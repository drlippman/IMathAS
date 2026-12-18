<?php
// IMathAS: LTI 1.1 Launch Endpoint (reimplementation of bltilaunch.php)
//
// Supported OAuth consumer key types:
//   - College-wide key: username (imas_users.SID) with rights IN (11, 76, 77)
//   - Course-stored key: LTIkey_<courseid> or LTIkey_<courseid>_(0|1)
//     (_1 = LMS-authenticated learners; _0 or omitted = local account link/creation)
//
// Supported launch forms:
//   - Assessment resource launch: custom_place_aid=<aid> (optional refcid=<cid>)
//   - Folder/course launch:       custom_open_folder=<cid>-<folderid>
//   - Deep linking / Canvas content selection:
//       ContentItemSelectionRequest (optional ltiseltype=assn|link)
//       or selection_directive=select_link
//   - Bare launch (no query string): resolves existing imas_lti_placements, or
//       sends instructors to ltihome.php
//
// This file is not requested directly: it is loaded by a stub in the site root
// (bltilaunch.php), since self-URLs and form actions are built from that script's URL.

if (realpath($_SERVER['SCRIPT_FILENAME']) === __FILE__) {
    http_response_code(404);
    exit;
}

header('P3P: CP="ALL CUR ADM OUR"');
$init_skip_csrfp = true;
require_once __DIR__ . '/../init_without_validate.php';
unset($init_skip_csrfp);

require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/user.php';
require_once __DIR__ . '/placement.php';
require_once __DIR__ . '/session.php';

// If the request came in on a hostname that won't share a session cookie with
// basesiteurl's, re-send it there via 307 before starting a session on this host.
$ltiorigurl = lti11_check_launch_host();
session_start();
if (isset($CFG['static_server']) && !empty($_SESSION['static_ok'])) {
    $staticroot = $CFG['static_server'];
}

// Optional site-specific hook file
if (isset($CFG['hooks']['bltilaunch'])) {
    require_once $CFG['hooks']['bltilaunch'];
}

lti11_require_https();
if ($enablebasiclti != true) {
    echo _('BasicLTI not enabled');
    exit;
}

$atstarthasltiuserid = isset($_SESSION['ltiuserid']);
$now = time();

// 1. Postback from timezone / Assess v1 timelimit confirmation page
if (isset($_GET['launch'])) {
    lti11_handle_launch_postback($now);
}

// 2. Render timezone / Assess v1 timelimit confirmation page
if (isset($_GET['accessibility'])) {
    lti11_show_accessibility_page();
}

// 3. User account link / creation / name+TOS form or postback
if (isset($_GET['userinfo']) && isset($_SESSION['ltiuserid']) && isset($_SESSION['lti_key'])) {
    if ($_GET['userinfo'] === 'set') {
        $userid = lti11_handle_userinfo_set($now);
    } else {
        lti11_show_userinfo_form();
    }
} else if (isset($_SESSION['ltiuserid']) && !isset($_REQUEST['oauth_consumer_key'])) {
    // 4. Continuation from course-copy form (docoursecopy) or session refresh
    if (isset($_SESSION['lti_pending_userid'])) {
        $userid = intval($_SESSION['lti_pending_userid']);
        unset($_SESSION['lti_pending_userid']);
    } else if (isset($_SESSION['userid']) && !empty($_SESSION['lti_launch_complete'])) {
        $userid = intval($_SESSION['userid']);
    } else {
        lti11_report_error(_('No session recorded'));
    }
} else {
    // 5. Fresh LTI 1.1 OAuth launch
    if (empty($_REQUEST['lti_version'])) {
        lti11_report_error(_('Insufficient launch information. This might indicate your browser is set to restrict third-party cookies. Check your browser settings and try again. If you are using Safari, you may need to disable Prevent Cross-Site Tracking.'));
    }
    if (empty($_REQUEST['user_id']) || !is_string($_REQUEST['user_id'])) {
        if (isset($_REQUEST['relaunch_url'])) {
            lti11_do_112_relaunch();
        }
        lti11_report_error(_('Unable to launch - User information not provided (user_id is required)'));
    }
    $ltiuserid = $_REQUEST['user_id'];

    if (!empty($_REQUEST['tool_state'])) {
        lti11_verify_112_relaunch();
    }
    if (empty($_REQUEST['context_id']) || !is_string($_REQUEST['context_id'])) {
        lti11_report_error(_('Unable to launch - Course information not provided (context_id is required)'));
    }
    if (empty($_REQUEST['oauth_consumer_key']) || !is_string($_REQUEST['oauth_consumer_key'])) {
        lti11_report_error(_('Unable to launch - oauth_consumer_key (resource key) is required'));
    }
    $ltikey = $_REQUEST['oauth_consumer_key'];

    // Verify OAuth 1.0 signature (HMAC-SHA1 and HMAC-SHA256) and nonce
    require_once __DIR__ . '/../includes/OAuth.php';
    require_once __DIR__ . '/OAuthStore.php';

    $store = new LTI11OAuthDataStore();
    $server = new OAuthServer($store);
    $server->add_signature_method(new OAuthSignatureMethod_HMAC_SHA1());
    $server->add_signature_method(new OAuthSignatureMethod_HMAC_SHA256());

    $request = OAuthRequest::from_request(null, $ltiorigurl);
    try {
        $requestinfo = $server->verify_request($request);
    } catch (Exception $e) {
        lti11_report_error(lti11_sig_error_hint($e->getMessage(), $ltikey));
    }
    if (!$store->mark_nonce_used($request)) {
        lti11_report_error(_('Nonce already used'));
    }

    // Lock downstream code to signed parameters only
    $signedParams = lti11_use_verified_params($request, $ltiuserid, $ltikey);

    $keyinfo = lti11_parse_key($ltikey);
    $guid = empty($signedParams['tool_consumer_instance_guid']) ? 'Unknown' : $signedParams['tool_consumer_instance_guid'];
    $ltiorg = $keyinfo['shortorg'] . ':' . $guid;

    // Reset session if switching user, switching org/key, or transitioning from a non-LTI session
    if ((isset($_SESSION['userid']) || isset($_SESSION['ltiuserid'])) &&
        (!isset($_SESSION['ltiuserid']) || $_SESSION['ltiuserid'] !== $ltiuserid ||
         !isset($_SESSION['ltiorg']) || $_SESSION['ltiorg'] !== $ltiorg)
    ) {
        session_destroy();
        session_start();
        session_regenerate_id(true);
        $_SESSION = array();
        $atstarthasltiuserid = false;
    }

    lti11_clear_per_launch_session();

    // Determine launch mode (content selection takes precedence over custom_place_aid)
    $isCanvasSelect = (isset($signedParams['selection_directive']) && $signedParams['selection_directive'] === 'select_link');
    $isDeepLink = (isset($signedParams['lti_message_type']) && $signedParams['lti_message_type'] === 'ContentItemSelectionRequest');

    if ($isCanvasSelect || $isDeepLink) {
        $launchMode = 'selection';
        $keytype = ($keyinfo['type'] === 'course') ? 'gc' : 'g';

        if ($isCanvasSelect) {
            if (!lti11_is_safe_return_url($signedParams['launch_presentation_return_url'] ?? '')) {
                lti11_report_error(_('Invalid launch_presentation_return_url'));
            }
            $_SESSION['lti_selection_return'] = $signedParams['launch_presentation_return_url'];
            $_SESSION['lti_selection_return_format'] = 'Canvas';
        }
        if ($isDeepLink) {
            if (!lti11_is_safe_return_url($signedParams['content_item_return_url'] ?? '')) {
                lti11_report_error(_('Invalid content_item_return_url'));
            }
            $_SESSION['lti_selection_return'] = $signedParams['content_item_return_url'];
            $_SESSION['lti_selection_targets'] = $signedParams['accept_presentation_document_targets'] ?? '';
            $_SESSION['lti_selection_return_format'] = 'IMSdeeplink';
            $selType = $signedParams['ltiseltype'] ?? '';
            if ($selType === 'assn' || $selType === 'link') {
                $_SESSION['lti_selection_type'] = $selType;
            } else {
                $_SESSION['lti_selection_type'] = 'all';
            }
            $_SESSION['lti_selection_data'] = $signedParams['data'] ?? '';
        }
    } else if (isset($signedParams['custom_place_aid'])) {
        $launchMode = 'place_aid';
        $keytype = 'cc-a';
        $_SESSION['place_aid'] = intval($signedParams['custom_place_aid']);
        if (isset($signedParams['refcid']) && ctype_digit((string) $signedParams['refcid'])) {
            $_SESSION['lti_refcid'] = intval($signedParams['refcid']);
        }
    } else if (isset($signedParams['custom_open_folder'])) {
        if (!preg_match('/^(\d+)-(\d+)$/', (string) $signedParams['custom_open_folder'], $fm)) {
            lti11_report_error(_('invalid folder identifier in folder view launch'));
        }
        $launchMode = 'open_folder';
        $keytype = 'cc-of';
        $_SESSION['open_folder'] = [intval($fm[1]), $fm[2]];
    } else {
        $launchMode = 'bare';
        $keytype = ($keyinfo['type'] === 'course') ? 'gc' : 'g';
    }

    // Store verified launch data in session for postbacks and downstream pages
    $ltirole = lti11_parse_role($signedParams['roles'] ?? '');
    $_SESSION['ltiuserid'] = $ltiuserid;
    $_SESSION['ltiorg'] = $ltiorg;
    $_SESSION['ltirole'] = $ltirole;
    $_SESSION['lti_context_id'] = $signedParams['context_id'];
    if (!empty($signedParams['context_label'])) {
        $_SESSION['lti_context_label'] = $signedParams['context_label'];
    } else if (!empty($signedParams['context_title'])) {
        $_SESSION['lti_context_label'] = $signedParams['context_title'];
    } else {
        $_SESSION['lti_context_label'] = $signedParams['context_id'];
    }
    $_SESSION['lti_resource_link_id'] = $signedParams['resource_link_id'] ?? '';
    $_SESSION['lti_lis_result_sourcedid'] = $signedParams['lis_result_sourcedid'] ?? '';
    $_SESSION['lti_outcomeurl'] = $signedParams['lis_outcome_service_url'] ?? '';
    $_SESSION['lti_origkey'] = $ltikey;
    $_SESSION['lti_key'] = $ltikey;
    $_SESSION['lti_keylookup'] = $keyinfo['keylookup'];
    $_SESSION['lti_keytype'] = $keytype;
    $_SESSION['lti_launch_mode'] = $launchMode;
    $_SESSION['lti_keyrights'] = intval($requestinfo[0]->rights);
    $_SESSION['lti_keygroupid'] = intval($requestinfo[0]->groupid);

    // Capture LMS-supplied due date (empty value means "no due date" -> 2000000000)
    $rawDue = null;
    $hasDueParam = false;
    if (array_key_exists('custom_canvas_assignment_due_at', $signedParams)) {
        $hasDueParam = true;
        $rawDue = $signedParams['custom_canvas_assignment_due_at'];
    } else if (array_key_exists('custom_assignment_due_at', $signedParams)) {
        $hasDueParam = true;
        $rawDue = $signedParams['custom_assignment_due_at'];
    }
    if ($hasDueParam) {
        $duedate = is_string($rawDue) ? strtotime($rawDue) : false;
        $_SESSION['lti_duedate'] = ($duedate !== false) ? $duedate : 2000000000;
    }

    // Resolve local user account (or prompt via ?userinfo=ask)
    $userid = lti11_resolve_user_from_launch($signedParams, $ltiuserid, $ltiorg, $ltirole, $ltikey);
    if ($userid === null) {
        unset($_SESSION['userid'], $_SESSION['lti_pending_userid'], $_SESSION['lti_launch_complete']);
        header('Location: ' . lti11_self_url() . '?userinfo=ask');
        exit;
    }
}

// Local userid is now known
if (function_exists('onHaveLocalUser')) {
    onHaveLocalUser($userid);
}

$now = time();
$target = lti11_resolve_target($userid);

$assessLine = null;
$exceptionrow = null;
$enrollCid = null;

if ($target['type'] === 'aid') {
    list($assessLine, $exceptionrow) = lti11_apply_assess_dates($target['aid'], $userid, $now);
    $enrollCid = intval($assessLine['courseid']);
} else if ($target['type'] === 'cid' || $target['type'] === 'folder') {
    $enrollCid = intval($target['cid']);
} else if ($target['type'] === 'ltihome') {
    $enrollCid = $target['enroll_cid'];
}

if ($enrollCid !== null) {
    $enrollInfo = lti11_enroll_user($userid, $enrollCid);
} else {
    $enrollInfo = [
        'timelimitmult' => 1.0,
        'latepasses' => 0,
        'latepassmult' => 1.0,
        'setstuviewon' => false,
    ];
}

lti11_finalize_session_and_redirect($userid, $target, $assessLine, $exceptionrow, $enrollInfo, $atstarthasltiuserid, $now);
