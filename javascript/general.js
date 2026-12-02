
function basicahah(url, target, def) {
  if (def==null) { def =  ' Fetching data... ';}
  document.getElementById(target).textContent = def;
  var hasreq = false;
  if (window.XMLHttpRequest) {
    req = new XMLHttpRequest();
    hasreq = true;
  } else if (window.ActiveXObject) {
    req = new ActiveXObject("Microsoft.XMLHTTP");
    hasreq = true;
  }
  if (hasreq) {
    req.onreadystatechange = function() {basicahahDone(url, target);};
    req.open("GET", url, true);
    req.send("");
  }
}

function basicahahDone(url, target) {
  if (req.readyState == 4) { // only if req is "loaded"
    if (req.status == 200) { // only if "OK"
      document.getElementById(target).innerHTML = req.responseText;
    } else {
      document.getElementById(target).textContent=" AHAH Error: "+ req.status + ", " +req.statusText;
    }
  }
}

function arraysearch(needle,hay) {
      for (var i=0; i<hay.length;i++) {
            if (hay[i]==needle) {
                  return i;
            }
      }
      return -1;
   }

var tipobj = 0; var curtipel = null;
function tipshow(el,tip, e) {
	if (typeof e != 'undefined' && e.type=='touchstart') {
		if (curtipel == el) {
			tipout();
			return false;
		}
		jQuery(document).on('touchstart.tipshow', function() {
			tipout(el);
		});
	}
	if (curtipel==el) {
		return;
	}
	if (typeof tipobj!= 'object') {
		tipobj = document.createElement("div");
        if (typeof window.imathasAssess != 'undefined') {
            tipobj.className = "dropdown-pane tooltip-pane";
        } else {
		tipobj.className = "tips";
        }
		tipobj.setAttribute("role","tooltip");
		tipobj.id = "hovertipsholder";
		document.getElementsByTagName("body")[0].appendChild(tipobj);
	}
	curtipel = el;
	// data-tip is plain text (it may come from user-authored content); newlines are kept.
	// HTML is only allowed via the tip argument, which must come from trusted code.
	tipobj.style.whiteSpace = "pre-line";
	if (el.hasAttribute("data-tip")) {
		tipobj.textContent = el.getAttribute("data-tip");
	} else {
		tipobj.innerHTML = tip;
	}
	tipobj.style.left = "5px";
	//tipobj.style.display = "block";
	$(tipobj).stop(true,true).fadeIn(100);
	tipobj.setAttribute("aria-hidden","false");
	el.setAttribute("aria-describedby", "hovertipsholder");

	if (typeof usingASCIIMath!='undefined' && typeof noMathRender != 'undefined') {
		if (usingASCIIMath && !noMathRender && tipobj.innerHTML.indexOf('`')!=-1) {
			rendermathnode(tipobj);
		}
	}
	var p = findPos(el);

	if (self.innerHeight) {
		x = self.innerWidth;
	} else if (document.documentElement && document.documentElement.clientHeight) {
		x = document.documentElement.clientWidth;
	} else if (document.body) {
		x = document.body.clientWidth;
	}
	var scrOfX = 0;
	if( typeof( window.pageYOffset ) == 'number' ) {
	    scrOfX = window.pageXOffset;
	} else if( document.body && ( document.body.scrollLeft || document.body.scrollTop ) ) {
		scrOfX = document.body.scrollLeft;
	} else if( document.documentElement && ( document.documentElement.scrollLeft || document.documentElement.scrollTop ) ) {
		scrOfX = document.documentElement.scrollLeft;
	}

    x += scrOfX;
	if ((p[0] + 15 + tipobj.offsetWidth)>x-10) {
		p[0] = x - tipobj.offsetWidth - 30;
		$(tipobj).addClass("tipright");
	} else {
		$(tipobj).removeClass("tipright");
	}
	tipobj.style.left = Math.max(5, p[0]+15) + "px";
	// measure height only after final horizontal placement, since the
	// available width (and so line wrapping) depends on left position
	var tiptop = p[1] - tipobj.offsetHeight;
	var scrY = window.pageYOffset || document.documentElement.scrollTop || document.body.scrollTop || 0;
	if (tiptop - scrY < 5) { // not enough room above in the visible viewport
		tipobj.style.top = (p[1]+20) + "px";
	} else {
		tipobj.style.top = tiptop + "px";
	}
}

function tipout(e) {
	jQuery(document).off('touchstart.tipshow');
	//tipobj.style.display = "none";
	$(tipobj).fadeOut(100);
	tipobj.setAttribute("aria-hidden","true");
	if (curtipel) {
		curtipel.removeAttribute("aria-describedby");
	}
	curtipel = null;
}
// set up tip show/hide listeners on elements with data-tip within base.
// Skips form fields (data-tip there is used by the question entry tips)
function setupTooltips(base) {
	jQuery(base || 'body').find('[data-tip]')
		.not('input, textarea, select, .tipready')
		.addClass('tipready')
		.on('mouseenter focus', function() { tipshow(this); })
		.on('mouseleave blur', function() { tipout(); });
}
jQuery(function() {
	jQuery(document).on('keyup', function(e) {
		if (e.which == 27 && curtipel !== null) {
			tipout();
		}
	})
});

var popupwins = [];
function popupwindow(id,content,width,height,scroll) {
	if (height=='fit') {
		height = window.innerHeight - 80;
	}
	var attr = "width="+width+",height="+height+",status=0,resizable=1,directories=0,menubar=0";
	if (scroll!=null && scroll==true) {
		attr += ",scrollbars=1";
	}

	if (typeof(popupwins[id])!="undefined" && !popupwins[id].closed) {
		popupwins[id].focus();
        if (popupwins[id].location.href == content) {
            return;
        }
	}
	if (content.match(/^http/)) {
		popupwins[id] = window.open(content,id,attr);
	} else {
		var win1 = window.open('',id,attr);
		win1.document.write('<html lang=en><head><title>Popup</title></head><body>');
		win1.document.write(content);
		win1.document.write('</body></html>');
		win1.document.close();
		popupwins[id] = win1;
	}
}

var inIframe = function() {
	try {
		return window.self !== window.top;
	} catch (e) {
		return true;
	}
}  

function findPos(obj) { //from quirksmode.org
	var curleft = curtop = 0;
	if (obj.offsetParent) {
		do {
			curleft += obj.offsetLeft;
			curtop += obj.offsetTop;
			if (obj.offsetParent) {
				if (obj.parentNode && obj.offsetParent!=obj.parentNode) {
					curleft -= obj.parentNode.scrollLeft;
					curtop -= obj.parentNode.scrollTop;
				} else {
					curleft -= obj.offsetParent.scrollLeft;
					curtop -= obj.offsetParent.scrollTop;
				}
			}
		} while (obj = obj.offsetParent);
	}
	return [curleft,curtop];
}
function togglepic(el) {
	if (el.tagName === 'BUTTON') {
		el = el.firstChild;
	}
	if (el.getAttribute("src").match("userimg_sm")) {
		el.setAttribute("src",el.getAttribute("src").replace("_sm","_"));
	} else {
		el.setAttribute("src",el.getAttribute("src").replace("_","_sm"));
	}
}


//from http://www.webreference.com/programming/javascript/onloads/
function addLoadEvent(func) {
	  var oldonload = window.onload;
	  if (typeof window.onload != 'function') {
	    window.onload = func;
	  } else {
	    window.onload = function() {
	      if (oldonload) {
	        oldonload();
	      }
	      func();
	    }
	  }
}

function submitlimiter(e) {
	var target = e.target;
	if (target.className == 'submitted') {
		alert("You have already submitted this page.  Please be patient while your submission is processed.");
		target.className = "submitted2";
		e.preventDefault ? e.preventDefault() : e.returnValue = false;
		return false;
	} else if (target.className == 'submitted2') {
		e.preventDefault ? e.preventDefault() : e.returnValue = false;
		return false;
	} else {
		target.className = 'submitted';
		return true;
	}
}
function setupFormLimiters() {
	var el = document.getElementsByTagName("form");
	for (var i=0;i<el.length;i++) {
		if (typeof el[i].onsubmit != 'function' && !el[i].className.match(/(nolimit|limitaftervalidate)/)) {
			$(el[i]).on('submit',submitlimiter);
		}
	}
}
addLoadEvent(setupFormLimiters);

