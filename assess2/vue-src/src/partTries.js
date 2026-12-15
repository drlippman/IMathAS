/**
 * Try limit for part pn of a question object: the question writer's
 * $trylimit for the part, if any (already capped at tries_max by the
 * server, and not sent in practice), otherwise the question's tries_max.
 * @param {Object} q   question object, with tries_max, tries_max_parts
 * @param {number|string} pn  part number
 * @return {number}
 */
export function partTriesMax (q, pn) {
  if (q.tries_max_parts && q.tries_max_parts.hasOwnProperty(pn)) {
    return q.tries_max_parts[pn];
  }
  return q.tries_max;
}

/**
 * Parts of a question object, for per-part details. Before any tries, the
 * server only sends part 0; if the question has per-part try limits, fill
 * in the other parts from answeights (untried, with points possible), so
 * tries remaining can be shown for each part. Otherwise returns q.parts.
 * @param {Object} q   question object
 * @return {Array}
 */
export function detailParts (q) {
  if (!q.hasOwnProperty('parts')) {
    return [];
  }
  if (!q.tries_max_parts || !Array.isArray(q.answeights) ||
    q.answeights.length <= q.parts.length
  ) {
    return q.parts;
  }
  let tot = q.answeights.reduce((a, c) => a + parseFloat(c), 0);
  if (tot === 0) {
    tot = 1;
  }
  return q.answeights.map((w, pn) => {
    const part = Object.assign({ try: 0 }, q.parts[pn] || {});
    if (!part.hasOwnProperty('points_possible')) {
      part.points_possible = Math.round(1000 * q.points_possible * parseFloat(w) / tot) / 1000;
    }
    if (q.hasOwnProperty('score') && !part.hasOwnProperty('score')) {
      part.score = 0;
    }
    return part;
  });
}
