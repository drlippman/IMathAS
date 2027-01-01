<?php
//IMathAS:  Course item import processing funcs
//JSON edition
//(c) 2017 David Lippman

require_once "../includes/htmLawed.php";
require_once "../includes/updateptsposs.php";
require_once "../includes/migratesettings.php";
require_once "../includes/reqscorefuncs.php";

//used during confirmation step
function getsubinfo($items,$parent,$pre) {
	global $ids,$types,$names,$data,$parents;
	foreach($items as $k=>$anitem) {
		if (is_array($anitem)) {
			$ids[] = $parent.'-'.($k+1);
			$types[] = $pre."Block";
			$names[] = $anitem['name'];
			$parents[] = $parent;
			getsubinfo($anitem['items'],$parent.'-'.($k+1),$pre.'--');
		} else {
			$ids[] = $anitem;
			$parents[] = $parent;
			$types[] = $pre.$data['items'][$anitem]['type'];
			if (isset($data['items'][$anitem]['data']['name'])) {
				$names[] = $data['items'][$anitem]['data']['name'];
			} else {
				$names[] = $data['items'][$anitem]['data']['title'];
			}
		}
	}
}

function ecount($v) {
	if (is_array($v)) {
		return count($v);
	} else {
		return 0;
	}
}

class ImportItemClass
{

private $data = array();
private $cid = 0;
private $checked = true;
private $options = array();
private $blockcnt = 0;
private $itemmap = array();
private $itemstoimport = array();
private $gbmap = array(0=>0);
private $qsmap = array();
private $qmap = array();
private $typemap = array();
private $toimportbytype = array();
private $importowner = 0;
private $now = 0;
private $qmodcnt = 0;
private $qsadded = 0;
private $qskippednoperm = 0;
private $qimgwarnings = 0;
private $qunresolvedrefs = 0;
private $oldqimgfiles = array();
private $isadmin = false;
private $isgrpadmin = false;
private $dates_by_lti = 0;

//do the data import
//$data:  parsed JSON array
//$cid:	course ID to import into
//$checked:  The array of checked items to import, or boolean TRUE to import all
//$options:  Array of options:
//   	ownerid: set to provide import ownerid. Otherwise executing user is owner
//	usecourseowner: set true to assign course owner as import owner
//	isadmin: set true to apply full admin permissions (defaults to false)
//	isgrpadmin: set true to apply group admin permissions (defaults to false)
//	importcourseopt: import course settings (overwrites existing)
//	importgbsetup: import gb scheme and cats (overwrites existing)
//	update: for questions; 1 for update if newer, 2 for force update, 0 for no update
//	userights: userights for imported q's.  -1 to use rights in export file
//	importlib: library for imported q's
//	importstickyposts: import sticky posts
//	importoffline: import offline grade items
//	importcalitems: import calendar items
public function importdata($data, $cid, $checked, $options) {
	global $userid, $db_fields, $CFG, $DBH;

	$this->data = $data;
	$this->cid = $cid;
	$this->checked = $checked;
	$this->options = $options;

	//clear out class variables
	$this->itemmap = array();
	$this->itemstoimport = array();
	$this->gbmap = array(0=>0);
	$this->qsmap = array();
	$this->qmap = array();
	$this->typemap = array();
	$this->toimportbytype = array();
	$this->qmodcnt = 0;
	$this->qsadded = 0;
	$this->qskippednoperm = 0;
	$this->qimgwarnings = 0;
	$this->qunresolvedrefs = 0;
	$this->oldqimgfiles = array();
	$this->isadmin = false;
	$this->isgrpadmin = false;
	$this->now = time();

	$DBH->beginTransaction();

	if (!empty($this->options['ownerid'])) {
		$this->importowner = $this->options['ownerid'];
	} else {
		$this->importowner = $userid;
	}
	if (!isset($this->options['userights'])) {
		$this->options['userights'] = -1;
	}
	if (!isset($this->options['importlib'])) {
		$this->options['importlib'] = 0;
    }
    if (!isset($this->options['skipcopyrighted'])) {
		$this->options['skipcopyrighted'] = 1;
    }

	$stm = $DBH->prepare("SELECT itemorder,blockcnt,ownerid,dates_by_lti FROM imas_courses WHERE id=?");
	$stm->execute(array($this->cid));
	list($itemorder, $this->blockcnt, $courseowner,$dates_by_lti) = $stm->fetch(PDO::FETCH_NUM);
	$courseitems = unserialize($itemorder);
	$this->dates_by_lti = $dates_by_lti;

	if (!empty($this->options['usecourseowner'])) {
		$this->importowner = $courseowner;
	}
	// Fail safe to non-admin permissions unless caller explicitly opts in
	$this->isadmin = !empty($this->options['isadmin']);
	$this->isgrpadmin = !$this->isadmin && !empty($this->options['isgrpadmin']);

	//set course options
	if (!empty($this->options['importcourseopt'])) {
		$this->importCourseOpt();
	}

	//import gbscheme and gbcats if importgbsetup is set
	//  we'll overwrite gbscheme, and delete any existing gbcats
	if (!empty($this->options['importgbsetup'])) {
		$this->importGBsetup();
	}

	//figure out which items to import; establishes $this->itemstoimport
	$this->extractItemsToImport($this->data['course']['itemorder']);

	//import questionset (question code)
	$this->importQuestionSet();

	//group items to export by type
	foreach ($this->itemstoimport as $itemtoimport) {
		if (!isset($this->toimportbytype[$this->data['items'][$itemtoimport]['type']])) {
			$this->toimportbytype[$this->data['items'][$itemtoimport]['type']] = array();
		}
		$this->toimportbytype[$this->data['items'][$itemtoimport]['type']][] = $itemtoimport;
	}

	//insert the inlinetext items
	if (isset($this->toimportbytype['InlineText'])) {
		$this->insertInline();
	}

	//insert the linkedtext items
	if (isset($this->toimportbytype['LinkedText'])) {
		$this->insertLinked();
	}

	//insert the Forum items
	if (isset($this->toimportbytype['Forum'])) {
		$this->insertForum();
	}

	//insert the wiki items
	if (isset($this->toimportbytype['Wiki'])) {
		$this->insertWiki();
	}


	//insert the Drill items
	if (isset($this->toimportbytype['Drill'])) {
		$this->insertDrill();
	}

	//insert the Assessment items
	if (isset($this->toimportbytype['Assessment'])) {
		$this->insertAssessment();
	}

	//add imas_items
	$exarr = array();
	foreach ($this->itemstoimport as $item) {
		$type = $this->data['items'][$item]['type'];
		$exarr[] = $this->cid;
		$exarr[] = $type;
		if ($type=='Calendar') {
			$exarr[] = 0;
		} else {
			$exarr[] = $this->typemap[$type][$item];
		}
	}
	$this->itemmap = array();
	if (count($exarr)>0) {
		$ph = Sanitize::generateQueryPlaceholdersGrouped($exarr,3);
		$stm = $DBH->prepare("INSERT INTO imas_items (courseid,itemtype,typeid) VALUES $ph");
		$stm->execute($exarr);
		$firstinsid = $DBH->lastInsertId();
		foreach ($this->itemstoimport as $k=>$tomapid) {
			$this->itemmap[$tomapid] = $firstinsid+$k;
		}
	}
	//add checked items from $this->data itemorder into courseitems and update blockcnt
	$db_fields['block'] = explode(',', $db_fields['block']);
	$this->copysub($this->data['course']['itemorder'], '0', $courseitems);

	//record new itemorder
	$stm = $DBH->prepare("UPDATE imas_courses SET itemorder=?,blockcnt=? WHERE id=?");
	$stm->execute(array(serialize($courseitems), $this->blockcnt, $this->cid));

	//import sticky posts, if present
	if (!empty($this->options['importstickyposts']) && isset($this->data['stickyposts']) && count($this->data['stickyposts'])>0) {
		$this->addStickyPosts();
	}

	//import offline, if present
	if (!empty($this->options['importoffline']) && isset($this->data['offline']) && count($this->data['offline'])>0) {
		$this->addOffline();
	}

	//import calendar items, if present
	if (!empty($this->options['importcalitems']) && isset($this->data['calitems']) && count($this->data['calitems'])>0) {
		$this->addCalitems();
	}

	$DBH->commit();

	// delete replaced question image files only now that the transaction is committed
	if (count($this->oldqimgfiles) > 0) {
		self::cleanupUnusedQimages($this->oldqimgfiles);
	}

	$out = array(
		'Questions Added'=>$this->qsadded,
		'Questions Updated'=>$this->qmodcnt
	);
	if ($this->qskippednoperm > 0) {
		$out[_('Question Updates Skipped (no permission to modify)')] = $this->qskippednoperm;
	}
	if ($this->qimgwarnings > 0) {
		$out[_('Question Images Failed to Rehost')] = $this->qimgwarnings;
	}
	if ($this->qunresolvedrefs > 0) {
		$out[_('Unresolved Question References')] = $this->qunresolvedrefs;
	}
	$out += array(
		'InlineText Imported'=>ecount($this->typemap['InlineText'] ?? 0),
		'Linked Imported'=>ecount($this->typemap['LinkedText'] ?? 0),
		'Forums Imported'=>ecount($this->typemap['Forum'] ?? 0),
		'Assessments Imported'=>ecount($this->typemap['Assessment'] ?? 0),
		'Drills Imported'=>ecount($this->typemap['Drill'] ?? 0),
		'Wikis Imported'=>ecount($this->typemap['Wiki'] ?? 0)
	);
	return $out;
}

//make a list of items to import
private function extractItemsToImport($items) {
	foreach ($items as $k=>$anitem) {
		if (is_array($anitem)) {
			$this->extractItemsToImport($anitem['items']);
		} else {
			if ($this->checked===true || array_search($anitem,$this->checked)!==FALSE) {
				$this->itemstoimport[] = $anitem;
			}
		}
	}
}
//get a list of questions from an assessment
private function getAssessQids($arr) {
	$qs = array();
	foreach ($arr as $v) {
		if (is_array($v)) {
			$v = array_values($v); // don't assume group is 0-indexed
			for ($i=(strpos($v[0],'|')!==false)?1:0;$i<count($v);$i++) {
				$qs[] = $v[$i];
			}
		} else {
			$qs[] = $v;
		}
	}
	return $qs;
}

//copy over checked items, remapped, into new course itemorder
private function copysub($items,$parent,&$addtoarr) {
	global $db_fields;
	foreach ($items as $k=>$anitem) {
		if (is_array($anitem)) {
			if ($this->checked===true || array_search($parent.'-'.($k+1),$this->checked)!==FALSE) { //copy block
				$newblock = array();
				$newblock['id'] = $this->blockcnt;
				$this->blockcnt++;
				foreach ($db_fields['block'] as $field) {
					$newblock[$field] = $anitem[$field];
				}
				$newblock['items'] = array();
				$this->copysub($anitem['items'],$parent.'-'.($k+1),$newblock['items']);
				$addtoarr[] = $newblock;
			} else {
				$this->copysub($anitem['items'],$parent.'-'.($k+1),$addtoarr);
			}
		} else {
			if ($this->checked===true || array_search($anitem,$this->checked)!==FALSE) {
				$addtoarr[] = $this->itemmap[$anitem];
			}
		}
	}
}

//if the global $mapusers is set, use it to map question owners
private function getMappedOwnerid($listedowner) {
	return self::resolveMappedOwnerid($listedowner, $this->data['sourceinstall'] ?? '', $this->importowner);
}

public static function resolveMappedOwnerid($listedowner, $sourceinstall, $defaultOwner) {
	if (isset($GLOBALS['mapusers']) && isset($GLOBALS['mapusers'][$sourceinstall][$listedowner])) {
		$mapped = $GLOBALS['mapusers'][$sourceinstall][$listedowner];
		return is_array($mapped) ? intval($mapped['id']) : intval($mapped);
	}
	return intval($defaultOwner);
}

private static $lastGenUid = 0;

/**
 * Normalize an existing uniqueid or generate a fresh positive BIGINT string.
 */
public static function normalizeUniqueId($uid, &$seq) {
	if (is_string($uid) || is_int($uid)) {
		$uid = trim((string) $uid);
	} else {
		$uid = '';
	}
	// must be a positive integer string that fits in a signed bigint;
	// anything else (0, blank, non-numeric, float, overflow) would be stored as 0 or clamped
	$trimmed = ltrim($uid, '0');
	if (!ctype_digit($uid) || $trimmed === '' || strlen($trimmed) > 19 ||
		(strlen($trimmed) == 19 && $trimmed > '9223372036854775807')
	) {
		$mt = microtime();
		$seq++;
		if (PHP_INT_SIZE >= 8) {
			// 10-digit unix timestamp + 6-digit microseconds; guaranteed strictly increasing
			$gen = (int)(substr($mt, 11) . substr($mt, 2, 6));
			if ($gen <= self::$lastGenUid) {
				$gen = self::$lastGenUid + 1;
			}
			self::$lastGenUid = $gen;
			return (string)$gen;
		}
		return substr($mt, 11) . substr($mt, 2, 2) . str_pad($seq, 5, '0', STR_PAD_LEFT);
	}
	return $trimmed;
}

/**
 * Check if the effective importing user has permission to update an existing non-deleted question.
 * Matches course/moddataset.php edit rules.
 */
public static function canEditQuestion($row, $ownerid, $ownerGroupid, $isAdmin, $isGrpAdmin) {
	if ($isAdmin) {
		return true;
	}
	$sameGroup = ($row['ownergroupid'] !== null && (int)$row['ownergroupid'] === (int)$ownerGroupid);
	if ($isGrpAdmin && $sameGroup) {
		return true;
	}
	if ((int)$row['ownerid'] === (int)$ownerid) {
		return true;
	}
	if ((int)$row['userights'] === 3 && $sameGroup) {
		return true;
	}
	if ((int)$row['userights'] > 3) {
		return true;
	}
	return false;
}

/**
 * Check if the effective user may change userights, license, and otherattribution on an existing question.
 */
public static function canChangeQuestionMeta($row, $ownerid, $ownerGroupid, $isAdmin, $isGrpAdmin) {
	if ($isAdmin) {
		return true;
	}
	$sameGroup = ($row['ownergroupid'] !== null && (int)$row['ownergroupid'] === (int)$ownerGroupid);
	if ($isGrpAdmin && $sameGroup) {
		return true;
	}
	if ((int)$row['ownerid'] === (int)$ownerid) {
		return true;
	}
	if ((int)$row['userights'] === 3 && $sameGroup) {
		return true;
	}
	return false;
}

/**
 * Import (insert or update) a batch of questions from an export's questionset array.
 * Caller manages any enclosing DB transaction.
 *
 * @param array $questionset  Map of export_qid => question record
 * @param array $qstoimport   List of export_qids in $questionset to import
 * @param array $options      Keys: ownerid, owner_groupid (the person who will be
 * 								assigned as owner of any new questions, and who must have permission
 * 								to update questions), isadmin (bool, default false),
 * 								isgrpadmin (bool, default false),
 *                            update (1=if newer, 2=force, -1/0=keep), force_requires_admin (bool),
 *                            userights (-1=from export, or 0/2/3/4), defuserights (default 2),
 *                            sourceinstall, now, assign_libid (int|null), resolve_refs (bool),
 *                            uid_seq_offset (int), skip_img_check (bool, default false)
 * @param array $qsmap        In/out map of export_qid => local imas_questionset.id
 * @return array              Counts and metadata: added, updated, skipped, skipped_noperm,
 *                            added_ids, toresolve, imgwarnings, unresolvedrefs,
 *                            oldqimgfiles (replaced/removed qimage filenames; pass to
 *                            cleanupUnusedQimages() after the enclosing transaction commits)
 */
public static function importQuestionBatch($questionset, $qstoimport, $options, &$qsmap = array()) {
	global $DBH, $db_fields, $userid, $groupid, $CFG;

	$result = array(
		'added' => 0,
		'updated' => 0,
		'skipped' => 0,
		'skipped_noperm' => 0,
		'added_ids' => array(),
		'toresolve' => array(),
		'imgwarnings' => 0,
		'unresolvedrefs' => 0,
		'oldqimgfiles' => array()
	);

	if (empty($questionset) || empty($qstoimport)) {
		return $result;
	}

	$now = !empty($options['now']) ? intval($options['now']) : time();
	$ownerid = !empty($options['ownerid']) ? intval($options['ownerid']) : intval($userid);
	$sourceinstall = $options['sourceinstall'] ?? '';
	$updateMode = isset($options['update']) ? intval($options['update']) : 1;
	$forceRequiresAdmin = !empty($options['force_requires_admin']);
	$optUserights = isset($options['userights']) ? intval($options['userights']) : -1;
	$defUserights = isset($options['defuserights']) ? intval($options['defuserights']) : 2;
	$defLicense = isset($CFG['GEN']['deflicense']) ? intval($CFG['GEN']['deflicense']) : 1;
	$assignLibId = array_key_exists('assign_libid', $options) ? $options['assign_libid'] : null;
	$resolveRefs = array_key_exists('resolve_refs', $options) ? (bool)$options['resolve_refs'] : true;
	$uidSeq = isset($options['uid_seq_offset']) ? intval($options['uid_seq_offset']) : 0;
	$skipImgCheck = !empty($options['skip_img_check']);

	// Resolve effective user's groupid if not explicitly provided
	if (isset($options['owner_groupid'])) {
		$ownerGroupid = intval($options['owner_groupid']);
	} else if ($ownerid === intval($userid)) {
		$ownerGroupid = intval($groupid ?? 0);
	} else {
		$ustm = $DBH->prepare("SELECT groupid FROM imas_users WHERE id=?");
		$ustm->execute(array($ownerid));
		$urow = $ustm->fetch(PDO::FETCH_ASSOC);
		$ownerGroupid = $urow ? intval($urow['groupid']) : 0;
	}

	// Fail safe to non-admin permissions unless caller explicitly opts in
	$isAdmin = !empty($options['isadmin']);
	$isGrpAdmin = !$isAdmin && !empty($options['isgrpadmin']);

	// Normalize uniqueids, merge deprecated qcontrol/answer into control, and deduplicate within this batch
	$qstoimport = array_values(array_unique($qstoimport));
	$qsuidmap = array();
	$uidalias = array();
	$uniqueqstoimport = array();
	foreach ($qstoimport as $qsid) {
		if (!isset($questionset[$qsid]) || !is_array($questionset[$qsid])) {
			continue;
		}
		$thisuid = self::normalizeUniqueId($questionset[$qsid]['uniqueid'] ?? '', $uidSeq);
		$questionset[$qsid]['uniqueid'] = $thisuid;
		if (isset($qsuidmap[$thisuid])) {
			// same uniqueid appears under multiple export ids; only import the first
			// and alias the others to it once local ids are known
			$uidalias[$qsid] = $qsuidmap[$thisuid];
		} else {
			$hasLegacyControl = false;
			$control = isset($questionset[$qsid]['control']) ? (string)$questionset[$qsid]['control'] : '';
			if (isset($questionset[$qsid]['qcontrol']) && trim((string)$questionset[$qsid]['qcontrol']) !== '') {
				$control = ($control !== '' ? $control . "\n\n" : '') . $questionset[$qsid]['qcontrol'];
				$hasLegacyControl = true;
			}
			if (isset($questionset[$qsid]['answer']) && trim((string)$questionset[$qsid]['answer']) !== '') {
				$control = ($control !== '' ? $control . "\n\n" : '') . $questionset[$qsid]['answer'];
				$hasLegacyControl = true;
			}
			if ($hasLegacyControl) {
				$questionset[$qsid]['control'] = $control;
			}
			$questionset[$qsid]['qcontrol'] = '';
			$questionset[$qsid]['answer'] = '';

			$qsuidmap[$thisuid] = $qsid;
			$uniqueqstoimport[] = $qsid;
		}
	}
	if (count($uniqueqstoimport) == 0) {
		return $result;
	}

	$allowedFields = is_array($db_fields['questionset'])
		? $db_fields['questionset']
		: explode(',', $db_fields['questionset']);
	$allowedSet = array_flip($allowedFields);

	$fieldDefaults = array(
		'uniqueid' => '0',
		'adddate' => $now,
		'lastmoddate' => $now,
		'ownerid' => $ownerid,
		'author' => '',
		'userights' => $defUserights,
		'description' => '',
		'qtype' => 'number',
		'control' => '',
		'qcontrol' => '',
		'qtext' => '',
		'answer' => '',
		'hasimg' => 0,
		'extref' => '',
		'deleted' => 0,
		'broken' => 0,
		'replaceby' => 0,
		'solution' => '',
		'solutionopts' => 6,
		'license' => $defLicense,
		'ancestorauthors' => '',
		'otherattribution' => '',
		'a11yalttype' => 0,
		'a11yalt' => 0
	);

	// Look up existing questions by uniqueid, joined with owner's groupid for permission checks
	$ph = Sanitize::generateQueryPlaceholders($qsuidmap);
	$stm = $DBH->prepare(
		"SELECT iq.id, iq.uniqueid, iq.lastmoddate, iq.deleted, iq.ownerid, iq.userights, " .
		"iq.license, iq.otherattribution, iq.hasimg, iu.groupid AS ownergroupid " .
		"FROM imas_questionset AS iq " .
		"LEFT JOIN imas_users AS iu ON iq.ownerid = iu.id " .
		"WHERE iq.uniqueid IN ($ph)"
	);
	$stm->execute(array_keys($qsuidmap));

	$existingSeen = array();
	$qimgs = array();
	$updateStmCache = array();
	$updatedQsetIds = array();

	while ($row = $stm->fetch(PDO::FETCH_ASSOC)) {
		$exportqid = $qsuidmap[$row['uniqueid']];
		if (isset($existingSeen[$exportqid])) {
			continue; // keep first match if duplicate uniqueids exist locally
		}
		$existingSeen[$exportqid] = true;
		$qsmap[$exportqid] = (int)$row['id'];

		$q = $questionset[$exportqid];
		$exportlastmod = isset($q['lastmoddate']) ? intval($q['lastmoddate']) : 0;
		$canEdit = self::canEditQuestion($row, $ownerid, $ownerGroupid, $isAdmin, $isGrpAdmin);
		$canChangeMeta = self::canChangeQuestionMeta($row, $ownerid, $ownerGroupid, $isAdmin, $isGrpAdmin);

		$shouldUpdate = false;
		if ($row['deleted'] == 1) {
			$shouldUpdate = true;
		} else if ($updateMode == 2) {
			if ($forceRequiresAdmin ? $isAdmin : $canEdit) {
				$shouldUpdate = true;
			} else {
				$result['skipped_noperm']++;
			}
		} else if ($updateMode == 1 && $exportlastmod > (int)$row['lastmoddate']) {
			if ($canEdit) {
				$shouldUpdate = true;
			} else {
				$result['skipped_noperm']++;
			}
		}

		if (!$shouldUpdate) {
			$result['skipped']++;
			continue;
		}

		// Build fields to update (preserve omitted optional fields on existing questions)
		$hasExportImgs = (!empty($q['qimgs']) && is_array($q['qimgs']));
		$q['hasimg'] = $hasExportImgs ? 1 : 0;
		if ($row['deleted'] == 0) {
			// don't change owner unless undeleting
			$q['ownerid'] = (int)$row['ownerid'];
			if (!$canChangeMeta) {
				// preserve rights/license/attribution when non-owner edits open-mod question
				$q['userights'] = (int)$row['userights'];
				$q['license'] = (int)$row['license'];
				$q['otherattribution'] = $row['otherattribution'];
			}
		} else {
			$q['ownerid'] = self::resolveMappedOwnerid($q['ownerid'] ?? 0, $sourceinstall, $ownerid);
			$q['adddate'] = $now;
		}
		// stamp with local time, not the exporting site's, so other installs pulling from this one see the change
		$q['lastmoddate'] = $now;
		$q['deleted'] = 0;
		if (isset($q['userights']) && !in_array((int)$q['userights'], array(0, 2, 3, 4), true)) {
			$q['userights'] = (int)$row['userights'];
		}

		$updFields = array();
		foreach ($allowedFields as $f) {
			if ($f === 'uniqueid') {
				continue;
			}
			if ($f === 'adddate' && $row['deleted'] == 0) {
				continue; // preserve original adddate on update
			}
			if ($f === 'replaceby') {
				continue; // never overwrite local replaceby with a foreign server's ID
			}
			if ($f === 'ownerid' || $f === 'lastmoddate' || $f === 'deleted' || $f === 'hasimg' || array_key_exists($f, $q)) {
				$updFields[] = $f;
			}
		}
		$cacheKey = implode(',', $updFields);
		if (!isset($updateStmCache[$cacheKey])) {
			$sets = implode('=?,', $updFields) . '=?';
			$updateStmCache[$cacheKey] = $DBH->prepare("UPDATE imas_questionset SET $sets WHERE id=?");
		}
		$exarr = array();
		foreach ($updFields as $f) {
			if ($f === 'a11yalt') {
				// defer numeric mapping to resolveQuestionReferences
				$exarr[] = 0;
			} else if ($f === 'extref') {
				$exarr[] = self::sanitizeExtref(array_key_exists($f, $q) ? $q[$f] : '');
			} else {
				$exarr[] = array_key_exists($f, $q) ? $q[$f] : ($fieldDefaults[$f] ?? '');
			}
		}
		$exarr[] = $row['id'];
		$updateStmCache[$cacheKey]->execute($exarr);
		$updatedQsetIds[] = (int)$row['id'];
		$result['updated']++;

		$needsResolve = !empty($q['dependencies'])
			|| strpos($q['control'] ?? '', 'includecodefrom(EID') !== false
			|| strpos($q['qtext'] ?? '', 'includeqtextfrom(EID') !== false
			|| (!empty($q['a11yalttype']) && isset($q['a11yalt']));
		if ($needsResolve) {
			$result['toresolve'][$row['id']] = array(
				'a11yalttype' => intval($q['a11yalttype'] ?? 0),
				'a11yalt' => isset($q['a11yalt']) ? $q['a11yalt'] : null
			);
		}
		if ($hasExportImgs) {
			$qimgs[$exportqid] = $q['qimgs'];
		} else if (!empty($row['hasimg'])) {
			$qimgs[$exportqid] = array();
		}
	}

	// Figure out which questions we need to insert
	$qstoadd = array_values(array_diff($uniqueqstoimport, array_keys($existingSeen)));
	if (count($qstoadd) > 0) {
		// Determine union of columns across questions to insert, always including core metadata
		$insertFieldSet = array(
			'uniqueid' => true,
			'adddate' => true,
			'lastmoddate' => true,
			'ownerid' => true,
			'userights' => true,
			'deleted' => true,
			'hasimg' => true
		);
		foreach ($qstoadd as $exportqid) {
			foreach (array_keys($questionset[$exportqid]) as $k) {
				if (isset($allowedSet[$k]) && $k !== 'replaceby') {
					$insertFieldSet[$k] = true;
				}
			}
		}
		$insertFields = array();
		foreach ($allowedFields as $f) {
			if (isset($insertFieldSet[$f])) {
				$insertFields[] = $f;
			}
		}

		$exarr = array();
		$tomap = array();
		$colCount = count($insertFields);
		$insertSqlPrefix = "INSERT INTO imas_questionset (" . implode(',', $insertFields) . ") VALUES ";

		$flushInsert = function() use (&$exarr, &$tomap, $colCount, $insertSqlPrefix, $DBH, &$qsmap, &$result, $questionset) {
			if (count($exarr) == 0) {
				return;
			}
			$ph = Sanitize::generateQueryPlaceholdersGrouped($exarr, $colCount);
			$stm = $DBH->prepare($insertSqlPrefix . $ph);
			$stm->execute($exarr);
			$firstqsid = (int)$DBH->lastInsertId();
			foreach ($tomap as $k => $tomapeqid) {
				$localId = $firstqsid + $k;
				$qsmap[$tomapeqid] = $localId;
				$result['added_ids'][] = $localId;
				$q = $questionset[$tomapeqid];
				$needsResolve = !empty($q['dependencies'])
					|| strpos($q['control'] ?? '', 'includecodefrom(EID') !== false
					|| strpos($q['qtext'] ?? '', 'includeqtextfrom(EID') !== false
					|| (!empty($q['a11yalttype']) && isset($q['a11yalt']));
				if ($needsResolve) {
					$result['toresolve'][$localId] = array(
						'a11yalttype' => intval($q['a11yalttype'] ?? 0),
						'a11yalt' => isset($q['a11yalt']) ? $q['a11yalt'] : null
					);
				}
			}
			$tomap = array();
			$exarr = array();
		};

		foreach ($qstoadd as $exportqid) {
			$q = $questionset[$exportqid];
			$hasExportImgs = (!empty($q['qimgs']) && is_array($q['qimgs']));
			$q['ownerid'] = self::resolveMappedOwnerid($q['ownerid'] ?? 0, $sourceinstall, $ownerid);
			$q['adddate'] = $now;
			$q['lastmoddate'] = $now;
			$q['deleted'] = 0;
			$q['hasimg'] = $hasExportImgs ? 1 : 0;
			if ($optUserights > -1) {
				$q['userights'] = $optUserights;
			} else if (!isset($q['userights']) || !in_array((int)$q['userights'], array(0, 2, 3, 4), true)) {
				$q['userights'] = $defUserights;
			} else {
				$q['userights'] = (int)$q['userights'];
			}
			$questionset[$exportqid]['ownerid'] = $q['ownerid'];

			$tomap[] = $exportqid;
			foreach ($insertFields as $f) {
				if ($f === 'a11yalt') {
					$exarr[] = 0;
				} else if ($f === 'extref') {
					$exarr[] = self::sanitizeExtref(array_key_exists($f, $q) ? $q[$f] : '');
				} else {
					$exarr[] = array_key_exists($f, $q) ? $q[$f] : ($fieldDefaults[$f] ?? '');
				}
			}
			if ($hasExportImgs) {
				$qimgs[$exportqid] = $q['qimgs'];
			}
			if (count($exarr) > 2000) {
				$flushInsert();
			}
		}
		$flushInsert();
		$result['added'] = count($qstoadd);
	}

	// export ids that shared a uniqueid with an imported question map to the same local question
	foreach ($uidalias as $dupqid => $canonqid) {
		if (isset($qsmap[$canonqid])) {
			$qsmap[$dupqid] = $qsmap[$canonqid];
		}
	}

	// sync question images (diff by var + md5/ETag, avoid unnecessary downloads/uploads).
	// Replaced/removed files are not deleted here: the caller's transaction could still roll back
	// and restore rows pointing at them. Callers pass oldqimgfiles to cleanupUnusedQimages() after commit.
	$oldQimgCandidates = array();
	foreach ($qimgs as $eqsid => $qimgarr) {
		if (!isset($qsmap[$eqsid])) {
			continue;
		}
		$result['imgwarnings'] += self::syncQuestionImages($qsmap[$eqsid], $qimgarr, $oldQimgCandidates, $skipImgCheck);
	}
	$result['oldqimgfiles'] = array_keys($oldQimgCandidates);

	// add library items for inserted questions when a target single library is specified (course item import)
	if ($assignLibId !== null && count($qstoadd) > 0) {
		$exarr = array();
		foreach ($qstoadd as $exportqid) {
			$exarr[] = intval($assignLibId);
			$exarr[] = $qsmap[$exportqid];
			$exarr[] = $questionset[$exportqid]['ownerid'];
			$exarr[] = $now;
		}
		if (count($exarr) > 0) {
			$ph = Sanitize::generateQueryPlaceholdersGrouped($exarr, 4);
			$stm = $DBH->prepare("INSERT INTO imas_library_items (libid,qsetid,ownerid,lastmoddate) VALUES $ph");
			$stm->execute($exarr);
		}
	}

	// resolve include___from and a11yalt dependencies immediately if requested
	if ($resolveRefs && count($result['toresolve']) > 0) {
		$result['unresolvedrefs'] = self::resolveQuestionReferences($result['toresolve'], $qsmap);
		$result['toresolve'] = array();
	}

	// sync updated and inserted questions into imas_qsearch
	$qsearchSyncList = array_merge($updatedQsetIds, $result['added_ids']);
	if (count($qsearchSyncList) > 0) {
		require_once __DIR__ . '/../includes/qsearchsync.php';
		qsearchSyncIds($DBH, $qsearchSyncList);
	}

	return $result;
}

/**
 * Send a lightweight HTTP HEAD request to fetch a remote image's MD5 from its ETag header
 * (served by S3, CloudFront, etc.), or '' if unavailable.
 */
private static function getRemoteImageMd5($url) {
	$u = parse_url($url);
	if ($u === false || empty($u['host']) || isset($u['user']) || isset($u['pass'])) {
		return '';
	}
	$scheme = strtolower($u['scheme'] ?? '');
	if ($scheme !== 'http' && $scheme !== 'https') {
		return '';
	}
	$ctx = stream_context_create(array('http' => array('method' => 'HEAD', 'timeout' => 10)));
	@file_get_contents($url, false, $ctx);
	// $http_response_header is deprecated as of PHP 8.5; only fall back to it before 8.4
	$hdrs = function_exists('http_get_last_response_headers') ? http_get_last_response_headers() : ($http_response_header ?? array());
	$etag = '';
	if (!empty($hdrs) && is_array($hdrs)) {
		foreach ($hdrs as $hdr) {
			if (stripos($hdr, 'etag:') === 0) {
				$val = trim(substr($hdr, 5));
				if (preg_match('/^"?([0-9a-f]{32})"?$/i', $val, $m)) {
					$etag = strtolower($m[1]);
				} else {
					$etag = '';
				}
			}
		}
	}
	return $etag;
}

/**
 * Sanitize an imported question's extref string (~~-separated label!!url!!captioned!!descr).
 */
private static function sanitizeExtref($extref) {
	if (!is_string($extref) || trim($extref) === '') {
		return '';
	}
	$clean = array();
	foreach (explode('~~', $extref) as $entry) {
		$parts = explode('!!', $entry);
		if (count($parts) < 2) {
			continue;
		}
		$type = Sanitize::simpleString($parts[0]);
		$url = Sanitize::url(trim($parts[1]));
		if ($url === '' || !preg_match('/^https?:\/\//i', $url)) {
			continue;
		}
		$out = array($type, $url);
		if (isset($parts[2])) {
			$out[] = intval($parts[2]);
		}
		if (isset($parts[3])) {
			$out[] = str_replace(array('!!', '~~'), '', Sanitize::stripHtmlTags($parts[3]));
		}
		$clean[] = implode('!!', $out);
	}
	return implode('~~', $clean);
}

/**
 * Download an image URL to a temp file, validate image type, and sanitize SVGs.
 * @return array|false  array($tmpPath, $ext) or false on failure
 */
private static function downloadQuestionImage($url) {
	require_once __DIR__ . '/../includes/filehandler.php';
	if (!is_safe_outbound_url($url)) {
		return false;
	}
	$u = parse_url($url);
	$maxBytes = 20 * 1024 * 1024;
	$ctx = stream_context_create(array('http' => array('timeout' => 30, 'follow_location' => 0)));
	$data = @file_get_contents($url, false, $ctx, 0, $maxBytes + 1);
	if ($data === false || strlen($data) === 0 || strlen($data) > $maxBytes) {
		return false;
	}
	$tmp = tempnam(sys_get_temp_dir(), 'qimg');
	if ($tmp === false || file_put_contents($tmp, $data) === false) {
		if ($tmp !== false) { @unlink($tmp); }
		return false;
	}
	unset($data);

	$extmap = array(
		IMAGETYPE_GIF => array('gif'),
		IMAGETYPE_JPEG => array('jpg', 'jpeg'),
		IMAGETYPE_PNG => array('png'),
		IMAGETYPE_WEBP => array('webp'),
		IMAGETYPE_BMP => array('bmp')
	);
	$urlext = strtolower(pathinfo($u['path'] ?? '', PATHINFO_EXTENSION));
	$info = @getimagesize($tmp);
	if ($info !== false && isset($extmap[$info[2]])) {
		$ext = in_array($urlext, $extmap[$info[2]], true) ? $urlext : $extmap[$info[2]][0];
		return array($tmp, $ext);
	}
	$isSvg = false;
	if (function_exists('mime_content_type')) {
		$mime = (string)@mime_content_type($tmp);
		if (strpos($mime, 'svg') !== false) {
			$isSvg = true;
		}
	}
	if (!$isSvg && $urlext === 'svg') {
		$head = file_get_contents($tmp, false, null, 0, 1024);
		if ($head !== false && stripos($head, '<svg') !== false) {
			$isSvg = true;
		}
	}
	if ($isSvg) {
		require_once __DIR__ . '/../includes/svg-sanitizer/svgcleaner.php';
		sanitizeSvg(array('name' => 'image.svg', 'tmp_name' => $tmp));
		if (filesize($tmp) > 0) {
			return array($tmp, 'svg');
		}
	}
	@unlink($tmp);
	return false;
}

/**
 * Sync a question's imas_qimages to match an imported qimgs array.
 * Keeps unchanged images without re-uploading (using URL or MD5 comparison, with
 * fallback for older exports without an md5 field), avoids filename collisions,
 * deletes old files only when unused by any other question, and keeps hasimg accurate.
 *
 * @param int        $qsetid             Local imas_questionset.id
 * @param array      $incomingImgs       List of ['var'=>..., 'filename'=>url, 'alttext'=>..., 'md5'=>optional]
 * @param array|null $deferredOldFns     Optional associative set (passed by ref) to batch unused-file deletion across questions
 * @param bool       $skipImgChangeCheck When true, treat an existing image with the same base filename as unchanged without checking MD5/ETag (still updates if filename changed or image is new)
 * @return int                           Number of image download/storage failures
 */
public static function syncQuestionImages($qsetid, $incomingImgs, &$deferredOldFns = null, $skipImgChangeCheck = false) {
	global $DBH;

	$warnings = 0;
	$qsetid = (int)$qsetid;
	$stm = $DBH->prepare("SELECT id, var, filename, alttext FROM imas_qimages WHERE qsetid=?");
	$stm->execute(array($qsetid));
	$existing = array();
	$extraDups = array();
	while ($row = $stm->fetch(PDO::FETCH_ASSOC)) {
		if (!isset($existing[$row['var']])) {
			$existing[$row['var']] = $row;
		} else {
			$extraDups[] = $row;
		}
	}

	$wanted = array();
	$oldFilenames = array();
	$updAltStm = null;
	$updRowStm = null;
	$insRowStm = null;

	foreach ($incomingImgs as $img) {
		if (!is_array($img) || empty($img['filename']) || !isset($img['var'])) {
			continue;
		}
		$var = preg_replace('/[^\w\[\]]/', '', (string)$img['var']);
		if ($var === '' || isset($wanted[$var])) {
			continue;
		}
		$wanted[$var] = true;
		$url = (string)$img['filename'];
		$alt = Sanitize::stripHtmlTags((string)($img['alttext'] ?? ''));
		$incomingMd5 = (isset($img['md5']) && is_string($img['md5']) && preg_match('/^[0-9a-f]{32}$/i', trim($img['md5'])))
			? strtolower(trim($img['md5']))
			: '';

		$existingMd5 = null;
		if (isset($existing[$var])) {
			$ex = $existing[$var];
			// Fast path 1: exact same URL (e.g. re-importing from same install/bucket)
			$unchanged = ($url === $ex['filename'] || $url === getqimageurl($ex['filename'], true));
			// Fast path 1b: if caller opted to skip image change checks, treat matching base filename as unchanged
			if (!$unchanged && $skipImgChangeCheck) {
				$urlBase = basename(rawurldecode((string)(parse_url($url, PHP_URL_PATH) ?: '')));
				if (preg_match('/^https?:\/\//i', $ex['filename'])) {
					$exBase = basename(rawurldecode((string)(parse_url($ex['filename'], PHP_URL_PATH) ?: '')));
				} else {
					$exBase = basename($ex['filename']);
				}
				if ($urlBase !== '' && $urlBase === $exBase) {
					$unchanged = true;
				}
			}
			// Fast path 2: compare MD5 (from export field, or remote ETag HEAD when export omitted md5)
			if (!$unchanged) {
				$existingMd5 = getqimagemd5($ex['filename']);
				if ($existingMd5 !== '') {
					if ($incomingMd5 === '') {
						$incomingMd5 = self::getRemoteImageMd5($url);
					}
					if ($incomingMd5 !== '' && $existingMd5 === $incomingMd5) {
						$unchanged = true;
					}
				}
			}
			if ($unchanged) {
				if ($ex['alttext'] !== $alt) {
					if ($updAltStm === null) {
						$updAltStm = $DBH->prepare("UPDATE imas_qimages SET alttext=? WHERE id=?");
					}
					$updAltStm->execute(array($alt, $ex['id']));
				}
				continue;
			}
		}

		// Need to download the image
		$dl = self::downloadQuestionImage($url);
		if ($dl === false) {
			$warnings++;
			continue; // keep whatever existing image is there rather than wiping it
		}
		list($tmp, $ext) = $dl;

		// Fallback check when neither export md5 nor remote ETag was available: compare downloaded MD5 to existing
		if (isset($existing[$var]) && $incomingMd5 === '' && $existingMd5 !== null && $existingMd5 !== '') {
			$tmpMd5 = @md5_file($tmp);
			if ($tmpMd5 !== false && strtolower($tmpMd5) === $existingMd5) {
				if ($existing[$var]['alttext'] !== $alt) {
					if ($updAltStm === null) {
						$updAltStm = $DBH->prepare("UPDATE imas_qimages SET alttext=? WHERE id=?");
					}
					$updAltStm->execute(array($alt, $existing[$var]['id']));
				}
				@unlink($tmp);
				continue;
			}
		}

		// Build a clean stem (strip any leading qsetid prefix from older exports)
		$urlPath = (string)(parse_url($url, PHP_URL_PATH) ?: '');
		$base = basename(rawurldecode($urlPath));
		$stem = pathinfo($base, PATHINFO_FILENAME);
		$stem = preg_replace('/^\d+-/', '', $stem);
		$stem = substr(preg_replace('/[^A-Za-z0-9_\-]/', '', $stem), 0, 60);
		if ($stem === '') {
			$stem = 'image';
		}

		$newfn = storeqimagefile($tmp, $stem . '.' . $ext);
		@unlink($tmp);
		if ($newfn === false) {
			$warnings++;
			continue;
		}

		if (isset($existing[$var])) {
			if ($updRowStm === null) {
				$updRowStm = $DBH->prepare("UPDATE imas_qimages SET filename=?, alttext=? WHERE id=?");
			}
			$updRowStm->execute(array($newfn, $alt, $existing[$var]['id']));
			$oldFilenames[$existing[$var]['filename']] = true;
		} else {
			if ($insRowStm === null) {
				$insRowStm = $DBH->prepare("INSERT INTO imas_qimages (qsetid, var, filename, alttext) VALUES (?, ?, ?, ?)");
			}
			$insRowStm->execute(array($qsetid, $var, $newfn, $alt));
		}
	}

	// Delete any existing image rows whose var is no longer in the imported question (plus any duplicate rows)
	$delRows = $extraDups;
	foreach ($existing as $var => $row) {
		if (!isset($wanted[$var])) {
			$delRows[] = $row;
		}
	}
	if (count($delRows) > 0) {
		$delStm = $DBH->prepare("DELETE FROM imas_qimages WHERE id=?");
		foreach ($delRows as $row) {
			$delStm->execute(array($row['id']));
			$oldFilenames[$row['filename']] = true;
		}
	}

	// Remove stored image files that are no longer referenced by any question (or defer for batch delete)
	if (count($oldFilenames) > 0) {
		if (is_array($deferredOldFns)) {
			foreach (array_keys($oldFilenames) as $oldFn) {
				$deferredOldFns[$oldFn] = true;
			}
		} else {
			self::cleanupUnusedQimages(array_keys($oldFilenames));
		}
	}

	// Keep imas_questionset.hasimg consistent with remaining imas_qimages rows
	$hstm = $DBH->prepare("SELECT COUNT(*) FROM imas_qimages WHERE qsetid=?");
	$hstm->execute(array($qsetid));
	$actualHasImg = ((int)$hstm->fetchColumn() > 0) ? 1 : 0;
	$ustm = $DBH->prepare("UPDATE imas_questionset SET hasimg=? WHERE id=?");
	$ustm->execute(array($actualHasImg, $qsetid));

	return $warnings;
}

/**
 * Delete stored qimage files that are no longer referenced in imas_qimages (batched on S3).
 * Call only after the transaction that removed the references has committed.
 */
public static function cleanupUnusedQimages($filenames) {
	global $DBH;
	$candidates = array();
	foreach ($filenames as $fn) {
		if (is_string($fn) && $fn !== '' && substr($fn, 0, 4) !== 'http') {
			$candidates[$fn] = true;
		}
	}
	if (count($candidates) === 0) {
		return;
	}
	$stillUsed = array();
	foreach (array_chunk(array_keys($candidates), 500) as $chunk) {
		$ph = Sanitize::generateQueryPlaceholders($chunk);
		$stm = $DBH->prepare("SELECT DISTINCT filename FROM imas_qimages WHERE filename IN ($ph)");
		$stm->execute($chunk);
		while ($row = $stm->fetch(PDO::FETCH_NUM)) {
			$stillUsed[$row[0]] = true;
		}
	}
	$toDelete = array();
	foreach (array_keys($candidates) as $fn) {
		if (!isset($stillUsed[$fn])) {
			$toDelete[] = $fn;
		}
	}
	if (count($toDelete) > 0) {
		deleteqimages($toDelete);
	}
}

/**
 * Resolve includecodefrom(EID...), includeqtextfrom(EID...), and a11yalt references
 * across a complete export_qid => local_qsetid map.
 *
 * @param array $toresolve  Map of local_qsetid => ['a11yalttype' => int, 'a11yalt' => export_qid|null]
 * @param array $qsmap      Complete map of export_qid => local_qsetid
 * @return int              Number of unresolved reference occurrences
 */
public static function resolveQuestionReferences($toresolve, $qsmap) {
	global $DBH;
	if (empty($toresolve)) {
		return 0;
	}
	$unresolved = 0;
	$upd = $DBH->prepare("UPDATE imas_questionset SET control=?, qtext=?, a11yalt=? WHERE id=?");
	$chunks = array_chunk(array_keys($toresolve), 500);
	foreach ($chunks as $ids) {
		$ph = Sanitize::generateQueryPlaceholders($ids);
		$stm = $DBH->prepare("SELECT id, control, qtext FROM imas_questionset WHERE id IN ($ph)");
		$stm->execute($ids);
		while ($row = $stm->fetch(PDO::FETCH_ASSOC)) {
			$localId = $row['id'];
			$meta = $toresolve[$localId] ?? array('a11yalttype' => 0, 'a11yalt' => null);
			$control = preg_replace_callback('/includecodefrom\(EID(\d+)\)/',
				function($matches) use ($qsmap, &$unresolved) {
					if (isset($qsmap[$matches[1]])) {
						return "includecodefrom(" . $qsmap[$matches[1]] . ")";
					}
					$unresolved++;
					return $matches[0];
				}, $row['control']);
			$qtext = preg_replace_callback('/includeqtextfrom\(EID(\d+)\)/',
				function($matches) use ($qsmap, &$unresolved) {
					if (isset($qsmap[$matches[1]])) {
						return "includeqtextfrom(" . $qsmap[$matches[1]] . ")";
					}
					$unresolved++;
					return $matches[0];
				}, $row['qtext']);
			$a11yalt = 0;
			if (!empty($meta['a11yalttype']) && $meta['a11yalt'] !== null && $meta['a11yalt'] !== '') {
				if (isset($qsmap[$meta['a11yalt']])) {
					$a11yalt = intval($qsmap[$meta['a11yalt']]);
				} else {
					$unresolved++;
				}
			}
			$upd->execute(array($control, $qtext, $a11yalt, $localId));
		}
	}
	return $unresolved;
}

private function importCourseOpt() {
	global $DBH, $db_fields, $CFG;

	$db_fields['course'] = explode(',', $db_fields['course']);
	$sets = array();
	$exarr = array();
	if (!isset($CFG['CPS'])) { $CFG['CPS'] = array();}
	foreach ($db_fields['course'] as $field) {
		if ($field == 'UIver') { continue; } // don't want to overwrite course ver in import
		//check if in export, and if CFG allows setting
		if (isset($this->data['course'][$field]) && (!isset($CFG['CPS'][$field]) || $CFG['CPS'][$field][1]!=0)) {
			$sets[] = $field.'=?';
			$exarr[] = $this->data['course'][$field];
		}
	}
	if (count($sets)>0) {
		$exarr[] = $this->cid;
		$stm = $DBH->prepare("UPDATE imas_courses SET ".implode(',',$sets)." WHERE id=?");
		$stm->execute($exarr);
	}
}

private function importGBsetup() {
	global $DBH, $db_fields;

	//clear any existing gbcats
	$stm = $DBH->prepare("DELETE FROM imas_gbcats WHERE courseid=?");
	$stm->execute(array($this->cid));

	if (count($this->data['gbcats'])>0) {
		//unset any fields we don't have
		$db_fields['gbcats'] = explode(',', $db_fields['gbcats']);
		//only keep values in db_fields that are also keys of first gb_cat
		$db_fields['gbcats'] = array_values(array_intersect($db_fields['gbcats'], array_keys(reset($this->data['gbcats']))));
		$exarr = array();
		foreach ($this->data['gbcats'] as $i=>$row) {
			$exarr[] = $this->cid;
			foreach ($db_fields['gbcats'] as $field) {
				$exarr[] = $row[$field];
			}
		}
		$ph = Sanitize::generateQueryPlaceholdersGrouped($exarr,count($db_fields['gbcats'])+1);
		$stm = $DBH->prepare("INSERT INTO imas_gbcats (courseid,".implode(',',$db_fields['gbcats']).") VALUES $ph");
		$stm->execute($exarr);
		$firstgbcat = $DBH->lastInsertId();
		//map by insertion order rather than assuming keys are 1,2,3...
		//export keys start at 1 since 0 means the default category; never remap 0
		$pos = 0;
		foreach ($this->data['gbcats'] as $i=>$row) {
			if ($i != 0) {
				$this->gbmap[$i] = $firstgbcat+$pos;
			}
			$pos++;
		}
	}

	//replace gbscheme
	$db_fields['gbscheme'] = explode(',', $db_fields['gbscheme']);
	$sets = array();
	$exarr = array();
	require_once __DIR__ . '/../includes/gbmode.php';
	foreach ($db_fields['gbscheme'] as $field) {
		if (isset($this->data['gbscheme'][$field])) {
			$sets[] = $field.'=?';
			if ($field == 'defgbmode') {
				if (empty($this->data['gbscheme']['gbmodev'])) {
					//older export file, legacy decimal format
					$exarr[] = gbmodeFromLegacy($this->data['gbscheme'][$field]);
				} else {
					$exarr[] = ((int) $this->data['gbscheme'][$field]) & GBMODE_MASK;
				}
				continue;
			}
			$exarr[] = $this->data['gbscheme'][$field];
		}
	}
	if (count($sets)>0) {
		$exarr[] = $this->cid;
		$stm = $DBH->prepare("UPDATE imas_gbscheme SET ".implode(',',$sets)." WHERE courseid=?");
		$stm->execute($exarr);
	}
}

private function importQuestionSet() {
	if (!isset($this->data['questionset']) || count($this->data['questionset'])==0) {
		return;
	}
	//figure out what questionsets we're importing by looping through items
	$qstoimport = array();
	foreach ($this->itemstoimport as $item) {
		if ($this->data['items'][$item]['type']=='Assessment') {
			$qids = $this->getAssessQids($this->data['items'][$item]['data']['itemorder']);
			foreach ($qids as $qid) {
				// note: questionsetid here is an index into the export's questionset array, so 0 is valid
				if (!isset($this->data['questions'][$qid]['questionsetid'])) {
					continue; // malformed export: missing question
				}
				$qsid = $this->data['questions'][$qid]['questionsetid'];
				if (!isset($this->data['questionset'][$qsid])) {
					continue; // malformed export: question references a missing questionset
				}
				if (($this->data['questionset'][$qsid]['license'] ?? 1) == 0 && $this->options['skipcopyrighted']) {
					continue; // skip it
				}
				$qstoimport[] = $qsid;
				if (isset($this->data['questionset'][$qsid]['dependencies'])) {
					$qstoimport = array_merge($qstoimport, $this->data['questionset'][$qsid]['dependencies']);
				}
			}
		} else if ($this->data['items'][$item]['type']=='Drill') {
			$qstoimport = array_merge($qstoimport, $this->data['items'][$item]['data']['itemids']);
		}
	}
	if (count($qstoimport)==0) {
		return;
	}

	$res = self::importQuestionBatch($this->data['questionset'], $qstoimport, array(
		'ownerid' => $this->importowner,
		'isadmin' => $this->isadmin,
		'isgrpadmin' => $this->isgrpadmin,
		'update' => $this->options['update'],
		'force_requires_admin' => true,
		'userights' => $this->options['userights'],
		'sourceinstall' => $this->data['sourceinstall'] ?? '',
		'now' => $this->now,
		'assign_libid' => $this->options['importlib'],
		'resolve_refs' => true,
		'skip_img_check' => !empty($this->options['skip_img_check'])
	), $this->qsmap);

	$this->qsadded = $res['added'];
	$this->qmodcnt = $res['updated'];
	$this->qskippednoperm = $res['skipped_noperm'];
	$this->qimgwarnings = $res['imgwarnings'];
	$this->qunresolvedrefs = $res['unresolvedrefs'];
	$this->oldqimgfiles = $res['oldqimgfiles'];
}

private function insertInline() {
	global $DBH, $db_fields;

	$this->typemap['InlineText'] = array();
	$exarr = array();
	$toresolve = array();
	$db_fields['inlinetext'] = array_values(array_intersect(explode(',', $db_fields['inlinetext']), array_keys($this->data['items'][$this->toimportbytype['InlineText'][0]]['data'])));
	foreach ($this->toimportbytype['InlineText'] as $toimport) {
		$thisinline = $this->data['items'][$toimport]['data'];
		if (is_array($thisinline['fileorder'])) {
			$toresolve[] = $toimport;
			$thisinline['fileorder'] = '';
		}
		//sanitize html fields
		foreach ($db_fields['html']['inlinetext'] as $field) {
			$thisinline[$field] = Sanitize::incomingHtml($thisinline[$field]);
		}
		$exarr[] = $this->cid;
		foreach ($db_fields['inlinetext'] as $field) {
			$exarr[] = $thisinline[$field];
		}
	}
	$ph = Sanitize::generateQueryPlaceholdersGrouped($exarr,count($db_fields['inlinetext'])+1);
	$stm = $DBH->prepare("INSERT INTO imas_inlinetext (courseid,".implode(',',$db_fields['inlinetext']).") VALUES $ph");
	$stm->execute($exarr);
	$firstinsid = $DBH->lastInsertId();
	foreach ($this->toimportbytype['InlineText'] as $k=>$toimport) {
		$this->typemap['InlineText'][$toimport] = $firstinsid+$k;
	}

	//resolve any fileorders
	$exarr = array();
	$inlinefilecnt = array();
	foreach ($toresolve as $tohandle) {
		$inlinefilecnt[$tohandle] = 0;
		foreach($this->data['items'][$tohandle]['data']['fileorder'] as $filearr) {
			$filearr = array_values($filearr); // [description, filename]
			//rehost file
			$newfn = rehostfile($filearr[1], 'cfiles/'.$this->cid);
			if ($newfn!==false) {
				$exarr[] = $filearr[0]; //description
				$exarr[] = $this->cid.'/'.$newfn; //filename
				$exarr[] = $this->typemap['InlineText'][$tohandle];
				$inlinefilecnt[$tohandle]++;
			}
		}
	}
	if (count($exarr)>0) {
		$ph = Sanitize::generateQueryPlaceholdersGrouped($exarr,3);
		$stm = $DBH->prepare("INSERT INTO imas_instr_files (description,filename,itemid) VALUES $ph");
		$stm->execute($exarr);
		$firstinsid = $DBH->lastInsertId();
		$fcnt = 0;
		$inline_file_upd_stm = $DBH->prepare("UPDATE imas_inlinetext SET fileorder=? WHERE id=?");
		foreach ($toresolve as $tohandle) {
			$thisfileorder = array();
			for ($i=0;$i<$inlinefilecnt[$tohandle];$i++) {
				$thisfileorder[] = $firstinsid+$fcnt;
				$fcnt++;
			}
			$inline_file_upd_stm->execute(array(implode(',', $thisfileorder), $this->typemap['InlineText'][$tohandle]));
		}
	}
}

private function insertLinked() {
	global $DBH, $db_fields;

	$this->typemap['LinkedText'] = array();
	$exarr = array();
	$db_fields['linkedtext'] = array_values(array_intersect(explode(',', $db_fields['linkedtext']), array_keys($this->data['items'][$this->toimportbytype['LinkedText'][0]]['data'])));
	foreach ($this->toimportbytype['LinkedText'] as $toimport) {
		if ($this->data['items'][$toimport]['rehostfile']==true && substr($this->data['items'][$toimport]['data']['text'],0,4)=='http') {
			//rehost file and change weblink to file:
			$newfn = rehostfile($this->data['items'][$toimport]['data']['text'], 'cfiles/'.$this->cid);
			if ($newfn!==false) {
				$this->data['items'][$toimport]['data']['text'] = 'file:'.$this->cid.'/'.$newfn;
			}else {
				echo "fail on rehost of file " . Sanitize::encodeStringforDisplay($this->data['items'][$toimport]['data']['text']) . ' in linked item ' . Sanitize::encodeStringForDisplay($this->data['items'][$toimport]['data']['title']);
			}
		} else if (substr($this->data['items'][$toimport]['data']['text'],0,8)=='exttool:') {
			//remap gbcategory
			$parts = explode('~~',substr($this->data['items'][$toimport]['data']['text'],8));
			if (isset($parts[3])) { //has gbcategory
				if (isset($this->gbmap[$parts[3]])) {
					$parts[3] = $this->gbmap[$parts[3]];
				} else {
					$parts[3] = 0;
				}
				$this->data['items'][$toimport]['data']['text'] = 'exttool:'.implode('~~',$parts);
			}
		}
		//sanitize html fields
		foreach ($db_fields['html']['linkedtext'] as $field) {
			$this->data['items'][$toimport]['data'][$field] = Sanitize::incomingHtml($this->data['items'][$toimport]['data'][$field]);
		}
		$exarr[] = $this->cid;
		foreach ($db_fields['linkedtext'] as $field) {
			$exarr[] = $this->data['items'][$toimport]['data'][$field];
		}
	}
	$ph = Sanitize::generateQueryPlaceholdersGrouped($exarr,count($db_fields['linkedtext'])+1);
	$stm = $DBH->prepare("INSERT INTO imas_linkedtext (courseid,".implode(',',$db_fields['linkedtext']).") VALUES $ph");
	$stm->execute($exarr);
	$firstinsid = $DBH->lastInsertId();
	foreach ($this->toimportbytype['LinkedText'] as $k=>$toimport) {
		$this->typemap['LinkedText'][$toimport] = $firstinsid+$k;
	}
}

private function insertForum() {
	global $DBH, $db_fields;

	$this->typemap['Forum'] = array();
	$exarr = array();
	$db_fields['forum'] = array_values(array_intersect(explode(',', $db_fields['forum']), array_keys($this->data['items'][$this->toimportbytype['Forum'][0]]['data'])));
	foreach ($this->toimportbytype['Forum'] as $toimport) {
		if (isset($this->gbmap[$this->data['items'][$toimport]['data']['gbcategory']])) {
			$this->data['items'][$toimport]['data']['gbcategory'] = $this->gbmap[$this->data['items'][$toimport]['data']['gbcategory']];
		} else {
			$this->data['items'][$toimport]['data']['gbcategory'] = 0;
		}
		//sanitize html fields
		foreach ($db_fields['html']['forum'] as $field) {
			$this->data['items'][$toimport]['data'][$field] = Sanitize::incomingHtml($this->data['items'][$toimport]['data'][$field]);
		}
		$exarr[] = $this->cid;
		foreach ($db_fields['forum'] as $field) {
			$exarr[] = $this->data['items'][$toimport]['data'][$field];
		}
	}
	$ph = Sanitize::generateQueryPlaceholdersGrouped($exarr,count($db_fields['forum'])+1);
	$stm = $DBH->prepare("INSERT INTO imas_forums (courseid,".implode(',',$db_fields['forum']).") VALUES $ph");
	$stm->execute($exarr);
	$firstfid = $DBH->lastInsertId();
	foreach ($this->toimportbytype['Forum'] as $k=>$toimport) {
		$this->typemap['Forum'][$toimport] = $firstfid+$k;
	}
}

private function insertWiki() {
	global $DBH, $db_fields;

	$this->typemap['Wiki'] = array();
	$exarr = array();
	$db_fields['wiki'] = array_values(array_intersect(explode(',', $db_fields['wiki']), array_keys($this->data['items'][$this->toimportbytype['Wiki'][0]]['data'])));
	foreach ($this->toimportbytype['Wiki'] as $toimport) {
		$exarr[] = $this->cid;
		//sanitize html fields
		foreach ($db_fields['html']['wiki'] as $field) {
			$this->data['items'][$toimport]['data'][$field] = Sanitize::incomingHtml($this->data['items'][$toimport]['data'][$field]);
		}
		foreach ($db_fields['wiki'] as $field) {
			$exarr[] = $this->data['items'][$toimport]['data'][$field];
		}
	}
	$ph = Sanitize::generateQueryPlaceholdersGrouped($exarr,count($db_fields['wiki'])+1);
	$stm = $DBH->prepare("INSERT INTO imas_wikis (courseid,".implode(',',$db_fields['wiki']).") VALUES $ph");
	$stm->execute($exarr);
	$firstinsid = $DBH->lastInsertId();
	foreach ($this->toimportbytype['Wiki'] as $k=>$toimport) {
		$this->typemap['Wiki'][$toimport] = $firstinsid+$k;
	}
}

private function insertDrill() {
	global $DBH, $db_fields;

	$this->typemap['Drill'] = array();
	$exarr = array();
	$db_fields['drill'] = array_values(array_intersect(explode(',', $db_fields['drill']), array_keys($this->data['items'][$this->toimportbytype['Drill'][0]]['data'])));
	foreach ($this->toimportbytype['Drill'] as $toimport) {
		//map itemids then implode
		$newitems = array();
		foreach ($this->data['items'][$toimport]['data']['itemids'] as $eqsid) {
			$newitems[] = $this->qsmap[$eqsid];
		}
		$this->data['items'][$toimport]['data']['itemids'] = implode(',', $newitems);
		//sanitize html fields
		foreach ($db_fields['html']['drill'] as $field) {
			$this->data['items'][$toimport]['data'][$field] = Sanitize::incomingHtml($this->data['items'][$toimport]['data'][$field]);
		}
		$exarr[] = $this->cid;
		foreach ($db_fields['drill'] as $field) {
			$exarr[] = $this->data['items'][$toimport]['data'][$field];
		}
	}
	$ph = Sanitize::generateQueryPlaceholdersGrouped($exarr,count($db_fields['drill'])+1);
	$stm = $DBH->prepare("INSERT INTO imas_drillassess (courseid,".implode(',',$db_fields['drill']).") VALUES $ph");
	$stm->execute($exarr);
	$firstinsid = $DBH->lastInsertId();
	foreach ($this->toimportbytype['Drill'] as $k=>$toimport) {
		$this->typemap['Drill'][$toimport] = $firstinsid+$k;
	}
}

private function insertAssessment() {
	global $DBH, $db_fields;

	$this->typemap['Assessment'] = array();
	$exarr = array();
	$db_fields['assessment'] = array_values(array_intersect(explode(',', $db_fields['assessment']), array_keys($this->data['items'][$this->toimportbytype['Assessment'][0]]['data'])));
	if (!in_array('ver', $db_fields['assessment'])) {
		$db_fields['assessment'][] = 'ver';
	}
	if (!in_array('date_by_lti', $db_fields['assessment'])) {
		$db_fields['assessment'][] = 'date_by_lti';
	}
	$contentlen = 0;
	$tomap = array();
	$defaults = array();
	foreach ($this->toimportbytype['Assessment'] as $toimport) {
		$tomap[] = $toimport;
		$thisitemdata = $this->data['items'][$toimport]['data'];

		//map gbcategory
		if (isset($this->gbmap[$thisitemdata['gbcategory']])) {
			$thisitemdata['gbcategory'] = $this->gbmap[$thisitemdata['gbcategory']];
		} else {
			$thisitemdata['gbcategory'] = 0;
		}
		//map posttoforum
		if ($thisitemdata['posttoforum']>0) {
			if (isset($this->typemap['Forum'][$thisitemdata['posttoforum']])) {
				$thisitemdata['posttoforum'] = $this->typemap['Forum'][$thisitemdata['posttoforum']];
			} else {
				$thisitemdata['posttoforum'] = 0;
			}
		}
		//sanitize html fields
		foreach ($db_fields['html']['assessment'] as $field) {
			$thisitemdata[$field] = Sanitize::incomingHtml($thisitemdata[$field]);
		}
		//sanitize intro field, which may be json
		$introjson = json_decode($thisitemdata['intro'], true);
		if ($introjson===null) {
			//regular intro
			$thisitemdata['intro'] = Sanitize::incomingHtml($thisitemdata['intro']);
		} else {
			$introjson[0] = Sanitize::incomingHtml($introjson[0]);
			for ($i=1;$i<count($introjson);$i++) {
				$introjson[$i]['text'] = Sanitize::incomingHtml($introjson[$i]['text']);
			}
			$thisitemdata['intro'] = json_encode($introjson);
		}
		//Sanitize endmsg
		if (isset($thisitemdata['endmsg']) && is_array($thisitemdata['endmsg'])) {
			$endmsgdata = $thisitemdata['endmsg'];
			$endmsgdata['commonmsg'] = Sanitize::incomingHtml($endmsgdata['commonmsg']);
			$endmsgdata['def'] = Sanitize::incomingHtml($endmsgdata['def']);
			foreach (array_keys($endmsgdata['msgs']) as $k) {
				$endmsgdata['msgs'][$k] = Sanitize::incomingHtml($endmsgdata['msgs'][$k]);
			}
			$thisitemdata['endmsg'] = serialize($endmsgdata);
		} else {
			$thisitemdata['endmsg'] = '';
		}
		//we'll resolve these later
		$thisitemdata['reqscorejson'] = '';
		$thisitemdata['itemorder'] = '';

		// update settings if needed
		if (!isset($thisitemdata['ver'])) {
			$thisitemdata['ver'] = 1;
		}
		$thisitemdata['date_by_lti'] = empty($this->dates_by_lti) ? 0 : 1;
		if ($thisitemdata['ver'] < $GLOBALS['courseUIver']) {
			$thisitemdata = migrateAssessSettings($thisitemdata, $thisitemdata['ver'], $GLOBALS['courseUIver']);
			$defaults[$toimport] = $thisitemdata;
		}

		$contentlen += strlen($thisitemdata['intro']);
		$exarr[] = $this->cid;
		foreach ($db_fields['assessment'] as $field) {
			$exarr[] = $thisitemdata[$field];
		}

		if ($contentlen>5E5) { //do a batch add if more than 500,000 chars in intro
			$ph = Sanitize::generateQueryPlaceholdersGrouped($exarr,count($db_fields['assessment'])+1);
			$stm = $DBH->prepare("INSERT INTO imas_assessments (courseid,".implode(',',$db_fields['assessment']).") VALUES $ph");
			$stm->execute($exarr);
			$firstaid = $DBH->lastInsertId();
			foreach ($tomap as $k=>$tomapid) {
				$this->typemap['Assessment'][$tomapid] = $firstaid+$k;
			}
			$tomap = array();
			$exarr = array();
		}
	}
	if (count($exarr)>0) { //do final batch
		$ph = Sanitize::generateQueryPlaceholdersGrouped($exarr,count($db_fields['assessment'])+1);
		$stm = $DBH->prepare("INSERT INTO imas_assessments (courseid,".implode(',',$db_fields['assessment']).") VALUES $ph");
		$stm->execute($exarr);
		$firstaid = $DBH->lastInsertId();
		foreach ($tomap as $k=>$tomapid) {
			$this->typemap['Assessment'][$tomapid] = $firstaid+$k;
		}
	}

	//now, insert questions
	$db_fields['questions'] = explode(',', $db_fields['questions']);
	//only keep values in db_fields that are also keys of first question
	if (!empty($this->data['questions']) && is_array($this->data['questions'])) {
		// use first question; don't assume index 0 exists
		$db_fields['questions'] = array_values(array_intersect($db_fields['questions'], array_keys(reset($this->data['questions']))));
	}
	$this->qmap = array();
	$qpoints = array();
    $qec = array();
	foreach ($this->toimportbytype['Assessment'] as $toimport) {
		$tomap = array();
		$qids = $this->getAssessQids($this->data['items'][$toimport]['data']['itemorder']);
		$exarr = array();
		foreach ($qids as $qid) {
            // questionsetid is an export index (0 is valid); qsmap values are real ids
            if (!isset($this->data['questions'][$qid]['questionsetid']) ||
                empty($this->qsmap[$this->data['questions'][$qid]['questionsetid']])) {
                // if question was skipped in import, skip here too
                continue;
            }
			$tomap[] = $qid;
			//remap questionsetid
			$this->data['questions'][$qid]['questionsetid'] = $this->qsmap[$this->data['questions'][$qid]['questionsetid']];
			//record points if needed
			if ($this->data['questions'][$qid]['points']<9999) {
				$qpoints[$qid] = $this->data['questions'][$qid]['points'];
			}
            if (!empty($this->data['questions'][$qid]['extracredit'])) {
                $qec[$qid] = $this->data['questions'][$qid]['extracredit'];
            }
			// adjust settings if needed
			if (!isset($this->data['items'][$toimport]['data']['ver'])) {
				$this->data['items'][$toimport]['data']['ver'] = 1;
			}
			if ($this->data['items'][$toimport]['data']['ver'] < $GLOBALS['courseUIver']) {
				$this->data['questions'][$qid] = migrateQuestionSettings(
					$this->data['questions'][$qid],
					$defaults[$toimport],
					$this->data['items'][$toimport]['data']['ver'],
					$GLOBALS['courseUIver']
				);
			}
			//add in assessmentid
			$exarr[] = $this->typemap['Assessment'][$toimport];
			foreach ($db_fields['questions'] as $field) {
				$exarr[] = $this->data['questions'][$qid][$field];
			}
		}
		if (count($exarr)>0) {
			$ph = Sanitize::generateQueryPlaceholdersGrouped($exarr,count($db_fields['questions'])+1);
			$stm = $DBH->prepare("INSERT INTO imas_questions (assessmentid,".implode(',',$db_fields['questions']).") VALUES $ph");
			$stm->execute($exarr);
			$firstqid = $DBH->lastInsertId();
			foreach ($tomap as $k=>$tomapid) {
				$this->qmap[$tomapid] = $firstqid+$k;
			}
		}
	}

	//resolve itemorder and reqscoreaid
	$a_upd_stm = $DBH->prepare("UPDATE imas_assessments SET reqscorejson=?,itemorder=?,ptsposs=? WHERE id=?");
	foreach ($this->toimportbytype['Assessment'] as $toimport) {
		$thisitemdata = $this->data['items'][$toimport]['data'];
		//remap reqscore aids
		$rsjson = '';
		if (!empty($thisitemdata['reqscoreaid']) && !empty($thisitemdata['reqscore'])) {
			// old format
			if (isset($this->typemap['Assessment'][$thisitemdata['reqscoreaid']])) {
				$rsjson = json_encode([
					$this->typemap['Assessment'][$thisitemdata['reqscoreaid']],
					$thisitemdata['reqscore'],
					($thisitemdata['reqscoretype']&2)>0 ? 1 : 0
				]);
			}
		} else if (!empty($thisitemdata['reqscorejson'])) { 
			// new format
			$newjson = remapReqScore(json_decode($thisitemdata['reqscorejson'], true), $this->typemap['Assessment'], false);
			$rsjson = empty($newjson) ? '' : json_encode($newjson);
		} 
		//remap itemorder and collapse
		$mappedqpoints = array();
        $mappedqec = array();
        $aitems = $thisitemdata['itemorder'];
        $newitems = [];
		foreach ($aitems as $i=>$q) {
			if (is_array($q)) {
                $q = array_values($q); // don't assume group is 0-indexed
                $newsub = [];
                $haspreamble = false;
				foreach ($q as $k=>$subq) {
                    if ($k==0 && strpos($subq,'|')!==false) { // is start of group marker
                        $newsub[] = $subq;
                        $haspreamble = true;
                        continue;
                    }
					if (isset($qpoints[$subq])) {
						$mappedqpoints[$this->qmap[$subq]] = $qpoints[$subq];
                    }
                    if (isset($qec[$subq])) {
                        $mappedqec[$this->qmap[$subq]] = $qec[$subq];
                    }
                    if (isset($this->qmap[$q[$k]])) {
                        $newsub[] = $this->qmap[$q[$k]];
                    }
                }
                if (count($newsub) == 0) { // every question in the group was skipped
                    continue;
                } else if (count($newsub) == 1) { // if only one in group, ungroup
                    if (!$haspreamble) {
                        $newitems[] = $newsub[0];
                    }
                } else if ($haspreamble && count($newsub) == 2) {
                    $newitems[] = $newsub[1];
                } else {
                    $newitems[] = implode('~',$newsub);
                }
			} else if (isset($this->qmap[$q])) {
				$newitems[] = $this->qmap[$q];
				if (isset($qpoints[$q])) {
					$mappedqpoints[$this->qmap[$q]] = $qpoints[$q];
				}
                if (isset($qec[$q])) {
                    $mappedqec[$this->qmap[$q]] = $qec[$q];
                }
			}
		}
		$aitemorder = implode(',', $newitems);
		if (!isset($thisitemdata['ptsposs']) || $thisitemdata['ptsposs']==-1) {
			$thisitemdata['ptsposs'] = calcPointsPossible($aitemorder, $mappedqpoints, $mappedqec, $thisitemdata['defpoints']);
		}
		$a_upd_stm->execute(array($rsjson, $aitemorder, $thisitemdata['ptsposs'], $this->typemap['Assessment'][$toimport]));
	}
}

private function addStickyPosts() {
	global $DBH, $db_fields;

	$db_fields['forum_posts'] = explode(',', $db_fields['forum_posts']);
	//only keep values in db_fields that are also keys of first question
	$db_fields['forum_posts'] = array_values(array_intersect($db_fields['forum_posts'], array_keys(reset($this->data['stickyposts']))));
	$exarr = array();
	$insertedforumids = array(); // new forumid of each post actually inserted, in insert order
	foreach ($this->data['stickyposts'] as $toimport) {
		//skip if didn't import forum
		if (!isset($this->typemap['Forum'][$toimport['forumid']])) {
			continue;
		}
		//remap forumid
		$toimport['forumid'] = $this->typemap['Forum'][$toimport['forumid']];
		//sanitize html fields
		foreach ($db_fields['html']['forum_posts'] as $field) {
			$toimport[$field] = Sanitize::incomingHtml($toimport[$field]);
		}
		//rehost files
		if (is_array($toimport['files'])) {
			$toimport['files'] = array_values($toimport['files']); // alternating description, filename
			$newfiles = array();
			for ($i=0;$i<count($toimport['files'])/2;$i++) {
				$newfn = rehostfile($toimport['files'][2*$i+1], 'ffiles/'.$toimport['forumid']); // forumid already remapped above
				if ($newfn!==false) {
					$newfiles[2*$i] = $toimport['files'][2*$i];
					$newfiles[2*$i+1] = $newfn;
				}
			}
			$toimport['files'] = implode('@@', $newfiles);
		} else {
			$toimport['files'] = '';
		}
		//add in owner and postdate, then rest of fields
		$exarr[] = $this->importowner;
		$exarr[] = $this->now;
		foreach ($db_fields['forum_posts'] as $field) {
			$exarr[] = $toimport[$field];
		}
		$insertedforumids[] = $toimport['forumid'];
	}
	if (count($exarr)==0) {
		return;
	}
	$ph = Sanitize::generateQueryPlaceholdersGrouped($exarr, count($db_fields['forum_posts'])+2);
	$stm = $DBH->prepare("INSERT INTO imas_forum_posts (userid,postdate,".implode(',',$db_fields['forum_posts']).") VALUES $ph");
	$stm->execute($exarr);
	$firstinsid = $DBH->lastInsertId();

	//now insert corresponding imas_forum_threads entries
	$exarr = array();
	foreach ($insertedforumids as $k=>$newforumid) {
		array_push($exarr, $firstinsid+$k, $newforumid, $this->now, $this->importowner);
	}
	$ph = Sanitize::generateQueryPlaceholdersGrouped($exarr, 4);
	$stm = $DBH->prepare("INSERT INTO imas_forum_threads (id,forumid,lastposttime,lastpostuser) VALUES $ph");
	$stm->execute($exarr);

	//resolve threadid in imas_forum_posts in a lazy global way
	$stm = $DBH->query("UPDATE imas_forum_posts SET threadid=id WHERE threadid=0 AND parent=0");
}

private function addOffline() {
	global $DBH, $db_fields;

	$db_fields['offline'] = explode(',', $db_fields['offline']);
	//only keep values in db_fields that are also keys of first question
	$db_fields['offline'] = array_values(array_intersect($db_fields['offline'], array_keys(reset($this->data['offline']))));
	$exarr = array();
	foreach ($this->data['offline'] as $toimport) {
		//remap gbcat
		if (isset($this->gbmap[$toimport['gbcategory']])) {
			$toimport['gbcategory'] = $this->gbmap[$toimport['gbcategory']];
		} else {
			$toimport['gbcategory'] = 0;
		}
		$exarr[] = $this->cid;
		foreach ($db_fields['offline'] as $field) {
			$exarr[] = $toimport[$field];
		}
	}
	$ph = Sanitize::generateQueryPlaceholdersGrouped($exarr, count($db_fields['offline'])+1);
	$stm = $DBH->prepare("INSERT INTO imas_gbitems (courseid,".implode(',',$db_fields['offline']).") VALUES $ph");
	$stm->execute($exarr);
}

private function addCalitems() {
	global $DBH, $db_fields;
	$db_fields['calitems'] = explode(',', $db_fields['calitems']);
	//only keep values in db_fields that are also keys of first question
	$db_fields['calitems'] = array_values(array_intersect($db_fields['calitems'], array_keys(reset($this->data['calitems']))));
	$exarr = array();
	foreach ($this->data['calitems'] as $toimport) {
		$exarr[] = $this->cid;
		foreach ($db_fields['calitems'] as $field) {
			$exarr[] = $toimport[$field];
		}
	}
	$ph = Sanitize::generateQueryPlaceholdersGrouped($exarr, count($db_fields['calitems'])+1);
	$stm = $DBH->prepare("INSERT INTO imas_calitems (courseid,".implode(',',$db_fields['calitems']).") VALUES $ph");
	$stm->execute($exarr);
}

} //end class
