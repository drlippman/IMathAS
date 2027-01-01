<?php
// IMathAS: Question draft helpers (staging new questions and edits before saving to live)

/**
 * Decode draftdata JSON on a fetched draft row.
 */
function qdraft_hydrate(array $draft): array {
    $meta = [];
    if (!empty($draft['draftdata'])) {
        $decoded = json_decode($draft['draftdata'], true);
        if (is_array($decoded)) {
            $meta = $decoded;
        }
    }
    $draft['meta'] = $meta;
    return $draft;
}

/**
 * Check if the given user is allowed to edit an existing question.
 * Mirrors the permission checks in course/moddataset.php.
 *
 * @return array|false ['row' => live imas_questionset row + owner_groupid, 'can_change_rights' => bool]
 */
function qdraft_can_edit(PDO $DBH, int $qsetid, int $userid, int $groupid, int $myrights, bool $isadmin, bool $isgrpadmin) {
    if ($myrights < 20 || $qsetid <= 0) {
        return false;
    }
    $stm = $DBH->prepare(
        "SELECT iq.*, iu.groupid AS owner_groupid
         FROM imas_questionset AS iq
         JOIN imas_users AS iu ON iq.ownerid = iu.id
         WHERE iq.id = :id"
    );
    $stm->execute([':id' => $qsetid]);
    $row = $stm->fetch(PDO::FETCH_ASSOC);
    if ($row === false) {
        return false;
    }

    if ($isadmin) {
        return ['row' => $row, 'can_change_rights' => true];
    }
    if ($isgrpadmin) {
        if ($row['owner_groupid'] != $groupid && $row['ownerid'] != $userid && $row['userights'] <= 3) {
            return false;
        }
        $canChangeRights = ($row['owner_groupid'] == $groupid || $row['ownerid'] == $userid);
        return ['row' => $row, 'can_change_rights' => $canChangeRights];
    }

    $canEdit = ($row['ownerid'] == $userid)
        || ($row['userights'] == 3 && $row['owner_groupid'] == $groupid)
        || ($row['userights'] > 3);
    if (!$canEdit) {
        return false;
    }
    $canChangeRights = ($row['ownerid'] == $userid)
        || ($row['userights'] == 3 && $row['owner_groupid'] == $groupid);
    return ['row' => $row, 'can_change_rights' => $canChangeRights];
}

/**
 * Fetch an existing draft for an existing question (qsetid > 0, userid), or null if none exists.
 */
function qdraft_get(PDO $DBH, int $qsetid, int $userid): ?array {
    if ($qsetid <= 0 || $userid <= 0) {
        return null;
    }
    $stm = $DBH->prepare("SELECT * FROM imas_question_drafts WHERE qsetid = :qsetid AND userid = :userid LIMIT 1");
    $stm->execute([':qsetid' => $qsetid, ':userid' => $userid]);
    $draft = $stm->fetch(PDO::FETCH_ASSOC);
    if ($draft === false) {
        return null;
    }
    return qdraft_hydrate($draft);
}

/**
 * Fetch a draft by its draft ID, restricted to the owning user.
 */
function qdraft_get_by_id(PDO $DBH, int $draftid, int $userid): ?array {
    if ($draftid <= 0 || $userid <= 0) {
        return null;
    }
    $stm = $DBH->prepare("SELECT * FROM imas_question_drafts WHERE id = :id AND userid = :userid");
    $stm->execute([':id' => $draftid, ':userid' => $userid]);
    $draft = $stm->fetch(PDO::FETCH_ASSOC);
    if ($draft === false) {
        return null;
    }
    return qdraft_hydrate($draft);
}

/**
 * Load live image rows for a question in normalized list form.
 */
function qdraft_load_live_images(PDO $DBH, int $qsetid): array {
    $stm = $DBH->prepare("SELECT id, var, filename, alttext FROM imas_qimages WHERE qsetid = :qsetid ORDER BY id");
    $stm->execute([':qsetid' => $qsetid]);
    $out = [];
    while ($r = $stm->fetch(PDO::FETCH_ASSOC)) {
        $out[] = [
            'id' => (int) $r['id'],
            'var' => $r['var'],
            'filename' => $r['filename'],
            'alttext' => $r['alttext']
        ];
    }
    return $out;
}

/**
 * Convert normalized image list into moddataset.php's $images structure.
 */
function qdraft_images_to_editor_format(array $imgList): array {
    $images = ['vars' => [], 'files' => [], 'alttext' => []];
    foreach ($imgList as $img) {
        $id = (string) $img['id'];
        $images['vars'][$id] = $img['var'];
        $images['files'][$id] = $img['filename'];
        $images['alttext'][$id] = $img['alttext'];
    }
    return $images;
}

/**
 * Overlay a draft onto a live imas_questionset row (for display/testing).
 */
