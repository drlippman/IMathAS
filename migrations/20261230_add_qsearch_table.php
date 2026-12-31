<?php
/**
 * Add narrow `imas_qsearch` table for faster question searching
 * (enabled via $CFG['GEN']['use_qsearch_table'] = true).
 *
 * Sync is handled in PHP via includes/qsearchsync.php (no triggers or stored functions).
 */

require_once __DIR__ . '/../includes/qsearchsync.php';

$res = $DBH->query(qsearchCreateTableSQL());
if ($res === false) {
    echo "<p>Query failed creating imas_qsearch: " . print_r($DBH->errorInfo(), true) . "</p>";
    return false;
}

if (!empty($isDBsetup)) {
    echo "<p style='color: green;'>&#10003; Created imas_qsearch table</p>";
    return true;
}

// Existing install: backfill imas_qsearch if not already populated.
// For very large databases (>200k rows) run via web, skip inline backfill to avoid timeouts
// and direct the admin to run the chunked CLI backfill utility instead.
$existingQsCnt = intval($DBH->query('SELECT COUNT(*) FROM imas_qsearch')->fetchColumn());
$liveQsetCnt = intval($DBH->query('SELECT COUNT(*) FROM imas_questionset WHERE deleted = 0')->fetchColumn());

if ($liveQsetCnt === 0) {
    echo "<p style='color: green;'>&#10003; Created imas_qsearch table</p>";
    return true;
}

if ($existingQsCnt >= $liveQsetCnt) {
    echo "<p style='color: green;'>&#10003; imas_qsearch table already populated ({$existingQsCnt} rows)</p>";
    return true;
}

if (php_sapi_name() !== 'cli' && $liveQsetCnt > 200000) {
    echo "<p style='color: green;'>&#10003; Created imas_qsearch table. Because imas_questionset has {$liveQsetCnt} rows, "
        . "please run <code>php util/setup_qsearch_table.php --backfill</code> from the command line "
        . "before enabling <code>\$CFG['GEN']['use_qsearch_table'] = true;</code>.</p>";
    return true;
}

$maxId = intval($DBH->query('SELECT COALESCE(MAX(id), 0) FROM imas_questionset')->fetchColumn());
$batch = 5000;
$curId = 0;
$total = 0;
while ($curId < $maxId) {
    $nextId = min($maxId, $curId + $batch);
    $total += qsearchBackfillRange($DBH, $curId, $nextId);
    $curId = $nextId;
}

echo "<p style='color: green;'>&#10003; Created and populated imas_qsearch table ({$total} rows)</p>";
return true;
