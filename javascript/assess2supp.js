/*
Assess2 standalone support
 */
var allJsParams = {};

function showandinit(qn, data) {
    $('#questionwrap'+qn).html(data.html);
    showerrors(data.errors);
    initq(qn, data.jsparams);
}

function inIframe() {
    try {
        return window.self !== window.top;
    } catch (e) {
        return true;
    }
}

function showerrors(errors) {
    var err = $('#errorslist');
    err.empty();
    if (errors.length > 0) {
        for (var i=0; i<errors.length; i++) {
            err.append($("<li>", {text: errors[i]}));
        }
        err.show();
    } else {
        err.hide();
    }
}

function submitq(qn, flushed) {
    // questions in the question sandbox send their final values first
    var flush = (flushed || !window.imathasAssess.flushSandboxes) ? null :
        window.imathasAssess.flushSandboxes([qn]);
    if (flush) {
        flush.then(function () { submitq(qn, true); });
        return;
    }
    $("#results"+qn).html(_('Submitting...'));
    var data = dopresubmit(qn, true);
    data.append('state', document.getElementById('state').value);
    $.ajax({
        url: window.location.pathname,
        type: 'POST',
        dataType: 'json',
        data: data,
        processData: false,
        contentType: false
      }).done(function(msg) {
        var data = parseJwt(msg.jwt);
        $("#state").val(data.state);
        showerrors(data.errors);
        if (msg.disp) {
          if (msg.disp.hidescoreval != 1) {
            if (msg.disp.hidescoreval == 2) {
              let resmsg = '';
              if (data.score > .99) {
                resmsg = window.correctmsg ?? _('Correct');
              } else {
                if (data.score > .01) {
                  resmsg = window.partcorrectmsg ??_('Partially Correct');
                } else {
                  resmsg = window.incorrectmsg ??_('Incorrect');
                }
                let cantryagain = true;
                if (msg.disp.jsparams?.partatt) {
                  cantryagain = false;
                  for (let i=0; i<msg.disp.jsparams.partatt.length; i++) {
                    if (msg.disp.jsparams.partatt[i] < msg.disp.jsparams.maxtries) {
                      cantryagain = true;
                      break;
                    }
                  }
                }
                if (cantryagain) {
                  resmsg += ' - ' + _('Try Again');
                }
              }
              $("#results"+qn).text(resmsg);
            } else {
              $("#results"+qn).html(_("Score: ")+data.score);
            }
          }
          showandinit(qn, msg.disp);
        } else {
            $("#results"+qn).html(_('Question Submitted'));
            $("#questionwrap"+qn).empty();
        }
        sendupscores(msg.jwt);
      }).always(function(msg) {
        $("#toscoreqn").val('');
      });
}

function sendupscores(msg) {
    if(inIframe()) {
        var returnobj = {
            subject: "lti.ext.imathas.result",
            jwt: msg,
            frame_id: frame_id
        };
        window.parent.postMessage(JSON.stringify(returnobj), '*');
    }
}

function regenq(qn) {
    $("#results"+qn).empty();
    $.ajax({
        url: window.location.pathname,
        type: 'POST',
        dataType: 'json',
        data: {
            state: document.getElementById('state').value,
            regen: qn,
            ajax: 1
        }
      }).done(function(data) {
        $("#state").val(data.state);
        showerrors(data.disp.errors);
        showandinit(qn, data.disp);
      }).always(function(msg) {
        $("#toscoreqn").val('');
      });
}

function loadquestionById(qn, qsid) {
    $("#results"+qn).empty();
    $("#questionwrap"+qn).empty();
    var url = window.location.href.replace(/id=\d+/,'id='+qsid);
    $.ajax({
        url: url,
        type: 'POST',
        dataType: 'json',
        data: {
            ajax: true
        }
      }).done(function(msg) {
        $("#state").val(msg.state);
        showandinit(qn, msg.disp);
      }).always(function(msg) {
        $("#toscoreqn").val('');
      });
}
function loadquestionByJwt(qn, jwt) {
    $("#results"+qn).empty();
    $("#questionwrap"+qn).empty();
    $.ajax({
        url: window.location.pathname,
        type: 'POST',
        dataType: 'json',
        data: {
            jwt: jwt,
            ajax: true
        }
      }).done(function(msg) {
        $("#state").val(msg.state);
        showandinit(qn, msg.disp);
      }).always(function(msg) {
        $("#toscoreqn").val('');
      });
}

$(function() {
    $(window).on('message', function(e) {
        var msg = e.originalEvent.data;
        // only the embedding page, not frames in this one, like question sandboxes
        if (typeof msg != 'string' || e.originalEvent.source !== window.parent) { return; }
        if (msg == 'submit') {
            submitq(thisqn);
        } else if (msg.match(/imathas\.show/)) {
            var data = JSON.parse(msg);
            if (data.jwt) {
                loadquestionByJwt(thisqn, data.jwt);
            } else if (data.id) {
                loadquestionById(thisqn, data.id);
            }
        }
    });
});

