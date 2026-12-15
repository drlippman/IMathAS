<?php
//IMathAS:  Add/modify blocks of items on course page
//(c) 2006 David Lippman

/*** master php includes *******/
require_once "../init.php";
require_once "../includes/htmlutil.php";
require_once "../includes/parsedatetime.php";


/*** pre-html data manipulation, including function code *******/

//set some page specific variables and counters
$overwriteBody = 0;
$body = "";
$pagetitle = _("Make Exception");
$cid = Sanitize::courseId($_GET['cid'] ?? 0);
$aid = Sanitize::onlyInt($_GET['aid'] ?? 0);
$asid = Sanitize::onlyInt($_GET['asid'] ?? 0);
$uid = Sanitize::onlyInt($_GET['uid'] ?? 0);
$rpq =  Sanitize::randomQueryStringParam();

if (isset($_GET['stu'])) {
	$stu = Sanitize::onlyInt($_GET['stu']);
} else {
	$stu=0;
}
if (isset($_GET['from'])) {
	$from = Sanitize::simpleString($_GET['from']);
} else {
	$from = 'gb';
}

if (!isset($_GET['asid']) || $asid == 0) {
	//assess 2
	$backurl = $GLOBALS['basesiteurl'] . "/assess2/gbviewassess.php?"
		. Sanitize::generateQueryStringFromMap(array('cid' => $cid, 'aid' => $aid, 'uid' => $uid,
			'stu' => $stu, 'from' => $from, 'r' => $rpq));
} else {
	$backurl = $GLOBALS['basesiteurl'] . "/course/gb-viewasid.php?"
		. Sanitize::generateQueryStringFromMap(array('cid' => $cid, 'asid' => $asid, 'uid' => $uid,
			'stu' => $stu, 'from' => $from, 'r' => $rpq));
}

$curBreadcrumb = $breadcrumbbase;
if (!isset($_SESSION['ltiitemtype']) || $_SESSION['ltiitemtype']!=0) {
	$curBreadcrumb .= "<a href=\"course.php?cid=$cid\">".Sanitize::encodeStringForDisplay($coursename ?? '')."</a> &gt; ";
	if ($stu>0) {
		$curBreadcrumb .= "<a href=\"gradebook.php?stu=0&cid=$cid\">" . _('Gradebook') . "</a> ";
		$curBreadcrumb .= "&gt; <a href=\"gradebook.php?stu=" . Sanitize::encodeUrlParam($stu) . "&cid=$cid\">" . _('Student Detail') . "</a> &gt; ";
	} else if ($from=="isolate") {
		$curBreadcrumb .= " <a href=\"gradebook.php?stu=0&cid=$cid\">" . _('Gradebook') . "</a> ";
		$curBreadcrumb .= "&gt; <a href=\"isolateassessgrade.php?cid=$cid&aid=" . Sanitize::onlyInt($aid) . "\">" . _('View Scores') . "</a> &gt; ";
	} else if ($from=="gisolate") {
		$curBreadcrumb .= "<a href=\"gradebook.php?stu=0&cid=$cid\">" . _('Gradebook') . "</a> ";
		$curBreadcrumb .= "&gt; <a href=\"isolateassessbygroup.php?cid=$cid&aid=" . Sanitize::onlyInt($aid) . "\">" . _('View Group Scores') . "</a> &gt; ";
	}else if ($from=='stugrp') {
		$curBreadcrumb .= "<a href=\"managestugrps.php?cid=$cid&aid=" . Sanitize::onlyInt($aid) . "\">" . _('Student Groups') . "</a> &gt; ";
	} else {
		$curBreadcrumb .= "<a href=\"gradebook.php?stu=0&cid=$cid\">" . _('Gradebook') . "</a> &gt; ";
	}
}

$curBreadcrumb .= "<a href=\"$backurl\">" . _('Assessment Detail') . "</a> &gt " . _('Make Exception') . "\n";

if (isset($tutorid)) {
    $stm = $DBH->prepare('SELECT tutoredit FROM imas_assessments WHERE id=?');
    $stm->execute([$aid]);
    $tutoredit = $stm->fetchColumn(0);
}

