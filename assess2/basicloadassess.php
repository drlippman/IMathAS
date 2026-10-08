<?php
/*
 * IMathAS: Basic (stateless) assessment launch endpoint
 *
 * Method: GET
 *  aid   Assessment ID
 *
 * Returns: assessInfo-shaped object, including the ordered question list
 * with seeds.  Nothing is stored server-side.
 */

require_once __DIR__ . '/basic_common.php';

if (!isset($_GET['aid']) || !is_numeric($_GET['aid'])) {
    basic_error('missing_param', 'Missing parameter aid');
}
$aid = Sanitize::onlyInt($_GET['aid']);
$cid = basic_get_cid($aid);
if ($cid === false) {
    basic_error('invalid_aid');
}

// load settings and all questions; skip exceptions/password/prereq
$assess_info = new AssessInfo($DBH, $aid, $cid, 'all');
$assess_info->processIntro();

$include_from_assess_info = array(
    'name', 'summary', 'intro', 'interquestion_text', 'resources', 'category_urls',
    'points_possible', 'showcat', 'displaymethod', 'submitby',
    'timelimit', 'timelimit_type', 'overtime_grace', 'drillsettings',
    'showscores', 'noprint', 'retake_penalty'
);
$out = $assess_info->extractSettings($include_from_assess_info);

// features that need a user or a server record are off
$out['help_features'] = array('message' => false, 'forum' => 0);
$out['allowed_attempts'] = 1;
$out['available'] = 'yes';
$out['isgroup'] = 0;
$out['can_view_all'] = false;
$out['is_teacher'] = false;
$out['is_lti'] = false;
$out['is_diag'] = false;
$out['has_password'] = false;
$out['userid'] = 0;
$out['showwork'] = 0;

$out['summary'] = filter($out['summary'] ?? '');
$out['intro'] = filter($out['intro'] ?? '');
foreach ($out['interquestion_text'] as $k => $v) {
    $out['interquestion_text'][$k]['text'] = filter($v['text']);
}

// choose questions and seeds (as practice, so no "same for all students" collisions)
list($qids, $seeds) = $assess_info->assignQuestionsAndSeeds(true);

$questions = array();
foreach ($qids as $qn => $qid) {
    $q = $assess_info->getQuestionSettings($qid);
    if ($q === false) {
        continue;
    }
    $q['qid'] = $qid;
    $q['questionsetid'] = intval($q['questionsetid']);
    $q['seed'] = $seeds[$qn];
    $q['withdrawn'] = 0;
    $q['regen'] = 0;
    $q['singlescore'] = false; // learned when scoring
    $q['showwork'] = 0;
    // regens_max is only supplied for by_question; the client needs it either way
    $q['regens_max'] = $q['regens_max'] ?? $assess_info->getQuestionSetting($qid, 'regens_max');
    $questions[] = $q;
}
$out['questions'] = $questions;

$out['useMQ'] = (!isset($_SESSION['userprefs']['useeqed']) ||
    $_SESSION['userprefs']['useeqed'] == 1);
$out['srready'] = ($_SESSION['userprefs']['graphdisp'] == 0 &&
    $_SESSION['userprefs']['drawentry'] == 0);

echo json_encode($out, JSON_INVALID_UTF8_IGNORE);
