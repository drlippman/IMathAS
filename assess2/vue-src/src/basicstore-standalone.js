/*
 * Standalone ("basic") store: stateless anonymous practice.
 *
 * Same exported shape as basicstore.js (store, actions), so the existing views
 * and components work unchanged via the Vite alias '@/basicstore'.  Nothing is
 * saved on the server.  The client keeps attempts and scores (see scoring.js)
 * and, per question, an opaque server_state slice that it sends back to the
 * three stateless endpoints: basicloadassess.php, basicloadquestion.php and
 * basicscorequestion.php.
 */
import { reactive, nextTick } from 'vue';
import Router from './router';
import { mapInterquestionTexts, mapInterquestionPages } from '@/mixins/maptexts';
import { scoreQuestion, totalScore } from './scoring';
import { partTriesMax, detailParts } from '@/partTries';
import { newDrill, startRun, stopRun, recordCompletion, timedOut, processProgress, drillCredit } from './drill';

export const store = reactive({
  assessInfo: null,
  APIbase: null,
  aid: null,
  cid: null,
  uid: null,
  queryString: '',
  inAssess: false,
  inTransit: false,
  autoSaving: false,
  errorMsg: null,
  confirmObj: null,
  inProgress: false,
  attemptEnded: false,
  autosaveQueue: {},
  autosaveTimeactive: {},
  timeActive: {},
  timeActivated: {},
  initValues: {},
  initTimes: {},
  work: {},
  somethingDirty: false,
  noUnload: false,
  timelimit_expired: false,
  timelimit_grace_expired: false,
  timelimit_restricted: 0,
  showwork_expired: false,
  show_enddate_dialog: false,
  inPrintView: false,
  enableMQ: true,
  lastPos: null,
  livepollServer: '',
  livepollSettings: {},
  livepollStuCnt: 0,
  livepollResults: {},
  // no single-session claim here; App.vue and the router check these
  claimOffline: false,
  claimLost: false
});

// non-reactive state: nothing renders or watches these
let timelimitTimer = null;

/*
 * Client-held question state, not reactive. Per question number:
 *  versions: [ { qid, seed, answeights, singlescore, tries: {pn: [{raw}]},
 *                slice, jumped } ]   (one per regen)
 *  usedQids, usedSeeds: for picking a fresh pool question / seed on regen
 */
const qstate = {};
export function getQuestionState () {
  return qstate;
}

// Persistence: resume an in-progress attempt after a refresh.  Everything is
// wrapped in try/catch, since storage can be unavailable or blocked.
const STORAGE_PREFIX = 'imasbasic-';
let saveTimer = null;

function loadSaved (aid) {
  try {
    const raw = window.localStorage.getItem(STORAGE_PREFIX + aid);
    if (raw) {
      const d = JSON.parse(raw);
      if (d && d.v === 2) { return d; }
    }
  } catch (e) {
    // empty
  }
  return null;
}

function clearSaved (aid) {
  try {
    window.localStorage.removeItem(STORAGE_PREFIX + aid);
  } catch (e) {
    // empty
  }
}

// Score history for by_assessment quizzes: [{ date, score }], kept per assessment
const HIST_PREFIX = 'imasbasichist-';

function loadHistory (aid) {
  try {
    const raw = window.localStorage.getItem(HIST_PREFIX + aid);
    if (raw) {
      const d = JSON.parse(raw);
      if (Array.isArray(d)) { return d; }
    }
  } catch (e) {
    // empty
  }
  return [];
}

function saveHistory (aid, hist) {
  try {
    window.localStorage.setItem(HIST_PREFIX + aid, JSON.stringify(hist));
  } catch (e) {
    // empty
  }
}

function clearHistory (aid) {
  try {
    window.localStorage.removeItem(HIST_PREFIX + aid);
  } catch (e) {
    // empty
  }
}

function saveNow () {
  saveTimer = null;
  const ai = store.assessInfo;
  if (!ai || !ai.has_active_attempt || store.attemptEnded || !ai.questions) { return; }
  try {
    // question settings are always reloaded from the server, so only the
    // attempt itself (start time and per-question versions/tries) is kept
    window.localStorage.setItem(STORAGE_PREFIX + store.aid, JSON.stringify({
      v: 2,
      starttime: ai.starttime,
      qstate: qstate
    }));
  } catch (e) {
    // empty
  }
}

function scheduleSave () {
  if (saveTimer === null) {
    saveTimer = window.setTimeout(saveNow, 50);
  }
}

function curVersion (qn) {
  const vs = qstate[qn].versions;
  return vs[vs.length - 1];
}

function newVersion (qid, seed) {
  return { qid: qid, seed: seed, answeights: null, singlescore: false, tries: {}, slice: null, jumped: false };
}

function postJSON (script, data, asForm) {
  return new Promise((resolve, reject) => {
    const opts = {
      url: store.APIbase + script,
      type: 'POST',
      dataType: 'text',
      data: data
    };
    if (asForm) {
      opts.processData = false;
      opts.contentType = false;
    }
    window.$.ajax(opts)
      .done(response => {
        try {
          resolve(JSON.parse(response.trim().replace(/^\uFEFF/, '')));
        } catch (e) {
          console.log('Response text:', response);
          reject(new Error('parseerror'));
        }
      })
      .fail((xhr, textStatus) => {
        if (textStatus === 'parsererror') {
          console.log('Response text:', xhr.responseText);
        }
        reject(new Error(textStatus === 'parsererror' ? 'parseerror' : 'noserver'));
      });
  });
}

