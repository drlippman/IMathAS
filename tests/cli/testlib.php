<?php
/*
 * Shared helpers for the command-line regression tests in this folder.
 *
 * Each *_test.php file runs on its own, without a database or web server:
 *   php tests/cli/cssscoper_test.php [-v]
 * It prints its failures (and with -v, its passes too), and exits non-zero
 * if any check failed. run_all.php runs them all, each in its own process,
 * since they set up globals and stub functions differently.
 */

if (PHP_SAPI !== 'cli') {
    exit;
}

error_reporting(E_ALL & ~E_DEPRECATED);
ini_set('display_errors', 'stderr');

define('IMAS_ROOT', dirname(__DIR__, 2));

$GLOBALS['t_pass'] = 0;
$GLOBALS['t_fail'] = 0;
$GLOBALS['t_verbose'] = in_array('-v', $argv ?? [], true);

/** Start a named group of checks. */
function t_section(string $name): void
{
    echo "--- $name\n";
}

/** Check that $got is identical to $want. */
function t_eq(string $label, $got, $want): bool
{
    if ($got === $want) {
        return t_pass($label);
    }
    return t_failed($label, 'got:  ' . t_show($got) . "\n      want: " . t_show($want));
}

/** Check that a condition holds. $detail is shown if it doesn't. */
function t_ok(string $label, bool $cond, string $detail = ''): bool
{
    return $cond ? t_pass($label) : t_failed($label, $detail);
}

function t_pass(string $label): bool
{
    $GLOBALS['t_pass']++;
    if ($GLOBALS['t_verbose']) {
        echo "ok    $label\n";
    }
    return true;
}

function t_failed(string $label, string $detail = ''): bool
{
    $GLOBALS['t_fail']++;
    echo "FAIL  $label\n";
    if ($detail !== '') {
        echo "      $detail\n";
    }
    return false;
}

/** A value as it's shown in a failure: strings JSON-encoded, so whitespace shows. */
function t_show($val): string
{
    if (is_string($val)) {
        return json_encode($val, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    }
    return var_export($val, true);
}

/**
 * A closure calling a private or protected method of $obj, for testing
 * helpers that aren't public.
 */
function t_method(object $obj, string $name): Closure
{
    $m = new ReflectionMethod($obj, $name);
    return function (...$args) use ($m, $obj) {
        return $m->invokeArgs($obj, $args);
    };
}

/** Print the totals and exit: 1 if any check failed. */
function t_done(): void
{
    $name = basename($_SERVER['SCRIPT_FILENAME'] ?? 'tests');
    echo "$name: {$GLOBALS['t_pass']} passed, {$GLOBALS['t_fail']} failed\n";
    exit($GLOBALS['t_fail'] > 0 ? 1 : 0);
}

// stubs for extensions the tested code calls, if they're missing
if (!function_exists('_')) {
    function _($s) { return $s; }
}
if (!function_exists('mb_substr')) {
    function mb_substr($s, $start, $len = null) { return $len === null ? substr($s, $start) : substr($s, $start, $len); }
}
if (!function_exists('mb_strlen')) {
    function mb_strlen($s) { return strlen($s); }
}
