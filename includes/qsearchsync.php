<?php
/**
 * Sync helpers for the narrow `imas_qsearch` table (trigger-free).
 *
 * `imas_qsearch` stores only non-deleted (`deleted = 0`) rows from `imas_questionset`
 * with the searchable/filterable metadata columns and a precomputed `resflags` bitmask.
 * All helpers silently no-op if `imas_qsearch` has not been created yet (SQLSTATE 42S02)
 * so rolling deployments remain safe before upgrade.php runs.
 */

/**
 * Compute the 1-byte resource/help bitmask matching includes/questionsearch.php:
 *   1  = has video extref (starts with 'video' or contains youtube.com / youtu.be)
 *   2  = has captioned video extref (video entry contains '!!1')
 *   4  = has non-video extref
 *   8  = has written example (hasSolution && (solutionopts & 2) == 2)
 *   16 = has detailed solution (hasSolution && (solutionopts & 5) == 5)
 */
function qsearchCalcResflags(string $extref, bool $hasSolution, int $solutionopts): int
{
    $flags = 0;
    if ($extref !== '') {
        $parts = explode('~~', $extref);
        foreach ($parts as $v) {
            if (substr($v, 0, 5) === 'video'
                || strpos($v, 'youtube.com') !== false
                || strpos($v, 'youtu.be') !== false
            ) {
                $flags |= 1;
                if (strpos($v, '!!1') !== false) {
                    $flags |= 2;
                }
            } elseif ($v !== '') {
                $flags |= 4;
            }
        }
    }
    if ($hasSolution) {
        if (($solutionopts & 2) === 2) {
            $flags |= 8;
        }
        if (($solutionopts & 5) === 5) {
            $flags |= 16;
        }
    }
    return $flags;
}

/**
 * Internal helper: returns true if the PDOException indicates `imas_qsearch`
 * does not exist yet (MySQL 1146 / SQLSTATE 42S02).
 */
function qsearchIsMissingTableError(PDOException $e): bool
{
    return $e->getCode() === '42S02' || strpos($e->getMessage(), '1146') !== false;
}

/**
 * Track whether we've already observed `imas_qsearch` missing in this request
 * so we don't issue repeated failing queries before upgrade.php runs.
 */
function &qsearchTableMissingFlag(): bool
{
    static $missing = false;
    return $missing;
}

/**
 * Build CREATE TABLE SQL for `imas_qsearch` (exact types from setupdb.php
 * and migrations/20200401_avgscore_fields.php).
 */
function qsearchCreateTableSQL(): string
{
    return <<<SQL
CREATE TABLE IF NOT EXISTS `imas_qsearch` (
  `id` INT(10) UNSIGNED NOT NULL PRIMARY KEY,
  `uniqueid` BIGINT(16) UNSIGNED NOT NULL DEFAULT '0',
  `lastmoddate` INT(10) UNSIGNED NOT NULL DEFAULT '0',
  `ownerid` INT(10) UNSIGNED NOT NULL DEFAULT '0',
  `userights` TINYINT(1) UNSIGNED NOT NULL DEFAULT '2',
  `description` VARCHAR(254) NOT NULL DEFAULT '',
  `author` VARCHAR(512) NOT NULL DEFAULT '',
  `qtype` VARCHAR(20) NOT NULL DEFAULT '',
  `replaceby` INT(10) UNSIGNED NOT NULL DEFAULT '0',
  `broken` TINYINT(1) UNSIGNED NOT NULL DEFAULT '0',
  `isrand` TINYINT(1) UNSIGNED NOT NULL DEFAULT '1',
  `meantime` DOUBLE NOT NULL DEFAULT '0',
  `vartime` DOUBLE NOT NULL DEFAULT '0',
  `meanscore` DOUBLE NOT NULL DEFAULT '0',
  `meantimen` INT(10) NOT NULL DEFAULT '0',
  `meanscoren` INT(10) NOT NULL DEFAULT '0',
  `resflags` TINYINT(3) UNSIGNED NOT NULL DEFAULT '0',
  INDEX `idx_owner_lastmod` (`ownerid`, `lastmoddate`),
  INDEX `idx_lastmod` (`lastmoddate`),
  INDEX `idx_uniqueid` (`uniqueid`),
  INDEX `idx_broken` (`broken`),
  FULLTEXT INDEX `descidx` (`description`),
  FULLTEXT INDEX `authoridx` (`author`)
) ENGINE=InnoDB ROW_FORMAT=DYNAMIC COMMENT='Narrow search index table for non-deleted imas_questionset rows'
SQL;
}

/**
 * Upsert a batch of fetched imas_questionset rows (already filtered to deleted=0)
 * into `imas_qsearch`.
 */
