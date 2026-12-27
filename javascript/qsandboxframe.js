// IMathAS: frame side of the question sandbox (assess2/qframe.php).
//
// A question that uses scripts runs here, in a sandboxed iframe, instead of
// on the page. The page side is in javascript/AMhelpers2.js ("Question
// sandbox"); it has hidden inputs mirroring this question's answer inputs,
// which it submits as usual. This keeps them up to date.
//
// Protocol (all messages carry qsb: 1):
//   frame -> page
//     {type: 'ready'}                              loaded, waiting for init
//     {type: 'sync', inputs, presub, subvals, evs, id}
//         inputs:  [{n: name, k: kind, v: value, c: checked, f: File, id}]
//                  kind is radio, checkbox, file, textarea, or text
//         presub:  {qref: imathasAssess.preSubmit(qref)}
//         subvals: {name: imathasAssess.preSubmitString(name, value)}
//         evs:     [{n: name, t: 'focus'|'input'|'change'}] events to replay
//                  on the mirrors (for the page's change tracking/autosave)
//         id:      the flush request this answers, if any
//     {type: 'resize', h, wh, dlg}   h: height the frame needs, including
//                               popups like entry tips; wh: height of the
//                               question itself; dlg: height an open editor
//                               dialog needs, or 0
//     {type: 'mqshow', n, r, mq, vars, tip, chem}   equation editor field for
//                               input id n focused, at r {t, l, w, h} (in the
//                               frame); the page shows the palette. mq, vars,
//                               tip: the input's data-mq, data-mq-vars,
//                               data-entrytip; chem: chemistry field
//     {type: 'mqpos', r}        the field moved or changed size
//     {type: 'mqblur'}          the field lost focus
//     {type: 'mqpalette'}       Alt+Down: move focus into the palette
//     {type: 'mqdisable'}       Alt+Shift+E: disable the equation editor
//     {type: 'enter', n}        Enter pressed in an answer box
//     {type: 'upload', id, f, attach}   upload File f for the essay editor
//                                       (images, or attachments if attach)
//     {type: 'csvdownload', name, href} download a CSV data: link
//                                       (the frame has no allow-downloads)
//     {type: 'math', id, eqs, css}   render the AsciiMath strings in eqs, for a
//                               frame loaded without MathJax (mathjaxshim.js);
//                               css: also send MathJax's stylesheet
//   page -> frame
//     {type: 'init', qn, html, params, enableMQ, disabled, baseurl, remotemq}
//         remotemq: the page shows the equation editor palette
//     {type: 'flush', id}       run pre-submit callbacks, then sync
//     {type: 'disable', n, v, d}   set disabled (d) on inputs named n (and
//                                  valued v, for radios/checkboxes)
//     {type: 'mqcmd', t, v, k}     palette command (MQeditor.remoteCmd); k:
//                                  from the keyboard, so don't take focus
//     {type: 'mqlayout', s}        answers mqshow: the palette's layout, 'OSK'
//                                  (on-screen keyboard) or 'under'. The OSK
//                                  palette doesn't hold the entry tip, so
//                                  it's shown here, under the field
//     {type: 'mqfocus'}            focus the equation editor field
//     {type: 'mqclose'}            blur it (palette closed)
//     {type: 'mqtoggle', enableMQ, focus, announce}  toggle MQ on/off in frame
//     {type: 'view', t, h}         part of the frame showing on the page, for
//                                  placing dialogs
//     {type: 'progress', id, p}    upload progress, percent
//     {type: 'uploaded', id, location} or {type: 'uploaded', id, error}
//     {type: 'mathdone', id, res, css}   answers math; res: for each of eqs,
//                                  {svg, label} or null if it wasn't rendered
//
// Files go to the page as copies in memory, never as picked from disk: the
// page's process isn't allowed to read the disk file, and Chrome kills it
// (RESULT_CODE_KILLED_BAD_MESSAGE) when it then uploads one.
//
// Nothing here is trusted by the page: question script can post anything.
(function () {
  'use strict';
  if (window.parent === window) { return; }

  // With an opaque origin every request is cross-origin, but jQuery decides
  // by comparing URLs, and this frame's URL is the main site's. It would add
  // X-Requested-With (so a preflight, which static files fail), and load
  // scripts (getScript) by XHR instead of a script element.
  if (window.origin === 'null' && window.jQuery) {
    window.jQuery.ajaxSetup({ crossDomain: true });
  }

  var hostOrigin = null;   // set from the init message
  var started = false;
  var qn = null;
  var qrefs = [];          // this question's numeric param keys
  var nameRe = null;
  var qwrap = null;
  var lastSent = {};       // name (+value for radio/checkbox) -> value sent
  var pendingEvs = [];
  var syncTimer = null;
  var flushIds = [];
  var maxUpload = 50 * 1024 * 1024; // as the page allows; images are resized there
  var fileCopies = new WeakMap();   // File -> {copy: File|null, done: Promise}
  var uploads = {};
  var uploadCounter = 0;
  var mqEl = null;      // equation editor field the page's palette is for
  var mqTipEl = null;   // the field its entry tip is showing under, if any
  var mqEnabled = true; // whether the equation editor is currently enabled
  var view = null;      // {t, h}: part of the frame showing on the page
  var baseUrl = '';     // the page's URL (no query), for links and the editor's URLs

  function post(msg) {
    msg.qsb = 1;
    window.parent.postMessage(msg, hostOrigin || '*');
  }

  function memCopy(blob, name) {
    return blob.arrayBuffer().then(function (buf) {
      return new File([buf], name, { type: blob.type || '', lastModified: blob.lastModified || Date.now() });
    });
  }

  // A file input's file, as a copy in memory for the page. Copying takes a
  // moment: until it's done, pending is set, and a sync follows when it is.
  function fileState(el) {
    var f = (el.files && el.files.length > 0) ? el.files[0] : null;
    if (!f) { return { f: null, pending: false, key: '' }; }
    var st = fileCopies.get(f);
    if (!st) {
      st = { copy: null, done: null };
      fileCopies.set(f, st);
      if (f.size <= maxUpload) {
        st.done = memCopy(f, f.name).then(function (copy) {
          st.copy = copy;
        }, function () {}).then(function () {
          st.done = null;
          scheduleSync();
        });
      }
    }
    if (st.copy) {
      return { f: st.copy, pending: false, key: f.name + '\u0000' + f.size };
    }
    return { f: null, pending: st.done !== null, key: st.done !== null ? 'pending' : '' };
  }

  function pendingCopies() {
    var list = [];
    $(qwrap).find('input[type=file]').each(function (i, el) {
      if (el.files && el.files.length > 0) {
        var st = fileCopies.get(el.files[0]);
        if (st && st.done) { list.push(st.done); }
      }
    });
    return list;
  }

  // Essay editor uploads go through the page, which has the session. SVG
  // images (like rendered equations) stay data: URIs, as on the page.
  window.editorUploadHandler = function (blobInfo, progress, isattach) {
    var blob = blobInfo.blob();
    if (isattach !== true && blob.type === 'image/svg+xml') {
      return image_upload_handler(blobInfo, progress, isattach);
    }
    if (!started) {
      return Promise.reject({ message: _('Upload failed'), remove: true });
    }
    if (blob.size > maxUpload) {
      return Promise.reject({ message: _('This file is too large - maximum size is 15MB'), remove: true });
    }
    var id = ++uploadCounter;
    return memCopy(blob, blobInfo.filename() || 'file').then(function (file) {
      return new Promise(function (resolve, reject) {
        uploads[id] = { resolve: resolve, reject: reject, progress: progress };
        post({ type: 'upload', id: id, f: file, attach: isattach === true });
      });
    });
  };

  function uploadDone(d) {
    var up = uploads[d.id];
    if (!up) { return; }
    delete uploads[d.id];
    if (typeof d.location === 'string' && d.location !== '') {
      up.resolve(d.location);
    } else {
      up.reject({ message: typeof d.error === 'string' ? d.error : _('Upload failed'), remove: true });
    }
  }

  // the page lays out the frame; LTI resize requests go through it
  window.sendLTIresizemsg = function () { scheduleResize(); };

  // TinyMCE normally edits in an iframe of its own, and reaches into that
  // frame's document. Without a sandbox domain it can't: this frame's origin
  // is opaque, and a frame inside it gets an opaque origin of its own. The
  // editor is inline then, as for feedback boxes. TinyMCE won't go inline on
  // a textarea, so a div stands in for it; the textarea stays, hidden, as the
  // answer input, and gets the content whenever the editor saves. The toolbar
  // is always showing, in a box with the div, like the usual editor, not
  // floating over the question when the div has focus.
  function makeInline(settings) {
    var ta = null;
    try { ta = document.querySelector(settings.selector); } catch (e) {}
    if (!ta || ta.tagName !== 'TEXTAREA') { return; }
    var wrap = document.createElement('div');
    wrap.className = 'qsbed';
    var bar = document.createElement('div');
    var div = document.createElement('div');
    div.id = ta.id + '-ed';
    // skipmathrender: math in it is the editor's to render, not the frame's
    div.className = 'qsbed-body skipmathrender';
    div.setAttribute('role', 'textbox');
    div.setAttribute('aria-label', ta.getAttribute('aria-label') || '');
    div.style.minHeight = (ta.rows * 1.2) + 'em';
    wrap.appendChild(bar);
    wrap.appendChild(div);
    ta.parentNode.insertBefore(wrap, ta);
    ta.style.display = 'none';
    delete settings.selector;
    settings.target = div;
    settings.inline = true;
    settings.fixed_toolbar_container_target = bar;
    settings.toolbar_persist = true;
    settings.content_css = false; // the frame has the stylesheets already
    var setup = settings.setup;
    var loaded = false;
    settings.setup = function (editor) {
      // The editor is given the content once it's ready. Left in the div
      // for it to pick up, the frame would get to it first: drawPics, a
      // moment after the question is shown, would draw its graphs, and the
      // editor would load the drawings in place of them.
      editor.on('init', function () {
        editor.setContent(ta.value);
        loaded = true;
      });
      editor.on('SaveContent', function (e) {
        if (loaded) { ta.value = e.content; }
      });
      if (typeof setup === 'function') { setup.call(this, editor); }
    };
    var onInit = settings.init_instance_callback;
    settings.init_instance_callback = function (editor) {
      // TinyMCE puts its layer for menus and dialogs in the toolbar's
      // container too, where the question box would clip them (contain:
      // paint); it goes at the end of the body, as it would without one
      var aux = bar.querySelector('.tox-tinymce-aux');
      if (aux) { document.body.appendChild(aux); }
      if (typeof onInit === 'function') { onInit.call(this, editor); }
    };
  }

  // ---- rendering ----

  // Pull the script tags out of the question HTML, the way
  // AssessRecord::parseScripts does on the server, for imathasAssess.init to
  // run in order after the HTML is in place.
  function extractScripts(frag) {
    var scripts = [];
    var els = frag.querySelectorAll('script');
    for (var i = 0; i < els.length; i++) {
      var el = els[i];
      var code = el.textContent.trim();
      if (code === '' && el.getAttribute('src')) {
        scripts.push(['src', el.getAttribute('src')]);
      } else if (code !== '') {
        var m = code.match(/document\.write.*?script.*?src="(.*?)"/);
        if (m) {
          scripts.push(['src', m[1]]);
        }
        scripts.push(['code', code]);
      }
      el.parentNode.removeChild(el);
    }
    return scripts;
  }

  function setBase(url) {
    if (typeof url !== 'string' || !/^https?:\/\//i.test(url)) { return; }
    baseUrl = url;
    var base = document.createElement('base');
    base.href = url;
    // links open outside the frame: navigating it would lose the question
    base.target = '_blank';
    document.head.insertBefore(base, document.head.firstChild);
  }

  function render(msg) {
    qn = parseInt(msg.qn, 10);
    if (isNaN(qn) || qn < 0) { return; }
    nameRe = new RegExp('^(qn|tc|qs)(' + qn + '\\b|' + (qn + 1) + '\\d{3}(?!\\d))');
    var params = (msg.params && typeof msg.params === 'object') ? msg.params : {};
    Object.keys(params).forEach(function (k) {
      if (/^\d+$/.test(k)) { qrefs.push(k); }
    });
    setBase(msg.baseurl);

    qwrap = document.getElementById('qsbquestion');
    qwrap.id = 'questionwrap' + qn;

    var tmpl = document.createElement('template');
    tmpl.innerHTML = String(msg.html || '');
    var scripts = extractScripts(tmpl.content);
    qwrap.appendChild(document.importNode(tmpl.content, true));
    if (scripts.length > 0) {
      params.scripts = (params.scripts || []).concat(scripts);
    }

    if (Array.isArray(msg.disabled)) {
      msg.disabled.forEach(function (d) { setDisabled(d.n, d.v, true); });
    }

    setTimeout(window.drawPics, 100);
    window.initSageCell(qwrap);
    window.initlinkmarkup(qwrap);
    // loaded without MathJax: the page renders the math
    if (window.imasMathShim) {
      window.imasMathShim.connect(function (req) {
        req.type = 'math';
        post(req);
      });
    }
    window.rendermathnode(qwrap, scheduleResize);
    window.setupSeqPartToggles(qwrap);
    // Editors here upload through the page, and can't use the file manager,
    // which needs the session. Set on tinymce.init itself, so it holds
    // however the editor is set up (or if general.js is an old cached copy).
    window.filePickerCallBackFunc = null;
    if (window.tinymce && typeof window.tinymce.init === 'function') {
      var tinyInit = window.tinymce.init;
      window.tinymce.init = function (settings) {
        if (settings && typeof settings === 'object') {
          settings.images_upload_handler = window.editorUploadHandler;
          settings.file_picker_callback = null;
          // relative URLs are the main site's, not this frame's (a sandbox
          // domain serves nothing else), in the editor and its dialogs
          if (baseUrl !== '') {
            settings.document_base_url = baseUrl;
            ['AScgiloc', 'mathquill_latex_endpoint'].forEach(function (k) {
              if (typeof settings[k] === 'string') {
                try { settings[k] = new URL(settings[k], baseUrl).href; } catch (e) {}
              }
            });
          }
          if (window.origin === 'null' && !settings.inline) {
            makeInline(settings);
          }
        }
        return tinyInit.apply(this, arguments);
      };
    }
    if (msg.drawmode === 'kb' || msg.drawmode === 'mouse') {
      window.imathasDrawMode = msg.drawmode;
    }
    mqEnabled = !!msg.enableMQ;
    window.imathasAssess.init(params, mqEnabled, qwrap);

    if (msg.remotemq) {
      setupRemotePalette();
    }
    // Enter in the equation editor: the page has the submit button
    window.MQeditor.setConfig({
      onEnter: function (id) {
        var el = document.getElementById(String(id).replace(/^mqinput-/, ''));
        if (el && isAnswerInput(el)) {
          sync(null);
          post({ type: 'enter', n: el.name });
        }
      }
    });

    watchInputs();
    watchCsvDownloads();
    watchSize();
    sync(null);
  }

  // The frame doesn't have allow-downloads, so clicks on CSV download links
  // (from csvdownloadlink) are sent to the page to perform the download.
  function watchCsvDownloads() {
    qwrap.addEventListener('click', function (e) {
      var a = e.target && e.target.closest ? e.target.closest('a[download][href]') : null;
      if (!a || !qwrap.contains(a)) { return; }
      var dl = (a.getAttribute('download') || '').trim();
      var href = (a.getAttribute('href') || '').trim();
      if (!/\.csv$/i.test(dl) || !/^data:text\/csv;charset=UTF-8,[\w.~%+-]*$/.test(href)) {
        return;
      }
      e.preventDefault();
      post({ type: 'csvdownload', name: dl, href: href });
    });
  }

  function setDisabled(name, value, state) {
    if (!qwrap || typeof name !== 'string' || !nameRe.test(name)) { return; }
    $(qwrap).find('input,select,textarea').each(function (i, el) {
      if (el.name !== name) { return; }
      if ((el.type === 'radio' || el.type === 'checkbox') && value != null &&
        el.value !== String(value)
      ) {
        return;
      }
      el.disabled = !!state;
    });
  }

  // ---- input sync ----

  function inputKey(el) {
    return (el.type === 'radio' || el.type === 'checkbox') ?
      el.name + '\u0000' + el.value : el.name;
  }

  function isAnswerInput(el) {
    return el && el.name && nameRe && nameRe.test(el.name) &&
      ['button', 'submit', 'reset', 'image'].indexOf(el.type) === -1;
  }

  function snapshot() {
    var presub = {};
    qrefs.forEach(function (qref) {
      try {
        presub[qref] = window.imathasAssess.preSubmit(qref);
      } catch (e) {
        presub[qref] = false;
      }
    });
    var inputs = [];
    var subvals = {};
    $(qwrap).find('input,select,textarea').each(function (i, el) {
      if (!isAnswerInput(el)) { return; }
      var item = { n: el.name, id: el.id || '' };
      if (el.type === 'radio' || el.type === 'checkbox') {
        item.k = el.type;
        item.v = el.value;
        item.c = el.checked;
      } else if (el.type === 'file') {
        var fs = fileState(el);
        item.k = 'file';
        item.v = '';
        item.f = fs.f;
        if (fs.pending) { item.p = 1; }
        item.fk = fs.key;
      } else {
        item.k = (el.tagName === 'TEXTAREA') ? 'textarea' : 'text';
        item.v = (el.tagName === 'SELECT') ? String($(el).val() || '') : el.value;
        try {
          subvals[el.name] = window.imathasAssess.preSubmitString(el.name, item.v);
        } catch (e) {
          subvals[el.name] = item.v;
        }
      }
      inputs.push(item);
    });
    return { inputs: inputs, presub: presub, subvals: subvals };
  }

  function sync(id) {
    if (!qwrap) { return; }
    clearTimeout(syncTimer);
    syncTimer = null;
    var snap = snapshot();
    // a value that changed with no event reported (set by script, or by an
    // editor that doesn't fire events) is replayed on the page as a change
    var evs = pendingEvs;
    pendingEvs = [];
    var reported = {};
    evs.forEach(function (ev) { reported[ev.n] = true; });
    var sent = {};
    snap.inputs.forEach(function (item) {
      var key = (item.k === 'radio' || item.k === 'checkbox') ? item.n + '\u0000' + item.v : item.n;
      var val = (item.k === 'radio' || item.k === 'checkbox') ? (item.c ? '1' : '') :
        (item.k === 'file' ? item.fk : item.v);
      delete item.fk;
      sent[key] = val;
      if (lastSent.hasOwnProperty(key) && lastSent[key] !== val && !reported[item.n]) {
        evs.push({ n: item.n, t: 'change' });
        reported[item.n] = true;
      }
    });
    lastSent = sent;
    var msg = { type: 'sync', inputs: snap.inputs, presub: snap.presub,
      subvals: snap.subvals, evs: evs };
    if (id != null) { msg.id = id; }
    post(msg);
  }

  // input events are batched while typing; others go right away
  function queueEvent(el, type) {
    if (!isAnswerInput(el)) { return; }
    var last = pendingEvs.length ? pendingEvs[pendingEvs.length - 1] : null;
    if (!last || last.n !== el.name || last.t !== type) {
      pendingEvs.push({ n: el.name, t: type });
    }
    var delay = (type === 'input') ? 150 : 0;
    if (syncTimer !== null && delay > 0) { return; }
    clearTimeout(syncTimer);
    syncTimer = setTimeout(function () { sync(null); }, delay);
  }

  function scheduleSync() {
    if (qwrap && syncTimer === null) {
      syncTimer = setTimeout(function () { sync(null); }, 0);
    }
  }

  function watchInputs() {
    // native events, and jQuery-triggered ones (which don't reach native
    // listeners); a duplicate just repeats the event in the same message
    ['input', 'change', 'focusin'].forEach(function (t) {
      document.addEventListener(t, function (e) {
        queueEvent(e.target, t === 'focusin' ? 'focus' : t);
      }, true);
    });
    $(document).on('input.qsb change.qsb', 'input,select,textarea', function (e) {
      if (!e.originalEvent) { queueEvent(this, e.type); }
    });
    // Enter in an answer box submits on the page, unless something here
    // (like an autosuggest list) already used it
    document.addEventListener('keydown', function (e) {
      var el = e.target;
      if ((e.key === 'Enter' || e.which === 13) && !e.defaultPrevented && el &&
        el.tagName === 'INPUT' && el.type === 'text' && isAnswerInput(el)
      ) {
        e.preventDefault();
        sync(null);
        post({ type: 'enter', n: el.name });
      }
    });
    // catch values set without events, like editors that only save on demand
    setInterval(function () {
      if (typeof window.tinyMCE !== 'undefined') {
        try { window.tinyMCE.triggerSave(); } catch (e) {}
      }
      var changed = false;
      $(qwrap).find('input,select,textarea').each(function (i, el) {
        if (changed || !isAnswerInput(el)) { return; }
        var key = inputKey(el);
        var val = (el.type === 'radio' || el.type === 'checkbox') ? (el.checked ? '1' : '') :
          (el.type === 'file' ? fileState(el).key :
            (el.tagName === 'SELECT' ? String($(el).val() || '') : el.value));
        if (lastSent[key] !== val) { changed = true; }
      });
      if (changed && syncTimer === null) { sync(null); }
      scheduleResize();
    }, 1000);
  }

  // before the page submits: run the question's pre-submit callbacks (which
  // may write answer values), save editors, then send everything
  function flush(id) {
    for (var k in window.callbackstack) {
      var kn = parseInt(k, 10);
      if ((kn < 1000 ? kn : (Math.floor(kn / 1000) - 1)) === qn) {
        try { window.callbackstack[k](kn); } catch (e) { console.log(e); }
      }
    }
    if (typeof window.tinyMCE !== 'undefined') {
      try { window.tinyMCE.triggerSave(); } catch (e) {}
    }
    var copies = pendingCopies();
    if (copies.length > 0) {
      Promise.all(copies).then(function () { sync(id); });
    } else {
      sync(id);
    }
  }

  // ---- equation editor palette ----
  // The palette is shown by the page, over the frame, so nothing on the
  // page clips it; the field stays here. See MQeditor's remote config.

  function fieldRect(el) {
    var r = el.getBoundingClientRect();
    return { t: Math.round(r.top), l: Math.round(r.left), w: Math.round(r.width), h: Math.round(r.height) };
  }

  var lastMqPos = '';
  function postMqPos() {
    if (!mqEl || !mqEl.isConnected) { return; }
    var r = fieldRect(mqEl);
    var key = r.t + ',' + r.l + ',' + r.w + ',' + r.h;
    if (key !== lastMqPos) {
      lastMqPos = key;
      if (mqTipEl === mqEl && typeof window.updateehpos === 'function') {
        window.updateehpos(); // keep the entry tip under the field
      }
      post({ type: 'mqpos', r: r });
    }
  }

  function setupRemotePalette() {
    window.MQeditor.setConfig({
      remote: {
        show: function (el) {
          var input = document.getElementById(el.id.substring(8));
          if (!input || !isAnswerInput(input)) {
            mqEl = null;
            return;
          }
          mqEl = el;
          var r = fieldRect(el);
          lastMqPos = r.t + ',' + r.l + ',' + r.w + ',' + r.h;
          post({
            type: 'mqshow',
            n: input.id,
            r: r,
            mq: input.getAttribute('data-mq') || '',
            vars: input.getAttribute('data-mq-vars') || '',
            tip: input.getAttribute('data-entrytip') || '',
            chem: $(el).hasClass('mq-chem')
          });
        },
        position: function (el) {
          if (el === mqEl) {
            postMqPos();
          }
        },
        blur: function () {
          mqTipEl = null;
          post({ type: 'mqblur' });
        },
        focusPalette: function () {
          if (!mqEl) { return false; }
          post({ type: 'mqpalette' });
          return true;
        },
        disable: function () {
          mqEnabled = false;
          mqEl = null;
          mqTipEl = null;
          post({ type: 'mqdisable' });
        }
      }
    });
    // sideways scrolling moves the field
    window.addEventListener('scroll', function () { postMqPos(); });
  }

  function toggleMQ(enable, focusId, announce) {
    var want = !!enable;
    if (mqEnabled !== want) {
      mqEnabled = want;
      if (want) {
        window.imathasAssess.clearLivePreviewTimeouts();
        $(qwrap).find('input[type=button][id^=pbtn],button[id^=pbtn]').hide();
        $(qwrap).find('span[id^=p] span[id^=lpbuf]').empty();
        window.MQeditor.toggleMQAll('input[data-mq]', true);
        window.imathasAssess.toggleMQfillins(true, qwrap);
      } else {
        mqEl = null;
        mqTipEl = null;
        window.MQeditor.resetEditor();
        $(qwrap).find('input[type=button][id^=pbtn],button[id^=pbtn]').show().trigger('click');
        window.MQeditor.toggleMQAll('input[data-mq]', false);
        window.imathasAssess.toggleMQfillins(false, qwrap);
      }
      scheduleResize();
    }
    if (!want && typeof focusId === 'string' && focusId !== '') {
      var target = document.getElementById(focusId);
      if (target && isAnswerInput(target) && !target.disabled && target.type !== 'hidden') {
        target.focus();
      }
    }
    if (!want && announce && window.MQeditor && typeof window.MQeditor.announceStatus === 'function') {
      window.MQeditor.announceStatus(typeof _ === 'function' ? _('Equation editor disabled.') : 'Equation editor disabled.', 200);
    }
  }

  // The page's palette is the on-screen keyboard, which has no room for the
  // entry tip: show it under the field, as MQeditor does on the page (and as
  // for a plain answer box). It's hidden on blur, by the editor's onBlur.
  function showMqTip() {
    if (!mqEl || !mqEl.isConnected || !mqEl.contains(document.activeElement) ||
      !window.myMQeditor || typeof window.myMQeditor.onShow !== 'function'
    ) {
      return;
    }
    // the field may have lost focus for a moment (a press on the tip, or in
    // the page's palette), leaving the tip about to be hidden
    if (window.ehddclosetimer) {
      clearTimeout(window.ehddclosetimer);
      window.ehddclosetimer = null;
    }
    if (typeof window.unhideeh === 'function') { window.unhideeh(0); }
    // focus returning to the same field leaves the tip as it is (it may
    // have been expanded)
    if (mqTipEl === mqEl) { return; }
    mqTipEl = mqEl;
    window.myMQeditor.onShow(mqEl, 'OSK', true);
    scheduleResize();
  }

  // ---- editor dialogs ----
  // An open dialog needs room: the page makes the frame tall enough, and
  // tells it which part is showing (view), where the dialog is placed.

  function dialogNeed() {
    var need = 0;
    $('.tox-dialog').each(function (i, dlg) {
      if (dlg.getClientRects().length === 0) { return; }
      var body = dlg.querySelector('.tox-dialog__body-content');
      var h = dlg.offsetHeight + (body ? body.scrollHeight - body.clientHeight : 0);
      need = Math.max(need, h + 40);
      if (parseFloat(dlg.style.top)<0) {
        dlg.style.top = '0px';
      }
    });
    return Math.min(Math.ceil(need), 5000);
  }

  function placeDialogs() {
    // only need to run placeDialogs if they're inline
    if (!window.tinymce?.activeEditor?.inline) { return; }
    var wraps = $('.tox-dialog-wrap');
    if (wraps.length === 0 || !view || view.h <= 0) { return; }
    var fh = document.documentElement.clientHeight;
    var need = Math.min(dialogNeed(), fh);
    var h = Math.min(Math.max(view.h, need), fh);
    // centered on the part showing, but inside the frame
    var t = Math.max(0, Math.min(view.t + (view.h - h) / 2, fh - h));
    wraps.css({ top: Math.round(t) + 'px', height: Math.round(h) + 'px', bottom: 'auto' });
  }

  // ---- sizing ----
  // The page puts the frame over a wrapper that's the question's height (wh).
  // The frame itself is made tall enough (h) for popups past the question's
  // end, like entry tips or editor menus, and overlaps what follows, unless
  // the page has to make room for them (see qsbResize in AMhelpers2.js). The
  // equation editor palette is on the page, so it needs no room here.

  var resizeQueued = false;
  var lastSize = '';
  function measure() {
    var root = document.getElementById('qsbroot');
    if (!root) { return null; }
    var rect = root.getBoundingClientRect();
    var top = rect.top + window.scrollY;
    var wh = Math.ceil(rect.bottom + window.scrollY);
    var h = Math.max(wh, Math.ceil(top + root.scrollHeight));
    var lists = [document.body.children];
    var mainbody = document.querySelector('body > .mainbody');
    if (mainbody) { lists.push(mainbody.children); }
    lists.forEach(function (list) {
      for (var i = 0; i < list.length; i++) {
        var el = list[i];
        if (el === root || el === mainbody || el.tagName === 'SCRIPT') { continue; }
        var r = el.getBoundingClientRect();
        if (r.height > 0 && r.width > 0) {
          h = Math.max(h, Math.ceil(r.bottom + window.scrollY));
        }
      }
    });
    // editor menus and popups
    $('.tox-tinymce-aux .tox-menu, .tox-tinymce-aux .tox-pop').each(function (i, el) {
      var r = el.getBoundingClientRect();
      if (r.height > 0 && r.width > 0) {
        h = Math.max(h, Math.ceil(r.bottom + window.scrollY));
      }
    });
    // room for a horizontal scrollbar, if there is one
    h += Math.max(0, window.innerHeight - document.documentElement.clientHeight);
    return { h: Math.min(h, 50000), wh: Math.min(wh, 50000), dlg: dialogNeed() };
  }
  function sendResize() {
    resizeQueued = false;
    var s = measure();
    if (!s) { return; }
    if (s.dlg > 0) { placeDialogs(); }
    postMqPos();
    var key = s.h + ',' + s.wh + ',' + s.dlg;
    if (key === lastSize) { return; }
    lastSize = key;
    post({ type: 'resize', h: s.h, wh: s.wh, dlg: s.dlg });
  }
  function scheduleResize() {
    if (resizeQueued) { return; }
    resizeQueued = true;
    window.requestAnimationFrame(sendResize);
  }
  function watchSize() {
    if (typeof ResizeObserver !== 'undefined') {
      new ResizeObserver(scheduleResize).observe(document.getElementById('qsbroot'));
    }
    new MutationObserver(scheduleResize).observe(document.body, {
      childList: true, subtree: true, attributes: true,
      attributeFilter: ['style', 'class', 'hidden']
    });
    $(document).on('mqeditor:show mqeditor:hide', function () {
      setTimeout(scheduleResize, 0);
    });
    window.addEventListener('load', scheduleResize);
    scheduleResize();
  }

  // ---- messages from the page ----

  window.addEventListener('message', function (e) {
    if (e.source !== window.parent) { return; }
    var d = e.data;
    if (!d || typeof d !== 'object' || d.qsb !== 1) { return; }
    if (d.type === 'init') {
      if (started) { return; }
      started = true;
      hostOrigin = e.origin;
      render(d);
      flushIds.forEach(flush);
      flushIds = [];
    } else if (!started || e.origin !== hostOrigin) {
      if (d.type === 'flush') { flushIds.push(d.id); }
    } else if (d.type === 'flush') {
      flush(d.id);
    } else if (d.type === 'disable') {
      setDisabled(d.n, d.v, d.d);
    } else if (d.type === 'progress') {
      var up = uploads[d.id];
      if (up && typeof up.progress === 'function' && typeof d.p === 'number') {
        up.progress(d.p);
      }
    } else if (d.type === 'uploaded') {
      uploadDone(d);
    } else if (d.type === 'mathdone') {
      if (window.imasMathShim) { window.imasMathShim.receive(d); }
    } else if (d.type === 'mqcmd') {
      window.MQeditor.remoteCmd(d.t, d.v, !!d.k);
    } else if (d.type === 'mqlayout') {
      if (d.s === 'OSK') { showMqTip(); }
    } else if (d.type === 'mqfocus') {
      window.MQeditor.focusField();
    } else if (d.type === 'mqclose') {
      window.MQeditor.blurField();
    } else if (d.type === 'mqtoggle') {
      toggleMQ(d.enableMQ, d.focus, d.announce);
    } else if (d.type === 'view') {
      var t = parseInt(d.t, 10), h = parseInt(d.h, 10);
      view = (isNaN(t) || isNaN(h)) ? null : { t: t, h: h };
      placeDialogs();
    }
  });

  $(function () { post({ type: 'ready' }); });
})();
