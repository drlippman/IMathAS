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
	// enable sandboxing by defining the sandbox-domain
	$gradeallq2Sandboxed = $sandboxDomain !== '';
	if ($gradeallq2Sandboxed) {
		// This file is now display-only - it renders untrusted,
		// instructor-authored question content, so it never gets a real
		// token. All saves go through gradeallq2_update.php instead (via
		// gradeallq2_conduit.php's hidden iframe on the *main* site, which
		// holds that endpoint's real token). See javascript/general.js's
		// sandboxAjax.
		$init_skip_csrfp = true;
	} else {
		$init_csrfp_scope = 'question';
	}
	require_once "../init.php";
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
	require_once "../includes/gbmode.php";
	$gbmode = loadGbMode($cid, true, false);
	$hidelocked = gbmodeGet($gbmode, 'hidelocked'); //0: show locked, 1: hide locked
	$aid = Sanitize::onlyInt($_GET['aid']);
	$qid = Sanitize::onlyInt($_GET['qid']);
	if ($gradeallq2Sandboxed) {
		// Served on the sandbox domain only with a scope signature minted by
		// the main-domain launch - see includes/sandboxconduitscope.php
		require_once "../includes/sandboxconduitscope.php";
		$sandboxSig = sandboxLaunchGate('gradeallq', ['cid'=>$cid, 'aid'=>$aid, 'qid'=>$qid]);
	}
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
	$placeinhead = '<script type="text/javascript" src="'.$staticroot.'/javascript/rubric_min.js?v=102226"></script>';
	$placeinhead .= '<script type="text/javascript" src="'.$staticroot.'/javascript/gb-scoretools.js?v=060724"></script>';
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

	$placeinhead .= '<link rel="stylesheet" type="text/css" href="'.$staticroot.'/mathquill/mathquill-basic.css?v=112226">
	  <link rel="stylesheet" type="text/css" href="'.$staticroot.'/mathquill/mqeditor.css?v='.$lastvueupdate.'">';

	$placeinhead .= "<script type=\"text/javascript\">";
	if ($gradeallq2Sandboxed) {
		$placeinhead .= 'var imathasSandboxed = true;';
	}
	$placeinhead .= 'function jumptostu() { ';
	$placeinhead .= '       var stun = document.getElementById("stusel").value; ';
	// When sandboxed, links back to this page stay on the sandbox domain and
	// carry the scope signature (same cid/aid/qid, so no new launch needed)
	$address = $gradeallq2Sandboxed ? "gradeallq2.php?" : ($GLOBALS['basesiteurl'] . "/course/gradeallq2.php?");
	$selfmap = array('stu'=>$stu, 'cid'=>$cid, 'gbmode'=>$gbmode, 'aid'=>$aid, 'qid'=>$qid, 'ver'=>$ver);
	if ($gradeallq2Sandboxed) {
		$selfmap['sbsig'] = $sandboxSig;
	}
	$address .= Sanitize::generateQueryStringFromMap($selfmap);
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
	if ($gradeallq2Sandboxed) {
		$qsmap['sbsig'] = $sandboxSig;
	}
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
	echo "<form id=\"mainform\" method=post action=\"gradeallq2_update.php?" . Sanitize::encodeStringForDisplay(Sanitize::generateQueryStringFromMap($qsmap)) . "\">\n";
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
		$conduitParams = issueSandboxConduitScope('gradeallq', ['cid'=>$cid, 'aid'=>$aid, 'qid'=>$qid], $sandboxSig);
		$conduitSrc = $mainBaseUrl . '/course/gradeallq2_conduit.php?' . http_build_query($conduitParams);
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
