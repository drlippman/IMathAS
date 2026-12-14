<?php
//IMathAS:  Grid view of login log
//(c) 2013 David Lippman for Lumen Learning

require_once "../init.php";


$cid = Sanitize::courseId($_GET['cid'] ?? 0);
if (isset($_GET['secfilter'])) {
	$secfilter = Sanitize::onlyString($_GET['secfilter']);
	$_SESSION[$cid.'secfilter'] = $secfilter;
} else if (isset($_SESSION[$cid.'secfilter'])) {
	$secfilter = $_SESSION[$cid.'secfilter'];
} else {
	$secfilter = -1;
}
require_once "../includes/gbmode.php";
$gbmode = loadGbMode($cid, true, true);
$hidelocked = gbmodeGet($gbmode, 'hidelocked'); //0: show locked, 1: hide locked

$curBreadcrumb = $breadcrumbbase;
if (empty($_COOKIE['fromltimenu'])) {
    $curBreadcrumb .= " <a href=\"course.php?cid=$cid\">".Sanitize::encodeStringForDisplay($coursename ?? '')."</a> &gt; ";
}
$curBreadcrumb .= "<a href=\"listusers.php?cid=$cid\">Roster</a> &gt; Login Grid";

$overwriteBody = 0;
$body = "";
$sections = array();
$secqs = '';

if (!isset($teacherid)) { // loaded by a NON-teacher
	$overwriteBody=1;
	$body = "You need to log in as a teacher to access this page";
} else { // PERMISSIONS ARE OK, PROCEED WITH PROCESSING
	$now = time();
	if (isset($_REQUEST['daterange'], $_REQUEST['sdate'], $_REQUEST['edate']) &&
		is_string($_REQUEST['sdate']) && is_string($_REQUEST['edate'])
	) {
		require_once "../includes/parsedatetime.php";
		$start = parsedatetime($_REQUEST['sdate'],'12:00am');
		$end = parsedatetime($_REQUEST['edate'],'11:59pm');
		if (($end-$start)/86400>365) {
			$start = $end-365*24*60*60;
		}
	} else if (isset($_GET['start']) && is_numeric($_GET['start']) && intval($_GET['start'])+7*24*60*60<=$now) {
		$start = intval($_GET['start']);
		$end = $start + 7*24*60*60;
	} else {
		$end = $now;
		$start = 86400*ceil(($now-$tzoffset*60)/86400)+$tzoffset*60-7*24*60*60;
	}
	$starttime = tzdate("M j, Y, g:i a", $start);
	$endtime = tzdate("M j, Y, g:i a", $end);
	$sdate = tzdate("m/d/Y",$start);
    $edate = tzdate("m/d/Y",$end);
    $downloadqs = "&download=true&daterange=go&sdate=".Sanitize::encodeUrlParam($sdate)."&edate=".Sanitize::encodeUrlParam($edate);

	$logins = array();
	$stm = $DBH->prepare("SELECT userid,logintime FROM imas_login_log WHERE courseid=:courseid AND logintime>=:start AND logintime<=:end");
	$stm->execute(array(':courseid'=>$cid, ':start'=>$start, ':end'=>$end));
	while ($row = $stm->fetch(PDO::FETCH_NUM)) {
		if (!isset($logins[$row[0]])) { $logins[$row[0]] = array(); }
		$day = floor(($row[1] - $start)/86400);
		if (!isset($logins[$row[0]][$day])) {
			$logins[$row[0]][$day] = 1;
		} else {
			$logins[$row[0]][$day]++;
		}
	}

	$dates = array();
	for ($time=$start;$time<$end;$time+=86400) {
		$dates[] = tzdate("n/d",$time);
	}

	$stm = $DBH->prepare("SELECT DISTINCT section FROM imas_students WHERE courseid=:courseid AND section IS NOT NULL ORDER BY section");
	$stm->execute(array(':courseid'=>$cid));
	$sections = $stm->fetchAll(PDO::FETCH_COLUMN, 0);
	// a saved filter may name a section that no longer exists
	if (!in_array($secfilter, $sections)) {
		$secfilter = -1;
	}

	// keep the displayed dates when changing sections
	if (isset($_REQUEST['daterange'])) {
		$secqs = "&daterange=go&sdate=".Sanitize::encodeUrlParam($sdate)."&edate=".Sanitize::encodeUrlParam($edate);
	} else if (isset($_GET['start'])) {
		$secqs = "&start=".intval($start);
	}

	$stus = array();
	$query = "SELECT iu.LastName,iu.FirstName,iu.id,imas_students.locked FROM imas_users as iu JOIN imas_students ON iu.id=imas_students.userid ";
    $query .= "WHERE imas_students.courseid=:courseid ";
    $qarr = array(':courseid'=>$cid);
    if ($secfilter != -1) {
        $query .= "AND imas_students.section=:section ";
        $qarr[':section'] = $secfilter;
    }
    $query .= "ORDER BY iu.LastName,iu.FirstName";
	$stm = $DBH->prepare($query);
    $stm->execute($qarr);
    $haslocked = false;
	while ($row = $stm->fetch(PDO::FETCH_NUM)) {
        $stus[] = array($row[0].', '.$row[1], $row[2], $row[3]);
        if ($row[3]>0) { 
            $haslocked = true;
        }
	}
} //END DATA MANIPULATION

