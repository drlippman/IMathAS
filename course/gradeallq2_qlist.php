<?php
// IMathAS: gradeallq2 question-list/scoring form content - required from
// gradeallq2.php. Assumes the including scope has already opened
// <form id="mainform"> and required gradeallq2_qintro.php, and has defined:
// $qid, $ver, $aid, $cid, $canedit, $hidelocked, $submitby, $secfilter,
// $isgroup, $groupnames, $groupmembers, $assess_info, $curqloc, $aname,
// $rubric, $qsetid, $altqsetid, $userprefUseMQ, $scoresingb, $prevqid,
// $nextqid, $stucount (total student count for this filter set, for the
// "Save Changes [and Next Student]" label and the islaststu hidden field),
// $gradeallq2Framed, $linkBaseUrl.
//
// Two output modes:
//  - inline (no $CFG['sandbox-domain']): each student's row is one
//    .bigquestionwrap holding name, question, work and score details.
//  - framed: questions render in one sandboxed frame on the sandbox domain
//    (assess2/qrender.php via javascript/qrenderhost.js). This page only
//    outputs the identity/score parts of each row ("chrome": .gaq-head and
//    .gaq-det); the question, shown work and tries go to the frame as an
//    anonymous render payload (#gaq-rows), keyed by display number only.
//    See gradebook-isolation-plan.md.
if (!isset($qid)) { exit; }

// $tryScripts: when an array (framed mode), graph tries' setup code is
// collected there to run in the frame as question scripts, since inline
// <script> tags don't run once inserted there.
function formatTry($try,$cnt,$pn,$tn,&$tryScripts = null) {
	if (is_array($try) && $try[0] === 'draw') {
		$id = $cnt.'-'.$pn.'-'.$tn;
		if ($try[2][0]===null) {
			$try[2][0] = "";
		}
		echo '<canvas id="canvasGBR'.$id.'" ';
		echo 'width='.$try[2][6].' height='.$try[2][7].'></canvas>';
		echo '<input type=hidden id="qnGBR'.$id.'"/>';
		$la = explode(';;', str_replace(array('(',')'), array('[',']'), $try[1]));
		if ($la[0] !== '') {
			$la[0] = '[' . str_replace(';', '],[', $la[0]) . ']';
		}
		$la = '[[' . implode('],[', $la) . ']]';
		array_unshift($try[2], 'GBR'.$id);
		$code = 'canvases["GBR'.$id.'"] = ' . json_encode($try[2]) . ';';
		$code .= 'drawla["GBR'.$id.'"] = ' . json_encode(json_decode($la)) . ';';
		if (is_array($tryScripts)) {
			$tryScripts[] = $code;
		} else {
			echo '<script>' . $code . '</script>';
		}
	} else {
		echo $try;
	}
}

// load exceptions. loads more than needed, but ok.
$query = "SELECT ie.* FROM imas_exceptions AS ie
	JOIN imas_students AS istu ON istu.userid=ie.userid
	WHERE istu.courseid=:courseid AND ie.assessmentid=:assessmentid ";
if ($hidelocked) {
	$query .= "AND istu.locked=0 ";
}
$exceptionarr = [];
$stm = $DBH->prepare($query);
$stm->execute([':courseid'=>$cid, ':assessmentid'=>$aid]);
while($line=$stm->fetch(PDO::FETCH_ASSOC)) {
	$exceptionarr[$line['userid']] = $line;
}

// load assessment data
$qarr = array(':courseid'=>$cid, ':assessmentid'=>$aid);
$query = "SELECT imas_users.LastName,imas_users.FirstName,imas_assessment_records.* FROM imas_users,imas_assessment_records,imas_students ";
$query .= "WHERE imas_assessment_records.userid=imas_users.id AND imas_students.userid=imas_users.id AND imas_students.courseid=:courseid AND imas_assessment_records.assessmentid=:assessmentid ";
if ($hidelocked) {
	$query .= "AND imas_students.locked=0 ";
}
if ($submitby == 'by_assessment') {
	$query .= "AND (imas_assessment_records.status & 64)=64 ";
}
if ($secfilter != -1) {
	$query .= "AND imas_students.section=:section ";
	$qarr[':section'] = $secfilter;
}
$query .= "ORDER BY imas_users.LastName,imas_users.FirstName";
if ($page != -1) {
	$page = intval($page);
	$query .= " LIMIT $page,1";
}

