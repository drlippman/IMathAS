/*
  Equation Editor palette tool for MathQuill
  (c) David Lippman 2019
  Mozilla Public License, v. 2.0: http://mozilla.org/MPL/2.0/

  You can toggle a plain input field into a MathQuill field with attached
  editor using toggleMQ.  Alternatively if you already have an MathQuill
  mathfield, you can attach the editor using attachEditor.  If pre-creating
  mathfields, make sure you use substituteTextarea if your layoutstyle is 'OSK'

  To get anything to display, you'll need to first call setConfig with a config
  object defining either layout (an array describing the layout) or
  getLayout, a function that returns a layout array.

 */

var MQeditor = (function($) {
  var config = {
    layoutstyle: 'auto',
    layout: []
  };
  var MQconfig = {};
  var initialized = false;
  var curMQfield = null;
  var blurTimer = null;
  var keyRepeatInterval = null;
  var srHintCleared = false;
  var statusTimer = null;
  var MQ = MathQuill.getInterface(MathQuill.getInterface.MAX);
  var greekletters = [
    'alpha','beta','chi','delta','epsilon','varepsilon','eta','gamma',
    'iota','kappa','lambda','mu','nu','omega','phi','varphi','pi','psi','rho',
    'sigma','tau','theta','vartheta','upsilon','xi','zeta',
    'Delta','Gamma','Lambda','Omega','Phi','Pi','Psi','Sigma','Theta','Xi'
  ];
  var greekletterSet = {};
  for (var gi = 0; gi < greekletters.length; gi++) {
    greekletterSet[greekletters[gi]] = true;
  }

  /*
    Config object for MQeditor
    layoutstyle:
      "under" for on-focus floating under entry box,
      "OSK" for on-focus fixed-position on-screen-keyboard
    layout: array that defines the palette buttons
    getLayout: a function that returns a layout. Gets passed the MQ element.
    getLayoutstyle: a function that returns a value for layoutstyle.
    onShow: a callback for when editor is shown. Gets passed the MQ element.
    onDisable: optional callback for disabling MQ globally (e.g. assess2 store).
    toMQ:  function to convert text to MQ latex
    fromMQ: function to convert MQ latex to input
    remote: for a page in an iframe whose palette is shown by the parent page
      (the question sandbox; see javascript/qsandboxframe.js). Instead of
      building a palette, the editor calls remote.show(mqel) on focus,
      remote.position(mqel) when the field moves or changes, remote.blur()
      when it loses focus, remote.focusPalette() for Alt+Down, and
      remote.disable() for Alt+Shift+E. The parent sends palette actions back
      with remoteCmd, focusField and blurField.
   */
  function setConfig(newconfig) {
    for (var i in newconfig) {
      config[i] = newconfig[i];
    }
  }

  function inIframe () {
    try {
        return window.self !== window.top;
    } catch (e) {
        return true;
    }
  }

  function makeMQconfig(el) {
    var calcformat = el.getAttribute("data-mq") || '';
    var thisMQconfig = {
      spaceBehavesLikeTab: true,
      leftRightIntoCmdGoes: 'up',
      supSubsRequireOperand: true,
      charsThatBreakOutOfSupSub: '=<>',
      charsThatBreakOutOfSupSubVar: "+-(",
      charsThatBreakOutOfSupSubOp: "+-(",
      restrictMismatchedBrackets: true,
      interpretTildeAsSim: true,
      handlers: {
        edit: onMQedit,
        enter: onMQenter
      }
    };
    if (calcformat.match(/chem/)) {
        thisMQconfig.charsThatBreakOutOfSupSubVar = '';
        thisMQconfig.charsThatBreakOutOfSupSubOp = '';
        thisMQconfig.autoSubscriptNumerals = true;
        thisMQconfig.autoSubscriptBrackets = true;
    }
    if (calcformat.match(/(list|ntuple)/)) {
        thisMQconfig.charsThatBreakOutOfSupSub = '=<>,';
    }
    if (calcformat.match(/allowplusminus/)) {
        thisMQconfig.quickPlusMinus = true;
    }
    if (calcformat.match(/ntuple|interval|string/)) {
      thisMQconfig.listCharReturnsTo = [',', 'bracket'];
    } else if (calcformat.match(/list/)) {
      thisMQconfig.listCharReturnsTo = [',', 'baseline'];
    }

    thisMQconfig.autoOperatorNames = thisMQconfig.autoParenOperators = 
        'ln log abs exp sin cos tan arcsinh arccosh arctanh arcsech arccsch arccoth argsinh argcosh argtanh argsech argcsch argcoth arsinh arcosh artanh arsech arcsch arcoth arcsin arccos arctan sec csc cot arcsec arccsc arccot sinh cosh sech csch tanh coth';
    thisMQconfig.autoCommands = 'pi theta root sqrt ^oo degree';
    thisMQconfig.autoOperatorNames += ' lim';
    if (calcformat.match(/logic/)) {
        thisMQconfig.autoCommands += ' neg xor or and implies iff';
    }
    if (calcformat.match(/setexp/)) {
        thisMQconfig.autoCommands += ' nn xor uu ominus cap cup oplus';
    }
    var vars = el.getAttribute("data-mq-vars") || '';
    if (vars != '') {
        vars = vars.split(/,/);
        var autoCmdSet = {};
        thisMQconfig.autoCommands.split(' ').forEach(function(c) { autoCmdSet[c] = true; });
        var autoOpSet = {};
        thisMQconfig.autoOperatorNames.split(' ').forEach(function(c) { autoOpSet[c] = true; });
        var addAutoCmd = function(cmd) {
            if (!autoCmdSet[cmd]) {
                thisMQconfig.autoCommands += ' ' + cmd;
                autoCmdSet[cmd] = true;
            }
        };
        var addAutoOp = function(op) {
            if (!autoOpSet[op]) {
                thisMQconfig.autoOperatorNames += ' ' + op;
                autoOpSet[op] = true;
            }
        };
        var accentRe = /(?<![a-zA-Z])(hat|bar|vec|tilde|dot|ddot)\(/g;
        var wordRe = /[a-zA-Z]{2,}/g;
        for (var i = 0; i < vars.length; i++) {
            var v = vars[i];
            var m;
            accentRe.lastIndex = 0;
            while ((m = accentRe.exec(v)) !== null) {
                addAutoCmd(m[1]);
            }
            // Strip accent names before scanning words so accent commands aren't added as operator names
            var stripped = v.replace(/(?<![a-zA-Z])(hat|bar|vec|tilde|dot|ddot)\(/g, '(');
            wordRe.lastIndex = 0;
            while ((m = wordRe.exec(stripped)) !== null) {
                var w = m[0];
                if (w === 'epsi') {
                    addAutoCmd('epsilon');
                } else if (greekletterSet[w]) {
                    addAutoCmd(w);
                } else {
                    addAutoOp(w);
                }
            }
        }
    }
    if (config.hasOwnProperty("getLayoutstyle")) {
      config.curlayoutstyle = config.getLayoutstyle();
    } else if (config.layoutstyle == 'auto') {
      config.curlayoutstyle = getLayoutstyle();
    } else {
      config.curlayoutstyle = config.layoutstyle;
    }
    if (config.curlayoutstyle == 'OSK') {
      thisMQconfig.substituteTextarea = function () {
        if (isOldiOS()) { 
          var s = document.createElement('span');
          s.setAttribute('tabindex', 0);
          s.setAttribute('role', 'textbox')
        } else {
          var s = document.createElement('textarea');
          s.setAttribute('tabindex', 0);
          s.setAttribute('inputmode', 'none');
        }
        return s;
      };
      //thisMQconfig.keyboardPassthrough = true;
    }
    return thisMQconfig;
  }

  /*
    Toggles the given input field to/from a MathQuill field
    and attaches the editor to the field
    el: the input field node or id of input. Must have a unique id
    state: (optional) true to toggle to MQ; false to regular input
   */
  function toggleMQ(el, state, nofocus) {
    if (typeof el == 'string') {
      el = document.getElementById(el);
    }
    var newstate = (typeof state == 'boolean') ? state : (el.type != 'hidden');
    var textId = el.id;
    var calcformat = el.getAttribute("data-mq") || '';

    if (newstate === true) { // enable MQ
      var initval = $(el).attr("type","hidden").val();
      if (config.hasOwnProperty('toMQ')) { // convert format if needed
        initval = config.toMQ(initval, textId);
      }
      var mqfield = $("#mqinput-"+textId);
      if (mqfield.length == 0) {  // no existing MQ input
        var span = $("<span/>", {
          id: "mqinput-"+textId,
          class: "mathquill-math-field",
          text: initval 
        });
        var m;
        if ((m = el.className.match(/(ansred|ansyel|ansgrn|ansorg)/)) !== null) {
          span.addClass(m[0]);
        }
        if (calcformat.match(/chem/)) {
          span.addClass("mq-chem");
        }
        if (typeof el.style.width === 'string' && el.style.width.match(/[\d\.]+\s*\w{2,3}/)) {
          span.css("min-width", el.style.width.replace(/([\d\.]+)\s*(\w{2,3})/, function (m,n,u) {
            return (n/1.15) + u;
          }));
        } else {
          var size = (el.hasAttribute("size") ? (el.size > 3 ? el.size/1.8 : el.size) : 10);
          span.css("min-width", size + "em");
        } 
        span.insertAfter(el);

        var thisMQconfig = makeMQconfig(el);

        if (el.disabled) {
          mqfield = MQ.StaticMath(span[0]);
          span.addClass("disabled");
        } else {
          mqfield = MQ.MathField(span[0], thisMQconfig);
          mqfield.setAriaLabel(el.getAttribute("aria-label"));
          if (el.hasAttribute('aria-describedby')) {
            $(span).find(".mq-textarea > [tabindex=0]").attr('aria-describedby', el.getAttribute("aria-describedby"));
          }
          attachEditor(span);
          $(span).find(".mq-textarea > [tabindex=0]").on('keydown.mqed', function(e) {
            if (e.ctrlKey && e.key === "z") {
              e.preventDefault();
              onMQundo(mqfield);
            } else if (e.ctrlKey && e.key === "y") {
              e.preventDefault();
              onMQredo(mqfield);
            }
          });
          // history: array with index pointer. _suppressHistory prevents recording while performing undo/redo
          mqfield.data.history = [initval];
          mqfield.data.historyIndex = 0;
          mqfield.data._suppressHistory = false;
          // if original input has input changed programmatically and change
          // event triggered, update mathquill.
          $(el).on('change.mqed', function(e, fromblur) {
            if (!fromblur) {
              var val = el.value;
              if (config.hasOwnProperty('toMQ')) {
                val = config.toMQ(val, el.id);
              }
              mqfield.latex(val);
            }
          });
        }

      } else { // has existing MQ input
        mqfield.show();
  			mqfield = MQ(mqfield[0]).latex(initval);
        mqfield.data.history = [initval];
        mqfield.data.historyIndex = 0;
        mqfield.data._suppressHistory = false;
      }
      if (nofocus !== true) {
        mqfield.focus();
      }
    } else { // disable MQ
      $(el).attr("type","text").off('change.mqed');
      if (nofocus !== true) {
        $(el).focus();
      }
      $("#mqinput-"+textId).hide();
    }

  }

  /*
    Toggles all inputs matching the selector to/from a MathQuill field
    state: (optional) true to toggle to MQ; false to regular input
   */
  function toggleMQAll(selector, state) {
    var newstate = (typeof state === 'boolean') ? state : null;
    $(selector).not('.qsb-mirrors input').each(function(i,el) {
      toggleMQ(el, newstate, true);
    });
  }

  function ensureSrHint() {
    var el = document.getElementById('mq-sr-hint');
    if (!el) {
      el = document.createElement('span');
      el.id = 'mq-sr-hint';
      el.className = 'hidden';
      el.hidden = true;
      el.textContent = _('The equation editor is not recommended for screen readers. Press Alt+Shift+E to disable the editor.');
      document.body.appendChild(el);
    }
    return el.id;
  }

  function clearSrHint() {
    if (srHintCleared) {
      return;
    }
    srHintCleared = true;
    var el = document.getElementById('mq-sr-hint');
    if (el) {
      el.textContent = '';
    }
    $('.mq-textarea > [tabindex=0]').each(function(i, ta) {
      var desc = (ta.getAttribute('aria-describedby') || '').split(/\s+/).filter(function(tok) {
        return tok && tok !== 'mq-sr-hint';
      });
      if (desc.length > 0) {
        ta.setAttribute('aria-describedby', desc.join(' '));
      } else {
        ta.removeAttribute('aria-describedby');
      }
    });
  }

  function announceStatus(msg, delay) {
    clearTimeout(statusTimer);
    var el = document.getElementById('statusmsg');
    var created = false;
    if (!el) {
      el = document.createElement('span');
      el.id = 'statusmsg';
      el.className = 'sr-only';
      el.setAttribute('aria-live', 'polite');
      el.setAttribute('aria-atomic', 'true');
      document.body.appendChild(el);
      created = true;
    }
    var wait = (typeof delay === 'number') ? delay : (created ? 50 : 0);
    if (el.textContent === msg) {
      el.textContent = '';
      wait = Math.max(wait, 50);
    }
    if (wait > 0) {
      statusTimer = setTimeout(function() {
        el.textContent = msg;
      }, wait);
    } else {
      el.textContent = msg;
    }
  }

  function isDisableShortcut(e) {
    if (!e.altKey || !e.shiftKey || e.ctrlKey || e.metaKey) {
      return false;
    }
    var k = e.key || '';
    if (/^[a-z]$/i.test(k)) {
      return k.toLowerCase() === 'e';
    }
    return e.code === 'KeyE';
  }

  function disableLocally(scope, inputId) {
    if (scope && scope.length > 0) {
      scope.find('input[type=button][id^=pbtn],button[id^=pbtn]').show().trigger('click');
      toggleMQAll(scope.find('input[data-mq]'), false);
      if (typeof window.imathasAssess === 'object' && typeof window.imathasAssess.toggleMQfillins === 'function') {
        window.imathasAssess.toggleMQfillins(false, scope[0]);
      }
    } else if (inputId) {
      var inputEl = document.getElementById(inputId);
      if (inputEl) {
        toggleMQ(inputEl, false, true);
      }
    }
  }

  function disableFromField(mqNode) {
    if (!mqNode) {
      return;
    }
    clearSrHint();
    var inputId = (mqNode.id || '').replace(/^(?:mqinput-|mqinner-)/, '');
    var isRemoteField = (curMQfield && typeof curMQfield.remote === 'function' && curMQfield.el() === mqNode);
    if (isRemoteField) {
      var remoteField = curMQfield;
      resetEditor();
      if (typeof remoteField.disable === 'function') {
        remoteField.disable();
      }
      if (typeof config.onDisable === 'function') {
        config.onDisable(inputId);
      }
      return;
    }
    resetEditor();
    if (config.remote) {
      var qwrap = $(mqNode).closest('.questionwrap, [id^=questionwrap]');
      disableLocally(qwrap.length > 0 ? qwrap : $(document.body), inputId);
      if (typeof config.remote.disable === 'function') {
        config.remote.disable();
      }
    } else if (typeof config.onDisable === 'function') {
      config.onDisable(inputId);
    } else {
      var scope = $(mqNode).closest('.questionwrap, [id^=questionwrap]');
      disableLocally(scope, inputId);
    }
    if (inputId) {
      var target = document.getElementById(inputId);
      if (target && !target.disabled && target.type !== 'hidden') {
        target.focus();
      }
    }
    announceStatus(_('Equation editor disabled.'), 200);
  }

  function triggerDisable() {
    resetEditor();
    if (typeof config.onDisable === 'function') {
      config.onDisable();
    }
  }

  /*
    Sets onfocus/onblur listeners to show/hide the editor on focus/blur
    call with the MQ node
   */
  function attachEditor(mqel) {
    // set up editor to display on focus
    var ta = $(mqel).find(".mq-textarea > [tabindex=0]");
    if (!srHintCleared) {
      var hintId = ensureSrHint();
      var desc = (ta.attr('aria-describedby') || '').split(/\s+/).filter(Boolean);
      if (desc.indexOf(hintId) === -1) {
        desc.unshift(hintId);
        ta.attr('aria-describedby', desc.join(' '));
      }
    }
    ta
      .attr('aria-keyshortcuts', 'Alt+ArrowDown Alt+Shift+E')
      .off('keydown.mqeditorpalette')
      .on('keydown.mqeditorpalette', function(e) {
        // Alt+Down moves focus from the entry box into the palette
        if (e.altKey && !e.ctrlKey && !e.metaKey && e.key === 'ArrowDown') {
          if (focusPalette()) {
            e.preventDefault();
            e.stopPropagation();
          }
        } else if (isDisableShortcut(e)) {
          e.preventDefault();
          e.stopPropagation();
          disableFromField($(mqel)[0]);
        }
      })
      .on('focus.mqeditor', showEditor)
      .on('blur.mqeditor', function(e) {
        clearSrHint();
        if (e.relatedTarget && $(e.relatedTarget).closest("#mqeditor").length > 0) {
          // do not hide editor if focus moved inside editor
          return;
        }
        blurTimer = setTimeout(hideEditor, 100);
        var mf = MQ.MathField(mqel[0]);
        if (mf && mf.data.history) {
          mf.data.history = [mf.data.history[mf.data.historyIndex]];
          mf.data.historyIndex = 0;
        }
        if (config.hasOwnProperty('onBlur')) {
            config.onBlur();
        }
      });
    $(mqel).on('click.mqeditor', checkRadioIfLabel);
  }

  function checkRadioIfLabel(e) {
    // hack to handle MQ entries inside radio button labels
    var p = $(e.target).closest("label");
    if (p.length > 0) {
      if (p.attr("for") !== 'undefined') {
        $("#" + p.attr("for")).prop("checked",true);
      }
      if (e.stopPropagation) {
        e.stopPropagation();
        return false;
      }
    }
  }

  /*
    Display the editor, rebuilding the panel if needed
   */
  function showEditor(event) {
    var mqel = $(event.target).closest(".mq-editable-field");
    if (config.remote) {
      showForRemote(mqel);
    } else {
      showEditorFor(mqel, null);
    }
  }

  /*
    In a frame with a remote palette: the parent page shows the palette
   */
  function showForRemote(mqel) {
    clearTimeout(blurTimer);
    if (mqel.length == 0) {
      return;
    }
    if (curMQfield !== null && curMQfield.el() != mqel[0]) {
      $("#"+curMQfield.el().id.substring(8)).trigger('change', true).triggerHandler('blur');
    }
    curMQfield = MQ.MathField(mqel[0]);
    $("#"+mqel[0].id.substring(8)).triggerHandler('focus');
    config.remote.show(mqel[0]);
    $(document).trigger('mqeditor:show');
  }

  /*
    Display the editor for mqel. field is the MathField to act on, or null
    for mqel's own; it can also be a stand-in for a field in a frame (see
    showRemote).
   */
  function showEditorFor(mqel, field) {
    clearTimeout(blurTimer);
    if (initialized === false) {
      // first time through: inject the mqeditor div
      $("body").append($("<div/>", {
        id:"mqeditor",
        class:"mqeditor",
        role:"application",
        "aria-label":"Equation editor palette"
      }));
      // prevent clicks in editor from triggering blur in MQ field
      $("#mqeditor").on("mousedown touchstart", function(evt) {evt.preventDefault();});
      initialized = true;
    }
    // update layoutStyle if needed
    var lastlayoutstyle = config.curlayoutstyle;
    if (config.hasOwnProperty("getLayoutstyle")) {
      config.curlayoutstyle = config.getLayoutstyle();
    } else if (config.layoutstyle == 'auto') {
      config.curlayoutstyle = getLayoutstyle();
    } else {
      config.curlayoutstyle = config.layoutstyle;
    }
    if (config.curlayoutstyle === 'OSK') {
      if (!inIframe()) {
        $("#mqeditor").addClass("fixedbottom").removeClass("iframeosk");
      } else {
        $("#mqeditor").addClass("iframeosk").removeClass("fixedbottom"); 
      }
      if (!document.getElementById("mqe-fb-spacer")) {
        var div = document.createElement("div");
        div.style.height = "200px";
        div.id = "mqe-fb-spacer";
        $("body").append(div);
      }
    } else {
      $("#mqeditor").removeClass("fixedbottom iframeosk");
    }
    $("#mqeditor").toggleClass('mq-chem',$(mqel).hasClass("mq-chem"));

    var rebuild = false;
    // see if the field has changed
    if (curMQfield === null || mqel[0] != curMQfield.el() ||
      lastlayoutstyle !== config.curlayoutstyle
    ) {
      rebuild = true;
      // trigger change on last field
      if (curMQfield !== null) {
        $("#"+curMQfield.el().id.substring(8)).trigger('change', true).triggerHandler('blur');
      }

      // new field; need to build the panel
      // update the layout based on the element
      if (config.hasOwnProperty("getLayout")) {
        config.layout = config.getLayout(mqel[0], config.curlayoutstyle);
      }
      // empty existing
      $("#mqeditor").empty().show();
      // build new panel
      if (config.layout.tabs) {
        buildTabPanel(document.getElementById("mqeditor"), config.layout, "mqeditor");
      } else {
        buildPanel(document.getElementById("mqeditor"), config.layout, "mqeditor");
      }
      // render buttons then hide tabpanels
      $("#mqeditor .mqed-btn.rend").each(function() {MQ.StaticMath(this, {mouseEvents: false}); });

      if ($("#mqeditor .mqed-tabrow").length > 0) {
        $("#mqeditor .mqed-tabpanel").hide().first().show();
        var tabpanelwrap = $("#mqeditor .mqed-tabrow + div");
        tabpanelwrap.css("height", tabpanelwrap.height());
      }
    }
    // now show and position the editor
    if (config.curlayoutstyle === 'OSK' && !inIframe()) {
      $("#mqeditor").slideDown(50, function () {
        var mqedheight = $("#mqeditor").height() + 5;
        var mqedDistBottom = $(window).height() - (mqel.offset().top + mqel.outerHeight() - $(window).scrollTop());
        if (mqedDistBottom < mqedheight) {
          $(window).scrollTop($(window).scrollTop() + (mqedheight - mqedDistBottom));
        }
      });
    } else {
      $("#mqeditor").show();
    }
    positionEditor(mqel);
    curMQfield = field || MQ.MathField(mqel[0]);
    $("#"+mqel[0].id.substring(8)).triggerHandler('focus');
    if (config.hasOwnProperty('onShow')) {
      config.onShow(mqel[0], config.curlayoutstyle, rebuild);
    }
    $(document).trigger('mqeditor:show');
  }

  /*
    Hide the editor
   */
  function hideEditor(event) {
    if (config.remote) {
      // the parent page decides whether to hide its palette (focus may have
      // gone into it). Keep curMQfield, for commands sent from the palette.
      if (curMQfield) {
        $(document).trigger('mqeditor:hide');
        $("#"+curMQfield.el().id.substring(8)).trigger('change', true).triggerHandler('blur');
        config.remote.blur();
      }
      return;
    }
    if (curMQfield) {
        $(document).trigger('mqeditor:hide');
        
        if (config.curlayoutstyle === 'OSK' && !inIframe()) {
        $("#mqeditor").slideUp(50);
        } else {
        $("#mqeditor").hide();
        }
        $("#"+curMQfield.el().id.substring(8)).trigger('change', true).triggerHandler('blur');
        curMQfield = null;
    }
  }

  /*
    Hide the editor and clear curMQfield
   */
  function resetEditor() {
    clearTimeout(blurTimer);
    $("#mqeditor").hide();
    curMQfield = null;
  }


  /*
    Positions the editor below the MQ field, if layoutstyle dictates
   */
  function positionEditor(ref) {
    if (config.remote) {
      var remoteel = $(ref).closest(".mq-editable-field");
      if (remoteel.length > 0) {
        config.remote.position(remoteel[0]);
      }
      return;
    }
    if (config.curlayoutstyle == 'under' || inIframe()) {
    	var mqfield = $(ref).closest(".mq-editable-field");
      if (mqfield.length == 0) {
        mqfield = $(ref); // stand-in for a field in a frame
      }
    	var offset = mqfield.offset();
    	var height = mqfield.outerHeight();
      var editorLeft = offset.left;
      if (document.getElementById("mqeditor")) {
        var editorWidth = document.getElementById("mqeditor").offsetWidth;
        if (editorLeft + editorWidth > document.documentElement.clientWidth) {
          editorLeft = document.documentElement.clientWidth - editorWidth-5;
        }
      }
      // OSK not visible in tall iframes, so position under
      if (inIframe() && config.curlayoutstyle == 'OSK') {
        $("#mqeditor").css("top", offset.top + height + 3).css("left", 0);
      } else {
        $("#mqeditor").css("top", offset.top + height + 3).css("left", editorLeft);
      }
    } else {
      $("#mqeditor").css("top", "auto").css("left", 0);
    }
  }
  /*
    Update the editor position, and update the regular input field
   */
  function onMQedit(mf) {
  	var el = mf.el();
    positionEditor(el);
    if (config.hasOwnProperty('onResize')) {
        config.onResize(el, config.curlayoutstyle);
    }
  	if (el.id.match(/mqinput/)) {
      var latex = mf.latex();
      if (!mf.data._suppressHistory) {
        // truncate forward history if user edits after an undo
        if (mf.data.historyIndex < mf.data.history.length - 1) {
          mf.data.history.splice(mf.data.historyIndex + 1);
        }
        if (mf.data.history.length == 0 || (latex != '' && mf.data.history[mf.data.history.length-1] != latex)) {
          mf.data.history.push(latex);
          // enforce max history length
          if (mf.data.history.length > 10) {
            mf.data.history.shift();
          }
          mf.data.historyIndex = mf.data.history.length - 1;
        }
      }
      if (config.hasOwnProperty('fromMQ')) {
        //convert to input format
        latex = config.fromMQ(latex, el.id);
      }
  		//document.getElementById(el.id.substring(8)).value = latex;
      $("#"+el.id.substring(8)).val(latex).trigger('input');
      // handle nosolninf, since not traditional input
      if (latex != '') {
        $("#"+el.id.substring(8)).siblings("input[id^=qs][value=spec]").prop("checked",true);
        // if MQ is in choices label, check choices option
        checkRadioIfLabel({target: "#"+el.id.substring(8)});
      }
      if (curMQfield) {
        curMQfield.setAriaPostLabel('');
      }
      if (config.hasOwnProperty('onEdit')) {
        config.onEdit(el.id, latex);
      }
  	}
  }

  function onMQundo(mf) {
    if (mf.data.history && mf.data.historyIndex > 0) {
      mf.data.historyIndex--;
      var latex = mf.data.history[mf.data.historyIndex];
      mf.data._suppressHistory = true;
      mf.latex(latex);
      mf.data._suppressHistory = false;
    }
  }

  function onMQredo(mf) {
    if (mf.data.history && mf.data.historyIndex < mf.data.history.length - 1) {
      mf.data.historyIndex++;
      var latex = mf.data.history[mf.data.historyIndex];
      mf.data._suppressHistory = true;
      mf.latex(latex);
      mf.data._suppressHistory = false;
    }
  }

  /*
    Handle the enter
   */
  function onMQenter(mf) {
    if (config.hasOwnProperty('onEnter')) {
      config.onEnter(mf.el().id);
    }
  }

  /*
    The default layoutstyle calculator
   */
  function getLayoutstyle() {
    var width = document.documentElement.clientWidth;
    if (navigator.userAgent.match(/Android/) ||
      navigator.userAgent.match(/iPhone/) ||
      navigator.userAgent.match(/iPad/) ||
      width < 500
    ) {
      return 'OSK';
    } else {
      return 'under';
    }
  }

  function buildTabPanel(baseel, layoutarr, baseid) {
    var tabdiv = document.createElement("div");
    tabdiv.className = "mqed-row mqed-tabrow";
    // tablist holds only the tabs; spacer and close button sit beside it
    var tablist = document.createElement("div");
    tablist.className = "mqed-row mqed-tablist";
    tablist.setAttribute('role', 'tablist');
    tabdiv.appendChild(tablist);
    var panelcont = document.createElement("div");
    var btncont, btn, paneldiv, tabcnt = 0;
    baseel.appendChild(tabdiv);
    baseel.appendChild(panelcont);
    for (var i=0; i<layoutarr.tabs.length; i++) {
      if (layoutarr.tabs[i].enabled !== true) {
        continue;
      }
      tabcnt++;
      buildButton(tablist, layoutarr.tabs[i], baseid+'-'+i);
      paneldiv = document.createElement("div");
      paneldiv.className = "mqed-row mqed-tabpanel";
      paneldiv.id = baseid+'-'+i+'-tabpanel';
      paneldiv.setAttribute('role', 'tabpanel');
      paneldiv.setAttribute('aria-labelledby', baseid+'-'+i);
      panelcont.appendChild(paneldiv);
      for (var j=0; j < layoutarr.tabs[i].tabcontent.length; j++) {
        btn = layoutarr.tabs[i].tabcontent[j];
        if (btn.hasOwnProperty("flow") && btn.contents.length == 0) {
          continue; // skip container if empty
        }
        if (btn.hasOwnProperty("flow")) { //sub layout
          buildPanel(paneldiv, btn, baseid+'-'+i+'-'+j);
        } else {
          buildButton(paneldiv, btn, baseid+'-'+i+'-'+j);
        }
      }
    }
    // add close button
    buildButton(tabdiv, {s: 1});
    buildButton(tabdiv, {p: '&times;', c: 'close', a: 'close'});

    $(baseel).find(".mqed-tab").attr('aria-selected', 'false')
      .first().addClass("mqed-activetab").attr('aria-selected', 'true');
  }

  /*
    Build the editor panel
  */
  function buildPanel(baseel, layoutarr, baseid) {
    var flow = layoutarr.flow;
    var maxsize = 100;
    if (layoutarr.hasOwnProperty('s') && flow=='row') {
      maxsize = layoutarr.s;
    }
    var wrapel = document.createElement("div");
    if (layoutarr.hasOwnProperty('s')) {
      wrapel.style.flexGrow = layoutarr.s;
    }
    if (layoutarr.hasOwnProperty('class')) {
      wrapel.className = layoutarr.class;
    }
    if (layoutarr.hasOwnProperty('tabpanel')) {
      wrapel.id = layoutarr.tabpanel.id;
      wrapel.style.display = layoutarr.tabpanel.hidden ? 'none':'';
    }
    var flowel = document.createElement("div");
    flowel.className = 'mqed-'+flow; //mqed-row or mqed-col

    var curRowSize = 0;
    var btn, btncont, subwrap;
    var thisSize = 0;
    for (var i=0; i < layoutarr.contents.length; i++) {
      btn = layoutarr.contents[i];
      if (btn.hasOwnProperty("flow") && btn.contents.length == 0) {
        continue; // skip container if empty
      }
      if (btn.hasOwnProperty('s')) {
        thisSize = btn.s;
      } else {
        thisSize = 1;
      }
      if (curRowSize + thisSize > maxsize) {
        wrapel.appendChild(flowel);
        curRowSize = 0;
        var flowel = document.createElement("div");
        flowel.className = 'mqed-'+flow; //mqed-row or mqed-col
      }
      if (btn.hasOwnProperty("flow")) { //sub layout
        buildPanel(flowel, btn, baseid+'-'+i);
      } else {
        buildButton(flowel, btn, baseid+'-'+i);
      }
      curRowSize += thisSize;
    }
    wrapel.appendChild(flowel);
    baseel.appendChild(wrapel);
  }

  /*
    Build a button
  */
  function buildButton(baseel, btn, baseid) {
    var btn,btnel,btncont,cmdtype,cmdval;

    btncont = document.createElement("div");
    btncont.className = "mqed-btn-cont";
    // set size
    if (btn.s) {
      btncont.style.flexGrow = btn.s;
    }
    if (btn.contid) {
      btncont.id = btn.contid;
    }
    if (btn.contclass) {
      $(btncont).addClass(btn.contclass);
    }
    baseel.appendChild(btncont);
    if (!btn.l && !btn.b && !btn.p) {
      //spacer
      return;
    }

    btnel = document.createElement("span");
    btnel.tabIndex = 0;
    if (btn.l) { // latex button
      if (btn.op) {
        btnel.className = "mqed-btn mq-math-mode";
        btnel.innerHTML = '<span class="mq-root-block"><var class="mq-operator-name">'+btn.l.substring(1)+'</var></span>';
      } else if (btn.pr) {
        btnel.className = "mqed-btn mq-math-mode";
        btnel.innerHTML = '<span class="mq-root-block">'+btn.pr+'</span>';
      } else if (btn.l.match(/\\left(.)\\right(.)/)) {
        var m = btn.l.match(/\\left(.)\\right(.)/);
        btnel.className = "mqed-btn mq-math-mode";
        btnel.innerHTML = '<span class="mq-non-leaf"><span class="mq-scaled mq-paren" style="transform: scale(1, 1.2);">'+m[1]+'</span><span class="mq-non-leaf mq-empty"></span><span class="mq-scaled mq-paren" style="transform: scale(1, 1.2);">'+m[2]+'</span></span>'
      } else {
        btnel.className = "mqed-btn rend";
        btnel.innerText = btn.l;
      }
      cmdtype = 'c';
      cmdval = btn.l.substring(1);
    } else if (btn.b) { // rendered text button
      if (btn.r) {
          btnel.className = "mqed-btn rend";
          btnel.innerHTML = btn.b;
      } else {
        btnel.className = "mqed-btn mq-math-mode";
        if (btn.v) {
            btnel.innerHTML = '<span class="mq-root-block"><var>'+btn.b+'</var></span>';
        } else {
            btnel.innerHTML = '<span class="mq-root-block"><span>'+btn.b+'</span></span>';
        }
      }
      cmdtype = 't';
      cmdval = btn.b;
      if (cmdval.match(/^\d$/) || cmdval=='.') {
        $(btnel).addClass("mqed-digitkey");
      }
    } else { // plain text button
      btnel.className = "mqed-btn";
      btnel.innerHTML = btn.p;
      cmdtype = 't';
      cmdval = btn.p;
    }
    // override default command type
    if (btn.c) {
      cmdtype = btn.c;
      if (cmdtype == 'shift') {
        $(btnel).addClass("mqed-shift");
      } else if (cmdtype == 'k') {
        $(btnel).addClass("mqed-navkey");
      } else if (cmdtype == 'close') {
        $(btnel).addClass("mqed-closebtn");
      }
    }
    btnel.setAttribute('aria-label', btn.a || cmdval);
    btnel.setAttribute('role', 'button');
    btnel.setAttribute('tabindex', '-1');
    
    // make it small; 1 for 90%, 2 for 80%, etc.
    if (btn.sm) {
      btnel.style.fontSize = (100-10*btn.sm) + '%';
    }

    // override what to write
    if (btn.w) {
      cmdval = btn.w;
    }
    if (btn.tabcontent) { // if it has tabcontent, mark it as tab control
      $(btnel).addClass("mqed-tab");
      cmdtype = 'showtabpanel';
      cmdval = baseid+'-tabpanel';
      btnel.id = baseid;
      btnel.setAttribute('role', 'tab');
      btnel.setAttribute('aria-controls', cmdval);
    }
    $(btnel).data("cmdtype", cmdtype).data("cmdval", cmdval);
    $(btnel).on("click mousedown touchstart", makeBtnListener(cmdtype, cmdval))
      .on("keydown", onPaletteKeydown)
      .on("touchend", function(evt) { setTimeout(function() {$(evt.currentTarget).removeClass("mactive"); }, 50);})
      .on("touchend mouseup", function() {clearTimeout(keyRepeatInterval); keyRepeatInterval = null;});
    btncont.appendChild(btnel);
  }

  /*
    Returns a listener function. Used in buildPanel
  */
  function makeBtnListener(cmdtype, cmdval) {
    return function (event) {
      handleMQbtn(event,cmdtype,cmdval);
    }
  }

  /*
    Handle an editor button click
  */
  function handleMQbtn(event, cmdtype, cmdval) {
    //handle backspace with mousedown instead of click to allow repeat
    if (event.type=='mousedown' && cmdval !== 'Backspace') {
      return;
    } else if (event.type=='click' && cmdval === 'Backspace') {
      return;
    }
    var fromKey = (event.type=='keydown');
    var btnEl = event.currentTarget;
    if (event.type=='touchstart') {
      event.preventDefault();
      $(event.currentTarget).addClass("mactive");
    }
    if (!curMQfield) {
      return;
    }

    //clearTimeout(blurTimer);
    // return focus to editor (the command needs it), except when switching
    // tabs by keyboard. Keyboard users get focus put back on the button below.
    // A field in a frame isn't focused from the keyboard: focus stays here.
    // Nor is it focused to close the palette: focusing the frame can make
    // its field report focus again, which would reopen the palette.
    var isRemote = (typeof curMQfield.remote === 'function');
    if (!(fromKey && (cmdtype == 'showtabpanel' || isRemote)) &&
      !(isRemote && cmdtype == 'close')
    ) {
      curMQfield.focus();
    }

    if (cmdtype == 't' && cmdval.match(/^[a-zA-Z]$/)) {
      // check for shift key being active
      if ($(event.target).closest('.mqed-tabpanel').find(".mqed-shift").hasClass("active")) {
        cmdval = cmdval.toUpperCase();
      }
    }
    if (fieldCmds.indexOf(cmdtype) !== -1) {
      if (isRemote) {
        curMQfield.remote(cmdtype, cmdval, fromKey);
      } else {
        applyMQcmd(curMQfield, cmdtype, cmdval);
      }
      if (cmdtype == 'k' && cmdval === 'Backspace' && !fromKey) {
        // set up for repeats - wait 600ms then repeat every 70ms
        keyRepeatInterval = setTimeout(function () {
          handleMQbtn(event, cmdtype, cmdval);
        }, keyRepeatInterval===null ? 600 : 70);
      }
    } else if (cmdtype=='showtabpanel') {
      var target = $(event.target).closest('.mqed-btn');
      target.closest(".mqeditor").find(".mqed-tabpanel").hide();
      target.closest(".mqeditor").find(".mqed-btn.mqed-activetab").removeClass("mqed-activetab");
      $("#"+cmdval).show();
      target.addClass("mqed-activetab");
      target.closest(".mqed-tabrow").find(".mqed-tab").attr('aria-selected', 'false');
      target.attr('aria-selected', 'true');
      if (config.hasOwnProperty('onTab')) {
        config.onTab(target[0], config.curlayoutstyle, cmdval);
      }
    } else if (cmdtype=='shift') {
      // enable Shift in alphabet panel
      var target = $(event.target).closest('.mqed-btn');
      var subpanel = $(event.target).closest('.mqed-tabpanel');
      var goingActive = !target.hasClass("active");
      if (goingActive) {
        target.addClass("active");
      } else {
        target.removeClass("active");
      }
      // change case of each button label
      subpanel.find(".mqed-btn").each(function(i,el) {
        var txt = el.textContent;
        if (txt.match(/^[a-zA-Z]$/)) {
          if (goingActive) {
            el.textContent = el.textContent.toUpperCase();
          } else {
            el.textContent = el.textContent.toLowerCase();
          }
        }
      });
    } else if (cmdtype=='close') {
        curMQfield.blur();
        //hideEditor();
    }
    // keyboard users stay in the palette
    if (fromKey && cmdtype != 'close' && btnEl && document.body.contains(btnEl)) {
      btnEl.focus();
    }
  }

  // palette commands that act on the field (others act on the palette)
  var fieldCmds = ['t', 'c', 'l', 'w', 'k', 'm', 'f', 'sf', 'i'];

  /*
    Apply a palette command to MathField mf
  */
  function applyMQcmd(mf, cmdtype, cmdval) {
    var sel, latex, m;
    if (cmdtype == 't') {
      // do typedText
      mf.typedText(cmdval);
    } else if (cmdtype == 'c') {
      // do MQ cmd
      mf.cmd(cmdval);
    } else if (cmdtype == 'l') {
      mf.latex(cmdval);
    } else if (cmdtype=='w') {
      // do MQ write
      mf.write(cmdval);
      // if matrix, move cursor to first entry
      if (m = cmdval.match(/bmatrix}(.*?)(\\\\|\\end{bm)/)) {
        var len = m[1].split(/&/).length;
        for (var i=0;i<len;i++) {
          mf.keystroke('Left');
        }
      }
    } else if (cmdtype=='k') {
      // do MQ keystroke
      mf.keystroke(cmdval);
    } else if (cmdtype=='m') {
      // do MQ matrixCmd
      mf.matrixCmd(cmdval);
    } else if (cmdtype=='f') {
      // function; if there's a selection, wrap it in parens and apply function
      sel = mf.selection();
      if (sel && sel.startIndex != sel.endIndex) {
        latex = sel.latex.substring(sel.startIndex, sel.endIndex);
        mf.write(cmdval+'\\left('+latex+'\\right)');
        mf.keystroke('Left');
      } else if (cmdval.match(/{}$/)) {
        mf.typedText(cmdval.replace(/{}$/,''));
      } else {
        mf.write(cmdval);
      }
    } else if (cmdtype=='sf') {
      // simple function, that doesn't need parens.
      sel = mf.selection();
      if (sel && sel.startIndex != sel.endIndex) {
        latex = sel.latex.substring(sel.startIndex, sel.endIndex);
        mf.write(cmdval+'{'+latex+'}');
      } else {
        mf.cmd(cmdval);
      }
      mf.keystroke('Left');
    } else if (cmdtype=='i') {
      // interval: if there's a selection, wrap it
      sel = mf.selection();
      latex = '';
      if (sel && sel.startIndex != sel.endIndex) {
        latex = sel.latex.substring(sel.startIndex, sel.endIndex);
      }
      if (typeof cmdval === 'string') {
        var leftsym = cmdval.charAt(0);
        var rightsym = cmdval.charAt(1);
        mf.write('\\left'+leftsym+latex+'\\right'+rightsym);
      } else {
        mf.write(cmdval[0]+latex+cmdval[1]);
      }
      if (latex=='') {
        mf.keystroke('Left');
      }
    }
  }

  /*
    Remote palette, page side: show the palette for a field in a frame.
    mqel: an element on this page standing in for the field, positioned
      over it, with id "mqinput-" + the id of an input on this page that
      holds the field's settings (data-mq, data-mq-vars, data-entrytip)
    field: {el(), focus(), blur(), remote(cmdtype, cmdval, fromKey)}
    Returns the layoutstyle the palette is shown in.
  */
  function showRemote(mqel, field) {
    showEditorFor($(mqel), field);
    return config.curlayoutstyle;
  }
  function positionRemote(field) {
    if (curMQfield !== null && curMQfield === field) {
      positionEditor(field.el());
    }
  }
  function hideRemote(field) {
    if (curMQfield !== null && curMQfield === field) {
      hideEditor();
    }
  }
  function isCurrent(field) {
    return (curMQfield !== null && curMQfield === field && $("#mqeditor").is(":visible"));
  }

  /*
    Remote palette, frame side: actions from the parent page's palette
  */
  function remoteCmd(cmdtype, cmdval, fromKey) {
    if (!curMQfield || fieldCmds.indexOf(cmdtype) === -1 ||
      !(typeof cmdval === 'string' || (Array.isArray(cmdval) && cmdval.length == 2))
    ) {
      return;
    }
    if (!fromKey) {
      focusField();
    }
    applyMQcmd(curMQfield, cmdtype, cmdval);
  }
  function focusField() {
    if (curMQfield && !$.contains(curMQfield.el(), document.activeElement)) {
      curMQfield.focus();
    }
  }
  function blurField() {
    if (curMQfield) {
      curMQfield.blur();
    }
  }

  /*
    Move focus from the entry box into the palette: to the selected tab if
    there are tabs, otherwise the first button. Returns true on success.
  */
  function focusPalette() {
    if (config.remote) {
      return config.remote.focusPalette();
    }
    var ed = $("#mqeditor");
    if (!curMQfield || ed.length == 0 || !ed.is(":visible")) {
      return false;
    }
    var target = ed.find(".mqed-tab.mqed-activetab").first();
    if (target.length == 0) {
      target = getNavButtons(ed).first();
    }
    if (target.length == 0) {
      return false;
    }
    target[0].focus();
    return true;
  }

  /*
    Buttons in the grid that arrow keys move between: the visible buttons of
    the scope (a tabpanel or the whole editor), excluding tabs and close
  */
  function getNavButtons(scope) {
    return $(scope).find(".mqed-btn").filter(":visible")
      .not(".mqed-tab, .mqed-closebtn");
  }

  function btnCenter(el) {
    var r = el.getBoundingClientRect();
    return {x: r.left + r.width/2, y: r.top + r.height/2, h: r.height};
  }

  /*
    Find the neighbor button in the up (-1) or down (1) direction:
    the nearest row, then the button in it closest horizontally
  */
  function findVertical(btns, cur, dir) {
    var c = btnCenter(cur);
    var bestDy = Infinity;
    var rowY = null;
    var i, p, dy;
    for (i = 0; i < btns.length; i++) {
      p = btnCenter(btns[i]);
      dy = (p.y - c.y) * dir;
      if (dy > c.h/2 && dy < bestDy - 1) {
        bestDy = dy;
        rowY = p.y;
      }
    }
    if (rowY === null) {
      return null;
    }
    var best = null, bestDx = Infinity;
    for (i = 0; i < btns.length; i++) {
      p = btnCenter(btns[i]);
      if (Math.abs(p.y - rowY) <= c.h/2 && Math.abs(p.x - c.x) < bestDx) {
        bestDx = Math.abs(p.x - c.x);
        best = btns[i];
      }
    }
    return best;
  }

  /*
    Keyboard handling for palette buttons.
    Tabs: Left/Right/Home/End move between tabs, Down enters the panel.
    Panel buttons: arrows move in the grid, Home/End go to row start/end,
      Ctrl+Home/End to first/last, Up from the top row goes to the tab.
    Enter/Space activate. Escape returns to the entry box; Tab leaves the
    palette via the entry box.
  */
  function onPaletteKeydown(event) {
    var key = event.key;
    var btn = event.currentTarget;
    if (isDisableShortcut(event)) {
      event.preventDefault();
      event.stopPropagation();
      if (curMQfield) {
        disableFromField(curMQfield.el());
      }
      return;
    }
    if (event.altKey || event.metaKey) {
      return;
    }
    if (key === 'Tab') {
      // hand focus back to the entry box; the default Tab action then moves on
      if (curMQfield) {
        curMQfield.focus();
      }
      return;
    }
    if (key === 'Escape') {
      event.preventDefault();
      if (curMQfield) {
        curMQfield.focus();
      }
      return;
    }
    if (key === 'Enter' || key === ' ') {
      event.preventDefault();
      handleMQbtn(event, $(btn).data("cmdtype"), $(btn).data("cmdval"));
      return;
    }
    var target = null;
    var isTab = $(btn).hasClass("mqed-tab");
    if (isTab) {
      var tabs = $(btn).closest(".mqed-tabrow").find(".mqed-tab");
      var idx = tabs.index(btn);
      if (key === 'ArrowRight') {
        target = tabs[(idx + 1) % tabs.length];
      } else if (key === 'ArrowLeft') {
        target = tabs[(idx - 1 + tabs.length) % tabs.length];
      } else if (key === 'Home') {
        target = tabs[0];
      } else if (key === 'End') {
        target = tabs[tabs.length - 1];
      } else if (key === 'ArrowDown') {
        var panel = $("#" + $(btn).data("cmdval"));
        if (panel.is(":visible")) {
          target = getNavButtons(panel)[0];
        }
      }
    } else {
      var panel = $(btn).closest(".mqed-tabpanel");
      var btns = getNavButtons(panel.length ? panel : $("#mqeditor")).toArray();
      var i = btns.indexOf(btn);
      var c = btnCenter(btn);
      var row = btns.filter(function (b) {
        return Math.abs(btnCenter(b).y - c.y) <= c.h/2;
      });
      if (key === 'ArrowRight') {
        target = btns[i + 1];
      } else if (key === 'ArrowLeft') {
        target = btns[i - 1];
      } else if (key === 'ArrowDown') {
        target = findVertical(btns, btn, 1);
      } else if (key === 'ArrowUp') {
        target = findVertical(btns, btn, -1);
        if (!target) { // top row: go to the selected tab
          target = $("#mqeditor .mqed-tab.mqed-activetab")[0];
        }
      } else if (key === 'Home') {
        target = event.ctrlKey ? btns[0] : row[0];
      } else if (key === 'End') {
        target = event.ctrlKey ? btns[btns.length - 1] : row[row.length - 1];
      }
    }
    if (['ArrowRight','ArrowLeft','ArrowUp','ArrowDown','Home','End'].indexOf(key) !== -1) {
      event.preventDefault(); // don't scroll the page
      if (target) {
        target.focus();
      }
    }
  }
  return {
    setConfig: setConfig,
    toggleMQ: toggleMQ,
    toggleMQAll: toggleMQAll,
    attachEditor: attachEditor,
    getLayoutstyle: getLayoutstyle,
    resetEditor: resetEditor,
    makeMQconfig: makeMQconfig,
    focusPalette: focusPalette,
    showRemote: showRemote,
    positionRemote: positionRemote,
    hideRemote: hideRemote,
    isCurrent: isCurrent,
    remoteCmd: remoteCmd,
    focusField: focusField,
    blurField: blurField,
    triggerDisable: triggerDisable,
    announceStatus: announceStatus
  }
})(jQuery);

function isOldiOS() {
  const ua = navigator.userAgent || navigator.vendor || window.opera;
  // Match iOS version from user agent
  const match = ua.match(/OS (\d+)_\d+/i);
  if (match && match.length > 1) {
    const majorVersion = parseInt(match[1], 10);
    return majorVersion <= 13;
  }
  return false; // Not iOS or version not detectable
}