/******* begin html output ********/
if (isset($_GET['download']) && $overwriteBody==0) {
	header('Content-type: text/csv');
	header("Content-Disposition: attachment; filename=\"logingrid-$cid.csv\"");
	header('Cache-Control: must-revalidate, post-check=0, pre-check=0');
	header('Pragma: public');

	echo _('Name');
	foreach ($dates as $date) {
		echo ','.$date;
	}
	echo "\n";
	$n = count($dates);
	foreach ($stus as $stu) {
		echo '"'.str_replace('"', '""', strip_tags($stu[0])).'"';
		for ($i=0;$i<$n;$i++) {
			echo ',';
			if (isset($logins[$stu[1]][$i])) {
				echo $logins[$stu[1]][$i];
			} else {
				echo 0;
			}
		}
		echo "\n";
	}
	exit;
}
$placeinhead = "<script type=\"text/javascript\" src=\"$staticroot/javascript/DatePicker.js\"></script>";
$placeinhead .= '<style type="text/css"> table.logingrid td {text-align: center; border-right:1px solid #ccc;} table.logingrid td.left {text-align: left;}</style>';
if ($overwriteBody==0) {
	$placeinhead .= '<script type="text/javascript">function chgsecfilter() {
		var sec = document.getElementById("secfiltersel").value;
		window.location = "logingrid.php?cid='.$cid.Sanitize::encodeStringForJavascript($secqs).'&secfilter=" + encodeURIComponent(sec);
	}</script>';
}
require_once "../header.php";
if ($overwriteBody==1) {
	echo $body;
} else {
?>
	<div class=breadcrumb><?php echo $curBreadcrumb ?></div>
	<div id="headerlogingrid" class="pagetitle"><h1>Login Grid View</h1></div>

	<div class="cpmid">
		<a href="logingrid.php?cid=<?php echo $cid . $downloadqs;?>">Download as CSV</a>
	</div>

	<form method="post" action="logingrid.php?cid=<?php echo $cid;?>">
	<p>Showing Number of Logins <?php echo "$starttime through $endtime";?></p>
	<p>
<?php
	echo '<a href="logingrid.php?cid='.$cid.'&start='.($start-7*24*60*60).'">Show previous week</a>. ';
	if ($end<$now) {
		echo '<a href="logingrid.php?cid='.$cid.'&start='.($start+7*24*60*60).'">Show following week</a>. ';
	}
?>
	Show <input type="text" class="dateinput" name="sdate" value="<?php echo $sdate;?>" aria-label="Start date">
	<button type="button" class="linkbutton" onClick="displayDatePicker('sdate', this); return false"><img src="<?php echo $staticroot;?>/img/cal.svg" alt="Calendar"/></button> through
	<input type="text" class="dateinput" name="edate" value="<?php echo $edate;?>" aria-label="End date">
	<button type="button" class="linkbutton" onClick="displayDatePicker('edate', this, 'sdate', 'start date'); return false"><img src="<?php echo $staticroot;?>/img/cal.svg" alt="Calendar"/></button>
	<button type="submit" name="daterange" value="go">Go</button></p>
    </form>
<?php
if ($haslocked) {
    echo '<p>';
    if ($hidelocked) {
        $newgbmode = gbmodeSet($gbmode, 'hidelocked', 0);
        echo '<a href="logingrid.php?cid='.$cid.'&gbmode='.$newgbmode.'">'._('Show locked students').'</a>';
    } else {
        $newgbmode = gbmodeSet($gbmode, 'hidelocked', 1);
        echo '<a href="logingrid.php?cid='.$cid.'&gbmode='.$newgbmode.'">'._('Hide locked students').'</a>';
    }
    echo '</p>';
}
?>

	<table class="gb logingrid" id="myTable">
	<thead>
	<tr>
	<th>Name<br><span class=small>View login log</span>
<?php
	if (count($sections)>0) {
		echo '<br><label for="secfiltersel">'._('Section').'</label> ';
		echo '<select id="secfiltersel" onchange="chgsecfilter()">';
		echo '<option value="-1"'.($secfilter==-1 ? ' selected' : '').'>'._('All').'</option>';
		foreach ($sections as $section) {
			echo '<option value="'.Sanitize::encodeStringForDisplay($section).'"'.($section==$secfilter ? ' selected' : '').'>';
			echo Sanitize::encodeStringForDisplay($section).'</option>';
		}
		echo '</select>';
	}
?>
	</th>
<?php
	foreach ($dates as $date) {
		echo '<th>'.$date.'</th>';
	}
?>
	</tr></thead>
	<tbody>
<?php
	$alt = 0;
	$n = count($dates);
	foreach ($stus as $stu) {
        if ($hidelocked && $stu[2] > 0) { continue;}
		if ($alt==0) {echo '<tr class="even">'; $alt=1;} else {echo '<tr class="odd">'; $alt=0;}
        echo '<td class="left"><a href="viewloginlog.php?cid='.$cid.'&uid='.Sanitize::onlyInt($stu[1]).'">';
        if ($stu[2] > 0) {
            echo '<span class="greystrike pii-full-name">'.Sanitize::encodeStringForDisplay($stu[0]).'</span>';
        } else {
            echo '<span class="pii-full-name">'.Sanitize::encodeStringForDisplay($stu[0]).'</span>';
        }
        echo '</a></td>';
		for ($i=0;$i<$n;$i++) {
            echo '<td>';
			if (isset($logins[$stu[1]][$i])) {
				echo $logins[$stu[1]][$i];
			} else {
				echo ' ';
            }
			echo '</td>';
		}
		echo '<tr/>';
	}
?>
	</tbody>
	</table>
	<p>Note:  Be aware that login sessions last for 24 hours, so if a student logins in Wednesday at 7pm and never
	closes their browser, they can continue using the same session on the same computer until 7pm Thursday.</p>
<?php
}
require_once "../footer.php";
?>
