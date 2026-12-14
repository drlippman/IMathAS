<?php
/*
 * IMathAS: Basic (stateless) question scoring endpoint
 *
 * Method: POST
 *  aid           Assessment ID
 *  cid           Course ID
 *  toscoreqn     JSON: {qn: [parts to score], ...} as sent by the existing front-end
 *  qids          JSON: {qn: imas_questions id}
 *  server_states JSON: {qn: client-held state slice}
 *  qn#, qn#-val, tc#, qs#  The usual answer form fields
 *  showscores    1 if scores (correct/incorrect markers) are visible yet
 *  forceans      Optional JSON {qn: bool}: show all answers
 *  jumped        Optional JSON {qn: bool}: jump-to-answer was used
 *
 * Returns: {questions: {qn: {scores, raw, answeights, allans, errors,
 *   scoreMethod, server_state, disp}}}, where disp is the re-displayed
 *   question (html, jsparams, ...) reflecting the new score.
 * No tries enforcement here; the client enforces tries_max, and the per-part
 * limits from the question writer's $trylimit (server_state.trylimit).
 */

require_once __DIR__ . '/basic_common.php';

if (!isset($_POST['aid']) || !is_numeric($_POST['aid'])) {
    basic_error('missing_param', 'Missing parameter aid');
}
$aid = Sanitize::onlyInt($_POST['aid']);
$toscoreqn = basic_json_param('toscoreqn');
$qids = basic_json_param('qids');
$slices = basic_json_param('server_states');
if (count($toscoreqn) == 0) {
    basic_error('nothing_submitted');
}
$forceans = basic_json_param('forceans');
$jumped = basic_json_param('jumped');

$cid = basic_check_public($aid);
$assess_info = new AssessInfo($DBH, $aid, $cid, false);

// validate that every question belongs to this assessment, and load code
$qidlist = array();
foreach ($toscoreqn as $qn => $parts) {
    if (!isset($qids[$qn]) || !isset($slices[$qn]) || !is_numeric($qn)) {
        basic_error('invalid_submission');
    }
    $qidlist[] = intval($qids[$qn]);
}
$assess_info->loadQuestionSettings($qidlist, true, false);

$out = array('questions' => array());
foreach ($toscoreqn as $qn => $parts) {
    $qn = intval($qn);
    $qid = intval($qids[$qn]);
    $qaid = $assess_info->getQuestionSetting($qid, 'assessmentid');
    if ($qaid === false || intval($qaid) !== $aid) {
        basic_error('invalid_qid');
    }
    $qsid = intval($assess_info->getQuestionSetting($qid, 'questionsetid'));
    if (count(basic_blocked_qsids(array($qsid), $cid)) > 0) {
        basic_error('question_unavailable');
    }

    $slice = $slices[$qn];
    $slice['qsid'] = $qsid;
    $parts_to_score = array();
    foreach ($parts as $pn) {
        $parts_to_score[intval($pn)] = true;
    }

    $a2 = new AssessStandalone($DBH);
    $a2->setState(basic_slice_to_state($slice, $qn));
    $a2->setQuestionData($qsid, $assess_info->getQuestionSetData($qsid));

    $res = $a2->scoreQuestion($qn, $parts_to_score);
    // the question writer's per-part try limits, as of this scoring, are
    // what later tries are checked against; see AssessRecord::setPartTryLimits
    $trylimit = basic_normalize_trylimit($res['trylimit'] ?? array());
    unset($res['trylimit']);
    $res['server_state'] = basic_state_to_slice($a2->getState(), $qn);
    $res['server_state']['trylimit'] = $trylimit;

    // redisplay the scored question, so no second request is needed.  Which
    // answers show is decided here from the updated state.
    $qsettings = $assess_info->getQuestionSettings($qid);
    $newslice = $res['server_state'];
    $showansparts = basic_compute_showansparts($qsettings, $res['answeights'], $newslice,
        !empty($_POST['showscores']), !empty($forceans[$qn]), !empty($jumped[$qn]));
    $anyshown = in_array(true, $showansparts, true);
    $options = array(
        'maxtries' => intval($qsettings['tries_max']),
        'maxtries_parts' => $trylimit,
        'hidescoremarkers' => empty($_POST['showscores']),
        'showansparts' => $showansparts,
        'includeans' => $anyshown
    );
    $showhints = $assess_info->getQuestionSetting($qid, 'showhints');
    if ($showhints !== false) {
        $options['showhints'] = $showhints;
    }
    $res['disp'] = $a2->displayQuestion($qn, $options);
    // displayQuestion may have switched to the a11y alternate
    $st = $a2->getState();
    $st['useda11yalt'][$qn] = $res['disp']['useda11yalt'];
    $res['server_state'] = basic_state_to_slice($st, $qn);
    $res['server_state']['trylimit'] = $trylimit;
    unset($res['disp']['trylimit']);
    $out['questions'][$qn] = $res;
}

echo json_encode($out, JSON_INVALID_UTF8_IGNORE);
