// Builds the anonymous render payloads gbviewassess sends to the sandboxed
// question frame (javascript/qrenderhost.js / assess2/qrender.php) in framed
// mode. See gradebook-isolation-plan.md.
//
// The frame has no Vue, so shown work and the "all tries" / "autosaves"
// blocks (which GbShowwork.vue / GbAllTries.vue render inline when
// unframed) are built here as HTML, using the toggle helpers the frame
// loads from javascript/gb-scoretools.js (toggleWork, toggletryblock). Tries
// go in the frame rather than the shell because they can contain
// question-author HTML (choice text) and student HTML (essays).
//
// Nothing identifying goes in here: question HTML/jsparams, work, tries and
// labels only.

function esc (s) {
  return String(s).replace(/[&<>"']/g, (c) => ({
    '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'
  })[c]);
}

// mirrors GbShowwork.vue
function workHtml (work, worktime, showwork, t) {
  if (!(showwork > 0)) {
    return '';
  }
  if (!work) {
    return '<div class="questionpane"><div class="introtext">' + esc(t('gradebook-nowork')) + '</div></div>';
  }
  let out = '<div class="questionpane viewworkwrap">';
  out += '<button type="button" class="slim" onclick="toggleWork(this)">' + esc(t('gradebook-showwork')) + '</button>';
  out += '<div class="introtext" style="display:none;">';
  if (worktime && worktime !== '0') {
    out += '<div class="small">' + esc(t('gradebook-lastchange')) + ' ' + esc(worktime) + '</div>';
  }
  out += work + '</div></div>';
  return out;
}

// mirrors GbAllTries.vue; returns {html, scripts}. idpre keeps tries and
// autosaves canvases apart ('t'/'a').
function triesHtml (qn, tries, opts, t) {
  const out = { html: '', scripts: [] };
  if (!tries) {
    return out;
  }
  const blockid = (opts.type === 'tries' ? 'alltries' : 'autosaves') + qn;
  const idpre = qn + (opts.type === 'tries' ? 't' : 'a');
  let h = '<div class="questionpane gbv-tries">';
  h += '<button type="button" class="slim" onclick="toggletryblock(\'' +
    (opts.type === 'tries' ? 'alltries' : 'autosaves') + '\',' + qn + ')">' +
    esc(t(opts.type === 'tries' ? 'gradebook-show_tries' : 'gradebook-show_autosaves')) + '</button>';
  h += '<div id="' + blockid + '" style="display:none;">';
  h += '<p><strong>' + esc(t(opts.type === 'tries' ? 'gradebook-all_tries' : 'gradebook-autosaves')) + '</strong></p>';
  if (opts.type === 'autosave') {
    h += '<p class="subdued">' + esc(t('gradebook-autosave_info'));
    if (opts.submitby === 'by_assessment') {
      h += ' ' + esc(t('gradebook-autosave_byassess'));
    }
    h += '</p>';
    if (opts.autosavetime) {
      h += '<p class="subdued small">' + esc(opts.autosavetime) + '</p>';
    }
  }
  for (let pn = 0; pn < opts.partcnt; pn++) {
    h += '<div class="med-below med-left">';
    if (opts.partcnt > 1) {
      h += '<div><strong>' + esc(t('gradebook-part_n', { n: pn + 1 })) + '</strong></div>';
    }
    const ptries = tries[pn] || {};
    for (const tn in ptries) {
      const tr = ptries[tn];
      h += '<div>';
      if (opts.type === 'tries') {
        h += esc(t('gradebook-try_n', { n: parseInt(tn) + 1 })) + ': ';
      }
      if (typeof tr === 'object' && tr !== null && tr[0] === 'draw') {
        const id = idpre + pn + '-' + tn;
        const ref = (tr[2] || []).slice();
        h += '<canvas id="canvasGBR' + id + '" width="' + esc(ref[6]) + '" height="' + esc(ref[7]) + '"></canvas>';
        h += '<input type="hidden" id="qnGBR' + id + '"/>';
        let la = String(tr[1] || '').replace(/\(/g, '[').replace(/\)/g, ']').split(';;');
        if (la[0] !== '') {
          la[0] = '[' + la[0].replace(/;/g, '],[') + ']';
        }
        la = '[[' + la.join('],[') + ']]';
        let laParsed;
        try {
          laParsed = JSON.parse(la);
        } catch (e) {
          laParsed = [[]];
        }
        ref.unshift('GBR' + id);
        out.scripts.push(['code', 'canvases["GBR' + id + '"] = ' + JSON.stringify(ref) +
          '; drawla["GBR' + id + '"] = ' + JSON.stringify(laParsed) + ';']);
      } else {
        h += '<span>' + tr + '</span>';
      }
      const time = (opts.type === 'tries' && opts.times && opts.times[pn]) ? opts.times[pn][tn] : null;
      if (time) {
        h += ' <span class="subdued small">(' + esc(time) + ')</span>';
      }
      h += '</div>';
    }
    h += '</div>';
  }
  h += '</div></div>';
  out.html = h;
  return out;
}

function maxTry (qdata) {
  let m = 0;
  for (const p of (qdata.parts || [])) {
    if (p && p.try > m) {
      m = p.try;
    }
  }
  return m;
}

// same test as GbScoreDetails.vue's hasAutoSaves
function hasAutosaves (qdata) {
  return Object.prototype.hasOwnProperty.call(qdata, 'autosaves');
}

// Payload for one question version. t = i18n function ($t).
export function questionPayload (qn, qdata, opts, t) {
  let extra = workHtml(qdata.work, qdata.worktime, qdata.showwork, t);
  const scripts = [];
  const partcnt = (qdata.answeights || [1]).length;
  if (maxTry(qdata) > 1) {
    const r = triesHtml(qn, qdata.other_tries, {
      type: 'tries', times: qdata.other_tries_time, partcnt
    }, t);
    extra += r.html;
    scripts.push(...r.scripts);
  }
  if (hasAutosaves(qdata)) {
    const r = triesHtml(qn, qdata.autosaves, {
      type: 'autosave', autosavetime: qdata.autosave_time, submitby: opts.submitby, partcnt
    }, t);
    extra += r.html;
    scripts.push(...r.scripts);
  }
  let jsparams = qdata.jsparams || {};
  if (scripts.length > 0) {
    jsparams = Object.assign({}, jsparams, { scripts: (jsparams.scripts || []).concat(scripts) });
  }
  return {
    qn,
    html: qdata.html === null || qdata.html === undefined ? '' : qdata.html,
    jsparams,
    disabled: !!opts.disabled,
    mq: true,
    extra
  };
}

// Payload for the assessment-level shown work block (no question).
export function workPayload (work, worktime, t) {
  return { extra: workHtml(work, worktime, 1, t) };
}
