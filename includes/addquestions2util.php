<?php

// Get existing questions in assessment as json
// If called with data, include itemorder, showhints, showwork, intro
function getQuestionsAsJSON($cid, $aid, $data=null)
{   
    global $DBH, $userid, $groupid, $adminasteacher, $aver;

    if ($data === null) {
        $stm = $DBH->prepare("SELECT itemorder,showhints,showwork,intro FROM imas_assessments WHERE id=:id AND courseid=:cid");
        $stm->execute(array(':id' => $aid, ':cid'=>$cid));
        $data = $stm->fetch(PDO::FETCH_ASSOC);
        if ($data === false) {
            echo 'Invalid aid';
            exit;
        }
        $data['showwork'] = ($data['showwork'] & 3);
    }
    $ln = 1;

    // Format of imas_assessments.intro is a JSON representation like
    // [ "original (main) intro text",
    //  { displayBefore:  question number to display before,
    //    displayUntil:  last question number to display it for
    //    text:  the actual text to show
    //    ispage: is this is a page break (0 or 1)
    //    pagetitle: page title text
    //  },
    //  ...
    // ]
    $text_segments = array();
    $introconvertmsg = '';
    if (($introjson = json_decode($data['intro'], true)) !== null) { //is json intro
        //$text_segments = array_slice($introjson,1); //remove initial Intro text
        for ($i = 0; $i < count($introjson); $i++) {
            if (isset($introjson[$i]['displayBefore'])) {
                if (!isset($text_segments[$introjson[$i]['displayBefore']])) {
                    $text_segments[$introjson[$i]['displayBefore']] = array();
                }
                $text_segments[$introjson[$i]['displayBefore']][] = $introjson[$i];
            }
        }
    } else {
        if (strpos($data['intro'], '[Q ') !== false || strpos($data['intro'], '[QUESTION ') !== false) {
            $introconvertmsg = '<p>' . sprintf(_('It appears this assessment is using an older [Q #] or [QUESTION #] tag. You can %sconvert that into a new format%s if you would like.'), '<a href="convertintro.php?cid=' . $cid . '&aid=' . $aid . '">', '</a>') . '</p>';
        }
    }

    $grp0Selected = "";
    if (isset($_SESSION['groupopt' . $aid])) {
        $grp = $_SESSION['groupopt' . $aid];
        $grp1Selected = ($grp == 1) ? " selected" : "";
    } else {
        $grp = 0;
        $grp0Selected = " selected";
    }

    $questionjsarr = array();
    $existingq = array();
    $query = "SELECT iq.id,iq.questionsetid,iqs.description,iqs.userights,iqs.ownerid,";
    $query .= "iqs.qtype,iq.points,iq.withdrawn,iqs.extref,imas_users.groupid,iq.showhints,";
    $query .= "iq.showwork,iq.rubric,iqs.solution,iqs.solutionopts,iqs.meantime,iqs.meanscore,";
    $query .= "iqs.vartime,iq.attempts,iq.penalty,iq.regen,iq.showans,";
    $query .= "iqs.meantimen,iq.extracredit,iqs.broken,iqs.isrand FROM imas_questions AS iq ";
    $query .= "JOIN imas_questionset AS iqs ON iqs.id=iq.questionsetid JOIN imas_users ON iqs.ownerid=imas_users.id ";
    $query .= "WHERE iq.assessmentid=:aid";
    $stm = $DBH->prepare($query);
    $stm->execute(array(':aid' => $aid));
    while ($line = $stm->fetch(PDO::FETCH_ASSOC)) {
        if ($line === false) {continue;} //this should never happen, but avoid issues if it does
        $existingq[] = $line['questionsetid'];
        //output item array
        if ($line['userights'] > 3 || ($line['userights'] == 3 && $line['groupid'] == $groupid) || $line['ownerid'] == $userid || $adminasteacher) { //can edit without template?
            $canedit = 1;
        } else {
            $canedit = 0;
        }
        $extrefval = 0;
        if ($aver > 1) {
            if (($line['showhints'] == -1 && ($data['showhints'] & 2) == 2) ||
                ($line['showhints'] > -1 && ($line['showhints'] & 2) == 2)
            ) {
                $extrefval += 1;
            }
            if (($line['showhints'] == -1 && ($data['showhints'] & 4) == 4) ||
                ($line['showhints'] > -1 && ($line['showhints'] & 4) == 4)
            ) {
                $extrefval += 128;
            }
        } else {
            if (($line['showhints'] == 0 && $data['showhints'] == 1) || $line['showhints'] == 2) {
                $extrefval += 1;
            }
        }
        if ($line['extref'] != '') {
            $extref = explode('~~', $line['extref']);
            $hasvid = false;
            $hasother = false;
            $hascap = false;
            foreach ($extref as $v) {
                if (strtolower(substr($v, 0, 5)) == "video" || strpos($v, 'youtube.com') !== false || strpos($v, 'youtu.be') !== false) {
                    $hasvid = true;
                    if (strpos($v, '!!1') !== false) {
                        $hascap = true;
                    }
                } else {
                    $hasother = true;
                }
            }
            //$page_questionTable[$i]['extref'] = '';
            if ($hasvid) {
                $extrefval += 4;
            }
            if ($hasother) {
                $extrefval += 2;
            }
            if ($hascap) {
                $extrefval += 16;
            }
        }
        if ($line['solution'] != '' && ($line['solutionopts'] & 2) == 2) {
            $extrefval += 8;
        }
        if (($line['showwork'] == -1 && $data['showwork'] > 0) || $line['showwork'] > 0) {
            $extrefval += 32;
        }
        if ($line['rubric'] > 0) {
            $extrefval += 64;
        }
        if ($line['isrand'] == 0) {
            $extrefval += 256;
        }

        $timeout = array();
        $timeout[0] = round($line['meantime'] / 60, 1);
        $timeout[1] = round($line['meanscore'], 1);
        $timeout[2] = round($line['meantime'] / 60, 1);
        $timeout[3] = intval($line['meantimen']);
        $timeout[4] = round(sqrt($line['vartime']) / 60, 2);

        $notdefault = '';
        if ($line['attempts'] != 9999) {
            $notdefault .= sprintf('%d tries', $line['attempts']) . '. ';
        }
        if ($line['penalty'] != '9999') {
            if ($line['penalty'][0] == 'L') {
                $notdefault .= sprintf(_('%d%% penalty after last try'), substr($line['penalty'],1)) . '. ';
            } else if ($line['penalty'][0] == 'S') {
                $n = $line['penalty'][1];
                $notdefault .= sprintf(_('%d%% penalty after %d full-credit tries'), substr($line['penalty'],2), $n) . '. ';
            } else {
                $notdefault .= sprintf(_('%d%% penalty'), $line['penalty']) . '. ';
            }
        }
        if ($line['regen'] == 1) {
            $notdefault .= _('No try similar') . '. ';
        }
        if ($line['showans'] == 'N') {
            $notdefault .= _('No show answers') . '. ';
        }

        $questionjsarr[$line['id']] = array((int) $line['id'],
            (int) $line['questionsetid'],
            Sanitize::encodeStringForDisplay($line['description']),
            Sanitize::encodeStringForDisplay($line['qtype']),
            (int) Sanitize::onlyInt($line['points']),
            (int) $canedit,
            (int) Sanitize::onlyInt($line['withdrawn']),
            (int) $extrefval,
            $timeout,
            (int)Sanitize::onlyInt($line['extracredit']),
            (int)Sanitize::onlyInt($line['broken']),
            $notdefault
        );

    }

    $apointstot = 0;
    $qncnt = 0;

    $jsarr = array();
    if ($data['itemorder'] != '') {
        $items = explode(",", $data['itemorder']);
    } else {
        $items = array();
    }
    for ($i = 0; $i < count($items); $i++) {
        if (isset($text_segments[$qncnt])) {
            foreach ($text_segments[$qncnt] as $text_seg) {
                //stupid hack: putting a couple extra unused entries in array so length>=5
                $jsarr[] = array("text", $text_seg['text'],
                    Sanitize::onlyInt($text_seg['displayUntil'] - $text_seg['displayBefore'] + 1),
                    Sanitize::onlyInt($text_seg['ispage']),
                    $text_seg['pagetitle'],
                    isset($text_seg['forntype']) ? $text_seg['forntype'] : 0);
            }
        }
        if (strpos($items[$i], '~') !== false) {
            $subs = explode('~', $items[$i]);
            if (isset($_COOKIE['closeqgrp-' . $aid]) && in_array("$i", explode(',', $_COOKIE['closeqgrp-' . $aid]))) {
                $closegrp = 0;
            } else {
                $closegrp = 1;
            }
            $qsdata = array();
            for ($j = (strpos($subs[0], '|') === false) ? 0 : 1; $j < count($subs); $j++) {
                if (!isset($questionjsarr[$subs[$j]])) {continue;} //should never happen
                $qsdata[] = $questionjsarr[$subs[$j]];
            }
            if (count($qsdata) == 0) {continue;} //should never happen
            if (strpos($subs[0], '|') === false) { //for backwards compat
                $jsarr[] = array(1, 0, $qsdata, $closegrp);
                $qncnt++;
            } else {
                $grpparts = explode('|', $subs[0]);
                $jsarr[] = array((int) Sanitize::onlyInt($grpparts[0]),
                    (int) Sanitize::onlyInt($grpparts[1]),
                    $qsdata,
                    (int) $closegrp,
                    Sanitize::encodeStringForDisplay($grpparts[2] ?? '')
                    );
                $qncnt += $grpparts[0];
            }
        } else {
            if (!isset($questionjsarr[$items[$i]])) {continue;} //should never happen
            $jsarr[] = $questionjsarr[$items[$i]];
            $qncnt++;
        }
    }
    if (isset($text_segments[$qncnt])) {
        foreach ($text_segments[$qncnt] as $j => $text_seg) {
            //stupid hack: putting a couple extra unused entries in array so length>=5
            $jsarr[] = array("text", $text_seg['text'],
                Sanitize::onlyInt($text_seg['displayUntil'] - $text_seg['displayBefore'] + 1),
                Sanitize::onlyInt($text_seg['ispage']),
                $text_seg['pagetitle'], 1);
        }
    }

    return array($jsarr, $existingq, $introconvertmsg);
}

