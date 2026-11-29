// Version: 1.20
// Date: 2007-01-25
// Author: CrazyDave
// Website: http://www.clanccc.co.uk/moo/nested.html
var noblockcookie = false;
var caneditallnames = caneditallnames || false;
var hidelinksonchange = (typeof hidelinksonchange !== 'undefined') ? hidelinksonchange : true;
var Nested = function(listid, newoptions) {
	var options;
	var list;
	var haschanged;
	var ghost;
	var moved;

	initialize(listid, newoptions);

	function getOptions() {
		return {
			childTag: 'LI',
			ghost: false,
			childStep: 20, // attempts to become a child if the mouse is moved this number of pixels right
			handleClass: 'icon',
			expandBtnClass: 'treehandle',
			onStart: function() {},
			onComplete: function() {},
			onFirstChange: function() {},
			collapse: false, // true/false
			collapseClass: 'nCollapse', // Class added to collapsed items
			expandKey: 'shift', // control | shift
			lock: 'class', // parent || depth || class
			lockClass: 'locked'
		};
	};

	function initialize(listid, newoptions) {
		options = getOptions();
		for (var i in newoptions) {
			options[i] = newoptions[i];
		}
		if (!options.expandKey.match(/^(control|shift)$/)) {
			options.expandKey = 'shift';
		}
		list = $('#'+listid);
		list.attr("role", "tree");
		
		options.parentTag = list[0].nodeName;
		haschanged = false;
		moved = false;
		list.on('mousedown.start touchstart.start', start);
		list.on('keydown', handleKey);
		if (options.collapse) {
			list.on('click.collapse touchend.collapse', collapse);
		}
		list.on('focusout', function() {
			// Delay to allow focus to settle
			requestAnimationFrame(() => {
				if (!this.contains(document.activeElement) && !list.hasClass("dragactive")) {
					list.removeClass('treefocus');
				}
				if (!this.contains(document.activeElement)) {
					// focus left the tree while an item was picked up; drop it
					// (only keyboard pick-ups, which store origParent; not mouse drags)
					var dragged = $(this).find("li.drag").filter(function() {
						return !!$(this).data('origParent');
					});
					if (dragged.length) {
						dragged.removeClass("drag").attr("aria-selected", "false")
							.removeData('origParent').removeData('origNext');
						list.removeClass('dragactive treefocus');
						announce(_('Item Dropped'));
					}
				}
			});
		});

		addsortmarkup(listid);
		list.children("li").first().attr("tabindex","0");
		if (document.getElementById(listid + '-kbhelp')) {
			list.attr("aria-describedby", listid + '-kbhelp');
		}
		if (options.initialize) options.initialize.call(this);
	};

	function start(event) {
		var el = $(event.target);
		if (options.handleClass) {
			while (el[0].nodeName != options.childTag && !el.hasClass(options.handleClass) && el[0] != list[0]) {
				el = el.parent();
			}
			if (!el.hasClass(options.handleClass)) {
				return true;
			}
		}
		while (el[0].nodeName != options.childTag && el[0] != list[0]) {
			el = el.parent();
		}
		if (el[0].nodeName != options.childTag) return true;
		el = $(el);

		if (options.lock == 'class' && el.hasClass(options.lockClass)) return;
		if (options.ghost) { // Create the ghost
			ghost = el.clone().css({
				'list-style-type': 'none',
				'opacity': 0.5,
				'position': 'absolute',
				'visibility': 'hidden',
				'top': event.pageY+'px',
				'left': (event.pageX)+'px'
			}).appendTo(document.body);
		}
		el.depth = getDepth(el);
		moved = false;
		list.off('mousedown.start touchstart.start');
		list.on('mousedown.end touchstart.end', {el:el}, end);
		list.on('mousemove.movement touchmove.movement', {el:el}, movement);
		$(document).on('mouseup.end', {el:el}, end);
		list.on('touchend.end', {el:el}, end);
		if (window.ie) { // IE fix to stop selection of text when dragging
			$(document.body).on('drag.stop', stop).on('selectstart.stop', stop);
		}
		list.addClass('dragactive');
		options.onStart(el);
		event.stopPropagation();
		event.preventDefault();
	};

	function collapse(event) {
		var el = $(event.target);
		if (options.expandBtnClass) {
			while (el.length>0 && el[0].nodeName != options.childTag && !el.hasClass(options.expandBtnClass) && el[0] != list[0]) {
				el = el.parent();
			}
			if (!el.hasClass(options.expandBtnClass)) return true;
		}

		while (el[0].nodeName != options.childTag && el[0] != list[0]) {
			el = el.parent();
		}
		
		if (el[0] == list[0]) return;

		toggleCollapse(el);

		event.stopPropagation();
		event.preventDefault();
	};

	function toggleCollapse(el) {
		var sub = el.children(options.parentTag);
		if (sub) {
			if (noblockcookie) {
				if (sub.length == 0 || sub.css('display') == 'none') {
					sub.css('display', 'block');
					el.removeClass(options.collapseClass);
					el.attr("aria-expanded", true);
					el.children("div").children("."+options.expandBtnClass).text("-")
				} else {
					sub.css('display', 'none');
					el.addClass(options.collapseClass);
					el.attr("aria-expanded", false);
					el.children("div").children("."+options.expandBtnClass).text("+");
				}
			} else {
				oblist = oblist.split(',');
				var obn = el.attr("obn");
				var loc = arraysearch(obn,oblist);
				if (sub.length == 0 || sub.css('display') == 'none') {
					sub.css('display', 'block');
					el.removeClass(options.collapseClass);
					el.attr("aria-expanded", true);
					el.children("div").children("."+options.expandBtnClass).text("-");
					if (loc==-1) {oblist.push(obn);}
				} else {
					sub.css('display', 'none');
					el.addClass(options.collapseClass);
					el.attr("aria-expanded", false);
					el.children("div").children("."+options.expandBtnClass).text("+");
					if (loc>-1) {oblist.splice(loc,1);}
				}
				oblist = oblist.join(',');
				setCookie('openblocks-' +cid, oblist);
			}
		}
		ensureTreeTabStop(list);
	}

	function announce(msg) {
		$("#statusmsg").text(msg);
	}

	// all currently visible tree items, in tree (document) order
	function visibleItems() {
		return list.find(options.childTag).filter(':visible');
	}

	// move the roving tabindex to target and focus it
	function setActive(target) {
		if (!target || target.length == 0) return false;
		list.find(options.childTag).attr("tabindex","-1");
		target.first().attr("tabindex","0").focus();
		return true;
	}

	function getItemName(el) {
		var c = el.children(".tree-content").clone();
		c.find(".links,input,.treehandle,.sr-only").remove();
		return c.text().replace(/\s+/g,' ').trim();
	}

	function setDrag(el, on) {
		el.toggleClass('drag', on);
		list.toggleClass('dragactive', on);
		el.attr("aria-selected", on ? 'true' : 'false');
		if (on) {
			// remember starting location so the move can be cancelled
			el.data('origParent', el.parent()[0]);
			el.data('origNext', el.next()[0] || null);
		} else {
			el.removeData('origParent').removeData('origNext');
		}
	}

	function cancelMove(el) {
		var origParent = el.data('origParent');
		var origNext = el.data('origNext');
		if (origParent) {
			if (origNext && origNext.parentNode === origParent) {
				origParent.insertBefore(el[0], origNext);
			} else {
				origParent.appendChild(el[0]);
			}
		}
		// make sure the restored location is visible
		el.parents(options.childTag+'.'+options.collapseClass).each(function(i,p) {
			if ($.contains(list[0], p)) toggleCollapse($(p));
		});
	}

	var typeBuffer = '';
	var typeTimer = null;
	function typeAhead(el, ch) {
		clearTimeout(typeTimer);
		typeBuffer += ch.toLowerCase();
		typeTimer = setTimeout(function() { typeBuffer = ''; }, 500);
		var items = visibleItems();
		var n = items.length;
		var cur = items.index(el);
		// a single char searches from the next item; a longer string refines the current match
		var from = (typeBuffer.length == 1) ? cur+1 : cur;
		for (var i=0; i<n; i++) {
			var it = items.eq((from + i + n) % n);
			if (getItemName(it).toLowerCase().indexOf(typeBuffer) === 0) {
				setActive(it);
				return;
			}
		}
	}

	// keys pressed while focus is on a control inside an item (edit box, links)
	function handleInnerKey(event, target) {
		var li = target.closest(options.childTag);
		if (li.length == 0 || !$.contains(list[0], li[0])) return;
		if (target.is("input.editname")) {
			if (event.key == 'Escape') {
				// cancel the edit
				target.val(target.attr("data-initial"));
				li.focus();
				event.preventDefault();
			} else if (event.key == 'Enter') {
				// commit the edit (done by the blur handler)
				li.focus();
				event.preventDefault();
			}
		} else if (event.key == 'Escape') {
			li.focus();
			event.preventDefault();
		}
	}

	function handleKey(event) {
		var el = $(event.target);

		if (el[0].nodeName != options.childTag) {
			handleInnerKey(event, el);
			return;
		}
		if (el.children("div").children('.'+options.handleClass).length == 0) return;
		if (event.altKey || event.ctrlKey || event.metaKey) return;

		if (el.hasClass('drag')) {
			if (options.lock == 'class' && el.hasClass(options.lockClass)) return;
			var madechg = handleMoveKey(event, el);
			if (madechg && !haschanged) {
				haschanged = true;
				options.onFirstChange(el);
			}
			// DOM moves can drop focus; restore it
			el.focus();
		} else {
			handleNavKey(event, el);
		}
	}

	// keys while an item is picked up for moving.  Returns true if the item moved
	function handleMoveKey(event, el) {
		var madechg = false;
		var parentli = el.parent().closest(options.childTag);
		if (!$.contains(list[0], parentli[0])) parentli = $();
		// in a nochildren list, items can't move up to the top level, so allow
		// jumping directly between sibling groups instead
		var cantleave = el.parent().parent().closest(options.parentTag).hasClass('nochildren');

		if (event.key == 'ArrowDown') {
			if (el.next(options.childTag).length) {
				el.insertAfter(el.next(options.childTag));
				announce(_('Item moved to position ') + (el.index()+1));
				madechg = true;
			} else if (cantleave && parentli.next(options.childTag).find(options.parentTag).length) {
				el.prependTo(parentli.next(options.childTag).find(options.parentTag).first());
				announce(_('Item moved into next group, position ') + (el.index()+1));
				madechg = true;
			}
			event.preventDefault();
		} else if (event.key == 'ArrowUp') {
			if (el.prev(options.childTag).length) {
				el.insertBefore(el.prev(options.childTag));
				announce(_('Item moved to position ') + (el.index()+1));
				madechg = true;
			} else if (cantleave && parentli.prev(options.childTag).find(options.parentTag).length) {
				el.appendTo(parentli.prev(options.childTag).find(options.parentTag).first());
				announce(_('Item moved into previous group, position ') + (el.index()+1));
				madechg = true;
			}
			event.preventDefault();
		} else if (event.key == 'ArrowLeft') {
			if (parentli.length && !cantleave) {
				el.insertAfter(parentli);
				announce(_('Item moved to parent list position ') + (el.index()+1));
				madechg = true;
			}
			event.preventDefault();
		} else if (event.key == 'ArrowRight') {
			var prev = el.prev(options.childTag);
			if (prev.length && prev.children(options.parentTag).length) {
				if (prev.hasClass(options.collapseClass)) {
					toggleCollapse(prev);
				}
				el.appendTo(prev.children(options.parentTag));
				announce(_('Item moved into child list position ') + (el.index()+1));
				madechg = true;
			}
			event.preventDefault();
		} else if (event.key == ' ') {
			setDrag(el, false);
			announce(_('Item Dropped'));
			event.preventDefault();
		} else if (event.key == 'Escape') {
			cancelMove(el);
			setDrag(el, false);
			announce(_('Move cancelled'));
			event.preventDefault();
		} else if (event.key == 'Tab') {
			setDrag(el, false);
			announce(_('Item Dropped'));
		}
		return madechg;
	}

	// keys for navigating the tree
	function handleNavKey(event, el) {
		var items, idx;
		if (event.key == 'ArrowDown') {
			items = visibleItems();
			idx = items.index(el);
			if (idx > -1 && idx < items.length - 1) setActive(items.eq(idx+1));
			event.preventDefault();
		} else if (event.key == 'ArrowUp') {
			items = visibleItems();
			idx = items.index(el);
			if (idx > 0) setActive(items.eq(idx-1));
			event.preventDefault();
		} else if (event.key == 'Home') {
			setActive(visibleItems().first());
			event.preventDefault();
		} else if (event.key == 'End') {
			setActive(visibleItems().last());
			event.preventDefault();
		} else if (event.key == 'ArrowLeft') {
			if (el.children(options.parentTag).length && !el.hasClass(options.collapseClass)) {
				// left arrow on expanded branch; collapse it
				toggleCollapse(el);
			} else {
				var parentli = el.parent().closest(options.childTag);
				if (parentli.length && $.contains(list[0], parentli[0])) {
					setActive(parentli);
				}
			}
			event.preventDefault();
		} else if (event.key == 'ArrowRight') {
			if (el.hasClass(options.collapseClass)) {
				// right arrow on collapsed branch; expand it
				toggleCollapse(el);
			} else {
				// right arrow on expanded branch; move to first child, if any
				setActive(el.children(options.parentTag).children(options.childTag).first());
			}
			event.preventDefault();
		} else if (event.key == '*') {
			// expand all sibling branches
			el.parent().children(options.childTag+'.'+options.collapseClass).each(function(i,sib) {
				toggleCollapse($(sib));
			});
			event.preventDefault();
		} else if (event.key == ' ') {
			if (!(options.lock == 'class' && el.hasClass(options.lockClass))) {
				setDrag(el, true);
				announce(_('Item Selected') + ' ' + getItemName(el));
			}
			event.preventDefault();
		} else if (event.key == 'Enter' || event.key == 'F2') {
			var inp = el.children("div").children("input.editname");
			if (inp.length) {
				inp.focus();
				event.preventDefault();
			}
		} else if (event.key.length == 1 && event.key != ' ') {
			typeAhead(el, event.key);
			event.preventDefault();
		}
	}

	function stop(event) {
		event.stopPropagation();
		event.preventDefault();
		return false;
	};

	function getDepth(el, add) {
		var counter = (add) ? 1 : 0;
		while (el[0] != list[0]) {
			if (el[0].nodeName == options.parentTag) counter += 1;
			el = el.parent();
		}
		return counter;
	};

	function movement(event) {
		var dir, over, check, items;
		var dest, move, prev, prevParent;
		var abort = false;
		var el = event.data.el;
		if (event.originalEvent.touches) {
			var touch = event.originalEvent.changedTouches[0] || event.originalEvent.touches[0];
			event.pageX = touch.pageX;
			event.pageY = touch.pageY;
			event.target = document.elementFromPoint(touch.clientX, touch.clientY);
		}
		if (options.ghost && moved) { // Position the ghost
			ghost.css({
				'position': 'absolute',
				'visibility': 'visible',
				'top': event.pageY+'px',
				'left': (event.pageX-20)+'px'
			});
		}
		over = event.target;
		while (over.nodeName != options.childTag && over != list[0]) {
			over = over.parentNode;
		}
		if (over == list[0]) return;
		if (event[options.expandKey] && over != el && over.hasClass(options.collapseClass)) {
			check = $(over).children(options.parentTag);
			over.removeClass(options.collapseClass);
			check.css('display', 'block');
		}
		// Check if it's actually inline with a child element of the event firer
		orig = over;
		if (el != over) {
			items = $(over).find(options.childTag);
			items.each(function(index,item) {
				if (event.pageY > $(item).offset().top && item.offsetHeight > 0) over = item;
			});
		}
		// Make sure we end up with a childTag element
		if (over.nodeName != options.childTag) return;

		// store the previous parent 'ol' to remove it if a move makes it empty
		prevParent = el.parent();
		dir = (event.pageY < el.offset().top) ? 'up' : 'down';
		move = 'before';
		dest = el;

		if (el[0] != over) {
			check = over;
			while (check != null && check != el[0]) {
				check = check.parentNode;
			} // Make sure we're not trying to move something below itself
			if (check == el[0]) return;
			if (dir == 'up') {
				move = 'before'; dest = $(over);
			} else {
				sub = $(over).find(options.childTag).first();
				if (sub && sub.height() > 0) {
					move = 'before'; dest = sub;
				} else {
					move = 'after'; dest = $(over);
				}
			}
		}
		// Check if we're trying to go deeper -->>
		prev = (move == 'before') ? dest.prev() : dest;
		if (prev.length > 0) {
			move = 'after';
			dest = prev;
			check = $(dest).children(options.parentTag).filter(':visible');
			while (check.length>0 && event.pageX > check.offset().left && check.height() > 0 && check.children(options.childTag).length > 0) {
				dest = check.children(options.childTag).last();
				check = dest.children(options.parentTag);
			}
			if (check.children(options.childTag).length==0 && dest[0]!=el[0] && event.pageX > dest.offset().left+options.childStep && dest[0].tagName == 'LI' && !dest.hasClass(options.collapseClass) && dest[0].className.match(/blockli/)) {
				//document.getElementById("submitnotice").innerHTML = dest.parentNode.tagName + ',' + dest.parentNode.parentNode.tagName;
				move = 'inside';
			} 
		}
		last = dest.parent().children().last();

		while (((move == 'after' && last[0] == dest[0]) || last[0] == el[0]) && dest.parent() != list && event.pageX < dest.offset().left) {
			move = 'after';
			dest = dest.parent().parent();
			last = dest.parent().children(options.childTag).last();
		}
		abort = false;
		if (move != '') {
			abort += (dest == el);
			abort += (move == 'after' && dest.next() == el);
			abort += (move == 'before' && dest.prev() == el);
			abort += (options.lock == 'depth' && el.depth != getDepth(dest, (move == 'inside')));
			abort += (options.lock == 'parent' && (move == 'inside' || dest.parent() != el.parent()));
			//abort += (move=='inside' && dest.parentNode.className != "blockli");
			abort += (!$.contains(list[0],dest[0]));
			abort += (move != 'inside' && dest.parent().hasClass('nochildren'));
			abort += (dest.height() == 0);
			sub = $(over).children(options.parentTag);
			sub = (sub.length>0) ? sub.offset().top : 0;
			sub = (sub > 0) ? sub-$(over).offset().top : over.offsetHeight;
			abort += (event.pageY < (sub-el.height())+$(over).offset().top);
			
			if (!abort) {
				if (move == 'inside') {
					if ($(dest).children(options.parentTag).length > 0) {
						dest = $(dest).children(options.parentTag);
					} else {
					    var newsub = $(document.createElement(options.parentTag)).addClass('qview');
					    dest.append(newsub);
					    dest = newsub;
					}
				}
				if (move =='inside') {
					$(dest).append(el);
				} else if (move == 'after') {
					$(el).insertAfter(dest);
				} else if (move == 'before') {
					$(el).insertBefore(dest);
				}

				moved = true;
				//if (prevParent.children().length==0) prevParent.remove();
				if (!haschanged) {
					haschanged = true;
					options.onFirstChange(el);
				}
			}
		}
		event.stopPropagation();
		event.preventDefault();
	};

	function detach() {
		list.off('mousedown.start touchstart.start');
		if (options.collapse) list.off('click.collapse touchend.collapse');
	};

	function serialize(listEl) {
		var serial = [];
		var kids;
		if (!listEl) listEl = list;
		$(listEl).children().each(function(i,node) {
			kids = $(node).children(options.parentTag);
			serial[i] = {
				id: node.id,
				children: (kids) ? serialize(kids) : []
			};
		}.bind(this));
		return serial;
	};

	function end(event) {
		var el = event.data.el;
		if (options.ghost) ghost.remove();
		list.off('mousemove.movement touchmove.movement');
		$(document).off('mouseup.end');
		list.off('mousedown.end touchstart.end touchend.end');
		list.on('mousedown.start touchstart.start', start);
		options.onComplete(el);
		list.removeClass('dragactive');
		if (window.ie) $(document.body).off('drag.stop').off('selectstart.stop');
		if (!moved) {
			$(el).attr("tabindex","0").focus();
		}
		
	};

	return {
		get haschanged() {return haschanged;},
		set haschanged(val) {haschanged = val;},
		fireEvent: function(eventName, args) { options[eventName](args);},
		serialize: serialize
	}
};

