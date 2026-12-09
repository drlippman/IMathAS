<?php
//IMathAS:  Main gradebook views (instructor & student)
//(c) 2007 David Lippman
// DONE:
//   Instructor Main view
//   Student Main view
//   Export/Email GB (gb-export.php)
//   Item Analysis (gb-itemanalysis.php)
//   New asid
//   View/Edit Assessment
//   Question/Category breakdown
//   email, message, unenroll, etc
//   stu view links
//   exceptions





require_once "../init.php";
$isteacher = isset($teacherid);
$istutor = isset($tutorid);

if (!$isteacher && !$istutor && !isset($studentid)) {
	echo _('Error - you are not a student, teacher, or tutor for this course');
	exit;
}
if ($isteacher || $istutor) {
	$canviewall = true;
} else {
	$canviewall = false;
}

require_once "../includes/gbmode.php";
if ($canviewall) {
	$gbmode = loadGbMode($cid, true, true);
	if (isset($_GET['gbmode']) && $_GET['gbmode']!='' && isset($_GET['setgbmodeonly'])) {
		echo "DONE";
		exit;
	}
	if (isset($_COOKIE["colorize-$cid"]) && !isset($_GET['refreshdef'])) {
		$colorize = $_COOKIE["colorize-$cid"];
	} else {
		$stm = $DBH->prepare("SELECT colorize FROM imas_gbscheme WHERE courseid=:courseid");
		$stm->execute(array(':courseid'=>$cid));
		$colorize = $stm->fetchColumn(0);
		setsecurecookie("colorize-$cid",$colorize, 0, false);
	}
	if (isset($_GET['catfilter'])) {
		$catfilter = $_GET['catfilter'];
		$_SESSION[$cid.'catfilter'] = $catfilter;
	} else if (isset($_SESSION[$cid.'catfilter'])) {
		$catfilter = $_SESSION[$cid.'catfilter'];
	} else {
		$catfilter = -1;
	}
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
	if (isset($_GET['refreshdef']) && isset($_SESSION[$cid.'catcollapse'])) {
		unset($_SESSION[$cid.'catcollapse']);
	}
	if (isset($_SESSION[$cid.'catcollapse'])) {
		$overridecollapse = $_SESSION[$cid.'catcollapse'];
	} else {
		$overridecollapse = array();
	}
	if (isset($_GET['catcollapse'])) {
		$overridecollapse[$_GET['cat']] = $_GET['catcollapse'];
		$_SESSION[$cid.'catcollapse'] = $overridecollapse;
	}

	//Gbmode is a bitfield; see includes/gbmode.php for the layout
	$shortenheaders = (gbmodeGet($gbmode, 'shortenheaders')==1);
	$hidesection = (gbmodeGet($gbmode, 'hidesection')==1);
	$hidecode = (gbmodeGet($gbmode, 'hidecode')==1);
	$showpercents = gbmodeGet($gbmode, 'showpercents'); //show percents instead of points
	$showpics = gbmodeGet($gbmode, 'showpics'); //0 none, 1 small, 2 big
	$headerlockdef = gbmodeGet($gbmode, 'headerunlocked'); //0 locked, 1 unlocked (inverted from $headerslocked)
	$totonleft = gbmodeGet($gbmode, 'totonleft'); //0 right, 1 left
	$avgontop = gbmodeGet($gbmode, 'avgontop'); //0 bottom, 1 top
	$lastlogin = (gbmodeGet($gbmode, 'lastlogin')==1); //show last login column
	$links = gbmodeGet($gbmode, 'links'); //0: view/edit, 1 q breakdown
	$hidelocked = gbmodeGet($gbmode, 'hidelocked'); //0: show locked, 1: hide locked
	$includeduedate = true;
	$hidenc = gbmodeGet($gbmode, 'hidenc'); //0: show all, 1 stu visisble (cntingb not 0), 2 hide all (cntingb 1 or 2)
	$includelastchange = true;
	$availshow = gbmodeGet($gbmode, 'availshow'); //0: past, 1 past&cur, 2 all, 3 past and attempted, 4=current only

	$usefullwidth = false;
	$headerslocked = false;
	if ($headerlockdef == 0) {
		$headerslocked = true;
	} else {
		$headerslocked = false;
		$usefullwidth = true;
	}
	if (isset($_COOKIE["gbfullw-$cid"]) && $_COOKIE["gbfullw-$cid"]==1) {
		$usefullwidth = true;
	}
} else {
	$secfilter = -1;
	$catfilter = -1;
	$links = 0;
	$hidenc = 1;
	$availshow = 1;
	$showpics = 0;
	$totonleft = 0;
	$avgontop = 0;
	$hidelocked = 0;
	$showpercents = 0;
	$lastlogin = false;
	$includeduedate = true;
    $includelastchange = true;
    $gbmode = '';
	$headerlockdef = true;
	$usefullwidth = false;
}

if ($canviewall && !empty($_GET['stu'])) {
	$stu = Sanitize::onlyInt($_GET['stu']);
	if (!empty($_POST)) { 
		$stm = $DBH->prepare("SELECT userid FROM imas_students WHERE userid=? AND courseid=?");
		$stm->execute([$stu, $cid]);
		$stu = $stm->fetchColumn(0);
		if ($stu === false) {
			exit;
		}
	}
} else {
	$stu = 0;
}

if (!empty($CFG['assess2-use-vue-dev'])) {
	$assessGbUrl = sprintf("%s/gbviewassess.html", $CFG['assess2-use-vue-dev-address']);
	$assessUrl = $CFG['assess2-use-vue-dev-address'] . '/index.html';
} else {
	$assessGbUrl = "../assess2/gbviewassess.php";
	$assessUrl = "../assess2/";
}

$curBreadcrumb = $breadcrumbbase ?? '';
if (empty($_COOKIE['fromltimenu'])) {
    $curBreadcrumb .= " <a href=\"course.php?cid=$cid\">".Sanitize::encodeStringForDisplay($coursename)."</a> &gt; ";
}
$pagetitle = _('Gradebook');

//HANDLE ANY POSTS
if ($isteacher) {
	if (isset($_GET['togglenewflag'])) {
		//recording a toggle.  Called via AHAH
		$stm = $DBH->prepare("SELECT newflag FROM imas_courses WHERE id=:id");
		$stm->execute(array(':id'=>$cid));
		$newflag = $stm->fetchColumn(0);
		$newflag = $newflag ^ 1;  //XOR
		$stm = $DBH->prepare("UPDATE imas_courses SET newflag=:newflag WHERE id=:id");
		$stm->execute(array(':newflag'=>$newflag, ':id'=>$cid));
		if (($newflag&1)==1) {
			echo 'New';
		}
		exit;
	}
	if (isset($_POST['lockinstead'])) {
		$_GET['action'] = "lock";
		$_POST['tolock'] = $_POST['tounenroll'];
	}
	if ((isset($_POST['posted']) && ($_POST['posted']=="E-mail" || $_POST['posted']=="Message"))|| isset($_GET['masssend']))  {
		$calledfrom='gb';
		require_once "masssend.php";
	}
	if ((isset($_POST['posted']) && $_POST['posted']=="Make Exception") || isset($_GET['massexception'])) {
		$calledfrom='gb';
		require_once "massexception.php";
	}
	if (isset($_POST['posted']) && $_POST['posted']==_("Excuse Grade")) {
		$calledfrom='gb';
		require_once "gb-excuse.php";
	}
	if (isset($_POST['posted']) && $_POST['posted']==_("Un-excuse Grade")) {
		$calledfrom='gb';
		require_once "gb-excuse.php";
	}
	if ((isset($_POST['posted']) && $_POST['posted']=="Unenroll") || (isset($_GET['action']) && $_GET['action']=="unenroll" )) {
		$calledfrom='gb';
		$curBreadcrumb .= " <a href=\"gradebook.php?cid=$cid\">Gradebook</a> &gt; Confirm Change";
		$pagetitle = _('Unenroll Students');
		require_once "unenroll.php";
		require_once "../footer.php";
		exit;
	}
	if ((isset($_POST['posted']) && $_POST['posted']=="Lock") || (isset($_GET['action']) && $_GET['action']=="lock" )) {
		$calledfrom='gb';
		$curBreadcrumb .= " <a href=\"gradebook.php?cid=$cid\">Gradebook</a> &gt; Confirm Change";
		$pagetitle = _('Lock Students');
		require_once "lockstu.php";
		require_once "../footer.php";
		exit;
	} elseif (isset($_POST['posted']) && $_POST['posted']=="Unlock") {
		$calledfrom='gb';
		require_once('lockstu.php');
		exit;
	} 
	if (isset($_POST['posted']) && $_POST['posted']=='Print Report') {
		//based on a contribution by Cam Joyce
		require_once "gbtable2.php";

		$placeinhead = '<style type="text/css" >@media print { .noPrint  { display:none; } }</style>';
		$placeinhead .= '<script type="text/javascript">addLoadEvent(print);</script>';
		$flexwidth = true;
		require_once "../header.php";

		echo '<div class="noPrint"><button type="button" class="linkbutton" onclick="window.print(); return false;">Print Reports</button> ';
		echo '<a href="gradebook.php?'.Sanitize::encodeStringForDisplay($_SERVER['QUERY_STRING']).'">', _('Back to Gradebook'), '</a></div>';
		if( isset($_POST['checked']) ) {
			echo "<div id=\"tbl-container\">";
			echo '<div id="bigcontmyTable"><div id="tblcontmyTable">';
			$value = $_POST['checked'];
			$last = count($value)-1;
			for($i = 0; $i < $last; $i++){
				gbstudisp(Sanitize::onlyInt($value[$i]));
				echo "<div style=\"page-break-after:always\"></div>";
			}
			gbstudisp(Sanitize::onlyInt($value[$last]));//no page break after last report

			echo "</div></div></div>";
		}
		require_once "../footer.php";
		exit;

	}
	if (isset($_POST['usrcomments']) && $stu>0) {
		$stm = $DBH->prepare("UPDATE imas_students SET gbcomment=:gbcomment,gbinstrcomment=:gbinstrcomment WHERE userid=:userid AND courseid=:courseid");
		$stm->execute(array(':gbcomment'=>$_POST['usrcomments'], ':gbinstrcomment'=>$_POST['instrnote'], ':userid'=>$stu, ':courseid'=>$cid));
		//echo "<p>Comment Updated</p>";
	}
	if ($stu > 0 && (isset($_POST['score']) || isset($_POST['newscore']))) {
		$stm = $DBH->prepare("SELECT id FROM imas_gbitems WHERE courseid=?");
		$stm->execute([$cid]);
		$allgbitems = $stm->fetchAll(PDO::FETCH_COLUMN, 0);
	}
	if (isset($_POST['score']) && $stu>0) {
		foreach ($_POST['score'] as $id=>$val) {
			if (!in_array($id, $allgbitems)) { continue; }
			if (trim($val)=='') {
				$stm = $DBH->prepare("DELETE FROM imas_grades WHERE userid=:userid AND gradetypeid=:gradetypeid AND gradetype='offline'");
				$stm->execute(array(':userid'=>$stu, ':gradetypeid'=>$id));
			} else {
				$stm = $DBH->prepare("UPDATE imas_grades SET score=:score WHERE userid=:userid AND gradetypeid=:gradetypeid AND gradetype='offline'");
				$stm->execute(array(':score'=>$val, ':userid'=>$stu, ':gradetypeid'=>$id));
			}

		}
	}
	if (isset($_POST['newscore']) && $stu>0) {
		$toins = array();
		$qarr = array();
		foreach ($_POST['newscore'] as $id=>$val) {
			if (!in_array($id, $allgbitems)) { continue; }
			if (trim($val)=="") {continue;}
			$toins[] = "(?,?,?,?)";
			array_push($qarr, $id, 'offline', $stu, $val);
		}
		if (count($toins)>0) {
			$query = "INSERT INTO imas_grades (gradetypeid,gradetype,userid,score) VALUES ".implode(',',$toins)." ON DUPLICATE KEY UPDATE score=VALUES(score)";
			$stm = $DBH->prepare($query);
			$stm->execute($qarr);
		}
	}
	if (isset($_POST['usrcomments']) || isset($_POST['score']) || isset($_POST['newscore'])) {
		header('Location: ' . $GLOBALS['basesiteurl'] . "/course/gradebook.php?".Sanitize::fullQueryString($_SERVER['QUERY_STRING']) . "&r=" . Sanitize::randomQueryStringParam());
		exit;
	}
}



//DISPLAY
require_once "gbtable2.php";
require_once "../includes/htmlutil.php";

$placeinhead = '<script type="text/javascript">
var cid = '.Sanitize::onlyInt($cid).';
var stu = '.Sanitize::onlyInt($stu).';
var basesite = "'.$GLOBALS['basesiteurl'] . '/course/gradebook.php";
var gbmodebase = '.Sanitize::onlyInt($gbmode).';
var gbfields = '.json_encode(gbmodeJsFields()).';
var gbmod = {
	"hidenc": '.Sanitize::onlyInt($hidenc).',
	"availshow": '.Sanitize::onlyInt($availshow).',
	"hidelocked": '.Sanitize::onlyInt($hidelocked).',
	"links": '.Sanitize::onlyInt($links).',
	"pts": '.Sanitize::onlyInt($showpercents).',
	"fullwidth": '.($usefullwidth ? 1 : 0).',
	"headerlockdef": '.Sanitize::onlyInt($headerlockdef).',
	"showpics": '.Sanitize::onlyInt($showpics).'};
</script>';
$placeinhead .= '<style>
 dl.inlinedl dt,dl.inlinedl dd {
	 display: inline; margin: 0;
 }
 dl.inlinedl dt {
	font-weight: bold;
 }
 ul.inlineul {
	 display: inline; list-style: none; padding: 0px;
 }
 ul.inlineul li {
	 display: inline;
 }
 ul.inlineul li::after { content: ", "; }
 ul.inlineul li:last-child::after { content: ""; }
 button.prevnext { margin: 0; padding: 2px 6px;}
 </style>';	
if ($canviewall) {
	$placeinhead .= '<script type="text/javascript" src="'.$staticroot.'/javascript/gradebook.js?v=120326"></script>';
}

