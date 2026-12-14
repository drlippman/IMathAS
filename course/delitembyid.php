<?php
require_once "../includes/filehandler.php";
require_once "../includes/TeacherAuditLog.php";
require_once "../includes/reqscorefuncs.php";

//Look to see if a hook file is defined, and include if it is
if (isset($CFG['hooks']['delete'])) {
	require_once $CFG['hooks']['delete'];
}

function delitembyid($itemid) {
	global $DBH, $cid;
	$stm = $DBH->prepare("SELECT itemtype,typeid FROM imas_items WHERE id=:id AND courseid=:courseid");
	$stm->execute(array(':id'=>$itemid, ':courseid'=>$cid));
	list($itemtype,$typeid) = $stm->fetch(PDO::FETCH_NUM) ?: [null,null];
	if (empty($itemtype)) {
		echo 'Invalid ID';
		exit;
	}
	$typeid = Sanitize::simpleString($typeid);

	if ($itemtype == "InlineText") {
		$stm = $DBH->prepare("SELECT title FROM imas_inlinetext WHERE id=:id");
    $stm->execute(array(':id'=>$typeid));
    $itemname = $stm->fetchColumn(0);

		TeacherAuditLog::addTracking(
      $cid,
      "Delete Item",
      $typeid,
      array(
        'item_type'=>$itemtype,
        'item_name'=>$itemname
      )
    );
		$stm = $DBH->prepare("DELETE FROM imas_inlinetext WHERE id=:id");
		$stm->execute(array(':id'=>$typeid));
		$stm = $DBH->prepare("SELECT filename FROM imas_instr_files WHERE itemid=:itemid");
		$stm->execute(array(':itemid'=>$typeid));
		//$uploaddir = rtrim(dirname(__FILE__), '/\\') .'/files/';
		$file_src = $DBH->prepare("SELECT COUNT(id) FROM imas_instr_files WHERE filename=:filename");
		while ($row = $stm->fetch(PDO::FETCH_NUM)) {
			if (substr($row[0],0,4)!='http' && strpos($row[0], $cid.'/') === 0) {
				$file_src->execute(array(':filename'=>$row[0]));
				if ($file_src->fetchColumn(0)==1) {
					//unlink($uploaddir . $row[0]);
					deletecoursefile($row[0]);
				}
			}
		}
		$stm = $DBH->prepare("DELETE FROM imas_instr_files WHERE itemid=:itemid");
		$stm->execute(array(':itemid'=>$typeid));


	} else if ($itemtype == "LinkedText") {
		$stm = $DBH->prepare("SELECT title,text,points,fileid FROM imas_linkedtext WHERE id=:id");
		$stm->execute(array(':id'=>$typeid));
		list($itemname,$text,$points,$fileid) = $stm->fetch(PDO::FETCH_NUM) ?: [null, '', 0, 0];
		TeacherAuditLog::addTracking(
			$cid,
			"Delete Item",
			$typeid,
			array(
				'item_type'=>$itemtype,
				'item_name'=>$itemname
			)
		);
		if ($fileid > 0) { // has file id - can use that approach
			$stm = $DBH->prepare("SELECT count(id) FROM imas_linkedtext WHERE fileid=?");
			$stm->execute(array($fileid));
			if ($stm->fetchColumn(0) == 1) { // only one use of this file
				$filename = substr($text,5);
				deletecoursefile($filename);
				$stm = $DBH->prepare("DELETE FROM imas_linked_files WHERE id=?");
				$stm->execute(array($fileid));
			}
		} else if (strpos($text, 'file:'.$cid.'/') === 0 && empty($CFG['GEN']['skip_old_linked_delete'])) { //delete file if not used
			$stm = $DBH->prepare("SELECT COUNT(id) FROM imas_linkedtext WHERE text=:text");
			$stm->execute(array(':text'=>$text));
			if ($stm->fetchColumn(0)==1) {
				//$uploaddir = rtrim(dirname(__FILE__), '/\\') .'/files/';
				$filename = substr($text,5);
				//unlink($uploaddir . $filename);
				deletecoursefile($filename);
			}
		}
		if ($points>0) {
			$stm = $DBH->prepare("DELETE FROM imas_grades WHERE gradetypeid=:gradetypeid AND gradetype='exttool'");
			$stm->execute(array(':gradetypeid'=>$typeid));
		}
		$stm = $DBH->prepare("DELETE FROM imas_linkedtext WHERE id=:id");
		$stm->execute(array(':id'=>$typeid));
	} else if ($itemtype == "Forum") {
		$stm = $DBH->prepare("SELECT name FROM imas_forums WHERE id=:id");
    $stm->execute(array(':id'=>$typeid));
    $itemname = $stm->fetchColumn(0);
		$stm = $DBH->prepare("SELECT userid, score FROM imas_grades WHERE gradetype='forum' AND gradetypeid=:forumid");
		$stm->execute(array(':forumid'=>$typeid));
		$grades = $stm->fetchAll(PDO::FETCH_KEY_PAIR);

		TeacherAuditLog::addTracking(
      $cid,
      "Delete Item",
      $typeid,
      array(
        'item_type'=>$itemtype,
        'item_name'=>$itemname,
				'grades'=>$grades
      )
    );

		$stm = $DBH->prepare("DELETE FROM imas_forums WHERE id=:id");
		$stm->execute(array(':id'=>$typeid));
		$stm = $DBH->prepare("SELECT id FROM imas_forum_posts WHERE forumid=:forumid AND files<>''");
		$stm->execute(array(':forumid'=>$typeid));
		while ($row = $stm->fetch(PDO::FETCH_NUM)) {
			deleteallpostfiles($row[0]);
		}
		$stm = $DBH->prepare("DELETE FROM imas_forum_subscriptions WHERE forumid=:forumid");
		$stm->execute(array(':forumid'=>$typeid));

		$stm = $DBH->prepare("DELETE FROM imas_section_exceptions WHERE itemtype='F' AND itemid=:forumid");
		$stm->execute(array(':forumid'=>$typeid));
		$stm = $DBH->prepare("DELETE FROM imas_exceptions WHERE assessmentid=:forumid AND (itemtype='F' OR itemtype='P' OR itemtype='R')");
		$stm->execute(array(':forumid'=>$typeid));


		//$query = "DELETE FROM imas_forum_views WHERE threadid IN (SELECT id FROM imas_forum_threads WHERE forumid='$typeid')";
		$query = "DELETE imas_forum_views FROM imas_forum_views JOIN imas_forum_threads ";
		$query .= "ON imas_forum_views.threadid=imas_forum_threads.id  WHERE imas_forum_threads.forumid=:forumid";
		$stm = $DBH->prepare($query);
		$stm->execute(array(':forumid'=>$typeid));
		$stm = $DBH->prepare("DELETE FROM imas_forum_posts WHERE forumid=:forumid");
		$stm->execute(array(':forumid'=>$typeid));
		$stm = $DBH->prepare("DELETE FROM imas_forum_threads WHERE forumid=:forumid");
		$stm->execute(array(':forumid'=>$typeid));

		$stm = $DBH->prepare("DELETE FROM imas_grades WHERE gradetype='forum' AND gradetypeid=:forumid");
		$stm->execute(array(':forumid'=>$typeid));

	} else if ($itemtype == "Assessment") {
		$stm = $DBH->prepare("SELECT name FROM imas_assessments WHERE id=:id");
    $stm->execute(array(':id'=>$typeid));
    $itemname = $stm->fetchColumn(0);

		$grades = array();
		$stm = $DBH->prepare("SELECT userid,bestscores FROM imas_assessment_sessions WHERE assessmentid=?");
    $stm->execute(array($typeid));
    while ($row = $stm->fetch(PDO::FETCH_ASSOC)) {
      $sp = explode(';', $row['bestscores']);
      $as = str_replace(array('-1','-2','~'), array('0','0',','), $sp[0]);
      $total = array_sum(explode(',', $as));
      $grades[$row['userid']] = $total;
    }
		$stm = $DBH->prepare("SELECT userid,score FROM imas_assessment_records WHERE assessmentid=?");
    $stm->execute(array($typeid));
    while ($row = $stm->fetch(PDO::FETCH_ASSOC)) {
      $grades[$row['userid']] = $row['score'];
    }
		TeacherAuditLog::addTracking(
      $cid,
      "Delete Item",
      $typeid,
      array(
        'item_type'=>'Assessment',
        'item_name'=>$itemname,
        'grades'=>$grades
      )
    );

		deleteallaidfiles($typeid);
		$stm = $DBH->prepare("DELETE FROM imas_assessment_sessions WHERE assessmentid=:assessmentid");
		$stm->execute(array(':assessmentid'=>$typeid));
		$stm = $DBH->prepare("DELETE FROM imas_assessment_records WHERE assessmentid=:assessmentid");
		$stm->execute(array(':assessmentid'=>$typeid));
		// join on imas_students so the delete can use the (userid,assessmentid) key
		$stm = $DBH->prepare("DELETE c FROM imas_assess_claims AS c JOIN imas_students AS s ON s.userid=c.userid WHERE s.courseid=? AND c.assessmentid=?");
		$stm->execute(array($cid, $typeid));

		$stm = $DBH->prepare("DELETE FROM imas_section_exceptions WHERE itemtype='A' AND itemid=:assessmentid");
		$stm->execute(array(':assessmentid'=>$typeid));
		$stm = $DBH->prepare("DELETE FROM imas_exceptions WHERE assessmentid=:assessmentid AND itemtype='A'");
		$stm->execute(array(':assessmentid'=>$typeid));
		$stm = $DBH->prepare("DELETE FROM imas_questions WHERE assessmentid=:assessmentid");
		$stm->execute(array(':assessmentid'=>$typeid));
		$stm = $DBH->prepare("DELETE FROM imas_assessments WHERE id=:id");
		$stm->execute(array(':id'=>$typeid));
		$stm = $DBH->prepare("DELETE FROM imas_livepoll_status WHERE assessmentid=:assessmentid");
		$stm->execute(array(':assessmentid'=>$typeid));

		$stm = $DBH->prepare("SELECT id,reqscorejson FROM imas_assessments WHERE courseid=? AND (reqscorejson LIKE ? OR reqscorejson LIKE ?)");
		$stm->execute([$cid, '%['.$typeid.',%', '%["'.$typeid.'",%']);
		$stm2 = $DBH->prepare("UPDATE imas_assessments SET reqscorejson=? WHERE id=?");
		while ($row = $stm->fetch(PDO::FETCH_ASSOC)) {
			$newarr = removeAidFromReqscore(json_decode($row['reqscorejson'], true), $typeid);
			$newjson = ($newarr===null ? '' : json_encode($newarr));
			$stm2->execute([$newjson, $row['id']]);
		}
        
        $stm = $DBH->prepare("DELETE FROM imas_lti_placements WHERE typeid=:assessmentid AND placementtype='assess'");
		$stm->execute(array(':assessmentid'=>$typeid));

		$stm = $DBH->prepare("UPDATE imas_students SET lockaid=0 WHERE courseid=? and lockaid=?");
        $stm->execute([$cid, $typeid]);

	} else if ($itemtype == "Drill") {
		$stm = $DBH->prepare("SELECT name FROM imas_drillassess WHERE id=:id");
    $stm->execute(array(':id'=>$typeid));
    $itemname = $stm->fetchColumn(0);

		TeacherAuditLog::addTracking(
      $cid,
      "Delete Item",
      $typeid,
      array(
        'item_type'=>$itemtype,
        'item_name'=>$itemname
      )
    );
		$stm = $DBH->prepare("DELETE FROM imas_drillassess_sessions WHERE drillassessid=:drillassessid");
		$stm->execute(array(':drillassessid'=>$typeid));
		$stm = $DBH->prepare("DELETE FROM imas_drillassess WHERE id=:id");
		$stm->execute(array(':id'=>$typeid));

	} else if ($itemtype == 'Wiki') {
		$stm = $DBH->prepare("SELECT name FROM imas_wikis WHERE id=:id");
    $stm->execute(array(':id'=>$typeid));
    $itemname = $stm->fetchColumn(0);

		TeacherAuditLog::addTracking(
      $cid,
      "Delete Item",
      $typeid,
      array(
        'item_type'=>$itemtype,
        'item_name'=>$itemname
      )
    );
		$stm = $DBH->prepare("DELETE FROM imas_wikis WHERE id=:id");
		$stm->execute(array(':id'=>$typeid));
		$stm = $DBH->prepare("DELETE FROM imas_wiki_revisions WHERE wikiid=:wikiid");
		$stm->execute(array(':wikiid'=>$typeid));
		$stm = $DBH->prepare("DELETE FROM imas_wiki_views WHERE wikiid=:wikiid");
		$stm->execute(array(':wikiid'=>$typeid));

	} else if (function_exists('delete_custom_item_by_id')) {
        delete_custom_item_by_id($itemtype, $typeid);
    }
	$stm = $DBH->prepare("DELETE FROM imas_items WHERE id=:id");
	$stm->execute(array(':id'=>$itemid));

}

