<?php
/**
 * CLI utility to backfill, verify, or incrementally reconcile the narrow
 * `imas_qsearch` table used when $CFG['GEN']['use_qsearch_table'] = true.
 *
 * The table itself is created automatically by migrations/20261230_add_qsearch_table.php
 * on new installs and upgrades. Use this CLI script for throttled chunked backfills
 * on large databases (e.g. 1M+ rows), periodic reconciliation, or status checks.
 *
 * Typical large-DB rollout:
 *   1. Run upgrade.php (creates imas_qsearch; skips web backfill if >200k rows)
 *      or run: php util/setup_qsearch_table.php --create
 *   2. php util/setup_qsearch_table.php --backfill --batch=10000 --sleep=100
 *   3. php util/setup_qsearch_table.php --status
 *   4. Set $CFG['GEN']['use_qsearch_table'] = true; in config.php
 */

if (php_sapi_name() !== 'cli') {
    http_response_code(403);
    echo "This script must be run from the command line.\n";
    exit(1);
}

@set_time_limit(0);
ini_set('max_execution_time', '0');

require_once __DIR__ . '/../init_without_validate.php';
require_once __DIR__ . '/../includes/qsearchsync.php';

$DBH->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

$opts = getopt('', [
    'create',
    'backfill',
    'sync-since::',
    'reconcile',
    'status',
    'print-sql',
    'batch::',
    'sleep::',
    'start-id::',
    'help',
]);

if (isset($opts['help']) || empty($opts)) {
    echo <<<USAGE
Usage: php util/setup_qsearch_table.php [options]

Actions:
  --print-sql             Print CREATE TABLE SQL for imas_qsearch (no changes made)
  --create                Create imas_qsearch table if it does not exist
  --backfill              Backfill imas_qsearch from imas_questionset in throttled PK chunks
  --sync-since=UNIX_TS    Sync all questions with lastmoddate >= UNIX_TS (also removes deleted)
  --reconcile             Remove any deleted/orphaned rows in imas_qsearch and add missing rows
  --status                Compare row counts and table sizes between imas_questionset and imas_qsearch

Backfill options:
  --batch=10000           ID range per chunk (default: 10000)
  --sleep=100             Milliseconds to sleep between chunks (default: 100)
  --start-id=0            Resume backfill from imas_questionset.id > N (default: 0)

USAGE;
    exit(0);
}

if (isset($opts['print-sql'])) {
    echo qsearchCreateTableSQL() . ";\n\n";
    echo "-- Optional (recommended): extend imas_library_items.libid index to cover qsetid\n";
    echo "-- ALTER TABLE `imas_library_items` ADD INDEX `lib_del_qset` (`libid`, `deleted`, `qsetid`), DROP INDEX `libid`;\n";
    exit(0);
}

if (isset($opts['create'])) {
    echo "Creating imas_qsearch table (if not exists)...\n";
    $DBH->exec(qsearchCreateTableSQL());
    echo "  OK.\n";
}

if (isset($opts['backfill'])) {
    $batch = max(100, intval($opts['batch'] ?? 10000));
    $sleepMs = max(0, intval($opts['sleep'] ?? 100));
    $curId = max(0, intval($opts['start-id'] ?? 0));

    $maxId = intval($DBH->query('SELECT COALESCE(MAX(id), 0) FROM imas_questionset')->fetchColumn());
    echo "Backfilling imas_qsearch from imas_questionset (id {$curId}..{$maxId}, batch={$batch}, sleep={$sleepMs}ms)...\n";

    $startTime = microtime(true);
    $startOffset = $curId;
    $chunks = 0;
    $totalUpserted = 0;

    while ($curId < $maxId) {
        $nextId = min($maxId, $curId + $batch);
        $totalUpserted += qsearchBackfillRange($DBH, $curId, $nextId);
        $curId = $nextId;
        $chunks++;

        if ($chunks % 5 === 0 || $curId >= $maxId) {
            $elapsed = microtime(true) - $startTime;
            $doneSpan = max(1, $curId - $startOffset);
            $totalSpan = max(1, $maxId - $startOffset);
            $pct = round(100 * $doneSpan / $totalSpan, 1);
            $eta = ($doneSpan > 0) ? round($elapsed * ($totalSpan - $doneSpan) / $doneSpan) : 0;
            echo sprintf(
                "  id <= %d / %d (%.1f%%)  rows=%d  elapsed=%ds  eta=%ds\n",
                $curId, $maxId, $pct, $totalUpserted, round($elapsed), $eta
            );
        }

        if ($sleepMs > 0 && $curId < $maxId) {
            usleep($sleepMs * 1000);
        }
    }

    echo "Removing any stale deleted/orphaned rows in imas_qsearch...\n";
    $delStm = $DBH->exec(
        'DELETE qs FROM `imas_qsearch` AS qs '
        . 'LEFT JOIN `imas_questionset` AS iq ON iq.id = qs.id '
        . 'WHERE iq.id IS NULL OR iq.deleted <> 0'
    );
    echo "  Removed {$delStm} stale rows.\n";
    echo "Backfill complete ({$totalUpserted} rows) in " . round(microtime(true) - $startTime, 1) . "s.\n";
}

