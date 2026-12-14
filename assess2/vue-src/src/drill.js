/*
 * Drill-mode logic for the standalone "basic" app.
 * Mirrors AssessRecord::processDrillProgress / recordDrillCompletion.
 * Pure functions; the store holds the state and does the server calls.
 *
 * A drill record (per question) looks like:
 *   { status: 0|1, count, results: [], complete: bool, awaitingNext: bool,
 *     end: ms timestamp|null, startedAt: ms timestamp|null }
 */

import { partTriesMax } from './partTries.js';

export function newDrill () {
  return {
    status: 0,
    count: 0,
    results: [],
    complete: false,
    awaitingNext: false,
    end: null,
    startedAt: null
  };
}

/**
 * Start (or restart) a drill run.  Returns nothing; mutates the record.
 */
export function startRun (drill, settings, now) {
  drill.status = 1;
  drill.count = 0;
  drill.complete = false;
  drill.awaitingNext = false;
  drill.startedAt = now;
  drill.end = settings.style === 'time_maxcorrect' ? now + settings.n * 1000 : null;
}

export function stopRun (drill) {
  drill.status = 0;
  drill.end = null;
}

export function timedOut (drill, settings, now) {
  return settings.style === 'time_maxcorrect' && drill.end !== null && now >= drill.end;
}

/**
 * Record a completed run: full credit rule is applied elsewhere, from results.
 * @param attempts  number of question versions used in this run
 */
export function recordCompletion (drill, settings, attempts, now) {
  drill.complete = true;
  drill.results.push({
    style: settings.style,
    n: settings.n,
    time: Math.round((now - (drill.startedAt || now)) / 1000),
    attempts: attempts,
    correct: drill.count,
    completed: Math.floor(now / 1000)
  });
  drill.status = 0;
  drill.end = null;
}

/**
 * Examine a scored question and decide what happens next.
 * @param q        the question object (parts, tries_max, tries_max_parts, showans, status)
 * @param drill    the drill record
 * @param settings {style, n}
 * @param attempts number of question versions in this run
 * @returns 'none' (still eligible for another try or not drilling),
 *   'complete', 'awaitnext', or {regen: outcome} where outcome is
 *   'correct' | 'partial' | 'incorrect'
 */
export function processProgress (q, drill, settings, attempts, now) {
  if (!drill.status) {
    return 'none';
  }
  if (!q.parts || q.parts.length === 0) {
    return 'none';
  }
  const style = settings.style;
  let isCorrect = true;
  let triesExhausted = true;
  const timeUp = timedOut(drill, settings, now);
  for (const pn in q.parts) {
    const part = q.parts[pn];
    if ((part.rawscore || 0) < 1) {
      isCorrect = false;
      if (part.try < partTriesMax(q, pn)) {
        triesExhausted = false;
      }
    }
  }
  if (!isCorrect && !triesExhausted && !timeUp) {
    return 'none';
  }
  switch (style) {
    case 'count_time':
      drill.count++;
      break;
    case 'streak_time':
    case 'streak_attempts':
      drill.count = isCorrect ? drill.count + 1 : 0;
      break;
    default: // count_correct_time, count_correct_attempts, time_maxcorrect
      if (isCorrect) { drill.count++; }
      break;
  }
  const goalMet = style === 'time_maxcorrect' ? timeUp : drill.count >= settings.n;
  if (goalMet) {
    recordCompletion(drill, settings, attempts, now);
    return 'complete';
  }
  if (!isCorrect && triesExhausted && q.showans === 'after_lastattempt') {
    drill.awaitingNext = true;
    return 'awaitnext';
  }
  let outcome = 'incorrect';
  if (isCorrect) {
    outcome = 'correct';
  } else if (q.status === 'partial') {
    outcome = 'partial';
  }
  return { regen: outcome };
}

/**
 * Drill scores are all-or-nothing: full credit if any completed run had at
 * least one correct.
 */
export function drillCredit (drill) {
  return drill.results.some(r => r.correct > 0);
}
