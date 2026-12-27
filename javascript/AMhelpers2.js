/*

What is needed:

1) x syntax check inputs
2) x Do any pre-preview cleanup
3) x Get numeric values for preview (when showvals is set)
4) x Get numeric values for submission (different for inequality)

- Do input validation for numeric types
x No livepreview for matrix/calcmatrix

On question load:
  x call init(jsParamArr)
    x add LivePreviews
    x add click handler for preview buttons
    x sets up entry tips (via setupTips)

On livepreview preview:
  x use preformat function in LivePreviews code, based on qtype

For final preview (w possible showvals and syntax checking)
  x Called from button click or LivePreviews timeout
  - May also want to add a more advanced onblur (w onfocus listener to cancel)
    for numeric types without a perview button, to provide syntax warnings.
  x Calls showPreview with the qn
    x Looks up params from allParams
    x if matrix type with matrixsize, calls processSizedMatrix function
    x otherwise, gets string from input
    x based on qtype, calls the appropriate process___ function with string
      x returns [err, numeric for preview, numeric for submission]
    x forms preview string, displays it

For onsubmit
  x For use cases without ajax submission / frontend,
    x Have a generic preSubmitForm function that would be called from form onsubmit
    x that loops over allParams
    x Gets the presubmit values and appends new hidden inputs to the form
  x Have individual preSubmit function that takes qn as input
    x calls processSizedMatrix or process____ functions
    x returns the numeric string, to be included in FormData

Previewers / processors:
    Number:  "number"
  x  Calculated: "calculated"
    Multiple Choice: "choices"
    Multiple Answer: "multans"
    Matching: "matching"
  x  Function/expression: "numfunc"
  x  Drawing: "draw"
    N-tuple: "ntuple"
  x  Calculated N-tuple: "calcntuple"
  ~  Matrix: "matrix"
  x  Calculated Matrix: "calcmatrix"
    Complex: "complex"
  x  Calculated Complex: "calccomplex"
    Interval: "interval"
  x  Calculated Interval: "calcinterval"
    Essay: "essay"
    File Upload: "file"
  x  String: "string"

TODO: capture any errors echoed during question generation and append
to question output or something.

 */
var initstack = [];
var loadedscripts = [];
var scriptqueue = [];
var processingscriptsqueue = false;
var callbackstack = {};

if (typeof commasep === 'undefined') {
  commasep = true;
}

