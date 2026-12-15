<?php
/*
 * IMathAS: Shared bootstrap for the stateless "basic" practice assessment app.
 * No login, no database writes.  Client holds all state.
 * Modeled on multiembedq2.php.
 *
 * Include from basicloadassess.php, basicloadquestion.php, basicscorequestion.php
 * and basic.php.
 */

$init_skip_csrfp = true;
require_once __DIR__ . '/../init_without_validate.php';
require_once __DIR__ . '/AssessInfo.php';
require_once __DIR__ . '/AssessStandalone.php';

$assessver = 2;
$courseUIver = 2;
$assessUIver = 2;
$_SESSION = array();
$_SESSION['secsalt'] = $CFG['GEN']['embedsecret'] ?? "12345";
$myrights = 5;
$cid = 'basic';
$courseenddate = 2000000000;
$latepasshrs = 24;

// user preferences: defaults, overridden by cookie / request for graphdisp
$prefdefaults = array(
    'mathdisp' => 6, // katex
    'graphdisp' => 1,
    'drawentry' => 1,
    'useed' => 1,
    'livepreview' => 1);
$prefcookie = array();
if (!empty($_COOKIE["embedq2userprefs"])) {
    $prefcookie = json_decode($_COOKIE["embedq2userprefs"], true);
    if (!is_array($prefcookie)) {
        $prefcookie = array();
    }
}
$_SESSION['userprefs'] = array();
foreach ($prefdefaults as $key => $def) {
    if (isset($prefcookie[$key])) {
        $_SESSION['userprefs'][$key] = filter_var($prefcookie[$key], FILTER_SANITIZE_NUMBER_INT);
    } else {
        $_SESSION['userprefs'][$key] = $def;
    }
}
if (isset($_REQUEST['graphdisp'])) {
    $_SESSION['userprefs']['graphdisp'] = filter_var($_REQUEST['graphdisp'], FILTER_SANITIZE_NUMBER_INT);
    $_SESSION['userprefs']['drawentry'] = $_SESSION['userprefs']['graphdisp'];
}
// anonymous mode allows no uploads: no rich text editor (essay), and file
// upload answer boxes are replaced with a notice
$_SESSION['userprefs']['useed'] = 0;
$GLOBALS['basic_nofileupload'] = true;
foreach (array('graphdisp', 'mathdisp', 'useed') as $key) {
    $_SESSION[$key] = $_SESSION['userprefs'][$key];
}

// defaults used by question display
$eqnhelper = 4;
$useeqnhelper = 4;
$showtips = 2;

// CORS
if ($_SERVER['HTTP_HOST'] == 'localhost') {
  //to help with development, while vue runs on 8080
  if (!empty($CFG['assess2-use-vue-dev'])) {
    header('Access-Control-Allow-Origin: '. $CFG['assess2-use-vue-dev-address']);
  }
  header("Access-Control-Allow-Credentials: true");
  header("Access-Control-Allow-Methods: POST, GET, OPTIONS");
  header("Access-Control-Allow-Headers: Origin");
} 
if (empty($_POST['redirect'])) {
  header('Content-Type: application/json; charset=utf-8');
  // server already likely delivers this, but no harm in being explicit
  header('Cache-Control: no-store, no-cache, must-revalidate');
  header('X-Content-Type-Options: nosniff');
}

/**
 * Output a JSON error and stop
 */
function basic_error($code, $details = '') {
    echo json_encode(['error' => $code, 'error_details' => $details]);
    exit;
}

/**
 * Verify that the assessment may be taken anonymously, in the course given by
 * the cid request parameter: it must be available, the current version, have
 * no password, and be in a block with public level 2 (taking into account
 * levels inherited from, or lowered by, parent blocks).  Exits with an error
 * if not.  Returns the course id.
 */
function basic_check_public($aid) {
    global $DBH;
    $cid = $_REQUEST['cid'] ?? '';
    if (!is_numeric($cid)) {
        basic_error('missing_param', 'Missing parameter cid');
    }
    $cid = intval($cid);
    require_once __DIR__ . '/../includes/publicaccess.php';
    if (!assessIsPublic($DBH, $aid, $cid)) {
        basic_error('not_public');
    }
    return $cid;
}

/**
 * Find questions that can't be shown in public practice: private (userights=0)
 * questions not owned by the course owner or any teacher of the course.
 * @param array $qsids  imas_questionset ids
 * @param int $cid      course id
 * @return array  the blocked ids, as ints
 */
