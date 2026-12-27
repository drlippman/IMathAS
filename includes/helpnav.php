<?php
// IMathAS: Shared sticky navigation bar and TOC drawer for help pages.
// Standalone helper (no database/session dependencies).

function renderHelpTopbar(string $activeTab = '', string $basePath = '', bool $hasToc = false, bool $showTabs = true, bool $showDetailsToggle = false): void {
	$tabs = [
		'writingquestions' => ['label' => 'Writing Questions', 'href' => $basePath . 'help.php?section=writingquestions'],
		'questiontypes'    => ['label' => 'Question Types',    'href' => $basePath . 'help.php?section=questiontypes'],
		'coremacros'       => ['label' => 'Core Macros',       'href' => $basePath . 'help.php?section=coremacros'],
		'macrolibs'        => ['label' => 'Macro Libraries',   'href' => $basePath . 'assessment/libs/libhelp.php'],
	];

	echo '<a name="top" id="top" tabindex="-1"></a>' . "\n";
	echo '<a class="help-skip-link" href="#help-main-content">Skip to main content</a>' . "\n";
	echo '<header id="help-topbar"' . ($showTabs ? '' : ' class="no-tabs"') . '>' . "\n";
	echo '<div class="help-util-row">' . "\n";
	echo '<div class="help-util-left">' . "\n";
	echo '<button type="button" id="help-back-btn" class="help-util-btn" onclick="helpGoBack()" style="display:none"><span aria-hidden="true">&laquo;</span> Back</button>' . "\n";
	if ($hasToc) {
		echo '<button type="button" id="help-toc-toggle" class="help-util-btn" aria-expanded="false" aria-controls="help-toc-drawer"><span aria-hidden="true">&#9776;</span> Contents</button>' . "\n";
	}
	if ($showDetailsToggle) {
		echo '<button type="button" id="help-details-toggle" class="help-util-btn" style="display:none" aria-pressed="false"><span aria-hidden="true">&#9656;</span> Show examples</button>' . "\n";
	}
	if (isset($tabs[$activeTab])) {
		renderMacroSearch($basePath, $activeTab);
	}
	echo '</div>' . "\n";
	echo '<div class="help-util-right">' . "\n";
	echo '<a id="floating-top-btn" href="#top"><span aria-hidden="true">&uarr;</span> Top</a>' . "\n";
	echo '</div>' . "\n";
	echo '</div>' . "\n";
	if ($showTabs) {
		echo '<nav class="help-tabs" aria-label="Help sections">' . "\n";
		foreach ($tabs as $key => $tab) {
			$isActive = ($key === $activeTab);
			$cls = $isActive ? 'help-tab active' : 'help-tab';
			$aria = $isActive ? ' aria-current="page"' : '';
			echo '<a class="' . $cls . '" href="' . htmlspecialchars($tab['href'], ENT_QUOTES, 'UTF-8') . '"' . $aria . '>'
				. htmlspecialchars($tab['label'], ENT_QUOTES, 'UTF-8') . "</a>\n";
		}
		echo '</nav>' . "\n";
	}
	echo '</header>' . "\n";
}

// Autocomplete search across core macros, question type variables, and macro libraries.
// Index is help/macroindex.json, built by assess2/vue-src/buildmacroindex.php
function renderMacroSearch(string $basePath, string $activeTab): void {
	$indexFile = __DIR__ . '/../help/macroindex.json';
	if (!is_file($indexFile)) {
		return;
	}
	$page = '';
	if ($activeTab === 'coremacros') {
		$page = 'core';
	} elseif ($activeTab === 'questiontypes') {
		$page = 'qtypes';
	} elseif ($activeTab === 'macrolibs' && isset($_GET['lib']) && is_string($_GET['lib']) && preg_match('/^[a-zA-Z0-9_-]+$/', $_GET['lib'])) {
		$page = 'lib:' . $_GET['lib'];
	}
	$indexUrl = $basePath . 'help/macroindex.json?v=' . filemtime($indexFile);
	echo '<div class="help-macro-search" id="help-macro-search"'
		. ' data-base="' . htmlspecialchars($basePath, ENT_QUOTES, 'UTF-8') . '"'
		. ' data-index="' . htmlspecialchars($indexUrl, ENT_QUOTES, 'UTF-8') . '"'
		. ' data-page="' . htmlspecialchars($page, ENT_QUOTES, 'UTF-8') . '">' . "\n";
	echo '<input type="search" id="help-macro-search-input" class="help-filter-input" placeholder="Find a macro or variable..."'
		. ' role="combobox" aria-autocomplete="list" aria-expanded="false" aria-controls="help-macro-search-list"'
		. ' aria-label="Find a macro or question variable" autocomplete="off" spellcheck="false" />' . "\n";
	echo '<ul id="help-macro-search-list" class="help-macro-search-list" role="listbox" aria-label="Matching macros and variables" hidden></ul>' . "\n";
	echo '<div id="help-macro-search-status" class="sr-only" aria-live="polite" aria-atomic="true"></div>' . "\n";
	echo '</div>' . "\n";
}

function renderHelpMainOpen(string $activeTab = '', bool $showTabs = true): void {
	echo '<main id="help-main-content" class="help-content" tabindex="-1">' . "\n";
}

function renderHelpTocDrawer(string $tocHtml): void {
	if ($tocHtml === '') {
		return;
	}
	echo '<aside id="help-toc-drawer" class="help-toc-drawer" aria-label="Table of contents">' . "\n";
	echo '<div class="help-toc-header">' . "\n";
	echo '<input type="search" id="help-toc-filter" class="help-filter-input" placeholder="Filter contents..." aria-label="Filter table of contents" />' . "\n";
	echo '<div id="help-toc-status" class="sr-only" aria-live="polite" aria-atomic="true"></div>' . "\n";
	echo '</div>' . "\n";
	echo '<nav class="help-toc-list" aria-label="Section headings">' . "\n";
	echo $tocHtml;
	echo '</nav>' . "\n";
	echo '</aside>' . "\n";
}
