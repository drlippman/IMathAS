<?php
//IMathAS:  Add/modify blocks of items on course page
//(c) 2006 David Lippman

/*** master php includes *******/
require_once "../init.php";
require_once "../includes/htmlutil.php";
require_once "../includes/TeacherAuditLog.php";
require_once "../includes/sectiondates.php";

/*** pre-html data manipulation, including function code *******/

//set some page specific variables and counters
$overwriteBody = 0;
$body = "";
//$pagetitle = "Manage Student Groups";
//$curBreadcrumb = "$breadcrumbbase <a href=\"course.php?cid=" . $_GET['cid'] . "\">$coursename</a> ";


if (!(isset($teacherid))) { // loaded by a NON-teacher
	$overwriteBody=1;
	$body = "You need to log in as a teacher to access this page";
} else {
	$cid = Sanitize::courseId($_GET['cid']);

	// section mode: edit section dates instead of default dates
	$mcdsection = '';
	$mcdsections = getCourseSections($cid);
	if (!empty($_GET['section'])) {
		foreach ($mcdsections as $sec) {
			if ($sec['name'] === $_GET['section']) { $mcdsection = $sec['name']; break; }
		}
		if ($mcdsection === '') {
			echo 'Invalid section';
			exit;
		}
	}

	if (isset($_POST['chgcnt']) && $mcdsection !== '') {
		// SECTION MODE SAVE: only fields changed from their prefilled (effective) values are written
		require_once "../includes/parsedatetime.php";
		$DBH->beginTransaction(); // all rows and the audit log are saved together
		$cnt = is_numeric($_POST['chgcnt']) ? min(50000, max(0, intval($_POST['chgcnt']))) : 0;
		$defs = array('A'=>array(), 'F'=>array());
		$stm = $DBH->prepare("SELECT id,name,startdate,enddate,LPcutoff,date_by_lti FROM imas_assessments WHERE courseid=?");
		$stm->execute(array($cid));
		while ($row = $stm->fetch(PDO::FETCH_ASSOC)) { $defs['A'][$row['id']] = $row; }
		$stm = $DBH->prepare("SELECT id,name,startdate,enddate,postby,replyby,0 AS date_by_lti FROM imas_forums WHERE courseid=?");
		$stm->execute(array($cid));
		while ($row = $stm->fetch(PDO::FETCH_ASSOC)) { $defs['F'][$row['id']] = $row; }
		$secmap = loadSectionDates($cid, $mcdsection);
		$metadata = array();
		$errors = array();
		$pdt = function ($str) {
			$pts = explode('~', $str);
			return parsedatetime($pts[0], $pts[1] ?? '', 0);
		};
		for ($i = 0; $i < $cnt; $i++) {
			if (!isset($_POST['data'.$i]) || !is_string($_POST['data'.$i])) { continue; }
			$data = explode(',', $_POST['data'.$i]);
			if (count($data) < 9) { continue; }
			$type = $data[6];
			$id = intval($data[7]);
			if ($type == 'Assessment') { $itype = 'A'; } else if ($type == 'Forum') { $itype = 'F'; } else { continue; }
			if (!isset($defs[$itype][$id]) || $defs[$itype][$id]['date_by_lti'] > 0) { continue; }
			$def = $defs[$itype][$id];
			$existing = $secmap[$itype][$id] ?? null;
			$fields = sectionDateFields($itype);
			$cur = array(); // current section values (null = inherits default)
			$eff = array(); // current effective values
			foreach ($fields as $f) {
				$cur[$f] = ($existing && $existing[$f] !== null) ? (int) $existing[$f] : null;
				$eff[$f] = ($cur[$f] !== null) ? $cur[$f] : (int) $def[$f];
			}
			// posted tokens: 'D' means use the default; otherwise a date value
			$posted = array();
			$posted['startdate'] = ($data[0] == 'D') ? null : (($data[0] == '0') ? 0 : $pdt($data[0]));
			$posted['enddate'] = ($data[1] == 'D') ? null : (($data[1] == '2000000000') ? 2000000000 : $pdt($data[1]));
			$present = array('startdate', 'enddate');
			if ($itype == 'A') {
				if ($data[5] != 'NA') {
					$posted['LPcutoff'] = ($data[5] == 'D') ? null : (($data[5] == 'N') ? 0 : $pdt($data[5]));
					$present[] = 'LPcutoff';
				}
			} else {
				foreach (array('postby'=>3, 'replyby'=>4) as $f=>$ix) {
					if ($data[$ix] != 'NA') {
						$posted[$f] = ($data[$ix] == 'D') ? null : (($data[$ix] == 'N') ? 0 : (($data[$ix] == 'A') ? 2000000000 : $pdt($data[$ix])));
						$present[] = $f;
					}
				}
			}
			$vals = array();
			foreach ($present as $f) {
				$v = $posted[$f];
				if ($v === null) {
					if ($cur[$f] !== null) { $vals[$f] = null; } // switched back to default
				} else if ($cur[$f] === null || abs($v - $cur[$f]) >= 60) {
					$vals[$f] = $v; // new or changed section date
				}
			}
			if (count($vals) == 0) { continue; }
			$neweff = array();
			foreach ($fields as $f) {
				if (array_key_exists($f, $vals)) {
					$neweff[$f] = ($vals[$f] === null) ? (int) $def[$f] : $vals[$f];
				} else {
					$neweff[$f] = $eff[$f];
				}
			}
			if ($neweff['enddate'] <= $neweff['startdate']) {
				$errors[] = $def['name'];
				continue;
			}
			// an LPcutoff before the due date is meaningless: drop it (inherit), as the item forms do
			if ($itype == 'A' && isset($vals['LPcutoff']) && $vals['LPcutoff'] > 0 && $vals['LPcutoff'] < $neweff['enddate']) {
				$vals['LPcutoff'] = null;
				if ($cur['LPcutoff'] === null) { unset($vals['LPcutoff']); } // no change
				if (count($vals) == 0) { continue; }
			}
			saveSectionDates($cid, $itype, $id, $mcdsection, $vals);
			foreach ($vals as $f=>$v) {
				$metadata[$type][$id][$f] = array('old'=>$cur[$f], 'new'=>$v);
			}
		}
		if (!empty($metadata)) {
			TeacherAuditLog::addTracking($cid, "Mass Date Change", null, array('section'=>$mcdsection) + $metadata);
		}
		$DBH->commit();
		if (!empty($_GET['quick'])) {
			echo count($errors) > 0 ? sprintf(_('Not saved (end must be after start): %s'), implode('; ', $errors)) : "saved";
		} else if (count($errors) > 0) {
			require_once "../header.php";
			echo '<p>'._('Other changes were saved, but these items were not changed because the end date must be after the start date:').'</p><ul>';
			foreach ($errors as $en) { echo '<li>'.Sanitize::encodeStringForDisplay($en).'</li>'; }
			echo '</ul><p><a href="masschgdates.php?cid='.$cid.'&section='.Sanitize::encodeUrlParam($mcdsection).'">'._('Back to Mass Change Dates').'</a></p>';
			require_once "../footer.php";
		} else {
			$btf = isset($_GET['btf']) ? '&folder=' . Sanitize::encodeUrlParam($_GET['btf']) : '';
			header('Location: ' . $GLOBALS['basesiteurl'] . "/course/course.php?cid=$cid$btf" . "&r=" . Sanitize::randomQueryStringParam());
		}
		exit;
	} else if (isset($_POST['chgcnt'])) {
		$DBH->beginTransaction(); // all item updates, the itemorder and the audit log are saved together
		$metadata = array();

		$stm = $DBH->prepare("SELECT itemorder FROM imas_courses WHERE id=:id");
		$stm->execute(array(':id'=>$cid));
		$items = unserialize($stm->fetchColumn(0));

		$cnt = $_POST['chgcnt'];
		$blockchg = 0;

		$assessbasictoupdate = array();
		$assessfulltoupdate = array();
		$inlinetoupdate = array();
		$wikitoupdate = array();
		$linktoupdate = array();
		$forumbasictoupdate = array();
		$forumfulltoupdate = array();
		$fullassess = false;
		$fullforum = false;
		$imas_assessments = [];
		$imas_forums = [];
		$imas_wikis = [];
		$imas_inlinetext = [];
		$imas_linkedtext = [];

		$select = "SELECT id, startdate, enddate, avail ";
		// imas_assessments
		$stm = $DBH->prepare($select . ", reviewdate, LPcutoff FROM imas_assessments WHERE courseid=:id");
		$stm->execute(array(':id'=>$cid));
		while ($row = $stm->fetch(PDO::FETCH_ASSOC)) {
			$imas_assessments[$row['id']] = $row;
		}
		// imas_forums
		$stm = $DBH->prepare($select . ", postby, replyby FROM imas_forums WHERE courseid=:id");
		$stm->execute(array(':id'=>$cid));
		while ($row = $stm->fetch(PDO::FETCH_ASSOC)) {
			$imas_forums[$row['id']] = $row;
		}
		// imas_wikis
		$stm = $DBH->prepare($select . " FROM imas_wikis WHERE courseid=:id");
		$stm->execute(array(':id'=>$cid));
		while ($row = $stm->fetch(PDO::FETCH_ASSOC)) {
			$imas_wikis[$row['id']] = $row;
		}
		// imas_inlinetext
		$stm = $DBH->prepare($select . " FROM imas_inlinetext WHERE courseid=:id");
		$stm->execute(array(':id'=>$cid));
		while ($row = $stm->fetch(PDO::FETCH_ASSOC)) {
			$imas_inlinetext[$row['id']] = $row;
		}
		// imas_linkedtext
		$stm = $DBH->prepare($select . " FROM imas_linkedtext WHERE courseid=:id");
		$stm->execute(array(':id'=>$cid));
		while ($row = $stm->fetch(PDO::FETCH_ASSOC)) {
			$imas_linkedtext[$row['id']] = $row;
		}
		$existingIds = [
			'Assessment' => array_keys($imas_assessments),
			'Forum' => array_keys($imas_forums),
			'Wiki' => array_keys($imas_wikis),
			'InlineText' => array_keys($imas_inlinetext),
			'Link' => array_keys($imas_linkedtext)
		];

		for ($i=0; $i<$cnt; $i++) {
			require_once "../includes/parsedatetime.php";

			$data = explode(',',$_POST['data'.$i]);

			if ($data[0] == '0') {
				$startdate = 0;
			} else {
				$pts = explode('~',$data[0]);
				$startdate = parsedatetime($pts[0],$pts[1],0);
			}
			/*
			if ($_POST['sdatetype'.$i]=='0') {
				$startdate = 0;
			} else {
				$startdate = parsedatetime($_POST['sdate'.$i] ?? '',$_POST['stime'.$i] ?? '');
			}
			*/

			if ($data[1] == '2000000000') {
				$enddate = 2000000000;
			} else {
				$pts = explode('~',$data[1]);
				$enddate = parsedatetime($pts[0],$pts[1],2000000000);
			}
			/*
			if ($_POST['edatetype'.$i]=='0') {
				$enddate = 2000000000;
			} else {
				$enddate = parsedatetime($_POST['edate'.$i] ?? '',$_POST['etime'.$i] ?? '');
			}
			*/

			if ($data[2] != 'NA') {
				if ($data[2]=='A') {
					$reviewdate = 2000000000;
				} else if ($data[2] == 'N') {
					$reviewdate = 0;
				} else {
					$pts = explode('~',$data[2]);
					$reviewdate = parsedatetime($pts[0],$pts[1],2000000000);
				}
			}
			if ($data[3] != 'NA') {
				if ($data[3]=='A') {
					$fpdate = 2000000000;
				} else if ($data[3] == 'N') {
					$fpdate = 0;
				} else {
					$pts = explode('~',$data[3]);
					$fpdate = parsedatetime($pts[0],$pts[1],2000000000);
				}
			}
			if ($data[4] != 'NA') {
				if ($data[4]=='A') {
					$frdate = 2000000000;
				} else if ($data[4] == 'N') {
					$frdate = 0;
				} else {
					$pts = explode('~',$data[4]);
					$frdate = parsedatetime($pts[0],$pts[1],2000000000);
				}
			}
			/*
			if (isset($_POST['rdatetype'.$i])) {
				if ($_POST['rdatetype'.$i]=='0') {
					$reviewdate = $_POST['rdatean'.$i];
				} else {
					$reviewdate = parsedatetime($_POST['rdate'.$i] ?? '',$_POST['rtime'.$i] ?? '');
				}
			}
			*/
			if ($data[5] != 'NA') {
				if ($data[5]=='N') {
					$lpdate = 0;
				} else {
					$pts = explode('~',$data[5]);
					$lpdate = parsedatetime($pts[0],$pts[1],0);
					if ($lpdate <= $enddate) {
						$lpdate = 0;
					}
				}
			}

			$type = $data[6]; // $_POST['type'.$i];
			$id = $data[7]; // $_POST['id'.$i];
			$avail = intval($data[8]);
			if ($avail == 2) {
				$enddate =  2000000000;
				if ($type != 'Link' && $type != 'InlineText') {
					$startdate = 0;
				}
			}

			$new = [
				'id' => $id,
				'startdate' => $startdate,
				'enddate' => $enddate,
				'avail' =>$avail
			];

			// check it's ok
			if ($type != 'Block') {
				if (!in_array(intval($id), $existingIds[$type])) {
					continue;
				}
			}
			$logChange = false;
			if ($type=='Assessment') {
				if ($id>0) {
					$old = $imas_assessments[$id];
					if ($data[2] != 'NA' && $data[5] != 'NA') {
						$new['reviewdate'] = $reviewdate;
						$new['LPcutoff'] = $lpdate;
						if ($old != $new) {
							$logChange = true;
							array_push($assessfulltoupdate, $id, $startdate, $enddate, $reviewdate, $lpdate, $avail);
						}
					} else {
						unset($old['reviewdate'], $old['LPcutoff']);
						if ($old != $new) {
							$logChange = true;
							array_push($assessbasictoupdate, $id, $startdate, $enddate, $avail);
						}
					}
				}
			} else if ($type=='Forum') {
				if ($id>0) {
					$old = $imas_forums[$id];
					if ($data[3] != 'NA' && $data[4] != 'NA') {
						$new['postby'] = $fpdate;
						$new['replyby'] = $frdate;
						if ($old != $new) {
							$logChange = true;
							array_push($forumfulltoupdate, $id, $startdate, $enddate, $avail, $fpdate, $frdate);
						}
					} else {
						unset($old['postby'], $old['replyby']);
						if ($old != $new) {
							$logChange = true;
							array_push($forumbasictoupdate, $id, $startdate, $enddate, $avail);
						}
					}
				}
			} else if ($type=='Wiki') {
				if ($id>0) {
					$old = $imas_wikis[$id];
					if ($old != $new) {
						$logChange = true;
						array_push($wikitoupdate, $id, $startdate, $enddate, $avail);
					}
				}
			} else if ($type=='InlineText') {
				if ($id>0) {
					$old = $imas_inlinetext[$id];
					if ($old != $new) {
						$logChange = true;
						array_push($inlinetoupdate, $id, $startdate, $enddate, $avail);
					}
				}
			} else if ($type=='Link') {
				if ($id>0) {
					$old = $imas_linkedtext[$id];
					if ($old != $new) {
						$logChange = true;
						array_push($linktoupdate, $id, $startdate, $enddate, $avail);
					}
				}
			} else if ($type=='Block') {
				$blocktree = explode('-',$id);
                $bid = array_pop($blocktree);
				$sub =& $items;
				$validblock = count($blocktree) > 1;
				if ($validblock) {
					for ($j=1;$j<count($blocktree)-1;$j++) {
						$bidx = Sanitize::onlyInt($blocktree[$j]) - 1;
						if (!isset($sub[$bidx]) || !is_array($sub[$bidx]) || !isset($sub[$bidx]['items']) || !is_array($sub[$bidx]['items'])) {
							$validblock = false;
							break;
						}
						$sub =& $sub[$bidx]['items']; //-1 to adjust for 1-indexing
					}
				}
				if (!$validblock) {
					continue;
				}
				$lastidx = Sanitize::onlyInt($blocktree[$j]) - 1;
				if (!isset($sub[$lastidx]) || !is_array($sub[$lastidx])) {
					continue;
				}
				$sub =& $sub[$lastidx];
                if (empty($sub['id']) || $sub['id'] != $bid) {
                    continue; // if block id is wrong
                }
				$old = [
					'id' => $id,
					'startdate' => $sub['startdate'],
					'enddate' => $sub['enddate'],
					'avail' => $sub['avail']
				];
				if ($new != $old) {
					$logChange = true;
					$sub['startdate'] = $startdate;
					$sub['enddate'] = $enddate;
					$sub['avail'] = $avail;
					$blockchg++;
				}
			}
			if ($logChange) {
				foreach ($old as $column => $value) {
					if ($old[$column] != $new[$column]) {
						$metadata[$type][$id][$column]['old'] = $old[$column];
						$metadata[$type][$id][$column]['new'] = $new[$column];
					}
				}
			}

		}
		if (count($assessbasictoupdate)>0) {
			$placeholders = Sanitize::generateQueryPlaceholdersGrouped($assessbasictoupdate, 4);
			$query = "INSERT INTO imas_assessments (id,startdate,enddate,avail) VALUES $placeholders ";
			$query .= "ON DUPLICATE KEY UPDATE startdate=VALUES(startdate),enddate=VALUES(enddate),avail=VALUES(avail)";
			$stm = $DBH->prepare($query);
			$stm->execute($assessbasictoupdate);
		}
		if (count($assessfulltoupdate)>0) {
			$placeholders = Sanitize::generateQueryPlaceholdersGrouped($assessfulltoupdate, 6);
			$query = "INSERT INTO imas_assessments (id,startdate,enddate,reviewdate,LPcutoff,avail) VALUES $placeholders ";
			$query .= "ON DUPLICATE KEY UPDATE startdate=VALUES(startdate),enddate=VALUES(enddate),reviewdate=VALUES(reviewdate),LPcutoff=VALUES(LPcutoff),avail=VALUES(avail)";
			$stm = $DBH->prepare($query);
			$stm->execute($assessfulltoupdate);
		}
		if (count($inlinetoupdate)>0) {
			$placeholders = Sanitize::generateQueryPlaceholdersGrouped($inlinetoupdate, 4);
			$query = "INSERT INTO imas_inlinetext (id,startdate,enddate,avail) VALUES $placeholders ";
			$query .= "ON DUPLICATE KEY UPDATE startdate=VALUES(startdate),enddate=VALUES(enddate),avail=VALUES(avail)";
			$stm = $DBH->prepare($query);
			$stm->execute($inlinetoupdate);
			// fix oncal for avail=2
			$stm = $DBH->prepare("UPDATE imas_inlinetext SET oncal=1 WHERE avail=2 AND startdate>0 AND courseid=?");
			$stm->execute([$cid]);
			$stm = $DBH->prepare("UPDATE imas_inlinetext SET oncal=0 WHERE avail=2 AND startdate=0 AND courseid=?");
			$stm->execute([$cid]);
		}
		if (count($linktoupdate)>0) {
			$placeholders = Sanitize::generateQueryPlaceholdersGrouped($linktoupdate, 4);
			$query = "INSERT INTO imas_linkedtext (id,startdate,enddate,avail) VALUES $placeholders ";
			$query .= "ON DUPLICATE KEY UPDATE startdate=VALUES(startdate),enddate=VALUES(enddate),avail=VALUES(avail)";
			$stm = $DBH->prepare($query);
			$stm->execute($linktoupdate);
			// fix oncal for avail=2
			$stm = $DBH->prepare("UPDATE imas_linkedtext SET oncal=1 WHERE avail=2 AND startdate>0 AND courseid=?");
			$stm->execute([$cid]);
			$stm = $DBH->prepare("UPDATE imas_linkedtext SET oncal=0 WHERE avail=2 AND startdate=0 AND courseid=?");
			$stm->execute([$cid]);
		}
		if (count($wikitoupdate)>0) {
			$placeholders = Sanitize::generateQueryPlaceholdersGrouped($wikitoupdate, 4);
			$query = "INSERT INTO imas_wikis (id,startdate,enddate,avail) VALUES $placeholders ";
			$query .= "ON DUPLICATE KEY UPDATE startdate=VALUES(startdate),enddate=VALUES(enddate),avail=VALUES(avail)";
			$stm = $DBH->prepare($query);
			$stm->execute($wikitoupdate);
		}
		if (count($forumbasictoupdate)>0) {
			$placeholders = Sanitize::generateQueryPlaceholdersGrouped($forumbasictoupdate, 4);
			$query = "INSERT INTO imas_forums (id,startdate,enddate,avail) VALUES $placeholders ";
			$query .= "ON DUPLICATE KEY UPDATE startdate=VALUES(startdate),enddate=VALUES(enddate),avail=VALUES(avail)";
			$stm = $DBH->prepare($query);
			$stm->execute($forumbasictoupdate);
		}
		if (count($forumfulltoupdate)>0) {
			$placeholders = Sanitize::generateQueryPlaceholdersGrouped($forumfulltoupdate, 6);
			$query = "INSERT INTO imas_forums (id,startdate,enddate,avail,postby,replyby) VALUES $placeholders ";
			$query .= "ON DUPLICATE KEY UPDATE startdate=VALUES(startdate),enddate=VALUES(enddate),avail=VALUES(avail),postby=VALUES(postby),replyby=VALUES(replyby)";
			$stm = $DBH->prepare($query);
			$stm->execute($forumfulltoupdate);
		}
		if ($blockchg>0) {
			$itemorder = serialize($items);
			$stm = $DBH->prepare("UPDATE imas_courses SET itemorder=:itemorder WHERE id=:id");
			$stm->execute(array(':itemorder'=>$itemorder, ':id'=>$cid));
		}
		if (!empty($metadata) === true) {
			$result = TeacherAuditLog::addTracking(
				$cid,
				"Mass Date Change",
				null,
				$metadata
			);
		}
		$DBH->commit();

		if (!empty($_GET['quick'])) {
			echo "saved";
		} else {
			$btf = isset($_GET['btf']) ? '&folder=' . Sanitize::encodeUrlParam($_GET['btf']) : '';
			header('Location: ' . $GLOBALS['basesiteurl'] . "/course/course.php?cid=$cid$btf" . "&r=" . Sanitize::randomQueryStringParam());
		}
		exit;
	} else { //DEFAULT DATA MANIPULATION
		$pagetitle = "Mass Change Dates";
		$placeinhead = "<script type=\"text/javascript\" src=\"$staticroot/javascript/masschgdates.js?v=121926\"></script>";
		$placeinhead .= "<style>
		.show {display:inline;} 
		.hide {display:none;} 
		td.dis {opacity:0.6;}
		td.dis label { font-style: italic; }
		.dateinp { width: 10ch;}
		.timeinp { width: 8ch;}
		.cpmid { line-height: 1.5;}
		.cpmid label { white-space: nowrap;}
		</style>";
	}
}


