<?php

if (!isset($userid)) { // prevent direct calls
	exit;
}
// Function to show calendar, used by showcalendar and courseshowitems

if (isset($_GET['calstart']) && isset($_GET['cid'])) {
	$cid = Sanitize::courseId($_GET['cid']);
	setsecurecookie("calstart".$cid, Sanitize::onlyInt($_GET['calstart']), 0, false);
	$_COOKIE["calstart".$cid] = Sanitize::onlyInt($_GET['calstart']);
}
if (isset($_GET['callength']) && isset($_GET['cid'])) {
	$cid = Sanitize::courseId($_GET['cid']);
	setsecurecookie("callength".$cid, Sanitize::onlyInt($_GET['callength']), 0, false);
	$_COOKIE["callength".$cid] = Sanitize::onlyInt($_GET['callength']);
}

require_once "filehandler.php";
require_once 'reqscorefuncs.php';
require_once 'sectiondates.php';

function showcalendar($refpage, $toprightheader = '') {
global $DBH;
global $imasroot,$cid,$userid,$teacherid,$latepasses,$urlmode, $latepasshrs, $myrights;
global $tzoffset, $tzname, $editingon, $exceptionfuncs, $courseUIver, $excused, $courseenddate;
global $calsection, $calsectionedit, $studentinfo, $studentid, $tutorid, $tutorsection;

// section whose dates are shown: set by showcalendar.php for instructor section view
// and view-as-student; otherwise the current student's (or section-limited tutor's) own section
if (!isset($calsection)) {
	if (!isset($teacherid) && isset($studentid) && !isset($_SESSION['stuview'])) {
		$calsection = trim((string) ($studentinfo['section'] ?? ''));
	} else if (!isset($teacherid) && isset($tutorid) && !empty($tutorsection)) {
		$calsection = $tutorsection;
	} else {
		$calsection = '';
	}
}
if (!isset($calsectionedit)) {
	$calsectionedit = false;
}
$secmap = loadSectionDates($cid, $calsection);
// items with section dates must not be dropped by default-date SQL prefilters
$secAids = array_map('intval', array_keys($secmap['A']));
$secFids = array_map('intval', array_keys($secmap['F']));
$secAor = count($secAids) > 0 ? ' OR ia.id IN ('.implode(',', $secAids).')' : '';
$secAor2 = count($secAids) > 0 ? ' OR id IN ('.implode(',', $secAids).')' : '';
$secFor = count($secFids) > 0 ? ' OR id IN ('.implode(',', $secFids).')' : '';

$now= intval(time());

if (!isset($_COOKIE['calstart'.$cid]) || $_COOKIE['calstart'.$cid] == 0) {
	$today = $now;
} else {
	$today = Sanitize::onlyInt($_COOKIE['calstart'.$cid]);
}

if (isset($_GET['calpageshift'])) {
	$pageshift = Sanitize::onlyInt($_GET['calpageshift']);
} else {
	$pageshift = 0;
}
if (!isset($_COOKIE['callength'.$cid])) {
	$callength = 4;
} else {
	$callength = Sanitize::onlyInt($_COOKIE['callength'.$cid]);
}
if (isset($_COOKIE['calview-'.$cid])) {
	$calview = Sanitize::onlyInt($_COOKIE['calview-'.$cid]);
} else {
	$calview = 0;
}
if (!isset($editingon)) {
	$editingon = false;
}

$today = $today + $pageshift*7*$callength*24*60*60;


$dayofweek = tzdate('w',$today);
$curmonum = tzdate('n',$today);
$dayofmo = tzdate('j',$today);
$curyr = tzdate('Y',$today);
if ($tzname=='') {
	$serveroffset = date('Z') + floor($tzoffset*60);
} else {
	$serveroffset = 0; //don't need this if user's timezone has been set
}
$midtoday = mktime(12,0,0,$curmonum,$dayofmo,$curyr)+$serveroffset;


$hdrs = array();
$ids = array();

$lastmo = '';
for ($i=0;$i<7*$callength;$i++) {
	$row = floor($i/7);
	$col = $i%7;

	list($thisyear,$thismo,$thisday,$thismonum,$datestr) = explode('|',tzdate('Y|M|j|n|l F j, Y',$midtoday - ($dayofweek - $i)*24*60*60));
	if ($thismo==$lastmo) {
		$hdrs[$row][$col] = $thisday;
	} else {
		$hdrs[$row][$col] = "$thismo $thisday";
		$lastmo = $thismo;
	}
	$ids[$row][$col] = "$thisyear-$thismonum-$thisday";

	$dates[$ids[$row][$col]] = $datestr;
}

?>


<?php
$address = $GLOBALS['basesiteurl'] . "/course/showcalendar.php?cid=$cid";
if (empty($_GET['ajax'])) {
echo '<script type="text/javascript">var calcallback = "'.$address.'";</script>';
echo '<div class=flexgroup><div class="center" style="flex-grow:1;">';
echo '<button type=button class="plain nopad" onclick="updatecal(-1,null,null)" aria-label="'.sprintf(_('Back %d weeks'),$callength).'">&lt; &lt;</button> ';
echo '<button type=button class="plain nopad" onclick="updatecal(0,0,null)">Now</button> ';
echo '<button type=button class="plain nopad" onclick="updatecal(1,null,null)" aria-label="'.sprintf(_('Forward %d weeks'),$callength).'">&gt; &gt;</button> ';

echo '</div>';

echo '<span class="calupdatenotice red"></span>';
echo '<label>Show <select id="callength" onchange="changecallength(this)" aria-label="'._('Number of weeks to display').'">';
for ($i=2;$i<26;$i++) {
	echo '<option value="'.$i.'" ';
	if ($i==$callength) {echo 'selected="selected"';}
	echo '>'.$i.'</option>';
}
echo '</select> weeks.</label> ';
echo '<button type=button onclick="setcalview(1);" class="sr-only showonfocus cala11y">'._('For improved accessibility, please use the Agenda view').'</button>';
echo '<div role=group aria-label="Calendar view">';
echo '<button type=button onclick="setcalview(0);" aria-selected="true" class="calview0">Calendar</button>';
echo '<button type=button onclick="setcalview(1);" aria-selected="false" class="calview1">Agenda</button>';
echo '</div>';
echo $toprightheader;
echo '</div> ';
}


$exlowertime = intval(mktime(0,0,0,$curmonum,$dayofmo - $dayofweek,$curyr)+$serveroffset);
$lowertime = intval(max($now,$exlowertime));
$uppertime = intval(mktime(0,0,0,$curmonum,$dayofmo - $dayofweek + 7*$callength,$curyr)+$serveroffset);

$exceptions = array();
$forumexceptions = array();
if (!isset($teacherid)) {
	$stm = $DBH->prepare("SELECT assessmentid,startdate,enddate,islatepass,is_lti,waivereqscore,itemtype FROM imas_exceptions WHERE userid=:userid");
	$stm->execute(array(':userid'=>$userid));
	while ($row = $stm->fetch(PDO::FETCH_ASSOC)) {
		if ($row['enddate'] > $courseenddate && $row['islatepass'] > 0) {
			$row['enddate'] = $courseenddate;
		}
		if ($row['itemtype']=='A') {
			$exceptions[$row['assessmentid']] = $row;
		} else if ($row['itemtype']=='F' || $row['itemtype']=='P' || $row['itemtype']=='R') {
			$forumexceptions[$row['assessmentid']] = $row;
		}
	}
}
if (!isset($excused) && !isset($teacherid)) {
    $excused = array();
    $query = 'SELECT type,typeid FROM imas_excused WHERE courseid=? AND userid=?';
    $stm = $DBH->prepare($query);
    $stm->execute(array($cid, $userid));
    while ($line = $stm->fetch(PDO::FETCH_ASSOC)) {
        $excused[$line['type'].$line['typeid']] = 1;
    }
}

$byid = array();
$k = 0;
$bestscores_stm = null;
if ($latepasses > 0 && $courseUIver > 1) {
	$query = 'SELECT ia.id,ia.name,ia.startdate,ia.enddate,ia.LPcutoff,ia.reviewdate,ia.date_by_lti,';
	$query .= 'ia.gbcategory,ia.reqscorejson,ia.reqscoretype,ia.timelimit,';
	$query .= 'ia.allowlate,ia.caltag,ia.calrtag,ia.ver,iar.status ';
	$query .= 'FROM imas_assessments AS ia LEFT JOIN imas_assessment_records AS iar ';
	$query .= 'ON ia.id=iar.assessmentid AND iar.userid=:uid WHERE ia.avail=1 AND ';
	$query .= 'ia.date_by_lti<>1 AND ia.courseid=:courseid AND (ia.enddate<2000000000'.$secAor.') ORDER BY ia.name';
	$stm = $DBH->prepare($query);
	$stm->execute(array(':courseid'=>$cid, ':uid'=>$userid));
} else {
	$stm = $DBH->prepare("SELECT id,name,startdate,enddate,LPcutoff,reviewdate,date_by_lti,gbcategory,reqscorejson,reqscoretype,timelimit,allowlate,caltag,calrtag,ver FROM imas_assessments WHERE avail=1 AND date_by_lti<>1 AND courseid=:courseid AND (enddate<2000000000$secAor2) ORDER BY name");
	$stm->execute(array(':courseid'=>$cid));
}
while ($row = $stm->fetch(PDO::FETCH_ASSOC)) {
	$row = applySectionAssess($row, $secmap);
	$canundolatepass = false;
	$canuselatepass = false;

	// if caltag == 'use_name', display the assessment name
	if ($row['caltag'] == 'use_name') {
		// truncate name, if needed
		$row['caltag'] = strlen($row['name']) > 40 ? substr($row['name'], 0, 40) . '...' : $row['name'];
	}

	if (isset($exceptions[$row['id']])) {
		list($useexception, $canundolatepass, $canuselatepass) = $exceptionfuncs->getCanUseAssessException($exceptions[$row['id']], $row);
		if ($useexception) {
			$row['startdate'] = $exceptions[$row['id']]['startdate'];
			$row['enddate'] = $exceptions[$row['id']]['enddate'];
		}
	} else {
		$canuselatepass = $exceptionfuncs->getCanUseAssessLatePass($row);
	}
	if (isset($row['status']) && ($row['status']&32)==32) {
		$canuselatepass = 0;
	}
	//2: start, 3: end, 4: review
	//if enddate past end of calendar
	if (!$editingon && $row['enddate']>$uppertime && ($row['reviewdate']==0 || $row['reviewdate']>$uppertime || $row['reviewdate']<$row['enddate'])) {
		continue;
	}
	//if enddate is past, and reviewdate is past end of calendar
	if (!$editingon && $row['enddate']<$now && $row['reviewdate']>$uppertime) {
		//continue;
	}
	//echo "{$row['name']}, {$row['enddate']}, $uppertime, {$row['reviewdate']}<br/>";
	//if startdate is past now
	if (!$editingon && ($row['startdate']>$now && !isset($teacherid))) {
		//continue; //TODO:  change this for greyed out
	}
	//if past reviewdate
	if (!$editingon && $row['reviewdate']>0 && $now>$row['reviewdate'] && !isset($teacherid)) { //if has reviewdate and we're past it   //|| ($now>$row['enddate'] && $row['reviewdate']==0)
		//continue;
	}
	if ($row['startdate'] > $now) {
		$status = 1;  //before the start date
	} else if ($now > $row['enddate']) {
		$status = 2;  //after the end date
	} else {
		$status = 0;  //avail now
	}

	$showgrayedout = false;

	$preReqNote = '';
	if (!isset($teacherid) && $status < 2 && $row['reqscorejson']!='' && 
        (!isset($exceptions[$row['id']]) || ($exceptions[$row['id']]['waivereqscore']&1)==0)
	) {
		[$meetsPrereq, $prereqstr] = meetsReqScore(json_decode($row['reqscorejson'],true), true);
        $preReqNote = '<span class="small">' . _('Prerequisite: ') . Sanitize::encodeStringForDisplay($prereqstr).'</span>';
        if (!$meetsPrereq) {
			if ($row['reqscoretype']&1) {
				$showgrayedout = true;
			} else {
				continue;
			}
		}  
	}

	if ($row['reviewdate']<$uppertime && $row['reviewdate']>$exlowertime && (($row['reviewdate']>0 && $now>$row['enddate']) || $editingon)) { //has review, and we're past enddate
		list($moday,$time) = explode('~',tzdate('Y-n-j~g:i a',$row['reviewdate']));
		$row['name'] = htmlentities($row['name'], ENT_COMPAT | ENT_HTML401, "UTF-8", false);
		$tag = htmlentities($row['calrtag'], ENT_COMPAT | ENT_HTML401, "UTF-8", false);
		if ($editingon) {$colors='';} else {if ($now<$row['reviewdate']) { $colors = '#99f';} else {$colors = '#ccc';}}
		$json = array(
			"type"=>"AR",
			"typeref"=>$row['id'],
			"time"=>$time,
			"tag"=>$tag,
			"color"=> $colors,
			"name"=> $row['name'],
			'ver'=> $row['ver']
		);
		if ($now<$row['reviewdate'] || isset($teacherid)) {
			$json['id'] = $row['id'];
		}
		if (isset($teacherid)) {
			$json['editlink'] = true;
		}
		//if (($row['enddate']<$uppertime && $row['enddate']>$exlowertime) || $editingon) {  //if going to do a second tag, need to increment.
			$byid['AR'.$row['id']] = array($moday,$tag,$colors,$json,$row['name'],($now>$row['reviewdate'])?2:0);
		//}
	}
	$tag = htmlentities($row['caltag'], ENT_COMPAT | ENT_HTML401, "UTF-8", false);
	if ($row['enddate']<$uppertime && $row['enddate']>$exlowertime) {// taking out "hide if past due" && ($now<$row['enddate'] || isset($teacherid))) {
		/*if (isset($gbcats[$row['gbcategory']])) {
			$tag = $gbcats[$row['gbcategory']];
		} else {
			$tag = '?';
		}*/

		if ($canuselatepass && !$showgrayedout) {
			$lp = 1;
		} else {
			$lp = 0;
		}


		if ($canundolatepass && !$showgrayedout) {
			$ulp = 1;
		} else {
			$ulp = 0;
		}
		list($moday,$time) = explode('~',tzdate('Y-n-j~g:i a',$row['enddate']));
		$row['name'] = htmlentities($row['name'], ENT_COMPAT | ENT_HTML401, "UTF-8", false);
		if ($showgrayedout) {
			$colors = '#ccc';
			$row['name'] .= ' '. $preReqNote;
		} else {
			$colors = makecolor2($row['startdate'],$row['enddate'],$now);
		}
		if ($editingon) {$colors='';}

		$json = array(
			"type"=>"AE",
			"typeref"=>$row['id'],
			"time"=>$time,
			"tag"=>$tag,
			"color"=> $colors,
			"allowlate"=>$lp,
			"undolate"=>$ulp,
			"name"=> $row['name'],
            'ver'=> $row['ver'],
            'excused' => !empty($excused['A'.$row['id']])? 1 : 0
		);
		if ($now<$row['enddate'] || $row['reviewdate']>$now || isset($teacherid) || $lp==1) {
			$json['id'] = $row['id'];
		}
		if ((($now>$row['enddate'] && $now>$row['reviewdate']) || $showgrayedout || $now<$row['startdate'])
			&& !isset($teacherid)
		) {
			$json['inactive']=true;
		}
		if ($row['timelimit']!=0 && $row['ver']==1) {
			$json['timelimit']=true;
		}
		if (isset($teacherid)) {
			$json['editlink'] = true;
		}
		$byid['AE'.$row['id']] = array($moday,$tag,$colors,$json,$row['name'],$status);
	}
	if ($editingon && $row['startdate']>$exlowertime && $row['startdate']<$uppertime) {
		$json = array(
			"type"=>"AS",
			"typeref"=>$row['id'],
			"tag"=>$tag,
			"name"=> $row['name'],
			'ver'=> $row['ver']
		);
		$byid['AS'.$row['id']] = array(tzdate('Y-n-j',$row['startdate']) ,$tag,'',$json,$row['name'],$status);
	}
}
// 4/4/2011, changing tthis to code block below.  Not sure why change on 10/23 was made :/
//if (isset($teacherid)) {
	//$query = "SELECT id,title,enddate,text,startdate,oncal,caltag,avail FROM imas_inlinetext WHERE ((oncal=2 AND enddate>$exlowertime AND enddate<$uppertime) OR (oncal=1 AND startdate<$uppertime AND startdate>$exlowertime)) AND (avail=1 OR (avail=2 AND startdate>0)) AND courseid='$cid'";
//} else {
//	$query = "SELECT id,title,enddate,text,startdate,oncal,caltag FROM imas_inlinetext WHERE ((oncal=2 AND enddate>$lowertime AND enddate<$uppertime AND startdate<$now) OR (oncal=1 AND startdate<$now AND startdate>$exlowertime)) AND avail=1 AND courseid='$cid'";  //chg 10/23/09: replace $now with $uppertime
//}

if (isset($teacherid)) {
	$stm = $DBH->prepare("SELECT id,title,enddate,text,startdate,oncal,caltag,avail FROM imas_inlinetext WHERE ((oncal=2 AND enddate>$exlowertime AND enddate<$uppertime) OR (oncal=1 AND startdate<$uppertime AND startdate>$exlowertime)) AND (avail=1 OR (avail=2 AND startdate>0)) AND courseid=:courseid");
	$stm->execute(array(':courseid'=>$cid));
} else {
	$query = "SELECT id,title,enddate,text,startdate,oncal,caltag,avail FROM imas_inlinetext WHERE ";
	$query .= "((avail=1 AND ((oncal=2 AND enddate>$exlowertime AND enddate<$uppertime AND startdate<$now) OR (oncal=1 AND startdate<$now AND startdate>$exlowertime))) OR ";
	$query .= "(avail=2 AND startdate<$uppertime AND startdate>$exlowertime)) AND courseid=:courseid";
	$stm = $DBH->prepare($query); //times were calcualated in flow - safe
	$stm->execute(array(':courseid'=>$cid));
}
while ($row = $stm->fetch(PDO::FETCH_NUM)) {
	if ($row[1]=='##hidden##') {
		$row[1] = preg_replace('/\s+/',' ',strip_tags($row[3]));
		if (strlen($row[1])>25) {
			$row[1] = substr($row[1],0,25).'...';
		}
	}
	if ($row[5]==1) {
		list($moday,$time) = explode('~',tzdate('Y-n-j~g:i a',$row[4]));
		if ($row[7]==2) {
			$datefield = 'O';
		} else {
			$datefield = 'S';
		}
	} else {
		list($moday,$time) = explode('~',tzdate('Y-n-j~g:i a',$row[2]));
		$datefield = 'E';
	}
	if ($row[7]==2) { //avail always, so avail now
		$status = 0;  //avail now
	} else if ($row[4] > $now) {
		$status = 1;  //before the start date
	} else if ($now > $row[2]) {
		$status = 2;  //after the end date
	} else {
		$status = 0;  //avail now
	}
	$row[1] = htmlentities($row[1], ENT_COMPAT | ENT_HTML401, "UTF-8", false);
	$colors = makecolor2($row[4],$row[2],$now);
	if ($row[7]==2) {
		$colors = "#0f0";
	}
	if ($editingon) {$colors='';}
	$tag = htmlentities($row[6], ENT_COMPAT | ENT_HTML401, "UTF-8", false);
	$json = array(
		"type"=>"I".$datefield,
		"typeref"=>$row[0],
		"folder"=>"@@@",
		"time"=>$time,
		"id"=>$row[0],
		"tag"=>$tag,
		"color"=> $colors,
		"name"=> $row[1]
	);
	if (isset($teacherid)) {
		$json['editlink'] = true;
	}
	$byid['I'.$datefield.$row[0]] = array($moday,$tag,$colors,$json,$row[1],$status);

	if ($editingon && $datefield != 'O' && $row[7]==1) {
		if ($datefield=='S' && $row[2]>$exlowertime && $row[2]<$uppertime) {
			$json = array(
				"type"=>"IE",
				"typeref"=>$row[0],
				"tag"=>$tag,
				"name"=> $row[1]
			);
			$byid['IE'.$row[0]] = array(tzdate('Y-n-j',$row[2]),$tag,$colors,$json,$row[1],$status);
		} else if ($datefield=='E' && $row[4]>$exlowertime && $row[4]<$uppertime) {
			$json = array(
				"type"=>"IS",
				"typeref"=>$row[0],
				"tag"=>$tag,
				"name"=> $row[1]
			);
			$byid['IS'.$row[0]] = array(tzdate('Y-n-j',$row[4]),$tag,$colors,$json,$row[1],$status);
		}
	}

}
//$query = "SELECT id,title,enddate,text,startdate,oncal,caltag FROM imas_linkedtext WHERE ((oncal=2 AND enddate>$lowertime AND enddate<$uppertime AND startdate<$now) OR (oncal=1 AND startdate<$now AND startdate>$exlowertime)) AND avail=1 AND courseid='$cid'";
if (isset($teacherid)) {
	$query = "SELECT id,title,enddate,text,startdate,oncal,caltag,avail,target,(SELECT ver FROM imas_linked_files WHERE imas_linked_files.id=imas_linkedtext.fileid) AS filever FROM imas_linkedtext WHERE ((oncal=2 AND enddate>$exlowertime AND enddate<$uppertime) OR (oncal=1 AND startdate<$uppertime AND startdate>$exlowertime)) AND (avail=1 OR (avail=2 AND startdate>0)) AND courseid=:courseid ORDER BY title";
} else {
	$query = "SELECT id,title,enddate,text,startdate,oncal,caltag,avail,target,(SELECT ver FROM imas_linked_files WHERE imas_linked_files.id=imas_linkedtext.fileid) AS filever FROM imas_linkedtext WHERE ";
	$query .= "((avail=1 AND ((oncal=2 AND enddate>$exlowertime AND enddate<$uppertime AND startdate<$now) OR (oncal=1 AND startdate<$now AND startdate>$exlowertime))) OR ";
	$query .= "(avail=2 AND startdate<$uppertime AND startdate>$exlowertime)) AND courseid=:courseid ORDER BY title";
}
$stm = $DBH->prepare($query); //times were calcualated in flow - safe
$stm->execute(array(':courseid'=>$cid));
while ($row = $stm->fetch(PDO::FETCH_NUM)) {
	if ($row[5]==1) {
		list($moday,$time) = explode('~',tzdate('Y-n-j~g:i a',$row[4]));
		if ($row[7]==2) {
			$datefield = 'O';
		} else {
			$datefield = 'S';
		}
	} else {
		list($moday,$time) = explode('~',tzdate('Y-n-j~g:i a',$row[2]));
		$datefield = 'E';
	}
	if ($row[7]==2) { //avail always, so avail now
		$status = 0;  //avail now
	} else if ($row[4] > $now) {
		$status = 1;  //before the start date
	} else if ($now > $row[2]) {
		$status = 2;  //after the end date
	} else {
		$status = 0;  //avail now
	}
	$row[1] = htmlentities($row[1], ENT_COMPAT | ENT_HTML401, "UTF-8", false);
	 if ((substr($row[3],0,4)=="http") && (strpos($row[3]," ")===false)) { //is a web link
		   $alink = trim($row[3]);
	   } else if (substr($row[3],0,5)=="file:") {
		   $filename = substr(strip_tags($row[3]),5);
		   $alink = getcoursefileurl($filename, false, $row[9]);
	   } else {
		   $alink = '';
	   }
	$colors = makecolor2($row[4],$row[2],$now);
	if ($row[7]==2) {
		$colors = "#0f0";
	}
	if ($editingon) {$colors='';}
	$tag = htmlentities($row[6], ENT_COMPAT | ENT_HTML401, "UTF-8", false);
	$alink = htmlentities($alink, ENT_COMPAT | ENT_HTML401, "UTF-8", false);

	$json = array(
		"type"=>"L".$datefield,
		"typeref"=>$row[0],
		"time"=>$time,
		"name"=> $row[1],
		"link"=>$alink,
		"target"=>$row[8],
		"tag"=>$tag,
		"color"=> $colors
	);
	if (isset($teacherid)) {
		$json['editlink'] = true;
	}
	if (isset($teacherid) || ($now<$row[2] && $now>$row[4]) || $row[7]==2) {
		$json['id'] = $row[0];
	}


	$byid['L'.$datefield.$row[0]] = array($moday,$tag,$colors,$json,$row[1],$status);
	if ($editingon && $datefield != 'O' && $row[7]==1) {
		if ($datefield=='S' && $row[2]>$exlowertime && $row[2]<$uppertime) {
			$json = array(
				"type"=>"LE",
				"typeref"=>$row[0],
				"tag"=>$tag,
				"name"=> $row[1]
			);
			$byid['LE'.$row[0]] = array(tzdate('Y-n-j',$row[2]),$tag,$colors,$json,$row[1],$status);
		} else if ($datefield=='E' && $row[4]>$exlowertime && $row[4]<$uppertime) {
			$json = array(
				"type"=>"LS",
				"typeref"=>$row[0],
				"tag"=>$tag,
				"name"=> $row[1]
			);
			$byid['LS'.$row[0]] = array(tzdate('Y-n-j',$row[4]),$tag,$colors,$json,$row[1],$status);
		}
	}
}

if (isset($teacherid)) {
	$query = "SELECT id,name,enddate,startdate,caltag,avail FROM imas_drillassess WHERE (enddate>$exlowertime AND enddate<$uppertime) AND avail=1 AND courseid=:courseid ORDER BY name";
} else {
	$query = "SELECT id,name,enddate,startdate,caltag,avail FROM imas_drillassess WHERE ";
	$query .= "avail=1 AND (enddate>$exlowertime AND enddate<$uppertime) ";
	$query .= "AND courseid=:courseid ORDER BY name";
}
$stm = $DBH->prepare($query); //times were calcualated in flow - safe
$stm->execute(array(':courseid'=>$cid));
while ($row = $stm->fetch(PDO::FETCH_NUM)) {
	list($moday,$time) = explode('~',tzdate('Y-n-j~g:i a',$row[2]));
	if ($row[3] > $now) {
		$status = 1;  //before the start date
	} else if ($now > $row[2]) {
		$status = 2;  //after the end date
	} else {
		$status = 0;  //avail now
	}
	$row[1] = htmlentities($row[1], ENT_COMPAT | ENT_HTML401, "UTF-8", false);

	$colors = makecolor2($row[3],$row[2],$now);
	if ($row[5]==2) {
		$colors = "#0f0";
	}
	if ($editingon) {$colors='';}
	$tag = htmlentities($row[4], ENT_COMPAT | ENT_HTML401, "UTF-8", false);

	$json = array(
		"type"=>"DE",
		"typeref"=>$row[0],
		"time"=>$time,
		"name"=> $row[1],
		"tag"=>$tag,
		"color"=> $colors
	);
	if (isset($teacherid)) {
		$json['editlink'] = true;
	}

	$byid['DE'.$row[0]] = array($moday,$tag,$colors,$json,$row[1],$status);
	if ($editingon && $row[3]>$exlowertime && $row[3]<$uppertime) {
		$json = array(
			"type"=>"DS",
			"typeref"=>$row[0],
			"tag"=>$tag,
			"name"=> $row[1]
		);
		$byid['DS'.$row[0]] = array(tzdate('Y-n-j',$row[3]),$tag,'',$json,$row[1],$status);
	}
}

if ($editingon) {
    $query = "SELECT id,name,postby,replyby,startdate,enddate,caltag,allowlate FROM imas_forums WHERE (enddate>$exlowertime OR avail=2$secFor) AND avail>0 AND courseid=:courseid ORDER BY name";
} else {
    $query = "SELECT id,name,postby,replyby,startdate,enddate,caltag,allowlate FROM imas_forums WHERE avail>0 AND courseid=:courseid ORDER BY name";
	// removed to allow for exceptions:
	// (enddate>$exlowertime OR avail=2) AND ((postby>$exlowertime AND postby<$uppertime) OR (replyby>$exlowertime AND replyby<$uppertime)) AND 
}
$stm = $DBH->prepare($query); //times were calcualated in flow - safe
$stm->execute(array(':courseid'=>$cid));
while ($row = $stm->fetch(PDO::FETCH_ASSOC)) {
	$row = applySectionForum($row, $secmap);
	if (($row['startdate']>$now && !isset($teacherid))) {
		//continue;
	}
	if ($row['startdate'] > $now) {
		$status = 1;  //before the start date
	} else if ($now > $row['enddate']) {
		$status = 2;  //after the end date
	} else {
		$status = 0;  //avail now
	}
	//check for exception
	list($canundolatepassP, $canundolatepassR, $canundolatepass, $canuselatepassP, $canuselatepassR, $row['postby'], $row['replyby'], $row['enddate']) = $exceptionfuncs->getCanUseLatePassForums(isset($forumexceptions[$row['id']])?$forumexceptions[$row['id']]:null, $row);

	list($posttag,$replytag) = explode('--',$row['caltag']);
	$posttag = htmlentities($posttag, ENT_COMPAT | ENT_HTML401, "UTF-8", false);
	$replytag = htmlentities($replytag, ENT_COMPAT | ENT_HTML401, "UTF-8", false);
	$row['name'] = htmlentities($row['name'], ENT_COMPAT | ENT_HTML401, "UTF-8", false);
	if (($editingon && $row['postby']!=2000000000) ||
		($row['postby']>$exlowertime && $row['postby']<$uppertime)) { //($row['postby']>$now || isset($teacherid))

		list($moday,$time) = explode('~',tzdate('Y-n-j~g:i a',$row['postby']));
		$colors = makecolor2($row['startdate'],$row['postby'],$now);
		if ($editingon) {$colors='';}

		$json = array(
			"type"=>"FP",
			"typeref"=>$row['id'],
			"time"=>$time,
			"id"=>$row['id'],
			"allowlate"=>$canuselatepassP?1:0,
			"undolate"=>$canundolatepassP?1:0,
			"name"=> $row['name'],
			"color"=>$colors,
			"tag"=>$posttag
		);
		if (isset($teacherid)) {
			$json['editlink'] = true;
		}
		if ($status != 0) {
			$json['inactive'] = true;
		}
		$byid['FP'.$row['id']] = array($moday,$posttag,$colors,$json,$row['name'],$status);
	}
	if (($editingon && $row['replyby']!=2000000000) ||
		($row['replyby']>$exlowertime && $row['replyby']<$uppertime)) { //($row['replyby']>$now || isset($teacherid))
		list($moday,$time) = explode('~',tzdate('Y-n-j~g:i a',$row['replyby']));
		$colors = makecolor2($row['startdate'],$row['replyby'],$now);
		if ($editingon) {$colors='';}

		$json = array(
			"type"=>"FR",
			"typeref"=>$row['id'],
			"time"=>$time,
			"id"=>$row['id'],
			"allowlate"=>$canuselatepassR?1:0,
			"undolate"=>$canundolatepassR?1:0,
			"name"=> $row['name'],
			"color"=>$colors,
			"tag"=>$replytag
		);
		if (isset($teacherid)) {
			$json['editlink'] = true;
		}
		if ($status != 0) {
			$json['inactive'] = true;
		}
		$byid['FR'.$row['id']] = array($moday,$replytag,$colors,$json,$row['name'],$status);
	}
	$tag = substr($row['caltag'],0,8);
	if ($editingon && $row['startdate']>$exlowertime && $row['startdate']<$uppertime) {
		$json = array(
			"type"=>"FS",
			"typeref"=>$row['id'],
			"tag"=>"F",
			"name"=> $row['name']
		);
		$byid['FS'.$row['id']] = array(tzdate('Y-n-j',$row['startdate']),$tag,'',$json,$row['name'],$status);
	}
	if ($editingon && $row['enddate']>$exlowertime && $row['enddate']<$uppertime) {
		$json = array(
			"type"=>"FE",
			"typeref"=>$row['id'],
			"tag"=>"F",
			"name"=> $row['name']
		);
		$byid['FE'.$row['id']] = array(tzdate('Y-n-j',$row['enddate']),$tag,'',$json,$row['name'],$status);
	}
}
$stm = $DBH->prepare("SELECT itemorder FROM imas_courses WHERE id=:id");
$stm->execute(array(':id'=>$cid));
$itemorder = unserialize($stm->fetchColumn(0));
$itemsimporder = array();
$itemfolder = array();
$hiddenitems = array();
$greyitems = array();

flattenitems($itemorder,$itemsimporder,$itemfolder,$hiddenitems,$greyitems,'0');

$itemsassoc = array();
$stm = $DBH->prepare("SELECT id,itemtype,typeid FROM imas_items WHERE courseid=:courseid");
$stm->execute(array(':courseid'=>$cid));
while ($row = $stm->fetch(PDO::FETCH_NUM)) {
	$itemsassoc[$row[0]] = array($row[1],$row[2]);
}

$assess = array();
$colors = array();
$tags = array();
$names = array();
$itemidref = array();
$k = 0;
foreach ($itemsimporder as $item) {
	if (isset($hiddenitems[$item]) && empty($greyitems[$item]) && !isset($teacherid)) {
		//skip over any items in a hidden folder or future not-yet-open folder if it's a student
		continue;
	}
    if (!isset($itemsassoc[$item])) { continue; } // itemorder error?
    
	if ($itemsassoc[$item][0]=='Assessment') {
		foreach (array('S','E','R') as $datetype) {
			if (isset($byid['A'.$datetype.$itemsassoc[$item][1]])) {
				if ($byid['A'.$datetype.$itemsassoc[$item][1]][5]>0 && !isset($teacherid) && $datetype=='S') {
					continue;  //always skip start date when not avail
				}
				if (($greyitems[$item]&$byid['A'.$datetype.$itemsassoc[$item][1]][5])==0 && $byid['A'.$datetype.$itemsassoc[$item][1]][5]==1 && !isset($teacherid)) {
					continue;  //only skip if before the start date - always show after due date
				}
				$moday = $byid['A'.$datetype.$itemsassoc[$item][1]][0];
				$itemidref[$k] = 'A'.$datetype.$itemsassoc[$item][1];
				$tags[$k] = $byid['A'.$datetype.$itemsassoc[$item][1]][1];
				$colors[$k] = $byid['A'.$datetype.$itemsassoc[$item][1]][2];
				$assess[$moday][$k] = $byid['A'.$datetype.$itemsassoc[$item][1]][3];
				$names[$k] = $byid['A'.$datetype.$itemsassoc[$item][1]][4];
				//if (($greyitems[$item]&$byid['A'.$datetype.$itemsassoc[$item][1]][5])>0 && !isset($teacherid)) {
				if (!$editingon && (($byid['A'.$datetype.$itemsassoc[$item][1]][5]>0 && !isset($teacherid)) || isset($hiddenitems[$item]))) {  //hide link and grey if not current
					$colors[$k] = '#ccc';
					$assess[$moday][$k]['color'] = '#ccc';
				}
				$k++;
			}
		}
	} else if ($itemsassoc[$item][0]=='Forum') {
		foreach (array('S','E','P','R') as $datetype) {
			if (isset($byid['F'.$datetype.$itemsassoc[$item][1]])) {
				if ($byid['F'.$datetype.$itemsassoc[$item][1]][5]>0 && !isset($teacherid) && ($datetype=='S' || $datetype=='E')) {
					continue;  //always skip start and end dates when not avail
				}
				if (($greyitems[$item]&$byid['F'.$datetype.$itemsassoc[$item][1]][5])==0 && $byid['F'.$datetype.$itemsassoc[$item][1]][5]==1
					&& !isset($teacherid)) {
					continue; //only skip if before the start date - always show after postby/replyby date
				}
				$moday = $byid['F'.$datetype.$itemsassoc[$item][1]][0];
				$itemidref[$k] = 'F'.$datetype.$itemsassoc[$item][1];
				$tags[$k] = $byid['F'.$datetype.$itemsassoc[$item][1]][1];
				$colors[$k] = $byid['F'.$datetype.$itemsassoc[$item][1]][2];
				$assess[$moday][$k] = $byid['F'.$datetype.$itemsassoc[$item][1]][3];
				$names[$k] = $byid['F'.$datetype.$itemsassoc[$item][1]][4];
				if (!$editingon && (($byid['F'.$datetype.$itemsassoc[$item][1]][5]>0 && !isset($teacherid)) || isset($hiddenitems[$item]))) {
					$colors[$k] = '#ccc';
                    $assess[$moday][$k]['color'] = '#ccc';
				}
				$k++;
			}
		}
	} else if ($itemsassoc[$item][0]=='InlineText') {
		foreach (array('S','E','O') as $datetype) {
			if (isset($byid['I'.$datetype.$itemsassoc[$item][1]])) {
				if ($byid['I'.$datetype.$itemsassoc[$item][1]][5]>0 && !isset($teacherid)) { //if not available, skip
					continue;
				}
				$moday = $byid['I'.$datetype.$itemsassoc[$item][1]][0];
				$itemidref[$k] = 'I'.$datetype.$itemsassoc[$item][1];
				$tags[$k] = $byid['I'.$datetype.$itemsassoc[$item][1]][1];
				$colors[$k] = $byid['I'.$datetype.$itemsassoc[$item][1]][2];
				if (isset($itemfolder[$item]) && isset($byid['I'.$datetype.$itemsassoc[$item][1]][3]['folder'])) {
					$byid['I'.$datetype.$itemsassoc[$item][1]][3]['folder'] = str_replace('@@@',$itemfolder[$item],$byid['I'.$datetype.$itemsassoc[$item][1]][3]['folder']);
				}
				$assess[$moday][$k] = $byid['I'.$datetype.$itemsassoc[$item][1]][3];
				$names[$k] = $byid['I'.$datetype.$itemsassoc[$item][1]][4];
				if (!$editingon) {
					if (($greyitems[$item]&$byid['I'.$datetype.$itemsassoc[$item][1]][5])>0 && !isset($teacherid)) {
						$colors[$k] = '#ccc';
						$assess[$moday][$k]['color'] = '#ccc';
						unset($assess[$moday][$k]['id']);
					} else if (isset($hiddenitems[$item])) {
						$colors[$k] = '#ccc';
						$assess[$moday][$k]['color'] = '#ccc';
					}
				}
				$k++;
			}
		}
	} else if ($itemsassoc[$item][0]=='LinkedText') {
		foreach (array('S','E','O') as $datetype) {
			if (isset($byid['L'.$datetype.$itemsassoc[$item][1]])) {
				if ($byid['L'.$datetype.$itemsassoc[$item][1]][5]>0 && !isset($teacherid)) { //if not available, skip
					continue;
				}
				$moday = $byid['L'.$datetype.$itemsassoc[$item][1]][0];
				$itemidref[$k] = 'L'.$datetype.$itemsassoc[$item][1];
				$tags[$k] = $byid['L'.$datetype.$itemsassoc[$item][1]][1];
				$colors[$k] = $byid['L'.$datetype.$itemsassoc[$item][1]][2];
				$assess[$moday][$k] = $byid['L'.$datetype.$itemsassoc[$item][1]][3];
				$names[$k] = $byid['L'.$datetype.$itemsassoc[$item][1]][4];
				if (!$editingon) {
					if (($greyitems[$item]&$byid['L'.$datetype.$itemsassoc[$item][1]][5])>0 && !isset($teacherid)) {
						$colors[$k] = '#ccc';
						$assess[$moday][$k]['color'] = '#ccc';
						unset($assess[$moday][$k]['id']);
					} else if (isset($hiddenitems[$item])) {
						$colors[$k] = '#ccc';
						$assess[$moday][$k]['color'] = '#ccc';
					}
				}
				$k++;
			}
		}
	} else if ($itemsassoc[$item][0]=='Drill') {
		foreach (array('S','E') as $datetype) {
			if (isset($byid['D'.$datetype.$itemsassoc[$item][1]])) {
				if (($greyitems[$item]&$byid['D'.$datetype.$itemsassoc[$item][1]][5])==0 && $byid['D'.$datetype.$itemsassoc[$item][1]][5]>0 && !isset($teacherid)) {
					continue;
				}
				$moday = $byid['D'.$datetype.$itemsassoc[$item][1]][0];
				$itemidref[$k] = 'D'.$datetype.$itemsassoc[$item][1];
				$tags[$k] = $byid['D'.$datetype.$itemsassoc[$item][1]][1];
				$colors[$k] = $byid['D'.$datetype.$itemsassoc[$item][1]][2];
				$assess[$moday][$k] = $byid['D'.$datetype.$itemsassoc[$item][1]][3];
				$names[$k] = $byid['D'.$datetype.$itemsassoc[$item][1]][4];
				if (!$editingon) {
					if (($greyitems[$item]&$byid['D'.$datetype.$itemsassoc[$item][1]][5])>0 && !isset($teacherid)) {
						$colors[$k] = '#ccc';
						$assess[$moday][$k]['color'] = '#ccc';
						unset($assess[$moday][$k]['id']);
					} else if (isset($hiddenitems[$item])) {
						$colors[$k] = '#ccc';
						$assess[$moday][$k]['color'] = '#ccc';
					}
				}
				$k++;
			}
		}
	}

}

$stm = $DBH->prepare("SELECT title,tag,date,id FROM imas_calitems WHERE date>$exlowertime AND date<$uppertime and courseid=:courseid ORDER BY title");
$stm->execute(array(':courseid'=>$cid));
while ($row = $stm->fetch(PDO::FETCH_NUM)) {
	list($moday,$time) = explode('~',tzdate('Y-n-j~g:i a',$row[2]));
	$row[0] = htmlentities($row[0], ENT_COMPAT | ENT_HTML401, "UTF-8", false);
	$row[1] = htmlentities($row[1], ENT_COMPAT | ENT_HTML401, "UTF-8", false);
	$assess[$moday][$k] = array(
		"type"=>"CD",
		"typeref"=>$row[3],
		"time"=>$time,
		"tag"=>$row[1],
		"name"=> $row[0]
	);

	$tags[$k] = $row[1];
	$names[$k] = $row[0];
	$colors[$k]='';
	$itemidref[$k] = 'CD'.$row[3];
	$k++;
}
if ($editingon) {
	addBlockItems($itemorder,'0',$tags,$colors,$assess,$names,$itemidref);
}

$jsarr = array();
foreach ($dates as $moday=>$val) {
	if (isset($assess[$moday])) {
		$jsarr[$moday] = array("date"=>$dates[$moday], "data"=>array_values($assess[$moday]));
	} else {
		$jsarr[$moday] = array("date"=>$dates[$moday]);
	}
}
$firstdate = reset($dates);
$lastdate = end($dates);

echo '<div id="calwrap">';
echo '<script type="text/javascript">';
echo "cid = $cid;";
if ($calsectionedit) {
	echo 'calsection = '.json_encode($calsection).';';
}
echo "var curcalstart = $today;";
echo "caleventsarr = ".json_encode($jsarr, JSON_HEX_TAG|JSON_INVALID_UTF8_IGNORE).";";
echo '$(function() {
	$(".cal td").off("click.cal").on("click.cal", function() { showcalcontents(this); })
	 .off("keyup.cal").on("keyup.cal", function(e) { if(e.which==13) {showcalcontents(this);} })
	 .attr("aria-controls","caleventslist");
	 });';
