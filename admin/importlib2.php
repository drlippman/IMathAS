<?php
//IMathAS:  Library import (JSON edition, batched)
//(c) 2026 David Lippman

ini_set("max_execution_time", "900");

$isAjaxAction = ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']));
if ($isAjaxAction) {
	$no_session_handler = 'json_error';
	// buffer output so stray PHP warnings/notices can't corrupt the JSON response
	ob_start();
}

/*** master php includes *******/
require_once "../init.php";
require_once "../includes/filehandler.php";
require_once "itemexportfields.php";
require_once "importitemsfuncs.php";

const IMPORTLIB2_BATCH_SIZE = 150;

function importlib2_json($arr, $code = 200) {
	while (ob_get_level() > 0) {
		ob_end_clean();
	}
	http_response_code($code);
	header('Content-Type: application/json; charset=utf-8');
	echo json_encode($arr, JSON_INVALID_UTF8_IGNORE | JSON_HEX_TAG);
	exit;
}

/**
 * Read and validate a JSON (or gzipped JSON) library export file.
 * @return array [$data|null, $errorMsg|null]
 */
function importlib2_read_json($filepath) {
	$raw = @file_get_contents($filepath);
	if ($raw === false) {
		return array(null, _('Could not read uploaded import file.'));
	}
	if (substr($raw, 0, 2) === "\x1f\x8b") {
		if (!function_exists('gzdecode')) {
			return array(null, _('This file is gzip-compressed, but gzip support is not enabled on this server.'));
		}
		$raw = @gzdecode($raw);
		if ($raw === false) {
			return array(null, _('Could not decompress gzipped import file.'));
		}
	}
	if (substr($raw, 0, 3) === "\xEF\xBB\xBF") {
		$raw = substr($raw, 3);
	}
	$data = json_decode($raw, true);
	if (!is_array($data)) {
		return array(null, _('This file is not valid JSON. If it is an old-format .imas library export, use the legacy Import Libraries page.'));
	}
	if (isset($data['course']) && !isset($data['libraries'])) {
		return array(null, _('This appears to be a course items export file. Use Import Course Items instead.'));
	}
	if (!isset($data['libraries']) || !is_array($data['libraries'])) {
		return array(null, _('This file does not appear to contain a library structure (missing libraries section).'));
	}
	$reqErrors = checkImportRequiredFields($data);
	if (count($reqErrors) > 0) {
		return array(null, _('Import file is missing required data or has invalid fields:') . ' ' . implode('; ', $reqErrors));
	}
	return array($data, null);
}

/**
 * Build tree data for AccessibleTreeWidget from export libraries & libitems.
 */
function importlib2_build_tree($libraries, $libitems) {
	$children = array();
	$roots = array();
	foreach ($libraries as $key => $lib) {
		$skey = (string)$key;
		$pkey = isset($lib['parent']) ? (string)$lib['parent'] : '0';
		if ($pkey === '' || $pkey === '0' || $pkey === $skey || !isset($libraries[$pkey])) {
			$roots[] = $skey;
		} else {
			if (!isset($children[$pkey])) {
				$children[$pkey] = array();
			}
			$children[$pkey][] = $skey;
		}
	}

	$visited = array();
	$buildNode = function ($skey) use (&$buildNode, $libraries, $libitems, $children, &$visited) {
		$visited[$skey] = true;
		$lib = $libraries[$skey];
		$qcnt = (isset($libitems[$skey]) && is_array($libitems[$skey])) ? count($libitems[$skey]) : 0;
		$label = (string)($lib['name'] ?? _('Untitled Library'));
		if ($qcnt > 0) {
			$label .= ' (' . $qcnt . ')';
		}
		$node = array(
			'id' => 'elib_' . $skey,
			'label' => $label,
			'selected' => true
		);
		if (isset($lib['userights']) && is_numeric($lib['userights'])) {
			$node['userights'] = intval($lib['userights']);
		}
		if (!empty($children[$skey])) {
			$sub = array();
			foreach ($children[$skey] as $ckey) {
				if (!isset($visited[$ckey])) {
					$sub[] = $buildNode($ckey);
				}
			}
			if (count($sub) > 0) {
				$node['children'] = $sub;
			}
		}
		return $node;
	};

	$tree = array();
	foreach ($roots as $rkey) {
		if (!isset($visited[$rkey])) {
			$tree[] = $buildNode($rkey);
		}
	}
	// Include any nodes caught in a cycle as top-level nodes so nothing is hidden
	foreach ($libraries as $key => $lib) {
		$skey = (string)$key;
		if (!isset($visited[$skey])) {
			$tree[] = $buildNode($skey);
		}
	}
	return $tree;
}

/**
 * Clean up all temporary files associated with a batch import job.
 */
function importlib2_cleanup_job($jobid) {
	if (!isset($_SESSION['importlib2_jobs'][$jobid])) {
		return;
	}
	$job = $_SESSION['importlib2_jobs'][$jobid];
	if (!empty($job['batchfiles']) && is_array($job['batchfiles'])) {
		foreach ($job['batchfiles'] as $bf) {
			if (!empty($bf)) {
				deleteimport($bf);
			}
		}
	}
	if (!empty($job['statekey'])) {
		deleteimport($job['statekey']);
	}
	unset($_SESSION['importlib2_jobs'][$jobid]);
}

// CHECK PERMISSIONS
$cid = isset($_GET['cid']) ? Sanitize::courseId($_GET['cid']) : 'admin';
$overwriteBody = 0;
$body = '';
$pagetitle = $installname . ' ' . _('Import Libraries');
$isadmin = ($myrights == 100);
$isgrpadmin = ($myrights >= 75 && $myrights < 100);

$authorized = false;
if ($myrights == 100 || (!empty($CFG['GEN']['importlibforgroupadmins']) && $cid === 'admin' && $myrights >= 75)) {
	$authorized = true;
} else if (
	!empty($allowcourseimport) && 
	empty($CFG['GEN']['noimathasimportfornonadmins']) && 
	isset($teacherid) && 
	$myrights >= 20
) {
	$authorized = true;
}

if (!$authorized) {
	if ($isAjaxAction) {
		importlib2_json(array('error' => _('Not authorized to import libraries.')), 403);
	}
	$overwriteBody = 1;
	$body = _('You do not have permission to access this page.');
}

if ($authorized && ($isadmin || $isgrpadmin) && $cid === 'admin') {
	$curBreadcrumb = "<div class=breadcrumb>$breadcrumbbase <a href=\"admin2.php\">" . _('Admin') . "</a> &gt; " . _('Import Libraries') . "</div>\n";
	$doneLink = $GLOBALS['basesiteurl'] . '/admin/admin2.php';
	$doneLabel = _('Return to Admin page');
} else {
	$curBreadcrumb = "<div class=breadcrumb>$breadcrumbbase <a href=\"../course/course.php?cid=$cid\">" . Sanitize::encodeStringForDisplay($coursename ?? '') . "</a> &gt; " . _('Import Libraries') . "</div>\n";
	$doneLink = $GLOBALS['basesiteurl'] . '/course/course.php?cid=' . Sanitize::encodeUrlParam($cid);
	$doneLabel = _('Return to Course page');
}