/******* begin html output ********/


if ($overwriteBody==1) {
	require_once "../header.php";
	echo $body;
} else {

	$shortdays = array("Su","M","Tu","W","Th","F","Sa");
	function getshortday($atime) {
		global $shortdays;
		return $shortdays[tzdate('w',$atime)];
	}

	$availnames = array(_("Hidden"),_("By Dates"),_("Always"));

	if (isset($_GET['orderby'])) {
		$orderby = Sanitize::onlyInt($_GET['orderby']);
		$_SESSION['mcdorderby'.$cid] = $orderby;
	} else if (isset($_SESSION['mcdorderby'.$cid])) {
		$orderby = $_SESSION['mcdorderby'.$cid];
	} else {
		$orderby = 3;
	}
	if (isset($_GET['filter'])) {
		$filter = Sanitize::simpleString($_GET['filter']);
		$_SESSION['mcdfilter'.$cid] = $filter;
	} else if (isset($_SESSION['mcdfilter'.$cid])) {
		$filter = $_SESSION['mcdfilter'.$cid];
	} else {
		$filter = "all";
	}

//	}
	$placeinhead .= "<script type=\"text/javascript\" src=\"$staticroot/javascript/DatePicker.js?v=121926\"></script>";
	$placeinhead .= '<style type="text/css">
			td {padding: .1em 4px;}
			.mcind1 {padding-left:20px} .mcind2 {padding-left:36px} .mcind3 {padding-left:52px;}
			.mcind4 {padding-left:66px;} .mcind5 {padding-left:84px;} mcind6 {padding-left:100px;}
			.mcind0 img, .mcind1 img, .mcind2 img, .mcind3 img, .mcind4 img, .mcind5 img, .mcind6 img {float: left;}
			.mcind0 div, .mcind1 div, .mcind2 div, .mcind3 div, .mcind4 div, .mcind5 div, .mcind6 div {margin-left: 21px;}
			.fixedbottomright {position: fixed; right: 10px; bottom: 10px; z-index:10;}
			</style>';
	if ($filter!='assessments') {
		$placeinhead .= '<style type="text/css">.mca {display:none;}</style>';
		$placeinhead .= '<script type="text/javascript">var includeassess = false;</script>';
	} else {
		$placeinhead .= '<script type="text/javascript">var includeassess = true;</script>';
	}
	if ($filter!='forums') {
		$placeinhead .= '<style type="text/css">.mcf {display:none;}</style>';
		$placeinhead .= '<script type="text/javascript">var includeforums = false;</script>';
	} else {
		$placeinhead .= '<script type="text/javascript">var includeforums = true;</script>';
	}

	require_once "../header.php";

	echo "<div class=breadcrumb>$breadcrumbbase <a href=\"course.php?cid=$cid\">".Sanitize::encodeStringForDisplay($coursename)."</a> ";
	echo "&gt; Mass Change Dates</div>\n";
	echo '<div id="headermasschgdates" class="pagetitle"><h1>Mass Change Dates</h1></div>';

	$mcdsecq = ($mcdsection !== '') ? '&section=' . Sanitize::encodeUrlParam($mcdsection) : '';
	echo "<script type=\"text/javascript\">var filteraddr = \"$imasroot/course/masschgdates.php?cid=$cid&orderby=" . Sanitize::encodeUrlParam($orderby) . $mcdsecq . "\";";

	echo "var orderaddr = \"$imasroot/course/masschgdates.php?cid=$cid&filter=" . Sanitize::encodeUrlParam($filter) . $mcdsecq . "\";</script>";

	echo '<script type="text/javascript">var mcdinsection = '.($mcdsection !== '' ? 'true' : 'false').';</script>';
	echo '<script type="text/javascript">function chgmcdsection(el) { window.location = "masschgdates.php?cid='.$cid.'&section=" + encodeURIComponent(el.value); }</script>';
		echo '<div class="cpmid">';
		if (count($mcdsections) > 0) {
			echo '<label>'._('Section:').' <select id="mcdsection" onchange="chgmcdsection(this)">';
			echo '<option value="">'._('Default').'</option>';
			foreach ($mcdsections as $sec) {
				echo '<option value="'.Sanitize::encodeStringForDisplay($sec['name']).'"'.($sec['name'] === $mcdsection ? ' selected' : '').'>';
				echo Sanitize::encodeStringForDisplay($sec['name'].($sec['nostudents'] ? ' '._('(no students)') : '')).'</option>';
			}
			echo '</select></label> &nbsp; ';
		} 
		echo '<label>' . _('Order by:').' <select id="orderby" onchange="chgorderby()">';
		$opts = [0=>'Start Date', 1=>'End Date', 2=>'Name', 3=>'Course page'];
		foreach ($opts as $k=>$v) {
			echo '<option value="'.$k.'"'.($orderby==$k ? ' selected="selected"' : '').'>'.$v.'</option>';
		}
		echo '</select></label> &nbsp; ';
		echo '<label>' . _('Filter by type:').' <select id="filter" onchange="filteritems()">';
		$opts = ['all'=>'All', 'assessments'=>'Assessments', 'inlinetext'=>'Inline Text', 'linkedtext'=>'Linked Text', 'forums'=>'Forums', 'wikis'=>'Wikis', 'blocks'=>'Blocks'];
		foreach ($opts as $k=>$v) {
			echo '<option value="'.$k.'"'.($filter==$k ? ' selected="selected"' : '').'>'.$v.'</option>';
		}
		echo '</select></label>';
		echo '<br/>';
		if ($filter=='all' || $filter=='forums') {
			echo '<label><input type="checkbox" id="MCDforumtoggle" onclick="toggleMCDincforum()"'.($filter=='forums' ? ' checked="checked"' : '').'> '._('Show forum dates').'</label> ';
		}
		if ($filter=='all' || $filter=='assessments') {
			echo '<label><input type="checkbox" id="MCDassesstoggle" onclick="toggleMCDincassess()"'.($filter=='assessments' ? ' checked="checked"' : '').'> '._('Show assessment dates').'</label> ';
		}
		echo '<label><input type=checkbox id="onlyweekdays" checked="checked"> Shift by weekdays only</label>';
		echo '</div>';
		if ($mcdsection !== '') {
			echo '<p>'.sprintf(_('Showing dates for section %s. Only assessments and forums can have section dates. Choose "Default" in a date selector to use the default date for that field; any other choice is saved as a section date.'), '<b>'.Sanitize::encodeStringForDisplay($mcdsection).'</b>').'</p>';
		}
	echo "<p>Once changing dates in one row, you select <i>Send down date and time change</i> from the Action pulldown to send the date change ";
	echo "difference to all rows below.  You can select <i>Copy down time</i> or <i>Copy down date &amp; time</i> to copy the same time/date to all rows below.  ";
	echo "If you click the checkboxes on the left, you can limit the update to those items. ";
	echo "Note that Always/Never/Hidden values cannot be sent down the list, but you can use the checkboxes and the pulldowns to change those settings for many items at once.</p>";
	echo "<form id=\"qform\">";

	echo '<p>Check: <button type="button" class="linkbutton" onclick="return chkAllNone(\'qform\',\'all\',true)">All</button> <button type="button" class="linkbutton" onclick="return chkAllNone(\'qform\',\'all\',false)">None</button>. ';

	echo 'Change selected items <select id="swaptype" onchange="chgswaptype(this)" aria-label="attribute to change">
		<option value="a" selected>Show</option>
		<option value="s">Start Date</option>
		<option value="e">End Date</option>
		<option value="r">Review Date</option>
		<option value="lp">LatePass Cutoff</option>
		<option value="fp">Forum Post By</option>
		<option value="fr">Forum Reply By</option>
		</select>';
	echo ' to <select id="swapselected" aria-label="new attribute value">
		<option value="0">Hidden</option>
		<option value="1">By Dates</option>
		<option value="2">Always/By Dates</option>
		</select>';
	echo ' <input type="button" value="Go" onclick="MCDtoggleselected(this.form)" /> &nbsp;';
	echo ' <button type="button" class="primary" onclick="submittheform()">'._("Save Changes").'</button></p>';

	echo '<table class=gb><thead><tr><th><span class="sr-only">Select</span></th><th>Name</th><th>Show</th><th>Start Date</th><th>End Date</th><th class=mca>Review</th><th class=mca>LatePass Cutoff</th><th class="mcf">Post By Date</th><th class="mcf">Reply By Date</th><th>Send Changes</th></thead><tbody>';
	$prefix = array();
	if ($orderby==3) {  //course page order
		$itemsassoc = array();
		$stm = $DBH->prepare("SELECT id,typeid,itemtype FROM imas_items WHERE courseid=:courseid");
		$stm->execute(array(':courseid'=>$cid));
		while ($row = $stm->fetch(PDO::FETCH_NUM)) {
			$itemsassoc[$row[0]] = $row[2].$row[1];
		}
		$stm = $DBH->prepare("SELECT itemorder FROM imas_courses WHERE id=:id");
		$stm->execute(array(':id'=>$cid));
		$itemorder = unserialize($stm->fetchColumn(0));
		$itemsimporder = array();

		function flattenitems($items,&$addto,$parent,$pre) {
			global $itemsimporder,$itemsassoc,$prefix,$imasroot;
			foreach ($items as $k=>$item) {
				if (is_array($item)) {
					$addto[] = 'Block'.$parent.'-'.($k+1);
					$prefix['Block'.$parent.'-'.($k+1)] = $pre;
                    if (!empty($item['items'])) {
					    flattenitems($item['items'],$addto,$parent.'-'.($k+1),$pre.' ');
                    }
				} else {
					if (!isset($itemsassoc[$item])) { continue; } // orphaned item id
					$addto[] = $itemsassoc[$item];
					$prefix[$itemsassoc[$item]] = $pre;
				}
			}
		}
		flattenitems($itemorder,$itemscourseorder,'0','');
		$itemscourseorder = array_flip($itemscourseorder);
	}


	$names = array();
	$startdates = array();
	$enddates = array();
	$reviewdates = array();
	$LPcutoffs = array();
	$fpdates = array();
	$frdates = array();
	$ids = array();
	$avails = array();
	$types = array();
	$courseorder = array();
	$pres = array();
	$mcdmap = array('A'=>array(), 'F'=>array());
	$mcdovr = array();
	$mcddef = array();
	if ($mcdsection !== '') {
		$mcdmap = loadSectionDates($cid, $mcdsection);
	}
	if ($filter=='all' || $filter=='assessments') {
		$stm = $DBH->prepare("SELECT name,startdate,enddate,reviewdate,id,avail,LPcutoff,date_by_lti FROM imas_assessments WHERE courseid=:courseid ");
		$stm->execute(array(':courseid'=>$cid));
		while ($row = $stm->fetch(PDO::FETCH_NUM)) {
			if ($mcdsection !== '') {
				if ($row[7] > 0) { continue; } // dates set by LTI
				$mcddef['Assessment'.$row[4]] = array('startdate'=>$row[1], 'enddate'=>$row[2], 'LPcutoff'=>$row[6]*1);
				$o = $mcdmap['A'][$row[4]] ?? null;
				if ($o) {
					foreach (array('startdate'=>1, 'enddate'=>2, 'LPcutoff'=>6) as $f=>$ix) {
						if ($o[$f] !== null) { $row[$ix] = (int) $o[$f]; $mcdovr['Assessment'.$row[4]][$f] = true; }
					}
				}
			}
			$types[] = "Assessment";
			$names[] = $row[0];
			$startdates[] = $row[1];
			$enddates[] = $row[2];
			$reviewdates[] = $row[3];
			$fpdates[] = -1; $frdates[] = -1;
			$ids[] = $row[4];
			$avails[] = $row[5];
			$LPcutoffs[] = $row[6]*1;
			if (isset($prefix['Assessment'.$row[4]])) {$pres[] = $prefix['Assessment'.$row[4]];} else {$pres[] = '';}
			if ($orderby==3) {$courseorder[] = ($itemscourseorder['Assessment'.$row[4]] ?? PHP_INT_MAX);}
		}
	}
	if (($filter=='all' || $filter=='inlinetext') && $mcdsection === '') {
		$stm = $DBH->prepare("SELECT title,startdate,enddate,id,avail FROM imas_inlinetext WHERE courseid=:courseid ");
		$stm->execute(array(':courseid'=>$cid));
		while ($row = $stm->fetch(PDO::FETCH_NUM)) {
			$types[] = "InlineText";
			$names[] = $row[0];
			$startdates[] = $row[1];
			$enddates[] = $row[2];
			$reviewdates[] = -1;
			$fpdates[] = -1; $frdates[] = -1;
			$ids[] = $row[3];
			$avails[] = $row[4];
			$LPcutoffs[] = -1;
			if (isset($prefix['InlineText'.$row[3]])) {$pres[] = $prefix['InlineText'.$row[3]];} else {$pres[] = '';}
			if ($orderby==3) {$courseorder[] = ($itemscourseorder['InlineText'.$row[3]] ?? PHP_INT_MAX);}
		}
	}
	if (($filter=='all' || $filter=='linkedtext') && $mcdsection === '') {
		$stm = $DBH->prepare("SELECT title,startdate,enddate,id,avail FROM imas_linkedtext WHERE courseid=:courseid ");
		$stm->execute(array(':courseid'=>$cid));
		while ($row = $stm->fetch(PDO::FETCH_NUM)) {
			$types[] = "Link";
			$names[] = $row[0];
			$startdates[] = $row[1];
			$enddates[] = $row[2];
			$reviewdates[] = -1;
			$fpdates[] = -1; $frdates[] = -1;
			$ids[] = $row[3];
			$avails[] = $row[4];
			$LPcutoffs[] = -1;
			if (isset($prefix['LinkedText'.$row[3]])) {$pres[] = $prefix['LinkedText'.$row[3]];} else {$pres[] = '';}
			if ($orderby==3) {$courseorder[] = ($itemscourseorder['LinkedText'.$row[3]] ?? PHP_INT_MAX);}
		}
	}
	if ($filter=='all' || $filter=='forums') {
		$stm = $DBH->prepare("SELECT name,startdate,enddate,id,avail,postby,replyby FROM imas_forums WHERE courseid=:courseid ");
		$stm->execute(array(':courseid'=>$cid));
		while ($row = $stm->fetch(PDO::FETCH_NUM)) {
			if ($mcdsection !== '') {
				$mcddef['Forum'.$row[3]] = array('startdate'=>$row[1], 'enddate'=>$row[2], 'postby'=>$row[5], 'replyby'=>$row[6]);
				$o = $mcdmap['F'][$row[3]] ?? null;
				if ($o) {
					foreach (array('startdate'=>1, 'enddate'=>2, 'postby'=>5, 'replyby'=>6) as $f=>$ix) {
						if ($o[$f] !== null) { $row[$ix] = (int) $o[$f]; $mcdovr['Forum'.$row[3]][$f] = true; }
					}
				}
			}
			$types[] = "Forum";
			$names[] = $row[0];
			$startdates[] = $row[1];
			$enddates[] = $row[2];
			$reviewdates[] = -1;
			$fpdates[] = $row[5];
			$frdates[] = $row[6];
			$ids[] = $row[3];
			$avails[] = $row[4];
			$LPcutoffs[] = -1;
			if (isset($prefix['Forum'.$row[3]])) {$pres[] = $prefix['Forum'.$row[3]];} else {$pres[] = '';}
			if ($orderby==3) {$courseorder[] = ($itemscourseorder['Forum'.$row[3]] ?? PHP_INT_MAX);}
		}
	}
	if (($filter=='all' || $filter=='wikis') && $mcdsection === '') {
		$stm = $DBH->prepare("SELECT name,startdate,enddate,id,avail FROM imas_wikis WHERE courseid=:courseid ");
		$stm->execute(array(':courseid'=>$cid));
		while ($row = $stm->fetch(PDO::FETCH_NUM)) {
			$types[] = "Wiki";
			$names[] = $row[0];
			$startdates[] = $row[1];
			$enddates[] = $row[2];
			$reviewdates[] = -1;
			$fpdates[] = -1; $frdates[] = -1;
			$ids[] = $row[3];
			$avails[] = $row[4];
			$LPcutoffs[] = -1;
			if (isset($prefix['Wiki'.$row[3]])) {$pres[] = $prefix['Wiki'.$row[3]];} else {$pres[] = '';}
			if ($orderby==3) {$courseorder[] = ($itemscourseorder['Wiki'.$row[3]] ?? PHP_INT_MAX);}
		}
	}
	if ($mcdsection === '' ? ($filter=='all' || $filter=='blocks') : $orderby==3) { // in section mode, blocks are shown as structure-only rows
		$stm = $DBH->prepare("SELECT itemorder FROM imas_courses WHERE id=:id");
		$stm->execute(array(':id'=>$cid));
		$items = unserialize($stm->fetchColumn(0));

		function getblockinfo($items,$parent) {
			global $ids,$types,$names,$startdates,$enddates,$LPcutoffs,$reviewdates,$frdates,$fpdates,$ids,$itemscourseorder,$courseorder,$orderby,$avails,$pres,$prefix;
			foreach($items as $k=>$item) {
				if (is_array($item)) {
					$ids[] = $parent.'-'.($k+1).'-'.$item['id'];
					$types[] = "Block";
					if ($orderby==3) {$courseorder[] = ($itemscourseorder['Block'.$parent.'-'.($k+1)] ?? PHP_INT_MAX);}
					$names[] = $item['name'];
					$startdates[] = $item['startdate'];
					$enddates[] = $item['enddate'];
					$avails[] = $item['avail'];
					$reviewdates[] = -1;
					$LPcutoffs[] = -1;
					$fpdates[] = -1; $frdates[] = -1;
					if (isset($prefix['Block'.$parent.'-'.($k+1)])) {$pres[] = $prefix['Block'.$parent.'-'.($k+1)];} else {$pres[] = '';}
					if (!empty($item['items']) && is_array($item['items'])) {
						getblockinfo($item['items'],$parent.'-'.($k+1));
					}
				}
			}
		}
		getblockinfo($items,'0');
	}

	$cnt = 0;
	$now = time();
	$hr = floor($coursedeftime/60)%12;
	$min = $coursedeftime%60;
	$am = ($coursedeftime<12*60)?'am':'pm';
	$deftime = (($hr==0)?12:$hr).':'.(($min<10)?'0':'').$min.' '.$am;
	$hr = floor($coursedefstime/60)%12;
	$min = $coursedefstime%60;
	$am = ($coursedefstime<12*60)?'am':'pm';
	$defstime = (($hr==0)?12:$hr).':'.(($min<10)?'0':'').$min.' '.$am;

	//figure out a "now" based on deftime
	$nowpts = explode('-', date("G-i-s", $now));
	$defnow  = $now - $nowpts[2] - $nowpts[1]*60 - $nowpts[0]*60*60 + 60*$coursedeftime;
	$defsnow  = $now - $nowpts[2] - $nowpts[1]*60 - $nowpts[0]*60*60 + 60*$coursedefstime;

	if ($orderby==0) {
		asort($startdates);
		$keys = array_keys($startdates);
	} else if ($orderby==1) {
		asort($enddates);
		$keys = array_keys($enddates);
	} else if ($orderby==2) {
		natcasesort($names);
		$keys = array_keys($names);
	} else if ($orderby==3) {
		asort($courseorder);
		$keys = array_keys($courseorder);
	}

	// in section mode, the date-type selects get a "Default: <value>" option, selected when not overridden
	$fmtdef = function ($f, $v) {
		if ($f == 'startdate' && $v == 0) { return _('Always'); }
		if ($f == 'enddate' && $v == 2000000000) { return _('Always'); }
		if ($f == 'LPcutoff' && $v == 0) { return _('No limit'); }
		if (($f == 'postby' || $f == 'replyby') && $v == 0) { return _('Never'); }
		if (($f == 'postby' || $f == 'replyby') && $v == 2000000000) { return _('Always'); }
		return tzdate("n/j/Y g:i a", $v);
	};
	$secd = function ($type, $id, $f) use ($mcdsection, &$mcdovr) { // true if using the default
		return ($mcdsection !== '' && empty($mcdovr[$type.$id][$f]));
	};
	$secselect = function ($name, $vals, $labels, $sel, $type, $id, $f, $attrs) use ($mcdsection, &$mcddef, $fmtdef, $secd) {
		if ($mcdsection !== '') {
			array_unshift($vals, 'd');
			array_unshift($labels, _('Default').': '.$fmtdef($f, $mcddef[$type.$id][$f]));
			if ($secd($type, $id, $f)) { $sel = 'd'; }
		}
		writeHtmlSelect($name, $vals, $labels, $sel, null, null, $attrs);
	};
	if ($mcdsection !== '' && $orderby==3) {
		// drop structure-only block rows that have no visible items inside them
		foreach ($keys as $ki=>$i) {
			if ($types[$i] !== 'Block') { continue; }
			$d = strlen($pres[$i]);
			$hasitem = false;
			for ($kj = $ki+1; $kj < count($keys); $kj++) {
				$j = $keys[$kj];
				if (strlen($pres[$j]) <= $d) { break; }
				if ($types[$j] !== 'Block') { $hasitem = true; break; }
			}
			if (!$hasitem) { unset($keys[$ki]); }
		}
	}
	foreach ($keys as $i) {
		if ($types[$i] === 'Block' && $mcdsection !== '') {
			// structure-only row: no checkbox or date controls, and not counted in $cnt
			echo '<tr class=grid><td></td><td colspan="9" class="mcind'.strlen($pres[$i]).($avails[$i]==0?' dis':'').'">';
			echo '<img width=16 alt="'.$types[$i].'" title="'.$types[$i].'" src="'.$staticroot.'/img/'.$CFG['CPS']['miniicons']['folder'].'"/>';
			echo '<div>'.Sanitize::encodeStringForDisplay($names[$i]).'</div></td></tr>';
			continue;
		}
		echo '<tr class=grid>';
		echo '<td>';
		echo "<input type=\"checkbox\" id=\"cb$cnt\" value=\"".strlen($pres[$i])."\" ";
		if ($types[$i]=='Block') {echo 'onchange="MCDselectblockgrp(this,'.strlen($pres[$i]).')"';}
		echo "/></td>";
		if ($filter=='all' || ($mcdsection !== '' && $orderby==3)) {
			echo '<td class="mcind'.strlen($pres[$i]).' togdishid'.($avails[$i]==0?' dis':'').'">';
		} else {
			echo '<td class="togdishid'.($avails[$i]==0?' dis':'').'">';
		}
		echo "<input type=hidden id=\"type$cnt\" value=\"{$types[$i]}\"/>";
		echo '<label for="cb'.$cnt.'" id="lbl'.$cnt.'">';
		echo '<img width=16 alt="'.$types[$i].'" title="'.$types[$i].'" src="'.$staticroot.'/img/';
		switch ($types[$i]) {
			case 'Calendar': echo $CFG['CPS']['miniicons']['calendar']; break;
			case 'InlineText': echo $CFG['CPS']['miniicons']['inline']; break;
			case 'Link': echo $CFG['CPS']['miniicons']['linked']; break;
			case 'Forum': echo $CFG['CPS']['miniicons']['forum']; break;
			case 'Wiki': echo $CFG['CPS']['miniicons']['wiki']; break;
			case 'Block': echo $CFG['CPS']['miniicons']['folder']; break;
			case 'Assessment': echo $CFG['CPS']['miniicons']['assess']; break;
			case 'Drill': echo $CFG['CPS']['miniicons']['drill']; break;
		}
		echo '"/><div>';

		$sdatebase = ($startdates[$i]==0)?$defsnow:$startdates[$i];
		$edatebase = ($enddates[$i]==2000000000)?(($startdates[$i]==0?$defnow:$sdatebase)+7*24*60*60):$enddates[$i];
		$lpdatebase = ($LPcutoffs[$i]==0)?$edatebase+7*24*60*60:$LPcutoffs[$i];
		$fpdatebase = ($fpdates[$i]==0 || $fpdates[$i]==2000000000)?$defnow:$fpdates[$i];
		$frdatebase = ($frdates[$i]==0 || $frdates[$i]==2000000000)?$defnow+7*24*60*60:$frdates[$i];

		echo Sanitize::encodeStringForDisplay($names[$i])."</label><input type=hidden id=\"id" . Sanitize::encodeStringForDisplay($cnt) . "\" value=\"" . Sanitize::encodeStringForDisplay($ids[$i]) . "\"/></div>";
		echo "<script> basesdates[$cnt] = ". Sanitize::onlyInt($sdatebase) . ";";
		echo "baseedates[$cnt] = ". Sanitize::onlyInt($edatebase) . ";";
		echo "baselpdates[$cnt] = ". Sanitize::onlyInt($lpdatebase) . ";";
		echo "baserdates[$cnt] = ". (($reviewdates[$i]==-1)?'"NA"':Sanitize::onlyInt($reviewdates[$i])) . ";";
		echo "basefpdates[$cnt] = ". (($fpdates[$i]==-1)?'"NA"':Sanitize::onlyInt($fpdatebase)) . ";";
		echo "basefrdates[$cnt] = ". (($frdates[$i]==-1)?'"NA"':Sanitize::onlyInt($frdatebase)) . ";";
		echo "</script>";
		echo "</td>";

		// show
		echo '<td>';
		$keys = [0,1];
		$vals = [_('Hidden'),_('By Dates')];
		if ($types[$i] !== 'Assessment') {
			$keys[] = 2;
			$vals[] = _('Always');
		}
		writeHtmlSelect("avail$cnt", $keys, $vals, $avails[$i], null, null, 'aria-labelledby="lbl'.$cnt.'" onchange="MCDtoggle(\'a\','.$cnt.')"'.($mcdsection !== '' ? ' disabled' : ''));
		echo '</td>';

		// start date
		echo '<td class="togdis'.($avails[$i]!=1?' dis':'').'">';
		$secselect("sdatetype$cnt", [0,1], ['Always', 'Date:'], $startdates[$i]==0 ? 0 : 1, $types[$i], $ids[$i], 'startdate', 'aria-labelledby="lbl'.$cnt.'" onchange="MCDtoggle(\'s\','.$cnt.')"');

		echo '<span id="sspan1'.$cnt.'" class="'.(($startdates[$i]==0 || $secd($types[$i],$ids[$i],'startdate'))?'hide':'show').'">';

		if ($startdates[$i]==0) {
			$sdate = tzdate("m/d/Y", $sdatebase);
			$stime = $defstime;
		} else {
			$sdate = tzdate("m/d/Y",$startdates[$i]);
			$stime = tzdate("g:i a",$startdates[$i]);
		}

		echo "<input type=text class=dateinp id=\"sdate$cnt\" name=\"sdate$cnt\" value=\"$sdate\" onblur=\"ob(this)\" aria-label=\"Start Date\"/>(";
		echo "<span id=\"sd$cnt\">".getshortday($sdatebase).'</span>';
		echo ") <button type=\"button\" class=\"linkbutton\" onClick=\"displayDatePicker('sdate$cnt', this); return false\"><img src=\"$staticroot/img/cal.svg\" alt=\"Calendar\"/></button>";

		echo " at <input type=text class=timeinp id=\"stime$cnt\" name=\"stime$cnt\" value=\"$stime\" aria-label=\"Start Time\">";
		echo '</span></td>';

		// end date
		echo '<td class="togdis'.($avails[$i]!=1?' dis':'').'">';
		$secselect("edatetype$cnt", [0,1], ['Always', 'Date:'], $enddates[$i]==2000000000 ? 0 : 1, $types[$i], $ids[$i], 'enddate', 'aria-labelledby="lbl'.$cnt.'" onchange="MCDtoggle(\'e\','.$cnt.')"');

		echo '<span id="espan1'.$cnt.'" class="'.(($enddates[$i]==2000000000 || $secd($types[$i],$ids[$i],'enddate'))?'hide':'show').'">';

		if ($enddates[$i]==2000000000) {
			$edate = tzdate("m/d/Y", $edatebase);
			$etime = $deftime;
		} else {
			$edate = tzdate("m/d/Y",$enddates[$i]);
			$etime = tzdate("g:i a",$enddates[$i]);
		}

		echo "<input type=text class=dateinp id=\"edate$cnt\" name=\"edate$cnt\" value=\"$edate\" onblur=\"ob(this)\" aria-label=\"End Date\"/>(";
		echo "<span id=\"ed$cnt\">".getshortday($edatebase).'</span>';
		//echo ") <a href=\"#\" onClick=\"cal1.select(document.forms[0].edate$cnt,'anchor2$cnt','MM/dd/yyyy',document.forms[0].edate$cnt.value); return false;\" NAME=\"anchor2$cnt\" ID=\"anchor2$cnt\"><img src=\"../img/cal.svg\" alt=\"Calendar\"/></a>";
		echo ") <button type=\"button\" class=\"linkbutton\" onClick=\"displayDatePicker('edate$cnt', this); return false\"><img src=\"$staticroot/img/cal.svg\" alt=\"Calendar\"/></button>";

		echo " at <input type=text class=timeinp id=\"etime$cnt\" name=\"etime$cnt\" value=\"$etime\" aria-label=\End Time\">";
		echo '</span></td>';

		// review
		echo '<td class="mca togdis'.($avails[$i]!=1?' dis':'').'">';
		if ($types[$i]=='Assessment' && $mcdsection === '') {
			writeHtmlSelect("rdatetype$cnt", [0,1], ['Never', 'After Due'], $reviewdates[$i]==0 ? 0 : 1, null, null, 'aria-labelledby="lbl'.$cnt.'"');
		}
		echo '</td>';

		// latepass cutoff
		echo '<td class="mca togdis'.($avails[$i]!=1?' dis':'').'">';
		if ($types[$i]=='Assessment') {
			$secselect("lpdatetype$cnt", [0,1], ['No limit', 'Date:'], $LPcutoffs[$i]==0 ? 0 : 1, $types[$i], $ids[$i], 'LPcutoff', 'aria-labelledby="lbl'.$cnt.'" onchange="MCDtoggle(\'lp\','.$cnt.')"');

			if ($LPcutoffs[$i]==0) {
				$lpdate = tzdate("m/d/Y", $lpdatebase);
				$lptime = $deftime;
			} else {
				$lpdate = tzdate("m/d/Y",$LPcutoffs[$i]);
				$lptime = tzdate("g:i a",$LPcutoffs[$i]);
			}

			echo '<span id="lpspan1'.$cnt.'" class="'.(($LPcutoffs[$i]==0 || $secd($types[$i],$ids[$i],'LPcutoff'))?'hide':'show').'" aria-label="Latepass cutoff date">';
			echo "<input type=text class=dateinp id=\"lpdate$cnt\" name=\"lpdate$cnt\" value=\"$lpdate\" onblur=\"ob(this)\"/>(";
			echo "<span id=\"lpd$cnt\">".getshortday($lpdatebase).'</span>';
			echo ") <button type=\"button\" class=\"linkbutton\" onClick=\"displayDatePicker('lpdate$cnt', this); return false\"><img src=\"$staticroot/img/cal.svg\" alt=\"Calendar\"/></button>";
			echo " at <input type=text class=timeinp id=\"lptime$cnt\" name=\"lptime$cnt\" value=\"$lptime\" aria-label=\"Latepass cutoff time\"></span>";
		}
		echo '</td>';

		// forum postby
		echo '<td class="mcf togdis'.($avails[$i]!=1?' dis':'').'">';
		if ($types[$i]=='Forum') {
			if ($fpdates[$i]==0) {
				$fpdatetype = 0;
			} else if ($fpdates[$i]==2000000000) {
				$fpdatetype = 2;
			} else {
				$fpdatetype = 1;
			}
			$secselect("fpdatetype$cnt", [0,1,2], ['Never', 'Date:', 'Always'], $fpdatetype, $types[$i], $ids[$i], 'postby', 'aria-labelledby="lbl'.$cnt.'" onchange="MCDtoggle(\'fp\','.$cnt.')"');

			if ($fpdates[$i]==0 || $fpdates[$i]==2000000000 || $secd($types[$i],$ids[$i],'postby')) {
				echo "<span id=\"fpspan1$cnt\" class=\"hide\">";
			} else {
				echo "<span id=\"fpspan1$cnt\" class=\"show\">";
			}
			if ($fpdates[$i]==0 || $fpdates[$i]==2000000000) {
				$fpdate = tzdate("m/d/Y",$fpdatebase);
				$fptime = $deftime;
			} else {
				$fpdate = tzdate("m/d/Y",$fpdates[$i]);
				$fptime = tzdate("g:i a",$fpdates[$i]);
			}

			echo "<input type=text class=dateinp id=\"fpdate$cnt\" name=\"fpdate$cnt\" value=\"$fpdate\" onblur=\"ob(this)\" aria-label=\"Forum post-by date\"/>(";
			echo "<span id=\"fpd$cnt\">".getshortday($fpdatebase).'</span>';
			//echo ") <a href=\"#\" onClick=\"cal1.select(document.forms[0].fpdate$cnt,'anchor3$cnt','MM/dd/yyyy',document.forms[0].fpdate$cnt.value); return false;\" NAME=\"anchor3$cnt\" ID=\"anchor3$cnt\"><img src=\"../img/cal.svg\" alt=\"Calendar\"/></a>";
			echo ") <button type=\"button\" class=\"linkbutton\" onClick=\"displayDatePicker('fpdate$cnt', this); return false\"><img src=\"$staticroot/img/cal.svg\" alt=\"Calendar\"/></button>";

			echo " at <input type=text class=timeinp id=\"fptime$cnt\" name=\"fptime$cnt\" value=\"$fptime\" aria-label=\"Forum post-by time\"></span>";
		}
		echo '</td>';

		//forum replyby
		echo '<td class="mcf togdis'.($avails[$i]!=1?' dis':'').'">';
		if ($types[$i]=='Forum') {
			if ($frdates[$i]==0) {
				$frdatetype = 0;
			} else if ($frdates[$i]==2000000000) {
				$frdatetype = 2;
			} else {
				$frdatetype = 1;
			}
			$secselect("frdatetype$cnt", [0,1,2], ['Never', 'Date:', 'Always'], $frdatetype, $types[$i], $ids[$i], 'replyby', 'aria-labelledby="lbl'.$cnt.'" onchange="MCDtoggle(\'fr\','.$cnt.')"');

			if ($frdates[$i]==0 || $frdates[$i]==2000000000 || $secd($types[$i],$ids[$i],'replyby')) {
				echo "<span id=\"frspan1$cnt\" class=\"hide\">";
			} else {
				echo "<span id=\"frspan1$cnt\" class=\"show\">";
			}
			if ($frdates[$i]==0 || $frdates[$i]==2000000000) {
				$frdate = tzdate("m/d/Y",$frdatebase);
				$frtime = $deftime;
			} else {
				$frdate = tzdate("m/d/Y",$frdates[$i]);
				$frtime = tzdate("g:i a",$frdates[$i]);
			}

			echo "<input type=text class=dateinp id=\"frdate$cnt\" name=\"frdate$cnt\" value=\"$frdate\" onblur=\"ob(this)\" aria-label=\"Forum reply-by date\"/>(";
			echo "<span id=\"frd$cnt\">".getshortday($frdatebase).'</span>';
			//echo ") <a href=\"#\" onClick=\"cal1.select(document.forms[0].frdate$cnt,'anchor3$cnt','MM/dd/yyyy',document.forms[0].frdate$cnt.value); return false;\" NAME=\"anchor3$cnt\" ID=\"anchor3$cnt\"><img src=\"../img/cal.svg\" alt=\"Calendar\"/></a>";
			echo ") <button type=\"button\" class=\"linkbutton\" onClick=\"displayDatePicker('frdate$cnt', this); return false\"><img src=\"$staticroot/img/cal.svg\" alt=\"Calendar\"/></button>";

			echo " at <input type=text class=timeinp id=\"frtime$cnt\" name=\"frtime$cnt\" value=\"$frtime\" aria-label=\"Forum reply-by time\"></span>";
		}
		echo '</td>';

		// send down
		echo '<td class="c"><div class="dropdown">';
		echo '<a role=button tabindex=0 class="dropdown-toggle" id="dropdownMenu'.$cnt.'" data-toggle="dropdown" aria-haspopup="true" aria-expanded="false">';
		echo ' Action <img src="'.$staticroot.'/img/collapse.svg" width="10" class="mida" alt="" />';
		echo '</a>';
		echo '<ul class="dropdown-menu dropdown-menu-right" role="menu" aria-labelledby="dropdownMenu'.$cnt.'">';
		echo '<li><a href="#" onclick="return senddownaction('.$cnt.',1)">Send down date &amp; time changes</a></li>';
		echo '<li><a href="#" onclick="return senddownaction('.$cnt.',2)">Copy down times only</a></li>';
		echo '<li><a href="#" onclick="return senddownaction('.$cnt.',3)">Copy down dates &amp; times</a></li>';
		echo '<li><a href="#" onclick="return senddownaction('.$cnt.',4)">Copy down start date &amp; time</a></li>';
		echo '<li><a href="#" onclick="return senddownaction('.$cnt.',5)">Copy down end date &amp; time</a></li>';
		echo '<li><a href="#" onclick="return senddownaction('.$cnt.',7)">Copy down LatePass cutoff date &amp; time</a></li>';
		echo '<li><a href="#" onclick="return senddownaction('.$cnt.',8)">Copy down forum post-by date &amp; time</a></li>';
		echo '<li><a href="#" onclick="return senddownaction('.$cnt.',9)">Copy down forum reply-by date &amp; time</a></li>';
		echo '</ul></div></td>';

		echo "</tr>";
		$cnt++;
	}
	echo '</tbody></table>';
	echo '</form>';
	echo "<form id=\"realform\" method=post action=\"masschgdates.php?cid=$cid$mcdsecq\" onsubmit=\"prepforsubmit(this)\">";
	echo "<input type=hidden id=\"chgcnt\" name=\"chgcnt\" value=\"$cnt\" />";
	echo '<p><input type=submit class="primary" value="Save Changes"/></p>';
	echo '</form><p>&nbsp;</p>';
	echo '<div class="fixedbottomright">';
	echo '<button type="button" id="quicksavebtn" onclick="quicksave()">'._('Quick Save').'</button><br/>';
	echo '<span class="noticetext" id="quicksavenotice">&nbsp;</span>';
	echo '</div>';
	//echo "<script>var acnt = $cnt;</script>";
}

require_once "../footer.php";

?>