var sortIt;
$(function() {
	sortIt = Nested('qviewtree', {
		collapse: true,
		onStart: function(el) {
			$(el).addClass('drag');
		},
		onComplete: function(el) {
			$(el).removeClass('drag');
		},
		onFirstChange: function(el) {
			document.getElementById('recchg').disabled = false;
			setlinksdisp("none");
			//TODO: window.onbeforeunload = function() {return unsavedmsg;}
			document.getElementById("submitnotice").innerHTML = "";
		}
	});
});

function toSimpleJSON(a) {
	var out = '[';
	for (var i=0;i<a.length;i++) {
		if (i>0) { out += ',';}
		out += a[i].id
		if (a[i].children.length>0) {
			out += ':'+toSimpleJSON(a[i].children);
		}
	}
	out += ']';
	return out;
}

function submitChanges(format,which) {
	if (format === 'json') {
		var params = {
			checkhash: itemorderhash,
			order: JSON.stringify(sortIt.serialize())
		};
		var url = AHAHsaveurl;
		var els = document.getElementsByTagName("input");
	  for (var i=0; i<els.length; i++) {
		  if ((els[i].type=="hidden" || els[i].className=="editname") && els[i].value!="" &&
			(which === 'all' || els[i].hasAttribute('data-initial'))
		  ) {
		  	 params[els[i].id.substring(5)] = els[i].value;
		  } else if (els[i].type=="text" && els[i].className=="outcome") {
				params[els[i].id] = els[i].value;
		  }
	  }
	} else {
	  var params = 'checkhash='+itemorderhash+'&order='+toSimpleJSON(sortIt.serialize());
	  var url = AHAHsaveurl;
	  var els = document.getElementsByTagName("input");
	  for (var i=0; i<els.length; i++) {
		  if ((els[i].type=="hidden" || els[i].className=="editname") && els[i].value!="") {
		  	  params += '&'+els[i].id.substring(5) + '=' + encodeURIComponent(els[i].value);
		  } else if (els[i].type=="text" && els[i].className=="outcome") {
			  params += '&'+els[i].id + '=' + encodeURIComponent(els[i].value);
		  }
	  }
	}

  var target = "submitnotice";
  //document.getElementById(target).innerHTML = url;
  //return;

  document.getElementById(target).innerHTML = ' Saving Changes... ';
  jQuery.ajax({
		type: "POST",
		url: url,
		data: params
	})
	.done(function(data) {
		if (data.charAt(0)=='1') {
			var p = data.indexOf(':');
			itemorderhash = data.substring(2,p);
			document.getElementById(target).innerHTML='';
			document.getElementById('recchg').disabled = true;
			window.onbeforeunload = null;
			setlinksdisp("");
			document.getElementById("qviewtree").innerHTML = data.substring(p+1);
			addsortmarkup("qviewtree");
			$("#qviewtree").removeClass("treefocus").children("li").first().attr("tabindex","0");
			sortIt.haschanged = false;
		} else if (data.charAt(0)=='2') {
			document.getElementById('recchg').disabled = true;
			window.onbeforeunload = null;
			document.getElementById(target).innerHTML=_("Saved");
			setlinksdisp("");
			$("#qviewtree").find("li").attr("tabindex","-1");
			$("#qviewtree").removeClass("treefocus").children("li").first().attr("tabindex","0");
			sortIt.haschanged = false;
	  } else {
			document.getElementById(target).innerHTML=data.substring(2);
		}
	})
	.fail(function(xhr, status, errorThrown) {
	  document.getElementById(target).textContent=" Couldn't save changes: "+
			status + ", " +req.statusText+
			", Error: "+errorThrown
	});
}

