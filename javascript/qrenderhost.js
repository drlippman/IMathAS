// IMathAS: shell (main-domain) side of the gradebook question renderer.
// Pairs with javascript/qrenderframe.js, running in assess2/qrender.php on
// $CFG['sandbox-domain']. See gradebook-isolation-plan.md.
//
// The shell keeps all identity/score UI. Question content renders in one
// sandboxed iframe that spans the whole container; the shell's own UI blocks
// ("chrome") are absolutely positioned over empty gaps the frame leaves for
// them. The shell owns the order and the gap heights; the frame only reports
// where things ended up. Nothing the frame sends is trusted for anything but
// layout/highlighting - a lying frame can misplace its own content, never
// shell inputs.
//
// Usage:
//   var host = new QRenderHost({
//     container: el,            // block element; host makes it position:relative
//     rendererUrl: '...qrender.php?mathdisp=1&graphdisp=1',
//     sandboxOrigin: 'https://sb.example.com',
//     mqEnabled: true,
//     title: 'Question content',
//     onHighlight: function (slotId, part, on) {}   // answer box hovered in frame
//   });
//   host.setLayout([
//     {gap: 'h0', el: headEl},
//     {slot: 's0', label: 'Response 1', chrome: 'd0'}, // chrome: where "Go to grading" lands
//     {gap: 'd0', el: detailsEl}, ...
//   ]);
//   host.render('s0', {qn: 0, html: '...', jsparams: {...}, mq: true, extra: '...'});
//   headEl.appendChild(host.makeViewButton('s0', 'Response 1'));
//
// Chrome elements left out of a later layout are hidden, not removed, so
// form inputs in them still submit.
(function () {
  'use strict';

  var MAX_HEIGHT = 500000;
  var cssAdded = false;

  function addCss() {
    if (cssAdded) { return; }
    cssAdded = true;
    var s = document.createElement('style');
    s.textContent = '.qrender-viewbtn{position:absolute;left:-10000px;}' +
      '.qrender-viewbtn:focus{position:static;display:inline-block;margin:2px 0;}' +
      // chrome blocks are sibling layers, so a later block would cover an
      // earlier one's open menu; lift the block being interacted with
      '.qrender-chrome:focus-within{z-index:2 !important;}';
    document.head.appendChild(s);
  }

  function QRenderHost(opts) {
    this.container = opts.container;
    this.sandboxOrigin = opts.sandboxOrigin;
    this.mqEnabled = opts.mqEnabled !== false;
    this.onOpenLink = opts.onOpenLink || defaultOpenLink;
    this.onHighlight = opts.onHighlight || null;
    // how many laid-out chrome blocks go before the frame in DOM (reading/tab)
    // order; the rest go after it
    this.leadChrome = opts.leadChrome || 0;
    // reorder: false when something else (e.g. Vue) owns the chrome elements'
    // DOM placement - they must already be inside the container, in layout
    // order, and the host only positions/hides them
    this.reorder = opts.reorder !== false;
    this.floatOn = false;
    this.floatItems = null;
    this._onScroll = null;
    this.ready = false;
    this.queue = [];
    this.gaps = {};        // id -> chrome element, currently laid out
    this.allChrome = [];   // every chrome element ever laid out
    this.slotChrome = {};  // slot id -> gap id holding its grading UI
    this.geom = { gaps: {}, slots: {}, height: 0 };
    this.lastOpen = 0;
    this.gapPostQueued = false;
    addCss();

    var c = this.container;
    c.style.position = 'relative';
    // own stacking context, so chrome can be dropped below the frame
    // (z-index -1, see applyOverlay) without going behind the page itself
    c.style.zIndex = '0';
    c.classList.add('qrender-container');

    var f = document.createElement('iframe');
    f.className = 'qrender-frame';
    f.setAttribute('sandbox', 'allow-scripts allow-same-origin allow-modals');
    f.setAttribute('allow', '');
    f.setAttribute('referrerpolicy', 'no-referrer');
    f.setAttribute('title', opts.title || _('Question content'));
    f.setAttribute('scrolling', 'no');
    // general.js's generic iframe auto-resize must not size this frame (the
    // host owns its height); general.js also ignores this frame's messages
    f.setAttribute('data-noresize', '1');
    f.style.cssText = 'position:absolute;top:0;left:0;width:100%;height:0;border:0;z-index:0;display:block;';
    this.frame = f;

    var self = this;
    this._onMessage = function (e) { self.handleMessage(e); };
    window.addEventListener('message', this._onMessage);
    // focus leaving the frame ends any popup overlay
    this._onShellFocus = function () {
      if (document.activeElement !== self.frame) { self.clearOverlay(); }
    };
    document.addEventListener('focusin', this._onShellFocus);
    window.addEventListener('focus', this._onShellFocus);

    // Tab/Shift+Tab steps over the frame rather than into it: the frame holds
    // every slot's content, so tabbing in from the first header would run
    // through all of them before the first grading block. The frame is entered
    // only through the "View" buttons (focusSlot), or a click; screen readers'
    // browse mode still reads it in place.
    // The Tab keydown happens here, before focus moves. If the frame is the
    // next stop, the Tab is cancelled and focus goes past it, so focus never
    // enters the frame. The frame is cross-origin, so entering it is
    // asynchronous (out-of-process in Chrome) and can't be undone in time.
    // When the next stop can't be predicted (nothing focused, radio groups,
    // positive tabindex), a frame focus that soon follows a Tab is moved
    // out again instead.
    this._tabNav = null;
    this._onTabKey = function (e) {
      if (e.key !== 'Tab' || e.altKey || e.ctrlKey || e.metaKey || e.defaultPrevented) { return; }
      var back = e.shiftKey;
      var active = document.activeElement;
      if (active && active !== document.body && active !== document.documentElement &&
        self.tabNeighbor(active, back) === self.frame
      ) {
        var beyond = self.tabNeighbor(self.frame, back);
        if (beyond) {
          e.preventDefault();
          self._tabNav = null;
          beyond.focus();
        }
        return;
      }
      var nav = { back: back, scrollY: window.scrollY };
      self._tabNav = nav;
      setTimeout(function () {
        if (self._tabNav === nav) { self._tabNav = null; }
      }, 500);
    };
    // Browsers differ on whether the iframe element gets a focus event when
    // focus moves into its document, so the shell window's blur counts too;
    // whichever comes first takes the pending Tab.
    this._onFrameFocus = function () {
      var nav = self._tabNav;
      if (!nav) { return; }
      self._tabNav = null;
      var check = function () {
        if (document.activeElement === self.frame) { self.skipFrame(nav); }
      };
      if (document.activeElement === self.frame) {
        check();
      } else {
        setTimeout(check, 0);  // blur can come before activeElement updates
      }
    };
    document.addEventListener('keydown', this._onTabKey, true);
    f.addEventListener('focus', this._onFrameFocus);
    window.addEventListener('blur', this._onFrameFocus);

    if (typeof window.ResizeObserver === 'function') {
      this.ro = new window.ResizeObserver(function () { self.queueGapPost(); });
    } else {
      this.ro = null;
      window.setInterval(function () { self.queueGapPost(); }, 500);
    }

    f.src = opts.rendererUrl;
    // The frame never moves after this (moving an iframe reloads it); chrome
    // is ordered around it in setLayout: opts.leadChrome blocks before it,
    // the rest after. Chrome after the frame keeps the frame from landing
    // between the last grading block and whatever follows the container
    // (e.g. a Save button) in tab order. With reorder: false, pass
    // opts.insertAfter (an element inside the container) to place the frame
    // in DOM order instead.
    if (opts.insertAfter && opts.insertAfter.parentNode) {
      opts.insertAfter.parentNode.insertBefore(f, opts.insertAfter.nextSibling);
    } else {
      c.insertBefore(f, c.firstChild);
    }
  }

  QRenderHost.prototype.send = function (msg) {
    if (!this.ready) {
      this.queue.push(msg);
      return;
    }
    this.frame.contentWindow.postMessage(msg, this.sandboxOrigin);
  };

  // seq: [{gap:id, el:Element} | {slot:id, label:str, chrome:gapId}]
  QRenderHost.prototype.setLayout = function (seq) {
    var out = [];
    var newGaps = {};
    var i, item, prevSlot = null, el, id;
    this.slotChrome = {};
    for (i = 0; i < seq.length; i++) {
      item = seq[i];
      if (item.gap) {
        newGaps[item.gap] = item.el;
        out.push({ gap: item.gap });
        if (prevSlot && !this.slotChrome[prevSlot]) {
          this.slotChrome[prevSlot] = item.gap;  // default: the gap right after
        }
        prevSlot = null;
      } else if (item.slot) {
        out.push({ slot: item.slot, label: item.label || '' });
        if (item.chrome) {
          this.slotChrome[item.slot] = item.chrome;
        }
        prevSlot = item.slot;
      }
    }
    for (id in newGaps) {
      el = newGaps[id];
      if (this.allChrome.indexOf(el) === -1) {
        this.allChrome.push(el);
        el.classList.add('qrender-chrome');
        el.style.position = 'absolute';
        el.style.left = '0';
        el.style.right = '0';
        el.style.zIndex = '1';
        if (this.reorder && el.parentNode !== this.container) {
          this.container.appendChild(el);
        }
        if (this.ro) { this.ro.observe(el); }
      }
      el.style.display = '';
    }
    // hide (don't remove) chrome not in this layout
    var inLayout = [];
    for (id in newGaps) { inLayout.push(newGaps[id]); }
    for (i = 0; i < this.allChrome.length; i++) {
      if (inLayout.indexOf(this.allChrome[i]) === -1) {
        this.allChrome[i].style.display = 'none';
      }
    }
    // keep DOM (tab/reading) order matching the layout: the first
    // leadChrome blocks just before the frame, the rest after it
    for (i = 0; this.reorder && i < inLayout.length; i++) {
      if (i < this.leadChrome) {
        this.container.insertBefore(inLayout[i], this.frame);
      } else {
        this.container.appendChild(inLayout[i]);
      }
    }
    this.gaps = newGaps;
    this.send({ type: 'init', mqEnabled: this.mqEnabled });
    this.send({ type: 'layout', seq: out });
    this.postGaps();
    if (this.floatOn) { this.updateFloat(); }
  };

  // Floating score boxes: while a slot is on screen, its grading block's
  // [data-qrender-float] element (else its first child) is pinned to the
  // bottom of the viewport. itemsFn returns [{slot: id, gap: element}].
  QRenderHost.prototype.setFloating = function (on, itemsFn) {
    var self = this;
    this.floatOn = !!on;
    if (itemsFn) { this.floatItems = itemsFn; }
    if (this.floatOn && !this._onScroll) {
      this._onScroll = function () { self.updateFloat(); };
      window.addEventListener('scroll', this._onScroll);
    } else if (!this.floatOn && this._onScroll) {
      window.removeEventListener('scroll', this._onScroll);
      this._onScroll = null;
    }
    this.updateFloat();
  };

  QRenderHost.prototype.updateFloat = function () {
    if (!this.floatItems) { return; }
    var items = this.floatItems();
    var scroll = window.scrollY || document.documentElement.scrollTop || 0;
    var viewH = document.documentElement.clientHeight;
    var viewbot = scroll + viewH;
    for (var i = 0; i < items.length; i++) {
      var gap = items[i].gap;
      var inner = gap && (gap.querySelector('[data-qrender-float]') || gap.firstElementChild);
      if (!inner) { continue; }
      var s = this.slotTopOnPage(items[i].slot);
      var h = inner.offsetHeight;
      if (this.floatOn && s && gap.style.display !== 'none' &&
        viewbot > s.top + h + 20 && viewbot < s.top + s.height + h && h < 0.5 * viewH
      ) {
        if (!inner.classList.contains('hoverbox')) {
          // keep the gap the frame left for it while it floats
          gap.style.minHeight = gap.offsetHeight + 'px';
          inner.style.width = inner.getBoundingClientRect().width + 'px';
          inner.style.position = 'fixed';
          inner.style.bottom = '0';
          inner.style.marginLeft = '5px';
          inner.classList.add('hoverbox');
        }
      } else if (inner.classList.contains('hoverbox')) {
        inner.classList.remove('hoverbox');
        inner.style.position = '';
        inner.style.bottom = '';
        inner.style.width = '';
        inner.style.marginLeft = '';
        gap.style.minHeight = '';
      }
    }
  };

  QRenderHost.prototype.queueGapPost = function () {
    if (this.gapPostQueued) { return; }
    this.gapPostQueued = true;
    var self = this;
    window.requestAnimationFrame(function () {
      self.gapPostQueued = false;
      self.postGaps();
    });
  };

  QRenderHost.prototype.postGaps = function () {
    var heights = {};
    for (var id in this.gaps) {
      heights[id] = Math.ceil(this.gaps[id].getBoundingClientRect().height);
    }
    this.send({ type: 'gaps', heights: heights });
  };

  // data: {qn, html, jsparams, disabled, mq, extra}
  QRenderHost.prototype.render = function (id, data) {
    // JSON round trip: postMessage can't clone framework proxies (e.g. Vue
    // reactive store objects), and the payload is all JSON data anyway.
    // Undefined qn/mq drop out, which the frame treats as "not given".
    this.send(JSON.parse(JSON.stringify({
      type: 'render',
      id: id,
      qn: data.qn,
      html: data.html,
      jsparams: data.jsparams,
      disabled: !!data.disabled,
      mq: (typeof data.mq === 'boolean') ? data.mq : undefined,
      extra: data.extra || ''
    })));
  };

  QRenderHost.prototype.clear = function (id) {
    this.send({ type: 'clear', id: id });
  };

  // page-wide display toggle in the frame: 'showallans', 'showallwork',
  // 'previewallfiles', 'sidebyside'
  QRenderHost.prototype.op = function (op, state) {
    this.send({ type: 'op', op: op, state: !!state });
  };

  // highlight the answer box(es) for score part `part` ("N" or "N-P")
  QRenderHost.prototype.highlight = function (slotId, part, on) {
    this.send({ type: 'highlight', id: slotId, part: String(part), on: !!on });
  };

  QRenderHost.prototype.focusSlot = function (id) {
    var s = this.geom.slots[id];
    if (s) {
      var top = this.container.getBoundingClientRect().top + window.scrollY + s.top;
      window.scrollTo({ top: Math.max(0, top - 40) });
    }
    // Move focus into the frame first: a cross-origin frame that doesn't
    // have focus can't take it by calling focus() on its own elements.
    try {
      this.frame.focus({ preventScroll: true });
    } catch (e) {
      this.frame.focus();
    }
    this.send({ type: 'focusSlot', id: id });
  };

  // "View <label>" button for shell chrome - visually hidden until focused
  QRenderHost.prototype.makeViewButton = function (slotId, label) {
    var self = this;
    var b = document.createElement('button');
    b.type = 'button';
    b.className = 'qrender-viewbtn';
    b.textContent = _('View') + ' ' + label;
    b.addEventListener('click', function () { self.focusSlot(slotId); });
    return b;
  };

  // Focus the slot's grading block - the element in it marked
  // data-qrender-focus, or the block itself - rather than its first input,
  // so screen readers start from the top (e.g. the student's name).
  QRenderHost.prototype.focusChrome = function (slotId) {
    var gapId = this.slotChrome[slotId];
    var el = gapId && this.gaps[gapId];
    if (!el) { return; }
    var target = el.querySelector('[data-qrender-focus]') || el;
    if (!target.hasAttribute('tabindex')) {
      target.setAttribute('tabindex', '-1');
    }
    target.focus();
  };

  // The shell element Tab (or Shift+Tab: back) moves to from `from`, in DOM
  // order (positive tabindex isn't used on these pages). The frame counts as
  // one stop. Tabbing on from a radio button skips the rest of its group.
  var TABBABLE = 'a[href],area[href],button,input,select,textarea,iframe,summary,' +
    '[tabindex],[contenteditable=""],[contenteditable="true"],audio[controls],video[controls]';
  QRenderHost.prototype.tabNeighbor = function (from, back) {
    var els = document.querySelectorAll(TABBABLE);
    var radio = (from.type === 'radio' && from.name) ? from : null;
    var target = null, el, pos;
    for (var i = 0; i < els.length; i++) {
      el = els[i];
      if (el === from || el.disabled || el.tabIndex < 0 ||
        (radio && el.type === 'radio' && el.name === radio.name && el.form === radio.form) ||
        el.getClientRects().length === 0 ||
        window.getComputedStyle(el).visibility === 'hidden'
      ) {
        continue;
      }
      pos = from.compareDocumentPosition(el);
      if (back && (pos & Node.DOCUMENT_POSITION_PRECEDING)) {
        target = el;  // keep going: want the last one before `from`
      } else if (!back && (pos & Node.DOCUMENT_POSITION_FOLLOWING)) {
        target = el;
        break;
      }
    }
    return target;
  };

  // Fallback when focus already went into the frame on a Tab: move it to the
  // shell element past the frame. The page is put back where it was first:
  // tabbing in already scrolled to whatever got focus inside the frame (on
  // Shift+Tab, the end of the last slot).
  QRenderHost.prototype.skipFrame = function (nav) {
    var target = this.tabNeighbor(this.frame, nav.back);
    if (!target) { return; }  // nothing on that side: stay in the frame
    window.scrollTo(window.scrollX, nav.scrollY);
    try {
      target.focus({ preventScroll: true });
    } catch (e) {
      target.focus();
    }
    if (typeof target.scrollIntoView === 'function') {
      target.scrollIntoView({ block: 'nearest' });
    }
  };

  QRenderHost.prototype.slotTopOnPage = function (slotId) {
    var s = this.geom.slots[slotId];
    if (!s) { return null; }
    return { top: this.container.getBoundingClientRect().top + window.scrollY + s.top, height: s.height };
  };

  QRenderHost.prototype.applyGeometry = function (g) {
    var h = Math.round(Number(g.height));
    if (!isFinite(h) || h < 0) { return; }
    h = Math.min(h, MAX_HEIGHT);
    this.frame.style.height = h + 'px';
    this.container.style.height = h + 'px';
    var gaps = (g.gaps && typeof g.gaps === 'object') ? g.gaps : {};
    var top;
    for (var id in this.gaps) {
      top = Math.round(Number(gaps[id]));
      if (isFinite(top)) {
        this.gaps[id].style.top = Math.max(0, Math.min(top, MAX_HEIGHT)) + 'px';
      }
    }
    var slots = {};
    if (g.slots && typeof g.slots === 'object') {
      for (var sid in g.slots) {
        if (g.slots[sid] && isFinite(Number(g.slots[sid].top))) {
          slots[sid] = { top: Number(g.slots[sid].top), height: Number(g.slots[sid].height) || 0 };
        }
      }
    }
    this.geom = { gaps: gaps, slots: slots, height: h };
    if (this.floatOn) { this.updateFloat(); }
    if (typeof this.onGeometry === 'function') { this.onGeometry(); }
  };

  // A popup in the frame (equation editor, tips) covers [top, bottom] in
  // container coordinates: drop the chrome blocks it overlaps below the frame
  // so it shows. Only while focus is in the frame (the user is working in the
  // question), and at most MAX_OVERLAY px tall - otherwise the frame could
  // cover score inputs with look-alikes at will. Covered blocks come back
  // when the popup closes or focus leaves the frame.
  var MAX_OVERLAY = 600;
  QRenderHost.prototype.applyOverlay = function (msg) {
    var top = Number(msg.top), bottom = Number(msg.bottom);
    if (document.activeElement !== this.frame || !isFinite(top) || !isFinite(bottom) || bottom <= top) {
      this.clearOverlay();
      return;
    }
    bottom = Math.min(bottom, top + MAX_OVERLAY);
    for (var id in this.gaps) {
      var el = this.gaps[id];
      var gt = Number(this.geom.gaps[id]);
      var covered = isFinite(gt) && gt < bottom && gt + el.offsetHeight > top;
      el.style.zIndex = covered ? '-1' : '1';
    }
  };

  QRenderHost.prototype.clearOverlay = function () {
    for (var i = 0; i < this.allChrome.length; i++) {
      this.allChrome[i].style.zIndex = '1';
    }
  };

  QRenderHost.prototype.handleMessage = function (e) {
    if (e.source !== this.frame.contentWindow || e.origin !== this.sandboxOrigin) {
      return;
    }
    var msg = e.data;
    if (!msg || typeof msg !== 'object' || typeof msg.type !== 'string') { return; }
    switch (msg.type) {
      case 'ready':
        this.ready = true;
        var q = this.queue;
        this.queue = [];
        for (var i = 0; i < q.length; i++) {
          this.send(q[i]);
        }
        break;
      case 'geometry':
        this.applyGeometry(msg);
        break;
      case 'overlay':
        this.applyOverlay(msg);
        break;
      case 'focusChrome':
        if (typeof msg.id === 'string') { this.focusChrome(msg.id); }
        break;
      case 'highlight':
        if (this.onHighlight && typeof msg.id === 'string' && typeof msg.part === 'string' &&
          /^\d{1,6}(-\d{1,4})?$/.test(msg.part)
        ) {
          this.onHighlight(msg.id, msg.part, !!msg.on);
        }
        break;
      case 'open':
        // Only right after the user interacted (a click in the frame counts
        // for this page too - navigator.userActivation), so question script
        // can't raise the prompt on its own, e.g. on page load. Browsers
        // without the API fall back to always prompting. And one prompt at a
        // time, not in rapid succession, so a frame can't spam dialogs.
        if (typeof msg.url !== 'string' || Date.now() - this.lastOpen < 1000) { return; }
        if (navigator.userActivation && !navigator.userActivation.isActive) { return; }
        this.lastOpen = Date.now();
        this.onOpenLink(msg.url);
        this.lastOpen = Date.now();
        break;
    }
  };

  QRenderHost.prototype.destroy = function () {
    window.removeEventListener('message', this._onMessage);
    document.removeEventListener('focusin', this._onShellFocus);
    window.removeEventListener('focus', this._onShellFocus);
    document.removeEventListener('keydown', this._onTabKey, true);
    this.frame.removeEventListener('focus', this._onFrameFocus);
    window.removeEventListener('blur', this._onFrameFocus);
    if (this._onScroll) { window.removeEventListener('scroll', this._onScroll); }
    if (this.ro) { this.ro.disconnect(); }
    if (this.frame.parentNode) { this.frame.parentNode.removeChild(this.frame); }
  };

  // Always confirm, showing the full URL: the frame chooses the URL, so a
  // click anywhere in question content could otherwise be turned into a
  // silent open of https://attacker/?data=...
  function defaultOpenLink(url) {
    var u;
    try {
      u = new URL(url);
    } catch (e) {
      return;
    }
    if (u.protocol !== 'https:' && u.protocol !== 'http:') { return; }
    if (window.confirm(_('Open this link in a new tab?') + '\n\n' + u.href)) {
      var w = window.open(u.href, '_blank', 'noopener,noreferrer');
      if (w) { w.opener = null; }
    }
  }

  // Renderer URL for the current user's display prefs. prefs: {mathdisp,
  // graphdisp, theme, ctx}
  QRenderHost.rendererUrl = function (base, prefs) {
    var qs = [];
    for (var k in prefs) {
      if (prefs[k] !== undefined && prefs[k] !== null && prefs[k] !== '') {
        qs.push(encodeURIComponent(k) + '=' + encodeURIComponent(prefs[k]));
      }
    }
    return base + '/assess2/qrender.php' + (qs.length ? '?' + qs.join('&') : '');
  };

  window.QRenderHost = QRenderHost;
})();
