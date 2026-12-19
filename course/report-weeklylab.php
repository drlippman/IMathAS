<?php
//IMathAS:  Course Recent Report
//(c) 2016 David Cooper, David Lippman

/*** master php includes *******/
require_once "../init.php";
require_once "../includes/htmlutil.php";


/*** pre-html data manipulation, including function code *******/

// this gets points from the scores string
// warning this code was copied from courseshowitems.php
// if something changes with the way scores are stored,
// then this will need to be updated.
function getpts($scs) {
  $tot = 0;
  foreach(explode(',',$scs) as $sc) {
    $qtot = 0;
    if (strpos($sc,'~')===false) {
      if ($sc>0) {
	$qtot = $sc;
      }
    } else {
      $sc = explode('~',$sc);
      foreach ($sc as $s) {
	if ($s>0) {
	  $qtot+=$s;
	}
      }
    }
    $tot += round($qtot,1);
  }
  return $tot;
}


//set some page specific variables and counters
$overwriteBody = 0;
$body = "";

$pagetitle = 'Activity Report - Lab Style Course';

if (!isset($teacherid) && !isset($tutorid) && !isset($studentid)) { //loaded by someone not in the course
	$overwriteBody=1;
	$body = _("You are not enrolled in this course.  Please return to the <a href=\"../index.php\">Home Page</a> and enroll\n");
} else if (!isset($teacherid) && !isset($tutorid)) { //loaded by a NON-teacher
	$overwriteBody=1;
	$body = _("You need to log in as a teacher to access this page\n");
} else { // PERMISSIONS ARE OK, PROCEED WITH PROCESSING

	require_once "../includes/gbmode.php";
	$gbmode = loadGbMode($cid, true, false);
	$hidelocked = gbmodeGet($gbmode, 'hidelocked'); //0: show locked, 1: hide locked

	if (isset($_POST['interval'])) {
		//settings update postback
		if (!isset($_SESSION['reportsettings-weeklylab'])) {
			$_SESSION['reportsettings-weeklylab'] = array();
		}
		$_SESSION['reportsettings-weeklylab'.$cid]['interval'] = $_POST['interval'];
		$_SESSION['reportsettings-weeklylab'.$cid]['useminscore'] = isset($_POST['useminscore']);
		$_SESSION['reportsettings-weeklylab'.$cid]['breakpercent'] = intval($_POST['breakpercent']);

		header('Location: ' . $GLOBALS['basesiteurl'] . "/course/report-weeklylab.php?cid=$cid" . "&r=" . Sanitize::randomQueryStringParam());
		exit;
	}

	if (isset($_SESSION['reportsettings-weeklylab'.$cid])) {
		$interval = $_SESSION['reportsettings-weeklylab'.$cid]['interval'];
		$useminscore = $_SESSION['reportsettings-weeklylab'.$cid]['useminscore'];
		$breakpercent = $_SESSION['reportsettings-weeklylab'.$cid]['breakpercent'];

	} else {
		$interval = '1week';
		$useminscore = true;
		$breakpercent = 75;
	}

	$intervalarr = array(	'today'=>'today',
				'thisweek'=>'this week (since Monday)',
				'1week'=>'one week (7 days)',
				'2week'=>'two weeks (14 days)',
				'4week'=>'one month (30 days)',
				'alltime'=>'all time');

	list($yr,$month,$day,$dayofweek) = explode('-', date('Y-m-d-w'));
	$startofday = mktime(0,0,0,$month,$day,$yr);

	if ($interval=='1week' || ($interval=='thisweek' && $dayofweek==0)) {
		$rangestart = $startofday - 7*24*60*60;
		$timedescr = 'In the last week (7 days)';
	} else if ($interval=='today' || ($interval=='thisweek' && $dayofweek==1)) {
		$rangestart = $startofday;
		$timedescr = 'Today';
	} else if ($interval=='thisweek') {
		$rangestart = $startofday - ($dayofweek-1)*24*60*60;
		$timedescr = 'This week (since Monday)';
	} else if ($interval=='2week') {
		$rangestart = $startofday - 14*24*60*60;
		$timedescr = 'In the last two weeks (14 days)';
	} else if ($interval=='4week') {
		$rangestart = $startofday - 30*24*60*60;
		$timedescr = 'In the last month (30 days)';
	} else if ($interval=='alltime') {
		$rangestart = 0;
		$timedescr = 'Since the start of the course';
	}

	// Set up the main $st array with first and last name for all students
	// in a class
	$query = "select userid, firstName, lastName from imas_students as stu join imas_users as iu on iu.id = stu.userid  where courseid=:courseid ";
	if ($hidelocked) {
		$query .= "AND stu.locked=0 ";
	}
  $stm = $DBH->prepare($query);
  $stm->execute(array(':courseid'=>$cid));
	$totalstudents = 0;

	//student data array. Initialize with names and zero out totals and assessment lists
	$st = array();
	while ($line = $stm->fetch(PDO::FETCH_ASSOC)) {
		$uid = $line['userid'];
		$totalstudents++;
		$st[$uid]['stuname']  = $line['lastName'].', '.$line['firstName'];
		$st[$uid]['stuNocreditAssessList'] = array();
		$st[$uid]['stuCreditAssessList'] = array();
		$st[$uid]['totalTimeOnTask'] = 0;
		$st[$uid]['totalPointsOnAttempted'] = 0;
		$st[$uid]['totalPointsPossibleOnAttempted'] = 0;
	}

	//pull assessment data
  $query = "SELECT id, name, minscore, defpoints, itemorder, ptsposs
            FROM imas_assessments WHERE courseid=:courseid";
  $stm = $DBH->prepare($query);
	$stm->execute(array(':courseid'=>$cid));
  $assessmentInfo = array();
  $totalAttemptCount = 0;
  while($line = $stm->fetch(PDO::FETCH_ASSOC)) {
    $aid = $line['id'];
    $assessmentInfo[$aid]['name'] = $line['name'];
    $assessmentInfo[$aid]['attempts'] = 0;
    $assessmentInfo[$aid]['possible'] = $line['ptsposs'];
    $assessmentInfo[$aid]['minscore'] = $line['minscore'];
    $assessmentInfo[$aid]['totalPointsEarned'] = 0;
    $assessmentInfo[$aid]['nocreditstulist'] = array();
    $assessmentInfo[$aid]['gotcreditstulist'] = array();
  }
  /*
  $query = "select ias.userid, ia.name, ia.minscore, ias.bestscores, ias.timeontask, ia.id, ia.defpoints, ia.itemorder, ia.ptsposs ";
  $query .= " from imas_assessment_sessions as ias join imas_assessments as ia on assessmentid=ia.id  ";
  $query .= " where (ia.courseid=:courseid and endtime > :rangestart ) ";
  $query .= " order by ias.userid ";
  $stm = $DBH->prepare($query);
  $stm->execute(array(':courseid'=>$cid, ':rangestart'=>$rangestart));
  */
  $totalAttemptCount = 0;

  $ph = Sanitize::generateQueryPlaceholders($assessmentInfo);
  $qarr = array_keys($assessmentInfo);
  $qarr[] = $rangestart;

  // orig assess data
  $query = "SELECT assessmentid, userid, bestscores, timeontask FROM imas_assessment_sessions
            WHERE assessmentid IN ($ph) AND endtime > ?";
  $stm = $DBH->prepare($query);
  $stm->execute($qarr);
	while($line = $stm->fetch(PDO::FETCH_ASSOC)) {
		$uid = $line['userid'];
		if (!isset($st[$uid])) { continue; } //not a student we're reporting on
		$aid = $line['assessmentid'];
		if (!isset($assessmentInfo[$aid])) { continue; }
		$totalAttemptCount++;
    $assessmentInfo[$aid]['attempts']++;

		//get student scores
		$sp = explode(';', $line['bestscores']);   //scores:rawscores
		$pts = getpts($sp[0]);

		$st[$uid]['totalTimeOnTask'] += array_sum(explode(',',str_replace('~',',',$line['timeontask'])));
		$st[$uid]['totalPointsOnAttempted'] += $pts;
		$st[$uid]['totalPointsPossibleOnAttempted'] += $assessmentInfo[$aid]['possible'];
		$assessmentInfo[$aid]['totalPointsEarned'] += $pts;
		if ($assessmentInfo[$aid]['possible'] == 0) { continue;}
		
		if ($assessmentInfo[$aid]['minscore']!=0 && $useminscore) { //use minscore
			$minscore = $assessmentInfo[$aid]['minscore'];
			if (($minscore<10000 && $pts<$minscore) || ($minscore>10000 && $pts<($minscore-10000)/100*$assessmentInfo[$aid]['possible'])) {
				//student did not get credit
				$st[$uid]['stuNocreditAssessList'][] = $aid;
				$assessmentInfo[$aid]['nocreditstulist'][] = $uid;
			} else {
				//student did get credit
				$st[$uid]['stuCreditAssessList'][] = $aid;
				$assessmentInfo[$aid]['gotcreditstulist'][] = $uid;
			}
		} else { //no minscore, so use alternate break value
			if (100*$pts/$assessmentInfo[$aid]['possible'] < $breakpercent) {
				//student did not get credit
				$st[$uid]['stuNocreditAssessList'][] = $aid;
				$assessmentInfo[$aid]['nocreditstulist'][] = $uid;
			} else {
				//student did get credit
				$st[$uid]['stuCreditAssessList'][] = $aid;
				$assessmentInfo[$aid]['gotcreditstulist'][] = $uid;
			}
		}
	}

  // assess2 data
  $query = "SELECT assessmentid, userid, score, timeontask FROM imas_assessment_records
            WHERE assessmentid IN ($ph) AND lastchange > ?";
  $stm = $DBH->prepare($query);
  $stm->execute($qarr);
	while($line = $stm->fetch(PDO::FETCH_ASSOC)) {
		$uid = $line['userid'];
		if (!isset($st[$uid])) { continue; } //not a student we're reporting on
		$aid = $line['assessmentid'];
		$totalAttemptCount++;
		if (!isset($assessmentInfo[$aid])) { continue; }
    $assessmentInfo[$aid]['attempts']++;

		//get student scores
		$pts = $line['score'];

		$st[$uid]['totalTimeOnTask'] += array_sum(explode(',',str_replace('~',',',$line['timeontask'])));
		$st[$uid]['totalPointsOnAttempted'] += $pts;
		$st[$uid]['totalPointsPossibleOnAttempted'] += $assessmentInfo[$aid]['possible'];
		$assessmentInfo[$aid]['totalPointsEarned'] += $pts;
		if ($assessmentInfo[$aid]['possible'] == 0) { continue;}

		if ($assessmentInfo[$aid]['minscore']!=0 && $useminscore) { //use minscore
			$minscore = $assessmentInfo[$aid]['minscore'];
			if (($minscore<10000 && $pts<$minscore) || ($minscore>10000 && $pts<($minscore-10000)/100*$assessmentInfo[$aid]['possible'])) {
				//student did not get credit
				$st[$uid]['stuNocreditAssessList'][] = $aid;
				$assessmentInfo[$aid]['nocreditstulist'][] = $uid;
			} else {
				//student did get credit
				$st[$uid]['stuCreditAssessList'][] = $aid;
				$assessmentInfo[$aid]['gotcreditstulist'][] = $uid;
			}
		} else { //no minscore, so use alternate break value
			if (100*$pts/$assessmentInfo[$aid]['possible'] < $breakpercent) {
				//student did not get credit
				$st[$uid]['stuNocreditAssessList'][] = $aid;
				$assessmentInfo[$aid]['nocreditstulist'][] = $uid;
			} else {
				//student did get credit
				$st[$uid]['stuCreditAssessList'][] = $aid;
				$assessmentInfo[$aid]['gotcreditstulist'][] = $uid;
			}
		}
	}

	$totalstudents = count($st);
	$attemptedstudents = 0;
	foreach ($st as $user) {
		if (count($user['stuCreditAssessList'])>0 || count($user['stuNocreditAssessList'])>0) {
			$attemptedstudents++;
		}
	}

	$assessmentcount = count($assessmentInfo);


	$curBreadcrumb = $breadcrumbbase;
	$curBreadcrumb .= "<a href=\"course.php?cid=$cid\">".Sanitize::encodeStringForDisplay($coursename)."</a> ";
	$curBreadcrumb .= "&gt; <a href=\"coursereports.php?cid=$cid\">Course Reports</a> ";

	$placeinhead = '<script type="text/javascript">function toggleList(el) { $(el).find("ul").toggle();}
		function highlightrow(el) { $(el).addClass("highlight");}
		function unhighlightrow(el) { $(el).removeClass("highlight");}
		function expandAllSummaries(type) { $("."+type+"ul").toggle(true);}
		function collapseAllSummaries(type) { $("."+type+"ul").toggle(false);}
		function toggleadv(el) {
			if ($("#viewfield").is(":hidden")) {
				$(el).html("Hide report settings");
				$("#viewfield").slideDown();
			} else {
				$(el).html("Edit report settings");
				$("#viewfield").slideUp();
			}
		}
	</script>';
	$placeinhead .= "<script type=\"text/javascript\" src=\"$staticroot/javascript/tablesorter.js?v=121926\"></script>\n";
}

