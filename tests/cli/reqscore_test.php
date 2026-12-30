<?php
/*
 * Regression tests for includes/reqscorefuncs.php, which decides whether a
 * student has met an assessment's prerequisites.
 * Run: php tests/cli/reqscore_test.php [-v]
 */

require __DIR__ . '/testlib.php';
require IMAS_ROOT . '/includes/sanitize.php';
require IMAS_ROOT . '/includes/reqscorefuncs.php';

// stands in for the database: $scores is aid=>score, $excusedaids a list of aids
class FakeReqScoreDB
{
    public $scores = [];
    public $ptsposs = [];   // aid=>points possible, if not 10
    public $excusedaids = [];
    public $excusedQueries = 0;
    public $ptsUpdates = 0;
    private $rows = [];

    public function prepare($query)
    {
        $stm = clone $this;
        $stm->rows = [];
        if (strpos($query, 'imas_excused') !== false) {
            $this->excusedQueries++;
            foreach ($this->excusedaids as $aid) {
                $stm->rows[] = ['typeid' => $aid];
            }
        } else if (strpos($query, 'SELECT itemorder,defpoints') !== false) {
            $stm->rows[] = ['1,2', 10]; // two questions at 10 points each
        } else if (strpos($query, 'imas_questions') !== false) {
            // no questions with non-default points
        } else if (strpos($query, 'UPDATE imas_assessments SET ptsposs') !== false) {
            $this->ptsUpdates++;
        } else {
            foreach ($this->scores as $aid => $score) {
                $stm->rows[] = ['id' => $aid, 'name' => "Quiz $aid", 'ptsposs' => $this->ptsposs[$aid] ?? 10, 'score' => $score];
            }
        }
        return $stm;
    }
    public function execute($params) { return true; }
    public function fetch($mode) { return array_shift($this->rows) ?? false; }
    public function fetchColumn($col) { return array_shift($this->rows)['typeid'] ?? false; }
}

$cid = 1;
$userid = 1;
$studentid = 1;

function meets(array $json, array $scores, array $excusedaids = [], array $ptsposs = []): bool
{
    $GLOBALS['reqScoreData'] = [];
    $GLOBALS['reqScoreExcused'] = [];
    $GLOBALS['DBH'] = new FakeReqScoreDB();
    $GLOBALS['DBH']->scores = $scores;
    $GLOBALS['DBH']->ptsposs = $ptsposs;
    $GLOBALS['DBH']->excusedaids = $excusedaids;
    return meetsReqScore($json);
}

$one = [1, 8, 0];                             // 8 points on quiz 1
$both = ['&', [[1, 8, 0], [2, 8, 0]]];        // 8 points on quiz 1 and quiz 2
$either = ['|', [[1, 8, 0], [2, 8, 0]]];      // 8 points on quiz 1 or quiz 2

t_section('scores');
t_eq('not attempted', meets($one, [1 => null]), false);
t_eq('score too low', meets($one, [1 => 7]), false);
t_eq('score high enough', meets($one, [1 => 8]), true);
t_eq('and: only one met', meets($both, [1 => null, 2 => 9]), false);
t_eq('and: both met', meets($both, [1 => 8, 2 => 9]), true);
t_eq('or: one met', meets($either, [1 => null, 2 => 9]), true);
t_eq('or: neither met', meets($either, [1 => null, 2 => 2]), false);

t_section('percent scores');
$pct = [1, 80, 1];                            // 80% on quiz 1
t_eq('percent too low', meets($pct, [1 => 7]), false);
t_eq('percent high enough', meets($pct, [1 => 8]), true);
t_eq('0 points possible, positive score', meets($pct, [1 => 2], [], [1 => 0]), true);
t_eq('0 points possible, zero score', meets($pct, [1 => 0], [], [1 => 0]), true);
t_eq('0 points possible, not attempted', meets($pct, [1 => null], [], [1 => 0]), false);
t_eq('0 points possible, points-based still checked', meets($one, [1 => 2], [], [1 => 0]), false);