function delrecurse($itemarr) { //delete items, recursing through blocks as needed
	foreach($itemarr as $itemid) {
		if (is_array($itemid)) {
			delrecurse($itemid['items']);
		} else {
			delitembyid($itemid);
		}
	}
}

function removeItemFromItemorder($cid,$itemid,$block) {
	global $DBH;
	$stm = $DBH->prepare("SELECT itemorder FROM imas_courses WHERE id=:id");
	$stm->execute(array(':id'=>$cid));
	$items = unserialize($stm->fetchColumn(0));
	if (!is_array($items)) {
		return;
	}

	$found = false;
	// try the expected location first
	$blocktree = explode('-',$block);
	$sub =& $items;
	$validpath = true;
	for ($i=1;$i<count($blocktree);$i++) {
		$bidx = Sanitize::onlyInt($blocktree[$i]) - 1;
		if (!isset($sub[$bidx]) || !is_array($sub[$bidx]) || !isset($sub[$bidx]['items']) || !is_array($sub[$bidx]['items'])) {
			$validpath = false;
			break;
		}
		$sub =& $sub[$bidx]['items']; //-1 to adjust for 1-indexing
	}
	if ($validpath) {
		$key = array_search($itemid,$sub);
		if ($key!==false) {
			array_splice($sub,$key,1);
			$found = true;
		}
	}
	unset($sub);

	// item may have moved since the page was loaded; search the whole tree
	if (!$found) {
		$found = removeItemFromItemorderRecurse($items,$itemid);
	}
	if ($found) {
		$itemorder = serialize($items);
		$stm = $DBH->prepare("UPDATE imas_courses SET itemorder=:itemorder WHERE id=:id");
		$stm->execute(array(':itemorder'=>$itemorder, ':id'=>$cid));
	}
}

function removeItemFromItemorderRecurse(&$arr,$itemid) {
	foreach ($arr as $k=>$v) {
		if (is_array($v)) {
			if (isset($arr[$k]['items']) && is_array($arr[$k]['items']) &&
				removeItemFromItemorderRecurse($arr[$k]['items'],$itemid)
			) {
				return true;
			}
		} else if ($v == $itemid) {
			array_splice($arr,$k,1);
			return true;
		}
	}
	return false;
}
?>