function GB_move(e) {
	e.preventDefault();
	if (e.type == 'touchmove') {
		var touch = e.originalEvent.changedTouches[0] || e.originalEvent.touches[0];
		var X = touch.pageX;
		var Y = touch.pageY;
	} else {
		X = e.pageX;
		Y = e.pageY;
	}
	var gbwin = jQuery("#GB_window");

	gbwin.css("left", Math.max(0,gbwin.data("original_x") + (X - gbwin.data("original_mouse_x"))))
	 .css("top", Math.max(0,gbwin.data("original_y") + (Y - gbwin.data("original_mouse_y"))));
}
function GB_drop(e) {
	jQuery(window).off("touchmove.GBmove touchend.GBmove mousemove.GBmove mouseup.GBmove");
	jQuery("#GB_frameoverlay").remove();
	jQuery("body").css("user-select","");
}
function GB_resize(e) {
	e.preventDefault();
	if (e.type == 'touchmove') {
		var touch = e.originalEvent.changedTouches[0] || e.originalEvent.touches[0];
		var X = touch.pageX;
		var Y = touch.pageY;
	} else {
		X = e.pageX;
		Y = e.pageY;
	}
	X = Math.max(0, Math.min(X, document.documentElement.clientWidth-5));
	Y = window.scrollY + Math.max(0, Math.min(Y-window.scrollY, document.documentElement.clientHeight-5));

	var gbwin = jQuery("#GB_window");
	var dx = (X - gbwin.data("original_mouse_x"));
	var dy = (Y - gbwin.data("original_mouse_y"));

	if (gbwin[0].hasAttribute("data-lockratio")) {
		var ratio = gbwin.data("original_h")/gbwin.data("original_w");
		if ((gbwin.data("original_h") + dy)/(gbwin.data("original_w") + dx) > ratio) { //too tall
			dy = ratio*(gbwin.data("original_w") + dx) - gbwin.data("original_h");
		} else {
			dx = (gbwin.data("original_h") + dy)/ratio - gbwin.data("original_w");
		}
	}

	gbwin.css("width", Math.max(0,gbwin.data("original_w") + dx))
	 .css("height", Math.max(0,gbwin.data("original_h") + dy));
    
	jQuery("#GB_frameholder").css("height", Math.max(0,gbwin.data("original_h") + dy) - gbwin.data("footer_h"));
}
function GB_endresize(e) {
	jQuery(window).off("touchmove.GBresize touchend.GBresize mousemove.GBresize mouseup.GBresize");
	jQuery("#GB_frameoverlay").remove();
	jQuery("body").css("user-select","");
}
var GB_loaded = false;
//based on greybox redux, http://jquery.com/demo/grey/
var GB_sourceel = null;
var GB_callbackFunc = null;
function GB_show(caption,url,width,height,overlay,posstyle,showbelow,callback) {
	if (document.activeElement) {
        GB_sourceel = document.activeElement;
        if ($(GB_sourceel).closest(".dropdown-menu").length > 0) {
            GB_sourceel = $(GB_sourceel).closest(".dropdown").find("a,button")[0];
        }
    }
	url = rewriteVideoUrl(url);
    posstyle = posstyle || '';
	if (GB_loaded == false) {
		var gb_overlay = document.createElement("div");
		gb_overlay.id = "GB_overlay";
		gb_overlay.onclick = GB_hide;
		document.getElementsByTagName("body")[0].appendChild(gb_overlay);
		var gb_window = document.createElement("div");
		gb_window.setAttribute("role","dialog");
		gb_window.setAttribute("aria-modal","true");
		gb_window.setAttribute("aria-labelledby","GB_title");
		gb_window.setAttribute("tabindex",-1);
		gb_window.id = "GB_window";
		gb_window.innerHTML = '<div id="GB_caption"></div><div id="GB_loading">Loading...</div><div id="GB_frameholder" ></div><div id="GB_footer"></div><div id="GB_resizehandle"></div>';
		document.getElementsByTagName("body")[0].appendChild(gb_window);
		GB_loaded  = true;
		jQuery("#GB_caption").on('mousedown touchstart', function(e) {
			if (jQuery(e.target).closest('input,button,a').length > 0) {
				return;
			}
			var gbwin = document.getElementById("GB_window");

			if (e.type == 'touchstart') {
				var touch = e.originalEvent.changedTouches[0] || e.originalEvent.touches[0];
			}
			jQuery("#GB_window").data("original_x", gbwin.getBoundingClientRect().left)
			  .data("original_y", gbwin.getBoundingClientRect().top)
			  .data("original_mouse_x", (e.type=='touchstart')?touch.pageX:e.pageX)
			  .data("original_mouse_y", (e.type=='touchstart')?touch.pageY:e.pageY)
			  .css("left", gbwin.getBoundingClientRect().left)
			  .css("top", gbwin.getBoundingClientRect().top)
			  .css("margin", 0).css("right","").css("width",$(gbwin).width());
			jQuery("#GB_window").append($("<div/>", {id: "GB_frameoverlay"}));
			jQuery("body").css("user-select","none");

			if (e.type == 'touchstart') {
				jQuery(window).on('touchmove.GBmove', GB_move)
				 .on('touchend.GBmove', GB_drop);
			} else {
				jQuery(window).on('mousemove.GBmove', GB_move)
				 .on('mouseup.GBmove', GB_drop);
			}
		});
		jQuery("#GB_resizehandle").on('mousedown touchstart', function(e) {
			if (e.type == 'touchstart') {
				var touch = e.originalEvent.changedTouches[0] || e.originalEvent.touches[0];
			}
			var gbwin = document.getElementById("GB_window");

			jQuery("#GB_window").css("left", gbwin.getBoundingClientRect().left)
			  .css("top", gbwin.getBoundingClientRect().top)
			  .css("margin", 0).css("right","")
			  .data("original_w", $(gbwin).width())
              .data("original_h", $(gbwin).height())
              .data("footer_h", ($("#GB_footer:visible").outerHeight() || 0) + $("#GB_caption").outerHeight())
			  .data("original_mouse_x", (e.type=='touchstart')?touch.pageX:e.pageX)
			  .data("original_mouse_y", (e.type=='touchstart')?touch.pageY:e.pageY);

			jQuery("#GB_window").append($("<div/>", {id: "GB_frameoverlay"}));
			jQuery("body").css("user-select","none");

			if (e.type == 'touchstart') {
				jQuery(window).on('touchmove.GBresize', GB_resize)
				 .on('touchend.GBresize', GB_endresize);
			} else {
				jQuery(window).on('mousemove.GBresize', GB_resize)
				 .on('mouseup.GBresize', GB_endresize);
			}
		});
	}
    document.getElementById("GB_loading").style.display = "block";
	if (url.charAt(0)=='<') {
		document.getElementById("GB_frameholder").innerHTML = '<div>'+url+'</div>';
		if (url.match(/data-enlarged/)) {
			jQuery("#GB_window").attr("data-lockratio", 1);
		}
		setTimeout(GB_doneload, 50);
    } else if (!document.getElementById("GB_frame") ||
        document.getElementById("GB_frame").src.replace(/\/$/,'') !=
            url.replace(/\/$/,'')
    ) {
		document.getElementById("GB_frameholder").innerHTML = '<iframe onload="GB_doneload()" id="GB_frame" src="'+url+'" title="'+caption+'" data-noresize=1></iframe>';
	} else {
        document.getElementById("GB_loading").style.display = 'none';
	}
    jQuery("#GB_frameholder").isolatedScroll();
    document.getElementById("GB_caption").innerHTML = '<span class="floatright"><button type="button" class="closebtn" onclick="GB_hide()" aria-label="Close"></button></span><span id="GB_title">'+caption+'</span>';
	if (url.match(/libtree/)) {
        document.getElementById("GB_footer").innerHTML = '<button type="button" class="primary" onclick="document.getElementById(\'GB_frame\').contentWindow.setlib()">Use Libraries</button> <button type=button onclick="GB_hide()">Close</button>';
		var h = (self.innerHeight || (de&&de.clientHeight) || document.body.clientHeight) - 30;
	} else if (url.match(/assessselect/)) {
        document.getElementById("GB_footer").innerHTML = '<button type="button" class="primary" onclick="document.getElementById(\'GB_frame\').contentWindow.setassess()">Use Assessments</button> <button type=button onclick="GB_hide()">Close</button>';
		var h = (self.innerHeight || (de&&de.clientHeight) || document.body.clientHeight) - 30;
	} else if (callback) {
        GB_callbackFunc = callback.func;
        document.getElementById("GB_footer").innerHTML = '<button type="button" class="primary" onclick="GB_invokeFrameCallback()">'+callback.label+'</button> <button type=button onclick="GB_hide()">Close</button>';
		var h = (self.innerHeight || (de&&de.clientHeight) || document.body.clientHeight) - 30;
	} else {
        document.getElementById("GB_footer").innerHTML = '<button type=button class="primary" onclick="GB_hide()">Close</button>';
		document.getElementById("GB_caption").onclick = GB_hide;
		if (height=='auto') {
			var h = (self.innerHeight || (de&&de.clientHeight) || document.body.clientHeight) - 30;
		} else {
			var h = height;
		}
    }
	
	document.getElementById("GB_window").style.display = "block";
    if (overlay !== false) {
        document.getElementById("GB_overlay").style.display = "block";
        document.getElementById("GB_footer").style.display = "block";
        document.getElementsByTagName("body")[0].style.overflow = "hidden";
        GB_setinert(true);
    } else {
        document.getElementById("GB_overlay").style.display = "none";
        document.getElementById("GB_footer").style.display = "none";
    }

	//var de = document.documentElement;
	//var w = self.innerWidth || (de&&de.clientWidth) || document.body.clientWidth;
	var w = $(document).width();
	if (width > w-20) {
		width = w-20;
	}
    if (!posstyle.match(/noreset/) || 
        !jQuery("#GB_window").data("original_mouse_x") || 
        document.getElementById("GB_window").style.left==''
    ) {
        var inittop = '';
        if (typeof showbelow == 'object') {
            var belowel;
            for (var i in showbelow) {
                if (belowel = document.getElementById(showbelow[i])) {
                    inittop = Math.max(0, belowel.getBoundingClientRect().bottom + 10);
                    if (height=='auto') {
						h = (window.self !== window.top) ? Math.min(600,self.innerHeight) : self.innerHeight;
						h = Math.max(200, h - inittop - 20);
                    }
                    break;
                }
            }
        }

        $("#GB_window").css("margin","").css("left","").css("top",inittop);
        if (posstyle.match(/left/) && document.getElementById("GB_window").style.left=='') {
            if ($("body").hasClass("fw1000") && w > 1000) {
                width += (w - 1000)/2;
            }
            if ($("body").hasClass("fw1920") && w > 1920) {
                width += (w - 1920)/2;
            }
            $("#GB_window").css("left", width).css("width","auto").css("right",20).css("margin","0");
            width = w - width - 20;
        } else {
            document.getElementById("GB_window").style.width = width + "px";
        }
    
	if (height == 'content') {
		document.getElementById("GB_window").style.height = "auto";
		document.getElementById("GB_frameholder").style.marginBottom = "30px";
	} else {
		document.getElementById("GB_window").style.height = h + "px";
	}
	//document.getElementById("GB_window").style.left = ((w - width)/2)+"px";
	if (url.charAt(0)!='<') {
        var capheight = $("#GB_caption").outerHeight();
        var footheight = $("#GB_footer:visible").outerHeight() || 0;
        document.getElementById("GB_frameholder").style.height = 
            (h - capheight - footheight)+"px";
	} else {
		document.getElementById("GB_frameholder").style.height = "auto";
	}
    }
	$(document).on('keydown.GB', function(evt) {
		if (evt.keyCode == 27) {
			GB_hide();
		} else if (evt.keyCode == 9 && overlay !== false) {
            GB_retainfocus(evt);
        }
    });
    $(document).off('focusin.GB');
    if (overlay !== false) {
        // backstop for focus moves that don't come from a Tab keydown
        // (screen reader virtual cursor, programmatic focus, etc.)
        $(document).on('focusin.GB', function(evt) {
            var gbwin = document.getElementById("GB_window");
            if (gbwin.style.display != "none" && !gbwin.contains(evt.target)) {
                gbwin.focus();
            }
        });
    }
    document.getElementById("GB_window").focus();
}
// Make everything outside the GB window inert (and hidden from AT) while a modal GB is open
function GB_setinert(on) {
    if (on) {
        if (document.querySelector('[data-gbinert]')) { return; }
        $("body").children().each(function() {
            if (this.id == 'GB_window' || this.id == 'GB_overlay' || /^(SCRIPT|STYLE|LINK)$/.test(this.tagName)) {
                return;
            }
            var $el = $(this);
            $el.attr('data-gbinert', $el.attr('aria-hidden') === undefined ? '' : $el.attr('aria-hidden'))
                .attr('aria-hidden', 'true').prop('inert', true);
        });
    } else {
        $('[data-gbinert]').each(function() {
            var prev = this.getAttribute('data-gbinert');
            this.removeAttribute('data-gbinert');
            this.inert = false;
            if (prev === '') { this.removeAttribute('aria-hidden'); } else { this.setAttribute('aria-hidden', prev); }
        });
    }
}
function GB_doneload() {
	document.getElementById("GB_loading").style.display = "none";
	// keydown inside the iframe doesn't bubble to the parent document,
	// so close on Escape from within the frame too (same-origin only)
	try {
		var gbframe = document.getElementById("GB_frame");
		var gbdoc = gbframe && gbframe.contentDocument;
		if (gbdoc) {
			$(gbdoc).off('keydown.GB').on('keydown.GB', function(evt) {
				if (evt.keyCode == 27 && document.getElementById("GB_window").style.display != "none") {
					GB_hide();
}
			});
		}
	} catch (e) {}
}
function GB_hide() {
    document.getElementById("GB_window").style.display = "none";
	if (document.getElementById("GB_overlay")) {
        document.getElementById("GB_overlay").style.display = "none";
        document.getElementsByTagName("body")[0].style.overflow = "";
	}
    $(document).off('keydown.GB focusin.GB');
    GB_setinert(false);
    if (GB_sourceel) {
        GB_sourceel.focus();
    }
    GB_sourceel = null;
}

// Lets GB_frame's content (e.g. sendmsgmodal.php) and this host page signal
// each other via postMessage instead of reaching across `top`/`parent`/
// `contentWindow` directly. That direct reach works when GB_frame's content
// is same-origin with the host page, but throws a SecurityError when it
// isn't - e.g. when the host page is course/testquestion2.php or
// testquestion.php served from $CFG['sandbox-domain'], while GB_frame loads
// sendmsgmodal.php from the main domain. Checking e.source against GB_frame's
// contentWindow (rather than checking e.origin against an allowlist) works
// regardless of origin, since it's just an identity check against the
// iframe this page itself created.
window.addEventListener('message', function(e) {
    var frame = document.getElementById("GB_frame");
    if (!frame || e.source !== frame.contentWindow) {
        return;
    }
    if (e.data === 'imathas-gb-hide') {
        GB_hide();
    } else if (e.data === 'imathas-gb-footer-primary-hide') {
        jQuery("#GB_footer button.primary").hide();
    }
});
// Companion to the listener above, for the opposite direction: invokes the
// GB_footer primary button's callback (set via GB_show's `callback` param)
// inside GB_frame's content via postMessage rather than calling
// contentWindow.<func>() directly, for the same cross-origin reason.
function GB_invokeFrameCallback() {
    var frame = document.getElementById("GB_frame");
    if (frame && GB_callbackFunc) {
        frame.contentWindow.postMessage({type: 'imathas-gb-invoke', func: GB_callbackFunc}, '*');
    }
}

function GB_retainfocus(evt) {
    var $tabbable = $("#GB_window").find("a[href],button,input,select,textarea,iframe,[tabindex]")
        .filter(function() {
            return !this.disabled && this.type != 'hidden' && this.tabIndex >= 0 && $(this).is(":visible");
        });
    if ($tabbable.length == 0) { return; }
    if (!document.getElementById("GB_window").contains(document.activeElement)) {
        $tabbable.first().focus();
    } else {
        if (evt.shiftKey && $tabbable.first()[0] == document.activeElement) {
            $tabbable.last().focus();
            evt.preventDefault();
        } else if (!evt.shiftKey && $tabbable.last()[0] == document.activeElement) {
            $tabbable.first().focus();
            evt.preventDefault();
        }
    }
}

function chkAllNone(frmid, arr, mark, skip) {
  var frm = document.getElementById(frmid);
  for (i = 0; i <= frm.elements.length; i++) {
   try{
     if ((arr=='all' && frm.elements[i].type=='checkbox') || frm.elements[i].name == arr) {
       if (skip && frm.elements[i].className==skip) {
       	 frm.elements[i].checked = !mark;
       } else {
       	 frm.elements[i].checked = mark;
       }

     }
   } catch(er) {}
  }
  return false;
}
var allowedImgDomains = [
	'.amazonaws.com',
	window.location.hostname
];
if (typeof altfilesendpoint !== "undefined") {
	allowedImgDomains.push(altfilesendpoint);
}
function isAllowedImgSrc(src) {
	try {
		var parser = document.createElement('a');
		parser.href = src;
		var hostname = parser.hostname;
		for (var i=0; i < allowedImgDomains.length; i++) {
			if (hostname.indexOf(allowedImgDomains[i]) !== -1) {
				return true;
			}
		}
	} catch (e) {}
	return false;
}