echo '</script>';
echo "<table class=\"cal\" >";
echo "<thead><tr><th>Sunday</th> <th>Monday</th> <th>Tuesday</th> <th>Wednesday</th> <th>Thursday</th> <th>Friday</th> <th>Saturday</th></tr></thead>";
echo "<tbody>";
for ($i=0;$i<count($hdrs);$i++) {
	echo "<tr>";
	for ($j=0; $j<count($hdrs[$i]);$j++) {
		if ($i==0 && $j==$dayofweek && $pageshift==0) { //onmouseover="makebig(this)"
			echo '<td tabindex=0 id="'.$ids[$i][$j].'" class="today"><div class="td"><span class=day>'.$hdrs[$i][$j]."</span><div class=center>";
		} else {
			$daystart = $midtoday + $i*7*24*60*60 + ($j - $dayofweek)*24*60*60;
			echo '<td tabindex=0 id="'.$ids[$i][$j].'"><div class="td"><span class=day><a href="#" onclick="updatecal(0,'.$daystart.',null);return false;" class="caldl">'.$hdrs[$i][$j]."</a></span><div class=center>";
		}
		if (isset($assess[$ids[$i][$j]])) {
			foreach ($assess[$ids[$i][$j]] as $k=>$info) {
				if ($colors[$k]=='') {
					$style = '';
				} else {
					$style = ' style="background-color:'.Sanitize::encodeStringForCSS($colors[$k]).'"';
				}
				//echo $assess[$ids[$i][$j]][$k];
				$lockclass = '';
				if ($calsectionedit && !in_array(substr($itemidref[$k],0,2), array('AS','AE','FS','FE','FP','FR'))) {
					$lockclass = ' calitemlocked'; // default-only item: not editable in section view
				}
				echo "<span class=\"calitem$lockclass\" id=\"".Sanitize::encodeStringForDisplay($itemidref[$k])."\" $style>";
				if ($editingon) {
					$type = $itemidref[$k][1];
					if ($type=='S') {
						echo '<span class="icon-startdate"></span>';
					} else if ($type=='R' && $itemidref[$k][0]=='A') {
						echo '<span class="icon-eye2"></span>';
					} else if ($type=='P') {
						echo '<span class="icon-forumpost"></span>';
					} else if ($type=='R' && $itemidref[$k][0]=='F') {
						echo '<span class="icon-forumreply"></span>';
					}
				}
				echo '<span class="calitemtitle">';
				if ($editingon && isset($names[$k]) && trim($names[$k])!='') {
					echo Sanitize::encodeStringForDisplay($names[$k]);
				} else if (isset($tags[$k])) {
					echo Sanitize::encodeStringForDisplay($tags[$k]);
				} else {
					echo '!';
				}
				echo '</span>';
				if ($editingon && $type=='E') {
					echo '<span class="icon-enddate"></span>';
				}
				echo '</span> ';
			}
		}
		echo "</div></div></td>";
	}
	echo "</tr>";
}
echo "</tbody></table>";