function qdraft_apply_to_line(array $liveLine, array $draft, PDO $DBH): array {
    $fields = [
        'description', 'userights', 'license', 'otherattribution',
        'qtype', 'control', 'qcontrol', 'qtext', 'answer', 'solution',
        'solutionopts', 'extref', 'isrand', 'a11yalttype', 'a11yalt',
        'replaceby', 'hasimg', 'lastmoddate'
    ];
    $merged = $liveLine;
    foreach ($fields as $f) {
        if (array_key_exists($f, $draft)) {
            $merged[$f] = $draft[$f];
        }
    }
    if (isset($draft['meta']['images']) && is_array($draft['meta']['images'])) {
        $merged['qimages'] = $draft['meta']['images'];
        $merged['hasimg'] = count($draft['meta']['images']) > 0 ? 1 : 0;
    }
    return $merged;
}

/**
 * Build a synthetic imas_questionset-compatible row for a brand-new/templated draft (qsetid == 0).
 */
function qdraft_build_new_line(PDO $DBH, array $draft, int $userid): array {
    $stm = $DBH->prepare("SELECT FirstName, LastName, email, groupid FROM imas_users WHERE id = :id");
    $stm->execute([':id' => $userid]);
    $u = $stm->fetch(PDO::FETCH_ASSOC);
    $author = ($u !== false) ? ($u['LastName'] . ',' . $u['FirstName']) : '';

    $base = [
        'id' => 0,
        'uniqueid' => 0,
        'adddate' => (int) ($draft['lastmoddate'] ?? time()),
        'lastmoddate' => (int) ($draft['lastmoddate'] ?? time()),
        'ownerid' => $userid,
        'groupid' => ($u !== false) ? (int) $u['groupid'] : 0,
        'email' => ($u !== false) ? $u['email'] : '',
        'author' => $author,
        'userights' => 0,
        'license' => 1,
        'description' => '',
        'qtype' => 'number',
        'control' => '',
        'qcontrol' => '',
        'qtext' => '',
        'answer' => '',
        'solution' => '',
        'extref' => '',
        'hasimg' => 0,
        'deleted' => 0,
        'avgtime' => '0',
        'ancestors' => '',
        'ancestorauthors' => '',
        'otherattribution' => '',
        'importuid' => '',
        'replaceby' => 0,
        'broken' => 0,
        'solutionopts' => 0,
        'isrand' => 0,
        'a11yalttype' => 0,
        'a11yalt' => 0,
        'positive_reviews' => 0,
        'negative_reviews' => 0
    ];

    $templateid = intval($draft['meta']['templateid'] ?? 0);
    if ($templateid > 0) {
        $stmT = $DBH->prepare("SELECT ancestors, author, ancestorauthors FROM imas_questionset WHERE id = :id");
        $stmT->execute([':id' => $templateid]);
        $tRow = $stmT->fetch(PDO::FETCH_NUM);
        if ($tRow !== false) {
            list($ancestors, $lastauthor, $ancestorauthors) = $tRow;
            $base['ancestors'] = ($ancestors !== '') ? ($templateid . ',' . $ancestors) : (string) $templateid;
            if ($ancestorauthors !== '') {
                $aaarr = explode('; ', $ancestorauthors);
                if (!in_array($lastauthor, $aaarr)) {
                    $ancestorauthors = $lastauthor . '; ' . $ancestorauthors;
                }
                $base['ancestorauthors'] = $ancestorauthors;
            } else if ($lastauthor != $author) {
                $base['ancestorauthors'] = $lastauthor;
            }
        }
    }

    return qdraft_apply_to_line($base, $draft, $DBH);
}

/**
 * Save (insert or update) a draft in imas_question_drafts.
 * - For existing questions ($qsetid > 0): updates the (qsetid, userid) draft if present (preserving base_lastmoddate), else inserts.
 * - For new/templated questions ($qsetid == 0): updates $draftid if owned by $userid, else inserts a new draft row.
 *
 * @return int The draft row ID.
 */