function quickviewexpandAll() {
	jQuery("#qviewtree li.blockli.nCollapse .treehandle").text("-");
	jQuery("#qviewtree li.blockli.nCollapse").attr("aria-expanded", true)
		.removeClass("nCollapse").children("ul").show();
}
function quickviewcollapseAll() {
	jQuery("#qviewtree li.blockli:not(.nCollapse) .treehandle").text("+");
	jQuery("#qviewtree li.blockli:not(.nCollapse)").attr("aria-expanded", false)
		.addClass("nCollapse").children("ul").hide();
	ensureTreeTabStop("#qviewtree");
}

// Make sure the tree has exactly one visible item with tabindex=0, e.g. after
// collapsing a branch that contained it.  Moves focus too if it was in a hidden item.
function ensureTreeTabStop(list) {
	list = $(list);
	var cur = list.find('li[tabindex="0"]').first();
	if (cur.length && cur.is(':visible')) {
		list.find('li[tabindex="0"]').not(cur).attr("tabindex","-1");
		return;
	}
	var target = cur.length ? cur.parents('li').filter(function() {
		return $.contains(list[0], this) && $(this).is(':visible');
	}).first() : $();
	if (target.length == 0) {
		target = list.find('li').filter(':visible').first();
	}
	var hadfocus = cur.length && cur[0].contains(document.activeElement);
	list.find('li').attr("tabindex","-1");
	target.attr("tabindex","0");
	if (hadfocus) target.focus();
}

