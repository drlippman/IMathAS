<?php
//IMathAS:  Item Analysis (averages)
//(c) 2007 David Lippman
	require_once "../init.php";

	$isteacher = isset($teacherid);
	$istutor = isset($tutorid);
	$cid = Sanitize::courseId($_GET['cid'] ?? 0);
	$aid = Sanitize::onlyInt($_GET['aid'] ?? 0);
	if (!$isteacher && !$istutor) {
		echo "This page not available to students";
		exit;
	}
	require_once "../includes/gbmode.php";
	$gbmode = loadGbMode($cid, false, false);
	if (isset($_GET['stu']) && $_GET['stu']!='') {
		$stu = Sanitize::onlyInt($_GET['stu']);
	} else {
		$stu = 0;
	}
	if (isset($_GET['from'])) {
		$from = $_GET['from'];
	} else {
		$from = 'gb';
	}

	$catfilter = -1;
	if (isset($tutorsection) && $tutorsection!='') {
		$secfilter = $tutorsection;
	} else {
		if (isset($_GET['secfilter'])) {
			$secfilter = $_GET['secfilter'];
			$_SESSION[$cid.'secfilter'] = $secfilter;
		} else if (isset($_SESSION[$cid.'secfilter'])) {
			$secfilter = $_SESSION[$cid.'secfilter'];
		} else {
			$secfilter = -1;
		}
	}
    $showpartdets = isset($_GET['partdetails']);

	//Gbmode : Links NC Dates
	$totonleft = gbmodeGet($gbmode, 'totonleft'); //0 right, 1 left
	$links = gbmodeGet($gbmode, 'links'); //0: view/edit, 1 q breakdown
	$hidenc = gbmodeGet($gbmode, 'hidenc'); //0: show all, 1 stu visible (cntingb not 0), 2 hide all
	$availshow = gbmodeGet($gbmode, 'availshow'); //0: past, 1 past&cur, 2 all, 3 past&attempted, 4 current only

	$stm = $DBH->prepare("SELECT defpoints,name,itemorder,defoutcome,showhints,courseid,tutoredit,submitby,showwork FROM imas_assessments WHERE id=:id");
	$stm->execute(array(':id'=>$aid));
	$row = $stm->fetch(PDO::FETCH_NUM);
	if ($row === false || $row[5] != $cid) {
		echoSimplePage(_('Invalid assessment ID'), _('Error'));
		exit;
	}
    list($defpoints, $aname, $itemorder, $defoutcome, $showhints, $assesscourseid, $tutoredit, $submitby, $showworkdef) = $row;
    $showworkdef = ($showworkdef & 3);
	$showhints = (($showhints&2)==2);
	if ($istutor && $tutoredit==2) {
		require_once "../header.php";
		echo "You not have access to view scores for this assessment";
		require_once "../footer.php";
		exit;
	}

	$pagetitle = "Gradebook";
	$placeinhead = '<script type="text/javascript">';
	$placeinhead .= '$(function() {$("a[href*=\'gradeallq\']").attr("title","'._('Grade this question for all students').'");});';
	$placeinhead .= 'function previewq(qn) {';
	$placeinhead .= "var addr = '$imasroot/course/testquestion2.php?cid=$cid&qsetid='+qn;";
	$placeinhead .= "window.open(addr,'Testing','width=400,height=300,scrollbars=1,resizable=1,status=1,top=20,left='+(screen.width-420));";
	$placeinhead .= "}\n</script>";
	$placeinhead .= '<style type="text/css"> .manualgrade { background: #ff6;} td.pointer:hover {text-decoration: underline;}</style>';
	require_once "../header.php";
    echo "<div class=breadcrumb>$breadcrumbbase ";
    if (empty($_COOKIE['fromltimenu'])) {
        echo " <a href=\"course.php?cid=$cid\">".Sanitize::encodeStringForDisplay($coursename)."</a> &gt; ";
        echo "<a href=\"gradebook.php?stu=0&cid=$cid\">Gradebook</a> &gt; ";
    }
    if ($stu==-1) {
		echo "<a href=\"gradebook.php?stu=$stu&cid=$cid\">Averages</a> &gt; ";
	} else if ($from=='isolate') {
		echo "<a href=\"isolateassessgrade.php?cid=$cid&aid=$aid\">View Scores</a> &gt; ";
	} else if ($from=='gisolate') {
		echo "<a href=\"isolateassessbygroup.php?cid=$cid&aid=$aid\">View Group Scores</a> &gt; ";
	}
	echo "Item Analysis</div>";

	echo '<div class="cpmid"><a href="isolateassessgrade.php?cid='.$cid.'&amp;aid='.$aid.'">View Score List</a> | ';
    if ($showpartdets) {
        echo '<a href="gb-itemanalysis2.php?cid='.$cid.'&amp;aid='.$aid.'&amp;from='.Sanitize::encodeStringForDisplay($from).'">';
        echo _('Hide Part Details') . '</a>';
    } else {
        echo '<a href="gb-itemanalysis2.php?cid='.$cid.'&amp;aid='.$aid.'&amp;from='.Sanitize::encodeStringForDisplay($from).'&amp;partdetails=true">';
        echo _('Show Part Details') . '</a>';
    }

    echo '</div>';

	echo '<div id="headergb-itemanalysis" class="pagetitle"><h1>Item Analysis: ';

	$qtotal = array();
	$qcnt = array();
	$tcnt = array();
	$qincomplete = array();
	$timetaken = array();
	$timeontaskbystu = array();
	$timeontask = array();
	$attempts = array();
	$regens = array();
    $timeontaskperversion = array();
    $partscores = array();
    $parttries = array();
    $partcounts = array();
    $studentsStartedAssessment = 0;
	echo Sanitize::encodeStringForDisplay($aname) . '</h1></div>';


	$itemarr = array();
	$itemnum = array();
	$itemStructure = array();
	$curqnum = 1;
	foreach (explode(',',$itemorder) as $k=>$itel) {
		if (strpos($itel,'~')!==false) {
			$sub = explode('~',$itel);
			if (strpos($sub[0],'|')!==false) {
				$grppts = explode('|', array_shift($sub));
			} else {
				$grppts = array(1);
			}
			$gqids = array();
			foreach ($sub as $j=>$itsub) {
				$itemarr[] = $itsub;
				$itemnum[$itsub] = $curqnum.'-'.($j+1);
				$gqids[] = $itsub;
			}
			$itemStructure[] = array('type'=>'group','qids'=>$gqids,'display_num'=>$curqnum,'grppts'=>$grppts[0]);
			$curqnum += $grppts[0];
		} else {
			$itemarr[] = $itel;
			$itemnum[$itel] = $curqnum;
			$itemStructure[] = array('type'=>'single','qid'=>$itel,'display_num'=>$curqnum);
			$curqnum++;
		}
	}
	$query = "SELECT count(id) FROM imas_students WHERE courseid=:courseid AND locked=0 ";
	if ($secfilter!=-1) {
		$query .= " AND imas_students.section=:section ";
	}
	$stm = $DBH->prepare($query);
	if ($secfilter!=-1) {
		$stm->execute(array(':courseid'=>$cid, ':section'=>$secfilter));
	} else {
		$stm->execute(array(':courseid'=>$cid));
	}
	$totstucnt = $stm->fetchColumn(0);


    $query = "SELECT scoreddata FROM imas_assessment_records AS iar
                JOIN imas_students ON imas_students.userid = iar.userid
              WHERE iar.assessmentid = :assessmentid
                AND imas_students.courseid = :courseid
                AND imas_students.locked = 0";
	if ($secfilter!=-1) {
		$query .= " AND imas_students.section=:section ";
	}
	$stm = $DBH->prepare($query);
	if ($secfilter!=-1) {
		$stm->execute(array(':courseid'=>$cid, ':assessmentid'=>$aid, ':section'=>$secfilter));
	} else {
		$stm->execute(array(':courseid'=>$cid, ':assessmentid'=>$aid));
	}

	while ($row = $stm->fetch(PDO::FETCH_ASSOC)) {
	    $scoredData = json_decode(Sanitize::gzexpand($row['scoreddata']), true);

	    $scoredAssessmentIndex = $scoredData['scored_version'];
	    $scoredAssessment = $scoredData['assess_versions'][$scoredAssessmentIndex];

        $studentsStartedAssessment += 1;

	    foreach ($scoredAssessment['questions'] as $questionIndex => $questionData) {
	        // Get the scored question version.
	        $scoredQuestionIndex = $questionData['scored_version'];
            $scoredQuestion = $questionData['question_versions'][$scoredQuestionIndex];
            // The imas_questions.id for this question.
            $questionId = $scoredQuestion['qid'];

            if (!isset($qincomplete[$questionId])) { $qincomplete[$questionId] = 0; }
            if (!isset($qcnt[$questionId])) { $qcnt[$questionId] = 0; }
            if (!isset($regens[$questionId])) { $regens[$questionId] = 0; }
            if (!isset($qtotal[$questionId])) { $qtotal[$questionId] = 0; }
            if (!isset($attempts[$questionId])) { $attempts[$questionId] = 0; }
            if (!isset($timeontask[$questionId])) { $timeontask[$questionId] = 0; }
            if (!isset($timeontaskperversion[$questionId])) { $timeontaskperversion[$questionId] = 0; }
            if (!isset($partscores[$questionId])) { $partscores[$questionId] = []; }
            if (!isset($parttries[$questionId])) { $parttries[$questionId] = []; }

            // How many times this question was displayed to all students.
            $qcnt[$questionId] += 1;

            if ($showpartdets && isset($scoredQuestion['answeights']) && count($scoredQuestion['answeights']) > 1) {  // multipart
                $partcounts[$questionId] = count($scoredQuestion['answeights']);
                for ($pn=0;$pn<$partcounts[$questionId];$pn++) {
                    if (!isset($partscores[$questionId][$pn])) { $partscores[$questionId][$pn] = []; }
                    if (!isset($parttries[$questionId][$pn])) { $parttries[$questionId][$pn] = []; }

                    if (!empty($scoredQuestion['scoreoverride']) && is_array($scoredQuestion['scoreoverride']) &&
                        isset($scoredQuestion['scoreoverride'][$pn])
                    ) {
                        $partscores[$questionId][$pn][] = $scoredQuestion['scoreoverride'][$pn];
                    } else if (!empty($scoredQuestion['scoreoverride']) && !is_array($scoredQuestion['scoreoverride'])) {
                        $partscores[$questionId][$pn][] = $scoredQuestion['scoreoverride'];
                    } else if (!empty($scoredQuestion['scored_try'][$pn]) && $scoredQuestion['scored_try'][$pn] > -1) {
                        $partscores[$questionId][$pn][] = $scoredQuestion['tries'][$pn][$scoredQuestion['scored_try'][$pn]]['raw'];
                        $parttries[$questionId][$pn][] = count($scoredQuestion['tries'][$pn]);
                    }
                    
                }
            }

            // The number of tries on this question. Use max tries on any part.
            if (!empty($scoredQuestion['scored_try'])) {
                $scoredTries = array_map(function($n) { return ++$n; }, $scoredQuestion['scored_try']);
                // Figure out if any part of the question is incomplete.
                // Skip if a score override is set.  TODO: actually look per-part
                $untried = array_keys($scoredQuestion['scored_try'], -1);
                if (!empty($scoredQuestion['scoreoverride']) && is_array($scoredQuestion['scoreoverride'])) {
                    $overridden = array_keys($scoredQuestion['scoreoverride']);
                    if (count(array_diff($untried, $overridden)) > 0) {
                        $qincomplete[$questionId] += 1;
                        continue;
                    }
                } else if (count($untried) > 0) {
                    $qincomplete[$questionId] += 1;
                    continue;
                }
            } else {
                // not even tried yet
                $qincomplete[$questionId] += 1;
                continue;
            }

            // number of tries on the question version
            $attempts[$questionId] += max($scoredTries);

            // Total number of times this question was RE-generated for all students.
            // Reduce by one to exclude the first generated question.
            $regens[$questionId] += count($questionData['question_versions']) - 1;

            // The rawscore for this question.
            $qtotal[$questionId] += $questionData['rawscore'];

            // Time spent on all versions of this question.
            $timeontask[$questionId] += $questionData['time'];

            // Time spent per version.
            $timeontaskperversion[$questionId] += $questionData['time'] / ($regens[$questionId] + 1);

        }
	}

	$vidcnt = array();
	if (count($qcnt)>0) {
		$qlist = implode(',', array_map('intval', array_keys($qcnt)));
		$query = "SELECT ict.typeid,COUNT(DISTINCT ict.userid) FROM imas_content_track AS ict JOIN imas_students AS ims ON ict.userid=ims.userid WHERE ims.courseid=:courseid AND ict.courseid=:courseid2 AND ict.type='extref' AND ict.typeid IN ($qlist)";
		if ($secfilter!=-1) {
			$query .= " AND ims.section=:section ";
		}
		$query .= " GROUP BY ict.typeid";
		$stm = $DBH->prepare($query);
		if ($secfilter!=-1) {
			$stm->execute(array(':courseid'=>$cid, ':courseid2'=>$cid, ':section'=>$secfilter));
		} else {
			$stm->execute(array(':courseid'=>$cid, ':courseid2'=>$cid));
		}
		while ($row = $stm->fetch(PDO::FETCH_NUM)) {
			$vidcnt[$row[0]]=$row[1];
		}
	}

	$notstarted = $totstucnt - $studentsStartedAssessment;
	$nonstartedper = ($totstucnt>0) ? round(100*$notstarted/$totstucnt,1) : 0;
	if ($notstarted==0) {
		echo '<p>All students have started this assessment. ';
	} else {
		echo "<p><button type=\"button\" class=\"linkbutton\" onclick=\"GB_show('Not Started','gb-itemanalysisdetail2.php?cid=$cid&aid=$aid&type=notstart',500,300);return false;\">$notstarted student".($notstarted>1?'s':'')."</button> ($nonstartedper%) ".($notstarted>1?'have':'has')." not started this assessment.  They are not included in the numbers below. ";
	}
	echo '</p>';
	//echo '<a href="isolateassessgrade.php?cid='.$cid.'&aid='.$aid.'">View Score List</a>.</p>';
	echo "<script type=\"text/javascript\" src=\"$staticroot/javascript/tablesorter.js?v=120326\"></script>\n";
	echo "<table class=gb id=myTable><thead>"; //<tr><td>Name</td>\n";
	echo "<tr><th scope=\"col\"># <span class=\"sr-only\">Question Number</span></th><th scope=\"col\">Question</th><th scope=\"col\">Grade</th>";
	//echo "<th scope=\"col\">Average Score<br/>All</th>";
	echo "<th scope=\"col\" title=\"Average score for all students who attempted this question\">Average Score</th>";
	if ($submitby == 'by_question') {
		echo "<th title=\"Average number of tries and regens (new versions)\" scope=\"col\">Average Tries<br/>(Regens)</th>";
	} else {
		echo "<th title=\"Average number of tries\" scope=\"col\">Average Tries</th>";
	}
	echo "<th scope=\"col\" title=\"Percentage of students who have not started this question yet\">% Incomplete</th>";
	if ($submitby == 'by_question') {
		echo "<th scope=\"col\" title=\"Average time a student worked on this question, and average time per version of this question\">Average time per student<br/> (per version)</th>";
	} else {
		echo "<th scope=\"col\" title=\"Average time a student worked on this question, and average time per attempt on this question\">Average time per student</th>";
	}
	if ($showhints) {
		echo '<th scope="col" title="Percentage of students who clicked on help resources in the question, if available">Clicked on Help</th>';
	}
	echo "<th scope=\"col\">Preview</th></tr></thead>\n";
	echo "<tbody>";
	if (count($qtotal)>0) {
		//$qs = array_keys($qtotal);
		$qslist = array_map('Sanitize::onlyInt',$itemarr);
		$query_placeholders = Sanitize::generateQueryPlaceholders($qslist);
		$query = "SELECT imas_questionset.description,imas_questions.id AS qid,imas_questions.points,imas_questionset.id AS qsid,imas_questions.withdrawn,imas_questionset.qtype,imas_questionset.control,imas_questions.showhints,imas_questionset.extref,imas_questions.showwork,imas_questions.extracredit ";
		$query .= "FROM imas_questionset,imas_questions WHERE imas_questionset.id=imas_questions.questionsetid";
		$query .= " AND imas_questions.id IN ($query_placeholders)";
		$stm = $DBH->prepare($query);
		$stm->execute($qslist);
		$descrips = array();
		$points = array();
		$withdrawn = array();
		$qsetids = array();
		$needmanualgrade = array();
        $showextref = array();
        $showwork = array();
        $extracredit = array();
		while ($row = $stm->fetch(PDO::FETCH_ASSOC)) {
			$descrips[$row['qid']] = $row['description'];
			$points[$row['qid']] = $row['points'];
			$qsetids[$row['qid']] = $row['qsid'];
			$withdrawn[$row['qid']] = $row['withdrawn'];
			if ($row['qtype']=='essay' || $row['qtype']=='file' || 
                ($row['qtype']=='draw' && preg_match('/answerformat.*?freehand/', $row['control']))
            ) {
				$needmanualgrade[$row['qid']] = true;
			} else if ($row['qtype']=='multipart') {
				if (preg_match('/anstypes.*?(essay|file)/', $row['control']) ||
                    (preg_match('/anstypes.*?(draw)/', $row['control']) && preg_match('/answerformat.*?freehand/', $row['control']))
                ) {
					$needmanualgrade[$row['qid']] = true;
				}
			}
			if ($row['extref']!='' && (($row['showhints']&2)==2 || ($row['showhints']==-1 && $showhints))) {
				$showextref[$row['qid']] = true;
			} else {
				$showextref[$row['qid']] = false;
            }
            $showwork[$row['qid']] = (($row['showwork'] == -1 && $showworkdef > 0) || $row['showwork'] > 0);
            $extracredit[$row['qid']] = $row['extracredit'];
		}

		$avgscore = array();
		$qs = array();

		/* helper: render a single question row (updates $rowcnt) */
		function renderQuestionRow($qid) {
			global $points,$defpoints,$qcnt,$qincomplete,$qtotal,$attempts,$regens,$timeontask,$timeontaskperversion;
			global $partscores,$parttries,$partcounts,$descrips,$withdrawn,$itemnum,$qsetids,$needmanualgrade,$showwork,$extracredit;
			global $showhints,$vidcnt,$showextref,$submitby,$stu,$cid,$aid,$rowcnt,$avgscore,$qs,$showpartdets;

			if ($rowcnt%2!=0) {echo "<tr class=even>"; } else {echo "<tr class=odd>";}
			$pts = $points[$qid];
			if ($pts==9999) {
				$pts = $defpoints;
			}
			if (isset($qcnt[$qid]) && $qcnt[$qid]>0) {
				$avg = $qtotal[$qid]/$qcnt[$qid];
				if ($qcnt[$qid] - $qincomplete[$qid]>0) {
					$avg2 = $qtotal[$qid]/($qcnt[$qid] - $qincomplete[$qid]); //avg adjusted for not attempted
				} else {
					$avg2 = 0;
				}
				// push scores for catscores
				$avgscore[] = round($avg*$pts,2);
				$qs[] = $qid;

				if ($pts>0) {
					$pc = round(100*$avg);
					$pc2 = round(100*$avg2);
				} else {
					$pc = 'N/A';
					$pc2 = 'N/A';
				}
				$pi = round(100*$qincomplete[$qid]/$qcnt[$qid],1);
				if ($qcnt[$qid] - $qincomplete[$qid]>0) {
					$avgatt = round($attempts[$qid]/($qcnt[$qid] - $qincomplete[$qid]),2);
					$avgreg = round($regens[$qid]/($qcnt[$qid] - $qincomplete[$qid]),2);
					$avgtot = round($timeontask[$qid]/($qcnt[$qid] - $qincomplete[$qid]),2);
					$avgtota = round($timeontaskperversion[$qid]/($qcnt[$qid] - $qincomplete[$qid]),2);
					if ($avgtot==0) {
						$avgtot = 'N/A';
					} else {
						$avgtot = round($avgtot/60,2) . ' min';
					}
					if ($avgtota==0) {
						$avgtota = 'N/A';
					} else {
						$avgtota = round($avgtota/60,2) . ' min';
					}
				} else {
					$avgatt = 0;
					$avgreg = 0;
					$avgtot = 0;
					$avgtota = 0;
				}
			} else {
				$avg = "NA";
				$avg2 = "NA";
				$avgatt = "NA";
				$avgreg = "NA";
				$avgtot = "NA";
				$avgtota = "NA";
				$pc = 0; $pc2 = 0; $pi = "NA";
			}

			echo '<td title="'._('Question ID').' '. Sanitize::onlyInt($qsetids[$qid]) . '">'; 
			echo Sanitize::encodeStringForDisplay($itemnum[$qid]) . "</td><td>";
			if ($withdrawn[$qid]==1) {
				echo '<span class="noticetext">Withdrawn</span> ';
			}
			echo Sanitize::encodeStringForDisplay($descrips[$qid]);
			echo "</td>";
			echo "<td><a href=\"gradeallq2.php?stu=" . Sanitize::encodeUrlParam($stu) . "&cid=$cid&asid=average&aid=" . Sanitize::onlyInt($aid) . "&qid=" . Sanitize::onlyInt($qid) . "\" ";
			if (isset($needmanualgrade[$qid])) {
				echo 'class="manualgrade" ';
			}
			echo ">Grade</a>";
			if ($showwork[$qid]) {
				echo ' <span title="' . _('Has Show Work enabled') . '" aria-label="' . _('Has Show Work enabled') . '">' .
				  '<svg viewBox="0 0 24 24" width="14" height="14" stroke="black" stroke-width="2" fill="none" stroke-linecap="round" stroke-linejoin="round"></path><path d="M16.5 3.5a2.121 2.121 0 0 1 3 3L7 19l-4 1 1-4L16.5 3.5z"></path></svg></span>';
			}
			echo "</td>";
			echo sprintf("<td class=\"c\"><button type=\"button\" class=\"linkbutton\" aria-haspopup=\"dialog\" onclick=\"GB_show('Low Scores','gb-itemanalysisdetail2.php?cid=%s&aid=%d&qid=%d&type=score',500,500);return false;\"><b>%.0f%%</b></button>",
				$cid, Sanitize::onlyInt($aid), Sanitize::onlyInt($qid), $pc2);
			if ($extracredit[$qid] == 1) {
				echo ' <span data-tip="' . _('Extra Credit') . '">' . _('EC') . '</span>';
			}
			echo '</td>';
			if ($submitby == 'by_question') {
				echo sprintf("<td class=\"c\"><button type=\"button\" class=\"linkbutton\" aria-haspopup=\"dialog\" onclick=\"GB_show('Most Attempts and Regens','gb-itemanalysisdetail2.php?cid=%s&aid=%d&qid=%d&type=attr',500,500);return false;\">%s (%s)</button></td>",
				$cid, Sanitize::onlyInt($aid), Sanitize::onlyInt($qid), Sanitize::encodeStringForDisplay($avgatt), Sanitize::encodeStringForDisplay($avgreg));
			} else {
				echo sprintf("<td class=\"c\"><button type=\"button\" class=\"linkbutton\" aria-haspopup=\"dialog\" onclick=\"GB_show('Most Attempts','gb-itemanalysisdetail2.php?cid=%s&aid=%d&qid=%d&type=att',500,500);return false;\">%s</button></td>",
				$cid, Sanitize::onlyInt($aid), Sanitize::onlyInt($qid), Sanitize::encodeStringForDisplay($avgatt));
			}
			echo sprintf("<td class=\"c\"><button type=\"button\" class=\"linkbutton\" aria-haspopup=\"dialog\" onclick=\"GB_show('Incomplete','gb-itemanalysisdetail2.php?cid=%s&aid=%d&qid=%d&type=incomp',500,500);return false;\">%s%%</button></td>",
				$cid, Sanitize::onlyInt($aid), Sanitize::onlyInt($qid), Sanitize::encodeStringForDisplay($pi));
			if ($submitby == 'by_question') {
				echo sprintf("<td class=\"c\"><button type=\"button\" class=\"linkbutton\" aria-haspopup=\"dialog\" onclick=\"GB_show('Most Time','gb-itemanalysisdetail2.php?cid=%s&aid=%d&qid=%d&type=time',500,500);return false;\">%s (%s)</button></td>",
				$cid, Sanitize::onlyInt($aid), Sanitize::onlyInt($qid), Sanitize::encodeStringForDisplay($avgtot), Sanitize::encodeStringForDisplay($avgtota));
			} else {
				echo sprintf("<td class=\"c\"><button type=\"button\" class=\"linkbutton\" aria-haspopup=\"dialog\" onclick=\"GB_show('Most Time','gb-itemanalysisdetail2.php?cid=%s&aid=%d&qid=%d&type=time',500,500);return false;\">%s</button></td>",
				$cid, Sanitize::onlyInt($aid), Sanitize::onlyInt($qid), Sanitize::encodeStringForDisplay($avgtot));
			}
			if ($showhints) {
				if ($showextref[$qid] && isset($qcnt[$qid]) && $qcnt[$qid]!=$qincomplete[$qid]) {
					echo sprintf("<td class=\"c\"><button type=\"button\" class=\"linkbutton\" aria-haspopup=\"dialog\" onclick=\"GB_show('Got Help','gb-itemanalysisdetail2.php?cid=%s&aid=%d&qid=%d&type=help',500,500);return false;\">%.0f%%</button></td>",
						$cid, Sanitize::onlyInt($aid), Sanitize::onlyInt($qid), round(100*($vidcnt[$qid] ?? 0)/($qcnt[$qid] - $qincomplete[$qid])));
				} else {
					echo '<td class="c">N/A</td>';
				}
			}
			echo sprintf("<td><input type=button value=\"Preview\" onClick=\"previewq(%d)\"/></td>\n", Sanitize::onlyInt($qsetids[$qid]));

			echo "</tr>\n";
			$rowcnt++;

			if ($showpartdets && isset($partcounts[$qid])) {
				for ($pn=0;$pn<$partcounts[$qid];$pn++) {
					if ($rowcnt%2!=0) {echo "<tr class=even>"; } else {echo "<tr class=odd>";}
					echo '<td></td>';
					echo '<td>' . _('Part').' '.($pn+1).'</td>';
					echo '<td></td>';
					echo '<td class=c>';
					if (!empty($partscores[$qid][$pn])) {
						echo round(100*array_sum($partscores[$qid][$pn])/count($partscores[$qid][$pn])) . '%';
					} else {
						echo '0%';
					}
					echo '</td>';
					echo '<td>';
					if (!empty($parttries[$qid][$pn])) {
						echo round(array_sum($parttries[$qid][$pn])/count($parttries[$qid][$pn]), 1);
					}
					echo '</td>';
					echo '<td class=c>';
					$cntpartscores = isset($partscores[$qid][$pn]) ? count($partscores[$qid][$pn]) : 0;
					echo round(100*($qcnt[$qid] - $cntpartscores)/($qcnt[$qid])).'%';
					echo '</td>';
					echo '<td colspan=3></td>';
					echo '</tr>';
					$rowcnt++;
				}
			}
		}

		$rowcnt = 1;
		foreach ($itemStructure as $entry) {
			if ($entry['type'] == 'group') {
				// compute group aggregates
				$group_qids = $entry['qids'];
				$group_percent_sum = 0; // sum of per-attempt percents (as fraction, not %)
				$group_effectiveCount_sum = 0; // number of completed attempts included in percent calc
				$groupAttemptTotal = 0;
				$groupRegensTotal = 0;
				$groupTimeTotal = 0;
				$groupTimePerVersionTotal = 0;
				$groupVidCntTotal = 0;
				$group_qcnt_sum = 0;
				$group_qincomplete_sum = 0;
				$groupShowextref = false;

				foreach ($group_qids as $gqid) {
					$pts = $points[$gqid];
					if ($pts==9999) $pts = $defpoints;

					$qcnt_g = $qcnt[$gqid] ?? 0;
					$qincomplete_g = $qincomplete[$gqid] ?? 0;
					$effective = max(0, $qcnt_g - $qincomplete_g);

					// include this question's completed attempts only if it has positive points
					if ($effective > 0 && $pts > 0) {
						// sum of per-attempt fractions (rawscore fractions already normalized to [0..1])
						$group_percent_sum += ($qtotal[$gqid] ?? 0);
						$groupAttemptTotal += $attempts[$gqid] ?? 0;
						$groupRegensTotal += $regens[$gqid] ?? 0;
						$groupTimeTotal += $timeontask[$gqid] ?? 0;
						$groupTimePerVersionTotal += $timeontaskperversion[$gqid] ?? 0;
						$groupVidCntTotal += ($vidcnt[$gqid] ?? 0);
						$groupShowextref |= $showextref[$gqid];
						$group_effectiveCount_sum += $effective;
					} else {
						// if pts<=0, skip percent/attempt/time/regens aggregation entirely (can't compute valid percent)
						// (do not add to percent_sum or effectiveCount_sum)
					}
					$group_qcnt_sum += $qcnt_g;
					$group_qincomplete_sum += $qincomplete_g;
				}

				if ($group_effectiveCount_sum > 0) {
					// average percent across all completed question-attempts in the group
					$groupAvgFraction = $group_percent_sum / $group_effectiveCount_sum;
					$groupAvgPercent = round(100*$groupAvgFraction);
					$groupAvgAtt = round($groupAttemptTotal / $group_effectiveCount_sum, 2);
					$groupAvgReg = round($groupRegensTotal / $group_effectiveCount_sum, 2);
					$groupAvgTime = $groupTimeTotal / $group_effectiveCount_sum;
					$groupAvgTimePerVer = $groupTimePerVersionTotal / $group_effectiveCount_sum;
					$groupAvgTimeDisplay = $groupAvgTime == 0 ? 'N/A' : round($groupAvgTime/60, 2) . ' min';
					$groupAvgTimePerVerDisplay = $groupAvgTimePerVer == 0 ? 'N/A' : round($groupAvgTimePerVer/60, 2) . ' min';
					$groupPi = $group_qcnt_sum > 0 ? round(100*$group_qincomplete_sum/$group_qcnt_sum, 1) : 'NA';
					$groupHelp = $group_effectiveCount_sum > 0 ? round(100*$groupVidCntTotal/$group_effectiveCount_sum) : 'N/A';
				} else {
					$groupAvgPercent = 'N/A';
					$groupAvgAtt = 'N/A';
					$groupAvgReg = 'N/A';
					$groupAvgTimeDisplay = 'N/A';
					$groupAvgTimePerVerDisplay = 'N/A';
					$groupPi = 'N/A';
					$groupHelp = 'N/A';
				}

				// print group row
				if ($rowcnt%2!=0) { echo "<tr class=even>"; } else { echo "<tr class=odd>"; }
				$rowcnt++;
				echo '<td>' . Sanitize::encodeStringForDisplay($entry['display_num']) . '</td>';
				echo '<td><em>' . _('Group average') . '</em></td>';
				echo '<td></td>';
				if (is_numeric($groupAvgPercent)) {
					echo "<td class=\"c\"><b>".Sanitize::encodeStringForDisplay($groupAvgPercent)."%</b></td>";
				} else {
					echo "<td class=\"c\">N/A</td>";
				}
				if (is_numeric($groupAvgAtt)) {
					echo "<td class=\"c\">".Sanitize::encodeStringForDisplay($groupAvgAtt).($groupAvgReg !== 'N/A' ? " ($groupAvgReg)" : "")."</td>";
				} else {
					echo "<td class=\"c\">N/A</td>";
				}
				echo "<td class=\"c\">".Sanitize::encodeStringForDisplay($groupPi)."%</td>";
				echo "<td class=\"c\">".Sanitize::encodeStringForDisplay($groupAvgTimeDisplay);
				if ($groupAvgTimePerVerDisplay !== 'N/A') echo " (".Sanitize::encodeStringForDisplay($groupAvgTimePerVerDisplay).")";
				echo "</td>";
				if ($showhints) {
					if ($groupShowextref && is_numeric($groupHelp)) {
						echo '<td class="c">'.Sanitize::encodeStringForDisplay($groupHelp).'%' . '</td>';
					} else {
						echo '<td class="c">N/A</td>';
					}
				}
				echo '<td></td>';
				// print individual questions in the group
				foreach ($entry['qids'] as $gqid) {
					renderQuestionRow($gqid);
				}
			} else {
				renderQuestionRow($entry['qid']);
			}
		}
		echo "<script type=\"text/javascript\">\n";
		echo "initSortTable('myTable',Array('N','S',false,'N','N','N','N','N',false),true);\n";
		echo "</script>\n";
		
	} else {
		echo '</tbody></table>';
	}

    echo '<p>Items with grade link <span class="manualgrade">highlighted</span> require manual grading. ';
    echo 'Those marked with <span title="' . _('Show Work') . '" aria-label="' . _('Show Work') . '">' .
        '<svg viewBox="0 0 24 24" width="14" height="14" stroke="black" stroke-width="2" fill="none" stroke-linecap="round" stroke-linejoin="round"></path><path d="M16.5 3.5a2.121 2.121 0 0 1 3 3L7 19l-4 1 1-4L16.5 3.5z"></path></svg></span>' . 
        ' have Show Work enabled.<br>';
	echo "Note: Average Score, Tries, Regens, and Times only counts those who completed the problem.<br/>";
	echo 'Average Score is based on raw score, before any penalties are applied.<br/>';
	echo 'All averages only include those who have started the assessment.</p>';
	if ($submitby == 'by_assessment') {
		echo '<p>Note: Average time only includes time on the scored assessment attempt.</p>';
	}
	$stm = $DBH->prepare("SELECT COUNT(id) from imas_questions WHERE assessmentid=:assessmentid AND category<>'0'");
	$stm->execute(array(':assessmentid'=>$aid));
	if ($stm->fetchColumn(0)>0 && !empty($qs) && !empty($avgscore)) {
		require_once "../assessment/catscores.php";
		catscores($qs,$avgscore,$defpoints,$defoutcome,$cid);
	}
	if ($isteacher) {
		echo '<div class="cpmid">Experimental:<br/>';
		echo "<a href=\"gb-itemresults2.php?cid=$cid&amp;aid=$aid\">Summary of assessment results</a> (only meaningful for non-randomized questions)<br/>";

		echo "<a href=\"gb-aidexport2.php?cid=$cid&amp;aid=$aid\">Export student answer details</a></div>";
	}
	require_once "../footer.php";

function getpts($sc) {
	if (strpos($sc,'~')===false) {
		if ($sc>0) {
			return $sc;
		} else {
			return 0;
		}
	} else {
		$sc = explode('~',$sc);
		$tot = 0;
		foreach ($sc as $s) {
			if ($s>0) {
				$tot+=$s;
			}
		}
		return round($tot,1);
	}
}

?>