function qdraft_save(PDO $DBH, int $qsetid, int $userid, array $data, int $baseLastMod, int $draftid = 0): int {
    $draftdataJson = json_encode($data['meta'] ?? [], JSON_INVALID_UTF8_IGNORE);
    if ($draftdataJson === false) {
        $draftdataJson = '{}';
    }

    $existingId = 0;
    if ($qsetid > 0) {
        $stmChk = $DBH->prepare("SELECT id FROM imas_question_drafts WHERE qsetid = :qsetid AND userid = :userid LIMIT 1");
        $stmChk->execute([':qsetid' => $qsetid, ':userid' => $userid]);
        $found = $stmChk->fetchColumn(0);
        if ($found !== false) {
            $existingId = (int) $found;
        }
    } else if ($draftid > 0) {
        $stmChk = $DBH->prepare("SELECT id FROM imas_question_drafts WHERE id = :id AND userid = :userid AND qsetid = 0");
        $stmChk->execute([':id' => $draftid, ':userid' => $userid]);
        $found = $stmChk->fetchColumn(0);
        if ($found !== false) {
            $existingId = (int) $found;
        }
    }

    $params = [
        ':lastmoddate' => (int) ($data['lastmoddate'] ?? time()),
        ':description' => $data['description'] ?? '',
        ':userights' => (int) ($data['userights'] ?? 0),
        ':license' => (int) ($data['license'] ?? 1),
        ':otherattribution' => $data['otherattribution'] ?? '',
        ':qtype' => $data['qtype'] ?? '',
        ':control' => $data['control'] ?? '',
        ':qcontrol' => $data['qcontrol'] ?? '',
        ':qtext' => $data['qtext'] ?? '',
        ':answer' => $data['answer'] ?? '',
        ':solution' => $data['solution'] ?? '',
        ':solutionopts' => (int) ($data['solutionopts'] ?? 0),
        ':extref' => $data['extref'] ?? '',
        ':isrand' => (int) ($data['isrand'] ?? 0),
        ':a11yalttype' => (int) ($data['a11yalttype'] ?? 0),
        ':a11yalt' => (int) ($data['a11yalt'] ?? 0),
        ':replaceby' => (int) ($data['replaceby'] ?? 0),
        ':hasimg' => (int) ($data['hasimg'] ?? 0),
        ':draftdata' => $draftdataJson
    ];

    if ($existingId > 0) {
        $query = "UPDATE imas_question_drafts SET
            lastmoddate = :lastmoddate,
            description = :description,
            userights = :userights,
            license = :license,
            otherattribution = :otherattribution,
            qtype = :qtype,
            control = :control,
            qcontrol = :qcontrol,
            qtext = :qtext,
            answer = :answer,
            solution = :solution,
            solutionopts = :solutionopts,
            extref = :extref,
            isrand = :isrand,
            a11yalttype = :a11yalttype,
            a11yalt = :a11yalt,
            replaceby = :replaceby,
            hasimg = :hasimg,
            draftdata = :draftdata
            WHERE id = :id AND userid = :userid";
        $params[':id'] = $existingId;
        $params[':userid'] = $userid;
        $stm = $DBH->prepare($query);
        $stm->execute($params);
        return $existingId;
    }

    $query = "INSERT INTO imas_question_drafts
        (qsetid, userid, lastmoddate, base_lastmoddate, description, userights, license, otherattribution,
         qtype, control, qcontrol, qtext, answer, solution, solutionopts, extref, isrand,
         a11yalttype, a11yalt, replaceby, hasimg, draftdata)
        VALUES
        (:qsetid, :userid, :lastmoddate, :base_lastmoddate, :description, :userights, :license, :otherattribution,
         :qtype, :control, :qcontrol, :qtext, :answer, :solution, :solutionopts, :extref, :isrand,
         :a11yalttype, :a11yalt, :replaceby, :hasimg, :draftdata)";
    $params[':qsetid'] = $qsetid;
    $params[':userid'] = $userid;
    $params[':base_lastmoddate'] = $baseLastMod;
    $stm = $DBH->prepare($query);
    $stm->execute($params);
    return (int) $DBH->lastInsertId();
}

/**
 * Collect all stored image filenames referenced by a hydrated draft row
 * (both draft-uploaded files and inherited live/template images).
 */
function qdraft_collect_candidate_files(array $draft): array {
    $files = [];
    if (!empty($draft['meta']['uploaded_files']) && is_array($draft['meta']['uploaded_files'])) {
        foreach ($draft['meta']['uploaded_files'] as $fn) {
            if (is_string($fn) && $fn !== '') {
                $files[] = $fn;
            }
        }
    }
    if (!empty($draft['meta']['images']) && is_array($draft['meta']['images'])) {
        foreach ($draft['meta']['images'] as $img) {
            if (!empty($img['filename']) && is_string($img['filename'])) {
                $files[] = $img['filename'];
            }
        }
    }
    return array_values(array_unique($files));
}

/**
 * Safely delete qimage files that are no longer referenced in imas_qimages
 * or in any other row of imas_question_drafts.
 *
 * @return int Number of files deleted.
 */
