<?php
//IMathAS:  Copy Course Items
//(c) 2006 David Lippman

//boost operation time

ini_set("max_execution_time", "600");

/*** master php includes *******/
require_once "../init.php";
require_once "../includes/copyiteminc.php";
require_once "../includes/htmlutil.php";

/*** pre-html data manipulation, including function code *******/

 //set some page specific variables and counters
$overwriteBody = 0;
$body = "";
$pagetitle = "Copy Course Items";
$ctc = Sanitize::onlyInt($_POST['ctc'] ?? 0);

$curBreadcrumb = $breadcrumbbase;
if (empty($_COOKIE['fromltimenu'])) {
    $curBreadcrumb .= " <a href=\"course.php?cid=$cid\">".Sanitize::encodeStringForDisplay($coursename)."</a> &gt; ";
}
$curBreadcrumb .= _("Copy Course Items");

	// SECURITY CHECK DATA PROCESSING
if (!(isset($teacherid))) {
	$overwriteBody = 1;
	$body = _("You need to log in as a teacher to access this page");
} else {

	$cid = Sanitize::courseId($_GET['cid']);
	$oktocopy = 1;

	if (isset($_GET['action']) && $ctc > 0) {
		$query = "SELECT imas_courses.id FROM imas_courses,imas_teachers WHERE imas_courses.id=imas_teachers.courseid";
		$query .= " AND imas_teachers.userid=:userid AND imas_courses.id=:id";
		$stm = $DBH->prepare($query);
		$stm->execute(array(':userid'=>$userid, ':id'=>$ctc));
		if ($stm->fetch() === false) {
			$stm = $DBH->prepare("SELECT enrollkey,copyrights,termsurl FROM imas_courses WHERE id=:id");
			$stm->execute(array(':id'=>$ctc));
			$row = $stm->fetch(PDO::FETCH_NUM);
			if ($row === false) {
				$oktocopy = 0;
				$overwriteBody = 1;
				$body = _("Invalid course ID.")."  <a href=\"copyitems.php?cid=$cid\">"._("Try Again")."</a>";
			} else {
				list($ekey, $copyrights, $termsurl) = $row;
				if ($copyrights<2) {
					$oktocopy = 0;
					if ($copyrights<0) {
						// copying by others not allowed
						$overwriteBody = 1;
						$body = _("This course is not available for copying.")."  <a href=\"copyitems.php?cid=$cid\">"._("Try Again")."</a>";
					}
					if ($copyrights==1) {
						$query = "SELECT imas_users.groupid FROM imas_courses,imas_users,imas_teachers WHERE imas_courses.id=imas_teachers.courseid ";
						$query .= "AND imas_teachers.userid=imas_users.id AND imas_courses.id=:id";
						$stm2 = $DBH->prepare($query);
						$stm2->execute(array(':id'=>$ctc));
						while ($row = $stm2->fetch(PDO::FETCH_NUM)) {
							if ($row[0]==$groupid) {
								$oktocopy=1;
								break;
							}
						}
					}
					if ($oktocopy==0 && $copyrights>=0) {
						if (trim($ekey)=='' || !isset($_POST['ekey']) || strtolower(trim($ekey)) != strtolower(trim($_POST['ekey']))) {
							$overwriteBody = 1;
							$body = _("Invalid enrollment key entered.")."  <a href=\"copyitems.php?cid=$cid\">"._("Try Again")."</a>";
						} else {
							$oktocopy = 1;
						}
					}
				}
			}
		}
		if (!empty($termsurl) && $_GET['action']=="select") {
			if (!isset($_POST['termsagree'])) {
				$oktocopy = 0;
				$overwriteBody = 1;
				$body = _("Must agree to course terms of use to copy it.")."  <a href=\"copyitems.php?cid=$cid\">"._("Try Again")."</a>";
			} else {
				$now = time();
				$ctc = intval($ctc);
				$userid = intval($userid);
				$stm = $DBH->prepare("INSERT INTO imas_log (time,log) VALUES(:time, :log)");
				$stm->execute(array(':time'=>$now, ':log'=>"User $userid agreed to terms of use on course $cid"));
			}
		}
	} 
	if ($oktocopy == 1) {
		if (isset($_GET['action']) && $_GET['action']=="copycalitems" && $ctc > 0) {
			if (isset($_POST['clearexisting'])) {
				$stm = $DBH->prepare("DELETE FROM imas_calitems WHERE courseid=:courseid");
				$stm->execute(array(':courseid'=>$cid));
			}
			if (!empty($_POST['checked'])) {
				$checked = $_POST['checked'];
				$chklist = implode(',', array_map('intval',$checked));
				$stm = $DBH->prepare("SELECT date,tag,title FROM imas_calitems WHERE id IN ($chklist) AND courseid=:courseid");
				$stm->execute(array(':courseid'=>$ctc));
				$insarr = array();
				$qarr = array();
				while ($row = $stm->fetch(PDO::FETCH_NUM)) {
					$insarr[] = "(?,?,?,?)";
					array_push($qarr, $cid, $row[0], $row[1], $row[2]);
				}
				$query = "INSERT INTO imas_calitems (courseid,date,tag,title) VALUES ";
				$query .= implode(',',$insarr);
				$stm = $DBH->prepare($query);
				$stm->execute($qarr);
			}
			$btf = isset($_GET['btf']) ? '&folder=' . Sanitize::encodeUrlParam($_GET['btf']) : '';
			header('Location: ' . $GLOBALS['basesiteurl'] . "/course/course.php?cid=$cid$btf&r=" . Sanitize::randomQueryStringParam());
			exit;
		} else if (isset($_GET['action']) && $_GET['action']=="copy" && $ctc > 0) {
			if ($_POST['whattocopy']=='all') {
				/*$_POST['copycourseopt'] = 1;
				$_POST['copygbsetup'] = 1;
				$_POST['removewithdrawn'] = 1;
				$_POST['usereplaceby'] = 1;
				$_POST['copyrubrics'] = 1;
				$_POST['copyoutcomes'] = 1;
				$_POST['copystickyposts'] = 1;
				if (isset($_POST['copyofflinewhole'])) {
					$_POST['copyoffline'] = 1;
				}
				*/
				$_POST['addto'] = 'none';
				$_POST['append'] = '';
			}
			$DBH->beginTransaction();
			if (isset($_POST['copycourseopt'])) {
				$tocopy = 'ancestors,allowunenroll,copyrights,msgset,showlatepass,theme,latepasshrs,deflatepass';
				$stm = $DBH->prepare("SELECT $tocopy FROM imas_courses WHERE id=:id");
				$stm->execute(array(':id'=>$ctc));
				$row = $stm->fetch(PDO::FETCH_ASSOC);
				$tocopyarr = explode(',',$tocopy);
				if ($row['ancestors']=='') {
					$row['ancestors'] = intval($ctc);
				} else {
					$row['ancestors'] = intval($ctc).','.$row['ancestors'];
				}
				if (isset($CFG['CPS']['theme']) && $CFG['CPS']['theme'][1]==0) {
					$row['theme'] = $defaultcoursetheme;
				} else if (isset($CFG['CPS']['themelist']) && strpos($CFG['CPS']['themelist'], $coursetheme)===false) {
					$row['theme'] = $defaultcoursetheme;
				}
				$sets = '';
				for ($i=0; $i<count($tocopyarr); $i++) {
					if ($i>0) {$sets .= ',';}
					$sets .= $tocopyarr[$i] . "=:" . $tocopyarr[$i];
				}
				$stm = $DBH->prepare("UPDATE imas_courses SET $sets WHERE id=:id");
				$row[':id'] = $cid;
				$stm->execute($row);
			}
            $gbcats = array();
			if (isset($_POST['copygbsetup'])) {
				$stm = $DBH->prepare("SELECT useweights,orderby,defaultcat,defgbmode,stugbmode,colorize FROM imas_gbscheme WHERE courseid=:courseid");
				$stm->execute(array(':courseid'=>$ctc));
				$row = $stm->fetch(PDO::FETCH_NUM);
				$stm = $DBH->prepare("UPDATE imas_gbscheme SET useweights=:useweights,orderby=:orderby,defaultcat=:defaultcat,defgbmode=:defgbmode,stugbmode=:stugbmode,colorize=:colorize WHERE courseid=:courseid");
				$stm->execute(array(':useweights'=>$row[0], ':orderby'=>$row[1], ':defaultcat'=>$row[2], ':defgbmode'=>$row[3], ':stugbmode'=>$row[4], ':colorize'=>$row[5], ':courseid'=>$cid));
				$gb_cat_src=null; $gb_cat_ins = null; $gb_cat_upd = null;
				$stm = $DBH->prepare("SELECT id,name,scale,scaletype,chop,dropn,weight,hidden,calctype FROM imas_gbcats WHERE courseid=:courseid");
				$stm->execute(array(':courseid'=>$ctc));
				while ($row = $stm->fetch(PDO::FETCH_ASSOC)) {
					if ($gb_cat_src===null) {
						$gb_cat_src = $DBH->prepare("SELECT id FROM imas_gbcats WHERE courseid=:courseid AND name=:name");
					}
					$gb_cat_src->execute(array(':courseid'=>$cid, ':name'=>$row['name']));
					$srcrow = $gb_cat_src->fetch(PDO::FETCH_NUM);
					if ($srcrow === false) {
						if ($gb_cat_ins===null) {
							$query = "INSERT INTO imas_gbcats (courseid,name,scale,scaletype,chop,dropn,weight,hidden,calctype) VALUES ";
							$query .= "(:courseid, :name, :scale, :scaletype, :chop, :dropn, :weight, :hidden, :calctype)";
							$gb_cat_ins = $DBH->prepare($query);
						}
						$gb_cat_ins->execute(array(':courseid'=>$cid, ':name'=>$row['name'], ':scale'=>$row['scale'], ':scaletype'=>$row['scaletype'],
							':chop'=>$row['chop'], ':dropn'=>$row['dropn'], ':weight'=>$row['weight'], ':hidden'=>$row['hidden'], ':calctype'=>$row['calctype']));
						$gbcats[$row['id']] = $DBH->lastInsertId();
					} else {
						$rpid = $srcrow[0];
						if ($gb_cat_upd===null) {
							$query = "UPDATE imas_gbcats SET scale=:scale,scaletype=:scaletype,chop=:chop,dropn=:dropn,weight=:weight,hidden=:hidden,calctype=:calctype ";
							$query .= "WHERE id=:id";
							$gb_cat_upd = $DBH->prepare($query);
						}
						$gb_cat_upd->execute(array(':scale'=>$row['scale'], ':scaletype'=>$row['scaletype'], ':chop'=>$row['chop'], ':dropn'=>$row['dropn'],
							':weight'=>$row['weight'], ':hidden'=>$row['hidden'], ':calctype'=>$row['calctype'], ':id'=>$rpid));
						$gbcats[$row['id']] = $rpid;
					}
				}
			} else {
				$query = "SELECT tc.id,toc.id FROM imas_gbcats AS tc JOIN imas_gbcats AS toc ON tc.name=toc.name WHERE tc.courseid=:courseid AND ";
				$query .= "toc.courseid=:courseid2";
				$stm = $DBH->prepare($query);
				$stm->execute(array(':courseid'=>$ctc, ':courseid2'=>$cid));
				while ($row = $stm->fetch(PDO::FETCH_NUM)) {
					$gbcats[$row[0]] = $row[1];
				}
			}
			if (isset($_POST['copyoutcomes'])) {
				//load any existing outcomes
				$outcomes = array();
				$query = "SELECT tc.id,toc.id FROM imas_outcomes AS tc JOIN imas_outcomes AS toc ON tc.name=toc.name WHERE tc.courseid=:courseid AND ";
				$query .= "toc.courseid=:courseid2";
				$stm = $DBH->prepare($query);
				$stm->execute(array(':courseid'=>$ctc, ':courseid2'=>$cid));
				while ($row = $stm->fetch(PDO::FETCH_NUM)) {
					$outcomes[$row[0]] = $row[1];
				}
				$newoutcomes = array();
				$stm = $DBH->prepare("SELECT id,name,ancestors FROM imas_outcomes WHERE courseid=:courseid");
				$stm->execute(array(':courseid'=>$ctc));
				$out_ins_stm = null;
				while ($row = $stm->fetch(PDO::FETCH_NUM)) {
					if (isset($outcomes[$row[0]])) { continue;}
					if ($row[2]=='') {
						$row[2] = $row[0];
					} else {
						$row[2] = $row[0].','.$row[2];
					}
					if ($out_ins_stm===null) {
						$query = "INSERT INTO imas_outcomes (courseid,name,ancestors) VALUES ";
						$query .= "(:courseid, :name, :ancestors)";
						$out_ins_stm = $DBH->prepare($query);
					}
					$out_ins_stm->execute(array(':courseid'=>$cid, ':name'=>$row[1], ':ancestors'=>$row[2]));
					$outcomes[$row[0]] = $DBH->lastInsertId();
					$newoutcomes[] = $outcomes[$row[0]];
				}

                $stm = $DBH->prepare("SELECT outcomes FROM imas_courses WHERE id=:id");
				$stm->execute(array(':id'=>$cid));
				$oldoutcomes = $stm->fetchColumn(0);
				$outcomesarr = unserialize($oldoutcomes);
				if (!is_array($outcomesarr)) {
					$outcomesarr = array();
				}
				$stm = $DBH->prepare("SELECT outcomes FROM imas_courses WHERE id=:id");
				$stm->execute(array(':id'=>$ctc));
				$inoutcomes = $stm->fetchColumn(0);
				$inoutcomesarr = unserialize($inoutcomes);
				if (is_array($inoutcomesarr)) {
					function mapoutcomes($arr, $outcomes, $newoutcomes) {
						$out = [];
						foreach ($arr as $k=>$v) {
							if (is_array($v)) {
								$mappedinner = mapoutcomes($arr[$k]['outcomes'], $outcomes, $newoutcomes);
								if (!empty($mappedinner)) {
									$outel = $v;
									$outel['outcomes'] = $mappedinner;
									$out[] = $outel;
								}
							} else if (in_array($outcomes[$v], $newoutcomes)) { // only add outcome if new
								$out[] = $outcomes[$v];
							}
						}
						return $out;
					}
					$mappedinoutcomes = mapoutcomes($inoutcomesarr, $outcomes, $newoutcomes);
					if (!empty($mappedinoutcomes)) {
						foreach ($mappedinoutcomes as $v) {
							$outcomesarr[] = $v;
						}
					}
				}
				/*if ($row[0] != '') {
					//already has outcomes, so we'll just add to the end of the existing list new outcomes
					$stm = $DBH->prepare("SELECT outcomes FROM imas_courses WHERE id=:id");
					$stm->execute(array(':id'=>$cid));
					$row = $stm->fetch(PDO::FETCH_NUM);
					$outcomesarr = unserialize($row[0]);
					if (!is_array($outcomesarr)) {
						$outcomesarr = array();
					}
					foreach ($newoutcomes as $o) {
						$outcomesarr[] = $o;
					}
				} else {
					//rewrite whole order
					$stm = $DBH->prepare("SELECT outcomes FROM imas_courses WHERE id=:id");
					$stm->execute(array(':id'=>$ctc));
					$row = $stm->fetch(PDO::FETCH_NUM);
					function updateoutcomes(&$arr) {
						global $outcomes;
						foreach ($arr as $k=>$v) {
							if (is_array($v)) {
								updateoutcomes($arr[$k]['outcomes']);
							} else {
								$arr[$k] = $outcomes[$v];
							}
						}
					}
					$outcomesarr = unserialize($row[0]);
					if (!is_array($outcomesarr)) {
						$outcomesarr = array();
					}
					updateoutcomes($outcomesarr);
				}
				*/
				$newoutcomearr = serialize($outcomesarr);
				$stm = $DBH->prepare("UPDATE imas_courses SET outcomes=:outcomes WHERE id=:id");
				$stm->execute(array(':outcomes'=>$newoutcomearr, ':id'=>$cid));

			} else {
				$outcomes = array();
				$query = "SELECT tc.id,toc.id FROM imas_outcomes AS tc JOIN imas_outcomes AS toc ON tc.name=toc.name WHERE tc.courseid=:courseid AND ";
				$query .= "toc.courseid=:courseid2";
				$stm = $DBH->prepare($query);
				$stm->execute(array(':courseid'=>$ctc, ':courseid2'=>$cid));
				while ($row = $stm->fetch(PDO::FETCH_NUM)) {
					$outcomes[$row[0]] = $row[1];
				}
			}

			if (isset($_POST['removewithdrawn'])) {
				$removewithdrawn = true;
			}
			if (isset($_POST['usereplaceby'])) {
				$usereplaceby = "all";
				$query = 'SELECT imas_questionset.id,imas_questionset.replaceby FROM imas_questionset JOIN ';
				$query .= 'imas_questions ON imas_questionset.id=imas_questions.questionsetid JOIN ';
				$query .= 'imas_assessments ON imas_assessments.id=imas_questions.assessmentid WHERE ';
				$query .= "imas_assessments.courseid=:courseid AND imas_questionset.replaceby>0";
				$stm = $DBH->prepare($query);
				$stm->execute(array(':courseid'=>$ctc));
				while ($row = $stm->fetch(PDO::FETCH_NUM)) {
					$replacebyarr[$row[0]] = $row[1];
				}
			}

			if (isset($_POST['checked']) || $_POST['whattocopy']=='all') {
                if ($ctc != $cid) {
                    prepopulate_forumtrack($ctc,$cid);
                }

				$checked = $_POST['checked'] ?? [];
				$stm = $DBH->prepare("SELECT blockcnt,dates_by_lti FROM imas_courses WHERE id=:id");
				$stm->execute(array(':id'=>$cid));
				list($blockcnt,$datesbylti) = $stm->fetch(PDO::FETCH_NUM);
				$stm = $DBH->prepare("SELECT itemorder FROM imas_courses WHERE id=:id");
				$stm->execute(array(':id'=>$ctc));
				$items = unserialize($stm->fetchColumn(0));
				$newitems = array();

				if (isset($_POST['copystickyposts'])) {
					$copystickyposts = true;
				} else {
					$copystickyposts = false;
				}

				// indicate this course's assess version so settings can be migrated
				$convertAssessVer = $courseUIver;
				$sourcecid = $ctc;
				if ($_POST['whattocopy']=='all') {
					copyallsub($items,'0',$newitems,$gbcats);
				} else {
					copysub($items,'0',$newitems,$gbcats,isset($_POST['copyhidden']));
				}
				doaftercopy($ctc, $newitems);
				$stm = $DBH->prepare("SELECT itemorder FROM imas_courses WHERE id=:id");
				$stm->execute(array(':id'=>$cid));
				$items = unserialize($stm->fetchColumn(0));
				if ($_POST['addto']=="none") {
					array_splice($items,$_POST['addwhere']=='top' ? 0 : count($items),0,$newitems);
				} else {
					$blocktree = explode('-', Sanitize::onlyString($_POST['addto'] ?? ''));
					$sub =& $items;
					for ($i=1;$i<count($blocktree);$i++) {
						$bidx = Sanitize::onlyInt($blocktree[$i]) - 1;
						if (!isset($sub[$bidx]) || !is_array($sub[$bidx]) || !isset($sub[$bidx]['items']) || !is_array($sub[$bidx]['items'])) {
							break;
						}
						$sub =& $sub[$bidx]['items']; //-1 to adjust for 1-indexing
					}
					array_splice($sub,$_POST['addwhere']=='top' ? 0 : count($sub),0,$newitems);
				}
				$itemorder = serialize($items);
				if ($itemorder!='') {
					$stm = $DBH->prepare("UPDATE imas_courses SET itemorder=:itemorder,blockcnt=:blockcnt WHERE id=:id");
					$stm->execute(array(':itemorder'=>$itemorder, ':blockcnt'=>$blockcnt, ':id'=>$cid));
				}
			}
			$offlinerubrics = array();
			if (isset($_POST['copyoffline'])) {
				$stm = $DBH->prepare("SELECT name,points,showdate,gbcategory,cntingb,tutoredit,rubric FROM imas_gbitems WHERE courseid=:courseid");
				$stm->execute(array(':courseid'=>$ctc));
				$gbi_ins_stm = null;
				while ($row = $stm->fetch(PDO::FETCH_ASSOC)) {
					$rubric = $row['rubric'];
					unset($row['rubric']);
					if (isset($gbcats[$row['gbcategory']])) {
						$row['gbcategory'] = $gbcats[$row['gbcategory']];
					} else {
						$row['gbcategory'] = 0;
					}
					if ($gbi_ins_stm === null) {
						$query = "INSERT INTO imas_gbitems (courseid,name,points,showdate,gbcategory,cntingb,tutoredit) VALUES ";
						$query .= "(:courseid,:name,:points,:showdate,:gbcategory,:cntingb,:tutoredit)";
						$gbi_ins_stm = $DBH->prepare($query);
					}
					$row[':courseid'] = $cid;
					$gbi_ins_stm->execute($row);
					if ($rubric>0) {
						$offlinerubrics[$DBH->lastInsertId()] = $rubric;
					}
				}
			}
			if (isset($_POST['copyrubrics'])) {
				copyrubrics($offlinerubrics);
			}
			if (isset($_POST['copystudata']) && ($myrights==100 || ($myspecialrights&32)==32 || ($myspecialrights&64)==64)) {
				require_once "../util/copystudata.php";
				copyStuData($cid, $ctc);
			}
			$DBH->commit();
			if (isset($_POST['selectcalitems'])) {
				$_GET['action']='selectcalitems';
				$calitems = array();
				$stm = $DBH->prepare("SELECT id,date,tag,title FROM imas_calitems WHERE courseid=:courseid ORDER BY date");
				$stm->execute(array(':courseid'=>$ctc));
				while ($row = $stm->fetch(PDO::FETCH_NUM)) {
					$calitems[] = $row;
				}
			} else {
				$btf = isset($_GET['btf']) ? '&folder=' . Sanitize::encodeUrlParam($_GET['btf']) : '';
				header('Location: ' . $GLOBALS['basesiteurl'] . "/course/course.php?cid=$cid$btf&r=" . Sanitize::randomQueryStringParam());

				exit;
			}

		} elseif (isset($_GET['action']) && $_GET['action']=="select" && $ctc > 0) { //DATA MANIPULATION FOR second option
			$items = false;

			$stm = $DBH->prepare("SELECT id,itemorder,name,UIver FROM imas_courses WHERE id IN (?,?)");
			$stm->execute(array($ctc, $cid));
			while ($row = $stm->fetch(PDO::FETCH_ASSOC)) {
				if ($row['id']==$ctc) {
					$items = unserialize($row['itemorder']);
					$ctcname = $row['name'];
					$sourceUIver = $row['UIver'];
				}
				if ($row['id']==$cid) {
					$existblocks = array();
					buildexistblocks(unserialize($row['itemorder']),'0');
					$destUIver = $row['UIver'];
				}
			}
			if ($items===false) {
				echo _('Error with course to copy');
				exit;
			}

			$ids = array();
			$types = array();
			$names = array();
			$sums = array();
			$parents = array();
			require_once "../includes/loaditemshowdata.php";
			$itemshowdata = loadItemShowData($items,false,true,false,false,false,true);
			getsubinfo($items,'0','',false,' ');

			$i=0;
			$page_blockSelect = array('val'=>[], 'label'=>[]);

			foreach ($existblocks as $k=>$name) {
				$page_blockSelect['val'][$i] = $k;
				$page_blockSelect['label'][$i] = $name;
				$i++;
			}

		} else { //DATA MANIPULATION FOR DEFAULT LOAD
			//contained in coursecopylist.php
		}
	} else {
        $overwriteBody = 1;
        $body = 'Unable to copy this course';
    }
}

