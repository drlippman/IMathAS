<?php
//IMathAS:  Grade all of one question for an assessment, assess2 version
//(c) 2019 David Lippman

// Score boxes: ud-userid-qn-pn
// Feedbacks: fb-qn-userid

// TODO: rework one-stu-at-a-time to use userid as selector

	// Peek at $CFG before deciding the CSRF scope below - config.php is
	// idempotently required again by init.php right after (same resolved
	// path, so require_once dedupes it).
	require_once '../includes/sanitize.php';
	require_once "../config.php";
	$sandboxDomain = rtrim($CFG['sandbox-domain'] ?? '', '/');
	$sandboxHostPort = preg_replace('#^https?://#i', '', $sandboxDomain);
	// See $CFG['gradeallq2-sandboxed']'s comment in config.php - both the
	// flag and the domain are required for sandboxing to activate.
	$gradeallq2Sandboxed = !empty($CFG['gradeallq2-sandboxed']) && $sandboxDomain !== '';
	// Whether *this specific request* is arriving on the configured sandbox
	// host - unlike assess2's index.php/gbviewassess.php (separate conduit
	// files that are *always* real-token endpoints), this same file
	// (gradeallq2.php) is hit both for the sandboxed, tokenless render *and*
	// for the conduit's own real, tokened ?update=true save calls (which
	// land on the main domain) - so the token decision has to be made
	// per-request, not from the global flag alone.
	$onSandboxHost = $gradeallq2Sandboxed && isset($_SERVER['HTTP_HOST']) &&
		strcasecmp($_SERVER['HTTP_HOST'], $sandboxHostPort) === 0;
	if ($onSandboxHost) {
		// This instance renders untrusted, instructor-authored question
		// content, so it never gets a real token - the ?update=true handling
		// below is also structurally skipped for this instance (see
		// $onSandboxHost check there), regardless of what a forged request
		// might send. Real saves go through gradeallq2_conduit.php on the
		// *main* site instead. See javascript/general.js's sandboxAjax.
		$init_skip_csrfp = true;
	} else {
		$init_csrfp_scope = 'question';
	}
	require_once "../init.php";
	if ($gradeallq2Sandboxed && !$onSandboxHost) {
		require_once "../includes/sandboxdomainredirect.php";
	}
	require_once "../assess2/AssessInfo.php";
	require_once "../assess2/AssessRecord.php";

	$isteacher = isset($teacherid);
	$istutor = isset($tutorid);
	if (!$isteacher && !$istutor) {
		require_once "../header.php";
		echo "You need to log in as a teacher or tutor to access this page";
		require_once "../footer.php";
		exit;
	}

	$cid = Sanitize::courseId($_GET['cid']);
	$stu = $_GET['stu'];
	if (isset($_GET['gbmode']) && $_GET['gbmode']!='') {
	$gbmode = $_GET['gbmode'];
	} else if (isset($_SESSION[$cid.'gbmode'])) {
		$gbmode =  $_SESSION[$cid.'gbmode'];
	} else {
		$stm = $DBH->prepare("SELECT defgbmode FROM imas_gbscheme WHERE courseid=:courseid");
		$stm->execute(array(':courseid'=>$cid));
		$gbmode = $stm->fetchColumn(0);
	}
	$hidelocked = ((floor($gbmode/100)%10&2)); //0: show locked, 1: hide locked
	$aid = Sanitize::onlyInt($_GET['aid']);
	$qid = Sanitize::onlyInt($_GET['qid']);
	if (isset($_GET['ver'])) {
		$ver = $_GET['ver'];
	} else {
		$ver = 'scored';
	}
	if (isset($_GET['page'])) {
		$page = intval($_GET['page']);
	} else {
		$page = -1;
	}
	if (isset($tutorsection) && $tutorsection!='') {
		$secfilter = $tutorsection;
	} else if (isset($_GET['secfilter'])) {
		$secfilter = $_GET['secfilter'];
		$_SESSION[$cid.'secfilter'] = $secfilter;
	} else if (isset($_SESSION[$cid.'secfilter'])) {
		$secfilter = $_SESSION[$cid.'secfilter'];
	} else {
		$secfilter = -1;
	}
    $userprefUseMQ = (!isset($_SESSION['userprefs']['useeqed']) ||
        $_SESSION['userprefs']['useeqed'] == 1);

	$stm = $DBH->prepare("SELECT name,defpoints,isgroup,groupsetid,deffeedbacktext,courseid,tutoredit,submitby,ver,itemorder,scoresingb FROM imas_assessments WHERE id=:id");
	$stm->execute(array(':id'=>$aid));
	list($aname,$defpoints,$isgroup,$groupsetid,$deffbtext,$assesscourseid,$tutoredit,$submitby,$aver,$itemorder,$scoresingb) = $stm->fetch(PDO::FETCH_NUM);
	if ($assesscourseid != $cid) {
		echo "Invalid assessment ID";
		exit;
	}
	if ($aver==1) {
		echo "Wrong page - use gradeallq.php for older assessments";
		exit;
	}
	if ($istutor && $tutoredit==2) {
		require_once "../header.php";
		echo "You not have access to view scores for this assessment";
		require_once "../footer.php";
		exit;
	} else if ($isteacher || ($istutor && ($tutoredit&1)==1)) {
		$canedit = 1;
	} else {
		$canedit = 0;
	}
    $itemorder = explode(',',$itemorder);
    $prevqid = -1; $nextqid = -2;
    $curcnt = 1;
    foreach ($itemorder as $i=>$item) {
        $sub = explode('~',$item);
        if (count($sub)>1) {
            $subdets = explode('|', $sub[0]);
            if (count($subdets)>1) {
                array_shift($sub);
            }
        }
        foreach ($sub as $k=>$subitem) {
            if ($subitem == $qid) {
                if (count($sub)==1) {
                    $curqloc = $curcnt;
                } else {
                    $curqloc = $curcnt.'-'.($k+1);
                }
                $nextqid = -1;
            } else if ($nextqid == -1) {
                $nextqid = $subitem;
                break 2;
            } else {
                $prevqid = $subitem;
            }
        }
        if (count($sub)==1 || count($subdets)==1) {
            $curcnt++;
        } else {
            $curcnt+=$subdets[0];
        }
    }

	// Load new assess info class
	$assess_info = new AssessInfo($DBH, $aid, $cid, false);
	$assess_info->loadQuestionSettings($qid, true, false);
	$ptsposs = $assess_info->getQuestionSetting($qid, 'points_possible');

	if (isset($_GET['update']) && $canedit && !$onSandboxHost) {
		// allscores and allfeedbacks are indexed by userid
		$allscores = array();
		$allfeedbacks = array();
		$grpscores = array();
		$grpfeedbacks = array();
		$locs = array();
		foreach ($_POST as $k=>$v) {
			if (strpos($k,'-')!==false) {
				$kp = explode('-',$k);
				if ($kp[0]=='ud') {
					//ud-userid-ver-qn-pn
					$orig = $_POST['os-'.$kp[1].'-'.$kp[2].'-'.$kp[3].'-'.$kp[4]];
					if ($v != $orig) {
						if ($v=='N/A') {
							$allscores[$kp[1]][$kp[2].'-'.$kp[3]][$kp[4]] = -1;
						} else {
							$allscores[$kp[1]][$kp[2].'-'.$kp[3]][$kp[4]] = floatval($v);
						}
					}
				} else if ($kp[0]=='fb') {
					//fb-ver-qn-userid
					if ($v=='' || $v=='<p></p>') {
						$v = '';
					}
					$allfeedbacks[$kp[3]][$kp[1].'-'.$kp[2]] = $v;
				}
			}
		}

		if (isset($_POST['onepergroup']) && $_POST['onepergroup']==1) {
			foreach ($_POST['groupuid'] as $grp=>$uid) {
				if (isset($allscores[$uid])) {  // may not be set if score didn't change
					$grpscores[$grp] = $allscores[$uid];
				}
				$grpfeedbacks[$grp] = $allfeedbacks[$uid];
			}
			$onepergroup = true;
		} else {
			$onepergroup = false;
		}
		$DBH->beginTransaction();
		$query = "SELECT imas_users.LastName,imas_users.FirstName,imas_assessment_records.* FROM imas_users,imas_assessment_records ";
		$query .= "WHERE imas_assessment_records.userid=imas_users.id AND imas_assessment_records.assessmentid=:assessmentid ";
		if ($page != -1 && !$onepergroup && isset($_POST['userid'])) {
			$query .= " AND imas_users.id=:userid ";
		}
        $query .= "ORDER BY imas_users.LastName,imas_users.FirstName FOR UPDATE";

		$stm = $DBH->prepare($query);
		if ($page != -1 && !$onepergroup && isset($_POST['userid'])) {
			$stm->execute(array(':assessmentid'=>$aid, ':userid'=>$_POST['userid']));
		} else {
			$stm->execute(array(':assessmentid'=>$aid));
		}
		$cnt = 0;
		$updatedata = array();
		$changesToLog = array();

		while($line=$stm->fetch(PDO::FETCH_ASSOC)) {

			$GLOBALS['assessver'] = $line['ver'];

			if ((!$onepergroup && (isset($allscores[$line['userid']]) || isset($allfeedbacks[$line['userid']]))) ||
				($onepergroup && (isset($grpscores[$line['agroupid']]) || isset($grpfeedbacks[$line['agroupid']])))
			) {
				$assess_record = new AssessRecord($DBH, $assess_info, false);
				$assess_record->setRecord($line);

				// AssessRecord functions expect score scores in form 'scored-qn-pn',
				// and feedbacks in form 'scored-qn'
				$scoresToSet = array();
				$feedbackToSet = array();
				$allQns = array();
				if ($onepergroup) {
					if ($line['agroupid']==0) { continue;}
					if (isset($grpscores[$line['agroupid']])) {
						foreach ($grpscores[$line['agroupid']] as $loc=>$sv) {
							$allQns[] = $loc;
							foreach($sv as $pn=>$spv) {
								$scoresToSet[$loc.'-'.$pn] = $spv;
							}
						}
					}
					if (isset($grpfeedbacks[$line['agroupid']])) {
						foreach ($grpfeedbacks[$line['agroupid']] as $loc=>$sv) {
							$allQns[] = $loc;
							$feedbackToSet[$loc] = $sv;
						}
					}
				} else {
					if (isset($allscores[$line['userid']])) {
						foreach ($allscores[$line['userid']] as $loc=>$sv) {
							$allQns[] = $loc;
							foreach($sv as $pn=>$spv) {
								$scoresToSet[$loc.'-'.$pn] = $spv;
							}
						}
					}
					if (isset($allfeedbacks[$line['userid']])) {
						foreach ($allfeedbacks[$line['userid']] as $loc=>$sv) {
							$allQns[] = $loc;
							$feedbackToSet[$loc] = $sv;
						}
					}
				}

				$adjustedScores = $assess_record->convertGbScoreOverrides($scoresToSet, $ptsposs);
				$adjustedFeedbacks = $assess_record->convertGbFeedbacks($feedbackToSet);
				$changes = $assess_record->setGbScoreOverrides($adjustedScores);
				$assess_record->setGbFeedbacks($adjustedFeedbacks);
				$manuallastchange = null;
				if (!empty($_POST['domanualrelease'])) {
					if ($assess_record->setManuallyReleased(true)) {
						$changes['manually_released'] = 1;
						$manuallastchange = $assess_record->getLastChange();
					}
				}

				if (count($adjustedScores) > 0 ||
					count($adjustedFeedbacks) > 0 ||
					!empty($changes['manually_released'])
				) {
					$assess_record->saveRecord();
				}

				if (!empty($changes)) {
					$changesToLog[$line['userid']] = $changes;
				}

				// Normally it'd only make sense to update LTI scores that changed. But
				// this is a common trick to force score resends, so until another way
				// is added, this is removed:  count($adjustedScores) > 0 &&
				if (strlen($line['lti_sourcedid'])>1) {
					//update LTI score
					require_once "../includes/ltioutcomes.php";
					$gbscore = $assess_record->getGbScore();
					calcandupdateLTIgrade($line['lti_sourcedid'],$aid,$line['userid'],$gbscore['gbscore'],true, -1, !empty($changes['manually_released']), $manuallastchange);
				}
			}
		}

		if (count($changesToLog)>0) {
			TeacherAuditLog::addTracking(
				$cid,
				"Change Grades",
				$aid,
				array(
					'qid'=>$qid,
					'changes'=>$changesToLog
				)
			);
		}
		$DBH->commit();

		// jQuery sends this header by default on same-origin requests -
		// reliable signal that this came from the conduit's ajax call
		// (initGradeallqFormBridge() in gb-scoretools.js), not a native
		// browser form submit. Matters because a native submit needs a real
		// HTTP redirect (the browser follows it itself, no CORS involved),
		// but the conduit's ajax call must NOT get one: it always lands on
		// *this* (main) domain, and following it here would mean the XHR
		// itself has to follow gradeallq2.php's own subsequent self-redirect
		// back to the sandbox domain - a same-origin-XHR-follows-into-
		// cross-origin scenario that CORS blocks. Instead, hand the ajax
		// caller the target URL as plain response data and let it navigate
		// the real (visible, top-level) page there itself - see
		// navigateOnSuccess in javascript/sandboxapiconduit.js.
		$isAjaxCall = (($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'XMLHttpRequest');
		if (isset($_GET['quick'])) {
			echo "saved";
		} else if ($page == -1 || isset($_POST['islaststu'])) {
            if ($page == -1 && !empty($_POST['prevqid'])) {
                $redirectUrl = $GLOBALS['basesiteurl'] . "/course/gradeallq2.php?"
                    . Sanitize::generateQueryStringFromMap(array('stu' => $stu, 'cid' => $cid, 'aid' => $aid,
                    'qid' => intval($_POST['prevqid']), 'r' => Sanitize::randomQueryStringParam(),));
            } else if ($page == -1 && !empty($_POST['nextqid'])) {
                $redirectUrl = $GLOBALS['basesiteurl'] . "/course/gradeallq2.php?"
                    . Sanitize::generateQueryStringFromMap(array('stu' => $stu, 'cid' => $cid, 'aid' => $aid,
                    'qid' => intval($_POST['nextqid']), 'r' => Sanitize::randomQueryStringParam(),));
            } else {
                $redirectUrl = $GLOBALS['basesiteurl'] . "/course/gb-itemanalysis2.php?"
                    . Sanitize::generateQueryStringFromMap(array('stu' => $stu, 'cid' => $cid, 'aid' => $aid,
                        'r' => Sanitize::randomQueryStringParam(),));
            }
            if ($isAjaxCall) { echo $redirectUrl; } else { header('Location: ' . $redirectUrl); }
		} else {
			$page++;
			$redirectUrl = $GLOBALS['basesiteurl'] . "/course/gradeallq2.php?"
				. Sanitize::generateQueryStringFromMap(array('stu' => $stu, 'cid' => $cid, 'aid' => $aid,
					'qid' => $qid, 'page' => $page, 'r' => Sanitize::randomQueryStringParam(),));
			if ($isAjaxCall) { echo $redirectUrl; } else { header('Location: ' . $redirectUrl); }
		}
		exit;
	}

	require_once "../includes/htmlutil.php";

	if ($isgroup>0) {
		$groupnames = array();
		$groupmembers = array();
		$stm = $DBH->prepare("SELECT id,name FROM imas_stugroups WHERE groupsetid=:groupsetid");
		$stm->execute(array(':groupsetid'=>$groupsetid));
		while ($row = $stm->fetch(PDO::FETCH_NUM)) {
			$groupnames[$row[0]] = $row[1];
		}
		if (count($groupnames)>0) {
			$grplist = array_keys($groupnames);
			$query_placeholders = Sanitize::generateQueryPlaceholders($grplist);
			$stm = $DBH->prepare("SELECT isg.stugroupid,iu.LastName,iu.FirstName FROM imas_stugroupmembers AS isg JOIN imas_users as iu ON isg.userid=iu.id WHERE isg.stugroupid IN ($query_placeholders) ORDER BY iu.LastName,iu.FirstName");
			$stm->execute($grplist);
			while ($row = $stm->fetch(PDO::FETCH_NUM)) {
				if (!isset($groupmembers[$row[0]])) {  $groupmembers[$row[0]] = array();}
				$groupmembers[$row[0]][] = $row[2].' '.$row[1];
			}
		} else {
			$isgroup = 0;  //disregard isgroup if no groups exist
		}

	}

	$stm = $DBH->prepare("SELECT DISTINCT section FROM imas_students WHERE courseid=:courseid ORDER BY section");
	$stm->execute(array(':courseid'=>$cid));
    $sections = $stm->fetchAll(PDO::FETCH_COLUMN, 0);

	// $GLOBALS['basesiteurl'] reflects *this* request's own host - correct
	// when unsandboxed, but once self-redirected to the sandbox domain it
	// would point there instead, which is wrong for links this page still
	// needs to build back to the main site (the breadcrumb, the
	// quote-into-message link in gradeallq2_qlist.php, the conduit iframe's
	// src). $mainBaseUrl is the main-site equivalent, used only when
	// sandboxed.
	if ($gradeallq2Sandboxed) {
		$mainBaseUrl = isset($CFG['base-domain']) ? (rtrim($CFG['base-domain'], '/') . $imasroot) : $GLOBALS['basesiteurl'];
		$linkBaseUrl = $mainBaseUrl;
	} else {
		$linkBaseUrl = $GLOBALS['basesiteurl'];
	}

    $points = $assess_info->getQuestionSetting($qid, 'points_possible');
    $rubric = $assess_info->getQuestionSetting($qid, 'rubric');
    $qsetid = $assess_info->getQuestionSetting($qid, 'questionsetid');
	$qsdata = $assess_info->getQuestionSetData($qsetid);
	$altqsetid = $qsdata['a11yalt'];
	$interquestion_text = $assess_info->getSetting('interquestion_text');
/*
	$query = "SELECT imas_questions.points,imas_questions.rubric,imas_questionset.* FROM imas_questions,imas_questionset ";
	$query .= "WHERE imas_questions.questionsetid=imas_questionset.id AND imas_questions.id=:id";
	$stm = $DBH->prepare($query);
	$stm->execute(array(':id'=>$qid));
	$qdatafordisplayq = $stm->fetch(PDO::FETCH_ASSOC);
	$points = Sanitize::onlyFloat($qdatafordisplayq['points']);
	$rubric = $qdatafordisplayq['rubric'];
	$qsetid = $qdatafordisplayq['id'];
	$qtype = $qdatafordisplayq['qtype'];
	$qcontrol = $qdatafordisplayq['control'];
	//list ($points, $qcontrol, $rubric, $qtype) = $stm->fetch(PDO::FETCH_NUM);
	if ($points==9999) {
		$points = $defpoints;
	}
*/
	// formatTry() is defined in gradeallq2_qlist.php (required below), which
	// is where it's actually used.

	$useeditor='review';
	$placeinhead = '<script type="text/javascript" src="'.$staticroot.'/javascript/rubric_min.js?v=101025"></script>';
	$placeinhead .= '<script type="text/javascript" src="'.$staticroot.'/javascript/gb-scoretools.js?v=022325"></script>';
	$placeinhead .= '<link rel="stylesheet" type="text/css" href="'.$staticroot.'/assess2/vue/css/style.css?v='.$lastvueupdate.'" />';
	$placeinhead .= '<link rel="stylesheet" type="text/css" href="'.$staticroot.'/assess2/print.css?v='.$lastvueupdate.'" media="print">';
    if (!empty($CFG['assess2-use-vue-dev'])) {
        $placeinhead .= '<script src="'.$staticroot.'/mathquill/mathquill.js?v=112124" type="text/javascript"></script>';
        $placeinhead .= '<script src="'.$staticroot.'/javascript/drawing.js?v=041920" type="text/javascript"></script>';
        $placeinhead .= '<script src="'.$staticroot.'/javascript/AMhelpers2.js?v=052120" type="text/javascript"></script>';
        $placeinhead .= '<script src="'.$staticroot.'/javascript/eqntips.js?v=041920" type="text/javascript"></script>';
        $placeinhead .= '<script src="'.$staticroot.'/mathquill/AMtoMQ.js?v=052120" type="text/javascript"></script>';
        $placeinhead .= '<script src="'.$staticroot.'/mathquill/mqeditor.js?v=041920" type="text/javascript"></script>';
        $placeinhead .= '<script src="'.$staticroot.'/mathquill/mqedlayout.js?v=041920" type="text/javascript"></script>';
    } else {
        $placeinhead .= '<script src="'.$staticroot.'/mathquill/mathquill.min.js?v=070726" type="text/javascript"></script>';
        $placeinhead .= '<script src="'.$staticroot.'/javascript/assess2_min.js?v='.$lastvueupdate.'" type="text/javascript"></script>';
    }

	$placeinhead .= '<link rel="stylesheet" type="text/css" href="'.$staticroot.'/mathquill/mathquill-basic.css?v=070726">
	  <link rel="stylesheet" type="text/css" href="'.$staticroot.'/mathquill/mqeditor.css?v=020226">';

	$placeinhead .= "<script type=\"text/javascript\">";
	if ($gradeallq2Sandboxed) {
		$placeinhead .= 'var imathasSandboxed = true;';
	}
	$placeinhead .= 'function jumptostu() { ';
	$placeinhead .= '       var stun = document.getElementById("stusel").value; ';
	$address = $GLOBALS['basesiteurl'] . "/course/gradeallq2.php?";
	$address .= Sanitize::generateQueryStringFromMap(array('stu'=>$stu, 'cid'=>$cid, 'gbmode'=>$gbmode, 'aid'=>$aid, 'qid'=>$qid, 'ver'=>$ver));
	$placeinhead .= "       var toopen = '$address&page=' + stun;\n";
	$placeinhead .= "  	window.location = toopen; \n";
	$placeinhead .= "}\n";
	$placeinhead .= 'var GBdeffbtext ="'.Sanitize::encodeStringForJavascript($deffbtext).'";';
	$placeinhead .= 'function chgsecfilter() {
		var sec = document.getElementById("secfiltersel").value;
		var toopen = "'.Sanitize::encodeStringForJavascript($address).'&secfilter=" + encodeURIComponent(sec);
		window.location = toopen;
		}';
	$placeinhead .= 'function toggletryblock(type,n) {
		$("#"+type+n).toggle();
		if (!$("#"+type+n).hasClass("rendered")) {
			$("#"+type+n).find("canvas[id^=canvasGBR]").each(function(i,el) {
				window.imathasDraw.initCanvases(el.id.substr(6));
			});
			$("#"+type+n).addClass("rendered");
			window.drawPics(document.getElementById(type+n));
		}
	}
	$(function() {
		$(".viewworkwrap img").on("click", rotateimg);
	})
    var scoretool_page = "aq";

    function updatefiltercookie() {
        let vals = [];
        $("#filtersdiv input[type=checkbox]").each(function(i,el) {
            if (el.checked) {
                vals.push(el.id);
            }
        });
        setCookie("gaqf'.$aid.'", vals.join(","));
    }
	';
	$placeinhead .= '</script>';
	if ($_SESSION['useed']!=0) {
		$placeinhead .= '<script type="text/javascript"> initeditor("divs","fbbox",1,true);</script>';
	}
	$placeinhead .= '<style type="text/css">
        .fixedbottomright {position: fixed; right: 10px; bottom: 10px; z-index:10;}
        .hoverbox { background-color: #fff; z-index: 9; box-shadow: 0px -3px 5px 0px rgb(0 0 0 / 75%);}
        #filtersdiv label { margin-right: 5px; user-select:none;}
		</style>';
	require_once "../includes/rubric.php";
	$_SESSION['coursetheme'] = $coursetheme;
	require_once "../header.php";
	echo "<style type=\"text/css\">p.tips {	display: none;} .hideongradeall { display: none;} .pseudohidden {visibility:hidden;position:absolute;}</style>\n";
	// Absolute (via $linkBaseUrl), not the bare-relative hrefs this used
	// before sandboxing existed - relative would stay on sandbox-domain when
	// this page is running there, but these other pages are only ever
	// served from the main site.
	echo "<div class=breadcrumb>$breadcrumbbase <a href=\"$linkBaseUrl/course/course.php?cid=".Sanitize::courseId($_GET['cid'])."\">".Sanitize::encodeStringForDisplay($coursename)."</a> ";
	echo "&gt; <a href=\"$linkBaseUrl/course/gradebook.php?stu=0&cid=$cid\">Gradebook</a> ";
	echo "&gt; <a href=\"$linkBaseUrl/course/gb-itemanalysis2.php?stu=" . Sanitize::encodeUrlParam($stu) . "&cid=$cid&aid=" . Sanitize::onlyInt($aid) . "\">Item Analysis</a> ";
	echo "&gt; Grading a Question</div>";
	echo "<div id=\"headergradeallq\" class=\"pagetitle\"><h1>";
    echo sprintf(_('Grading Question %s in %s'), $curqloc, Sanitize::encodeStringForDisplay($aname));
    echo "</h1></div>";

	echo '<div class="cpmid">';
    $qsmap = ['stu'=>$stu, 'gbmode'=>$gbmode, 'cid'=>$cid, 'aid'=>$aid, 'qid'=>$qid, 'page'=>$page, 'ver'=>$ver];
	if ($page==-1) {
        $qsmap['page'] = 0;
		echo "<a href=\"gradeallq2.php?" . Sanitize::encodeStringForDisplay(Sanitize::generateQueryStringFromMap($qsmap)) . "\">Grade one student at a time</a> (Do not use for group assignments)";
	} else {
        $qsmap['page'] = -1;
		echo "<a href=\"gradeallq2.php?" . Sanitize::encodeStringForDisplay(Sanitize::generateQueryStringFromMap($qsmap)) . "\">Grade all students at once</a>";
	}
    $qsmap['page'] = $page;
    echo '<br/>';
    if ($ver=='scored') {
		echo "<b>Showing Scored Attempts.</b>  ";
        $qsmap['ver'] = 'last';
		echo "<a href=\"gradeallq2.php?" . Sanitize::encodeStringForDisplay(Sanitize::generateQueryStringFromMap($qsmap)) . "\">Show Last Attempts.</a> ";
        $qsmap['ver'] = 'all';
        echo "<a href=\"gradeallq2.php?" . Sanitize::encodeStringForDisplay(Sanitize::generateQueryStringFromMap($qsmap)) . "\">Show All Attempts.</a> ";
	} else if ($ver=='last') {
        $qsmap['ver'] = 'scored';
        echo "<a href=\"gradeallq2.php?" . Sanitize::encodeStringForDisplay(Sanitize::generateQueryStringFromMap($qsmap)) . "\">Show Scored Attempts.</a> ";
        echo "<b>Showing Last Attempts.</b>  ";
        $qsmap['ver'] = 'all';
        echo "<a href=\"gradeallq2.php?" . Sanitize::encodeStringForDisplay(Sanitize::generateQueryStringFromMap($qsmap)) . "\">Show All Attempts.</a> ";
	} else {
        $qsmap['ver'] = 'scored';
        echo "<a href=\"gradeallq2.php?" . Sanitize::encodeStringForDisplay(Sanitize::generateQueryStringFromMap($qsmap)) . "\">Show Scored Attempts.</a>  ";
        $qsmap['ver'] = 'last';
		echo "<a href=\"gradeallq2.php?" . Sanitize::encodeStringForDisplay(Sanitize::generateQueryStringFromMap($qsmap)) . "\">Show Last Attempts.</a> ";
        echo "<b>Showing All Attempts.</b>  ";
    }
    if ($submitby == 'by_assessment') {
        echo 'Note: Only submitted attempts will show here.';
    }
	if (count($sections)>1) {
		echo '<br/>';
		echo _('Limit to section').': ';
		writeHtmlSelect('secfiltersel', $sections, $sections, $secfilter, _('All'), '-1', 'onchange="chgsecfilter()"');
	}
	echo '</div>';

	require_once "gradeallq2_qintro.php";
    require_once "gradeallq2_filterspanel.php";
	if ($page==-1 && $canedit) {
		echo '<div class="fixedbottomright">';
		echo '<button type="button" id="quicksavebtn" onclick="quicksave()">'._('Quick Save').'</button><br/>';
		echo '<span class="noticetext" id="quicksavenotice">&nbsp;</span>';
		echo '</div>';
	}
	// $qsmap already has 'stu' and 'page' in it (reset to $page above) - a
	// stray literal "stu=" prefix and a duplicate "&page=..." suffix used to
	// be tacked on here too, which doubled up those params on every
	// self-submit (visibly snowballing in the URL after a couple of "Save
	// and Next Question"/"...and Next Student" round trips, since $stu is
	// never re-sanitized from $_GET). Pre-existing bug, unrelated to
	// sandboxing - just happened to only bite on this loop-back path.
	echo "<form id=\"mainform\" method=post action=\"gradeallq2.php?" . Sanitize::encodeStringForDisplay(Sanitize::generateQueryStringFromMap($qsmap)) . "&update=true\">\n";
	if ($isgroup>0 && $page == -1) {
		echo '<p><label><input type="checkbox" name="onepergroup" value="1" onclick="hidegroupdup(this)" /> Grade one per group</label></p>';
	}



	$stucount = 0;
	if ($page!=-1) {
		$stulist = array();
		$qarr = array(':courseid'=>$cid, ':assessmentid'=>$aid);
		$query = "SELECT imas_users.LastName,imas_users.FirstName FROM imas_users,imas_assessment_records,imas_students ";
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
		$stm = $DBH->prepare($query);
		$stm->execute($qarr);
		while ($row = $stm->fetch(PDO::FETCH_NUM)) {
			$stulist[] = $row[0].', '.$row[1];
		}
		$stucount = count($stulist);

		echo '<p>'._('Jump to').' <select id="stusel" onchange="jumptostu()" aria-label="Jump to student">';
		foreach ($stulist as $i=>$st) {
			echo '<option value="'.$i.'" ';
			if ($i==$page) {echo 'selected="selected"';}
			echo '>'.Sanitize::encodeStringForDisplay($st).'</option>';
		}
		echo '</select> ';
        echo sprintf('Grading %d of %d', $page+1, $stucount);
        echo '</p>';
	}

	require_once "gradeallq2_qlist.php";
	if ($gradeallq2Sandboxed) {
		$conduitSrc = $mainBaseUrl . '/course/gradeallq2_conduit.php?cid='. $cid . '&aid=' . $aid;
		echo '<iframe id="apiconduit" title="" src="' . Sanitize::encodeStringForDisplay($conduitSrc) . '" style="display:none;" aria-hidden="true"></iframe>';
	}
	$placeinfooter = '<div id="ehdd" class="ehdd">
    <span id="ehddtext"></span>
    <span onclick="showeh(curehdd);" style="cursor:pointer;">[more..]</span>
  	</div>
		<div id="eh" class="eh"></div>';
	$useeqnhelper = 0;
    echo '<script type="text/javascript">
    $(function() {
        initSandboxBridge();
        initGradeallqFormBridge();
        let filtercookie = readCookie("gaqf'.$aid.'");
        if (filtercookie !== null && filtercookie.length > 0) {
            $("#filtersdiv").show();
            filtercookie = filtercookie.split(",");
            for (let i=0; i<filtercookie.length; i++) {
                if (filtercookie[i].length > 0) {
                    $("#"+filtercookie[i]).prop("checked",true).trigger("change");
                }
            }
        }
        $("#filtersdiv input[type=checkbox]").on("change", updatefiltercookie);
    });
    </script>'; // must be run at the end, after answerboxes have been inited
	require_once "../footer.php";
?>
