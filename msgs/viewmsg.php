<?php
	//Displays Message list
	//(c) 2006 David Lippman

	require_once "../init.php";


	if ($cid!=0 && !isset($teacherid) && !isset($tutorid) && !isset($studentid)) {
	   require_once "../header.php";
	   echo "You are not enrolled in this course.  Please return to the <a href=\"../index.php\">Home Page</a> and enroll\n";
	   require_once "../footer.php";
	   exit;
	}
	if (isset($teacherid)) {
		$isteacher = true;
	} else {
		$isteacher = false;
	}
	if (isset($_GET['filtercid'])) {
		$filtercid = Sanitize::onlyInt($_GET['filtercid']);
	} else {
		$filtercid = 0;
	}
	if (isset($_GET['filterstu'])) {
		$filterstu = Sanitize::onlyInt($_GET['filterstu']);
	} else {
		$filterstu = 0;
	}

	$cid = Sanitize::courseId($_GET['cid'] ?? 0);
	$page = Sanitize::onlyInt($_GET['page'] ?? 0);
	$type = Sanitize::simpleString($_GET['type'] ?? '');

	$teacherof = array();
	$stm = $DBH->prepare("SELECT courseid FROM imas_teachers WHERE userid=:userid");
	$stm->execute(array(':userid'=>$userid));
	while ($row = $stm->fetch(PDO::FETCH_NUM)) {
		$teacherof[$row[0]] = true;
	}

	if (isset($_GET['markunread'])) {
		$msg = Sanitize::onlyInt($_GET['msgid'] ?? 0);
		$stm = $DBH->prepare("UPDATE imas_msgs SET viewed=0 WHERE id=:id and viewed>0 AND msgto=:msgto");
		$stm->execute(array(':id'=>$msg, ':msgto'=>$userid));
		if ($type=='new') {
			header('Location: ' . $GLOBALS['basesiteurl'] . "/msgs/newmsglist.php?cid=$cid&r=" .Sanitize::randomQueryStringParam());
		} else {
			header('Location: ' . $GLOBALS['basesiteurl'] . "/msgs/msglist.php?page=$page&cid=$cid&filtercid=$filtercid&r=" .Sanitize::randomQueryStringParam());
		}
		exit;
	}

	$pagetitle = "Messages";
	$placeinhead = '<script type="text/javascript">
		function showtrimmed(el) {
			if (el.innerHTML.match(/Show/)) {
				document.getElementById("trimmed").style.display="block";
				el.innerHTML = "[Hide trimmed content]";
			} else {
				document.getElementById("trimmed").style.display="none";
				el.innerHTML = "[Show trimmed content]";
			}
		}
		</script>';
	require_once "../header.php";
	echo "<div class=breadcrumb>$breadcrumbbase ";
	if ($cid>0 && (!isset($_SESSION['ltiitemtype']) || $_SESSION['ltiitemtype']!=0)) {
		echo " <a href=\"../course/course.php?cid=$cid\">".Sanitize::encodeStringForDisplay($coursename)."</a> &gt; ";
	}
	if ($type=='sent') {
		echo " <a href=\"sentlist.php?page=$page&cid=$cid&filtercid=$filtercid\">Sent Message List</a> &gt; Message</div>";
	} else if ($type=='allstu') {
		echo " <a href=\"msglist.php?page=$page&cid=$cid&filtercid=$filtercid\">Message List</a> &gt; <a href=\"allstumsglist.php?page=$page&cid=$cid&filterstu=$filterstu\">Student Messages</a> &gt; Message</div>";
	} else if ($type=='new') {
		echo " <a href=\"newmsglist.php?cid=$cid\">New Message List</a> &gt; Message</div>";
	} else {
		echo " <a href=\"msglist.php?page=$page&cid=$cid&filtercid=$filtercid\">Message List</a> &gt; Message</div>";
	}
	echo '<div id="headerviewmsg" class="pagetitle"><h1>Message</h1></div>';



	$msgid = Sanitize::onlyInt($_GET['msgid'] ?? 0);
	if ($msgid <= 0) {
		echo "Message not found";
		require_once "../footer.php";
		exit;
	}
	$query = "SELECT imas_msgs.*,imas_users.LastName,imas_users.FirstName,imas_users.email,imas_users.hasuserimg,imas_students.section,imas_students.id as stuid ";
	if ($type=='sent') {
		$query .= "FROM imas_msgs LEFT JOIN imas_users ON imas_msgs.msgto=imas_users.id ";
	} else {
		$query .= "FROM imas_msgs LEFT JOIN imas_users ON imas_msgs.msgfrom=imas_users.id ";
	}
	$query .= "LEFT JOIN imas_students ON imas_students.userid=imas_users.id AND imas_students.courseid=:courseid ";
	$query .= "WHERE imas_msgs.id=:id ";
	if ($type!='allstu' || !$isteacher) {
		$query .= "AND (imas_msgs.msgto=:msgto OR imas_msgs.msgfrom=:msgfrom)";
	} else {
		$query .= "AND imas_msgs.courseid=:cid";
	}

	$stm = $DBH->prepare($query);
	if ($type!='allstu' || !$isteacher) {
		$stm->execute(array(':courseid'=>$cid, ':id'=>$msgid, ':msgto'=>$userid, ':msgfrom'=>$userid));
	} else {
		$stm->execute(array(':courseid'=>$cid, ':cid'=>$cid, ':id'=>$msgid));
	}
	$line = $stm->fetch(PDO::FETCH_ASSOC);
	if ($line === false) {
		echo "Message not found";
		require_once "../footer.php";
		exit;
	}
	

	$isteacher = isset($teacherof[$line['courseid']]);

	$senddate = tzdate("F j, Y, g:i a",$line['senddate']);
	$curdir = rtrim(dirname(__FILE__), '/\\');
	if ($line['hasuserimg']==1) {
		if(isset($GLOBALS['CFG']['GEN']['AWSforcoursefiles']) && $GLOBALS['CFG']['GEN']['AWSforcoursefiles'] == true) {
			echo " <img style=\"float:left;\" class=\"pii-image\" src=\"{$urlmode}{$GLOBALS['AWSbucket']}.s3.amazonaws.com/cfiles/userimg_sm{$line['msgfrom']}.jpg\"  onclick=\"togglepic(this)\" alt=\"User picture\"/><br/>";
		} else {
			echo " <img style=\"float:left;\" class=\"pii-image\" src=\"$imasroot/course/files/userimg_sm{$line['msgfrom']}.jpg\"  onclick=\"togglepic(this)\" alt=\"User picture\"/><br/>";
		}
	}
	echo "<table class=gb role=presentation><tbody>";
	if ($type=='sent') {
		echo '<tr><td><b>'._('To').':</b></td>';
	} else {
		echo '<tr><td><b>'._('From').':</b></td>';
	}
	if ($line['FirstName']!==null) {
		printf("<td><span class='pii-full-name'>%s, %s</span>",
			Sanitize::encodeStringForDisplay($line['LastName']),Sanitize::encodeStringForDisplay($line['FirstName']));
	} else if ($type!='sent' && $line['msgfrom']==0) {
		echo '<td>'._('[System Message]');
	} else {
		echo '<td>'._('[Deleted]');
	}
	if ($line['section']!='') {
		echo ' <span class="small">(Section: '.Sanitize::encodeStringForDisplay($line['section']).')</span>';
	}
	if (isset($teacherof[$line['courseid']])) {
		if ($line['email'] !== null) {
			echo " <a class=\"pii-email\" href=\"mailto:".Sanitize::emailAddress($line['email'])."\"><span class='pii-safe'>email</span></a> | ";
			echo " <a href=\"$imasroot/course/gradebook.php?cid=". Sanitize::courseId($line['courseid'])."&stu=".Sanitize::encodeUrlParam($line['msgfrom'])."\" target=\"_blank\">gradebook</a>";
		}
		if (preg_match('/Question\s+about\s+#(\d+)\s+in\s+(.*)\s*$/',$line['title'],$matches)) {
			$qn = $matches[1];
			$aname = $matches[2];
			$stm = $DBH->prepare("SELECT id,startdate,enddate,allowlate,LPcutoff,ver FROM imas_assessments WHERE (name=:name OR name=:name2) AND courseid=:courseid");
			$stm->execute(array(':name'=>$aname, ':name2'=>htmlentities($aname), ':courseid'=>$line['courseid']));
			$adata = $stm->fetch(PDO::FETCH_ASSOC);
			if ($adata !== false) {
				require_once "../includes/sectiondates.php";
				$secv = applySectionAssessDates($line['courseid'], $adata['id'], getStudentSection($line['courseid'], $line['msgfrom']),
					array('startdate'=>$adata['startdate'], 'enddate'=>$adata['enddate'], 'LPcutoff'=>$adata['LPcutoff']));
				$adata = array_merge($adata, $secv);
				$due = $adata['enddate'];

				//list($aid,$due) = $stm->fetch(PDO::FETCH_NUM);
				$stm = $DBH->prepare("SELECT startdate,enddate,islatepass,is_lti FROM imas_exceptions WHERE userid=:userid AND assessmentid=:assessmentid AND itemtype='A'");
				$stm->execute(array(':userid'=>$line['msgfrom'], ':assessmentid'=>$adata['id']));
				$exception = $stm->fetch(PDO::FETCH_ASSOC);
				if ($exception !== false) {
					require_once "../includes/exceptionfuncs.php";
					$exceptionfuncs = new ExceptionFuncs($userid, $cid, true);
					$useexception = $exceptionfuncs->getCanUseAssessException($exception, $adata, true);
					if ($useexception) {
						$due = $exception['enddate'];
					}
				}
				$duedate = tzdate('D m/d/Y g:i a',$due);
				if ($adata['ver'] > 1) {
					$stm = $DBH->prepare("SELECT userid FROM imas_assessment_records WHERE assessmentid=:assessmentid AND userid=:userid");
					$stm->execute(array(':assessmentid'=>$adata['id'], ':userid'=>$line['msgfrom']));
					if ($stm->fetch(PDO::FETCH_NUM) !== false) {
						echo " | <a href=\"$imasroot/assess2/gbviewassess.php?cid=".Sanitize::courseId($line['courseid'])."&uid=".Sanitize::encodeUrlParam($line['msgfrom'])."&aid=".Sanitize::onlyInt($adata['id'])."#qwrap".Sanitize::encodeUrlParam($qn)."\" target=\"_blank\">assignment</a>";
						if ($due<2000000000) {
							echo ' <span class="small">Due '.Sanitize::encodeStringForDisplay($duedate).'</span>';
						}
					}
				} else {
					$stm = $DBH->prepare("SELECT id FROM imas_assessment_sessions WHERE assessmentid=:assessmentid AND userid=:userid");
					$stm->execute(array(':assessmentid'=>$adata['id'], ':userid'=>$line['msgfrom']));
					$asid = $stm->fetchColumn(0);
					if ($asid !== false) {
						echo " | <a href=\"$imasroot/course/gb-viewasid.php?cid=".Sanitize::courseId($line['courseid'])."&uid=".Sanitize::encodeUrlParam($line['msgfrom'])."&asid=".Sanitize::onlyInt($asid)."#qwrap".Sanitize::encodeUrlParam($qn)."\" target=\"_blank\">assignment</a>";
						if ($due<2000000000) {
							echo ' <span class="small">Due '.Sanitize::encodeStringForDisplay($duedate).'</span>';
						}
					}
				}
			}
		}
	}

	echo "</td></tr><tr><td><b>Sent:</b></td><td>$senddate</td></tr>";
	echo "<tr><td><b>Subject:</b></td><td>".Sanitize::encodeStringForDisplay($line['title']);
	if ($myrights>=20 && preg_match('/Question\s+ID\s+(\d+),\s+seed\s+(\d+)/',$line['message'],$matches)) {
        $qcid = isset($teacherof[$line['courseid']]) ? intval($line['courseid']) : 0;
        $testqpage = ($qcid == 0 || $cid == 0 || $courseUIver>1) ? 'testquestion2.php' : 'testquestion.php';
		echo " <span class=small><a href=\"$imasroot/course/$testqpage?cid=$qcid&qsetid=".Sanitize::encodeUrlParam($matches[1])."&seed=".Sanitize::encodeUrlParam($matches[2])."\" target=\"_blank\">Preview</a>";
		echo " | <a href=\"$imasroot/course/moddataset.php?cid=$qcid&id=".Sanitize::encodeUrlParam($matches[1])."\" target=\"_blank\">Edit</a></span>";
	}
	echo "</td></tr>";
	echo "</tbody></table>";
	echo "<div class=\"usercontent\" style=\"border: 1px solid #000; margin: 10px; padding: 10px;\">";
	if (($p = strpos($line['message'],'<hr'))!==false) {
		$line['message'] = substr($line['message'],0,$p).'<button type="button" class="linkbutton small" onclick="showtrimmed(this);return false;">[Show trimmed content]</button><div id="trimmed" style="display:none;">'.substr($line['message'],$p).'</div>';
	}
	echo filter($line['message']);
	echo "</div>";

	if ($type!='sent' && $type!='allstu') {
		if ($line['courseid']>0) {
			$stm = $DBH->prepare("SELECT msgset FROM imas_courses WHERE id=:id");
			$stm->execute(array(':id'=>$line['courseid']));
			$msgset = $stm->fetchColumn(0);
			$msgmonitor = floor($msgset/5);
			$msgset = $msgset%5;
			if ($msgset<3 || ($isteacher && $msgset < 4)) {
				$cansendmsgs = true;
				if ($msgset==1 && !$isteacher) { //check if sending to teacher
					$stm = $DBH->prepare("SELECT id FROM imas_teachers WHERE userid=:userid and courseid=:courseid");
					$stm->execute(array(':userid'=>$line['msgfrom'], ':courseid'=>$line['courseid']));
					if ($stm->fetch(PDO::FETCH_NUM) === false) {
						$cansendmsgs = false;
					}
				} else if ($msgset==2 && !$isteacher) { //check if sending to stu
					$stm = $DBH->prepare("SELECT id FROM imas_students WHERE userid=:userid and courseid=:courseid");
					$stm->execute(array(':userid'=>$line['msgfrom'], ':courseid'=>$line['courseid']));
					if ($stm->fetch(PDO::FETCH_NUM) === false) {
						$cansendmsgs = false;
					}
				}
			} else {
				$cansendmsgs = false;
			}
		} else {
			$cansendmsgs = true;
		}
		if ($cansendmsgs && $line['msgfrom']>0 && $line['FirstName']!==null) {
			echo "<button type=\"button\" onclick=\"window.location.href='msglist.php?"
				. Sanitize::generateQueryStringFromMap(array('cid' => $cid, 'filtercid' => $filtercid,
					'page' => $page, 'type' => $type, 'add' => 'new', 'to' => $line['msgfrom'], 'toquote' => $msgid))
				. "'\">"._('Reply')."</button> | ";
		}
		echo "<button type=\"button\" onclick=\"if(confirm('"._('Are you SURE you want to delete this message?')."')){window.location.href='msglist.php?"
			. Sanitize::generateQueryStringFromMap(array('cid' => $cid, 'filtercid' => $filtercid, 'page' => $page,
				'removeid' => $msgid, 'type' => $type))
			. "'}\">"._('Delete')."</button>";

		echo " | <button type=\"button\" onclick=\"window.location.href='viewmsg.php?"
			. Sanitize::generateQueryStringFromMap(array('markunread' => 'true', 'cid' => $cid,
				'filtercid' => $filtercid, 'page' => $page, 'msgid' => $msgid, 'type' => $type))
			. "'\">"._('Mark Unread')."</button>";

		echo " | <a href=\"msghistory.php?"
			. Sanitize::generateQueryStringFromMap(array('cid' => $cid, 'filtercid' => $filtercid, 'page' => $page,
				'msgid' => $msgid, 'type' => $type))
			."\">View Conversation</a> ";
		if ($isteacher && $line['courseid']==$cid) {
			echo " | <a href=\"$imasroot/course/gradebook.php?"
				. Sanitize::generateQueryStringFromMap(array('cid' => $line['courseid'], 'stu' => $line['msgfrom']))
			."\" target=\"_blank\">Gradebook</a>";
		}

	} else if ($type=='sent' && $type!='allstu') {
		echo "<a href=\"msghistory.php?"
			. Sanitize::generateQueryStringFromMap(array('cid' => $cid, 'filtercid' => $filtercid, 'page' => $page,
				'msgid' => $msgid, 'type' => $type))
			."\">View Conversation</a>";

	}
	if ($type!='sent' && $type!='allstu' && $line['viewed']==0) {
		$stm = $DBH->prepare("UPDATE imas_msgs SET viewed=1 WHERE id=:id AND msgto=:msgto");
		$stm->execute(array(':id'=>$msgid, ':msgto'=>$userid));
	}
	if ($type!='sent' && $type!='allstu' && 
		(($cid > 0 && isset($studentid)) || ($cid == 0 && !$isteacher)) &&
		(($msgmonitor&1) == 1 || $line['stuid'] == null)	
	) {
		// regular view and probably a student
		$query = "INSERT INTO imas_content_track (userid,courseid,type,typeid,viewtime) VALUES ";
		$query .= "(:userid, :courseid, :type, :typeid, :viewtime)";
		$stm = $DBH->prepare($query);
		$stm->execute(array(':userid'=>$userid, ':courseid'=>$line['courseid'],
			':type'=>'msgview',
			':typeid'=>$msgid, ':viewtime'=>time()
		));
	}
	echo '<p>&nbsp;</p>';
	require_once "../footer.php";
?>