/******* begin html output ********/
require_once "../header.php";

/**** post-html data manipulation ******/
// this page has no post-html data manipulation

/***** page body *****/
/***** php display blocks are interspersed throughout the html as needed ****/
if ($overwriteBody==1) {
	echo $body;
} else {

	echo '<div class="breadcrumb">'. $curBreadcrumb . '&gt; Activity Report - Lab</div>';


	echo '<div class="pagetitle"><h1>Activity Report - Lab Style Courses</h1></div>';
	echo '<p>This report summarizes the activity of students for '.$intervalarr[$interval].'.<br/>';
	if ($useminscore) {
		echo 'Activity is divided into "credit" or "no credit". If a "minimum score to receive credit" is set for the assignment, that is ';
		echo 'used to make the classification.  Otherwise, a score of '.$breakpercent.' is used.</p>';
	} else {
		echo 'Activity is divided into "credit" or "no credit" using a score of '.$breakpercent.'.</p>';
	}

	echo '<p><button type="button" class="linkbutton" onclick="toggleadv(this);return false">Edit report settings</button></p>';
	echo '<fieldset style="display:none;" id="viewfield"><legend>Report Settings</legend>';
	echo '<form method="post" action="report-weeklylab.php?cid='.$cid.'">';
	echo '<label for=interval class="form">Time interval to display:</label>';
	echo '<span class="formright">';
	writeHtmlSelect('interval',array_keys($intervalarr),array_values($intervalarr),$interval,'1week');
	echo '</span><br class="form"/>';
	echo '<span class="form">Determine credit/no-credit:</span>';
	echo '<span class="formright"><label><input type="checkbox" name="useminscore" value="1" '.getHtmlChecked($useminscore,true).'/> Use &quot;minimum score to receive credit&quot; (if defined)</span>';
	echo '<br class="form"/>';
	echo '<label for=breakpercent class="form">Score to separate credit/no-credit:</label>';
	echo '<span class="formright"><input type="text" size="3" name="breakpercent" id=breakpercent value="'.$breakpercent.'"/>%</span>';
	echo '<br class="form"/>';

	echo '<div class="submit"><input type="submit" class="primary" value="Update"/></div>';

	echo '</form></fieldset>';


	echo '<h2>'.$timedescr.'</h2>';
	echo '<table class="gb" role="presentation">';
	echo '<tr> <td>'.$attemptedstudents.' (out of '.$totalstudents.') </td><td> Students attempted at least one assessment. </td></tr>';
	echo '<tr> <td class="r">'.$assessmentcount.'</td><td> Assessments were attempted. </td></tr>';
	echo '<tr> <td class="r">'. $totalAttemptCount.'</td><td> Total attempts were made. </td></tr>';
	echo '</table>';

?>
<h2>Student Summary: </h2>
<p>Click a row for details.
   <button type="button" onclick="expandAllSummaries('stu')">Expand All</button>
   <button type="button" onclick="collapseAllSummaries('stu')">Collapse All</button>
   </p>

<table class="gb" id="stuTable">
<caption class="sr-only">Student Activity</caption>
<thead><tr>
   <th> Student </th>
   <th> Number of Assessments Attempted </th>
   <th> Total Time in Questions </th>
   <th> Cumulative Score </th>
   <th> Assessments with No Credit </th>
   <th> Assessments with Credit </th>
</tr>   </thead><tbody>

<?php

//sort student list
uasort($st, function($a,$b) {return strcasecmp($a['stuname'],$b['stuname']);});

$i = 0;
foreach ($st as $uid=>$stu) {
	if ($i%2!=0) {
		echo "<tr class=even onMouseOver=\"highlightrow(this)\" onMouseOut=\"unhighlightrow(this)\" onclick=\"toggleList(this)\">";
	} else {
		echo "<tr class=odd onMouseOver=\"highlightrow(this)\" onMouseOut=\"unhighlightrow(this)\" onclick=\"toggleList(this)\">";
	}

	printf('<td>%s</td>', Sanitize::encodeStringForDisplay($stu['stuname']));

	$stuattemptedCnt = count($stu['stuCreditAssessList'])+count($stu['stuNocreditAssessList']);
	echo '<td class="c">'.$stuattemptedCnt.'</td>';

	echo '<td class="c">';
	if ($stu['totalTimeOnTask']<180) {
		echo round($stu['totalTimeOnTask']/60,1).' min';
	} else {
		echo round($stu['totalTimeOnTask']/3600,1).' hrs';
	}
	echo '</td>';

	if ($stu['totalPointsPossibleOnAttempted']>0) {
		printf('<td>%s/%s', Sanitize::encodeStringForDisplay($stu['totalPointsOnAttempted']),
            Sanitize::encodeStringForDisplay($stu['totalPointsPossibleOnAttempted']));
		echo ' ('. round(100*$stu['totalPointsOnAttempted']/$stu['totalPointsPossibleOnAttempted'],1) .'%)</td>';
	} else {
		echo '<td>N/A</td>';
	}
	echo '<td class="c">';
	if (count($stu['stuNocreditAssessList']) > 0) {
		uasort($stu['stuNocreditAssessList'], function($a,$b) {global $assessmentInfo; return strcasecmp($assessmentInfo[$a]['name'],$assessmentInfo[$b]['name']);});

		echo count($stu['stuNocreditAssessList']);
		echo '<ul class="nomark stuul" style="display:none">';
		foreach ($stu['stuNocreditAssessList'] as $aid) {
			printf('<li>%s</li>', Sanitize::encodeStringForDisplay($assessmentInfo[$aid]['name']));
		}
		echo '</ul>';
	} else {
		echo '0';
	}
	echo '</td>';

	echo '<td class="c">';
	if (count($stu['stuCreditAssessList']) > 0) {
		uasort($stu['stuCreditAssessList'], function($a,$b) {global $assessmentInfo; return strcasecmp($assessmentInfo[$a]['name'],$assessmentInfo[$b]['name']);});

		echo count($stu['stuCreditAssessList']);
		echo '<ul class="nomark stuul" style="display:none">';
		foreach ($stu['stuCreditAssessList'] as $aid) {
			printf('<li>%s</li>', Sanitize::encodeStringForDisplay($assessmentInfo[$aid]['name']));
		}
		echo '</ul>';
	} else {
		echo '0';
	}
	echo '</td>';
	echo '</tr>';

	$i++;
}
?>

</tbody>
</table>

<br/>

<h2>Assessment Summary: </h2>

<p>Click a row for details.
   <button type="button" onclick="expandAllSummaries('as')">Expand All</button>
   <button type="button" onclick="collapseAllSummaries('as')">Collapse All</button>
   </p>

<table class="gb" id="assessTable">
<caption class="sr-only">Assessment summary</caption>
  <thead>
   <th> Assessment </th>
   <th> Number of Attempts </th>
   <th> Average Score </th>
   <th> No Credit </th>
   <th> Credit </th>
  </thead>
  <tbody>
<?php

//sort assessment list by name
//might be better to do a course order sort someday
uasort($assessmentInfo, function($a,$b) {return strcasecmp($a['name'],$b['name']);});

$i = 0;
foreach ($assessmentInfo as $aid=>$ainfo) {
  if ($ainfo['attempts'] == 0) { continue; } // skip assessments with no work
	if ($i%2!=0) {
		echo "<tr class=even onMouseOver=\"highlightrow(this)\" onMouseOut=\"unhighlightrow(this)\" onclick=\"toggleList(this)\">";
	} else {
		echo "<tr class=odd onMouseOver=\"highlightrow(this)\" onMouseOut=\"unhighlightrow(this)\" onclick=\"toggleList(this)\">";
	}

	echo '<td>'.$ainfo['name'].'</td>';
	echo '<td class="c">'. $ainfo['attempts'] .'</td>';

	echo '<td class="c">'. round(100*($ainfo['totalPointsEarned']/$ainfo['attempts'])/$ainfo['possible'],1) .'%</td>';

	echo '<td class="c">';
	if (count($ainfo['nocreditstulist']) > 0) {
		uasort($ainfo['nocreditstulist'], function($a,$b) {global $st; return strcasecmp($st[$a]['stuname'],$st[$b]['stuname']);});
		echo count($ainfo['nocreditstulist']);
		echo '<ul class="nomark asul" style="display:none">';
		foreach ($ainfo['nocreditstulist'] as $uid) {
			printf('<li>%s</li>', Sanitize::encodeStringForDisplay($st[$uid]['stuname']));
		}
		echo '</ul>';
	} else {
		echo '0';
	}
	echo '</td>';

	echo '<td class="c">';
	if (count($ainfo['gotcreditstulist']) > 0) {
		uasort($ainfo['gotcreditstulist'], function($a,$b) {global $st; return strcasecmp($st[$a]['stuname'],$st[$b]['stuname']);});
		echo count($ainfo['gotcreditstulist']);
		echo '<ul class="nomark asul" style="display:none">';
		foreach ($ainfo['gotcreditstulist'] as $uid) {
			printf('<li>%s</li>', Sanitize::encodeStringForDisplay($st[$uid]['stuname']));
		}
		echo '</ul>';
	} else {
		echo '0';
	}
	echo '</td>';
	echo '</tr>';

	$i++;
}
?>
</tbody>
</table>

<p>&nbsp;</p><p>&nbsp;</p><p>&nbsp;</p>

<script type="text/javascript">
$(function() {
 initSortTable('stuTable',Array("S","N","P","N","N"),true,true,true);
 initSortTable('assessTable',Array("S","N","N","N","N"),true,true,true);
});
</script>
<?php
require_once "../footer.php";
}

?>