if (!(isset($teacherid) || (isset($tutorid) && $tutoredit == 3))) { // loaded by a NON-teacher
	$overwriteBody=1;
	$body = _("You need to log in as a teacher to access this page");
} elseif (!(isset($_GET['cid'])) || !(isset($_GET['aid']))) {
	$overwriteBody=1;
	$body = _("You need to access this page from the course page menu");
} elseif (empty($aid) || empty($uid)) {
	$overwriteBody=1;
	$body = _("Invalid values");
} else { // PERMISSIONS ARE OK, PROCEED WITH PROCESSING
	// check valid values
	$stm = $DBH->prepare("SELECT courseid FROM imas_assessments WHERE id=?");
	$stm->execute([$aid]);
	if ($stm->fetchColumn(0) !== $cid) {
		echo _('Invalid aid');
		exit;
	}

	$stm = $DBH->prepare("SELECT id FROM imas_students WHERE courseid=? AND userid=?");
	$stm->execute([$cid, $uid]);
	if ($stm->fetchColumn(0) === false) {
		echo _('Invalid uid');
		exit;
	}

	if (isset($_POST['sdate'])) {
		$startdate = parsedatetime($_POST['sdate'] ?? '',$_POST['stime'] ?? '');
        $enddate = parsedatetime($_POST['edate'] ?? '',$_POST['etime'] ?? '');
        $waivereqscore = (isset($_POST['waivereqscore']))?1:0;
		if (isset($_POST['waiveworkcutoff'])) {
			$waivereqscore += 2;
		}
        $epenalty = (isset($_POST['overridepenalty']))?intval($_POST['newpenalty']):null;
        $epenaltyinterval = (isset($_POST['overridepenalty']))?(($_POST['newpenaltytype']==='increasing')?intval($_POST['newpenaltyinterval']):0):null;
        $escope = (isset($_POST['overridepenalty']))?(isset($_POST['alsolatepass'])?'both':'exception_only'):null;
        $emanualend = (isset($_POST['overridepenalty']))?$enddate:null;
        $timelimitext = (isset($_POST['timelimitext'])) ? intval($_POST['timelimitextmin']) : 0;
        $attemptext = (isset($_POST['attemptext'])) ? intval($_POST['attemptextnum']) : 0;

        $DBH->beginTransaction();
        if ($timelimitext > 0) {
            // pull cases eligible for timelimit extension
            // This will also include cases where there's an active timelimit. 
            $query = "SELECT iar.scoreddata FROM imas_assessments AS ia JOIN imas_assessment_records AS iar " .
              "ON ia.id=iar.assessmentid WHERE ia.id=? AND iar.userid=? " .
              "AND ia.timelimit<>0 AND iar.starttime>0";
            $stm = $DBH->prepare($query);
            $stm->execute([$aid, $uid]);
            $row = $stm->fetch(PDO::FETCH_NUM);
            if ($row === false) {
                // if doesn't meet conditions, not eligible for time extension; zero out
                $timelimitext = 0;
            } else {
                // if time limit not expired, need to rewrite assess_versions[last]['timelimit_end']
                //   and add timelimit_ext to note use of extension.
                // if time limit is expired, then set eligibleForTimeExt
                $adata = json_decode(Sanitize::gzexpand($row[0]), true);
                $lastver = &$adata['assess_versions'][count($adata['assess_versions'])-1];
                if ($lastver['status']==0 && $lastver['timelimit_end'] > $now) {
                    // not submitted and time limit still active; extend now.
                    $lastver['timelimit_end'] += 60*$timelimitext;
                    if (!isset($lastver['timelimit_ext'])) {
                        $lastver['timelimit_ext'] = [];
                    }
                    $lastver['timelimit_ext'][] = $timelimitext;
                    $iarupdate = $DBH->prepare('UPDATE imas_assessment_records SET scoreddata=? WHERE userid=? AND assessmentid=?');
                    $iarupdate->execute([gzcompress(json_encode($adata)), $uid, $aid]);
                    $timelimitext *= -1; // mark as used
                }
            }
        }

		//check if exception already exists
		$stm = $DBH->prepare("SELECT id FROM imas_exceptions WHERE userid=:userid AND assessmentid=:assessmentid AND itemtype='A'");
		$stm->execute(array(':userid'=>$uid, ':assessmentid'=>$aid));
		$row = $stm->fetch(PDO::FETCH_NUM);
		if ($row != null) {
			$stm = $DBH->prepare("UPDATE imas_exceptions SET startdate=:startdate,enddate=:enddate,islatepass=0,waivereqscore=:waivereqscore,exceptionpenalty=:exceptionpenalty,exceptionpenaltyinterval=:exceptionpenaltyinterval,exceptionpenaltyscope=:exceptionpenaltyscope,manualexceptionend=:manualexceptionend,timeext=:timeext,attemptext=:attemptext WHERE id=:id");
			$stm->execute(array(':startdate'=>$startdate, ':enddate'=>$enddate, ':waivereqscore'=>$waivereqscore, ':exceptionpenalty'=>$epenalty, ':exceptionpenaltyinterval'=>$epenaltyinterval, ':exceptionpenaltyscope'=>($escope ?? 'both'), ':manualexceptionend'=>$emanualend, ':timeext'=>$timelimitext, ':attemptext'=>$attemptext, ':id'=>$row[0]));
		} else {
			$query = "INSERT INTO imas_exceptions (userid,assessmentid,startdate,enddate,waivereqscore,exceptionpenalty,exceptionpenaltyinterval,exceptionpenaltyscope,manualexceptionend,timeext,attemptext,itemtype) VALUES ";
			$query .= "(:userid, :assessmentid, :startdate, :enddate, :waivereqscore, :exceptionpenalty, :exceptionpenaltyinterval, :exceptionpenaltyscope, :manualexceptionend, :timeext, :attemptext, 'A')";
			$stm = $DBH->prepare($query);
			$stm->execute(array(':userid'=>$uid, ':assessmentid'=>$aid, ':startdate'=>$startdate, ':enddate'=>$enddate,
				':waivereqscore'=>$waivereqscore, ':exceptionpenalty'=>$epenalty, ':exceptionpenaltyinterval'=>$epenaltyinterval, ':exceptionpenaltyscope'=>($escope ?? 'both'), ':manualexceptionend'=>$emanualend, ':timeext'=>$timelimitext, ':attemptext'=>$attemptext));
		}
		if (isset($_POST['eatlatepass'])) {
			$n = intval($_POST['latepassn']);
			$stm = $DBH->prepare("UPDATE imas_students SET latepass = CASE WHEN latepass>$n THEN latepass-$n ELSE 0 END WHERE userid=:userid AND courseid=:courseid");
			$stm->execute(array(':userid'=>$uid, ':courseid'=>$cid));
		}

		//force regen?
		if (isset($_POST['forceregen'])) {
			//this is not group-safe
			$stm = $DBH->prepare("SELECT shuffle FROM imas_assessments WHERE id=:id");
			$stm->execute(array(':id'=>$aid));
			list($shuffle) = $stm->fetch(PDO::FETCH_NUM);
			$allqsameseed = (($shuffle&2)==2);
			$stm = $DBH->prepare("SELECT id,questions,lastanswers,scores FROM imas_assessment_sessions WHERE userid=:userid AND assessmentid=:assessmentid");
			$stm->execute(array(':userid'=>$uid, ':assessmentid'=>$aid));
			$row = $stm->fetch(PDO::FETCH_NUM);
			if ($row !== false) {
				if (strpos($row[1],';')===false) {
					$questions = explode(",",$row[1]);
					$bestquestions = $questions;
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

        }
        $DBH->commit();

		header('Location: ' . $backurl);
        exit;
	} else if (isset($_POST['clear'])) {
		$stm = $DBH->prepare("DELETE FROM imas_exceptions WHERE userid=:uid AND assessmentid=:aid");
		$stm->execute(array(':uid'=>$uid, ':aid'=>$aid));
		header('Location: ' . $backurl);
        exit;
	} elseif (isset($_GET['aid']) && $_GET['aid']!='') {
		$stm = $DBH->prepare("SELECT LastName,FirstName FROM imas_users WHERE id=:id");
		$stm->execute(array(':id'=>$uid));
		$stuname = implode(', ', $stm->fetch(PDO::FETCH_NUM));
		$stm = $DBH->prepare("SELECT startdate,enddate,date_by_lti,ver FROM imas_assessments WHERE id=:id");
		$stm->execute(array(':id'=>$aid));
		$row = $stm->fetch(PDO::FETCH_NUM);
		// prefill with this student's section dates, if any
		require_once "../includes/sectiondates.php";
		$secv = applySectionAssessDates($cid, $aid, getStudentSection($cid, $uid), array('startdate'=>$row[0], 'enddate'=>$row[1]));
		$row[0] = $secv['startdate']; $row[1] = $secv['enddate'];
		$sdate = tzdate("m/d/Y",$row[0]);
		$edate = tzdate("m/d/Y",$row[1]);
		$stime = tzdate("g:i a",$row[0]);
		$etime = tzdate("g:i a",$row[1]);
		$isDateByLTI = ($row[2]>0);
		$aVer = $row[3];

		//check if exception already exists
		$stm = $DBH->prepare("SELECT id,startdate,enddate,waivereqscore,exceptionpenalty,exceptionpenaltyinterval,exceptionpenaltyscope,timeext,attemptext FROM imas_exceptions WHERE userid=:userid AND assessmentid=:assessmentid AND itemtype='A'");
		$stm->execute(array(':userid'=>$uid, ':assessmentid'=>$aid));
		$erow = $stm->fetch(PDO::FETCH_ASSOC);
		$page_isExceptionMsg = "";
		$savetitle = _('Create Exception');
		if ($erow != null) {
			$savetitle = _('Save Changes');
			$clearUrl = "exception.php?" . Sanitize::generateQueryStringFromMap(array('cid' => $cid,
				'aid' => $aid, 'uid' => $uid, 'stu' => $stu, 'asid' => $asid, 'from' => $from,
			));
			$page_isExceptionMsg = "<form method=\"post\" style=\"display:block\" action=\"" . Sanitize::encodeStringForDisplay($clearUrl) . "\" onsubmit=\"return confirm('" . Sanitize::encodeStringForJavascript(_('Are you sure you want to clear this exception?')) . "');\">";
			$page_isExceptionMsg .= "<p>" . _('An exception already exists.') . ' <input type="hidden" name="clear" value="' . Sanitize::onlyInt($erow['id']) . '"/>';
			$page_isExceptionMsg .= '<button type="submit">' . _("Clear Exception") . '</button> ' . _('or modify below.') . '</p></form>';
			$sdate = tzdate("m/d/Y",$erow['startdate']);
			$edate = tzdate("m/d/Y",$erow['enddate']);
			$stime = tzdate("g:i a",$erow['startdate']);
			$etime = tzdate("g:i a",$erow['enddate']);
			$curwaive = $erow['waivereqscore'];
            $curepenalty = $erow['exceptionpenalty'];
            $curepenaltyinterval = $erow['exceptionpenaltyinterval'];
            $curescope = $erow['exceptionpenaltyscope'];
            $timeext = $erow['timeext'];
            $attemptext = $erow['attemptext'];
		} else {
            $timeext = 0;
            $attemptext = 0;
            $curwaive = 0;
            $curepenalty = null;
            $curepenaltyinterval = null;
            $curescope = 'both';
        }
		if ($isDateByLTI) {
			$page_isExceptionMsg .= '<p class="noticetext">' . _('Note: You have opted to allow your LMS to set assessment dates.') . ' ';
			$page_isExceptionMsg .= _('If you need to give individual students different due dates, you should do so in your LMS, not here, as the date from the LMS will be given priority.') . ' ';
			$page_isExceptionMsg .= _('Only create a manual exception here if it is for a special purpose, like waiving a prerequisite.') . '</p>';
		}
	} 
	//DEFAULT LOAD DATA MANIPULATION
	$address = $GLOBALS['basesiteurl'] . "/course/exception.php?" . Sanitize::generateQueryStringFromMap(array(
			'cid' => $_GET['cid'], 'uid' => $uid, 'asid' => $asid, 'stu' => $stu, 'from' => $from));
	$stm = $DBH->prepare("SELECT id,name from imas_assessments WHERE courseid=:courseid ORDER BY name");
	$stm->execute(array(':courseid'=>$cid));
	$page_courseSelect = array();
	$i=0;
	while ($line=$stm->fetch(PDO::FETCH_ASSOC)) {
		$page_courseSelect['val'][$i] = $line['id'];
		$page_courseSelect['label'][$i] = $line['name'];
		$i++;
	}

}
$stm = $DBH->prepare("SELECT latepass FROM imas_students WHERE userid=:userid AND courseid=:courseid");
$stm->execute(array(':userid'=>$uid, ':courseid'=>$cid));
$latepasses = $stm->fetchColumn(0);

/******* begin html output ********/
$placeinhead = "<script type=\"text/javascript\" src=\"$staticroot/javascript/DatePicker.js\"></script>";
 require_once "../header.php";

if ($overwriteBody==1) {
	echo $body;
} else {
?>
	<script type="text/javascript">
	function nextpage() {
	   var aid = document.getElementById('aidselect').value;
	   var togo = '<?php echo Sanitize::url($address); ?>&aid=' + aid;
	   window.location = togo;
    }
    $(function() {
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
    })
	</script>


	<div class=breadcrumb><?php echo $curBreadcrumb ?></div>
	<div id="headerexception" class="pagetitle"><h1><?php echo _('Make Start/Due Date Exception'); ?></h1></div>

<?php
	echo '<h2><span class="pii-full-name">'.Sanitize::encodeStringForDisplay($stuname).'</span></h2>';
	echo $page_isExceptionMsg;
	echo '<p><label for=aidselect class="form">' . _('Assessment:') . '</label><span class="formright">';
	writeHtmlSelect ("aidselect",$page_courseSelect['val'],$page_courseSelect['label'],Sanitize::onlyInt($aid),_("Select an assessment"),"", " onchange='nextpage()'");
	echo '</span><br class="form"/></p>';

	if (isset($_GET['aid']) && $_GET['aid']!='') {
		$exceptionUrl = "exception.php?" . Sanitize::generateQueryStringFromMap(array('cid' => $cid,
				'aid' => $aid, 'uid' => $uid, 'stu' => $stu, 'asid' => $asid, 'from' => $from,
            ));
?>
	<form method=post action="<?php echo Sanitize::encodeStringForDisplay($exceptionUrl); ?>">
		<span class=form><?php echo _('Available After:'); ?></span>
		<span class=formright>
			<input type=text class=dateinput name=sdate value="<?php echo $sdate ?>" aria-label="<?php echo _('Available after date'); ?>">
			<button type="button" class="linkbutton" onClick="displayDatePicker('sdate', this); return false"><img src="<?php echo $staticroot;?>/img/cal.svg" alt="<?php echo _('Calendar'); ?>"/></button>
			<?php echo _('at'); ?> <input type=text class=timeinput name=stime value="<?php echo $stime ?>" aria-label="<?php echo _('Available after time'); ?>">
		</span><BR class=form>
		<span class=form><?php echo _('Available Until:'); ?></span>
		<span class=formright>
			<input type=text class=dateinput name=edate value="<?php echo $edate ?>" aria-label="<?php echo _('Available until date'); ?>">
			<button type="button" class="linkbutton" onClick="displayDatePicker('edate', this); return false"><img src="<?php echo $staticroot;?>/img/cal.svg" alt="<?php echo _('Calendar'); ?>"/></button>
			<?php echo _('at'); ?> <input type=text class=timeinput name=etime value="<?php echo $etime ?>" aria-label="<?php echo _('Available until time'); ?>">
		</span><BR class=form>
<?php
if ($aVer == 1) { // only allow this option for old assess UI for now. TODO
?>
		<span class="form"><input type="checkbox" name="forceregen" id="forceregen"/></span>
		<span class="formright"><label for=forceregen><?php echo _('Force student to work on new versions of all questions?'); ?></label>  <?php echo _('Students will keep any scores earned, but must work new versions of questions to improve score.'); ?> <i><?php echo _('Do not use with group assessments'); ?></i>.</span><br class="form"/>
<?php
}
?>
		<span class="form"><input type="checkbox" name="eatlatepass" id="eatlatepass" aria-label="<?php echo _('deduct latepasses'); ?>"/></span>
		<span class="formright"><label for=eatlatepass><?php echo _('Deduct LatePass(es)'); ?></label>: <label><input type="number" name="latepassn" size="1" value="1" min="0" max="999"/> <?php echo _('LatePass(es)'); ?></label> .
		   <?php echo sprintf(_('Student currently has %d latepasses.'), Sanitize::onlyInt($latepasses));?></span><br class="form"/>
		<span class="form"><input type="checkbox" name="waivereqscore" id="waivereqscore" <?php if (($curwaive&1)==1) echo 'checked="checked"';?>/></span>
		<span class="formright"><label for=waivereqscore><?php echo _('Waive "show based on an another assessment" requirements, if applicable'); ?></label>.</span><br class="form"/>
		<span class="form"><input type="checkbox" name="waiveworkcutoff" id="waiveworkcutoff" <?php if (($curwaive&2)==2) echo 'checked="checked"';?>/></span>
		<span class="formright"><label for=waiveworkcutoff><?php echo _('Waive "add work cutoff", if applicable'); ?></label>.</span><br class="form"/>
		<span class="form"><input type="checkbox" name="overridepenalty" id="overridepenalty"  <?php if ($curepenalty!==null) echo 'checked="checked"';?>/></span>
		<span class="formright"><label for=overridepenalty><?php echo _('Override default exception/LatePass penalty.'); ?></label> <?php echo _('Deduct'); ?>
			<select name="newpenaltytype" id="newpenaltytype" aria-label="<?php echo _('exception penalty type'); ?>">
				<option value="fixed" <?php if (empty($curepenaltyinterval)) echo 'selected';?>><?php echo _('fixed'); ?></option>
				<option value="increasing" <?php if (!empty($curepenaltyinterval)) echo 'selected';?>><?php echo _('increasing'); ?></option>
			</select>
			<input type="number" name="newpenalty" size="3" value="<?php echo ($curepenalty===null)?0:Sanitize::onlyFloat($curepenalty);?>" aria-label="<?php echo _('exception penalty percent');?>" min="0" max="100"/>%
			<span id="newpenaltyintervalwrap" <?php if (empty($curepenaltyinterval)) echo 'style="display:none"';?>><?php echo _('per'); ?> <input type="number" name="newpenaltyinterval" size="4" value="<?php echo empty($curepenaltyinterval)?24:Sanitize::onlyInt($curepenaltyinterval);?>" aria-label="<?php echo _('exception penalty hours per increment');?>" min="0" max="999"/> <?php echo _('hours'); ?></span>
			<?php echo _('for questions done while in exception.'); ?>
			<br/><label><input type="checkbox" name="alsolatepass" id="alsolatepass" <?php if ($curescope !== 'exception_only') echo 'checked="checked"';?>/> <?php echo _('Also apply to questions done in LatePass.'); ?></label></span><br class="form"/>
<?php
if ($aVer > 1) { // only for new assess
?>
        <span class="form"><input type="checkbox" name="timelimitext" id="timelimitext" <?php if ($timeext > 0) echo 'checked';?> aria-label="<?php echo _('allow extra time'); ?>"/></span>
        <span class=formright><label for="timelimitext"><?php echo _('If time limit is active or expired, allow additional time:'); ?></label> <label><input type=number min=0 max=99999 size=2 name="timelimitextmin" value="<?php echo ($timeext>0) ? $timeext : 0; ?>"> <?php echo _('additional minutes.'); ?></label>
        <span class="small" id="timelimitinfo" <?php if ($timeext == 0) { echo 'style="display:none"';}?>><br><?php echo _('Only applies to the most recent attempt. Be aware that depending on your settings, students may have already been shown the answers.'); ?>
        <br><?php echo _("To give more time in advance, do not use this, use a Time Limit Multiplier (in the Roster, click the student's name)."); ?></span>
        </span><br class=form>
        <span class="form"><input type="checkbox" name="attemptext" id="attemptext" <?php if ($attemptext > 0) echo 'checked';?> aria-label="<?php echo _('allow additional versions'); ?>"/></span> 
        <span class=formright><label for="attemptext" id="attlbl"><?php echo _('Allow student additional versions:'); ?></label> <label><input type=number min=0 max=999 size=2 name="attemptextnum" value="<?php echo $attemptext; ?>"> <?php echo _('additional versions.'); ?></label></span>
        <br class=form>

<?php
}
?>
        <div class=submit><input type=submit class="primary" value="<?php echo $savetitle;?>"></div>
	</form>

<?php
	}
}
require_once "../footer.php";
?>
