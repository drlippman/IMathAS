// IMathAS: MathJax stand-in for math display "Image".
//
// With images there's no MathJax, but libraries that typeset math with it,
// like JSXGraph for labels with useMathJax, call MathJax.typeset([node]).
// This renders the AsciiMath in the node as images instead, with
// ASCIIMathTeXImg.js (AMparseMath, which points them at AMTcgiloc), so load
// that first. The server-side math filter (filter/filter.php) leaves the math
// in scripts alone, for this to render once it's on the page.
//
// JSXGraph typesets a label each time it changes: for every position as a
// point or slider is dragged. Each image is a request to the server, so
// typeset waits until a node has stopped changing for a moment before
// rendering it, and it shows the AsciiMath until then. typesetPromise
// renders right away.
//
// Loaded by header.php and assessment/header.php for math display "Image",
// and by assess2/jsxframe.php (math=img). Does nothing if MathJax, or another
// stand-in, is already there.
(function () {
  'use strict';
  if (typeof window.MathJax !== 'undefined' || typeof window.AMparseMath !== 'function') {
    return;
  }

  var delay = 400;  // ms a node must go unchanged before it's rendered
  // as MathJax's skipHtmlTags, and ignoreHtmlClass from mathjaxconfig.js
  var skipTags = /^(script|noscript|style|textarea|pre|code|math|svg|select|option)$/i;
  var ignoreClass = /(^|\s)skipmathrender(\s|$)/;
  var timers = new WeakMap();  // node -> pending typeset timer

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

  function skipped(el) {
    return skipTags.test(el.nodeName) || ignoreClass.test(el.getAttribute('class') || '');
  }

  // text nodes under root that may hold math
  function findText(root) {
    var found = [];
    if (skipped(root)) { return found; }
    var walker = document.createTreeWalker(root, NodeFilter.SHOW_ELEMENT | NodeFilter.SHOW_TEXT, {
      acceptNode: function (n) {
        if (n.nodeType === 1) {
          return skipped(n) ? NodeFilter.FILTER_REJECT : NodeFilter.FILTER_SKIP;
        }
        return (n.nodeValue.indexOf('`') !== -1) ? NodeFilter.FILTER_ACCEPT : NodeFilter.FILTER_SKIP;
      }
    });
    while (walker.nextNode()) { found.push(walker.currentNode); }
    return found;
  }

  // replace each `...` in a text node with its image; imgs gets the images
  function splitText(textNode, imgs) {
    var text = textNode.nodeValue;
    var re = /`([^`]*)`/g;
    var frag = null, last = 0, m;
    while ((m = re.exec(text)) !== null) {
      frag = frag || document.createDocumentFragment();
      if (m.index > last) {
        frag.appendChild(document.createTextNode(text.substring(last, m.index)));
      }
      var el;
      try {
        el = window.AMparseMath(m[1]);
      } catch (e) {
        el = document.createTextNode(m[0]);
      }
      var img = (el.nodeType === 1) ? el.querySelector('img') : null;
      if (img) {
        img.alt = m[1];
        imgs.push(img);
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

  // JSXGraph measured the label when it set its text: measure it again
  function resized(node) {
    var JXG = window.JXG;
    if (!JXG || !JXG.boards) { return; }
    for (var id in JXG.boards) {
      var objs = JXG.boards[id].objectsList || [];
      for (var i = 0; i < objs.length; i++) {
        if (objs[i].rendNode === node && typeof objs[i].updateSize === 'function') {
          try { objs[i].updateSize(); } catch (e) {}
        }
      }
    }
  }

  // resolves once the node's images have loaded (or failed to)
  function render(root) {
    var imgs = [];
    findText(root).forEach(function (t) { splitText(t, imgs); });
    if (imgs.length === 0) { return Promise.resolve(); }
    return Promise.all(imgs.map(function (img) {
      if (img.complete) { return null; }
      return new Promise(function (resolve) {
        img.addEventListener('load', resolve);
        img.addEventListener('error', resolve);
      });
    })).then(function () { resized(root); });
  }

  function typesetPromise(nodes) {
    return Promise.all(toElements(nodes).map(function (el) {
      clearTimeout(timers.get(el));
      timers.delete(el);
      return render(el);
    })).then(function () {});
  }

  function typeset(nodes) {
    toElements(nodes).forEach(function (el) {
      clearTimeout(timers.get(el));
      timers.set(el, setTimeout(function () {
        timers.delete(el);
        if (el.isConnected) { render(el); }
      }, delay));
    });
  }

  window.MathJax = {
    typeset: typeset,
    typesetPromise: typesetPromise,
    typesetClear: function () {}
  };
})();
