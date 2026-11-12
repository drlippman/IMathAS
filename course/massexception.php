<?php
//IMathAS:  Make deadline exceptions for a multiple students; included by listusers and gradebook
//(c) 2007 David Lippman
require_once __DIR__."/../includes/TeacherAuditLog.php";
require_once __DIR__."/../includes/checkdata.php";

	if (!isset($imasroot)) {
		echo _("This file cannot be called directly");
		exit;
	}

	if (isset($_POST['clears'])) {
        $clearlist = implode(',', array_map('intval', $_POST['clears']));
		$stm = $DBH->prepare("DELETE e FROM imas_exceptions AS e
			LEFT JOIN imas_assessments AS a ON e.assessmentid=a.id AND e.itemtype='A' 
			LEFT JOIN imas_forums AS f ON e.assessmentid=f.id AND (e.itemtype='F' OR e.itemtype='P' OR e.itemtype='R')
			WHERE e.id IN ($clearlist) AND ((a.courseid=? AND e.itemtype='A') OR
				(f.courseid=? AND (e.itemtype='F' OR e.itemtype='P' OR e.itemtype='R')))");
		$stm->execute([$cid,$cid]);
	}
	if (isset($_POST['addexc']) || isset($_POST['addfexc'])) {
        $DBH->beginTransaction();
		require_once "../includes/parsedatetime.php";
		$startdate = parsedatetime($_POST['sdate'],$_POST['stime']);
		$enddate = parsedatetime($_POST['edate'],$_POST['etime']);
		$epenalty = (isset($_POST['overridepenalty']))?intval($_POST['newpenalty']):null;
		$epenaltyinterval = (isset($_POST['overridepenalty']))?(($_POST['newpenaltytype']==='increasing')?intval($_POST['newpenaltyinterval']):0):null;
		$escope = (isset($_POST['overridepenalty']))?(isset($_POST['alsolatepass'])?'both':'exception_only'):null;
		$emanualend = (isset($_POST['overridepenalty']))?$enddate:null;
		$waivereqscore = (isset($_POST['waivereqscore']))?1:0;
		if (isset($_POST['waiveworkcutoff'])) {
			$waivereqscore += 2;
		}
        $timelimitext = (isset($_POST['timelimitext'])) ? intval($_POST['timelimitextmin']) : 0;
        $attemptext = (isset($_POST['attemptext'])) ? intval($_POST['attemptextnum']) : 0;

        if (isset($_POST['forumitemtype'])) {
            $forumitemtype = $_POST['forumitemtype'];
            $postbydate = ($forumitemtype=='R')?0:parsedatetime($_POST['pbdate'],$_POST['pbtime']);
            $replybydate = ($forumitemtype=='P')?0:parsedatetime($_POST['rbdate'],$_POST['rbtime']);
        }

		if (!isset($_POST['addexc'])) { $_POST['addexc'] = array();}
		if (!isset($_POST['addfexc'])) { $_POST['addfexc'] = array();}
		$toarr = filter_users_by_course(explode(',', $_POST['tolist']), $cid);
		$addexcarr = filter_items_by_course($_POST['addexc'], 'imas_assessments', $cid);
		$addfexcarr = filter_items_by_course($_POST['addfexc'], 'imas_forums', $cid);
        $existingExceptions = array();
        $eligibleForTimeExt = array();
		if (count($addexcarr)>0 && count($toarr)>0) {
			//prepull users with exceptions
			$uidplaceholders = Sanitize::generateQueryPlaceholders($toarr);
			$aidplaceholders = Sanitize::generateQueryPlaceholders($addexcarr);
			$stm = $DBH->prepare("SELECT userid,assessmentid FROM imas_exceptions WHERE userid IN ($uidplaceholders) AND assessmentid IN ($aidplaceholders) and itemtype='A'");
			$stm->execute(array_merge($toarr, $addexcarr));
			while ($row = $stm->fetch(PDO::FETCH_NUM)) {
				$existingExceptions[$row[0].'-'.$row[1]] = 1;
            }
            if ($timelimitext > 0) {
                // pull cases eligible for timelimit extension
                // This will also include cases where there's an active timelimit.
                $query = "SELECT iar.userid,ia.id,iar.scoreddata FROM imas_assessments AS ia JOIN imas_assessment_records AS iar " .
                "ON ia.id=iar.assessmentid WHERE ia.id IN ($aidplaceholders) AND iar.userid IN ($uidplaceholders) " .
                "AND ia.timelimit<>0 AND iar.starttime>0";
                $stm = $DBH->prepare($query);
                $stm->execute(array_merge($addexcarr, $toarr));
                $now = time();
                $iarupdate = $DBH->prepare('UPDATE imas_assessment_records SET scoreddata=? WHERE userid=? AND assessmentid=?');
                while ($row = $stm->fetch(PDO::FETCH_NUM)) {
                    // if time limit not expired, need to rewrite assess_versions[last]['timelimit_end']
                    //   and add timelimit_ext to note use of extension.
                    // if time limit is expired, then set eligibleForTimeExt
                    $adata = json_decode(Sanitize::gzexpand($row[2]), true);
                    $lastver = &$adata['assess_versions'][count($adata['assess_versions'])-1];
                    if ($lastver['status']==0 && ($lastver['timelimit_end'] ?? 0) > $now) {
                        // not submitted and time limit still active; extend now.
                        $lastver['timelimit_end'] += 60*$timelimitext;
                        if (!isset($lastver['timelimit_ext'])) {
                            $lastver['timelimit_ext'] = [];
                        }
                        $lastver['timelimit_ext'][] = $timelimitext;
                        $iarupdate->execute([gzcompress(json_encode($adata)), $row[0], $row[1]]);
                        $eligibleForTimeExt[$row[0].'-'.$row[1]] = -1;
                    } else {
                        $eligibleForTimeExt[$row[0].'-'.$row[1]] = 1;
                    }
                }
            }
		}
		//set up inserts
		$insertExceptionHolders = array();
		$insertExceptionVals = array();
		foreach ($toarr as $stu) {
			foreach ($addexcarr as $aid) {
				if (!isset($existingExceptions[$stu.'-'.$aid])) {
                    if (isset($eligibleForTimeExt[$stu.'-'.$aid])) {
                        $thistimelimitext = $timelimitext*$eligibleForTimeExt[$stu.'-'.$aid];
                    } else {
                        $thistimelimitext = 0;
                    }
					$insertExceptionHolders[] = "(?,?,?,?,?,?,?,?,?,?,?,?)";
					array_push($insertExceptionVals, $stu, $aid, $startdate, $enddate, $waivereqscore, $epenalty, $epenaltyinterval, $escope ?? 'both', $emanualend, $thistimelimitext, $attemptext, 'A');
				}
			}
		}
		//run update
		if (count($addexcarr)>0 && count($toarr)>0) {
            if ($timelimitext == 0) {
			    $stm = $DBH->prepare("UPDATE imas_exceptions SET startdate=?,enddate=?,islatepass=0,waivereqscore=?,exceptionpenalty=?,exceptionpenaltyinterval=?,exceptionpenaltyscope=?,manualexceptionend=?,timeext=?,attemptext=? WHERE userid IN ($uidplaceholders) AND assessmentid IN ($aidplaceholders) and itemtype='A'");
                $stm->execute(array_merge(array($startdate, $enddate, $waivereqscore, $epenalty,$epenaltyinterval,$escope ?? 'both',$emanualend,$timelimitext,$attemptext), $toarr, $addexcarr));
            } else {
                // do one by one to handle timelimit diff
                $stm = $DBH->prepare("UPDATE imas_exceptions SET startdate=?,enddate=?,islatepass=0,waivereqscore=?,exceptionpenalty=?,exceptionpenaltyinterval=?,exceptionpenaltyscope=?,manualexceptionend=?,timeext=?,attemptext=? WHERE userid=? AND assessmentid=? and itemtype='A'");
                foreach ($toarr as $stu) {
                    foreach ($addexcarr as $aid) {
                        if (isset($existingExceptions[$stu.'-'.$aid])) {
                            if (isset($eligibleForTimeExt[$stu.'-'.$aid])) {
                                $thistimelimitext = $timelimitext*$eligibleForTimeExt[$stu.'-'.$aid];
                            } else {
                                $thistimelimitext = 0;
                            }
                            $stm->execute([$startdate, $enddate, $waivereqscore, $epenalty,$epenaltyinterval,$escope ?? 'both',$emanualend,$thistimelimitext,$attemptext, $stu, $aid]);
                        }
                    }
                }
            }
		}

		//run inserts
		if (count($insertExceptionVals)>0) {
			$query = "INSERT INTO imas_exceptions (userid,assessmentid,startdate,enddate,waivereqscore,exceptionpenalty,exceptionpenaltyinterval,exceptionpenaltyscope,manualexceptionend,timeext,attemptext,itemtype) VALUES ";
			$query .= implode(',', $insertExceptionHolders);
			$stm = $DBH->prepare($query);
			$stm->execute($insertExceptionVals);
		}
		$gradesToLog = array();
		foreach($toarr as $stu) {
			foreach($addexcarr as $aid) {
				if (isset($_POST['forceregen'])) {
					//this is not group-safe
					$stm = $DBH->prepare("SELECT shuffle,ver FROM imas_assessments WHERE id=:id");
					$stm->execute(array(':id'=>$aid));
					list($shuffle,$aVer) = $stm->fetch(PDO::FETCH_NUM);
					// for now, skip this for new assessment versions
					if ($aVer > 1) { continue; }
					$allqsameseed = (($shuffle&2)==2);
					$stm = $DBH->prepare("SELECT id,questions,lastanswers,scores FROM imas_assessment_sessions WHERE userid=:userid AND assessmentid=:assessmentid");
					$stm->execute(array(':userid'=>$stu, ':assessmentid'=>$aid));
					$row = $stm->fetch(PDO::FETCH_NUM);
					if ($row !== false) {
						if (strpos($row[1],';')===false) {
							$questions = explode(",",$row[1]);
						} else {
							list($questions,$bestquestions) = explode(";",$row[1]);
							$questions = explode(",",$questions);
						}
						$lastanswers = explode('~',$row[2]);
						$curscorelist = $row[3];
						$scores = array(); $attempts = array(); $seeds = array(); $reattempting = array();
						for ($i=0; $i<count($questions); $i++) {
							$scores[$i] = -1;
							$attempts[$i] = 0;
							if ($allqsameseed && $i>0) {
								$seeds[$i] = $seeds[0];
							} else {
								$seeds[$i] = rand(1,9999);
							}
							$newla = array();
							$laarr = explode('##',$lastanswers[$i]);
							//may be some files not accounted for here...
							//need to fix
							foreach ($laarr as $lael) {
								if ($lael=="ReGen") {
									$newla[] = "ReGen";
								}
							}
							$newla[] = "ReGen";
							$lastanswers[$i] = implode('##',$newla);
						}
						$scorelist = implode(',',$scores);
						if (strpos($curscorelist,';')!==false) {
							$scorelist = $scorelist.';'.$scorelist;
						}
						$attemptslist = implode(',',$attempts);
						$seedslist = implode(',',$seeds);
						$lastanswers = str_replace('~','',$lastanswers);
						$lalist = implode('~',$lastanswers);
						$reattemptinglist = implode(',',$reattempting);
						$query = "UPDATE imas_assessment_sessions SET scores=:scores,attempts=:attempts,seeds=:seeds,lastanswers=:lastanswers,";
						$query .= "reattempting=:reattempting WHERE id=:id";
						$stm = $DBH->prepare($query);
						$stm->execute(array(':scores'=>$scorelist, ':attempts'=>$attemptslist, ':seeds'=>$seedslist, ':lastanswers'=>$lalist,
							':reattempting'=>$reattemptinglist, ':id'=>$row[0]));
					}

				} else if (isset($_POST['forceclear'])) {
					$stm = $DBH->prepare("SELECT bestscores FROM imas_assessment_sessions WHERE userid=:userid AND assessmentid=:assessmentid");
			    $stm->execute(array(':userid'=>$stu, ':assessmentid'=>$aid));
			    while ($row = $stm->fetch(PDO::FETCH_ASSOC)) {
			      $sp = explode(';', $row['bestscores']);
			      $as = str_replace(array('-1','-2','~'), array('0','0',','), $sp[0]);
			      $total = array_sum(explode(',', $as));
			      $gradesToLog[$stu][$aid] = $total;
			    }
					$stm = $DBH->prepare("SELECT score FROM imas_assessment_records WHERE userid=:userid AND assessmentid=:assessmentid");
			    $stm->execute(array(':userid'=>$stu, ':assessmentid'=>$aid));
			    while ($row = $stm->fetch(PDO::FETCH_ASSOC)) {
			      $gradesToLog[$stu][$aid] = $row['score'];
			    }
					//this is not group-safe
					$stm = $DBH->prepare("DELETE FROM imas_assessment_sessions WHERE userid=:userid AND assessmentid=:assessmentid");
					$stm->execute(array(':userid'=>$stu, ':assessmentid'=>$aid));
					$stm = $DBH->prepare("DELETE FROM imas_assessment_records WHERE userid=:userid AND assessmentid=:assessmentid");
					$stm->execute(array(':userid'=>$stu, ':assessmentid'=>$aid));
                    // clear any lock
                    $stm = $DBH->prepare("UPDATE imas_students SET lockaid=0 WHERE userid=? AND courseid=? AND lockaid=?");
                    $stm->execute([$stu, $cid, $aid]);
				}

			}
			/* work in progress
			$existingForumExceptions = array();
			if (count($addfexcarr)>0 && count($toarr)>0) {
				//prepull users with forum exceptions
				$uidplaceholders = Sanitize::generateQueryPlaceholders($toarr);
				$fidplaceholders = Sanitize::generateQueryPlaceholders($addfexcarr);
				$stm = $DBH->prepare("SELECT userid,assessmentid FROM imas_exceptions WHERE userid IN ($uidplaceholders) AND assessmentid IN ($fidplaceholders) and (itemtype='F' OR itemtype='P' OR itemtype='R')");
				$stm->execute(array_merge($toarr, $addfexcarr));
				while ($row = $stm->fetch(PDO::FETCH_NUM)) {
					$existingForumExceptions[$row[0].'-'.$row[1]] = 1;
				}
			}
			*/
			foreach($addfexcarr as $fid) {
				$stm = $DBH->prepare("SELECT id FROM imas_exceptions WHERE userid=:userid AND assessmentid=:assessmentid and (itemtype='F' OR itemtype='P' OR itemtype='R')");
				$stm->execute(array(':userid'=>$stu, ':assessmentid'=>$fid));
				$row = $stm->fetch(PDO::FETCH_NUM);
				if ($row === false) {
					$query = "INSERT INTO imas_exceptions (userid,assessmentid,startdate,enddate,itemtype) VALUES ";
					$query .= "(:userid, :assessmentid, :startdate, :enddate, :itemtype)";
					$stm = $DBH->prepare($query);
					$stm->execute(array(':userid'=>$stu, ':assessmentid'=>$fid, ':startdate'=>$postbydate, ':enddate'=>$replybydate, ':itemtype'=>$forumitemtype));
				} else {
					$eid = $row[0];
					$stm = $DBH->prepare("UPDATE imas_exceptions SET startdate=:startdate,enddate=:enddate,islatepass=0,itemtype=:itemtype WHERE id=:id");
					$stm->execute(array(':startdate'=>$postbydate, ':enddate'=>$replybydate, ':itemtype'=>$forumitemtype, ':id'=>$eid));
				}
			}
		}
		if (!empty($gradesToLog)) {
			TeacherAuditLog::addTracking(
				$cid,
				"Clear Attempts",
				null,
				array(
					'grades'=>$gradesToLog
				)
			);
		}

		if (isset($_POST['eatlatepass'])) {
			$n = intval($_POST['latepassn']);
			$tolist = implode(',', array_map('intval', explode(',',$_POST['tolist'])));
			$stm = $DBH->prepare("UPDATE imas_students SET latepass = CASE WHEN latepass>$n THEN latepass-$n ELSE 0 END WHERE userid IN ($tolist) AND courseid=:courseid");
			$stm->execute(array(':courseid'=>$cid));
        }
        
        $DBH->commit();

		if (isset($_POST['sendmsg'])) {
			$_POST['submit'] = "Message";
			$_POST['checked'] = explode(',',$_POST['tolist']);
			require_once "masssend.php";
			exit;
		}
	}
	if (empty($_POST['checked'])) {
		$_POST['checked'] = array();
	}


	$pagetitle = _("Manage Exceptions");
	$placeinhead = "<script type=\"text/javascript\" src=\"$staticroot/javascript/DatePicker.js\"></script>";
	$placeinhead .= '<style type="text/css">
	   fieldset { margin-bottom: 10px;}
	   fieldset legend {font-weight: bold;}
	   span.form { float:none; display: inline-block; width: 140px;}
	   span.formright { float:none; width: auto; display: inline-block;}
	   fieldset.split { float:left; }
	   .optionlist p.list { margin: 7px 0 7px 0; padding: 0 0 0 20px; text-indent: -25px;}
	   </style>';
	$placeinhead .= '<script>
	$(function() {
		$("input[name=forceclear]").on("change", function (e) {
			$("#forceclearwarn").toggle($(this).prop("checked"));
		});
        $("input[name=timelimitextmin]").on("input", function (e) {
            $("input[name=timelimitext]").prop("checked", this.value.match(/^\s*\d+\s*$/) && parseInt(this.value) != 0).trigger("change");
        });
        $("input[name=timelimitext]").on("change", function (e) {
            $("#timelimitinfo").toggle(this.checked);
        });
        $("input[name=attemptextnum]").on("input", function (e) {
            $("input[name=attemptext]").prop("checked", this.value.match(/^\s*\d+\s*$/) && parseInt(this.value) != 0);
        });
        $("#newpenaltytype").on("change", function (e) {
            $("#newpenaltyintervalwrap").toggle(this.value == "increasing");
        });
		$("form").on("submit", function(e) {
			if ($("input[name=forceclear]").prop("checked")) {
				if (!confirm("'._('WARNING! You are about to clear student attempts, deleting their grades. This cannot be undone. Are you SURE you want to do this?').'")) {
					e.preventDefault();
					return false;
				}
			}
			return true;
		});
	})</script>';
	require_once "../header.php";

	$cid = Sanitize::courseId($_GET['cid']);
    echo "<div class=breadcrumb>$breadcrumbbase ";
    if (empty($_COOKIE['fromltimenu'])) {
        echo " <a href=\"course.php?cid=$cid\">".Sanitize::encodeStringForDisplay($coursename)."</a> &gt; ";
    }
    if ($calledfrom=='lu') {
		echo "<a href=\"listusers.php?cid=$cid\">" . _('Roster') . "</a> &gt; " . _('Manage Exceptions') . "</div>\n";
	} else if ($calledfrom=='gb' || $calledfrom == 'isolateassess') {
		echo "<a href=\"gradebook.php?cid=$cid";
		if (isset($_GET['uid'])) {
			echo "&stu=" . Sanitize::onlyInt($_GET['uid']);
		}
        echo "\">" . _('Gradebook') . "</a> &gt; ";
        if ($calledfrom == 'isolateassess') {
            $aid = Sanitize::onlyInt($_GET['aid']);
            echo '<a href="isolateassessgrade.php?cid='.$cid.'&aid='.$aid.'">'._('View Scores').'</a> &gt; ';
	}
        echo " " . _('Manage Exceptions') . "</div>\n";
	}

	echo '<div id="headermassexception" class="pagetitle"><h1>' . _('Manage Exceptions') . '</h1></div>';
	if ($calledfrom=='lu') {
		$formtag = "<form method=post action=\"listusers.php?cid=$cid&massexception=1\" id=\"qform\">\n";
	} else if ($calledfrom=='gb') {
		$formtag = "<form method=post action=\"gradebook.php?cid=$cid&massexception=1";
		if (isset($_GET['uid'])) {
			$formtag .= "&uid=" . Sanitize::onlyInt($_GET['uid']);
		}
		$formtag .= "\" id=\"qform\">\n";
	} else if ($calledfrom == 'isolateassess') {
        $aid = Sanitize::onlyInt($_GET['aid']);
        $formtag = "<form method=post action=\"isolateassessgrade.php?cid=$cid&aid=$aid&massexception=1\" id=\"qform\">\n";
	}

	if (isset($_POST['tolist'])) {
		$_POST['checked'] = explode(',',$_POST['tolist']);
	}
	if (isset($_GET['uid'])) {
		$tolist = intval($_GET['uid']);
		$formtag .= "<input type=hidden name=\"tolist\" value=\"" . Sanitize::onlyInt($_GET['uid']) . "\">\n";
	} else {
		if (empty($_POST['checked'])) {
			echo "<p>" . _('No students selected.') . "</p>";
			if ($calledfrom=='lu') {
				echo "<a href=\"listusers.php?cid=$cid\">" . _('Try Again') . "</a>\n";
			} else if ($calledfrom=='gb') {
				echo "<a href=\"gradebook.php?cid=$cid\">" . _('Try Again') . "</a>\n";
			} else if ($calledfrom == 'isolateassess') {
                $aid = Sanitize::onlyInt($_GET['aid']);
                echo "<a href=\"isolateassessgrade.php?cid=$cid&aid=$aid\">" . _('Try Again') . "</a>\n";
			}
			require_once "../footer.php";
			exit;
		}
		$formtag .= "<input type=hidden name=\"tolist\" value=\"" . Sanitize::encodeStringForDisplay(implode(',',$_POST['checked'])) . "\">\n";
		$tolist = implode(',', array_map('intval', $_POST['checked']));
	}

	$isall = false;
	if (isset($_POST['ca'])) {
		$isall = true;
		$formtag .= "<input type=hidden name=\"ca\" value=\"1\"/>";
	}
    echo $formtag;

	if (isset($_GET['uid']) || count($_POST['checked'])==1) {
		$stm = $DBH->prepare("SELECT iu.LastName,iu.FirstName,istu.section FROM imas_users AS iu JOIN imas_students AS istu ON iu.id=istu.userid WHERE iu.id=:id AND istu.courseid=:courseid");
		$stm->execute(array(':id'=>$tolist, ':courseid'=>$cid));
		$row = $stm->fetch(PDO::FETCH_NUM);
		if ($row === false) {
			echo _("Invalid user");
			exit;
		}
		echo "<h1><span class='pii-full-name'>" . Sanitize::encodeStringForDisplay($row[0]) . ", " . Sanitize::encodeStringForDisplay($row[1]) . '</span>';
		if ($row[2]!='') {
			echo ' <span class="small">(' . sprintf(_('Section: %s'), Sanitize::encodeStringForDisplay($row[2])) . ')</span>';
		}
		echo "</h1>";
	}
	$query = "(SELECT ie.id AS eid,iu.LastName,iu.FirstName,ia.name as itemname,iu.id AS userid,ia.id AS itemid,ie.startdate,ie.enddate,ie.waivereqscore,ie.exceptionpenalty,ie.exceptionpenaltyinterval,ie.exceptionpenaltyscope,ie.timeext,ie.attemptext,ie.islatepass,ie.itemtype,ie.is_lti,ia.tutoredit FROM imas_exceptions AS ie,imas_users AS iu,imas_assessments AS ia ";
	$query .= "WHERE ie.itemtype='A' AND ie.assessmentid=ia.id AND ie.userid=iu.id AND ia.courseid=:courseid AND iu.id IN ($tolist) ) ";
	$query .= "UNION ALL (SELECT ie.id AS eid,iu.LastName,iu.FirstName,i_f.name as itemname,iu.id AS userid,i_f.id AS itemid,ie.startdate,ie.enddate,ie.waivereqscore,ie.exceptionpenalty,ie.exceptionpenaltyinterval,ie.exceptionpenaltyscope,ie.timeext,ie.attemptext,ie.islatepass,ie.itemtype,ie.is_lti,2 AS tutoredit FROM imas_exceptions AS ie,imas_users AS iu,imas_forums AS i_f ";
	$query .= "WHERE (ie.itemtype='F' OR ie.itemtype='P' OR ie.itemtype='R') AND ie.assessmentid=i_f.id AND ie.userid=iu.id AND i_f.courseid=:courseid2 AND iu.id IN ($tolist) )";
	if ($isall) {
		$query .= "ORDER BY itemname,LastName,FirstName";
	} else {
		$query .= "ORDER BY LastName,FirstName,itemname";
	}
	$stm = $DBH->prepare($query);
	$stm->execute(array(':courseid'=>$cid, ':courseid2'=>$cid));
	$existingexceptions = $stm->fetchAll(PDO::FETCH_ASSOC);

	echo '<h2>'._("Existing Exceptions").'</h2>';
	echo '<fieldset><legend>'._("Existing Exceptions").'</legend>';
	if (count($existingexceptions)>0) {
		//echo "<h3>Existing Exceptions</h3>";
		echo _("Select exceptions to clear.") . " ";
		echo _('Check:') . ' <a href="#" onclick="return chkAllNone(\'qform\',\'clears[]\',true)">' . _('All') . '</a> <a href="#" onclick="return chkAllNone(\'qform\',\'clears[]\',false)">' . _('None') . '</a>. ';

		echo '<ul>';
		if ($isall) {
			$lasta = 0;
			foreach ($existingexceptions as $row) {
                if ($istutor && $row['tutoredit'] != 3) { continue; }
				$sdate = tzdate("m/d/y g:i a", $row['startdate']);
				$edate = tzdate("m/d/y g:i a", $row['enddate']);
				if ($lasta!=$row['itemid']) {
					if ($lasta!=0) {
						echo "</ul></li>";
					}
					echo "<li>" . Sanitize::encodeStringForDisplay($row['itemname']) ." <ul>";
					$lasta = $row['itemid'];
				}
				printf('<li><label><input type=checkbox name="clears[]" value="%s" /><span class="pii-full-name">%s, %s</span> ',
					Sanitize::encodeStringForDisplay($row['eid']), Sanitize::encodeStringForDisplay($row['LastName']),
					Sanitize::encodeStringForDisplay($row['FirstName']));
				if ($row['itemtype']=='A') {
					if ($row['startdate'] == $row['enddate']) {
						echo _('(no date override)');
					} else {
						echo Sanitize::encodeStringForDisplay("($sdate - $edate)");
					}
				} else if ($row['itemtype']=='F') {
					echo Sanitize::encodeStringForDisplay(sprintf(_('(PostBy: %s, ReplyBy: %s)'), $sdate, $edate));
				} else if ($row['itemtype']=='P') {
					echo Sanitize::encodeStringForDisplay(sprintf(_('(PostBy: %s)'), $sdate));
				} else if ($row['itemtype']=='R') {
					echo Sanitize::encodeStringForDisplay(sprintf(_('(ReplyBy: %s)'), $edate));
				}
				if (($row['waivereqscore']&1)==1) {
					echo ' <i>('._('waives prereq').')</i>';
                }
				if (($row['waivereqscore']&2)==2) {
					echo ' <i>('._('waives add work cutoff').')</i>';
                }
				if ($row['exceptionpenalty'] !== null) {
					if (!empty($row['exceptionpenaltyinterval'])) {
						$penaltynote = sprintf(_('%d%% late penalty every %d hours'), $row['exceptionpenalty'], $row['exceptionpenaltyinterval']);
					} else {
						$penaltynote = sprintf(_('%d%% late penalty'), $row['exceptionpenalty']);
					}
					if ($row['exceptionpenaltyscope'] === 'exception_only') {
						$penaltynote .= ', '._('exception only');
					}
					echo ' <i>('.$penaltynote.')</i>';
				}
                if ($row['timeext'] != 0) {
                    echo ' <i>('.sprintf(_('%d min time extension'), abs($row['timeext']));
                    if ($row['timeext'] < 0) {
                        echo _(' - used');
                    }
                    echo ')</i>';
                }
                if ($row['attemptext'] > 0) {
                    echo ' <i>('.sprintf(_('%d additional versions'), $row['attemptext']).')</i>';
                }
				if ($row['islatepass']>0) {
					echo ' <i>('._('LatePass').')</i>';
				} else if ($row['is_lti']>0) {
					echo ' <i>('._('Set by LTI').')</i>';
				}
				echo "</label></li>";

			}
			echo "</ul></li>";
		} else {
			$lasts = 0;
			$assessarr = array();
			$notesarr = array();
			foreach ($existingexceptions as $row) {
                if ($istutor && $row['tutoredit'] != 3) { continue; }
				$sdate = tzdate("m/d/y g:i a", $row['startdate']);
				$edate = tzdate("m/d/y g:i a", $row['enddate']);
				if ($lasts!=$row['userid']) {
					if ($lasts!=0) {
						natsort($assessarr);
						foreach ($assessarr as $id=>$val) {
							echo "<li><label><input type=checkbox name=\"clears[]\" value=\"" . Sanitize::onlyInt($id) . "\" />".Sanitize::encodeStringForDisplay($val);
							if ($notesarr[$id]!='') {
								echo ' <em class=small>'.Sanitize::encodeStringForDisplay($notesarr[$id]).'</em>';
							}
							echo "</label></li>";
						}
						echo "</ul></li>";
						$assessarr = array();
					}
					printf("<li><span class='pii-full-name'>%s, %s</span> <ul>",
						Sanitize::encodeStringForDisplay($row['LastName']),
						Sanitize::encodeStringForDisplay($row['FirstName'])
					);
					$lasts = $row['userid'];
				}
				$assessarr[$row['eid']] = "{$row['itemname']} ";
				if ($row['itemtype']=='A') {
					if ($row['startdate'] == $row['enddate']) {
						$assessarr[$row['eid']] .= _('(no date override)');
					} else {
						$assessarr[$row['eid']] .= "($sdate - $edate)";
					}
				} else if ($row['itemtype']=='F') {
					$assessarr[$row['eid']] .= sprintf(_('(PostBy: %s, ReplyBy: %s)'), $sdate, $edate);
				} else if ($row['itemtype']=='P') {
					$assessarr[$row['eid']] .= sprintf(_('(PostBy: %s)'), $sdate);
				} else if ($row['itemtype']=='R') {
					$assessarr[$row['eid']] .= sprintf(_('(ReplyBy: %s)'), $edate);
				}
				$notesarr[$row['eid']] = '';
				if (($row['waivereqscore']&1)==1) {
					$notesarr[$row['eid']] .= ' ('._('waives prereq').')';
                }
				if (($row['waivereqscore']&2)==2) {
					$notesarr[$row['eid']] .= ' ('._('waives add work cutoff').')';
                }
				if ($row['exceptionpenalty'] !== null) {
					if (!empty($row['exceptionpenaltyinterval'])) {
						$penaltynote = sprintf(_('%d%% late penalty every %d hours'), $row['exceptionpenalty'], $row['exceptionpenaltyinterval']);
					} else {
						$penaltynote = sprintf(_('%d%% late penalty'), $row['exceptionpenalty']);
					}
					if ($row['exceptionpenaltyscope'] === 'exception_only') {
						$penaltynote .= ', '._('exception only');
					}
					$notesarr[$row['eid']] .= ' ('.$penaltynote.')';
				}
                if ($row['timeext'] != 0) {
                    $notesarr[$row['eid']] .= ' ('.sprintf(_('%d min time extension'), abs($row['timeext']));
                    if ($row['timeext'] < 0) {
                        $notesarr[$row['eid']] .= _(' - used');
                    }
                    $notesarr[$row['eid']] .= ')';
                }
                if ($row['attemptext'] > 0) {
                    $notesarr[$row['eid']] .= ' ('.sprintf(_('%d additional versions'), $row['attemptext']).')';
                }
				if ($row['islatepass']>0) {
					$notesarr[$row['eid']] .= ' ('._('LatePass').')';
				} else if ($row['is_lti']>0) {
					$notesarr[$row['eid']] .= ' ('._('Set by LTI').')';
				}

			}
			natsort($assessarr);
			foreach ($assessarr as $id=>$val) {
				echo "<li><label><input type=checkbox name=\"clears[]\" value=\"" . Sanitize::onlyInt($id) . "\" />".Sanitize::encodeStringForDisplay($val);
				if ($notesarr[$id]!='') {
					echo ' <em class=small>'.Sanitize::encodeStringForDisplay($notesarr[$id]).'</em>';
				}
				echo "</label></li>";
			}
			echo "</ul></li>";
		}
		echo '</ul>';

		echo "<input type=submit value=\"" . _('Record Changes') . "\" />";
	} else {
		echo "<p>" . _('No exceptions currently exist for the selected students.') . "</p>";
	}
	echo '</fieldset>';
	// section dates that apply to the selected students (informational)
	$stm = $DBH->prepare("SELECT DISTINCT section FROM imas_students WHERE courseid=? AND userid IN ($tolist) AND section IS NOT NULL AND section<>''");
	$stm->execute(array($cid));
	$secnames = $stm->fetchAll(PDO::FETCH_COLUMN, 0);
	if (count($secnames) > 0) {
		$ph = Sanitize::generateQueryPlaceholders($secnames);
		$stm = $DBH->prepare("SELECT se.section,se.itemtype,se.startdate,se.enddate,se.LPcutoff,se.postby,se.replyby,COALESCE(ia.name,i_f.name) AS itemname
			FROM imas_section_exceptions AS se LEFT JOIN imas_assessments AS ia ON se.itemtype='A' AND ia.id=se.itemid
			LEFT JOIN imas_forums AS i_f ON se.itemtype='F' AND i_f.id=se.itemid
			WHERE se.courseid=? AND se.section IN ($ph) ORDER BY se.section,itemname");
		$stm->execute(array_merge(array($cid), $secnames));
		$secrows = $stm->fetchAll(PDO::FETCH_ASSOC);
		if (count($secrows) > 0) {
			$fmtsec = function ($f, $v) {
				if ($f == 'startdate' && $v == 0) { return _('Always'); }
				if (($f == 'enddate' || $f == 'postby' || $f == 'replyby') && $v == 2000000000) { return _('Always'); }
				if (($f == 'postby' || $f == 'replyby') && $v == 0) { return _('Never'); }
				if ($f == 'LPcutoff' && $v == 0) { return _('No limit'); }
				return tzdate("m/d/y g:i a", $v);
			};
			$flabels = array('startdate'=>_('Start'), 'enddate'=>_('End'), 'LPcutoff'=>_('LatePass cutoff'), 'postby'=>_('PostBy'), 'replyby'=>_('ReplyBy'));
			echo '<h2>'._('Section Dates').'</h2><fieldset><legend>'._('Section Dates').'</legend>';
			echo '<p>'._('These dates apply to everyone in the section, and are the starting point for the exceptions above. Edit them from the assessment or forum settings, or with Mass Change Dates.').'</p><ul>';
			foreach ($secrows as $srow) {
				$parts = array();
				foreach ($flabels as $f => $lbl) {
					if ($srow[$f] !== null) { $parts[] = $lbl.': '.$fmtsec($f, $srow[$f]); }
				}
				echo '<li>'.Sanitize::encodeStringForDisplay($srow['itemname']).' ('.Sanitize::encodeStringForDisplay($srow['section']).') ';
				echo '<em class=small>'.Sanitize::encodeStringForDisplay(implode(', ', $parts)).'</em></li>';
			}
			echo '</ul></fieldset>';
		}
	}
    //start new form for new exceptions
    echo '</form>';
    echo str_replace('qform','qform2',$formtag);
	$stm = $DBH->prepare("SELECT latepass FROM imas_students WHERE courseid=:courseid AND userid IN ($tolist)");
	$stm->execute(array(':courseid'=>$cid));
	$row = $stm->fetch(PDO::FETCH_NUM);
	$lpmin = $row[0];
	$lpmax = $row[0];
	while ($row = $stm->fetch(PDO::FETCH_NUM)) {
		if ($row[0]<$lpmin) { $lpmin = $row[0];}
		if ($row[0]>$lpmax) { $lpmax = $row[0];}
	}
	if (count($_POST['checked'])<2) {
		$lpmsg = sprintf(_('This student has %d latepasses.'), $lpmin);
	} else if ($lpmin==$lpmax) {
		$lpmsg = sprintf(_('These students all have %d latepasses.'), $lpmin);
	} else {
		$lpmsg = sprintf(_('These students have %d-%d latepasses.'), $lpmin, $lpmax);
    }
    $forumarr = array();
    if (!isset($tutorid)) {
        $query = "SELECT id,name FROM imas_forums WHERE courseid=:courseid AND ((postby>0 AND postby<2000000000) OR (replyby>0 AND replyby<2000000000))";
        $query .= ' ORDER BY name';
        $stm = $DBH->prepare($query);
        $stm->execute(array(':courseid'=>$cid));
        while ($row = $stm->fetch(PDO::FETCH_NUM)) {
            $forumarr[$row[0]] = $row[1];
        }
    }
    $query = "SELECT id,name,date_by_lti FROM imas_assessments WHERE courseid=:courseid AND avail=1 ";
    if (isset($tutorid)) {
        $query .= "AND tutoredit=3 ";
    }
    $query .= "ORDER BY name";
	$stm = $DBH->prepare($query);
	$stm->execute(array(':courseid'=>$cid));
	$assessarr = array();
	$isDateByLTI = false;
	while ($row = $stm->fetch(PDO::FETCH_NUM)) {
		$assessarr[$row[0]] = $row[1];
		if ($row[2]>0) {
			$isDateByLTI = true;
		}
	}
	if (count($forumarr)>0 && count($assessarr)>0) {
		$fclass = ' class="split"';
	} else {
		$fclass = '';
	}

	//echo "<h3>Make New Exception</h3>";
	echo '<h2>'._("Make New Exception").'</h2>';
	if ($isDateByLTI) {
		echo '<p class="noticetext">' . _('Note: You have opted to allow your LMS to set assessment dates.') . ' ';
		echo _('If you need to give individual students different due dates, you should do so in your LMS, not here, as the date from the LMS will be given priority.') . ' ';
		echo _('Only create a manual exception here if it is for a special purpose, like waiving a prerequisite.') . '</p>';
	}
	echo '<fieldset class="optionlist"><legend>'._("Exception Options").'</legend>';
	echo '<p class="list"><input type="checkbox" name="eatlatepass" id="eatlatepass"> <label for="eatlatepass" id="dl">' . _('Deduct LatePass(es) from each student:') . '</label> <input type="number" min="0" max="999" name="latepassn" size="2" value="1" aria-labelledby="dl"/>. '.Sanitize::encodeStringForDisplay($lpmsg).'</p>';
	echo '<p class="list"><label><input type="checkbox" name="sendmsg"/> ' . _('Send message to these students?') . '</label></p>';
	echo '<p>' . _('For assessments:') . '</p>';
	if ($courseUIver < 2) {
		echo '<p class="list"><label><input type="checkbox" name="forceregen"/> ' . _('Force student to work on new versions of all questions?') . ' ';
		echo _('Students will keep any scores earned, but must work new versions of questions to improve score.') . ' <i>' . _('Do not use with group assessments') . '</i>.</label></p>';
	}
	echo '<p class="list"><label><input type="checkbox" name="forceclear"/> ' . _('Clear students\' attempts?') . ' ';
	echo sprintf(_('Students will %snot%s keep any scores earned, and must rework all problems.'), '<b>', '</b>');
	echo '<span style="display:none" class="noticetext" id="forceclearwarn">';
	echo '<br/>' . _('Warning: this will delete the students\' attempts and grades for these assessments.') . '</span></label>';
	echo '</p>';
	echo '<p class="list"><label><input type="checkbox" name="waivereqscore"/> ' . _('Waive "show based on an another assessment" requirements, if applicable') . '.</label></p>';
	echo '<p class="list"><label><input type="checkbox" name="waiveworkcutoff"/> ' . _('Waive "add work cutoff", if applicable') . '.</label></p>';
    echo '<p class="list"><label><input type="checkbox" name="overridepenalty"/> ' . _('Override default exception/LatePass penalty.') . '</label>  ' . _('Deduct') . '
    	<select name="newpenaltytype" id="newpenaltytype" aria-label="'. _('exception penalty type') .'">
		<option value="fixed">' . _('fixed') . '</option><option value="increasing">' . _('increasing') . '</option>
		</select>
    	<input type="number" min="0" max="100" name="newpenalty" size="3" value="0" aria-label="'. _('exception penalty percent') . '"/>%
    	<span id="newpenaltyintervalwrap" style="display:none">' . _('per') . ' <input type="number" min="0" max="999" name="newpenaltyinterval" size="4" value="24" aria-label="'. _('exception penalty hours per increment').'"/> ' . _('hours') . '</span>
    	' . _('for questions done while in exception.') . '<br/><label><input type="checkbox" name="alsolatepass"/> ' . _('Also apply to questions done in LatePass.') . '</label></p>';
    if ($courseUIver > 1) {
        echo '<p class="list"><label><input type="checkbox" name="timelimitext"/> ' . _('If time limit is active or expired, allow additional time:') . '</label> <label><input type=number min=0 max=99999 size=2 name="timelimitextmin" value="0"> ' . _('additional minutes.') . '</label>
        <span class="small" id="timelimitinfo" style="display:none"><br>' . _('Only applies to the most recent attempt. Be aware that depending on your settings, students may have already been shown the answers.') . '
        <br>' . _('To give more time in advance, do not use this, use a Time Limit Multiplier (in the Roster, click the student\'s name).') . '</span></p>';
        echo '<p class="list"><label><input type="checkbox" name="attemptext" /> ' . _('Allow student additional versions:') . '</label> <label><input type=number min=0 max=999 size=2 name="attemptextnum" value="0"> ' . _('Additional versions') . '</label></p>';
    }
    echo '</fieldset>';


	if (count($assessarr)>0) {
		echo '<fieldset'.$fclass.'><legend>'._("New Assessment Exception").'</legend>';

		$now = time();
		$wk = $now + 7*24*60*60;
		$sdate = tzdate("m/d/Y",$now);
		$edate = tzdate("m/d/Y",$wk);
		$stime = tzdate("g:i a",$now);
		$hr = floor($coursedeftime/60)%12;
		$min = $coursedeftime%60;
		$am = ($coursedeftime<12*60)?'am':'pm';
		$etime = (($hr==0)?12:$hr).':'.(($min<10)?'0':'').$min.' '.$am;
		//$etime = tzdate("g:i a",$wk);
		echo "<span class=form>" . _('Available After:') . "</span><span class=formright>";
		echo "<input type=text size=10 name=sdate value=\"$sdate\" aria-label=\"" . _('available after date') . "\">\n";
		echo "<a href=\"#\" onClick=\"displayDatePicker('sdate', this); return false\"><img src=\"$staticroot/img/cal.svg\" alt=\"" . _('Calendar') . "\"/></A>\n";
		echo _('at') . " <input type=text size=10 name=stime value=\"$stime\" aria-label=\"" . _('available after time') . "\"></span><BR class=form>\n";

		echo "<span class=form>" . _('Available Until:') . "</span><span class=formright><input type=text size=10 name=edate value=\"$edate\" aria-label=\"" . _('available until date') . "\">\n";
		echo "<a href=\"#\" onClick=\"displayDatePicker('edate', this); return false\"><img src=\"$staticroot/img/cal.svg\" alt=\"" . _('Calendar') . "\"/></A>\n";
		echo _('at') . " <input type=text size=10 name=etime value=\"$etime\" aria-label=\"" . _('available until time') . "\"></span><BR class=form>\n";

		echo _("Set Exception for assessments:") . " ";
		echo _('Check:') . ' <a href="#" onclick="return chkAllNone(\'qform2\',\'addexc[]\',true)">' . _('All') . '</a> <a href="#" onclick="return chkAllNone(\'qform2\',\'addexc[]\',false)">' . _('None') . '</a>. ';

		echo '<ul class="nomark">';

		natsort($assessarr);
		foreach ($assessarr as $id=>$val) {
			echo "<li><label><input type=checkbox name=\"addexc[]\" value=\"$id\" ";
			if (isset($_POST['assesschk']) && in_array($id,$_POST['assesschk'])) { echo 'checked="checked" ';}
			echo "/>" . Sanitize::encodeStringForDisplay($val) . "</label></li>";
		}
		echo '</ul>';
		echo "<input type=submit value=\"" . _('Record Changes') . "\" />";
		echo '</fieldset>';
	}

	if (count($forumarr)>0) {
		echo '<fieldset'.$fclass.'><legend>'._("New Forum Exception").'</legend>';

		$now = time();
		$wk = $now + 7*24*60*60;
		$pbdate = tzdate("m/d/Y",$wk);
		$rbdate = tzdate("m/d/Y",$wk);
		$hr = floor($coursedeftime/60)%12;
		$min = $coursedeftime%60;
		$am = ($coursedeftime<12*60)?'am':'pm';
		$pbtime = (($hr==0)?12:$hr).':'.(($min<10)?'0':'').$min.' '.$am;
		$rbtime = $pbtime;
		//$etime = tzdate("g:i a",$wk);
		echo '<span class="form"><label for="forumitemtype">' . _('Exception type') . '</label>:</span><span class="formright"><select name="forumitemtype" id="forumitemtype">';
		echo '<option value="F" checked">' . _('Override Post By and Reply By') . '</option>';
		echo '<option value="P" checked">' . _('Override Post By only') . '</option>';
		echo '<option value="R" checked">' . _('Override Reply By only') . '</option></select></span><br class="form"/>';

		echo "<span class=form>" . _('Post By:') . "</span><span class=formright><input type=text size=10 name=pbdate value=\"$pbdate\" aria-label=\"" . _('post by date') . "\">\n";
		echo "<a href=\"#\" onClick=\"displayDatePicker('pbdate', this); return false\"><img src=\"$staticroot/img/cal.svg\" alt=\"" . _('Calendar') . "\"/></A>\n";
		echo _('at') . " <input type=text size=10 name=pbtime value=\"$pbtime\" aria-label=\"" . _('post by time') . "\"></span><BR class=form>\n";

		echo "<span class=form>" . _('Reply By:') . "</span><span class=formright><input type=text size=10 name=rbdate value=\"$rbdate\" aria-label=\"" . _('reply by date') . "\">\n";
		echo "<a href=\"#\" onClick=\"displayDatePicker('rbdate', this); return false\"><img src=\"$staticroot/img/cal.svg\" alt=\"" . _('Calendar') . "\"/></A>\n";
		echo _('at') . " <input type=text size=10 name=rbtime value=\"$rbtime\" aria-label=\"" . _('reply by time') . "\"></span><BR class=form>\n";



		echo _("Set Exception for forums:") . " ";
		echo _('Check:') . ' <a href="#" onclick="return chkAllNone(\'qform2\',\'addfexc[]\',true)">' . _('All') . '</a> <a href="#" onclick="return chkAllNone(\'qform2\',\'addfexc[]\',false)">' . _('None') . '</a>. ';

		echo '<ul class="nomark">';

		natsort($forumarr);
		foreach ($forumarr as $id=>$val) {
			echo "<li><label><input type=checkbox name=\"addfexc[]\" value=\"$id\" ";
			if (isset($_POST['forumchk']) && in_array($id,$_POST['forumchk'])) { echo 'checked="checked" ';}
			echo "/>" . Sanitize::encodeStringForDisplay($val) . "</label></li>";
		}
		echo '</ul>';
		echo "<input type=submit value=\"" . _('Record Changes') . "\" />";
		echo '</fieldset>';
	}



	if (!isset($_GET['uid']) && count($_POST['checked'])>1) {
		echo '<fieldset><legend>'._("Students Selected").'</legend>';
		//echo "<h3>Students Selected</h3>";
		$stm = $DBH->prepare("SELECT iu.LastName,iu.FirstName FROM imas_users AS iu 
			JOIN imas_students AS istu ON istu.userid=iu.id 
			WHERE iu.id IN ($tolist) AND istu.courseid=?
			ORDER BY LastName,FirstName");
		$stm->execute([$cid]);
		echo "<ul>";
		while ($row = $stm->fetch(PDO::FETCH_NUM)) {
			printf("<li><span class='pii-full-name'>%s, %s</span></li>",
				Sanitize::encodeStringForDisplay($row[0]),
				Sanitize::encodeStringForDisplay($row[1])
			);
		}
		echo '</ul>';
		echo '</fieldset>';
	}
	echo '</form>';
	require_once "../footer.php";
	exit;


?>