//var tinyMCEPreInit = {base: staticroot+"/tinymce8"};
function initeditor(edmode,edids,css,inline,setupfunction,extendsetup){
	var cssmode = css || false;
	var inlinemode = inline || false;
	var selectorstr = '';
	var usertype = window.usertype || 0;
	if (edmode=="exact") { //list of IDs
		selectorstr = '#'+edids.split(/,/).join(",#");
	} else if (edmode=="textareas") { //class-based selection
		selectorstr = "textarea."+edids;
	} else if (edmode=="divs") { //class-based selection
		selectorstr = "div."+edids;
	} else if (edmode=="selector") { //flexible selector
		selectorstr = edids;
	}
	var edsetup = {
		selector: selectorstr,
		inline: inlinemode,
		license_key: 'gpl',
		cache_suffix: '?v=112326',
		plugins: "lists advlist autolink image charmap anchor searchreplace code link media table rollups asciimath asciisvg attach snippet emoticons accordion ableplayer drawing mathquill" + (usertype>0?" courselink":""),
		menubar: false,
		toolbar1: "myEdit myInsert styles | bold italic underline subscript superscript | forecolor backcolor | snippet code",
		toolbar2: " alignleft aligncenter alignright | bullist numlist outdent indent  | attach link unlink image | table | asciimath mathquill asciisvg | saveclose",
		extended_valid_elements : 'iframe[src|width|height|name|align|allowfullscreen|frameborder|style|class],param[name|value],@[sscr],asvg[sscr|src|type|style|alt]',
		custom_elements: 'asvg',
        content_css : inline ? '' : (staticroot+(cssmode==1?'/assessment/mathtest.css,':'/imascore.css,')+staticroot+'/themes/'+coursetheme),
		AScgiloc : imasroot+'/filter/graph/svgimg.php',
		mathquill_latex_endpoint : AMTcgiloc,
		convert_urls: false,
		file_picker_callback: filePickerCallBackFunc,
		file_picker_types: 'file image',
		a11y_advanced_options: true,
		images_upload_handler: image_upload_handler,
		paste_data_images: true,
		paste_postprocess: function (editor, args) {
			const images = args.node.querySelectorAll('img');
			for (var i = 0; i < images.length; i++) {
				var img = images[i];
				var src = img.getAttribute('src');
				if (src && src.indexOf('data:')===-1 && src.indexOf('blob:')===-1 &&
					!isAllowedImgSrc(img.getAttribute('src'))
				) {
					var text = document.createTextNode('[External image removed - upload the image instead]');
          			img.parentNode.replaceChild(text, img);
				}
			}
		},
		link_default_target: "_blank",
		browser_spellcheck: true,
		contextmenu: false,
		branding: false,
		promotion: false,
		sandbox_iframes: false,
		draggable_modal: true,
		resize: !inline ? "both" : false,
		width: '100%',
		height: 150,
		content_style: "body.mce-content-body {background-color: " + (coursetheme.match(/_dark/) ? "#000" : "#fff") + " !important;}",
		table_class_list: [{title: "None", value:''},
			{title:"Gridded", value:"gridded"},
			{title:"Gridded Centered", value:"gridded centered"}],
		style_formats_merge: true,
		snippet_list: (tinymceUseSnippets==1)?imasroot+'/tinymce8/getsnippets.php':false,
        autolink_pattern: /^(https?:\/\/|www\.)(.+)$/i,
		text_patterns: false,
		mobile: {
			toolbar_mode: 'wrap'
		},
		init_instance_callback: function(editor) {
			if (inIframe()) {
				sendLTIresizemsg();
				editor.on('OpenWindow', (e) => {
					let editordim = editor.editorContainer.getBoundingClientRect();
					let dialogel = document.querySelector(".tox-dialog");
					let dialogdim = dialogel.getBoundingClientRect();
					let ytop = Math.min(
						Math.max(editordim.y + .5*editordim.height - .5*dialogdim.height, 0),
						document.documentElement.clientHeight - dialogdim.height);
					dialogel.style.position = "absolute";
					dialogel.style.top = ytop + "px";
					dialogel.style.width = '';
					dialogel.focus();
				});
			}
			if (!inline) {
				var baseel = editor.getElement();
				var textareaHeight = baseel.rows ? (baseel.rows-5)*16+108 : 400;
				var desiredMinHeight = 150;
				
				if (textareaHeight > desiredMinHeight && editor.editorContainer) {
					editor.editorContainer.style.height = textareaHeight + 'px';
				}
			}
        },
		style_formats: [{
			title: "Font Family",
			items: [
			    {title: 'Arial', inline: 'span', styles: { 'font-family':'arial'}},
			    {title: 'Book Antiqua', inline: 'span', styles: { 'font-family':'book antiqua'}},
			    {title: 'Comic Sans MS', inline: 'span', styles: { 'font-family':'comic sans ms,sans-serif'}},
			    {title: 'Courier New', inline: 'span', styles: { 'font-family':'courier new,courier'}},
			    {title: 'Georgia', inline: 'span', styles: { 'font-family':'georgia,palatino'}},
			    {title: 'Helvetica', inline: 'span', styles: { 'font-family':'helvetica'}},
			    {title: 'Impact', inline: 'span', styles: { 'font-family':'impact,chicago'}},
			    {title: 'Open Sans', inline: 'span', styles: { 'font-family':'Open Sans'}},
			    {title: 'Symbol', inline: 'span', styles: { 'font-family':'symbol'}},
			    {title: 'Tahoma', inline: 'span', styles: { 'font-family':'tahoma'}},
			    {title: 'Terminal', inline: 'span', styles: { 'font-family':'terminal,monaco'}},
			    {title: 'Times New Roman', inline: 'span', styles: { 'font-family':'times new roman,times'}},
			    {title: 'Verdana', inline: 'span', styles: { 'font-family':'Verdana'}}
			]
			},
			{title: "Font Size", 
			items: [
				{title: 'x-small', inline:'span', styles: { fontSize: 'x-small', 'font-size': 'x-small' } },
				{title: 'small', inline:'span', styles: { fontSize: 'small', 'font-size': 'small' } },
				{title: 'medium', inline:'span', styles: { fontSize: 'medium', 'font-size': 'medium' } },
				{title: 'large', inline:'span', styles: { fontSize: 'large', 'font-size': 'large' } },
				{title: 'x-large', inline:'span', styles: { fontSize: 'x-large', 'font-size': 'x-large' } },
				{title: 'xx-large', inline:'span', styles: { fontSize: 'xx-large', 'font-size': 'xx-large' } }
			]
			}]
        }
	
	// on smaller start, move bold to bottom for longer retention while resizing
	if (document.documentElement.clientWidth<465) {
		edsetup.toolbar1 = "myEdit myInsert styles forecolor backcolor";
		edsetup.toolbar2 = "bullist numlist outdent indent bold italic asciimath mathquill asciisvg saveclose";
	}
	// handle these in CSS for better responsiveness
	/*
	else if (document.documentElement.clientWidth<575) {
		edsetup.toolbar1 = "myEdit myInsert styles bold italic forecolor backcolor saveclose";
		edsetup.toolbar2 = " alignleft aligncenter | bullist numlist outdent indent  | link image | asciimath asciimathcharmap asciisvg";
	} else if (document.documentElement.clientWidth<665) {
		edsetup.toolbar1 = "myEdit myInsert styles bold italic subscript superscript forecolor backcolor snippet saveclose";
		edsetup.toolbar2 = " alignleft aligncenter alignright | bullist numlist outdent indent  | attach link image | asciimath asciimathcharmap asciisvg";
	}
	*/
	if (location.href.match(/usealted/)) {
		delete edsetup.toolbar1;
		delete edsetup.toolbar2;
		edsetup.menu = {
			altinsert: { title: 'Insert', items: 'media link image attach snippet inserttable | asciimath asciimathcharmap asciisvg | charmap emoticons anchor hr' }
		};
		edsetup.menubar = "edit altinsert format tools table";
		edsetup.toolbar = "alignleft aligncenter | bullist numlist outdent indent | bold italic",
		edsetup.mobile.menubar = "edit altinsert format tools table";
	}
	edsetup.setup = function(editor) {
		editor.on('drop', function(e) {
			var html = e.dataTransfer.getData('text/html');
			if (html && !e.dataTransfer.files.length) {
				e.preventDefault();
			}
		});
		// The image plugin's upload tab has no hook for extra content, so add the
		// "uploads are public" notice below its dropzone when this editor uploads publicly.
		editor.on('OpenWindow', function() {
			var uctx = getEditorUploadCtx();
			// assessment uploads are private, so no "public" notice
			if (!uctx || uctx.indexOf('assess.') === 0 || !window.editorPublicNotice) {
				return;
			}
			var dialog = document.querySelector('.tox-dialog');
			if (!dialog) { return; }
			var addNotice = function() {
				// image plugin dropzone, or the attach plugin's file input
				var dz = dialog.querySelector('.tox-dropzone-container') ||
					dialog.querySelector('#attach-upload');
				if (dz && !dialog.querySelector('.editor-public-notice')) {
					var n = document.createElement('div');
					n.className = 'notice editor-public-notice';
					n.textContent = window.editorPublicNotice;
					dz.parentNode.insertBefore(n, dz.nextSibling);
				}
			};
			addNotice();
			// dropzone is rendered when the Upload tab is selected
			var obs = new MutationObserver(addNotice);
			obs.observe(dialog, {childList: true, subtree: true});
			editor.once('CloseWindow', function() { obs.disconnect(); });
		});
		if (setupfunction) {
			setupfunction.call(this, editor);
		}
	}
    if (extendsetup) {
        edsetup = Object.assign(edsetup, extendsetup);
    }
	//for (var i in tinymce.editors) {
	//	tinymce.editors[i].remove();
	//}
	tinymce.remove(selectorstr);
	tinymce.init(edsetup);

};

function filePickerCallBack(callback, value, meta) {
	// Sandboxed pages are on the sandbox domain, where file_manager.php would be
	// refused (non-questionview scope). Load it from the main site instead; it
	// only talks back to us via postMessage.
	var connector = (window.imathasSandboxed && typeof basesiteurl !== 'undefined' ? basesiteurl : imasroot) + "/tinymce8/file_manager.php";

	switch (meta.filetype) {
		case "image":
			connector += "?type=img";
			break;
		case "file":
			connector += "?type=files";
			break;
	}
	var uploadctx = getEditorUploadCtx();
	if (uploadctx) {
		connector += "&ctx=" + encodeURIComponent(uploadctx);
	}
	tinyMCE.activeEditor.windowManager.openUrl({
		url : connector,
		title : 'File Manager',
		width : 350,
		height : 450,
		resizable : "yes",
		inline : "yes",
		close_previous : "no",
		onMessage: function(api, data) {
            if (data.data.filename) {
				callback(data.data.filename);
			}
        }
	});
}
// Server-issued token (see header.php) letting course-page text editors store
// uploads publicly.  Map of editor id -> token; absent means uploads are private.
function getEditorUploadCtx() {
	try {
		if (window.editorUploadCtx && window.tinymce && tinymce.activeEditor) {
			// '*' applies to editors whose ids aren't known in advance (assessments)
			return window.editorUploadCtx[tinymce.activeEditor.id] || window.editorUploadCtx['*'] || '';
		}
	} catch (e) {}
	return '';
}
const image_upload_handler = (blobInfo, progress, isattach) => new Promise((resolve, reject) => {
  // Inline SVGs (e.g. asciimath plugin's rendered equations) must stay as data: URIs.
  // Resolving with the same data URI leaves the img src unchanged.
  if (!isattach && blobInfo.blob().type === 'image/svg+xml') {
	resolve('data:image/svg+xml;base64,' + blobInfo.base64());
	return;
  }

  // A sandboxed frame is never issued a CSRF token, so CSRFP.addCsrfpHeader()
  // below would have nothing to attach and the request would just be
  // rejected server-side - route through the same postMessage bridge as
  // every other sandboxed network call instead (see sandboxAjax() above).
  // No onprogress equivalent over postMessage,
  // so the progress callback is simply never invoked in that mode - the
  // upload still completes, it just can't animate a progress bar meanwhile.
  const sandboxed = !!window.imathasSandboxed;
  const xhr = sandboxed ? null : new XMLHttpRequest();

  if (!sandboxed) {
    xhr.withCredentials = false;
    xhr.open('POST', imasroot+'/tinymce8/upload_handler.php');
    if (typeof CSRFP !== 'undefined') {
      CSRFP.addCsrfpHeader(xhr);
    }
    xhr.upload.onprogress = (e) => {
      if (progress) {
        progress(e.loaded / e.total * 100);
      }
    };

    xhr.onload = () => {
      if (xhr.status === 403) {
        reject({ message: _('Upload not permitted. If this page has been open for a long time, reload it and try again.'), remove: true });
        return;
      }

      if (xhr.status < 200 || xhr.status >= 300) {
        reject({message:'HTTP Error: ' + xhr.statusText, remove: true});
        return;
      }

      const json = JSON.parse(xhr.responseText);

      if (!json || typeof json.location != 'string') {
        reject({message:'Invalid JSON: ' + xhr.responseText, remove: true});
        return;
      }

      resolve(json.location);
    };

    xhr.onerror = () => {
      reject({message:'Image upload failed due to a XHR Transport error. Code: ' + xhr.status, remove:true});
    };
  }

  const formData = new FormData();
  let fileblob = blobInfo.blob();
  doImageUploadResize(fileblob, function (res, isresized) {
	let filename = blobInfo.filename();
	if (isresized) {
		filename = filename.replace(/\.\w+$/,'.jpg');
	}
	var maxFileSize = 15000*1024; // 15MB
	if (res.size > maxFileSize) {
		reject({message:'This file is too large - maximum size is 15MB', remove:true});
		return;
	}
	formData.append('file', res, filename);
	if (isattach === true) {
		formData.append('type', 'attach');
	}
	var uploadctx = getEditorUploadCtx();
	if (uploadctx) {
		formData.append('ctx', uploadctx);
	}
	if (sandboxed) {
		sandboxAjax('uploadfile', {
			url: imasroot+'/tinymce8/upload_handler.php',
			type: 'POST',
			dataType: 'json',
			data: formData
		}).done(function(json) {
			if (!json || typeof json.location != 'string') {
				reject({message:'Invalid JSON response', remove: true});
				return;
			}
			resolve(json.location);
		}).fail(function(jqXHR, textStatus) {
			if (jqXHR && jqXHR.status === 403) {
				reject({ message: _('Upload not permitted. If this page has been open for a long time, reload it and try again.'), remove: true });
				return;
			}
			reject({message:'Image upload failed: ' + textStatus, remove:true});
		});
	} else {
		xhr.send(formData);
	}
  });

});