var imathasAssess = (function($) {

var allParams = {};
var allKekule = {};

function clearparams(paramarr) {
  var qn;
  for (qn in paramarr) {
    delete allParams[qn];
  }
}

function toMQwVars(str, elid) {
    var qn = elid.substr(2).split(/-/)[0];
    var qtype = allParams[qn].qtype;
    if (qtype === 'numfunc' || qtype === 'algntuple' || qtype === 'algmatrix' ||
        (qtype === 'calcinterval' && allParams[qn].calcformat.indexOf('inequality')!=-1)
    ) {
        str = AMnumfuncPrepVar(qn, str)[1];
    }
    var nomatrices = !(qtype.match(/matrix/) || qtype === 'string');
    var conv = AMtoMQ(str, elid, nomatrices);
    // strip out paired invis brackets, introduced to fix n! display and separate variable f
    conv = conv.replace(/{\\left\\linvis(\s*)\\right\\rinvis}/g,'').replace(/\\left\\linvis(.*?)\\right\\rinvis/g,'{$1}');
    return conv;
}
function fromMQwText(str, elid) {
    str = MQtoAM(str);
    str = str.replace(/\(text\((.*?)\)\)/g,'($1)')
            .replace(/text\((.*?)\)/g,' $1 ');
    return str;
}

function init(paramarr, enableMQ, baseel) {
  MQeditor.setConfig({toMQ: toMQwVars, fromMQ: fromMQwText});
  if ($("#arialive").length==0) {
    $('body').append($('<p>', {
      id: "arialive",
      "aria-live": "assertive",
      "aria-atomic": "true",
      class: "sr-only"
    }));
  }

  // questions in the question sandbox are set up in their frames
  var sandboxed = initQuestionSandboxes(paramarr, enableMQ, baseel);

  var qn, params, i, el, str;
  for (qn in paramarr) {
    if (isNaN(parseInt(qn)) || sandboxed.hasOwnProperty(qn)) { continue; }
    //save the params to the master record
    allParams[qn] = paramarr[qn];
    params = paramarr[qn];

    if (params.disableoncorrect) {
      el = document.getElementById("qn"+qn);
      if (el.classList.contains("ansgrn")) {
        el.setAttribute('disabled', true);
      }
    }

    if (params.helper && params.qtype.match(/^(calc|numfunc|string|interval|matrix|chemeqn|complexmatrix|alg)/)) { //want mathquill
      el = document.getElementById("qn"+qn);
      if (!el && !params.matrixsize) { continue; }
      str = params.qtype;
      if (params.calcformat) {
        str += ','+params.calcformat;
      }
      if (params.displayformat) {
        str += ','+params.displayformat;
      }
      if (params.matrixsize) {
        str += ',matrixsized';
        $("input[id^=qn"+qn+"-]").attr("data-mq", str);
        if (params.vars) {
            $("input[id^=qn"+qn+"-]").attr("data-mq-vars", params.vars);
        }
      } else {
        el.setAttribute("data-mq", str);
        if (params.vars) {
          el.setAttribute("data-mq-vars", params.vars);
        }
      }

      if (enableMQ && $(el).closest('.mqinnerfillin').length===0) {
        if (params.matrixsize) {
          MQeditor.toggleMQAll("input[id^=qn"+qn+"-]", true, true);
        } else {
          MQeditor.toggleMQ(el, true, true);
        }
        $("#pbtn"+qn).hide();
      } 
      /* 
      // need to not disable to allow toggling to work
      else if (enableMQ) { // and in mqinnerfillin
        params.preview = false; // don't show preview
      }
      */
    }
    if (params.preview) { //setup preview TODO: check for userpref
      document.getElementById("pbtn"+qn).addEventListener('click', (function(thisqn) {
          return function() {showPreview(thisqn);}
        })(qn));
      if (params.preview == 1 && !params.qtype.match(/matrix/)) { //no live preview for matrix types
        if (LivePreviews.hasOwnProperty(qn)) {
          delete LivePreviews[qn]; // want to reinit
        }
        setupLivePreview(qn, enableMQ);
        document.getElementById("qn"+qn).addEventListener('keyup', updateLivePreview);
        if (enableMQ) {
          showSyntaxCheckMQ(qn);
        }
        //document.getElementById("pbtn"+qn).style.display = 'none';
      }  //TODO: when matrix, clear preview on further input
    } else if (params.matrixsize) {
        $("input[id^=qn"+qn+"-]").on('input', (function(thisqn) { 
          return function () {syntaxCheckMQ(thisqn) }; })(qn));
    } else if (document.getElementById("qn"+qn)) {
        document.getElementById("qn"+qn).addEventListener('keyup', (function(thisqn) { 
            return function () {syntaxCheckMQ(thisqn) }; })(qn));
    } //TODO: for non-preview types, still check syntax
    if (params.format === 'debit') {
      document.getElementById("qn"+qn).addEventListener('keyup', editdebit);
    } else if (params.format === 'credit') {
      document.getElementById("qn"+qn).addEventListener('keyup', editcredit);
      initcreditboxes();
    } else if (params.format === 'normslider') {
      imathasDraw.addnormslider(qn, true);
    }
    if (params.autosuggest) {
      if (!autoSuggestLists.hasOwnProperty(params.autosuggest) &&
        params.hasOwnProperty(params.autosuggest)
      ) {
        autoSuggestLists[params.autosuggest] = params[params.autosuggest];
      }
      if (autoSuggestLists.hasOwnProperty(params.autosuggest)) {
        autoSuggestObjects[qn] = new AutoSuggest(document.getElementById("qn"+qn), autoSuggestLists[params.autosuggest]);
      }
    }
    if (params.tip) {
      if (el = document.getElementById("qn"+qn+"-0")) {
        // setup for matrix sub-parts
        i=0;
        while (document.getElementById("qn"+qn+"-"+i)) {
          setupTips("qn"+qn+"-"+i, params.tip, params.longtip);
          i++;
        }
      } else {
        setupTips("qn"+qn, params.tip, params.longtip);
      }
    }
    if (params.qtype === 'draw') {
      setupDraw(qn);
    }
    if (params.qtype === 'file') {
      initFileAlt(document.getElementById("qn"+qn));
    }
    if (params.qtype === 'multans') {
      initMultAns(qn);
    }
    if (params.qtype === 'molecule') { // do after scripts are loaded
      initMolecule(qn);
    }
    if (params.usetinymce) {
      if (document.getElementById("qn"+qn).disabled &&
        !document.getElementById("tinyprev"+qn)
      ) {
        var html = $("#qn"+qn).val();
        var div = $("<div>", {"id": "tinyprev"+qn, "class": "introtext"});
        div.html(html);
        $("#qn"+qn).hide().after(div);
      } else {
        var extendsetup = {};
        if (params.nopaste) {
            extendsetup['paste_preprocess'] = function(plugin, args) { args.content = '';}
        }
        extendsetup['valid_classes'] = 'gridded,centered,attach,AMedit,AM';
        initeditor("selector","#qn" + qn + ".mceEditor",null,false,function(ed) {
          ed.on('blur', function (e) {
            tinymce.triggerSave();
            jQuery(e.target.targetElm).triggerHandler('change');
          }).on('focus', function (e) {
            jQuery(e.target.targetElm).triggerHandler('focus');
          })
        }, extendsetup);
      }
    }
    if (params.qtype == 'essay') {
      $("#qnwrap"+qn+".introtext img").on('click', rotateimg);
    }
    initEnterHandler(qn);
    $("input[id^=qn"+qn+"]:not([type=file])").attr("maxlength",8000);
  }
  initStemDescriptions(paramarr, baseel);
  initDupRubrics();
  initShowAnswer2();
  toggleMQfillins(enableMQ, baseel);
  if (baseel) {
    setScoreMarkers(baseel);
  }
  initqsclickchange();
  initClearScoreMarkers();
  initJsxSandboxes(paramarr, baseel);

  if (paramarr.scripts) {
    for (var i in paramarr.scripts) {
        if (paramarr.scripts[i][0] == 'code') {
            scriptqueue.push(paramarr.scripts[i]);
        } else if (loadedscripts.indexOf(paramarr.scripts[i][1]) == -1) {
            scriptqueue.push(paramarr.scripts[i]);
            loadedscripts.push(paramarr.scripts[i][1]);
        }
    }

    if (scriptqueue.length > 0 && processingscriptsqueue === false) {
        processScriptQueue();
    }
  }
  if (initstack.length > 0 && processingscriptsqueue === false) {
    processScriptQueueNext();
  }
}

/*
 * Link question stems to choice-type answer groups via aria-describedby.
 * Authors mark the stem in the question text with a data-stem attribute:
 *   <p data-stem>Which of these...</p>        stem for single part
 *   <p data-stem="2">Which of these...</p>    stem for part 2
 *   <p data-stem="0 1">...</p>                stem shared by parts 0 and 1
 */
function initStemDescriptions(paramarr, baseel) {
  var tocheck = $('[id^="qnwrap"][role]:not([aria-describedby])').each(function(i,el) {
    var qn = parseInt(el.id.substring(6));
    var stem;
    // in the question sandbox frame there's no .questionwrap, only the
    // #questionwrapN that holds the question
    var qwrap = $(el).closest(".questionwrap, [id^=questionwrap]");
    if (qn<1000) {
      stem = qwrap.find('[data-stem]');
    } else {
      var pn = qn % 1000;
      stem = qwrap.find('[data-stem~="'+pn+'"]');
    }
    if (stem.length === 1) {
      stem[0].id = 'qstem' + qn;
      el.setAttribute('aria-describedby', stem[0].id);
    }
  });
}

function processScriptQueue() {
    processingscriptsqueue = true;
    if (scriptqueue.length == 0) { return; }
    var nextscript = scriptqueue.shift();

    if (nextscript[0] == 'code') {
      try {
        window.eval(nextscript[1]);
      } catch (e) { console.log("Error executing question script:" + nextscript[1]);}
      processScriptQueueNext()
    } else {
      var scriptAttrs = {};
      if (nextscript[2]) {
        scriptAttrs.integrity = nextscript[2];
        scriptAttrs.crossorigin = 'anonymous'; // SRI requires CORS mode
      }
      jQuery.ajax({
        url: nextscript[1],
        dataType: 'script',
        scriptAttrs: scriptAttrs // forces script-tag transport
      }).always(function() { // force sync
        processScriptQueueNext()
      });
    }
}
function processScriptQueueNext() {
    for (var i=0; i<initstack.length; i++) {
        var foo = initstack[i]();
    }
    initstack.length = 0;
    if (scriptqueue.length == 0) {
        processingscriptsqueue = false;
    } else {
        processScriptQueue();
    }
}

// setup tip focus/blur handlers
function setupTips(id, tip, longtip) {
  var el = document.getElementById(id);
  if (!el) { return; }
  el.setAttribute('data-entrytip', tip);
  var ref = id.substr(2).split(/-/)[0];
  if (!document.getElementById("tips"+ref)) {
    $("body").append($("<div>", {class:"hidden", id:"tips"+ref}).html(longtip));
  }
  el.setAttribute('aria-describedby', 'tips'+ref);
  var mqta = $("#mqinput-" + id).find(".mq-textarea > [tabindex=0]");
  if (mqta.length > 0) {
    var curDesc = (mqta.attr('aria-describedby') || '').split(/\s+/).filter(Boolean);
    if (curDesc.indexOf('tips' + ref) === -1) {
      curDesc.push('tips' + ref);
    }
    mqta.attr('aria-describedby', curDesc.join(' '));
  }
  el.addEventListener('focus', function() {
    showehdd(id, tip, ref);
  });
  el.addEventListener('blur', hideeh);
  el.addEventListener('click', function() {
    reshrinkeh(id);
  });
}

function clearTips() {
  hideAllEhTips();
}

function initqsclickchange() {
	$('input[id^=qs][value=spec]').each(function(i,qsel) {
		$(qsel).siblings('input[type=text]').off('keyup.qsclickchange')
		 .on('keyup.qsclickchange', function(e) {
			if (e.keyCode != 8 && e.keyCode != 46) {
				$(qsel).prop("checked",true);
			}
		 });
	});
  // simulate nosoln behavior for inputs in choices label
  $('input[id^=qn][type=radio]').each(function(i,qsel) {
		$(qsel).siblings('label').find('input[id^=qn][type=text]').off('keyup.qsclickchange')
		 .on('keyup.qsclickchange', function(e) {
			if (e.keyCode != 8 && e.keyCode != 46) {
				$(qsel).prop("checked",true);
			}
		 });
	});
}

function clearScoreMarkers(e) {
  var m;
  var target = e.currentTarget
  if ((m = target.className.match(/(ansgrn|ansred|ansyel|ansorg)/)) !== null) {
    $(target).removeClass(m[0]);
    $(target).nextAll('.scoremarker.sr-only').first().remove();
    if (m[0]=='ansorg') {
        $(target).nextAll('.scoremarker').first().remove();
    }
    if (target.tagName.toLowerCase() == 'select') {
      $(target).nextAll('svg.scoremarker').first().remove();
    }
    if (target.type == 'hidden') { // may be MQ box
      $("#mqinput-"+target.id).removeClass(m[0]);
    }
  } else {
    var wrap = $(target).closest("[id^=qnwrap]");
    if (wrap.length > 0 &&
      ((m = wrap[0].className.match(/(ansgrn|ansred|ansyel|ansorg)/)) !== null)
    ) {
      wrap.removeClass(m[0]);
      wrap.find(".scoremarker").remove();
    }
  }
}

// a select moved into a fill-in gap leaves a marker span behind; put score icons after that
function selAfterEl(sel) {
  return document.getElementById('mqselmark-' + sel.id) || sel;
}
function setScoreMarkers(base) {
  var svgchk = '<svg class="scoremarker" viewBox="0 0 24 24" width="16" height="16" stroke="green" stroke-width="3" fill="none" role="img" aria-hidden=true>';
  svgchk += '<polyline points="20 6 9 17 4 12"></polyline></svg>';
  svgchk += '<span class="sr-only scoremarker">' + _('Correct') + '</span>';
  var svgychk = '<svg class="scoremarker" viewBox="0 0 24 24" width="16" height="16" stroke="rgb(255,187,0)" stroke-width="3" fill="none" role="img" aria-hidden=true>';
  svgychk += '<path d="M 5.3,10.6 9,14.2 18.5,4.6 21.4,7.4 9,19.8 2.7,13.5 z" /></svg>';
  svgychk += '<span class="sr-only scoremarker">' + _('Partially correct') + '</span>';
  var svgx = '<svg class="scoremarker" viewBox="0 0 24 24" width="16" height="16" stroke="rgb(153,0,0)" stroke-width="3" fill="none" role="img" aria-hidden=true>';
  svgx += '<path d="M18 6 L6 18 M6 6 L18 18" /></svg>';
  svgx += '<span class="sr-only scoremarker">' + _('Incorrect') + '</span>';
  var svgox = '<svg class="scoremarker" viewBox="0 0 24 24" width="16" height="16" stroke="rgb(255,85,0)" stroke-width="3" fill="none" role="img" aria-hidden=true>';
  svgox += '<path d="M18 6 L6 18 M6 6 L18 18" /></svg>';
  svgox += '<span class="sr-only scoremarker">' + _('Incorrect, wrong format') + '</span>';
  $(base).find('.scoremarker').remove();
  $(base).find('div.ansgrn,table.ansgrn').append(svgchk);
  $(base).find('div.ansyel,table.ansyel').append(svgychk);
  $(base).find('div.ansred,table.ansred').append(svgx);
  $(base).find('div.ansorg,table.ansorg').append(svgox);
  $(base).find('select.ansgrn').each(function() { $(selAfterEl(this)).after(svgchk); });
  $(base).find('select.ansyel').each(function() { $(selAfterEl(this)).after(svgychk); });
  $(base).find('select.ansred').each(function() { $(selAfterEl(this)).after(svgx); });
  $(base).find('select.ansorg').each(function() { $(selAfterEl(this)).after(svgox); });
  $(base).find('span[id^=mqinput-].ansgrn,input[type=text].ansgrn').after('<span class="scoremarker sr-only">' + _('Correct') + '</span>');
  $(base).find('span[id^=mqinput-].ansyel,input[type=text].ansyel').after('<span class="scoremarker sr-only">' + _('Partially correct') + '</span>');
  $(base).find('span[id^=mqinput-].ansred,input[type=text].ansred').after('<span class="scoremarker sr-only">' + _('Incorrect') + '</span>');
  $(base).find('span[id^=mqinput-].ansorg,input[type=text].ansorg').after('<span class="scoremarker sr-only">' + _('Incorrect, wrong format') + '</span>');
  $(base).find('span[id^=mqinput-].ansorg,input[type=text].ansorg').after(
      $('<span>', {
          role: "button",
          class: "scoremarker",
          tabindex: 0,
          "aria-label": _('Incorrect, wrong format'),
          "data-tip": _('Your answer is equivalent to the correct answer, but is not simplified or is in the wrong format'),
          "data-tooltipclass": "dropdown-pane tooltip-pane"
      }).html('<svg style="vertical-align:middle;margin-left:3px;" viewBox="0 0 24 24" width="18" height="18" stroke="rgb(255,85,0)" stroke-width="2" stroke-linecap="round" fill="none" role="img" aria-hidden=true><circle cx="12" cy="12" r="10"></circle><line x1="12" y1="8" x2="12" y2="12"></line><line x1="12" y1="16" x2="12" y2="16"></line></svg>')
  );
  setupTooltips(base);
}

function initClearScoreMarkers() {
  $('input[id^=qn]')
    .off('input.clearmarkers')
    .on('input.clearmarkers', clearScoreMarkers);
  $('input[id^=qs],select[id^=qn]')
    .off('change.clearmarkers')
    .on('change.clearmarkers', clearScoreMarkers);
}

function initEnterHandler(qn) {
	$("input[type=text][name=qn"+qn+"]").off("keydown.enterhandler")
	  .on("keydown.enterhandler", function(e) {
		if (e.which==13) {
			var btn = $(this).closest(".questionwrap").find(".submitbtnwrap .primary");
            if (btn.length>0) {
                e.preventDefault();
            }
            if (!btn.is(':disabled')) {
                btn.trigger('click');
            }
		}
	});
}

function handleMQenter(id) {
  var btn = $("#"+id).closest(".questionwrap").find(".submitbtnwrap .primary");
  if (!btn.is(':disabled')) {
    btn.trigger('click');
  }
}

function initDupRubrics() {
  $(".rubriclink").each(function(i,el) {
    $(el).removeClass("rubriclink");
    var inref = el.id.substring(16);
    //var clone = $(el).clone(true, true);
    if (inref.indexOf('-') !== -1) {
      var pts = inref.split('-');
      inref = (pts[0]*1 + 1)*1000 + pts[1]*1;
    }
    var inbox = $("#mqinput-qn"+inref+",input[type=text]#qn"+inref+",select#qn"+inref+",textarea#qn"+inref+",div.introtext#qnwrap"+inref);
    if (inbox.length > 0) {
      inbox.after(el);
      $(el).show();
    }
  });
}

function initShowAnswer2() {
  var icon = '<svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="black" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 2l-2 2m-7.61 7.61a5.5 5.5 0 1 1-7.778 7.778 5.5 5.5 0 0 1 7.777-7.777zm0 0L15.5 7.5m0 0l3 3L22 7l-3-3m-3.5 3.5L19 4"></path></svg>';
  $("input.sabtn + span.hidden, input.sabtn + div.hidden").each(function(i, el) {

    var qref = el.id.substring(3);
    var inref = qref;
    var label;
    if (inref.indexOf('-') !== -1) {
      var pts = inref.split('-');
      inref = (pts[0]*1 + 1)*1000 + pts[1]*1;
      label = _('Question ') + (pts[0]*1+1) + _(' Part ') + (pts[1]*1 + 1);
    } else {
      label = _('Question ') + (inref*1+1);
    }
    var key = $('<span>', {'class': 'keywrap'}).append(
      $('<button>', {
        type: 'button',
        'aria-controls': 'ans'+qref,
        'aria-expanded': 'false',
        'class': 'keybtn',
        'aria-label': _('View Key for ') + label,
        title: _('View Key')
      }).on('click', function(e) {
          var curstate = (e.currentTarget.getAttribute('aria-expanded') == 'true');
          e.currentTarget.setAttribute('aria-expanded', curstate ? 'false' : 'true');
          $("#ans"+qref).toggleClass("hidden", curstate);
          if (!curstate) {
            $("#ans"+qref).attr("tabindex","-1").focus();
          }
          sendLTIresizemsg();
        })
        .html(icon)
    );
    if ($(el).closest('.autoshowans').length > 0) {
      var wrap = $("#qnwrap"+inref);
      if (wrap.length > 0) {
        $(el).prev(".sabtn").remove();
        key.append($(el))
          .addClass("inwrap");
        wrap.append(key);
        return;
      }
      var inbox = $("#mqinput-qn"+inref+",input[type=text]#qn"+inref+",select#qn"+inref+",textarea#qn"+inref);
      if (inbox.length > 0) {
        $(el).prev(".sabtn").remove();
        key.append($(el));
        inbox.after(key);
        return;
      }
    }
    // not in autoshowans or no match, so don't want to relocate, just refresh
    var parel = $(el).parent();
    key.append($(el));
    parel.empty().append(key);
  });

  // setup detailed solutions button the old way
  $("input.dsbtn + div.hidden").attr("aria-hidden",true).attr("aria-expanded",false);
	$("input.dsbtn").each(function() {
		var idnext = $(this).siblings("div:first-of-type").attr("id");
		$(this).attr("aria-expanded",false).attr("aria-controls",idnext)
		  .off("click.sashow").on("click.sashow", function() {
            var curstate = ($(this).attr("aria-expanded") == 'true');
			$(this).attr("aria-expanded",!curstate)
		  	  .siblings("div:first-of-type")
				.attr("aria-expanded",!curstate).attr("aria-hidden",curstate)
				.toggleClass("hidden",curstate);
            sendLTIresizemsg();
		});
	});
}

function initShowAnswer() {
	$("input.sabtn + span.hidden").attr("aria-hidden",true).attr("aria-expanded",false);
	$("input.sabtn").each(function() {
		var idnext = $(this).siblings("span:first-of-type").attr("id");
		$(this).attr("aria-expanded",false).attr("aria-controls",idnext)
		  .off("click.sashow").on("click.sashow", function() {
			$(this).attr("aria-expanded",true)
		  	  .siblings("span:first-of-type")
				.attr("aria-expanded",true).attr("aria-hidden",false)
				.removeClass("hidden");
		});
	});
	$("input.dsbtn + div.hidden").attr("aria-hidden",true).attr("aria-expanded",false);
	$("input.dsbtn").each(function() {
		var idnext = $(this).siblings("div:first-of-type").attr("id");
		$(this).attr("aria-expanded",false).attr("aria-controls",idnext)
		  .off("click.sashow").on("click.sashow", function() {
			$(this).attr("aria-expanded",true)
		  	  .siblings("div:first-of-type")
				.attr("aria-expanded",true).attr("aria-hidden",false)
				.removeClass("hidden");
		});
	});
}

// Select dropdowns (choices parts with displayformat "select") can be used in
// a fill-in. In equation-editor mode the select is moved inside a gap in the
// rendered expression; this puts selects back.
function mqfillinRestoreSelects(root) {
  $(root).find('.mqinnerselect select').each(function(i, sel) {
    var marker = document.getElementById('mqselmark-' + sel.id);
    if (marker) {
      marker.parentNode.insertBefore(sel, marker);
      marker.parentNode.removeChild(marker);
    }
    sel.style.fontSize = '';
    sel.style.fieldSizing = '';
    var na = sel.querySelector('option[value="NA"]');
    if (na && na.hasAttribute('data-origtext')) {
      na.textContent = na.getAttribute('data-origtext');
      na.removeAttribute('data-origtext');
    }
  });
}

function toggleMQfillins(enableMQ, baseel) {
  baseel = baseel || "body"
  if (enableMQ) {
    $(baseel).find(".mqinnerfillin > .mqfillin-alt").hide();
    $(baseel).find(".mqinnerfillin > .mqfillin-mq, .mqfillin-warn").show();
    $(baseel).find(".mqinnerfillin").each(function(i,el) {
      mqfillinRestoreSelects(el);
      var inp = el.getElementsByClassName('mqfillin-mq')[0];
      var holder = el.getElementsByClassName('mqfillin-alt')[0];
      var map = [];
      var thisq = parseInt($(el).closest('[id^=questionwrap]').attr('id').substring(12));
      var innerfieldCnt = 0;
      var initinput = holder.getAttribute('data-form').replace(/innertmpfield\((\d+)\)/g, function(m,n) {
        var qnref = 1000*(thisq+1) + parseInt(n);
        map[innerfieldCnt] = qnref;
        innerfieldCnt++;
        return 'innerfield('+(innerfieldCnt-1)+')'; // placeholder; replace below
      })
    
      inp.innerText = AMtoMQ(initinput);
      var newmap = [];
      var selects = [];
      for (var i=0;i<map.length;i++) {
        var srcref = document.getElementById('qn'+map[i]);
        if (srcref.tagName === 'SELECT') {
          selects.push(srcref);
          // boxed gap shows the score color; the score marker stays in the hidden alt
          var m = srcref.className.match(/(ansgrn|ansred|ansyel|ansorg)/);
          inp.innerText = inp.innerText.replace('\\MathQuillMathField{{{'+i+'}}}',
            '\\class{mqinnerselect'+(m ? ' mqinnerboxed '+m[0] : '')+' mqinnerref'+map[i]+'}{\\text{ }}');
          continue;
        }
        if (!srcref.hasAttribute('data-mq')) {
          srcref.setAttribute('data-mq','');
        }
        var innermqtext = toMQwVars(srcref.value, srcref.id);
        if (srcref.disabled) {
          var m;
          var cl = 'mqinnerboxed disabled';
          if ((m = srcref.className.match(/(ansgrn|ansred|ansyel|ansorg)/)) !== null) {
            cl += ' ' + m[0];
          }
          cl += ' mqinnerref'+map[i];
          inp.innerText = inp.innerText.replace('\\MathQuillMathField{{{'+i+'}}}', '\\class{'+cl+'}{'+innermqtext+'}');
        } else {
          inp.innerText = inp.innerText.replace('\\MathQuillMathField{{{'+i+'}}}', '\\MathQuillMathField{'+innermqtext+'}');
          newmap.push(map[i]);
        }
      }
      // update map after removing disabled
      var origmap = map;
      map = newmap;
      var mqinp = MQ.StaticMath(inp);
      for (var i=0;i<map.length;i++) {
        var qnref = map[i];
        var el = document.getElementById('qn'+qnref);
        var thisconf = MQeditor.makeMQconfig(el);
        thisconf.handlers.edit = function(mf) {
            var target = mf.__controller.container;
            var m;
            if ((m = target.className.match(/(ansgrn|ansred|ansyel|ansorg)/)) !== null) {
              $(target).removeClass(m[0]);
            }
            if (mqinp?.innerFields?.length == map.length) {
              for (var i=0;i<map.length;i++) { 
                if (mqinp.innerFields[i].__controller.container == target) {
                  var qnref = map[i];
                  $('#qn'+qnref).val(fromMQwText(mqinp.innerFields[i].latex())).trigger('input');
                  imathasAssess.syntaxCheckMQ('qn'+qnref);
                }
              }
            }
          };
        mqinp.innerFields[i].config(thisconf);
        var m;
        if ((m = el.className.match(/(ansred|ansyel|ansgrn|ansorg)/)) !== null) {
          $(mqinp.innerFields[i].__controller.container).addClass(m[0]);
        }
        mqinp.innerFields[i].__controller.container.setAttribute('id', 'mqinner-qn'+qnref);
        // unset or default size (20 -> 25ch) gets the standard 6ch; an explicit size is honored
        var w = parseFloat(el.style.width) || 0;
        mqinp.innerFields[i].__controller.container.style.minWidth = ((w > 6 || w == 0)?6:w)+'ch';
        MQeditor.attachEditor(mqinp.innerFields[i].__controller.container);
      }
      selects.forEach(function(sel) {
        var gap = inp.querySelector('.mqinnerref' + sel.id.substring(2));
        if (!gap) { return; }
        var marker = document.createElement('span');
        marker.id = 'mqselmark-' + sel.id;
        marker.style.display = 'none';
        sel.parentNode.insertBefore(marker, sel);
        $(gap).css('text-align', 'left').children().hide(); // placeholder text
        sel.style.fontSize = 'revert' // getComputedStyle(marker).fontSize; // page size, not math size
        sel.style.fieldSizing = 'content'; // width follows the selected option (where supported)
        var na = sel.querySelector('option[value="NA"]');
        if (na && !na.hasAttribute('data-origtext')) {
          na.setAttribute('data-origtext', na.textContent);
          na.textContent = '?';
        }
        gap.appendChild(sel);
        // MathQuill marks .mq-root-block aria-hidden; unhide the path down to
        // the select (as MathQuill does for inner fields), hiding other siblings
        var node = sel;
        while (node.parentNode && !node.classList.contains('mq-root-block')) {
          node = node.parentNode;
        }
        // node is now the root block (or top of tree); walk back down
        var path = [];
        for (var n = sel; n && n !== node.parentNode; n = n.parentNode) { path.push(n); }
        path.reverse().forEach(function (anc) {
          if (anc.nodeType === 1 && anc.getAttribute('aria-hidden') === 'true') {
            anc.removeAttribute('aria-hidden');
            Array.prototype.forEach.call(anc.children, function (ch) {
              if (path.indexOf(ch) === -1) { ch.setAttribute('aria-hidden', 'true'); }
            });
          }
        });
        // keep MathQuill from cancelling the mouse/touch events the select needs to open
        ['mousedown', 'touchstart', 'click', 'dblclick'].forEach(function (evt) {
          gap.addEventListener(evt, function (e) { e.stopPropagation(); });
        });
      });
      for (var i=0;i<origmap.length;i++) {
        var qnref = origmap[i];
        // move keys
        var keysrc = $("#qn"+qnref+",#mqinput-qn"+qnref).first();
        var keywrap = keysrc.next(".keywrap");
        if (keywrap.length == 0) {
          keywrap = keysrc.next().next(".keywrap");
        }
        if (keywrap.length > 0) {
          $("#mqinner-qn"+qnref+",.mqinnerref"+qnref).after(keywrap);
        }
      }
    });
  } else {
    mqfillinRestoreSelects($(baseel).find(".mqinnerfillin"));
    $(baseel).find(".mqinnerfillin > .mqfillin-alt").show();
    $(baseel).find(".mqinnerfillin > .mqfillin-mq, .mqfillin-warn").hide();
    $(baseel).find(".mq-editable-field[id^=mqinner-qn],.mqfillin-mq .mqinnerboxed").each(function(i,el) {
      var qnref;
      if ($(el).hasClass("mqinnerboxed")) {
        qnref = el.className.match(/mqinnerref(\d+)/)?.[1];
      } else {
        qnref = el.id.substring(10);
      }
      if ($(el).next().hasClass("keywrap")) {
        var key = $(el).next();
        if ($("#mqinput-qn"+qnref).length > 0) {
          $("#mqinput-qn"+qnref).after(key);
        } else {
          $("#qn"+qnref).after(key);
        }
      }
    });
  }
}

function setupDraw(qn) {
  var la = document.getElementById("qn"+qn).value;
  var laarr, i;
  var laarr = la.split(';;');
  var todraw = [];
  for (i=0; i<laarr.length; i++) {
    if (i==5) {
      laarr[i] = '[' + laarr[i].replace(/&quot;/g,'"') + ']';
    } else {
      laarr[i] = '[' + laarr[i].replace(/\(/g,'[').replace(/\)/g,']') + ']';
      if (i==0 && laarr[i].length > 2) {
        laarr[i] = '[' + laarr[i].replace(/;/g, '],[') + ']';
      }
    }
    if (laarr[i] === '') {
      todraw[i] = [];
    } else {
      try {
        todraw[i] = JSON.parse(laarr[i]);
      } catch (e) {
        todraw[i] = [];
      }
    }
  }
  window.drawla[qn] = todraw;
  window.canvases[qn] = allParams[qn].canvas;
  imathasDraw.initCanvases(qn);
  var drawtools = document.getElementById('drawtools'+qn);
  if (drawtools) {
    drawtools.addEventListener('click', function(event) {
      var target = event.target;
      if (target.hasAttribute('data-drawaction')) {
        var action = target.getAttribute('data-drawaction');
        var qn = target.getAttribute('data-qn');
        if (action === 'clearcanvas') {
          imathasDraw.clearcanvas(qn);
        } else if (action === 'settool') {
          var val = target.getAttribute('data-val');
          imathasDraw.settool(target, qn, val);
        }
      }
    });
    if (document.getElementById('drawdual'+qn) === null) {
      $("#qnwrap"+qn+" .drawcanvas").before($('<span>', {class: 'sr-only', text: _('If you are using a screenreader, you should enable the keyboard drawing entry alternative in user preferences')}));
    }
  }
  $("#drawdual"+qn+" .drawmodebtn").off("click.drawmode").on("click.drawmode", function() {
    imathasDraw.toggleDualMode(qn);
  });
  $("#qn"+qn).parent().find(".a11ydrawadd:not(.inited)").off("click.adda11ydraw").on("click.adda11ydraw", function(event) {
    var qn = event.target.getAttribute('data-qn');
    $(event.target).addClass("inited");
    imathasDraw.adda11ydraw(qn);
  });
}

function initMultAns(qn) {
  var hasnone = $("#qnwrap"+qn).attr('data-multans') == 'hasnone';
  if (hasnone) {
    var boxes = $('input[name^="qn'+qn+'["]');
    boxes.on('change', function () {
      if (this.checked && this.value == boxes.length-1) {
        boxes.not(':last').prop('checked', false);
      } else if (this.checked) {
        boxes.last().prop('checked', false);
      }
    });
  }
}

function initMolecule(qn) {
  if (typeof Kekule === 'undefined') {
    var curqn = qn;
    setTimeout( function(){ initMolecule(curqn);}.bind(this), 100);
    return;
  }
  // ref: https://partridgejiang.github.io/Kekule.js/documents/tutorial/examples/composer.html
  allKekule[qn] = new Kekule.Editor.Composer(document.getElementById("chemdraw" + qn));
  allKekule[qn]
    .setEnableOperHistory(true)
    .setEnableLoadNewFile(false)
    .setEnableCreateNewDoc(false)
    .setAllowCreateNewChild(false)
    .setCommonToolButtons(["undo", "redo", "copy", "cut", "paste", "zoomIn", "reset", "zoomOut", ]) 
    .setChemToolButtons(["manipulate", "erase", "bond", "atomAndFormula", "ring", "charge"])
    .setStyleToolComponentNames([]);
  if (allParams[qn].displayformat === 'condensed') {
    var renderconfig = new Kekule.Render.Render2DConfigs();
    renderconfig.getMoleculeDisplayConfigs().setDefMoleculeDisplayType(Kekule.Render.MoleculeDisplayType.CONDENSED);
    allKekule[qn].setRenderConfigs(renderconfig);
  }
  allKekule[qn].getEditor().on('editObjsUpdated', function(e) {
    processMolecule(qn);
  });
  if (allParams[qn].chemla) {
    allKekule[qn].setChemObj(Kekule.IO.loadFormatData(allParams[qn].chemla, "cml"));
    window.setTimeout(function () {
      let editor = allKekule[qn].getEditor();  // suppose this.widget is a composer
      editor.scrollClientToObject(editor.getChemObj().getChildren());  // centers the current loaded molecules (childen of chemDocument)
    }, 100);


    /*  
    Notes:
    
Hi @sowiso, you can change the default size of chem document by the config object of editor:

composer.getEditorConfigs().getChemSpaceConfigs().setDefScreenSize2D({x: 600, y: 400});
composer.newDoc();
Or using the changeChemSpaceScreenSize method to modify the screen size of an opened document:

composer.getEditor().changeChemSpaceScreenSize({x: 600, y: 400});


The following code may help to shrink the large structures to fit the client of composer:

var editor = composer.getEditor();
var objBox = editor.getObjectsContainerBox(editor.getChemSpace().getChildren());
var visualBox = chemEditor.getVisibleClientScreenBox();
if (objBox && visualBox)
{
  var sx = (visualBox.x2 - visualBox.x1) / (objBox.x2 - objBox.x1);
  var sy = (visualBox.y2 - visualBox.y1) / (objBox.y2 - objBox.y1);
  var ratio = Math.min(sx, sy);
  if (ratio < 1)
  {
    chemEditor.setZoom(chemEditor.getCurrZoom() * ratio);
    chemEditor.scrollClientToObject(chemEditor.getChemSpace().getChildren());
  }
}



    */
    
  }
  var SAel = document.getElementById('chemsa' + qn);
  if (SAel) { // has show answer el
    var chemSAViewer = new Kekule.ChemWidget.Viewer(SAel, null, Kekule.Render.RendererType.R2D);
    chemSAViewer.setEnableToolbar(false)
      .setPadding(20)
      .setChemObj(Kekule.IO.loadFormatData(SAel.getAttribute('data-cmldata'), "cml"));
    if (allParams[qn].displayformat === 'condensed') {
      chemSAViewer.setMoleculeDisplayType(Kekule.Render.Molecule2DDisplayType.CONDENSED);
    }
  }
}

function isBlank(str) {
	return (!str || 0 === str.length || /^\s*$/.test(str));
}
function editdebit(e) {
  var el = e.target;
	//var descr = $('#qn'+(el.id.substr(2)*1 - 1));
	var descr = $(el).closest('tr').find("input").first();
	if (!isBlank(el.value) && descr.hasClass("iscredit")) {
    var leftpad = descr.css('padding-left');
		if (descr.is('select')) {
			descr.css('margin-right',20);
		} else {
			descr.width('');
		}
		descr.css('padding-left','');
		descr.removeClass("iscredit");
	}
}
function editcredit(e) {
  var el = e.target;
	//var descr = $('#qn'+(el.id.substr(2)*1 - 2));
	var descr = $(el).closest('tr').find("input").first();
	if (!isBlank(el.value) && !descr.hasClass("iscredit")) {
    var leftpad = parseInt(descr.css('padding-left'));
		if (descr.is('select')) {
			descr.css('margin-right',0);
		} else {
			descr.width(descr.width()-20);
		}
		descr.css('padding-left',20+leftpad);
		descr.addClass("iscredit");
	}
}
function initcreditboxes() {
	$('.creditbox').each(function(i, el) {
		editcredit({target: el});
	});
}

var LivePreviews = [];
function setupLivePreview(qn, skipinitial) {
    if (mathRenderer=="MathJax" && (!window.MathJax || (!window.MathJax.Hub && !window.MathJax.typesetPromise))) {
        var thisqn = qn; var thisskipinitial = skipinitial;
        setTimeout(100, function() { setupLivePreview(thisqn, thisskipinitial)});
        return;
    }
	if (!LivePreviews.hasOwnProperty(qn)) {
		if (mathRenderer=="MathJax" || mathRenderer=="Katex") {
			LivePreviews[qn] = {
			  delay: (mathRenderer=="MathJax"?100:0),   // delay after keystroke before updating
			  finaldelay: 1000,
			  preview: null,     // filled in by Init below
			  buffer: null,      // filled in by Init below

			  timeout: null,     // store setTimout id
			  finaltimeout: null,  // setTimeout id for clicking preview
			  mjRunning: false,  // true when MathJax is processing
			  mjPending: false,  // true when a typeset has been queued
              oldText: null,     // used to check if an update is needed
              mjPromise: null,

			  //
			  //  Get the preview and buffer DIV's
			  //
			  Init: function(skipinitial) {
  				$("#p"+qn).css("positive","relative")
  					.append('<span id="lpbuf1'+qn+'" style="visibility:hidden;position:absolute;"></span>')
  					.append('<span id="lpbuf2'+qn+'" style="visibility:hidden;position:absolute;"></span>');
  				this.preview = document.getElementById("lpbuf1"+qn);
  				this.buffer = document.getElementById("lpbuf2"+qn);
                if (mathRenderer=="MathJax" && MathJax.typesetPromise) {
                    this.mjPromise = Promise.resolve();
                }
                if (!skipinitial) {
                    showPreview(qn);  //TODO: review this
                }
			  },

			  SwapBuffers: function () {
			    var buffer = this.preview, preview = this.buffer;
			    this.buffer = buffer; this.preview = preview;
			    buffer.style.visibility = "hidden"; buffer.style.position = "absolute";
			    preview.style.position = ""; preview.style.visibility = "";
			  },

			  Update: function (content) {
			    if (this.timeout) {clearTimeout(this.timeout)}
			    if (this.finaltimeout) {clearTimeout(this.finaltimeout)}
			    this.timeout = setTimeout(this.callback,this.delay);
			    this.finaltimeout = setTimeout(this.DoFinalPreview,this.finaldelay);
			  },

			  RenderNow: function(text, formatted) {
				  //called by preview button
            this.oldtext = text;
			      this.buffer.innerHTML = formatted ? text : this.preformat(text);
			      this.mjRunning = true;
			      this.RenderBuffer();
			  },
			  RenderBuffer: function() {
			      if (mathRenderer=="MathJax") {
              if (MathJax.typesetPromise && this.mjPromise) {
                this.mjPromise = this.mjPromise.then(function () {
                    //MathJax.typesetClear([this.buffer]);
                    MathJax.typesetPromise([this.buffer]).then(this.PreviewDone.bind(this));
                }.bind(this));
              } else if (parseInt(MathJax.version)===2) {
                MathJax.Hub.Queue(
                    ["Typeset",MathJax.Hub,this.buffer],
                    ["PreviewDone",this]
                );
              } 
			      } else if (mathRenderer=="Katex") {
			      	renderMathInElement(this.buffer);
				      this.PreviewDone();
			      }
			  },

			  DoFinalPreview: function() {
                $("#pbtn"+qn).trigger("click");
			  },

			  preformat: function(text) {
                var qtype = allParams[qn].qtype;
                var calcformat = allParams[qn].calcformat;
                return preformat(qn, text, qtype, calcformat);
			  },

			  CreatePreview: function () {
			    this.timeout = null;
			    if (this.mjPending) return;
			    var text = document.getElementById("qn"+qn).value;
			    if (text === this.oldtext) return;
			    if (this.mjRunning) {
                  this.mjPending = true;
                  if (this.mjPromise) {
                    this.mjPromise = this.mjPromise.then(this.CreatePreview().bind(this));
                  } else if (MathJax.Hub && parseInt(MathJax.version)===2) {
                    MathJax.Hub.Queue(["CreatePreview",this]);
                  }
			    } else {
			      this.oldtext = text;
			      this.buffer.innerHTML = "`"+htmlEntities(this.preformat(text))+"`";
			      this.mjRunning = true;
			      this.RenderBuffer();
			    }
			  },

			  PreviewDone: function () {
			    this.mjRunning = this.mjPending = false;
			    this.SwapBuffers();
			    //updateeeddpos();  //TODO: re-enable later
			    updateehpos();
			  }

            };
            if (mathRenderer=="MathJax" && typeof MathJax != "undefined" && !MathJax.typesetPromise) {
                LivePreviews[qn].callback = MathJax.Callback(["CreatePreview",LivePreviews[qn]]);
				LivePreviews[qn].callback.autoReset = true;  // make sure it can run more than once
            } else {
                LivePreviews[qn].callback = function() { LivePreviews[qn].CreatePreview(); };
            }
			LivePreviews[qn].Init(skipinitial);
		} else {
			LivePreviews[qn] = {
				finaldelay: 1000,
				finaltimeout: null,  // setTimeout id for clicking preview

				Update: function (content) {
          if (this.finaltimeout) {clearTimeout(this.finaltimeout)}
				  this.finaltimeout = setTimeout(this.DoFinalPreview,this.finaldelay);
        },

				  RenderNow: function(text) {
				      var outnode = document.getElementById("p"+qn);
				      outnode.innerHTML = htmlEntities(text);
				      rendermathnode(outnode);
				  },

				  DoFinalPreview: function() {
            $("#pbtn"+qn).trigger("click");
				  }
			}
		}
	}
}

function updateLivePreview(event) {
	var qn = event.target.id.substr(2);
	setupLivePreview(qn);
	LivePreviews[qn].Update();
}

function clearLivePreviewTimeouts() {
  for (var i in LivePreviews) {
    clearTimeout(LivePreviews[i].finaltimeout);
  }
}

function normalizemathunicode(str) {
	str = str.replace(/[\x00-\x09\x0B\x0C\x0E-\x1F\x7F]/g, "");
	str = str.replace(/\u2013|\u2014|\u2015|\u2212/g, "-");
	str = str.replace(/\u2044|\u2215/g, "/");
	str = str.replace(/∞/g,"oo").replace(/≤/g,"<=").replace(/≥/g,">=").replace(/∪/g,"U");
	str = str.replace(/±/g,"+-").replace(/÷/g,"/").replace(/·|✕|×|⋅/g,"*");
	str = str.replace(/√/g,"sqrt").replace(/∛/g,"root(3)");
	str = str.replace(/⁰/g,"^0").replace(/¹/g,"^1").replace(/²/g,"^2").replace(/³/g,"^3").replace(/⁴/g,"^4").replace(/⁵/g,"^5").replace(/⁶/g,"^6").replace(/⁷/g,"^7").replace(/⁸/g,"^8").replace(/⁹/g,"^9");
	str = str.replace(/\u2329/g, "<").replace(/\u232a/g, ">");
	str = str.replace(/₀/g,"_0").replace(/₁/g,"_1").replace(/₂/g,"_2").replace(/₃/g,"_3");
	str = str.replace(/\b(OO|infty)\b/gi,"oo").replace(/°/g,'degree');
	str = str.replace(/θ/g,"theta").replace(/ϕ/g,"phi").replace(/φ/g,"phi").replace(/π/g,"pi").replace(/σ/g,"sigma").replace(/μ/g,"mu")
	str = str.replace(/α/g,"alpha").replace(/β/g,"beta").replace(/γ/g,"gamma").replace(/δ/g,"delta").replace(/ε/g,"epsilon").replace(/κ/g,"kappa");
	str = str.replace(/λ/g,"lambda").replace(/ρ/g,"rho").replace(/τ/g,"tau").replace(/χ/g,"chi").replace(/ω/g,"omega");
	str = str.replace(/Ω/g,"Omega").replace(/Γ/g,"Gamma").replace(/Φ/g,"Phi").replace(/Δ/g,"Delta").replace(/Σ/g,"Sigma");
    str = str.replace(/&(ZeroWidthSpace|nbsp);/g, ' ').replace(/\u200B/g, ' ');
    str = str.replace(/degree\s+s\b/g,'degree');
    // remove extra parens on numbers, like roots and logs
    str = str.replace(/\(\((-?\d+)\)\)/g, '($1)');
	return str;
}

function htmlEntities(str) {
  return str.replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/&/g,'&amp;');
}

/**
 * Called on preview button click on livepreview timeout
 * Displays rendered preview, along with
 */
function showPreview(qn) {
  var params = allParams[qn];
  var outstr = '';
  var res = processByType(qn);
  if (res.str) {
    outstr += '`' + htmlEntities(res.str) + '`';
  }
  if (res.dispvalstr && res.dispvalstr != '' && params.calcformat.indexOf('showval')!=-1) {
    outstr += (outstr==''?'':' &asymp; ') + '`' + htmlEntities(res.dispvalstr) + '`';
  }
  if (res.err && res.err != '' && res.str != '') {
    outstr += (outstr=='``')?'':'. ' + '<span class=noticetext>' + res.err + '</span>';
  }
  if (LivePreviews.hasOwnProperty(qn)) {
    LivePreviews[qn].RenderNow(outstr, true);
  } else {
    var previewel = document.getElementById('p'+qn);
    previewel.innerHTML = outstr;
    rendermathnode(previewel);
  }
  a11ypreview(outstr);
}

function a11ypreview(str) {
  var el = $("<div>",{class:"inactive"}).html(str).appendTo("body")[0];
  rendermathnode(el, function () {
    var arialiveel = document.getElementById('arialive');
    arialiveel.innerHTML = '';
    el.className = '';
    // replace mathjax spans with aria-label
    $(el).find("[aria-label]").each(function(i,e) {
      $(e).html($(e).attr("aria-label"));
    });
    arialiveel.appendChild(el);
  });
}

var MQsyntaxtimer = null;
/**
 * Called on MathQuill edit
 * @param   id  mathquill element id, mqinput-qn#
 * @param   str the asciimath string entered
 */
function syntaxCheckMQ(id, str) {
  clearTimeout(MQsyntaxtimer);
  var qn = parseInt(id.replace(/.*qn(\d+)\b.*/g,'$1'));
  MQsyntaxtimer = setTimeout(function() { showSyntaxCheckMQ(qn);}, 1000);
}

function showSyntaxCheckMQ(qn) {
  var params = allParams[qn];
  var res = processByType(qn);
  var outstr = '';
  var outerr = ' ';
  if (res.dispvalstr && res.dispvalstr != '' && res.dispvalstr != 'NaN' && params.calcformat && params.calcformat.indexOf('showval')!=-1) {
    outstr += '`' + htmlEntities(res.str) + '`';
    if (params.qtype == 'calcmatrix' || params.qtype == 'calccomplexmatrix' || (params.qtype == 'calcinterval' && params.calcformat.match(/inequality/))) {
        outstr += ' &asymp; `' + htmlEntities(res.dispvalstr) + '` ';
    } else {
        outstr += ' &asymp; ' + htmlEntities(res.dispvalstr) + ' ';
    }
  }
  if (res.err && res.err != '' && res.str != '') {
    outstr += '<span class=noticetext>' + res.err + '</span>';
    outerr += res.err;
  }
  if (LivePreviews.hasOwnProperty(qn) && (mathRenderer=="MathJax" || mathRenderer=="Katex")) {
    LivePreviews[qn].RenderNow(outstr, true);
  } else {
    var previewel = document.getElementById('p'+qn);
    if (previewel) {
        previewel.innerHTML = outstr;
        rendermathnode(previewel);
    }
  }
  if ($('#qn'+qn).closest('.mqinnerfillin').length > 0) {
    var wrapper = $('#qn'+qn).closest('.mqinnerfillin');
    if (!wrapper.find('.mqfillin-alt').is(':visible')) {
      wrapper.find('.mqfillin-err').empty().append(wrapper.find('.mqfillin-alt .noticetext'));
    }
  }
  if (document.getElementById("qn"+qn)) {
    var MQ = MathQuill.getInterface(MathQuill.getInterface.MAX);
    var mqel = document.getElementById("mqinput-qn"+qn);
    if (mqel && mqel.className.indexOf('disabled') == -1) {
      var mf = MQ.MathField(mqel);
      mf.setAriaPostLabel(outerr, 5);
    }
  } else {
    a11ypreview(outstr);
  }
}

/**
 * Takes a form element as input. Runs presubmit on everything
 * and adds the elements to the form.
 */
function preSubmitForm(form) {
  var presub;
  for (var qn in allParams) {
    // reuse existing if there is one
    var ex;
    presub = preSubmit(qn);
    if (presub === false) {
      continue;
    }
    if (ex = document.getElementById('qn' + qn + '-val')) {
      ex.value = presub;
    } else {
      var el = document.createElement('input');
      el.type = 'hidden';
      el.name = 'qn' + qn + '-val';
      el.value = presub;
      form.appendChild(el);
    }
  }
}

/**
 * For pre-submission, gets the numeric string to append to form as
 * qn$qn-val
 */
function preSubmit(qn) {
  var sb = qsbForQref(qn);
  if (sb) {
    return sb.presub[String(qn)] || false;
  }
  var res = processByType(qn);
  if (res.submitstr) {
    return res.submitstr;
  } else {
    return false;
  }
}

function preSubmitString(name, str) {
  var sb = qsbForName(name);
  if (sb) {
    // the frame's value for it, if this is still the value it sent
    return (sb.vals[name] === str && sb.subvals.hasOwnProperty(name)) ? sb.subvals[name] : str;
  }
  var qn = parseInt(name.substr(2));
  if (!allParams.hasOwnProperty(qn)) {
    return str;
  }
  var params = allParams[qn];
  str = normalizemathunicode(str);
  str = str.replace(/^\s+/,'').replace(/\s+$/,'');
  if (params.qtype == 'numfunc' && name.substr(0,2) != 'qs') {
    str = AMnumfuncPrepVar(qn, str)[3];
  }
  if (str.length > 30000) {
    str = str.substr(0,30000);
  }
  return str;
}

function processValue(qn, params, str) {
  var res = {};
  var format = params.calcformat || '';
  str = normalizemathunicode(str);
  str = str.replace(/^\s+/,'').replace(/\s+$/,'');
  if (str.match(/^\s*$/)) {
    return {str: '', dispvalstr: '', displvalstr: '', submitstr: '', err: ''};
  } else if (str.match(/^\s*DNE\s*$/i)) {
    return {str: 'DNE', dispvalstr: '', displvalstr: '', submitstr: 'DNE', err: ''};
  } else if (str.match(/^\s*oo\s*$/i)) {
    return {str: 'oo', dispvalstr: '', displvalstr: '', submitstr: 'oo', err: ''};
  } else if (str.match(/^\s*\+oo\s*$/i)) {
    return {str: '+oo', dispvalstr: '', displvalstr: '', submitstr: '+oo', err: ''};
  } else if (str.match(/^\s*-oo\s*$/i)) {
    return {str: '-oo', dispvalstr: '', displvalstr: '', submitstr: '-oo', err: ''};
  }
  switch (params.qtype) {
    case 'number':
      res = processNumber(str, format);
      break;
    case 'calculated':
      res = processCalculated(str, format);
      break;
    case 'interval':
    case 'calcinterval':
      res = processCalcInterval(str, format, params.vars);
      break;
    case 'ntuple':
    case 'calcntuple':
    case 'complexntuple':
    case 'calccomplexntuple':
    case 'algntuple':
      res = processCalcNtuple(qn, str, format, params.qtype);
      break;
    case 'complex':
    case 'calccomplex':
      res = processCalcComplex(str, format);
      break;
    case 'numfunc':
      res = processNumfunc(qn, str, format);
      break;
    case 'matrix':
    case 'complexmatrix':
      res = processCalcMatrix(qn, str, format, params.qtype);
      break;
    case 'calcmatrix':
    case 'calccomplexmatrix':
    case 'algmatrix':
      res = processCalcMatrix(qn, str, format, params.qtype);
      break;
  }
  res.str = preformat(qn, str, params.qtype, format);
  return res;
}

function checkInput(params, val) {
  var qn = '__test__';
  allParams[qn] = params;
  var res;
  try {
    if (params.hasOwnProperty('matrixsize')) {
      res = processSizedMatrix(qn, Array.isArray(val) ? val : []);
    } else {
      res = processValue(qn, params, String(val));
    }
  } finally {
    delete allParams[qn];
  }
  return res;
}

/**
 * Processes each question type.  Return object has:
 *   .str:  the input, formatted for rendering
 *   .dispvalstr: the evaluated string, formatted for display
 *   .submitstr: the evaluated answer, formatted for submission
 */
function processByType(qn) {
  if (!allParams.hasOwnProperty(qn)) {
    return false;
  }
  var params = allParams[qn];
  var res = {};
  if (params.qtype == 'draw') {
    imathasDraw.encodea11ydraw();
    return {};
  } else if (params.qtype == 'choices' || params.qtype == 'multans' || params.qtype == 'matching') {
    return {};
  } else if (params.hasOwnProperty('matrixsize')) {
    res = processSizedMatrix(qn);
  } else if (params.qtype == 'molecule') {
    processMolecule(qn);
    return {};
  } else {
    var el = document.getElementById('qn'+qn);
    if (!el) {
      return false;
    }
    res = processValue(qn, params, el.value);
  }
  return res;
}



/**
 * Formats the string for rendering
 */
function preformat(qn, text, qtype, calcformat) {
  text = normalizemathunicode(text);
  if (qtype.match(/interval/)) {
    if (!calcformat.match(/inequality/)) {
      text = text.replace(/U/g,"uu");
    } else {
      text = AMnumfuncPrepVar(qn, text)[1];
      text = text.replace(/<=/g,' le ').replace(/>=/g,' ge ').replace(/</g,' lt ').replace(/>/g,' gt ');
      if (text.match(/all\s*real/i)) {
        text = "text("+text+")";
      }
    }
  } else if (qtype == 'numfunc' || qtype == 'algmatrix') {
    text = AMnumfuncPrepVar(qn, text)[1];
  } else if (qtype == 'algntuple') {
    text = AMnumfuncPrepVar(qn, text)[1];
    text = text.replace(/<+/g, '(:').replace(/>+/g, ':)');
  } else if (qtype == 'calcntuple') {
    text = text.replace(/<+/g, '(:').replace(/>+/g, ':)');
  } else if (qtype == 'calculated') {
    if (calcformat.indexOf('list')==-1 && calcformat.indexOf('set')==-1 && commasep) {
      text = text.replace(/(\d)\s*,\s*(?=\d{3}\b)/g,"$1");
    }
    if (calcformat.indexOf('scinot')!=-1) {
      text = text.replace(/(x|X|\u00D7)/,"xx");
    }
  }
  text = text.replace(/[^\u0000-\u007f]/g, '?');
  return text;
}

var greekReStr = 'varepsilon|vartheta|epsilon|upsilon|lambda|varphi|omega|theta|alpha|gamma|delta|sigma|Delta|Gamma|Lambda|Omega|Sigma|Theta|beta|epsi|iota|kappa|zeta|chi|eta|phi|psi|rho|tau|Phi|Psi|mu|nu|pi|xi|Pi|Xi';
var greekExactRe = new RegExp('^(?:' + greekReStr + ')$');

var numfuncMathFuncs = [
  'arcsinh','arccosh','arctanh','arcsech','arccsch','arccoth',
  'argsinh','argcosh','argtanh','argsech','argcsch','argcoth',
  'arsinh','arcosh','artanh','arsech','arcsch','arcoth',
  'arcsin','arccos','arctan','arcsec','arccsc','arccot',
  'sinh','cosh','tanh','sech','csch','coth',
  'sqrt','root','sign','exp',
  'sin','cos','tan','sec','csc','cot','abs','log','ln','pi'
];
var numfuncMathFuncIdx = {};
for (var _fi = 0; _fi < numfuncMathFuncs.length; _fi++) {
  numfuncMathFuncIdx[numfuncMathFuncs[_fi]] = _fi;
}

function formatVarForAsciiMath(v) {
  var out = v.replace(/_\(([a-zA-Z0-9]+|(?:hat|bar|vec|tilde|dot|ddot)\([^()]+\))\)/g, '_$1');
  out = out.replace(/(?<![a-zA-Z])(hat|bar|vec|tilde|dot|ddot)\(|([a-zA-Z0-9]{2,})/g, function(m, acc, w) {
    if (acc) { return m; }
    if (/^\d+$/.test(w) || greekExactRe.test(w)) { return w; }
    return '"' + w + '"';
  });
  if (v.indexOf(' ') !== -1 || /\)[a-zA-Z]/.test(v)) {
    return '{:' + out + ':}';
  }
  return out;
}

function AMnumfuncPrepVar(qn,str) {
  var vars = (typeof allParams[qn].vars === 'string') ? [allParams[qn].vars] : allParams[qn].vars.slice();
  var fvars = allParams[qn].fvars ? allParams[qn].fvars.slice() : [];
  vars.push("DNE");

  var qtype = allParams[qn].qtype || '';
  var calcformat = allParams[qn].calcformat || '';
  var caseSensAll = !!calcformat.match(/casesensitivevars/);
  var foundaltcap = [];
  var i, j;
  for (i = 0; i < vars.length; i++) {
    if (vars[i] === "E" || vars[i] === "e") {
      foundaltcap[i] = true;
    } else {
      foundaltcap[i] = caseSensAll;
      for (j = 0; !foundaltcap[i] && j < vars.length; j++) {
        if (i !== j && vars[j].toLowerCase() === vars[i].toLowerCase() && vars[j] !== vars[i]) {
          foundaltcap[i] = true;
        }
      }
    }
  }

  var varJoined = vars.join(',');
  if (varJoined.indexOf('lambda') !== -1) {
    str = str.replace(/lamda/g, 'lambda');
  }
  if (/\(.+\)/.test(varJoined) && qtype !== 'algmatrix' && qtype !== 'algntuple') {
    str = str.replace(/\(\(([^\(]*?)\)\)/g, '($1)');
  }

  // 1. Bare single-atom accents (vecx, vec x, hat alpha) -> vec(x), hat(alpha)
  var accMatches = varJoined.match(/(?<![a-zA-Z])(hat|bar|vec|tilde|dot|ddot)(?=\()/g);
  if (accMatches) {
    var accList = accMatches.filter(function(a, idx) { return accMatches.indexOf(a) === idx; }).join('|');
    str = str.replace(
      new RegExp('(?<![a-zA-Z])(' + accList + ')\\s*(' + greekReStr + '|\\d+|[a-zA-Z])', 'g'),
      '$1($2)'
    );
  }

  // 2. Unwrap single-atom subscript parens: F_(w), F_(alpha), F_(12), p_(hat(x))
  var singleSubRe = new RegExp('_\\((' + greekReStr + '|\\d+|[a-zA-Z0-9]|(?:hat|bar|vec|tilde|dot|ddot)\\([^()]+\\))\\)(\\w?)', 'g');
  function unwrapSingleSub(s) {
    return s.replace(singleSubRe, function(m, sub, next) {
      var sp = (next && /[a-zA-Z0-9]$/.test(sub)) ? ' ' : '';
      return '_' + sub + sp + next;
    });
  }
  if (varJoined.indexOf('_') !== -1) {
    str = unwrapSingleSub(str);
  }
  var normVars = vars.map(unwrapSingleSub);
  var normSet = {};
  for (i = 0; i < normVars.length; i++) { normSet[normVars[i]] = true; }

  // 3. Per-variable normalizations (multi-char subscripts, space after ')', compound spaces)
  for (i = 0; i < vars.length; i++) {
    var nv = normVars[i];
    if (!nv || nv === 'DNE') { continue; }
    var flags = foundaltcap[i] ? 'g' : 'gi';

    // Bare multi-char subscript (e.g. F_force, Delta F_force): also accept MathQuill's F_(force)
    var sm = nv.match(/_([a-zA-Z0-9]{2,})/g);
    if (sm) {
      var allowNoSp = (nv.indexOf(' ') !== -1) && !nv.split(/\s+/).every(function(p) { return normSet.hasOwnProperty(p); });
      for (j = 0; j < sm.length; j++) {
        var sub = sm[j].substring(1);
        if (/^\d+$/.test(sub) || greekExactRe.test(sub)) { continue; }
        var withParen = nv.replace('_' + sub, '_(' + sub + ')');
        var pat = allowNoSp
          ? withParen.split(/\s+/).map(escapeRegExp).join('\\s*')
          : escapeRegExp(withParen);
        var endAlnum = /[a-zA-Z0-9]$/.test(nv);
        str = str.replace(new RegExp(pat + '(\\w?)', flags), function(m, nxt) {
          return nv + (nxt && endAlnum ? ' ' + nxt : nxt);
        });
      }
    }

    // Parenthesized multi-char subscript (e.g. F_(force) vs F_(ab)):
    // accept bare F_force only when unambiguous against other variables
    if (/_\(([a-zA-Z0-9]{2,})\)/.test(nv)) {
      var bare = nv.replace(/_\(([a-zA-Z0-9]{2,})\)/g, '_$1');
      var bareLow = bare.toLowerCase();
      var others = [];
      var ambig = false;
      for (j = 0; j < normVars.length; j++) {
        if (j === i || !normVars[j] || vars[j] === 'DNE') { continue; }
        var ov = normVars[j];
        others.push(ov);
        if (ov.indexOf('_') !== -1 && ov.length < bare.length) {
          if (foundaltcap[j] ? bare.indexOf(ov) === 0 : bareLow.indexOf(ov.toLowerCase()) === 0) {
            ambig = true;
          }
        }
      }
      if (!ambig && others.length > 0) {
        others.sort(function(a, b) { return b.length - a.length; });
        var otherRe = new RegExp('^(?:' + others.map(escapeRegExp).join('|') + ')+$', foundaltcap[i] ? '' : 'i');
        ambig = otherRe.test(bare);
      }
      if (!ambig) {
        str = str.replace(new RegExp(escapeRegExp(bare), flags), nv);
      }
    }

    // Optional space after ')' inside variable (e.g. vec(a) F_w -> vec(a)F_w)
    var pm;
    if (nv.indexOf(' ') === -1 && (pm = nv.match(/^(.+\))([a-zA-Z].*)$/))) {
      if (!normSet.hasOwnProperty(pm[1]) || !normSet.hasOwnProperty(pm[2])) {
        str = str.replace(new RegExp(escapeRegExp(pm[1]) + '\\s+' + escapeRegExp(pm[2]), flags), nv);
      }
    }

    // Compound space-separated variable (e.g. "d x", "Delta F_w")
    if (nv.indexOf(' ') !== -1) {
      var parts = nv.split(/\s+/);
      str = str.replace(new RegExp(parts.map(escapeRegExp).join('\\s+'), flags), nv);
      if (!parts.every(function(p) { return normSet.hasOwnProperty(p); })) {
        var joined = parts.join('');
        str = str.replace(
          new RegExp('(?<![a-zA-Z])' + escapeRegExp(joined) + (/[a-zA-Z]$/.test(joined) ? '(?![a-zA-Z])' : ''), flags),
          nv
        );
      }
    }
  }

  // 4. Single-pass tokenization over normalized variables + math functions (longest first)
  var exactCS = {}, exactCI = {};
  var entries = [], varOnlyEntries = [];
  for (i = 0; i < normVars.length; i++) {
    var k = normVars[i];
    if (!k) { continue; }
    if (!exactCS.hasOwnProperty(k)) { exactCS[k] = i; }
    if (!foundaltcap[i] && !exactCI.hasOwnProperty(k.toLowerCase())) { exactCI[k.toLowerCase()] = i; }
    var ent = { pat: escapeRegExp(k), len: k.length, isVar: true };
    entries.push(ent);
    varOnlyEntries.push(ent);
  }
  for (i = 0; i < numfuncMathFuncs.length; i++) {
    entries.push({ pat: escapeRegExp(numfuncMathFuncs[i]), len: numfuncMathFuncs[i].length, isVar: false });
  }
  function byLenDesc(a, b) {
    return (b.len !== a.len) ? (b.len - a.len) : ((b.isVar ? 1 : 0) - (a.isVar ? 1 : 0));
  }
  entries.sort(byLenDesc);
  varOnlyEntries.sort(byLenDesc);
  var combinedRe = new RegExp(entries.map(function(e) { return e.pat; }).join('|'), 'gi');
  var varOnlyRe = varOnlyEntries.length ? new RegExp(varOnlyEntries.map(function(e) { return e.pat; }).join('|'), 'gi') : null;

  var reservedRe = /^(break|case|catch|continue|debugger|default|delete|do|else|finally|for|function|if|in|instanceof|new|return|switch|this|throw|try|typeof|var|void|while|with)$/;
  var dispVars = [], remapVars = [], evalVars = [];
  for (i = 0; i < vars.length; i++) {
    dispVars[i] = formatVarForAsciiMath(vars[i]);
    if (fvars.indexOf(vars[i]) === -1 && (/[^a-zA-Z0-9]/.test(vars[i]) || reservedRe.test(vars[i]))) {
      remapVars[i] = 'repvars' + i;
      evalVars[i] = ' repvars' + i + ' ';
    } else {
      remapVars[i] = vars[i];
      evalVars[i] = vars[i];
    }
  }

  function tokenize(chunk, re, allowFallback) {
    var dOut = '', eOut = '', sOut = '', last = 0, m;
    re.lastIndex = 0;
    while ((m = re.exec(chunk)) !== null) {
      if (m.index > last) {
        var gap = chunk.substring(last, m.index);
        dOut += gap; eOut += gap; sOut += gap;
      }
      var tok = m[0];
      var vi = exactCS.hasOwnProperty(tok) ? exactCS[tok]
        : (exactCI.hasOwnProperty(tok.toLowerCase()) ? exactCI[tok.toLowerCase()] : -1);
      if (vi !== -1) {
        dOut += '@v' + vi + '@';
        eOut += evalVars[vi];
        sOut += vars[vi];
      } else if (numfuncMathFuncIdx.hasOwnProperty(tok)) {
        dOut += '@f' + numfuncMathFuncIdx[tok] + '@';
        eOut += tok;
        sOut += tok;
      } else if (allowFallback && varOnlyRe && tok.length > 1) {
        var sub = tokenize(tok, varOnlyRe, false);
        dOut += sub[0]; eOut += sub[1]; sOut += sub[2];
      } else {
        dOut += tok; eOut += tok; sOut += tok;
      }
      last = m.index + tok.length;
    }
    if (last < chunk.length) {
      var tail = chunk.substring(last);
      dOut += tail; eOut += tail; sOut += tail;
    }
    return [dOut, eOut, sOut];
  }

  var res = tokenize(str, combinedRe, true);
  var dispstr = res[0], evalstr = res[1], submitstr = res[2];

  dispstr = dispstr.replace(/(@v\d+@)(@v\d+@)/g, "$1 $2");
  dispstr = dispstr.replace(/(@v\d+@)(@v\d+@)/g, "$1 $2");
  dispstr = dispstr.replace(/(@v(\d+)@|\d+(\.\d+)?)!(?!=)/g, '{:$&:}');
  dispstr = dispstr.replace(/@v(\d+)@/g, function(m, idx) { return dispVars[idx]; });
  dispstr = dispstr.replace(/(@f\d+@)/g, " $1");
  dispstr = dispstr.replace(/@f(\d+)@/g, function(m, idx) { return numfuncMathFuncs[idx]; });

  if (vars.indexOf('f') !== -1 && fvars.indexOf('f') === -1) {
    dispstr = dispstr.replace(/([^a-zA-Z]|^)f\^([\d\.]+)([^\d\.])/g, "$1f^$2{: :}$3");
    dispstr = dispstr.replace(/([^a-zA-Z]|^)f\s*\(/g, "$1f{: :}(");
  }
  if (vars.indexOf('g') !== -1 && fvars.indexOf('g') === -1) {
    dispstr = dispstr.replace(/([^a-zA-Z]|^)g\^([\d\.]+)([^\d\.])/g, "$1g^$2{: :}$3");
    dispstr = dispstr.replace(/([^a-zA-Z]|^)g\s*\(/g, "$1g{: :}(");
  }

  return [evalstr, dispstr, remapVars.join("|"), submitstr];
}

/**
 * Rounds values for showval display to 4 decimal places or 4 sigfigs, no trailing zeros.
 * @param number|array vals 
 * @returns 
 */
function roundForDisp(val) {
    if (Array.isArray(val)) {
        return val.map(roundForDisp);
    } else if (typeof val == 'number') {
        if (Math.abs(val) < 1) {
            return val.toPrecision(4).replace(/\.?0+(?=[eE]|$)/,'');
        } else {
            return val.toFixed(4).replace(/\.0+$/,'').replace(/(\.\d*[1-9])0+$/,'$1');
        }
    } else {
        return val;
    }
}

/**
 * Helpers for collecting, deduplicating, and formatting student warning messages.
 */
function addErr(errs, msg) {
  if (!msg) { return; }
  msg = msg.trim();
  if (msg === '') { return; }
  if (!/[.!?]$/.test(msg)) {
    msg += '.';
  }
  if (errs.indexOf(msg) === -1) {
    errs.push(msg);
  }
}

function addErrs(errs, msgs) {
  if (!msgs) { return; }
  if (Array.isArray(msgs)) {
    for (var i = 0; i < msgs.length; i++) {
      addErr(errs, msgs[i]);
    }
  } else {
    addErr(errs, msgs);
  }
}

function joinErrs(errs) {
  return errs.join(' ');
}

function formatMathParseError(errCode, errToken, format, allowVars, docomplex) {
  switch (errCode) {
    case 'empty':
      return '';
    case 'unknown_func':
      if (allowVars) {
        return _('Check your variables and function names - you might be using an incorrect variable or unrecognized function');
      }
      return _('Unrecognized function name');
    case 'unknown_word':
      if (allowVars) {
        return _('Check your variables - you might be using an incorrect one');
      }
      return _('Unexpected variable or unrecognized text');
    case 'unknown_symbol':
      if (errToken === ',') {
        return _('Invalid use of a comma');
      }
      if (errToken === '=') {
        return _('You gave an equation, not an expression');
      }
      if (errToken && !/[<>&"'`\\]/.test(errToken)) {
        return _('Unrecognized symbol: $1', errToken);
      }
      return _('Your answer contains an unrecognized symbol');
    case 'parens':
      return _('Unmatched parentheses or brackets');
    case 'missing_arg':
      return _('Missing input for function');
    case 'incomplete':
      return _('Your expression appears to be incomplete');
    case 'div_zero':
      return _('Division by zero is undefined');
    case 'domain':
      return docomplex
        ? _('Your expression cannot be evaluated')
        : _('Your expression cannot be evaluated as a real number');
    case 'overflow':
      return _('Value is too large to evaluate');
    case 'invalid_root_index':
      return _('Invalid root index');
    case 'syntax':
    default:
      return _('Could not understand this expression - check your syntax');
  }
}

/**
 *  These functions should return:
 *   .str:  the input, formatted for rendering
 *   .dispvalstr: the evaluated string, formatted for display
 *   .submitstr: the evaluated answer, formatted for submission
 */

 function processNumber(origstr, format) {
     var errs = [];
     origstr = origstr.replace(/^\s+|\s+$/g, '');
     var isSet = (format.indexOf('set') !== -1);
     var isList = (format.indexOf('list') !== -1);
     var workstr = origstr;
     if (isSet) {
        if (workstr.charAt(0) !== '{' || workstr.substr(-1) !== '}') {
            addErr(errs, _('Invalid set notation'));
        } else {
            workstr = workstr.slice(1, -1);
        }
     }
     var strs;
     if (isList || isSet) {
         strs = workstr.split(/\s*,\s*/);
     } else {
        if (commasep) {
          workstr = workstr.replace(/(\d)\s*,\s*(?=\d{3}(?!\d))/g, "$1");
        }
        if (workstr.match(/,/)) {
          addErr(errs, _('Invalid use of a comma'));
          return {
            err: joinErrs(errs),
            dispvalstr: origstr
          };
        }
        strs = [workstr];
     }
     var str;
     var isPercent = (format.match(/(^|,)\s*percent\s*(,|$)/) !== null && format.indexOf('units') === -1);
     for (var j=0;j<strs.length;j++) {
         str = strs[j];
         if ((isList || isSet) && str.trim() === '') {
             if (workstr.indexOf(',') !== -1) {
                 addErr(errs, _('Empty entry in list - check for an extra comma'));
             } else if (isSet) {
                 addErr(errs, _('Invalid set notation'));
             }
             continue;
         }
         if (isPercent) {
             if (str.match(/%\s*$/)) {
                 // strip the percent sign so the remainder can be checked as a number
                 str = str.replace(/\s*%\s*$/, '');
             } else {
                 addErr(errs, _('Missing percent sign'));
             }
         }
         if (format.indexOf('units')!=-1) {
             if (!str.match(/^\s*(-?\s*\d+\.?\d*|-?\s*\.\d+|-?\s*\d\.?\d*\s*(E|\*\s*10\s*\^)\s*[\-\+]?\d+)/)) {
                 addErr(errs, _('Answer must start with a number'));
             }
             // disallow (sq|cu|square|cubic|squared|cubed)^power
             if (str.match(/\b(sq|square|cu|cubic|squared|cubed)\s*\^\s*[\-\+]?\s*\d+/)) {
               addErr(errs, _('Invalid base for exponent'));
               str = str.replace(/\^/,'');
             }
             // disallow (sq|square|cu|cubic)per
             if (str.match(/\b(sq|square|cu|cubic)\s+per\b/)) {
               addErr(errs, _('Missing unit before "per"'));
               str = str.replace(/per\b/,'');
             }
             // disallow per(squared|cubed)
             if (str.match(/\bper\s+(squared|cubed)/)) {
               addErr(errs, _('Missing unit after "per"'));
               str = str.replace(/\bper/,'');
             }
             // strip unit^number (squared|cubed)
             str = str.replace(/([a-zA-Z]\w*\s*)(\^\s*[\-\+]?\s*\d+\s*)(?:squared|cubed)\b/g, '$1');
             // strip (sq|cu|square|cubic) unit and unit (squared|cubed) since those are valid
             str = str.replace(/(?:sq|square|cu|cubic)\s+([a-zA-Z]\w*)/g,'$1');
             str = str.replace(/([a-zA-Z]\w*)\s+(?:squared|cubed)/g,'$1');
             // "this per that" => this/that
             str = str.replace(/\sper\s/g,'/');
             // strip number
             str = str.replace(/^\s*(-?\s*\d\.?\d*\s*(E|\*\s*10\s*\^)\s*[\-\+]?\d+|-?\s*\d+\.?\d*|-?\s*\.\d+)\s*[\-\*]?\s*/,'');
             str = str.replace(/\s*\-\s*([a-zA-Z])/g,'*$1');
             str = str.replace(/\*\*/g,'^');
             str = str.replace(/\s*(\/|\^|\-)\s*/g,'$1');
             str = str.replace(/\(\s*(.*?)\s*\)\s*\//, '$1/').replace(/\/\s*\(\s*(.*?)\s*\)/,'/$1');
             str = str.replace(/\s*[\*\s]\s*/g,'*');
             // strip word^power since those are valid
             str = str.replace(/([a-zA-Z]\w*)\^[\-\+]?\d+/g, '$1');
             if (str.match(/\^/)) {
                 addErr(errs, _('Invalid exponents'));
                 str = str.replace(/\^/g,'');
             }
             if ((str.match(/\//g) || []).length > 1) {
                 addErr(errs, _('Only one division symbol allowed in the units'));
             }
             
             str = str.replace(/\//g,'*').replace(/^\s*\*/,'').trim();

             if (str.length > 0) {
               var unitsregexlongprefix = "(yotta|zetta|exa|peta|tera|giga|mega|kilo|hecto|deka|deca|deci|centi|milli|micro|nano|pico|fempto|atto|zepto|yocto)";
               var unitsregexabbprefix = "(Y|Z|E|P|T|G|M|k|h|da|d|c|m|u|n|p|f|a|z|y)";
               var unitsregexfull = /^(m|meter|metre|micron|angstrom|fermi|in|inch|inches|ft|foot|feet|mi|mile|furlong|yd|yard|s|sec|second|min|minute|h|hr|hour|day|week|mo|month|yr|year|fortnight|acre|ha|hectare|b|barn|L|liter|litre|cc|gal|gallon|cup|pt|pint|qt|quart|tbsp|tablespoon|tsp|teaspoon|rad|radian|deg|degree|arcminute|arcsecond|grad|gradian|knot|kt|c|mph|kph|g|gram|gramme|t|tonne|Hz|hertz|rev|revolution|cycle|N|newton|kip|dyn|dyne|lb|pound|lbf|ton|J|joule|erg|lbft|ftlb|cal|calorie|eV|electronvolt|Wh|Btu|therm|W|watt|hp|horsepower|Pa|pascal|atm|atmosphere|bar|Torr|mmHg|umHg|cmWater|psi|ksi|Mpsi|C|coulomb|V|volt|farad|F|ohm|amp|ampere|A|T|tesla|G|gauss|Wb|weber|H|henry|lm|lumen|lx|lux|amu|dalton|Da|me|mol|mole|Ci|curie|R|roentgen|sr|steradian|Bq|becquerel|ls|lightsecond|ly|lightyear|AU|au|parsec|pc|solarmass|solarradius|degF|degC|degK|K)$/;
               //000 noprefix, noplural, sensitive
               //var unitsregex000 = "(in|mi|yd|min|h|hr|mo|yr|ha|gal|pt|qt|tbsp|tsp|rad|deg|grad|kt|c|mph|kph|rev|lbf|atm|mmHg|umHg|cmWater|psi|ksi|Mpsi|weber|amu|me|R|AU|au|degF|degC|degK|K)";
               //100 abb, noplural, sensitive
               var unitsregex100 = "(m|ft|s|b|cc|g|t|N|dyn|J|cal|eV|Wh|W|hp|Pa|C|V|F|A|T|G|Wb|H|lm|lx|Da|mol|M|Ci|sr|Bq|ls|ly|pc)";
               //001 noprefix, noplural, insensitive
               var unitsregex001 = "(inch|inches|lbft|ftlb|solarmass|solarradius)";
               //101 abb, noplural, insensitive
               var unitsregex101 = "(L|Hz|Btu)";
               //201 long, noplural, insensitive
               var unitsregex201 = "(fermi|foot|feet|sec|hertz|horsepower|Torr|gauss|lux)";
               //011 noprefix, plural, insensitive
               var unitsregex011 = "(micron|mile|furlong|yard|minute|hour|day|week|month|year|fortnight|acre|hectare|gallon|cup|pint|quart|tablespoon|teaspoon|radian|degree|gradian|knot|revolution|cycle|kip|lb|therm|atmosphere|roentgen)";
               //211 long, plural, insensitive
               var unitsregex211 = "(meter|metre|angstrom|second|barn|liter|litre|arcminute|arcsecond|gram|gramme|tonne|newton|dyne|pound|ton|joule|erg|calorie|electronvolt|watt|pascal|coulomb|volt|farad|ohm|amp|ampere|tesla|weber|henry|lumen|dalton|mole|curie|steradian|becquerel|lightsecond|lightyear|parsec)";
               
               var unitsregexfull100 = new RegExp("^" + unitsregexabbprefix + "?" + unitsregex100 + "$");
               var unitsregexfull001 = new RegExp("^" + unitsregex001 + "$", 'i');
               var unitsregexfull101 = new RegExp("^" + unitsregexabbprefix + "?" + unitsregex101 + "$", 'i');
               var unitsregexfull201 = new RegExp("^" + unitsregexlongprefix + "?" + unitsregex201 + "$", 'i');
               var unitsregexfull011 = new RegExp("^" + unitsregex011 + "s?$", 'i');
               var unitsregexfull211 = new RegExp("^" + unitsregexlongprefix + "?" + unitsregex211 + "s?$", 'i');

                 var pts = str.split(/\s*\*\s*/);
                 for (var i=0; i<pts.length; i++) {
                    // get matches
                    var unitsregexmatch = pts[i].match(unitsregexfull101);
                    let unitsbadcase = false;
                    // It should have three defined matches:  [fullmatch, prefix, unit]
                    if (unitsregexmatch && typeof unitsregexmatch[1] !== 'undefined') {
                        // check that the prefix match is case sensitive
                        var unitsregexabbprefixfull = new RegExp("^" + unitsregexabbprefix + "$");
                        if (!unitsregexabbprefixfull.test(unitsregexmatch[1])) {
                            unitsbadcase = true;
                        }
                     }
                     if ((!unitsregexfull.test(pts[i]) && !unitsregexfull100.test(pts[i]) && !unitsregexfull001.test(pts[i]) && !unitsregexfull101.test(pts[i]) && !unitsregexfull201.test(pts[i]) && !unitsregexfull011.test(pts[i]) && !unitsregexfull211.test(pts[i])) || unitsbadcase) {
                         addErr(errs, _('Unknown unit ') + '"' + htmlEntities(pts[i]) + '"');
                     }
                 }
             } else {
                 addErr(errs, _('Missing units'));
             }
         } else if (format.indexOf('integer')!=-1) {
             if (!str.match(/^\s*\-?\d+\s*$/)) {
                 addErr(errs, (isList || isSet)
                   ? _('A value in your answer is not an integer')
                   : _('This is not an integer'));
             }
         } else {
             if (!str.match(/^\s*(\+|\-)?(\d+\.?\d*|\.\d+|\d*\.?\d*\s*E\s*[\-\+]?\d+)\s*$/)) {
                 addErr(errs, (isList || isSet)
                   ? _('A value in your answer is not a decimal or integer value')
                   : _('This is not a decimal or integer value'));
             }
         }
     }
     return {
         err: joinErrs(errs),
         dispvalstr: origstr
     };
 }

function processCalculated(fullstr, format) {
  // give error instead.  fullstr = fullstr.replace(/=/,'');
  var errs = [];
  if (format.indexOf('allowplusminus')!=-1) {
    fullstr = fullstr.replace(/(.*?)\+\-(.*?)(,|$)/g, '$1+$2,$1-$2$3');
  }
  var isList = (format.indexOf('list') != -1);
  var isSet = (format.indexOf('set') != -1);
  var strarr;
  var workstr = fullstr;
  if (isSet) {
    if (fullstr.charAt(0) !== '{' || fullstr.slice(-1) !== '}') {
      addErr(errs, _('Invalid set notation'));
      workstr = fullstr.replace(/[\{\}]/g,'');
    } else {
      workstr = fullstr.slice(1, -1);
    }
    strarr = workstr.split(/,/);
  } else if (isList) {
    strarr = fullstr.split(/,/);
  } else {
    strarr = [fullstr];
  }
  var res, outvals = [], str;
  for (var sc=0;sc<strarr.length;sc++) {
    str = strarr[sc];
    if ((isList || isSet) && str.trim() === '') {
      if (workstr.indexOf(',') !== -1) {
        addErr(errs, _('Empty entry in list - check for an extra comma'));
      } else if (isSet) {
        addErr(errs, _('Invalid set notation'));
      }
      outvals.push(NaN);
      continue;
    }
    var itemErrs = [];
    addErrs(itemErrs, singlevalsyntaxcheck(str, format, (isList || isSet) ? 'part' : ''));
    addErrs(itemErrs, syntaxcheckexpr(str, format));
    res = singlevaleval(str, format);
    if (itemErrs.length === 0 && res[1]) {
      addErr(itemErrs, res[1]);
    }
    addErrs(errs, itemErrs);
    outvals.push(res[0]);
  }
  var dispstr = roundForDisp(outvals).join(', ');
  if (isSet) {
    dispstr = '{' + dispstr + '}';
  }
  return {
    err: joinErrs(errs),
    dispvalstr: dispstr,
    submitstr:  outvals.join(',')
  };
}

function processCalcInterval(fullstr, format, ineqvar) {
  var origstr = fullstr;
  fullstr = fullstr.replace(/cup/g,'U');
  if (format.indexOf('inequality')!=-1) {
    fullstr = fullstr.replace(/or/g,' or ');
    var conv = ineqtointerval(fullstr, ineqvar);
    if (conv.length>1) { // has error
      return {
        err: (conv[1]=='wrongvar')?
          _('You may have used the wrong variable') + '.':
          _('Invalid inequality notation') + '.'
      }
    }
    fullstr = conv[0];
  }
  var strarr = [], submitstrarr = [], dispstrarr = [], joinchar = 'U';
  //split into array of intervals
  if (format.indexOf('list')!=-1) {
    fullstr = fullstr.replace(/\s*,\s*/g,',').replace(/(^,|,$)/g,'');
    joinchar = ',';
    var lastpos = 0;
    for (var pos = 1; pos<fullstr.length-1; pos++) {
      if (fullstr.charAt(pos)==',') {
        if ((fullstr.charAt(pos-1)==')' || fullstr.charAt(pos-1)==']')
          && (fullstr.charAt(pos+1)=='(' || fullstr.charAt(pos+1)=='[')
        ) {
          strarr.push(fullstr.substring(lastpos,pos));
          lastpos = pos+1;
        }
      }
    }
    strarr.push(fullstr.substring(lastpos));
  } else {
     strarr = fullstr.split(/\s*U\s*/i);
  }

  var errs = []; var str, vals, res, calcvals = [], calcvalsdisp = [], sm, em;
  for (var i=0; i<strarr.length; i++) {
    str = strarr[i];
    sm = str.charAt(0);
    em = str.charAt(str.length-1);
    vals = str.substring(1,str.length-1);
    vals = vals.split(/,/);
    // check right basic format
    if (vals.length != 2 || ((sm != '(' && sm != '[') || (em != ')' && em != ']'))) {
      if (format.indexOf('inequality')!=-1) {
        addErr(errs, _('Invalid inequality notation'));
      } else {
        addErr(errs, _('Invalid interval notation'));
      }
      break;
    }
    for (var j=0; j<2; j++) {
      if (vals[j].trim() === '') {
        if (format.indexOf('inequality')!=-1) {
          addErr(errs, _('Invalid inequality notation'));
        } else {
          addErr(errs, _('Missing an endpoint in your interval'));
        }
        calcvals[j] = NaN;
        continue;
      }
      if (format.indexOf('decimal')!=-1 && vals[j].match(/[\d\.]e\-?\d/)) {
        vals[j] = vals[j].replace(/e/,"E"); // allow 3e-4 in place of 3E-4 for decimal answers
      }
      var itemErrs = [];
      addErrs(itemErrs, singlevalsyntaxcheck(vals[j], format, 'part'));
      addErrs(itemErrs, syntaxcheckexpr(vals[j], format));
      if (vals[j].match(/^\s*\-?\+?oo\s*$/)) {
        calcvals[j] = vals[j];
      } else {
        res = singlevaleval(vals[j], format);
        if (itemErrs.length === 0 && res[1]) {
          addErr(itemErrs, res[1]);
        }
        calcvals[j] = res[0];
      }
      addErrs(errs, itemErrs);
    }
    calcvalsdisp = roundForDisp(calcvals);
    submitstrarr[i] = sm + calcvals[0] + ',' + calcvals[1] + em;
    if (format.indexOf('inequality')!=-1) {
      // reformat as inequality
      if (calcvals[0].toString().match(/oo/)) {
        if (calcvals[1].toString().match(/oo/)) {
          dispstrarr[i] = 'RR';
        } else {
          dispstrarr[i] = ineqvar + (em==']'?' le ':' lt ') + calcvalsdisp[1];
        }
      } else if (calcvals[1].toString().match(/oo/)) {
        dispstrarr[i] = ineqvar + (sm=='['?' ge ':' gt ') + calcvalsdisp[0];
      } else {
        dispstrarr[i] = calcvalsdisp[0] + (sm=='['?' le ':' lt ') + ineqvar + (em==']'?' le ':' lt ') + calcvalsdisp[1];
      }
    } else {
        dispstrarr[i] = sm + calcvalsdisp[0] + ',' + calcvalsdisp[1] + em;
    }
  }
  if (format.indexOf('inequality')!=-1) {
    return {
      err: joinErrs(errs),
      dispvalstr: dispstrarr.join(' "or" '),
      submitstr:  submitstrarr.join(joinchar)
    };
  } else {
    return {
      err: joinErrs(errs),
      dispvalstr: dispstrarr.join(' uu '),
      submitstr: submitstrarr.join(joinchar)
    };
  }
}

function processCalcNtuple(qn, fullstr, format, qtype) {
  var outcalced = '';
  var outcalceddisp = '';
  var NCdepth = 0;
  var lastcut = 0;
  var errs = [];
  var badDelims = false;
  var emptyEntry = false;
  var res = NaN;
  var dec, sub;
  // Need to be able to handle (2,3),(4,5) and (2(2),3),(4,5) while avoiding (2)(3,4)
  fullstr = normalizemathunicode(fullstr);
  fullstr = fullstr.replace(/(\s+,\s+|,\s+|\s+,)/g, ',').replace(/(^,|,$)/g,'');
  fullstr = fullstr.replace(/<<(.*?)>>/g, '<$1>');
  if (!fullstr.charAt(0).match(/[\(\[\<\{]/)) {
    badDelims = true;
  }
  var componentcnt = 0;
  for (var i=0; i<fullstr.length; i++) {
    dec = false;
    if (NCdepth==0) {
      outcalced += fullstr.charAt(i);
      outcalceddisp += fullstr.charAt(i);
      lastcut = i+1;
      if (fullstr.charAt(i)==',') {
        if (!fullstr.substring(i+1).match(/^\s*[\(\[\<\{]/) ||
          !fullstr.substring(0,i).match(/[\)\]\>\}]\s*$/)
        ) {
          badDelims = true;
        } 
      } else if (i > 0 && fullstr.charAt(i-1) != ',') {
        badDelims = true;
      }
    }
    if (fullstr.charAt(i).match(/[\(\[\<\{]/)) {
      NCdepth++;
    } else if (fullstr.charAt(i).match(/[\)\]\>\}]/)) {
      NCdepth--;
      dec = true;
    }
    if ((NCdepth==0 && dec) || (NCdepth==1 && fullstr.charAt(i)==',')) {
      sub = fullstr.substring(lastcut,i).replace(/^\s+/,'').replace(/\s+$/,'');
      componentcnt++;
      if (NCdepth==0 && dec) {
        if (allParams[qn].ntupledim && allParams[qn].ntupledim != componentcnt) {
          addErr(errs, allParams[qn].dimwarn);
        }
        componentcnt = 0;
      }
      if (sub === '') {
        emptyEntry = true;
        outcalced += fullstr.charAt(i);
        outcalceddisp += fullstr.charAt(i);
        lastcut = i+1;
        continue;
      }
      if (qtype.match(/complex/) && !sub.match(/^\s*-?oo\s*$/)) {
        res = evalcheckcomplex(sub, format);
        addErrs(errs, res.err);
        outcalceddisp += res.outstrdisp;
        outcalceddisp += fullstr.charAt(i);
        if (res.outstr) {
            outcalced += res.outstr;
            outcalced += fullstr.charAt(i);
        }
      } else if (qtype === 'algntuple') {
        res = processNumfunc(qn, sub, format);
        addErrs(errs, res.err);
      } else {
        var itemErrs = [];
        addErrs(itemErrs, singlevalsyntaxcheck(sub, format, 'part'));
        addErrs(itemErrs, syntaxcheckexpr(sub, format));
        res = singlevaleval(sub, format);
        if (itemErrs.length === 0 && res[1]) {
          addErr(itemErrs, res[1]);
        }
        addErrs(errs, itemErrs);
        outcalced += res[0];
        outcalceddisp += roundForDisp(res[0]);
        outcalced += fullstr.charAt(i);
        outcalceddisp += fullstr.charAt(i);
      }
      lastcut = i+1;
    }
  }
  var prefixErrs = [];
  if (NCdepth != 0) {
    addErr(prefixErrs, _('Unmatched parentheses or brackets'));
  }
  if (badDelims) {
    addErr(prefixErrs, _('Invalid notation - check your parentheses, brackets, and commas'));
  }
  if (emptyEntry) {
    addErr(prefixErrs, _('Empty entry - check for an extra comma'));
  }
  addErrs(prefixErrs, errs);
  if (qtype === 'algntuple') {
    outcalceddisp = '';
  }
  if (format.match(/generalcomplex/)) {
    outcalced = '';
  }
  return {
    err: joinErrs(prefixErrs),
    dispvalstr: outcalceddisp,
    submitstr: outcalced
  };
}

function processCalcComplex(fullstr, format) {
  if (format.indexOf('allowplusminus')!=-1) {
    fullstr = fullstr.replace(/(.*?)\+\-(.*?)(,|$)/g, '$1+$2,$1-$2$3');
  }
  var errs = [];
  var arr = fullstr.split(',');
  var outarr = [];
  var outarrdisp = [];
  var res;
  for (var cnt=0; cnt<arr.length; cnt++) {
    if (arr.length > 1 && arr[cnt].trim() === '') {
      addErr(errs, _('Empty entry in list - check for an extra comma'));
      continue;
    }
    res = evalcheckcomplex(arr[cnt], format);
    addErrs(errs, res.err);
    outarrdisp.push(res.outstrdisp);
    if (res.outstr) {
        outarr.push(res.outstr);
    }
  }
  if (format.indexOf("generalcomplex")!=-1) {
    return {
      err: joinErrs(errs),
      dispvalstr: outarrdisp.join(', ')
    };
  } else {
    return {
      err: joinErrs(errs),
      dispvalstr: outarrdisp.join(', '),
      submitstr: outarr.join(',')
    };
  }
}

function processSizedMatrix(qn, cellVals) {
  var params = allParams[qn];
  var size = params.matrixsize;
  var format = '';
  if (params.calcformat) {
    format = params.calcformat;
  }
  var out = [];
  var outcalc = [];
  var outsub = [];
  var count = 0;
  var str, res;
  var errs = [];
  var hasBlank = false;
  var hasNonBlank = false;
  for (var row=0; row < size[0]; row++) {
    out[row] = [];
    outcalc[row] = [];
    for (var col=0; col<size[1]; col++) {
      if (cellVals) {
        str = (count < cellVals.length && cellVals[count] != null) ? String(cellVals[count]) : '';
      } else {
        str = document.getElementById('qn' + qn + '-' + count).value;
      }
      str = normalizemathunicode(str).replace(/^\s+|\s+$/g, '');
      if (str === '') {
        hasBlank = true;
        out[row][col] = '';
        outcalc[row][col] = '';
        outsub.push('');
        count++;
        continue;
      }
      hasNonBlank = true;
      if (params.qtype.match(/complex/)) {
        res = evalcheckcomplex(str, format);
        addErrs(errs, res.err);
        out[row][col] = str;
        outcalc[row][col] = res.outstrdisp;
        if (res.outstr) {
            outsub.push(res.outstr);
        }
      } else if (params.qtype === 'algmatrix') {
        res = processNumfunc(qn, str, format);
        addErrs(errs, res.err);
        out[row][col] = str;
        outcalc[row][col] = '';
      } else {
        var itemErrs = [];
        addErrs(itemErrs, syntaxcheckexpr(str, format));
        addErrs(itemErrs, singlevalsyntaxcheck(str, format, 'part'));
        out[row][col] = str;
        res = singlevaleval(str, format);
        if (itemErrs.length === 0 && res[1]) {
          addErr(itemErrs, res[1]);
        }
        addErrs(errs, itemErrs);
        outcalc[row][col] = res[0];
        outsub.push(res[0]);
      }
      count++;
    }
    out[row] = '(' + out[row].join(',') + ')';
    outcalc[row] = '(' + roundForDisp(outcalc[row]).join(',') + ')';
  }
  if (hasBlank && hasNonBlank) {
    addErr(errs, _('No elements of the matrix should be left blank'));
  }
  return {
    err: joinErrs(errs),
    str: '[' + out.join(',') + ']',
    dispvalstr: (params.qtype.match(/calc/))?('[' + outcalc.join(',') + ']'):'',
    submitstr: outsub.join('|')
  };
}

function processCalcMatrix(qn, fullstr, format, anstype) {
  var okformat = true;
  fullstr = fullstr.replace(/\[/g, '(');
  fullstr = fullstr.replace(/\]/g, ')');
  fullstr = fullstr.replace(/\s+/g,'');
  if (fullstr.length < 2 || fullstr.charAt(0) !== '(' ||
    fullstr.charAt(fullstr.length-1) !== ')'
  ) {
    okformat = false;
  }
  fullstr = fullstr.substring(1,fullstr.length-1);
 
  var errs = [];
  var hasBlank = false;
  var rowlist = [];
  var lastcut = 0;
  var MCdepth = 0;
  for (var i=0; i<fullstr.length; i++) {
    if (fullstr.charAt(i)=='(') {
      MCdepth++;
    } else if (fullstr.charAt(i)==')') {
      MCdepth--;
    } else if (fullstr.charAt(i)==',' && MCdepth==0) {
      rowlist.push(fullstr.substring(lastcut+1,i-1));
      lastcut = i+1;
    }
  }
  if (lastcut == 0 && fullstr.charAt(0) != '(') {
    rowlist.push(fullstr);
  } else {
    rowlist.push(fullstr.substring(lastcut+1,fullstr.length-1));
  }
  var lastnumcols = -1;
  if (MCdepth !== 0) {
    okformat = false;
  }
  var collist, str, res;
  var outcalc = [];
  var outsub = [];
  for (var i=0; i<rowlist.length; i++) {
    outcalc[i] = [];
    collist = rowlist[i].split(',');
    if (lastnumcols > -1 && collist.length != lastnumcols) {
      okformat = false;
    }
    lastnumcols = collist.length;
    for (var j=0; j<collist.length; j++) {
      str = collist[j].replace(/^\s+/,'').replace(/\s+$/,'');
      if (str == '') {
        hasBlank = true;
        outcalc[i][j] = '';
        outsub.push('');
      } else if (anstype === 'algmatrix') {
        res = processNumfunc(qn, str, format);
        addErrs(errs, res.err);
      } else if (anstype.match(/complex/)) {
        res = evalcheckcomplex(str, format);
        addErrs(errs, res.err);
        outcalc[i][j] = res.outstrdisp;
        if (res.outstr) {
            outsub.push(res.outstr);
        }
      } else {
        var itemErrs = [];
        addErrs(itemErrs, syntaxcheckexpr(str, format));
        addErrs(itemErrs, singlevalsyntaxcheck(str, format, 'part'));
        res = singlevaleval(str, format);
        if (itemErrs.length === 0 && res[1]) {
          addErr(itemErrs, res[1]);
        }
        addErrs(errs, itemErrs);
        outcalc[i][j] = roundForDisp(res[0]);
        outsub.push(res[0]);
      }
    }
    outcalc[i] = '(' + outcalc[i].join(',') + ')';
  }
  if (!okformat) {
    errs = [];
    addErr(errs, _('Invalid matrix format'));
  }
  if (hasBlank) {
    addErr(errs, _('No elements of the matrix should be left blank'));
  }
  return {
    err: joinErrs(errs),
    dispvalstr: '[' + outcalc.join(',') + ']',
    submitstr: outsub.join('|')
  };
}

//vars and fvars are arrays; format is string
function processNumfunc(qn, fullstr, format) {
  var params = allParams[qn];
  var vars = params.vars;
  var fvars = params.fvars || [];
  var domain = params.domain;
  var iseqn = format.match(/equation/);
  var isdoubleineq = format.match(/doubleinequality/);
  var isineq = format.match(/inequality/);
  var isList = format.match(/list/);
  var errs = [];
  var primes = [2, 3, 5, 7, 11, 13, 17, 23, 29, 31, 37, 41, 43, 47, 53, 59, 61, 67, 71, 73, 79, 83, 89, 97];

  var strprocess = AMnumfuncPrepVar(qn, fullstr);

  var totesteqn, rawItem;
  var totestarr;
  if (isList) {
      totestarr = strprocess[0].split(/,/);
  } else {
      totestarr = [strprocess[0]];
  }
  var i,j,totest,testval,res;
  var successfulEvals = 0;
  for (var tti=0; tti < totestarr.length; tti++) {
    rawItem = totestarr[tti];
    if (isList && rawItem.trim() === '') {
      addErr(errs, _('Empty entry in list - check for an extra comma'));
      continue;
    }
    var itemErrs = [];
    totesteqn = rawItem;
    if (!isList) {
      if (commasep) {
        totesteqn = totesteqn.replace(/(\d)\s*,\s*(?=\d{3}(?!\d))/g, "$1");
      }
      if (totesteqn.match(/,/)) {
        addErr(itemErrs, _('Invalid use of a comma'));
      }
    }
    totesteqn = totesteqn.replace(/,/g,"").replace(/^\s+/,'').replace(/\s+$/,'').replace(/degree/g,'');
    var remapVars = strprocess[2].split('|');

    if (totesteqn.match(/(<=|>=|<|>|!=)/)) {
        if (!isineq) {
            if (iseqn) {
                addErr(itemErrs, _('You gave an inequality, not an equation'));
            } else {
                addErr(itemErrs, _('You gave an inequality, not an expression'));
            }
        } else if (totesteqn.match(/(<=|>=|<|>|!=)/g).length>1 && !isdoubleineq) {
            addErr(itemErrs, _('Your inequality should only contain one inequality symbol'));
        } else if (totesteqn.match(/(<=|>=|<|>|!=)/g).length!=2 && isdoubleineq) {
            addErr(itemErrs, _('Your inequality should contain two inequality symbols'));
        } else if (totesteqn.match(/(^(<|>|!))|(=|>|<)$/)) {
            addErr(itemErrs, _('Your inequality should have expressions on both sides'));
        }
        totesteqn = totesteqn.replace(/(.*)(<=|>=|<|>|!=)(.*)/,"$1-($3)");
    } else if (totesteqn.match(/=/)) {
        if (isineq && !iseqn) {
            addErr(itemErrs, _('You gave an equation, not an inequality'));
        } else if (!iseqn) {
            addErr(itemErrs, _('You gave an equation, not an expression'));
        } else if (totesteqn.match(/=/g).length>1) {
            addErr(itemErrs, _('Your equation should only contain one equal sign'));
        } else if (totesteqn.match(/(^=)|(=$)/)) {
            addErr(itemErrs, _('Your equation should have expressions on both sides'));
        }
        totesteqn = totesteqn.replace(/(.*)=(.*)/,"$1-($2)");
    } else if (iseqn && isineq) {
        addErr(itemErrs, _('This is not an equation or inequality'));
    } else if (iseqn) {
        addErr(itemErrs, _('This is not an equation'));
    } else if (isineq) {
        addErr(itemErrs, _('This is not an inequality'));
    }
    addErrs(itemErrs, syntaxcheckexpr(rawItem, format + ',isnumfunc', vars.map(escapeRegExp).join('|')));
    if (!format.match(/generalcomplex/)) {
      var parsed = makeMathFunctionDetail(totesteqn, remapVars.join('|'), [], fvars.join('|'), false);
      successfulEvals = 0;
      var mult, loc;
      if (parsed.fn !== null) {
        for (j=0; j < 20; j++) {
            totest = {'DNE': 1};
            for (i=0; i < remapVars.length - 1; i++) {  // -1 to skip DNE pushed to end
              mult = primes[i%(primes.length)];
              if (j==0 || j==19) {
                loc = j/19;
              } else {
                loc = ((j*mult)%19)/20; 
              }
              if (domain[i][2]) { //integers
                  //testval = Math.floor(Math.random()*(domain[i][0] - domain[i][1] + 1) + domain[i][0]);
                  testval = Math.floor(domain[i][0] + (domain[i][1] - domain[i][0])*loc);
              } else { //any real between min and max
                  //testval = Math.random()*(domain[i][1] - domain[i][0]) + domain[i][0];
                  testval = domain[i][0] + (domain[i][1] - domain[i][0])*loc;
              }
              totest[remapVars[i]] = testval;
            }
            res = parsed.fn(totest);
            if (res !== '' && !isNaN(res)) {
              successfulEvals++;
              break;
            }
        }
        if (successfulEvals === 0 && itemErrs.length === 0) {
          addErr(itemErrs, _('Expression could not be evaluated - check for undefined or non-real values'));
        }
      } else if (itemErrs.length === 0) {
        addErr(itemErrs, formatMathParseError(parsed.errCode, parsed.errToken, format, true, false));
      }
    }
    addErrs(errs, itemErrs);
  }
  return {
    err: joinErrs(errs)
  };
}

function processMolecule(qn) {
  var mol = allKekule[qn].exportObjs(Kekule.Molecule)[0];
  if (typeof mol === 'undefined') {
    document.getElementById("qn" + qn).value = '';
  } else {
    var smi = Kekule.IO.saveFormatData(mol, 'smi');
    var cml = Kekule.IO.saveFormatData(mol, 'cml');
    document.getElementById("qn" + qn).value = smi + '~~~' + cml;
  }
}

function simplifyVariable(str) {
  //get rid of anything that's no alphanumeric, underscore, power, or +/-
  return str.replace(/[^\w_\^\-+]/g,'');
}

//Function to convert inequalities into interval notation
function ineqtointerval(strw, intendedvar) {
  var simpvar = simplifyVariable(intendedvar);
  if (commasep) {
    strw = strw.replace(/(\d)\s*,\s*(?=\d{3}\b)/g,"$1");
  }
	if (strw.match(/all\s*real/i)) {
    return ['(-oo,oo)'];
  } else if (strw.match(/DNE/)) {
    return ['DNE'];
  }
  var pat, interval, out = [];
  var strpts = strw.split(/\s*or\s*/);
  if (strpts.length == 1 && strw.match(/!=/)) {
    var ineqpts = strw.split(/!=/);
    if (ineqpts.length != 2) {
        return ['', 'invalid'];
    } else if (simplifyVariable(ineqpts[0]) != simpvar) {
        return ['', 'wrongvar'];
    }
    return ['(-oo,' + ineqpts[1] + ')U(' + ineqpts[1] + ',oo)'];
  }
	for (var i=0; i<strpts.length; i++) {
		str = strpts[i];
    if (pat = str.match(/^(.*?)(<=?|>=?)(.*?)(<=?|>=?)(.*?)$/)) {
      if (simplifyVariable(pat[3]) != simpvar) { // wrong var
        return ['', 'wrongvar'];
      } else if (pat[2].charAt(0) != pat[4].charAt(0)) { // mixes > and <
        return ['', 'invalid'];
      } else if (pat[1].trim()=='' || pat[5].trim()=='') {
        return ['', 'invalid'];
      }
      if (pat[2].charAt(0)=='<') {
        interval = (pat[2]=='<'?'(':'[') + pat[1] + ',' + pat[5] + (pat[4]=='<'?')':']');
      } else {
        interval = (pat[4]=='>'?'(':'[') + pat[5] + ',' + pat[1] + (pat[2]=='>'?')':']');
      }
      out.push(interval);
    } else if (pat = str.match(/^(.*?)(<=?|>=?)(.*?)$/)) {
      if (simplifyVariable(pat[1])== simpvar) { // x> or x<
        if (pat[2].charAt(0)=='<') { // x<
          interval = '(-oo,' + pat[3] + (pat[2]=='<'?')':']');
        } else { // x>
          interval = (pat[2]=='>'?'(':'[') + pat[3] + ',oo)';
        }
        out.push(interval);
      } else if (simplifyVariable(pat[3])== simpvar) { // 3<x or 3>x
        if (pat[2].charAt(0)=='<') { // 3<x
          interval = (pat[2]=='<'?'(':'[') + pat[1] + ',oo)';
        } else { // x>
          interval = '(-oo,' + pat[1] + (pat[2]=='>'?')':']');
        }
        out.push(interval);
      } else {
        return ['', 'wrongvar'];
      }
    } else {
      return ['', 'invalid'];
    }
  }
  var outstr = out.join("U");
  if (outstr.match(/[\(\[],|,[\)\]]/)) { // catch "x > " without a value
    return ['', 'invalid'];
  }
  return [outstr];
}

function evalcheckcomplex(str, format) {
    var errs = [];
    var outstr = '';
    var outstrdisp = '';
    str = str.replace(/^\s+/,'').replace(/\s+$/,'');
    if (format.indexOf("allowjcomplex")!=-1) {
        str = str.replace(/j/g,'i');
    }
    // general check
    addErrs(errs, syntaxcheckexpr(str, format));
    if (format.indexOf("generalcomplex")!=-1) {
        // no eval
        return {
            err: joinErrs(errs),
            outstrdisp: str
        }
    } else if (format.indexOf("sloppycomplex")==-1 && errs.indexOf(_('Unmatched parentheses or brackets') + '.') === -1) {
        // regular a+bi complex; check formats
        var cparts = parsecomplex(str);
        if (typeof cparts == 'string') {
            addErr(errs, cparts);
        } else {
            addErrs(errs, singlevalsyntaxcheck(cparts[0], format, 'complex'));
            addErrs(errs, singlevalsyntaxcheck(cparts[1], format, 'complex'));
        }
    }
    
    // evals (only reached when generalcomplex is off; matches PHP parsesloppycomplex)
    if (str !== '') {
        var parsed = makeMathFunctionDetail(str, 'i', [], '', false);
        if (parsed.fn === null) {
          if (errs.length === 0) {
            addErr(errs, formatMathParseError(parsed.errCode, parsed.errToken, format, false, true));
          }
        } else {
            var real = parsed.fn({ 'i': 0 });
            var apb = parsed.fn({ 'i': 4 });
            var amb = parsed.fn({ 'i': -4 }); // catch i's inside sqrt, log
            if (!isNaN(real) && isFinite(real) && !isNaN(apb) && isFinite(apb) && !isNaN(amb) && isFinite(amb)) {
                var imag = (apb - real) / 4;
                if (Math.abs((real - amb) / 4 - imag) < 1e-8) {
                    outstr = Math.abs(real)<1e-16?'':real;
                    outstrdisp = Math.abs(real)<1e-16?'':roundForDisp(real);
                    outstr += Math.abs(imag)<1e-16?'':((imag>0&&outstr!=''?'+':'')+imag+'i');
                    outstrdisp += Math.abs(imag)<1e-16?'':((imag>0&&outstr!=''?'+':'')+roundForDisp(imag)+'i');
                }
            }
        }
    }
    return {
        err: joinErrs(errs),
        outstrdisp: outstrdisp,
        outstr: outstr
    };
}

function parsecomplex(v) {
	var real,imag,c,nd,p,R,L;
	v = v.replace(/\s/,'');
	v = v.replace(/\((\d+\*?i|i)\)\/(\d+)/g,'$1/$2');
	v = v.replace(/sin/g,'s$n');
	v = v.replace(/pi/g,'p$');
	var len = v.length;
	//preg_match_all('/(\bi|i\b)/',v,matches,PREG_OFFSET_CAPTURE);
	//if (count(matches[0])>1) {
	if (v.split("i").length>2) {
		return _('Write your complex number in standard a+bi form (combine imaginary terms)');
	} else {
		p = v.indexOf('i');
		if (p==-1) {
			real = v;
			imag = "0";
		} else {
			//look left
			nd = 0;
			for (L=p-1;L>0;L--) {
				c = v.charAt(L);
				if (c==')') {
					nd++;
				} else if (c=='(') {
					nd--;
				} else if ((c=='+' || c=='-') && nd==0) {
					break;
				}
			}
			if (L<0) {L=0;}
			if (nd != 0) {
				return _('Write your complex number in standard a+bi form');
			}
			//look right
			nd = 0;

			for (R=p+1;R<len;R++) {
				c = v.charAt(R);
				if (c=='(') {
					nd++;
				} else if (c==')') {
					nd--;
				} else if ((c=='+' || c=='-') && nd==0) {
					break;
				}
			}
			if (nd != 0) {
				return _('Write your complex number in standard a+bi form');
			}
			//which is bigger?
			if (p-L>0 && R-p>0 && (R==len || L==0)) {
				if (R==len) { //real + AiB
					real = v.substr(0,L);
					imag = v.substr(L,p-L);
				} else if (L==0) {
					real = v.substr(R);
					imag = v.substr(0,p);
				} else {
					return _('Write your complex number in standard a+bi form');
				}
				imag += '*'+v.substr(p+1+(v.charAt(p+1)=='*'?1:0),R-p-1);
				imag = imag.replace("-*","-1*").replace("+*","+1*");
				imag = imag.replace(/(\+|-)1\*(.+)/g,'$1$2');
			} else if (p-L>1) {
				imag = v.substr(L,p-L);
				real = v.substr(0,L) + v.substr(p+1);
			} else if (R-p>1) {
				if (p>0) {
					if (v.charAt(p-1)!='+' && v.charAt(p-1)!='-') {
						return _('Write your complex number in standard a+bi form');
					}
					imag = v.charAt(p-1)+ v.substr(p+1+(v.charAt(p+1)=='*'?1:0),R-p-1);
					real = v.substr(0,p-1) + v.substr(R);
				} else {
					imag = v.substr(p+1,R-p-1);
					real = v.substr(0,p) + v.substr(R);
				}
			} else { //i or +i or -i or 3i  (one digit)
				if (v.charAt(L)=='+') {
					imag = "1";
				} else if (v.charAt(L)=='-') {
					imag = "-1";
				} else if (p==0) {
					imag = "1";
				} else {
					imag = v.charAt(L);
				}
				real = (p>0?v.substr(0,L):'') + v.substr(p+1);
			}
			if (real=='') {
				real = "0";
			}
			if (imag.charAt(0)=='/') {
				imag = '1'+imag;
			} else if ((imag.charAt(0)=='+' || imag.charAt(0)=='-') && imag.charAt(1)=='/') {
				imag = imag.charAt(0)+'1'+imag.substr(1);
			}
			if (imag.charAt(imag.length-1)=='*') {
				imag = imag.substr(0,imag.length-1);
			}
			if (imag.charAt(0)=="+") {
				imag = imag.substr(1);
			}
			if (real.charAt(0)=="+") {
				real = real.substr(1);
			}
		}
		real = real.replace(/s\$n/g,"sin").replace(/^([+-])\s+/,'$1').replace(/^\s+|\s+$/g,'');
		real = real.replace(/p\$/g,"pi");
		imag = imag.replace(/s\$n/g,"sin").replace(/^([+-])\s+/,'$1').replace(/^\s+|\s+$/g,'');
		imag = imag.replace(/p\$/g,"pi");
		imag = imag.replace(/\*\//g,"/");
		return [real,imag];
	}
}

var onlyAscii = /^[\u0000-\u007f]*$/;

function singlevalsyntaxcheck(str,format,ctx) {
  str = str.replace(/^\s+|\s+$/g, '');
  if (commasep) {
    str = str.replace(/(\d)\s*,\s*(?=\d{3}(?!\d))/g,"$1");
  }
	if (str.match(/DNE/i)) {
		 return '';
	} else if (str.match(/-?\+?oo$/) || str.match(/-?\+?oo\W/)) {
		 return '';
	} else if (str.match(/,/)) {
    return _('Invalid use of a comma');
  } else if (format.indexOf('allowmixed')!=-1 &&
		str.match(/^\s*\-?\s*\d+\s*(_|\s)\s*(\d+|\(\d+\))\s*\/\s*(\d+|\(\d+\))\s*$/)) {
		//if allowmixed and it's mixed, stop checking
		return '';
	} else if (format.indexOf('fracordec')!=-1) {
		  str = str.replace(/([0-9])\s+([0-9])/g,"$1*$2").replace(/\s/g,'');
		  if (!str.match(/^\(?\-?\(?\d+\)?\/\(?\d+\)?$/) && !str.match(/^\(?\d+\)?\/\(?\-?\d+\)?$/) && !str.match(/^\-?\d+$/) && !str.match(/^\-?(\d+|\d+\.\d*|\d*\.\d+)$/)) {
			if (ctx === 'complex') {
				return _('Real and imaginary parts must be fractions or decimals');
			} else if (ctx === 'part') {
				return _('A value in your answer is not a valid fraction or decimal');
			}
			return _('Not a valid fraction or decimal');
		  }
	} else if (format.indexOf('fraction')!=-1 || format.indexOf('reducedfraction')!=-1) {
		  str = str.replace(/([0-9])\s+([0-9])/g,"$1*$2").replace(/\s/g,'');
		 // if (!str.match(/^\s*\-?\(?\d+\s*\/\s*\-?\d+\)?\s*$/) && !str.match(/^\s*?\-?\d+\s*$/)) {
		  if (!str.match(/^\(?\-?\(?\d+\)?\/\(?\-?\d+\)?$/) && !str.match(/^\s*?\-?\d+\s*$/)) {
			if (ctx === 'complex') {
				return _('Real and imaginary parts must be integers or fractions');
			} else if (ctx === 'part') {
				return _('A value in your answer is not a valid fraction');
			}
			return _('Not a valid fraction');
		  }
	} else if (format.indexOf('mixednumber')!=-1) {
		  if (!str.match(/^\(?\-?\s*\(?\d+\)?\/\(?\d+\)?$/) && !str.match(/^\(?\d+\)?\/\(?\-?\d+\)?$/) && !str.match(/^\s*\-?\s*\d+\s*(_|\s)\s*(\d+|\(\d+\))\s*\/\s*(\d+|\(\d+\))\s*$/) && !str.match(/^\s*\-?\s*\d+\s*$/)) {
			if (ctx === 'complex') {
				return _('Real and imaginary parts must be valid mixed numbers');
			} else if (ctx === 'part') {
				return _('A value in your answer is not a valid mixed number');
			}
			return _('Not a valid mixed number');
		  }
		  str = str.replace(/_/,' ');
	} else if (format.indexOf('scinot')!=-1) {
		  str = str.replace(/\s/g,'');
		  str = str.replace(/(xx|x|X|\u00D7)/,"xx");
		  if (!str.match(/^\-?[1-9](\.\d*)?(\*|xx)10\^(\(?\(?\-?\d+\)?\)?)$/)) {
		  	if (format.indexOf('scinotordec')==-1) { //not scinotordec
		  		if (ctx === 'complex') {
		  			return _('Real and imaginary parts must be in scientific notation');
		  		} else if (ctx === 'part') {
		  			return _('A value in your answer is not valid scientific notation');
		  		}
		  		return _('Not valid scientific notation');
		  	} else if (!str.match(/^\-?(\d+|\d+\.\d*|\d*\.\d+)([eE]\-?\d+)?$/)) {
		  		if (ctx === 'complex') {
		  			return _('Real and imaginary parts must be decimals or in scientific notation');
		  		} else if (ctx === 'part') {
		  			return _('A value in your answer is not valid decimal or scientific notation');
		  		}
		  		return _('Not valid decimal or scientific notation');
		  	}
		  }
	} else if (format.indexOf('decimal')!=-1 && format.indexOf('nodecimal')==-1) {
		if (!str.match(/^\-?(\d+|\d+\.\d*|\d*\.\d+)([eE]\-?\d+)?$/)) {
			if (ctx === 'complex') {
				return _('Real and imaginary parts must be integers or decimals');
			} else if (ctx === 'part') {
				return _('A value in your answer is not a valid integer or decimal number');
			}
			return _('Not a valid integer or decimal number');
		}
	} else if (format.indexOf('integer')!=-1) {
    if (!str.match(/^\s*\-?\d+(\.0*)?\s*$/)) {
      if (ctx === 'complex') {
        return _('Real and imaginary parts must be integers');
      } else if (ctx === 'part') {
        return _('A value in your answer is not a valid integer');
      }
      return _('Not a valid integer');
    }
  } else if (!onlyAscii.test(str)) {
		return _('Your answer contains an unrecognized symbol');
  } 
	return '';
}

function syntaxcheckexpr(str,format,vl) {
	  var errs = [];
	  if (format.indexOf('notrig')!=-1 && str.match(/(sin|cos|tan|cot|sec|csc)/i)) {
		  addErr(errs, _('No trig functions allowed'));
	  } else if (format.indexOf('nodecimal')!=-1 && str.indexOf('.')!=-1) {
		  addErr(errs, _('No decimals allowed'));
	  } else if (format.indexOf('mixed')==-1 &&
		str.match(/\-?\s*\d+\s*(_|\s)\s*(\d+|\(\d+\))\s*\/\s*(\d+|\(\d+\))/)) {
		addErr(errs, _('Mixed numbers are not allowed'));
	  } else if (format.indexOf('allowdegrees')==-1 && str.match(/degree/)) {
        addErr(errs, _('No degree symbols allowed'));
      } 
	  var Pdepth = 0; var Bdepth = 0; var Adepth = 0;
	  for (var i=0; i<str.length; i++) {
		if (str.charAt(i)=='(') {
			Pdepth++;
		} else if (str.charAt(i)==')') {
			Pdepth--;
		} else if (str.charAt(i)=='[') {
			Bdepth++;
		} else if (str.charAt(i)==']') {
			Bdepth--;
		} else if (str.charAt(i)=='|') {
			Adepth = 1-Adepth;
		}
	  }
	  if (Pdepth!=0 || Bdepth!=0) {
		  addErr(errs, _('Unmatched parentheses or brackets'));
	  }
	  if (Adepth!=0) {
	  	  addErr(errs, _('Unmatched absolute value bars'));
	  }
	  var reg;
	  if (vl) {
	  	  reg = new RegExp("(arcsinh|arccosh|arctanh|arcsech|arccsch|arccoth|arcsin|arccos|arctan|arcsec|arccsc|arccot|sqrt|ln|log|exp|sinh|cosh|tanh|sech|csch|coth|sin|cos|tan|sec|csc|cot|abs)(?!h\\s*\\()\\s*("+vl+"|\\d+)", "i");
	  } else {
	  	  reg = new RegExp("(arcsinh|arccosh|arctanh|arcsech|arccsch|arccoth|arcsin|arccos|arctan|arcsec|arccsc|arccot|sqrt|ln|log|exp|sinh|cosh|tanh|sech|csch|coth|sin|cos|tan|sec|csc|cot|abs)\\s*(\\d+)", "i");
	  }
	  var errstuff = str.match(reg);
	  if (errstuff!=null) {
		  addErr(errs, _('Use function notation: write $1 instead of $2', errstuff[1]+"("+errstuff[2]+")", errstuff[0]));
	  }
	  if (vl) {
      var cleaned = str.replace(/repvars\d+/g,'');
      var rem, checkWord;
      if (format.match(/casesensitivevars/)) {
        var reglist = 'degree|arc|arg|ar|sqrt|root|ln|log|exp|sinh|cosh|tanh|sech|csch|coth|sin|cos|tan|sec|csc|cot|abs|pi|sign|DNE|e|oo'.split('|');
        reglist.sort(function(x,y) { return y.length - x.length});
        let reg1 = new RegExp("("+reglist.join('|')+")", "ig");
        var varlist = vl.split('|');
        varlist.sort(function(x,y) { return y.length - x.length});
        let reg2 = new RegExp("("+varlist.join('|')+")", "g");
        checkWord = function(s) { return s.replace(reg1,'').replace(reg2,''); };
        rem = checkWord(cleaned);
      } else {
        var reglist = 'degree|arc|arg|ar|sqrt|root|ln|log|exp|sinh|cosh|tanh|sech|csch|coth|sin|cos|tan|sec|csc|cot|abs|pi|sign|DNE|e|oo'.split('|').concat(vl.split('|'));
        reglist.sort(function(x,y) { return y.length - x.length});
        let reg = new RegExp("("+reglist.join('|')+")", "ig");
        checkWord = function(s) { return s.replace(reg,''); };
        rem = checkWord(cleaned);
      }
      if (rem.match(/[a-zA-Z]/)) {
        var hasUnknownFunc = false;
        var fnRe = /([a-zA-Z]{2,})\s*\(/g;
        var fnMatch;
        while ((fnMatch = fnRe.exec(cleaned)) !== null) {
          if (checkWord(fnMatch[1]).match(/[a-zA-Z]/)) {
            hasUnknownFunc = true;
            break;
          }
        }
        if (hasUnknownFunc) {
          addErr(errs, _('Check your variables and function names - you might be using an incorrect variable or unrecognized function'));
        } else {
          addErr(errs, _('Check your variables - you might be using an incorrect one'));
        }
      }
	  }
	  if ((str.match(/\|/g)||[]).length>2) {
	  	  var regex = /\|.*?\|\s*(.|$)/g;
	  	  var match;
	  	  while (match = regex.exec(str)) {
	  	  	if (match[1]!="" && match[1].match(/[^+\-\*\/\^\)]/)) {
	  	  		addErr(errs, _('You may want to use abs(x) instead of |x| for absolute values to avoid ambiguity'));
	  	  		break;
	  	  	}
	  	  }
	  }
    if (str.match(/\(\s*\)/)) {
      addErr(errs, _('Missing input inside parentheses'));
    }
	  if (str.match(/%/) && !str.match(/^\s*[+-]?\s*((\d+(\.\d*)?)|(\.\d+))\s*%\s*$/)) {
	  	  addErr(errs, _('Do not use the percent symbol, %'));
	  }
      if (str.match(/=/) && !format.match(/isnumfunc/)) {
        addErr(errs, _('You gave an equation, not an expression'));
      }

	  return errs;
}

// returns [numval, errmsg]
function singlevaleval(evalstr, format) {
  if (commasep) {
    evalstr = evalstr.replace(/(\d)\s*,\s*(?=\d{3}(?!\d))/g,"$1");
  }
  if (evalstr.match(/^\s*-?oo\s*$/)) {
    return [evalstr, ''];
  }
  if (evalstr.match(/,/)) {
    // comma error already reported by singlevalsyntaxcheck
    return [NaN, ''];
  }
  if (evalstr.match(/^\s*[+-]?\s*((\d+(\.\d*)?)|(\.\d+))\s*%\s*$/)) {//single percent
    evalstr = evalstr.replace(/%/g,'') + '/100';
  }
  if (format.indexOf('mixed')!=-1) {
    evalstr = evalstr.replace(/(\d+)\s+(\d+|\(\d+\))\s*\/\s*(\d+|\(\d+\))/g,"($1+$2/$3)");
  }
  if (format.indexOf('allowxtimes')!=-1) {
    evalstr = evalstr.replace(/(xx|x|X|\u00D7)/,"*");  
  }
  if (format.indexOf('scinot')!=-1) {
      evalstr = evalstr.replace("xx","*");
  }
  var res = evalMathParserDetail(evalstr, false);
  if (res.errCode !== null) {
    return [NaN, formatMathParseError(res.errCode, res.errToken, format, false, false)];
  }
  return [res.val, ''];
}

function escapeRegExp(string) {
  return string.replace(/[.*+\-?^${}()|[\]\\]/g, '\\$&'); // $& means the whole matched string
}

// Sandboxed jsxgraph boards, for questions whose scripts are disabled.
// QuestionHtmlGenerator turns each board's script into a hidden
// div.jxgsandboxsrc (data-board, data-code = base64 script) right after the
// board's div.jxgboardwrapper. Here each one becomes an iframe of
// assess2/jsxframe.php, which asks for its board by postMessage, and
// javascript/jsxframe.js inside it stands in for the jQuery calls the board
// code makes on answer boxes. As question frames are, the frame is served
// from $CFG['sandbox-domain'] with allow-same-origin if that's set (browsers
// don't cache what an opaque-origin frame loads), or else from this site with
// an opaque origin: no access to this page, its cookies or storage.
//
// The board code is author-written JS, so nothing from the frame is trusted:
// a message is only accepted from a known frame, may only touch the answer
// boxes of the question that frame was built for (the numeric keys of that
// init call's paramarr), and may only trigger allowlisted events.
var jsxFrames = [];  // {iframe, boardEl, boxIds: {id: true}}
var jsxListening = false;

function jsxB64ToUtf8(s) {
  var bin = atob(s);
  var bytes = new Uint8Array(bin.length);
  for (var i = 0; i < bin.length; i++) {
    bytes[i] = bin.charCodeAt(i);
  }
  return new TextDecoder('utf-8').decode(bytes);
}

// Math in labels: if this page has MathJax with SVG output it renders the
// frame's math, as for question frames (see "math for frames" below), and the
// frame loads javascript/mathjaxshim.js. So too if this page uses KaTeX: it
// sends KaTeX's HTML, and the frame loads KaTeX's stylesheet (jsxMathHost).
// Otherwise the frame loads MathJax. With math display "Image" the frame shows
// images, as this page does, and with "None" it renders nothing.
// ASCIIMath labels are in backticks
function jsxHasMath(code) {
  return code.indexOf('`') !== -1;
}

// The frame's URL and origin ('null' if opaque), from the page's config
// (header.php), never from the placeholder.
function jsxConfig() {
  var cfg = (typeof qsandboxcfg === 'object' && qsandboxcfg) ? qsandboxcfg : {};
  if (typeof cfg.jsxorigin === 'string' && typeof cfg.jsxurl === 'string' &&
    /^https?:\/\/[^\/]+$/.test(cfg.jsxorigin) && cfg.jsxorigin !== window.location.origin
  ) {
    return { url: cfg.jsxurl, origin: cfg.jsxorigin };
  }
  return {
    url: (typeof cfg.jsxurl === 'string') ? cfg.jsxurl : imasroot + '/assess2/jsxframe.php',
    origin: 'null'
  };
}

function jsxPost(entry, msg) {
  // an opaque origin can't be named as a target
  entry.iframe.contentWindow.postMessage(msg, entry.origin === 'null' ? '*' : entry.origin);
}

function jsxOnMessage(e) {
  var d = e.data;
  if (!d || typeof d !== 'object' || d.imasjsx !== 1) { return; }
  var entry = null;
  for (var i = 0; i < jsxFrames.length; i++) {
    if (jsxFrames[i].iframe.contentWindow === e.source) {
      entry = jsxFrames[i];
      break;
    }
  }
  if (!entry || e.origin !== entry.origin) { return; }
  if (d.type === 'ready') {
    // the frame page is ready for its board
    jsxPost(entry, entry.init);
    return;
  }
  if (d.type === 'boardclass') {
    var want = String(d.classes || '').split(/\s+/);
    ['ansgrn', 'ansred', 'ansyel', 'ansorg', 'ansnoans'].forEach(function (c) {
      entry.boardEl.classList.toggle(c, want.indexOf(c) !== -1);
    });
    return;
  }
  if (d.type === 'math') {
    qsbMath(entry, d, function (msg) {
      msg.imasjsx = 1;
      jsxPost(entry, msg);
    });
    return;
  }
  if (typeof d.id !== 'string' || !entry.boxIds.hasOwnProperty(d.id)) { return; }
  var el = document.getElementById(d.id);
  if (!el) { return; }
  if (d.type === 'val') {
    if (typeof d.value !== 'string' || d.value.length > 8000) { return; }
    $(el).val(d.value);
  } else if (d.type === 'trigger') {
    if (d.event === 'change' || d.event === 'input') {
      $(el).trigger(d.event);
    }
  }
}

function initJsxSandboxes(paramarr, baseel) {
  if (!baseel) { return; }
  var srcs = $(baseel).find('div.jxgsandboxsrc:not([data-jsxbuilt])');
  if (srcs.length === 0) { return; }
  if (!jsxListening) {
    window.addEventListener('message', jsxOnMessage);
    jsxListening = true;
  }
  // forget frames that were removed from the page
  jsxFrames = jsxFrames.filter(function (f) { return f.iframe.isConnected; });
  var cfg = jsxConfig();

  // this question's answer boxes, and their state now
  var boxIds = {}, boxes = {};
  Object.keys(paramarr || {}).forEach(function (k) {
    if (!/^\d+$/.test(k)) { return; }
    ['qn', 'tc'].forEach(function (pre) {
      boxIds[pre + k] = true;
      var el = document.getElementById(pre + k);
      if (el) {
        boxes[pre + k] = {
          value: (el.value == null) ? '' : String(el.value),
          classes: (el.className.match(/\bans(grn|red|yel|org|noans)\b/g) || []).join(' ')
        };
      }
    });
  });

  srcs.each(function (i, src) {
    src.setAttribute('data-jsxbuilt', '1');
    var label = src.getAttribute('data-board') || '';
    var wrap = src.previousElementSibling;
    if (!/^\w+$/.test(label) || !wrap || !wrap.classList.contains('jxgboardwrapper') ||
      !wrap.lastElementChild
    ) {
      return;
    }
    var code;
    try {
      code = jsxB64ToUtf8(src.getAttribute('data-code') || '');
    } catch (e) {
      return;
    }
    // the board div keeps its aspect-ratio sizing; the frame fills it
    var boardEl = wrap.lastElementChild;
    boardEl.style.position = 'relative';
    boardEl.innerHTML = '';
    var iframe = document.createElement('iframe');
    // the class has general.js's message handlers ignore the frame
    iframe.className = 'jsxsandbox-frame';
    iframe.setAttribute('sandbox', 'allow-scripts' + (cfg.origin !== 'null' ? ' allow-same-origin' : ''));
    iframe.setAttribute('title', _('Interactive graph'));
    iframe.style.cssText = 'position:absolute;top:0;left:0;width:100%;height:100%;border:0;';
    boardEl.appendChild(iframe);
    var entry = {
      iframe: iframe, boardEl: boardEl, boxIds: boxIds, mathhost: false, mathPending: 0,
      // messages from the frame come from, and go to, this origin
      origin: cfg.origin,
      // for the frame page, which asks for them (jsxOnMessage)
      init: { imasjsx: 1, type: 'init', label: label, code: code, boxes: boxes }
    };
    jsxFrames.push(entry);
    function load(math) {
      iframe.src = cfg.url + (cfg.url.indexOf('?') === -1 ? '?' : '&') + 'math=' + math;
    }
    var renderer = (typeof mathRenderer === 'string') ? mathRenderer : '';
    if (!jsxHasMath(code) || renderer === 'none') {
      load('none');
      return;
    }
    if (renderer === 'Image' || renderer === 'img') {
      load('img');
      return;
    }
    // a board with math is built once it's known whether this page can
    // render it; if not, the frame loads MathJax
    jsxMathHost().then(function (mathhost) {
      entry.mathhost = mathhost;
      load(mathhost === 'katex' ? 'katex' : mathhost ? 'shim' : 'mj');
    });
  });
}

// Question sandbox, page side. Unless its owner's scripts are stripped or may
// run on the page (see includes/questionsandbox.php), a question
// that uses scripts comes from QuestionHtmlGenerator::sandboxPlaceholder as a
// div.qsandboxsrc: its HTML and params (base64 JSON in data-qsb), and hidden
// inputs mirroring its answer inputs. Here that becomes a sandboxed iframe
// (assess2/qframe.php, javascript/qsandboxframe.js, which has the protocol)
// that runs the question. The frame keeps the mirrors' values up to date and
// replays its input events on them, so the page's change tracking, autosave
// and submit code work on the mirrors as they would on the real inputs.
// preSubmit and preSubmitString answer for the question with the values the
// frame computed. flushSandboxes asks frames for final values before submit.
//
// The frame's URL and origin come from qsandboxcfg (header.php), never from
// the placeholder, which a question writer could forge. For the same reason
// a placeholder is only ever for the question it's in, as the init call that
// finds it has it (qsbInitQn), not the number it declares. Nothing from the
// frame is trusted: messages must come from a known frame and origin, may
// only touch that question's inputs (by name), and are size limited.
var qsbEntries = [];
var qsbListening = false;
var qsbFlushCounter = 0;
var qsbLastEnter = 0;
var qsbLastCsvDownload = 0;
var qsbMaxInputs = 1000;
var qsbMaxValue = 200000;
var qsbMaxUpload = 50 * 1024 * 1024;
var qsbMaxCsvSize = 10 * 1024 * 1024;
var qsbCsvPrefix = 'data:text/csv;charset=UTF-8,';
var qsbCsvHrefRe = /^data:text\/csv;charset=UTF-8,[\w.~%+-]*$/;
var qsbPaletteDown = 0;
var qsbViewQueued = false;
var qsbIdRe = /^(qn|tc|qs)[\w\-]*$/;

function qsbConfig() {
  if (typeof qsandboxcfg !== 'object' || !qsandboxcfg || typeof qsandboxcfg.url !== 'string') {
    return null;
  }
  return qsandboxcfg;
}

// drop frames that are no longer on the page, releasing their flush waiters
function qsbCleanup() {
  qsbEntries = qsbEntries.filter(function (entry) {
    if (entry.iframe.isConnected) { return true; }
    if (entry.mqfield && typeof MQeditor !== 'undefined') { MQeditor.hideRemote(entry.mqfield); }
    for (var id in entry.waiters) { entry.waiters[id](); }
    entry.waiters = {};
    if (entry.observer) { entry.observer.disconnect(); }
    return false;
  });
}

function qsbForName(name) {
  qsbCleanup();
  for (var i = 0; i < qsbEntries.length; i++) {
    if (qsbEntries[i].nameRe.test(name)) { return qsbEntries[i]; }
  }
  return null;
}

function qsbForQref(qref) {
  qsbCleanup();
  qref = String(qref);
  for (var i = 0; i < qsbEntries.length; i++) {
    if (qsbEntries[i].qrefs.hasOwnProperty(qref)) { return qsbEntries[i]; }
  }
  return null;
}

function qsbPost(entry, msg) {
  msg.qsb = 1;
  entry.iframe.contentWindow.postMessage(msg, entry.sameOrigin ? entry.origin : '*');
}

// ---- math for frames ----
// If this page has MathJax with SVG output, frames (question frames, and
// sandboxed jsxgraph boards) don't load MathJax of their own:
// javascript/mathjaxshim.js in the frame sends the AsciiMath it finds here,
// and gets back SVG. Whether the page can do that is checked once, before the
// first frame is loaded (and assumed not to change after), and decides what
// the frame is loaded with: a question frame is told in its URL, so it knows
// to load MathJax if not. The frame only gets back what its own strings
// render as.
var qsbMathHostPromise = null;
var qsbMathQueue = Promise.resolve();
var qsbMathCache = new Map();  // AsciiMath -> {svg, label}
var qsbMathCacheMax = 300;
var qsbMathMaxEqs = 200;       // per request
var qsbMathMaxLen = 5000;
var qsbMathMaxPending = 2000;  // per frame

// Resolves true if frames should get their math from this page: the display
// preferences allow it (qsandboxcfg.mathshim, from header.php), and MathJax is
// here with SVG output, which the reader can change to CHTML in MathJax's
// menu. That's known once MathJax has started; if it hasn't within a few
// seconds, frames load their own.
function qsbMathHost() {
  if (qsbMathHostPromise) { return qsbMathHostPromise; }
  qsbMathHostPromise = new Promise(function (resolve) {
    if (typeof qsandboxcfg !== 'object' || !qsandboxcfg || !qsandboxcfg.mathshim ||
      typeof mathRenderer === 'undefined' || mathRenderer !== 'MathJax'
    ) {
      resolve(false);
      return;
    }
    var gaveup = false;
    var giveup = setTimeout(function () {
      gaveup = true;
      resolve(false);
    }, 4000);
    (function wait() {
      var mj = window.MathJax;
      if (gaveup) { return; }
      if (!mj || !mj.startup || !mj.startup.promise) {
        setTimeout(wait, 50);
        return;
      }
      mj.startup.promise.then(function () {
        var oj = window.MathJax.startup.output;
        clearTimeout(giveup);
        resolve(!!oj && oj.name === 'SVG' &&
          (typeof window.MathJax.asciimath2svgPromise === 'function' ||
            typeof window.MathJax.asciimath2svg === 'function'));
      }, function () {
        clearTimeout(giveup);
        resolve(false);
      });
    })();
  });
  return qsbMathHostPromise;
}

// For jsxgraph boards: as qsbMathHost, or 'katex' if this page renders math
// with KaTeX (katex/auto-render.js). Not for question frames, which load
// KaTeX themselves. Unlike for MathJax, display preferences don't matter:
// the frame shows what the page would, KaTeX's MathML included.
function jsxMathHost() {
  if (typeof mathRenderer !== 'undefined' && mathRenderer === 'Katex') {
    return Promise.resolve(typeof window.katexAsciiMathToString === 'function' ? 'katex' : false);
  }
  return qsbMathHost();
}

// MathJax's stylesheet for SVG output, for the frame
function qsbMathCss() {
  var el = document.getElementById('MJX-SVG-styles');
  return el ? String(el.textContent || '').substring(0, 500000) : '';
}

function qsbMathLabel(container) {
  var sp = container.querySelector('mjx-speech');
  var label = (sp && sp.getAttribute('aria-label')) || container.getAttribute('aria-label');
  if (!label) {
    ['data-semantic-speech-none', 'data-semantic-speech'].forEach(function (attr) {
      var el = container.hasAttribute(attr) ? container : container.querySelector('[' + attr + ']');
      label = label || (el && el.getAttribute(attr));
    });
  }
  return String(label || '').substring(0, 5000);
}

function qsbMathCacheSet(str, res) {
  if (qsbMathCache.size >= qsbMathCacheMax) {
    qsbMathCache.delete(qsbMathCache.keys().next().value);
  }
  qsbMathCache.set(str, res);
}

// Renders one AsciiMath string. Resolves to {svg, label}, or with KaTeX
// (kind 'katex', see jsxMathHost) {html}, or null if it can't be rendered;
// never rejects. The page has one renderer, so they share the cache.
function qsbMathConvert(str, kind) {
  if (typeof str !== 'string' || str.length > qsbMathMaxLen) { return Promise.resolve(null); }
  if (qsbMathCache.has(str)) { return Promise.resolve(qsbMathCache.get(str)); }
  if (kind === 'katex') {
    // a string, never put in this page: KaTeX's output of what the frame sent
    try {
      var kres = { html: window.katexAsciiMathToString(str) };
      qsbMathCacheSet(str, kres);
      return Promise.resolve(kres);
    } catch (e) {
      return Promise.resolve(null);
    }
  }
  function conv(opts) {
    return window.MathJax.asciimath2svgPromise ? window.MathJax.asciimath2svgPromise(str, opts) :
      Promise.resolve(window.MathJax.asciimath2svg(str, opts));
  }
  return Promise.resolve().then(function () {
    // all the way through, so the spoken label is added
    return conv({ display: false });
  }).catch(function () {
    // if that fails on math that's not in the page, stop once it's typeset
    var opts = { display: false };
    try { opts.end = window.MathJax._.core.MathItem.STATE.TYPESET; } catch (e) {}
    return conv(opts);
  }).then(function (container) {
    var svg = container.querySelector('svg');
    if (!svg) { return null; }
    var label = qsbMathLabel(container);
    // attributes for the explorer mean nothing without it
    var els = svg.querySelectorAll('*');
    for (var i = 0; i < els.length; i++) {
      var attrs = els[i].attributes;
      for (var j = attrs.length - 1; j >= 0; j--) {
        if (/^(data-semantic|data-speech|aria-|role$|tabindex$)/.test(attrs[j].name)) {
          els[i].removeAttribute(attrs[j].name);
        }
      }
    }
    var res = { svg: svg.outerHTML, label: label };
    qsbMathCacheSet(str, res);
    return res;
  }).catch(function () {
    return null;
  });
}

// A frame's request to render math. entry: the frame's (it has iframe,
// mathhost and mathPending); post sends it a message. Requests are done one
// equation at a time, in turn, letting the page run in between: a frame
// asking for a lot slows the others' math, not the page.
function qsbMath(entry, d, post) {
  var id = parseInt(d.id, 10);
  if (isNaN(id) || !Array.isArray(d.eqs)) { return; }
  var eqs = d.eqs.slice(0, qsbMathMaxEqs);
  var res = eqs.map(function () { return null; });
  function reply() {
    if (!entry.iframe.isConnected) { return; }
    var msg = { type: 'mathdone', id: id, res: res };
    // with KaTeX the frame loads the stylesheet itself
    if (d.css) { msg.css = (entry.mathhost === 'katex') ? '' : qsbMathCss(); }
    post(msg);
  }
  if (!entry.mathhost || entry.mathPending + eqs.length > qsbMathMaxPending) {
    reply();
    return;
  }
  entry.mathPending += eqs.length;
  qsbMathQueue = qsbMathQueue.then(function () {
    return eqs.reduce(function (prev, str, i) {
      return prev.then(function () {
        return entry.iframe.isConnected ? qsbMathConvert(str, entry.mathhost) : null;
      }).then(function (r) {
        res[i] = r;
        entry.mathPending--;
        if (i % 10 === 9) {
          return new Promise(function (resolve) { setTimeout(resolve, 0); });
        }
      });
    }, Promise.resolve());
  }).then(reply);
}

// The question an init call is for, from what the page itself passed: the
// wrapper's id (questionwrapN), or else the keys of its params (N, or
// (N+1)*1000+part). null if that doesn't give one question.
function qsbInitQn(paramarr, baseel) {
  var m = /^questionwrap(\d+)$/.exec((baseel && baseel.id) || '');
  if (m) { return parseInt(m[1], 10); }
  var qn = null, mixed = false;
  Object.keys(paramarr || {}).forEach(function (k) {
    if (!/^\d+$/.test(k)) { return; }
    var kn = parseInt(k, 10);
    var kq = (kn < 1000) ? kn : Math.floor(kn / 1000) - 1;
    if (qn !== null && kq !== qn) { mixed = true; }
    qn = kq;
  });
  return mixed ? null : qn;
}

// qn: the question the placeholder is in (qsbInitQn)
function qsbBuild(src, cfg, qn) {
  src.setAttribute('data-qsbbuilt', '1');
  var data = null;
  try {
    data = JSON.parse(jsxB64ToUtf8(src.getAttribute('data-qsb') || ''));
  } catch (e) {}
  // One that declares another question's number was written by hand: it
  // isn't built, and its inputs aren't this question's, so they go too
  if (qn === null || !data || typeof data !== 'object' || typeof data.html !== 'string' ||
    parseInt(data.qn, 10) !== qn
  ) {
    $(src).children('.qsb-mirrors').remove();
    $(src).children('.qsb-loading').text(_('This question can not be displayed here.'));
    return null;
  }
  // qnN, or qn(N+1)PPP for a part: not another question's longer number
  var nameRe = new RegExp('^(qn|tc|qs)(' + qn + '\\b|' + (qn + 1) + '\\d{3}(?!\\d))');
  var params = {}, qrefs = {};
  if (data.params && typeof data.params === 'object') {
    Object.keys(data.params).forEach(function (k) {
      var kn = parseInt(k, 10);
      if (/^\d+$/.test(k) && (kn === qn || Math.floor(kn / 1000) - 1 === qn)) {
        params[k] = data.params[k];
        qrefs[k] = true;
      }
    });
  }

  var mirrors = $(src).children('.qsb-mirrors')[0];
  if (!mirrors) {
    mirrors = document.createElement('div');
    mirrors.className = 'qsb-mirrors';
    mirrors.hidden = true;
    src.appendChild(mirrors);
  }
  // keep only this question's inputs, and only its answer box ids
  $(mirrors).find('input,select,textarea').each(function (i, el) {
    if (!nameRe.test(el.name)) {
      el.parentNode.removeChild(el);
    } else if (el.id && !(qsbIdRe.test(el.id) && nameRe.test(el.id))) {
      el.removeAttribute('id');
    }
  });

  if (!cfg) {
    $(src).children('.qsb-loading').text(_('This question can not be displayed here.'));
    return null;
  }
  var sameOrigin = (typeof cfg.origin === 'string' && /^https?:\/\/[^\/]+$/.test(cfg.origin) &&
    cfg.origin !== window.location.origin);

  var wrap = document.createElement('div');
  wrap.className = 'qsb-wrap';
  wrap.style.cssText = 'position:relative;overflow:visible;height:3em;';
  var iframe = document.createElement('iframe');
  iframe.className = 'qsandbox-frame';
  // without allow-same-origin the frame's origin is opaque
  iframe.setAttribute('sandbox', 'allow-scripts allow-popups allow-popups-to-escape-sandbox allow-modals' +
    (sameOrigin ? ' allow-same-origin' : ''));
  iframe.setAttribute('allow', 'fullscreen');
  iframe.setAttribute('title', _('Question') + ' ' + (qn + 1));
  iframe.style.cssText = 'position:absolute;top:0;left:0;width:100%;height:3em;border:0;' +
    'z-index:5;background:transparent;';
  wrap.appendChild(iframe);
  src.insertBefore(wrap, src.firstChild);

  var entry = {
    src: src, wrap: wrap, iframe: iframe, mirrors: mirrors,
    qn: qn, nameRe: nameRe, qrefs: qrefs, params: params, html: data.html,
    sameOrigin: sameOrigin, origin: sameOrigin ? cfg.origin : 'null',
    ready: false, inited: false, started: false, enableMQ: true,
    presub: {}, subvals: {}, vals: {}, waiters: {}, observer: null,
    // essay editors upload through the page (qsbUpload)
    canUpload: Object.keys(params).some(function (k) {
      return params[k] && typeof params[k] === 'object' && !!params[k].usetinymce;
    }),
    uploading: 0, uploads: 0,
    // this page renders the frame's math (qsbMath)
    mathhost: false, mathPending: 0
  };
  qsbEntries.push(entry);
  // the frame is loaded once it's known whether this page can render its
  // math, which its URL tells it: if not, it loads MathJax itself
  qsbMathHost().then(function (mathhost) {
    entry.mathhost = mathhost;
    iframe.src = cfg.url + (mathhost ? '&mjsvg=1' : '');
  });
  return entry;
}

function qsbMaybeStart(entry) {
  if (!entry.ready || !entry.inited || entry.started) { return; }
  entry.started = true;
  var disabled = [];
  $(entry.mirrors).find('input,textarea').each(function (i, el) {
    if (el.disabled) {
      disabled.push({ n: el.name, v: (el.type === 'radio' || el.type === 'checkbox') ? el.value : null });
    }
  });
  var drawmode = null;
  try {
    var stored = window.localStorage.getItem('imathasdrawmode');
    if (stored === 'kb' || stored === 'mouse') { drawmode = stored; }
  } catch (e) {}
  qsbPost(entry, {
    type: 'init',
    qn: entry.qn,
    html: entry.html,
    params: entry.params,
    enableMQ: !!entry.enableMQ,
    disabled: disabled,
    drawmode: drawmode,
    // for resolving relative URLs only: no query string or hash, which can
    // carry ids (the student's uid on gradebook views)
    baseurl: window.location.origin + window.location.pathname,
    // the equation editor palette is shown here (qsbMqShow)
    remotemq: (typeof MQeditor === 'object' && typeof MQeditor.showRemote === 'function')
  });
  $(entry.src).children('.qsb-loading').remove();
  // the page disables inputs (out of tries, gradebook views) on the mirrors
  entry.observer = new MutationObserver(function (records) {
    records.forEach(function (r) {
      var el = r.target;
      if (el.name) {
        qsbPost(entry, { type: 'disable', n: el.name, d: el.disabled,
          v: (el.type === 'radio' || el.type === 'checkbox') ? el.value : null });
      }
    });
  });
  entry.observer.observe(entry.mirrors, { attributes: true, subtree: true, attributeFilter: ['disabled'] });
}

function qsbFindMirror(entry, els, name, kind, value) {
  for (var i = 0; i < els.length; i++) {
    var el = els[i];
    if (el.name !== name) { continue; }
    if (kind === 'radio' || kind === 'checkbox') {
      if (el.type === kind && el.value === value) { return el; }
    } else if (el.type !== 'radio' && el.type !== 'checkbox') {
      return el;
    }
  }
  return null;
}

function qsbMakeMirror(entry, kind, item, value) {
  var el;
  if (kind === 'textarea') {
    el = document.createElement('textarea');
  } else {
    el = document.createElement('input');
    el.type = (kind === 'text') ? 'hidden' : kind;
  }
  el.name = item.n;
  // only the question's own ids: qn0 can't take qn1's
  if (typeof item.id === 'string' && qsbIdRe.test(item.id) && entry.nameRe.test(item.id)) {
    el.id = item.id;
  }
  if (kind === 'radio' || kind === 'checkbox') {
    el.value = value;
  }
  return el;
}

function qsbReplay(els, ev) {
  var target = null;
  for (var i = 0; i < els.length; i++) {
    if (els[i].name !== ev.n) { continue; }
    if (!target || ((els[i].type === 'radio' || els[i].type === 'checkbox') && els[i].checked)) {
      target = els[i];
    }
  }
  if (!target) { return; }
  if (ev.t === 'focus') {
    $(target).triggerHandler('focus');
  } else {
    $(target).trigger(ev.t);
  }
}

function qsbApplySync(entry, d) {
  if (!Array.isArray(d.inputs) || d.inputs.length > qsbMaxInputs) { return; }
  var els = $(entry.mirrors).find('input,textarea').toArray();
  var evs = Array.isArray(d.evs) ? d.evs.slice(0, 50).filter(function (ev) {
    return ev && typeof ev.n === 'string' && entry.nameRe.test(ev.n) &&
      ['focus', 'input', 'change'].indexOf(ev.t) !== -1;
  }) : [];
  // focus first, so change tracking sees the value from before the edit
  evs.forEach(function (ev) { if (ev.t === 'focus') { qsbReplay(els, ev); } });

  var vals = {};
  d.inputs.forEach(function (item) {
    if (!item || typeof item.n !== 'string' || item.n.length > 100 || !entry.nameRe.test(item.n)) {
      return;
    }
    var kind = ['radio', 'checkbox', 'file', 'textarea', 'text'].indexOf(item.k) !== -1 ? item.k : 'text';
    var value = (typeof item.v === 'string') ? item.v.substring(0, qsbMaxValue) : '';
    var el = qsbFindMirror(entry, els, item.n, kind, value);
    if (!el) {
      if (els.length >= qsbMaxInputs) { return; }
      el = qsbMakeMirror(entry, kind, item, value);
      entry.mirrors.appendChild(el);
      els.push(el);
    }
    if (kind === 'radio' || kind === 'checkbox') {
      el.checked = !!item.c;
    } else if (kind === 'file') {
      if (item.p) {
        // the frame is still copying the file; keep what's there
      } else if (typeof File !== 'undefined' && item.f instanceof File && item.f.size <= qsbMaxUpload) {
        try {
          var dt = new DataTransfer();
          dt.items.add(item.f);
          el.files = dt.files;
        } catch (e) {}
      } else if (el.files && el.files.length > 0) {
        el.value = '';
      }
    } else {
      vals[item.n] = value;
      if (el.value !== value) {
        if (!el.hasAttribute('data-lastval')) {
          el.setAttribute('data-lastval', el.value);
        }
        el.value = value;
      }
    }
  });
  entry.vals = vals;

  var presub = {};
  if (d.presub && typeof d.presub === 'object') {
    Object.keys(d.presub).forEach(function (k) {
      var v = d.presub[k];
      if (entry.qrefs.hasOwnProperty(k) && typeof v === 'string') {
        presub[k] = v.substring(0, qsbMaxValue);
      }
    });
  }
  entry.presub = presub;
  var subvals = {};
  if (d.subvals && typeof d.subvals === 'object') {
    Object.keys(d.subvals).forEach(function (k) {
      if (entry.nameRe.test(k) && typeof d.subvals[k] === 'string') {
        subvals[k] = d.subvals[k].substring(0, qsbMaxValue);
      }
    });
  }
  entry.subvals = subvals;

  evs.forEach(function (ev) { if (ev.t !== 'focus') { qsbReplay(els, ev); } });

  if (d.id != null && entry.waiters.hasOwnProperty(d.id)) {
    var done = entry.waiters[d.id];
    delete entry.waiters[d.id];
    done();
  }
}

// Do containers around the frame clip what reaches past their edges? If so,
// the page makes room for the frame's popups, instead of letting the frame
// overlap what follows.
function qsbClips(entry) {
  var now = Date.now();
  if (entry.clipsAt && now - entry.clipsAt < 5000) { return entry.clips; }
  var clips = false;
  for (var el = entry.wrap.parentElement; el && el !== document.body &&
    el !== document.documentElement; el = el.parentElement
  ) {
    var cs = window.getComputedStyle(el);
    if (cs.overflowX !== 'visible' || cs.overflowY !== 'visible') {
      clips = true;
      break;
    }
  }
  entry.clips = clips;
  entry.clipsAt = now;
  return clips;
}

function qsbResize(entry, d) {
  var h = Math.min(Math.max(parseInt(d.h, 10) || 0, 0), 50000);
  var wh = Math.min(Math.max(parseInt(d.wh, 10) || 0, 0), h);
  var dlg = Math.min(Math.max(parseInt(d.dlg, 10) || 0, 0), 5000);
  var wasDlg = entry.dlg > 0;
  entry.dlg = dlg;
  h = Math.max(h, dlg);
  // The page lays out the question (wh); the frame reaches past it for
  // popups, like entry tips, overlapping what follows. While an editor
  // dialog is open, or if containers would clip the popups, the page makes
  // room for all of it instead.
  var lh = (dlg > 0 || (h > wh + 2 && qsbClips(entry))) ? h : wh;
  entry.iframe.style.height = h + 'px';
  entry.iframe.style.zIndex = (h > lh + 2) ? 6 : 5;
  clearTimeout(entry.shrinkTimer);
  var cur = parseFloat(entry.wrap.style.height) || 0;
  if (lh < cur - 2 && !wasDlg) {
    // shrink a moment later: a click that closed a popup should land on
    // what was under the pointer, not what moves up into its place
    entry.shrinkTimer = setTimeout(function () {
      entry.wrap.style.height = lh + 'px';
      qsbLayoutChanged(entry);
    }, 400);
  } else {
    entry.wrap.style.height = lh + 'px';
  }
  qsbLayoutChanged(entry);
}

function qsbLayoutChanged(entry) {
  if (entry.mqfield) {
    MQeditor.positionRemote(entry.mqfield);
  }
  if (entry.dlg > 0) {
    qsbSendView(entry);
  }
  if (typeof window.sendLTIresizemsg === 'function') {
    clearTimeout(entry.resizeTimer);
    entry.resizeTimer = setTimeout(window.sendLTIresizemsg, 50);
  }
}

// tell a frame showing a dialog which part of it is on screen
function qsbSendView(entry) {
  var r = entry.iframe.getBoundingClientRect();
  var vh = window.innerHeight || document.documentElement.clientHeight;
  var t = Math.max(0, -r.top);
  var b = Math.min(r.height, vh - r.top);
  qsbPost(entry, { type: 'view', t: Math.round(t), h: Math.round(Math.max(0, b - t)) });
}

function qsbOnScroll() {
  if (qsbViewQueued) { return; }
  qsbViewQueued = true;
  window.requestAnimationFrame(function () {
    qsbViewQueued = false;
    qsbEntries.forEach(function (entry) {
      if (entry.dlg > 0 && entry.iframe.isConnected) { qsbSendView(entry); }
    });
  });
}

// The equation editor palette for a field in a frame is shown here, by
// MQeditor, as for a field on the page, so nothing on the page clips it.
// It's placed under an invisible stand-in positioned over the field, and
// acts on the field by sending commands to the frame. The palette layout
// comes from the field's settings, set on its mirror input; they come from
// the frame, so they're checked: variable names end up in button labels.
var qsbMqFormatRe = /^[\w ,.\-]*$/;
var qsbMqVarsRe = /^[^<>&"]*$/;

function qsbMqRect(ghost, r) {
  r = (r && typeof r === 'object') ? r : {};
  var n = function (v) { return Math.min(Math.max(parseInt(v, 10) || 0, -50000), 50000); };
  ghost.style.top = n(r.t) + 'px';
  ghost.style.left = n(r.l) + 'px';
  ghost.style.width = Math.max(0, n(r.w)) + 'px';
  ghost.style.height = Math.max(0, n(r.h)) + 'px';
}

function qsbMqShow(entry, d) {
  if (typeof MQeditor !== 'object' || typeof MQeditor.showRemote !== 'function' ||
    typeof d.n !== 'string' || !qsbIdRe.test(d.n) || !entry.nameRe.test(d.n)
  ) {
    return;
  }
  var input = document.getElementById(d.n);
  if (!input || !$.contains(entry.mirrors, input)) { return; }
  var mq = (typeof d.mq === 'string' && qsbMqFormatRe.test(d.mq)) ? d.mq.substring(0, 500) : '';
  var vars = (typeof d.vars === 'string' && qsbMqVarsRe.test(d.vars)) ? d.vars.substring(0, 2000) : '';
  var tip = (typeof d.tip === 'string') ? d.tip.substring(0, 1000) : '';
  input.setAttribute('data-mq', mq);
  input.setAttribute('data-mq-vars', vars);
  if (tip !== '') {
    input.setAttribute('data-entrytip', tip);
  } else {
    input.removeAttribute('data-entrytip');
  }
  // a new stand-in for a new field, so the palette is rebuilt for it
  var field = entry.mqfield;
  if (!field || field.id !== d.n) {
    if (field) {
      $(field.el()).remove();
    }
    field = qsbMqField(entry, d.n);
    entry.mqfield = field;
  }
  $(field.el()).toggleClass('mq-chem', !!d.chem);
  qsbMqRect(field.el(), d.r);
  field.shownAt = Date.now();
  var layoutstyle = MQeditor.showRemote(field.el(), field);
  // the on-screen-keyboard palette doesn't hold the entry tip, as the one
  // under the field does: the frame shows it under the field instead
  qsbPost(entry, { type: 'mqlayout', s: (layoutstyle === 'OSK') ? 'OSK' : 'under' });
}

function qsbMqField(entry, id) {
  var ghost = document.createElement('span');
  ghost.id = 'mqinput-' + id;
  ghost.className = 'qsb-mqfield';
  ghost.setAttribute('aria-hidden', 'true');
  ghost.style.cssText = 'position:absolute;visibility:hidden;pointer-events:none;';
  entry.wrap.appendChild(ghost);
  var field = {
    id: id,
    shownAt: 0,
    el: function () { return ghost; },
    focus: function () {
      try { entry.iframe.focus(); } catch (e) {}
      qsbPost(entry, { type: 'mqfocus' });
    },
    blur: function () {
      var inPalette = $(document.activeElement).closest('#mqeditor').length > 0;
      qsbPost(entry, { type: 'mqclose' });
      MQeditor.hideRemote(field);
      if (inPalette) {
        try { entry.iframe.focus(); } catch (e) {}
      }
    },
    remote: function (cmdtype, cmdval, fromKey) {
      qsbPost(entry, { type: 'mqcmd', t: cmdtype, v: cmdval, k: !!fromKey });
    },
    disable: function () {
      entry.enableMQ = false;
      try { entry.iframe.focus(); } catch (e) {}
      qsbPost(entry, { type: 'mqtoggle', enableMQ: false, focus: id, announce: true });
    }
  };
  return field;
}

// the field lost focus: hide the palette, unless focus went into it, or the
// field got it back
function qsbMqBlur(entry) {
  var field = entry.mqfield;
  if (!field) { return; }
  var blurAt = Date.now();
  setTimeout(function () {
    if (entry.mqfield !== field || field.shownAt > blurAt || !MQeditor.isCurrent(field) ||
      $(document.activeElement).closest('#mqeditor').length > 0 ||
      Date.now() - qsbPaletteDown < 500
    ) {
      return;
    }
    MQeditor.hideRemote(field);
  }, 150);
}

// An upload from the frame's essay editor (images, or attachments), which
// can't upload itself as it has no session. Done here as the page's own
// editor would, with the assessment's upload context, asking for a URL the
// frame can load without a session. The frame only gets back the URL of the
// file it sent.
function qsbUpload(entry, d) {
  var id = parseInt(d.id, 10);
  if (isNaN(id)) { return; }
  function reply(msg) {
    msg.type = 'uploaded';
    msg.id = id;
    qsbPost(entry, msg);
  }
  if (!entry.canUpload || typeof image_upload_handler !== 'function') {
    reply({ error: _('Upload failed') });
    return;
  }
  if (typeof File === 'undefined' || !(d.f instanceof File) || d.f.size > qsbMaxUpload ||
    (d.attach !== true && d.f.type === 'image/svg+xml')
  ) {
    reply({ error: _('Invalid file') });
    return;
  }
  if (entry.uploading >= 3 || entry.uploads >= 200) {
    reply({ error: _('Too many uploads; try again later') });
    return;
  }
  entry.uploading++;
  entry.uploads++;
  var file = d.f;
  var name = String(file.name || 'file').substring(0, 200);
  var blobInfo = {
    blob: function () { return file; },
    filename: function () { return name; },
    base64: function () { return ''; }
  };
  var ctx = (window.editorUploadCtx && typeof window.editorUploadCtx['*'] === 'string') ?
    window.editorUploadCtx['*'] : '';
  var lastProgress = 0;
  image_upload_handler(blobInfo, function (p) {
    var now = Date.now();
    if (now - lastProgress > 200) {
      lastProgress = now;
      qsbPost(entry, { type: 'progress', id: id, p: Number(p) || 0 });
    }
  }, d.attach === true, { ctx: ctx, sbx: true }).then(function (location) {
    reply({ location: String(location) });
  }, function (err) {
    reply({ error: (err && typeof err.message === 'string') ? err.message : _('Upload failed') });
  }).then(function () {
    entry.uploading--;
  });
}

// Download a CSV link clicked in the frame. The frame doesn't have
// allow-downloads, so the page performs the download, enforcing text/csv,
// a .csv filename, size/rate limits, and user activation.
function qsbCsvDownload(entry, d) {
  if (typeof d.name !== 'string' || typeof d.href !== 'string' ||
    d.href.length > qsbMaxCsvSize || !qsbCsvHrefRe.test(d.href)
  ) {
    return;
  }
  var now = Date.now();
  if (now - qsbLastCsvDownload < 500) { return; }
  if (navigator.userActivation && !navigator.userActivation.isActive) { return; }
  qsbLastCsvDownload = now;
  var csvText;
  try {
    csvText = decodeURIComponent(d.href.substring(qsbCsvPrefix.length));
  } catch (e) {
    return;
  }
  var name = d.name.replace(/[/\\:*?"<>|\x00-\x1f]/g, '_').trim().substring(0, 200);
  if (!/\.csv$/i.test(name)) {
    name = (name || 'data') + '.csv';
  }
  var blob = new Blob([csvText], { type: 'text/csv;charset=utf-8' });
  var url = URL.createObjectURL(blob);
  var a = document.createElement('a');
  a.href = url;
  a.download = name;
  a.style.display = 'none';
  document.body.appendChild(a);
  a.click();
  document.body.removeChild(a);
  setTimeout(function () { URL.revokeObjectURL(url); }, 1000);
}

// Enter in an answer box: submit, as initEnterHandler would
function qsbEnter(entry, d) {
  var now = Date.now();
  if (typeof d.n !== 'string' || !entry.nameRe.test(d.n) || now - qsbLastEnter < 1000) { return; }
  qsbLastEnter = now;
  var btn = $(entry.src).closest('.questionwrap').find('.submitbtnwrap .primary');
  if (btn.length > 0 && !btn.is(':disabled')) {
    btn.trigger('click');
  }
}

function qsbOnMessage(e) {
  var d = e.data;
  if (!d || typeof d !== 'object' || d.qsb !== 1) { return; }
  var entry = null;
  for (var i = 0; i < qsbEntries.length; i++) {
    if (qsbEntries[i].iframe.contentWindow === e.source) {
      entry = qsbEntries[i];
      break;
    }
  }
  if (!entry || e.origin !== entry.origin) { return; }
  if (d.type === 'ready') {
    entry.ready = true;
    qsbMaybeStart(entry);
  } else if (!entry.started) {
    return;
  } else if (d.type === 'sync') {
    qsbApplySync(entry, d);
  } else if (d.type === 'resize') {
    qsbResize(entry, d);
  } else if (d.type === 'enter') {
    qsbEnter(entry, d);
  } else if (d.type === 'upload') {
    qsbUpload(entry, d);
  } else if (d.type === 'csvdownload') {
    qsbCsvDownload(entry, d);
  } else if (d.type === 'math') {
    qsbMath(entry, d, function (msg) { qsbPost(entry, msg); });
  } else if (d.type === 'mqshow') {
    qsbMqShow(entry, d);
  } else if (d.type === 'mqpos') {
    if (entry.mqfield) {
      qsbMqRect(entry.mqfield.el(), d.r);
      MQeditor.positionRemote(entry.mqfield);
    }
  } else if (d.type === 'mqblur') {
    qsbMqBlur(entry);
  } else if (d.type === 'mqpalette') {
    if (entry.mqfield && MQeditor.isCurrent(entry.mqfield)) {
      MQeditor.focusPalette();
    }
  } else if (d.type === 'mqdisable') {
    if (entry.enableMQ && entry.mqfield) {
      entry.enableMQ = false;
      if (typeof MQeditor === 'object' && typeof MQeditor.triggerDisable === 'function') {
        MQeditor.triggerDisable();
      }
    }
  }
}

// Builds the frames for the placeholders in baseel (called from init, with
// its paramarr). Returns the param keys (qrefs) of the sandboxed questions,
// which the page doesn't set up itself.
function initQuestionSandboxes(paramarr, enableMQ, baseel) {
  var handled = {};
  var srcs = $(baseel || document).find('div.qsandboxsrc');
  if (srcs.length === 0) { return handled; }
  if (!qsbListening) {
    window.addEventListener('message', qsbOnMessage);
    // scrolling moves the part of a frame that's showing (for dialogs)
    window.addEventListener('scroll', qsbOnScroll, true);
    window.addEventListener('resize', qsbOnScroll);
    // a press in the palette may take focus from a frame's field for a moment
    $(document).on('mousedown touchstart', '#mqeditor', function () {
      qsbPaletteDown = Date.now();
    });
    qsbListening = true;
  }
  qsbCleanup();
  var cfg = qsbConfig();
  var qn = qsbInitQn(paramarr, baseel);
  srcs.each(function (i, src) {
    var entry = null;
    for (var j = 0; j < qsbEntries.length; j++) {
      if (qsbEntries[j].src === src) { entry = qsbEntries[j]; }
    }
    if (!entry && !src.hasAttribute('data-qsbbuilt')) {
      entry = qsbBuild(src, cfg, qn);
    }
    if (!entry) { return; }
    Object.keys(entry.qrefs).forEach(function (k) { handled[k] = true; });
    if (!entry.inited) {
      entry.inited = true;
      entry.enableMQ = enableMQ;
      qsbMaybeStart(entry);
    }
  });
  return handled;
}

function toggleSandboxMQ(enableMQ) {
  qsbCleanup();
  var want = !!enableMQ;
  qsbEntries.forEach(function (entry) {
    entry.enableMQ = want;
    if (entry.started) {
      qsbPost(entry, { type: 'mqtoggle', enableMQ: want });
    }
  });
}

// Asks the frames for the given questions (array of question numbers, or
// 'all') to send their final values, running their pre-submit callbacks.
// Returns a Promise resolved once they have (or after a timeout), or null if
// there are no frames to wait for, so callers can go on right away.
function flushSandboxes(qns) {
  qsbCleanup();
  if (qns !== 'all' && !Array.isArray(qns)) {
    qns = [qns];
  }
  var list = qsbEntries.filter(function (entry) {
    return entry.started && (qns === 'all' || qns.map(Number).indexOf(entry.qn) !== -1);
  });
  if (list.length === 0) { return null; }
  return new Promise(function (resolve) {
    var remaining = list.length;
    var finished = false;
    function finish() {
      if (!finished) {
        finished = true;
        resolve();
      }
    }
    setTimeout(finish, 2000);
    list.forEach(function (entry) {
      var id = ++qsbFlushCounter;
      entry.waiters[id] = function () {
        remaining--;
        if (remaining <= 0) { finish(); }
      };
      qsbPost(entry, { type: 'flush', id: id });
    });
  });
}

return {
  init: init,
  initJsxSandboxes: initJsxSandboxes,
  flushSandboxes: flushSandboxes,
  toggleSandboxMQ: toggleSandboxMQ,
  clearparams: clearparams,
  preSubmitForm: preSubmitForm,
  preSubmit: preSubmit,
  preSubmitString: preSubmitString,
  clearLivePreviewTimeouts: clearLivePreviewTimeouts,
  syntaxCheckMQ: syntaxCheckMQ,
  clearTips: clearTips,
  handleMQenter: handleMQenter,
  toggleMQfillins: toggleMQfillins,
  checkInput: checkInput
};

}(jQuery));

// need in global scope for drawing
function prepWithMath(str) {
	str = str.replace(/\b(abs|acos|asin|atan|ceil|floor|cos|sin|tan|sqrt|exp|max|min|pow)\(/g, 'Math.$1(');
	str = str.replace(/\(E\)/g,'(Math.E)');
	str = str.replace(/\((PI|pi)\)/g,'(Math.PI)');
	return str;
}

function toggleinlinebtn(n,p){ //n: target, p: click el
	var btn = document.getElementById(p);
	var el=document.getElementById(n);
	if (el.style.display=="none") {
		el.style.display="";
		el.setAttribute("aria-hidden",false);
		btn.setAttribute("aria-expanded",true);
	} else {
		el.style.display="none";
		el.setAttribute("aria-hidden",true);
		btn.setAttribute("aria-expanded",false);
	}
	var k=btn.innerHTML;
	btn.innerHTML = k.match(/\[\+\]/)?k.replace(/\[\+\]/,'[-]'):k.replace(/\[\-\]/,'[+]');
    sendLTIresizemsg();
}

var seqgroupcollapsed = {};
function setupSeqPartToggles(base) {
    var righttri = '<svg style="vertical-align:middle" width="12" height="12" viewBox="0 0 12 12"><path d="M2 2 L2 10 L10 6 Z" fill="currentColor"/></svg>';
    var downtri = '<svg style="vertical-align:middle" width="12" height="12" viewBox="0 0 12 12"><path d="M2 2 L10 2 L6 10 Z" fill="currentColor"/></svg>';
    if (base.id && base.id.match(/questionwrap/)) {
        var qn = parseInt(base.id.substr(12));
        var seqseps = $(base).find(".seqsep");
        if (!seqgroupcollapsed[qn] || seqseps.length == 1) {
            seqgroupcollapsed[qn] = {};
        }
        if (seqseps.length > 1) {
            for (var i=0; i < seqseps.length - 1; i++) {
                $(seqseps[i]).next().attr("id", "seqgrp"+qn+"-"+i);
                if (seqgroupcollapsed[qn][i]) {
                    $(seqseps[i]).next().hide();
                }
                $(seqseps[i]).prepend($("<button>", {
                    class: "plain slim",
                    style: "color: inherit",
                    "aria-expanded": !seqgroupcollapsed[qn][i],
                    "aria-controls": "seqgrp"+qn+"-"+i,
                    "aria-label": seqgroupcollapsed[qn][i] ? _('Expand') : _('Collapse'),
                    html: seqgroupcollapsed[qn][i] ? righttri : downtri,
                    type: 'button',
                    click: function (e) {
                        var state = (this.getAttribute("aria-expanded") == 'true');
                        var ctls = this.getAttribute("aria-controls");
                        if (state) {
                            this.setAttribute("aria-expanded", "false");
                            this.setAttribute("aria-label", _('Expand'));
                            this.innerHTML = righttri
                        } else {
                            this.setAttribute("aria-expanded", "true");
                            this.setAttribute("aria-label", _('Collapse'));
                            this.innerHTML = downtri;
                        }
                        $("#"+ctls).slideToggle(300);
                        var pts = ctls.substr(6).split("-");
                        seqgroupcollapsed[pts[0]][pts[1]] = state;
                        sendLTIresizemsg();
                    }
                }));
            }
        }
    }
}


/*******************************************************

AutoSuggest - a javascript automatic text input completion component
Copyright (C) 2005 Joe Kepley, The Sling & Rock Design Group, Inc.

This library is free software; you can redistribute it and/or
modify it under the terms of the GNU Lesser General Public
License as published by the Free Software Foundation; either
version 2.1 of the License, or (at your option) any later version.

This library is distributed in the hope that it will be useful,
but WITHOUT ANY WARRANTY; without even the implied warranty of
MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the GNU
Lesser General Public License for more details.

You should have received a copy of the GNU Lesser General Public
License along with this library; if not, write to the Free Software
Foundation, Inc., 59 Temple Place, Suite 330, Boston, MA  02111-1307  USA

*******************************************************

Please send any useful modifications or improvements via
email to joekepley at yahoo (dot) com

*******************************************************/

function AutoSuggest(elem, suggestions)
{

	//The 'me' variable allow you to access the AutoSuggest object
	//from the elem's event handlers defined below.
	var me = this;

	//A reference to the element we're binding the list to.
	this.elem = elem;

	this.suggestions = suggestions;

	//Arrow to store a subset of eligible suggestions that match the user's input
	this.eligible = new Array();

	//The text input by the user.
	this.inputText = null;

	//A pointer to the index of the highlighted eligible item. -1 means nothing highlighted.
	this.highlighted = -1;

	//A div to use to create the dropdown.
	this.div = document.getElementById("autosuggest");
	if (this.div == null) {
		this.div = document.createElement("div");
		this.div.id = "autosuggest";
		document.getElementsByTagName('body')[0].appendChild(this.div);
		this.div.appendChild(document.createElement("ul"));
	}


	//Do you want to remember what keycode means what? Me neither.
	var TAB = 9;
	var ESC = 27;
	var KEYUP = 38;
	var KEYDN = 40;
	var ENTER = 13;


	//The browsers' own autocomplete feature can be problematic, since it will
	//be making suggestions from the users' past input.
	//Setting this attribute should turn it off.
	elem.setAttribute("autocomplete","off");

	//We need to be able to reference the elem by id. If it doesn't have an id, set one.
	if(!elem.id)
	{
		var id = "autosuggest" + AutoSuggestIdCounter;
		AutoSuggestIdCounter++;

		elem.id = id;
	}


	/********************************************************
	onkeydown event handler for the input elem.
	Tab key = use the highlighted suggestion, if there is one.
	Esc key = get rid of the autosuggest dropdown
	Up/down arrows = Move the highlight up and down in the suggestions.
	********************************************************/
	elem.onkeydown = function(ev)
	{
		var key = me.getKeyCode(ev);

		switch(key)
		{
			case TAB:
			me.useSuggestion("tab");
			break;

			case ENTER:
            if (me.highlighted > -1) {
                ev.stopImmediatePropagation();
            }
			me.useSuggestion("enter");
			return false;
			break;

			case ESC:
			me.hideDiv();
			break;

			case KEYUP:
			if (me.highlighted > 0)
			{
				me.highlighted--;
			}
			me.changeHighlight(key);
			break;

			case KEYDN:
			if (me.highlighted < (me.eligible.length - 1))
			{
				me.highlighted++;
			}
			me.changeHighlight(key);
			break;
		}
	};

	/********************************************************
	onkeyup handler for the elem
	If the text is of sufficient length, and has been changed,
	then display a list of eligible suggestions.
	********************************************************/
	elem.onkeyup = function(ev)
	{
		var key = me.getKeyCode(ev);
		switch(key)
		{
		//The control keys were already handled by onkeydown, so do nothing.
		case TAB:
		case ESC:
		case KEYUP:
		case KEYDN:
			return;
		default:

			if (this.value.length > 1) //this.value != me.inputText &&
			{
				me.inputText = this.value;
				me.getEligible();
				if (me.eligible.length>0) {
					me.highlighted = 0;
				} else {
					me.highlighted = -1;
				}
				me.createDiv();
				me.positionDiv();
				me.showDiv();
			}
			else
			{
				me.hideDiv();
				if (this.value.length==0) {
					me.inputText = '';
				}
			}
		}
	};
	elem.onblur = function(ev) {
        //setTimeout(me.hideDiv,100);
        me.hideDiv();
	}



	/********************************************************
	Insert the highlighted suggestion into the input box, and
	remove the suggestion dropdown.
	********************************************************/
	this.useSuggestion = function(how)
	{
		if (this.highlighted > -1)
		{
			this.elem.value = this.eligible[this.highlighted];
			this.hideDiv();
		} else {
			//this.elem.value = '';
			this.hideDiv();
		}
	};

	/********************************************************
	Display the dropdown. Pretty straightforward.
	********************************************************/
	this.showDiv = function()
	{
		this.div.style.display = 'block';
	};

	/********************************************************
	Hide the dropdown and clear any highlight.
	********************************************************/
	this.hideDiv = function()
	{
		me.div.style.display = 'none';
		me.highlighted = -1;
	};

	/********************************************************
	Modify the HTML in the dropdown to move the highlight.
	********************************************************/
	this.changeHighlight = function()
	{
		var lis = this.div.getElementsByTagName('LI');
		for (i in lis)
		{
			var li = lis[i];
			if (this.highlighted == i)
			{
				li.className = "selected";
			}
			else
			{
				li.className = "";
			}

		}
	};

	/********************************************************
	Position the dropdown div below the input text field.
	********************************************************/
	this.positionDiv = function()
	{
		var el = this.elem;
		var pos = findPos(el);
		pos[1] += el.offsetHeight;

		this.div.style.left = pos[0] + 'px';
		this.div.style.top = pos[1] + 'px';
	};

	/********************************************************
	Build the HTML for the dropdown div
	********************************************************/
	this.createDiv = function()
	{
		var ul = document.createElement('ul');

		//Create an array of LI's for the words.
		for (i in this.eligible)
		{
			var word = this.eligible[i];

			var li = document.createElement('li');
			var a = document.createElement('a');
			a.href="#";//javascript:false;";
			a.onclick= function() {return false;}
			a.innerHTML = word;
			li.appendChild(a);

			if (me.highlighted == i)
			{
				li.className = "selected";
			}

			ul.appendChild(li);
		}

		this.div.replaceChild(ul,this.div.childNodes[0]);


		/********************************************************
		mouseover handler for the dropdown ul
		move the highlighted suggestion with the mouse
        ********************************************************/
        this.setHighlight = function(ev)
		{
			//Walk up from target until you find the LI.
			var target = me.getEventSource(ev);
			while (target.parentNode && target.tagName.toUpperCase() != 'LI')
			{
				target = target.parentNode;
			}

			var lis = me.div.getElementsByTagName('LI');


			for (i in lis)
			{
				var li = lis[i];
				if(li == target)
				{
					me.highlighted = i;
					break;
				}
			}
			me.changeHighlight();
        };
        ul.onmouseover = me.setHighlight;

		/********************************************************
		click handler for the dropdown ul
		insert the clicked suggestion into the input
        ********************************************************/
        
		ul.onmousedown = ul.ontouchstart = function(ev)
		{
            me.setHighlight(ev);
			me.useSuggestion("click");
			me.hideDiv();
			me.cancelEvent(ev);
			return false;
		};

		this.div.className="suggestion_list";
		this.div.style.position = 'absolute';

	};

	/********************************************************
	determine which of the suggestions matches the input
	********************************************************/
	this.getEligible = function()
	{
		this.eligible = new Array();
		var added = ',';
		if (this.inputText.indexOf(" ") == -1) {
			var bndreg = new RegExp("\\b"+this.inputText.toLowerCase());
			for (i in this.suggestions)
			{
				var suggestion = this.suggestions[i];
				if(suggestion.toLowerCase().match(bndreg))
				{
					this.eligible[this.eligible.length]=suggestion;
					added += i+',';
				}
			}
		}
		/*for (i in this.suggestions)
		{
			var suggestion = this.suggestions[i];

			if(suggestion.toLowerCase().indexOf(this.inputText.toLowerCase()) >-1 && added.indexOf(','+i+',')<0)
			{
				this.eligible[this.eligible.length]=suggestion;
			}
		}*/
	};

	/********************************************************
	Helper function to determine the keycode pressed in a
	browser-independent manner.
	********************************************************/
	this.getKeyCode = function(ev)
	{
		if(ev)			//Moz
		{
			return ev.keyCode;
		}
		if(window.event)	//IE
		{
			return window.event.keyCode;
		}
	};

	/********************************************************
	Helper function to determine the event source element in a
	browser-independent manner.
	********************************************************/
	this.getEventSource = function(ev)
	{
		if(ev)			//Moz
		{
			return ev.target;
		}

		if(window.event)	//IE
		{
			return window.event.srcElement;
		}
	};

	/********************************************************
	Helper function to cancel an event in a
	browser-independent manner.
	(Returning false helps too).
	********************************************************/
	this.cancelEvent = function(ev)
	{
		if(ev)			//Moz
		{
			ev.preventDefault();
			ev.stopPropagation();
		}
		if(window.event)	//IE
		{
			window.event.returnValue = false;
		}
	}
}

//counter to help create unique ID's
var AutoSuggestIdCounter = 0;
var autoSuggestLists = {};
var autoSuggestObjects = {};

//override document.write to prevent errors
document.write = function() {};