function basic_blocked_qsids($qsids, $cid) {
    global $DBH;
    if (count($qsids) == 0) {
        return array();
    }
    $qsids = array_values(array_map('intval', $qsids));
    $ph = Sanitize::generateQueryPlaceholders($qsids);
    $stm = $DBH->prepare("SELECT id FROM imas_questionset WHERE id IN ($ph) AND userights=0
        AND ownerid NOT IN (SELECT ownerid FROM imas_courses WHERE id=?)
        AND ownerid NOT IN (SELECT userid FROM imas_teachers WHERE courseid=?)");
    $stm->execute(array_merge($qsids, array($cid, $cid)));
    return array_map('intval', $stm->fetchAll(PDO::FETCH_COLUMN, 0));
}

/**
 * Question settings for a blocked question: with no tries or versions, the
 * front-end offers no submit, jump to answer, or retry buttons.
 */
function basic_blocked_settings($q) {
    // keep penalties on earlier versions unchanged when tries_max is zeroed
    if (($q['retry_penalty_after'] ?? '') === 'last') {
        $q['retry_penalty_after'] = $q['tries_max'];
    }
    $q['tries_max'] = 0;
    $q['regens_max'] = 0;
    $q['jump_to_answer'] = 0;
    return $q;
}

/**
 * Decode a JSON POST parameter to an array (empty array if missing/invalid)
 */
function basic_json_param($name) {
    if (!isset($_POST[$name])) {
        return array();
    }
    $v = json_decode($_POST[$name], true);
    return is_array($v) ? $v : array();
}

/**
 * Build an AssessStandalone state from a client-held slice for a single
 * question.  Arrays are keyed by the real question number $qn, so form field
 * names stay consistent; other questions are simply absent (and so appear as
 * unanswered / -1 to any cross-question reference).
 *
 * Slice keys: seed, qsid, useda11yalt, stuanswers, stuanswersval,
 *  scorenonzero, scoreiscorrect, partattemptn, rawscore, wrongfmt, and
 *  trylimit (per-part try limits; not part of the state, so the endpoints
 *  handle it, not this)
 */
function basic_slice_to_state($slice, $qn) {
    $state = array(
        'seeds' => array($qn => intval($slice['seed'])),
        'qsid' => array($qn => intval($slice['qsid'])),
        'useda11yalt' => array($qn => !empty($slice['useda11yalt'])),
        'stuanswers' => array(),
        'stuanswersval' => array(),
        'scorenonzero' => array(),
        'scoreiscorrect' => array(),
        'partattemptn' => array($qn => array()),
        'rawscores' => array($qn => array()),
        'wrongfmt' => array()
    );
    if (isset($slice['stuanswers'])) {
        $state['stuanswers'][$qn + 1] = $slice['stuanswers'];
    }
    if (isset($slice['stuanswersval'])) {
        $state['stuanswersval'][$qn + 1] = $slice['stuanswersval'];
    }
    foreach (array('scorenonzero', 'scoreiscorrect') as $f) {
        if (isset($slice[$f])) {
            $state[$f][$qn + 1] = $slice[$f];
        }
    }
    // JSON object keys come back as strings; normalize part indices to ints
    foreach (array('partattemptn' => 'partattemptn', 'rawscore' => 'rawscores') as $sf => $stf) {
        if (!empty($slice[$sf]) && is_array($slice[$sf])) {
            foreach ($slice[$sf] as $pn => $v) {
                $state[$stf][$qn][intval($pn)] = $v;
            }
        }
    }
    if (!empty($slice['wrongfmt']) && is_array($slice['wrongfmt'])) {
        $state['wrongfmt'][$qn] = array();
        foreach ($slice['wrongfmt'] as $pn => $v) {
            $state['wrongfmt'][$qn][intval($pn)] = $v;
        }
    }
    return $state;
}

/**
 * Extract the client-held slice for question $qn from an AssessStandalone state
 */
function basic_state_to_slice($state, $qn) {
    return array(
        'seed' => $state['seeds'][$qn],
        'qsid' => $state['qsid'][$qn],
        'useda11yalt' => !empty($state['useda11yalt'][$qn]),
        'stuanswers' => $state['stuanswers'][$qn + 1] ?? null,
        'stuanswersval' => $state['stuanswersval'][$qn + 1] ?? null,
        'scorenonzero' => $state['scorenonzero'][$qn + 1] ?? -1,
        'scoreiscorrect' => $state['scoreiscorrect'][$qn + 1] ?? -1,
        'partattemptn' => !empty($state['partattemptn'][$qn]) ? $state['partattemptn'][$qn] : (object) array(),
        'rawscore' => !empty($state['rawscores'][$qn]) ? $state['rawscores'][$qn] : (object) array(),
        'wrongfmt' => !empty($state['wrongfmt'][$qn]) ? $state['wrongfmt'][$qn] : (object) array()
    );
}

/**
 * Normalize a list of the question writer's per-part try limits ($trylimit),
 * pn => limit, as it comes from a display or score result, or back from the
 * client in a state slice: int keys and values, only limits of at least 1.
 */
function basic_normalize_trylimit($trylimit) {
    $out = array();
    if (is_array($trylimit)) {
        foreach ($trylimit as $pn => $v) {
            if (is_numeric($pn) && is_numeric($v) && intval($v) >= 1) {
                $out[intval($pn)] = intval($v);
            }
        }
        ksort($out);
    }
    return $out;
}

/**
 * Try limit for part $pn: the question writer's $trylimit for the part, if
 * any, capped at tries_max; otherwise tries_max.
 * Mirrors AssessRecord::getPartTriesMax.
 * @param array $trylimit  pn => limit, from the state slice
 * @param int $tries_max   the question's tries_max setting
 * @param int $pn          part number
 * @return int
 */
function basic_part_tries_max($trylimit, $tries_max, $pn) {
    if (is_array($trylimit) && isset($trylimit[$pn])) {
        return min(intval($trylimit[$pn]), intval($tries_max));
    }
    return intval($tries_max);
}

/**
 * Load an AssessInfo for $aid with no user/availability handling, and verify
 * that question $qid (an imas_questions id) belongs to it.
 * Returns array($assess_info, $qsid) ; exits with an error if invalid.
 */
function basic_load_question_info($aid, $qid) {
    $cid = basic_check_public($aid);
    $assess_info = new AssessInfo($GLOBALS['DBH'], $aid, $cid, false);
    $assess_info->loadQuestionSettings(array($qid), true, false);
    $qaid = $assess_info->getQuestionSetting($qid, 'assessmentid');
    if ($qaid === false || intval($qaid) !== intval($aid)) {
        basic_error('invalid_qid');
    }
    $qsid = $assess_info->getQuestionSetting($qid, 'questionsetid');
    return array($assess_info, intval($qsid));
}

/**
 * Decide which parts should show answers, from the question's show-answer
 * settings and the (post-scoring) state slice.  Mirrors
 * AssessRecord::getQuestionHtml.
 * @param array $qsettings  from AssessInfo::getQuestionSettings
 * @param array $answeights part weights
 * @param array $slice      state slice (partattemptn, rawscore, trylimit)
 * @param bool $showscores  whether scores are visible yet
 * @param bool $force       show all answers
 * @param bool $jumped      jump-to-answer was used
 * @return array pn=>bool
 */
function basic_compute_showansparts($qsettings, $answeights, $slice, $showscores, $force, $jumped) {
    $out = array();
    $jumped = $jumped && !empty($qsettings['jump_to_answer']);
    $showans = $qsettings['showans'];
    $partlimits = basic_normalize_trylimit($slice['trylimit'] ?? array());
    foreach (array_keys($answeights) as $pn) {
        $trylimit = basic_part_tries_max($partlimits, $qsettings['tries_max'], $pn);
        $n = intval($slice['partattemptn'][$pn] ?? 0);
        $lastraw = $slice['rawscore'][$pn] ?? null;
        if ($force || $jumped) {
            $show = true;
        } else if ($showans === 'never') {
            $show = false;
        } else if ($showans === 'after_lastattempt' && $n >= $trylimit) {
            $show = true;
        } else if ($showans === 'with_score' && $showscores && $n >= $trylimit) {
            $show = true;
        } else if ($showans === 'after_n' && $n >= ($qsettings['showans_aftern'] ?? 0)) {
            $show = true;
        } else if (($showans === 'after_lastattempt' || $showans === 'after_n') &&
            $n > 0 && $lastraw == 1
        ) {
            $show = true;
        } else {
            $show = false;
        }
        $out[$pn] = $show;
    }
    return $out;
}
