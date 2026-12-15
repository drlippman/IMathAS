<?php
require_once "../init.php";


if (!isset($teacherid)) {
	echo "Must be a teacher to access this page";
	exit;
}

if (isset($_POST['mergefrom']) && is_array($_POST['mergefrom'])) {
    require_once "../header.php";
	$seta = array();
	foreach ($_POST['mergefrom'] as $aid=>$n) {
		if (trim($n)!='') {
			if (!is_numeric($n) || intval($n) < 1) {
				echo "Invalid numbering. Make sure numbers are sequential starting at 1 with no duplicates.";
				require_once "../footer.php";
				exit;
			}
			$seta[intval($n) - 1] = $aid;
		}
	}
	for ($i=0;$i<count($seta);$i++) {
		if (!isset($seta[$i])) {
			echo "Invalid numbering. Make sure numbers are sequential starting at 1 with no duplicates.";
			exit;
		}
	}
	$fieldstocopy = 'name,summary,intro,startdate,enddate,reviewdate,date_by_lti,LPcutoff,';
	$fieldstocopy .= 'timelimit,minscore,displaymethod,defpoints,defattempts,deffeedback,';
	$fieldstocopy .= 'defpenalty,itemorder,shuffle,gbcategory,password,cntingb,showcat,showhints,showtips,';
	$fieldstocopy .= 'allowlate,exceptionpenalty,exceptionpenaltyinterval,earlybonus,noprint,avail,groupmax,isgroup,groupsetid,endmsg,';
	$fieldstocopy .= 'deffeedbacktext,eqnhelper,caltag,calrtag,tutoredit,posttoforum,msgtoinstr,';
	$fieldstocopy .= 'istutorial,viddata,reqscorejson,reqscoretype,ancestors,defoutcome,';
	$fieldstocopy .= 'posttoforum,ptsposs,extrefs,submitby,showscores,showans,viewingb,scoresingb,';
	$fieldstocopy .= 'ansingb,defregens,defregenpenalty,ver,keepscore,overtime_grace,overtime_penalty,showwork,autoexcuse';
	$stm = $DBH->prepare("SELECT $fieldstocopy FROM imas_assessments WHERE id=:id AND courseid=:cid");
	$stm->execute(array(':id'=>$seta[0], ':cid'=>$cid));
	$row = $stm->fetch(PDO::FETCH_ASSOC);
	if ($row === false) {
		echo 'Invalid id';
		exit;
	}
	$defpoints = $row['defpoints'];
	$row['name'] .= ' - merge result';
	$row['courseid'] = $cid;
    if ($row['date_by_lti']>1) {
        $row['date_by_lti'] = 1;
    }
	$fieldlist = implode(',', array_map('Sanitize::simpleString',array_keys($row)));
	$placeholders = Sanitize::generateQueryPlaceholders($row);
	$stm = $DBH->prepare("INSERT INTO imas_assessments ($fieldlist) VALUES ($placeholders)");
	$stm->execute(array_values($row));
	$newaid = $DBH->lastInsertId();

	$intro = '';
    $alltexts = [];
	$newaitems = array();
	$qcnt = 0;

	for ($i=0;$i<count($seta);$i++) {
		$stm = $DBH->prepare("SELECT itemorder,intro,name,defpoints FROM imas_assessments WHERE id=:id AND courseid=:cid");
		$stm->execute(array(':id'=>$seta[$i], ':cid'=>$cid));
		list($itemorder, $curintro, $thisname, $thisdefpoints) = $stm->fetch(PDO::FETCH_NUM) ?: [null,null,null,null];
		if (empty($itemorder)) {
			continue;
		}
		$thisintroraw = $curintro;
        $thistexts = [];

		if (($introjson=json_decode($thisintroraw,true))!==null) { //is json intro
			$thistexts = array_slice($introjson, 1);
            foreach ($thistexts as $k=>$v) {
                if (isset($v['displayBefore'])) {
                    $thistexts[$k]['displayBefore'] += $qcnt;
                    $thistexts[$k]['displayUntil'] += $qcnt;
                    $alltexts[] = $thistexts[$k];
                }
            }
            if ($i==0) {
                $intro = $introjson[0];
            }
		} else {
            if ($i==0) {
                $intro = $thisintroraw;
            }
        }

		$thisqcnt = 0;
		if (trim($itemorder)!='') {
			$aitems = explode(',', $itemorder);
			foreach ($aitems as $k=>$aitem) {
				if (strpos($aitem,'~')===FALSE) {
					$stm = $DBH->prepare("SELECT questionsetid,points,attempts,penalty,category,regen,showans,showhints,rubric,fixedseeds,showwork,extracredit FROM imas_questions WHERE id=:id");
					$stm->execute(array(':id'=>$aitem));
					$row = $stm->fetch(PDO::FETCH_ASSOC);
                    if ($row['points'] == 9999 && $thisdefpoints !== $defpoints) {
                        $row['points'] = $thisdefpoints;
                    }
					$query = "INSERT INTO imas_questions (assessmentid,questionsetid,points,attempts,penalty,category,
                        regen,showans,showhints,rubric,fixedseeds,showwork,extracredit) ";
					$query .= "VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?)";
					$stm = $DBH->prepare($query);
					$stm->execute(array($newaid, $row['questionsetid'], $row['points'],
						$row['attempts'], $row['penalty'], $row['category'], $row['regen'],
                        $row['showans'], $row['showhints'], $row['rubric'], $row['fixedseeds'], $row['showwork'], $row['extracredit']));
					$newid = $DBH->lastInsertId();
					$newaitems[] = $newid;
					$thisqcnt++;
				} else {
					$sub = explode('~',$aitem);
					$newsub = array();
					if (strpos($sub[0],'|')!==false) { //true except for bwards compat
						$newsub[] = array_shift($sub);
						$pt = explode('|',$newsub[0]);
						$thisqcnt += $pt[0];
					}
					foreach ($sub as $subi) {
                        $stm = $DBH->prepare("SELECT questionsetid,points,attempts,penalty,category,regen,showans,showhints,rubric,fixedseeds,showwork,extracredit FROM imas_questions WHERE id=:id");
						$stm->execute(array(':id'=>$subi));
						$row = $stm->fetch(PDO::FETCH_ASSOC);
                        if ($row['points'] == 9999 && $thisdefpoints !== $defpoints) {
                            $row['points'] = $thisdefpoints;
                        }
                        $query = "INSERT INTO imas_questions (assessmentid,questionsetid,points,attempts,penalty,category,
                            regen,showans,showhints,rubric,fixedseeds,showwork,extracredit) ";
					    $query .= "VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?)";
						$stm = $DBH->prepare($query);
                        $stm->execute(array($newaid, $row['questionsetid'], $row['points'],
						    $row['attempts'], $row['penalty'], $row['category'], $row['regen'],
                            $row['showans'], $row['showhints'], $row['rubric'], $row['fixedseeds'], $row['showwork'], $row['extracredit']));
						$newid = $DBH->lastInsertId();
						$newsub[] = $newid;
					}
					$newaitems[] = implode('~',$newsub);
				}
			}
		}
		
		$qcnt += $thisqcnt;
	}
	
    if (count($alltexts) > 0) {
        array_unshift($alltexts, $intro);
        $intro = json_encode($alltexts, JSON_INVALID_UTF8_IGNORE);
    }
	$newitemorder = implode(',',$newaitems);
	$stm = $DBH->prepare("UPDATE imas_assessments SET itemorder=:itemorder,intro=:intro WHERE id=:id");
	$stm->execute(array(':itemorder'=>$newitemorder, ':intro'=>$intro, ':id'=>$newaid));

	//update points poss
	require_once "../includes/updateptsposs.php";
	updatePointsPossible($newaid, $newitemorder, $defpoints);
	$query = "INSERT INTO imas_items (courseid,itemtype,typeid) ";
	$query .= "VALUES (:courseid, 'Assessment', :typeid)";
	$stm = $DBH->prepare($query);
	$stm->execute(array(':courseid'=>$cid, ':typeid'=>$newaid));
	$newitemid = $DBH->lastInsertId();
	$stm = $DBH->prepare("SELECT blockcnt,itemorder FROM imas_courses WHERE id=:id");
	$stm->execute(array(':id'=>$cid));
	list($blockcnt, $itemorder) = $stm->fetch(PDO::FETCH_NUM);
	$items = unserialize($itemorder);
	$items[] = $newitemid;
	$itemorder = serialize($items);
	$stm = $DBH->prepare("UPDATE imas_courses SET itemorder=:itemorder,blockcnt=:blockcnt WHERE id=:id");
	$stm->execute(array(':itemorder'=>$itemorder, ':blockcnt'=>$blockcnt, ':id'=>$cid));
	$pagetitle = "Merge Assessments";

	$curBreadcrumb = "$breadcrumbbase <a href=\"course.php?cid=$cid\">".Sanitize::encodeStringForDisplay($coursename)."</a> &gt; Merge Assessments";

	echo '<div class=breadcrumb>'.$curBreadcrumb.'</div>';
	echo '<div class="pagetitle"><h1>Merge Assessments</h1></div>';
	echo '<p>Merge complete</p>';
	require_once "../footer.php";
	exit;

} else {
	$stm = $DBH->prepare("SELECT itemorder FROM imas_courses WHERE id=:id");
	$stm->execute(array(':id'=>$cid));
	$itemorder = unserialize($stm->fetchColumn(0));
	$itemsimporder = array();
	function flattenitems($items,&$addto) {
		global $itemsimporder;
		foreach ($items as $item) {
			if (is_array($item)) {
                if (!empty($item['items'])) {
				    flattenitems($item['items'],$addto);
                }
			} else {
				$addto[] = $item;
			}
		}
	}
	flattenitems($itemorder,$itemsimporder);

	$itemsassoc = array();
	$stm = $DBH->prepare("SELECT id,typeid FROM imas_items WHERE courseid=:courseid AND itemtype='Assessment'");
	$stm->execute(array(':courseid'=>$cid));
	while ($row = $stm->fetch(PDO::FETCH_NUM)) {
		$itemsassoc[$row[0]] = $row[1];
	}
	$stm = $DBH->prepare("SELECT id,name FROM imas_assessments WHERE courseid=:courseid ORDER BY name");
	$stm->execute(array(':courseid'=>$cid));
	$assess = array();
	while ($row = $stm->fetch(PDO::FETCH_NUM)) {
		$assess[$row[0]] = $row[1];
	}

	$pagetitle = "Merge Assessments";
	$curBreadcrumb = "$breadcrumbbase <a href=\"course.php?cid=$cid\">".Sanitize::encodeStringForDisplay($coursename)."</a> &gt; Merge Assessments";

	require_once "../header.php";
	echo '<div class=breadcrumb>'.$curBreadcrumb.'</div>';
	echo '<div class="pagetitle"><h1>Merge Assessments</h1></div>';

	echo '<form method="post" action="mergeassess2.php?cid='.$cid.'">';
	echo '<p><b>'._('Number the assessments you want to merge into a new assessment, in the order you want them added (1,2,etc.)').'</b>. ';  
	echo _('Note that assessment settings and summary will be taken from the first assessment.').'</p>';
	echo '<ul class=nomark>';
	foreach ($itemsimporder as $item) {
		if (!isset($itemsassoc[$item])) { continue; }
		$id = $itemsassoc[$item];
		echo "<li><label><input type=\"text\" size=\"2\" name=\"mergefrom[" . Sanitize::onlyInt($id) . "]\" />" . Sanitize::encodeStringForDisplay($assess[$id]) . "</label></li>";
	}
	echo '</ul>';
	echo '<input type="hidden" name="mergetype" value="0"/>';

	echo '<button type="submit" class="primary">'._('Go').'</button>';
	echo '</form>';
	require_once "../footer.php";
}