$stm = $DBH->prepare($query);
$stm->execute($qarr);
$cnt = 500;
$onepergroup = array();
$hasunreleased = false;

require_once "../includes/filehandler.php";
$frameRows = [];
// framed: this becomes the QRenderHost container (chrome + the frame)
echo '<div id="qlistwrap"' . ($gradeallq2Framed ? ' class="gaq-framed"' : '') . '>';
if ($stm->rowCount()>0) {
while($line=$stm->fetch(PDO::FETCH_ASSOC)) {
	if (isset($exceptionarr[$line['userid']])) {
		$assess_info->setException($line['userid'], $exceptionarr[$line['userid']], true);
	} else {
		$assess_info->setException($line['userid'], false, true);
	}
	$assess_record = new AssessRecord($DBH, $assess_info, false);
	$assess_record->setRecord($line);
	$assess_record->setTeacherInGb(true);

	$GLOBALS['assessver'] = $line['ver'];
	$hasunreleased |= (($line['status2']&1)==0);

	if ($page != -1) {
		echo '<input type="hidden" name="userid" value="' . Sanitize::onlyInt($line['userid']) . '"/>';
	}

	$groupdup = false;
	if ($line['agroupid']>0) {
		if (isset($onepergroup[$line['agroupid']])) {
			$groupdup = true;
		} else {
			echo "<input type=\"hidden\" name=\"groupuid[".Sanitize::onlyInt($line['agroupid'])."]\" value=\"".Sanitize::onlyInt($line['userid'])."\" />";
			$onepergroup[$line['agroupid']] = $line['userid'];
		}
	} else {
		if ($isgroup) {
			$groupdup = true;
		}
	}

	$locdata = $assess_record->getQuestionLocs($qid,$ver);

	if ($submitby != 'by_assessment') {
		$singlework = $assess_record->getGenShowwork('last');
	}

	foreach ($locdata as $vernum=>$lockeys) {
		if ($submitby == 'by_assessment') {
			$singlework = $assess_record->getGenShowwork($vernum);
		}
		foreach ($lockeys as $loc) {
			$teacherreview = $line['userid'];
			$qdata = $assess_record->getGbQuestionVersionData($loc, true, $vernum, $cnt);
			$answeightTot = array_sum($qdata['answeights']);
			$qdata['answeights'] = array_map(function($v) use ($answeightTot) { return $v/$answeightTot;}, $qdata['answeights']);

			$classes = '';
			if ($qdata['gbrawscore']>=1) {
				$classes = 'qfilter-perfect';
			} else if ($qdata['gbscore']>0) {
				$classes = 'qfilter-nonzero';
			} else {
				$unattempted = true;
				foreach ($qdata['parts'] as $partdata) {
					if ($partdata['try'] > 0) {
						$unattempted = false;
						break;
					}
				}
				if ($unattempted) {
					$classes = 'qfilter-unans';
				} else {
					$classes = 'qfilter-zero';
				}
			}
			if ($qdata['score'] > $qdata['points_possible'] - .002) {
				$classes .= ' qfilter-100';
			}
			if (trim($qdata['feedback']) !== '') {
				$classes .= ' qfilter-fb';
			}
			if (empty($qdata['work'])) {
				$classes .= ' qfilter-nowork';
			} else {
				$classes .= ' qfilter-work';
			}
			if ($groupdup) {
				$classes .= ' groupdup';
			}
			$lastchange = Sanitize::encodeStringForDisplay($qdata['lastchange'] ?? '');
			$useMQ = (empty($qdata['jsparams']['noMQ']) && $userprefUseMQ);

			// --- identity header (shell) ---
			ob_start();
			echo "<div class=headerpane><b>".Sanitize::encodeStringForDisplay($line['LastName'].', '.$line['FirstName']).'</b></div>';

			if ($isgroup > 0 && !$groupdup) {
				echo '<p class="group" style="display:none"><b>'.Sanitize::encodeStringForDisplay($groupnames[$line['agroupid']]);
				if (isset($groupmembers[$line['agroupid']]) && count($groupmembers[$line['agroupid']])>0) {
					echo '</b> ('.Sanitize::encodeStringForDisplay(implode(', ',$groupmembers[$line['agroupid']])).')</p>';
				} else {
					echo '</b> (empty)</p>';
				}
			}
			$headHtml = ob_get_clean();

			// --- shown work (student content: frame when framed) ---
			ob_start();
			if (!empty($qdata['work'])) {
				echo '<div class="questionpane viewworkwrap">';
				echo '<button type="button" onclick="toggleWork(this)">'._('View Work').'</button>';
				echo '<div class="introtext" style="display:none;">';
				if ($qdata['worktime'] !== '0') {
					echo '<div class="small">' . _('Last Changed').': '.$qdata['worktime'].'</div>';
				}
				echo  $qdata['work'].'</div></div>';
			}
			if (!empty($singlework[0])) {
				echo '<div class="questionpane viewworkwrap">';
				echo '<button type="button" onclick="toggleWork(this)">'._('View Work').'</button>';
				echo '<div class="introtext" style="display:none;">';
				if ($singlework[1] !== '') {
					echo '<div class="small">' . _('Last Changed').': '.$singlework[1].'</div>';
				}
				echo  $singlework[0].'</div></div>';
			}
			$workHtml = ob_get_clean();

			// --- score details, top part (shell) ---
			ob_start();
			echo '<span class="person">'.Sanitize::encodeStringForDisplay($line['LastName']).', '.Sanitize::encodeStringForDisplay($line['FirstName']).': </span>';
			if ($isgroup > 0 && !$groupdup) {
				echo '<span class="group" style="display:none">' . Sanitize::encodeStringForDisplay($groupnames[$line['agroupid']]) . ': </span>';
			}

			if (!empty($qdata['singlescore'])) {
				$qdata['answeights'] = [1];
			}
			$multiEntry = (count($qdata['answeights'])>1);
			for ($pn = 0; $pn < count($qdata['answeights']); $pn++) {
				if (!empty($qdata['singlescore'])) {
					$pts = round($qdata['score'],3);
				} else if (isset($qdata['scoreoverride']) && !is_array($qdata['scoreoverride'])) {
					$pts = round($qdata['scoreoverride'] * $qdata['points_possible'] * $qdata['answeights'][$pn], 3);
				} else if (isset($qdata['scoreoverride']) && isset($qdata['scoreoverride'][$pn])) {
					if (isset($qdata['parts'][$pn]['points_possible'])) {
						$pts = round($qdata['scoreoverride'][$pn] * $qdata['parts'][$pn]['points_possible'], 3);
					} else {
						$pts = round($qdata['scoreoverride'][$pn] * $qdata['points_possible'] * $qdata['answeights'][$pn], 3);
					}
				} else if (count($qdata['parts'])==1 && $qdata['parts'][0]['try']==0) {
					$pts = 'N/A';
				} else if (isset($qdata['parts'][$pn]['score'])) {
					$pts = $qdata['parts'][$pn]['score'];
				} else {
					$pts = 0;
				}

				$ptposs = round($qdata['points_possible'] * $qdata['answeights'][$pn], 3);

				if ($canedit) {
					$boxid = ($multiEntry) ? "$cnt-$pn" : $cnt;
					$label = ($multiEntry) ? sprintf(_('Score for part %d'), $pn+1) : _('Score');
					echo "<input type=text size=4 id=\"scorebox$boxid\" name=\"ud-" . Sanitize::onlyInt($line['userid']) . '-'.$vernum . "-".Sanitize::onlyFloat($loc)."-$pn\" value=\"".Sanitize::encodeStringForDisplay($pts)."\" pattern=\"N\/A|\d*\.?\d*\" aria-label=\"$label\">";
					echo "<input type=hidden name=\"os-" . Sanitize::onlyInt($line['userid']) . '-'.$vernum . "-".Sanitize::onlyFloat($loc)."-$pn\" value=\"".Sanitize::encodeStringForDisplay($pts)."\">";
					if ($rubric != 0) {
						$fbref = (count($qdata['answeights'])>1) ? ($loc+1).' part '.($pn+1) : ($loc+1);
						echo printrubriclink($rubric, $ptposs,"scorebox$boxid","fb-". $vernum .'-'. $loc.'-'. Sanitize::onlyInt($line['userid']), $fbref);
					}
				} else {
					echo Sanitize::encodeStringForDisplay($pts);
				}
				echo '/'.Sanitize::encodeStringForDisplay($ptposs).' ';
			}

			if ($multiEntry && $canedit) {
				$togr = array();
				if (isset($qdata['parts'])) {
					foreach ($qdata['parts'] as $k=>$partinfo) {
						if (!empty($partinfo['req_manual'])) {
							$togr[] = Sanitize::onlyInt($k);
						}
					}
				}
				$fullscores = array();
				for ($pn = 0; $pn < count($qdata['answeights']); $pn++) {
					$fullscores[$pn] = round($qdata['points_possible'] * $qdata['answeights'][$pn], 3);
				}
				$fullscores = implode(',', $fullscores);

				echo '<br/>Quick grade: <a href="#" class="fullcredlink" onclick="quickgrade('.$cnt.',0,\'scorebox\','.count($qdata['answeights']).',['.$fullscores.']);return false;">Full credit all parts</a>';
				if (count($togr)>0) {
					$togr = implode(',',$togr);
					echo ' | <a href="#" class="fullcredmanuallink" onclick="quickgrade('.$cnt.',1,\'scorebox\',['.$togr.'],['.$fullscores.']);return false;">Full credit all manually-graded parts</a>';
				}
			} else if ($canedit) {
				$class = 'fullcredlink';
				if (!empty($qdata['parts'][0]['req_manual'])) {
					$class .= ' fullcredmanuallink';
				}
				echo '<br/>Quick grade: <a href="#" class="'.$class.'" onclick="quicksetscore(\'scorebox' . $cnt .'\','.Sanitize::onlyInt($qdata['points_possible']).',this);return false;">Full credit</a> <span class=quickfb></span>';
			}
			$detailsTop = ob_get_clean();

			// --- other tries / autosaves (answer data that can include
			// author HTML, e.g. choice text: frame when framed) ---
			$tryScripts = $gradeallq2Framed ? [] : null;
			ob_start();
			if (!empty($qdata['other_tries'])) {
				$maxtries = 0;
				foreach ($qdata['other_tries'] as $pn=>$tries) {
					if (count($tries)>1) {
						$maxtries = count($tries);
						break;
					}
				}
				if ($maxtries > 0) {
					echo ' &nbsp; <button type=button onclick="toggletryblock(\'alltries\','.$cnt.')">'._('Show all tries').'</button>';
					echo '<div id="alltries'.$cnt.'" style="display:none;">';
					foreach ($qdata['other_tries'] as $pn=>$tries) {
						if (count($qdata['other_tries']) > 1) {
							echo '<div><strong>'._('Part').' '.($pn+1).'</strong></div>';
						}
						foreach ($tries as $tn=>$try) {
							echo '<div>'._('Try').' '.($tn+1).': ';
							formatTry($try,$cnt,$pn,$tn,$tryScripts);
							echo '</div>';
						}
					}
					echo '</div>';
				}
			}

			if (!empty($qdata['autosaves'])) {
				echo ' &nbsp; <button type=button onclick="toggletryblock(\'autosaves\','.$cnt.')">'._('Show autosaves').'</button>';
				echo '<div id="autosaves'.$cnt.'" style="display:none;">';
				echo '<p class="subdued">'._('Autosaves have been entered by the student but not submitted for grading, so are not included in the scoring.').'</p>';
				foreach ($qdata['autosaves'] as $pn=>$tries) {
					if (count($qdata['autosaves']) > 1) {
						echo '<div><strong>'._('Part').' '.($pn+1).'</strong></div>';
					}
					foreach ($tries as $tn=>$try) {
						formatTry($try,$cnt,$pn,$tn,$tryScripts);
					}
				}
				echo '</div>';
			}
			$triesHtml = ob_get_clean();

			// --- score details, bottom part (shell) ---
			ob_start();
			echo "<br/>"._("Question Feedback").": ";
			if (!$canedit) {
				echo '<div>';
				echo Sanitize::outgoingHtml($qdata['feedback']);
				echo '</div>';
			} else if ($_SESSION['useed']==0) {
				echo '<br/><textarea cols="60" rows="2" class="fbbox" id="fb-'. $vernum.'-'. $loc.'-'.Sanitize::onlyInt($line['userid']).'" name="fb-'.$loc.'-'.Sanitize::onlyInt($line['userid']).'" aria-label="'._('Feedback').'">';
				echo Sanitize::encodeStringForDisplay($qdata['feedback'], true);
				echo '</textarea>';
			} else {
				echo '<div class="fbbox skipmathrender" id="fb-'. $vernum.'-'.$loc.'-'.Sanitize::onlyInt($line['userid']).'" role=textbox aria-label="'._('Feedback').'">';
				echo Sanitize::outgoingHtml($qdata['feedback']);
				echo '</div>';
			}
			echo '<br/>' . _('Question').' #'.($loc+1);
			if (!empty($qdata['useda11yalt'])) {
				echo ' ('._('accessible alternative').')';
				$thisqsetid = $altqsetid;
			} else {
				$thisqsetid = $qsetid;
			}
			echo ', '._('version').' '.($qdata['ver']+1);

			echo ". <a target=\"_blank\" href=\"$linkBaseUrl/msgs/msglist.php?" . Sanitize::encodeStringForDisplay(Sanitize::generateQueryStringFromMap(array(
					'cid' => $cid, 'add' => 'new', 'quoteq' => "{$loc}-{$thisqsetid}-{$qdata['seed']}-$aid-{$line['ver']}",
					'to' => $line['userid']))) . "\">Use in Message</a>";
			echo ' <span class="subdued small">'._('Question ID ').$thisqsetid.'</span>';
			if (!empty($qdata['timeactive']['total']) || !empty($qdata['lastchange'])) {
				echo '<br/>';
				if (!empty($qdata['timeactive']['total'])) {
					echo _('Time spent on this version').': ';
					echo round($qdata['timeactive']['total']/60, 1)._(' minutes').'. ';
				}
				if (!empty($qdata['lastchange'])) {
					echo _('Last Changed').' '.$qdata['lastchange'];
				}
			}
			$detailsBottom = ob_get_clean();

			if ($gradeallq2Framed) {
				// shell chrome: identity + scoring only
				echo '<div class="gaq-head" id="gaqh'.$cnt.'">' . $headHtml . '</div>';
				// data-qrender-focus: where the frame's "Go to grading" lands
				echo '<div class="gaq-det" id="gaqd'.$cnt.'"><div class=scoredetails tabindex="-1" data-qrender-focus>' . $detailsTop . $detailsBottom . "</div></div>\n";
				// frame payload: anonymous, keyed by display number only
				$jsparams = $qdata['jsparams'];
				if (!empty($tryScripts)) {
					if (!isset($jsparams['scripts'])) {
						$jsparams['scripts'] = [];
					}
					foreach ($tryScripts as $code) {
						$jsparams['scripts'][] = ['code', $code];
					}
				}
				$frameRows[] = [
					'cnt' => $cnt,
					'classes' => trim($classes),
					'lastchange' => $qdata['lastchange'] ?? '',
					'groupdup' => $groupdup,
					'html' => $qdata['html'],
					'jsparams' => $jsparams,
					'mq' => $useMQ,
					'extra' => $workHtml . ($triesHtml !== '' ? '<div class="questionpane gaq-tries">' . $triesHtml . '</div>' : '')
				];
			} else {
				echo "<div class=\"$classes bigquestionwrap\" data-lastchange=\"$lastchange\">";
				echo $headHtml;
				echo '<div class=scrollpane>';
				echo '<div class="questionwrap questionpane">';
				echo '<div class="question" id="questionwrap'.$cnt.'">';
				echo $qdata['html'];
				echo '<script type="text/javascript">
					$(function() {
						var useMQ = ' . ($useMQ ? 'true' : 'false') . ';
						imathasAssess.init('.json_encode($qdata['jsparams'], JSON_INVALID_UTF8_IGNORE).', useMQ, document.getElementById("questionwrap'.$cnt.'"));
					});
					</script>';
				echo '</div></div>';
				echo $workHtml;
				echo '</div>';
				echo "<div class=scoredetails>";
				echo $detailsTop . $triesHtml . $detailsBottom;
				echo "</div>\n";
				echo '</div>';
			}

			$cnt++;
		}
	}
	$assess_record->saveRecordIfNeeded();
}
echo '</div>'; //qlistwrap
if ($gradeallq2Framed && count($frameRows) > 0) {
	// Render payload for the sandboxed frame. JSON_HEX_TAG etc. keep
	// question HTML from closing this script element.
	echo '<script type="application/json" id="gaq-rows">';
	echo json_encode($frameRows, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_INVALID_UTF8_IGNORE);
	echo '</script>';
	echo '<script type="text/javascript">';
	echo 'gaqFrame.init(' . json_encode([
		'rendererUrl' => $gaqRendererUrl,
		'sandboxOrigin' => $gaqSandboxOrigin,
		'mqEnabled' => $userprefUseMQ,
	]) . ');';
	echo '</script>';
}
if ($canedit) {
	echo '<p>'.sprintf(_('Grading Question %s in %s'), $curqloc, Sanitize::encodeStringForDisplay($aname)).'</p>';

	if ($scoresingb === 'manual' && $hasunreleased) {
		echo '<p><label><input type=checkbox name=domanualrelease value=1 />';
		if ($page == -1) {
			echo _('Manually release assessment scores to all students, visible or not.');
		} else {
			echo _('Manually release assessment score to this student.');
		}
		echo '<label> ';
		echo _('This will release the score for the whole assessment, not just this question.');
		echo '</p>';
	}

	echo '<button type="submit">';
	if ($page == -1 || $page == $stucount-1) {
		echo _('Save Changes');
	} else {
		echo _('Save Changes and Next Student');
	}
	echo '</button> ';
	if ($page == -1 || $page == $stucount-1) {
		if ($prevqid > -1) {
			echo '<button type=submit name=prevqid value="'.Sanitize::onlyInt($prevqid).'">'._('Save and Prev Question').'</button>';
		}
		if ($nextqid > -1) {
			echo '<button type=submit name=nextqid value="'.Sanitize::onlyInt($nextqid).'">'._('Save and Next Question').'</button>';
		}
	}
}
} else {
	echo '<p><b>'._('No submission to show').'</b></p>';
}
if ($page!=-1 && $page == $stucount-1) {
	echo '<input type=hidden name=islaststu value=1 />';
}
echo "</form>";
echo '<p>&nbsp;</p><p>&nbsp;</p><p>&nbsp;</p><p>&nbsp;</p>';