if (isset($studentid) || $stu!=0) { //show student view
	if (isset($studentid)) {
		$stu = $userid;
		$includetimelimit = true;
		$includeduedate = true;
	}
	$pagetitle = _('Gradebook');
	$placeinhead .= "<script type=\"text/javascript\" src=\"$staticroot/javascript/tablesorter.js?v=120326\"></script>\n";
	$placeinhead .= '<script type="text/javascript">
		function showfb(id,type,uid,link) {
			if (type=="all") {
				GB_show(_("Feedback"), "showfeedbackall.php?cid="+cid+"&stu="+id, 600, 600);
			} else if (type=="F") {
				GB_show(_("Feedback"), "viewforumgrade.php?embed=true&cid="+cid+"&uid="+uid+"&fid="+id, 600, 600);
			} else if (type=="A2") {
				GB_show(_("Feedback"), "showfeedback.php?cid="+cid+"&type="+type+"&id="+id+"&uid="+uid+"&link="+link, 600, 600);
			} else {
				GB_show(_("Feedback"), "showfeedback.php?cid="+cid+"&type="+type+"&id="+id, 600, 600);
			}
			return false;
		}
	</script>';
	// reflow the student detail table into one card per item on narrow screens
	$placeinhead .= '<style>
	@media screen and (max-width: 600px) {
		table.gbstu, table.gbstu tbody, table.gbstu thead, table.gbstu thead tr {
			display: block;
		}
		table.gbstu thead th {
			display: none;
		}
		table.gbstu thead th.fbhdr {
			display: block;
			text-align: left;
		}
		table.gbstu thead th.fbhdr br {
			display: none;
		}
		table.gbstu tbody tr {
			display: flex;
			flex-wrap: wrap;
			align-items: baseline;
			column-gap: .75em;
			margin-top: 4px;
			padding-bottom: 2px;
			border: 1px solid currentColor;
		}
		table.gbstu tbody tr > * {
			border: 0;
		}
		table.gbstu tbody th[scope=row] {
			flex: 1 1 calc(100% - 3em);
			box-sizing: border-box;
			font-weight: bold;
		}
		/* instructor view: checkbox cell sits on the same line as the item name */
		table.gbstu:not(.gbtot) tbody td:first-child {
			flex: 0 0 2em;
			box-sizing: border-box;
			padding: 0;
			text-align: center;
		}
		table.gbstu tbody th[scope=row]:first-child, table.gbtot tbody tr > :first-child {
			flex-basis: 100%;
			font-weight: bold;
		}
		table.gbstu tbody td:empty {
			display: none;
		}
		table.gbstu td[data-label]::before {
			content: attr(data-label) ": ";
			font-weight: bold;
		}
	}
	</style>
	<script>
	// label each cell with its column header text (up to the first <br>), for the narrow-screen layout
	document.addEventListener("DOMContentLoaded", function() {
		document.querySelectorAll("table.gbstu").forEach(function(tbl) {
			var labels = [], tmp = document.createElement("div");
			tbl.querySelectorAll("thead tr:first-child > *").forEach(function(th) {
				tmp.innerHTML = th.innerHTML.split(/<br\s*\/?>/i)[0];
				labels.push(th.classList.contains("nolabel") ? "" : tmp.textContent.trim());
			});
			tbl.querySelectorAll("tbody td").forEach(function(td) {
				if (labels[td.cellIndex]) {
					td.setAttribute("data-label", labels[td.cellIndex]);
				}
			});
		});
	});
	</script>';

	require_once "../header.php";
	if (isset($_GET['from']) && $_GET['from']=="listusers") {
        echo "<div class=breadcrumb>";
        echo $curBreadcrumb;
		echo " <a href=\"listusers.php?cid=$cid\">Roster</a> &gt ", _('Student Grade Detail'), "</div>\n";
	} else if ($isteacher || $istutor) {
        echo "<div class=breadcrumb>";
        echo $curBreadcrumb;
		echo " <a href=\"gradebook.php?stu=0&cid=$cid\">Gradebook</a> &gt; ", _('Student Detail'), "</div>";
	} else {
        echo "<div class=breadcrumb>";
        echo $curBreadcrumb;
		echo _('Gradebook'), "</div>";
	}
	if ($stu==-1) {
		echo '<div id="headergradebook" class="pagetitle"><h1>', _('Grade Book Averages'), ' </h1></div>';
	} else {
		echo '<div id="headergradebook" class="pagetitle"><h1>', _('Grade Book Student Detail'), '</h1></div>';
	}
	if ($canviewall) {
		echo "<div class=cpmid>";
		echo '<span class="sr-only">Note changing these filters will reload the page</span>';
		echo '<label>',_('Category'), ': <select id="filtersel" onchange="chgfilter()">';
		echo '<option value="-1" ';
		if ($catfilter==-1) {echo "selected=1";}
		echo '>', _('All'), '</option>';
		echo '<option value="0" ';
		if ($catfilter==0) { echo "selected=1";}
		echo '>', _('Default'), '</option>';
		$stm = $DBH->prepare("SELECT id,name FROM imas_gbcats WHERE courseid=:courseid ORDER BY name");
		$stm->execute(array(':courseid'=>$cid));
		while ($row = $stm->fetch(PDO::FETCH_NUM)) {
			echo '<option value="'.Sanitize::encodeStringForDisplay($row[0]).'"';
			if ($catfilter==$row[0]) {echo "selected=1";}
			echo '>'.Sanitize::encodeStringForDisplay($row[1]).'</option>';
		}
		echo '<option value="-2" ';
		if ($catfilter==-2) {echo "selected=1";}
		echo '>', _('Category Totals'), '</option>';
		echo '</select></label> | ';
		echo '<label>', _('Not Counted:'), " <select id=\"hidenc\" onchange=\"chggbfilters()\">";
		echo "<option value=0 "; writeHtmlSelected($hidenc,0); echo ">", _('Show all'), "</option>";
		echo "<option value=1 "; writeHtmlSelected($hidenc,1); echo ">", _('Show stu view'), "</option>";
		echo "<option value=2 "; writeHtmlSelected($hidenc,2); echo ">", _('Hide all'), "</option>";
		echo "</select></label>";
		echo " | <label>", _('Show:'), " <select id=\"availshow\" onchange=\"chggbfilters()\">";
		echo "<option value=0 "; writeHtmlSelected($availshow,0); echo ">", _('Past due'), "</option>";
		echo "<option value=3 "; writeHtmlSelected($availshow,3); echo ">", _('Past &amp; Attempted'), "</option>";
		echo "<option value=4 "; writeHtmlSelected($availshow,4); echo ">", _('Available Only'), "</option>";
		echo "<option value=1 "; writeHtmlSelected($availshow,1); echo ">", _('Past &amp; Available'), "</option>";
		echo "<option value=2 "; writeHtmlSelected($availshow,2); echo ">", _('All'), "</option></select>";
		echo " | ", _('Links:'), " <select id=\"linktoggle\" onchange=\"chglinktoggle()\">";
		echo "<option value=0 "; writeHtmlSelected($links,0); echo ">", _('View/Edit'), "</option>";
		echo "<option value=1 "; writeHtmlSelected($links,1); echo ">", _('Scores'), "</option></select></label>";
		echo '<input type="hidden" id="toggle4" value="'.$showpics.'" />';
		echo '<input type="hidden" id="toggle5" value="'.$hidelocked.'" />';
		echo "</div>";
	}
	gbstudisp($stu);
	echo "<div>", _('Meanings:'), ' <ul class="inlineul">';
	echo '<li>'._('IP-In Progress (some unattempted questions)').'</li>';
	echo '<li>'._('UA-Unsubmitted attempt').'</li>';
	echo '<li>'._('OT-overtime').'</li>';
	echo '<li>'._('PT-practice test').'</li>';
	echo '<li>'._('EC-extra credit').'</li>';
	echo '<li>'._('NC-no credit').'</li>';
    echo '<li>'._('NS-no submission').'</li>';
	if ($canviewall) {
		echo '<li>'._('NR-not manually released to student').'</li>';
	}
    echo '<li>'._('N/A-Not Available').'</li>';
	echo '<li>'._('<sub>d</sub> Dropped score').'</li>';
	echo '<li>'._('<sup>x</sup> Excused score').'</li>';
	echo '<li>'._('<sup>e</sup> Has exception').'</li>';
	echo '<li>'._('<sup>LP</sup> Used latepass').'</li>';
    echo '<li>'._('<sup>AP</sup> Total is calculated using averaged percents').'</li>';
	echo '</ul></div>';

	require_once "../footer.php";

} else { //show instructor view
	$placeinhead .= "<script type=\"text/javascript\" src=\"$staticroot/javascript/tablesorter.js?v=120326\"></script>\n";
	
	$showwidthtoggle = (strpos($coursetheme, '_fw')!==false);

	$placeinhead .= "<style type=\"text/css\"> table.gb { margin: 0px; } div.trld {display:table-cell;vertical-align:middle;white-space: nowrap;} </style>";
	$placeinhead .= '<style type="text/css"> .dropdown-header, .dropdown-group {  font-size: inherit;  padding: 3px 10px;}</style>';

	require_once "../header.php";
    echo "<div class=breadcrumb>";
    echo $curBreadcrumb;
    echo _('Gradebook'), "</div>";
	echo "<form id=\"qform\" method=post action=\"gradebook.php?cid=$cid\">";

	echo '<div id="headergradebook" class="pagetitle"><h1>', _('Gradebook'), ' <span class="noticetext" id="newflag" style="font-size: 70%" >';
	if (($coursenewflag&1)==1) {
		echo _('New');
	}
	echo '</span></h1></div>';
	if ($isdiag) {
		echo "<a href=\"gb-testing.php?cid=$cid\">", _('View diagnostic gradebook'), "</a>";
	}
	echo "<div class=cpmid>";
	$i = 0;

	$togglehtml = '<span class="dropdown">';
	$togglehtml .= ' <a tabindex=0 class="dropdown-toggle arrow-down" id="dropdownMenu'.$i.'" data-toggle="dropdown" aria-haspopup="true" aria-expanded="false">';
	$togglehtml .= _('Toggles').'</a>';
	$togglehtml .= '<div class="dropdown-menu gbtoggle" aria-labelledby="dropdownMenu'.$i.'">';
	
	$togglehtml .= '<div role=radiogroup aria-labelledby=toghdrlbl>';
	$togglehtml .= '<div id=toghdrlbl class="dropdown-header">'._('Headers').'</div><div class="dropdown-group">';
	$togglehtml .= '<label><input type=radio name="hdrs" value=1>'._('Locked').'</label><br/>';
	$togglehtml .= '<label><input type=radio name="hdrs" value=0>'._('Unlocked').'</label>';
	$togglehtml .= '</div></div>';

	if ($showwidthtoggle) {
		$togglehtml .= '<div role=radiogroup aria-labelledby=togpgwlbl id=pgwgroup>';
		$togglehtml .= '<div id=togpgwlbl class="dropdown-header">'._('Width').'</div><div class="dropdown-group">';
		$togglehtml .= '<label><input type=radio name="pgw" value=0>'._('Fixed').'</label><br/>';
		$togglehtml .= '<label><input type=radio name="pgw" value=1>'._('Full').'</label>';
		$togglehtml .= '</div></div>';
	}

	$togglehtml .= '<div role=radiogroup aria-labelledby=togptslbl>';
	$togglehtml .= '<div id=togptslbl class="dropdown-header">'._('Scores').'</div><div class="dropdown-group">';
	$togglehtml .= '<label><input type=radio name="pts" value=0>'._('Points').'</label><br/>';
	$togglehtml .= '<label><input type=radio name="pts" value=1>'._('Percent').'</label>';
	$togglehtml .= '</div></div>';

	$togglehtml .= '<div role=radiogroup aria-labelledby=toglinkslbl>';
	$togglehtml .= '<div id=toglinkslbl class="dropdown-header">'._('Links').'</div><div class="dropdown-group">';
	$togglehtml .= '<label><input type=radio name="links" value=0>'._('View/Edit').'</label><br/>';
	$togglehtml .= '<label><input type=radio name="links" value=1>'._('Summary').'</label>';
	$togglehtml .= '</div></div>';

	$togglehtml .= '<div role=radiogroup aria-labelledby=togpicslbl>';
	$togglehtml .= '<div id=togpicslbl class="dropdown-header">'._('Pictures').'</div><div class="dropdown-group">';
	$togglehtml .= '<label><input type=radio name="pics" value=0>'._('None').'</label><br/>';
	$togglehtml .= '<label><input type=radio name="pics" value=1>'._('Small').'</label><br/>';
	$togglehtml .= '<label><input type=radio name="pics" value=2>'._('Large').'</label>';
	$togglehtml .= '</div></div>';

	if ($isteacher) {
		$togglehtml .= '<div role=radiogroup aria-labelledby=tognewflaglbl>';
		$togglehtml .= '<div id=tognewflaglbl class="dropdown-header">'._('New Flag').'</div><div class="dropdown-group">';
		$togglehtml .= '<label><input type=radio name="newflag" value=0>'._('Off').'</label><br/>';
		$togglehtml .= '<label><input type=radio name="newflag" value=1>'._('On').'</label>';
		$togglehtml .= '</div></div>';
	}
	$togglehtml .= '</div>';
	$togglehtml .= '<script>$(function() { $(".dropdown-menu").on("click", function(ev) { ev.stopPropagation();}); });</script>';
/*
	$togglehtml = '<span class="dropdown">';
	$togglehtml .= ' <a tabindex=0 class="dropdown-toggle arrow-down" id="dropdownMenu'.$i.'" data-toggle="dropdown" aria-haspopup="true" aria-expanded="false">';
	$togglehtml .= _('Toggles').'</a>';
	$togglehtml .= '<ul class="dropdown-menu gbtoggle" role="menu" aria-labelledby="dropdownMenu'.$i.'">';
	$togglehtml .= '<li class="dropdown-header">'._('Headers').'</li>';
	$togglehtml .= '<li><a data-hdrs="1">'._('Locked').'</a></li>';
	$togglehtml .= '<li><a data-hdrs="0">'._('Unlocked').'</a></li>';

	if ($showwidthtoggle && $headerslocked) {
		$togglehtml .= '<li class="dropdown-header" data-pgw="hdr">'._('Width').'</li>';
		$togglehtml .= '<li><a data-pgw="0">'._('Fixed').'</a></li>';
		$togglehtml .= '<li><a data-pgw="1">'._('Full').'</a></li>';
	}
	$togglehtml .= '<li class="dropdown-header">'._('Scores').'</li>';
	$togglehtml .= '<li><a data-pts="0">'._('Points').'</a></li>';
	$togglehtml .= '<li><a data-pts="1">'._('Percents').'</a></li>';

	$togglehtml .= '<li class="dropdown-header">'. _('Links'). '</li>';
    $togglehtml .= '<li><a data-links="0">'. _('View/Edit'). '</a></li>';
    if ($courseUIver>1) {
        $togglehtml .= '<li><a data-links="1">'. _('Summary'). '</a></li>';
    } else {
        $togglehtml .= '<li><a data-links="1">'. _('Scores'). '</a></li>';
    }

	$togglehtml .= '<li class="dropdown-header">'. _('Pics'). '</li>';
	$togglehtml .= '<li><a data-pics="0">'. _('None'). '</a></li>';
	$togglehtml .= '<li><a data-pics="1">'. _('Small').'</a></li>';
	$togglehtml .= '<li><a data-pics="2">'. _('Big'). '</a></li>';

	if ($isteacher) {
		$togglehtml .= '<li class="dropdown-header">'. _('NewFlag'). '</li>';
		$togglehtml .= '<li><a data-newflag="0">'. _('Off'). '</a></li>';
		$togglehtml .= '<li><a data-newflag="1">'. _('On').'</a></li>';
	}
	$togglehtml .= '</ul></span>';
	*/
	$i++;

	if ($isteacher) {
		echo '<span class="dropdown">';
		echo ' <a tabindex=0 class="dropdown-toggle arrow-down" id="dropdownMenu'.$i.'" data-toggle="dropdown" aria-haspopup="true" aria-expanded="false">';
		echo _('Offline Grades').'</a>';
		echo '<ul class="dropdown-menu" role="menu" aria-labelledby="dropdownMenu'.$i.'">';
		echo " <li><a href=\"addgrades.php?cid=$cid&gbitem=new&grades=all\">", _('Add'), "</a></li>";
		echo " <li><a href=\"chgoffline.php?cid=$cid\">", _('Manage'), "</a></li>";
		echo '</ul></span> &nbsp; ';
		$i++;

		echo '<a href="gb-export.php?cid='.$cid.'&export=true">'._('Export').'</a> &nbsp; ';
		echo "<a href=\"gbsettings.php?cid=$cid\">", _('Settings'), "</a> &nbsp; ";
		echo "<a href=\"gbcomments.php?cid=$cid&stu=0\">", _('Comments'), "</a> &nbsp; ";
		echo '<label>', _('Color:'), ' <select id="colorsel" onchange="updateColors(this)">';
		echo '<option value="0">', _('None'), '</option>';
		for ($j=50;$j<90;$j+=($j<70?10:5)) {
			for ($k=$j+($j<70?10:5);$k<100;$k+=($k<70?10:5)) {
				echo "<option value=\"$j:$k\" ";
				if ("$j:$k"==$colorize) {
					echo 'selected="selected" ';
				}
				echo ">$j/$k</option>";
			}
		}
		echo '<option value="-1:-1" ';
		if ($colorize == "-1:-1") { echo 'selected="selected" ';}
		echo '>', _('Active'), '</option>';
        echo '<option value="-2:-2" ';
		if ($colorize == "-2:-2") { echo 'selected="selected" ';}
		echo '>', _('NC'), '</option>';
		echo '</select></label> &nbsp; ';
		//echo ' | <a href="#" onclick="chgnewflag(); return false;">', _('NewFlag'), '</a>';
		//echo '<input type="button" value="Pics" onclick="rotatepics()" />';
		echo $togglehtml;
		echo "<br/>\n";

	}
	echo '<span class="sr-only">Note changing these filters will reload the page</span>';
	echo '<label>', _('Category:'), ' <select id="filtersel" onchange="chgfilter()">';
	echo '<option value="-1" ';
	if ($catfilter==-1) {echo "selected=1";}
	echo '>', _('All'), '</option>';
	echo '<option value="0" ';
	if ($catfilter==0) { echo "selected=1";}
	echo '>', _('Default'), '</option>';
	$stm = $DBH->prepare("SELECT id,name FROM imas_gbcats WHERE courseid=:courseid ORDER BY name");
	$stm->execute(array(':courseid'=>$cid));
	while ($row = $stm->fetch(PDO::FETCH_NUM)) {
		echo '<option value="'.Sanitize::encodeStringForDisplay($row[0]).'"';
		if ($catfilter==$row[0]) {echo "selected=1";}
		echo '>'.Sanitize::encodeStringForDisplay($row[1]).'</option>';
	}
	echo '<option value="-2" ';
	if ($catfilter==-2) {echo "selected=1";}
	echo '>', ('Category Totals'), '</option>';
	echo '</select></label> &nbsp; ';
	echo '<label>', _('Not Counted:'), " <select id=\"hidenc\" onchange=\"chggbfilters()\">";
	echo "<option value=0 "; writeHtmlSelected($hidenc,0); echo ">", _('Show all'), "</option>";
	echo "<option value=1 "; writeHtmlSelected($hidenc,1); echo ">", _('Show stu view'), "</option>";
	echo "<option value=2 "; writeHtmlSelected($hidenc,2); echo ">", _('Hide all'), "</option>";
	echo "</select></label> &nbsp; ";
	echo '<label>', _('Show:'), " <select id=\"availshow\" onchange=\"chggbfilters()\">";
	echo "<option value=0 "; writeHtmlSelected($availshow,0); echo ">", _('Past due'), "</option>";
	echo "<option value=3 "; writeHtmlSelected($availshow,3); echo ">", _('Past &amp; Attempted'), "</option>";
	echo "<option value=4 "; writeHtmlSelected($availshow,4); echo ">", _('Available Only'), "</option>";
	echo "<option value=1 "; writeHtmlSelected($availshow,1); echo ">", _('Past &amp; Available'), "</option>";
	echo "<option value=2 "; writeHtmlSelected($availshow,2); echo ">", _('All'), "</option></select></label> &nbsp; ";

	if (!$isteacher) {
		echo $togglehtml;
	}

	echo "</div>";
	echo '<script type="text/javascript">
	$(function() {
		$("input[name=hdrs][value='.($headerslocked?1:0).']").prop("checked", true);
		$("input[name=pts][value='.($showpercents?1:0).']").prop("checked", true);
		$("input[name=links][value='.Sanitize::onlyInt($links).']").prop("checked", true);
		$("input[name=pics][value='.Sanitize::onlyInt($showpics).']").prop("checked", true);
		$("input[name=newflag][value='.(($coursenewflag&1)==1?1:0).']").prop("checked", true);
		$("input[name=pgw][value='.(empty($_COOKIE["gbfullw-$cid"])?0:1).']").prop("checked", true);
		setupGBpercents();';
		if ($isteacher && $colorize != '0' && $colorize != null) {
			echo '$("#myTable").hide();';
			echo 'updateColors(document.getElementById("colorsel"));';
			echo '$("#myTable").show();';
		}
		echo '
	});
	</script>';

	if ($isteacher) {
		echo _('Check:'), ' <button type="button" class="linkbutton" onclick="return chkAllNone(\'qform\',\'checked[]\',true)">', _('All'), '</button> <button type="button" class="linkbutton" onclick="return chkAllNone(\'qform\',\'checked[]\',false)">', _('None'), '</button> ';
		echo '<span class="dropdown">';
		echo ' <a tabindex=0 class="dropdown-toggle arrow-down" id="dropdownMenuWithsel" data-toggle="dropdown" aria-haspopup="true" aria-expanded="false">';
		echo _('With Selected').'</a>';
		echo '<ul class="dropdown-menu" role="menu" aria-labelledby="dropdownMenuWithsel">';
		echo ' <li><a href="#" onclick="postGBform(\'Message\');return false;" title="',_("Send a message to the selected students"),'">', _('Message'), "</a></li>";
		if (!isset($CFG['GEN']['noEmailButton'])) {
			echo ' <li><a href="#" onclick="postGBform(\'E-mail\');return false;" title="',_("Send e-mail to the selected students"),'">', _('E-mail'), "</a></li>";
		}
		echo ' <li><a href="#" onclick="copyemails();return false;" title="',_("Copy e-mail addresses of the selected students"),'">', _('Copy E-mails'), "</a></li>";
		echo ' <li><a href="#" onclick="postGBform(\'Make Exception\');return false;" title="',_("Make due date exceptions for selected students"),'">',_('Make Exception'), "</a></li>";
		echo ' <li><a href="#" onclick="postGBform(\'Print Report\');return false;" title="',_("Generate printable grade reports"),'">', _('Print Report'), "</a></li>";
		echo ' <li><a href="#" onclick="postGBform(\'Lock\');return false;" title="',_("Lock selected students out of the course"),'">', _('Lock'), "</a></li>";
		echo ' <li><a href="#" onclick="postGBform(\'Unlock\');return false;" title="',_("Un-Lock selected students from the course"),'">', _('Un-Lock'), "</a></li>";
		if (!isset($CFG['GEN']['noInstrUnenroll'])) {
			echo '<li role="separator" class="divider"></li>';
			echo ' <li><a href="#" onclick="postGBform(\'Unenroll\');return false;" title="',_("Unenroll the selected students"),'">', _('Unenroll'), "</a></li>";
		}

		echo '</ul></span>';

		/*echo _('With Selected:'), '  <button type="submit" name="posted" value="Print Report" title="',_("Generate printable grade reports"),'">',_('Print Report'),'</button> ';
		if (!isset($CFG['GEN']['noEmailButton'])) {
			echo '<button type="submit" name="posted" value="E-mail" title="',_("Send e-mail to the selected students"),'">',_('E-mail'),'</button> ';
		}
		echo '<button type="button" name="posted" value="Copy E-mails" title="',_("Copy e-mail addresses of the selected students"),'" onclick="copyemails()">',_('Copy E-mails'),'</button> ';
		echo '<button type="submit" name="posted" value="Message" title="',_("Send a message to the selected students"),'">',_('Message'),'</button> ';

		if (!isset($CFG['GEN']['noInstrUnenroll'])) {
			echo '<button type="submit" name="posted" value="Unenroll" title="',_("Unenroll the selected students"),'">',_('Unenroll'),'</button> ';
		}
		echo '<button type="submit" name="posted" value="Lock" title="',_("Lock selected students out of the course"),'">',_('Lock'),'</button> ';
		echo '<button type="submit" name="posted" value="Make Exception" title="',_("Make due date exceptions for selected students"),'">',_('Make Exception'),'</button> ';
		*/
	}
	$includelastchange = false;  //don't need it for instructor view
	gbinstrdisp();
	echo "</form>";
	echo "</div>";
	echo _('Meanings:  IP-In Progress (some unattempted questions), UA-Unsubmitted attempt, OT-overtime, PT-practice test, EC-extra credit, NC-no credit, NS-no submission, NR-not manually released<br/><sup>*</sup> Has feedback, <sub>d</sub> Dropped score, <sup>x</sup> Excused score, <sup>e</sup> Has exception <sup>LP</sup> Used latepass'), "\n";
	require_once "../footer.php";

	/*if ($isteacher) {
		echo "<div class=cp>";
		echo "<a href=\"addgrades.php?cid=$cid&gbitem=new&grades=all\">Add Offline Grade</a><br/>";
		echo "<a href=\"gradebook.php?stu=$stu&cid=$cid&export=true\">Export Gradebook</a><br/>";
		echo "Email gradebook to <a href=\"gradebook.php?stu=$stu&cid=$cid&emailgb=me\">Me</a> or <a href=\"gradebook.php?stu=$stu&cid=$cid&emailgb=ask\">to another address</a><br/>";
		echo "<a href=\"gbsettings.php?cid=$cid\">Gradebook Settings</a>";
		echo "<div class=clear></div></div>";
	}
	*/
}