/**
 * Count student-facing questions in an assessment itemorder string
 * (each group contributes its pick-N count).
 */
function countItemOrderQuestions($itemorder)
{
    if (!is_string($itemorder) || $itemorder === '') {
        return 0;
    }
    $qncnt = 0;
    foreach (explode(',', $itemorder) as $item) {
        if ($item === '') { continue; }
        if (strpos($item, '~') !== false) {
            $subs = explode('~', $item);
            if (strpos($subs[0], '|') !== false) {
                $grpparts = explode('|', $subs[0]);
                $qncnt += max(1, intval($grpparts[0]));
            } else {
                $qncnt++;
            }
        } else {
            $qncnt++;
        }
    }
    return $qncnt;
}

/**
 * Parse text:<aid>:<idx> tokens and load the authorized text segments from DB.
 * Returns map of token => ['text', 'ispage', 'pagetitle', 'showfor', 'forntype'].
 */
function fetchAuthorizedTextSegments($DBH, $tokens, $cid, $userid)
{
    $aids = [];
    $parsed = [];
    foreach ($tokens as $tok) {
        if (is_string($tok) && preg_match('/^text:(\d+):(\d+)$/', $tok, $m)) {
            $srcAid = intval($m[1]);
            $segIdx = intval($m[2]);
            $aids[$srcAid] = true;
            $parsed[$tok] = [$srcAid, $segIdx];
        }
    }
    if (count($aids) === 0) {
        return [];
    }
    $aidlist = implode(',', array_map('intval', array_keys($aids)));
    $stm = $DBH->prepare("SELECT id,intro FROM imas_assessments WHERE id IN ($aidlist) AND (courseid=? OR courseid IN (SELECT courseid FROM imas_teachers WHERE userid=?))");
    $stm->execute([$cid, $userid]);
    $intros = [];
    while ($row = $stm->fetch(PDO::FETCH_NUM)) {
        $decoded = json_decode($row[1], true);
        if (is_array($decoded)) {
            $intros[intval($row[0])] = $decoded;
        }
    }
    $result = [];
    foreach ($parsed as $tok => $info) {
        list($srcAid, $segIdx) = $info;
        if (isset($intros[$srcAid][$segIdx]) && is_array($intros[$srcAid][$segIdx]) && isset($intros[$srcAid][$segIdx]['displayBefore'])) {
            $seg = $intros[$srcAid][$segIdx];
            $showfor = 1;
            if (isset($seg['displayUntil'])) {
                $showfor = max(1, intval($seg['displayUntil']) - intval($seg['displayBefore']) + 1);
            }
            $result[$tok] = [
                'text' => (isset($seg['text']) && is_string($seg['text'])) ? $seg['text'] : '',
                'ispage' => !empty($seg['ispage']) ? 1 : 0,
                'pagetitle' => (isset($seg['pagetitle']) && is_string($seg['pagetitle'])) ? $seg['pagetitle'] : '',
                'showfor' => $showfor,
                'forntype' => isset($seg['forntype']) ? intval($seg['forntype']) : 0
            ];
        }
    }
    return $result;
}

