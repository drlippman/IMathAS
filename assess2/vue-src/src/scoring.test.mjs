// Tests for scoring.js and drill.js.  Run with: node src/scoring.test.mjs
// Expected values are worked out by hand from AssessRecord::scoreAfterPenalty
// and getQuestionPartScores.
import assert from 'node:assert/strict';
import { scoreVersion, scoreQuestion } from './scoring.js';
import { newDrill, startRun, processProgress, drillCredit } from './drill.js';

const base = { points_possible: 10, retry_penalty: 0, retry_penalty_after: 1, tries_max: 3 };
const ver = (tries, extra) => Object.assign({ answeights: [1], tries: tries }, extra);

// no tries
let r = scoreVersion(ver({}), base, 0, null, true);
assert.equal(r.score, 0);
assert.equal(r.status, 'unattempted');
assert.equal(r.try, 0);

// correct first try, no penalty
r = scoreVersion(ver({ 0: [{ raw: 1 }] }), base, 0, null, true);
assert.equal(r.score, 10);
assert.equal(r.status, 'correct');
assert.equal(r.try, 1);

// retry penalty 10% starting after 1 try: second try (index 1) is 1 over -> 9
const pen = Object.assign({}, base, { retry_penalty: 10 });
r = scoreVersion(ver({ 0: [{ raw: 0 }, { raw: 1 }] }), pen, 0, null, true);
assert.equal(r.score, 9);
assert.deepEqual(r.parts[0].penalties, [{ type: 'retry', pct: 10 }]);

// first try correct isn't penalized, even though a later try exists
r = scoreVersion(ver({ 0: [{ raw: 1 }, { raw: 0 }] }), pen, 0, null, true);
assert.equal(r.score, 10);
// ...but if only the last try counts (scores not shown during), it is 0
r = scoreVersion(ver({ 0: [{ raw: 1 }, { raw: 0 }] }), pen, 0, null, false);
assert.equal(r.score, 0);

// penalty starting after the 2nd try ("S2"): third try (index 2) is 1 over
const after2 = Object.assign({}, base, { retry_penalty: 20, retry_penalty_after: 2 });
r = scoreVersion(ver({ 0: [{ raw: 0 }, { raw: 0 }, { raw: 1 }] }), after2, 0, null, true);
assert.equal(r.score, 8);
r = scoreVersion(ver({ 0: [{ raw: 0 }, { raw: 1 }] }), after2, 0, null, true);
assert.equal(r.score, 10);

// penalty is capped at 100%
const big = Object.assign({}, base, { retry_penalty: 80 });
r = scoreVersion(ver({ 0: [{ raw: 0 }, { raw: 0 }, { raw: 1 }] }), big, 0, null, true);
assert.equal(r.score, 0);

// regen penalty 20% after 1: regen index 2 -> 2 over -> 40% -> 6
r = scoreVersion(ver({ 0: [{ raw: 1 }] }), base, 2, { penalty: 20, n: 1 }, true);
assert.equal(r.score, 6);

// multipart weights [1,3], 8 points: raw [1, .5] -> 2 + 3 = 5
const mp = Object.assign({}, base, { points_possible: 8 });
r = scoreVersion({ answeights: [1, 3], tries: { 0: [{ raw: 1 }], 1: [{ raw: 0.5 }] } }, mp, 0, null, true);
assert.equal(r.score, 5);
assert.equal(r.rawscore, 0.625);
assert.equal(r.status, 'partial');
assert.equal(r.parts[1].points_possible, 6);

// partially attempted multipart is "unattempted" for status, as on the server
r = scoreVersion({ answeights: [1, 1], tries: { 0: [{ raw: 1 }] } }, base, 0, null, true);
assert.equal(r.status, 'unattempted');
assert.equal(r.try, 0);

// all-or-nothing: raw .75 -> 0
r = scoreVersion({ answeights: [1, 1], singlescore: 'allornothing',
  tries: { 0: [{ raw: 1 }], 1: [{ raw: 0.5 }] } }, base, 0, null, true);
assert.equal(r.score, 0);
r = scoreVersion({ answeights: [1, 1], singlescore: 'allornothing',
  tries: { 0: [{ raw: 1 }], 1: [{ raw: 1 }] } }, base, 0, null, true);
assert.equal(r.score, 10);