function qdraft_cleanup_unused_files(PDO $DBH, array $filenames, int $excludeDraftId = 0): int {
    $candidates = array_values(array_unique(array_filter($filenames, function ($fn) {
        return is_string($fn) && $fn !== '' && substr($fn, 0, 4) !== 'http';
    })));
    if (empty($candidates)) {
        return 0;
    }
    require_once __DIR__ . '/filehandler.php';

    $stillUsed = [];
    foreach (array_chunk($candidates, 500) as $chunk) {
        $ph = implode(',', array_fill(0, count($chunk), '?'));
        $stmImg = $DBH->prepare("SELECT DISTINCT filename FROM imas_qimages WHERE filename IN ($ph)");
        $stmImg->execute($chunk);
        while ($row = $stmImg->fetch(PDO::FETCH_NUM)) {
            $stillUsed[$row[0]] = true;
        }
    }

    $toCheckDrafts = [];
    foreach ($candidates as $fn) {
        if (!isset($stillUsed[$fn])) {
            $toCheckDrafts[] = $fn;
        }
    }
    if (empty($toCheckDrafts)) {
        return 0;
    }

    $stmDraft = $DBH->prepare(
        "SELECT COUNT(*) FROM imas_question_drafts
         WHERE id <> :excludeid AND draftdata LIKE :pattern"
    );
    $toDelete = [];
    foreach ($toCheckDrafts as $fn) {
        $escaped = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $fn);
        $stmDraft->execute([
            ':excludeid' => $excludeDraftId,
            ':pattern' => '%"' . $escaped . '"%'
        ]);
        if ((int) $stmDraft->fetchColumn() > 0) {
            continue;
        }
        $toDelete[] = $fn;
    }
    if (empty($toDelete)) {
        return 0;
    }
    deleteqimages($toDelete);
    return count($toDelete);
}

/**
 * Discard a draft row (already fetched) and clean up any unreferenced image files.
 */
function qdraft_delete_row(PDO $DBH, array $draft): bool {
    $draftId = (int) $draft['id'];
    $candidateFiles = qdraft_collect_candidate_files($draft);
    $stm = $DBH->prepare("DELETE FROM imas_question_drafts WHERE id = :id");
    $stm->execute([':id' => $draftId]);

    if (!empty($candidateFiles)) {
        qdraft_cleanup_unused_files($DBH, $candidateFiles, $draftId);
    }
    return true;
}

/**
 * Discard a user's draft for an existing question (qsetid > 0).
 */
function qdraft_discard(PDO $DBH, int $qsetid, int $userid): bool {
    $draft = qdraft_get($DBH, $qsetid, $userid);
    if ($draft === null) {
        return false;
    }
    return qdraft_delete_row($DBH, $draft);
}

/**
 * Discard a user's draft by its draft ID.
 */
function qdraft_discard_by_id(PDO $DBH, int $draftid, int $userid): bool {
    $draft = qdraft_get_by_id($DBH, $draftid, $userid);
    if ($draft === null) {
        return false;
    }
    return qdraft_delete_row($DBH, $draft);
}

/**
 * Sync live imas_qimages rows for $qsetid to match $finalImages.
 * Returns the final image count. Populates $idMap with draftId => newLiveId for inserted images.
 */
function qdraft_sync_images_to_live(PDO $DBH, int $qsetid, array $finalImages, array $extraCandidateFiles = [], array &$idMap = []): int {
    $liveImages = qdraft_load_live_images($DBH, $qsetid);
    $liveById = [];
    foreach ($liveImages as $li) {
        $liveById[(string) $li['id']] = $li;
    }

    $keptLiveIds = [];
    $keptFilenames = [];
    $replacedLiveFiles = [];
    $stmUpd = $DBH->prepare("UPDATE imas_qimages SET var = :var, filename = :filename, alttext = :alttext WHERE id = :id AND qsetid = :qsetid");
    $stmIns = $DBH->prepare("INSERT INTO imas_qimages (qsetid, var, filename, alttext) VALUES (:qsetid, :var, :filename, :alttext)");

    $count = 0;
    foreach ($finalImages as $img) {
        $idStr = (string) ($img['id'] ?? '');
        $var = $img['var'] ?? '';
        $filename = $img['filename'] ?? '';
        $alttext = $img['alttext'] ?? '';
        if ($var === '' || $filename === '') {
            continue;
        }
        $keptFilenames[$filename] = true;
        if (isset($liveById[$idStr])) {
            $keptLiveIds[$idStr] = true;
            $liveFn = $liveById[$idStr]['filename'];
            if ($liveById[$idStr]['var'] !== $var || $liveFn !== $filename || $liveById[$idStr]['alttext'] !== $alttext) {
                $stmUpd->execute([
                    ':var' => $var,
                    ':filename' => $filename,
                    ':alttext' => $alttext,
                    ':id' => (int) $idStr,
                    ':qsetid' => $qsetid
                ]);
                if ($liveFn !== $filename) {
                    $replacedLiveFiles[] = $liveFn;
                }
            }
        } else {
            $stmIns->execute([
                ':qsetid' => $qsetid,
                ':var' => $var,
                ':filename' => $filename,
                ':alttext' => $alttext
            ]);
            if ($idStr !== '') {
                $idMap[$idStr] = (int) $DBH->lastInsertId();
            }
        }
        $count++;
    }

    $filesToCheck = [];
    $stmDel = $DBH->prepare("DELETE FROM imas_qimages WHERE id = :id AND qsetid = :qsetid");
    foreach ($liveById as $idStr => $li) {
        if (!isset($keptLiveIds[$idStr])) {
            $stmDel->execute([':id' => (int) $idStr, ':qsetid' => $qsetid]);
            $filesToCheck[] = $li['filename'];
        }
    }
    foreach ($replacedLiveFiles as $fn) {
        if (!isset($keptFilenames[$fn])) {
            $filesToCheck[] = $fn;
        }
    }
    foreach ($extraCandidateFiles as $fn) {
        if (!isset($keptFilenames[$fn])) {
            $filesToCheck[] = $fn;
        }
    }

    $stmHas = $DBH->prepare("UPDATE imas_questionset SET hasimg = :hasimg WHERE id = :id");
    $stmHas->execute([':hasimg' => ($count > 0 ? 1 : 0), ':id' => $qsetid]);

    if (!empty($filesToCheck)) {
        qdraft_cleanup_unused_files($DBH, $filesToCheck, 0);
    }
    return $count;
}

