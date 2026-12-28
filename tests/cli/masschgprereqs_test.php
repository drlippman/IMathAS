<?php
/*
 * Test of saving Mass Change Prereqs (course/masschgprereqs.php).
 * A prerequisite with a required score of 0 or blank is dropped, as it is when
 * editing a single assessment, so an assessment with no others left should end
 * up with no prerequisite. It should not get the one of the assessment above it.
 * Runs the page itself, on an in-memory SQLite database.
 * Run: php tests/cli/masschgprereqs_test.php [-v]
 */

require __DIR__ . '/testlib.php';

if (!extension_loaded('pdo_sqlite')) {
    echo "Skipped: this test needs the pdo_sqlite extension\n";
    exit(0);
}

const POINTS = '0';
const PERCENT = '1';
const ALL_OF = '0';
const ANY_OF = '1';

// what is submitted for each assessment, in the order they're on the page:
// type, all or any, prerequisites as [assessment id, score, points or percent],
// and the reqscorejson and reqscoretype that should be saved
$cases = [
    1 => ['score of 0, first on the page', 'after', ALL_OF, [['9', '0', POINTS]], '', 0],
    2 => ['one prerequisite', 'after', ALL_OF, [['1', '50', PERCENT]], '[1,50,1]', 0],
    3 => ['score of 0', 'after', ALL_OF, [['2', '0', POINTS]], '', 0],
    4 => ['blank score', 'after', ALL_OF, [['2', '', POINTS]], '', 0],
    5 => ['score of 0 and a real one', 'grey', ALL_OF, [['1', '0', PERCENT], ['2', '70', POINTS]], '[2,70,0]', 1],
    6 => ['two prerequisites, any one', 'grey', ANY_OF, [['1', '50', PERCENT], ['2', '70', POINTS]], '["|",[[1,50,1],[2,70,0]]]', 1],
    7 => ['scores of 0 and blank', 'after', ALL_OF, [['1', '0', PERCENT], ['2', '', POINTS]], '', 0],
    8 => ['two prerequisites, all', 'after', ALL_OF, [['1', '50', PERCENT], ['2', '70', POINTS]], '["&",[[1,50,1],[2,70,0]]]', 0],
    9 => ['no prerequisite', 'none', ALL_OF, [['1', '50', PERCENT]], '', 0],
    10 => ['no prerequisite added', 'after', ALL_OF, [], '', 0],
];
const OTHER_COURSE_AID = 11;
const OLD_PREREQ = '[1,99,0]';

$DBH = new PDO('sqlite::memory:');
$DBH->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$DBH->exec('CREATE TABLE imas_assessments (id INTEGER, courseid INTEGER, reqscorejson TEXT, reqscoretype INTEGER)');
$add = $DBH->prepare('INSERT INTO imas_assessments VALUES (?,?,?,0)');
foreach (array_keys($cases) as $aid) {
    $add->execute([$aid, 1, OLD_PREREQ]);
}
$add->execute([OTHER_COURSE_AID, 2, OLD_PREREQ]);

$_POST = [];
foreach ($cases as $aid => [, $showtype, $andor, $prereqs]) {
    $_POST['reqscoreshowtype'][$aid] = $showtype;
    $_POST['reqscoreandor'][$aid] = $andor;
    foreach ($prereqs as [$reqaid, $score, $calctype]) {
        $_POST['reqscoreaid'][$aid][] = $reqaid;
        $_POST['reqscore'][$aid][] = $score;
        $_POST['reqscorecalctype'][$aid][] = $calctype;
    }
}
$_POST['reqscoreshowtype'][OTHER_COURSE_AID] = 'none';

// masschgprereqs.php includes ../init.php, which is found from the current
// folder. Run it from a folder with a blank one, since all it needs is set here
$tmp = sys_get_temp_dir() . '/imas_masschgprereqs_' . getmypid();
mkdir($tmp . '/course', 0700, true);
mkdir($tmp . '/includes');
$stubs = ['init.php', 'includes/htmlutil.php'];
foreach ($stubs as $file) {
    file_put_contents("$tmp/$file", "<?php\n");
}
chdir($tmp . '/course');

$basesiteurl = 'http://www.test.localhost';
$teacherid = 1;
$cid = 1;
$_GET = ['cid' => '1'];

$warnings = [];
set_error_handler(function (int $errno, string $msg) use (&$warnings): bool {
    $warnings[] = $msg;
    return true;
});

// the page exits once it's done, so check the results after that
register_shutdown_function(function () use ($DBH, $tmp, $stubs, $cases, &$warnings) {
    $page = trim(ob_get_clean());
    restore_error_handler();
    chdir(IMAS_ROOT);
    foreach ($stubs as $file) {
        unlink("$tmp/$file");
    }
    rmdir("$tmp/course");
    rmdir("$tmp/includes");
    rmdir($tmp);

    $saved = $DBH->query('SELECT id,reqscorejson,reqscoretype FROM imas_assessments')
        ->fetchAll(PDO::FETCH_UNIQUE | PDO::FETCH_ASSOC);

    t_section('save Mass Change Prereqs');
    t_eq('page ran without a message', $page, '');
    t_eq('page ran without a PHP warning', $warnings, []);
    foreach ($cases as $aid => [$name, , , , $json, $type]) {
        t_eq("$name: prerequisite", $saved[$aid]['reqscorejson'], $json);
        t_eq("$name: greyed out or not", (int) $saved[$aid]['reqscoretype'], $type);
    }
    t_eq("another course's assessment is unchanged", $saved[OTHER_COURSE_AID]['reqscorejson'], OLD_PREREQ);
    t_done();
});
ob_start();
require IMAS_ROOT . '/course/masschgprereqs.php';