function gbstudisp($stu) {
	global $DBH,$CFG,$hidenc,$cid,$gbmode,$availshow,$isteacher,$istutor,$catfilter,$imasroot,$canviewall,$urlmode;
	global $includeduedate, $includelastchange,$latepasshrs,$latepasses,$hidelocked,$exceptionfuncs;
	global $assessGbUrl, $assessUrl,$staticroot;

	if ($availshow==4) {
		$availshow=1;
		$hidepast = true;
	} else {
        $hidepast = false;
    }
	$equivavailshow = $availshow;
	if ($availshow == 3) {
		$equivavailshow = 1; // treat past & attempted like past & available
	}

	$now = time();
	$hasoutcomes = false;
	if ($stu>0) {
		$stm = $DBH->prepare("SELECT showlatepass,latepasshrs,outcomes FROM imas_courses WHERE id=:id");
		$stm->execute(array(':id'=>$cid));
		list($showlatepass,$latepasshrs,$outcomedata) = $stm->fetch(PDO::FETCH_NUM);
		if ($outcomedata!='') {
			$outcomes = unserialize($outcomedata);
			if (is_array($outcomes) && count($outcomes)>0) {
				$hasoutcomes = true;
			}
		}
		$query = "SELECT imas_students.gbcomment,imas_students.gbinstrcomment,imas_users.email,imas_students.latepass,imas_students.section,imas_students.lastaccess,imas_students.latepassmult FROM imas_students,imas_users WHERE ";
		$query .= "imas_students.userid=imas_users.id AND imas_users.id=:id AND imas_students.courseid=:courseid";
		$stm = $DBH->prepare($query);
		$stm->execute(array(':id'=>$stu, ':courseid'=>$_GET['cid']));
		if ($stm->rowCount()==0) { //shouldn't happen
			echo 'Invalid student id';
			require_once "../footer.php";
			exit;
		}
		list($gbcomment,$gbinstrcomment,$stuemail,$latepasses,$stusection,$lastaccess,$latepassmult) = $stm->fetch(PDO::FETCH_NUM);
		$latepasshrs = $latepasshrs * $latepassmult;
	}
	$curdir = rtrim(dirname(__FILE__), '/\\');

	$gbt = gbtable($stu);

    if ($GLOBALS['myrights'] === 100 && !empty($_GET['showgbt'])) {
        print_r($gbt);
    }

	if ($stu>0) {
		echo '<div style="font-size:1.1em;font-weight:bold">';
		if ($isteacher || $istutor) {
			if ($gbt[1][0][1] != '') {
				$stm = $DBH->prepare("SELECT usersort FROM imas_gbscheme WHERE courseid=:courseid");
				$stm->execute(array(':courseid'=>$cid));
				$usersort = $stm->fetchColumn(0);
			} else {
				$usersort = 1;
			}

			if ($gbt[1][4][2]==1) {
				if(isset($GLOBALS['CFG']['GEN']['AWSforcoursefiles']) && $GLOBALS['CFG']['GEN']['AWSforcoursefiles'] == true) {
					echo "<img class=\"pii-image\" src=\"{$urlmode}{$GLOBALS['AWSbucket']}.s3.amazonaws.com/cfiles/userimg_sm{$gbt[1][4][0]}.jpg\" onclick=\"togglepic(this)\" class=\"mida\" alt=\"User picture\"/> ";
				} else {
					echo "<img class=\"pii-image\" src=\"$imasroot/course/files/userimg_sm{$gbt[1][4][0]}.jpg\" style=\"float: left; padding-right:5px;\" onclick=\"togglepic(this)\" class=\"mida\" alt=\"User picture\"/>";
				}
			}
			$query = "SELECT iu.id,iu.FirstName,iu.LastName,istu.section FROM imas_users AS iu JOIN imas_students as istu ON iu.id=istu.userid WHERE istu.courseid=:courseid ";
			if ($hidelocked) {
				$query .= "AND (istu.locked=0 OR iu.id=:uid) ";
			}
			if ($usersort==0) {
				$query .= "ORDER BY istu.section,iu.LastName,iu.FirstName";
			} else {
				$query .= "ORDER BY iu.LastName,iu.FirstName";
			}
			$query .= " LIMIT 200";
			$stm = $DBH->prepare($query);
			if ($hidelocked) {
				$stm->execute(array(':courseid'=>$cid, ':uid'=>$stu));
			} else {
				$stm->execute(array(':courseid'=>$cid));
			}

			$stulist = $stm->fetchAll(PDO::FETCH_NUM);
			if (count($stulist) >= 200) {
				// too many students for a select; just show the name
				echo '<span class="pii-full-name">'.Sanitize::encodeStringForDisplay($gbt[1][0][0]).'</span>';
			} else {
			$stuidx = array_search($stu, array_column($stulist, 0));
			echo '<button type="button" class="plain prevnext" id="prevstu"'.($stuidx===0?' disabled':'').' onclick="stepstu(-1)" title="'._('Previous student').'" aria-label="'._('Previous student').'">&lt;</button> ';
			echo '<select id="userselect" class="pii-full-name" style="border:0;font-size:1.1em;font-weight:bold" onchange="chgstu(this)" aria-label="'._('Student to display. Will reload the page.') .'">';
			$lastsec = '';
			foreach ($stulist as $row) {
				if ($row[3]!='' && $row[3]!=$lastsec && $usersort==0) {
					if ($lastsec=='') {echo '</optgroup>';}
					echo '<optgroup label="Section '.Sanitize::encodeStringForDisplay($row[3]).'">';
					$lastsec = $row[3];
				}
				echo '<option value="'.Sanitize::encodeStringForDisplay($row[0]).'"';
				if ($row[0]==$stu) {
					echo ' selected="selected"';
				}
				echo '>'.Sanitize::encodeStringForDisplay($row[2]).', '.Sanitize::encodeStringForDisplay($row[1]).'</option>';
			}
			if ($lastsec!='') {echo '</optgroup>';}
			echo '</select>';
			echo ' <button type="button" class="plain prevnext" id="nextstu"'.($stuidx===count($stulist)-1?' disabled':'').' onclick="stepstu(1)" title="'._('Next student').'" aria-label="'._('Next student').'">&gt;</button>';
			}
			echo '<img id="updatingicon" style="display:none" src="'.$staticroot.'/img/updating.gif" alt="Updating..."/>';
			echo ' <span class="small">('.Sanitize::encodeStringForDisplay($gbt[1][0][1]).')</span>';
		} else {
			echo Sanitize::encodeStringForDisplay($gbt[1][0][0]) . ' <span class="small">('.Sanitize::encodeStringForDisplay($gbt[1][0][1]).')</span>';

			$now = time();
		}

		if ($stusection!='') {
			echo ' <span class="small">Section: '.Sanitize::encodeStringForDisplay($stusection).'.</span>';
		}
		$logindate = ($lastaccess>0)?tzdate('D n/j/y g:ia', $lastaccess):_('Never');
		echo ' <span class="small">'._('Last Login: ').$logindate.'.</span>';
		echo '</div>';
		if ($isteacher) {
			echo '<div style="clear:both;display:inline-block" class="cpmid secondary">';
			//echo '<a href="mailto:'.$stuemail.'">', _('Email'), '</a> | ';
			if (!isset($CFG['GEN']['noEmailButton'])) {
				echo "<button type=\"button\" class=\"linkbutton\" onclick=\"GB_show('Send Email','$imasroot/course/sendmsgmodal.php?to=" . Sanitize::onlyInt($stu) . "&sendtype=email&cid=" . Sanitize::courseId($cid) . "',800,'auto')\" title=\"Send Email\">", _('Email'), "</button> | ";
			} else if ($stuemail != '' && $stuemail != 'none@none.com' &&
				substr($stuemail,0,7) !== 'BOUNCED' && filter_var($stuemail, FILTER_VALIDATE_EMAIL)
			) {
				echo '<a href="mailto:'.Sanitize::emailAddress($stuemail).'">', _('Email'), '</a> | ';
			}

			//echo "<a href=\"$imasroot/msgs/msglist.php?cid={$_GET['cid']}&add=new&to=$stu\">", _('Message'), "</a> | ";
			echo "<button type=\"button\" class=\"linkbutton\" onclick=\"GB_show('Send Message','$imasroot/course/sendmsgmodal.php?to=" . Sanitize::onlyInt($stu) . "&sendtype=msg&cid=" . Sanitize::courseId($cid) . "',800,'auto',true,'',null,{label:'"._('Send Message')."',func:'sendmsg'})\" title=\"Send Message\">", _('Message'), "</button> | ";
			//remove since redundant with Make Exception button "with selected"
			//echo "<a href=\"gradebook.php?cid={$_GET['cid']}&uid=$stu&massexception=1\">", _('Make Exception'), "</a> | ";
			echo "<a href=\"listusers.php?cid=" . Sanitize::courseId($cid) . "&chgstuinfo=true&uid=" . Sanitize::onlyInt($stu) . "\">", _('Change Info'), "</a> | ";
			echo "<a href=\"viewloginlog.php?cid=" . Sanitize::courseId($cid) . "&uid=" . Sanitize::onlyInt($stu) . "&from=gb\">", _('Login Log'), "</a> | ";
			echo "<a href=\"viewactionlog.php?cid=" . Sanitize::courseId($cid) . "&uid=" . Sanitize::onlyInt($stu) . "&from=gb\">", _('Activity Log'), "</a> | ";
			echo "<button type=\"button\" class=\"linkbutton\" onclick=\"makeofflineeditable(this); return false;\">", _('Edit Offline Scores'), "</button>";
			echo '</div>';
		} else if ($istutor) {
			echo '<div style="clear:both;display:inline-block" class="cpmid">';
			echo "<a href=\"viewloginlog.php?cid=" . Sanitize::courseId($cid) . "&uid=" . Sanitize::onlyInt($stu) . "&from=gb\">", _('Login Log'), "</a> | ";
			echo "<a href=\"viewactionlog.php?cid=" . Sanitize::courseId($cid) . "&uid=" . Sanitize::onlyInt($stu) . "&from=gb\">", _('Activity Log'), "</a>";
			echo '</div>';
		}

		if (trim($gbcomment)!='' || $isteacher) {
			if ($isteacher) {
				echo "<form method=post action=\"gradebook.php?".Sanitize::encodeStringForDisplay($_SERVER['QUERY_STRING'])."\">";
				echo '<label for="usrcomments">'._('Gradebook Comment').'</label>: '.  "<input type=submit value=\"", _('Update Comment'), "\"> ";
				echo '<button type=button aria-controls=instrcommentwrap class=togglecontrol>';
				if ($gbinstrcomment=='') {
					echo _('Add Instructor Note');
				} else {
					echo _('View Instructor Note');
				}
				echo '</button> <br/>';
				echo "<textarea name=\"usrcomments\" id=\"usrcomments\" rows=3 cols=60>" . Sanitize::encodeStringForDisplay($gbcomment, true) . "</textarea>";
				echo '<div id=instrcommentwrap style="display:none;"><label for=instrnote>'._('Instructor Note').'</label> <button type=submit>'. _('Update Note') .'</button><br>';
				echo "<textarea name=\"instrnote\" id=\"instrnote\" rows=3 cols=60>" . Sanitize::encodeStringForDisplay($gbinstrcomment, true) . "</textarea>";
				echo '</div>';
				echo '</form>';
			} else {
				echo "<div style=\"clear:both;\" class=\"tabpanel\">" . Sanitize::encodeStringForDisplay($gbcomment) . "</div><br/>";
			}
		}
		$lpmsg = '';
		if ($showlatepass==1) {
			if ($latepasses==0) {
				$lpmsg = _('No LatePasses available');
			} else if ($latepasses>1) {
				$lpmsg = sprintf(_('%d LatePasses available'), $latepasses);
			} else {
				$lpmsg = _('One LatePass available');
			}
			if ($isteacher || $istutor) {echo '<br/>';}
		}
		if (!$isteacher && !$istutor) {
			echo Sanitize::encodeStringForDisplay($lpmsg);
		}

	}
	echo "<form method=\"post\" id=\"qform\" action=\"gradebook.php?".Sanitize::fullQueryString($_SERVER['QUERY_STRING'])."&uid=" . Sanitize::onlyInt($stu) . "\">";
	//echo "<input type='button' onclick='conditionalColor(\"myTable\",1,50,80);' value='Color'/>";
	if ($isteacher && $stu>0) {
		echo '<button type="submit" value="Save Changes" style="display:none"; id="savechgbtn">', _('Save Changes'), '</button> ';
		echo _('Check:'), ' <button type="button" class="linkbutton" onclick="return chkAllNone(\'qform\',\'assesschk[]\',true)">All</button> <button type="button" class="linkbutton" onclick="return chkAllNone(\'qform\',\'assesschk[]\',false)">', _('None'), '</button> ';
		echo _('With selected:');
		echo ' <button type="submit" value="Make Exception" name="posted">',_('Make Exception'),'</button> ';
		echo ' <button type="submit" value="Excuse Grade" name="posted" onclick="return confirm(\'Are you sure you want to excuse these grades?\')">',_('Excuse Grade'),'</button> ';
		echo ' <button type="submit" value="Un-excuse Grade" name="posted" onclick="return confirm(\'Are you sure you want to un-excuse these grades?\')">',_('Un-excuse Grade'),'</button> '.Sanitize::encodeStringForDisplay($lpmsg).'';
	}
	echo '<table id="myTable" class="gb gbstu" style="position:relative;">';
	echo '<thead><tr>';
	$sarr = array();
	if ($stu>0 && $isteacher) {
		echo '<th class="nolabel"><span class="sr-only">'._('Pictures'). '</span></th>';
	}
	echo '<th>', _('Item'), '</th><th>', _('Percent'), '</th><th>', _('Grade'), '</th><th>', _('Possible'), '</th>';
	if ($stu>0 && $isteacher) {
		echo '<th>', _('Time Spent (In Questions)'), '</th>';
		$sarr = "false,'S','N','N','N','N'";
	} else if ($stu==-1) {
		echo '<th>', _('Time Spent (In Questions)'), '</th>';
		$sarr = "'S','N','N','N','N'";
	} else {
		$sarr = "'S','N','N','N'";
	}
	if ($stu>0) {
		if ($includelastchange) {
			echo '<th>'._('Last Changed').'</th>';
			$sarr .= ",'D'";
		}
		if ($includeduedate) {
			echo '<th>'._('Due Date').'</th>';
			$sarr .= ",'D'";
		}
		echo '<th class="fbhdr nolabel">', _('Feedback');
		echo '<br/>';
		echo '<button type="button" class="linkbutton small feedbacksh pointer" onclick="return showfb('.Sanitize::onlyInt($stu).',\'all\')">', _('View All'), '</button>';
		echo '</th>';
		$sarr .= ",'N'";
	}
	echo '</tr></thead><tbody>';
	if ($catfilter>-2) {
		for ($i=0;$i<count($gbt[0][1]);$i++) { //assessment headers
			if (!$isteacher && !$istutor && $gbt[0][1][$i][4]==0) { //skip if hidden
				continue;
			}
			if ($hidenc==1 && $gbt[0][1][$i][4]==0) { //skip NC
				continue;
			} else if ($hidenc==2 && ($gbt[0][1][$i][4]==0 || $gbt[0][1][$i][4]==3)) {//skip all NC
				continue;
			}
			if ($gbt[0][1][$i][3]>$equivavailshow) {
				continue;
			}
			if ($hidepast && $gbt[0][1][$i][3]==0) {
				continue;
            }
            if (isset($gbt[0][1][$i][17]) && !in_array(strtolower($stusection ?? ''), $gbt[0][1][$i][17])) {
                // is section limited, and this student isn't in the section
                continue;
            }

			echo '<tr class="grid">';
			if ($stu>0 && $isteacher) {
				if ($gbt[0][1][$i][6]==0) {
					echo '<td><input type="checkbox" name="assesschk[]" value="'.$gbt[0][1][$i][7] .'" id="chkbx'.$i.'" /></td>';
				} else if ($gbt[0][1][$i][6]==1) {
					echo '<td><input type="checkbox" name="offlinechk[]" value="'.$gbt[0][1][$i][7] .'" id="chkbx'.$i.'" /></td>';
				} else if ($gbt[0][1][$i][6]==2) {
					echo '<td><input type="checkbox" name="discusschk[]" value="'.$gbt[0][1][$i][7] .'" id="chkbx'.$i.'" /></td>';
				} else if ($gbt[0][1][$i][6]==3) {
					echo '<td><input type="checkbox" name="exttoolchk[]" value="'.$gbt[0][1][$i][7] .'" id="chkbx'.$i.'" /></td>';
				} else {
					echo '<td></td>';
				}
			}
			echo '<th class="cat'.Sanitize::onlyInt(($gbt[0][1][$i][1]%10)).'" scope="row">';
			if ($stu>0 && $isteacher && $gbt[0][1][$i][6] >= 0 && $gbt[0][1][$i][6] < 4) {
				echo '<label for="chkbx'.$i.'">';
			}

			$showlink = false;
			if ($stu > 0 && $gbt[0][1][$i][6]==0 && $gbt[0][1][$i][3]==1 && $gbt[1][1][$i][13]==1 && !$isteacher && !$istutor) {
				$showlink = true;
				if ($gbt[0][1][$i][15] > 1) {
					echo '<a href="'.$assessUrl.'?cid='.$cid.'&aid='.$gbt[0][1][$i][7].'"';
				} else {
					echo '<a href="../assessment/showtest.php?cid='.$cid.'&id='.$gbt[0][1][$i][7].'"';
				}
				if (abs($gbt[0][1][$i][13])>0 && $gbt[0][1][$i][15]==1) {
					$tlwrds = '';
					$timelimit = abs($gbt[0][1][$i][13])*$gbt[1][4][4];
					if ($timelimit>3600) {
						$tlhrs = floor($timelimit/3600);
						$tlrem = $timelimit % 3600;
						$tlmin = floor($tlrem/60);
						$tlsec = $tlrem % 60;
						$tlwrds = "$tlhrs " . _('hour');
						if ($tlhrs > 1) { $tlwrds .= "s";}
						if ($tlmin > 0) { $tlwrds .= ", $tlmin " . _('minute');}
						if ($tlmin > 1) { $tlwrds .= "s";}
						if ($tlsec > 0) { $tlwrds .= ", $tlsec " . _('second');}
						if ($tlsec > 1) { $tlwrds .= "s";}
					} else if ($timelimit>60) {
						$tlmin = floor($timelimit/60);
						$tlsec = $timelimit % 60;
						$tlwrds = "$tlmin " . _('minute');
						if ($tlmin > 1) { $tlwrds .= "s";}
						if ($tlsec > 0) { $tlwrds .= ", $tlsec " . _('second');}
						if ($tlsec > 1) { $tlwrds .= "s";}
					} else {
						$tlwrds = $timelimit . _(' second(s)');
					}
					if ($timelimit > $gbt[0][1][$i][11] - $now) {
						echo " onclick='return confirm(\"", sprintf(_('This assessment has a time limit of %s, but that will be restricted by the upcoming due date. Click OK to start or continue working on the assessment.'), $tlwrds), "\")' ";
					} else {
						echo " onclick='return confirm(\"", sprintf(_('This assessment has a time limit of %s.  Click OK to start or continue working on the assessment.'), $tlwrds), "\")' ";
					}
				}
				echo '>';
			}
			echo Sanitize::encodeStringForDisplay($gbt[0][1][$i][0]);
			if ($showlink) {
				echo '</a>';
			}
			if ($stu>0 && $isteacher && $gbt[0][1][$i][6] >= 0 && $gbt[0][1][$i][6] < 4) {
				echo '</label>';
			}
			$afterduelatepass = false;
			if (!$isteacher && !$istutor && $latepasses>0 && !isset($gbt[1][1][$i][10])) {
				//not started, so no canuselatepass record
				$gbt[1][1][$i][10] = $exceptionfuncs->getCanUseAssessLatePass(array('id'=>$gbt[0][1][$i][7], 'enddate'=>$gbt[0][1][$i][11], 'allowlate'=>$gbt[0][1][$i][12], 'LPcutoff'=>$gbt[0][1][$i][14]));
			}
			/*if (!$isteacher && !$istutor && $latepasses>0  &&	(
				(isset($gbt[1][1][$i][10]) && $gbt[1][1][$i][10]>0 && !in_array($gbt[0][1][$i][7],$viewedassess)) ||  //started, and already figured it's ok
				(!isset($gbt[1][1][$i][10]) && $now<$gbt[0][1][$i][11]) || //not started, before due date
				(!isset($gbt[1][1][$i][10]) && $gbt[0][1][$i][12]>10 && $now-$gbt[0][1][$i][11]<$latepasshrs*3600 && !in_array($gbt[0][1][$i][7],$viewedassess)) //not started, within one latepass
			    )) {*/
			if (!$isteacher && !$istutor && $latepasses>0 && $gbt[1][1][$i][10]==true) { //if canuselatepass
				echo ' <span class="small"><a href="redeemlatepass.php?cid='.$cid.'&aid='.$gbt[0][1][$i][7].'&from=gb">[';
				echo _('Use LatePass').']</a></span>';
				if ($now>$gbt[0][1][$i][11]) {
					$afterduelatepass = true;
				}
			}
			if (!$isteacher && !$istutor && !empty($gbt[1][1][$i][16])) {
				echo ' <span class="small"><a href="'.$assessUrl.'?cid='.$cid.'&aid='.$gbt[0][1][$i][7].'#/showwork">[';
				echo _('Attach Work') .']</a></span>';
			}

			echo '</th>';

			echo '<td>';
			if (isset($gbt[1][1][$i][0]) && is_numeric($gbt[1][1][$i][0])) {
				if ($gbt[0][1][$i][2]>0) {
					echo round(100*$gbt[1][1][$i][0]/$gbt[0][1][$i][2],1).'%';
				}
			} else if (isset($gbt[1][1][$i][0]) && $gbt[1][1][$i][0] === 'N/A') {
				echo 'N/A';
			} else {
				echo '0%';
			}
			echo '</td>';

			echo '<td>';

			$haslink = false;

			if ($isteacher || $istutor || !empty($gbt[1][1][$i][2])) { //show link
				if ($gbt[0][1][$i][6]==0) {//online
					if ($stu==-1) { //in averages
						if (isset($gbt[1][1][$i][0])) { //has score
							if ($gbt[0][1][$i][15] > 1) {
								echo "<a href=\"gb-itemanalysis2.php?stu=$stu&cid=$cid&aid={$gbt[0][1][$i][7]}\">";
							} else {
								echo "<a href=\"gb-itemanalysis.php?stu=$stu&cid=$cid&aid={$gbt[0][1][$i][7]}\">";
							}
							$haslink = true;
						}
					} else {
						if (isset($gbt[1][1][$i][0])) { //has score
							if ($gbt[0][1][$i][15] > 1) { // assess2
								$querymap = array(
	                                'stu' => $stu,
	                                'cid' => $cid,
	                                'aid' => $gbt[0][1][$i][7],
	                                'uid' => $gbt[1][4][0]
	                            );

								echo '<a href="'.$assessGbUrl.'?' . Sanitize::generateQueryStringFromMap($querymap) . "\"";
							} else {
								$querymap = array(
	                                'stu' => $stu,
	                                'cid' => $cid,
	                                'asid' => $gbt[1][1][$i][4],
	                                'uid' => $gbt[1][4][0]
	                            );

								echo '<a href="gb-viewasid.php?' . Sanitize::generateQueryStringFromMap($querymap) . "\"";
							}
							if ($afterduelatepass) {
								echo ' onclick="return confirm(\''._('If you view this assignment, you will not be able to use a LatePass on it').'\');"';
							}
							echo ">";
							$haslink = true;
						} else if ($isteacher) {
							if ($gbt[0][1][$i][15] > 1) { // assess2
								$querymap = array(
                    'stu' => $stu,
                    'cid' => $cid,
                    'aid' => $gbt[0][1][$i][7],
                    'uid' => $gbt[1][4][0]
                );

								echo '<a href="'.$assessGbUrl.'?' . Sanitize::generateQueryStringFromMap($querymap) . "\">";
							} else {
                $querymap = array(
                    'stu' => $stu,
                    'cid' => $cid,
                    'aid' => $gbt[0][1][$i][7],
                    'uid' => $gbt[1][4][0],
                    'asid' => 'new'
                );

                echo '<a href="gb-viewasid.php?' . Sanitize::generateQueryStringFromMap($querymap) . "\">";
							}
							$haslink = true;
						}
					}
				} else if ($gbt[0][1][$i][6]==1) {//offline
					if ($isteacher || ($istutor && $gbt[0][1][$i][8]==1)) {
						if ($stu==-1) {
							if (isset($gbt[1][1][$i][0])) { //has score
                                $querymap = array(
                                    'stu' => $stu,
                                    'cid' => $cid,
                                    'grades' => 'all',
                                    'gbitem' => $gbt[0][1][$i][7]
                                );

                                echo '<a href="addgrades.php?' . Sanitize::generateQueryStringFromMap($querymap) . "\">";
								$haslink = true;
							}
						} else {
                            $querymap = array(
                                'stu' => $stu,
                                'cid' => $cid,
                                'grades' => $gbt[1][4][0],
                                'gbitem' => $gbt[0][1][$i][7]
                            );

                            echo '<a href="addgrades.php?' . Sanitize::generateQueryStringFromMap($querymap) . "\">";
							$haslink = true;
						}
					}
				} else if ($gbt[0][1][$i][6]==2) {//discuss
					if ($stu != -1) {
                        $querymap = array(
                            'cid' => $cid,
                            'stu' => $stu,
                            'uid' => $gbt[1][4][0],
                            'fid' => $gbt[0][1][$i][7]
                        );

                        echo '<a href="viewforumgrade.php?' . Sanitize::generateQueryStringFromMap($querymap) . "\">";
						$haslink = true;
					}
				} else if ($gbt[0][1][$i][6]==3) {//exttool
					if ($isteacher || ($istutor && $gbt[0][1][$i][8]==1)) {
					    $querymap = array(
					        'cid' => $cid,
                            'stu' => $stu,
                            'grades' => $gbt[1][4][0],
                            'lid' => $gbt[0][1][$i][7]
                        );

					    echo '<a href="edittoolscores.php?' . Sanitize::generateQueryStringFromMap($querymap) . "\">";
						$haslink = true;
					}
				}
			}
			if (isset($gbt[1][1][$i][0])) {
                echo $gbt[1][1][$i][0];
                if (isset($gbt[1][1][$i][3])) {
                    if ($gbt[1][1][$i][3]>9) {
                        $gbt[1][1][$i][3] -= 10;
                    }
                    if ($gbt[1][1][$i][3]==1 && $gbt[1][1][$i][0] !== 'NC') {
                        echo ' (NC)';
                    } else if ($gbt[1][1][$i][3]==2) {
                        echo ' (IP)';
                    } else if ($gbt[1][1][$i][3]==5) {
                        echo ' (UA)';
                    } else if ($gbt[1][1][$i][3]==3) {
                        // echo ' (OT)';
                    } else if ($gbt[1][1][$i][3]==4) {
                        echo ' (PT)';
                    } else if ($gbt[1][1][$i][3]==6) {
                        echo ' (NS)';
                    } else if ($gbt[1][1][$i][3]==7) {
                        echo ' (NR)';
                    }
                }
			} else {
				echo '-';
			}
			if ($haslink) { //show link
				echo '</a>';
			}
			$exceptionnote = '';
			if (isset($gbt[1][1][$i][6]) ) {  //($isteacher || $istutor) &&
				if ($gbt[1][1][$i][6]>1) {
					if ($gbt[1][1][$i][6]>2) {
						$exceptionnote = '<sup>LP ('.($gbt[1][1][$i][6]-1).')</sup>';
					} else {
						$exceptionnote = '<sup>LP</sup>';
					}
				} else {
					$exceptionnote = '<sup>e</sup>';
				}
				echo $exceptionnote;
			}
			if (!empty($gbt[1][1][$i][14])) { //excused
				echo '<sup>x</sup>';
			}
			if (isset($gbt[1][1][$i][5]) && ($gbt[1][1][$i][5]&(1<<$availshow)) && !$hidepast) {
				echo '<sub>d</sub>';
			}
			echo '</td>';

			echo '<td>';
			if ($gbt[0][1][$i][4]==0 || $gbt[0][1][$i][4]==3) {
				echo $gbt[0][1][$i][2].'&nbsp;', _('pts'), ' ', _('(Not Counted)');
			} else {
				echo $gbt[0][1][$i][2].'&nbsp;', _('pts');
				if ($gbt[0][1][$i][4]==2) {
					echo ' (EC)';
				}
			}
			if ($gbt[0][1][$i][5]==1 && $gbt[0][1][$i][6]==0) {
				echo ' (PT)';
			}
			echo '</td>';

			if ($stu>0 && $isteacher) {
				if (isset($gbt[1][1][$i][7]) && $gbt[1][1][$i][7] > -1) {
					echo '<td>'.$gbt[1][1][$i][7].' min ('.$gbt[1][1][$i][8].' min)</td>';
				} else {
					echo '<td></td>';
				}
				
			} else if ($stu==-1) {
				if (isset($gbt[1][1][$i][7]) && $gbt[1][1][$i][7]>-1) {
					echo '<td>'.$gbt[1][1][$i][7].' min ('.$gbt[1][1][$i][8].' min)</td>';
				} else {
					echo '<td></td>';
				}
			}
			if ($stu>0) {
				if ($includelastchange) {
					if (!empty($gbt[1][1][$i][9]) && $gbt[1][1][$i][9]>0) {
						echo '<td>'.tzdate('n/j/y g:ia', $gbt[1][1][$i][9]);
					} else {
						echo '<td></td>';
					}
				}
				if ($includeduedate) {
					if ($gbt[0][1][$i][6]!=1 &&  //skip offline
						$gbt[0][1][$i][11]<2000000000 && $gbt[0][1][$i][11]>0) {
						echo '<td>'.tzdate('n/j/y g:ia',$gbt[0][1][$i][11]);
					} else {
						echo '<td>-';
					}
					echo $exceptionnote;
					echo '</td>';
				}
				if ((empty($gbt[1][1][$i][1])) || (isset($gbt[1][1][$i][0]) && $gbt[1][1][$i][0]==='N/A')) { //no feedback
					echo '<td></td>';
				} else if ($gbt[0][1][$i][6]==0) { //online
					if ($gbt[0][1][$i][15]>1) { //assess2
						echo '<td><button type="button" class="linkbutton" onclick="return showfb('.Sanitize::onlyInt($gbt[0][1][$i][7]).',\'A2\','.Sanitize::onlyInt($gbt[1][4][0]).','.($haslink?1:0).')">', _('View Feedback'), '</button></td>';
					} else {
						echo '<td><button type="button" class="linkbutton" onclick="return showfb('.Sanitize::onlyInt($gbt[1][1][$i][4]).',\'A\')">', _('View Feedback'), '</button></td>';
					}
				} else if ($gbt[0][1][$i][6]==1) { //offline
					echo '<td><button type="button" class="linkbutton" onclick="return showfb('.Sanitize::onlyInt($gbt[1][1][$i][2]).',\'O\')">', _('View Feedback'), '</button></td>';
				} else if ($gbt[0][1][$i][6]==3) { //exttool
					echo '<td><button type="button" class="linkbutton" onclick="return showfb('.Sanitize::onlyInt($gbt[1][1][$i][2]).',\'E\')">', _('View Feedback'), '</button></td>';
				} else if ($gbt[0][1][$i][6]==2) { //forum
					echo '<td><button type="button" class="linkbutton" onclick="return showfb('.Sanitize::onlyInt($gbt[0][1][$i][7]).',\'F\','.Sanitize::onlyInt($gbt[1][4][0]).')">', _('View Feedback'), '</button></td>';
				}
			}
			echo '</tr>';
		}
	}
	echo '</tbody></table><br/>';
	if (!$hidepast) {
		$stm = $DBH->prepare("SELECT stugbmode FROM imas_gbscheme WHERE courseid=:courseid");
		$stm->execute(array(':courseid'=>Sanitize::courseId($cid)));
		$show = $stm->fetchColumn(0);
		//echo '</tbody></table><br/>';
		if (($show&15)>0 || $canviewall) { // at least one
		echo '<table class="gb gbstu gbtot"><thead>';
		echo '<tr>';
		echo '<th class="nolabel">', _('Totals'), '</th>';
		$instronlynote = '<br><span class=small><i>'._('Not shown to students').'</i></span>';
		if (($show&1)==1 || ($canviewall && $availshow == 0)) {
			echo '<th>', _('Past Due');
			if (($show&1)!=1) { 
				echo $instronlynote;
			}
			echo '</th>';
		}
		if (($show&2)==2 || ($canviewall && $availshow == 3)) {
			echo '<th>', _('Past Due and Attempted');
			if (($show&2)!=2) { 
				echo $instronlynote;
			}
			echo '</th>';
		}
		if (($show&4)==4 || ($canviewall && $availshow == 1)) {
			echo '<th>', _('Past Due and Available');
			if (($show&4)!=4) { 
				echo $instronlynote;
			}
			echo '</th>';
		}
		if (($show&8)==8 || ($canviewall && $availshow == 2)) {
			echo '<th>', _('All');
			if (($show&8)!=8) { 
				echo $instronlynote;
			}
			echo '</th>';
		}
		echo '</tr>';
		echo '</thead><tbody>';
		
        
		if (count($gbt[0][2])>1 || $catfilter!=-1) { //want to show cat headers?
			//$donedbltop = false;
			for ($i=0;$i<count($gbt[0][2]);$i++) { //category headers
				if ($equivavailshow<2 && $gbt[0][2][$i][2]>1) {
					continue;
				} else if ($availshow==2 && $gbt[0][2][$i][2]==3) {
					continue;
				}
				//if (!$donedbltop) {
				//	echo '<tr class="grid dbltop">';
				//	$donedbltop = true;
				//} else {
					echo '<tr class="grid">';
				//}
				echo '<th scope=row class="cat'.Sanitize::onlyFloat($gbt[0][2][$i][1]%10).'"><span class="cattothdr">'.Sanitize::encodeStringForDisplay($gbt[0][2][$i][0]);
                if ($gbt[0][2][$i][13]==1) { //averaged percents
                    echo '<sup>AP</sup>';
                }
                echo '</span>';
				if (isset($gbt[0][2][$i][11])) {  //category weight
					echo ' ('.Sanitize::onlyFloat($gbt[0][2][$i][11]).'%)';
				}
				echo '</th>';
				if (($show&1)==1 || ($canviewall && $availshow == 0)) { //past
					echo '<td>';
					//show points in points-based mode
					if ($gbt[1][2][$i][4] == 0) {
						echo 'N/A';
					} else {
						if ($gbt[0][4][0]==0) {
							echo Sanitize::onlyFloat($gbt[1][2][$i][0]).'/'.Sanitize::onlyFloat($gbt[1][2][$i][4]).' (';
						}
						echo round(100*$gbt[1][2][$i][0]/$gbt[1][2][$i][4],1).'%';

						if ($gbt[0][4][0]==0) {
							echo ')';
						} else if ($gbt[0][2][$i][13]==0) { //if not points-based and not averaged percents
							echo ' ('.Sanitize::onlyFloat($gbt[1][2][$i][0]).'/'.Sanitize::onlyFloat($gbt[1][2][$i][4]).')';
						}
					}
					echo '</td>';
				}
				if (($show&2)==2 || ($canviewall && $availshow == 3)) { //past and attempted
					echo '<td>';
					//show points in points-based mode
					if ($gbt[1][2][$i][7] == 0) {
						echo 'N/A';
					} else {
						if ($gbt[0][4][0]==0) {
							echo Sanitize::onlyFloat($gbt[1][2][$i][3]).'/'.Sanitize::onlyFloat($gbt[1][2][$i][7]).' (';
						}
						echo round(100*$gbt[1][2][$i][3]/$gbt[1][2][$i][7],1).'%';

						if ($gbt[0][4][0]==0) {
							echo ')';
						} else if ($gbt[0][2][$i][13]==0) { //if not points-based and not averaged percents
							echo ' ('.Sanitize::onlyFloat($gbt[1][2][$i][3]).'/'.Sanitize::onlyFloat($gbt[1][2][$i][7]).')';
						}
					}
					echo '</td>';
				}
				if (($show&4)==4 || ($canviewall && $availshow == 1)) { //past and avail
					echo '<td>';
					if ($gbt[1][2][$i][5] == 0) {
						echo 'N/A';
					} else {
					//show points in points-based mode
						if ($gbt[0][4][0]==0) {
							echo Sanitize::onlyFloat($gbt[1][2][$i][1]).'/'.Sanitize::onlyFloat($gbt[1][2][$i][5]).' (';
						}
						echo round(100*$gbt[1][2][$i][1]/$gbt[1][2][$i][5],1).'%';

						if ($gbt[0][4][0]==0) {
							echo ')';
						} else if ($gbt[0][2][$i][13]==0) { //if not points-based and not averaged percents
							echo ' ('.Sanitize::onlyFloat($gbt[1][2][$i][1]).'/'.Sanitize::onlyFloat($gbt[1][2][$i][5]).')';
						}
					}
					echo '</td>';
				}
				if (($show&8)==8 || ($canviewall && $availshow == 2)) { //all
					echo '<td>';
					if ($gbt[1][2][$i][6] == 0) {
						echo 'N/A';
					} else {
						//show points in points-based mode
						if ($gbt[0][4][0]==0) {
							echo Sanitize::onlyFloat($gbt[1][2][$i][2]).'/'.Sanitize::onlyFloat($gbt[1][2][$i][6]).' (';
						}
						echo round(100*$gbt[1][2][$i][2]/$gbt[1][2][$i][6],1).'%';

						if ($gbt[0][4][0]==0) {
							echo ')';
						} else if ($gbt[0][2][$i][13]==0) { //if not points-based and not averaged percents
							echo ' ('.Sanitize::onlyFloat($gbt[1][2][$i][2]).'/'.Sanitize::onlyFloat($gbt[1][2][$i][6]).')';
						}
					}
					echo '</td>';
				}

				echo '</tr>';
			}
		}
		//Totals
		if ($catfilter<0 && isset($gbt[1][3]) && (($show&16)==0 || $canviewall)) {
			echo '<tr class="grid">';
			if ($gbt[0][4][0]==0) { //using points based
				echo '<td>', _('Total'), '</td>';
				if (($show&1)==1 || ($canviewall && $availshow == 0)) {
					if ($gbt[1][3][4] > 0) {}
					$pct = ($gbt[1][3][4] > 0) ? round(100*$gbt[1][3][0]/$gbt[1][3][4], 1) : 0;
					echo '<td>'.Sanitize::onlyFloat($gbt[1][3][0]).'/'.Sanitize::onlyFloat($gbt[1][3][4]).' ('.$pct.'%)</td>';
				}
				if (($show&2)==2 || ($canviewall && $availshow == 3)) {
					$pct = ($gbt[1][3][7] > 0) ? round(100*$gbt[1][3][3]/$gbt[1][3][7], 1) : 0;
					echo '<td>'.Sanitize::onlyFloat($gbt[1][3][3]).'/'.Sanitize::onlyFloat($gbt[1][3][7]).' ('.$pct.'%)</td>';
				}
				if (($show&4)==4 || ($canviewall && $availshow == 1)) {
					$pct = ($gbt[1][3][5] > 0) ? round(100*$gbt[1][3][1]/$gbt[1][3][5], 1) : 0;
					echo '<td>'.Sanitize::onlyFloat($gbt[1][3][1]).'/'.Sanitize::onlyFloat($gbt[1][3][5]).' ('.$pct.'%)</td>';
				}
				if (($show&8)==8 || ($canviewall && $availshow == 2)) {
					$pct = ($gbt[1][3][6] > 0) ? round(100*$gbt[1][3][2]/$gbt[1][3][6], 1) : 0;
					echo '<td>'.Sanitize::onlyFloat($gbt[1][3][2]).'/'.Sanitize::onlyFloat($gbt[1][3][6]).' ('.$pct.'%)</td>';
				}

			} else {
				echo '<td>', _('Weighted Total'), '</td>';
				if (($show&1)==1 || ($canviewall && $availshow == 0)) {
					echo '<td>'.(($gbt[1][3][4] > 0) ? round(100*$gbt[1][3][0]/$gbt[1][3][4], 1) : 0) .'%</td>';
				}
				if (($show&2)==2 || ($canviewall && $availshow == 3)) {
					echo '<td>'.(($gbt[1][3][7] > 0) ? round(100*$gbt[1][3][3]/$gbt[1][3][7], 1) : 0) .'%</td>';
				}
				if (($show&4)==4 || ($canviewall && $availshow == 1)) {
					echo '<td>'.(($gbt[1][3][5] > 0) ? round(100*$gbt[1][3][1]/$gbt[1][3][5], 1) : 0) .'%</td>';
				}
				if (($show&8)==8 || ($canviewall && $availshow == 2)) {
					echo '<td>'.(($gbt[1][3][6] > 0) ? round(100*$gbt[1][3][2]/$gbt[1][3][6], 1) : 0) .'%</td>';
				}
			}
			echo '</tr>';

		}
		echo '</tbody></table><br/>';
		echo '<dl class="inlinedl">';
		$outcometype = 0;
		if (($show&1)==1) {
			echo _('<dt>Past Due:</dt> <dd>total only includes items whose due date has passed.  Current assignments are not counted in this total.'), '<br/></dd>';
		}
		if (($show&2)==2) {
			echo _('<dt>Past Due and Attempted:</dt> <dd> total includes items whose due date has passed, as well as currently available items you have started working on.'), '<br/></dd>';
			$outcometype = 1;
		}
		if (($show&4)==4 || true) {
			echo _('<dt>Past Due and Available:</dt> <dd> total includes items whose due date has passed as well as currently available items, even if you haven\'t started working on them yet.'), '<br/></dd>';
		}
		if (($show&8)==8) {
			echo _('<dt>All:</dt> <dd> total includes all items: past, current, and future to-be-done items.'), '<br/></dd>';
		}
		echo '</dl>';
		}
		if ($hasoutcomes) {
			echo '<p>';
			echo '<a href="outcomereport.php?' . Sanitize::generateQueryStringFromMap(array('stu' => $stu,
					'report' => 'outstu', 'cid' => $cid, 'type' => $outcometype ?? 0)) . '">';
			echo _('View Outcome Report');
			echo '</a>';
			echo '</p>';
		}
	}

	if ($hidepast && $isteacher && $stu>0) {
		echo '<p><button type="submit" value="Save Changes" style="display:none"; id="savechgbtn">', _('Save Changes'), '</button>';
		echo '<button type="submit" value="Make Exception" name="massexception" >', _('Make Exception'), '</button> ', _('for selected assessments'), '</p>';
	}

	echo "</form>";

	echo "<script>initSortTable('myTable',Array($sarr),false);</script>\n";

}

