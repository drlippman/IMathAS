<?php
//IMathAS:  Add/modify blocks of items on course page
//(c) 2006 David Lippman

/*** master php includes *******/
require_once "../init.php";
require_once "../includes/htmlutil.php";


/*** pre-html data manipulation, including function code *******/

//buildExistBlocksArray constructs $existblocks for use in generating
//the existing block select list on the html form
function buildExistBlocksArray($items,$parent) {
	global $existblocks;
	global $existBlocksVals;
	global $existBlocksLabels;
	global $badItemOrder;

	if (!is_array($items)) {
		$badItemOrder = true;
		return;
	}
	foreach ($items as $k=>$item) {
		if (is_array($item)) {
			if (!isset($item['items']) || !is_array($item['items'])) {
				// damaged block entry; flag so we can offer a repair
				$badItemOrder = true;
				continue;
			}
			$existblocks[$parent.'-'.($k+1)] = $item['name'] ?? '';
			if (count($item['items'])>0) {
				buildExistBlocksArray($item['items'],$parent.'-'.($k+1));
			}
		}
	}

	$i=0;
	foreach ($existblocks as $k=>$name) {
		$existBlocksVals[$i]=$k;
		$existBlocksLabels[$i]=$name;
		$i++;
	}
}

//set some page specific variables and counters
$overwriteBody = 0;
$body = "";
$pagetitle = isset($_GET['id']) ? _('Modify Block') : _('Add Block');
$cid = Sanitize::courseId($_GET['cid'] ?? 0);
$curBreadcrumb = "$breadcrumbbase <a href=\"course.php?cid=$cid\">".Sanitize::encodeStringForDisplay($coursename ?? '')."</a>";
$curBreadcrumb .= "&gt; $pagetitle";

if (isset($_GET['tb'])) {
	$totb = $_GET['tb'];
} else {
	$totb = 'b';
}


