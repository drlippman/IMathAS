/*
  Builds the MathQuill equation editor palette layouts exposed via myMQeditor
  and registered with MQeditor.setConfig below.

  Structure:
    1. B              - Single catalog of reusable button definitions.
    2. Layout helpers - spacer(), btn(), key(), plain(), rowGroup(), makeTab().
    3. parseContext() - Parses data-mq / data-mq-vars / layoutstyle once.
    4. Section & tab builders - Compose each tab/group cleanly from context
       instead of cloning a monolithic layout and patching by array index.
 */
var myMQeditor = (function($) {
  var SVG_SQRT = '<svg preserveAspectRatio="none" viewBox="0 0 32 54"><path d="M0 33 L7 27 L12.5 47 L13 47 L30 0 L32 0 L13 54 L11 54 L4.5 31 L0 33"></path></svg>';

  var B = {
    // Core math structures & symbols
    frac:        { l: '\\frac{}{}', c: 't', w: '/', a: _('fraction'), pr: '<span class="mq-fraction mq-non-leaf"><span class="mq-numerator mq-empty"></span><span class="mq-denominator mq-empty"></span><span style="display:inline-block;width:0">&#8203;</span></span>' },
    fracN:       { l: '\\frac{n}{}', c: 't', w: '/', a: _('fraction'), pr: '<span class="mq-fraction mq-non-leaf"><span class="mq-numerator"><var>n</var></span><span class="mq-denominator mq-empty"></span><span style="display:inline-block;width:0">&#8203;</span></span>' },
    fracNew:     { l: '\\frac{}{}', c: 'c', w: '\\frac', a: _('new fraction'), pr: '<span class="mq-fraction mq-non-leaf"><span class="mq-numerator mq-empty"></span><span class="mq-denominator mq-empty"></span><span style="display:inline-block;width:0">&#8203;</span></span>' },
    exp:         { l: 'x^{}', c: 't', w: '^', a: _('exponent'), pr: '<var>x</var><span class="mq-supsub mq-non-leaf mq-sup-only"><span class="mq-sup mq-empty"></span></span>' },
    sub:         { l: 'x_{}', c: 't', w: '_', a: _('subscript'), pr: '<var>x</var><span class="mq-supsub mq-non-leaf"><span class="mq-sub mq-empty"></span></span>' },
    sqrt:        { l: '\\sqrt{}', c: 'c', w: 'sqrt', a: _('square root'), pr: '<span class="mq-non-leaf mq-sqrt-container"><span class="mq-scaled mq-sqrt-prefix">' + SVG_SQRT + '</span><span class="mq-non-leaf mq-sqrt-stem mq-empty"></span></span>' },
    nthroot:     { l: '\\sqrt[n]{}', c: 'c', w: 'nthroot', a: _('nth root'), pr: '<span class="mq-nthroot-container mq-non-leaf"><sup class="mq-nthroot mq-non-leaf"><var>n</var></sup><span class="mq-scaled mq-sqrt-container"><span class="mq-sqrt-prefix mq-scaled">' + SVG_SQRT + '</span><span class="mq-sqrt-stem mq-non-leaf mq-empty"></span></span></span>' },
    parens:      { l: '\\left(\\right)', c: 'i', w: '()', a: _('parentheses'), pr: '<span class="mq-non-leaf"><span class="mq-scaled mq-paren" style="transform: scale(1, 1.2);">(</span><span class="mq-non-leaf mq-empty"></span><span class="mq-scaled mq-paren" style="transform: scale(1, 1.2);">)</span></span>' },
    abs:         { l: '\\left|\\right|', c: 'i', w: '||', a: _('absolute value') },
    braces:      { l: '\\lbrace{\\rbrace}', c: 'i', w: ['\\left\\{', '\\right\\}'], a: _('braces') },
    vecBrackets: { l: '\\left\\langle\\right\\rangle', c: 'i', w: ['\\left\\langle', '\\right\\rangle'], a: _('vector brackets') },
    pi:          { l: '\\pi', a: _('pi'), pr: '<span class="mq-nonSymbola">π</span>' },
    inf:         { l: '\\infty', a: _('infinity'), pr: '<span>∞</span>' },
    negInf:      { l: '-\\infty', c: 'w', w: '-\\infty', a: _('negative infinity'), pr: '<span>−∞</span>' },
    dne:         { p: 'DNE', sm: 2 },
    pm:          { l: '\\pm', a: _('plus or minus'), pr: '<span class="mq-binary-operator">&plusmn;</span>' },
    degree:      { l: '\\degree', a: _('degrees') },

    // Navigation & editing
    up:    { b: '&uarr;', c: 'k', w: 'Up', a: _('move up') },
    down:  { b: '&darr;', c: 'k', w: 'Down', a: _('move down') },
    left:  { b: '&larr;', c: 'k', w: 'Left', a: _('move left') },
    right: { b: '&rarr;', c: 'k', w: 'Right', a: _('move right') },
    bksp:  { b: '&#x232B;', c: 'k', w: 'Backspace', a: _('backspace') },
    shift: { b: '&#8679;', c: 'shift', a: _('capitalize'), s: 1.5 },

    // Functions
    log:     { l: '\\log', c: 'f', op: 1, a: _('log') },
    ln:      { l: '\\ln', c: 'f', op: 1, a: _('natural log') },
    logBase: { l: '\\log_{}', c: 'f', a: _('log with base'), pr: '<var class="mq-operator-name">log</var><span class="mq-supsub mq-non-leaf"><span class="mq-sub mq-empty"></span></span>' },
    expE:    { l: 'e^{}', c: 't', w: 'e^', a: _('e to a power'), pr: '<var>e</var><span class="mq-supsub mq-non-leaf mq-sup-only"><span class="mq-sup mq-empty"></span></span>' },

    // Trig
    sin:  { l: '\\sin', c: 'f', op: 1, a: _('sine') },
    cos:  { l: '\\cos', c: 'f', op: 1, a: _('cosine') },
    tan:  { l: '\\tan', c: 'f', op: 1, a: _('tangent') },
    sec:  { l: '\\sec', c: 'f', op: 1, a: _('secant') },
    csc:  { l: '\\csc', c: 'f', op: 1, a: _('cosecant') },
    cot:  { l: '\\cot', c: 'f', op: 1, a: _('cotangent') },
    asin: { l: '\\sin^{-1}', c: 'f', a: _('arcsine'), pr: '<var class="mq-operator-name">sin</var><span class="mq-supsub mq-non-leaf mq-sup-only"><span class="mq-sup">−1</span></span>' },
    acos: { l: '\\cos^{-1}', c: 'f', a: _('arccosine'), pr: '<var class="mq-operator-name">cos</var><span class="mq-supsub mq-non-leaf mq-sup-only"><span class="mq-sup">−1</span></span>' },
    atan: { l: '\\tan^{-1}', c: 'f', a: _('arctangent'), pr: '<var class="mq-operator-name">tan</var><span class="mq-supsub mq-non-leaf mq-sup-only"><span class="mq-sup">−1</span></span>' },
    sinh: { l: '\\sinh', c: 'f', op: 1, a: _('hyperbolic sine') },
    cosh: { l: '\\cosh', c: 'f', op: 1, a: _('hyperbolic cosine') },
    tanh: { l: '\\tanh', c: 'f', op: 1, a: _('hyperbolic tangent') },

    // Inequalities
    lt:       { l: '\\lt', a: _('less than'), pr: '<span class="mq-binary-operator">&lt;</span>' },
    gt:       { l: '\\gt', a: _('greater than'), pr: '<span class="mq-binary-operator">&gt;</span>' },
    le:       { l: '\\le', a: _('less than or equal'), pr: '<span class="mq-binary-operator">&le;</span>' },
    ge:       { l: '\\ge', a: _('greater than or equal'), pr: '<span class="mq-binary-operator">&ge;</span>' },
    ne:       { l: '\\ne', a: _('not equal'), pr: '<span class="mq-binary-operator">&ne;</span>' },
    orWord:   { p: 'or', c: 'w', w: '\\text{ or }' },
    allReals: { p: 'all reals', c: 'w', w: '\\text{all reals}', sm: 2 },

    // Intervals
    intOO: { l: '\\left(\\right)', c: 'i', w: '()', a: _('left and right parentheses') },
    intCC: { l: '\\left[\\right]', c: 'i', w: '[]', a: _('left and right brackets') },
    intOC: { l: '\\left(\\right]', c: 'i', w: '(]', a: _('left parenthesis, right bracket') },
    intCO: { l: '\\left[\\right)', c: 'i', w: '[)', a: _('left bracket, right parenthesis') },
    cup:   { l: '\\cup', a: _('union'), pr: '<span class="mq-binary-operator">∪</span>' },

    // Matrices
    mat2x1: { p: '2×1', c: 'w', a: _('2 by 1 matrix'), w: '\\begin{bmatrix}\\\\\\end{bmatrix}' },
    mat2x2: { p: '2×2', c: 'w', a: _('2 by 2 matrix'), w: '\\begin{bmatrix}&\\\\&\\end{bmatrix}' },
    mat2x3: { p: '2×3', c: 'w', a: _('2 by 3 matrix'), w: '\\begin{bmatrix}&&\\\\&&\\end{bmatrix}' },
    mat3x1: { p: '3×1', c: 'w', a: _('3 by 1 matrix'), w: '\\begin{bmatrix}\\\\\\\\\\end{bmatrix}' },
    mat3x3: { p: '3×3', c: 'w', a: _('3 by 3 matrix'), w: '\\begin{bmatrix}&&\\\\&&\\\\&&\\end{bmatrix}' },
    mat3x4: { p: '3×4', c: 'w', a: _('3 by 4 matrix'), w: '\\begin{bmatrix}&&&\\\\&&&\\\\&&&\\end{bmatrix}' },
    addCol: { p: '+Col', c: 'm', a: _('add column'), w: 'addColumn' },
    delCol: { p: '-Col', c: 'm', a: _('delete column'), w: 'deleteColumn' },
    addRow: { p: '+Row', c: 'm', a: _('add row'), w: 'addRow' },
    delRow: { p: '-Row', c: 'm', a: _('delete row'), w: 'deleteRow' },

    // Logic
    vee:     { l: '\\vee', a: _('or'), pr: '<span class="mq-binary-operator">∨</span>' },
    wedge:   { l: '\\wedge', a: _('and'), pr: '<span class="mq-binary-operator">∧</span>' },
    oplus:   { l: '\\oplus', a: _('exclusive or'), pr: '<span class="mq-binary-operator">⊕</span>' },
    neg:     { l: '\\neg', a: _('negation'), pr: '¬' },
    tilde:   { b: '~', a: _('tilde') },
    implies: { l: '\\implies', a: _('implies'), pr: '<span class="mq-binary-operator">⇒</span>' },
    iff:     { l: '\\iff', a: _('if and only if'), pr: '<span class="mq-binary-operator">⇔</span>' },

    // Set expressions
    cap:        { l: '\\cap', a: _('intersection'), pr: '<span class="mq-binary-operator">∩</span>' },
    complement: { l: '\\^c', c: 'w', a: _('complement'), pr: '<span class="mq-non-leaf mq-empty mq-empty-box"></span><span class="mq-supsub mq-non-leaf mq-sup-only"><span class="mq-sub"><var>c</var></span></span>' },
    ominus:     { l: '\\ominus', a: _('symmetric difference'), pr: '<span class="mq-binary-operator">⊖</span>' },

    // Chemistry & arrows
    toArrow: { l: '\\to', a: _('arrow right'), pr: '<span class="mq-binary-operator">→</span>' },
    eqArrow: { l: '\\rightleftharpoons', a: _('arrow left and right'), pr: '<span class="mq-binary-operator">⇌</span>' },

    // Calculus
    integral: { l: '\\int', a: _('Integral'), pr: '<span>∫</span>' },
    defint:   { l: '\\defint', a: _('Definite Integral'), pr: '<span class="mq-int">∫</span><span class="mq-supsub mq-non-leaf mq-int-limits" style="vertical-align:4px;margin-left:1px;"><span class="mq-sup mq-empty" style="height:9px;width:5px;"></span><span class="mq-sub mq-empty" style="margin-top:4px;height:9px;width:5px;margin-left:-.25em"></span></span>' },
    sum:      { l: '\\sum', a: _('Summation'), pr: '<span>∑</span>' },
    partial:  { l: '\\partial', a: _('Partial'), pr: '<span>∂</span>' },
    nabla:    { l: '\\nabla', a: _('Nabla'), pr: '<span>∇</span>' },
    delta:    { l: '\\Delta', a: _('Delta'), pr: '<span>Δ</span>' },
    limit:    { l: '\\lim_{}', c: 'f', a: _('Limit'), pr: '<span>lim</span>' },
    prime:    { b: '\'', a: _('Prime'), r: '<span class="mq-math-mode">′</span>' },
    cross:    { l: '\\times', a: _('Cross times'), pr: '<span>×</span>' },
    norm:     { l: '\\left\\lVert\\right\\rVert', c: 'i', a: _('Norm'), w: ['\\left\\lVert', '\\right\\rVert'] }
  };

  // Layout primitives
  function spacer(s) {
    return { s: s === undefined ? 1 : s };
  }
  function btn(base, overrides) {
    return Object.assign({}, base, overrides);
  }
  function key(ch) {
    return { b: ch };
  }
  function plain(ch, a, s) {
    var o = { p: ch };
    if (a) { o.a = a; }
    if (s) { o.s = s; }
    return o;
  }

  // Builds a row-flowing button group; opts.pad fills any trailing partial row with a spacer
  function rowGroup(cols, items, opts) {
    var contents = items.filter(Boolean);
    if (opts && opts.pad) {
      var total = contents.reduce(function(acc, item) {
        return acc + (item.s || 1);
      }, 0);
      var rem = total % cols;
      if (rem > 1e-6 && cols - rem > 1e-6) {
        contents.push(spacer(cols - rem));
      }
    }
    return { flow: 'row', s: cols, contents: contents };
  }

  // Joins non-null sub-groups with standard 0.1 spacers into an enabled tab definition
  function makeTab(label, groups, opts) {
    var tabcontent = [];
    groups.filter(Boolean).forEach(function(g, idx) {
      if (idx > 0) {
        tabcontent.push(spacer(0.1));
      }
      tabcontent.push(g);
    });
    return Object.assign({ p: label, enabled: true, tabcontent: tabcontent }, opts);
  }

  // Parse question attributes & layout mode once into a normalized context object
  function parseContext(el, layoutstyle) {
    var baseid = el.id.substring(8);
    var textel = $('#' + baseid);
    //TODO: fix this - need to get from params
    var rawVars = textel.attr('data-mq-vars') || '';
    var vars = (rawVars === '') ? [] : rawVars.split(/,/);
    var fmt = textel.attr('data-mq') || '';
    var qtype = fmt.split(/,/)[0];
    var has = function(re) { return re.test(fmt); };

    var isNumfunc = (qtype === 'numfunc');
    var isDecimal = has(/\bdecimal/);// && !isNumfunc;
    var isFraction = has(/(fraction|mixednumber|fracordec)/);// && !isNumfunc;

    var mode = 'standard';
    if (qtype === 'chemeqn') {
      mode = 'chemeqn';
    } else if (has(/setexp/)) {
      mode = 'setexp';
    } else if (has(/logic/)) {
      mode = 'logic';
    } else if (isDecimal) {
      mode = 'decimal';
    } else if (isFraction) {
      mode = 'fraction';
    }

    return {
      isOSK: layoutstyle === 'OSK',
      layoutstyle: layoutstyle,
      qtype: qtype,
      vars: vars,
      mode: mode,

      fracOrDec:        has(/fracordec/),
      noDecimal:        has(/nodecimal/),
      allowComma:       has(/(list|set\b)/) || /(interval|string|ntuple)/.test(qtype),
      isEquation:       has(/equation/),
      needsPointParens: (qtype === 'calcntuple' && !has(/vector/)) || has(/point/),
      allowPlusMinus:   has(/allowplusminus/),
      inequality:       has(/inequality/),
      noTrig:           has(/notrig/),
      allowDegrees:     has(/allowdegrees/),
      isInterval:       /interval/.test(qtype),
      isMatrix:         (/matrix/.test(qtype) || has(/matrix/)) && !has(/matrixsized/),
      isSet:            has(/set\b/),
      isComplex:        /complex/.test(qtype),
      useJComplex:      has(/allowjcomplex/),
      isVector:         has(/vector/),
      isReaction:       has(/reaction/),
      isCalculus:       has(/calculus/),
      allowFuncsTrig:   !has(/(fraction|mixednumber|fracordec|\bdecimal|logic|setexp|chemeqn)/)
    };
  }

  // --- Basic tab section builders ---

  function buildInlineVarsGroup(varbtns) {
    if (!varbtns || varbtns.format !== 'basic') {
      return null;
    }
    return rowGroup(1, varbtns.btns);
  }

  function buildPrefixGroup(ctx) {
    if (ctx.isInterval || ctx.isMatrix) {
      return null;
    }
    if (ctx.isSet) {
      return rowGroup(1, [B.braces]);
    }
    if (ctx.isComplex) {
      return rowGroup(1, [{ b: ctx.useJComplex ? 'j' : 'i', v: 1 }]);
    }
    if (ctx.isVector) {
      return rowGroup(1, [B.vecBrackets]);
    }
    return null;
  }

  function buildPrimaryOpsGroup(ctx) {
    switch (ctx.mode) {
      case 'decimal':
        return ctx.isOSK
          ? rowGroup(1, [B.inf, B.dne])
          : rowGroup(3, [B.inf, B.dne, ctx.needsPointParens ? B.parens : null], { pad: true });

      case 'fraction':
        return ctx.isOSK
          ? rowGroup(1, [B.fracN, B.fracNew, B.inf, B.dne])
          : rowGroup(4, [B.fracN, B.fracNew, B.inf, B.dne, ctx.needsPointParens ? B.parens : null], { pad: true });

      case 'logic':
        return rowGroup(ctx.isOSK ? 2 : 4, [
          B.vee, B.wedge, B.oplus, B.parens,
          B.neg, B.tilde, B.implies, B.iff
        ]);

      case 'setexp':
        return rowGroup(ctx.isOSK ? 2 : 3, [
          B.cup, B.cap, B.complement, B.ominus, B.parens
        ]);

      case 'chemeqn':
        return rowGroup(ctx.isOSK ? 2 : 3, [
          B.sub,
          btn(B.exp, { a: _('superscript') }),
          B.parens,
          ctx.isReaction ? B.toArrow : null,
          ctx.isReaction ? B.eqArrow : null
        ]);

      default: // 'standard'
        return ctx.isOSK
          ? rowGroup(2, [B.parens, B.exp, B.pi, B.sqrt, B.sub, B.nthroot, B.dne, B.abs])
          : rowGroup(5, [B.frac, B.exp, B.sub, B.sqrt, B.nthroot, B.parens, B.abs, B.pi, B.inf, B.dne]);
    }
  }

  function buildNumpadGroup(ctx) {
    var simple = (ctx.mode === 'decimal' || ctx.mode === 'fraction');
    var decKey = (ctx.mode === 'fraction' && !ctx.fracOrDec) || (!simple && ctx.noDecimal)
      ? spacer(1) : key('.');
    var midKey = ctx.allowComma ? key(',')
      : (!simple && ctx.isEquation) ? key('=')
      : spacer(1);
    var bottomRight = !simple ? key('+')
      : ctx.needsPointParens ? B.parens
      : (ctx.mode === 'fraction' && ctx.isComplex) ? key('+')
      : spacer(1);

    return rowGroup(4, [
      key('7'), key('8'), key('9'), simple ? spacer(1) : B.frac,
      key('4'), key('5'), key('6'), simple ? spacer(1) : key('*'),
      key('1'), key('2'), key('3'), key('-'),
      key('0'), decKey,   midKey,   bottomRight
    ]);
  }

  function buildNavGroup(ctx) {
    if (ctx.isOSK) {
      return rowGroup(2, [
        spacer(0.5), B.up, spacer(0.5),
        B.left, B.right,
        spacer(0.5), B.down, spacer(0.5),
        btn(B.bksp, { s: 2 })
      ]);
    }
    return rowGroup(2, [
      B.up, B.down,
      B.left, B.right,
      btn(B.bksp, { s: 2 })
    ]);
  }

  // --- Tab builders ---

  function buildBasicTab(ctx, varbtns) {
    var label = ctx.mode === 'logic' ? 'Logic'
      : ctx.mode === 'setexp' ? 'Set Exp'
      : 'Basic';

    return makeTab(label, [
      buildInlineVarsGroup(varbtns),
      buildPrefixGroup(ctx),
      buildPrimaryOpsGroup(ctx),
      ctx.isOSK ? buildNumpadGroup(ctx) : null,
      buildNavGroup(ctx)
    ]);
  }

  function buildVarsTab(ctx, varbtns) {
    if (!varbtns || varbtns.format !== 'tab') {
      return null;
    }
    var label = (ctx.qtype === 'chemeqn') ? 'Atoms' : 'Vars';
    return makeTab(label, [rowGroup(varbtns.perrow, varbtns.btns, { pad: true })]);
  }

  function buildFuncsTab(ctx) {
    if (!ctx.allowFuncsTrig) {
      return null;
    }
    return makeTab('Funcs', [
      rowGroup(4, [B.log, B.ln, B.logBase, B.expE])
    ]);
  }

  function buildTrigTab(ctx) {
    if (!ctx.allowFuncsTrig || (ctx.noTrig && !ctx.allowDegrees)) {
      return null;
    }
    var items = ctx.noTrig ? [] : [
      B.sin, B.cos, B.tan, B.sec, B.csc, B.cot,
      B.asin, B.acos, B.atan, B.sinh, B.cosh, B.tanh
    ];
    items.push(B.pi, ctx.allowDegrees ? B.degree : null);
    return makeTab('Trig', [rowGroup(6, items, { pad: true })]);
  }

  function buildInequalityTab(ctx) {
    var show = ctx.inequality && (
      ctx.qtype === 'numfunc' || ctx.qtype === 'string' || ctx.isInterval
    );
    if (!show) {
      return null;
    }
    var items = [B.lt, B.gt, B.le, B.ge, B.ne];
    var cols = 5;
    if (ctx.qtype !== 'numfunc') {
      items.push(B.orWord, B.dne, B.allReals);
      cols = 4;
    }
    return makeTab(ctx.isOSK ? 'Ineq' : 'Inequality', [rowGroup(cols, items)]);
  }

  function buildIntervalTab(ctx) {
    if (!ctx.isInterval || ctx.inequality) {
      return null;
    }
    return makeTab('Interval', [
      rowGroup(4, [B.intOO, B.intCC, B.intOC, B.intCO, B.inf, B.negInf, B.cup], { pad: true })
    ]);
  }

  function buildMatrixTab(ctx) {
    if (ctx.isInterval || !ctx.isMatrix) {
      return null;
    }
    return makeTab('Matrix', [
      rowGroup(6, [
        B.mat2x1, B.mat2x2, B.mat2x3, B.mat3x1, B.mat3x3, B.mat3x4,
        B.addCol, B.delCol, B.addRow, B.delRow
      ])
    ], { sm: 1 });
  }

  function buildSymbolsTab(ctx) {
    return makeTab('=<%', [
      rowGroup(5, [
        plain('[', _('left bracket'), 0.5),
        plain(']', _('right bracket'), 0.5),
        plain('{', _('left brace'), 0.5),
        plain('}', _('right brace'), 0.5),
        plain('(', _('left parenthesis'), 0.5),
        plain(')', _('right parenthesis'), 0.5),
        B.vecBrackets,
        B.abs,
        plain('='), B.lt, B.gt, B.le, B.ge,
        plain('%', _('percent')),
        plain(',', _('comma')),
        B.inf,
        plain('!', _('exclamation point')),
        ctx.allowPlusMinus ? B.pm : plain('?', _('question mark'))
      ])
    ]);
  }

  function buildAlphaTab() {
    var letters = function(str) {
      return str.split('').map(function(ch) { return plain(ch); });
    };
    return makeTab('ABC', [
      rowGroup(10, [].concat(
        letters('qwertyuiop'),
        [spacer(0.5)], letters('asdfghjkl'), [spacer(0.5)],
        [B.shift], letters('zxcvbnm'), [btn(B.bksp, { s: 1.5 })],
        [
          plain('%', _('percent')),
          plain(',', _('comma')),
          { p: 'Space', s: 5, c: 't', w: ' ' },
          plain('.'),
          B.left,
          B.right
        ]
      ))
    ]);
  }

  // Reserved for future use
  function buildCalcTab(ctx) {
    if (!ctx.isCalculus) {
      return null;
    }
    return makeTab('∫', [
      rowGroup(6, [
        B.integral, B.defint, B.sum, B.partial, B.nabla, B.delta, B.limit,
        B.toArrow, B.prime, B.cross, B.norm, B.vecBrackets
      ])
    ], { a: _('Calculus') });
  }

  function getLayout(el, layoutstyle) {
    var ctx = parseContext(el, layoutstyle);
    var varbtns = ctx.vars.length > 0 ? getVarsButtons(ctx.vars, layoutstyle) : null;

    var tabs = [
      buildBasicTab(ctx, varbtns),
      buildVarsTab(ctx, varbtns),
      buildFuncsTab(ctx),
      buildTrigTab(ctx),
      buildInequalityTab(ctx),
      buildIntervalTab(ctx),
      buildMatrixTab(ctx),
      buildCalcTab(ctx),
      ctx.isOSK ? buildSymbolsTab(ctx) : null,
      ctx.isOSK ? buildAlphaTab() : null
    ].filter(Boolean);

    return { tabs: tabs };
  }

  var mqGreekReStr = 'varepsilon|vartheta|epsilon|upsilon|lambda|varphi|omega|theta|alpha|gamma|delta|sigma|Delta|Gamma|Lambda|Omega|Sigma|Theta|beta|epsi|iota|kappa|zeta|chi|eta|phi|psi|rho|tau|Phi|Psi|mu|nu|pi|xi|Pi|Xi';
  var mqGreekExactRe = new RegExp('^(?:' + mqGreekReStr + ')$');
  var mqGreekWordRe = new RegExp('(?<![a-zA-Z])(?:' + mqGreekReStr + ')(?![a-zA-Z])', 'g');

  function getVarsButtons(vars, layoutstyle) {
    var maxlen = 1;
    var btns = [];
    var maxbasic = (layoutstyle === 'OSK' ? 4 : 2);
    for (var i = 0; i < vars.length; i++) {
      var orig = vars[i];
      if (orig.length === 1) {
        btns.push({ b: orig, c: 'w', v: 1 });
        continue;
      }
      var visLen = orig
        .replace(/(?<![a-zA-Z])(hat|bar|vec|tilde|dot|ddot)\(/g, '(')
        .replace(mqGreekWordRe, 'x')
        .replace(/[()_' ]/g, '').length;
      if (visLen > maxlen) {
        maxlen = visLen;
      }
      // Quote non-Greek multi-char words as AsciiMath text, then convert via AMtoMQ
      var am = orig
        .replace(/_\(([a-zA-Z0-9]+|(?:hat|bar|vec|tilde|dot|ddot)\([^()]+\))\)/g, '_$1')
        .replace(/(?<![a-zA-Z])(hat|bar|vec|tilde|dot|ddot)\(|([a-zA-Z0-9]{2,})/g, function(m, acc, w) {
          if (acc) { return m; }
          return (/^\d+$/.test(w) || mqGreekExactRe.test(w)) ? w : '"' + w + '"';
        });
      var labelTex = AMtoMQ(am, undefined, true);
      // For write value, unwrap \text{...} so MathQuill autoOperatorNames handles upright math mode
      var writeTex = labelTex.replace(/\\text\{([^}]*)\}/g, '$1');
      btns.push({ l: labelTex, w: writeTex, c: 'w', r: 1 });
    }
    var perrow = Math.min(8, Math.max(4, Math.ceil(vars.length / 4)));
    return {
      format: (vars.length <= maxbasic && maxlen < 4) ? 'basic' : 'tab',
      btns: btns,
      perrow: perrow
    };
  }

  function onShow(mqel, layoutstyle, rebuild) {
    if (rebuild && layoutstyle === 'under') {
      var baseid = mqel.id.substring(8);
      var textel = $('#'+baseid);
      if (textel[0].hasAttribute("data-entrytip")) {
        var tabpanel = $("#mqeditor .mqed-tabpanel").first();
        var lastdiv = tabpanel.children("div").last();
        var tipwidth = lastdiv.position().left - 12;
        var tiptext = textel.attr("data-entrytip");
        var tipdiv = document.createElement("div");
        $(tipdiv).html(entryTipToHtml(tiptext));
        if (textel[0].hasAttribute("aria-describedby")) {
          var fulltipRef = textel[0].getAttribute("aria-describedby");
          if (document.getElementById(fulltipRef).textContent != tiptext) {
            var morelink = $("<a>", {
              href: "#",
              text: _("[more..]"),
            }).on('click touchstart', function(e) {
              e.preventDefault();
              $(e.target).parent().html($("#"+fulltipRef).html());
              return false;
            });
            $(tipdiv).append(" ").append(morelink);
          }
        }
        tabpanel.parent().css("height", "auto").append($("<div>", {
          width: tipwidth,
          class: "mqed-tipholder"
        }).append(tipdiv));
      }
    } else if (rebuild && layoutstyle === 'OSK') {
      var baseid = mqel.id.substring(8);
      var textel = $('#'+baseid);
      if (textel[0].hasAttribute("data-entrytip")) {
        var ref = baseid.substr(2).split(/-/)[0];
        reshrinkeh(mqel.id);
        showehdd(mqel.id, textel[0].getAttribute("data-entrytip"), ref);
      }
    }
  }

  function onBlur() {
    hideeh();
  }
  function onResize(el, layoutstyle) {
    if (layoutstyle === 'OSK') {
        updateehpos();
    }
  }

  function onTab(tabbtn, layoutstyle, tabid) {
    if (layoutstyle === 'under') {
      if (tabid.match(/mqeditor-0-tabpanel/)) {
        $(".mqed-tipholder").show();
      } else {
        $(".mqed-tipholder").hide();
      }
    }
  }

  return {
    getLayout: getLayout,
    onShow: onShow,
    onBlur: onBlur,
    onResize: onResize,
    onTab: onTab
  }
})(jQuery);


/*
  This code initializes everything
 */
// Tell the editor to use our functions above to generate layout
MQeditor.setConfig({
  getLayout: myMQeditor.getLayout,
  onShow: myMQeditor.onShow,
  onBlur: myMQeditor.onBlur,
  onResize: myMQeditor.onResize,
  onTab: myMQeditor.onTab,
  toMQ: AMtoMQ,
  fromMQ: MQtoAM,
  onEdit: imathasAssess.syntaxCheckMQ,
  onEnter: imathasAssess.handleMQenter
});

// set the default MathQuill config.
var MQ = MathQuill.getInterface(MathQuill.getInterface.MAX);
MQ.config({
  spaceBehavesLikeTab: true,
  leftRightIntoCmdGoes: 'up',
  supSubsRequireOperand: true,
  charsThatBreakOutOfSupSub: '=<>',
  charsThatBreakOutOfSupSubVar: "+-(",
  charsThatBreakOutOfSupSubOp: "+-(",
  restrictMismatchedBrackets: true,
  autoCommands: 'pi theta root sqrt ^oo degree',
  autoParenOperators: true,
  addCommands: {'oo': ['VanillaSymbol', '\\infty ', '&infin;'], 
                'xor': ['VanillaSymbol', '\\oplus ', '&oplus;'], 
                'uu': ['VanillaSymbol', '\\cup ', '&cup;'], 
                'nn': ['VanillaSymbol', '\\cap ', '&cap;'],
                'rightleftharpoons': ['BinaryOperator', '\\rightleftharpoons ', '&rlhar;']}
});
