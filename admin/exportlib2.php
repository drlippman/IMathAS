<?php
//IMathAS:  Library export (JSON edition)
//(c) 2026 David Lippman

ini_set("max_execution_time", "900");

/*** master php includes *******/
require_once "../init.php";
require_once "../includes/filehandler.php";
require_once "itemexportfields.php";

mb_substitute_character("none");

$storebase = $imasroot . '/filestore/';
$storebaseenc = str_replace('/', '\\/', $storebase);
$absbase = $GLOBALS['basesiteurl'] . '/filestore/';
$absbaseenc = str_replace('/', '\\/', $absbase);

function makeFilestoreAbs($str) {
	global $storebase, $storebaseenc, $absbase, $absbaseenc;
	$str = str_replace('"' . $storebase, '"' . $absbase, $str);
	$str = str_replace('"' . $storebaseenc, '"' . $absbaseenc, $str);
	$str = signfileurlsperm($str);
	return $str;
}

/**
 * Build SQL visibility/filter clause for imas_questionset (alias iq, joined with imas_users iu).
 */
function buildQuestionFilterSql($isadmin, $isgrpadmin, $userid, $groupid, $nonpriv, $noncopyright, $excludenc, &$params) {
	$conds = array('iq.deleted = 0');
	if ($nonpriv) {
		$conds[] = 'iq.userights > 0';
	} else if (!$isadmin) {
		if ($isgrpadmin) {
			$conds[] = '(iu.groupid = ? OR iq.userights > 0)';
			$params[] = $groupid;
		} else {
			$conds[] = '(iq.ownerid = ? OR iq.userights > 0)';
			$params[] = $userid;
		}
	}
	if ($noncopyright) {
		$conds[] = 'iq.license > 0';
	}
	if ($excludenc) {
		$conds[] = 'iq.license <> 3';
	}
	return implode(' AND ', $conds);
}

// set page variables
$overwriteBody = 0;
$body = "";
$pagetitle = $installname . ' ' . _('Library Export');
$isadmin = false;
$isgrpadmin = false;
$splitInfo = null;
$errorMsg = '';

