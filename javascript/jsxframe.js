// IMathAS: frame side of a sandboxed jsxgraph board, for questions whose
// scripts are disabled. Runs inside an <iframe sandbox="allow-scripts"> whose
// srcdoc the host page builds, or in assess2/jsxframe.php on the sandbox
// domain; load it before the board code.
//
// jQuery isn't loaded in the frame. Instead this defines a minimal $ covering
// the calls assessment/libs/jsxgraph.php generates, so board code runs as is:
//   $('#qnN, #tcN').val(v).trigger('change')       write an answer box
//   $('#qnN')[0], $('#qnN').val()                  does the box exist / its value
//   $('#qnN, #tcN').is('.ansgrn')                  box score status
//   $('#jxgboard_X').is(...).addClass(...).removeClass(...)   board border status
// Anything else gets an empty set (and a console warning), not an exception.
//
// The answer boxes are in the host page, so #qnN / #tcN ids resolve to a
// snapshot the host sets before loading this file:
//   window.imasJsxBoxes = {"qn5": {value: "(1,2)", classes: "ansgrn"}, ...}
//   window.imasJsxHostOrigin = "https://host"   (postMessage target)
// Only ids in the snapshot exist. Writes go to the host by postMessage, once
// the student has used the board (see userActed):
//   {imasjsx: 1, type: 'val', id, value}          set a box's value
//   {imasjsx: 1, type: 'trigger', id, event}      trigger an event on a box
//   {imasjsx: 1, type: 'boardclass', classes}     ans* classes now on the board,
//                                                 for the host to show on the frame
// The frame is untrusted: the host must check event.source is this frame, that
// each id is one of its own question's boxes, and allowlist the event names.
//
// Math in labels: if the host has MathJax with SVG output, or KaTeX, it loads
// mathjaxshim.js here (before this file) instead of MathJax, and renders the
// labels' math itself:
//   frame -> host   {imasjsx: 1, type: 'math', id, eqs, css}
//   host -> frame   {imasjsx: 1, type: 'mathdone', id, res, css}
(function () {
  'use strict';
  var hostOrigin = window.imasJsxHostOrigin || '*';
  var boxIdRe = /^(qn|tc)\d+$/;
  var ansClassRe = /^ans(grn|red|yel|org|noans)$/;

  function post(msg) {
    msg.imasjsx = 1;
    window.parent.postMessage(msg, hostOrigin);
  }

  // Answer box writes and triggers are dropped until the student has used
  // the board. The board writes on every update, and things other than the
  // student update it here: MathJax typesetting labels after it loads (which,
  // on the page, it does before writes are turned on) would otherwise fill an
  // empty box with the starting position and mark it changed.
  var userActed = false;
  ['pointerdown', 'mousedown', 'touchstart', 'keydown', 'wheel'].forEach(function (t) {
    window.addEventListener(t, function (e) {
      if (e.isTrusted) { userActed = true; }
    }, true);
  });

  // The host renders the math (see mathjaxshim.js). JSXGraph typesets a
  // label and measures it right after, before the math is back: have it
  // measure again once it is.
  if (window.imasMathShim) {
    window.imasMathShim.connect(function (req) {
      req.type = 'math';
      post(req);
    });
    window.addEventListener('message', function (e) {
      var d = e.data;
      if (e.source !== window.parent || (hostOrigin !== '*' && e.origin !== hostOrigin) ||
        !d || typeof d !== 'object' || d.imasjsx !== 1
      ) {
        return;
      }
      if (d.type === 'mathdone') { window.imasMathShim.receive(d); }
    });
    window.imasMathShim.onrender = function (node) {
      if (!window.JXG || !window.JXG.boards) { return; }
      for (var id in window.JXG.boards) {
        var objs = window.JXG.boards[id].objectsList || [];
        for (var i = 0; i < objs.length; i++) {
          if (objs[i].rendNode === node && typeof objs[i].updateSize === 'function') {
            try { objs[i].updateSize(); } catch (err) {}
          }
        }
      }
    };
  }

  // Stand-ins for the host's answer boxes. Kept for the frame's lifetime, so a
  // value written here reads back the same.
  var boxes = {};
  var snap = window.imasJsxBoxes || {};
  Object.keys(snap).forEach(function (id) {
    if (!boxIdRe.test(id)) { return; }
    var s = snap[id] || {};
    boxes[id] = {
      id: id,
      isBox: true,
      value: s.value == null ? '' : String(s.value),
      classes: String(s.classes || '').split(/\s+/).filter(Boolean)
    };
  });

  function hasClass(el, c) {
    return el.isBox ? el.classes.indexOf(c) !== -1 : el.classList.contains(c);
  }
  function classNames(str) {
    return String(str || '').split(/\s+/).filter(Boolean);
  }
  // after a board element's classes change, tell the host its ans* status
  function reportBoardClass(el) {
    if (el.isBox || !el.id || el.id.indexOf('jxgboard_') !== 0) { return; }
    var cls = [];
    for (var i = 0; i < el.classList.length; i++) {
      if (ansClassRe.test(el.classList[i])) { cls.push(el.classList[i]); }
    }
    post({ type: 'boardclass', classes: cls.join(' ') });
  }

  function Set$(els) {
    for (var i = 0; i < els.length; i++) { this[i] = els[i]; }
    this.length = els.length;
  }
  Set$.prototype.each = function (fn) {
    for (var i = 0; i < this.length; i++) { fn.call(this[i], i, this[i]); }
    return this;
  };
  Set$.prototype.val = function (v) {
    if (arguments.length === 0) {
      return this.length ? this[0].value : undefined;
    }
    v = (v == null) ? '' : String(v);
    return this.each(function (i, el) {
      if (el.isBox) {
        if (userActed) {
          el.value = v;
          post({ type: 'val', id: el.id, value: v });
        }
      } else {
        el.value = v;
      }
    });
  };
  Set$.prototype.trigger = function (evt) {
    evt = String(evt);
    return this.each(function (i, el) {
      if (el.isBox) {
        if (userActed) { post({ type: 'trigger', id: el.id, event: evt }); }
      } else {
        el.dispatchEvent(new Event(evt, { bubbles: true }));
      }
    });
  };
  // only class selectors, comma separated: true if any element has any of them
  Set$.prototype.is = function (sel) {
    var parts = String(sel).split(',');
    var cls = [];
    for (var i = 0; i < parts.length; i++) {
      var p = parts[i].trim();
      if (!/^\.[\w-]+$/.test(p)) {
        console.warn('jsxframe $: unsupported .is() selector', sel);
        return false;
      }
      cls.push(p.slice(1));
    }
    for (var j = 0; j < this.length; j++) {
      for (var k = 0; k < cls.length; k++) {
        if (hasClass(this[j], cls[k])) { return true; }
      }
    }
    return false;
  };
  function changeClasses(set, names, add) {
    names = classNames(names);
    return set.each(function (i, el) {
      names.forEach(function (c) {
        if (el.isBox) {
          var at = el.classes.indexOf(c);
          if (add && at === -1) { el.classes.push(c); }
          if (!add && at !== -1) { el.classes.splice(at, 1); }
        } else {
          el.classList[add ? 'add' : 'remove'](c);
        }
      });
      reportBoardClass(el);
    });
  }
  Set$.prototype.addClass = function (names) { return changeClasses(this, names, true); };
  Set$.prototype.removeClass = function (names) { return changeClasses(this, names, false); };

  // $(selector): only #id selectors, comma separated. $(element) wraps it;
  // $(fn) runs fn once the document is parsed.
  function $(sel) {
    if (typeof sel === 'function') {
      if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', function () { sel($); });
      } else {
        sel($);
      }
      return new Set$([]);
    }
    if (sel && typeof sel === 'object' && sel.nodeType === 1) {
      return new Set$([sel]);
    }
    var els = [];
    String(sel).split(',').forEach(function (p) {
      p = p.trim();
      var m = /^#([\w-]+)$/.exec(p);
      if (!m) {
        console.warn('jsxframe $: unsupported selector', sel);
        return;
      }
      var el = boxIdRe.test(m[1]) ? boxes[m[1]] : document.getElementById(m[1]);
      if (el && els.indexOf(el) === -1) { els.push(el); }
    });
    return new Set$(els);
  }
  window.$ = $;

  // board code pushes its construction function here; the frame calls
  // imasJsxRun() after the board code
  window.initstack = [];
  window.imasJsxRun = function () {
    var fns = window.initstack.splice(0);
    for (var i = 0; i < fns.length; i++) {
      try { fns[i](); } catch (e) { console.log(e); }
    }
  };

  // label clean-up for jsx_setlabel's 'makepretty'; a copy of the one in
  // assessment/libs/jsxgraph.php jsx_getscript()
  window.jsx_clean = function (exp) {
    function signs(s) {
      return s.replace(/\+\s*\-/g, "-").replace(/\-\s*\+/g, "-")
        .replace(/\-\s*\-/g, "+").replace(/\+\s*\+/g, "+");
    }
    exp = signs(exp);
    exp = exp.replace(/\*\s*1(\D|$)/g, "$1"); // x*1 = x
    exp = exp.replace(/(\D|^)(1\s*\*|1\s*\**([a-zA-Z\(]))/g, "$1$3"); // 1*x = x
    exp = exp.replace(/(^|[\=\(\+\-])\s*(0\s*\*?)([a-zA-Z](\^[\-\d\.]+)*)/g, "$1"); //3+0x-4 -> 3-4
    exp = signs(exp);
    exp = exp.replace(/(^|[\(])\s*0(\s*[\+\-\)])/g, "$1");  //0+x, 0-x
    exp = signs(exp);
    exp = exp.replace(/[\+\-]\s*0(\)|\D|$)/g, "$1");  // x+0, x-0
    exp = signs(exp);
    exp = exp.replace(/=\s*\+/g, "="); // =+2x -> =2x
    exp = signs(exp);
    if (exp[0] == "+") {
      exp = exp.substring(1);
      return exp == "" ? "0" : exp;
    }
    exp = exp.replace(/^([a-zA-Z])\s*=\s*$/g, "$1=0");
    return exp;
  };
})();
