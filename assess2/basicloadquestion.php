<?php
/*
 * IMathAS: Basic (stateless) question display endpoint
 *
 * Method: POST
 *  aid           Assessment ID
 *  cid           Course ID
 *  qn            Question number
 *  qid           imas_questions id
 *  seed          Question seed (ignored if regen)
 *  server_state  JSON: the client-held state slice for this question
 *  regen         Optional. 1 to generate a new version (new pool pick + seed)
 *  oldqids       Optional JSON array of qids used so far (for regen)
 *  oldseeds      Optional JSON array of seeds used so far (for regen)
 *  showans       Optional. 1 to show answers for all parts
 *  showansparts  Optional JSON map pn=>bool of parts to show answers for
 *  includeans    Optional. 1 to include correct answers and solution
 *  jumptoans     Optional. 1 to show all answers (implies includeans)
 *  hidescoremarkers Optional. 1 to hide correct/incorrect markers
 *
 * Returns: html, jsparams, answeights, useda11yalt, errors, the updated
 * server_state slice (including trylimit, the question writer's per-part
 * try limits in effect), qid, seed and, on regen, the new question's settings.
 */

require_once __DIR__ . '/basic_common.php';

foreach (array('aid', 'qn', 'qid') as $p) {
    if (!isset($_POST[$p]) || !is_numeric($_POST[$p])) {
        basic_error('missing_param', 'Missing parameter ' . $p);
    }
}
$aid = Sanitize::onlyInt($_POST['aid']);
$qn = Sanitize::onlyInt($_POST['qn']);
$qid = Sanitize::onlyInt($_POST['qid']);

list($assess_info, $qsid) = basic_load_question_info($aid, $qid);

$out = array();
$slice = basic_json_param('server_state');

if (!empty($_POST['regen'])) {
    $oldqids = array_map('intval', basic_json_param('oldqids'));
    $oldseeds = array_map('intval', basic_json_param('oldseeds'));
    if (count($oldseeds) == 0) {
        $oldseeds = array(intval($_POST['seed'] ?? 0));
    }
    list($qid, $seed) = $assess_info->regenQuestionAndSeed($qid, $oldseeds, $oldqids);
    $assess_info->loadQuestionSettings(array($qid), true, false);
    $qaid = $assess_info->getQuestionSetting($qid, 'assessmentid');
    if ($qaid === false || intval($qaid) !== $aid) {
        basic_error('invalid_qid');
    }
    $qsid = intval($assess_info->getQuestionSetting($qid, 'questionsetid'));
    // fresh state for the new version
    $slice = array();
    $out['question'] = $assess_info->getQuestionSettings($qid);
    $out['question']['qid'] = $qid;
    $out['question']['seed'] = $seed;
} else {
    $seed = intval($_POST['seed'] ?? ($slice['seed'] ?? 0));
}

$slice['seed'] = $seed;
$slice['qsid'] = $qsid;

// private questions show a notice in place of the question
if (count(basic_blocked_qsids(array($qsid), intval($_POST['cid']))) > 0) {
    if (isset($out['question'])) {
        $out['question'] = basic_blocked_settings($out['question']);
    }
    $out['qid'] = $qid;
    $out['seed'] = $seed;
    $out['server_state'] = $slice;
    $out['html'] = '<p class="noticetext">' . _('This question is not available for public practice.') . '</p>';
    $out['jsparams'] = array('helps' => array());
    $out['answeights'] = array(1);
    $out['useda11yalt'] = false;
    $out['errors'] = array();
    echo json_encode($out, JSON_INVALID_UTF8_IGNORE);
    exit;
}

$state = basic_slice_to_state($slice, $qn);
$a2 = new AssessStandalone($DBH);
$a2->setState($state);
$a2->setQuestionData($qsid, $assess_info->getQuestionSetData($qsid));

// per-part try limits ($trylimit): once there are tries, the ones recorded
// at scoring; before that, the ones the question generates (below).
// Mirrors AssessRecord::getQuestionObject.
$hastries = !empty($slice['partattemptn']);
$trylimit = $hastries ? basic_normalize_trylimit($slice['trylimit'] ?? array()) : array();

$options = array(
    'maxtries' => intval($assess_info->getQuestionSetting($qid, 'tries_max')),
    'maxtries_parts' => $trylimit,
    'hidescoremarkers' => !empty($_POST['hidescoremarkers'])
);
$showhints = $assess_info->getQuestionSetting($qid, 'showhints');
if ($showhints !== false) {
    $options['showhints'] = $showhints;
}
if (!empty($_POST['jumptoans'])) {
    $options['showallparts'] = true;
    $options['includeans'] = true;
} else {
    if (isset($_POST['showansparts'])) {
        // the client decides when answers show
        $options['showansparts'] = basic_json_param('showansparts');
    }
    if (!empty($_POST['showans'])) {
        $options['showans'] = true;
    }
    if (!empty($_POST['includeans'])) {
        $options['includeans'] = true;
    }
}

$disp = $a2->displayQuestion($qn, $options);

// displayQuestion may have switched to the a11y alternate
$state = $a2->getState();
$state['useda11yalt'][$qn] = $disp['useda11yalt'];

$out['qid'] = $qid;
$out['seed'] = $seed;
$out['server_state'] = basic_state_to_slice($state, $qn);
$out['server_state']['trylimit'] = $hastries ? $trylimit : basic_normalize_trylimit($disp['trylimit'] ?? array());
unset($disp['trylimit']);
$out += $disp;

echo json_encode($out, JSON_INVALID_UTF8_IGNORE);