function setlinksdisp(disp) {
	/*var el = document.getElementsByTagName("span");
	for (var i=0; i<el.length; i++) {
		if (el[i].className=='links') {
			el[i].style.display = disp;
		}
	}
	*/
	if (disp == "none" && hidelinksonchange) {
		$(".links a").addClass("hidden");
	} else {
		$(".links, .links a").removeClass("hidden");
	}
}

function editinplace(el) {
	if (typeof el == 'string') {
		el = document.getElementById(el);
	} else if (el.tagName == 'A') {
		el = el.previousElementSibling.getElementsByTagName('span')[0];
	}
	var inputh = document.getElementById('input'+el.id);
	if (inputh==null) {
		var inputh = document.createElement("input");
		inputh.id = 'input'+el.id;
		inputh.type = "hidden";
		el.parentNode.insertBefore(inputh,el);
		var inputt  = document.createElement("input");
		inputt.id = 'inputt'+el.id;
		inputt.type = "text";
		inputt.size = 60;
		inputt.onclick = function(e) { e.stopPropagation(); };
		inputt.onblur = editinplaceun;
		el.parentNode.insertBefore(inputt,el);
	} else {
		inputt = document.getElementById('inputt'+el.id);
		inputt.style.display = "inline";
	}
	inputt.value = el.innerHTML;
	el.style.display = "none";
	inputt.focus();
}

