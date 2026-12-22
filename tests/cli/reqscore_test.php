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
    public $excusedaids = [];
    private $rows = [];

    public function prepare($query)
    {
        $stm = clone $this;
        $stm->rows = [];
        if (strpos($query, 'imas_excused') !== false) {
            foreach ($this->excusedaids as $aid) {
                $stm->rows[] = ['typeid' => $aid];
            }
        } else {
            foreach ($this->scores as $aid => $score) {
                $stm->rows[] = ['id' => $aid, 'name' => "Quiz $aid", 'ptsposs' => 10, 'score' => $score];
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

function meets(array $json, array $scores, array $excusedaids = []): bool
{
    $GLOBALS['reqScoreData'] = [];
    $GLOBALS['reqScoreExcused'] = [];
    $GLOBALS['DBH'] = new FakeReqScoreDB();
    $GLOBALS['DBH']->scores = $scores;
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

t_section('excused from quiz 1');
t_eq('single prerequisite', meets($one, [1 => null], [1]), true);
t_eq('and: other one met', meets($both, [1 => null, 2 => 9], [1]), true);
t_eq('and: other one not met', meets($both, [1 => null, 2 => 2], [1]), false);
t_eq('or: other one not met', meets($either, [1 => null, 2 => 2], [1]), true);

t_done();