// =========================================================================
// AJAX BATCH ENDPOINTS
// =========================================================================
if ($authorized && $isAjaxAction) {
	$action = $_POST['action'];

	if ($action === 'init') {
		$filekey = Sanitize::simpleASCII($_POST['filekey'] ?? '');
		if ($filekey === '' || empty($_SESSION['importlib2_uploads'][$filekey])) {
			importlib2_json(array('error' => _('Upload session expired or invalid file key. Please upload the file again.')));
		}
		$uploadfile = getimportfilepath($filekey);
		list($data, $err) = importlib2_read_json($uploadfile);
		if ($err !== null) {
			importlib2_json(array('error' => $err));
		}

		// Parse selected export library keys
		$rawlibs = $_POST['libs'] ?? '';
		if (is_array($rawlibs)) {
			$selectedKeys = $rawlibs;
		} else {
			$selectedKeys = ($rawlibs === '') ? array() : explode(',', (string)$rawlibs);
		}
		$selectedSet = array();
		foreach ($selectedKeys as $k) {
			$k = trim((string)$k);
			if (strncmp($k, 'elib_', 5) === 0) {
				$k = substr($k, 5);
			}
			if ($k !== '' && isset($data['libraries'][$k])) {
				$selectedSet[$k] = true;
			}
		}
		if (count($selectedSet) == 0) {
			importlib2_json(array('error' => _('Please select at least one library to import.')));
		}

		// Determine effective user (self or "import as..." user for admins)
		$effUserid = (int)$userid;
		$effGroupid = (int)$groupid;
		$effSpecialRights = (int)($myspecialrights ?? 0);
		$effUserName = $userfullname ?? '';

		if ($myrights == 100 && ($_POST['importas'] ?? 'self') === 'other') {
			$targetUid = intval($_POST['importasuser'] ?? 0);
			if ($targetUid <= 0) {
				importlib2_json(array('error' => _('Please search for and select a user to import as.')));
			}
			$ustm = $DBH->prepare("SELECT id, groupid, specialrights, FirstName, LastName FROM imas_users WHERE id=?");
			$ustm->execute(array($targetUid));
			$urow = $ustm->fetch(PDO::FETCH_ASSOC);
			if ($urow === false) {
				importlib2_json(array('error' => _('Selected user was not found.')));
			}
			$effUserid = (int)$urow['id'];
			$effGroupid = (int)$urow['groupid'];
			$effSpecialRights = (int)$urow['specialrights'];
			$effUserName = trim($urow['FirstName'] . ' ' . $urow['LastName']);
		}
		$useAdminPerms = (($_POST['importperms'] ?? 'user') === 'admin');
		if ($myrights == 100) {
			$effIsAdmin = $useAdminPerms;
			$effIsGrpAdmin = false;
		} else {
			$effIsAdmin = false;
			$effIsGrpAdmin = ($cid === 'admin' && $myrights >= 75 && $useAdminPerms);
		}
		$canCreateNonGroupLibs = ($myrights == 100 || $effIsAdmin || !empty($allownongrouplibs) || ($effSpecialRights & 8) == 8);

		// Parse import options
		$targetParent = max(0, intval($_POST['parent'] ?? 0));
		if ($targetParent > 0) {
			$pstm = $DBH->prepare("SELECT id, ownerid, groupid, userights FROM imas_libraries WHERE id=? AND deleted=0");
			$pstm->execute(array($targetParent));
			$prow = $pstm->fetch(PDO::FETCH_ASSOC);
			if ($prow === false) {
				importlib2_json(array('error' => _('Selected target parent library does not exist.')));
			}
			$canAddSub = $effIsAdmin
				|| ($effIsGrpAdmin && ((int)$prow['groupid'] === $effGroupid || (int)$prow['userights'] === 8))
				|| (int)$prow['ownerid'] === $effUserid
				|| (((int)$prow['userights'] % 3) === 2 && (int)$prow['groupid'] === $effGroupid)
				|| (int)$prow['userights'] === 8;
			if (!$canAddSub) {
				importlib2_json(array('error' => _('The effective user does not have permission to add sublibraries to the selected parent library.')));
			}
		}

		$merge = intval($_POST['merge'] ?? 1);
		if (!in_array($merge, array(-1, 1, 2), true)) {
			$merge = 1;
		}
		$qrights = intval($_POST['qrights'] ?? 2);
		if (!in_array($qrights, array(0, 2, 3, 4), true)) {
			$qrights = 2;
		}
		$reuseqrights = !empty($_POST['reuseqrights']);
		$librights = intval($_POST['librights'] ?? 2);
		if (!in_array($librights, array(0, 1, 2, 4, 5, 8), true)) {
			$librights = 2;
		}
		if (!$canCreateNonGroupLibs && $librights > 2) {
			$librights = 2;
		}
		$reuselibrights = !empty($_POST['reuselibrights']);
		$skipcopyrighted = !($myrights == 100 && !empty($_POST['importcopyrighted']));
		$skipimgcheck = !empty($_POST['skipimgcheck']);
		$sourceinstall = is_string($data['sourceinstall'] ?? null) ? $data['sourceinstall'] : '';
		$now = time();

		// Resolve parent among selected libraries (walking up past any unselected intermediate parents)
		$resolvedParent = array();
		foreach (array_keys($selectedSet) as $skey) {
			$cur = isset($data['libraries'][$skey]['parent']) ? (string)$data['libraries'][$skey]['parent'] : '0';
			$visited = array($skey => true);
			$foundParent = '0';
			while ($cur !== '' && $cur !== '0' && !isset($visited[$cur]) && isset($data['libraries'][$cur])) {
				$visited[$cur] = true;
				if (isset($selectedSet[$cur])) {
					$foundParent = $cur;
					break;
				}
				$cur = isset($data['libraries'][$cur]['parent']) ? (string)$data['libraries'][$cur]['parent'] : '0';
			}
			$resolvedParent[$skey] = $foundParent;
		}

		// Topologically sort selected libraries so parents are always processed before children
		$childrenByParent = array();
		foreach ($resolvedParent as $skey => $pkey) {
			if (!isset($childrenByParent[$pkey])) {
				$childrenByParent[$pkey] = array();
			}
			$childrenByParent[$pkey][] = $skey;
		}
		$orderedLibs = array();
		$visitedOrder = array();
		$walkOrder = function ($pkey) use (&$walkOrder, &$childrenByParent, &$orderedLibs, &$visitedOrder) {
			if (empty($childrenByParent[$pkey])) {
				return;
			}
			foreach ($childrenByParent[$pkey] as $ckey) {
				if (isset($visitedOrder[$ckey])) {
					continue;
				}
				$visitedOrder[$ckey] = true;
				$orderedLibs[] = $ckey;
				$walkOrder($ckey);
			}
		};
		$walkOrder('0');
		foreach (array_keys($selectedSet) as $skey) {
			if (!isset($visitedOrder[$skey])) {
				$orderedLibs[] = $skey;
			}
		}

		// Normalize or generate uniqueids for selected libraries
		$libUidSeq = 0;
		$libUids = array();
		$libUidToFirstKey = array();
		$libUidAlias = array();
		foreach ($orderedLibs as $skey) {
			$uid = ImportItemClass::normalizeUniqueId($data['libraries'][$skey]['uniqueid'] ?? '', $libUidSeq);
			$libUids[$skey] = $uid;
			if (isset($libUidToFirstKey[$uid])) {
				$libUidAlias[$skey] = $libUidToFirstKey[$uid];
			} else {
				$libUidToFirstKey[$uid] = $skey;
			}
		}

		// Import libraries in a transaction
		$stats = array(
			'newlibs' => 0,
			'updatelibs' => 0,
			'skippedlibs_noperm' => 0,
			'newqs' => 0,
			'updateqs' => 0,
			'skippedqs' => 0,
			'skippedqs_noperm' => 0,
			'skippedcopyright' => 0,
			'newlibitems' => 0,
			'skippedlibitems_noperm' => 0,
			'imgwarnings' => 0,
			'unresolvedrefs' => 0
		);
		$libmap = array();
		$libcanadd = array();

		try {
			$DBH->beginTransaction();

			// Look up existing libraries by uniqueid
			$existingLibs = array();
			foreach (array_chunk(array_keys($libUidToFirstKey), 500) as $uidChunk) {
				$ph = Sanitize::generateQueryPlaceholders($uidChunk);
				$lstm = $DBH->prepare("SELECT id, uniqueid, adddate, lastmoddate, deleted, ownerid, groupid, userights FROM imas_libraries WHERE uniqueid IN ($ph)");
				$lstm->execute($uidChunk);
				while ($lrow = $lstm->fetch(PDO::FETCH_ASSOC)) {
					if (!isset($existingLibs[$lrow['uniqueid']])) {
						$existingLibs[$lrow['uniqueid']] = $lrow;
					}
				}
			}

			$insLibStm = $DBH->prepare(
				"INSERT INTO imas_libraries (uniqueid, adddate, lastmoddate, name, ownerid, userights, sortorder, parent, groupid, federationlevel) " .
				"VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 0)"
			);
			$undelLibStm = $DBH->prepare(
				"UPDATE imas_libraries SET deleted=0, name=?, sortorder=?, parent=?, ownerid=?, groupid=?, adddate=?, lastmoddate=? WHERE id=?"
			);
			$updLibStm = $DBH->prepare(
				"UPDATE imas_libraries SET name=?, sortorder=?, lastmoddate=? WHERE id=?"
			);
			$updLibNameOnlyStm = $DBH->prepare(
				"UPDATE imas_libraries SET name=?, lastmoddate=? WHERE id=?"
			);

			foreach ($orderedLibs as $skey) {
				if (isset($libUidAlias[$skey])) {
					$canonKey = $libUidAlias[$skey];
					$libmap[$skey] = $libmap[$canonKey];
					$libcanadd[$skey] = $libcanadd[$canonKey];
					continue;
				}
				$lib = $data['libraries'][$skey];
				$uid = $libUids[$skey];
				$pkey = $resolvedParent[$skey];
				$localParent = ($pkey === '0' || !isset($libmap[$pkey])) ? $targetParent : $libmap[$pkey];
				$cleanName = trim(Sanitize::stripHtmlTags($lib['name']));
				if ($cleanName === '') {
					$cleanName = _('Untitled Library');
				}
				$hasSort = isset($lib['sortorder']) && is_numeric($lib['sortorder']);
				$sortOrder = $hasSort ? (intval($lib['sortorder']) ? 1 : 0) : 0;

				if (isset($existingLibs[$uid])) {
					$erow = $existingLibs[$uid];
					$libmap[$skey] = (int)$erow['id'];
					$exportlastmod = isset($lib['lastmoddate']) ? intval($lib['lastmoddate']) : 0;
					$canEditLib = $effIsAdmin
						|| ($effIsGrpAdmin && (int)$erow['groupid'] === $effGroupid)
						|| (int)$erow['ownerid'] === $effUserid;

					if ((int)$erow['deleted'] === 1) {
						$undelLibStm->execute(array($cleanName, $sortOrder, $localParent, $effUserid, $effGroupid, $now, $now, $erow['id']));
						$stats['newlibs']++;
						$libcanadd[$skey] = true;
					} else {
						$shouldUpdateLib = ($merge == 2) || ($merge == 1 && $exportlastmod > (int)$erow['lastmoddate']);
						if ($shouldUpdateLib) {
							if ($canEditLib) {
								if ($hasSort) {
									$updLibStm->execute(array($cleanName, $sortOrder, $now, $erow['id']));
								} else {
									$updLibNameOnlyStm->execute(array($cleanName, $now, $erow['id']));
								}
								$stats['updatelibs']++;
							} else {
								$stats['skippedlibs_noperm']++;
							}
						}
						$libcanadd[$skey] = $effIsAdmin
							|| ($effIsGrpAdmin && ((int)$erow['groupid'] === $effGroupid || (int)$erow['userights'] === 8))
							|| (int)$erow['ownerid'] === $effUserid
							|| (((int)$erow['userights'] % 3) === 2 && (int)$erow['groupid'] === $effGroupid)
							|| (int)$erow['userights'] === 8;
					}
				} else {
					if ($reuselibrights && isset($lib['userights']) && in_array(intval($lib['userights']), array(0, 1, 2, 4, 5, 8), true)) {
						$thisLibRights = intval($lib['userights']);
					} else {
						$thisLibRights = $librights;
					}
					if (!$canCreateNonGroupLibs && $thisLibRights > 2) {
						$thisLibRights = 2;
					}
					$thisOwnerId = $effUserid;
					$thisGroupId = $effGroupid;
					if (isset($lib['ownerid']) && isset($GLOBALS['mapusers'][$sourceinstall][$lib['ownerid']])) {
						$mapped = $GLOBALS['mapusers'][$sourceinstall][$lib['ownerid']];
						if (is_array($mapped)) {
							$thisOwnerId = intval($mapped['id'] ?? $effUserid);
							$thisGroupId = intval($mapped['groupid'] ?? $effGroupid);
						} else {
							$thisOwnerId = intval($mapped);
						}
					}
					$insLibStm->execute(array(
						$uid, $now, $now, $cleanName, $thisOwnerId,
						$thisLibRights, $sortOrder, $localParent, $thisGroupId
					));
					$libmap[$skey] = (int)$DBH->lastInsertId();
					$libcanadd[$skey] = true;
					$stats['newlibs']++;
				}
			}

			$DBH->commit();
		} catch (Exception $e) {
			if ($DBH->inTransaction()) {
				$DBH->rollBack();
			}
			importlib2_json(array('error' => _('Database error importing libraries: ') . $e->getMessage()));
		}

		// Collect questions referenced by selected libraries + transitive dependencies
		$questionset = (isset($data['questionset']) && is_array($data['questionset'])) ? $data['questionset'] : array();
		$libitems = (isset($data['libitems']) && is_array($data['libitems'])) ? $data['libitems'] : array();

		$selectedLibItems = array();
		$qqueue = array();
		$qqueuedSet = array();
		foreach ($orderedLibs as $skey) {
			if (!empty($libitems[$skey]) && is_array($libitems[$skey])) {
				$validForLib = array();
				foreach ($libitems[$skey] as $qsid) {
					$qkey = (string)$qsid;
					if (!isset($questionset[$qkey]) || !is_array($questionset[$qkey])) {
						continue;
					}
					$validForLib[] = $qkey;
					if (!isset($qqueuedSet[$qkey])) {
						$qqueuedSet[$qkey] = true;
						$qqueue[] = $qkey;
					}
				}
				if (count($validForLib) > 0) {
					$selectedLibItems[$skey] = array_values(array_unique($validForLib));
				}
			}
		}

		// Follow transitive dependencies via BFS (both explicit dependencies array and EID refs in code/qtext/a11yalt)
		for ($qi = 0; $qi < count($qqueue); $qi++) {
			$qkey = $qqueue[$qi];
			$q = $questionset[$qkey];
			$deps = array();
			if (!empty($q['dependencies']) && is_array($q['dependencies'])) {
				foreach ($q['dependencies'] as $d) {
					$deps[] = (string)$d;
				}
			}
			if (!empty($q['control']) && preg_match_all('/includecodefrom\(EID(\d+)\)/', (string)$q['control'], $m)) {
				foreach ($m[1] as $d) {
					$deps[] = (string)$d;
				}
			}
			if (!empty($q['qtext']) && preg_match_all('/includeqtextfrom\(EID(\d+)\)/', (string)$q['qtext'], $m)) {
				foreach ($m[1] as $d) {
					$deps[] = (string)$d;
				}
			}
			if (!empty($q['a11yalttype']) && isset($q['a11yalt']) && $q['a11yalt'] !== '' && $q['a11yalt'] !== null) {
				$deps[] = (string)$q['a11yalt'];
			}
			foreach ($deps as $dkey) {
				if (!isset($qqueuedSet[$dkey]) && isset($questionset[$dkey]) && is_array($questionset[$dkey])) {
					$qqueuedSet[$dkey] = true;
					$qqueue[] = $dkey;
				}
			}
		}

		// Filter copyrighted questions and normalize/deduplicate question uniqueids upfront across all batches
		$qUidSeq = 0;
		$qUidToFirstKey = array();
		$qUidAlias = array();
		$uniqueQqueue = array();
		foreach ($qqueue as $qkey) {
			$q = $questionset[$qkey];
			if ($skipcopyrighted && isset($q['license']) && (int)$q['license'] === 0) {
				$stats['skippedcopyright']++;
				continue;
			}
			$uid = ImportItemClass::normalizeUniqueId($q['uniqueid'] ?? '', $qUidSeq);
			$questionset[$qkey]['uniqueid'] = $uid;
			if (isset($qUidToFirstKey[$uid])) {
				$qUidAlias[$qkey] = $qUidToFirstKey[$uid];
			} else {
				$qUidToFirstKey[$uid] = $qkey;
				$uniqueQqueue[] = $qkey;
			}
		}

		// Chunk questions into batch files so each batch request uses constant memory & time
		$batchFiles = array();
		$chunks = array_chunk($uniqueQqueue, IMPORTLIB2_BATCH_SIZE);
		foreach ($chunks as $batchQids) {
			$batchQuestionset = array();
			foreach ($batchQids as $qkey) {
				$batchQuestionset[$qkey] = $questionset[$qkey];
			}
			$chunkJson = json_encode(array(
				'qids' => $batchQids,
				'questionset' => $batchQuestionset
			), JSON_INVALID_UTF8_IGNORE);
			$chunkKey = storeimportcontent($chunkJson, '.json');
			if ($chunkKey === false) {
				foreach ($batchFiles as $bf) {
					deleteimport($bf);
				}
				importlib2_json(array('error' => _('Failed to save temporary import batch data.')));
			}
			$batchFiles[] = $chunkKey;
		}

		$jobState = array(
			'now' => $now,
			'sourceinstall' => $sourceinstall,
			'effUserid' => $effUserid,
			'effGroupid' => $effGroupid,
			'effIsAdmin' => $effIsAdmin,
			'effIsGrpAdmin' => $effIsGrpAdmin,
			'effUserName' => $effUserName,
			'merge' => $merge,
			'skipimgcheck' => $skipimgcheck,
			'qrights' => $reuseqrights ? -1 : $qrights,
			'defqrights' => $qrights,
			'libmap' => $libmap,
			'libcanadd' => $libcanadd,
			'selectedlibitems' => $selectedLibItems,
			'uidalias' => $qUidAlias,
			'batchfiles' => $batchFiles,
			'batchidx' => 0,
			'totalqs' => count($uniqueQqueue),
			'processedqs' => 0,
			'qsmap' => array(),
			'added_ids' => array(),
			'toresolve' => array(),
			'stats' => $stats
		);

		$stateKey = storeimportcontent(json_encode($jobState, JSON_INVALID_UTF8_IGNORE), '.json');
		if ($stateKey === false) {
			foreach ($batchFiles as $bf) {
				deleteimport($bf);
			}
			importlib2_json(array('error' => _('Failed to save temporary import state.')));
		}

		// Original upload file is no longer needed once split into batch files
		deleteimport($filekey);
		unset($_SESSION['importlib2_uploads'][$filekey]);

		$jobid = str_replace('.', '', uniqid('imp', true));
		if (!isset($_SESSION['importlib2_jobs']) || !is_array($_SESSION['importlib2_jobs'])) {
			$_SESSION['importlib2_jobs'] = array();
		}
		$_SESSION['importlib2_jobs'][$jobid] = array(
			'statekey' => $stateKey,
			'batchfiles' => $batchFiles
		);

		importlib2_json(array(
			'jobid' => $jobid,
			'done' => false,
			'phase' => (count($batchFiles) > 0 ? 'batch' : 'finalize'),
			'processedqs' => 0,
			'totalqs' => count($uniqueQqueue),
			'batchidx' => 0,
			'totalbatches' => count($batchFiles),
			'stats' => $stats
		));
	}

	if ($action === 'batch') {
		$jobid = Sanitize::simpleASCII($_POST['jobid'] ?? '');
		if ($jobid === '' || empty($_SESSION['importlib2_jobs'][$jobid])) {
			importlib2_json(array('error' => _('Invalid or expired import job.')));
		}
		$stateKey = $_SESSION['importlib2_jobs'][$jobid]['statekey'];
		$stateRaw = @file_get_contents(getimportfilepath($stateKey));
		$state = ($stateRaw !== false) ? json_decode($stateRaw, true) : null;
		if (!is_array($state)) {
			importlib2_cleanup_job($jobid);
			importlib2_json(array('error' => _('Could not read import job state.')));
		}

		$bidx = intval($state['batchidx']);
		$totalBatches = count($state['batchfiles']);
		if ($bidx >= $totalBatches) {
			importlib2_json(array(
				'jobid' => $jobid,
				'done' => false,
				'phase' => 'finalize',
				'processedqs' => $state['processedqs'],
				'totalqs' => $state['totalqs'],
				'batchidx' => $bidx,
				'totalbatches' => $totalBatches,
				'stats' => $state['stats']
			));
		}

		$chunkKey = $state['batchfiles'][$bidx];
		$chunkRaw = @file_get_contents(getimportfilepath($chunkKey));
		$chunk = ($chunkRaw !== false) ? json_decode($chunkRaw, true) : null;
		if (!is_array($chunk)) {
			importlib2_cleanup_job($jobid);
			importlib2_json(array('error' => _('Could not read batch data file.')));
		}

		try {
			$DBH->beginTransaction();
			$batchRes = ImportItemClass::importQuestionBatch(
				$chunk['questionset'],
				$chunk['qids'],
				array(
					'ownerid' => $state['effUserid'],
					'owner_groupid' => $state['effGroupid'],
					'isadmin' => $state['effIsAdmin'],
					'isgrpadmin' => $state['effIsGrpAdmin'],
					'update' => $state['merge'],
					'force_requires_admin' => true,
					'userights' => $state['qrights'],
					'defuserights' => $state['defqrights'],
					'sourceinstall' => $state['sourceinstall'],
					'now' => $state['now'],
					'assign_libid' => null,
					'resolve_refs' => false,
					'skip_img_check' => !empty($state['skipimgcheck'])
				),
				$state['qsmap']
			);
			$DBH->commit();
		} catch (Exception $e) {
			if ($DBH->inTransaction()) {
				$DBH->rollBack();
			}
			importlib2_cleanup_job($jobid);
			importlib2_json(array('error' => _('Database error importing question batch: ') . $e->getMessage()));
		}

		// delete replaced question image files only now that the batch is committed
		if (!empty($batchRes['oldqimgfiles'])) {
			ImportItemClass::cleanupUnusedQimages($batchRes['oldqimgfiles']);
		}

		$state['stats']['newqs'] += $batchRes['added'];
		$state['stats']['updateqs'] += $batchRes['updated'];
		$state['stats']['skippedqs'] += $batchRes['skipped'];
		$state['stats']['skippedqs_noperm'] += $batchRes['skipped_noperm'];
		$state['stats']['imgwarnings'] += $batchRes['imgwarnings'];
		foreach ($batchRes['added_ids'] as $aid) {
			$state['added_ids'][] = $aid;
		}
		foreach ($batchRes['toresolve'] as $localId => $meta) {
			$state['toresolve'][$localId] = $meta;
		}

		deleteimport($chunkKey);
		$state['batchfiles'][$bidx] = null;
		$_SESSION['importlib2_jobs'][$jobid]['batchfiles'][$bidx] = null;
		$state['batchidx'] = $bidx + 1;
		$state['processedqs'] += count($chunk['qids']);

		if (storeimportcontent(json_encode($state, JSON_INVALID_UTF8_IGNORE), '.json', $stateKey) === false) {
			importlib2_cleanup_job($jobid);
			importlib2_json(array('error' => _('Failed to update import job state.')));
		}

		importlib2_json(array(
			'jobid' => $jobid,
			'done' => false,
			'phase' => ($state['batchidx'] < $totalBatches ? 'batch' : 'finalize'),
			'processedqs' => $state['processedqs'],
			'totalqs' => $state['totalqs'],
			'batchidx' => $state['batchidx'],
			'totalbatches' => $totalBatches,
			'stats' => $state['stats']
		));
	}

	if ($action === 'finalize') {
		$jobid = Sanitize::simpleASCII($_POST['jobid'] ?? '');
		if ($jobid === '' || empty($_SESSION['importlib2_jobs'][$jobid])) {
			importlib2_json(array('error' => _('Invalid or expired import job.')));
		}
		$stateKey = $_SESSION['importlib2_jobs'][$jobid]['statekey'];
		$stateRaw = @file_get_contents(getimportfilepath($stateKey));
		$state = ($stateRaw !== false) ? json_decode($stateRaw, true) : null;
		if (!is_array($state)) {
			importlib2_cleanup_job($jobid);
			importlib2_json(array('error' => _('Could not read import job state.')));
		}

		$now = intval($state['now']);
		$effUserid = intval($state['effUserid']);

		try {
			$DBH->beginTransaction();

			// Apply uniqueid aliases across batches
			foreach ($state['uidalias'] as $dupqid => $canonqid) {
				if (isset($state['qsmap'][$canonqid])) {
					$state['qsmap'][$dupqid] = $state['qsmap'][$canonqid];
				}
			}

			// Resolve cross-batch includecodefrom/includeqtextfrom/a11yalt references
			if (!empty($state['toresolve'])) {
				$state['stats']['unresolvedrefs'] += ImportItemClass::resolveQuestionReferences(
					$state['toresolve'],
					$state['qsmap']
				);
			}

			// Write library items for each selected library
			$assignedQsetIds = array();
			$selLiStm = $DBH->prepare("SELECT qsetid, deleted FROM imas_library_items WHERE libid=?");
			foreach ($state['selectedlibitems'] as $elib => $qkeys) {
				if (empty($state['libmap'][$elib])) {
					continue;
				}
				if (empty($state['libcanadd'][$elib])) {
					$state['stats']['skippedlibitems_noperm'] += count($qkeys);
					continue;
				}
				$localLibId = (int)$state['libmap'][$elib];

				$selLiStm->execute(array($localLibId));
				$existingActive = array();
				$existingDeleted = array();
				while ($lrow = $selLiStm->fetch(PDO::FETCH_NUM)) {
					if ((int)$lrow[1] === 1) {
						$existingDeleted[(int)$lrow[0]] = true;
					} else {
						$existingActive[(int)$lrow[0]] = true;
					}
				}

				$toUndelete = array();
				$toInsert = array();
				$seenForLib = array();
				foreach ($qkeys as $qkey) {
					if (!isset($state['qsmap'][$qkey])) {
						continue;
					}
					$localQsetId = (int)$state['qsmap'][$qkey];
					if (isset($seenForLib[$localQsetId])) {
						continue;
					}
					$seenForLib[$localQsetId] = true;
					if ($localLibId > 0) {
						$assignedQsetIds[$localQsetId] = true;
					}
					if (isset($existingActive[$localQsetId])) {
						continue;
					} else if (isset($existingDeleted[$localQsetId])) {
						$toUndelete[] = $localQsetId;
					} else {
						$toInsert[] = $localQsetId;
					}
				}

				if (count($toUndelete) > 0) {
					foreach (array_chunk($toUndelete, 500) as $chunk) {
						$ph = Sanitize::generateQueryPlaceholders($chunk);
						$ustm = $DBH->prepare(
							"UPDATE imas_library_items SET deleted=0, ownerid=?, lastmoddate=? " .
							"WHERE libid=? AND qsetid IN ($ph)"
						);
						$ustm->execute(array_merge(array($effUserid, $now, $localLibId), $chunk));
						$state['stats']['newlibitems'] += count($chunk);
					}
				}

				if (count($toInsert) > 0) {
					foreach (array_chunk($toInsert, 500) as $chunk) {
						$exarr = array();
						foreach ($chunk as $qid) {
							array_push($exarr, $localLibId, $qid, $effUserid, $now);
						}
						$ph = Sanitize::generateQueryPlaceholdersGrouped($exarr, 4);
						$istm = $DBH->prepare("INSERT INTO imas_library_items (libid, qsetid, ownerid, lastmoddate) VALUES $ph");
						$istm->execute($exarr);
						$state['stats']['newlibitems'] += count($chunk);
					}
				}
			}

			// Assign any newly added questions without a library assignment (e.g. dependency-only questions) to Unassigned (libid=0)
			if (!empty($state['added_ids'])) {
				$unassignedNew = array();
				foreach ($state['added_ids'] as $localQsetId) {
					$localQsetId = (int)$localQsetId;
					if (!isset($assignedQsetIds[$localQsetId])) {
						$unassignedNew[$localQsetId] = true;
					}
				}
				if (count($unassignedNew) > 0) {
					$unassignedIds = array_keys($unassignedNew);
					$alreadyHaveLib = array();
					foreach (array_chunk($unassignedIds, 500) as $chunk) {
						$ph = Sanitize::generateQueryPlaceholders($chunk);
						$cstm = $DBH->prepare("SELECT DISTINCT qsetid FROM imas_library_items WHERE qsetid IN ($ph) AND deleted=0");
						$cstm->execute($chunk);
						while ($crow = $cstm->fetch(PDO::FETCH_NUM)) {
							$alreadyHaveLib[(int)$crow[0]] = true;
						}
					}
					$needUnassigned = array();
					foreach ($unassignedIds as $qid) {
						if (!isset($alreadyHaveLib[$qid])) {
							$needUnassigned[] = $qid;
						}
					}
					foreach (array_chunk($needUnassigned, 500) as $chunk) {
						$exarr = array();
						foreach ($chunk as $qid) {
							array_push($exarr, 0, $qid, $effUserid, $now);
						}
						$ph = Sanitize::generateQueryPlaceholdersGrouped($exarr, 4);
						$istm = $DBH->prepare("INSERT INTO imas_library_items (libid, qsetid, ownerid, lastmoddate) VALUES $ph");
						$istm->execute($exarr);
					}
				}
			}

			// Clean up any Unassigned (libid=0) entries for questions that now have a real library assignment
			if (count($assignedQsetIds) > 0) {
				foreach (array_chunk(array_keys($assignedQsetIds), 500) as $chunk) {
					$ph = Sanitize::generateQueryPlaceholders($chunk);
					$ustm = $DBH->prepare("UPDATE imas_library_items SET deleted=1, lastmoddate=? WHERE libid=0 AND deleted=0 AND qsetid IN ($ph)");
					$ustm->execute(array_merge(array($now), $chunk));
				}
			}

			$DBH->commit();
		} catch (Exception $e) {
			if ($DBH->inTransaction()) {
				$DBH->rollBack();
			}
			importlib2_cleanup_job($jobid);
			importlib2_json(array('error' => _('Database error finalizing import: ') . $e->getMessage()));
		}

		$finalStats = $state['stats'];
		importlib2_cleanup_job($jobid);

		importlib2_json(array(
			'done' => true,
			'stats' => $finalStats
		));
	}

	if ($action === 'cancel') {
		$jobid = Sanitize::simpleASCII($_POST['jobid'] ?? '');
		if ($jobid !== '') {
			importlib2_cleanup_job($jobid);
		}
		importlib2_json(array('cancelled' => true));
	}

	importlib2_json(array('error' => _('Unknown action.')), 400);
}

