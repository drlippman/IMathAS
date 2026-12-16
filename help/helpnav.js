(function () {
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

	function initScrollPadding() {
		var bar = document.getElementById('help-topbar') || document.getElementById('libhelpback');
		if (!bar) return;
		function update() {
			document.documentElement.style.scrollPaddingTop = (bar.offsetHeight + 12) + 'px';
		}
		update();
		window.addEventListener('resize', update);
	}

	function init() {
		initScrollPadding();
		initBackButton();
		initTocDrawer();
		initDetailsToggle();
		initAnchorFocus();
		initLibFilter();
	}

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', init);
	} else {
		init();
	}
})();