function gbInstrCatHdrs(&$gbt, &$collapsegbcat, &$row1, &$row2) {
	global $catfilter, $availshow, $totonleft, $cid;

	$n = 0;
	$tots1 = '';
	$tots2 = '';
	if ($catfilter<0) {
		if ($gbt[0][4][0]==0) { //using points based
			$tots1 .= '<th><div><span class="cattothdr">'. _('Total'). '</span></div></th>';
			if ($availshow<3) {
				$tots2 .= '<td><div><span class="cattothdr">'.$gbt[0][3][$availshow].'&nbsp;'. _('pts'). '</span></div></td>';
			} else {
				$tots2 .= '<td><div></div></td>';
			}
			$tots1 .= '<th><div>%</div></th>';
			$tots2 .= '<td><div></div></td>';
			$n+=2;
		} else {
			$tots1 .= '<th><div><span class="cattothdr">'. _('Weighted Total %'). '</span></div></th>';
			$tots2 .= '<td><div></div></td>';
			$n++;
		}
	}
	if ($totonleft) {
		$row1 .= $tots1;
		$row2 .= $tots2;
	}
	if (count($gbt[0][2])>1 || $catfilter!=-1) { //want to show cat headers?
		for ($i=0;$i<count($gbt[0][2]);$i++) { //category headers
			if (($availshow<2 || $availshow==3) && $gbt[0][2][$i][2]>1) {
				continue;
			} else if ($availshow==2 && $gbt[0][2][$i][2]==3) { //don't show future in cur view
				continue;
			} else if ($availshow==0 && $gbt[0][2][$i][2]==1) { //don't show cur in past view
				continue;
			}
			$th = '<th class="cat'.($gbt[0][2][$i][1]%10).'"';
			if ($gbt[0][4][0]==0) { //using points based
				$th .= ' data-pts="'.$gbt[0][2][$i][3+$availshow].'"';
			}
			$th .= '><div><span class="cattothdr">';
			$row1 .= $th . formatHeaderText($gbt[0][2][$i][0]) . '</span></div></th>';
			$d2 = '';
			if ($availshow<3) {
				if ($gbt[0][4][0]==0) { //using points based
					$d2 .= $gbt[0][2][$i][3+$availshow].'&nbsp;'. _('pts');
				} else {
					$d2 .= $gbt[0][2][$i][11].'%';
				}
			} else if ($availshow==3) { //past and attempted
				if (isset($gbt[0][2][$i][11])) {
					$d2 .= $gbt[0][2][$i][11].'%';
				}
			}
			if ($d2 != '') { $d2 .= '<br/>'; }
			if (isset($collapsegbcat[$gbt[0][2][$i][1]]) && $collapsegbcat[$gbt[0][2][$i][1]]==0) {
				$d2 .= "<a class=small href=\"gradebook.php?cid=$cid&amp;cat={$gbt[0][2][$i][10]}&amp;catcollapse=2\">". _('[Collapse]'). "</a>";
			} else {
				$d2 .= "<a class=small href=\"gradebook.php?cid=$cid&amp;cat={$gbt[0][2][$i][10]}&amp;catcollapse=0\">". _('[Expand]'). "</a>";
			}
			$row2 .= '<td class="cat'.($gbt[0][2][$i][1]%10).'"><div><span class="cattothdr">'.$d2.'</span></div></td>';
			$n++;
		}
	}
	if (!$totonleft) {
		$row1 .= $tots1;
		$row2 .= $tots2;
	}
	return $n;
}
function gbInstrCatCols(&$gbt, $i, $insdiv, $enddiv) {
	global $catfilter, $availshow, $totonleft, $cid;

	//total totals
	$tot = '';
	if ($catfilter<0) {
        if (isset($gbt[0][3][3+$availshow])) {
            $fivenum = "<span data-tip=\"". _('5-number summary:'). " {$gbt[0][3][3+$availshow]}\">";
        } else {
            $fivenum = '<span>';
        }
		if (!empty($gbt[$i][3][4+$availshow]) && $gbt[$i][3][4+$availshow]>0) {
			$pct = round(100*$gbt[$i][3][$availshow]/$gbt[$i][3][4+$availshow],1);
		} else {
			$pct = 0;
		}
		if ($availshow==3 || $gbt[0][4][0]==0) { //attempted or using points based
			if ($gbt[$i][0][0]=='Averages') {
				if ($gbt[0][4][0]==0) { //using points based
					$tot .= '<td class="c">'.$insdiv.$pct.'%'.$enddiv .'</td>';
				}
				$tot .= '<td class="c">'.$insdiv.$fivenum.$pct.'%</span>'.$enddiv .'</td>';
			} else {
				if ($gbt[0][4][0]==0) { //using points based
					$tot .= '<td class="c">'.$insdiv.$gbt[$i][3][$availshow].'/'.$gbt[$i][3][4+$availshow].$enddiv.'</td>';
					$tot .= '<td class="c">'.$insdiv.$pct .'%'.$enddiv .'</td>';

				} else {
					$tot .= '<td class="c">'.$insdiv.$pct.'%'.$enddiv .'</td>';
				}
			}
		} else {
			if ($gbt[0][4][0]==0) { //using points based
				$tot .= '<td class="c">'.$insdiv.$gbt[$i][3][$availshow].$enddiv .'</td>';
				if ($gbt[$i][0][0]=='Averages') {
					$tot .= '<td class="c">'.$insdiv.$fivenum.$pct .'%</span>'.$enddiv .'</td>';
				} else {
					$tot .= '<td class="c">'.$insdiv.$pct .'%'.$enddiv .'</td>';
				}
			} else {
				if ($gbt[$i][0][0]=='Averages') {
					$tot .= '<td class="c">'.$insdiv.$fivenum.$pct.'%</span>'.$enddiv .'</td>';
				} else {
					$tot .= '<td class="c">'.$insdiv.$pct.'%'.$enddiv .'</td>';
				}
			}
		}
	}
	if ($totonleft) {
		echo $tot;
	}
	//category totals
	if (count($gbt[0][2])>1 || $catfilter!=-1) { //want to show cat headers?
		for ($j=0;$j<count($gbt[0][2]);$j++) { //category headers
			if (($availshow<2 || $availshow==3) && $gbt[0][2][$j][2]>1) {
				continue;
			} else if ($availshow==2 && $gbt[0][2][$j][2]==3) {
				continue;
			} else if ($availshow==0 && $gbt[0][2][$j][2]==1) { //don't show cur in past view
				continue;
			}
			if ($gbt[$i][2][$j][4+$availshow]>0) {
				$pct = round(100*$gbt[$i][2][$j][$availshow]/$gbt[$i][2][$j][4+$availshow],1);
			} else {
				$pct = $gbt[$i][2][$j][$availshow];
			}
			echo '<td class="c">'.$insdiv;
			if ($gbt[$i][0][0]=='Averages' && $gbt[0][2][$j][6+$availshow]!='') {
				echo "<span data-tip=\"", _('5-number summary:'), " {$gbt[0][2][$j][6+$availshow]}\">";
			}
			if ($catfilter!=-1) { //single category view

				if ($gbt[$i][0][0]=='Averages') {
					if ($gbt[$i][2][$j][4+$availshow] == 0) {
						echo $gbt[$i][2][$j][$availshow].'%';
					} else {
						echo $gbt[$i][2][$j][$availshow];
					}
				} else if ($gbt[$i][2][$j][4+$availshow]>0) { //category total has points poss listed
					echo $gbt[$i][2][$j][$availshow].'/'.$gbt[$i][2][$j][4+$availshow].' ('.$pct.'%)';
				} else {
					echo $pct.'%';
				}

			} else {
				if ($availshow==3 || ($gbt[0][4][0]==0 && $gbt[0][2][$j][13]==0)) {  //attempted or points based w/o percent scaling
					if ($gbt[$i][0][0]=='Averages') {
						if ($gbt[$i][2][$j][4+$availshow] == 0) {
							echo $gbt[$i][2][$j][$availshow].'%';
						} else {
							echo $gbt[$i][2][$j][$availshow];
						}
					} else if ($gbt[0][2][$j][14]==true || $availshow==3) { //if has drops/excused or attempted
						echo $gbt[$i][2][$j][$availshow].'/'.$gbt[$i][2][$j][4+$availshow];
					} else {
						echo $gbt[$i][2][$j][$availshow];
					}
				} else {
					echo $pct.'%';
				}
			}
			if ($gbt[$i][0][0]=='Averages' && $availshow!=3 && $gbt[0][2][$j][6+$availshow]!='') {
				echo '</span>';
			}
			echo $enddiv .'</td>';
		}
	}
	if (!$totonleft) {
		echo $tot;
	}
}