/**
 * Publish a fetched draft row (either new/templated qsetid==0 or edit qsetid>0) to live imas_questionset.
 *
 * @return array ['ok' => bool, 'error' => string, 'qsetid' => int, 'isNew' => bool, 'madelocal' => bool, 'imgIdMap' => array]
 */
function qdraft_publish_row(PDO $DBH, array $draft, int $userid, int $groupid, int $myrights, bool $isadmin, bool $isgrpadmin): array {
    if ($myrights < 20 || (int) $draft['userid'] !== $userid) {
        return ['ok' => false, 'error' => _('You do not have permission to modify this question.')];
    }

    $draftId = (int) $draft['id'];
    $qsetid = (int) $draft['qsetid'];
    $now = time();

    $stmUser = $DBH->prepare("SELECT FirstName, LastName FROM imas_users WHERE id = :id");
    $stmUser->execute([':id' => $userid]);
    $uRow = $stmUser->fetch(PDO::FETCH_NUM);
    $myname = ($uRow !== false) ? ($uRow[1] . ',' . $uRow[0]) : '';

    // Case 1: Brand-new or templated question draft (no live imas_questionset row yet)
    if ($qsetid === 0) {
        $mt = microtime();
        $uqid = substr($mt, 11) . substr($mt, 2, 6);
        $ancestors = '';
        $ancestorauthors = '';
        $templateid = intval($draft['meta']['templateid'] ?? 0);
        if ($templateid > 0) {
            $stmT = $DBH->prepare("SELECT ancestors, author, ancestorauthors FROM imas_questionset WHERE id = :id");
            $stmT->execute([':id' => $templateid]);
            $tRow = $stmT->fetch(PDO::FETCH_NUM);
            if ($tRow !== false) {
                list($ancestors, $lastauthor, $ancestorauthors) = $tRow;
                $ancestors = ($ancestors != '') ? ($templateid . ',' . $ancestors) : (string) $templateid;
                if ($ancestorauthors != '') {
                    $aaarr = explode('; ', $ancestorauthors);
                    if (!in_array($lastauthor, $aaarr)) {
                        $ancestorauthors = $lastauthor . '; ' . $ancestorauthors;
                    }
                } else if ($lastauthor != $myname) {
                    $ancestorauthors = $lastauthor;
                }
            }
        }

        $replaceby = ($myrights == 100) ? (int) $draft['replaceby'] : 0;
        $draftImages = (isset($draft['meta']['images']) && is_array($draft['meta']['images'])) ? $draft['meta']['images'] : [];
        $hasimg = count($draftImages) > 0 ? 1 : 0;

        $query = "INSERT INTO imas_questionset
            (uniqueid, adddate, lastmoddate, description, ownerid, author, userights, license, otherattribution,
             qtype, control, qcontrol, qtext, answer, hasimg, ancestors, ancestorauthors, extref, replaceby,
             solution, solutionopts, isrand, a11yalttype, a11yalt)
            VALUES
            (:uniqueid, :adddate, :lastmoddate, :description, :ownerid, :author, :userights, :license, :otherattribution,
             :qtype, :control, :qcontrol, :qtext, :answer, :hasimg, :ancestors, :ancestorauthors, :extref, :replaceby,
             :solution, :solutionopts, :isrand, :a11yalttype, :a11yalt)";
        $stm = $DBH->prepare($query);
        $stm->execute([
            ':uniqueid' => $uqid,
            ':adddate' => $now,
            ':lastmoddate' => $now,
            ':description' => $draft['description'],
            ':ownerid' => $userid,
            ':author' => $myname,
            ':userights' => (int) $draft['userights'],
            ':license' => (int) $draft['license'],
            ':otherattribution' => $draft['otherattribution'],
            ':qtype' => $draft['qtype'],
            ':control' => $draft['control'],
            ':qcontrol' => $draft['qcontrol'],
            ':qtext' => $draft['qtext'],
            ':answer' => $draft['answer'],
            ':hasimg' => $hasimg,
            ':ancestors' => $ancestors,
            ':ancestorauthors' => $ancestorauthors,
            ':extref' => $draft['extref'],
            ':replaceby' => $replaceby,
            ':solution' => $draft['solution'],
            ':solutionopts' => (int) $draft['solutionopts'],
            ':isrand' => (int) $draft['isrand'],
            ':a11yalttype' => (int) $draft['a11yalttype'],
            ':a11yalt' => (int) $draft['a11yalt']
        ]);
        $newQsetid = (int) $DBH->lastInsertId();
        require_once __DIR__ . '/qsearchsync.php';
        qsearchSyncIds($DBH, $newQsetid);

        // Delete draft row before image cleanup
        $stmDel = $DBH->prepare("DELETE FROM imas_question_drafts WHERE id = :id");
        $stmDel->execute([':id' => $draftId]);

        $imgIdMap = [];
        qdraft_sync_images_to_live(
            $DBH,
            $newQsetid,
            $draftImages,
            qdraft_collect_candidate_files($draft),
            $imgIdMap
        );

        // Assign libraries stored in draft (validated against user's library rights)
        $rawLibs = isset($draft['meta']['libs']) ? (string) $draft['meta']['libs'] : '';
        $libIds = array_values(array_unique(array_filter(array_map('intval', explode(',', $rawLibs)), function ($v) {
            return $v > 0;
        })));
        $okLibs = [];
        if (!empty($libIds)) {
            $ph = implode(',', array_fill(0, count($libIds), '?'));
            $stmLib = $DBH->prepare("SELECT id, ownerid, userights, groupid FROM imas_libraries WHERE id IN ($ph) AND deleted = 0");
            $stmLib->execute($libIds);
            while ($lr = $stmLib->fetch(PDO::FETCH_NUM)) {
                if ($isadmin || $lr[2] == 8 || ($lr[3] == $groupid && ($lr[2] % 3 == 2 || $isgrpadmin)) || $lr[1] == $userid) {
                    $okLibs[] = (int) $lr[0];
                }
            }
        }
        if (empty($okLibs)) {
            $okLibs = [0];
        }
        $stmInsLib = $DBH->prepare("INSERT INTO imas_library_items (libid, qsetid, ownerid, lastmoddate) VALUES (:libid, :qsetid, :ownerid, :now)");
        foreach ($okLibs as $libid) {
            $stmInsLib->execute([':libid' => $libid, ':qsetid' => $newQsetid, ':ownerid' => $userid, ':now' => $now]);
        }

        // Handle makelocal repointing if this was a local copy for a specific assessment question
        $madelocal = false;
        $makelocalid = intval($draft['meta']['makelocal'] ?? 0);
        $makelocalcid = intval($draft['meta']['makelocal_cid'] ?? 0);
        if ($makelocalid > 0 && $makelocalcid > 0) {
            $canTeachCourse = $isadmin;
            if (!$canTeachCourse) {
                $stmTch = $DBH->prepare("SELECT id FROM imas_teachers WHERE userid = :uid AND courseid = :cid");
                $stmTch->execute([':uid' => $userid, ':cid' => $makelocalcid]);
                $canTeachCourse = ($stmTch->fetchColumn(0) !== false);
            }
            if ($canTeachCourse) {
                $stmQ = $DBH->prepare("SELECT iq.id FROM imas_questions AS iq JOIN imas_assessments AS ia ON iq.assessmentid = ia.id WHERE iq.id = :id AND ia.courseid = :cid");
                $stmQ->execute([':id' => $makelocalid, ':cid' => $makelocalcid]);
                if ($stmQ->fetchColumn(0) !== false) {
                    $stmUpdQ = $DBH->prepare("UPDATE imas_questions SET questionsetid = :qsetid WHERE id = :id");
                    $stmUpdQ->execute([':qsetid' => $newQsetid, ':id' => $makelocalid]);
                    $madelocal = true;
                }
            }
        }

        return [
            'ok' => true,
            'error' => '',
            'qsetid' => $newQsetid,
            'isNew' => true,
            'madelocal' => $madelocal,
            'imgIdMap' => $imgIdMap
        ];
    }

    // Case 2: Updating an existing live question (qsetid > 0)
    $perm = qdraft_can_edit($DBH, $qsetid, $userid, $groupid, $myrights, $isadmin, $isgrpadmin);
    if ($perm === false) {
        return ['ok' => false, 'error' => _('You do not have permission to modify this question.')];
    }

    $live = $perm['row'];
    $canChangeRights = $perm['can_change_rights'];

    $userights = $canChangeRights ? (int) $draft['userights'] : (int) $live['userights'];
    $license = $canChangeRights ? (int) $draft['license'] : (int) $live['license'];
    $otherattribution = $canChangeRights ? $draft['otherattribution'] : $live['otherattribution'];
    $replaceby = ($myrights == 100) ? (int) $draft['replaceby'] : (int) $live['replaceby'];

    $author = $live['author'];
    if ($myname !== '') {
        $namelist = ($author === '') ? [] : explode(', mb ', $author);
        if (!in_array($myname, $namelist)) {
            $namelist[] = $myname;
        }
        $author = implode(', mb ', $namelist);
    }

    $undelete = !empty($draft['meta']['undelete']) && ($myrights == 100 || $live['ownerid'] == $userid);

    $query = "UPDATE imas_questionset SET
        description = :description,
        author = :author,
        userights = :userights,
        license = :license,
        otherattribution = :otherattribution,
        qtype = :qtype,
        control = :control,
        qcontrol = :qcontrol,
        solution = :solution,
        isrand = :isrand,
        qtext = :qtext,
        answer = :answer,
        lastmoddate = :lastmoddate,
        extref = :extref,
        replaceby = :replaceby,
        solutionopts = :solutionopts,
        a11yalttype = :a11yalttype,
        a11yalt = :a11yalt";
    if ($undelete) {
        $query .= ", deleted = 0";
    }
    $query .= " WHERE id = :id";

    $stm = $DBH->prepare($query);
    $stm->execute([
        ':description' => $draft['description'],
        ':author' => $author,
        ':userights' => $userights,
        ':license' => $license,
        ':otherattribution' => $otherattribution,
        ':qtype' => $draft['qtype'],
        ':control' => $draft['control'],
        ':qcontrol' => $draft['qcontrol'],
        ':solution' => $draft['solution'],
        ':isrand' => (int) $draft['isrand'],
        ':qtext' => $draft['qtext'],
        ':answer' => $draft['answer'],
        ':lastmoddate' => $now,
        ':extref' => $draft['extref'],
        ':replaceby' => $replaceby,
        ':solutionopts' => (int) $draft['solutionopts'],
        ':a11yalttype' => (int) $draft['a11yalttype'],
        ':a11yalt' => (int) $draft['a11yalt'],
        ':id' => $qsetid
    ]);
    require_once __DIR__ . '/qsearchsync.php';
    qsearchSyncIds($DBH, $qsetid);

    if (!empty($draft['meta']['cleara11yreviews'])) {
        $stm = $DBH->prepare("DELETE FROM imas_a11yreviews WHERE qsetid = ?");
        $stm->execute([$qsetid]);
        $stm = $DBH->prepare("UPDATE imas_questionset SET a11ystatus = a11ystatus & ~2 WHERE id = ?");
        $stm->execute([$qsetid]);
    }

    // Delete the draft row before image cleanup so unused draft uploads are not seen as still referenced
    $stm = $DBH->prepare("DELETE FROM imas_question_drafts WHERE id = :id");
    $stm->execute([':id' => $draftId]);

    $imgIdMap = [];
    if (isset($draft['meta']['images']) && is_array($draft['meta']['images'])) {
        qdraft_sync_images_to_live(
            $DBH,
            $qsetid,
            $draft['meta']['images'],
            qdraft_collect_candidate_files($draft),
            $imgIdMap
        );
    }

    if ($myrights == 100 && $replaceby != 0) {
        $q1 = 'UPDATE imas_questions JOIN imas_assessments ON imas_assessments.id=imas_questions.assessmentid '
            . 'LEFT JOIN imas_assessment_sessions ON imas_questions.assessmentid = imas_assessment_sessions.assessmentid '
            . 'SET imas_questions.questionsetid=:replaceby WHERE imas_assessments.ver=1 AND '
            . 'imas_assessment_sessions.id IS NULL AND imas_questions.questionsetid=:questionsetid';
        $stm = $DBH->prepare($q1);
        $stm->execute([':replaceby' => $replaceby, ':questionsetid' => $qsetid]);

        $q2 = 'UPDATE imas_questions JOIN imas_assessments ON imas_assessments.id=imas_questions.assessmentid '
            . 'LEFT JOIN imas_assessment_records ON imas_questions.assessmentid = imas_assessment_records.assessmentid '
            . 'SET imas_questions.questionsetid=:replaceby WHERE imas_assessments.ver>1 AND '
            . 'imas_assessment_records.userid IS NULL AND imas_questions.questionsetid=:questionsetid';
        $stm = $DBH->prepare($q2);
        $stm->execute([':replaceby' => $replaceby, ':questionsetid' => $qsetid]);
    }

    return [
        'ok' => true,
        'error' => '',
        'qsetid' => $qsetid,
        'isNew' => false,
        'madelocal' => false,
        'imgIdMap' => $imgIdMap
    ];
}