function disableInputs(qn, disabled) {
  var regex, pn;
  for (var i=0;i<disabled.length;i++) {
    pn = disabled[i];
    // out of tries - disable inputs
    if (pn === 'all') {
      regex = new RegExp('^(qn|tc|qs)(' + (qn) + '\\b|' + (qn + 1) + '\\d{3}\\b)');
    } else if (pn === 0) {
      regex = new RegExp('^(qn|tc|qs)(' + (qn) + '\\b|' + ((qn + 1) * 1000 + pn * 1) + '\\b)');
    } else {
      regex = new RegExp('^(qn|tc|qs)' + ((qn + 1) * 1000 + pn * 1) + '\\b');
    }
    $('#questionwrap' + qn).find('input,select,textarea').each(function (i, el) {
      if (el.name.match(regex)) {
        el.disabled = true;
      }
    });
  }
}

 function initq(qn, jsparams) {
   var qwrap = document.getElementById('questionwrap'+qn);

   setTimeout(window.drawPics, 100);
   window.initSageCell(qwrap);
   window.initlinkmarkup(qwrap);
   window.rendermathnode(qwrap);
   window.setInitValues(qwrap, jsparams);

   if (jsparams.disabled) {
     disableInputs(qn, jsparams.disabled);
   }
   var useMQ = !jsparams.noMQ;
   window.imathasAssess.init(jsparams, useMQ, qwrap);

   if (jsparams.helps && jsparams.helps.length > 0) {
     addHelps(qwrap, jsparams.helps);
   }
   
   allJsParams[qn] = jsparams;
   if (typeof sendresizemsg === 'function') {
    sendresizemsg();
   }
 }

 function addHelps(qwrap, helps) {
   if ($(qwrap).find(".qhelps").length == 0) {
     var $ul = $('<ul>', {class: 'helplist'});
     $ul.append($('<li>').text(_('Question Help') + ':'));
     for (let help of helps) {
       let url = (help.url || '').trim();
       if (!/^https?:\/\//i.test(url) && !/^\/[^\/]/.test(url)) {
         continue;
       }
       let title = help.label || '';
       let icon = '<svg viewBox="0 0 24 24" width="16" height="16" stroke="black" stroke-width="2" fill="none" stroke-linecap="round" stroke-linejoin="round"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path><polyline points="14 2 14 8 20 8"></polyline><line x1="16" y1="13" x2="8" y2="13"></line><line x1="16" y1="17" x2="8" y2="17"></line><polyline points="10 9 9 9 8 9"></polyline></svg>';
       if (help.label == 'video') {
         title = _('Video');
         icon = '<svg viewBox="0 0 24 24" width="16" height="16" stroke="black" stroke-width="2" fill="none" stroke-linecap="round" stroke-linejoin="round"><path d="M22.54 6.42a2.78 2.78 0 0 0-1.94-2C18.88 4 12 4 12 4s-6.88 0-8.6.46a2.78 2.78 0 0 0-1.94 2A29 29 0 0 0 1 11.75a29 29 0 0 0 .46 5.33A2.78 2.78 0 0 0 3.4 19c1.72.46 8.6.46 8.6.46s6.88 0 8.6-.46a2.78 2.78 0 0 0 1.94-2 29 29 0 0 0 .46-5.25 29 29 0 0 0-.46-5.33z"></path><polygon points="9.75 15.02 15.5 11.75 9.75 8.48 9.75 15.02"></polygon></svg>';
       } else if (help.label == 'read') {
         title = _('Read');
       } else if (help.label == 'ex') {
         title = _('Written Example');
       }

       let $a = $('<a>', {target: 'qhelp', href: url});
       if (help.descr && help.descr != '') {
         $a.attr('title', help.descr);
         $a.attr('aria-label', title + ' ' + help.descr);
       }
       $a.append(icon).append(document.createTextNode(' ' + title));
       $ul.append($('<li>').append($a));
     }
     if ($ul.children().length > 1) {
       $(qwrap).append($("<div>", {class: "qhelps"}).append($ul));
     }
   }
 }

 function setInitValues(qwrap, jsparams) {
   var regex = new RegExp('^(qn|tc|qs)\\d');
   window.$(qwrap).find('input,select,textarea').each(function (index, el) {
     if (el.name.match(regex)) {
       if (el.type === 'radio' || el.type === 'checkbox') {
         if (el.checked) {
           el.setAttribute('data-initval', el.value);
         }
       } else {
         const qref = parseInt(el.name.substr(2));
         if (jsparams[qref].qtype == 'draw' && el.value === '') {
            el.setAttribute('data-initval', ';;;;;;;;');
         } else {
            el.setAttribute('data-initval', el.value);
         }
       }
     }
   });
 }

 function getChangedQuestions(qns) {
   if (typeof qns !== 'object') {
     qns = [qns];
   }
   const changed = {};
   for (let k = 0; k < qns.length; k++) {
     const qn = qns[k];
     var regex = new RegExp('^(qn|tc|qs)(' + qn + '\\b|' + (qn * 1 + 1) + '\\d{3})');
     window.$('#questionwrap' + qn).find('input,select,textarea').each(function (i, el) {
       if ((m = el.name.match(regex)) !== null && !el.name.match(/-val/)) {
         let thisChanged = false;
         if (el.type === 'radio' || el.type === 'checkbox') {
           if (el.checked && el.value !== el.getAttribute('data-initval')) {
             thisChanged = true;
           } else if (!el.checked && el.value === el.getAttribute('data-initval')) {
             thisChanged = true;
           }
         } else {
           if (el.value.trim() !== el.getAttribute('data-initval') && el.value.trim() !== '') {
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
     const curqparams = allJsParams[qn];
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
   return changed;
 }

 function dopresubmit(qns, forbackground) {
   if (typeof qns !== 'object') {
     qns = [qns];
   }
   // For a form submit: questions in the question sandbox send their final
   // values first, so cancel this submit, and submit again once they have.
   if (!forbackground && !dopresubmit.flushed) {
     var flush = window.imathasAssess.flushSandboxes ?
       window.imathasAssess.flushSandboxes(qns) : null;
     var form = $('#questionwrap' + qns[0]).closest('form')[0];
     if (flush && form) {
       var submitter = (window.event && window.event.submitter) || null;
       if (submitter && submitter.form !== form) {
         submitter = null;
       }
       flush.then(function () {
         dopresubmit.flushed = true;
         try {
           if (form.requestSubmit) {
             form.requestSubmit(submitter);
           } else if (dopresubmit(qns, false)) {
             form.submit();
           }
         } finally {
           dopresubmit.flushed = false;
         }
       });
       return false;
     }
   }
   if (forbackground) {
     var data = new FormData();
   }
   for (let k in window.callbackstack) {
     k = parseInt(k);
     if (qns.indexOf(k < 1000 ? k : (Math.floor(k / 1000) - 1)) > -1) {
       window.callbackstack[k](k);
     }
   }
   if (typeof window.tinyMCE !== 'undefined') { window.tinyMCE.triggerSave(); }
   window.MQeditor.resetEditor();
   window.imathasAssess.clearTips();

   for (let k = 0; k < qns.length; k++) {
     const qn = qns[k];

     var regex = new RegExp('^(qn|tc|qs)(' + qn + '\\b|' + (qn + 1) + '\\d{3})');
     window.$('#questionwrap' + qn).find('input,select,textarea').each(function (i, el) {
       if (el.name.match(regex)) {
         var namepts = el.name.split(/-/);
         if (namepts.length == 1 || namepts[1] == '0') {
            valstr = window.imathasAssess.preSubmit(namepts[0].substr(2));
            if (valstr !== false) {
                if (forbackground) {
                    data.append(namepts[0] + '-val', valstr);
                } else {
                    $('#questionwrap' + qn).append($('<input>', {
                    type: 'hidden',
                    name: namepts[0] + '-val',
                    value: valstr
                    }));
                }
            }
         }
         if ((el.type !== 'radio' && el.type !== 'checkbox') || el.checked) {
           if (el.type === 'file' && el.files.length > 0) {
             if (forbackground) {
               data.append(el.name, el.files[0]);
             }
           } else {
             if (forbackground) {
               data.append(el.name, window.imathasAssess.preSubmitString(el.name, el.value));
             } else {
               el.value = window.imathasAssess.preSubmitString(el.name, el.value);
             }
           }
         }
       }
     });
     const curqparams = allJsParams[qn];
     for (const qref in curqparams) {
         if (typeof curqparams[qref] == 'object' && curqparams[qref].choicemap) {
             if (forbackground) {
                data.append("qn"+qref+'-choicemap', curqparams[qref].choicemap);
             } else {
                $('#questionwrap' + qn).append($('<input>', {
                    type: 'hidden',
                    name: "qn"+qref+'-choicemap',
                    value: curqparams[qref].choicemap
                }));
   }
        }
     }
   }
   var changed = getChangedQuestions(qns);

   if (forbackground) {
     data.append('toscoreqn', JSON.stringify(changed));
     return data;
   } else {
     $("input[name=toscoreqn]").val(JSON.stringify(changed));
   }
   return true;
  }

  function parseJwt (token) {
    var base64Url = token.split('.')[1];
    var base64 = base64Url.replace(/-/g, '+').replace(/_/g, '/');
    var jsonPayload = decodeURIComponent(atob(base64).split('').map(function(c) {
        return '%' + ('00' + c.charCodeAt(0).toString(16)).slice(-2);
    }).join(''));

    return JSON.parse(jsonPayload);
 };
