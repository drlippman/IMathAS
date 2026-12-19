<?php
//IMathAS:  Main course page
//(c) 2006 David Lippman

	if((isset($_SERVER['HTTPS']) && $_SERVER['HTTPS']=='on') || (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && $_SERVER['HTTP_X_FORWARDED_PROTO']=='https'))  {
		$urlmode = 'https://';
	} else {
		$urlmode = 'http://';
	}
	/*** master php includes *******/
	require_once "../init_without_validate.php";

	$ispublic = true;
	$cid = Sanitize::courseId($_GET['cid'] ?? 0);
    $myrights = 5;

	$stm = $DBH->prepare("SELECT name,theme,itemorder,allowunenroll,msgset,UIver FROM imas_courses WHERE id=:id");
	$stm->execute(array(':id'=>$cid));
	$line = $stm->fetch(PDO::FETCH_ASSOC);
	if ($line == false) {
		echoSimplePage(_('Course cannot be found'), _('Error'));
		exit;
	}
	$coursename = $line['name'];
	$coursetheme = $line['theme'];
	$pagetitle = $line['name'];
    $courseUIver = $line['UIver'];
	$items = unserialize($line['itemorder']);
    $breadcrumbbase = '';

    require_once "courseshowitems.php";

	$_GET['folder'] = Sanitize::onlyString($_GET['folder'] ?? '0');
	if ($_GET['folder'] === '') {
		$_GET['folder'] = '0';
	}
	require_once "../includes/publicaccess.php";
	$blockispublic = 0;  // effective public level: 0, 1 or 2
	if ($_GET['folder']!='0') {

		$now = time();
		$blocktree = explode('-',$_GET['folder']);
		$backtrack = array();
		for ($i=1;$i<count($blocktree);$i++) {
			if (!isset($blocktree[$i]) || !is_numeric($blocktree[$i]) || !isset($items[$blocktree[$i]-1]) || !is_array($items[$blocktree[$i]-1]) || !isset($items[$blocktree[$i]-1]['items']) || !is_array($items[$blocktree[$i]-1]['items'])) { //invalid blocktree
				$_GET['folder'] = 0;
				$items = unserialize($line['itemorder']);
				unset($backtrack);
				unset($blocktree);
				break;
			}
			if (!isset($teacherid) && $items[$blocktree[$i]-1]['avail']<2 && $items[$blocktree[$i]-1]['SH'][0]!='S' &&($now<$items[$blocktree[$i]-1]['startdate'] || $now>$items[$blocktree[$i]-1]['enddate'] || $items[$blocktree[$i]-1]['avail']=='0')) {
				$_GET['folder'] = 0;
				$items = unserialize($line['itemorder']);
				unset($backtrack);
				unset($blocktree);
				break;
			}
            $backtrack[] = array($items[$blocktree[$i]-1]['name'],implode('-',array_slice($blocktree,0,$i+1)));
			$blockispublic = publicNextLevel($blockispublic, $items[$blocktree[$i]-1]['public'] ?? 0);
			$items = $items[$blocktree[$i]-1]['items']; //-1 to adjust for 1-indexing
		}
		if (!$blockispublic) {
			$_GET['folder'] = 0;
			$items = unserialize($line['itemorder']);
			unset($backtrack);
			unset($blocktree);
		}
	}

	$jsAddress1 = $GLOBALS['basesiteurl'] . "/course/public.php?cid=" . $cid;
	$jsAddress2 = $GLOBALS['basesiteurl'] . '/course';

	$openblocks = Array(0);
	$prevloadedblocks = array(0);
	if (isset($_COOKIE['openblocks-'.$cid]) && is_string($_COOKIE['openblocks-'.$cid]) && $_COOKIE['openblocks-'.$cid]!='') {$openblocks = explode(',',$_COOKIE['openblocks-'.$cid]); $firstload=false;} else {$firstload=true;}
	if (!empty($_SESSION['prevloadedblocks-'.$cid])) {$prevloadedblocks = $_SESSION['prevloadedblocks-'.$cid];}
	$plblist = implode(',',$prevloadedblocks);
	$oblist = implode(',',$openblocks);

	$curBreadcrumb = $breadcrumbbase;
	if (isset($backtrack) && count($backtrack)>0) {
		$curBreadcrumb .= "<a href=\"public.php?cid=$cid&folder=0\">".Sanitize::encodeStringForDisplay($coursename)."</a> ";
		for ($i=0;$i<count($backtrack);$i++) {
			$curBreadcrumb .= "&gt; ";
			if ($i!=count($backtrack)-1) {
				$curBreadcrumb .= "<a href=\"public.php?cid=$cid&folder=".Sanitize::encodeUrlParam($backtrack[$i][1])."\">";
			}
			$curBreadcrumb .= Sanitize::encodeStringForDisplay($backtrack[$i][0]);
			if ($i!=count($backtrack)-1) {
				$curBreadcrumb .= "</a>";
			}
		}
		$curname = $backtrack[count($backtrack)-1][0];
		if (count($backtrack)==1) {
			$backlink =  "<span class=right><a href=\"public.php?cid=$cid&folder=0\">Back</a></span><br class=\"form\" />";
		} else {
			$backlink = "<span class=right><a href=\"public.php?cid=$cid&folder=".$backtrack[count($backtrack)-2][1]."\">Back</a></span><br class=\"form\" />";
		}
	} else {
		$curBreadcrumb .= Sanitize::encodeStringForDisplay($coursename);
		$curname = $coursename;
	}

$placeinhead = "<script type=\"text/javascript\" src=\"$staticroot/javascript/course.js?v=121926\"></script>";
require_once "../header.php";
?>
<script>
	var getbiaddr = 'getblockitemspublic.php?cid=<?php echo Sanitize::courseId($cid) ?>&folder=';
	var oblist = '<?php echo Sanitize::encodeStringForJavascript($oblist) ?>';
	var plblist = '<?php echo Sanitize::encodeStringForJavascript($plblist) ?>';
	var cid = '<?php echo Sanitize::courseId($cid) ?>';
</script>
<div class=breadcrumb>
		<?php echo $curBreadcrumb ?>
		<div class=clear></div>
</div>
<?php
 echo "<h1>".Sanitize::encodeStringForDisplay($curname)."</h1>\n";
 if (count($items)>0) {
	 showitems($items,$_GET['folder'],$blockispublic);
 }

 echo "<hr/>This is the publicly accessible content from a course on $installname.  There may be additional content available by <a href=\"course.php?cid=$cid\">logging in</a>";
require_once "../footer.php";

 function tzdate($string,$time) {
	  global $tzoffset;
	  //$dstoffset = date('I',time()) - date('I',$time);
	  //return gmdate($string, $time-60*($tzoffset+60*$dstoffset));
	  $serveroffset = date('Z') + $tzoffset*60;
	  return date($string, $time-$serveroffset);
	  //return gmdate($string, $time-60*$tzoffset);
  }
