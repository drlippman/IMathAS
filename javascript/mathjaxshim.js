// IMathAS: MathJax stand-in for the question sandbox frame (assess2/qframe.php).
//
// When the page showing the frame has MathJax with SVG output, the frame
// doesn't load MathJax of its own. This finds the AsciiMath in a node, as
// MathJax would, asks the page to render it, and puts the SVG it gets back in
// place. header.php loads this in place of MathJax when $mathjaxshim is set.
//
// It defines what scripts in the frame use of MathJax and mathjaxconfig.js:
//   rendermathnode(node, callback)
//   MathJax.typesetPromise(nodes), MathJax.typeset(nodes), MathJax.typesetClear()
//   MathJax.asciimath2svgPromise(str)   resolves to a container holding the svg
//   MathJax.startup.promise, MathJax.startup.output.name
// There's no expression explorer: the math is an image with a spoken label.
// Math split over several text nodes (by a <br>, say) isn't found.
//
// MathJax.typeset is synchronous in MathJax, and can't be here. For callers
// that rewrite a node and typeset it over and over (JSXGraph, for a label
// that changes as a point is dragged), the node shows what its math last
// rendered as until the new rendering arrives, not the AsciiMath source.
//
// Also used in sandboxed jsxgraph boards (jsxFrameDoc in AMhelpers2.js).
// There, the page may use KaTeX instead: it sends back KaTeX's HTML, {html},
// in place of {svg, label}, and the frame loads KaTeX's stylesheet itself.
// KaTeX's HTML carries its own MathML for screenreaders, so it's left as is.
// The frame's own script (qsandboxframe.js, jsxframe.js) carries the messages:
//   imasMathShim.connect(send)   send({id, eqs: [str], css}) posts a request;
//                                css: also wants MathJax's stylesheet
//   imasMathShim.receive(msg)    msg: {id, res: [{svg, label}, {html} or null], css}
//   imasMathShim.onrender        if set, called with a typeset node once its
//                                math is in place (its size may have changed)
(function () {
  'use strict';

  // as MathJax's skipHtmlTags, and ignoreHtmlClass from mathjaxconfig.js
  var skipTags = /^(script|noscript|style|textarea|pre|code|math|svg|select|option|annotation|annotation-xml|mjx-container)$/i;
  var ignoreClass = /(^| )skipmathrender( |$)/;
  var maxBatch = 100;     // equations per request
  var timeout = 30000;    // how long to wait on the page, which may be busy
  var cacheMax = 200;

  var send = null;
  var dead = false;       // the page didn't answer: stop asking, until it does
  var queue = [];         // strings to ask for
  var waiting = new Map();   // string -> resolve functions
  var requests = {};      // id -> {eqs, timer}
  var cache = new Map();  // string -> {svg, label}
  var counter = 0;
  var flushQueued = false;
  var cssDone = false;
  var pendingEls = new WeakMap(); // container being rendered -> Promise
  // for typeset(): node -> its math, by position: res, what it last rendered
  // as; seq, which call that was from; els, the containers there now
  var kept = new WeakMap();
  var seqCounter = 0;
  var api = { onrender: null };

  // enough to lay the math out until the page's stylesheet arrives
  var style = document.createElement('style');
  style.textContent = 'mjx-container[jax="SVG"]{direction:ltr;white-space:nowrap}' +
    'mjx-container[jax="SVG"]>svg{overflow:visible;min-height:1px;min-width:1px}';
  document.head.appendChild(style);

  function settle(str, res) {
    var fns = waiting.get(str);
    if (!fns) { return; }
    waiting.delete(str);
    if (res) {
      if (cache.size >= cacheMax) { cache.delete(cache.keys().next().value); }
      cache.set(str, res);
    }
    fns.forEach(function (fn) { fn(res); });
  }

  function flush() {
    flushQueued = false;
    if (!send) { return; }
    while (queue.length > 0) {
      var eqs = queue.splice(0, maxBatch);
      if (dead) {
        eqs.forEach(function (str) { settle(str, null); });
        continue;
      }
      var id = ++counter;
      requests[id] = { eqs: eqs, timer: setTimeout(expire.bind(null, id), timeout) };
      send({ id: id, eqs: eqs, css: !cssDone });
    }
  }

  function expire(id) {
    var req = requests[id];
    if (!req) { return; }
    delete requests[id];
    dead = true;
    req.eqs.forEach(function (str) { settle(str, null); });
  }

  // the rendered equation, {svg, label}, or null if it couldn't be rendered
  function request(str) {
    if (cache.has(str)) { return Promise.resolve(cache.get(str)); }
    return new Promise(function (resolve) {
      var fns = waiting.get(str);
      if (fns) {
        fns.push(resolve);
        return;
      }
      waiting.set(str, [resolve]);
      queue.push(str);
      if (!flushQueued) {
        flushQueued = true;
        Promise.resolve().then(flush);
      }
    });
  }

  function receive(d) {
    if (!d || typeof d !== 'object') { return; }
    dead = false;
    var req = requests[d.id];
    if (!req) { return; }
    delete requests[d.id];
    clearTimeout(req.timer);
    if (!cssDone && typeof d.css === 'string' && d.css !== '') {
      cssDone = true;
      style.textContent = d.css;
    }
    var res = Array.isArray(d.res) ? d.res : [];
    req.eqs.forEach(function (str, i) {
      var r = res[i];
      var got = null;
      if (r && typeof r.svg === 'string') {
        got = { svg: r.svg, label: (typeof r.label === 'string') ? r.label : '' };
      } else if (r && typeof r.html === 'string') {
        got = { html: r.html };
      }
      settle(str, got);
    });
  }

  // the rendered math as an element: MathJax's svg, hidden from screenreaders
  // (the container gets the label), or KaTeX's span, which has its MathML
  function makeMath(res) {
    var tmpl = document.createElement('template');
    tmpl.innerHTML = (res.html != null) ? res.html : res.svg;
    var el = tmpl.content.firstElementChild;
    if (!el) { return null; }
    if (res.html != null) {
      return (el.nodeName.toLowerCase() === 'span' && el.classList.contains('katex')) ? el : null;
    }
    if (el.nodeName.toLowerCase() !== 'svg') { return null; }
    el.setAttribute('aria-hidden', 'true');
    return el;
  }

  function makeContainer(str) {
    var el = document.createElement('mjx-container');
    el.className = 'MathJax';
    el.setAttribute('jax', 'SVG');
    el.setAttribute('data-asciimath', str);
    return el;
  }

  // put the rendered math in its container; if there is none, the source
  // stays showing
  function fill(el, str, res) {
    el.removeAttribute('data-mjxpending');
    var math = res ? makeMath(res) : null;
    if (!math) {
      // not left showing an earlier rendering (see showKept)
      if (el.firstElementChild) { el.textContent = '`' + str + '`'; }
      return;
    }
    el.textContent = '';
    el.appendChild(math);
    if (res.html == null) {
      el.setAttribute('role', 'img');
      el.setAttribute('aria-label', res.label || str);
    }
  }

  // text nodes under root that may hold math
  function findText(root) {
    var found = [];
    if (skipTags.test(root.nodeName) || ignoreClass.test(root.getAttribute('class') || '')) {
      return found;
    }
    var walker = document.createTreeWalker(root, NodeFilter.SHOW_ELEMENT | NodeFilter.SHOW_TEXT, {
      acceptNode: function (n) {
        if (n.nodeType === 1) {
          return (skipTags.test(n.nodeName) || ignoreClass.test(n.getAttribute('class') || '')) ?
            NodeFilter.FILTER_REJECT : NodeFilter.FILTER_SKIP;
        }
        return (n.nodeValue.indexOf('`') !== -1) ? NodeFilter.FILTER_ACCEPT : NodeFilter.FILTER_SKIP;
      }
    });
    while (walker.nextNode()) { found.push(walker.currentNode); }
    return found;
  }

  // replace each `...` in a text node with a container; jobs gets the ones
  // to render
  function splitText(textNode, jobs) {
    var text = textNode.nodeValue;
    var re = /`([^`]*)`/g;
    var frag = null, last = 0, m;
    while ((m = re.exec(text)) !== null) {
      frag = frag || document.createDocumentFragment();
      if (m.index > last) {
        frag.appendChild(document.createTextNode(text.substring(last, m.index)));
      }
      var el = makeContainer(m[1]);
      if (/\S/.test(m[1])) {
        el.setAttribute('data-mjxpending', '1');
        el.textContent = m[0];
        jobs.push({ el: el, str: m[1] });
      }
      frag.appendChild(el);
      last = re.lastIndex;
    }
    if (!frag || !textNode.parentNode) { return; }
    if (last < text.length) {
      frag.appendChild(document.createTextNode(text.substring(last)));
    }
    textNode.parentNode.replaceChild(frag, textNode);
  }

  function toElements(nodes) {
    if (nodes == null) { return [document.body]; }
    if (typeof nodes === 'string' || nodes.nodeType) { nodes = [nodes]; }
    var els = [];
    Array.prototype.forEach.call(nodes, function (n) {
      if (typeof n === 'string') {
        try {
          Array.prototype.push.apply(els, document.querySelectorAll(n));
        } catch (e) {}
      } else if (n && n.nodeType === 1) {
        els.push(n);
      }
    });
    return els;
  }

  // show an earlier rendering in a container that's waiting for its own
  function showKept(el, res) {
    var math = res ? makeMath(res) : null;
    if (math) {
      el.textContent = '';
      el.appendChild(math);
    }
  }

  // nodes: as MathJax takes. keep: until math is rendered, show what the
  // math at that position in the node last rendered as.
  function typesetPromise(nodes, keep) {
    var roots = toElements(nodes);
    roots.forEach(function (root) {
      var mine = [];
      findText(root).forEach(function (t) { splitText(t, mine); });
      if (mine.length === 0) { return; }
      if (keep) {
        var k = kept.get(root);
        if (!k) {
          k = { res: [], seq: [], els: [] };
          kept.set(root, k);
        }
        k.els = mine.map(function (job) { return job.el; });
        mine.forEach(function (job, n) {
          job.k = k;
          job.n = n;
          job.seq = ++seqCounter;
          showKept(job.el, k.res[n]);
        });
      }
      var done = mine.map(function (job) {
        var p = request(job.str).then(function (res) {
          fill(job.el, job.str, res);
          var k = job.k;
          if (!k || !res || k.seq[job.n] > job.seq) { return; }
          k.seq[job.n] = job.seq;
          k.res[job.n] = res;
          // the node was typeset again since: this is newer than what the
          // container there now is showing
          var cur = k.els[job.n];
          if (cur && cur !== job.el && cur.hasAttribute('data-mjxpending')) {
            showKept(cur, res);
          }
        });
        pendingEls.set(job.el, p);
        return p;
      });
      Promise.all(done).then(function () {
        if (typeof api.onrender === 'function') { api.onrender(root); }
      });
    });
    // done when all the math in the nodes is, including any an earlier call
    // is still waiting on
    var waits = [];
    roots.forEach(function (root) {
      var els = root.querySelectorAll('mjx-container[data-mjxpending]');
      for (var i = 0; i < els.length; i++) {
        if (pendingEls.has(els[i])) { waits.push(pendingEls.get(els[i])); }
      }
    });
    return Promise.all(waits).then(function () {});
  }

  // as MathJax's: a container, not in the document, holding the svg (and its
  // spoken label, on an mjx-speech)
  function asciimath2svgPromise(str) {
    str = String(str);
    return request(str).then(function (res) {
      // only MathJax's: a caller of this wants an svg
      var svg = (res && res.html == null) ? makeMath(res) : null;
      if (!svg) { throw new Error('math not rendered'); }
      var el = makeContainer(str);
      el.appendChild(svg);
      var speech = document.createElement('mjx-speech');
      speech.setAttribute('role', 'img');
      speech.setAttribute('aria-label', res.label || str);
      el.appendChild(speech);
      return el;
    });
  }

  api.connect = function (fn) {
    send = fn;
    flush();
  };
  api.receive = receive;
  window.imasMathShim = api;

  window.MathJax = {
    version: 'shim',
    startup: { promise: Promise.resolve(), output: { name: 'SVG' } },
    typesetPromise: function (nodes) { return typesetPromise(nodes, false); },
    typeset: function (nodes) { typesetPromise(nodes, true); },
    typesetClear: function () {},
    asciimath2svgPromise: asciimath2svgPromise
  };

  // what mathjaxconfig.js sets
  window.noMathRender = false;
  window.usingASCIIMath = true;
  window.AMnoMathML = true;
  window.MathJaxCompatible = true;
  window.mathRenderer = 'MathJax';

  window.rendermathnode = function (node, callback) {
    typesetPromise([node]).then(function () {
      if (typeof window.sendLTIresizemsg === 'function') { window.sendLTIresizemsg(); }
      if (typeof callback === 'function') { callback(); }
    });
  };
})();