// =========================================================================
// PAGE REQUESTS (STEP 1 UPLOAD / STEP 2 CONFIGURE & RUN IMPORT)
// =========================================================================
$step = 1;
$page_fileErrorMsg = '';
$filekey = '';
$previewData = null;

if ($authorized && !empty($_FILES['userfile']['name'])) {
	$origName = strtolower($_FILES['userfile']['name']);
	$ext = '.json';
	if (substr($origName, -3) === '.gz') {
		$ext = '.gz';
	} else if (substr($origName, -5) === '.imas') {
		$ext = '.imas';
	}
	$filekey = storeimportfile('userfile', $ext);
	if ($filekey === false) {
		$page_fileErrorMsg = _('Error uploading file!') . ' ' . Sanitize::encodeStringForDisplay($_FILES['userfile']['error'] ?? '');
	} else {
		$uploadfile = getimportfilepath($filekey);
		list($data, $err) = importlib2_read_json($uploadfile);
		if ($err !== null) {
			deleteimport($filekey);
			$page_fileErrorMsg = $err;
		} else {
			if (!isset($_SESSION['importlib2_uploads']) || !is_array($_SESSION['importlib2_uploads'])) {
				$_SESSION['importlib2_uploads'] = array();
			}
			$_SESSION['importlib2_uploads'][$filekey] = time();

			$libitems = (isset($data['libitems']) && is_array($data['libitems'])) ? $data['libitems'] : array();
			$questionset = (isset($data['questionset']) && is_array($data['questionset'])) ? $data['questionset'] : array();
			$treeData = importlib2_build_tree($data['libraries'], $libitems);

			$previewData = array(
				'description' => is_string($data['description'] ?? null) ? $data['description'] : '',
				'sourceinstall' => is_string($data['sourceinstall'] ?? null) ? $data['sourceinstall'] : '',
				'part' => isset($data['part']) ? intval($data['part']) : 0,
				'totalparts' => isset($data['totalparts']) ? intval($data['totalparts']) : 0,
				'libcount' => count($data['libraries']),
				'qcount' => count($questionset),
				'tree' => $treeData
			);
			$step = 2;
		}
	}
}

