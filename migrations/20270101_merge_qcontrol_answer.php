<?php
// Merge deprecated imas_questionset.qcontrol and imas_questionset.answer into control,
// matching course/moddataset.php's merge behavior, and blank out qcontrol/answer.
// Safe to re-run (idempotent) and safe to run while existing code still reads those columns.

if (!empty($isDBsetup)) {
    return true;
}

try {
    // Skip if the deprecated columns have already been dropped.
    $chk = $DBH->query("SHOW COLUMNS FROM `imas_questionset` WHERE Field IN ('qcontrol', 'answer', 'control')");
    if ($chk === false) {
        echo "<p>Query failed checking imas_questionset columns: " . implode(' ', $DBH->errorInfo()) . "</p>";
        return false;
    }
    $colTypes = array();
    while ($row = $chk->fetch(PDO::FETCH_ASSOC)) {
        $colTypes[strtolower($row['Field'])] = strtolower($row['Type']);
    }
    if (!isset($colTypes['qcontrol']) || !isset($colTypes['answer'])) {
        echo '<p>imas_questionset.qcontrol/answer already removed; skipped</p>';
        return true;
    }

    // Non-locking scan to collect only the IDs with non-empty qcontrol or answer,
    // and check whether any merged row would exceed the 65,535-byte TEXT limit.
    $stm = $DBH->query("SELECT id,
        (OCTET_LENGTH(control) + OCTET_LENGTH(qcontrol) + OCTET_LENGTH(answer) + 4 > 65535) AS needs_mediumtext
        FROM imas_questionset
        WHERE OCTET_LENGTH(qcontrol) > 0 OR OCTET_LENGTH(answer) > 0");
    if ($stm === false) {
        echo "<p>Query failed scanning imas_questionset: " . implode(' ', $DBH->errorInfo()) . "</p>";
        return false;
    }

    $ids = array();
    $needsMediumtext = false;
    while ($row = $stm->fetch(PDO::FETCH_NUM)) {
        $ids[] = (int) $row[0];
        if (!empty($row[1])) {
            $needsMediumtext = true;
        }
    }
    $stm->closeCursor();

    if (count($ids) === 0) {
        echo '<p style="color: green;">✓ no imas_questionset rows needed qcontrol/answer merge</p>';
        return true;
    }

    // Only widen control to MEDIUMTEXT if a merged row on this install would exceed TEXT's 65,535-byte limit.
    if ($needsMediumtext && isset($colTypes['control']) && $colTypes['control'] === 'text') {
        $alter = 'ALTER TABLE `imas_questionset` MODIFY COLUMN `control` MEDIUMTEXT NOT NULL';
        $res = $DBH->query($alter);
        if ($res === false) {
            echo "<p>Query failed: ($alter) : " . implode(' ', $DBH->errorInfo()) . "</p>";
            return false;
        }
    }

    // Merge in batches of 500 IDs directly in SQL to avoid locking non-matching rows
    // and avoid round-tripping TEXT columns through PHP.
    $batchSize = 500;
    $updated = 0;
    foreach (array_chunk($ids, $batchSize) as $chunk) {
        $placeholders = implode(',', array_fill(0, count($chunk), '?'));
        $sql = "UPDATE imas_questionset
            SET control = CONCAT_WS(?,
                    IF(OCTET_LENGTH(control) > 0, control, NULL),
                    IF(qcontrol REGEXP '[^[:space:]]', qcontrol, NULL),
                    IF(answer REGEXP '[^[:space:]]', answer, NULL)
                ),
                qcontrol = '',
                answer = ''
            WHERE id IN ($placeholders)
              AND (OCTET_LENGTH(qcontrol) > 0 OR OCTET_LENGTH(answer) > 0)";
        $upd = $DBH->prepare($sql);
        if ($upd === false || $upd->execute(array_merge(array("\n\n"), $chunk)) === false) {
            $err = $upd ? implode(' ', $upd->errorInfo()) : implode(' ', $DBH->errorInfo());
            echo "<p>Query failed merging imas_questionset batch: $err</p>";
            return false;
        }
        $updated += $upd->rowCount();
    }

    echo '<p style="color: green;">✓ merged qcontrol/answer into control for ' . $updated . ' questions</p>';
    return true;
} catch (PDOException $e) {
    echo '<p>Migration failed: ' . htmlspecialchars($e->getMessage()) . '</p>';
    return false;
}