/* page load loop, runs only one set of code based on how the page was loaded,
current options are (in order of code blocks below):
  - loaded by a NON-teacher
  - form posted to itself with new/modified data
  - teacher modifying existing block
  - teacher adding new block
***************/
if (!(isset($teacherid))) { // loaded by a NON-teacher
	$overwriteBody=1;
	$body = "You need to log in as a teacher to access this page";
} elseif (!empty($_POST['title'])) { //form posted to itself with new/modified data, update the block
	$DBH->beginTransaction();
	require_once "../includes/parsedatetime.php";
	if ($_POST['avail']==1) {
		if ($_POST['sdatetype']=='0') {
			$startdate = 0;
		} else if ($_POST['sdatetype']=='now') {
			$startdate = time()-2;
		} else {
			$startdate = parsedatetime($_POST['sdate'] ?? '',$_POST['stime'] ?? '',0);
		}
		if ($_POST['edatetype']=='2000000000') {
			$enddate = 2000000000;
		} else {
			$enddate = parsedatetime($_POST['edate'] ?? '',$_POST['etime'] ?? '',2000000000);
		}
	} else {
		$startdate = 0;
		$enddate = 2000000000;
	}

	if (is_numeric($_POST['fixedheight'])) {
		$fixedheight = intval($_POST['fixedheight']);
	} else {
		$fixedheight = 0;
	}

	$grouplimit = array();
	if (!empty($_POST['grouplimit']) && is_array($_POST['grouplimit'])) {
		$grouplimit = $_POST['grouplimit'];
	}
	//$_POST['title'] = str_replace(array(',','\\"','\\\'','~'),"",$_POST['title']);
	$stm = $DBH->prepare("SELECT itemorder,blockcnt FROM imas_courses WHERE id=:id");
	$stm->execute(array(':id'=>$cid));
	list ($itemlist, $blockcnt) = $stm->fetch(PDO::FETCH_NUM);
	$items = unserialize($itemlist);

	if (isset($_GET['block'])) { //adding new
		$blocktree = explode('-', Sanitize::onlyString($_GET['block']));
	} else { //modifying existing
		$blocktree = explode('-', Sanitize::onlyString($_GET['id'] ?? ''));
		$existingid = Sanitize::onlyInt(array_pop($blocktree)) - 1; //-1 adjust for 1-index
	}

	if ($_POST['colors']=="def") {
		$colors = '';
	} else if ($_POST['colors']=="copy") {
		$colors = '';
		$blocktreecol = explode('-', Sanitize::onlyString($_POST['copycolors'] ?? ''));
		$sub2 = $items;
		for ($i=1;$i<count($blocktreecol);$i++) {
			$bidx = Sanitize::onlyInt($blocktreecol[$i]) - 1;
			if (!isset($sub2[$bidx]) || !is_array($sub2[$bidx]) || !isset($sub2[$bidx]['items']) || !is_array($sub2[$bidx]['items'])) {
				echo 'Error';
				exit;
			}
			$colors = $sub2[$bidx]['colors'] ?? '';
			$sub2 = $sub2[$bidx]['items']; //-1 to adjust for 1-indexing
		}
	} else {
		$colors = $_POST['titlebg'].','.$_POST['titletxt'].','.$_POST['bi'];
	}
	// 0: not public, 1: text items public, 2: text items and assessments public
	$public = intval($_POST['public'] ?? 0);
	if ($public < 0 || $public > 2) {
		$public = 0;
	}
	if (isset($_POST['innav'])) {
		$innav = 1;
	} else {
		$innav = 0;
	}

	$sub =& $items;
	if (count($blocktree)>1) {
		for ($i=1;$i<count($blocktree);$i++) {
			$bidx = Sanitize::onlyInt($blocktree[$i]) - 1;
			if (!isset($sub[$bidx]) || !is_array($sub[$bidx]) || !isset($sub[$bidx]['items']) || !is_array($sub[$bidx]['items'])) {
				echo 'Error';
				exit;
			}
			$sub =& $sub[$bidx]['items']; //-1 to adjust for 1-indexing
		}
	}
	if (isset($existingid)) {  //already have id; update
		if (!isset($sub[$existingid]) || !is_array($sub[$existingid])) {
			echo 'Error';
			exit;
		}
		$origSH = $sub[$existingid]['SH'];

		$sub[$existingid]['name'] = htmlentities($_POST['title']);
		$sub[$existingid]['startdate'] = $startdate;
		$sub[$existingid]['enddate'] = $enddate;
		$sub[$existingid]['avail'] = $_POST['avail'];
		$sub[$existingid]['SH'] = ($_POST['showhide'] ?? 'H') . 
			($_POST['availbeh'] ?? 'O') . 
			($_POST['contentbehavior'] ?? '0');
		$sub[$existingid]['colors'] = $colors;
		$sub[$existingid]['public'] = $public;
		$sub[$existingid]['innav'] = $innav;
		$sub[$existingid]['fixedheight'] = $fixedheight;
		$sub[$existingid]['grouplimit'] = $grouplimit;

		$now = time();
		// if available and expand/collapse setting changed, update openblocks to reflect change
		if (isset($_COOKIE['openblocks-'.$cid]) && $_COOKIE['openblocks-'.$cid]!='' &&
			$origSH != $sub[$existingid]['SH'] && 
			$now > $startdate && $now < $enddate 
		) {
			$openblocks = explode(',',$_COOKIE['openblocks-'.$cid]);
			$blockid = $sub[$existingid]['id'];
			$chg = false;
			if ($_POST['availbeh'] == 'C' && in_array($blockid, $openblocks)) {
				$openblocks = array_filter($openblocks, function ($item) use ($blockid) {
					return ((string)$item !== (string)$blockid);
				});
				$chg = true;
			} else if ($_POST['availbeh'] == 'O' && !in_array($blockid, $openblocks)) {
				$openblocks[] = $blockid;
				$chg = true;
			}
			if ($chg) {
				setsecurecookie('openblocks-'.$cid, implode(',', $openblocks), 0, false);
			}
		}

	} else { //add new
		$blockitems = array();
		$blockitems['name'] = htmlentities($_POST['title']);
		$blockitems['id'] = $blockcnt;
		$blockitems['startdate'] = $startdate;
		$blockitems['enddate'] = $enddate;
		$blockitems['avail'] = $_POST['avail'];
		$blockitems['SH'] = ($_POST['showhide'] ?? 'H') . 
			($_POST['availbeh'] ?? 'O') . 
			($_POST['contentbehavior'] ?? '0');
		$blockitems['colors'] = $colors;
		$blockitems['public'] = $public;
		$blockitems['innav'] = $innav;
		$blockitems['fixedheight'] = $fixedheight;
		$blockitems['grouplimit'] = $grouplimit;
		$blockitems['items'] = array();
		if ($totb=='b') {
			array_push($sub,$blockitems);
		} else if ($totb=='t') {
			array_unshift($sub,$blockitems);
		}

		$blockcnt++;
	}
	$itemorder = serialize($items);

	$stm = $DBH->prepare("UPDATE imas_courses SET itemorder=:itemorder,blockcnt=:blockcnt WHERE id=:id");
	$stm->execute(array(':itemorder'=>$itemorder, ':blockcnt'=>$blockcnt, ':id'=>$cid));
	$DBH->commit();
	$btf = isset($_GET['btf']) ? '&folder=' . Sanitize::encodeUrlParam($_GET['btf']) : '';
	header(sprintf('Location: %s/course/course.php?cid=%s&r=' .Sanitize::randomQueryStringParam() , $GLOBALS['basesiteurl'], $cid.$btf));

	exit;
} else { //it is a teacher but the form has not been posted

	if (isset($_GET['id'])) { //teacher modifying existing block, load form with block data
		$stm = $DBH->prepare("SELECT itemorder FROM imas_courses WHERE id=:id");
		$stm->execute(array(':id'=>$cid));
		$items = unserialize($stm->fetchColumn(0));

		$blocktree = explode('-', Sanitize::onlyString($_GET['id']));
		$existingid = Sanitize::onlyInt(array_pop($blocktree)) - 1; //-1 adjust for 1-index
		$blockitems = $items;
		if (count($blocktree)>1) {
			for ($i=1;$i<count($blocktree);$i++) {
				$bidx = Sanitize::onlyInt($blocktree[$i]) - 1;
				if (!isset($blockitems[$bidx]) || !is_array($blockitems[$bidx]) || !isset($blockitems[$bidx]['items']) || !is_array($blockitems[$bidx]['items'])) {
					echo 'Error';
					exit;
				}
				$blockitems = $blockitems[$bidx]['items']; //-1 to adjust for 1-indexing
			}
		}
		if (!isset($blockitems[$existingid]) || !is_array($blockitems[$existingid])) {
			echo 'Error';
			exit;
		}
		$title = $blockitems[$existingid]['name'];
		$title = str_replace('"','&quot;',$title);
		$startdate = $blockitems[$existingid]['startdate'];
		$enddate = $blockitems[$existingid]['enddate'];
		if (isset($blockitems[$existingid]['avail'])) { //backwards compat
			$avail = $blockitems[$existingid]['avail'];
		} else {
			$avail = 1;
		}
		if (isset($blockitems[$existingid]['public'])) { //backwards compat
			$public = $blockitems[$existingid]['public'];
		} else {
			$public = 0;
		}
		if (isset($blockitems[$existingid]['innav'])) { //backwards compat
			$innav = $blockitems[$existingid]['innav'];
		} else {
			$innav = 0;
		}
		$showhide = $blockitems[$existingid]['SH'][0];
		if (strlen($blockitems[$existingid]['SH'])>1) {
			$availbeh = $blockitems[$existingid]['SH'][1];
		} else {
			$availbeh = 'O';
		}
		if (strlen($blockitems[$existingid]['SH'])>2) {
			$contentbehavior = $blockitems[$existingid]['SH'][2];
		} else {
			$contentbehavior = 0;
		}
		if ($blockitems[$existingid]['colors']=='') {
			$titlebg = "#DDDDFF";
			$titletxt = "#000000";
			$bi = "#EEEEFF";
			$usedef = 1;
		} else {
			list($titlebg,$titletxt,$bi) = explode(',',$blockitems[$existingid]['colors']);
			$usedef = 0;
		}
		$fixedheight = $blockitems[$existingid]['fixedheight'] ?? 0;
		$grouplimit = $blockitems[$existingid]['grouplimit'] ?? [];
		$savetitle = _("Save Changes");


	} else { //teacher adding new block, load form with default data
		//set defaults
		$title = '';
		$startdate = time() + 60*60;
		$enddate = time() + 7*24*60*60;
		$availbeh = 'O';
		$showhide = 'H';
		$contentbehavior = 0;
		$avail = 1;
		$public = 0;
		$titlebg = "#DDDDFF";
		$titletxt = "#000000";
		$bi = "#EEEEFF";
		$usedef = 1;
        $fixedheight = 0;
        $innav = 0;
		$grouplimit = array();
		$stm = $DBH->prepare("SELECT itemorder FROM imas_courses WHERE id=:id");
		$stm->execute(array(':id'=>$cid));
		$items = unserialize($stm->fetchColumn(0));
		$savetitle = _("Create Block");
	}

	//set some default data for use with either the add or modify form
	$existblocks = array();
	$existBlocksVals = array();
	$existBlocksLabels = array();
	$badItemOrder = false;
	buildExistBlocksArray($items,'0');
	if ($badItemOrder) {
		$overwriteBody = 1;
		$body = '<div class=breadcrumb>' . $curBreadcrumb . '</div>';
		$body .= '<h1>' . $pagetitle . '</h1>';
		$body .= '<p class="noticetext">' . _('There is a problem with how the items on your course page are stored, which prevents blocks from being added or modified.') . '</p>';
		$body .= '<p><a href="../util/rescuecourse.php?cid=' . $cid . '">' . _('Repair the course page layout') . '</a></p>';
	}

	$page_sectionlistval = [];//array("none");
	$page_sectionlistlabel = [];//array("No restriction");
	$stm = $DBH->prepare("SELECT DISTINCT section FROM imas_students WHERE courseid=:courseid ORDER BY section");
	$stm->execute(array(':courseid'=>$cid));
	while ($row = $stm->fetch(PDO::FETCH_NUM)) {
		if ($row[0] === null || trim($row[0]) === '') { continue; }
		$page_sectionlistval[] = 's-'.$row[0];
		$page_sectionlistlabel[] = 'Section '.$row[0];
	}

	$hr = floor($coursedeftime/60)%12;
	$min = $coursedeftime%60;
	$am = ($coursedeftime<12*60)?'am':'pm';
	$deftime = (($hr==0)?12:$hr).':'.(($min<10)?'0':'').$min.' '.$am;
	$hr = floor($coursedefstime/60)%12;
	$min = $coursedefstime%60;
	$am = ($coursedefstime<12*60)?'am':'pm';
	$defstime = (($hr==0)?12:$hr).':'.(($min<10)?'0':'').$min.' '.$am;

	if ($startdate!=0) {
		$sdate = tzdate("m/d/Y",$startdate);
		$stime = tzdate("g:i a",$startdate);
	} else {
		$sdate = tzdate("m/d/Y",time());
		$stime = $defstime; // tzdate("g:i a",time());
	}
	if ($enddate!=2000000000) {
		$edate = tzdate("m/d/Y",$enddate);
		$etime = tzdate("g:i a",$enddate);
	} else {
		$edate = tzdate("m/d/Y",time()+7*24*60*60);
		$etime = $deftime; //tzdate("g:i a",time()+7*24*60*60);
	}

	if (!isset($_GET['id'])) {
		$stime = $defstime;
		$etime = $deftime;
	}
}