// raw -1 parts are removed from the weighting: 1 of [1,1] counted -> full points
r = scoreVersion({ answeights: [1, 1], tries: { 0: [{ raw: 1 }], 1: [{ raw: -1 }] } }, base, 0, null, true);
assert.equal(r.score, 10);

// by_question: best version across regens, with regen penalty per version
const bq = Object.assign({ versions: [
  ver({ 0: [{ raw: 1 }] }),            // regen 0: no penalty -> 10
  ver({ 0: [{ raw: 1 }] })             // regen 1: 20% -> 8
] }, base);
const info = { submitby: 'by_question', showscores: 'during', retake_penalty: { penalty: 20, n: 1 } };
r = scoreQuestion(bq, info);
assert.equal(r.score, 8);          // current version
assert.equal(r.gbscore, 10);       // best version
assert.equal(r.scored_version, 0);

// by_assessment ignores the regen penalty
r = scoreQuestion({ versions: [ver({ 0: [{ raw: 1 }] })], ...base },
  { submitby: 'by_assessment', showscores: 'at_end', retake_penalty: { penalty: 20, n: 1 } });
assert.equal(r.score, 10);

// ---- drill ----
const settings = { style: 'count_correct_attempts', n: 2 };
const qCorrect = { tries_max: 1, showans: 'never', status: 'correct', parts: [{ try: 1, rawscore: 1 }] };
const qWrong = { tries_max: 1, showans: 'never', status: 'incorrect', parts: [{ try: 1, rawscore: 0 }] };
const qMore = { tries_max: 2, showans: 'never', status: 'incorrect', parts: [{ try: 1, rawscore: 0 }] };
let d = newDrill();
startRun(d, settings, 1000);
assert.equal(processProgress(qMore, d, settings, 1, 1000), 'none');   // another try left
assert.deepEqual(processProgress(qWrong, d, settings, 1, 1000), { regen: 'incorrect' });
assert.equal(d.count, 0);                                              // wrong doesn't count
assert.deepEqual(processProgress(qCorrect, d, settings, 2, 1000), { regen: 'correct' });
assert.equal(d.count, 1);
assert.equal(processProgress(qCorrect, d, settings, 3, 5000), 'complete');
assert.equal(d.complete, true);
assert.equal(d.status, 0);
assert.equal(d.results[0].correct, 2);
assert.equal(d.results[0].attempts, 3);
assert.equal(d.results[0].time, 4);
assert.equal(drillCredit(d), true);

// streak resets on a miss
const streak = { style: 'streak_attempts', n: 2 };
d = newDrill();
startRun(d, streak, 0);
processProgress(qCorrect, d, streak, 1, 0);
assert.equal(d.count, 1);
processProgress(qWrong, d, streak, 2, 0);
assert.equal(d.count, 0);

// count_time counts every finished version, right or wrong
const ct = { style: 'count_time', n: 2 };
d = newDrill();
startRun(d, ct, 0);
processProgress(qWrong, d, ct, 1, 0);
assert.equal(d.count, 1);
assert.equal(processProgress(qWrong, d, ct, 2, 0), 'complete');

// pause for next question when out of tries and answers show after last attempt
const pause = { tries_max: 1, showans: 'after_lastattempt', status: 'incorrect', parts: [{ try: 1, rawscore: 0 }] };
d = newDrill();
startRun(d, settings, 0);
assert.equal(processProgress(pause, d, settings, 1, 0), 'awaitnext');
assert.equal(d.awaitingNext, true);

// time_maxcorrect: completes only when the timer has run out
const tm = { style: 'time_maxcorrect', n: 10 };
d = newDrill();
startRun(d, tm, 0);
assert.equal(d.end, 10000);
assert.deepEqual(processProgress(qCorrect, d, tm, 1, 5000), { regen: 'correct' });
assert.equal(processProgress(qCorrect, d, tm, 2, 11000), 'complete');
assert.equal(d.results[0].correct, 2);

// a run with no correct answers earns no credit
d = newDrill();
startRun(d, ct, 0);
processProgress(qWrong, d, ct, 1, 0);
processProgress(qWrong, d, ct, 2, 0);
assert.equal(drillCredit(d), true);  // count_time counts finished versions as "correct"
d = newDrill();
startRun(d, tm, 0);
assert.equal(processProgress(qWrong, d, tm, 1, 20000), 'complete');
assert.equal(drillCredit(d), false);

console.log('all scoring and drill tests passed');