function qsearchUpsertRows(PDO $DBH, array $rows): int
{
    if (count($rows) === 0) {
        return 0;
    }
    $missing =& qsearchTableMissingFlag();
    if ($missing) {
        return 0;
    }

    $upserted = 0;
    foreach (array_chunk($rows, 500) as $chunk) {
        $vals = [];
        $placeholders = [];
        foreach ($chunk as $r) {
            $resflags = qsearchCalcResflags(
                (string)($r['extref'] ?? ''),
                !empty($r['hassoln']),
                intval($r['solutionopts'] ?? 0)
            );
            $desc = (string)($r['description'] ?? '');
            if (strlen($desc) > 254) {
                $desc = mb_substr($desc, 0, 254, 'UTF-8');
            }
            $author = (string)($r['author'] ?? '');
            if (strlen($author) > 512) {
                $author = mb_substr($author, 0, 512, 'UTF-8');
            }
            $placeholders[] = '(?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)';
            array_push(
                $vals,
                intval($r['id']),
                $r['uniqueid'] ?? 0,
                intval($r['lastmoddate'] ?? 0),
                intval($r['ownerid'] ?? 0),
                intval($r['userights'] ?? 2),
                $desc,
                $author,
                (string)($r['qtype'] ?? ''),
                intval($r['replaceby'] ?? 0),
                intval($r['broken'] ?? 0),
                intval($r['isrand'] ?? 1),
                (float)($r['meantime'] ?? 0),
                (float)($r['vartime'] ?? 0),
                (float)($r['meanscore'] ?? 0),
                intval($r['meantimen'] ?? 0),
                intval($r['meanscoren'] ?? 0),
                $resflags
            );
        }
        $sql = 'INSERT INTO `imas_qsearch` ('
            . 'id, uniqueid, lastmoddate, ownerid, userights, description, author, '
            . 'qtype, replaceby, broken, isrand, meantime, vartime, meanscore, '
            . 'meantimen, meanscoren, resflags'
            . ') VALUES ' . implode(',', $placeholders)
            . ' ON DUPLICATE KEY UPDATE '
            . 'uniqueid=VALUES(uniqueid), lastmoddate=VALUES(lastmoddate), ownerid=VALUES(ownerid), '
            . 'userights=VALUES(userights), description=VALUES(description), author=VALUES(author), '
            . 'qtype=VALUES(qtype), replaceby=VALUES(replaceby), broken=VALUES(broken), '
            . 'isrand=VALUES(isrand), meantime=VALUES(meantime), vartime=VALUES(vartime), '
            . 'meanscore=VALUES(meanscore), meantimen=VALUES(meantimen), meanscoren=VALUES(meanscoren), '
            . 'resflags=VALUES(resflags)';
        try {
            $stm = $DBH->prepare($sql);
            if ($stm === false) {
                if ($DBH->errorCode() === '42S02') {
                    $missing = true;
                }
                return $upserted;
            }
            if ($stm->execute($vals) === false) {
                if ($stm->errorCode() === '42S02') {
                    $missing = true;
                }
                return $upserted;
            }
            $upserted += count($chunk);
        } catch (PDOException $e) {
            if (qsearchIsMissingTableError($e)) {
                $missing = true;
                return $upserted;
            }
            throw $e;
        }
    }
    return $upserted;
}

/**
 * Sync one or more `imas_questionset` IDs into `imas_qsearch`.
 * Non-deleted rows are upserted; soft-deleted or hard-deleted IDs are removed.
 *
 * @param PDO       $DBH
 * @param int|array $ids Single question ID or array of question IDs
 */
function qsearchSyncIds(PDO $DBH, $ids): void
{
    $missing =& qsearchTableMissingFlag();
    if ($missing) {
        return;
    }
    if (!is_array($ids)) {
        $ids = [$ids];
    }
    $cleanIds = [];
    foreach ($ids as $id) {
        $iv = intval($id);
        if ($iv > 0) {
            $cleanIds[$iv] = $iv;
        }
    }
    if (count($cleanIds) === 0) {
        return;
    }

    foreach (array_chunk(array_values($cleanIds), 500) as $chunk) {
        $idList = implode(',', $chunk);
        $stm = $DBH->query(
            'SELECT id, uniqueid, lastmoddate, ownerid, userights, description, author, '
            . 'qtype, replaceby, broken, isrand, meantime, vartime, meanscore, '
            . 'meantimen, meanscoren, deleted, extref, '
            . '(LENGTH(solution) > 0) AS hassoln, solutionopts '
            . "FROM imas_questionset WHERE id IN ($idList)"
        );
        if ($stm === false) {
            continue;
        }
        $toUpsert = [];
        $liveIds = [];
        while ($row = $stm->fetch(PDO::FETCH_ASSOC)) {
            $qid = intval($row['id']);
            if (intval($row['deleted']) === 0) {
                $toUpsert[] = $row;
                $liveIds[$qid] = true;
            }
        }
        if (count($toUpsert) > 0) {
            qsearchUpsertRows($DBH, $toUpsert);
            if ($missing) {
                return;
            }
        }
        $toDelete = [];
        foreach ($chunk as $cid) {
            if (!isset($liveIds[$cid])) {
                $toDelete[] = $cid;
            }
        }
        if (count($toDelete) > 0) {
            qsearchDeleteIds($DBH, $toDelete);
        }
    }
}