/**
 * Publish a saved draft for an existing question (qsetid > 0).
 */
function qdraft_publish(PDO $DBH, int $qsetid, int $userid, int $groupid, int $myrights, bool $isadmin, bool $isgrpadmin): array {
    $draft = qdraft_get($DBH, $qsetid, $userid);
    if ($draft === null) {
        return ['ok' => false, 'error' => _('No draft found to publish.')];
    }
    return qdraft_publish_row($DBH, $draft, $userid, $groupid, $myrights, $isadmin, $isgrpadmin);
}

/**
 * Publish a saved draft by its draft ID (works for both new/templated qsetid==0 and existing qsetid>0).
 */
function qdraft_publish_by_id(PDO $DBH, int $draftid, int $userid, int $groupid, int $myrights, bool $isadmin, bool $isgrpadmin): array {
    $draft = qdraft_get_by_id($DBH, $draftid, $userid);
    if ($draft === null) {
        return ['ok' => false, 'error' => _('No draft found to publish.')];
    }
    return qdraft_publish_row($DBH, $draft, $userid, $groupid, $myrights, $isadmin, $isgrpadmin);
}

/**
 * Check if a question is currently used in at least one assessment owned by another instructor.
 */
function qdraft_is_used_by_others(PDO $DBH, int $qsetid, int $userid): bool {
    if ($qsetid <= 0) {
        return false;
    }
    $query = "SELECT imas_questions.id
              FROM imas_questions, imas_assessments, imas_courses
              WHERE imas_assessments.id = imas_questions.assessmentid
                AND imas_assessments.courseid = imas_courses.id
                AND imas_questions.questionsetid = :questionsetid
                AND imas_courses.ownerid <> :userid
              LIMIT 1";
    $stm = $DBH->prepare($query);
    $stm->execute([':questionsetid' => $qsetid, ':userid' => $userid]);
    return ($stm->fetchColumn(0) !== false);
}

