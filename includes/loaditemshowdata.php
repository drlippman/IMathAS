<?php

require_once __DIR__ . '/sectiondates.php';

//the loadItemShowData function loads item data based on a course itemarray

/***
* used by loadItemShowData to determine imas_items to pull data for
*
*   	$items:  	array from imas_course.itemorder or from subblock
*	$inpublic:	Are we in a public block?
*	$viewall:	Is this a teacher/tutor able to see all items?
*	$tolookup:	Array to store imas_items.id's in
*	$onlyopen:	Only include items in expanded blocks? 1: only open,
*   0: include non-open, -1: include non-open but exclude treereder contents
*	$ispublic:	Are we loading this from public.php?
***/

function getitemstolookup($items,$inpublic,$viewall,&$tolookup,$onlyopen,$ispublic) {
	 require_once __DIR__ . '/publicaccess.php';
	 global $studentinfo,$openblocks,$firstload;
	 $now = time();
	 foreach ($items as $item) {
		 if (is_array($item)) { //only add content from open blocks
            if (empty($item['items'])) { continue; } // skip empty blocks
            if (!isset($item['avail'])) { //backwards compat
				$item['avail'] = 1;
			}
			 // $inpublic is the effective public level (0, 1, 2); see includes/publicaccess.php
			 $newpublic = $inpublic;
			 if ($ispublic) {
			 	 $newpublic = publicNextLevel($inpublic, $item['public'] ?? 0);
			 	 if ($newpublic == 0) {
			 	 	 continue;
			 	 }
			 }
			 if (!$viewall && !empty($studentinfo) && isset($item['grouplimit']) && count($item['grouplimit'])>0) {
                 if (!in_array(strtolower('s-' . $studentinfo['section']), array_map('strtolower', $item['grouplimit']))) {
					 continue;
				 }
			 }
			 if (($item['avail']==2 || ($item['avail']==1 && $item['startdate']<$now && $item['enddate']>$now)) ||
				($viewall || ($item['SH'][0]=='S' && $item['avail']>0))) {
					if ($onlyopen==1) {
						if (!empty($item['id']) && in_array($item['id'],$openblocks)) { $isopen=true;} else {$isopen=false;}
						if ($firstload && (strlen($item['SH'])==1 || $item['SH'][1]=='O')) {$isopen=true;}
					}
					if ($onlyopen==0 || 
                        ($onlyopen==-1 && (strlen($item['SH'])==1 || $item['SH'][1]!='T')) || 
                        ($onlyopen==1 && $isopen && 
                            (strlen($item['SH'])==1 || ($item['SH'][1]!='T' && $item['SH'][1]!='F'))
                        )
                    ) {
						getitemstolookup($item['items'],$newpublic,$viewall,$tolookup,$onlyopen,$ispublic);
					}
			 }
		} else {
			$tolookup[] = $item;
			if ($ispublic && $inpublic == 2) {
				// remember items where assessments may be offered (anonymous practice)
				$GLOBALS['publicLevel2Items'][$item] = true;
			}
		}
	}
}