export const actions = {
  loadAssessData (callback, doreset) {
    if (store.inTransit) {
      window.setTimeout(() => this.loadAssessData(callback, doreset), 20);
      return;
    }
    store.inTransit = true;
    store.errorMsg = null;
    store.inAssess = false;
    if (doreset) {
      // wipe everything stored for this assessment: in-progress work and history
      clearSaved(store.aid);
      clearHistory(store.aid);
      store.attemptEnded = false;
    }
    window.$.ajax({
      url: store.APIbase + 'basicloadassess.php?aid=' + encodeURIComponent(store.aid) +
        '&cid=' + encodeURIComponent(store.cid),
      dataType: 'json'
    })
      .done(response => {
        if (response.hasOwnProperty('error')) {
          this.handleError(response.error);
          return;
        }
        store.inProgress = false;
        store.timelimit_expired = false;
        clearTimeout(timelimitTimer);
        response = this.initAssessInfo(response);
        response = this.processSettings(response);
        store.assessInfo = response;
        this.restoreSaved();
        if (typeof callback !== 'undefined' && callback !== null) {
          callback();
        }
      })
      .fail((xhr, textStatus) => {
        this.handleError(textStatus === 'parsererror' ? 'parseerror' : 'noserver');
      })
      .always(() => {
        store.inTransit = false;
      });
  },
  // if an attempt was in progress when the page was last closed, restore it;
  // the Launch page then offers to resume it
  restoreSaved () {
    const ai = store.assessInfo;
    const saved = loadSaved(store.aid);
    if (!saved || !saved.qstate) { return; }
    // discard if the assessment's questions have changed since it was saved
    const same = ai.questions.length === Object.keys(saved.qstate).length &&
      ai.questions.every((q, qn) => {
        const rec = saved.qstate[qn];
        return rec && rec.versions && rec.versions.length > 0 &&
          rec.usedQids && rec.usedQids[0] === q.qid;
      });
    if (!same) {
      clearSaved(store.aid);
      return;
    }
    for (const qn in saved.qstate) {
      qstate[qn] = saved.qstate[qn];
    }
    ai.starttime = saved.starttime;
    ai.has_active_attempt = true;
    ai.resumed = true;
    this.refreshAll();
  },
  // fill in fields the views expect that the server would normally supply
  initAssessInfo (data) {
    const byAssess = data.submitby === 'by_assessment';
    // history survives restarts: prefer the in-memory copy, else storage
    const hist = !byAssess ? []
      : (data.prev_attempts && data.prev_attempts.length > 0
        ? data.prev_attempts : loadHistory(store.aid));
    Object.assign(data, {
      in_practice: true,
      has_active_attempt: false,
      prev_attempts: hist,
      scored_attempt: hist.length > 0 ? { score: hist[hist.length - 1].score } : {},
      // no real limit on retakes; the settings list hides this value
      allowed_attempts: byAssess ? 9999 : data.allowed_attempts,
      can_retake: true,
      can_use_latepass: 0,
      latepasses_avail: 0,
      keepscore: 'last',
      viewingb: 'never',
      scoresingb: 'never',
      singleshowwork: 0,
      groupmax: 0,
      userfullname: '',
      standalone: true,
      retakewait: 0,
      timelimit_multiplier: 1,
      show_results: true
    });
    if (!data.retake_penalty) {
      data.retake_penalty = { penalty: 0, n: 1 };
    }
    for (const k in qstate) { delete qstate[k]; }
    data.questions.forEach((q, qn) => {
      qstate[qn] = {
        versions: [newVersion(q.qid, q.seed)],
        usedQids: [q.qid],
        usedSeeds: [q.seed],
        drill: newDrill()
      };
      Object.assign(q, {
        try: 0,
        parts: [{ try: 0, score: 0, rawscore: 0, points_possible: q.points_possible }],
        status: 'unattempted',
        score: 0,
        rawscore: 0,
        gbscore: 0,
        gbrawscore: 0,
        html: null,
        jsparams: null,
        answeights: [1]
      });
    });
    return data;
  },
  startAssess (dopractice, password, newGroupMembers, callback, previewAll) {
    window.imathasDraw.reset();
    if (store.attemptEnded) {
      // retaking: reload the assessment for a fresh set of questions
      store.attemptEnded = false;
      this.loadAssessData(() => this.startAssess(dopractice, password, newGroupMembers, callback, previewAll));
      return;
    }
    const ai = store.assessInfo;
    const resuming = !!ai.resumed;
    delete ai.resumed;
    if (!resuming) {
      // start fresh
      clearSaved(store.aid);
      this.initAssessInfo(ai);
    }
    store.autosaveQueue = {};
    store.autosaveTimeactive = {};
    store.initValues = {};
    store.initTimes = {};
    store.timeActive = {};
    store.timeActivated = {};
    store.work = {};
    store.inAssess = true;
    store.attemptEnded = false;
    ai.has_active_attempt = true;
    if (!resuming) {
      ai.starttime = Date.now();
    }
    let extra = {};
    if (ai.timelimit > 0) {
      const elapsed = Math.floor((Date.now() - ai.starttime) / 1000);
      extra = {
        timelimit_expiresin: Math.max(0, ai.timelimit - elapsed),
        timelimit_gracein: ai.overtime_grace > 0
          ? Math.max(0, ai.timelimit + ai.overtime_grace - elapsed) : 0
      };
    }
    extra.questions = ai.questions;
    extra = this.processSettings(extra);
    delete extra.questions;
    Object.assign(ai, extra);
    store.inProgress = true;
    if (resuming && ai.timelimit > 0 && extra.timelimit_expiresin <= 0 &&
      !(extra.timelimit_gracein > 0)
    ) {
      // time ran out while the page was closed
      store.inTransit = true;
      this.finishAttempt().catch(e => this.handleError(e.message)).then(() => {
        store.inTransit = false;
      });
      return;
    }

    scheduleSave();
    const route = () => {
      if (typeof callback !== 'undefined' && callback !== null) {
        callback();
        return;
      }
      const hasIntro = (ai.intro !== '' || ai.resources.length > 0);
      if (ai.displaymethod === 'skip') {
        Router.push(hasIntro ? '/skip/0' : '/skip/1');
      } else if (ai.displaymethod === 'full') {
        if (ai.hasOwnProperty('interquestion_pages')) {
          Router.push(hasIntro ? '/full/page/0' : '/full/page/1');
        } else {
          Router.push('/full');
        }
      } else if (ai.displaymethod === 'drill') {
        Router.push(hasIntro ? '/drill/0' : '/drill/1');
      } else {
        this.handleError('unsupported_displaymethod');
      }
    };
    if (ai.displaymethod === 'full') {
      // full test displays everything at once, so load all questions first
      store.inTransit = true;
      this.loadAllQuestions().then(() => {
        store.inTransit = false;
        route();
      }).catch(e => {
        store.inTransit = false;
        this.handleError(e.message);
      });
    } else {
      route();
    }
  },
  loadAllQuestions (forceAnswers, onlyLoaded) {
    let p = Promise.resolve();
    store.assessInfo.questions.forEach((q, qn) => {
      if (onlyLoaded && q.html === null) { return; }
      p = p.then(() => this.loadQuestionInternal(qn, { forceAnswers: forceAnswers }));
    });
    return p;
  },
  /*
   * Decide which parts show answers. Mirrors AssessRecord::getQuestionHtml.
   * Returns { showansparts: {pn: bool}, hasAny: bool }
   */
  computeShowAns (qn, forceAnswers) {
    const q = store.assessInfo.questions[qn];
    const ver = curVersion(qn);
    const numParts = ver.answeights ? ver.answeights.length : 0;
    const showscores = this.scoresVisible();
    const jumped = ver.jumped && q.jump_to_answer;
    // by_assessment "after_take" answers show once the attempt is submitted
    forceAnswers = forceAnswers || (store.attemptEnded && q.showans === 'after_take');
    const showansparts = {};
    let hasAny = false;
    for (let pn = 0; pn < numParts; pn++) {
      // the question writer's $trylimit for the part, if any
      const trylimit = partTriesMax(q, pn);
      const t = ver.tries[pn] || [];
      const n = t.length;
      const lastraw = n > 0 ? t[n - 1].raw : null;
      let show = false;
      if (forceAnswers || jumped) {
        show = true;
      } else if (q.showans === 'never') {
        show = false;
      } else if (q.showans === 'after_lastattempt' && n >= trylimit) {
        show = true;
      } else if (q.showans === 'with_score' && showscores && n >= trylimit) {
        show = true;
      } else if (q.showans === 'after_n' && n >= q.showans_aftern) {
        show = true;
      } else if ((q.showans === 'after_lastattempt' || q.showans === 'after_n') &&
        n > 0 && lastraw === 1
      ) {
        show = true;
      }
      showansparts[pn] = show;
      hasAny = hasAny || show;
    }
    if (forceAnswers || jumped) { hasAny = true; }
    return { showansparts: showansparts, hasAny: hasAny, jumped: !!jumped };
  },
  scoresVisible () {
    const ai = store.assessInfo;
    return ai.showscores === 'during' ||
      (ai.showscores === 'at_end' && !!store.attemptEnded);
  },
  /*
   * Fetch a question from the server and update the question object.
   * opts: regen, jumptoans, forceAnswers.  Returns a promise.
   */
  loadQuestionInternal (qn, opts) {
    opts = opts || {};
    const ai = store.assessInfo;
    const q = ai.questions[qn];
    const rec = qstate[qn];
    if (opts.regen && !q.canregen && !opts.drillregen) {
      return Promise.reject(new Error('out_of_regens'));
    }
    if (opts.jumptoans) {
      curVersion(qn).jumped = true;
    }
    let ver = curVersion(qn);
    // a regen starts a fresh version, so nothing is shown yet
    const show = opts.regen
      ? { showansparts: {}, hasAny: false, jumped: false }
      : this.computeShowAns(qn, opts.forceAnswers);
    const data = {
      aid: store.aid,
      cid: store.cid,
      qn: qn,
      qid: ver.qid,
      seed: ver.seed,
      server_state: JSON.stringify(ver.slice || {}),
      regen: opts.regen ? 1 : 0,
      oldqids: JSON.stringify(rec.usedQids),
      oldseeds: JSON.stringify(rec.usedSeeds),
      showansparts: JSON.stringify(show.hasAny ? show.showansparts : {}),
      includeans: show.hasAny ? 1 : 0,
      hidescoremarkers: this.scoresVisible() ? 0 : 1
    };
    if (opts.jumptoans || show.jumped) {
      data.jumptoans = 1;
    }
    return postJSON('basicloadquestion.php', data).then(resp => {
      if (resp.hasOwnProperty('error')) {
        throw new Error(resp.error);
      }
      if (opts.regen) {
        if (q.jsparams) {
          window.imathasAssess.clearparams(q.jsparams);
        }
        this.clearInitValue(qn);
        ver = newVersion(resp.qid, resp.seed);
        rec.versions.push(ver);
        rec.usedQids.push(resp.qid);
        rec.usedSeeds.push(resp.seed);
        // pool questions may have different settings
        Object.assign(q, resp.question, { regen: rec.versions.length - 1 });
      }
      ver.slice = resp.server_state;
      this.applyDisplay(qn, resp);
    });
  },
  // apply a displayQuestion result (html, jsparams, ...) to a question
  applyDisplay (qn, disp) {
    const ai = store.assessInfo;
    const q = ai.questions[qn];
    const ver = curVersion(qn);
    ver.answeights = disp.answeights;
    q.html = disp.html;
    // the original replaced the whole question object, which dropped this;
    // we update in place, so clear it to make Question.vue re-render and re-init
    delete q.rendered;
    q.jsparams = disp.jsparams;
    q.useda11yalt = disp.useda11yalt;
    if (disp.hasOwnProperty('soln')) {
      q.soln = disp.soln;
      q.solnopts = disp.solnopts;
    }
    if (disp.errors && disp.errors.length) {
      if (!ai.scoreerrors) { ai.scoreerrors = {}; }
      ai.scoreerrors[qn] = disp.errors;
    }
    this.refreshQuestion(qn);
  },
  loadQuestion (qn, regen, jumptoans, skipdirtycheck, drillaction) {
    this.prepForSave('all');
    if (store.inTransit) {
      window.setTimeout(() => this.loadQuestion(qn, regen, jumptoans, skipdirtycheck, drillaction), 20);
      return;
    }
    store.inTransit = true;
    store.errorMsg = null;
    this.loadQuestionInternal(qn, { regen: regen, jumptoans: jumptoans })
      .catch(e => this.handleError(e.message))
      .then(() => { store.inTransit = false; });
  },
  startDrill (qn) {
    if (store.inTransit) {
      window.setTimeout(() => this.startDrill(qn), 20);
      return;
    }
    const q = store.assessInfo.questions[qn];
    const rec = qstate[qn];
    const fresh = rec.drill.complete || rec.versions.length > 1;
    delete q.drilllastoutcome;
    startRun(rec.drill, store.assessInfo.drillsettings, Date.now());
    store.inTransit = true;
    store.errorMsg = null;
    let p;
    if (fresh) {
      // a previous run finished; start over from a new version
      rec.versions = [curVersion(qn)];
      p = this.loadQuestionInternal(qn, { regen: true, drillregen: true })
        .then(() => { rec.versions.splice(0, 1); });
    } else {
      p = this.loadQuestionInternal(qn);
    }
    p.catch(e => this.handleError(e.message)).then(() => {
      this.refreshQuestion(qn);
      store.inTransit = false;
    });
  },
  stopDrill (qn) {
    stopRun(qstate[qn].drill);
    this.refreshQuestion(qn);
  },
  advanceDrill (qn) {
    if (store.inTransit) {
      window.setTimeout(() => this.advanceDrill(qn), 20);
      return;
    }
    qstate[qn].drill.awaitingNext = false;
    delete store.assessInfo.questions[qn].drilllastoutcome;
    store.inTransit = true;
    this.loadQuestionInternal(qn, { regen: true, drillregen: true })
      .catch(e => this.handleError(e.message))
      .then(() => { store.inTransit = false; });
  },
  handleDrillTimeout (qn) {
    // go through the normal submit flow, forced, since there may be nothing
    // new to submit when the timer runs out
    this.submitQuestion([qn], false, true);
  },
  // after scoring in drill mode: decide whether to continue, pause, regen or finish
  drillAfterScore (qns, changed) {
    const ai = store.assessInfo;
    let p = Promise.resolve();
    if (ai.displaymethod !== 'drill') { return p; }
    const settings = ai.drillsettings;
    qns.forEach(qn => {
      qn = parseInt(qn);
      const d = qstate[qn].drill;
      const q = ai.questions[qn];
      delete q.drilllastoutcome;
      const now = Date.now();
      if (!changed.hasOwnProperty(qn)) {
        // nothing submitted: just finish a timed-out run
        if (d.status && timedOut(d, settings, now)) {
          recordCompletion(d, settings, qstate[qn].versions.length, now);
        }
        this.refreshQuestion(qn);
        return;
      }
      const res = processProgress(q, d, settings, qstate[qn].versions.length, now);
      if (typeof res === 'object') {
        p = p.then(() => this.loadQuestionInternal(qn, { regen: true, drillregen: true }))
          .then(() => { q.drilllastoutcome = res.regen; });
      } else {
        this.refreshQuestion(qn);
      }
    });
    return p;
  },
  prepForSave (qns) { // qns is array of ids, or 'all' to callback on all
    for (let k in window.callbackstack) {
      k = parseInt(k);
      if (qns === 'all' || qns.indexOf(k < 1000 ? k : (Math.floor(k / 1000) - 1)) > -1) {
        window.callbackstack[k](k);
      }
    }
    if (typeof window.tinyMCE !== 'undefined') { window.tinyMCE.triggerSave(); }
  },
  /*
   * Recompute a question's try/score/status fields from the client-held
   * versions, and re-derive the processSettings fields.
   */
  refreshQuestion (qn) {
    const ai = store.assessInfo;
    const q = ai.questions[qn];
    const rec = qstate[qn];
    const ver = curVersion(qn);
    const res = scoreQuestion({
      points_possible: q.points_possible,
      retry_penalty: q.retry_penalty,
      retry_penalty_after: q.retry_penalty_after,
      tries_max: q.tries_max,
      versions: rec.versions
    }, ai);
    q.try = res.try;
    q.parts = res.parts;
    q.score = res.score;
    q.rawscore = res.rawscore;
    q.gbscore = res.gbscore;
    q.gbrawscore = res.gbrawscore;
    q.status = res.status;
    q.regen = rec.versions.length - 1;
    q.seed = ver.seed;
    q.qid = ver.qid;
    q.singlescore = !!ver.singlescore;
    if (ver.answeights) {
      q.answeights = ver.answeights;
    }
    // per-part try limits from the question writer's $trylimit, capped at
    // tries_max, as the server tracks them in the slice.  Mirrors
    // AssessRecord::getPartTriesMaxList
    const partlimits = {};
    let haslimits = false;
    if (ver.slice && ver.slice.trylimit) {
      for (const pn in ver.slice.trylimit) {
        partlimits[pn] = Math.min(parseInt(ver.slice.trylimit[pn]), q.tries_max);
        haslimits = true;
      }
    }
    if (haslimits) {
      q.tries_max_parts = partlimits;
    } else {
      delete q.tries_max_parts;
    }
    if (ver.jumped && q.jump_to_answer) {
      q.try = q.tries_max;
      q.status = 'attempted';
      q.did_jump_to_ans = true;
    } else {
      q.did_jump_to_ans = false;
    }
    if (ai.displaymethod === 'drill') {
      this.syncDrill(qn);
    }
    this.processSettings({ questions: { [qn]: q } });
    ai.score = totalScore(ai.questions);
    scheduleSave();
  },
  // copy the drill record onto the question object, and apply the drill
  // score rule: full credit if any completed run had a correct answer
  syncDrill (qn) {
    const q = store.assessInfo.questions[qn];
    const d = qstate[qn].drill;
    q.drillstatus = d.status;
    q.drillcount = d.count;
    q.drillresults = d.results.slice();
    q.drillcomplete = d.complete;
    q.drillawaitingnext = d.awaitingNext;
    if (d.end !== null) {
      q.drillend_in = Math.max(0, Math.round((d.end - Date.now()) / 1000));
    } else {
      delete q.drillend_in;
    }
    const credit = drillCredit(d);
    q.score = credit ? q.points_possible : 0;
    q.gbscore = q.score;
    q.rawscore = credit ? 1 : 0;
    q.gbrawscore = q.rawscore;
  },
  submitAssessment () {
    let warnMsg = 'header-confirm_assess_submit';
    if (store.assessInfo.submitby === 'by_assessment') {
      let qAttempted = 0;
      const changedQuestions = this.getChangedQuestions();
      for (const i in store.assessInfo.questions) {
        if (store.assessInfo.questions[i].try > 0 ||
          changedQuestions.hasOwnProperty(i)
        ) {
          qAttempted++;
        }
      }
      if (qAttempted !== store.assessInfo.questions.length) {
        warnMsg = 'header-confirm_assess_unattempted_submit';
      }
      store.confirmObj = {
        body: warnMsg,
        action: () => {
          const qns = [];
          for (let k = 0; k < store.assessInfo.questions.length; k++) {
            qns.push(k);
          }
          this.submitQuestion(qns, true);
        }
      };
    }
  },
  submitWork () {
    Router.push('/summary');
  },
  submitQuestion (qns, endattempt, force, sandboxFlushed) {
    store.somethingDirty = false;
    if (store.inTransit) {
      window.setTimeout(() => this.submitQuestion(qns, endattempt, force, sandboxFlushed), 20);
      return;
    }
    if (typeof qns !== 'object') {
      qns = [qns];
    }

    // questions in the question sandbox (iframes) send their final values first
    if (!sandboxFlushed && window.imathasAssess.flushSandboxes) {
      const flush = window.imathasAssess.flushSandboxes(qns);
      if (flush) {
        store.inTransit = true;
        flush.then(() => {
          store.inTransit = false;
          this.submitQuestion(qns, endattempt, force, true);
        });
        return;
      }
    }

    this.prepForSave(qns);

    const changedQuestions = this.getChangedQuestions(qns);
    if (Object.keys(changedQuestions).length === 0 && !endattempt && !force) {
      store.errorMsg = 'nochange';
      return;
    }
    store.inTransit = true;

    window.MQeditor.resetEditor();
    window.imathasAssess.clearTips();

    const data = new FormData();
    let valstr;
    for (const qn in changedQuestions) {
      if (store.assessInfo.displaymethod !== 'full' && store.timeActivated.hasOwnProperty(qn)) {
        store.timeActive[qn] += (new Date() - store.timeActivated[qn]);
      }
      // run any pre-submit routines.  The question type wants to return a value,
      // it will get returned here.
      if (changedQuestions[qn].length === 1 && changedQuestions[qn][0] === 0) {
        valstr = window.imathasAssess.preSubmit(qn);
        if (valstr !== false) {
          data.append('qn' + qn + '-val', valstr);
        }
      }
      // get presubmit for multipart parts
      for (let k = 0; k < changedQuestions[qn].length; k++) {
        const subqn = (parseInt(qn) + 1) * 1000 + changedQuestions[qn][k];
        valstr = window.imathasAssess.preSubmit(subqn);
        if (valstr !== false) {
          data.append('qn' + subqn + '-val', valstr);
        }
      }
    }
    const qids = {};
    const states = {};
    const forceans = {};
    const jumped = {};
    for (const qn in changedQuestions) {
      const regex = new RegExp('^(qn|tc|qs)(' + qn + '\\b|' + (parseInt(qn) + 1) + '\\d{3})');
      window.$('#questionwrap' + qn).find('input,select,textarea').each(function (i, el) {
        if (el.name.match(regex)) {
          if ((el.type !== 'radio' && el.type !== 'checkbox') || el.checked) {
            if (el.type === 'file') {
              return; // file uploads aren't supported
            }
            data.append(el.name, window.imathasAssess.preSubmitString(el.name, el.value));
          }
        }
      });
      const ver = curVersion(parseInt(qn));
      qids[qn] = ver.qid;
      states[qn] = ver.slice || { seed: ver.seed };
      jumped[qn] = ver.jumped ? 1 : 0;
      forceans[qn] = (store.attemptEnded && store.assessInfo.questions[qn].showans === 'after_take') ? 1 : 0;
    }
    data.append('aid', store.aid);
    data.append('cid', store.cid);
    data.append('toscoreqn', JSON.stringify(changedQuestions));
    data.append('qids', JSON.stringify(qids));
    data.append('server_states', JSON.stringify(states));
    data.append('forceans', JSON.stringify(forceans));
    data.append('jumped', JSON.stringify(jumped));
    data.append('showscores', this.scoresVisible() ? 1 : 0);

    const finish = () => {
      for (const qn in changedQuestions) {
        if (store.assessInfo.scoreerrors) {
          delete store.assessInfo.scoreerrors[qn];
        }
        delete store.initValues[qn];
      }
      if (endattempt) {
        return this.finishAttempt();
      } else if (qns.length === 1 && store.assessInfo.displaymethod !== 'drill') {
        nextTick(() => this.scrollToResult(qns[0]));
      }
    };

    const scoring = Object.keys(changedQuestions).length === 0
      ? Promise.resolve({ questions: {} })
      : postJSON('basicscorequestion.php', data, true);

    scoring.then(response => {
      if (response.hasOwnProperty('error')) {
        throw new Error(response.error);
      }
      store.errorMsg = null;
      for (const qn in response.questions) {
        this.recordScore(parseInt(qn), response.questions[qn]);
      }
    }).then(() => this.drillAfterScore(qns, changedQuestions)).then(finish).catch(e => {
      this.handleError(e.message);
    }).then(() => {
      store.inTransit = false;
    });
  },
  // record the results of scoring into the client-held tries
  recordScore (qn, res) {
    const ver = curVersion(qn);
    const oldslice = ver.slice || {};
    const newslice = res.server_state;
    const oldatt = oldslice.partattemptn || {};
    const newatt = newslice.partattemptn || {};
    const raws = newslice.rawscore || {};
    for (const pn in newatt) {
      const have = (ver.tries[pn] || []).length;
      for (let a = have; a < newatt[pn]; a++) {
        if (!ver.tries[pn]) { ver.tries[pn] = []; }
        ver.tries[pn].push({ raw: raws[pn] !== undefined ? raws[pn] : 0 });
      }
      if (newatt[pn] === (oldatt[pn] || 0) && ver.tries[pn] && ver.tries[pn].length > 0 &&
        raws[pn] !== undefined
      ) {
        // part wasn't resubmitted, but its score may have changed
        ver.tries[pn][ver.tries[pn].length - 1].raw = raws[pn];
      }
    }
    if (Array.isArray(res.answeights) && res.answeights.length > 0) {
      ver.answeights = res.answeights;
    }
    ver.singlescore = res.scoreMethod || false;
    ver.slice = newslice;
    // the response includes the re-displayed question, reflecting the new score
    this.applyDisplay(qn, res.disp);
  },
  scrollToResult (qn) {
    const ai = store.assessInfo;
    const hasSeqNext = ai.questions[qn].jsparams && ai.questions[qn].jsparams.hasseqnext;
    let el;
    if (!hasSeqNext) {
      const wrapper = document.getElementById('questionwrap' + qn);
      if (!wrapper) { return; }
      el = wrapper.parentNode.parentNode;
      window.$(el).find('.scoreresult').focus();
    } else {
      el = window.$('#questionwrap' + qn).find('.seqsepwrap').last();
      el.focus();
      el = el[0];
    }
    if (!el) { return; }
    const bounding = el.getBoundingClientRect();
    if (bounding.top < 0 || bounding.bottom > document.documentElement.clientHeight) {
      el.scrollIntoView();
    }
  },
  finishAttempt () {
    const ai = store.assessInfo;
    clearTimeout(timelimitTimer);
    store.attemptEnded = true;
    store.inProgress = false;
    clearSaved(store.aid);
    if (ai.submitby === 'by_assessment') {
      ai.has_active_attempt = false;
    }
    ai.score = totalScore(ai.questions);
    ai.scored_attempt = { score: ai.score };
    if (ai.submitby === 'by_assessment') {
      ai.prev_attempts = ai.prev_attempts.concat([{
        date: new Date().toLocaleString(),
        score: ai.score
      }]);
      saveHistory(store.aid, ai.prev_attempts);
    } else {
      ai.prev_attempts = [{ score: ai.score }];
    }
    ai.can_retake = (ai.submitby === 'by_question') ? false : true;
    // scores may now be visible, and answers may now show
    return this.loadAllQuestions(false, true).then(() => {
      this.refreshAll();
      Router.push('/summary');
    });
  },
  refreshAll () {
    store.assessInfo.questions.forEach((q, qn) => this.refreshQuestion(qn));
  },
  gotoSummary () {
    if (store.assessInfo.submitby === 'by_question') {
      this.endAssess(() => {});
    }
  },
  doAutosave () {},
  clearAutosave () {},
  clearAutosaveTimer () {},
  addAutosaveData () {},
  markAutosavesDone () {},
  submitAutosave () {},
  handleTimelimitUp () {
    if (store.assessInfo.has_active_attempt || store.inProgress) {
      store.errorMsg = 'timesup_submitting';
      this.prepForSave('all');
      setTimeout(() => {
        const tosub = Object.keys(this.getChangedQuestions());
        this.submitQuestion(tosub.map(Number), true, true);
      }, 1000);
    }
  },
  handleShowworklimitUp () {},
  handleDueDate () {},
  endAssess (callback) {
    window.MQeditor.resetEditor();
    window.imathasAssess.clearTips();
    if (store.inTransit) {
      window.setTimeout(() => this.endAssess(callback), 20);
      return;
    }
    store.inTransit = true;
    store.errorMsg = null;
    this.finishAttempt().then(() => {
      if (typeof callback === 'function') { callback(); }
    }).catch(e => this.handleError(e.message)).then(() => {
      store.inTransit = false;
    });
  },
  getScores (callback) {
    this.refreshAll();
    if (typeof callback === 'function') { callback(); }
  },
  getQuestions () {
    if (store.inTransit) {
      window.setTimeout(() => this.getQuestions(), 20);
      return;
    }
    store.inTransit = true;
    this.loadAllQuestions(false)
      .catch(e => this.handleError(e.message))
      .then(() => { store.inTransit = false; });
  },
  redeemLatePass () {},
  routeToStart () {
    Router.push('/');
  },
  setLivepollStatus () {},
  getHasShowworkAfter () {
    return false;
  },
  setInitValue (qn, fieldname, val) {
    if (!store.initValues.hasOwnProperty(qn)) {
      store.initValues[qn] = {};
    }
    // only record initvalue if we don't already have one
    if (!fieldname.match(/^sw/)) {
      const m = fieldname.match(/^(qs|qn|tc)(\d+)/);
      const qref = m[2];
      // for draw questions, overwrite blank to the expected blank format
      if (store.assessInfo.questions[qn].jsparams[qref].qtype === 'draw' && val === '') {
        val = ';;;;;;;;';
      }
    }
    if (!store.initValues[qn].hasOwnProperty(fieldname)) {
      store.initValues[qn][fieldname] = val;
    }
  },
  getInitValue (qn, fieldname) {
    if (!store.initValues.hasOwnProperty(qn)) {
      return '';
    } else if (!store.initValues[qn].hasOwnProperty(fieldname)) {
      return '';
    } else {
      return store.initValues[qn][fieldname];
    }
  },
  /*
   * Compare two HTML strings by parsed DOM, so differences in entity
   * encoding (&amp;), attribute order, and self-closing slashes are ignored.
   */
  htmlEquivalent (a, b) {
    if (typeof a !== 'string' || typeof b !== 'string' ||
      a.indexOf('<') === -1 || b.indexOf('<') === -1
    ) {
      return false;
    }
    // DOMParser gives an inert document: no scripts run, no resources load
    const parser = new DOMParser();
    const d1 = parser.parseFromString(a.trim(), 'text/html').body;
    const d2 = parser.parseFromString(b.trim(), 'text/html').body;
    d1.normalize();
    d2.normalize();
    return d1.isEqualNode(d2);
  },
  clearInitValue (qn) {
    store.initValues[qn] = {};
  },
  getInitTimeactive () {
    return 0;
  },
  setRendered (qn, value) {
    if (store.assessInfo) {
      store.assessInfo.questions[qn].rendered = value;
    }
  },
  getChangedQuestions (qns) {
    if (typeof qns !== 'object') {
      if (!store.assessInfo.hasOwnProperty('questions')) {
        return {};
      }
      qns = [];
      for (let qn = 0; qn < store.assessInfo.questions.length; qn++) {
        qns.push(qn);
      }
    }
    const changed = {};
    let m;
    for (let k = 0; k < qns.length; k++) {
      const qn = qns[k];
      const regex = new RegExp('^(qn|tc|qs)(' + qn + '\\b|' + (qn * 1 + 1) + '\\d{3})');
      window.$('#questionwrap' + qn).find('input,select,textarea').each(function (i, el) {
        if ((m = el.name.match(regex)) !== null) {
          let thisChanged = false;
          if (el.type === 'radio' || el.type === 'checkbox') {
            if (el.checked && el.value !== actions.getInitValue(qn, el.name)) {
              thisChanged = true;
            } else if (!el.checked && el.value === actions.getInitValue(qn, el.name)) {
              thisChanged = true;
            }
          } else if (el.type === 'file') {
            thisChanged = false;
          } else {
            const curVal = el.value.trim();
            if (curVal !== '' && curVal !== actions.getInitValue(qn, el.name) &&
              !(el.tagName === 'TEXTAREA' && actions.htmlEquivalent(curVal, actions.getInitValue(qn, el.name)))
            ) {
              thisChanged = true;
            }
          }
          if (thisChanged) {
            if (!changed.hasOwnProperty(qn)) {
              changed[qn] = [];
            }
            let pn = 0;
            const qidnum = parseInt(m[2]);
            if (qidnum > 1000) {
              pn = qidnum % 1000;
            }
            if (changed[qn].indexOf(pn) === -1) {
              changed[qn].push(pn);
            }
          }
        }
      });
      // look to see if any have submitblank set
      if (store.assessInfo.questions[qn].hasOwnProperty('jsparams') &&
        store.assessInfo.questions[qn].jsparams
      ) {
        const curqparams = store.assessInfo.questions[qn].jsparams;
        for (const qref in curqparams) {
          if (curqparams.submitall ||
            (qref.match(/\d/) && curqparams[qref].hasOwnProperty('submitblank'))
          ) {
            let pn = 0;
            if (qref > 1000) {
              pn = qref % 1000;
            }
            if (!changed.hasOwnProperty(qn)) {
              changed[qn] = [];
            }
            if (changed[qn].indexOf(pn) === -1) {
              changed[qn].push(pn);
            }
          }
        }
      }
    }
    return changed;
  },
  handleError (error) {
    store.errorMsg = error;
  },
  updateTreeReader () {},
  enableMQ () {
    store.enableMQ = true;
    window.imathasAssess.clearLivePreviewTimeouts();
    window.$('input[type=button][id^=pbtn],button[id^=pbtn]').hide();
    window.$('span[id^=p] span[id^=lpbuf]').empty();
    window.MQeditor.toggleMQAll('input[data-mq]', true);
    window.imathasAssess.toggleMQfillins(true);
    if (window.imathasAssess.toggleSandboxMQ) {
      window.imathasAssess.toggleSandboxMQ(true);
    }
  },
  disableMQ () {
    store.enableMQ = false;
    window.MQeditor.resetEditor();
    window.$('input[type=button][id^=pbtn],button[id^=pbtn]').show().trigger('click');
    window.MQeditor.toggleMQAll('input[data-mq]', false);
    window.imathasAssess.toggleMQfillins(false);
    if (window.imathasAssess.toggleSandboxMQ) {
      window.imathasAssess.toggleSandboxMQ(false);
    }
  },
  copySettings (response) {
    // overwrite existing questions with new data
    if (response.hasOwnProperty('questions')) {
      if (!store.assessInfo.hasOwnProperty('questions')) {
        store.assessInfo.questions = [];
      }
      for (const i in response.questions) {
        const iint = parseInt(i);
        if (response.questions[i].category === null &&
          store.assessInfo.questions.hasOwnProperty(iint) &&
          store.assessInfo.questions[iint].hasOwnProperty('category')
        ) {
          response.questions[i].category = store.assessInfo.questions[iint].category;
        }
        store.assessInfo.questions[iint] = response.questions[i];
      }
      delete response.questions;
    }
    // copy other settings from response to store
    store.assessInfo = Object.assign({}, store.assessInfo, response);
  },
  processSettings (data) {
    if (data.hasOwnProperty('questions')) {
      for (const i in data.questions) {
        const thisq = data.questions[i];

        data.questions[i].canretry = (thisq.try < thisq.tries_max);
        data.questions[i].canretry_primary = data.questions[i].canretry;
        data.questions[i].tries_remaining = thisq.tries_max - thisq.try;
        delete data.questions[i].tries_remaining_range;
        // whether any part with value has been tried; question-level try
        // is the min over parts, so is 0 until all parts are tried
        data.questions[i].some_parts_tried = false;
        if (!data.questions[i].did_jump_to_ans && thisq.hasOwnProperty('parts')) {
          let trymin = 1e10;
          let trymax = 0;
          let canretrydet = false;
          let canretryany = false;
          let sometried = false;
          // before any tries, parts only has part 0; with per-part try
          // limits, this includes the untried parts too
          const parts = detailParts(thisq);
          for (const pn in parts) {
            const part = parts[pn];
            const remaining = partTriesMax(thisq, pn) - part.try;
            const parthasnoval = (thisq.hasOwnProperty('answeights') &&
             parseFloat(thisq.answeights[pn]) === 0) ||
              (part.hasOwnProperty('points_possible') &&
              parseFloat(part.points_possible) === 0);
            // fixed for if answeights[0] = 0 on first load
            if (remaining < trymin && (!parthasnoval || (parseInt(pn) === 0 && parseInt(thisq.try) === 0))) {
              trymin = remaining;
            }
            if (remaining > trymax && (!parthasnoval || (parseInt(pn) === 0 && parseInt(thisq.try) === 0))) {
              trymax = remaining;
            }
            if (remaining > 0 && !parthasnoval) {
              canretryany = true;
            }
            if (part.try > 0 && !parthasnoval) {
              sometried = true;
            }
            if (remaining > 0 &&
              (!part.hasOwnProperty('rawscore') ||
                part.rawscore < 1 ||
                part.req_manual
              )
            ) {
              canretrydet = true;
            }
          }
          data.questions[i].canretry_primary = canretrydet;
          data.questions[i].some_parts_tried = sometried;
          if (thisq.tries_max_parts) {
            // per-part try limits: question-level try (the min over parts)
            // can't be compared against tries_max
            data.questions[i].canretry = canretryany;
            data.questions[i].tries_remaining = trymax;
          }
          if (trymin !== trymax) {
            data.questions[i].tries_remaining_range = [trymin, trymax];
          }
        }
        if (thisq.regens_max && thisq.regen < thisq.regens_max - 1) {
          data.questions[i].canregen = true;
          data.questions[i].regens_remaining = thisq.regens_max - thisq.regen - 1; // -1 to adjust to current version
        } else {
          data.questions[i].canregen = false;
          data.questions[i].regens_remaining = 0;
        }
        data.questions[i].has_details = (thisq.hasOwnProperty('parts') && (
          detailParts(thisq).length > 1 || (
            thisq.parts[0].hasOwnProperty('penalties') &&
            thisq.parts[0].penalties.length > 0
          ))
        );
        if (data.questions[i].withdrawn !== 0) {
          data.questions[i].canretry = false;
          data.questions[i].tries_remaining = 0;
          data.questions[i].canregen = false;
          data.questions[i].regens_remaining = 0;
        }
        // if conditional and out of tries, set hasseqnext to false
        if (data.questions[i].jsparams &&
            data.questions[i].jsparams.hasseqnext &&
            data.questions[i].jsparams.submitall &&
            data.questions[i].try === data.questions[i].tries_max
        ) {
          data.questions[i].jsparams.hasseqnext = false;
        }
      }
    }
    if (data.hasOwnProperty('showscores')) {
      data.show_scores_during = (data.showscores === 'during');
    }
    if (data.hasOwnProperty('timelimit_expiresin')) {
      window.clearTimeout(timelimitTimer);
      const now = new Date().getTime();
      const expires = data.timelimit_expiresin * 1000;
      const grace = data.timelimit_gracein * 1000;

      // local timers only; the time limit is not enforced by the server
      data.timelimit_local_expires = now + expires;
      data.timelimit_local_grace = grace > 0 ? now + grace : 0;
      store.timelimit_restricted = 0;
      if (expires > 0) {
        timelimitTimer = setTimeout(() => { this.handleTimelimitUp(); }, grace > 0 ? grace : expires);
        store.timelimit_expired = false;
        store.timelimit_grace_expired = false;
      } else {
        store.timelimit_expired = true;
        store.timelimit_grace_expired = true;
        if (grace > 0) {
          timelimitTimer = setTimeout(() => { this.handleTimelimitUp(); }, grace);
          store.timelimit_grace_expired = false;
        }
      }
    }
    if (data.hasOwnProperty('questions') && data.hasOwnProperty('interquestion_text')) {
      // map and override previous interquestion_text, if map defined
      mapInterquestionTexts(data, data.questions);
    }
    if (data.hasOwnProperty('interquestion_text')) {
      mapInterquestionPages(data, data.questions);
    }
    if (data.hasOwnProperty('noprint') && data.noprint === 1) {
      // want to block printing - inject print styles
      const styleEl = document.createElement('style');
      styleEl.type = 'text/css';
      styleEl.media = 'print';
      styleEl.innerText = 'body { display: none;}';
      document.head.appendChild(styleEl);
    }
    if (data.hasOwnProperty('useMQ')) {
      if (data.useMQ === true && !store.enableMQ) {
        this.enableMQ();
      } else if (data.useMQ === false && store.enableMQ) {
        this.disableMQ();
      }
    }
    if (data.hasOwnProperty('name')) {
      window.document.title = data.name;
    }
    return data;
  }
};