// CHECK PERMISSIONS AND SET FLAGS
if ($myrights < 20) {
	$overwriteBody = 1;
	$body = _('You need to log in as a teacher to access this page.');
} else if ((!isset($_GET['cid']) || $_GET['cid'] === 'admin') && $myrights < 75) {
	$overwriteBody = 1;
	$body = _('You need to log in as an admin to access this page.');
} else if (isset($_GET['cid']) && $_GET['cid'] !== 'admin' && !isset($teacherid)) {
	$overwriteBody = 1;
	$body = _('You need to log in as a teacher to access this page.');
} else if ($myrights < 75 && !empty($CFG['GEN']['noimathasexportfornonadmins'])) {
	$overwriteBody = 1;
	$body = _('Library export is only available to administrators.');
} else {
	$cid = isset($_GET['cid']) ? Sanitize::courseId($_GET['cid']) : 'admin';

	if ($cid === 'admin' || !empty($adminasteacher)) {
		if ($myrights == 100) {
			$isadmin = true;
		} else if ($myrights >= 75) {
			$isgrpadmin = true;
		}
	}

	if ($isadmin || $isgrpadmin) {
		$curBreadcrumb = "<div class=breadcrumb>$breadcrumbbase <a href=\"admin2.php\">" . _('Admin') . "</a> &gt; " . _('Export Libraries') . "</div>\n";
	} else {
		$curBreadcrumb = "<div class=breadcrumb>$breadcrumbbase <a href=\"../course/course.php?cid=$cid\">" . Sanitize::encodeStringForDisplay($coursename ?? '') . "</a> &gt; " . _('Export Libraries') . "</div>\n";
	}

	if (isset($_POST['export'])) {
		$rawlibs = is_string($_POST['libs'] ?? null) ? explode(',', $_POST['libs']) : array();
		$selectedIds = array_values(array_unique(array_filter(array_map('intval', $rawlibs), function ($v) {
			return $v > 0;
		})));

		$nonpriv = !empty($_POST['nonpriv']);
		$noncopyright = !empty($_POST['noncopyright']);
		$excludenc = !empty($_POST['excludenc']);
		$maxPerFile = isset($_POST['maxperfile']) ? max(0, intval($_POST['maxperfile'])) : 2000;
		$packdescription = trim(Sanitize::stripHtmlTags($_POST['packdescription'] ?? ''));

		if (count($selectedIds) == 0) {
			$errorMsg = _('No libraries selected.');
		} else {
			// Fetch ONLY the explicitly selected libraries (do NOT auto-include child libraries)
			$libFields = $db_fields['libraries'];
			$ph = Sanitize::generateQueryPlaceholders($selectedIds);
			$lparams = $selectedIds;
			$lquery = "SELECT id,$libFields FROM imas_libraries WHERE id IN ($ph) AND deleted=0";
			if ($nonpriv) {
				$lquery .= " AND userights > 0";
			} else if (!$isadmin) {
				if ($isgrpadmin) {
					$lquery .= " AND (groupid = ? OR userights > 2)";
					$lparams[] = $groupid;
				} else {
					$lquery .= " AND (ownerid = ? OR userights > 2 OR (userights > 0 AND userights < 3 AND groupid = ?))";
					$lparams[] = $userid;
					$lparams[] = $groupid;
				}
			}
			$lquery .= " ORDER BY id ASC";
			$stm = $DBH->prepare($lquery);
			$stm->execute($lparams);

			$selectedLibs = array();
			while ($row = $stm->fetch(PDO::FETCH_ASSOC)) {
				$selectedLibs[(int)$row['id']] = $row;
			}

			if (count($selectedLibs) == 0) {
				$errorMsg = _('No eligible libraries found for the current selection and filters.');
			} else {
				// Remap each selected library's parent to the nearest selected ancestor (or 0 if none)
				$ancestorCache = array();
				foreach ($selectedLibs as $lid => $lrow) {
					$ancestorCache[$lid] = (int)$lrow['parent'];
				}
				$unresolvedParents = array();
				foreach ($selectedLibs as $lid => $lrow) {
					$p = (int)$lrow['parent'];
					if ($p > 0 && !isset($selectedLibs[$p])) {
						$unresolvedParents[$p] = true;
					}
				}
				$depth = 0;
				while (count($unresolvedParents) > 0 && $depth < 20) {
					$depth++;
					$toLookup = array_keys($unresolvedParents);
					$unresolvedParents = array();
					$pph = Sanitize::generateQueryPlaceholders($toLookup);
					$pstm = $DBH->prepare("SELECT id,parent FROM imas_libraries WHERE id IN ($pph)");
					$pstm->execute($toLookup);
					while ($prow = $pstm->fetch(PDO::FETCH_ASSOC)) {
						$pid = (int)$prow['id'];
						$pparent = (int)$prow['parent'];
						$ancestorCache[$pid] = $pparent;
						if ($pparent > 0 && !isset($selectedLibs[$pparent]) && !array_key_exists($pparent, $ancestorCache)) {
							$unresolvedParents[$pparent] = true;
						}
					}
					foreach ($toLookup as $tid) {
						if (!array_key_exists($tid, $ancestorCache)) {
							$ancestorCache[$tid] = 0;
						}
					}
				}

				$resolvedParent = array();
				foreach ($selectedLibs as $lid => $lrow) {
					$cur = (int)$lrow['parent'];
					$visited = array($lid => true);
					$foundParent = 0;
					while ($cur > 0 && !isset($visited[$cur])) {
						$visited[$cur] = true;
						if (isset($selectedLibs[$cur])) {
							$foundParent = $cur;
							break;
						}
						$cur = $ancestorCache[$cur] ?? 0;
					}
					$resolvedParent[$lid] = $foundParent;
				}

				// Topologically sort selected libraries (parents before children) and assign 1-based export IDs
				$childrenByParent = array();
				foreach ($selectedLibs as $lid => $lrow) {
					$p = $resolvedParent[$lid];
					if (!isset($childrenByParent[$p])) {
						$childrenByParent[$p] = array();
					}
					$childrenByParent[$p][] = $lid;
				}
				$orderedLibIds = array();
				$visitedOrder = array();
				$walkOrder = function ($parentId) use (&$walkOrder, &$childrenByParent, &$orderedLibIds, &$visitedOrder) {
					if (empty($childrenByParent[$parentId])) {
						return;
					}
					foreach ($childrenByParent[$parentId] as $childId) {
						if (isset($visitedOrder[$childId])) {
							continue;
						}
						$visitedOrder[$childId] = true;
						$orderedLibIds[] = $childId;
						$walkOrder($childId);
					}
				};
				$walkOrder(0);
				// Append any remaining (e.g., if DB had a cycle)
				foreach (array_keys($selectedLibs) as $lid) {
					if (!isset($visitedOrder[$lid])) {
						$orderedLibIds[] = $lid;
					}
				}

				$libIdMap = array();
				$exportLibraries = array();
				$libcnt = 1;
				foreach ($orderedLibIds as $lid) {
					$libIdMap[$lid] = $libcnt;
					$libcnt++;
				}
				foreach ($orderedLibIds as $lid) {
					$row = $selectedLibs[$lid];
					$exportId = $libIdMap[$lid];
					unset($row['id']);
					$p = $resolvedParent[$lid];
					$row['parent'] = ($p > 0 && isset($libIdMap[$p])) ? $libIdMap[$p] : 0;
					$exportLibraries[$exportId] = $row;
				}

				// Fetch eligible library items for these selected libraries in deterministic order
				$libKeys = array_keys($selectedLibs);
				$lph = Sanitize::generateQueryPlaceholders($libKeys);
				$qparams = $libKeys;
				$qfilterSql = buildQuestionFilterSql($isadmin, $isgrpadmin, $userid, $groupid, $nonpriv, $noncopyright, $excludenc, $qparams);
				$query = "SELECT ili.qsetid, ili.libid FROM imas_library_items AS ili ";
				$query .= "JOIN imas_questionset AS iq ON ili.qsetid = iq.id ";
				$query .= "LEFT JOIN imas_users AS iu ON iq.ownerid = iu.id ";
				$query .= "WHERE ili.libid IN ($lph) AND ili.junkflag = 0 AND ili.deleted = 0 AND $qfilterSql ";
				$query .= "ORDER BY iq.id ASC, ili.libid ASC";
				$stm = $DBH->prepare($query);
				$stm->execute($qparams);

				$allQsetIds = array();
				$seenQset = array();
				$qsetToExportLibs = array();
				while ($row = $stm->fetch(PDO::FETCH_ASSOC)) {
					$qsetid = (int)$row['qsetid'];
					$elib = $libIdMap[(int)$row['libid']];
					if (!isset($seenQset[$qsetid])) {
						$seenQset[$qsetid] = true;
						$allQsetIds[] = $qsetid;
						$qsetToExportLibs[$qsetid] = array();
					}
					$qsetToExportLibs[$qsetid][] = $elib;
				}

				$totalQs = count($allQsetIds);
				$totalParts = ($maxPerFile > 0 && $totalQs > $maxPerFile) ? (int)ceil($totalQs / $maxPerFile) : 1;

				if ($totalParts > 1 && !isset($_POST['part'])) {
					// Large export: show split-file download page so each part stays manageable
					$splitInfo = array(
						'totalLibs' => count($exportLibraries),
						'totalQs' => $totalQs,
						'maxPerFile' => $maxPerFile,
						'totalParts' => $totalParts,
						'libs' => implode(',', $selectedIds),
						'nonpriv' => $nonpriv ? 1 : 0,
						'noncopyright' => $noncopyright ? 1 : 0,
						'excludenc' => $excludenc ? 1 : 0,
						'packdescription' => $packdescription
					);
				} else {
					$part = isset($_POST['part']) ? max(1, min($totalParts, intval($_POST['part']))) : 1;
					if ($totalParts > 1) {
						$sliceQsetIds = array_slice($allQsetIds, ($part - 1) * $maxPerFile, $maxPerFile);
					} else {
						$sliceQsetIds = $allQsetIds;
					}

					// Build export QID map and libitems for this slice
					$qsmap = array();
					$qscnt = 0;
					$exportLibItems = array();
					foreach ($sliceQsetIds as $qsetid) {
						$qsmap[$qsetid] = $qscnt;
						foreach ($qsetToExportLibs[$qsetid] as $elib) {
							if (!isset($exportLibItems[$elib])) {
								$exportLibItems[$elib] = array();
							}
							$exportLibItems[$elib][] = $qscnt;
						}
						$qscnt++;
					}

					// Follow transitive question dependencies (includecodefrom, includeqtextfrom, a11yalt)
					$dependencies = array();
					$tocheck = $sliceQsetIds;
					$depDepth = 0;
					while (count($tocheck) > 0 && $depDepth < 10) {
						$depDepth++;
						$includedqs = array();
						foreach (array_chunk($tocheck, 1000) as $chunk) {
							$cph = Sanitize::generateQueryPlaceholders($chunk);
							$dquery = "SELECT id,control,qtext,a11yalt FROM imas_questionset WHERE id IN ($cph) ";
							$dquery .= "AND (control LIKE '%includecodefrom%' OR qtext LIKE '%includeqtextfrom%' OR a11yalt > 0)";
							$dstm = $DBH->prepare($dquery);
							$dstm->execute($chunk);
							while ($dline = $dstm->fetch(PDO::FETCH_ASSOC)) {
								$did = (int)$dline['id'];
								if (!isset($dependencies[$did])) {
									$dependencies[$did] = array();
								}
								if (preg_match_all('/includecodefrom\((\d+)\)/', $dline['control'], $matches, PREG_PATTERN_ORDER) > 0) {
									foreach ($matches[1] as $m) {
										$mid = (int)$m;
										if ($mid > 0) {
											$includedqs[$mid] = true;
											$dependencies[$did][] = $mid;
										}
									}
								}
								if (preg_match_all('/includeqtextfrom\((\d+)\)/', $dline['qtext'], $matches, PREG_PATTERN_ORDER) > 0) {
									foreach ($matches[1] as $m) {
										$mid = (int)$m;
										if ($mid > 0) {
											$includedqs[$mid] = true;
											$dependencies[$did][] = $mid;
										}
									}
								}
								if ((int)$dline['a11yalt'] > 0) {
									$aid = (int)$dline['a11yalt'];
									$includedqs[$aid] = true;
									$dependencies[$did][] = $aid;
								}
								$dependencies[$did] = array_values(array_unique($dependencies[$did]));
							}
						}

						// Only pull new dependency questions that actually exist and pass visibility/license filters
						$newCandidates = array();
						foreach (array_keys($includedqs) as $candId) {
							if (!isset($qsmap[$candId])) {
								$newCandidates[] = $candId;
							}
						}
						$tocheck = array();
						if (count($newCandidates) > 0) {
							foreach (array_chunk($newCandidates, 1000) as $chunk) {
								$cph = Sanitize::generateQueryPlaceholders($chunk);
								$fparams = $chunk;
								$ffilterSql = buildQuestionFilterSql($isadmin, $isgrpadmin, $userid, $groupid, $nonpriv, $noncopyright, $excludenc, $fparams);
								$fstm = $DBH->prepare("SELECT iq.id FROM imas_questionset AS iq LEFT JOIN imas_users AS iu ON iq.ownerid = iu.id WHERE iq.id IN ($cph) AND $ffilterSql");
								$fstm->execute($fparams);
								while ($frow = $fstm->fetch(PDO::FETCH_NUM)) {
									$validId = (int)$frow[0];
									if (!isset($qsmap[$validId])) {
										$qsmap[$validId] = $qscnt;
										$qscnt++;
										$tocheck[] = $validId;
									}
								}
							}
						}
					}

					// Fetch question images and question records in chunks
					$exportQuestionset = array();
					$allExportQids = array_keys($qsmap);
					if (count($allExportQids) > 0) {
						$qimgmap = array();
						$qimgMd5Cache = array();
						$includeQimgMd5 = (getfilehandlertype('filehandlertypecfiles') != 's3');
						foreach (array_chunk($allExportQids, 1000) as $chunk) {
							$cph = Sanitize::generateQueryPlaceholders($chunk);
							$istm = $DBH->prepare("SELECT qsetid,var,filename,alttext FROM imas_qimages WHERE qsetid IN ($cph)");
							$istm->execute($chunk);
							while ($iline = $istm->fetch(PDO::FETCH_ASSOC)) {
								$qsid = (int)$iline['qsetid'];
								unset($iline['qsetid']);
								$origFn = $iline['filename'];
								$iline['filename'] = getqimageurl($origFn, true);
								if ($includeQimgMd5) {
									if (!array_key_exists($origFn, $qimgMd5Cache)) {
										$qimgMd5Cache[$origFn] = getqimagemd5($origFn);
									}
									if ($qimgMd5Cache[$origFn] !== '') {
										$iline['md5'] = $qimgMd5Cache[$origFn];
									}
								}
								$qimgmap[$qsid][] = $iline;
							}
						}

						foreach (array_chunk($allExportQids, 1000) as $chunk) {
							$cph = Sanitize::generateQueryPlaceholders($chunk);
							$qstm = $DBH->prepare("SELECT id," . $db_fields['questionset'] . " FROM imas_questionset WHERE id IN ($cph)");
							$qstm->execute($chunk);
							while ($qline = $qstm->fetch(PDO::FETCH_ASSOC)) {
								$localId = (int)$qline['id'];
								$exportQid = $qsmap[$localId];
								unset($qline['id']);

								if ((int)$qline['hasimg'] === 1) {
									if (isset($qimgmap[$localId])) {
										$qline['qimgs'] = $qimgmap[$localId];
									} else {
										$qline['hasimg'] = 0;
									}
								}
								if (isset($dependencies[$localId])) {
									$mappedDeps = array();
									foreach ($dependencies[$localId] as $depLocalId) {
										if (isset($qsmap[$depLocalId])) {
											$mappedDeps[] = $qsmap[$depLocalId];
										}
									}
									if (count($mappedDeps) > 0) {
										$qline['dependencies'] = $mappedDeps;
									}
								}

								$qline['qtext'] = makeFilestoreAbs($qline['qtext']);
								$qline['solution'] = makeFilestoreAbs($qline['solution']);
								$qline['replaceby'] = 0;

								$qline['control'] = preg_replace_callback('/includecodefrom\((\d+)\)/', function ($matches) use ($qsmap) {
									$mid = (int)$matches[1];
									if (isset($qsmap[$mid])) {
										return "includecodefrom(EID" . $qsmap[$mid] . ")";
									}
									return $matches[0];
								}, $qline['control']);

								if (empty($qline['qcontrol'])) {
									unset($qline['qcontrol']);
								}
								if (empty($qline['answer'])) {
									unset($qline['answer']);
								}

								$qline['qtext'] = preg_replace_callback('/includeqtextfrom\((\d+)\)/', function ($matches) use ($qsmap) {
									$mid = (int)$matches[1];
									if (isset($qsmap[$mid])) {
										return "includeqtextfrom(EID" . $qsmap[$mid] . ")";
									}
									return $matches[0];
								}, $qline['qtext']);

								if ((int)$qline['a11yalt'] > 0) {
									if (isset($qsmap[(int)$qline['a11yalt']])) {
										$qline['a11yalt'] = $qsmap[(int)$qline['a11yalt']];
									} else {
										$qline['a11yalt'] = 0;
										$qline['a11yalttype'] = 0;
									}
								}
								$exportQuestionset[$exportQid] = $qline;
							}
						}
						ksort($exportQuestionset);
					}

					$output = array(
						'format' => 'imaslib2',
						'sourceinstall' => $installname,
						'description' => $packdescription,
						'part' => $part,
						'totalparts' => $totalParts,
						'libraries' => $exportLibraries,
						'libitems' => (count($exportLibItems) > 0 ? $exportLibItems : new stdClass()),
						'questionset' => (count($exportQuestionset) > 0 ? $exportQuestionset : new stdClass())
					);

					$out = json_encode($output, JSON_HEX_TAG | JSON_INVALID_UTF8_IGNORE);
					if ($out === false) {
						header('Content-Type: text/plain; charset=utf-8');
						echo 'Error generating export JSON (error ' . json_last_error() . ': ' . json_last_error_msg() . ')';
					} else {
						$filename = ($totalParts > 1)
							? "imaslibexport-part{$part}of{$totalParts}.json"
							: "imaslibexport.json";
						header('Content-Type: application/json; charset=utf-8');
						header('Content-Disposition: attachment; filename="' . $filename . '"');
						header('Content-Length: ' . strlen($out));
						echo $out;
					}
					exit;
				}
			}
		}
	}
}

