<?php
/*
 * Runs every *_test.php in this folder, each in its own PHP process, and
 * exits non-zero if any failed. No database or web server needed.
 *
 *   php tests/cli/run_all.php [-v] [name ...]
 *
 * -v shows every check, not just failures. Names limit the run to tests
 * whose file name contains one of them (like: run_all.php cssscoper).
 * See testlib.php for the helpers the tests use.
 */

if (PHP_SAPI !== 'cli') {
    exit;
}

$args = array_slice($argv, 1);
$verbose = in_array('-v', $args, true);
$filters = array_values(array_diff($args, ['-v']));

$files = glob(__DIR__ . '/*_test.php');
if (!empty($filters)) {
    $files = array_filter($files, function ($f) use ($filters) {
        foreach ($filters as $name) {
            if (strpos(basename($f), $name) !== false) {
                return true;
            }
        }
        return false;
    });
}
if (empty($files)) {
    echo "No tests found\n";
    exit(1);
}

$failed = [];
foreach ($files as $file) {
    $name = basename($file);
    echo "=== $name\n";
    $cmd = escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($file) . ($verbose ? ' -v' : '');
    passthru($cmd, $code);
    if ($code !== 0) {
        $failed[] = $name;
    }
    echo "\n";
}

if (empty($failed)) {
    echo 'All ' . count($files) . " test files passed\n";
    exit(0);
}
echo count($failed) . ' of ' . count($files) . ' test files failed: ' . implode(', ', $failed) . "\n";
exit(1);
