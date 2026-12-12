<?php
// Per-section dates for assessments (itemtype 'A') and forums (itemtype 'F').
// Precedence: individual exception > section dates > item default.
// Section rows store NULL for "inherit"; 0 (start: always) and 2000000000
// (end: no due date) are real values.

require_once(__DIR__ . '/sanitize.php');

// date fields that can be overridden, by item type
function sectionDateFields($itemtype) {
	if ($itemtype === 'A') {
		return array('startdate', 'enddate', 'LPcutoff');
	} else {
		return array('startdate', 'enddate', 'postby', 'replyby');
	}
}

// normalize a section name for comparison
function sectionKey($section) {
	return mb_strtolower(trim(Sanitize::onlyString($section)));
}

/**
 * Sections available for selection in a course: those of enrolled students
 * plus those already used in section-date rows.
 * Returns array of ['name'=>string, 'nostudents'=>bool], sorted by name.
 */
function getCourseSections($cid) {
	global $DBH;
	$out = array();  // key => entry
	$stm = $DBH->prepare('SELECT DISTINCT section FROM imas_students WHERE courseid=? AND section IS NOT NULL');
	$stm->execute(array($cid));
	while (($name = $stm->fetchColumn(0)) !== false) {
		$name = trim($name);
		if ($name === '') { continue; }
		$k = sectionKey($name);
		if (!isset($out[$k])) {
			$out[$k] = array('name' => $name, 'nostudents' => false);
		}
	}
	$stm = $DBH->prepare('SELECT DISTINCT section FROM imas_section_exceptions WHERE courseid=?');
	$stm->execute(array($cid));
	while (($name = $stm->fetchColumn(0)) !== false) {
		$name = trim($name);
		if ($name === '') { continue; }
		$k = sectionKey($name);
		if (!isset($out[$k])) {
			$out[$k] = array('name' => $name, 'nostudents' => true);
		}
	}
	uasort($out, function ($a, $b) { return strnatcasecmp($a['name'], $b['name']); });
	return array_values($out);
}

/**
 * Trim, sanitize, cap at 40 chars, and reuse the existing spelling on a
 * case-insensitive match. Returns '' if the name is empty.
 * $existing may be passed (result of getCourseSections) to avoid a re-query.
 */
function canonicalSectionName($cid, $name, $existing = null) {
	$name = trim(Sanitize::simpleString(trim(Sanitize::onlyString($name))));
	$name = trim(mb_substr($name, 0, 40));
	if ($name === '') { return ''; }
	if ($existing === null) {
		$existing = getCourseSections($cid);
	}
	$k = sectionKey($name);
	foreach ($existing as $s) {
		if (sectionKey($s['name']) === $k) {
			return $s['name'];
		}
	}
	return $name;
}

/**
 * Per-request caches used by the loaders below, by name. Returned by reference.
 * Cleared by clearSectionDatesCache(), which the write functions call, so a
 * read after a write in the same request sees the new rows.
 */
function &sectionDatesCache($name) {
	static $caches = array();
	if (!isset($caches[$name])) { $caches[$name] = array(); }
	return $caches[$name];
}

function clearSectionDatesCache() {
	foreach (array('dates', 'marks', 'forumopen') as $name) {
		$c = &sectionDatesCache($name);
		$c = array();
		unset($c);
	}
}

/**
 * Load all section-date rows for a section of a course.
 * Returns ['A'=>[itemid=>row], 'F'=>[itemid=>row]]. Cached per request.
 * The section column uses the default case-insensitive collation.
 */