/***
* Loads data for items
*
*	Returns:	array(imas_items.id => associative array of item data)
*
*   	$items:  	array from imas_course.itemorder or from subblock
*	$onlyopen:	Only include items in expanded blocks?  1: only open,
*   0: include non-open, -1: include non-open but exclude treereder contents
*	$viewall:	Is this a teacher/tutor able to see all items?
*	$inpublic:	Are we in a public block?
*	$ispublic:	Are we loading this from public.php?
* 	$limittype: 	Limit item type loaded
*	$limited:	True to only return ids and names/summaries
***/
function loadItemShowData($items,$onlyopen,$viewall,$inpublic=false,$ispublic=false,$limittype=false,$limited=false) {
	global $DBH,$userid,$reqScoreData,$cid;
	// section dates overlay for students, and for section-limited tutors
	$sectionMap = array('A'=>array(),'F'=>array());
	$dateSection = currentDateSection();
	if ($dateSection !== '' && !$ispublic && !$limited && !empty($cid)) {
		$sectionMap = loadSectionDates($cid, $dateSection);
	}
	$itemshowdata = array();
	if ($onlyopen===true) {$onlyopen = 1;} else if ($onlyopen===false) {$onlyopen = 0;}
	$itemstolookup = array();
	getitemstolookup($items,$inpublic,$viewall,$itemstolookup,$onlyopen,$ispublic);
	$typelookups = array();
	if (count($itemstolookup)>0) {
		$placeholders = Sanitize::generateQueryPlaceholders($itemstolookup);
		$query = "SELECT itemtype,typeid,id FROM imas_items WHERE id IN ($placeholders)";
		if ($limittype!==false) {
			$query .= " AND itemtype=?";
			$stm = $DBH->prepare($query);
			$stm->execute(array_merge($itemstolookup, array($limittype)));
		} else {
			$stm = $DBH->prepare($query);
			$stm->execute($itemstolookup);
		}

		while ($line = $stm->fetch(PDO::FETCH_ASSOC)) {
			if (!isset($typelookups[$line['itemtype']])) {$typelookups[$line['itemtype']] = array();}
			if ($line['itemtype']=='Calendar') {
				$itemshowdata[$line['id']] = $line;
			} else {
				$typelookups[$line['itemtype']][$line['typeid']] = $line['id'];  //store so we can map typeid back to item id below
			}
		}
	}
	$assessPreReqsToLookup = array();
	if (isset($typelookups['Assessment']) && $ispublic) {
		// public view: only assessments in level 2 public blocks that can be taken
		// anonymously (no password, available, current version)
		$pubtypeids = array();
		foreach ($typelookups['Assessment'] as $typeid=>$itemid) {
			if (!empty($GLOBALS['publicLevel2Items'][$itemid])) {
				$pubtypeids[] = $typeid;
			}
		}
		if (count($pubtypeids) > 0) {
			$placeholders = Sanitize::generateQueryPlaceholders($pubtypeids);
			$stm = $DBH->prepare("SELECT id,name,summary,ver FROM imas_assessments WHERE id IN ($placeholders) 
				AND ver>1 AND (avail=2 OR (avail=1 AND startdate<=? AND enddate>?) OR (avail=1 AND reviewdate=2000000000)) AND password=''");
			$stm->execute(array_merge($pubtypeids, array(time(), time())));
			while ($line = $stm->fetch(PDO::FETCH_ASSOC)) {
				$line['itemtype'] = 'Assessment';
				$itemshowdata[$typelookups['Assessment'][$line['id']]] = $line;
			}
		}
	} else if (isset($typelookups['Assessment']) && !$ispublic) {
		$placeholders = Sanitize::generateQueryPlaceholders($typelookups['Assessment']);
		if ($limited) {
			$tosel = 'id,name,summary,ver';
		} else {
			$tosel = 'id,name,summary,startdate,enddate,reviewdate,LPcutoff,deffeedback,reqscoretype,reqscorejson,avail,allowlate,timelimit,ptsposs,date_by_lti,scoresingb,ver';
		}
		$stm = $DBH->prepare("SELECT $tosel FROM imas_assessments WHERE id IN ($placeholders)");
		$stm->execute(array_keys($typelookups['Assessment']));
		$oldAssesses = array();
		$newAssesses = array();
		while ($line = $stm->fetch(PDO::FETCH_ASSOC)) {
			$line['itemtype'] = 'Assessment';
			$line = applySectionAssess($line, $sectionMap);
			$itemshowdata[$typelookups['Assessment'][$line['id']]] = $line;
			
			if (!$limited && $line['reqscorejson'] !== '') {
				array_push($assessPreReqsToLookup, ...extractReqScoreAids(json_decode($line['reqscorejson'], true)));
			}
			if ($line['ver'] > 1) {
				$newAssesses[] = $line['id'];
			} else {
				$oldAssesses[] = $line['id'];
			}
		}
		if (!$limited && !$viewall) {
			if (count($oldAssesses) > 0) {
				$ph2 = Sanitize::generateQueryPlaceholders($oldAssesses);
				$stm = $DBH->prepare("SELECT assessmentid,bestscores FROM imas_assessment_sessions WHERE assessmentid IN ($ph2) AND userid=?");
				$stm->execute(array_merge($oldAssesses, array($userid)));
				while ($line = $stm->fetch(PDO::FETCH_ASSOC)) {
					$scores = explode(';', $line['bestscores']);
					if (preg_match('/(^|,|~)\.?\d/', $scores[0])) {
						//ptsstatus: 1: some questions unattempted, 2: all questions attempted
						$itemshowdata[$typelookups['Assessment'][$line['assessmentid']]]['ptsstatus'] = (strpos($scores[0],"-1")===false)?2:1;
						$itemshowdata[$typelookups['Assessment'][$line['assessmentid']]]['ptsearned'] = getpts($scores[0]);
					}
				}
			}
			if (count($newAssesses) > 0) {
				$ph2 = Sanitize::generateQueryPlaceholders($newAssesses);
				$stm = $DBH->prepare("SELECT assessmentid,score,status,status2,lastchange FROM imas_assessment_records WHERE assessmentid IN ($ph2) AND userid=?");
				$stm->execute(array_merge($newAssesses, array($userid)));
				while ($line = $stm->fetch(PDO::FETCH_ASSOC)) {
					if (($line['status']&3)==0 && $line['lastchange']==0) {
						continue; // probably have only done practice
					}
					$itemshowdata[$typelookups['Assessment'][$line['assessmentid']]]['ptsstatus'] = (($line['status']&3)>0)?1:2;
					$itemshowdata[$typelookups['Assessment'][$line['assessmentid']]]['ptsearned'] = $line['score'];
					$itemshowdata[$typelookups['Assessment'][$line['assessmentid']]]['outofattempts'] = (($line['status']&32)==32);
					$itemshowdata[$typelookups['Assessment'][$line['assessmentid']]]['manualreleased'] = (($line['status2']&1)==1);
				}
			}
		}
	}
	if (count($assessPreReqsToLookup)>0 && !$limited) {
		// see which ones we already have data for
		foreach ($assessPreReqsToLookup as $lookupaid) {
			if (!isset($reqScoreData[$lookupaid]) && 
				isset($typelookups['Assessment'][$lookupaid]) &&
                isset($itemshowdata[$typelookups['Assessment'][$lookupaid]]) &&
				isset($itemshowdata[$typelookups['Assessment'][$lookupaid]]['ptsposs'])
			) {
				$reqScoreData[$lookupaid] = [
					'id'=>$lookupaid,
					'name'=>$itemshowdata[$typelookups['Assessment'][$lookupaid]]['name'],
					'ptsposs'=>$itemshowdata[$typelookups['Assessment'][$lookupaid]]['ptsposs'],
					'score'=>$itemshowdata[$typelookups['Assessment'][$lookupaid]]['ptsearned'] ?? null
				];
			}
		}
		// get any missing rest
		reqScoreGetData($assessPreReqsToLookup);
	}
	if (isset($typelookups['InlineText'])) {
		$placeholders = Sanitize::generateQueryPlaceholders($typelookups['InlineText']);
		if ($limited) {
			$tosel = 'id,title,text';
		} else {
			$tosel = 'id,title,text,startdate,enddate,fileorder,avail,isplaylist';
		}
		$stm = $DBH->prepare("SELECT $tosel FROM imas_inlinetext WHERE id IN ($placeholders)");
		$stm->execute(array_keys($typelookups['InlineText']));
		while ($line = $stm->fetch(PDO::FETCH_ASSOC)) {
			$line['itemtype'] = 'InlineText';
			$itemshowdata[$typelookups['InlineText'][$line['id']]] = $line;
		}
		if (!$limited) {
			// batch load file attachments, keyed by imas_instr_files.id
			$stm = $DBH->prepare("SELECT id,description,filename,itemid FROM imas_instr_files WHERE itemid IN ($placeholders)");
			$stm->execute(array_keys($typelookups['InlineText']));
			while ($row = $stm->fetch(PDO::FETCH_ASSOC)) {
				$showid = $typelookups['InlineText'][$row['itemid']];
				if (!isset($itemshowdata[$showid])) { continue; }
				$itemshowdata[$showid]['instrfiles'][$row['id']] = $row;
			}
		}
	}
	if (isset($typelookups['Drill']) && !$ispublic) {
		$placeholders = Sanitize::generateQueryPlaceholders($typelookups['Drill']);
		if ($limited) {
			$tosel = 'id,name,summary';
		} else {
			$tosel = 'id,name,summary,startdate,enddate,avail';
		}
		$stm = $DBH->prepare("SELECT $tosel FROM imas_drillassess WHERE id IN ($placeholders)");
		$stm->execute(array_keys($typelookups['Drill']));
		while ($line = $stm->fetch(PDO::FETCH_ASSOC)) {
			$line['itemtype'] = 'Drill';
			$itemshowdata[$typelookups['Drill'][$line['id']]] = $line;
		}
	}
	if (isset($typelookups['LinkedText'])) {
		$placeholders = Sanitize::generateQueryPlaceholders($typelookups['LinkedText']);
		if ($limited) {
			$tosel = 'id,title,summary';
		} else {
			$tosel = 'id,title,summary,text,startdate,enddate,avail,target,(SELECT ver FROM imas_linked_files WHERE imas_linked_files.id=imas_linkedtext.fileid) AS filever';
		}
		$stm = $DBH->prepare("SELECT $tosel FROM imas_linkedtext WHERE id IN ($placeholders)");
		$stm->execute(array_keys($typelookups['LinkedText']));
		while ($line = $stm->fetch(PDO::FETCH_ASSOC)) {
			$line['itemtype'] = 'LinkedText';
			$itemshowdata[$typelookups['LinkedText'][$line['id']]] = $line;
		}
	}
	if (isset($typelookups['Forum']) && !$ispublic) {
		$placeholders = Sanitize::generateQueryPlaceholders($typelookups['Forum']);
		if ($limited) {
			$tosel = 'id,name,description';
		} else {
			$tosel = 'id,name,description,startdate,enddate,groupsetid,avail,postby,replyby,allowlate';
		}
		$stm = $DBH->prepare("SELECT $tosel FROM imas_forums WHERE id IN ($placeholders)");
		$stm->execute(array_keys($typelookups['Forum']));
		while ($line = $stm->fetch(PDO::FETCH_ASSOC)) {
			$line['itemtype'] = 'Forum';
			$line = applySectionForum($line, $sectionMap);
			$itemshowdata[$typelookups['Forum'][$line['id']]] = $line;
		}
	}
	if (isset($typelookups['Wiki'])) {
		$placeholders = Sanitize::generateQueryPlaceholders($typelookups['Wiki']);
		if ($limited) {
			$tosel = 'id,name,description';
		} else {
			$tosel = 'id,name,description,startdate,enddate,editbydate,avail,settings,groupsetid';
		}
		$stm = $DBH->prepare("SELECT $tosel FROM imas_wikis WHERE id IN ($placeholders)");
		$stm->execute(array_keys($typelookups['Wiki']));
		while ($line = $stm->fetch(PDO::FETCH_ASSOC)) {
			$line['itemtype'] = 'Wiki';
			$itemshowdata[$typelookups['Wiki'][$line['id']]] = $line;
		}
	}

	return $itemshowdata;
}

function loadExcusals($cid, $userid) {
    global $DBH;
    $excusals = array();
    $query = 'SELECT type,typeid FROM imas_excused WHERE courseid=? AND userid=?';
    $stm = $DBH->prepare($query);
    $stm->execute(array($cid, $userid));
    while ($line = $stm->fetch(PDO::FETCH_ASSOC)) {
        $excusals[$line['type'].$line['typeid']] = 1;
    }
    return $excusals;
}

function loadExceptions($cid, $userid) {
	global $DBH, $courseenddate;

	$exceptions = array();
	$query = "SELECT items.id,ex.startdate,ex.enddate,ex.islatepass,ex.is_lti,ex.waivereqscore,ex.itemtype FROM ";
	$query .= "imas_exceptions AS ex,imas_items as items,imas_assessments as i_a WHERE ex.userid=:userid AND ";
	$query .= "ex.assessmentid=i_a.id AND ex.itemtype='A' AND (items.typeid=i_a.id AND items.itemtype='Assessment' AND items.courseid=:courseid) ";
	$query .= "UNION ALL SELECT items.id,ex.startdate,ex.enddate,ex.islatepass,ex.is_lti,ex.waivereqscore,ex.itemtype FROM ";
	$query .= "imas_exceptions AS ex,imas_items as items,imas_forums as i_f WHERE ex.userid=:userid2 AND ";
	$query .= "ex.assessmentid=i_f.id AND (ex.itemtype='F' OR ex.itemtype='R' OR ex.itemtype='P') AND (items.typeid=i_f.id AND items.itemtype='Forum' AND items.courseid=:courseid2) ";
	$stm = $DBH->prepare($query);
	$stm->execute(array(':userid'=>$userid, ':courseid'=>$cid, ':userid2'=>$userid, ':courseid2'=>$cid));
	while ($line = $stm->fetch(PDO::FETCH_ASSOC)) {
        if ($line['enddate'] > $courseenddate && $line['islatepass'] > 0) {
            $line['enddate'] = $courseenddate;
        }
		$exceptions[$line['id']] = $line;
	}
	return $exceptions;
}

function upsendexceptions(&$items) {
	   global $exceptions, $sectionExceptions;
	   $minsdate = 9999999999;
	   $maxedate = 0;
	   foreach ($items as $k=>$item) {
		   if (is_array($item)) {
              if (empty($item['items'])) { continue; }
			  $hasexc = upsendexceptions($items[$k]['items']);
			  if ($hasexc!=FALSE) {
				  if ($hasexc[0]<$items[$k]['startdate']) {
					  $items[$k]['startdate'] = $hasexc[0];
				  }
				  if ($hasexc[1]>$items[$k]['enddate']) {
					  $items[$k]['enddate'] = $hasexc[1];
				  }
				//return ($hasexc);
				if ($hasexc[0]<$minsdate) { $minsdate = $hasexc[0];}
				if ($hasexc[1]>$maxedate) { $maxedate = $hasexc[1];}
			  }
		   } else {
			   if (isset($exceptions[$item]) && $exceptions[$item]['itemtype']=='A') {
				  // return ($exceptions[$item]);
				   if ($exceptions[$item]['startdate']<$minsdate) { $minsdate = $exceptions[$item]['startdate'];}
				   if ($exceptions[$item]['enddate']>$maxedate) { $maxedate = $exceptions[$item]['enddate'];}
			   } else if (isset($exceptions[$item]) && ($exceptions[$item]['itemtype']=='F' || $exceptions[$item]['itemtype']=='P' || $exceptions[$item]['itemtype']=='R')) {
			   	   //extend due date if replyby or postby bigger than enddate
			   	   if ($exceptions[$item]['startdate']>$maxedate) { $maxedate = $exceptions[$item]['startdate'];}
			   	   if ($exceptions[$item]['enddate']>$maxedate) { $maxedate = $exceptions[$item]['enddate'];}
			   }
			   if (!empty($sectionExceptions[$item])) {
				   $se = $sectionExceptions[$item];
				   if ($se['itemtype']=='A') {
					   if ($se['startdate']!==null && $se['startdate']<$minsdate) { $minsdate = $se['startdate'];}
					   if ($se['enddate']!==null && $se['enddate']>$maxedate) { $maxedate = $se['enddate'];}
				   } else {
					   foreach (array('startdate','enddate','postby','replyby') as $f) {
						   if ($se[$f]!==null && $se[$f]<2000000000 && $se[$f]>$maxedate) { $maxedate = $se[$f];}
					   }
				   }
			   }
		   }
	   }
	   if ($minsdate<9999999999 || $maxedate>0) {
		   return (array($minsdate,$maxedate));
	   } else {
		   return false;
	   }
}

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

?>