/******* begin html output ********/

if (!isset($_GET['loadothers']) && !isset($_GET['loadothergroup'])) {
$placeinhead = '<script src="'.$staticroot.'/javascript/copyitemslist.js?v=121926" type="text/javascript"></script>';
$placeinhead .= '<script src="'.$staticroot.'/javascript/accessibletree.js?v=121926"></script>';
$placeinhead .= '<link rel="stylesheet" href="'.$staticroot.'/javascript/accessibletree.css?v=121926" type="text/css" />';

require_once "../header.php";
}
if ($overwriteBody==1) {
	echo $body;
} else {
?>

	<div class=breadcrumb><?php echo $curBreadcrumb ?></div>
	<div id="headercopyitems" class="pagetitle"><h1>Copy Course Items</h1></div>

<?php
	if (isset($_GET['action']) && $_GET['action']=='selectcalitems' && $ctc > 0) {
//DISPLAY BLOCK FOR selecting calendar items to copy
?>
	<form id="qform" method=post action="copyitems.php?cid=<?php echo $cid ?>&action=copycalitems">
	<input type=hidden name=ekey id=ekey value="<?php echo Sanitize::encodeStringForDisplay($_POST['ekey'] ?? ''); ?>">
	<input type=hidden name=ctc id=ctc value="<?php echo Sanitize::encodeStringForDisplay($ctc); ?>">
	<h2>Select Calendar Items to Copy</h2>
	Check: <button type="button" class="linkbutton" onclick="return chkAllNone('qform','checked[]',true)">All</button> <button type="button" class="linkbutton" onclick="return chkAllNone('qform','checked[]',false)">None</button>

	<table cellpadding=5 class=gb>
    <caption class="sr-only">Calendar Items</caption>
		<thead>
		<tr><th></th><th>Date</th><th>Tag</th><th>Text</th></tr>
		</thead>
		<tbody>
<?php
		$alt=0;
		for ($i = 0 ; $i<(count($calitems)); $i++) {
			if ($alt==0) {echo "		<tr class=even>"; $alt=1;} else {echo "		<tr class=odd>"; $alt=0;}
?>
			<td>
			<input type=checkbox name='checked[]' id="cb<?php echo $i;?>" value='<?php echo Sanitize::encodeStringForDisplay($calitems[$i][0]); ?>' checked="checked"/>
			</td>
			<td class="nowrap"><?php echo tzdate("m/d/Y",$calitems[$i][1]); ?></td>
			<td><?php echo Sanitize::encodeStringForDisplay($calitems[$i][2]); ?></td>
			<td><label for="cb<?php echo $i;?>"><?php echo Sanitize::encodeStringForDisplay($calitems[$i][3]); ?><label></td>
		</tr>
<?php
		}
?>
		</tbody>
	</table>
	<p><label><input type="checkbox" name="clearexisting" value="1" /> Remove all existing calendar items?</label></p>
	<p><input type=submit class="primary" value="Copy Calendar Items"></p>
	</form>

<?php

	} else if (isset($_GET['action']) && $_GET['action']=="select" && $ctc > 0) {

//DISPLAY BLOCK FOR SECOND STEP - selecting course item

// if source is using assess2 and dest is not, exclude assessments
$excludeAssess = ($sourceUIver > $destUIver);

?>
	<script type="text/javascript">

	function chkgrp(frm, arr, mark) {
	  var els = frm.getElementsByTagName("input");
	  for (var i = 0; i < els.length; i++) {
		  var el = els[i];
		  if (el.type=='checkbox' && (el.id.indexOf(arr+'.')==0 || el.id.indexOf(arr+'-')==0 || el.id==arr)) {
	     	       el.checked = mark;
		  }
	  }
	}
	</script>
	<p>Copying course: <b><?php echo Sanitize::encodeStringForDisplay($ctcname);?></b></p>

<?php
	if ($excludeAssess) {
		echo '<p class=noticetext>'._('The course you selected is using a newer version of assessments than your course. It is not possible to convert assessment back to an older format, sorry, so assessments will not be included in the list below.').'</p>';
	}
?>
	<form id="qform" method=post action="copyitems.php?cid=<?php echo $cid ?>&action=copy" onsubmit="return copyitemsonsubmit();">
	<input type=hidden name=ekey id=ekey value="<?php echo Sanitize::encodeStringForDisplay($_POST['ekey'] ?? ''); ?>">
	<input type=hidden name=ctc id=ctc value="<?php echo Sanitize::encodeStringForDisplay($ctc); ?>">
	<p>What to copy:
	<?php
		if (empty($_POST['ekey'])) { echo ' <a class="small" target="_blank" href="course.php?cid='.Sanitize::onlyInt($ctc).'">'._('Preview source course').'</a>';}
	?>
	<br/>
	<?php
	if (!$excludeAssess) {
		echo '<input type=radio name=whattocopy value="all" id=whattocopy1 onchange="updatetocopy(this)"> <label for=whattocopy1>'._('Copy whole course').'</label><br/>';
	}
	echo '<input type=radio name=whattocopy value="select" id=whattocopy2 onchange="updatetocopy(this)"'.($excludeAssess?' checked':'').'> <label for=whattocopy2>'._('Select items to copy').'</label></p>';
	?>
	<div id="allitemsnote" style="display:none;">
	<p class="noticetext"><?php echo _('You are about to copy ALL items in this course.'); ?></p>
	<p><?php echo _("In most cases, you'll want to leave the options below set to their default	values"); ?> </p>
	</div>
	<div id="selectitemstocopy" <?php echo $excludeAssess?'':'style="display:none"';?>>
	

	<p><?php echo _('Check'); ?>: <button type="button" class="linkbutton" onclick="return chkAllNone('qform','checked[]',true)"><?php echo _('All'); ?></button> <button type="button" class="linkbutton" onclick="return chkAllNone('qform','checked[]',false)"><?php echo _('None'); ?></button></p>

	<table cellpadding=5 class=gb>
    <caption class="sr-only">Course Items</caption>
		<thead>
		<?php
			echo '<tr><th></th><th>'._('Title').'</th><th>'._('Summary').'</th></tr>';
		?>

		</thead>
		<tbody>
<?php
		$alt=0;

		for ($i = 0 ; $i<(count($ids)); $i++) {
			if ($excludeAssess && $types[$i]=='Assessment') {
				continue;
			}
			if ($alt==0) {echo "		<tr class=even>"; $alt=1;} else {echo "		<tr class=odd>"; $alt=0;}
			echo '<td>';
			if (strpos($types[$i],'Block')!==false) {
				$thisid = $ids[$i];
				echo "<input type=checkbox name='checked[]' value='{$ids[$i]}' id='{$ids[$i]}' ";
				echo "onClick=\"chkgrp(this.form, '{$ids[$i]}', this.checked);\" ";
				echo '/>';
			} else {
				$thisid = "{$parents[$i]}.{$ids[$i]}";
				echo "<input type=checkbox name='checked[]' value='{$ids[$i]}' id='{$parents[$i]}.{$ids[$i]}' ";
				echo '/>';
			}
?>
			</td>

		<?php
			$tdpad = 16*strlen($prespace[$i]);

			echo '<td style="padding-left:'.$tdpad.'px"><img width=16 alt="'.$types[$i].'" title="'.$types[$i].'" src="'.$staticroot.'/img/';
			switch ($types[$i]) {
				case 'Calendar': echo $CFG['CPS']['miniicons']['calendar']; break;
				case 'InlineText': echo $CFG['CPS']['miniicons']['inline']; break;
				case 'LinkedText': echo $CFG['CPS']['miniicons']['linked']; break;
				case 'Forum': echo $CFG['CPS']['miniicons']['forum']; break;
				case 'Wiki': echo $CFG['CPS']['miniicons']['wiki']; break;
				case 'Block': echo $CFG['CPS']['miniicons']['folder']; break;
				case 'Assessment': echo $CFG['CPS']['miniicons']['assess']; break;
				case 'Drill': echo $CFG['CPS']['miniicons']['drill']; break;
			}
			echo '" class="floatleft"/><div style="margin-left:21px"><label for="'.$thisid.'">'.$names[$i].'</label></div></td>';

		?>
			<td><?php echo $sums[$i] ?></td>
		</tr>
<?php
		}
?>

		</tbody>
	</table>
</div>
	<p> </p>
<div id="copyoptions" style="display:none;">
	<fieldset><legend><?php echo _('Options'); ?></legend>
	<ul class="checklist">
		<li class="allon">
			<label>
				<input type=checkbox name="copycourseopt"  value="1"/>
				<?php echo _('Copy course settings?'); ?>
			</label>
		</li>
		<li class="allon">
			<label>
				<input type=checkbox name="copygbsetup" value="1"/>
				<?php echo sprintf(_('Copy gradebook scheme and categories %s (%s will overwrite current scheme %s)?'),'<br/>','<span class=noticetext>','</span>'); ?>
			</label>
		</li>
		<li>
			<label>
				<input type="checkbox" name="copyhidden" value="1"/>
				<?php echo _('Set all copied items as hidden to students?'); ?>			
			</label>
		</li>
		<li>
			<label>
				<input type=checkbox name="copyoffline"  value="1"/>
				<?php echo _('Copy offline grade items?'); ?>
			</label>
		</li>
		<li>
			<label>
				<input type=checkbox name="removewithdrawn"  value="1" checked="checked"/>
				<?php echo _('Remove any withdrawn questions from assessments?'); ?>
			</label>
		</li>
		<li>
			<label>
				<input type=checkbox name="usereplaceby"  value="1" checked="checked"/>
				<?php echo _('Use any suggested replacements for old questions?'); ?>
			</label>
		</li>
		<li>
			<label>
				<input type=checkbox name="copyrubrics" value="1" checked="checked"/>
				<?php echo _('Copy rubrics?'); ?>
			</label>
		</li>
		<li class="allon">
			<label>
				<input type=checkbox name="copyoutcomes"  value="1" />
				<?php echo _('Copy outcomes?'); ?>
			</label>
		</li>
		<li>
			<label>
				<input type=checkbox name="selectcalitems"  value="1"/>
				<?php echo _('Select calendar items to copy?'); ?>
			</label>
		</li>
		<li>
			<label>
				<input type=checkbox name="copystickyposts"  value="1" checked="checked"/>
				<?php echo _('Copy "display at top" instructor forum posts?'); ?>
			</label>
		</li>
		<li class="selectonly">
			<label>
				<?php echo _('Append text to titles?'); ?>
				<input type="text" name="append">
			</label>
		</li>
		<li class="selectonly">
			<label for=addto>
				<?php echo _('Add to block:'); ?>
			</label>
			<?php
writeHtmlSelect ("addto",$page_blockSelect['val'],$page_blockSelect['label'],$selectedVal=null,$defaultLabel=_("Main Course Page"),$defaultVal="none",$actions=null);
?>
		</li>
		<li class="selectonly">
			<label for=addwhere>
				<?php echo _('Add where in block:'); ?>
			</label>
			<select id=addwhere name=addwhere>
				<option value="top"><?php echo _('Top of block');?></option>
				<option value="end" selected><?php echo _('End of block');?></option>
			</select>
		</li>

<?php
	if ($myrights==100 || ($myspecialrights&32)==32 || ($myspecialrights&64)==64) {
		echo '<li><label><input type=checkbox name=copystudata value=1> ',_('Also copy students and assessment attempt data?'),'</label><br/>';
		echo '<span class=noticetext>',_('NOT recommended unless you know what you are doing.'),'</span>';
		echo '</li>';
	}
	?>
	</ul>
	</fieldset>
	</div>
<?php
	if ($sourceUIver < $destUIver) {
		echo '<p class="noticetext">',_('Note: The course you are copying from is using	an older version of assessments. They will be auto-converted to the current	version, but you should review the settings after they are copied.'),'</p>';
	}
?>
	<p><input type=submit class="primary" value="Copy Items"></p>
	</form>
<?php
	} else { //DEFAULT DISPLAY BLOCK
?>
	<h2><?php echo _('Select a course to copy items from'); ?></h2>

	<form method=post action="copyitems.php?cid=<?php echo $cid ?>&action=select">
<?php
	if (isset($CFG['coursebrowser'])) {
		//use the course browser
		echo '<p>';
		if (isset($CFG['coursebrowsermsg'])) {
			echo $CFG['coursebrowsermsg'];
		} else {
			echo _('Copy from a template or promoted course');
		}
		echo ' <button type="button" onclick="showCourseBrowser()">'._('Browse Courses').'</button>';
		echo '<span id="coursebrowserout" style="display:none"><br/>';
		echo '<input type=radio name=ctc value=0 id=coursebrowserctc /> ';
		echo '<span id=templatename></span>';
		echo '</span>';
		echo '</p>';
		echo '<p>'._('Or, select from the course list below').'</p>';
	} else {
		echo '<p>'._('Course List').'</p>';
	}
	//this displays the actual course list
	require_once "../includes/coursecopylist.php";

	writeEkeyField()
?>
		<input type=submit class="primary" value=<?php echo '"'._('Select Course Items').'"'; ?>>
		<p>&nbsp;</p>
	</form>

<?php
	}
}
require_once "../footer.php";

?>