function editinplaceun() {
	var el = document.getElementById(this.id.substring(6));
	var input =  document.getElementById('input'+this.id.substring(6));
	if (el.innerHTML != this.value) {
		el.innerHTML = this.value;
		//input.parentNode.removeChild(input);
		input.value = this.value;
		document.getElementById('recchg').disabled = false;
		setlinksdisp("none");
		window.onbeforeunload = function() {return unsavedmsg;}
	}

	el.style.display = 'inline';
	this.style.display = "none";
}

function addsortmarkup(baseid) {
	let base = $("#"+baseid);
	base.find("li").attr("role", "treeitem").attr("tabindex", "-1").each(function(i,el) {
		if ($(el).children(".tree-content").length == 0) {
			$(el).children(":not(ul)").wrapAll('<div class="tree-content"></div>');
		}
	});
	base.find("ul").attr("role", "group");
	base.find("li.blockli").each(function(i,el) {
		$(el).attr("aria-expanded", !$(el).hasClass("nCollapse"));
	});
	base.find("li.blockli").each(function(i,el) {
		let bid = el.id;
		// if children ul doesn't have id, add markup
		if (!$(el).children("ul").attr("id")) {
			$(el).children("ul").attr("id", "sub"+bid);
			$(el).children("div").children(".icon").before('<span class=treehandle>'+($(el).hasClass("nCollapse") ? '+' : '-')+'</span>');
		}
	});
	base.find(".icon:not(.hashandle)").each(function(i,el) {
		let lid = $(el).closest("li").attr("id");
		//$(el).append('<span class="sr-only" id="handle'+lid+'">'+_('Handle')+'</span>');
		$(el).addClass("hashandle");
		let next = el.nextElementSibling;
		if (next.nodeName !== 'INPUT' && !$(el).closest("li").hasClass("locked")) {
			let refel;
			if (!next.hasAttribute("id")) {
				refel = $(next).find("span[id]")[0];
			} else {
				refel = next;
			}
			if ((!caneditallnames && !$(refel).hasClass("canedit")) || $(refel).hasClass("noedit")) {
				return;
			}
			$(next).addClass("namewrap");
			$(refel).addClass("item-name").off('mousedown.nested').on('mousedown.nested', function(ev) {
				$("#qviewtree").addClass("treefocus").find("li").attr("tabindex","-1");
				$(this).closest("li").attr("tabindex","0");
				let id = 'input' + this.id;
				requestAnimationFrame(function() {
					document.getElementById(id).focus();
				});
			});
			let inp = $("<input/>", {
				type: "text",
				class: "editname",
				size: 50,
				id: "input"+refel.id,
				"aria-label": _('Item title'),
				value: refel.innerHTML
			}).on('focus', function(ev) {
				this.setAttribute("data-initial", this.value);
			}).on('blur', function(ev) {
				let refid = this.id.substr(5);
				if (this.value != this.getAttribute("data-initial")) {
					document.getElementById(refid).innerHTML = this.value;
					document.getElementById('recchg').disabled = false;
					setlinksdisp("none");
					window.onbeforeunload = function() {return unsavedmsg;}
				}
			});
			$(el).after(inp);
		}
	});
	base.find("li").off("focus.nested").on("focus.nested", function() {
		base.addClass("treefocus").find("li").attr("tabindex","-1");
		$(this).attr("tabindex","0");
	});
}

var newblockcnt = 0;
function addnewblock() {
    $("#qviewtree").prepend(
		'<li id=newblock'+newblockcnt+' class=blockli>' +
		 '<span class=icon>' +
		 '<img width=16 alt="'+_('block')+'" class=mida src="'+blockiconsrc+'"/></span> ' +
		 '<b><span id="NB'+newblockcnt+'">' + _("New Block") + '</span></b>' +
		 '<ul class=qview></ul></li>'
    );
	addsortmarkup('qviewtree');
	$("#qviewtree").find("li").attr("tabindex","-1");
	$("#newblock"+newblockcnt).attr("tabindex","0").focus();
	sortIt.fireEvent('onFirstChange', null);
	newblockcnt++;
}
