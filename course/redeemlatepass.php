<?php
//IMathAS:  Redeem latepasses
//(c) 2007 David Lippman

	require_once "../init.php";

	$cid = Sanitize::courseId($_GET['cid'] ?? 0);
	$aid = Sanitize::onlyInt($_GET['aid'] ?? 0);

	require_once "../includes/exceptionfuncs.php";
	require_once "../includes/sectiondates.php";
	if (isset($studentid) && !isset($_SESSION['stuview'])) {
		$exceptionfuncs = new ExceptionFuncs($userid, $cid, true, $studentinfo['latepasses'], $latepasshrs);
	} else {
		echo 'Only true students can redeem latepasses';
		exit;
	}

	if (isset($_REQUEST['from'])) {
		$from = Sanitize::simpleString($_REQUEST['from']);
	} else {
		$from = 'default';
	}
	$embed = !empty($_REQUEST['embed']);
	if ($embed) {
		$flexwidth = true;
		$nologo = true;
	}

	$now = time();

	$latepasses = $studentinfo['latepasses'];

	if (isset($_GET['undo'])) {
		require_once "../header.php";
		if (!$embed) {
			echo "<div class=breadcrumb>";
			if ($from != 'ltitimelimit') {
				echo "$breadcrumbbase ";
			}
			if ($cid>0 && (!isset($_SESSION['ltiitemtype']) || $_SESSION['ltiitemtype']!=0)) {
				echo " <a href=\"../course/course.php?cid=$cid\">".Sanitize::encodeStringForDisplay($coursename)."</a> &gt; ";
			}
			if ($from == 'gb') {
				echo ' <a href="gradebook.php?cid='.$cid.'">'._('Gradebook').'</a> &gt; ';
			}
			echo "Un-use LatePass</div>";
		}
		$stm = $DBH->prepare("SELECT enddate,islatepass FROM imas_exceptions WHERE userid=:userid AND assessmentid=:assessmentid AND itemtype='A' AND assessmentid IN (SELECT id FROM imas_assessments WHERE id=:aid2 AND courseid=:cid)");
		$stm->execute(array(':userid'=>$userid, ':assessmentid'=>$aid, ':aid2'=>$aid, ':cid'=>$cid));
		$row = $stm->fetch(PDO::FETCH_ASSOC);
		if ($row === false) {
			echo '<p>Invalid</p>';
		} else {
			if ($row['islatepass']==0) {
				echo '<p>Invalid</p>';
			} else {
				$now = time();
				$stm = $DBH->prepare("SELECT enddate FROM imas_assessments WHERE id=:id");
				$stm->execute(array(':id'=>$aid));
				$enddate = $stm->fetchColumn(0);
				$enddate = applySectionAssessDates($cid, $aid, currentDateSection(), array('enddate'=>$enddate))['enddate'];
				//if it's past original due date and latepass is for less than latepasshrs past now, too late
				if ($now > $enddate && $row['enddate'] < strtotime("+".$latepasshrs." hours", $now)) {
					echo '<p>Too late to un-use this LatePass</p>';
				} else {
					if ($now < $enddate) { //before enddate, return all latepasses
						$maxLP = max(0,floor(($row['enddate']-$enddate)/($latepasshrs*3600)+.05));
						$n = min($maxLP,$row['islatepass']);
						$stm = $DBH->prepare("DELETE FROM imas_exceptions WHERE userid=:userid AND assessmentid=:assessmentid AND itemtype='A'");
						$stm->execute(array(':userid'=>$userid, ':assessmentid'=>$aid));
					} else { //figure how many are unused
						$n = floor(($row['enddate'] - $now)/($latepasshrs*60*60) + .05);
						$tothrs = $n*$latepasshrs;
						$newend = strtotime("-".$tothrs." hours", $row['enddate']);
						//$newend = $row[0] - $n*$latepasshrs*60*60;
						if ($row['islatepass']>$n) {
							$stm = $DBH->prepare("UPDATE imas_exceptions SET islatepass=islatepass-:n,enddate=:enddate WHERE userid=:userid AND assessmentid=:assessmentid AND itemtype='A'");
							$stm->execute(array(':enddate'=>$newend, ':userid'=>$userid, ':assessmentid'=>$aid, ':n'=>$n));
						} else {
							$stm = $DBH->prepare("DELETE FROM imas_exceptions WHERE userid=:userid AND assessmentid=:assessmentid AND itemtype='A'");
							$stm->execute(array(':userid'=>$userid, ':assessmentid'=>$aid));
							$n = $row['islatepass'];
						}
					}
					printf("<p>Returning %d LatePass", Sanitize::onlyInt($n));
					echo ($n>1?"es":"")."</p>";
					$stm = $DBH->prepare("UPDATE imas_students SET latepass=latepass+:n WHERE userid=:userid AND courseid=:courseid");
					$stm->execute(array(':userid'=>$userid, ':courseid'=>$cid, ':n'=>$n));
				}
			}
		}

		if ($embed) {
			echo "<p><input type=button value=\"Continue\" class=\"primary\" onclick=\"parent.GB_hide()\"/></p>";
		} else if ($from=='ltitimelimit') {
			echo "<p><a href=\"../bltilaunch.php?accessibility=ask'\">Continue</a></p>";
		} else if ($from=='gb') {
			echo "<p><a href=\"gradebook.php?cid=$cid\">Continue</a></p>";
		} else if ($from=='assess2') {
			echo "<p><a href=\"../assess2/?cid=$cid&aid=$aid\">Continue</a></p>";
		} else if ((!isset($_SESSION['ltiitemtype']) || $_SESSION['ltiitemtype']!=0)) {
			echo "<p><a href=\"course.php?cid=$cid\">Continue</a></p>";
		} else {
			echo "<p><a href=\"../assessment/showtest.php?cid=$cid&id={$_SESSION['ltiitemid']}\">Continue</a></p>";
		}
		require_once "../footer.php";

	} else if (isset($_POST['confirm'])) {
		//$addtime = $latepasshrs*60*60;
		$stm = $DBH->prepare("SELECT allowlate,enddate,startdate,LPcutoff,exceptionpenalty,exceptionpenaltyinterval FROM imas_assessments WHERE id=:id AND courseid=:cid");
		$stm->execute(array(':id'=>$aid, ':cid'=>$cid));
		list($allowlate,$enddate,$startdate,$LPcutoff,$exceptionpenalty,$exceptionpenaltyinterval) =$stm->fetch(PDO::FETCH_NUM) ?: [null,null,null,null,null,null];
		if ($enddate !== null) {
			$secv = applySectionAssessDates($cid, $aid, currentDateSection(), array('startdate'=>$startdate, 'enddate'=>$enddate, 'LPcutoff'=>$LPcutoff));
			$startdate = $secv['startdate']; $enddate = $secv['enddate']; $LPcutoff = $secv['LPcutoff'];
		}
		if ($enddate === null || $enddate === false) {
			echoSimplePage(_('Invalid assessment ID'), _('Error'));
			exit;
		}
		if ($LPcutoff<$enddate) {
			$LPcutoff = 0;  //ignore nonsensical values
		}
		$overridepenalty = null; $overrideinterval = null; $overridescope = 'both'; $manualexceptionend = null;
		$stm = $DBH->prepare("SELECT startdate,enddate,islatepass,is_lti,exceptionpenalty,exceptionpenaltyinterval,exceptionpenaltyscope,manualexceptionend FROM imas_exceptions WHERE userid=:userid AND assessmentid=:assessmentid AND itemtype='A'");
		$stm->execute(array(':userid'=>$userid, ':assessmentid'=>$aid));
		$hasexception = false;
		$r = $stm->fetch(PDO::FETCH_ASSOC);
		if ($r === false) {
			$usedlatepasses = 0;
			$thised = $enddate;
			$useexception = false;
			$canuselatepass = $exceptionfuncs->getCanUseAssessLatePass(array('startdate'=>$startdate, 'enddate'=>$enddate, 'allowlate'=>$allowlate, 'LPcutoff'=>$LPcutoff, 'id'=>$aid, 'exceptionpenalty'=>$exceptionpenalty, 'exceptionpenaltyinterval'=>$exceptionpenaltyinterval));
		} else {
			if ($r['exceptionpenalty'] !== null) {
				$overridepenalty = $r['exceptionpenalty'];
				$overrideinterval = $r['exceptionpenaltyinterval'];
				$overridescope = $r['exceptionpenaltyscope'];
				$manualexceptionend = $r['manualexceptionend'];
			}
			list($useexception, $canundolatepass, $canuselatepass) = $exceptionfuncs->getCanUseAssessException($r, array('startdate'=>$startdate, 'enddate'=>$enddate, 'allowlate'=>$allowlate, 'LPcutoff'=>$LPcutoff, 'id'=>$aid, 'exceptionpenalty'=>$exceptionpenalty, 'exceptionpenaltyinterval'=>$exceptionpenaltyinterval, 'overridepenalty'=>$overridepenalty, 'overrideinterval'=>$overrideinterval, 'overridescope'=>$overridescope, 'manualexceptionend'=>$manualexceptionend));
			if ($useexception) {
				if (!empty($r['is_lti'])) { //is_lti - use count in exception
					$usedlatepasses = $r['islatepass'];
				} else {
					$usedlatepasses = min(max(0,round(($r['enddate'] - $enddate)/($latepasshrs*3600))), $r['islatepass']);
				}
				$thised = $r['enddate'];
			} else {
				$usedlatepasses = 0;
				$thised = $enddate;
			}
			$hasexception = true;
		}
		if ($now>$thised) {
			//$LPneeded = ceil(($now - $thised)/($latepasshrs*3600) - .0001);
			$LPneeded = $exceptionfuncs->calcLPneeded($thised);
		} else {
			$LPneeded = 1;
		}

		if ($canuselatepass) {
			$stm = $DBH->prepare("UPDATE imas_students SET latepass=latepass-:lps WHERE userid=:userid AND courseid=:courseid AND latepass>=:lps2");
			$stm->execute(array(':lps'=>$LPneeded, ':lps2'=>$LPneeded, ':userid'=>$userid, ':courseid'=>$cid));
			if ($stm->rowCount()>0) {
				$enddate = min(strtotime("+".($latepasshrs*$LPneeded)." hours", $thised), $courseenddate);
				if ($LPcutoff>0) {
					$enddate = min($enddate, $LPcutoff);
				}
				if ($hasexception) { //already have exception
					if ($r['startdate'] == $r['enddate']) {
						// since date-ignored type exception, need to set startdate too
						$stm = $DBH->prepare("UPDATE imas_exceptions SET startdate=:startdate,enddate=:enddate,islatepass=islatepass+:lps WHERE userid=:userid AND assessmentid=:assessmentid AND itemtype='A'");
						$stm->execute(array(':lps'=>$LPneeded, ':userid'=>$userid, ':assessmentid'=>$aid, ':startdate'=>$startdate, ':enddate'=>$enddate));
					} else {
						$stm = $DBH->prepare("UPDATE imas_exceptions SET enddate=:enddate,islatepass=islatepass+:lps WHERE userid=:userid AND assessmentid=:assessmentid AND itemtype='A'");
						$stm->execute(array(':lps'=>$LPneeded, ':userid'=>$userid, ':assessmentid'=>$aid, ':enddate'=>$enddate));
					}
				} else {
					$stm = $DBH->prepare("INSERT INTO imas_exceptions (userid,assessmentid,startdate,enddate,islatepass,itemtype) VALUES (:userid, :assessmentid, :startdate, :enddate, :islatepass, :itemtype)");
					$stm->execute(array(':userid'=>$userid, ':assessmentid'=>$aid, ':startdate'=>$startdate, ':enddate'=>$enddate, ':islatepass'=>$LPneeded, ':itemtype'=>'A'));
				}
			}
		}
		if ($embed) {
			echo '<!DOCTYPE html><html><body><script type="text/javascript">';
			echo 'if (parent.redeemLatePassCallback) { parent.redeemLatePassCallback(); }';
			echo 'parent.GB_hide();';
			echo '</script></body></html>';
			exit;
		} else if ($from=='ltitimelimit') {
			header('Location: ' . $GLOBALS['basesiteurl'] . "/bltilaunch.php?accessibility=ask" . "&r=" . Sanitize::randomQueryStringParam());
		} else if ($from=='gb') {
			header('Location: ' . $GLOBALS['basesiteurl'] . "/course/gradebook.php?cid=$cid" . "&r=" . Sanitize::randomQueryStringParam());
		} else if ($from=='assess2') {
			header('Location: ' . $GLOBALS['basesiteurl'] . "/assess2/?cid=$cid&aid=$aid" . "&r=" . Sanitize::randomQueryStringParam());
		} else if ((!isset($_SESSION['ltiitemtype']) || $_SESSION['ltiitemtype']!=0)) {
			$btf = isset($_GET['btf']) ? '&folder=' . Sanitize::encodeUrlParam($_GET['btf']) : '';
			header('Location: ' . $GLOBALS['basesiteurl'] . "/course/course.php?cid=$cid$btf" . "&r=" . Sanitize::randomQueryStringParam());
		} else if (isset($_SESSION['ltiitemver']) && $_SESSION['ltiitemver'] > 1) {
			header('Location: ' . $GLOBALS['basesiteurl'] . "/assess2/?cid=$cid&aid={$_SESSION['ltiitemid']}" . "&r=" . Sanitize::randomQueryStringParam());
		} else {
			header('Location: ' . $GLOBALS['basesiteurl'] . "/assessment/showtest.php?cid=$cid&id={$_SESSION['ltiitemid']}" . "&r=" . Sanitize::randomQueryStringParam());
		}
	} else {
		require_once "../header.php";
		if (!$embed) {
			echo "<div class=breadcrumb>";
			if ($from != 'ltitimelimit') {
				echo "$breadcrumbbase ";
			}
			if ($cid>0 && (!isset($_SESSION['ltiitemtype']) || $_SESSION['ltiitemtype']!=0)) {
				echo " <a href=\"../course/course.php?cid=$cid\">".Sanitize::encodeStringForDisplay($coursename)."</a> &gt; ";
			}
			if ($from == 'gb') {
				echo ' <a href="gradebook.php?cid='.$cid.'">'._('Gradebook').'</a> &gt; ';
			}
			echo "Redeem LatePass</div>\n";
		}
		//$curBreadcrumb = "$breadcrumbbase <a href=\"course.php?cid=$cid\"> $coursename</a>\n";
		//$curBreadcrumb .= " Redeem LatePass\n";
		//echo "<div class=\"breadcrumb\">$curBreadcrumb</div>";
		$stm = $DBH->prepare("SELECT allowlate,enddate,startdate,timelimit,LPcutoff,ver,exceptionpenalty,exceptionpenaltyinterval FROM imas_assessments WHERE id=:id AND courseid=:cid");
		$stm->execute(array(':id'=>$aid, ':cid'=>$cid));
		list($allowlate,$enddate,$startdate,$timelimit,$LPcutoff,$aVer,$exceptionpenalty,$exceptionpenaltyinterval) =$stm->fetch(PDO::FETCH_NUM) ?: [null,null,null,null,null,null,null,null];
		if ($enddate !== null) {
			$secv = applySectionAssessDates($cid, $aid, currentDateSection(), array('startdate'=>$startdate, 'enddate'=>$enddate, 'LPcutoff'=>$LPcutoff));
			$startdate = $secv['startdate']; $enddate = $secv['enddate']; $LPcutoff = $secv['LPcutoff'];
		}
		if ($enddate === null || $enddate === false) {
			echoSimplePage(_('Invalid assessment ID'), _('Error'));
			exit;
		}
		if ($LPcutoff<$enddate) {
			$LPcutoff = 0;  //ignore nonsensical values
		}
		$overridepenalty = null; $overrideinterval = null; $overridescope = 'both'; $manualexceptionend = null;
		$stm = $DBH->prepare("SELECT startdate,enddate,islatepass,is_lti,exceptionpenalty,exceptionpenaltyinterval,exceptionpenaltyscope,manualexceptionend FROM imas_exceptions WHERE userid=:userid AND assessmentid=:assessmentid AND itemtype='A'");
		$stm->execute(array(':userid'=>$userid, ':assessmentid'=>$aid));
		$hasexception = false;
		$r = $stm->fetch(PDO::FETCH_ASSOC);
		if ($r === false) {
			$usedlatepasses = 0;
			$thised = $enddate;
			$canuselatepass = $exceptionfuncs->getCanUseAssessLatePass(array('startdate'=>$startdate, 'enddate'=>$enddate, 'allowlate'=>$allowlate, 'LPcutoff'=>$LPcutoff, 'id'=>$aid, 'exceptionpenalty'=>$exceptionpenalty, 'exceptionpenaltyinterval'=>$exceptionpenaltyinterval));
		} else {
			if ($r['exceptionpenalty'] !== null) {
				$overridepenalty = $r['exceptionpenalty'];
				$overrideinterval = $r['exceptionpenaltyinterval'];
				$overridescope = $r['exceptionpenaltyscope'];
				$manualexceptionend = $r['manualexceptionend'];
			}
			list($useexception, $canundolatepass, $canuselatepass) = $exceptionfuncs->getCanUseAssessException($r, array('startdate'=>$startdate, 'enddate'=>$enddate, 'allowlate'=>$allowlate, 'LPcutoff'=>$LPcutoff, 'id'=>$aid, 'exceptionpenalty'=>$exceptionpenalty, 'exceptionpenaltyinterval'=>$exceptionpenaltyinterval, 'overridepenalty'=>$overridepenalty, 'overrideinterval'=>$overrideinterval, 'overridescope'=>$overridescope, 'manualexceptionend'=>$manualexceptionend));
			if ($useexception) {
				if (!empty($r['is_lti'])) { //is_lti - use count in exception
					$usedlatepasses = $r['islatepass'];
				} else {
					$usedlatepasses = min(max(0,round(($r['enddate'] - $enddate)/($latepasshrs*3600))), $r['islatepass']);
				}
				$thised = $r['enddate'];
			} else {
				$usedlatepasses = 0;
				$thised = $enddate;
				if ($now>$enddate) {
					//$LPneeded = ceil(($now - $enddate)/($latepasshrs*3600) - .0001);
					$LPneeded = $exceptionfuncs->calcLPneeded($enddate);
				}
			}
			$hasexception = true;
		}

		if ($now>$thised) {
			//$LPneeded = ceil(($now - $thised)/($latepasshrs*3600) - .0001);
			$LPneeded = $exceptionfuncs->calcLPneeded($thised);
		} else {
			$LPneeded = 1;
		}
		$limitedByCourseEnd = (strtotime("+".($latepasshrs*$LPneeded)." hours", $thised) > $courseenddate && ($LPcutoff==0 || $LPcutoff>$courseenddate));
		$limitedByLPcutoff = ($LPcutoff>0 && strtotime("+".($latepasshrs*$LPneeded)." hours", $thised) > $LPcutoff && $LPcutoff<$courseenddate);

		$timelimitstatus = $exceptionfuncs->getTimelimitStatus($aid, $aVer, $thised);

		$penaltyNotice = '';
		$hasOverride = ($overridepenalty !== null && $overridepenalty > 0);
		if ($exceptionpenalty > 0 || $hasOverride) {
			// whichever rate currently governs (override, if in force; else the assessment default)
			if ($hasOverride && ($overridescope !== 'exception_only' || $manualexceptionend === null || $now <= $manualexceptionend)) {
				$activePenalty = $overridepenalty;
				$activeInterval = $overrideinterval;
			} else {
				$activePenalty = $exceptionpenalty;
				$activeInterval = $exceptionpenaltyinterval;
			}
			if ($now <= $enddate) {
				if ($activeInterval > 0) {
					$penaltyNotice = sprintf(_('A penalty of %d%% every %d hours will apply to work done after the due date, %s.'), $activePenalty, $activeInterval, tzdate("D n/j/y, g:i a", $enddate));
				} else {
					$penaltyNotice = sprintf(_('A penalty of %d%% will apply to work done after the due date, %s.'), $activePenalty, tzdate("D n/j/y, g:i a", $enddate));
				}
			} else {
				$currentPenaltyPct = ExceptionFuncs::calcEffectiveLatePenaltyPct($now, $enddate, $exceptionpenalty, $exceptionpenaltyinterval, $overridepenalty, $overrideinterval, $overridescope, $manualexceptionend);
				if ($activeInterval > 0) {
					$penaltyNotice = sprintf(_('A penalty of %d%% every %d hours applies to late work; currently a %d%% penalty applies.'), $activePenalty, $activeInterval, $currentPenaltyPct);
				} else {
					$penaltyNotice = sprintf(_('A penalty of %d%% applies to late work; currently a %d%% penalty applies.'), $activePenalty, $currentPenaltyPct);
				}
			}
		}

		if ($latepasses==0) { //shouldn't get here if 0
			echo "<p>You have no late passes remaining.</p>";
			if ($embed) {
				echo "<p><input type=button value=\"Close\" class=\"secondarybtn\" onclick=\"parent.GB_hide()\"/></p>";
			}
		} else if ($canuselatepass) {
			echo '<div id="headerredeemlatepass" class="pagetitle"><h1>Redeem LatePass</h1></div>';
			echo "<form method=post action=\"redeemlatepass.php?cid=$cid&aid=$aid".($embed ? '&embed=true' : '')."\">";
			if ($allowlate%10>1) {
			    echo '<p>You may use up to '.Sanitize::onlyInt($allowlate%10-1-$usedlatepasses).' more LatePass(es) on this assessment.</p>';
			}
			echo "<p>You have ".Sanitize::encodeStringForDisplay($latepasses)." LatePass(es) remaining.</p>";

			if ($LPneeded==1) {
				echo '<p>';
				if ($limitedByCourseEnd) {
					echo sprintf("You can redeem one LatePass for an extension up to the course end date, %s. ", tzdate("D n/j/y, g:i a", $courseenddate));
				} else if ($limitedByLPcutoff) {
					echo sprintf("You can redeem one LatePass for an extension up to the cutoff date, %s. ", tzdate("D n/j/y, g:i a", $LPcutoff));
				} else {
					echo "You can redeem one LatePass for a ".Sanitize::encodeStringForDisplay($latepasshrs)." hour extension on this assessment. ";
				}
				echo "</p>";
				if ($penaltyNotice !== '') {
					echo '<p class="noticetext">'.$penaltyNotice.'</p>';
				}
				echo "<p>Are you sure you want to redeem a LatePass?</p>";
			} else {
				echo "<p>Each LatePass gives a ".Sanitize::encodeStringForDisplay($latepasshrs)." hour extension on this assessment. ";
				if ($limitedByCourseEnd) {
					echo sprintf("You would need %d LatePasses to reopen this assignment up to the course end date, %s. ", $LPneeded, tzdate("D n/j/y, g:i a", $courseenddate));
				} else if ($limitedByLPcutoff) {
					echo sprintf("You would need %d LatePasses to reopen this assignment up to the cutoff date, %s. ", $LPneeded, tzdate("D n/j/y, g:i a", $LPcutoff));
				} else {
					echo "You would need $LPneeded LatePasses to reopen this assignment. ";
				}
				echo "</p>";
				if ($penaltyNotice !== '') {
					echo '<p class="noticetext">'.$penaltyNotice.'</p>';
				}
				echo "<p>Are you sure you want to redeem $LPneeded LatePasses?</p>";
			}
			if ($timelimitstatus=='started' || $timelimitstatus=='started_restricted') {
				echo '<p class="noticetext">'._('Reminder: You have already started this assessment, and it has a time limit.  Using a LatePass does <b>not</b> extend or pause the time limit, only the due date.');
				if ($timelimitstatus=='started_restricted') {
					echo ' '._('However, because your time limit was being restricted by the due date, using a LatePass will remove the due-date restriction on the time limit.');
				}
				echo '</p>';
			} else if ($timelimitstatus=='expired') {
				echo '<p class="noticetext">'._('Your time limit has expired on this assessment.  Using a LatePass does <b>not</b> extend the time limit, so there is no reason to use a LatePass.').'</p>';
			} else if ($timelimitstatus=='outofattempts') {
				echo '<p class="noticetext">'._('You have used all your attempts on this question.  Using a LatePass does <b>not</b> add another attempt, so there is no reason to use a LatePass.').'</p>';
			}
			echo '<p><input type="hidden" name="confirm" value="true" />';
			echo '<input type="hidden" name="from" value="'.Sanitize::encodeStringForDisplay($from).'" />';
			if ($timelimitstatus!='expired') {
				echo "<input type=submit class=\"primary\" value=\"Yes, Redeem LatePass(es)\"/>";
			}
			if ($embed) {
				echo "<input type=button value=\"Nevermind\" class=\"secondarybtn\" onclick=\"parent.GB_hide()\"/>";
			} else if ($from=='ltitimelimit') {
				echo "<input type=button value=\"Nevermind\" class=\"secondarybtn\" onclick=\"window.location='../bltilaunch.php?accessibility=ask'\"/>";
			} else if ($from=='gb') {
				echo "<input type=button value=\"Nevermind\" class=\"secondarybtn\" onclick=\"window.location='gradebook.php?cid=$cid'\"/>";
			} else if ($from=='assess2') {
				echo "<input type=button value=\"Nevermind\" class=\"secondarybtn\" onclick=\"window.location='../assess2/?cid=$cid&aid=$aid'\"/>";
			} else if ((!isset($_SESSION['ltiitemtype']) || $_SESSION['ltiitemtype']!=0)) {
				echo "<input type=button value=\"Nevermind\" class=\"secondarybtn\" onclick=\"window.location='course.php?cid=$cid'\"/>";
			} else if (isset($_SESSION['ltiitemver']) && $_SESSION['ltiitemver'] > 1) {
				echo "<input type=button value=\"Nevermind\" class=\"secondarybtn\" onclick=\"window.location='../assess2/?cid=$cid&aid={$_SESSION['ltiitemid']}'\"/>";
			} else {
				echo "<input type=button value=\"Nevermind\" class=\"secondarybtn\" onclick=\"window.location='../assessment/showtest.php?cid=$cid&id={$_SESSION['ltiitemid']}'\"/>";
			}
			echo "</p></form>";
		} else {
			echo "<p>You are not allowed to use additional latepasses on this assessment.</p>";
			if ($embed) {
				echo "<p><input type=button value=\"Close\" class=\"secondarybtn\" onclick=\"parent.GB_hide()\"/></p>";
			}
		}
		require_once "../footer.php";
	}

?>