function formatHeaderText($text) {
	global $shortenheaders;
	$text = trim($text);
	$base = $text;
	$sub = '';
	if ($shortenheaders) {
		if (($p = strpos($text, ':')) !== false) {
			$base = trim(substr($text,0,$p));
			$sub = trim(substr($text,$p+1));
		} else if (($p = strpos($text, ' - ')) !== false) {
			$base = trim(substr($text,0,$p));
			$sub = trim(substr($text,$p+3));
		} else if ($text[strlen($text)-1]==')' && ($p = strpos($text, '(')) !== false) {
			$base = trim(substr($text,0,$p));
			$sub = trim(substr($text,$p+1,-1));
		}
	}
	if ($sub !== '') {
		return '<span title="'.Sanitize::encodeStringForDisplay($sub).'">'.Sanitize::encodeStringForDisplay($base).'</span>';
	} else {
		return Sanitize::encodeStringForDisplay($text);
	}
}

function gbinstrdisp() {
	global $DBH,$hidenc,$showpics,$isteacher,$istutor,$cid,$gbmode,$stu,$availshow,$catfilter,$secfilter,$totonleft,$imasroot,$isdiag,$tutorsection;
	global $avgontop,$hidelocked,$colorize,$urlmode,$overridecollapse,$includeduedate,$lastlogin,$hidesection,$hidecode,$showpercents,$headerslocked;
	global $assessGbUrl;

	$curdir = rtrim(dirname(__FILE__), '/\\');
	if ($availshow==4) {
		$availshow=1;
		$hidepast = true;
	} else {
        $hidepast = false;
    }
	$equivavailshow = $availshow;
	if ($availshow == 3) {
		$equivavailshow = 1; // treat past & attempted like past & available
	}
	$gbt = gbtable();

	if ($avgontop) {
		$avgrow = array_pop($gbt);
		array_splice($gbt,1,0,array($avgrow));
	}
	//print_r($gbt);
	//echo "<script type=\"text/javascript\" src=\"$imasroot/javascript/tablesorter.js?v=120326\"></script>\n"; in placeinhead
	echo "<div id=\"tbl-container\">";
	echo '<div id="bigcontmyTable">';
	if ($headerslocked) {
		echo '<div id="tblcontmyTable" class="sticky-table">';
	} else {
		echo '<div id="tblcontmyTable">';
	}

	//echo '<div id="gbloading">'._('Loading...').'</div>';
	echo '<table class="gb" id="myTable"><thead>';

	$row1 = '';
	$row2 = '';
	$sortarr = array();
	for ($i=0;$i<count($gbt[0][0]);$i++) { //biographical headers
		if ($i==1) {
			$row1 .= '<th><div>&nbsp;<span class="sr-only">'. _('Pictures'). '</span></div></th>';
			$row2 .= '<td><div></div></td>';
			$sortarr[] = 'false';
		} //for pics
		if ($i==1 && $gbt[0][0][1]!='ID') { continue;}
		if ($gbt[0][0][$i]=='Section' || $gbt[0][0][$i]=='Code' || $gbt[0][0][$i]=='Last Login') {
			$th = '<th class="nocolorize"><div>';
		} else {
			$th = '<th><div>';
		}
		$row1 .= $th . $gbt[0][0][$i] . '</div></th>';
		$d2 = '';
		if (($gbt[0][0][$i]=='Section' || ($isdiag && $i==4)) && (!$istutor || $tutorsection=='')) {
			$d2 .= "<select id=\"secfiltersel\" onchange=\"chgsecfilter()\" aria-label=\"Section\"><option value=\"-1\" ";
			if ($secfilter==-1) {$d2 .= 'selected=1';}
			$d2 .= '>'. _('All'). '</option>';
			$stm = $DBH->prepare("SELECT DISTINCT section FROM imas_students WHERE courseid=:courseid ORDER BY section");
			$stm->execute(array(':courseid'=>$cid));
			while ($row = $stm->fetch(PDO::FETCH_NUM)) {
				if ($row[0]=='') { continue;}
				$d2 .= "<option value=\"" . Sanitize::encodeStringForDisplay($row[0]) . "\" ";
				if ($row[0]==$secfilter) {
					$d2 .= 'selected=1';
				}
				$d2 .= ">" . Sanitize::encodeStringForDisplay($row[0]) . "</option>";
			}
			$d2 .= "</select>";
		} else if ($gbt[0][0][$i]=='Name') {
			$d2 .= '<span class="small">N='.(count($gbt)-2).'</span><br/>';
			$d2 .= "<select id=\"lockedtoggle\" onchange=\"chglockedtoggle()\" aria-label=\"". _('Display locked students') ."\">";
			$d2 .= "<option value=0 ". ($hidelocked==0?'selected':'') .">". _('Show Locked'). "</option>";
			$d2 .= "<option value=1 ". ($hidelocked==1?'selected':'') .">". _('Hide Locked'). "</option>";
			$d2 .= "</select>";
		}
		$row2 .= str_replace(array('<th'),array('<td'),$th) . $d2 . '</div></td>';
		if ($gbt[0][0][$i]=='Last Login') {
			$sortarr[] = "'D'";
		} else if ($i != 1) {
			$sortarr[] = "'S'";
		}
	}
	$n=0;

	//get collapsed gb cat info
	if (count($gbt[0][2])>1) {

		$collapsegbcat = array();
		for ($i=0;$i<count($gbt[0][2]);$i++) {

			if (isset($overridecollapse[$gbt[0][2][$i][10]])) {
				$collapsegbcat[$gbt[0][2][$i][1]] = $overridecollapse[$gbt[0][2][$i][10]];
			} else {
				$collapsegbcat[$gbt[0][2][$i][1]] = $gbt[0][2][$i][12];
			}
		}
	}

	if ($totonleft && !$hidepast) {
		$n += gbInstrCatHdrs($gbt, $collapsegbcat, $row1, $row2);
	}
	if ($catfilter>-2) {
		for ($i=0;$i<count($gbt[0][1]);$i++) { //assessment headers
			if (!$isteacher && !$istutor && $gbt[0][1][$i][4]==0) { //skip if hidden
				continue;
			}
			if ($hidenc==1 && $gbt[0][1][$i][4]==0) { //skip NC
				continue;
			} else if ($hidenc==2 && ($gbt[0][1][$i][4]==0 || $gbt[0][1][$i][4]==3)) {//skip all NC
				continue;
			}
			if ($gbt[0][1][$i][3]>$equivavailshow) {
				continue;
			}
			if ($hidepast && $gbt[0][1][$i][3]==0) {
				continue;
			}
			if (isset($collapsegbcat[$gbt[0][1][$i][1]]) && $collapsegbcat[$gbt[0][1][$i][1]]==2) {
				continue;
			}
			//name
			$thc = 'cat'.($gbt[0][1][$i][1]%10);
			$row1 .= '<th class="'.$thc.'" data-pts="'.$gbt[0][1][$i][2].'">';
			$row1 .= '<div>'.formatHeaderText($gbt[0][1][$i][0]).'</div></th>';
			//points, due date, links
			$d2 = '';
			if ($gbt[0][1][$i][4]==0 || $gbt[0][1][$i][4]==3) {
				$d2 .= $gbt[0][1][$i][2].'&nbsp;'. _('pts'). ' '. _('(Not Counted)');
			} else {
				$d2 .= $gbt[0][1][$i][2].'&nbsp;'. _('pts');
				if ($gbt[0][1][$i][4]==2) {
					$d2 .= ' (EC)';
				}
			}
			if ($gbt[0][1][$i][5]==1 && $gbt[0][1][$i][6]==0) {
				$d2 .= ' (PT)';
			}
			if ($includeduedate && $gbt[0][1][$i][11]<2000000000 && $gbt[0][1][$i][11]>0) {
				$d2 .= '<br/><span class="small">'.tzdate('n/j/y&\n\b\s\p;g:ia', $gbt[0][1][$i][11]).'</span>';
			}
			//links
			if ($gbt[0][1][$i][6]==0 ) { //online
				if ($isteacher) {
					if (!empty($gbt[0][1][$i][15]) && $gbt[0][1][$i][15]>1) {
						$addassess = 'addassessment2.php';
					} else {
						$addassess = 'addassessment.php';
					}
					$d2 .= "<br/><a class=small href=\"$addassess?id={$gbt[0][1][$i][7]}&amp;cid=$cid&amp;from=gb\">". _('[Settings]'). "</a>";
					$d2 .= "<br/><a class=small href=\"isolateassessgrade.php?cid=$cid&amp;aid={$gbt[0][1][$i][7]}\">". _('[Isolate]'). "</a>";
					if ($gbt[0][1][$i][10]==true) {
						$d2 .= "<br/><a class=small href=\"isolateassessbygroup.php?cid=$cid&amp;aid={$gbt[0][1][$i][7]}\">". _('[By Group]'). "</a>";
					}
				} else {
					$d2 .= "<br/><a class=small href=\"isolateassessgrade.php?cid=$cid&amp;aid={$gbt[0][1][$i][7]}\">". _('[Isolate]'). "</a>";
				}
			} else if ($gbt[0][1][$i][6]==1  && ($isteacher || ($istutor && $gbt[0][1][$i][8]==1))) { //offline
				if ($isteacher) {
					$d2 .= "<br/><a class=small href=\"addgrades.php?stu=$stu&amp;cid=$cid&amp;grades=all&amp;gbitem={$gbt[0][1][$i][7]}\">". _('[Settings]'). "</a>";
					$d2 .= "<br/><a class=small href=\"addgrades.php?stu=$stu&amp;cid=$cid&amp;grades=all&amp;gbitem={$gbt[0][1][$i][7]}&amp;isolate=true\">". _('[Isolate]'). "</a>";
				} else {
					$d2 .= "<br/><a class=small href=\"addgrades.php?stu=$stu&amp;cid=$cid&amp;grades=all&amp;gbitem={$gbt[0][1][$i][7]}&amp;isolate=true\">". _('[Scores]'). "</a>";
				}
			} else if ($gbt[0][1][$i][6]==2  && $isteacher) { //discussion
				$d2 .= "<br/><a class=small href=\"addforum.php?id={$gbt[0][1][$i][7]}&amp;cid=$cid&amp;from=gb\">". _('[Settings]'). "</a>";
			} else if ($gbt[0][1][$i][6]==3  && $isteacher) { //exttool
				$d2 .= "<br/><a class=small href=\"addlinkedtext.php?id={$gbt[0][1][$i][7]}&amp;cid=$cid&amp;from=gb\">". _('[Settings]'). "</a>";
				$d2 .= "<br/><a class=small href=\"edittoolscores.php?stu=$stu&amp;cid=$cid&amp;uid=all&amp;lid={$gbt[0][1][$i][7]}&amp;isolate=true\">". _('[Isolate]'). "</a>";
			}
			$row2 .= '<td class="'.$thc.'"><div>'.$d2.'</div></td>';
			$n++;
		}
	}
	if (!$totonleft && !$hidepast) {
		$n += gbInstrCatHdrs($gbt, $collapsegbcat, $row1, $row2);
	}
	echo '<tr>'.$row1.'</tr><tr class="hdr2">'.$row2.'</tr></thead><tbody>';
	//create student rows
	if(isset($GLOBALS['CFG']['GEN']['AWSforcoursefiles']) && $GLOBALS['CFG']['GEN']['AWSforcoursefiles'] == true) {
		$userimgbase = $urlmode."{$GLOBALS['AWSbucket']}.s3.amazonaws.com/cfiles";
	} else {
		$userimgbase = "$imasroot/course/files";
	}
	for ($i=1;$i<count($gbt);$i++) {
		if ($i==1) {$insdiv = "<div>";  $enddiv = "</div>";} else {$insdiv = ''; $enddiv = '';}
		if ($i%2!=0) {
			echo "<tr class=even onMouseOver=\"highlightrow(this)\" onMouseOut=\"unhighlightrow(this)\">";
		} else {
			echo "<tr class=odd onMouseOver=\"highlightrow(this)\" onMouseOut=\"unhighlightrow(this)\">";
		}
		echo '<th class="locked" scope="row"><div class="trld">';
		if ($gbt[$i][0][0]!="Averages" && $isteacher) {
			echo "<input type=\"checkbox\" name='checked[]' id='chkbx$i' value='{$gbt[$i][4][0]}' />&nbsp;";
		}
		echo '<label for="chkbx'.$i.'"';
		if (!empty($gbt[$i][4][1]) && $gbt[$i][4][1]>0) {
			echo ' class="greystrike"';
		}
		echo '>'."<a href=\"gradebook.php?cid=$cid&amp;stu={$gbt[$i][4][0]}\">";
		echo '<span class="pii-full-name">'.Sanitize::encodeStringForDisplay($gbt[$i][0][0]).'</span>';
		echo '</a></label>';
		if (!empty($gbt[$i][4][3]) &&  $gbt[$i][4][3]==1) {
			echo '<sup>*</sup>';
		}
		echo '</div></th>';
		if ($showpics==1 && !empty($gbt[$i][4][2])) { //file_exists("$curdir//files/userimg_sm{$gbt[$i][4][0]}.jpg")) {
			echo "<td><div class=\"trld\"><img class=\"pii-image\" src=\"$userimgbase/userimg_sm{$gbt[$i][4][0]}.jpg\" alt=\"User picture\"/></div></td>";
		} else if ($showpics==2 && !empty($gbt[$i][4][2])) {
			echo "<td><div class=\"trld\"><img class=\"pii-image\" src=\"$userimgbase/userimg_{$gbt[$i][4][0]}.jpg\" alt=\"User picture\"/></div></td>";
		} else if (!empty($gbt[$i][4][2])) {
			echo "<td><div class=\"trld\"><img class=\"pii-image\" src=\"$userimgbase/userimg_{$gbt[$i][4][0]}.jpg\" alt=\"User picture\" style=\"display:none\"/></div></td>";
		} else {
			echo "<td><div class=\"trld\"></div></td>";
		}
		for ($j=($gbt[0][0][1]=='ID'?1:2);$j<count($gbt[0][0]);$j++) {
            if (isset($gbt[$i][0][$j])) {
                echo '<td class="c">'.$insdiv.$gbt[$i][0][$j].$enddiv .'</td>';
            } else {
                echo '<td class="c">'.$insdiv.$enddiv .'</td>';
            }
		}

		if ($totonleft && !$hidepast) {
			gbInstrCatCols($gbt, $i, $insdiv, $enddiv);
		}
		//assessment values
		if ($catfilter>-2) {
			for ($j=0;$j<count($gbt[0][1]);$j++) {
				if (!$isteacher && !$istutor && $gbt[0][1][$j][4]==0) { //skip if hidden
					continue;
				}
				if ($hidenc==1 && $gbt[0][1][$j][4]==0) { //skip NC
					continue;
				} else if ($hidenc==2 && ($gbt[0][1][$j][4]==0 || $gbt[0][1][$j][4]==3)) {//skip all NC
					continue;
				}
				if ($gbt[0][1][$j][3]>$equivavailshow) {
					continue;
				}
				if ($hidepast && $gbt[0][1][$j][3]==0) {
					continue;
				}
				if (isset($collapsegbcat[$gbt[0][1][$j][1]]) && $collapsegbcat[$gbt[0][1][$j][1]]==2) {
					continue;
				}
				//if online, not average, and either score exists and active, or score doesn't exist and assess is current,
                if (isset($gbt[$i][1][$j][4]) && $gbt[$i][1][$j][4]!='average' && 
                    $gbt[0][1][$j][6]==0 && 
                    ((isset($gbt[$i][1][$j][3]) && $gbt[$i][1][$j][3]>9) || 
                    (!isset($gbt[$i][1][$j][3]) && $gbt[0][1][$j][3]==1))
                ) {
					echo '<td class="c isact">'.$insdiv;
				} else {
					echo '<td class="c">'.$insdiv;
				}
				if (isset($gbt[$i][1][$j][5]) && ($gbt[$i][1][$j][5]&(1<<$availshow)) && !$hidepast) {
					echo '<span style="font-style:italic">';
				}
				if ($gbt[0][1][$j][6]==0) {//online
					if (isset($gbt[$i][1][$j][0])) {
						if ($gbt[$i][1][$j][4]=='average') {
							if ($gbt[0][1][$j][2]>0) {
								$avgtip = _('Mean:').' '.round(100*$gbt[$i][1][$j][0]/$gbt[0][1][$j][2],1)."%\n";
							} else {
								$avgtip = '';
							}
							$avgtip .= _('5-number summary:').' '.$gbt[0][1][$j][9];
							if ($gbt[0][1][$j][15] > 1) {
								echo "<a href=\"gb-itemanalysis2.php?stu=$stu&amp;cid=$cid&amp;asid={$gbt[$i][1][$j][4]}&amp;aid={$gbt[0][1][$j][7]}\" ";
							} else {
								echo "<a href=\"gb-itemanalysis.php?stu=$stu&amp;cid=$cid&amp;asid={$gbt[$i][1][$j][4]}&amp;aid={$gbt[0][1][$j][7]}\" ";
							}
							echo 'data-tip="'.Sanitize::encodeStringForDisplay($avgtip).'" ';
							echo ">";
						} else {
							if ($gbt[0][1][$j][15] > 1) { // assess2
								echo "<a href=\"$assessGbUrl?stu=$stu&amp;cid=$cid&amp;aid={$gbt[0][1][$j][7]}&amp;uid={$gbt[$i][4][0]}\">";
							} else {
								echo "<a href=\"gb-viewasid.php?stu=$stu&amp;cid=$cid&amp;asid={$gbt[$i][1][$j][4]}&amp;uid={$gbt[$i][4][0]}\">";
							}
						}
                        
						echo $gbt[$i][1][$j][0];

						echo '</a>';

						
                        if (isset($gbt[$i][1][$j][3])) {
                            if ($gbt[$i][1][$j][3]>9) {
                                $gbt[$i][1][$j][3] -= 10;
                            }
                            if ($gbt[$i][1][$j][3]==1) {
                                echo ' (NC)';
                            } else if ($gbt[$i][1][$j][3]==2) {
                                echo ' (IP)';
                            } else if ($gbt[$i][1][$j][3]==5) {
                                echo ' (UA)';
                            } else if ($gbt[$i][1][$j][3]==3) {
                                // echo ' (OT)';
                            } else if ($gbt[$i][1][$j][3]==4) {
                                echo ' (PT)';
                            } else if ($gbt[$i][1][$j][3]==6) {
                                echo ' (NS)';
                            } else if ($gbt[$i][1][$j][3]==7) {
                                echo ' (NR)';
                            }
                        }

						if (!empty($gbt[$i][1][$j][1])) {
							echo '<sup>*</sup>';
						}

					} else { //no score
						if ($gbt[$i][0][0]=='Averages') {
							echo '-';
						} else {
							if ($gbt[0][1][$j][15] > 1) { // assess2
								echo "<a href=\"$assessGbUrl?stu=$stu&amp;cid=$cid&amp;aid={$gbt[0][1][$j][7]}&amp;uid={$gbt[$i][4][0]}\">-</a>";
							} else {
								echo "<a href=\"gb-viewasid.php?stu=$stu&amp;cid=$cid&amp;asid=new&amp;aid={$gbt[0][1][$j][7]}&amp;uid={$gbt[$i][4][0]}\">-</a>";
							}
						}
					}
					if (isset($gbt[$i][1][$j][6]) ) {
						if ($gbt[$i][1][$j][6]>1) {
							if ($gbt[$i][1][$j][6]>2) {
								echo '<sup>LP ('.($gbt[$i][1][$j][6]-1).')</sup>';
							} else {
								echo '<sup>LP</sup>';
							}
						} else {
							echo '<sup>e</sup>';
						}
					}
				} else if ($gbt[0][1][$j][6]==1) { //offline
					if ($isteacher) {
						if ($gbt[$i][0][0]=='Averages') {
							if (!empty($gbt[0][1][$j][2]) && $gbt[0][1][$j][2]>0 && isset($gbt[$i][1][$j][0])) {
								$avgtip = _('Mean:').' '.round(100*$gbt[$i][1][$j][0]/$gbt[0][1][$j][2],1)."%\n";
							} else {
								$avgtip = '';
							}
							$avgtip .= _('5-number summary:').' '.$gbt[0][1][$j][9];

							echo "<a href=\"addgrades.php?stu=$stu&amp;cid=$cid&amp;grades=all&amp;gbitem={$gbt[0][1][$j][7]}\" ";
							echo 'data-tip="'.Sanitize::encodeStringForDisplay($avgtip).'" ';
							echo ">";
						} else {
							echo "<a href=\"addgrades.php?stu=$stu&amp;cid=$cid&amp;grades={$gbt[$i][4][0]}&amp;gbitem={$gbt[0][1][$j][7]}\">";
						}
					} else if ($istutor && $gbt[0][1][$j][8]==1) {
						if ($gbt[$i][0][0]=='Averages') {
							echo "<a href=\"addgrades.php?stu=$stu&amp;cid=$cid&amp;grades=all&amp;gbitem={$gbt[0][1][$j][7]}\">";
						} else {
							echo "<a href=\"addgrades.php?stu=$stu&amp;cid=$cid&amp;grades={$gbt[$i][4][0]}&amp;gbitem={$gbt[0][1][$j][7]}\">";
						}
					}
					if (isset($gbt[$i][1][$j][0])) {
						echo $gbt[$i][1][$j][0];

						if (isset($gbt[$i][1][$j][3]) && $gbt[$i][1][$j][3]==1) {
							echo ' (NC)';
						}
					} else {
						echo '-';
					}
					if ($isteacher || ($istutor && $gbt[0][1][$j][8]==1)) {
						echo '</a>';
					}
					if (!empty($gbt[$i][1][$j][1])) {
						echo '<sup>*</sup>';
					}
				} else if ($gbt[0][1][$j][6]==2) { //discuss
					if (isset($gbt[$i][1][$j][0])) {
						if ( $gbt[$i][0][0]!='Averages') {
							echo "<a href=\"viewforumgrade.php?cid=$cid&amp;stu=$stu&amp;uid={$gbt[$i][4][0]}&amp;fid={$gbt[0][1][$j][7]}\">";
							echo $gbt[$i][1][$j][0];
							echo '</a>';
						} else {
							if ($gbt[0][1][$j][2]>0) {
								$avgtip = _('Mean:').' '.round(100*$gbt[$i][1][$j][0]/$gbt[0][1][$j][2],1)."%\n";
							} else {
								$avgtip = '';
							}
							$avgtip .= _('5-number summary:').' '.$gbt[0][1][$j][9];
							echo "<span data-tip=\"".Sanitize::encodeStringForDisplay($avgtip)."\"> ";
							echo $gbt[$i][1][$j][0];

							echo '</span>';
						}
						if (!empty($gbt[$i][1][$j][1])) {
							echo '<sup>*</sup>';
						}
					} else {
						if ($isteacher && $gbt[$i][0][0]!='Averages') {
							echo "<a href=\"viewforumgrade.php?cid=$cid&amp;stu=$stu&amp;uid={$gbt[$i][4][0]}&amp;fid={$gbt[0][1][$j][7]}\">-</a>";
						} else {
							echo '-';
						}
					}

				} else if ($gbt[0][1][$j][6]==3) { //exttool
					if ($isteacher) {
						if ($gbt[$i][0][0]=='Averages') {
							if (isset($gbt[$i][1][$j][0]) && $gbt[0][1][$j][2]>0) {
								$avgtip = _('Mean:').' '.round(100*$gbt[$i][1][$j][0]/$gbt[0][1][$j][2],1)."%\n";
							} else {
								$avgtip = '';
							}
							$avgtip .= _('5-number summary:').' '.$gbt[0][1][$j][9];
							echo "<a href=\"edittoolscores.php?stu=$stu&amp;cid=$cid&amp;uid=all&amp;lid={$gbt[0][1][$j][7]}\" ";
							echo 'data-tip="'.Sanitize::encodeStringForDisplay($avgtip).'" ';
							echo ">";
						} else {
							echo "<a href=\"edittoolscores.php?stu=$stu&amp;cid=$cid&amp;uid={$gbt[$i][4][0]}&amp;lid={$gbt[0][1][$j][7]}\">";
						}
					} else if ($istutor && $gbt[0][1][$j][8]==1) {
						if ($gbt[$i][0][0]=='Averages') {
							echo "<a href=\"edittoolscores.php?stu=$stu&amp;cid=$cid&amp;uid=all&amp;lid={$gbt[0][1][$j][7]}\">";
						} else {
							echo "<a href=\"edittoolscores.php?stu=$stu&amp;cid=$cid&amp;uid={$gbt[$i][4][0]}&amp;lid={$gbt[0][1][$j][7]}\">";
						}
					}
					if (isset($gbt[$i][1][$j][0])) {
						echo $gbt[$i][1][$j][0];

						if ($gbt[$i][1][$j][3]==1) {
							echo ' (NC)';
						}
					} else {
						echo '-';
					}
					if ($isteacher || ($istutor && $gbt[0][1][$j][8]==1)) {
						echo '</a>';
					}
					if (!empty($gbt[$i][1][$j][1])) {
						echo '<sup>*</sup>';
					}
				}
				if (!empty($gbt[$i][1][$j][14])) { //excused
					echo '<sup>x</sup>';
				}
				if (isset($gbt[$i][1][$j][5]) && ($gbt[$i][1][$j][5]&(1<<$availshow)) && !$hidepast) {
					echo '<sub>d</sub></span>';
				}
				echo $enddiv .'</td>';
			}
		}
		if (!$totonleft && !$hidepast) {
			gbInstrCatCols($gbt, $i, $insdiv, $enddiv);
		}
		echo '</tr>';
	}
	echo "</tbody></table></div></div>";
	if ($n>0) {
		$sarr = array_merge($sortarr, array_fill(0,$n,"'N'"));
	} else {
		$sarr = $sortarr;
	}

	$sarr = implode(",",$sarr);
	if (count($gbt)<500) {
		if ($avgontop) {
			echo "<script>initSortTable('myTable',Array($sarr),true,true,false);</script>\n";
		} else {
			echo "<script>initSortTable('myTable',Array($sarr),true,false);</script>\n";
		}
	}
	echo "<script>gbSetHdrOffset();</script>\n";

}

?>