// fix for tinymce inline menubuttons not working in android chrome
var tiny_blockResize = false;
$(function() {
	window.addEventListener('resize', function(e) {
		if (tiny_blockResize) {
			e.stopImmediatePropagation();
			tiny_blockResize = false;
		}
	}, true);

	document.addEventListener('pointerdown', function(e) {
	if (e.target.closest(".tox-tbtn--select")) {
		tiny_blockResize = true;
	}
	},true);
});

function imascleanup(type, value) {
	if (type=="get_from_editor") {
		//value = value.replace(/[\x84\x93\x94]/g,'"');
		//var rl = '\u2122,<sup>TM</sup>,\u2026,...,\u201c|\u201d,",\u2018|\u2019,\',\u2013|\u2014|\u2015|\u2212,-'.split(',');
		//for (var i=0; i<rl.length; i+=2) {
		//	value = value.replace(new RegExp(rl[i], 'gi'), rl[i+1]);
		//}
		value = value.replace(/<!--([\s\S]*?)-->|&lt;!--([\s\S]*?)--&gt;|<style>[\s\S]*?<\/style>/g, "");  // Word comments
		value = value.replace(/class="?Mso\w+"?/g,'');
		value = value.replace(/<p\s*>\s*<\/p>/gi,'');
		value = value.replace(/<script.*?\/script>/gi,'');
		value = value.replace(/<input[^>]*button[^>]*>/gi,'');
	}
	return value;
}

function readCookie(name) {
  var nameEQ = name + "=";
  var ca;
  try {
    // throws in a sandboxed iframe lacking allow-same-origin
    ca = document.cookie.split(';');
  } catch (e) {
    return null;
  }
  for(var i = 0; i < ca.length; i++) {
    var c = ca[i];
    while (c.charAt(0) == ' ') c = c.substring(1, c.length);
    if (c.indexOf(nameEQ) == 0) return unescape(c.substring(nameEQ.length, c.length));
  }
  return null;
}

function selectByDivID(el) {
	var v = el.value;
	var c = el.value.split(":")[0];
	var els = document.getElementsByTagName("div");
	for (var i=0;i<els.length;i++) {
		if (els[i].className.match(c)) {
			els[i].style.display = (els[i].id==v)?"block":"none";
		}
	}
	var exdate=new Date();
	exdate.setDate(exdate.getDate() + 365);
	setCookie(c+"store", v, exdate.toGMTString());
}
function setselectbycookie() {
	var els = document.getElementsByTagName("select");
	for (var i=0;i<els.length;i++) {
		if (els[i].className.match("alts")) {
			var cl = els[i].className.replace(/alts/,'').replace(/\s/g,'');
			if ((co = readCookie(cl+"store"))!=null) { //has cookie
				co = co.replace('store','');
				els[i].value = co;
				selectByDivID(els[i]);
			}
		}
	}
}
addLoadEvent(setselectbycookie);

