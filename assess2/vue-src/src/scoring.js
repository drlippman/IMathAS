/*
 * Client-side scoring for the standalone "basic" app.
 * Mirrors AssessRecord::scoreAfterPenalty / getQuestionPartScores, minus the
 * late/early/overtime penalties, which don't apply here.
 *
 * A question "version" (one per regen) looks like:
 *   { qid, seed, answeights: [..], singlescore: false|'singlescore'|'allornothing',
 *     tries: { pn: [ { raw: 0-1 }, ... ] } }
 * and settings are the per-question settings from basicloadassess.php
 * (points_possible, retry_penalty, retry_penalty_after, tries_max).
 */

function round (v, places) {
  const m = Math.pow(10, places);
  return Math.round((v + 1e-8) * m) / m;
}

export function scoreAfterPenalty (raw, points, tryIdx, settings, regen, retake) {
  let base = raw * points;
  const penalties = [];
  if (settings.retry_penalty > 0) {
    const after = settings.retry_penalty_after === 'last'
      ? settings.tries_max
      : settings.retry_penalty_after;
    const triesOver = tryIdx + 1 - after;
    if (triesOver > 1e-10) {
      const pct = Math.min(100, triesOver * settings.retry_penalty);
      base *= (1 - pct / 100);
      penalties.push({ type: 'retry', pct: pct });
    }
  }
  if (retake && retake.penalty > 0) {
    const regensOver = regen + 1 - retake.n;
    if (regensOver > 1e-10) {
      const pct = Math.min(100, regensOver * retake.penalty);
      base *= (1 - pct / 100);
      penalties.push({ type: 'regen', pct: pct });
    }
  }
  return [round(base, 5), penalties];
}

/**
 * Score one version of a question.
 * @param version   the question version (see above)
 * @param settings  question settings
 * @param regen     regen number of this version (0 for by_assessment)
 * @param retake    {penalty, n} regen penalty; null/undefined to ignore
 * @param allTries  true to take the best of all tries (showscores === 'during'),
 *                  false to count only the last try
 * @returns { score, rawscore, parts, try, status }
 */
export function scoreVersion (version, settings, regen, retake, allTries) {
  let answeights = version.answeights || [1];
  answeights = answeights.slice();
  let tot = answeights.reduce((a, b) => a + parseFloat(b), 0);
  const tries = version.tries || {};
  const npart = answeights.length;

  // raw == -1 means "don't count in score"
  for (let pn = 0; pn < npart; pn++) {
    const t = tries[pn] || [];
    const min = allTries ? 0 : t.length - 1;
    for (let pa = Math.max(min, 0); pa < t.length; pa++) {
      if (t[pa].raw === -1 && answeights[pn]) {
        tot -= answeights[pn];
        answeights[pn] = 0;
      }
    }
  }
  if (tot === 0) { tot = 1; }

  const parts = [];
  const partscores = new Array(npart).fill(0);
  const partraw = new Array(npart).fill(0);
  let minTry = 1e10;
  let anyTried = false;
  let allTried = true;
  for (let pn = 0; pn < npart; pn++) {
    const t = tries[pn] || [];
    const ppoints = settings.points_possible * answeights[pn] / tot;
    if (t.length === 0) {
      parts[pn] = { try: 0, score: 0, rawscore: 0, points_possible: round(ppoints, 3) };
      if (answeights[pn] > 0) { allTried = false; minTry = 0; }
      continue;
    }
    anyTried = true;
    let penalties = [];
    let reqManual = false;
    const min = allTries ? 0 : t.length - 1;
    for (let pa = min; pa < t.length; pa++) {
      const raw = t[pa].raw;
      if (raw > 0) {
        const [sc, pen] = scoreAfterPenalty(raw, ppoints, pa, settings, regen, retake);
        if (sc >= partscores[pn]) {
          partscores[pn] = sc;
          partraw[pn] = raw;
          penalties = pen;
        }
      } else if (partscores[pn] === 0 && raw === -2) {
        reqManual = true;
      }
    }
    parts[pn] = {
      try: t.length,
      score: round(partscores[pn], 3),
      rawscore: round(partraw[pn], 4),
      penalties: penalties,
      req_manual: reqManual,
      points_possible: round(ppoints, 3)
    };
    if (answeights[pn] > 0) { minTry = Math.min(minTry, t.length); }
  }

  let score = partscores.reduce((a, b) => a + b, 0);
  let rawscore = 0;
  for (let pn = 0; pn < npart; pn++) {
    rawscore += partraw[pn] * answeights[pn] / tot;
  }
  if (version.singlescore === 'allornothing' && rawscore < 0.98) {
    score = 0;
    rawscore = 0;
  }

  // status, as in AssessRecord::getQuestionObject
  let status = 'unattempted';
  if (anyTried) {
    status = 'attempted';
    if (!allTried) {
      status = 'unattempted';
    } else {
      for (let pn = 0; pn < npart; pn++) {
        if (answeights[pn] <= 0) { continue; }
        const r = parts[pn].rawscore;
        if (r > 0.99) {
          status = (status === 'incorrect' || status === 'partial') ? 'partial' : 'correct';
        } else if (r < 0.01) {
          status = (status === 'correct' || status === 'partial') ? 'partial' : 'incorrect';
        } else {
          status = 'partial';
        }
      }
    }
  }
  return {
    score: round(score, 2),
    rawscore: round(rawscore, 4),
    parts: parts,
    try: (minTry === 1e10 || !anyTried) ? 0 : minTry,
    status: status
  };
}

/**
 * Score a question across all its versions.
 * by_assessment: only the current (single) version counts.
 * by_question: the best version counts; regen penalty applies per version.
 * @returns the result for the current version, plus scored_version and
 *   gbscore / gbrawscore (best across versions)
 */
export function scoreQuestion (qrec, assessSettings) {
  const byQuestion = assessSettings.submitby === 'by_question';
  const allTries = assessSettings.showscores === 'during';
  const retake = byQuestion ? assessSettings.retake_penalty : null;
  const nver = qrec.versions.length;
  const cur = scoreVersion(qrec.versions[nver - 1], qrec, nver - 1, retake, allTries);
  const out = Object.assign({}, cur);
  out.gbscore = cur.score;
  out.gbrawscore = cur.rawscore;
  out.scored_version = nver - 1;
  if (byQuestion && nver > 1) {
    for (let v = 0; v < nver - 1; v++) {
      const r = scoreVersion(qrec.versions[v], qrec, v, retake, allTries);
      if (r.score > out.gbscore) {
        out.gbscore = r.score;
        out.gbrawscore = r.rawscore;
        out.scored_version = v;
      }
    }
  }
  return out;
}

/**
 * Total score for an assessment given the scored question results.
 * Extra credit questions contribute to score but not points possible; the
 * caller supplies points_possible.
 */
export function totalScore (questions) {
  let total = 0;
  for (const q of questions) {
    total += (q.gbscore !== undefined ? q.gbscore : q.score) || 0;
  }
  return round(total, 2);
}
