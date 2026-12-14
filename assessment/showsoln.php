<?php
require_once "../includes/sanitize.php";

if (!isset($_GET['cid']) || $_GET['cid']==="embedq") {
	$_SESSION = array();
	require_once "../init_without_validate.php";

	$cid = "embedq";
	$_SESSION['secsalt'] = $CFG['GEN']['embedsecret'] ?? "12345";
	$_SESSION['graphdisp'] = 1;
	$_SESSION['mathdisp'] = 1;
    $_SESSION['useed'] = 0;
	if (isset($_GET['theme'])) {
		$coursetheme = str_replace('..', '', preg_replace('/[^\w.-]/', '', Sanitize::onlyString($_GET['theme'])));
	}
    $myrights = 5;
} else {
	$init_csrfp_scope = 'question';
	require_once "../init.php";
}

if (!isset($_GET['id'])) {
	exit;
}
$id = Sanitize::onlyInt($_GET['id']);
$sig = Sanitize::onlyString($_GET['sig'] ?? '');
//$t = Sanitize::onlyInt($_GET['t']);
$_SESSION['coursetheme'] = $coursetheme;

$flexwidth = true;
$isdiag = false;
$useeqnhelper = false;
$useeditor = 0;
$isfw = false;
$placeinhead = '<link rel="stylesheet" type="text/css" href="' . $staticroot . '/assess2/vue/css/style.css?v=' . $lastvueupdate . '" />';
$placeinhead .= '<link rel="stylesheet" type="text/css" href="' . $staticroot . '/assess2/print.css?v=' . $lastvueupdate . '" media="print">';
$placeinhead .= '<style type="text/css"> #writtenexample { margin-top: 0px; } div.midwrapper > div { padding:10px;} </style>';
$placeinhead .= '<script type="text/javascript">
function toggleinlinebtn(n,p){ 
	var btn = document.getElementById(p);
	var el=document.getElementById(n);
	if (el.style.display=="none") {
		el.style.display="";
		el.setAttribute("aria-hidden",false);
		btn.setAttribute("aria-expanded",true);
	} else {
		el.style.display="none";
		el.setAttribute("aria-hidden",true);
		btn.setAttribute("aria-expanded",false);
	}
	var k=btn.innerHTML;
	btn.innerHTML = k.match(/\[\+\]/)?k.replace(/\[\+\]/,"[-]"):k.replace(/\[\-\]/,"[+]");
}
</script>';
// the question scripts, so a shown question can be set up (initq), which
// loads it if it runs in the question sandbox
if (!empty($CFG['assess2-use-vue-dev'])) {
	$placeinhead .= '<script src="'.$staticroot.'/mathquill/mathquill.min.js?v=070726" type="text/javascript"></script>';
	$placeinhead .= '<script src="'.$staticroot.'/javascript/drawing.js?v=041920" type="text/javascript"></script>';
	$placeinhead .= '<script src="'.$staticroot.'/javascript/AMhelpers2.js?v=071122" type="text/javascript"></script>';
	$placeinhead .= '<script src="'.$staticroot.'/javascript/eqntips.js?v=041920" type="text/javascript"></script>';
	$placeinhead .= '<script src="'.$staticroot.'/mathquill/AMtoMQ.js?v=071122" type="text/javascript"></script>';
	$placeinhead .= '<script src="'.$staticroot.'/mathquill/mqeditor.js?v=021121" type="text/javascript"></script>';
	$placeinhead .= '<script src="'.$staticroot.'/mathquill/mqedlayout.js?v=071122" type="text/javascript"></script>';
} else {
	$placeinhead .= '<script src="'.$staticroot.'/mathquill/mathquill.min.js?v=070726" type="text/javascript"></script>';
	$placeinhead .= '<script src="'.$staticroot.'/javascript/assess2_min.js?v='.$lastvueupdate.'" type="text/javascript"></script>';
}
$placeinhead .= '<script src="'.$staticroot.'/javascript/assess2supp.js?v=120626" type="text/javascript"></script>';
$placeinhead .= '<link rel="stylesheet" type="text/css" href="'.$staticroot.'/mathquill/mathquill-basic.css?v=112226">
  <link rel="stylesheet" type="text/css" href="'.$staticroot.'/mathquill/mqeditor.css?v='.$lastvueupdate.'">';
$pagetitle = _('Written Example');
require_once "../header.php";
echo '<p><b style="font-size:110%">'._('Written Example').'</b> '._('of a similar problem').'</p>';
if (!hash_equals(hash_hmac('sha256', $id, $_SESSION['secsalt']), $sig)) {
	echo "invalid signature - not authorized to view the solution for this problem";
	exit;
}

//require_once "displayq2.php";
//$txt = displayq(0,$id,100000,false,false,0,2+$t);
//echo printfilter(filter($txt));

require_once '../assess2/AssessStandalone.php';
$assessver = 2;
$courseUIver = 2;
$assessUIver = 2;
$qn = 5; //question number to use
// load question data and load/set state
$stm = $DBH->prepare("SELECT * FROM imas_questionset WHERE id=:id");
$stm->execute(array(':id' => $id));
$line = $stm->fetch(PDO::FETCH_ASSOC);
if ($line === false) {
	echo "Question not found";
	require_once "../footer.php";
	exit;
}
$showq = ($line['solutionopts']&1);

$line['solutionopts'] = ($line['solutionopts']|1); // hide "this soln is for a similar problem"

$a2 = new AssessStandalone($DBH);
$a2->setQuestionData($line['id'], $line);
$state = array(
    'seeds' => array($qn => 100000),
    'qsid' => array($qn => $id),
    'stuanswers' => array(),
    'stuanswersval' => array(),
    'scorenonzero' => array(($qn + 1) => false),
    'scoreiscorrect' => array(($qn + 1) => false),
    'partattemptn' => array($qn => array()),
    'rawscores' => array($qn => array()),
);
$a2->setState($state);
$disp = $a2->displayQuestion($qn, [
    'showallparts' => true,
    'showans' => false,
    'hideans' => true,
    'showhints' => 0,
    'includeans' => true
]);

if ($showq) {
    echo '<div class="questionpane skipmathrender"><div class="question" id="questionwrap'.$qn.'">';
    echo printfilter(filter($disp['html']), false);
    echo '</div></div>';
    echo '<script>$(function() {
        initq('.$qn.','.json_encode($disp['jsparams'], JSON_INVALID_UTF8_IGNORE | JSON_HEX_TAG).');
    });</script>';
}
echo printfilter(filter($disp['soln']), false);

require_once "../footer.php";

?>