if (isset($opts['sync-since'])) {
    $since = intval($opts['sync-since']);
    echo "Syncing questions with lastmoddate >= {$since}...\n";
    $stm = $DBH->prepare('SELECT id FROM imas_questionset WHERE lastmoddate >= ?');
    $stm->execute([$since]);
    $ids = $stm->fetchAll(PDO::FETCH_COLUMN, 0);
    qsearchSyncIds($DBH, $ids);
    echo "  Synced " . count($ids) . " question IDs.\n";
}

if (isset($opts['reconcile'])) {
    echo "Reconciling imas_qsearch against imas_questionset...\n";
    $delCnt = $DBH->exec(
        'DELETE qs FROM `imas_qsearch` AS qs '
        . 'LEFT JOIN `imas_questionset` AS iq ON iq.id = qs.id '
        . 'WHERE iq.id IS NULL OR iq.deleted <> 0'
    );
    echo "  Removed {$delCnt} deleted/orphaned rows.\n";

    $stm = $DBH->query(
        'SELECT iq.id FROM `imas_questionset` AS iq '
        . 'LEFT JOIN `imas_qsearch` AS qs ON qs.id = iq.id '
        . 'WHERE iq.deleted = 0 AND qs.id IS NULL'
    );
    $missingIds = $stm->fetchAll(PDO::FETCH_COLUMN, 0);
    if (count($missingIds) > 0) {
        qsearchSyncIds($DBH, $missingIds);
    }
    echo "  Inserted " . count($missingIds) . " missing rows.\n";
}

if (isset($opts['status'])) {
    echo "=== imas_qsearch Status ===\n";
    $tblExists = (bool) $DBH->query("SHOW TABLES LIKE 'imas_qsearch'")->fetchColumn();
    echo "Table exists: " . ($tblExists ? 'YES' : 'NO') . "\n";

    if ($tblExists) {
        $qsetCnt = intval($DBH->query('SELECT COUNT(*) FROM imas_questionset WHERE deleted = 0')->fetchColumn());
        $qsCnt   = intval($DBH->query('SELECT COUNT(*) FROM imas_qsearch')->fetchColumn());
        echo "imas_questionset (deleted=0): {$qsetCnt}\n";
        echo "imas_qsearch rows:            {$qsCnt} (diff: " . ($qsCnt - $qsetCnt) . ")\n";

        $sizeStm = $DBH->query(
            "SELECT table_name, ROUND(data_length/1024/1024, 1) AS data_mb, "
            . "ROUND(index_length/1024/1024, 1) AS index_mb "
            . "FROM information_schema.tables "
            . "WHERE table_schema = DATABASE() AND table_name IN ('imas_questionset', 'imas_qsearch')"
        );
        while ($row = $sizeStm->fetch(PDO::FETCH_ASSOC)) {
            echo sprintf("  %-18s data=%6.1f MB  index=%6.1f MB\n", $row['table_name'], $row['data_mb'], $row['index_mb']);
        }
    }
}