echo "<div style=\"margin-top: 10px; padding:10px; border:1px solid #000;\">";
echo '<p id=agendaheader style="display:none" aria-live="polite"><b>' . _("Agenda for ") . $firstdate . ' - ' . $lastdate.'</b></p>';
echo "<div id=\"caleventslist\"></div><div class=\"clear\"></div></div>";
if ($calview == 1) {
	echo "<script>setcalview(1, true);</script>";
} else if ($pageshift==0) {
	echo "<script>showcalcontents(document.getElementById('{$ids[0][$dayofweek]}'));</script>";
}
echo '</div>';

}
function flattenitems($items,&$addto,&$folderholder,&$hiddenholder,&$greyitems,$folder,$avail=true,$ishidden=false,$curblockgrey=0) {
    global $studentinfo;
    $now = time();
	foreach ($items as $k=>$item) {
		if (is_array($item)) {
			if (!isset($item['avail'])) { //backwards compat
				$item['avail'] = 1;
			}
			$thisavail = ($avail && ($item['avail']==2 || ($item['avail']==1 && ($item['SH'][0]=='S' || ($item['startdate']<$now && $item['enddate']>$now)))));
			$thisblockgrey = 0;
			if (!isset($item['SH'])) { // should be; catch errors
				$item['SH'] = 'HO';
			}
			if (strlen($item['SH'])>2) {
				$thisblockgrey = intval($item['SH'][2]);
			} else {
				$thisblockgrey = 0;
			}
			//set as hidden if explicitly hidden or opens in future.  We won't count past folders that aren't showing as hidden
			//  to allow students with latepasses to access old assignments even if the folder is gone.
            $thisishidden = ($ishidden || 
                $item['avail']==0 || 
                ($item['avail']==1 && $item['SH'][0]=='H' && $item['startdate']>$now) ||
                (!empty($item['grouplimit']) && isset($studentinfo['section']) &&
				    !in_array(strtolower('s-' . $studentinfo['section']), array_map('strtolower', $item['grouplimit'])))
            );
            if (!empty($item['items'])) {
			    flattenitems($item['items'],$addto,$folderholder,$hiddenholder,$greyitems,$folder.'-'.($k+1),$thisavail,$thisishidden,$thisblockgrey);
            }
		} else {
			$addto[] = $item;
			$folderholder[$item] = $folder;
			if ($ishidden) {
				$hiddenholder[$item] = true;
                $greyitems[$item] = 0;
			} else {
				$greyitems[$item] = $curblockgrey;
			}
		}
	}
}
function addBlockItems($items, $parent, &$tags,&$colors,&$assess,&$names,&$itemidref) {
	foreach ($items as $i=>$item) {
		if (is_array($item)) {
			if ($item['avail'] == 1 && $item['startdate'] > 0) {
				$moday = tzdate('Y-n-j',$item['startdate']);
				$json = array(
					"type"=>"BS",
					"typeref"=>'BS'.$item['id'].':'.$parent.'-'.$i,
					"tag"=>"B",
					"name"=> $item['name']
				);
				$k = count($tags);
				$tags[$k] = 'B';
				$colors[$k] = '';
				$assess[$moday][$k] = $json;
				$names[$k] = $item['name'];
				$itemidref[$k] = 'BS'.$item['id'].':'.$parent.'-'.$i;
			}
			if ($item['avail'] == 1 && $item['enddate'] < 2000000000) {
				$moday = tzdate('Y-n-j',$item['enddate']);
				$json = array(
					"type"=>"BE",
					"typeref"=>'BE'.$item['id'].':'.$parent.'-'.$i,
					"tag"=>"B",
					"name"=> $item['name']
				);
				$k = count($tags);
				$tags[$k] = 'B';
				$colors[$k] = '';
				$assess[$moday][$k] = $json;
				$names[$k] = $item['name'];
				$itemidref[$k] = 'BE'.$item['id'].':'.$parent.'-'.$i;
			}
			addBlockItems($item['items'],$parent.'-'.$i, $tags,$colors,$assess,$names,$itemidref);
		}
	}
}
?>
