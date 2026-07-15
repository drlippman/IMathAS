<?php
// IMathAS: gradeallq2.php sandboxed player content - filters, quicksave
// button, and the scoring form/qlistwrap. Loaded only inside a sandboxed
// (no allow-same-origin) iframe hosted by gradeallq2_wrapper.php. Renders
// untrusted, instructor-authored question content, so this page must never
// hold a valid CSRF token and must never make a real network request
// itself - quicksave() and the mainform submit are both intercepted (see
// javascript/gb-scoretools.js's initGradeallqFormBridge()) and proxied
// through postMessage to the wrapper, which alone holds the token. Re-runs
// the same auth checks and setup queries as gradeallq2.php/its wrapper
// independently, since this file is reachable directly by URL too.

$init_skip_csrfp = true;
require_once "../init.php";
require_once "../assess2/AssessInfo.php";
require_once "../assess2/AssessRecord.php";
// Defense-in-depth alongside the iframe's own sandbox attribute (redundant
// with it, but survives cases where the attribute itself gets stripped or
// misapplied, e.g. by a proxy or a future markup change). Tokens must match
// the iframe's own sandbox="..." attribute exactly - a bare "sandbox" with
// no tokens is stricter than that attribute (blocks scripts entirely) and
// breaks the page rather than just adding defense-in-depth.
header('Content-Security-Policy: sandbox allow-scripts allow-forms allow-top-navigation-by-user-activation allow-popups allow-downloads');