/**
 * Validate and store an uploaded question image from $_FILES[$fileKey].
 * Mirrors the upload handling in course/moddataset.php.
 *
 * @return array|null ['var' => string, 'filename' => string, 'alttext' => string] on success, null if no upload or error.
 */
function qdraft_handle_image_upload(string $fileKey, string $newvarRaw, string $newaltRaw, array $disallowedvar, string &$errmsg): ?array {
    if (empty($_FILES[$fileKey]['name'])) {
        return null;
    }
    $newvar = preg_replace('/[^\w\[\]]/', '', $newvarRaw);
    if (!is_uploaded_file($_FILES[$fileKey]['tmp_name'])) {
        switch ($_FILES[$fileKey]['error']) {
            case 1:
            case 2:
                $errmsg .= _('The file you are trying to upload is too big.');
                break;
            case 3:
                $errmsg .= _('The file you are trying upload was only partially uploaded.');
                break;
            default:
                $errmsg .= _('There was a problem with your upload.');
                break;
        }
        return null;
    }
    if (trim($newvar) === '') {
        $errmsg .= '<p>' . _('Need to specify variable for image to be referenced by') . '</p>';
        return null;
    }
    if (in_array($newvar, $disallowedvar)) {
        $errmsg .= '<p>' . sprintf(_('%s is not an allowed variable name'), Sanitize::encodeStringForDisplay($newvar)) . '</p>';
        return null;
    }
    $userfilename = preg_replace('/[^\w\.\-]/', '', basename(str_replace('\\', '/', $_FILES[$fileKey]['name'])));
    $result_array = getimagesize($_FILES[$fileKey]['tmp_name']);
    $extension = strtolower(pathinfo($_FILES[$fileKey]['name'], PATHINFO_EXTENSION));
    $mimetype = mime_content_type($_FILES[$fileKey]['tmp_name']);
    $is_alt_img = (in_array($mimetype, ['image/svg+xml']) && in_array($extension, ['svg']));
    if ($result_array === false && !$is_alt_img) {
        $errmsg .= '<p>' . _('File is not image file') . '</p>';
        return null;
    }
    require_once __DIR__ . '/filehandler.php';
    $filename = storeuploadedqimage($fileKey, $userfilename);
    if ($filename === false) {
        $errmsg .= '<p>' . _('Error uploading image file!') . '</p>';
        return null;
    }
    return [
        'var' => $newvar,
        'filename' => $filename,
        'alttext' => Sanitize::stripHtmlTags($newaltRaw)
    ];
}
