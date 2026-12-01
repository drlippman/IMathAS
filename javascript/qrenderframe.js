// IMathAS: frame side of the gradebook question renderer (assess2/qrender.php).
// Pairs with javascript/qrenderhost.js in the main-domain shell. See
// gradebook-isolation-plan.md.
//
// The document is an ordered stack of "gaps" (empty spacers the shell
// overlays its own UI on) and "slots" (rendered question content):
//   [gap][slot][gap][gap][slot][gap]...
// The shell owns the order and the gap heights; this side owns slot content
// and reports where everything ended up. Slots/gaps left out of a layout are
// kept (hidden), so filtering rows doesn't lose rendered content.
//
// Shell -> frame messages:
//   {type:'init', mqEnabled}
//   {type:'layout', seq:[{gap:id} | {slot:id, label:str}, ...]}
//   {type:'gaps', heights:{gapid: px}}
//   {type:'render', id, qn, html, jsparams, disabled, mq, extra}  (qn optional)
//   {type:'clear', id}
//   {type:'focusSlot', id}
//   {type:'op', op, state}            page-wide display toggles (allowlisted),
//                                     remembered for slots rendered later
//   {type:'highlight', id, qn, part, on}   highlight answer box for a part
// Frame -> shell messages:
//   {type:'ready'}
//   {type:'geometry', gaps:{id: top}, slots:{id: {top, height}}, height}
//   {type:'open', url}
//   {type:'focusChrome', id}
//   {type:'highlight', id, part, on}  answer box hovered/focused
//   {type:'overlay', top, bottom}     span covered by open popups (none: no top)
// Nothing frame -> shell carries answer or score data, and the shell trusts
// none of it for anything but layout/highlighting.
(function () {
  'use strict';
  var mainOrigin = window.qrenderMainOrigin;
  var root = document.getElementById('qrender-root');
  var hiddenHold = document.createElement('div');
  hiddenHold.style.display = 'none';
  hiddenHold.setAttribute('aria-hidden', 'true');
  document.body.appendChild(hiddenHold);
  var gapEls = {};   // id -> spacer element
  var slotEls = {};  // id -> slot element
  var order = [];    // [{kind:'gap'|'slot', id}] currently laid out
  var mqEnabled = true;
  var geomQueued = false;
  var lastGeom = '';
  var ro = null;

  // Page-wide display toggles the shell may ask for, each applied per slot
  // body: fn(state, body). The state is remembered and re-applied to slots
  // rendered later (e.g. after a version change). toggle* functions are from
  // javascript/gb-scoretools.js.
  var OPS = {
    showallans: function (state, body) { window.toggleshowallans(state, body); },
    previewallfiles: function (state, body) { window.togglepreviewallfiles(state, body); },
    showallwork: function (state, body) {
      jQuery(body).find('.viewworkwrap > button').each(function (i, el) {
        window.toggleWork(el, state);
      });
    },
    sidebyside: applySideBySide
  };
  var opState = {};

  // Side-by-side: question text blocks, file submissions and shown work move
  // into a preview column next to the question. Done per slot with
  // placeholders (gb-scoretools.js's sidebysidemoveels uses ids that collide
  // across questions).
  function applySideBySide(on, body) {
    var sp = jQuery(body).find('.scrollpane').first();
    if (!sp.length) { return; }
    var wrap = sp.parent('.sidebyside');
    if (on) {
      if (!wrap.length) {
        sp.wrap('<div class="sidebyside"></div>');
        wrap = sp.parent();
        wrap.append('<div class="sidepreview"><div class="sidepreviewtarget"></div></div>');
      }
      if (wrap.hasClass('sidebysideon')) { return; }
      wrap.addClass('sidebysideon');
      var tgt = wrap.find('.sidepreviewtarget');
      sp.find('.question div.introtext, .question .lastfilesub').each(function (i, el) {
        var $el = jQuery(el);
        if ($el.is('div.introtext')) {
          $el.find('.keywrap.inwrap').insertAfter($el);
        }
        var ph = jQuery('<span class="subdued qr-sbs-ph"></span>').text('(' + (i + 1) + ')');
        $el.before(ph);
        ph.data('qrmoved', el);
        tgt.append(jQuery('<span class="subdued qr-sbs-num"></span>').text('(' + (i + 1) + ') ')).append(el);
      });
      sp.find('.viewworkwrap').each(function (i, el) {
        var ph = jQuery('<span class="qr-sbs-ph"></span>');
        jQuery(el).before(ph);
        ph.data('qrmoved', el);
        wrap.children('.sidepreview').append(el);
      });
    } else if (wrap.length && wrap.hasClass('sidebysideon')) {
      sp.find('.qr-sbs-ph').each(function (i, ph) {
        var el = jQuery(ph).data('qrmoved');
        if (el) {
          jQuery(ph).replaceWith(el);
        } else {
          jQuery(ph).remove();
        }
      });
      wrap.find('.qr-sbs-num').remove();
      wrap.removeClass('sidebysideon');
    }
  }

  function post(msg) {
    window.parent.postMessage(msg, mainOrigin);
  }

  function isId(v) {
    return typeof v === 'string' && /^[\w-]{1,64}$/.test(v);
  }
  function isPart(v) {
    return typeof v === 'string' && /^\d{1,6}(-\d{1,4})?$/.test(v);
  }

  function clampPx(v) {
    v = Math.round(Number(v));
    if (!isFinite(v) || v < 0) { return 0; }
    return Math.min(v, 20000);
  }

  // ---- geometry reporting ----
  function queueGeometry() {
    if (geomQueued) { return; }
    geomQueued = true;
    window.requestAnimationFrame(function () {
      geomQueued = false;
      var g = { gaps: {}, slots: {} };
      var i, el, rect;
      for (i = 0; i < order.length; i++) {
        if (order[i].kind === 'gap') {
          el = gapEls[order[i].id];
          g.gaps[order[i].id] = Math.round(el.getBoundingClientRect().top + window.scrollY);
        } else {
          el = slotEls[order[i].id];
          rect = el.getBoundingClientRect();
          g.slots[order[i].id] = {
            top: Math.round(rect.top + window.scrollY),
            height: Math.round(rect.height)
          };
        }
      }
      var rootRect = root.getBoundingClientRect();
      g.height = Math.ceil(rootRect.top + window.scrollY + rootRect.height);
      var str = JSON.stringify(g);
      if (str === lastGeom) { return; }
      lastGeom = str;
      g.type = 'geometry';
      post(g);
    });
  }

  if (typeof window.ResizeObserver === 'function') {
    ro = new window.ResizeObserver(queueGeometry);
    ro.observe(root);
  } else {
    window.setInterval(queueGeometry, 500);
  }
  window.addEventListener('resize', queueGeometry);
  window.addEventListener('load', queueGeometry);

  // ---- layout ----
  function makeSlot(id, label) {
    var el = document.createElement('section');
    el.className = 'qrender-slot';
    el.setAttribute('tabindex', '-1');
    el.setAttribute('data-slot', id);
    if (label) {
      el.setAttribute('aria-label', label);
    }
    var body = document.createElement('div');
    body.className = 'qrender-body';
    el.appendChild(body);
    var back = document.createElement('button');
    back.type = 'button';
    back.className = 'qrender-skip';
    back.textContent = label ? _('Go to grading for') + ' ' + label : _('Go to grading');
    back.addEventListener('click', function () {
      post({ type: 'focusChrome', id: id });
    });
    el.appendChild(back);
    if (ro) { ro.observe(el); }
    return el;
  }

  function setLayout(seq) {
    if (!Array.isArray(seq)) { return; }
    var newOrder = [];
    var used = {};
    var i, item, el, key;
    var frag = document.createDocumentFragment();
    for (i = 0; i < seq.length && i < 5000; i++) {
      item = seq[i] || {};
      if (isId(item.gap) && !used['g' + item.gap]) {
        el = gapEls[item.gap];
        if (!el) {
          el = document.createElement('div');
          el.className = 'qrender-spacer';
          el.setAttribute('aria-hidden', 'true');
          el.style.height = '0px';
          gapEls[item.gap] = el;
        }
        used['g' + item.gap] = true;
        newOrder.push({ kind: 'gap', id: item.gap });
        frag.appendChild(el);
      } else if (isId(item.slot) && !used['s' + item.slot]) {
        el = slotEls[item.slot];
        if (!el) {
          el = makeSlot(item.slot, typeof item.label === 'string' ? item.label.slice(0, 200) : '');
          slotEls[item.slot] = el;
        }
        used['s' + item.slot] = true;
        newOrder.push({ kind: 'slot', id: item.slot });
        frag.appendChild(el);
      }
    }
    // anything not laid out is parked (hidden), keeping its content
    for (key in gapEls) {
      if (!used['g' + key]) { hiddenHold.appendChild(gapEls[key]); }
    }
    for (key in slotEls) {
      if (!used['s' + key]) { hiddenHold.appendChild(slotEls[key]); }
    }
    order = newOrder;
    root.appendChild(frag);
    queueGeometry();
  }

  function setGaps(heights) {
    if (!heights || typeof heights !== 'object') { return; }
    for (var id in heights) {
      if (Object.prototype.hasOwnProperty.call(gapEls, id)) {
        gapEls[id].style.height = clampPx(heights[id]) + 'px';
      }
    }
    queueGeometry();
  }

  // ---- rendering (mirrors GbQuestion.vue renderInit) ----
  // msg.qn is optional: without it the slot holds only msg.extra (e.g. an
  // assessment-level shown-work block), and no question is initialized.
  function renderSlot(msg) {
    var slot = slotEls[msg.id];
    if (!slot) { return; }
    var hasQ = (msg.qn !== undefined && msg.qn !== null);
    var qn = hasQ ? parseInt(msg.qn, 10) : 0;
    if (hasQ && (!isFinite(qn) || qn < 0)) { return; }
    var body = slot.querySelector('.qrender-body');
    var wrap = null;
    if (hasQ) {
      body.innerHTML = '<div class="scrollpane"><div class="questionwrap questionpane">' +
        '<div class="question" id="questionwrap' + qn + '"></div></div></div>';
      wrap = body.querySelector('.question');
      wrap.innerHTML = typeof msg.html === 'string' ? msg.html : '';
    } else {
      body.innerHTML = '<div class="scrollpane"></div>';
    }
    if (typeof msg.extra === 'string' && msg.extra !== '') {
      body.querySelector('.scrollpane').insertAdjacentHTML('beforeend', msg.extra);
    }
    if (wrap && msg.disabled) {
      jQuery(wrap).find('input,select,textarea').each(function (i, el) {
        if (el.name && el.name.match(/^(qn|tc|qs)/)) {
          el.disabled = true;
        }
      });
    }
    var useMQ = (typeof msg.mq === 'boolean') ? msg.mq : mqEnabled;
    setTimeout(function () { window.drawPics(body); }, 100);
    window.rendermathnode(body, queueGeometry);
    window.initSageCell(body);
    window.initlinkmarkup(body);
    jQuery(body).find('.viewworkwrap img').on('click', window.rotateimg);
    if (wrap) {
      window.imathasAssess.init(msg.jsparams || {}, useMQ, wrap);
      bindHighlights(slot, msg.id);
    } else if (msg.jsparams && msg.jsparams.scripts) {
      // e.g. graph-try setup code, without a question
      window.imathasAssess.init({ scripts: msg.jsparams.scripts }, useMQ, body);
    }
    // re-apply page toggles that are on
    for (var op in opState) {
      if (opState[op]) { OPS[op](true, body); }
    }
    queueGeometry();
  }

  function clearSlot(id) {
    var slot = slotEls[id];
    if (!slot) { return; }
    slot.querySelector('.qrender-body').innerHTML = '';
    queueGeometry();
  }

  function focusSlot(id) {
    var slot = slotEls[id];
    if (!slot) { return; }
    try {
      slot.focus({ preventScroll: true });
    } catch (e) {
      slot.focus();
    }
  }

  function runOp(op, state) {
    if (!Object.prototype.hasOwnProperty.call(OPS, op)) { return; }
    state = !!state;
    if (opState[op] === state) { return; }
    opState[op] = state;
    for (var id in slotEls) {
      OPS[op](state, slotEls[id].querySelector('.qrender-body'));
    }
    queueGeometry();
  }

  // ---- score box <-> answer box highlighting ----
  // Same id conventions as gb-scoretools.js initAnswerboxHighlights: part
  // "N-P" of display question N is answer box qn((N+1)*1000+P); a
  // single-part question "N" is qnN.
  function partToQn(part) {
    var p = part.split('-');
    return p.length > 1 ? (parseInt(p[0], 10) + 1) * 1000 + parseInt(p[1], 10) : parseInt(p[0], 10);
  }
  function answerEls(slot, part) {
    var qn = partToQn(part);
    return jQuery(slot).find('#qn' + qn + ', #tc' + qn + ', #mqinput-qn' + qn + ', #qnwrap' + qn +
      ', #showansbtn' + part);
  }
  function setHighlight(id, part, on) {
    var slot = slotEls[id];
    if (!slot) { return; }
    answerEls(slot, part).css('background-color', on ? '#FFC' : '');
  }
  function bindHighlights(slot, id) {
    jQuery(slot).find("input[id^='qn'], input[id^='tc'], select[id^='qn'], div[id^='qnwrap'], span[id^='qnwrap'], span[id^='mqinput-qn']")
      .each(function (i, el) {
        var ref = el.id;
        if (ref.substring(0, 6) === 'qnwrap') {
          ref = ref.substring(6);
        } else if (ref.substring(0, 10) === 'mqinput-qn') {
          ref = ref.substring(10);
        } else {
          ref = ref.substring(2);
        }
        var qn = parseInt(ref, 10);
        if (!isFinite(qn)) { return; }
        var part = qn > 999 ? (Math.floor(qn / 1000) - 1) + '-' + (qn % 1000) : String(qn);
        jQuery(el).on('mouseover.qrhl focus.qrhl', function () {
          post({ type: 'highlight', id: id, part: part, on: true });
        }).on('mouseout.qrhl blur.qrhl', function () {
          post({ type: 'highlight', id: id, part: part, on: false });
        });
      });
  }

  // ---- popups (equation editor, tips, autosuggest) ----
  // The shell's grading blocks sit above this frame, so a popup that spills
  // past its question would be hidden under them. Report the vertical span
  // visible popups cover; the shell drops the blocks it overlaps below the
  // frame while focus is in the frame.
  var POPUPS = '#mqeditor, .dropdown-pane, .suggestion_list, #ehdd, #eh';
  var lastOverlay = '';
  function checkOverlay() {
    var top = Infinity, bottom = -Infinity;
    var els = document.querySelectorAll(POPUPS);
    for (var i = 0; i < els.length; i++) {
      var el = els[i];
      if (el.offsetParent === null && getComputedStyle(el).position !== 'fixed') { continue; }
      var cs = getComputedStyle(el);
      if (cs.display === 'none' || cs.visibility === 'hidden') { continue; }
      var r = el.getBoundingClientRect();
      if (r.height === 0 || r.width === 0) { continue; }
      top = Math.min(top, r.top + window.scrollY);
      bottom = Math.max(bottom, r.bottom + window.scrollY);
    }
    var msg = (top === Infinity) ? { type: 'overlay' } :
      { type: 'overlay', top: Math.floor(top), bottom: Math.ceil(bottom) };
    var str = JSON.stringify(msg);
    if (str !== lastOverlay) {
      lastOverlay = str;
      post(msg);
    }
  }
  window.setInterval(checkOverlay, 200);
  document.addEventListener('focusin', checkOverlay);
  document.addEventListener('focusout', function () { setTimeout(checkOverlay, 0); });

  // ---- links: never navigate this frame; ask the shell instead ----
  document.addEventListener('click', function (e) {
    if (e.defaultPrevented) { return; }
    var a = e.target && e.target.closest ? e.target.closest('a[href]') : null;
    if (!a) { return; }
    var href = a.getAttribute('href');
    if (!href || href.charAt(0) === '#' || /^javascript:/i.test(href)) { return; }
    e.preventDefault();
    var url;
    try {
      url = new URL(href, document.baseURI).href;
    } catch (err) {
      return;
    }
    if (!/^https?:/i.test(url)) { return; }
    post({ type: 'open', url: url.slice(0, 2000) });
  });

  // ---- message handling ----
  window.addEventListener('message', function (e) {
    if (e.source !== window.parent || e.origin !== mainOrigin) { return; }
    var msg = e.data;
    if (!msg || typeof msg !== 'object') { return; }
    switch (msg.type) {
      case 'init':
        mqEnabled = msg.mqEnabled !== false;
        break;
      case 'layout':
        setLayout(msg.seq);
        break;
      case 'gaps':
        setGaps(msg.heights);
        break;
      case 'render':
        if (isId(msg.id)) { renderSlot(msg); }
        break;
      case 'clear':
        if (isId(msg.id)) { clearSlot(msg.id); }
        break;
      case 'focusSlot':
        if (isId(msg.id)) { focusSlot(msg.id); }
        break;
      case 'op':
        if (typeof msg.op === 'string') { runOp(msg.op, msg.state); }
        break;
      case 'highlight':
        if (isId(msg.id) && isPart(msg.part)) { setHighlight(msg.id, msg.part, !!msg.on); }
        break;
    }
  });

  post({ type: 'ready' });
})();