$isteacher = isset($teacherid);
$istutor = isset($tutorid);
if (!$isteacher && !$istutor) {
	echo "You need to log in as a teacher or tutor to access this page";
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
$hidelocked = ((floor($gbmode/100)%10&2));
$aid = Sanitize::onlyInt($_GET['aid']);
$qid = Sanitize::onlyInt($_GET['qid']);
$ver = $_GET['ver'] ?? 'scored';
$page = isset($_GET['page']) ? intval($_GET['page']) : -1;
$stucount = Sanitize::onlyInt($_GET['stucount'] ?? 0);
if (isset($tutorsection) && $tutorsection!='') {
	$secfilter = $tutorsection;
} else if (isset($_GET['secfilter'])) {
	$secfilter = $_GET['secfilter'];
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
if ($istutor && $tutoredit==2) {
	echo "You not have access to view scores for this assessment";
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
		$isgroup = 0;
	}
}

$points = $assess_info->getQuestionSetting($qid, 'points_possible');
$rubric = $assess_info->getQuestionSetting($qid, 'rubric');
$qsetid = $assess_info->getQuestionSetting($qid, 'questionsetid');
$qsdata = $assess_info->getQuestionSetData($qsetid);
$altqsetid = $qsdata['a11yalt'];
$interquestion_text = $assess_info->getSetting('interquestion_text');

// formatTry() is defined in gradeallq2_qlist.php (required below), which
// is where it's actually used.

if (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS']=='on') {
	$urlmode = 'https://';
} else if (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && $_SERVER['HTTP_X_FORWARDED_PROTO']=='https') {
	$urlmode = 'https://';
} else {
	$urlmode = 'http://';
}
if (isset($_GET['wraporigin']) && preg_match('/^https?:\/\/[a-zA-Z0-9.\-]+(:\d+)?$/', $_GET['wraporigin'])) {
	$wrapperOrigin = $_GET['wraporigin'];
} else {
	$wrapperOrigin = $urlmode . Sanitize::domainNameWithPort($_SERVER['HTTP_HOST']);
}

$useeditor='review';
$nologo = true;
?><!DOCTYPE html>
<html lang="<?php echo isset($CFG['locale']) ? $CFG['locale'] : 'en'; ?>">
<head>
<title><?php echo $installname; ?> - <?php echo _('Grading a Question'); ?></title>
<meta http-equiv="Content-Type" content="text/html;charset=utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<link rel="stylesheet" href="<?php echo $staticroot . "/imascore.css?ver=071226";?>" type="text/css">
<?php
require_once "../includes/coursethemesetup.php";
require_once "../includes/jqueryload.php";
require_once "../includes/assessmentscripts.php";
if (isset($coursetheme)) {
  echo '<link rel="stylesheet" href="'. $staticroot . "/themes/$coursetheme?v=081225\" type=\"text/css\">";
}
?>
<script type="text/javascript">
var imathasSandboxed = true;
var wrapperOrigin = <?php echo json_encode($wrapperOrigin); ?>;
</script>
<script type="text/javascript" src="<?php echo $staticroot;?>/javascript/rubric_min.js?v=101025"></script>
<script type="text/javascript" src="<?php echo $staticroot;?>/javascript/gb-scoretools.js?v=022325"></script>
<link rel="stylesheet" type="text/css" href="<?php echo $staticroot;?>/assess2/vue/css/style.css?v=<?php echo $lastvueupdate;?>" />
<link rel="stylesheet" type="text/css" href="<?php echo $staticroot;?>/assess2/print.css?v=<?php echo $lastvueupdate;?>" media="print">
<script src="<?php echo $staticroot;?>/mathquill/mathquill.min.js?v=070726" type="text/javascript"></script>
<script src="<?php echo $staticroot;?>/javascript/assess2_min.js?v=<?php echo $lastvueupdate;?>" type="text/javascript"></script>
<link rel="stylesheet" type="text/css" href="<?php echo $staticroot;?>/mathquill/mathquill-basic.css?v=070726">
<link rel="stylesheet" type="text/css" href="<?php echo $staticroot;?>/mathquill/mqeditor.css?v=020226">
<script type="text/javascript">
function toggletryblock(type,n) {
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
	initSandboxBridge(wrapperOrigin);
	initGradeallqFormBridge();
	onSandboxTrigger('quicksave', function() { quicksave(); });
})
var scoretool_page = "aq";
var GBdeffbtext = <?php echo json_encode($deffbtext); ?>;
function updatefiltercookie() {
	let vals = [];
	$("#filtersdiv input[type=checkbox]").each(function(i,el) {
		if (el.checked) {
			vals.push(el.id);
		}
	});
	sandboxSetCookie("gaqf<?php echo $aid; ?>", vals.join(","));
}
</script>
<?php if ($_SESSION['useed']!=0) { ?>
<script type="text/javascript"> initeditor("divs","fbbox",1,true);</script>
<?php } ?>
<style type="text/css">
    .fixedbottomright {position: fixed; right: 10px; bottom: 10px; z-index:10;}
    .hoverbox { background-color: #fff; z-index: 9; box-shadow: 0px -3px 5px 0px rgb(0 0 0 / 75%);}
    #filtersdiv label { margin-right: 5px; user-select:none;}
	p.tips { display: none;}
	.hideongradeall { display: none;}
	.pseudohidden {visibility:hidden;position:absolute;}
</style>
<?php require_once "../includes/rubric.php"; ?>
</head>
<body class="notfw">
<?php
require_once "gradeallq2_filterspanel.php";
// the floating Quick Save button itself is rendered in the wrapper, not
// here - position:fixed inside this iframe would pin to the iframe's own
// box, not the real viewport (same reasoning as gbviewassess's floating
// Save button). quicksave() still runs here (needs #mainform), triggered by
// the wrapper's button via onSandboxTrigger('quicksave', ...) above.

$qsmap = ['stu'=>$stu, 'gbmode'=>$gbmode, 'cid'=>$cid, 'aid'=>$aid, 'qid'=>$qid, 'page'=>$page, 'ver'=>$ver];
echo "<form id=\"mainform\" method=post action=\"gradeallq2.php?stu=" . Sanitize::encodeStringForDisplay(Sanitize::generateQueryStringFromMap($qsmap)) . "&page=" . Sanitize::encodeUrlParam($page) . "&update=true\">\n";
if ($isgroup>0 && $page == -1) {
	echo '<p><label><input type="checkbox" name="onepergroup" value="1" onclick="hidegroupdup(this)" /> Grade one per group</label></p>';
}

require_once "gradeallq2_qintro.php";

require_once "gradeallq2_qlist.php";
?>
<div id="ehdd" class="ehdd">
  <span id="ehddtext"></span>
  <span onclick="showeh(curehdd);" style="cursor:pointer;">[more..]</span>
</div>
<div id="eh" class="eh"></div>
<script type="text/javascript">
$(function() {
	sandboxReadCookie("gaqf<?php echo $aid; ?>").then(function(filtercookie) {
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
});
if (typeof ResizeObserver !== 'undefined') {
	new ResizeObserver(function() { if (typeof sendLTIresizemsg === 'function') { sendLTIresizemsg(); } }).observe(document.body);
}
window.addEventListener('load', function() { if (typeof sendLTIresizemsg === 'function') { sendLTIresizemsg(); } });
window.addEventListener('resize', function() { if (typeof sendLTIresizemsg === 'function') { sendLTIresizemsg(); } });
if (typeof mathRenderer !== "undefined" && mathRenderer === "Katex") {
	window.katexDoneCallback = window.sendLTIresizemsg;
} else if (typeof jQuery !== 'undefined') {
	jQuery(function() { if (typeof sendLTIresizemsg === 'function') { sendLTIresizemsg(); } });
}
</script>
</body>
</html>
