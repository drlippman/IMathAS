(function () {
	// scroll-padding-top keeps anchor targets clear of the sticky topbar, but it also
	// makes the browser think inputs *in* the topbar are hidden, so typing in one
	// scrolls the page on every keystroke. Suspended while the macro search has focus.
	var scrollPaddingSuspended = false;
	var updateScrollPadding = function () {};
	function suspendScrollPadding(suspend) {
		scrollPaddingSuspended = suspend;
		updateScrollPadding();
	}

	function initBackButton() {
		var btn = document.getElementById('help-back-btn');
		if (!btn) return;
		if (window.history.length > 1) {
			btn.style.display = '';
		}
	}

	window.helpGoBack = function () {
		if (window.history.length > 1) {
			window.history.back();
		}
	};

	function focusAnchorTarget(hash) {
		if (!hash || hash.charAt(0) !== '#') return;
		var id = decodeURIComponent(hash.slice(1));
		var target = document.getElementById(id);
		if (!target) return;
		if (!target.hasAttribute('tabindex')) {
			target.setAttribute('tabindex', '-1');
		}
		target.focus({ preventScroll: true });
	}

	function filterListItems(listRoot, query, statusEl) {
		if (!listRoot) return;
		var q = query.trim().toLowerCase();
		var items = listRoot.querySelectorAll('li');
		if (q === '') {
			for (var i = 0; i < items.length; i++) {
				items[i].style.display = '';
			}
			if (statusEl) statusEl.textContent = '';
			return;
		}
		var matchCount = 0;
		// Evaluate bottom-up so parent <li> stays visible if any child <li> matches
		for (var i = items.length - 1; i >= 0; i--) {
			var li = items[i];
			var ownLink = li.querySelector(':scope > a');
			var ownText = ownLink ? ownLink.textContent.toLowerCase() : li.textContent.toLowerCase();
			var ownMatch = ownText.indexOf(q) !== -1;
			var hasVisibleChild = false;
			var subUl = li.querySelector(':scope > ul');
			if (subUl) {
				var childLis = subUl.querySelectorAll(':scope > li');
				for (var j = 0; j < childLis.length; j++) {
					if (childLis[j].style.display !== 'none') {
						hasVisibleChild = true;
						break;
					}
				}
			}
			if (ownMatch) matchCount++;
			li.style.display = (ownMatch || hasVisibleChild) ? '' : 'none';
		}
		if (statusEl) {
			statusEl.textContent = matchCount === 0
				? 'No matching items'
				: matchCount + (matchCount === 1 ? ' matching item' : ' matching items');
		}
	}

	function bindDebouncedFilter(inputEl, listRoot, statusEl) {
		if (!inputEl || !listRoot) return;
		var timer = null;
		inputEl.addEventListener('input', function () {
			filterListItems(listRoot, inputEl.value, null);
			if (statusEl) {
				clearTimeout(timer);
				timer = setTimeout(function () {
					filterListItems(listRoot, inputEl.value, statusEl);
				}, 250);
			}
		});
	}

	function initTocDrawer() {
		var toggle = document.getElementById('help-toc-toggle');
		var drawer = document.getElementById('help-toc-drawer');
		if (!toggle || !drawer) return;

		var topbar = document.getElementById('help-topbar');
		var filterInput = document.getElementById('help-toc-filter');

		function setOpen(open, restoreFocus) {
			if (open && topbar && window.innerWidth < 960) {
				drawer.style.top = (topbar.getBoundingClientRect().bottom + 4) + 'px';
			} else if (!open) {
				drawer.style.top = '';
			}
			drawer.classList.toggle('open', open);
			toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
			if (open && filterInput && window.innerWidth < 960) {
				filterInput.focus();
			} else if (!open && restoreFocus) {
				toggle.focus();
			}
		}

		toggle.addEventListener('click', function (e) {
			e.stopPropagation();
			setOpen(!drawer.classList.contains('open'), false);
		});

		drawer.addEventListener('click', function (e) {
			var link = e.target && e.target.closest ? e.target.closest('a') : null;
			if (link) {
				setOpen(false, false);
				if (link.getAttribute('href') && link.getAttribute('href').charAt(0) === '#') {
					setTimeout(function () { focusAnchorTarget(link.getAttribute('href')); }, 0);
				}
			}
		});

		document.addEventListener('click', function (e) {
			if (drawer.classList.contains('open') && !drawer.contains(e.target) && !toggle.contains(e.target)) {
				setOpen(false, false);
			}
		});

		document.addEventListener('keydown', function (e) {
			if (e.key === 'Escape' && drawer.classList.contains('open')) {
				setOpen(false, true);
			}
		});

		var tocList = drawer.querySelector('.help-toc-list');
		var tocStatus = document.getElementById('help-toc-status');
		bindDebouncedFilter(filterInput, tocList, tocStatus);
	}

	function initAnchorFocus() {
		// Ensure Top link, skip link, and inline TOC links move keyboard focus to target
		document.addEventListener('click', function (e) {
			var link = e.target && e.target.closest ? e.target.closest('a[href^="#"]') : null;
			if (!link) return;
			var href = link.getAttribute('href');
			if (href && href.length > 1) {
				setTimeout(function () { focusAnchorTarget(href); }, 0);
			}
		});
	}

	function initDetailsToggle() {
		var btn = document.getElementById('help-details-toggle');
		if (!btn) return;
		var details = Array.prototype.slice.call(document.querySelectorAll('main details'));
		if (details.length === 0) return;

		function updateState() {
			var allOpen = true;
			for (var i = 0; i < details.length; i++) {
				if (!details[i].open) {
					allOpen = false;
					break;
				}
			}
			btn.innerHTML = allOpen
				? '<span aria-hidden="true">&#9662;</span> Hide examples'
				: '<span aria-hidden="true">&#9656;</span> Show examples';
			btn.setAttribute('aria-pressed', allOpen ? 'true' : 'false');
		}

		btn.style.display = '';
		updateState();

		btn.addEventListener('click', function () {
			var shouldOpen = btn.getAttribute('aria-pressed') !== 'true';
			for (var i = 0; i < details.length; i++) {
				details[i].open = shouldOpen;
			}
			updateState();
		});

		for (var i = 0; i < details.length; i++) {
			details[i].addEventListener('toggle', updateState);
		}
	}

	function initLibFilter() {
		var filterInput = document.getElementById('libhelp-filter');
		var libList = document.getElementById('libhelp-list');
		var libStatus = document.getElementById('libhelp-status');
		bindDebouncedFilter(filterInput, libList, libStatus);
	}

	// Extract macro names from a core macro label like "rand(min,max)" or
	// "sin(t), cos(t)" or "polymakepretty and polymakeprettydisp".
	// Keep in sync with coreNamesFromLabel() in assess2/vue-src/buildmacroindex.php
	function macroNamesFromLabel(label) {
		var names = [];
		var re = /([A-Za-z_]\w*)\s*\(/g;
		var m;
		while ((m = re.exec(label)) !== null) {
			if (names.indexOf(m[1]) === -1) names.push(m[1]);
		}
		if (names.length > 0) return names;
		var parts = label.split(/\s*(?:,|\band\b|\bor\b)\s*/);
		for (var i = 0; i < parts.length; i++) {
			if (!/^[A-Za-z_]\w*$/.test(parts[i])) return [];
			names.push(parts[i]);
		}
		return names.length > 1 ? names : [];
	}

	// Anchors added dynamically didn't exist when the browser tried to scroll to the
	// hash, so scroll now and keep aligned through load and immediate post-load resize
	// (e.g. a window.open popup settling its viewport width/chrome) until user input.
	function realignHashOnLoad(hashId) {
		jumpToAnchor(hashId);
		var inputEvents = ['wheel', 'touchstart', 'pointerdown', 'keydown'];
		var settleTimer = null;
		var realign = function () {
			var target = document.getElementById(hashId);
			if (target) {
				updateScrollPadding();
				target.scrollIntoView({ block: 'start' });
			}
		};
		var cleanup = function () {
			clearTimeout(settleTimer);
			window.removeEventListener('resize', realign);
			if (window.visualViewport) {
				window.visualViewport.removeEventListener('resize', realign);
			}
			window.removeEventListener('load', onLoad);
			for (var k = 0; k < inputEvents.length; k++) {
				window.removeEventListener(inputEvents[k], cleanup);
			}
		};
		var onLoad = function () {
			realign();
			settleTimer = setTimeout(cleanup, 500);
		};
		window.addEventListener('resize', realign);
		if (window.visualViewport) {
			window.visualViewport.addEventListener('resize', realign);
		}
		for (var k = 0; k < inputEvents.length; k++) {
			window.addEventListener(inputEvents[k], cleanup, { passive: true, once: true });
		}
		if (document.readyState === 'complete') {
			onLoad();
		} else {
			window.addEventListener('load', onLoad, { once: true });
		}
	}

	// Give each top-level core macro <li> an anchor id="fn-NAME" so it can be linked to.
	function initCoreMacroAnchors() {
		var wrap = document.getElementById('help-macro-search');
		if (!wrap || wrap.getAttribute('data-page') !== 'core') return;
		var main = document.getElementById('help-main-content');
		if (!main) return;
		var lis = main.querySelectorAll('li');
		for (var i = 0; i < lis.length; i++) {
			var li = lis[i];
			if (li.parentNode.closest('li')) continue;
			var first = li.firstElementChild;
			if (!first || first.tagName !== 'STRONG') continue;
			// skip if text precedes the <strong>
			var pre = li.firstChild;
			if (pre !== first && pre.nodeType === 3 && pre.nodeValue.trim() !== '') continue;
			var names = macroNamesFromLabel(first.textContent.replace(/\s+/g, ' ').trim());
			for (var j = 0; j < names.length; j++) {
				var id = 'fn-' + names[j];
				if (document.getElementById(id)) continue;
				if (!li.id) {
					li.id = id;
				} else {
					var span = document.createElement('span');
					span.id = id;
					li.insertBefore(span, li.firstChild);
				}
			}
		}
		if (location.hash.indexOf('#fn-') === 0) {
			realignHashOnLoad(decodeURIComponent(location.hash.slice(1)));
		}
	}

	// Extract variable names from a questiontypes.html <dt> label like
	// "$answer = ...", "$questions (or $choices) = ...", "$answerbox[partnum] (In Question Text)",
	// "data-stem (In Question Text)", or "[SAB#] (In Detailed Solution)".
	// Keep in sync with qtypeVarsFromLabel() in assess2/vue-src/buildmacroindex.php
	function qtypeVarsFromLabel(label) {
		var m = label.match(/^(\$[A-Za-z_]\w*)(?:\[[^\]]*\])?(?:\s*\(\s*or\s+(\$[A-Za-z_]\w*)\s*\))?(?:\s*=|\s*\(|\s*$)/);
		if (m) {
			var vars = [m[1]];
			if (m[2] && m[2] !== m[1]) vars.push(m[2]);
			return vars;
		}
		m = label.match(/^([A-Za-z][A-Za-z0-9_-]*)\s*\(In\b/i);
		if (m) return [m[1]];
		m = label.match(/^(\[[A-Za-z0-9#_-]+\])(?:\s*\(|\s*$)/);
		if (m) return [m[1]];
		return [];
	}

	// Keep in sync with qtypeAnchorId() in assess2/vue-src/buildmacroindex.php
	function qtypeAnchorId(qtypeId, varName) {
		return 'qt-' + qtypeId + '-' + varName.replace(/[^A-Za-z0-9_-]+/g, '');
	}

	// Give each question type variable <dt> an anchor id="qt-QTYPE-VAR" so it can be linked to.
	function initQuestionTypeAnchors() {
		var wrap = document.getElementById('help-macro-search');
		if (!wrap || wrap.getAttribute('data-page') !== 'qtypes') return;
		var main = document.getElementById('help-main-content');
		if (!main) return;
		var nodes = main.querySelectorAll('h3[id], dt');
		var curQtypeId = '';
		for (var i = 0; i < nodes.length; i++) {
			var node = nodes[i];
			if (node.tagName === 'H3') {
				curQtypeId = node.id;
				continue;
			}
			if (!curQtypeId) continue;
			var next = node.nextElementSibling;
			if (!next || next.tagName !== 'DD') continue;
			var vars = qtypeVarsFromLabel(node.textContent.replace(/\s+/g, ' ').trim());
			for (var j = 0; j < vars.length; j++) {
				var id = qtypeAnchorId(curQtypeId, vars[j]);
				if (document.getElementById(id)) continue;
				if (!node.id) {
					node.id = id;
				} else {
					var span = document.createElement('span');
					span.id = id;
					node.insertBefore(span, node.firstChild);
				}
			}
		}
		if (location.hash.indexOf('#qt-') === 0) {
			realignHashOnLoad(decodeURIComponent(location.hash.slice(1)));
		}
	}

	function jumpToAnchor(id) {
		var el = document.getElementById(id);
		if (!el) return false;
		// open any collapsed <details> containing the target
		for (var p = el.parentNode; p && p !== document.body; p = p.parentNode) {
			if (p.tagName === 'DETAILS' && !p.open) p.open = true;
		}
		if (location.hash !== '#' + id) {
			history.pushState(null, '', '#' + id);
		}
		updateScrollPadding(); // re-measure the topbar; its height may have changed
		el.scrollIntoView({ block: 'start' });
		focusAnchorTarget('#' + id);
		var hl = (el.tagName === 'SPAN' && (el.parentNode.tagName === 'LI' || el.parentNode.tagName === 'DT')) ? el.parentNode : el;
		hl.classList.remove('help-macro-hit');
		void hl.offsetWidth; // restart animation
		hl.classList.add('help-macro-hit');
		return true;
	}

	function initMacroSearch() {
		var wrap = document.getElementById('help-macro-search');
		if (!wrap) return;
		var input = document.getElementById('help-macro-search-input');
		var list = document.getElementById('help-macro-search-list');
		var status = document.getElementById('help-macro-search-status');
		var base = wrap.getAttribute('data-base') || '';
		var page = wrap.getAttribute('data-page') || '';
		var MAX_RESULTS = 30;
		var index = null;
		var loading = false;
		var results = [];
		var active = -1;
		var statusTimer = null;

		function loadIndex() {
			if (index || loading) return;
			loading = true;
			fetch(wrap.getAttribute('data-index'))
				.then(function (r) { return r.json(); })
				.then(function (data) {
					index = data;
					for (var i = 0; i < index.length; i++) {
						var item = index[i];
						item.nl = item.n.toLowerCase();
						item.nv = item.nl.charAt(0) === '$' ? item.nl.slice(1) : item.nl;
						var src = item.q ? item.q : (item.l === '' ? 'core' : (item.a === '' ? 'library' : item.l));
						item.sl = src.toLowerCase();
					}
					if (input.value.trim() !== '') update();
				})
				.catch(function () { loading = false; });
		}

		function srcRank(e) {
			if (e.q) return 1;
			return e.l === '' ? 0 : 2;
		}

		function matchName(e, term) {
			if (term.charAt(0) === '$') {
				var p = e.nl.indexOf(term);
				if (p === -1) return null;
				return {
					score: (e.nl === term) ? 0 : (p === 0 ? 1 : 2),
					relPos: p,
					pos: p,
					len: term.length
				};
			}
			var rp = e.nv.indexOf(term);
			if (rp === -1) return null;
			return {
				score: (e.nv === term) ? 0 : (rp === 0 ? 1 : 2),
				relPos: rp,
				pos: rp + (e.nl.charAt(0) === '$' ? 1 : 0),
				len: term.length
			};
		}

		function search(q) {
			var tokens = q.split(/\s+/);
			var out = [];
			if (tokens.length === 1) {
				for (var i = 0; i < index.length; i++) {
					var e = index[i];
					var nm = matchName(e, tokens[0]);
					if (!nm) continue;
					out.push({
						e: e,
						score: nm.score,
						pos: nm.relPos,
						hlPos: nm.pos,
						hlLen: nm.len,
						srcPos: -1,
						srcLen: 0
					});
				}
			} else {
				for (var i = 0; i < index.length; i++) {
					var e = index[i];
					var ok = true;
					var bestNm = null;
					var srcPos = -1;
					var srcLen = 0;
					var srcFromOnly = false;
					for (var t = 0; t < tokens.length; t++) {
						var tok = tokens[t];
						var nm = matchName(e, tok);
						var sp = e.sl.indexOf(tok);
						if (!nm && sp === -1) {
							ok = false;
							break;
						}
						if (nm && (!bestNm || nm.score < bestNm.score || (sp === -1 && bestNm.both))) {
							bestNm = {
								score: nm.score,
								relPos: nm.relPos,
								pos: nm.pos,
								len: nm.len,
								both: sp !== -1
							};
						}
						if (sp !== -1 && (srcPos === -1 || (!nm && !srcFromOnly))) {
							srcPos = sp;
							srcLen = tok.length;
							srcFromOnly = !nm;
						}
					}
					if (!ok) continue;
					out.push({
						e: e,
						score: bestNm ? bestNm.score : 3,
						pos: bestNm ? bestNm.relPos : 0,
						hlPos: bestNm ? bestNm.pos : -1,
						hlLen: bestNm ? bestNm.len : 0,
						srcPos: srcPos,
						srcLen: srcLen
					});
				}
			}
			out.sort(function (a, b) {
				return (a.score - b.score) ||
					(a.pos - b.pos) ||
					(srcRank(a.e) - srcRank(b.e)) ||
					(a.e.nv.length - b.e.nv.length) ||
					(a.e.nl < b.e.nl ? -1 : a.e.nl > b.e.nl ? 1 : 0);
			});
			return out.slice(0, MAX_RESULTS);
		}

		var EDGE = 8; // min gap between the list and the viewport edge

		// Keep the list inside the visible area: shift it left if it would run off the
		// right edge, and cap its height to the space below the input.
		function position() {
			if (list.hidden) return;
			var vv = window.visualViewport;
			var vh = vv ? vv.height : window.innerHeight;
			// Use the topbar for horizontal bounds: it stops at the page scrollbar (or the
			// gutter reserved for it while scrolling is locked), which clientWidth may not
			var bar = document.getElementById('help-topbar');
			var barRect = bar ? bar.getBoundingClientRect() : { left: 0, right: document.documentElement.clientWidth };
			var minLeft = barRect.left + EDGE;
			var maxRight = barRect.right - EDGE;
			var wrapRect = wrap.getBoundingClientRect();
			var em = parseFloat(getComputedStyle(list).fontSize) || 16;
			var width = Math.min(30 * em, maxRight - minLeft);
			var left = Math.max(minLeft, Math.min(wrapRect.left, maxRight - width));
			list.style.width = width + 'px';
			list.style.left = (left - wrapRect.left) + 'px';
			var top = wrapRect.bottom + 4;
			list.style.maxHeight = Math.max(80, Math.min(vh * 0.6, vh - top - EDGE)) + 'px';
		}

		// Stop the page behind from scrolling while the list is open
		var lockedHtml = null;
		function lockPageScroll(lock) {
			var html = document.documentElement;
			if (lock && !lockedHtml) {
				var hasScrollbar = window.innerWidth > html.clientWidth;
				lockedHtml = { overflow: html.style.overflow, gutter: html.style.scrollbarGutter };
				html.style.overflow = 'hidden';
				if (hasScrollbar) html.style.scrollbarGutter = 'stable';
			} else if (!lock && lockedHtml) {
				html.style.overflow = lockedHtml.overflow;
				html.style.scrollbarGutter = lockedHtml.gutter;
				lockedHtml = null;
			}
		}

		function setOpen(open) {
			list.hidden = !open;
			input.setAttribute('aria-expanded', open ? 'true' : 'false');
			lockPageScroll(open);
			if (open) {
				position();
			} else {
				active = -1;
				input.removeAttribute('aria-activedescendant');
			}
		}

		// Scroll within the list only; scrollIntoView could also move the (locked) page
		function scrollOptionIntoView(opt) {
			var top = opt.offsetTop;
			var bottom = top + opt.offsetHeight;
			if (top < list.scrollTop) {
				list.scrollTop = top;
			} else if (bottom > list.scrollTop + list.clientHeight) {
				list.scrollTop = bottom - list.clientHeight;
			}
		}

		function setActive(i) {
			var opts = list.querySelectorAll('[role="option"]');
			if (active >= 0 && opts[active]) opts[active].setAttribute('aria-selected', 'false');
			active = i;
			if (active >= 0 && opts[active]) {
				opts[active].setAttribute('aria-selected', 'true');
				input.setAttribute('aria-activedescendant', opts[active].id);
				scrollOptionIntoView(opts[active]);
			} else {
				input.removeAttribute('aria-activedescendant');
			}
		}

		function appendHighlighted(parent, text, pos, len) {
			if (pos < 0) {
				parent.appendChild(document.createTextNode(text));
				return;
			}
			parent.appendChild(document.createTextNode(text.slice(0, pos)));
			var b = document.createElement('mark');
			b.textContent = text.slice(pos, pos + len);
			parent.appendChild(b);
			parent.appendChild(document.createTextNode(text.slice(pos + len)));
		}

		function render() {
			list.innerHTML = '';
			list.scrollTop = 0;
			for (var i = 0; i < results.length; i++) {
				var r = results[i];
				var e = r.e;
				var li = document.createElement('li');
				li.id = 'help-macro-opt-' + i;
				li.setAttribute('role', 'option');
				li.setAttribute('aria-selected', 'false');
				li.setAttribute('data-idx', i);
				var top = document.createElement('div');
				top.className = 'help-macro-opt-top';
				var name = document.createElement('span');
				name.className = 'help-macro-opt-name';
				appendHighlighted(name, e.n, r.hlPos, r.hlLen);
				top.appendChild(name);
				var src = document.createElement('span');
				var srcText;
				if (e.q) {
					src.className = 'help-macro-opt-src qtype';
					srcText = e.q;
				} else {
					src.className = 'help-macro-opt-src' + (e.l === '' ? ' core' : '');
					srcText = e.l === '' ? 'core' : (e.a === '' ? 'library' : e.l);
				}
				appendHighlighted(src, srcText, r.srcPos, r.srcLen);
				top.appendChild(src);
				li.appendChild(top);
				if (e.d) {
					var desc = document.createElement('div');
					desc.className = 'help-macro-opt-desc';
					desc.textContent = e.d;
					li.appendChild(desc);
				}
				list.appendChild(li);
			}
		}

		function announce(text) {
			clearTimeout(statusTimer);
			statusTimer = setTimeout(function () { status.textContent = text; }, 400);
		}

		function update() {
			var q = input.value.trim().toLowerCase();
			if (q === '') {
				results = [];
				setOpen(false);
				announce('');
				return;
			}
			if (!index) {
				loadIndex();
				return;
			}
			results = search(q);
			render();
			if (results.length === 0) {
				list.innerHTML = '<li class="help-macro-none" role="presentation">No matching macros or variables</li>';
				announce('No matching macros or variables');
			} else {
				announce(results.length + (results.length === 1 ? ' result' : ' results') +
					(results.length === MAX_RESULTS ? ' shown' : '') + '. Use up and down arrows to choose.');
			}
			setOpen(true);
			setActive(results.length > 0 ? 0 : -1);
		}

		function choose(i) {
			var r = results[i];
			if (!r) return;
			var e = r.e;
			setOpen(false);
			var samePage = (e.q && page === 'qtypes') ||
				(!e.q && e.l === '' && page === 'core') ||
				(!e.q && e.l !== '' && page === 'lib:' + e.l);
			if (samePage && e.a !== '' && document.getElementById(e.a)) {
				input.value = '';
				suspendScrollPadding(false); // so the target lands below the topbar
				jumpToAnchor(e.a);
				return;
			}
			var url;
			if (e.q) {
				url = base + 'help.php?section=questiontypes';
			} else if (e.l === '') {
				url = base + 'help.php?section=coremacros';
			} else {
				url = base + 'assessment/libs/libhelp.php?lib=' + encodeURIComponent(e.l);
			}
			if (e.a !== '') url += '#' + encodeURIComponent(e.a);
			window.location.href = url;
		}

		window.addEventListener('resize', position);
		if (window.visualViewport) {
			window.visualViewport.addEventListener('resize', position);
		}
		input.addEventListener('focus', function () {
			suspendScrollPadding(true);
			loadIndex();
		});
		input.addEventListener('input', update);
		input.addEventListener('keydown', function (ev) {
			var open = !list.hidden && results.length > 0;
			if (ev.key === 'ArrowDown') {
				ev.preventDefault();
				if (list.hidden && input.value.trim() !== '') { update(); return; }
				if (open) setActive((active + 1) % results.length);
			} else if (ev.key === 'ArrowUp') {
				ev.preventDefault();
				if (open) setActive(active <= 0 ? results.length - 1 : active - 1);
			} else if (ev.key === 'Enter') {
				if (open) {
					ev.preventDefault();
					choose(active >= 0 ? active : 0);
				}
			} else if (ev.key === 'Escape') {
				if (!list.hidden) {
					ev.preventDefault();
					ev.stopPropagation();
					setOpen(false);
				}
			}
		});
		input.addEventListener('blur', function () {
			suspendScrollPadding(false);
			setTimeout(function () { setOpen(false); }, 150);
		});
		list.addEventListener('mousedown', function (ev) {
			ev.preventDefault(); // keep focus in the input
		});
		list.addEventListener('click', function (ev) {
			var li = ev.target.closest('[role="option"]');
			if (li) choose(parseInt(li.getAttribute('data-idx'), 10));
		});
		list.addEventListener('mousemove', function (ev) {
			var li = ev.target.closest('[role="option"]');
			if (li) {
				var i = parseInt(li.getAttribute('data-idx'), 10);
				if (i !== active) setActive(i);
			}
		});
	}

	function initScrollPadding() {
		var bar = document.getElementById('help-topbar') || document.getElementById('libhelpback');
		if (!bar) return;
		function update() {
			document.documentElement.style.scrollPaddingTop = scrollPaddingSuspended
				? '0px'
				: (bar.offsetHeight + 12) + 'px';
		}
		updateScrollPadding = update;
		update();
		window.addEventListener('resize', update);
		// The bar can change height without a window resize (e.g. the search wraps
		// when the page scrollbar is locked/unlocked while the results list is open)
		if (window.ResizeObserver) new ResizeObserver(update).observe(bar);
	}

	function init() {
		initScrollPadding();
		initBackButton();
		initTocDrawer();
		initDetailsToggle();
		initAnchorFocus();
		initLibFilter();
		initCoreMacroAnchors();
		initQuestionTypeAnchors();
		initMacroSearch();
	}

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', init);
	} else {
		init();
	}
})();