t_section('points possible not calculated yet');
t_eq('recalculated, percent high enough', meets($pct, [1 => 16], [], [1 => -1]), true);
t_eq('recalculated value is cached', $GLOBALS['reqScoreData'][1]['ptsposs'], 20);
t_eq('second check', meetsReqScore($pct), true);
t_eq('only recalculated once', $GLOBALS['DBH']->ptsUpdates, 1);
t_eq('recalculated, percent too low', meets($pct, [1 => 14], [], [1 => -1]), false);

t_section('requirement text');
$GLOBALS['reqScoreData'] = [1 => ['name' => 'Quiz 1']];
t_eq('plural points', getReqScoreOneStr([1, 8, 0]), '8 points on Quiz 1');
t_eq('single point', getReqScoreOneStr([1, 1, 0]), '1 point on Quiz 1');
t_eq('percent', getReqScoreOneStr([1, 80, 1]), '80% on Quiz 1');

t_section('nested conditions');
$nestedor = ['&', [[1, 8, 0], ['|', [[2, 8, 0], [3, 8, 0]]]]];   // quiz 1 and (quiz 2 or quiz 3)
$nestedand = ['|', [[1, 8, 0], ['&', [[2, 8, 0], [3, 8, 0]]]]];  // quiz 1 or (quiz 2 and quiz 3)
t_eq('extract aids, nested or', extractReqScoreAids($nestedor), [1, 2, 3]);
t_eq('extract aids, nested and', extractReqScoreAids($nestedand), [1, 2, 3]);
t_eq('nested or: met', meets($nestedor, [1 => 8, 2 => 2, 3 => 9]), true);
t_eq('nested or: not met', meets($nestedor, [1 => 8, 2 => 2, 3 => 2]), false);
t_eq('nested and: met', meets($nestedand, [1 => 2, 2 => 8, 3 => 9]), true);
t_eq('nested and: not met', meets($nestedand, [1 => 2, 2 => 8, 3 => 2]), false);

t_section('excused from quiz 1');
t_eq('single prerequisite', meets($one, [1 => null], [1]), true);
t_eq('and: other one met', meets($both, [1 => null, 2 => 9], [1]), true);
t_eq('and: other one not met', meets($both, [1 => null, 2 => 2], [1]), false);
t_eq('or: other one not met', meets($either, [1 => null, 2 => 2], [1]), true);

t_section('excusal caching and preloaded $excused');
$GLOBALS['reqScoreData'] = [];
$GLOBALS['reqScoreExcused'] = [];
unset($GLOBALS['excused']);
$GLOBALS['DBH'] = new FakeReqScoreDB();
$GLOBALS['DBH']->scores = [1 => 2];
$GLOBALS['DBH']->excusedaids = [];
t_eq('non-excused first call', meetsReqScore($one), false);
t_eq('non-excused second call', meetsReqScore($one), false);
t_eq('non-excused cached (1 DB query)', $GLOBALS['DBH']->excusedQueries, 1);

$GLOBALS['reqScoreData'] = [];
$GLOBALS['reqScoreExcused'] = [];
$GLOBALS['excused'] = ['A1' => 1];
$GLOBALS['DBH'] = new FakeReqScoreDB();
$GLOBALS['DBH']->scores = [1 => null, 2 => 2];
$GLOBALS['DBH']->excusedaids = [];
t_eq('uses preloaded $excused for current user', meetsReqScore($one), true);
t_eq('preloaded $excused skips DB query', $GLOBALS['DBH']->excusedQueries, 0);

$GLOBALS['reqScoreData'] = [];
$GLOBALS['reqScoreExcused'] = [];
$GLOBALS['DBH'] = new FakeReqScoreDB();
$GLOBALS['DBH']->scores = [1 => null];
$GLOBALS['DBH']->excusedaids = [];
t_eq('ignores $excused when checking different uid', meetsReqScore($one, false, true, 2), false);
t_eq('queries DB when checking different uid', $GLOBALS['DBH']->excusedQueries, 1);
unset($GLOBALS['excused']);

t_done();