/**
 * Append copied text segments to an assessment's intro JSON.
 * Drops ispage/pagetitle if destination is not displaymethod='full' or doesn't use pages
 * (unless the destination is empty and the very first added item is an ispage text item).
 */
function appendCopiedTextSegmentsToIntro($current_intro_json, $pendingSegments, $displaymethod)
{
    if (count($pendingSegments) === 0) {
        return $current_intro_json;
    }
    require_once __DIR__ . '/htmLawed.php';

    $decoded = json_decode($current_intro_json, true);
    if ($decoded !== null && is_array($decoded)) {
        $mainIntro = $decoded[0] ?? '';
        $existingSegs = array_slice($decoded, 1);
    } else {
        $mainIntro = $current_intro_json;
        $existingSegs = [];
    }

    $destUsesPages = false;
    if ($displaymethod === 'full') {
        foreach ($existingSegs as $eseg) {
            if (is_array($eseg) && !empty($eseg['ispage'])) {
                $destUsesPages = true;
                break;
            }
        }
        if (!$destUsesPages && count($existingSegs) === 0 &&
            intval($pendingSegments[0]['displayBefore']) === 0 &&
            !empty($pendingSegments[0]['ispage'])
        ) {
            $destUsesPages = true;
        }
    }

    $prevDisplayBefore = null;
    $prevShowfor = 1;
    foreach ($pendingSegments as $seg) {
        $displayBefore = intval($seg['displayBefore']);
        $qsAfter = max(0, intval($seg['qsAfter'] ?? 0));
        if ($prevDisplayBefore !== null && $displayBefore === $prevDisplayBefore) {
            $showfor = $prevShowfor;
        } else {
            $showfor = ($qsAfter > 0) ? max(1, min(intval($seg['showfor'] ?? 1), $qsAfter)) : 1;
            $prevDisplayBefore = $displayBefore;
            $prevShowfor = $showfor;
        }
        $ispage = ($destUsesPages && !empty($seg['ispage'])) ? 1 : 0;
        $pagetitle = $ispage ? strip_tags($seg['pagetitle'] ?? '') : '';
        $existingSegs[] = [
            'displayBefore' => $displayBefore,
            'displayUntil' => $displayBefore + $showfor - 1,
            'text' => myhtmlawed($seg['text'] ?? ''),
            'ispage' => $ispage,
            'pagetitle' => $pagetitle,
            'forntype' => intval($seg['forntype'] ?? 0)
        ];
    }

    array_unshift($existingSegs, $mainIntro);
    return json_encode($existingSegs, JSON_INVALID_UTF8_IGNORE);
}