/******* begin html output ********/
$placeinhead = '<link rel="stylesheet" href="' . $staticroot . '/javascript/accessibletree.css?v=121926" type="text/css" />';
$placeinhead .= '<script type="text/javascript" src="' . $staticroot . '/javascript/accessibletree.js?v=121926"></script>';

require_once "../header.php";

if ($overwriteBody == 1) {
	echo $body;
} else if ($splitInfo !== null) {
	echo $curBreadcrumb;
	?>
	<div id="headerexportlib" class="pagetitle"><h1><?php echo _('Library Export - Multiple Files'); ?></h1></div>
	<p><?php
		printf(
			_('Your selection contains %d libraries and %d questions. To keep file sizes manageable for upload and import, this export has been split into %d files (up to %d questions per file).'),
			$splitInfo['totalLibs'],
			$splitInfo['totalQs'],
			$splitInfo['totalParts'],
			$splitInfo['maxPerFile']
		);
	?></p>
	<p><?php echo _('Download each part below, then import them one at a time using Import Libraries. Each file includes the full selected library structure and any question dependencies required by its questions.'); ?></p>
	<ul class="nomark">
	<?php
	for ($p = 1; $p <= $splitInfo['totalParts']; $p++) {
		$startNum = ($p - 1) * $splitInfo['maxPerFile'] + 1;
		$endNum = min($splitInfo['totalQs'], $p * $splitInfo['maxPerFile']);
		?>
		<li style="margin-bottom: 8px;">
			<form method="post" action="exportlib2.php?cid=<?php echo Sanitize::encodeUrlParam($cid); ?>" style="display:inline;" onsubmit="markPartDownloaded(<?php echo $p; ?>)">
				<input type="hidden" name="export" value="1" />
				<input type="hidden" name="libs" value="<?php echo Sanitize::encodeStringForDisplay($splitInfo['libs']); ?>" />
				<?php if ($splitInfo['nonpriv']) { ?><input type="hidden" name="nonpriv" value="1" /><?php } ?>
				<?php if ($splitInfo['noncopyright']) { ?><input type="hidden" name="noncopyright" value="1" /><?php } ?>
				<?php if ($splitInfo['excludenc']) { ?><input type="hidden" name="excludenc" value="1" /><?php } ?>
				<input type="hidden" name="packdescription" value="<?php echo Sanitize::encodeStringForDisplay($splitInfo['packdescription']); ?>" />
				<input type="hidden" name="maxperfile" value="<?php echo intval($splitInfo['maxPerFile']); ?>" />
				<input type="hidden" name="part" value="<?php echo $p; ?>" />
				<button type="submit" class="primary"><?php
					printf(_('Download Part %d of %d (Questions %d–%d)'), $p, $splitInfo['totalParts'], $startNum, $endNum);
				?></button>
				<span id="partstatus-<?php echo $p; ?>" class="small" style="margin-left: 6px;"></span>
			</form>
		</li>
		<?php
	}
	?>
	</ul>
	<p style="margin-top: 16px;">
		<form method="post" action="exportlib2.php?cid=<?php echo Sanitize::encodeUrlParam($cid); ?>" style="display:inline;">
			<input type="hidden" name="export" value="1" />
			<input type="hidden" name="libs" value="<?php echo Sanitize::encodeStringForDisplay($splitInfo['libs']); ?>" />
			<?php if ($splitInfo['nonpriv']) { ?><input type="hidden" name="nonpriv" value="1" /><?php } ?>
			<?php if ($splitInfo['noncopyright']) { ?><input type="hidden" name="noncopyright" value="1" /><?php } ?>
			<?php if ($splitInfo['excludenc']) { ?><input type="hidden" name="excludenc" value="1" /><?php } ?>
			<input type="hidden" name="packdescription" value="<?php echo Sanitize::encodeStringForDisplay($splitInfo['packdescription']); ?>" />
			<input type="hidden" name="maxperfile" value="0" />
			<input type="hidden" name="part" value="1" />
			<button type="submit" class="secondarybtn"><?php echo _('Download all as a single file instead'); ?></button>
		</form>
		&nbsp;
		<a href="exportlib2.php?cid=<?php echo Sanitize::encodeUrlParam($cid); ?>"><?php echo _('Start over'); ?></a>
	</p>
	<script type="text/javascript">
	function markPartDownloaded(p) {
		var el = document.getElementById('partstatus-' + p);
		if (el) {
			el.textContent = <?php echo json_encode(_('Download started')); ?>;
		}
	}
	</script>
	<?php
} else {
	echo $curBreadcrumb;
	?>
	<div id="headerexportlib" class="pagetitle"><h1><?php echo _('Library Export'); ?></h1></div>
	<?php
	if ($errorMsg !== '') {
		echo '<p class="noticetext">' . Sanitize::encodeStringForDisplay($errorMsg) . '</p>';
	}
	?>
	<form method="post" action="exportlib2.php?cid=<?php echo Sanitize::encodeUrlParam($cid); ?>">
		<p><?php echo _('Select the libraries you want to export. Selecting a parent library does <strong>not</strong> automatically include its child libraries &mdash; to include all sublibraries, use the <em>Actions &rarr; Select all children</em> menu on that library. Hierarchy among the selected libraries will be maintained.'); ?></p>

		<?php
		$select = "all";
		$mode = "multi";
		$hideunassigned = true;
		$includecounts = true;
		$_GET['selectrights'] = 0;
		require_once "../course/libtree3.php";
		?>

		<fieldset style="margin-top: 12px;">
			<legend><?php echo _('Export Options'); ?></legend>
			<ul class="checklist">
				<li><label><input type="checkbox" name="nonpriv" value="1" checked="checked" />
					<?php echo _('Limit to non-private questions and libraries'); ?></label></li>
				<li><label><input type="checkbox" name="noncopyright" value="1" checked="checked" />
					<?php echo _('Exclude copyrighted questions'); ?></label></li>
				<li><label><input type="checkbox" name="excludenc" value="1" />
					<?php echo _('Exclude CC-BY-SA-NC licensed questions'); ?></label></li>
			</ul>
			<p>
				<label for="maxperfile"><?php echo _('Maximum questions per file:'); ?></label>
				<input type="number" id="maxperfile" name="maxperfile" value="2000" min="0" step="100" size="6" style="width: 7em;" />
				<span class="small"><?php echo _('(Exports larger than this will be split into multiple downloadable files. Enter 0 for a single file.)'); ?></span>
			</p>
			<p>
				<label for="packdescription" class="form"><?php echo _('Package Description'); ?></label>
				<span class="formright">
					<textarea name="packdescription" id="packdescription" rows="4" cols="60"></textarea>
				</span><br class="form" />
			</p>
		</fieldset>

		<div class="submit">
			<button type="submit" class="primary" name="export" value="1"><?php echo _('Export'); ?></button>
		</div>
	</form>
	<?php
}
require_once "../footer.php";