/**
 * Remove one or more question IDs from `imas_qsearch` (for soft-delete or hard-delete).
 *
 * @param PDO       $DBH
 * @param int|array $ids
 */
function qsearchDeleteIds(PDO $DBH, $ids): void
{
    $missing =& qsearchTableMissingFlag();
    if ($missing) {
        return;
    }
    if (!is_array($ids)) {
        $ids = [$ids];
    }
    $cleanIds = [];
    foreach ($ids as $id) {
        $iv = intval($id);
        if ($iv > 0) {
            $cleanIds[$iv] = $iv;
        }
    }
    if (count($cleanIds) === 0) {
        return;
    }

    foreach (array_chunk(array_values($cleanIds), 500) as $chunk) {
        $idList = implode(',', $chunk);
        try {
            $res = $DBH->exec("DELETE FROM `imas_qsearch` WHERE id IN ($idList)");
            if ($res === false && $DBH->errorCode() === '42S02') {
                $missing = true;
                return;
            }
        } catch (PDOException $e) {
            if (qsearchIsMissingTableError($e)) {
                $missing = true;
                return;
            }
            throw $e;
        }
    }
}

/**
 * Fast PK-to-PK sync for running usage stats (meantime/vartime/meanscore) on student submissions.
 */
function qsearchSyncStats(PDO $DBH, int $qsetid): void
{
    $missing =& qsearchTableMissingFlag();
    if ($missing || $qsetid <= 0) {
        return;
    }
    try {
        $stm = $DBH->prepare(
            'UPDATE `imas_qsearch` AS qs '
            . 'JOIN `imas_questionset` AS iq ON qs.id = iq.id '
            . 'SET qs.meantime = iq.meantime, qs.vartime = iq.vartime, '
            . 'qs.meantimen = iq.meantimen, qs.meanscore = iq.meanscore, '
            . 'qs.meanscoren = iq.meanscoren '
            . 'WHERE qs.id = ?'
        );
        if ($stm === false) {
            if ($DBH->errorCode() === '42S02') {
                $missing = true;
            }
            return;
        }
        if ($stm->execute([$qsetid]) === false && $stm->errorCode() === '42S02') {
            $missing = true;
        }
    } catch (PDOException $e) {
        if (qsearchIsMissingTableError($e)) {
            $missing = true;
            return;
        }
        throw $e;
    }
}

/**
 * Fast bulk owner transfer sync in `imas_qsearch`.
 */
function qsearchSyncOwnerTransfer(PDO $DBH, int $fromOwnerId, int $toOwnerId): void
{
    $missing =& qsearchTableMissingFlag();
    if ($missing || $fromOwnerId <= 0 || $toOwnerId <= 0) {
        return;
    }
    try {
        $stm = $DBH->prepare('UPDATE `imas_qsearch` SET ownerid = ? WHERE ownerid = ?');
        if ($stm === false) {
            if ($DBH->errorCode() === '42S02') {
                $missing = true;
            }
            return;
        }
        if ($stm->execute([$toOwnerId, $fromOwnerId]) === false && $stm->errorCode() === '42S02') {
            $missing = true;
        }
    } catch (PDOException $e) {
        if (qsearchIsMissingTableError($e)) {
            $missing = true;
            return;
        }
        throw $e;
    }
}

/**
 * Backfill a primary-key range (id > $startId AND id <= $endId) from `imas_questionset`
 * into `imas_qsearch`. Returns the number of live rows upserted.
 */
function qsearchBackfillRange(PDO $DBH, int $startId, int $endId): int
{
    $stm = $DBH->prepare(
        'SELECT id, uniqueid, lastmoddate, ownerid, userights, description, author, '
        . 'qtype, replaceby, broken, isrand, meantime, vartime, meanscore, '
        . 'meantimen, meanscoren, extref, '
        . '(LENGTH(solution) > 0) AS hassoln, solutionopts '
        . 'FROM imas_questionset '
        . 'WHERE id > ? AND id <= ? AND deleted = 0'
    );
    $stm->execute([$startId, $endId]);
    $rows = $stm->fetchAll(PDO::FETCH_ASSOC);
    if (count($rows) === 0) {
        return 0;
    }
    return qsearchUpsertRows($DBH, $rows);
}
