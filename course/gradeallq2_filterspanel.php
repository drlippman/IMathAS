<?php
// IMathAS: gradeallq2 "Filters and Options" panel - shared, byte-for-byte
// identical rendering between the legacy direct-render path in
// gradeallq2.php and the sandboxed player content in gradeallq2_frame.php.
// Extracted to a single file so the two don't drift out of sync. Assumes
// the including scope has already defined $page, $deffbtext, $canedit.
if (!isset($page)) { exit; }

echo '<button onclick="$(\'#filtersdiv\').slideToggle(100)">'._('Filters and Options').'</button>';
echo '<div id="filtersdiv" style="display:none; margin-bottom: 10px" class="tabpanel">';
echo '<p>';
if ($page==-1) {
	echo _('Hide').':</p><ul style="list-style-type: none; margin:0; padding-left: 15px;">';
	echo '<li><label><input type=checkbox id="filter-unans" onchange="updatefilters()">'._('Unanswered Questions').'</label></li>';
	echo '<li><label><input type=checkbox id="filter-zero" onchange="updatefilters()">'._('Score = 0').'</label></li>';
	echo '<li><label><input type=checkbox id="filter-nonzero" onchange="updatefilters()">'._('0 &lt; score &lt 100% (before penalties)').'</label></li>';
	echo '<li><label><input type=checkbox id="filter-perfect" onchange="updatefilters()">'._('Score = 100% (before penalties)').'</label></li>';
	echo '<li><label><input type=checkbox id="filter-100" onchange="updatefilters()">'._('Score ≥ 100% (after penalties)').'</label></li>';
	echo '<li><label><input type=checkbox id="filter-fb" onchange="updatefilters()">'._('Questions with Feedback').'</label></li>';
	echo '<li><label><input type=checkbox id="filter-nowork" onchange="updatefilters()">'._('Questions without Work').'</label></li>';
	echo '<li><label><input type=checkbox id="filter-work" onchange="updatefilters()">'._('Questions with Work').'</label></li>';
	echo '<li><label><input type=checkbox id="filter-names" onchange="updatefilters()">'._('Names').'</label></li>';
	echo '</ul>';
	echo '<p>';
}
echo ' <label><input type="checkbox" onchange="toggleshowallans(this.checked)" id="op-showans"/>'._('Show All Answers').'</label>';
echo ' <label><input type="checkbox" onchange="toggleshowallwork(this.checked)" id="op-showwork"/>'._('Show All Work').'</label>';
echo ' <label><input type="checkbox" onchange="togglepreviewallfiles(this.checked)" id="op-prevwork"/>'._('Preview All Files').'</label>';
echo ' <label><input type="checkbox" onchange="sidebysidegrading(this.checked)" id="op-sbs"/>'._('Side-by-Side').'</label>';
echo ' <label><input type="checkbox" onchange="toggleScrollingScoreboxState(this.checked)" id="op-floatsb"/>'._('Floating Scoreboxes').'</label>';
echo ' <button type="button" id="clrfeedback" onclick="clearfeedback()">'._('Clear all feedback').'</button>';
if ($deffbtext != '') {
	echo ' <button type="button" id="clrfeedback" onclick="cleardeffeedback()">'._('Clear default feedback').'</button>';
}
echo '</p>';
if ($canedit) {
	echo '<p>All visible questions: <button type=button onclick="allvisfullcred();">'._('Full Credit').'</button> ';
	echo '<button type=button onclick="allmanualfullcred();">'._('Full Credit manually-graded parts').'</button> ';
	echo '<button type=button onclick="allvisnocred();">'._('No Credit').'</button></p>';
}
if ($page==-1) {
	echo '<p>'._('Sort by').': <button type=button onclick="sortByLastChange()">'._('Last Changed').'</button>';
	echo ' <button type=button onclick="sortByName()">'._('Name').'</button>';
	echo ' <button type=button onclick="sortByRand()">'._('Random').'</button>';
	echo '</p>';
}
echo '</div>'; // filtersdiv