function loadSectionDates($cid, $section) {
	global $DBH;
	$cache = &sectionDatesCache('dates');
	$section = trim(Sanitize::onlyString($section));
	$k = $cid . '|' . sectionKey($section);
	if (isset($cache[$k])) {
		return $cache[$k];
	}
	$map = array('A' => array(), 'F' => array());
	if ($section !== '') {
		$stm = $DBH->prepare('SELECT itemtype,itemid,startdate,enddate,LPcutoff,postby,replyby
			FROM imas_section_exceptions WHERE courseid=? AND section=?');
		$stm->execute(array($cid, $section));
		while ($row = $stm->fetch(PDO::FETCH_ASSOC)) {
			if (isset($map[$row['itemtype']])) {
				$map[$row['itemtype']][$row['itemid']] = $row;
			}
		}
	}
	$cache[$k] = $map;
	return $map;
}

/**
 * Load section-date rows for every section in a course (gradebook-style bulk use).
 * Returns [sectionkey => ['A'=>[itemid=>row], 'F'=>[itemid=>row]]].
 */
function loadAllSectionDates($cid) {
	global $DBH;
	$all = array();
	$stm = $DBH->prepare('SELECT itemtype,itemid,section,startdate,enddate,LPcutoff,postby,replyby
		FROM imas_section_exceptions WHERE courseid=?');
	$stm->execute(array($cid));
	while ($row = $stm->fetch(PDO::FETCH_ASSOC)) {
		$k = sectionKey($row['section']);
		if (!isset($all[$k])) { $all[$k] = array('A' => array(), 'F' => array()); }
		$all[$k][$row['itemtype']][$row['itemid']] = $row;
	}
	return $all;
}

/**
 * Section-date rows for a section, keyed by imas_items.id (what the course
 * page items array uses). Each row has itemtype 'A' or 'F' plus the date fields.
 */
function loadSectionItemDates($cid, $section) {
	global $DBH;
	$out = array();
	$section = trim(Sanitize::onlyString($section));
	if ($section === '') { return $out; }
	$query = "SELECT items.id,se.itemtype,se.startdate,se.enddate,se.LPcutoff,se.postby,se.replyby
		FROM imas_section_exceptions AS se JOIN imas_items AS items
		ON items.typeid=se.itemid AND items.courseid=se.courseid AND
		((se.itemtype='A' AND items.itemtype='Assessment') OR (se.itemtype='F' AND items.itemtype='Forum'))
		WHERE se.courseid=? AND se.section=?";
	$stm = $DBH->prepare($query);
	$stm->execute(array($cid, $section));
	while ($row = $stm->fetch(PDO::FETCH_ASSOC)) {
		$out[$row['id']] = $row;
	}
	return $out;
}

function getStudentSection($cid, $uid) {
	global $DBH, $userid, $studentinfo;
	// validate.php already loaded the current student's section; avoid a query
	if (isset($userid) && $uid == $userid && isset($GLOBALS['cid']) && $GLOBALS['cid'] == $cid &&
		is_array($studentinfo ?? null) && array_key_exists('section', $studentinfo)
	) {
		return trim((string) $studentinfo['section']);
	}
	$stm = $DBH->prepare('SELECT section FROM imas_students WHERE courseid=? AND userid=?');
	$stm->execute(array($cid, $uid));
	$s = $stm->fetchColumn(0);
	return ($s === false || $s === null) ? '' : trim($s);
}

// replace non-NULL override fields, keeping originals as default_<field>
function sectionOverlay($row, $over, $fields) {
	foreach ($fields as $f) {
		if (array_key_exists($f, $over) && $over[$f] !== null) {
			$row['default_' . $f] = $row[$f] ?? null;
			$row[$f] = (int) $over[$f];
		}
	}
	return $row;
}

/**
 * Overlay section dates on an assessment row. $map is from loadSectionDates().
 * $row needs 'id' (or pass $id), startdate, enddate, LPcutoff; may have date_by_lti.
 */
function applySectionAssess($row, $map, $id = null) {
	if (!empty($row['date_by_lti'])) { return $row; }
	if ($id === null) { $id = $row['id']; }
	if (!isset($map['A'][$id])) { return $row; }
	$row = sectionOverlay($row, $map['A'][$id], sectionDateFields('A'));
	// sanity: an LPcutoff before the end date is meaningless
	if (!empty($row['LPcutoff']) && isset($row['enddate']) && $row['LPcutoff'] < $row['enddate']) {
		$row['LPcutoff'] = 0;
	}
	return $row;
}

// For a forum shown always (avail=2), only postby/replyby apply; pass avail in
// $row when known so section start/end dates are ignored for such forums.
function applySectionForum($row, $map, $id = null) {
	if ($id === null) { $id = $row['id']; }
	if (!isset($map['F'][$id])) { return $row; }
	$fields = sectionForumFields($row['avail'] ?? null);
	return sectionOverlay($row, $map['F'][$id], $fields);
}

// section-overridable forum fields given the forum's avail setting (null if unknown)
function sectionForumFields($avail) {
	if ($avail !== null && $avail == 2) {
		return array('postby', 'replyby');
	}
	return sectionDateFields('F');
}

/**
 * Upsert a section row. $vals: field=>int|null for the item type's fields
 * (fields not present are left unchanged on an existing row; NULL = inherit).
 * Deletes the row if all date fields end up NULL. Returns true if a row remains.
 */
function saveSectionDates($cid, $itemtype, $itemid, $section, $vals) {
	global $DBH;
	$fields = sectionDateFields($itemtype);
	$stm = $DBH->prepare('SELECT id,startdate,enddate,LPcutoff,postby,replyby FROM imas_section_exceptions
		WHERE itemtype=? AND itemid=? AND section=?');
	$stm->execute(array($itemtype, $itemid, $section));
	$cur = $stm->fetch(PDO::FETCH_ASSOC);
	$new = array();
	foreach ($fields as $f) {
		if (array_key_exists($f, $vals)) {
			$new[$f] = ($vals[$f] === null || $vals[$f] === '') ? null : (int) $vals[$f];
		} else {
			$new[$f] = $cur ? $cur[$f] : null;
		}
	}
	if (count(array_filter($new, function ($v) { return $v !== null; })) === 0) {
		if ($cur) { deleteSectionDates($itemtype, $itemid, $section); }
		return false;
	}
	if ($cur) {
		$set = implode(',', array_map(function ($f) { return "$f=?"; }, $fields));
		$stm = $DBH->prepare("UPDATE imas_section_exceptions SET $set WHERE id=?");
		$stm->execute(array_merge(array_values($new), array($cur['id'])));
	} else {
		$cols = implode(',', $fields);
		$ph = implode(',', array_fill(0, count($fields), '?'));
		$stm = $DBH->prepare("INSERT INTO imas_section_exceptions (courseid,itemtype,itemid,section,$cols) VALUES (?,?,?,?,$ph)");
		$stm->execute(array_merge(array($cid, $itemtype, $itemid, $section), array_values($new)));
	}
	clearSectionDatesCache();
	return true;
}

// $section null: delete all section rows for the item
function deleteSectionDates($itemtype, $itemid, $section = null) {
	global $DBH;
	if ($section === null) {
		$stm = $DBH->prepare('DELETE FROM imas_section_exceptions WHERE itemtype=? AND itemid=?');
		$stm->execute(array($itemtype, $itemid));
	} else {
		$stm = $DBH->prepare('DELETE FROM imas_section_exceptions WHERE itemtype=? AND itemid=? AND section=?');
		$stm->execute(array($itemtype, $itemid, $section));
	}
	clearSectionDatesCache();
}

/**
 * Process the section-dates JSON posted from an item form, replacing the item's
 * section rows with the submitted set.
 * Row format: section ('__new__' to use newsection), newsection, and for each
 * date field a mode ('inherit' | 'date' | a literal numeric value such as '0' or
 * '2000000000'), plus date and time strings used when the mode is 'date'.
 * Form keys per field: startdate: smode/sdate/stime, enddate: emode/edate/etime,
 * LPcutoff: lpmode/lpdate/lptime, postby: pmode/pdate/ptime, replyby: rmode/rdate/rtime.
 * $defaults: the item's (new) default values for startdate and enddate, used for validation.
 * $allowed: optional list of fields that may be set; others are saved as NULL (inherit).
 *   Used for forums shown always (avail=2), where only postby/replyby apply.
 * Returns null if the JSON was absent/invalid (nothing changed), otherwise an array
 * of changes (section => ['old'=>vals|null, 'new'=>vals|null]) suitable for audit logging.
 */
function saveSectionDatesFromForm($cid, $itemtype, $itemid, $json, $defaults, $allowed = null) {
	global $DBH;
	if (!is_string($json) || $json === '') { return null; }
	$rows = json_decode($json, true);
	if (!is_array($rows)) { return null; }
	require_once __DIR__ . '/parsedatetime.php';
	$keymap = array(
		'startdate' => array('smode', 'sdate', 'stime'),
		'enddate' => array('emode', 'edate', 'etime'),
		'LPcutoff' => array('lpmode', 'lpdate', 'lptime'),
		'postby' => array('pmode', 'pdate', 'ptime'),
		'replyby' => array('rmode', 'rdate', 'rtime'),
	);
	$fields = sectionDateFields($itemtype);

	$old = array();
	$stm = $DBH->prepare('SELECT section,startdate,enddate,LPcutoff,postby,replyby FROM imas_section_exceptions WHERE itemtype=? AND itemid=?');
	$stm->execute(array($itemtype, $itemid));
	$oldvals = function ($r) use ($fields) {
		$out = array();
		foreach ($fields as $f) { $out[$f] = ($r[$f] === null) ? null : (int) $r[$f]; }
		return $out;
	};
	while ($r = $stm->fetch(PDO::FETCH_ASSOC)) {
		$old[sectionKey($r['section'])] = $r;
	}
	$existing = getCourseSections($cid);
	$changes = array();
	$seen = array();
	foreach ($rows as $r) {
		if (!is_array($r)) { continue; }
		$sec = Sanitize::onlyString($r['section'] ?? '');
		$name = ($sec === '__new__') ? Sanitize::onlyString($r['newsection'] ?? '') : $sec;
		$name = canonicalSectionName($cid, $name, $existing);
		if ($name === '') { continue; }
		$k = sectionKey($name);
		if (isset($seen[$k])) { continue; }
		$seen[$k] = true;

		$new = array();
		foreach ($fields as $f) {
			list($modeKey, $dateKey, $timeKey) = $keymap[$f];
			$mode = Sanitize::onlyString($r[$modeKey] ?? 'inherit', 'inherit');
			if ($allowed !== null && !in_array($f, $allowed, true)) {
				$mode = 'inherit';
			}
			$v = null;
			if ($mode === 'date') {
				$d = trim(Sanitize::onlyString($r[$dateKey] ?? ''));
				$t = trim(Sanitize::onlyString($r[$timeKey] ?? ''));
				if ($d !== '' && $t !== '' && strtotime($d . ' ' . $t) !== false) {
					$v = parsedatetime($d, $t, null);
				}
			} else if ($mode !== 'inherit' && is_numeric($mode) && (float) $mode >= 0 && (float) $mode <= 2000000000) {
				$v = (int) $mode;
			}
			$new[$f] = $v;
		}
		// the effective end must come after the effective start
		$effs = ($new['startdate'] !== null) ? $new['startdate'] : $defaults['startdate'];
		$effe = ($new['enddate'] !== null) ? $new['enddate'] : $defaults['enddate'];
		if ($effe <= $effs) {
			if ($new['enddate'] !== null) { $new['enddate'] = null; $effe = $defaults['enddate']; }
			else { $new['startdate'] = null; }
		}
		if (isset($new['LPcutoff']) && $new['LPcutoff'] < $effe) {
			$new['LPcutoff'] = null;
		}
		$o = $old[$k] ?? null;
		$kept = saveSectionDates($cid, $itemtype, $itemid, $name, $new);
		$newout = $kept ? $new : null;
		$oldout = $o ? $oldvals($o) : null;
		if ($newout !== $oldout) {
			$changes[$name] = array('old' => $oldout, 'new' => $newout);
		}
	}
	foreach ($old as $k => $o) {
		if (!isset($seen[$k])) {
			deleteSectionDates($itemtype, $itemid, $o['section']);
			$changes[$o['section']] = array('old' => $oldvals($o), 'new' => null);
		}
	}
	return $changes;
}

/*
 * Which section's dates apply. There are three ways to use section dates:
 *  - For the current request's user: currentDateSection() picks the section, then
 *    applySectionAssessDates()/applySectionForumDates() (one item) or
 *    loadSectionDates() + applySectionAssess()/applySectionForum() (many items).
 *  - For another known student: getStudentSection() + the same functions.
 *  - Course-wide (gradebook, reports): the CourseSectionDates class.
 * All of them end in applySectionAssess()/applySectionForum(), which hold the
 * override rules (NULL inherits, date_by_lti, LPcutoff sanity, forum avail=2).
 */

/**
 * The section whose dates apply to the current request's user:
 * a real student's own section, or a section-limited tutor's section.
 * Teachers, and instructors in student view, get '' (default dates).
 * Pages that let an instructor pick a section or student (calendar section view,
 * view-as-student) choose the section themselves.
 */
function currentDateSection() {
	global $studentid, $studentinfo, $teacherid, $tutorid, $tutorsection;
	if (isset($studentid) && !isset($_SESSION['stuview'])) {
		return trim(Sanitize::onlyString($studentinfo['section'] ?? ''));
	}
	if (isset($tutorid) && !isset($teacherid)) {
		return trim(Sanitize::onlyString($tutorsection ?? ''));
	}
	return '';
}

/**
 * Overlay a section's dates on one assessment's startdate/enddate/LPcutoff
 * values ($vals may have any of those keys). Respects date_by_lti (looked up
 * only when the section has a row for this assessment).
 */
function applySectionAssessDates($cid, $aid, $section, $vals) {
	global $DBH;
	if (trim(Sanitize::onlyString($section)) === '') { return $vals; }
	$map = loadSectionDates($cid, $section);
	if (!isset($map['A'][$aid])) { return $vals; }
	$stm = $DBH->prepare('SELECT date_by_lti FROM imas_assessments WHERE id=?');
	$stm->execute(array($aid));
	$vals['id'] = $aid;
	$vals['date_by_lti'] = $stm->fetchColumn(0);
	$out = applySectionAssess($vals, $map);
	unset($out['id'], $out['date_by_lti']);
	return $out;
}

/**
 * Overlay a section's dates on one forum's values. $row has any of startdate,
 * enddate, postby, replyby, and should have avail; pass $fid if $row has no id.
 */
function applySectionForumDates($cid, $fid, $section, $row) {
	if (trim(Sanitize::onlyString($section)) === '') { return $row; }
	return applySectionForum($row, loadSectionDates($cid, $section), $fid);
}

/**
 * Section dates for a whole course, with each student's section, for pages that
 * compute dates for many students at once (gradebook, outcomes, grading lists).
 * One query for the section rows; students and LTI-dated assessments are only
 * loaded when the course has section dates.
 */
class CourseSectionDates {
	private $rows = array();     // sectionkey => ['A'=>[id=>row], 'F'=>[id=>row]]
	private $stusec = array();   // userid => sectionkey
	private $ltiDated = array(); // assessment id => true

	public function __construct($cid = null) {
		global $DBH;
		if ($cid === null) { return; }
		$this->rows = loadAllSectionDates($cid);
		if (count($this->rows) == 0) { return; }
		$stm = $DBH->prepare("SELECT userid,section FROM imas_students WHERE courseid=?");
		$stm->execute(array($cid));
		while ($r = $stm->fetch(PDO::FETCH_NUM)) { $this->stusec[$r[0]] = sectionKey($r[1]); }
		$stm = $DBH->prepare("SELECT id FROM imas_assessments WHERE courseid=? AND date_by_lti>0");
		$stm->execute(array($cid));
		while ($r = $stm->fetch(PDO::FETCH_NUM)) { $this->ltiDated[$r[0]] = true; }
	}

	// build from data instead of the database (for tests)
	public static function fromData($rows, $stusec = array(), $ltiDated = array()) {
		$o = new CourseSectionDates();
		foreach ($rows as $k => $m) {
			$o->rows[sectionKey($k)] = $m + array('A' => array(), 'F' => array());
		}
		foreach ($stusec as $uid => $s) { $o->stusec[$uid] = sectionKey($s); }
		$o->ltiDated = $ltiDated;
		return $o;
	}

	public function isEmpty() { return count($this->rows) == 0; }

	// [userid => sectionkey] for all students in the course
	public function studentSections() { return $this->stusec; }

	public function sectionOf($uid) { return $this->stusec[$uid] ?? ''; }

	public function isLtiDated($aid) { return !empty($this->ltiDated[$aid]); }

	// a section's raw rows of one type ('A' or 'F'): [itemid => row]
	public function rowsFor($section, $itemtype) {
		return $this->rows[sectionKey($section)][$itemtype] ?? array();
	}

	// assessment dates for a section; $vals has startdate/enddate/LPcutoff
	public function assessDates($aid, $section, $vals) {
		$map = $this->rows[sectionKey($section)] ?? null;
		if ($map === null || !isset($map['A'][$aid])) { return $vals; }
		$vals['id'] = $aid;
		$vals['date_by_lti'] = $this->isLtiDated($aid) ? 1 : 0;
		$out = applySectionAssess($vals, $map);
		unset($out['id'], $out['date_by_lti']);
		return $out;
	}

	public function assessDatesForUser($aid, $uid, $vals) {
		return $this->assessDates($aid, $this->sectionOf($uid), $vals);
	}

	// forum dates for a section; $row has startdate/enddate/postby/replyby (+ avail)
	public function forumDates($fid, $section, $row) {
		$map = $this->rows[sectionKey($section)] ?? null;
		if ($map === null) { return $row; }
		return applySectionForum($row, $map, $fid);
	}
}

/**
 * Copy section rows from one item to its copy. Only for same-course copies
 * (sections are course-specific), like block grouplimits.
 */
function copySectionDates($itemtype, $oldid, $newid, $cid) {
	global $DBH;
	$stm = $DBH->prepare('INSERT INTO imas_section_exceptions (courseid,itemtype,itemid,section,startdate,enddate,LPcutoff,postby,replyby)
		SELECT courseid,itemtype,?,section,startdate,enddate,LPcutoff,postby,replyby
		FROM imas_section_exceptions WHERE itemtype=? AND itemid=? AND courseid=?');
	$stm->execute(array($newid, $itemtype, $oldid, $cid));
	clearSectionDatesCache();
}

/**
 * Sections with section dates, keyed by imas_items.id (course page items), for
 * flagging items on the course page. Returns [itemsid => [section names]].
 */
function getSectionDateMarks($cid) {
	global $DBH;
	$cache = &sectionDatesCache('marks');
	if (isset($cache[$cid])) { return $cache[$cid]; }
	$out = array();
	$stm = $DBH->prepare("SELECT items.id,se.section FROM imas_section_exceptions AS se JOIN imas_items AS items
		ON items.typeid=se.itemid AND items.courseid=se.courseid AND
		((se.itemtype='A' AND items.itemtype='Assessment') OR (se.itemtype='F' AND items.itemtype='Forum'))
		WHERE se.courseid=? ORDER BY se.section");
	$stm->execute(array($cid));
	while ($row = $stm->fetch(PDO::FETCH_NUM)) {
		$out[$row[0]][] = $row[1];
	}
	$cache[$cid] = $out;
	return $out;
}

/**
 * SQL condition for "this forum is currently open to the student", replacing the
 * default-date test (avail=2 OR (avail=1 AND startdate<now AND enddate>now)) in
 * course-wide forum lists. Forums where the student's section has its own dates are
 * evaluated here in PHP and listed by id, so the SQL stays simple and indexed;
 * with no section dates the condition is exactly the default test.
 * $courseids: array of course ids the query covers. $a: the forums table alias.
 */
function forumOpenCondition($userid, $courseids, $now, $a = 'imas_forums') {
	global $DBH;
	$cache = &sectionDatesCache('forumopen');
	$now = intval($now);
	$default = "($a.avail=2 OR ($a.avail=1 AND $a.startdate<$now AND $a.enddate>$now))";
	$cids = array_values(array_unique(array_map('intval', (array) $courseids)));
	if (count($cids) == 0) { return $default; }
	$cidlist = implode(',', $cids);
	$ck = intval($userid) . '|' . $cidlist;
	if (!isset($cache[$ck])) {
		$stm = $DBH->prepare("SELECT f.id,f.avail,f.startdate,f.enddate,se.startdate AS ssd,se.enddate AS sed
			FROM imas_section_exceptions AS se
			JOIN imas_students AS istu ON istu.userid=? AND istu.courseid=se.courseid AND istu.section=se.section
			JOIN imas_forums AS f ON f.id=se.itemid
			WHERE se.itemtype='F' AND se.courseid IN ($cidlist)");
		$stm->execute(array($userid));
		$cache[$ck] = $stm->fetchAll(PDO::FETCH_ASSOC);
	}
	$open = array(); $closed = array();
	foreach ($cache[$ck] as $r) {
		$sd = ($r['ssd'] !== null) ? (int) $r['ssd'] : (int) $r['startdate'];
		$ed = ($r['sed'] !== null) ? (int) $r['sed'] : (int) $r['enddate'];
		$isopen = ($r['avail'] == 2 || ($r['avail'] == 1 && $sd < $now && $ed > $now));
		if ($isopen) { $open[] = (int) $r['id']; } else { $closed[] = (int) $r['id']; }
	}
	if (count($open) == 0 && count($closed) == 0) { return $default; }
	$cond = $default;
	if (count($closed) > 0) { $cond = "($a.id NOT IN (".implode(',', $closed).") AND $cond)"; }
	if (count($open) > 0) { $cond = "($a.id IN (".implode(',', $open).") OR $cond)"; }
	return $cond;
}

/**
 * Section selector for student editing forms: a dropdown of the course's sections
 * (plus none, and "Add new section..." which reveals a text box), to reduce typos.
 * Post handling: resolveSectionInput(). $name may be an array-style name like sec[5];
 * the new-name box is then secnew[5] (see sectionNewFieldName()).
 */
function sectionNewFieldName($name) {
	return preg_replace('/^([^\[]+)(\[.*)?$/', '$1_new$2', $name);
}

function sectionSelectHtml($name, $current, $sections, $attrs = '') {
	static $scriptdone = false;
	$out = '';
	if (!$scriptdone) {
		$scriptdone = true;
		$out .= '<script type="text/javascript">
function secSelChange(sel) { var t = sel.nextElementSibling; if (t) { t.style.display = (sel.value === "__new__") ? "" : "none"; if (sel.value === "__new__") { t.focus(); } } }
// when a new section name is entered, add it to every section dropdown on the page and select it here
function secNewEntered(inp) {
	var sel = inp.previousElementSibling;
	var v = inp.value.replace(/^\s+|\s+$/g, "").substring(0, 40);
	if (v === "") { return; }
	var canon = null, i;
	for (i = 0; i < sel.options.length; i++) {
		if (sel.options[i].value.toLowerCase() === v.toLowerCase() && sel.options[i].value !== "__new__") { canon = sel.options[i].value; break; }
	}
	if (canon === null) {
		canon = v;
		var all = document.querySelectorAll("select.secsel");
		for (i = 0; i < all.length; i++) {
			var opt = document.createElement("option");
			opt.value = canon; opt.textContent = canon;
			all[i].insertBefore(opt, all[i].querySelector("option[value=__new__]"));
		}
	}
	sel.value = canon;
	inp.value = "";
	inp.style.display = "none";
}
</script>';
	}
	$current = trim((string) $current);
	$ckey = sectionKey($current);
	$found = ($current === '');
	$opts = '<option value="">' . Sanitize::encodeStringForDisplay(_('(No section)')) . '</option>';
	foreach ($sections as $sec) {
		$sel = ($current !== '' && sectionKey($sec['name']) === $ckey);
		if ($sel) { $found = true; }
		$opts .= '<option value="' . Sanitize::encodeStringForDisplay($sec['name']) . '"' . ($sel ? ' selected' : '') . '>' .
			Sanitize::encodeStringForDisplay($sec['name']) . '</option>';
	}
	if (!$found) { // current value somehow not in the list
		$opts .= '<option value="' . Sanitize::encodeStringForDisplay($current) . '" selected>' . Sanitize::encodeStringForDisplay($current) . '</option>';
	}
	$opts .= '<option value="__new__">' . Sanitize::encodeStringForDisplay(_('Add new section...')) . '</option>';
	$out .= '<select name="' . Sanitize::encodeStringForDisplay($name) . '" class="secsel" onchange="secSelChange(this)" ' . $attrs . '>' . $opts . '</select>';
	$out .= '<input type="text" size="15" maxlength="40" style="display:none" onchange="secNewEntered(this)" name="' . Sanitize::encodeStringForDisplay(sectionNewFieldName($name)) .
		'" aria-label="' . Sanitize::encodeStringForDisplay(_('New section name')) . '"/>';
	return $out;
}

/**
 * Turn a posted section selector value into the section to store: the chosen
 * section, or the canonical form of a newly typed name. Returns null for none.
 */
function resolveSectionInput($cid, $value, $newvalue, $existing = null) {
	$value = Sanitize::onlyString($value);
	if ($value === '__new__') {
		$value = Sanitize::onlyString($newvalue);
	}
	$name = canonicalSectionName($cid, $value, $existing);
	return ($name === '') ? null : $name;
}