/******* begin html output ********/
$placeinhead = '<link rel="stylesheet" href="' . $staticroot . '/javascript/accessibletree.css?v=121926" type="text/css" />';
$placeinhead .= '<script type="text/javascript" src="' . $staticroot . '/javascript/accessibletree.js?v=121926"></script>';
$placeinhead .= '<style type="text/css">
.import-progress-wrap { width: 100%; max-width: 520px; background: #e6e6e6; border: 1px solid #bbb; height: 22px; border-radius: 3px; overflow: hidden; margin: 10px 0; }
.import-progress-bar { height: 100%; width: 0%; background: #2b7a3d; transition: width 0.2s ease; }
</style>';

require_once "../header.php";

if ($overwriteBody == 1) {
	echo $body;
} else {
	echo $curBreadcrumb;
	echo '<div id="headerimportlib" class="pagetitle"><h1>' . _('Import Question Libraries') . '</h1></div>';

	if ($step == 1) {
		if ($page_fileErrorMsg !== '') {
			echo '<p class="noticetext">' . Sanitize::encodeStringForDisplay($page_fileErrorMsg) . '</p>';
		}
		?>
		<p><?php echo _('This page imports question libraries and questions from a JSON library export file.'); ?></p>
		<p><?php echo _('If you are creating export files by hand or using other software, omit the <code>uniqueid</code> field on new libraries and questions so fresh unique IDs are assigned on import.'); ?></p>
		<form enctype="multipart/form-data" method="post" action="importlib2.php?cid=<?php echo Sanitize::encodeUrlParam($cid); ?>">
			<p>
				<label for="userfile" class="form"><?php echo _('Import file (.json, .imas, or .gz):'); ?></label>
				<span class="formright"><input id="userfile" name="userfile" type="file" accept=".json,.imas,.gz,application/json" required /></span>
				<br class="form" />
			</p>
			<div class="submit">
				<button type="submit" class="primary"><?php echo _('Upload and Preview'); ?></button>
			</div>
		</form>

		<?php
	} else {
		$canAllowNonGroupLibs = ($isadmin || !empty($allownongrouplibs) || (($myspecialrights ?? 0) & 8) == 8);
		?>
		<div id="importconfig">
			<?php if ($previewData['description'] !== '') { ?>
				<p><strong><?php echo _('Package Description:'); ?></strong> <?php echo Sanitize::encodeStringForDisplay($previewData['description']); ?></p>
			<?php } ?>
			<p>
				<?php
				if ($previewData['sourceinstall'] !== '') {
					echo '<strong>' . _('Source:') . '</strong> ' . Sanitize::encodeStringForDisplay($previewData['sourceinstall']) . ' &nbsp;|&nbsp; ';
				}
				printf(_('%d libraries, %d questions in file'), $previewData['libcount'], $previewData['qcount']);
				if ($previewData['totalparts'] > 1 && $previewData['part'] > 0) {
					echo ' &nbsp;|&nbsp; ';
					printf(_('Part %d of %d'), $previewData['part'], $previewData['totalparts']);
				}
				?>
			</p>

			<form id="importform" method="post" action="importlib2.php?cid=<?php echo Sanitize::encodeUrlParam($cid); ?>">
				<input type="hidden" id="filekey" name="filekey" value="<?php echo Sanitize::encodeStringForDisplay($filekey); ?>" />
				<input type="hidden" id="selectedlibs" name="libs" value="" />

				<fieldset style="margin-bottom: 12px;">
					<legend><?php echo _('Import Options'); ?></legend>

					<p>
						<?php echo _('Parent library for top-level imported libraries:'); ?>
						<strong id="libnames"><?php echo _('Root'); ?></strong>
						<input type="hidden" name="parent" id="parent" value="0" />
						<button type="button" onclick="libselect()"><?php echo _('Select Parent'); ?></button>
					</p>

					<p>
						<?php echo _('If a library or question already exists on this system (matching uniqueid):'); ?><br/>
						<label><input type="radio" name="merge" value="1" checked="checked" /> <?php echo _('Update existing if newer (and allowed by permissions)'); ?></label><br/>
						<label><input type="radio" name="merge" value="-1" /> <?php echo _('Keep existing'); ?></label><br/>
						<?php if ($isadmin) {?>
						<label><input type="radio" name="merge" value="2" /> <?php echo _('Force update regardless of modification date (if allowed by permissions)'); ?></label><br/>
						<?php } ?>
						<span class="small"><?php echo _('Note: Existing libraries keep their current location in the library tree rather than being moved under the parent library selected above.'); ?></span>
					</p>

					<p>
						<label><input type="checkbox" name="skipimgcheck" id="skipimgcheck" value="1" /> <?php echo _('Skip checks for image changes when the filename is unchanged (still updates if the filename changed or an image is new)'); ?></label>
					</p>

					<p>
						<label for="qrights"><?php echo _('For newly added questions, set use rights to:'); ?></label>
						<select name="qrights" id="qrights">
							<option value="0"><?php echo _('Private'); ?></option>
							<option value="2" selected="selected"><?php echo _('Allow use, use as template, no modifications'); ?></option>
							<option value="3"><?php echo _('Allow use by all and modifications by group'); ?></option>
							<option value="4"><?php echo _('Allow use and modifications by all'); ?></option>
						</select><br/>
						<label><input type="checkbox" name="reuseqrights" id="reuseqrights" value="1" checked="checked" /> <?php echo _('Use question rights from import file, if available'); ?></label>
					</p>

					<p>
						<label for="librights"><?php echo _('For newly added libraries, set use rights to:'); ?></label>
						<select name="librights" id="librights">
							<option value="0"><?php echo _('Private'); ?></option>
							<option value="1"><?php echo _('Closed to group, private to others'); ?></option>
							<option value="2" selected="selected"><?php echo _('Open to group, private to others'); ?></option>
							<?php if ($canAllowNonGroupLibs) { ?>
								<option value="4"><?php echo _('Closed to all'); ?></option>
								<option value="5"><?php echo _('Open to group, closed to others'); ?></option>
								<option value="8"><?php echo _('Open to all'); ?></option>
							<?php } ?>
						</select><br/>
						<label><input type="checkbox" name="reuselibrights" id="reuselibrights" value="1" checked="checked" /> <?php echo _('Use library rights from import file, if available'); ?></label>
					</p>

					<?php if ($isadmin) { ?>
						<p>
							<label><input type="checkbox" name="importcopyrighted" id="importcopyrighted" value="1" /> <?php echo _('Import copyrighted questions (license = 0)?'); ?></label>
						</p>
					<?php } ?>
				</fieldset>

				<?php if ($isadmin || ($isgrpadmin && $cid === 'admin')) { ?>
					<fieldset style="margin-bottom: 12px;">
						<legend><?php echo $isadmin ? _('Import As (Ownership &amp; Permissions)') : _('Import Permissions'); ?></legend>
						<?php if ($isadmin) { ?>
							<p>
								<label><input type="radio" name="importas" value="self" checked="checked" />
									<?php printf(_('Self (%s)'), Sanitize::encodeStringForDisplay($userfullname ?? '')); ?></label><br/>
								<label><input type="radio" name="importas" value="other" />
									<?php echo _('Another user (owns any new libraries/questions)'); ?></label>
							</p>
							<div id="importaslookup" style="display:none; margin-left: 20px;">
								<?php
								require_once "../includes/userlookupform.php";
								generateUserLookupForm(_('Import as user:'), 'importasuser', '', false);
								?>
							</div>
						<?php } ?>
						<p>
							<?php echo _('Import using:'); ?>
							<label><input type="radio" name="importperms" value="admin" /> <?php echo $isadmin ? _('admin permissions') : _('group admin permissions'); ?></label>
							<label style="margin-left: 10px;"><input type="radio" name="importperms" value="user" checked="checked" /> <?php echo _('user permissions'); ?></label>
						</p>
					</fieldset>
				<?php } ?>

				<h2><?php echo _('Select Libraries to Import'); ?></h2>
				<p><?php echo _('Select which libraries from the export file to import. If a parent library is unchecked while a sublibrary is checked, the sublibrary will be placed under its nearest selected ancestor (or the parent library chosen above).'); ?></p>
				<div style="margin-bottom: 6px;">
					<button type="button" onclick="importTree.selectAll();"><?php echo _('Select All'); ?></button>
					<button type="button" onclick="importTree.unselectAll();"><?php echo _('Unselect All'); ?></button>
				</div>
				<div id="importtreecontainer"></div>

				<p id="formerror" class="noticetext" style="display:none;"></p>
				<p style="margin-top: 14px;">
					<button type="submit" id="startimportbtn" class="primary"><?php echo _('Import Selected Libraries'); ?></button>
					<a class="secondarybtn" href="importlib2.php?cid=<?php echo Sanitize::encodeUrlParam($cid); ?>" style="margin-left: 8px;"><?php echo _('Cancel'); ?></a>
				</p>
			</form>
		</div>

		<div id="importprogress" style="display:none;" aria-live="polite">
			<h2 id="progressheading"><?php echo _('Importing Libraries...'); ?></h2>
			<div class="import-progress-wrap" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="0" id="progressbarwrap">
				<div class="import-progress-bar" id="progressbar"></div>
			</div>
			<p id="progresstext"></p>
			<div id="progressstats"></div>
			<p id="progresserror" class="noticetext" style="display:none;"></p>
			<p id="progressactions">
				<button type="button" id="cancelimportbtn" class="secondarybtn"><?php echo _('Cancel Import'); ?></button>
			</p>
		</div>

		<script type="text/javascript">
		var curlibs = '0';
		function libselect() {
			GB_show(<?php echo json_encode(_('Library Select')); ?>, '../course/libtree3.php?libtree=popup&selectrights=1&select=parents&addroot=true&mode=single&cid=<?php echo Sanitize::encodeUrlParam($cid); ?>&libs=' + curlibs, 500);
		}
		function setlib(libs) {
			libs = libs || '0';
			document.getElementById('parent').value = libs;
			curlibs = libs;
		}
		function setlibnames(libn) {
			document.getElementById('libnames').textContent = libn || <?php echo json_encode(_('Root')); ?>;
		}

		class ImportLibTreeWidget extends AccessibleTreeWidget {
			// Do not uncheck children when collapsing a branch during selection
			clearChildSelections() {}
			selectAll() {
				const walk = (items) => {
					items.forEach(item => {
						if (this.canSelectItem(item) && !item.disabled && !item.locked) {
							this.selectedItems.add(item.id);
						}
						if (item.children && item.children.length > 0) {
							walk(item.children);
						}
					});
				};
				walk(this.data);
				this.updateSelectionUI();
				this.options.onSelectionChange(this.getSelectedItems(), this.getSelectedNames());
			}
			unselectAll() {
				super.unselectAll();
				this.options.onSelectionChange(this.getSelectedItems(), this.getSelectedNames());
			}
		}

		var importTreeData = <?php echo json_encode($previewData['tree'], JSON_HEX_TAG | JSON_INVALID_UTF8_IGNORE); ?>;
		var importTree = null;

		(function () {
			var endpoint = 'importlib2.php?cid=<?php echo Sanitize::encodeUrlParam($cid); ?>';
			var doneLink = <?php echo json_encode($doneLink); ?>;
			var doneLabel = <?php echo json_encode($doneLabel); ?>;
			var activeJobId = null;
			var cancelled = false;

			function updateSelectedHidden(ids) {
				document.getElementById('selectedlibs').value = ids.join(',');
			}

			$(function () {
				var container = document.getElementById('importtreecontainer');
				importTree = new ImportLibTreeWidget(container, importTreeData, {
					selectionMode: 'multi',
					selectableItems: 'all',
					showCounts: false,
					onSelectionChange: function (selectedIds) {
						updateSelectedHidden(selectedIds);
					}
				});
				updateSelectedHidden(importTree.getSelectedItems());

				$('input[name="importas"]').on('change', function () {
					$('#importaslookup').toggle($('input[name="importas"]:checked').val() === 'other');
				});

				// Prevent Enter in user lookup search box from submitting the whole import form
				$('#userlookupName').on('keydown', function (e) {
					if (e.key === 'Enter') {
						e.preventDefault();
						if (typeof userlookupByname === 'function') {
							userlookupByname();
						}
					}
				});
			});

			function postAjax(params) {
				var headers = {'Content-Type': 'application/x-www-form-urlencoded'};
				if (window.CSRFP && typeof CSRFP._getAuthKey === 'function') {
					headers[CSRFP.CSRFP_TOKEN] = CSRFP._getAuthKey();
				}
				var body = new URLSearchParams(params).toString();
				return fetch(endpoint, {
					method: 'POST',
					headers: headers,
					body: body,
					credentials: 'same-origin'
				}).then(function (r) {
					return r.json();
				});
			}

			function esc(s) {
				var d = document.createElement('div');
				d.textContent = String(s);
				return d.innerHTML;
			}

			function renderStats(stats) {
				if (!stats) { return; }
				var rows = [
					[<?php echo json_encode(_('New Libraries')); ?>, stats.newlibs || 0],
					[<?php echo json_encode(_('Updated Libraries')); ?>, stats.updatelibs || 0],
					[<?php echo json_encode(_('New Questions')); ?>, stats.newqs || 0],
					[<?php echo json_encode(_('Updated Questions')); ?>, stats.updateqs || 0],
					[<?php echo json_encode(_('Library Assignments Added')); ?>, stats.newlibitems || 0]
				];
				if (stats.skippedqs > 0) {
					rows.push([<?php echo json_encode(_('Existing Questions Kept Unchanged')); ?>, stats.skippedqs]);
				}
				if (stats.skippedqs_noperm > 0) {
					rows.push([<?php echo json_encode(_('Question Updates Skipped (No Permission)')); ?>, stats.skippedqs_noperm]);
				}
				if (stats.skippedlibs_noperm > 0) {
					rows.push([<?php echo json_encode(_('Library Updates Skipped (No Permission)')); ?>, stats.skippedlibs_noperm]);
				}
				if (stats.skippedlibitems_noperm > 0) {
					rows.push([<?php echo json_encode(_('Library Assignments Skipped (No Permission)')); ?>, stats.skippedlibitems_noperm]);
				}
				if (stats.skippedcopyright > 0) {
					rows.push([<?php echo json_encode(_('Copyrighted Questions Skipped')); ?>, stats.skippedcopyright]);
				}
				if (stats.imgwarnings > 0) {
					rows.push([<?php echo json_encode(_('Question Images Failed to Rehost')); ?>, stats.imgwarnings]);
				}
				if (stats.unresolvedrefs > 0) {
					rows.push([<?php echo json_encode(_('Unresolved Question References')); ?>, stats.unresolvedrefs]);
				}
				var html = '<ul>';
				rows.forEach(function (r) {
					html += '<li>' + esc(r[0]) + ': <strong>' + esc(r[1]) + '</strong></li>';
				});
				html += '</ul>';
				document.getElementById('progressstats').innerHTML = html;
			}

			function setProgress(pct, text) {
				pct = Math.max(0, Math.min(100, Math.round(pct)));
				document.getElementById('progressbar').style.width = pct + '%';
				document.getElementById('progressbarwrap').setAttribute('aria-valuenow', String(pct));
				document.getElementById('progresstext').textContent = text;
			}

			function showImportError(msg) {
				var errEl = document.getElementById('progresserror');
				errEl.textContent = msg;
				errEl.style.display = '';
				document.getElementById('progressactions').innerHTML =
					'<a href="importlib2.php?cid=<?php echo Sanitize::encodeUrlParam($cid); ?>">' + esc(<?php echo json_encode(_('Start over')); ?>) + '</a>';
			}

			function runFinalize() {
				if (cancelled) { return; }
				setProgress(95, <?php echo json_encode(_('Finalizing library assignments and question references...')); ?>);
				postAjax({action: 'finalize', jobid: activeJobId}).then(function (d) {
					if (d.error) {
						showImportError(d.error);
						return;
					}
					activeJobId = null;
					setProgress(100, <?php echo json_encode(_('Import complete.')); ?>);
					document.getElementById('progressheading').textContent = <?php echo json_encode(_('Import Successful')); ?>;
					renderStats(d.stats);
					document.getElementById('progressactions').innerHTML =
						'<a class="primary" href="' + esc(doneLink) + '">' + esc(doneLabel) + '</a> &nbsp; ' +
						'<a href="importlib2.php?cid=<?php echo Sanitize::encodeUrlParam($cid); ?>">' + esc(<?php echo json_encode(_('Import another file')); ?>) + '</a>';
				}).catch(function (e) {
					showImportError(String(e));
				});
			}

			function runNextBatch() {
				if (cancelled) { return; }
				postAjax({action: 'batch', jobid: activeJobId}).then(function (d) {
					if (d.error) {
						showImportError(d.error);
						return;
					}
					renderStats(d.stats);
					var pct = d.totalqs > 0 ? 10 + (85 * d.processedqs / d.totalqs) : 90;
					setProgress(
						pct,
						<?php echo json_encode(_('Imported ')); ?> + d.processedqs + ' / ' + d.totalqs +
						<?php echo json_encode(_(' questions (batch ')); ?> + d.batchidx + ' / ' + d.totalbatches + ')'
					);
					if (d.phase === 'batch') {
						runNextBatch();
					} else {
						runFinalize();
					}
				}).catch(function (e) {
					showImportError(String(e));
				});
			}

			document.getElementById('importform').addEventListener('submit', function (e) {
				e.preventDefault();
				var formErr = document.getElementById('formerror');
				formErr.style.display = 'none';

				var libsVal = document.getElementById('selectedlibs').value;
				if (!libsVal) {
					formErr.textContent = <?php echo json_encode(_('Please select at least one library to import.')); ?>;
					formErr.style.display = '';
					return;
				}

				var importasEl = document.querySelector('input[name="importas"]:checked');
				var importasVal = importasEl ? importasEl.value : 'self';
				var importasUserVal = '';
				if (importasVal === 'other') {
					var selUser = document.getElementById('importasuser');
					if (!selUser || !selUser.value || parseInt(selUser.value, 10) <= 0) {
						formErr.textContent = <?php echo json_encode(_('Please search for and select a user to import as.')); ?>;
						formErr.style.display = '';
						return;
					}
					importasUserVal = selUser.value;
				}

				var mergeEl = document.querySelector('input[name="merge"]:checked');
				var importpermsEl = document.querySelector('input[name="importperms"]:checked');
				var payload = {
					action: 'init',
					filekey: document.getElementById('filekey').value,
					libs: libsVal,
					parent: document.getElementById('parent').value,
					merge: mergeEl ? mergeEl.value : '1',
					qrights: document.getElementById('qrights').value,
					librights: document.getElementById('librights').value,
					importas: importasVal,
					importperms: importpermsEl ? importpermsEl.value : 'user'
				};
				if (document.getElementById('reuseqrights').checked) {
					payload.reuseqrights = '1';
				}
				if (document.getElementById('reuselibrights').checked) {
					payload.reuselibrights = '1';
				}
				if (document.getElementById('skipimgcheck').checked) {
					payload.skipimgcheck = '1';
				}
				var copyEl = document.getElementById('importcopyrighted');
				if (copyEl && copyEl.checked) {
					payload.importcopyrighted = '1';
				}
				if (importasUserVal !== '') {
					payload.importasuser = importasUserVal;
				}

				cancelled = false;
				document.getElementById('importconfig').style.display = 'none';
				document.getElementById('importprogress').style.display = '';
				setProgress(5, <?php echo json_encode(_('Creating libraries and preparing question batches...')); ?>);

				postAjax(payload).then(function (d) {
					if (d.error) {
						showImportError(d.error);
						return;
					}
					activeJobId = d.jobid;
					renderStats(d.stats);
					if (d.phase === 'batch') {
						setProgress(10, <?php echo json_encode(_('Starting question import (')); ?> + d.totalqs + <?php echo json_encode(_(' questions in ')); ?> + d.totalbatches + <?php echo json_encode(_(' batches)...')); ?>);
						runNextBatch();
					} else {
						runFinalize();
					}
				}).catch(function (e) {
					showImportError(String(e));
				});
			});

			document.getElementById('cancelimportbtn').addEventListener('click', function () {
				cancelled = true;
				this.disabled = true;
				if (activeJobId) {
					postAjax({action: 'cancel', jobid: activeJobId}).finally(function () {
						activeJobId = null;
						showImportError(<?php echo json_encode(_('Import cancelled. Any libraries or batches already committed remain in the database.')); ?>);
					});
				} else {
					showImportError(<?php echo json_encode(_('Import cancelled.')); ?>);
				}
			});
		})();
		</script>
		<?php
	}
}
require_once "../footer.php";