//anything in the placeinhead variable is inserted in the html doc between the HEAD tags
$placeinhead = "<script type=\"text/javascript\">
function updateSlides(init) {
	if (typeof init != 'boolean') {
		init = false;
	}
	var availval = $('input[name=avail]:checked').val();
	/*if (availval==0) {
		$('.availbh').slideUp(init?0:100);
	} else {
		$('.availbh').slideDown(init?0:100);
	}*/
	if (availval==1) {
		$('.navail,#datediv').slideDown(init?0:100);
	} else {
		$('.navail,#datediv').slideUp(init?0:100);
	}
	var colorval = $('input[name=colors]:checked').val();
	if (colorval=='custom') {
		$('.coloropts').slideDown(init?0:100);
	} else {
		$('.coloropts').slideUp(init?0:100);
	}
	var showstyle = $('input[name=availbeh]:checked').val();
	if (showstyle=='O' || showstyle=='C') {
		$('.expando').slideDown(init?0:100);
	} else {
		$('.expando').slideUp(init?0:100);
	}
}
function updateColors(e) {
	var id = e.target.id;
	var haserr = false;
	if (!e.target.value.match(/#[A-Fa-f0-9]{6}/)) {
		e.target.setAttribute('aria-invalid', true);
		e.target.setAttribute('aria-describedby', e.target.id + 'err');
		document.getElementById(e.target.id + 'err').textContent = 'Invalid format';
		haserr = true;
	} else {
		if (id=='titlebg' || id=='titletxt') {
			if (!checkContrast(document.getElementById('titletxt').value, document.getElementById('titlebg').value)) {
				document.getElementById('titletxt').setAttribute('aria-invalid', true);
				document.getElementById('titletxt').setAttribute('aria-describedby', 'titlecolorerr');
				document.getElementById('titlebg').setAttribute('aria-invalid', true);
				document.getElementById('titlebg').setAttribute('aria-describedby', 'titlecolorerr');
				document.getElementById('titlecolorerr').textContent = 'Insufficient contrast';
				haserr = true;
			} else {
				document.getElementById('titlebg').removeAttribute('aria-describedby');
				document.getElementById('titletxt').removeAttribute('aria-describedby');
				document.getElementById('titletxt').setAttribute('aria-invalid', false);
				document.getElementById('titlebg').setAttribute('aria-invalid', false);
				document.getElementById('titlecolorerr').textContent = '';
			}
		}
	}
		
	if (!haserr) {
		e.target.setAttribute('aria-invalid', false);
		e.target.removeAttribute('aria-describedby');
		document.getElementById(e.target.id + 'err').textContent = '';
	}
	if (id=='titlebg') {
		document.getElementById('ex1').style.backgroundColor = e.target.value;
	}
	if (id=='titletxt') {
		document.getElementById('ex1').style.color = e.target.value;
	}
	if (id=='bi') {
		document.getElementById('ex2').style.backgroundColor = e.target.value;
	}
	document.getElementById('colorcustom').checked = true;
}
$(function() {
	var inp1 = document.getElementById(\"titlebg\");
	attachColorPicker(inp1);
	var inp2 = document.getElementById(\"titletxt\");
	attachColorPicker(inp2);
	var inp3 = document.getElementById(\"bi\");
	attachColorPicker(inp3);
	updateSlides(true);
	$('input[name=colors]').on('click', updateSlides);
	$('input[name=avail]').on('click', updateSlides);
	$('input[name=availbeh]').on('click', updateSlides);
	$('#titlebg,#titletxt,#bi').on('input', updateColors);
});
var imgBase = '$staticroot/javascript/cpimages';
</script>";
$placeinhead .= "<style type=\"text/css\">img {	behavior:	 url(\"$imasroot/javascript/pngbehavior.htc\");}</style>";
$placeinhead .= "<script type=\"text/javascript\" src=\"$staticroot/javascript/colorpicker.js?v=121926\"></script>";
$placeinhead .= "<script type=\"text/javascript\" src=\"$staticroot/javascript/contrastcheck.js\"></script>";
$placeinhead .= "<script type=\"text/javascript\" src=\"$staticroot/javascript/DatePicker.js\"></script>";
$placeinhead .= "<script type=\"text/javascript\" src=\"$staticroot/javascript/multiselect-dropdown.js\"></script>";
/******* begin html output ********/
require_once "../header.php";

/**** post-html data manipulation ******/
// this page has no post-html data manipulation

/***** page body *****/
/***** php display blocks are interspersed throughout the html as needed ****/
if ($overwriteBody==1) {
	echo $body;
} else {
?>

<div class=breadcrumb>
	<?php echo $curBreadcrumb; ?>
</div>

<div id="headeraddblock" class="pagetitle"><h1><?php echo $pagetitle; ?></h1></div>

<form method=post action="addblock.php?cid=<?php echo $cid; if (isset($_GET['id'])) {echo "&id=".Sanitize::encodeUrlParam($_GET['id']);} if (isset($_GET['block'])) {echo "&block=".Sanitize::encodeUrlParam($_GET['block']);} ?>&folder=<?php echo Sanitize::encodeUrlParam($_GET['folder'] ?? 0); ?>&tb=<?php echo Sanitize::encodeUrlParam($totb); ?>">
	<span class=form><label for="title"><?php echo _('Title'); ?></label>: </span>
	<span class=formright><input type=text size=60 name=title id=title value="<?php echo str_replace('"','&quot;',$title);?>" required></span>
	<BR class=form>
	<span class=form id="showlabel"><?php echo _('Show'); ?>:</span>
	<span class=formright role=radiogroup aria-labelledby="showlabel">
		<label><input type=radio name="avail" value="0" <?php writeHtmlChecked($avail,0);?>/><?php echo _('Hide'); ?> <span class=small>(<?php echo _('this will hide all items in the block from the gradebook'); ?>)</span></label><br/>
		<label><input type=radio name="avail" value="1" <?php writeHtmlChecked($avail,1);?>/><?php echo _('Show by Dates'); ?></label><br/>
		<label><input type=radio name="avail" value="2" <?php writeHtmlChecked($avail,2);?>/><?php echo _('Show Always'); ?></label>
	</span><br class="form"/>

	<div id="datediv">
	<span class=form id="availafterlabel"><?php echo _('Available After'); ?>:</span>
	<span class=formright role=radiogroup aria-labelledby="availafterlabel">
		<label><input type=radio name="sdatetype" value="0" <?php  writeHtmlChecked($startdate,0) ?>/>
		<?php echo _('Always until end date'); ?></label><br/>
		<label><input type=radio name="sdatetype" value="now"/> <?php echo _('Now'); ?></label><br/>
		<label><input type=radio name="sdatetype" value="sdate" <?php  writeHtmlChecked($startdate,0,1) ?>/>
		<span class="sr-only"><?php echo _('the following date'); ?></label>
		<input type=text class=dateinput name="sdate" value="<?php echo $sdate;?>" 
		aria-label="<?php echo _('available after this date');?>">
		<button type="button" class="linkbutton" onClick="displayDatePicker('sdate', this); return false"><img src="<?php echo $staticroot;?>/img/cal.svg" alt="Calendar"/></button>
		at <input type=text class=timeinput name=stime value="<?php echo $stime;?>"
		aria-label="<?php echo _('available after this time');?>">
	</span>
	<BR class=form>

	<span class=form id="availuntillabel"><?php echo _('Available Until'); ?>:</span>
	<span class=formright role=radiogroup aria-labelledby="availuntillabel">
		<label><input type=radio name="edatetype" value="2000000000" <?php writeHtmlChecked($enddate,'2000000000') ?>/>
		<?php echo _('Always after start date'); ?></label><br/>
		<label><input type=radio name="edatetype" value="edate"  <?php writeHtmlChecked($enddate,'2000000000',1) ?>/>
		<span class="sr-only"><?php echo _('the following date'); ?></label>
		<input type=text class=dateinput name=edate value="<?php echo $edate;?>"
		aria-label="<?php echo _('available until this date');?>">
		<button type="button" class="linkbutton" onClick="displayDatePicker('edate', this, 'sdate', 'start date'); return false"><img src="<?php echo $staticroot;?>/img/cal.svg" alt="Calendar"/></button>
		at <input type=text class=timeinput name=etime value="<?php echo $etime;?>"
		aria-label="<?php echo _('available until this time');?>">
	</span>
	<BR class=form>
	</div>
	<div class="availbh">
	<span class=form id="whenavaillabel"><?php echo _('When available'); ?>:</span>
	<span class=formright role=radiogroup aria-labelledby="whenavaillabel">
		<label><input type=radio name=availbeh value="O" <?php writeHtmlChecked($availbeh,'O')?> /><?php echo _('Show Expanded'); ?></label><br/>
		<label><input type=radio name=availbeh value="C" <?php writeHtmlChecked($availbeh,'C')?> /><?php echo _('Show Collapsed'); ?></label><br/>
		<label><input type=radio name=availbeh value="F" <?php writeHtmlChecked($availbeh,'F')?> /><?php echo _('Show as Folder'); ?></label><br/>
		<label><input type=radio name=availbeh value="T" <?php writeHtmlChecked($availbeh,'T')?> /><?php echo _('Show as TreeReader'); ?></label>
	</span><br class=form />
	</div>
	<div class="navail">
	<span class=form id="whennotavaillabel"><?php echo _('When not available'); ?>:</span>
	<span class=formright role=radiogroup aria-labelledby="whennotavaillabel">
		<label><input type=radio name=showhide value="H" <?php writeHtmlChecked($showhide,'H') ?> /><?php echo _('Hide from Students'); ?></label><br/>
		<label><input type=radio name=showhide value="S" <?php writeHtmlChecked($showhide,'S') ?> /><?php echo _('Show Collapsed/as folder'); ?></label>
	</span><br class=form />
	</div>
	<div class="availbh">
	<span class=form><label for="contentbehavior"><?php echo _('For assignments within this block, when they are not available'); ?>:</span>
	<span class=formright>
	<?php
		writeHtmlSelect('contentbehavior',array(0,1,2,3),array(
			_('Hide'),
			_('Show greyed out before start date, hide after end date'),
			_('Hide before start date, show greyed out after end date'),
			_('Show greyed out before and after'),
		), $contentbehavior);
	?>
	</span><br class=form />
	<div class="expando">
	<span class="form" id="heightlabel1"><?php echo _('If expanded, limit height to'); ?>:</span>
	<span class="formright">
	<input type="text" name="fixedheight" size="4" value="<?php if ($fixedheight>0) {echo Sanitize::onlyInt($fixedheight);};?>" aria-labelledby="heightlabel1 heightlabel2"/>
	 <span id="heightlabel2"><?php echo _('pixels (blank for no limit)'); ?></span>
	</span><br class="form" />
	</div>
	<span class="form"><label for="grouplimit[]"><?php echo _('Restrict access to students in section'); ?></label>:</span>
	<span class="formright">
	<?php writeHtmlSelect('grouplimit[]',$page_sectionlistval,$page_sectionlistlabel,$grouplimit,null,null,' multiple'); ?>
	</span><br class="form" />

	<span class=form id="quicklabel1"><?php echo _('Quick Links'); ?>:</span>
	<span class=formright>
	<input type=checkbox name=innav value="1" <?php writeHtmlChecked($innav,'1') ?> aria-labelledby="quicklabel1 quicklabel2" /> 
	 <span id="quicklabel2"><?php echo _('List block in student left navigation'); ?></span>
	</span><br class=form />

	<span class=form id="publabel1"><?php echo _('Public'); ?>:</span>
	<span class=formright>
	<select name="public" id="public" aria-labelledby="publabel1">
	 <option value="0" <?php writeHtmlSelected($public,0) ?>><?php echo _('Not public'); ?></option>
	 <option value="1" <?php writeHtmlSelected($public,1) ?>><?php echo _('Text items public'); ?></option>
	 <option value="2" <?php writeHtmlSelected($public,2) ?>><?php echo _('Text items and assessments public'); ?></option>
	</select><sup>*</sup>
	</span><br class=form />


	<span class=form id="colorlabel"><?php echo _('Block colors'); ?>:</span>
	<span class=formright role=radiogroup aria-labelledby="colorlabel">
	<label><input type=radio name="colors" value="def" <?php  writeHtmlChecked($usedef,1) ?> /><?php echo _('Use defaults'); ?></label><br/>
	<label><input type=radio name="colors" value="copy" <?php writeHtmlChecked($usedef,2) ?> /><?php echo _('Copy colors from block'); ?></label>:

	<?php
	writeHtmlSelect("copycolors",$existBlocksVals,$existBlocksLabels,null,null,null,'aria-label="' . _('Block to copy colors from') . '"');
	?>

	<br />&nbsp;<br/>
	<label><input type=radio name="colors" id="colorcustom" value="custom" <?php if ($usedef==0) {echo "CHECKED";}?> /><?php echo _('Use custom'); ?></label>
	<table class="coloropts" role="presentation" style="display: inline; border-collapse: collapse; margin-left: 15px;" aria-hidden=true>
		<tr>
			<td id="ex1" style="border: 1px solid #000;background-color:
			<?php echo $titlebg;?>;color:<?php echo $titletxt;?>;">
			<?php echo _('Sample Title Cell'); ?></td>
		</tr>
		<tr class="expando">
			<td id="ex2" style="border: 1px solid #000;background-color:
			<?php echo $bi;?>;">&nbsp;<?php echo _('sample content cell'); ?></td>
		</tr>
	</table>
	<br class="coloropts"/>
	<table class="coloropts" role="presentation" style=" margin-left: 30px;">
		<tr>
			<td><label for=titlebg><?php echo _('Title Background'); ?></label>: </td>
			<td><input type=text id="titlebg" name="titlebg" value="<?php echo $titlebg;?>" /> <span id=titlebgerr class=noticetext></span>
			</td>
		</tr>
		<tr>
			<td><label for=titletxt><?php echo _('Title Text'); ?></label>: </td>
			<td><input type=text id="titletxt" name="titletxt" value="<?php echo $titletxt;?>" /> <span id=titletxterr class=noticetext></span> <span id=titlecolorerr class=noticetext></span>
			</td>
		</tr>
		<tr class="expando">
			<td><label for=bi><?php echo _('Items Background'); ?></label>: </td>
			<td><input type=text id="bi" name="bi" value="<?php echo $bi;?>" /> <span id=bierr class=noticetext></span>
			</td>
		</tr>
	</table>
	</span>
	<br class="form"/>
	</div>
	<div class=submit><input type=submit class="primary" value="<?php echo $savetitle?>"></div>
</form>
<p class="small"><sup>*</sup>If a parent block is set to be publicly accessible, this block will automatically be publicly accessible, regardless of your selection here.<br/>
Items from publicly accessible blocks can viewed without logging in at <?php echo $GLOBALS['basesiteurl'] ?>/course/public.php?cid=<?php echo $cid; ?>.<br/>
Assessments in blocks set to "Text items and assessments public" can be taken anonymously, without saving scores, using a basic practice mode.
A block set to "Text items public" limits everything inside it to text items only.</p>



<?php
if (isset($blockitems)) {
	echo '<input type="hidden" name="blockid" value="'.Sanitize::encodeStringForDisplay($blockitems[$existingid]['id']).'"/>';
	echo '<p class="small">Block ID: '.Sanitize::encodeStringForDisplay($blockitems[$existingid]['id']).'</p>';
}
echo '<p>&nbsp;</p><p>&nbsp;</p><p>&nbsp;</p><p>&nbsp;</p><p>&nbsp;</p><p>&nbsp;</p><p>&nbsp;</p>';
}

echo '<script>MultiselectDropdown({style: {width: "400px"}, placeholder: "'._('No restriction').'"});</script>';
	require_once "../footer.php";

/**** end html code ******/
//nothing after the end of html for this page
/***** cleanup code ******/
//no cleanup code for this page
?>