// Base URL for requests that need the main site's session (cookies, etc.).
// On the sandbox domain, imasroot would resolve to the sandbox host instead.
function mainSiteRoot() {
	if (typeof sandboxDomainOrigin !== 'undefined' && sandboxDomainOrigin &&
		window.location.origin === sandboxDomainOrigin &&
		typeof basesiteurl !== 'undefined' && basesiteurl
	) {
		return basesiteurl;
	}
	return imasroot;
}
var recordedunload = false;
function recclick(type,typeid,info,txt) {
	if (cid>0) {
		var extradata = '',m;
		if ((m = window.location.href.match(/showlinkedtext.*?&id=(\d+)/)) !== null && recordedunload==false) {
			extradata = '&unloadinglinked='+m[1];
            recordedunload = true;
        }
        if (navigator.sendBeacon) {
            var fd = new FormData();
            fd.append('type', type);
            fd.append('typeid', typeid);
            fd.append('info',info+'::'+txt);
            if (extradata != '') {
                fd.append('unloadinglinked', m[1]);
            }
            navigator.sendBeacon(mainSiteRoot()+'/course/rectrack.php?cid='+cid, fd);
        } else {
            jQuery.ajax({
                type: "POST",
                url: mainSiteRoot()+'/course/rectrack.php?cid='+cid,
                data: "type="+encodeURIComponent(type)+"&typeid="+encodeURIComponent(typeid)+"&info="+encodeURIComponent(info+'::'+txt)+extradata
            });
        }
	}
}
function setuptracklinks(i,el) {
	if (jQuery(el).attr("data-base")) {
		jQuery(el).off('click.recclick').on('click.recclick', function(e) {
			var inf = jQuery(this).attr('data-base').split('-');
			recclick(inf[0], inf[1], jQuery(this).attr("href"),
				jQuery(this).clone().find(".sr-only").remove().end().text());
			if (typeof(jQuery(el).attr("target"))=="undefined") {
				e.preventDefault();
				setTimeout('window.location.href = "'+jQuery(this).attr('href')+'"',100);
				return false;
			}
		}).off('mousedown.recclick').on('mousedown.recclick', function(e) {
			if (e.which==3) { //right click
				var inf = jQuery(this).attr('data-base').split('-');
				recclick(inf[0], inf[1], jQuery(this).attr("href"),
					jQuery(this).clone().find(".sr-only").remove().end().text());
			}
		});
	}
}
var videoembedcounter = 0;
function togglevideoembed() {
	var id = this.id.substr(13);
	var els = jQuery('#videoiframe'+id);
	if (els.length>0) {
		if (els.css('display')=='none') {
			els.show();
			els.closest('.video-wrapper-wrapper').show();
			jQuery(this).text(' [-]')
				.attr('title',_("Hide video"))
				.attr('aria-label',_("Hide embedded video"));
		} else {
			els.hide();
			els.get(0).contentWindow.postMessage('{"event":"command","func":"pauseVideo","args":""}','*');
			els.closest('.video-wrapper-wrapper').hide();
			jQuery(this).text(' [+]');
			jQuery(this).attr('title',_("Watch video here"));
			jQuery(this).attr('aria-label',_("Embed video") + ' ' + jQuery(this).prev().text());
		}
	} else {
		var href = jQuery(this).prev().attr('href');
		href = rewriteVideoUrl(href);
        var viframe = jQuery('<iframe/>', {
			id: 'videoiframe'+id,
			width: 640,
			height: href.match(/ableplayer/)?530:400,
			src: href,
			frameborder: 0,
			allowfullscreen: 1
        });
        var $this = jQuery(this);
        if ($this.closest('.itemhdr').length == 0) {
            viframe.insertAfter($this);
            $this.parent().fitVids();
            //jQuery('<br/>').insertAfter($this);
        } else {
            var par = $this.closest('.itemhdr').next();
            par.prepend(viframe);
            par.fitVids();
        }
		
		$this.text(' [-]')
			.attr('title',_("Hide video"))
			.attr('aria-label',_("Hide embedded video"));
		if ($this.prev().attr("data-base") && $this.prev().attr("data-def") !== 'open') {
			var inf = $this.prev().attr('data-base').split('-');
			recclick(inf[0], inf[1], href, $this.prev().text());
		}
	}
}
function rewriteVideoUrl(href) {
	var qsconn = '?';
		if (href.match(/ableplayer/)) {
			return href;
		}
		href = href.replace(/%3F/g,'?').replace(/%3D/g,'=');
		if (href.match(/youtube\.com/)) {
			if (href.indexOf('playlist?list=')>-1) {
				var vidid = href.split('list=')[1].split(/[#&]/)[0];
				var vidsrc = 'www.youtube.com/embed/videoseries?list=';
				qsconn = '&'
			} else if (href.match(/\/embed\//)) {
				var vidid = href.split("/embed/")[1].split(/[#&\?]/)[0];
				var vidsrc = 'www.youtube.com/embed/';
			} else {
				var vidid = href.split('v=')[1].split(/[#&]/)[0];
				var vidsrc = 'www.youtube.com/embed/';
			}
		} else if (href.match(/youtu\.be/)) {
			var vidid = href.split('.be/')[1].split(/[#&]/)[0];
			var vidsrc = 'www.youtube.com/embed/';
            if (vidid.indexOf('?') > -1) {
                qsconn = '&';
            }
		} else if (href.match(/vimeo/)) {
			var vidid = href.split('.com/')[1].split(/[#&]/)[0];
			var vidsrc = 'player.vimeo.com/video/';
		} else if (href.match(/loom/)) {
            return href.replace('/share/','/embed/');
        } else { // not video
			return href;
		}
		var m = href.match(/.*\Wt=((\d+)m)?((\d+)s?)?.*/);
		if (m == null) {
			var timeref = qsconn+'rel=0';
			m = href.match(/.*start=(\d+)/);
			if (m != null) {
				timeref += '&start='+m[1];
			}
		} else {
			var timeref = qsconn+'rel=0&start='+((m[2]?m[2]*60:0) + (m[4]?m[4]*1:0));
		}
		m = href.match(/.*end=(\d+)/);
		if (m != null) {
			timeref += '&end='+m[1];
		}
		timeref += '&enablejsapi=1';
		var loc_protocol = location.protocol == 'https:' ? 'https:' : 'http:';
		return loc_protocol+'//'+vidsrc+vidid+timeref;
}
function setupvideoembeds(i,el) {
	if (el.href.match(/youtu/) && !el.href.match(/[a-zA-Z0-9_-]{11}/)) {
		return;
	}

	jQuery('<span/>', {
		text: " [+]",
		role: "button",
		title: _("Watch video here"),
		"aria-label": _("Embed video") + ' ' + this.textContent,
		id: 'videoembedbtn'+videoembedcounter,
		click: togglevideoembed,
		keydown: function (e) {if (e.which == 13) { $(this).click();}},
		tabindex: 0,
		"class": "videoembedbtn"
	}).insertAfter(el);
	jQuery(el).addClass("prepped");
    if (el.getAttribute("data-def") === 'open') {
        jQuery(el).next().trigger("click");
    }
	videoembedcounter++;
}

var fileembedcounter = 0;
function setuppreviewembeds(i,el) {
	var filetypes = 'doc|docx|pdf|xls|xlsx|ppt|pptx|jpg|gif|png|jpeg';
	if (window.fetch) { filetypes += '|heic'; }
	var regex = new RegExp('\.(' + filetypes + ')($|\\?)', 'i');
	if (el.href.match(regex)) {
		jQuery('<span/>', {
			text: " [+]",
			role: "button",
			title: _("Preview file"),
			"aria-label": _("Preview file"),
			id: 'fileembedbtn'+fileembedcounter,
			click: function() {togglefileembed(this.id);},
			keydown: function (e) {if (e.which == 13) { $(this).click();}},
			tabindex: 0,
			"class": "videoembedbtn"
		}).insertAfter(el);
		jQuery(el).addClass("prepped");
		fileembedcounter++;
	}
}

function supportsPdf() {
	// based on PDFOject
	var ua = window.navigator.userAgent;
	if (ua.indexOf("irefox") !== -1 &&
		parseInt(ua.split("rv:")[1].split(".")[0], 10) > 18) { return true; }
 	if (typeof navigator.mimeTypes['application/pdf'] !== "undefined") {
		return true;
	}
	return false;
}

function togglefileembed(id, newstate) {
	var els = jQuery('#fileiframe'+id);
    var toggleel = jQuery('#'+id);
	if (els.length>0) {
		if (els.css('display')=='none') {
            if (newstate === false) {return;} // keep closed
			els.show();
			toggleel.text(' [-]');
			toggleel.attr('title',_("Hide preview"));
			toggleel.attr('aria-label',_("Hide file preview"));
		} else {
            if (newstate === true) {return;} // keep open
			els.hide();
			toggleel.text(' [+]');
			toggleel.attr('title',_("Preview file"));
			toggleel.attr('aria-label',_("Preview file"));
		}
	} else if (newstate === false) {
      return; // want closed; already is  
    } else {
		var href = toggleel.prev().attr('href');
		if (href.match(/\.(doc|docx|pdf|xls|xlsx|ppt|pptx)($|\?)/i)) {
			var src;
			if (href.match(/\.pdf/) && supportsPdf()) {
				src = href;
			} else if (href.match(/\.(doc|docx|xls|xlsx|ppt|pptx)($|\?)/i)) {
				src = 'https://view.officeapps.live.com/op/embed.aspx?src=' + encodeURIComponent(href);
			} else {
				src = 'https://docs.google.com/gview?embedded=true&url=' + encodeURIComponent(href);
			}
			jQuery('<iframe/>', {
				id: 'fileiframe'+id,
				width: "90%",
				height: 600,
				src: src,
				frameborder: 0,
				allowfullscreen: 1
			}).insertAfter(toggleel);
		} else if (href.match(/\.(heic)($|\?)/i)) {
			jQuery('<div>', {
				id: 'fileiframe' + id,
				text: 'Converting HEIC file (this may take a while)...'
			}).insertAfter(toggleel);
			if (!window.HeicTo) {
				jQuery.getScript(staticroot+'/javascript/heic-to.min.js')
				 .done(function() { convertheic2(href, 'fileiframe' + id); });
			} else {
				convertheic2(href, 'fileiframe' + id);
			}
		} else {
			jQuery('<div>').append(jQuery('<img/>', {
					id: 'fileiframe'+id,
					src: href
				}).css('display','block').on('click', rotateimg)
		  ).insertAfter(toggleel);
		}
		jQuery('<br/>').insertAfter(toggleel);
		toggleel.text(' [-]');
		toggleel.attr('title',_("Hide preview"));
		if (toggleel.prev().attr("data-base")) {
			var inf = toggleel.prev().attr('data-base').split('-');
			recclick(inf[0], inf[1], href, toggleel.prev().text());
		}
	}
}

jQuery(function() {
	var m;
	if (m = window.location.href.match(/course\.php.*cid=(\d+).*folder=([\d\-]+)/)) {
		window.sessionStorage.setItem('btf'+m[1], m[2]);
	}
	jQuery('a[href*="course.php"]:not(.courselink)').each(function(i,el) {
		if (!el.href.match(/folder=/) && (m=el.href.match(/cid=(\d+)/))) {
			var btf = window.sessionStorage.getItem('btf'+m[1]) || '';
			if (btf !== '') {
				el.href += '&folder='+btf;
			}
		}
	});
	jQuery('form').each(function(i,el) {
		if (el.hasAttribute('action') && (m=el.getAttribute('action').match(/cid=(\d+)/))) {
			var btf = window.sessionStorage.getItem('btf'+m[1]) || '';
			if (btf !== '') {
				el.setAttribute('action', el.getAttribute('action') + '&btf='+btf);
			}
		}
    });
});

function convertheic(href, divid) {
	fetch(href)
  .then(function(res) { return res.blob();})
  .then(function(blob) {
		return heic2any({blob:blob});
	})
  .then(function(conversionResult) {
    var url = URL.createObjectURL(conversionResult);
    var container = document.getElementById(divid);
    container.textContent = '';
    var img = document.createElement('img');
    img.src = url;
    img.addEventListener('click', function() { rotateimg(img); });
    container.appendChild(img);
  })
  .catch(function(e) {
    console.log(e);
  });
}
function convertheic2(href, divid) {
	fetch(href)
  .then(function(res) { return res.blob();})
  .then(async function(blob) {
		return await HeicTo({blob:blob, type:"image/jpeg", quality: 0.5});
	})
  .then(function(conversionResult) {
    var url = URL.createObjectURL(conversionResult);
    var container = document.getElementById(divid);
    container.textContent = '';
    var img = document.createElement('img');
    img.src = url;
    img.addEventListener('click', function() { rotateimg(img); });
    container.appendChild(img);
  })
  .catch(function(e) {
    console.log(e);
  });
}

// true if the link points off-site. When a sandbox domain is in use, the main
// and sandbox domains count as the same site, so links between them are not
// treated as external.
function isExternalLink(el) {
	if (el.host === window.location.host) {
		return false;
	}
	if (typeof sandboxDomainOrigin !== 'undefined' && sandboxDomainOrigin) {
		var sitehosts = [sandboxDomainOrigin];
		if (typeof basesiteurl !== 'undefined' && basesiteurl) {
			sitehosts.push(basesiteurl);
		}
		for (var j = 0; j < sitehosts.length; j++) {
			var a = document.createElement('a');
			a.href = sitehosts[j];
			if (a.host && a.host === el.host) {
				return false;
			}
		}
	}
	return true;
}
function addNoopener(i,el) {
	if (!el.rel && el.target && isExternalLink(el)) {
		el.setAttribute("rel", "noopener noreferrer");
	}
}
function addBlankTarget(i,el) {
	if (isExternalLink(el)) {
		el.setAttribute("target", "_blank");
	}
}

function uniqid(prefix) {
    return (prefix || '') + '_' + Math.random().toString(36).substr(2, 9);
}

function setariastatus(status) {
    var el = document.getElementById("ariastatus");
    if (!el) {
        el = $("<div>", {id:"ariastatus", role:"status", class:"sr-only", "aria-live":"polite"});
        $("body").append(el);
        el = el[0];
    }
    el.innerHTML = status;
}

function addmultiselect(el,n) {
	var p = jQuery(el).parent();
	var val = jQuery('#'+n).val();
	var txt = jQuery('#'+n+' option[value='+val+']').prop('disabled',true).html();
	if (val != 'null') {
		p.append('<div class="multiselitem"><span class="right"><a href="#" onclick="removemultiselect(this);return false;">Remove</a></span><input type="hidden" name="'+n+'[]" value="'+val+'"/>'+txt+'</div>');
	}
	jQuery('#'+n).val('null');
}
function removemultiselect(el) {
	var p = jQuery(el).parent().parent();
	var val = p.find('input').val();
	p.parent().find('option[value='+val+']').prop('disabled',false);
	p.remove();
}

function hidefromcourselist(el,cid,type) {
	if (confirm("Are you SURE you want to hide this course from your course list?")) {
		jQuery.ajax({
				type: "GET",
				url: imasroot+'/admin/hidefromcourselist.php?tohide='+cid+'&type='+type
		}).done(function(msg) {
			if (msg=='OK') {
				jQuery(el).closest("ul.courselist > li").slideUp();
				jQuery('#unhidelink'+type).show();
			}
		});
	}
	return false;
}
function removeSelfAsCoteacher(el,cid,selector,uid) {
	selector = selector || "ul.courselist > li";
	uid = uid || null;
	if (confirm("Are you SURE you want to remove yourself as a co-teacher on this course?")) {
		jQuery.ajax({
			type: "POST",
			url: imasroot+'/admin/actions.php',
			data: {action: "removeself", id: cid, uid: uid}
		}).done(function(msg) {
			if (msg=='OK') {
				jQuery(el).closest(selector).slideUp();
			}
		});
	}
	return false;
}

function rotateimg(el) {
	if (el.hasOwnProperty("target")) {
		el = el.target;
	}
	if ($(el).data('rotation')) {
		var r = ($(el).data('rotation') + 90)%360;
	} else {
		var r = 90;
	}
	var bnd, sc;
	$(el).parent().css("height", "auto");
	var parentwidth = $(el).parent().width();
	$(el).data('rotation', r).css({transform: 'rotate('+r+'deg)'});
	if (r%180==90) {
		$(el).css("transform-origin", "0 0").css("max-width","none");
		bnd = el.getBoundingClientRect();
		if (bnd.width>parentwidth) {
			sc = .95*parentwidth/bnd.width;
		} else {
			sc = 1;
		}
		if (r==90) {
			$(el).data('rotation', r).css({transform: 'rotate('+r+'deg) scale('+sc+') translateY('+(-bnd.width)+'px) '});
		} else {
			$(el).data('rotation', r).css({transform: 'rotate('+r+'deg) scale('+sc+') translateX('+(-bnd.height)+'px) '});
		}
		bnd = el.getBoundingClientRect();
		$(el).parent().css("height", bnd.height);
	} else {
		$(el).css("transform-origin", "").css("max-width", "80%");
		$(el).parent().css("height", "");
	}
}

function sendLTIresizemsg() {
	if (typeof sendresizemsg === 'function') {
    	sendresizemsg();
		return;
   	}
	var default_height = Math.max(
		document.body.scrollHeight, document.body.offsetHeight)+100;
		//document.documentElement.clientHeight, document.documentElement.scrollHeight,
		//document.documentElement.offsetHeight
	if (window.parent != window.self) {
		parent.postMessage(JSON.stringify({subject:'lti.frameResize', height: default_height}), '*');
	}
}

// True if a message came from a gradebook question frame
// (javascript/qrenderhost.js). That frame runs untrusted question script and
// talks to the page only through its own protocol, so the generic handlers
// below - which resize elements by id, size the sending iframe, or set input
// values - must not act on its messages.
function isQrenderFrameSource(src) {
	if (!src) { return false; }
	var frames = document.querySelectorAll('iframe.qrender-frame');
	for (var i = 0; i < frames.length; i++) {
		if (frames[i].contentWindow === src) { return true; }
	}
	return false;
}

jQuery(document).ready(function($) {
	$(window).on("message", function(e) {
		if (isQrenderFrameSource(e.originalEvent.source)) {
			return;
		}
		if (typeof e.originalEvent.data=='string' && e.originalEvent.data.match(/lti\.frameResize/)) {
			var edata = JSON.parse(e.originalEvent.data);
			if ("frame_id" in edata) {
                $("#"+edata["frame_id"]).height(edata.height);
                if (edata.wrapheight) {
                    $("#"+edata["frame_id"]+"wrap").height(edata.wrapheight);
                }
			} else if ("iframe_resize_id" in edata) {
				$("#"+edata["iframe_resize_id"]).height(edata.height);
			} else {
				var frames = document.getElementsByTagName('iframe');
				for (var i = 0; i < frames.length; i++) {
				    if (frames[i].contentWindow === e.originalEvent.source &&
							!frames[i].hasAttribute('data-noresize')
						) {
							$(frames[i]).height(edata.height+50); //the height sent from iframe
							break;
				    }
				}
			}
		} else if (typeof e.originalEvent.data=='string' && e.originalEvent.data.match(/\[iFrameSizer\]/)) {
			var edata = e.originalEvent.data.substr("[iFrameSizer]".length).split(":");
			$("#"+edata[0]).height(edata[1]);
		} else if (typeof e.originalEvent.data=='string' && e.originalEvent.data.match(/imathas\.update/)) {
			var edata = JSON.parse(e.originalEvent.data);
			if ("qn" in edata) {
				var qn = edata['qn'].replace(/[^\d]/, "");
				if (qn != "") {
					$("#qn"+qn).val(edata['value']).trigger('change');
				}
			} else {
				var id = edata['id'].replace(/[^\w\-]/, "");
				if ($("#"+id).hasClass("allowupdate")) {
					$("#"+id).val(edata['value']).trigger('change');;
				}
			}
		}
	});
});


function setupCopyTableButtons(base) {
	$(base).find('button.copytablebtn').not('.prepped').each(function(i,btn) {
		$(btn).addClass('prepped').on('click', function() {
			var tb = $(btn).closest('div.copytablewrap').find('table').get(0);
			if (!tb) { return; }
			var rows = [];
			for (var i = 0; i < tb.rows.length; i++) {
				var row = [];
				for (var j = 0; j < tb.rows[i].cells.length; j++) {
					var c = tb.rows[i].cells[j];
					row.push(c.textContent.replace(/\s+/g, ' ').trim());
					for (var k = 1; k < (parseInt(c.colSpan) || 1); k++) {
						row.push('');
					}
				}
				rows.push(row.join('\t'));
			}
			var t = rows.join('\n');
			var orig = btn.textContent;
			var done = function() {
				btn.textContent = btn.getAttribute('data-copied') || _('Copied!');
				setTimeout(function() { btn.textContent = orig; }, 1500);
			};
			var fallback = function() {
				var a = document.createElement('textarea');
				a.value = t;
				a.style.position = 'fixed';
				a.style.opacity = 0;
				document.body.appendChild(a);
				a.select();
				try { document.execCommand('copy'); done(); } catch (e) {}
				document.body.removeChild(a);
			};
			if (navigator.clipboard && navigator.clipboard.writeText) {
				navigator.clipboard.writeText(t).then(done, fallback);
			} else {
				fallback();
			}
		});
	});
}

function initlinkmarkup(base) {
	if (typeof isImathasAssessment != 'undefined') {
		$(base).find('a:not([target])').not('.textsegment a, .mce-content-body a').each(addBlankTarget);
	}
	$(base).find('a').each(setuptracklinks).each(addNoopener);
	$(base).find('a[href*="youtu"]').not('.textsegment a,.mce-content-body a,.prepped').each(setupvideoembeds);
	$(base).find('a[href*="vimeo"]').not('.textsegment a,.mce-content-body a,.prepped').each(setupvideoembeds);
	$(base).find('a[href*="ableplayer.php"]').not('.textsegment a,.mce-content-body a,.prepped').each(setupvideoembeds);
    $(base).find('a[href*="loom.com/share"],a[href*="loom.com/embed"]').not('.textsegment a,.mce-content-body a,.prepped').each(setupvideoembeds);
	$(base).find("a.attach").not('.textsegment a,.mce-content-body a').not(".prepped").each(setuppreviewembeds);
	setIframeSpinner(base);
    setupToggler(base);
	setupToggler2(base);
	setupCopyTableButtons(base);
    setupPopuplinks(base);
	setupTooltips(base);
    //setupToggleResize(base);
	$(base).fitVids();
    resizeResponsiveIframes(base, true);
}

/* seems to be crashing browser for some reason
function setupToggleResize(base) {
    $(base).find("details").on("toggle", function() {
        $(this).find("iframe").each(function(i,el) {
            console.log(el);
            sendResizeToIframe(el);
        })
        
    })
}
function sendResizeToIframe(el) {
    el.contentWindow.postMessage('requestResize','*');
}
*/

function setIframeSpinner(base) {
    jQuery(base).find('iframe').each(function(i,el) {
        if (el.style.background == '') {
            el.style.background = 'url('+staticroot+'/img/updating.gif) center center no-repeat';
        }
        $(el).on("load", function() {
            this.style.backgroundImage = 'none';
        });
    });
}

function resizeResponsiveIframes(base, init) {
    if (init) {
        jQuery(base).find('iframe.scaleresponsive').wrap(jQuery('<div>', {css:{overflow:"hidden"}}));
    }
    jQuery(base).find('iframe.scaleresponsive').each(function(i,el) {
        var p = el.parentNode; 
        var sc = Math.min(1,p.offsetWidth/parseInt(el.width || el.style.width));
        el.style.transform = "scale("+sc+")";
        p.style.height = (sc*parseInt(el.height || el.style.height)+3)+"px";
    });
}
jQuery(document).ready(function($) {
	initlinkmarkup('body');
    $(window).on('resize', function () {resizeResponsiveIframes('body');});
});

// On a $CFG['sandbox-domain'] page (e.g. assess2's instructor preview) the
// LTI launch id isn't in this origin's sessionStorage, and a request to the
// main site would be cross-origin. Load the menu through a hidden main-site
// iframe instead (lti/ltimenu.php?bridge=1), which reads the launch id on its
// own origin and posts back just the menu HTML - the launch id never reaches
// this page, where question script runs.
function loadLtiMenuViaBridge(btn) {
	if (btn.attr("data-loading")) { return; }
	var mainOrigin;
	try {
		mainOrigin = new URL(basesiteurl, window.location.href).origin;
	} catch (e) {
		return;
	}
	btn.attr("data-loading", 1);
	var frame = document.createElement('iframe');
	frame.style.display = 'none';
	frame.setAttribute('aria-hidden', 'true');
	frame.title = '';
	function onMessage(e) {
		if (e.source !== frame.contentWindow || e.origin !== mainOrigin) { return; }
		var d = e.data;
		if (!d || d.type !== 'imathas-ltimenu' || typeof d.html !== 'string') { return; }
		window.removeEventListener('message', onMessage);
		frame.parentNode.removeChild(frame);
		btn.removeAttr("data-loading");
		jQuery("#ltimenudiv").html(d.html);
		btn.attr("data-loaded", 1);
		sendLTIresizemsg();
	}
	window.addEventListener('message', onMessage);
	frame.src = basesiteurl + '/lti/ltimenu.php?bridge=1';
	document.body.appendChild(frame);
}

jQuery(function($) {
	$("#ltimenubutton").on('click', function() {
		var btn = $("#ltimenubutton");
		if (!btn.attr("data-loaded")) {
			if (typeof sandboxDomainOrigin !== 'undefined' && sandboxDomainOrigin &&
				window.location.origin === sandboxDomainOrigin
			) {
				loadLtiMenuViaBridge(btn);
				return;
			}
			$.ajax({
					type: "GET",
					url: mainSiteRoot()+'/lti/ltimenu.php?launchid=' +
						encodeURIComponent(window.sessionStorage.getItem('LTI1p3_launchid'))
			}).done(function(msg) {
				$("#ltimenudiv").html(msg);
                btn.attr("data-loaded",1);
				setCookie("fromltimenu", 1);
				sendLTIresizemsg();
			});
		}
	});
});

jQuery.fn.isolatedScroll = function() {
    this.bind('mousewheel DOMMouseScroll', function (e) {
	var delta = e.wheelDelta || (e.originalEvent && e.originalEvent.wheelDelta) || -e.detail,
	    bottomOverflow = this.scrollTop + jQuery(this).outerHeight() - this.scrollHeight >= 0,
	    topOverflow = this.scrollTop <= 0;

	if ((delta < 0 && bottomOverflow) || (delta > 0 && topOverflow)) {
	    e.preventDefault();
	}
    });
    return this;
};


jQuery(document).ready(function($) {
	var fixedonscrollel = $('.fixedonscroll');
	var initialtop = [];
	var fixedbottom = [];
	for (var i=0;i<fixedonscrollel.length;i++) {
		initialtop[i] = $(fixedonscrollel[i]).offset().top;
		if ($(fixedonscrollel[i]).height()>$(window).height()) { //skip if element is taller than window
			initialtop[i] = -1;
		}
		if (fixedonscrollel[i].hasAttribute('data-fixedend')) {
			const refel = $('#'+fixedonscrollel[i].getAttribute('data-fixedend'));
			fixedbottom[i] = refel.offset().top + refel.outerHeight() - 50;
		} else {
			fixedbottom[i] = 0;
		}
		if ($(fixedonscrollel[i]).next(".fixedonscrollpad").length == 0) {
			$(fixedonscrollel[i]).after('<div class="fixedonscrollpad"></div>');
		}
	}
	if (fixedonscrollel.length>0) { // && $(fixedonscrollel[0]).css('float')=="left") {
		$(window).scroll(function() {
			var winscrolltop = $(window).scrollTop();
			for (var i=0;i<fixedonscrollel.length;i++) {
				if (winscrolltop > initialtop[i] && initialtop[i]>0 && (fixedbottom[i] == 0 || winscrolltop < fixedbottom[i])) {
					$(fixedonscrollel[i]).next(".fixedonscrollpad").height($(fixedonscrollel[i]).height() + 5);
					$(fixedonscrollel[i]).css('position','fixed').css('top','5px').attr("data-fixed",true);
				} else {
					$(fixedonscrollel[i]).next(".fixedonscrollpad").height(0);
					$(fixedonscrollel[i]).css('position','static').attr("data-fixed",false);
				}
			}
		});
	}

	$(".stickyonscroll").each(function(i, el) {
		var $el = $(el);
		var parentBg = $el.parent().css('background-color');
		// walk up if parent is transparent
		var $ancestor = $el.parent();
		while (parentBg === 'rgba(0, 0, 0, 0)' || parentBg === 'transparent') {
			$ancestor = $ancestor.parent();
			// stop at the document node (parent of <html>), which has no styles
			if (!$ancestor.length || $ancestor[0].nodeType !== 1) {
				parentBg = 'Canvas'; // everything was transparent; use page background
				break;
			}
			parentBg = $ancestor.css('background-color');
		}
		$el.css('background-color', parentBg);
	});
});


function _(txt) {
	if (typeof i18njs != "undefined" && i18njs[txt]) {
		var outtxt = i18njs[txt];
	} else {
		var outtxt = txt;
	}
	if (arguments.length>1) {
		for (var i=1;i<arguments.length;i++) {
			outtxt = outtxt.replace('$'+i,arguments[i]);
		}
	}
	return outtxt;
}

function randID() {
	return '_' + Math.random().toString(36).substr(2, 9);
}

function setupToggler(base) {
	$(base).find("*[data-toggler]:not(.togglerinit)").not("#curqtbl *").each(function() {
		var id = $(this).attr("id") || randID();
		if ($(this).prop('tagName') === 'IFRAME') {
			$(this).css("display", "block");
		}
		var doslide = ($(this).css("display") == 'block');
		var showtext = $(this).attr("data-toggler");
		var hidetext = $(this).attr("data-toggler-hide") || showtext;
		var button = $("<button>", {
			id: "togbtn" + id,
			type: "button",
			text: showtext,
			"aria-controls": id
		});
		$(this).hide().attr("id",id).addClass("togglerinit").before(button);
		button.attr("aria-expanded", false)
		.attr("tabindex", 0)
		.css("cursor", "pointer")
		.on("click keydown", function(e) {
			if (e.type=="click" || e.which==13) {
				var targ = $("#"+$(this).attr("aria-controls"));
				if ($(this).attr("aria-expanded") == "true") {
					$(this).attr("aria-expanded", false);
					if (showtext != hidetext) {
						$(this).text(showtext);
						rendermathnode(this);
					}
					if (doslide) {
						targ.slideUp(300);
					} else {
						targ.hide();
					}
				} else {
					$(this).attr("aria-expanded", true);
					if (showtext != hidetext) {
						$(this).text(hidetext);
						rendermathnode(this);
					}
					if (doslide) {
						targ.slideDown(300);
					} else {
						targ.show();
					}
				}
                sendLTIresizemsg();
			}
		});
	});
}

function setupToggler2(base) {
	$(base).find(".togglecontrol:not(.togglerinit)").each(function() {
		$(this).addClass("togglerinit").attr("aria-expanded", false)
		.on("click keydown", function(e) {
			if (e.type=="click" || e.which==13) {
				var targ = $("#"+$(this).attr("aria-controls"));
				if ($(this).attr("aria-expanded") == "true") {
					$(this).attr("aria-expanded", false);
					targ.hide();
				} else {
					$(this).attr("aria-expanded", true);
					targ.show();
				}
                sendLTIresizemsg();
				return false;
			}
		});
	});
}
function setupPopuplinks(base) {
    var allowedprops = ['popup','width','innerWidth','height','innerHeight','left','screenX','top','screenY'];
	$(base).find("a[data-popup]").each(function(i,el) {
		if (!el.id) { el.id = 'link' + Math.random().toString(16).slice(2); }
        $(el).off("click.popup").on("click.popup", function(e) {
            e.preventDefault();
            var attr = el.getAttribute('data-popup').split(/,/);
            var attrout = [];
            for (let i=0;i < attr.length; i++) {
                let pts = attr[i].split(/=/);
                if (pts.length == 2 && allowedprops.includes(pts[0])) {
                    attrout.push(pts[0] + '=' + parseInt(pts[1]));
                }
            }
            window.open(el.href, 'popup_'+el.id, attrout.join(','));
            return false;
        });
    });
}

//generic grouping block toggle
function groupToggleAll(dir) {
	$(".grouptoggle").attr("aria-expanded", dir==1?false:true)
	 .trigger("click");
}
jQuery(document).ready(function($) {
	$(".grouptoggle").each(function() {
		var id = randID();
		var blockitem = $(this).next(".blockitems");
		var initclosed = blockitem.hasClass("hidden");
		if (initclosed) {
			blockitem.hide().removeClass("hidden");
		} else {
			blockitem.show();
		}
		blockitem.attr("id", "bi"+id);

		$(this).attr("id", id).attr("aria-controls", "bi"+id)
			.attr("role","button")
			.attr("aria-expanded", !initclosed)
			.attr("tabindex", 0)
			.css("cursor", "pointer")
			.on("click keydown", function(e) {
				if (e.type=="click" || e.which==13) {
					if ($(this).attr("aria-expanded") == "true") {
						$(this).attr("aria-expanded", false);
						$(this).children("img").attr("src", staticroot+"/img/expand.svg");
						$(this).next(".blockitems").slideUp();
					} else {
						$(this).attr("aria-expanded", true);
						$(this).children("img").attr("src", staticroot+"/img/collapse.svg");
						$(this).next(".blockitems").slideDown();
					}
				}
                sendLTIresizemsg();
			});
	});
	$(".grouptoggle img").attr("alt", "expand/collapse");
});

// restyled file uploads
function initFileAlt(el) {
	var label = jQuery(el).next().find(".filealt-label");
	var origLabel = label.attr('data-def') || label.html();
	jQuery(el).off("focus.filealt, blur.filealt, click.filealt, change.filealt")
		.on("focus.filealt", function(e) { jQuery(e.target).addClass("has-focus");} )
		.on("blur.filealt", function(e) { jQuery(e.target).removeClass("has-focus");} )
		.on("click.filealt", function(e) { label.html(origLabel); } )
		.on("change.filealt", function(e) {
            label.html(_('Preparing file...'));
            doImageUploadResize(this,function(el) {
                var fileName = '';
                fileName = el.value.split(/(\\|\/)/g).pop();
                if (fileName) {
                    var maxFileSize = 15000*1024; // 15MB
                    if (el.files[0].size > maxFileSize) {
                        alert(_('This file is too large - maximum size is 15MB'));
                        $(el).val('');
                        label.html('');
                    } else {
                        label.html(fileName);
                    }
                }
            });
        });
}
jQuery('input.filealt').each(function(i,el) { initFileAlt(el);});

//https://github.com/davatron5000/FitVids.js
(function( $ ){

  "use strict";

  $.fn.fitVids = function( ) {

    return this.each(function(){
      var selectors = [
        "iframe[src*='player.vimeo.com']",
        "iframe[src*='youtube.com']",
        "iframe[src*='youtube-nocookie.com']",
        "iframe[src*='loom.com']",
        "iframe[src*='ableplayer.php']"
      ];

      var $allVideos = $(this).find(selectors.join(','));

      $allVideos.each(function(){
        var $this = $(this);
        if ($this.closest(".textsegment").length>0) {return true;}
        if ($this.closest(".fluid-width-video-wrapper").length>0) {return true;}
        $this.parentsUntil(".intro","table").each(function() {
        	$(this).css('width','100%');
        });
        var height = ($this.attr('height') && !isNaN(parseInt($this.attr('height'), 10))) ? parseInt($this.attr('height'), 10) : $this.height(),
            width = !isNaN(parseInt($this.attr('width'), 10)) ? parseInt($this.attr('width'), 10) : $this.width(),
            aspectRatio = height / width;

        if(!$this.attr('id')){
          var videoID = 'fitvid' + Math.floor(Math.random()*999999);
          $this.attr('id', videoID);
        }
        $this.wrap('<div class="fluid-width-video-wrapper"></div>').parent('.fluid-width-video-wrapper').css('padding-top', (aspectRatio * 100)+"%")
        	.wrap('<div class="video-wrapper-wrapper"></div>').parent('.video-wrapper-wrapper').css('max-width',width+'px');
        $this.removeAttr('height').removeAttr('width').css('height','').css('width','');
      });
    });
  };
// Works with either jQuery or Zepto
})( window.jQuery || window.Zepto );

//code for alt selectors
function setAltSelectors(group,val) {
	$(".alts."+group).parents(".altWrap").find(".altContentOn").removeClass("altContentOn").addClass("altContentOff");
	$(".alts."+group).parents(".altWrap").find("."+val).addClass("altContentOn").removeClass("altContentOff");
	$("select.alts."+group).val(group+":"+val);

	var exdate=new Date();
	exdate.setDate(exdate.getDate() + 365);
	setCookie('alt_store_'+group, val, exdate.toGMTString());
}
jQuery(document).ready(function($) {
	$(".alts").on('change', function() {
		var groupValue = this.value.split(':');
		if (groupValue.length > 1) {
			setAltSelectors(groupValue[0],groupValue[1]);
		}
	}).each(function (i,el) {
		var groupValue = el.value.split(':');
		if ((co = readCookie('alt_store_'+groupValue[0]))!=null) { //has cookie
			setAltSelectors(groupValue[0], co);
		} else if ($(el).hasClass("setDefault")) {
			setAltSelectors(groupValue[0], groupValue[1]);
		}
	});
	$(document).on("keydown", function (e) {
	    if (e.which === 8 && !$(e.target).is("input[type='text']:not([readonly]),input[type='number']:not([readonly]),input:not([type]):not([readonly]),input[type='password']:not([readonly]),input[type='url']:not([readonly]),input[type='email']:not([readonly]), textarea, [contenteditable='true']")) {
		e.preventDefault();
	    }
	});
	$("div.breadcrumb").attr("role","navigation").attr("aria-label",_("Navigation breadcrumbs"));
	$("div.cpmid,div.cp").attr("role","group").attr("aria-label",_("Control link group"));
	if ($("#centercontent").length) {
		$("#centercontent").attr("role","main");
		$(".midwrapper").removeAttr("role");
	} else if ($("div[role=main]").length > 1) {
		$(".midwrapper").removeAttr("role");
	}
});

//setup mobile nav menu, if exists
jQuery(document).ready(function($) {
	function toggleHeaderMobileMenuList(e) {
		var list = $("#headermobilemenulist");
		if (list.attr("aria-hidden")=="true") { //expand it
			$("#headermobilemenulist").slideDown(50, function() {
				$("#headermobilemenulist").addClass("menuexpanded").removeAttr("style");
				list.attr("aria-hidden",false);
				$("#topnavmenu").attr("aria-expanded",true);
			});
			$("#navlist").slideDown(100, function() {
				$("#navlist").addClass("menuexpanded").removeAttr("style");
			});
		} else { //collapse it
			$("#navlist").slideUp(100, function() {
				$("#navlist").removeClass("menuexpanded").removeAttr("style");
			});
			$("#headermobilemenulist").slideUp(50, function() {
				$("#headermobilemenulist").removeClass("menuexpanded").removeAttr("style");
				list.attr("aria-hidden",true);
				$("#topnavmenu").attr("aria-expanded",false);
			});
		}
		e.preventDefault();
	}
	$("#topnavmenu").on("click", toggleHeaderMobileMenuList);
});
var sagecellcounter = 0;
function initSageCell(base) {
	jQuery(base).find(".converttosagecell:visible:not(.inited)").each(function() {
		var ta, inp, code;
		var $this = jQuery(this);
		if ($this.is("pre")) {
			ta = this;
            code = jQuery(ta).html();
		} else {
			ta = $this.find("textarea");
			if (ta.length==0 || jQuery(ta[0]).val()=="") {
				if ($this.find("pre").length>0) {
                    code = $this.find("pre").html();
					if (ta.length==0) {
						ta = $this.find("pre")[0];
					} else {
						ta = ta[0];
					}
				} else {
					return false;
				}
			} else {
				code = jQuery(ta[0]).val();
				ta = ta[0];
			}
			inp = $this.find("input[id^=qn]");
		}
        code = code.replace(/<br\s*\/?>/g,"\n").replace(/<\/?[a-zA-Z][^>]*>/g,'').replace(/\n\n/g,"\n")
                    .replace(/&lt;/g,'<').replace(/&gt;/g,'>').replace(/&quot;/g,'"').replace(/&amp;/g,'&');
		if (m = code.match(/^\s+/)) {
			var chop = m[0].length;
			var re = new RegExp('\\n\\s{'+chop+'}',"g");
			code = code.substr(chop).replace(re, "\n").replace(/\s+$/,'');
		}
		var frame_id = "sagecell-"+sagecellcounter;
		sagecellcounter++;
		var url = imasroot+'/assessment/libs/sagecellframe.html?frame_id='+frame_id;
		url += '&code='+encodeURIComponent(code);
        ['lang', 'hide', 'autoeval'].forEach(function(dattribute) {
            if ($this[0].hasAttribute('data-'+dattribute)) {
                url += '&' + dattribute + '=' + encodeURIComponent($this.attr('data-'+dattribute));
            }
        });
		var returnid = null;
		if (typeof jQuery(ta).attr("id") != "undefined") {
			url += '&update_id='+jQuery(ta).attr("id");
		}
		if (inp !== null) {
			url += '&update_out='+jQuery(inp).attr("id");
			jQuery(inp).addClass("allowupdate").hide();
		}
		url += '&evallabel=' + encodeURIComponent(_('Evaluate'));
        $this.addClass("inited");
		jQuery(ta).addClass("allowupdate").hide()
		.after(jQuery("<iframe/>", {
				id: frame_id,
				class: "sagecellframe",
				style: "border:0",
				width: "100%",
				height: 100,
				src: url
		}));
	});
}
jQuery(function() {
	initSageCell("body");
});

function setActiveTab(el) {
	jQuery(el).closest(".tabwrap").find("li.active").removeClass("active");
	jQuery(el).closest(".tablist").find("a[role=tab]").attr("aria-selected",false);
	jQuery(el).attr("aria-selected",true);
	jQuery(el).parent().addClass("active");
	if (el.getAttribute('tabindex') == -1) {
		jQuery(el).closest(".tablist").find("a[role=tab]").attr("tabindex", -1);
		el.setAttribute("tabindex", 0);
	}
	jQuery(el).closest(".tabwrap").find(".tabpanel").hide().attr("aria-hidden",true);
	var tabpanelid = el.getAttribute('aria-controls');
	jQuery(el).closest(".tabwrap").find("#"+tabpanelid).show().attr("aria-hidden",false);
	var curtop = $("#"+tabpanelid).offset().top - jQuery(el).closest(".tablist").height();
	if (curtop < window.scrollY) {
		window.scrollTo({
			top: curtop
		});
	}
}

function setCookie(name, value, expires) {
	expires = expires || 0;
	let cookiestr = encodeURIComponent(name) + '=' + encodeURIComponent(value);
	cookiestr += ';path=' + (imasroot == '' ? '/' : imasroot);
	if (location.protocol !== 'http:') {
		cookiestr += '; Secure';
		cookiestr += '; samesite=none';
	}
	if (expires > 0) {
		cookiestr += '; expires=' + expires;
	}
	// so cookie is accessible in LTI iframes
	try {
		// throws in a sandboxed iframe lacking allow-same-origin
		document.cookie = cookiestr;
	} catch (e) {
		// no-op: this is a best-effort UI preference, not required to function
	}
}

// ===========================================================================
// Vanilla-JS counterpart to assess2/vue-src/src/sandboxRpc.js, for non-Vue
// pages served from $CFG['sandbox-domain'] that need a main-domain request
// made for them (the legacy pages' editor uploads via
// assessment/sandboxconduit.php, and tinymce uploads on the sandboxed assess2
// pages). A hidden iframe (#apiconduit) pointing at a small conduit page on
// the *main* site holds the real token and makes the call - sandboxAjax()
// proxies to it over postMessage. On pages without a conduit
// (window.imathasSandboxed unset) sandboxAjax() is a plain jQuery.ajax.
var sandboxBridgePending = {};
var sandboxBridgeCallCounter = 0;
var sandboxConduitEl = null;
var sandboxConduitOrigin = null;
var sandboxConduitReady = false;
var sandboxConduitOutbox = [];

// conduitEl.src is already the full URL the PHP page rendered (it has to be,
// to load the iframe at all) - its origin is derived from that rather than
// threading a second, separately-computed var through from PHP.
function initSandboxBridge() {
	sandboxConduitEl = document.getElementById('apiconduit');
	if (!sandboxConduitEl) { return; }
	sandboxConduitOrigin = new URL(sandboxConduitEl.src, window.location.href).origin;
	window.addEventListener('message', function(event) {
		if (event.source !== sandboxConduitEl.contentWindow || event.origin !== sandboxConduitOrigin) {
			return;
		}
		var msg = event.data;
		if (!msg) { return; }
		if (msg.type === 'imathas-sandbox-conduit-ready') {
			// flush anything queued before the conduit's own listener existed
			// to receive it - a postMessage sent earlier would just have been
			// dropped
			sandboxConduitReady = true;
			sandboxConduitOutbox.forEach(function(queuedMsg) {
				sandboxConduitEl.contentWindow.postMessage(queuedMsg, sandboxConduitOrigin);
			});
			sandboxConduitOutbox.length = 0;
			return;
		}
		if (msg.type === 'imathas-sandbox-api-response' && msg.id && sandboxBridgePending[msg.id]) {
			var deferred = sandboxBridgePending[msg.id];
			delete sandboxBridgePending[msg.id];
			if (msg.ok) {
				deferred.resolve(msg.data, 'success');
			} else {
				deferred.reject(
					{ responseText: msg.data, status: msg.httpStatus || 0 },
					msg.textStatus || 'error',
					msg.errorThrown || ''
				);
			}
			return;
		}
	});
}

// endpoint: allowlisted name - the conduit maps this to a real URL, this
// page never supplies or influences a URL directly.
// options: { qs, data, type, dataType, url } - dataType defaults to jQuery's
// own content-type sniffing if omitted (some endpoints return JSON,
// gradeallq2_update.php returns plain text). url is only used on the
// unsandboxed fallback path, for an endpoint that doesn't live at a
// conduit-known URL the sandboxed path can derive on its own - never sent
// over postMessage, since on the sandboxed path the conduit's own
// endpointMap is what decides the real URL.
// options.data may be a FormData instance (e.g. a file upload) - File/Blob
// entries are structured-cloneable, but FormData itself isn't, so it's
// converted to an array of [name, value] pairs before postMessage and
// reconstructed on the conduit side (see javascript/sandboxapiconduit.js).
function sandboxAjax(endpoint, options) {
	options = options || {};
	var isFormData = (typeof FormData !== 'undefined') && (options.data instanceof FormData);
	// imathasLegacySandboxed pages (see assessment/sandboxconduit.php) only
	// proxy editor uploads; everything else uses the page's own token.
	if (!window.imathasSandboxed || (window.imathasLegacySandboxed && endpoint !== 'uploadfile')) {
		return jQuery.ajax({
			url: options.url,
			type: options.type || 'POST',
			dataType: options.dataType,
			data: options.data,
			processData: !isFormData,
			contentType: isFormData ? false : undefined
		});
	}
	var deferred = jQuery.Deferred();
	var id = 'rpc' + (++sandboxBridgeCallCounter) + '-' + Date.now();
	sandboxBridgePending[id] = deferred;
	var payload = options.data;
	if (isFormData) {
		payload = Array.from(options.data.entries());
	}
	var msg = {
		type: 'imathas-sandbox-api-call',
		id: id,
		endpoint: endpoint,
		qs: options.qs || '',
		method: options.type || 'POST',
		data: payload,
		isFormData: isFormData
	};
	if (sandboxConduitReady) {
		sandboxConduitEl.contentWindow.postMessage(msg, sandboxConduitOrigin);
	} else {
		sandboxConduitOutbox.push(msg);
	}
	return deferred.promise();
}

// Bridge for testquestion.php/testquestion2.php popups: those pages get
// self-redirected to $CFG['sandbox-domain'] (see sandboxdomainredirect.php)
// so they can't call window.opener.* directly once cross-origin. They
// already call plain page-global functions on their opener today
// (getnextprev/setlib/setlibnames/sethighlightrow) plus a few direct DOM
// reads/writes (checkbox state, #fixedseedwrap/#fixedseeds) - this listener
// reproduces that same set of operations generically, dispatched by name,
// so no per-opener-file changes are needed. Registered unconditionally on
// every page; a no-op unless sandboxDomainOrigin is configured and a popup
// we actually opened sends a message.
window.addEventListener('message', function(event) {
	if (typeof sandboxDomainOrigin === 'undefined' || !sandboxDomainOrigin || event.origin !== sandboxDomainOrigin) {
		return;
	}
	// event.source.opener is one of the few properties readable cross-origin
	// on a WindowProxy - confirms this message came from a window we opened,
	// not merely one that happens to know our origin.
	if (!event.source || event.source.opener !== window) {
		return;
	}
	var msg = event.data;
	if (!msg || msg.type !== 'imathas-testq-call') { return; }
	var result;
	switch (msg.method) {
		case 'getnextprev':
		case 'setlib':
		case 'setlibnames':
		case 'sethighlightrow':
			if (typeof window[msg.method] === 'function') {
				result = window[msg.method].apply(null, msg.args || []);
			}
			break;
		case 'getCheckboxState':
			var cbox = document.getElementById(msg.args[0]);
			result = cbox ? cbox.checked : null;
			break;
		case 'setCheckboxState':
			var cboxw = document.getElementById(msg.args[0]);
			if (cboxw) { cboxw.checked = msg.args[1]; }
			break;
		case 'triggerCheckboxChange':
			var cbox2 = document.getElementById(msg.args[0]);
			if (cbox2) { jQuery(cbox2).trigger('change'); }
			break;
		case 'getFixedSeedInfo':
			var wrap = document.getElementById('fixedseedwrap');
			var inp = document.getElementById('fixedseeds');
			result = { display: wrap ? wrap.style.display : null, value: inp ? inp.value : null };
			break;
		case 'setFixedSeeds':
			var inp2 = document.getElementById('fixedseeds');
			if (inp2) { inp2.value = msg.args[0]; }
			break;
		default:
			return;
	}
	if (msg.id) {
		event.source.postMessage({ type: 'imathas-testq-response', id: msg.id, result: result }, sandboxDomainOrigin);
	}
});

/* ========================================================================
 * Bootstrap: dropdown.js v3.4.1
 * https://getbootstrap.com/docs/3.4/javascript/#dropdowns
 * ========================================================================
 * Copyright 2011-2019 Twitter, Inc.
 * Licensed under MIT (https://github.com/twbs/bootstrap/blob/master/LICENSE)
 * ======================================================================== */


+function ($) {
  'use strict';

  // DROPDOWN CLASS DEFINITION
  // =========================

  var backdrop = '.dropdown-backdrop'
  var toggle   = '[data-toggle="dropdown"]'
  var Dropdown = function (element) {
    //$(element).on('click.bs.dropdown', this.toggle);
    $(element).next('.dropdown-menu').children("li:not([role])").attr("role","menuitem");
  }

    Dropdown.VERSION = '3.4.1'

  function getParent($this) {
    var selector = $this.attr('data-target')

    if (!selector) {
      selector = $this.attr('href')
      selector = selector && /#[A-Za-z]/.test(selector) && selector.replace(/.*(?=#[^\s]*$)/, '') // strip for ie7
    }

      var $parent = selector !== '#' ? $(document).find(selector) : null

    return $parent && $parent.length ? $parent : $this.parent()
  }

  function clearMenus(e) {
    if (e && e.which === 3) return
    $(backdrop).remove()
    $(toggle).each(function () {
      var $this         = $(this)
      var $parent       = getParent($this)
      var relatedTarget = { relatedTarget: this }

      if (!$parent.hasClass('open')) return

      if (e && e.type == 'click' && /input|textarea/i.test(e.target.tagName) && $.contains($parent[0], e.target)) return
	  if (e && e.type == 'click' && e.target.tagName != 'A' && $(e.target).closest('.dropdown-menu').length) return

      $parent.trigger(e = $.Event('hide.bs.dropdown', relatedTarget))

      if (e.isDefaultPrevented()) return

      $this.attr('aria-expanded', 'false')
        $parent.removeClass('open').trigger($.Event('hidden.bs.dropdown', relatedTarget))
    })
  }

  Dropdown.prototype.toggle = function (e) {
    var $this = $(this)
    if ($this.is('.disabled, :disabled')) return

    var $parent  = getParent($this)
    var isActive = $parent.hasClass('open')

    clearMenus()

    if (!isActive) {
      if ('ontouchstart' in document.documentElement && !$parent.closest('.navbar-nav').length) {
        // if mobile we use a backdrop because click events don't delegate
        $(document.createElement('div'))
          .addClass('dropdown-backdrop')
          .insertAfter($(this))
          .on('click', clearMenus)
      }

      var relatedTarget = { relatedTarget: this }
      $parent.trigger(e = $.Event('show.bs.dropdown', relatedTarget))

      if (e.isDefaultPrevented()) return

      $this.next('.dropdown-menu').children("li:not([role])").attr("role","menuitem");

      $this
        .trigger('focus')
        .attr('aria-expanded', 'true')

      $parent
        .toggleClass('open')
          .trigger($.Event('shown.bs.dropdown', relatedTarget))
    }

    return false
  }

  Dropdown.prototype.keydown = function (e) {
    if (!/(38|40|27|32|39|37|9)/.test(e.which) || /input|textarea/i.test(e.target.tagName)) return

	if (e.which == 9 && $(e.target).hasClass("dropdown-toggle")) {
		//hit tab from control button - let default happen;
		return;
	}
    var $this = $(this)

    e.preventDefault()
    e.stopPropagation()

    if ($this.is('.disabled, :disabled')) return

    var $parent  = getParent($this)
    var isActive = $parent.hasClass('open')

    if (!isActive && e.which != 27 || isActive && e.which == 27) {
      if (e.which == 27) $parent.find(toggle).trigger('focus')
      return $this.trigger('click')
    }

    var $submenu = $(e.target).closest('.dropdown-submenu');
    if (isActive && e.which == 37 && $submenu.length) {
      $submenu.removeClass("open").children('a').attr("aria-expanded",false);;
      $submenu.children("a").first().focus();
    }

    var $items = $this.next('.dropdown-menu li:not(.disabled):visible a');
    if (!$items.length) {
      // items may be nested in wrappers, but not inside a submenu's own
      // .dropdown-menu
      var $menu = $parent.children('.dropdown-menu');
      $items = $menu.find('li:not(.disabled):visible > a').filter(function () {
        return $(this).parent().closest('.dropdown-menu')[0] === $menu[0];
      });
    }

    if (!$items.length) return

    var index = $items.index(e.target)

    if ((e.which == 38 || (e.which == 9 && e.shiftKey)) && index > 0)                 index--         // up
    if ((e.which == 40 || (e.which == 9 && !e.shiftKey)) && index < $items.length - 1) index++         // down
    if (!~index)                                    index = 0

    $items.eq(index).trigger('focus')
  }
  Dropdown.prototype.submenu = function(e) {
    if (e.type == 'keydown' && !/(13|39)/.test(e.which)) { return; }
    $('.dropdown-submenu').removeClass('open').children('a').attr("aria-expanded",false);
    $(this).closest('.dropdown-submenu').addClass("open").children('a').attr("aria-expanded",true);;
    if (e.type == 'keydown') {
      $(this).next(".dropdown-menu").find('a').first().focus();
    }
    
    e.stopPropagation();
    e.preventDefault();
  }


  // DROPDOWN PLUGIN DEFINITION
  // ==========================

  function Plugin(option) {
    return this.each(function () {
      var $this = $(this)
      var data  = $this.data('bs.dropdown')

      if (!data) $this.data('bs.dropdown', (data = new Dropdown(this)))
      if (typeof option == 'string') data[option].call($this)
    })
  }

  var old = $.fn.dropdown

  $.fn.dropdown             = Plugin
  $.fn.dropdown.Constructor = Dropdown


  // DROPDOWN NO CONFLICT
  // ====================

  $.fn.dropdown.noConflict = function () {
    $.fn.dropdown = old
    return this
  }


  // APPLY TO STANDARD DROPDOWN ELEMENTS
  // ===================================

  $(document)
    .on('click.bs.dropdown.data-api', clearMenus)
    .on('click.bs.dropdown.data-api', '.dropdown form', function (e) { e.stopPropagation() })
    .on('click.bs.dropdown.data-api', toggle, Dropdown.prototype.toggle)
    .on('keydown.bs.dropdown.data-api', toggle, Dropdown.prototype.keydown)
    .on('keydown.bs.dropdown.data-api', '.dropdown-menu', Dropdown.prototype.keydown)
    .on('click.bs.dropdown keydown.bs.dropdown', '.dropdown-submenu > a', Dropdown.prototype.submenu)
}(jQuery);
$(function() {
	$(".dropdown-toggle").dropdown();
});
// from https://gist.github.com/dragermrb/6d4b7fda5f183524d0ebe4b0a7d8635c#file-jquery-image-upload-resizer-js

function doImageUploadResize(el, callback) {
	let inputtype;
	let originalFile;
	let that;
	if (el instanceof HTMLElement && el.files) {
		that = el; // input node
    	originalFile = el.files[0];
		inputtype = 'file';
	} else if (el instanceof Blob) {
		originalFile = el;
		inputtype = 'blob';
	}

    if (!originalFile || !originalFile.type.startsWith('image')) {
        callback(el, false);
        return;
    }

    var reader = new FileReader();

    reader.onload = function (e) {
        var img = document.createElement('img');
        var canvas = document.createElement('canvas');

        img.src = e.target.result;
		img.onerror = function () {
			callback(el, false);
		};
        img.onload = function () {
            var ctx = canvas.getContext('2d');
            ctx.drawImage(img, 0, 0);

            var width = img.width;
            var height = img.height;
            var prefix = '';
            if (img.width > 1000 || img.height > 1000) {
                const ratio = Math.min(1000 / img.width, 1000 / img.height);
                width = Math.round(img.width * ratio);
                height = Math.round(img.height * ratio);
                prefix = 'resized_';
            } else if (originalFile.type === 'image/gif' || originalFile.type === 'image/png') {
				callback(el, false);
				return;
			}

            canvas.width = width;
            canvas.height = height;

            var ctx = canvas.getContext('2d');
            ctx.drawImage(img, 0, 0, width, height);

            canvas.toBlob(function (blob) {
				if (!blob) {
					callback(el, false);
					return;
				}
				if (inputtype === 'blob') {
					if (typeof callback === 'function') {
						callback(blob, true);
					}
				} else {
					var resizedFile = new File([blob], prefix+originalFile.name.replace(/\.\w+$/,'.jpg'), originalFile);

					var dataTransfer = new DataTransfer();
					dataTransfer.items.add(resizedFile);

					// temporary remove event listener, change and restore
					var currentOnChange = that.onchange;

					that.onchange = null;
					that.files = dataTransfer.files;
					that.onchange = currentOnChange;
					if (typeof callback === 'function') {
						callback(that, true);
					}
				}
            }, 'image/jpeg', .95);
        }
    }
	reader.onerror = function () {
		callback(el, false);
	};
    reader.readAsDataURL(originalFile);
}

$(function() {
	$("#pageskipnav").on('click', function (e) {
		e.preventDefault();
		var targ;
		if ($("div.scrollpane[tabindex=-1]").length > 0) {
			$("div.scrollpane[tabindex=-1]").first().focus();
		} else if ($("div.pagetitle").length > 0) {
			$("div.pagetitle").attr("tabindex","-1").focus();
		} else if ($("#header").length > 0) {
			$("#header").attr("tabindex","-1").focus();
		} else if ($("h1").length > 0) {
			$("h1").attr("tabindex","-1").focus();
		}
	});
});