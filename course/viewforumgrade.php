<?php
//IMathAS: View of forum grade details, to be linked from gradebook
//(c) 2011 David Lippman

	require_once "../init.php";


	$cid = Sanitize::onlyInt($_GET['cid'] ?? 0);

	if (isset($teacherid)) {
		$isteacher = true;
	} else {
		$isteacher = false;
	}
	$istutor = isset($tutorid);

	$stu = Sanitize::onlyInt($_GET['stu'] ?? 0);

	if ($isteacher || $istutor) {
		$uid = Sanitize::onlyInt($_GET['uid'] ?? 0);
	} else if (isset($studentid)) {
		$uid = $userid;
	} else {
		exit;
	}
	$forumid = Sanitize::onlyInt($_GET['fid'] ?? 0);
	
	$embedded = !empty($_GET['embed']);

	$query = "SELECT iu.LastName,iu.FirstName,i_f.name,i_f.points,i_f.tutoredit,i_f.enddate FROM imas_users AS iu, imas_forums as i_f, imas_students AS istu ";
	$query .= "WHERE istu.userid=iu.id AND iu.id=:uid AND istu.courseid=:cid2 AND i_f.id=:fid AND i_f.courseid=:cid";
	$stm = $DBH->prepare($query);
	$stm->execute(array(':uid'=>$uid, ':fid'=>$forumid, ':cid'=>$cid, ':cid2'=>$cid));
	$forumsettings = $stm->fetch(PDO::FETCH_ASSOC);
	if ($forumsettings === false) {
		echoSimplePage(_('Invalid forum'), _('Error'));
		exit;
	}
	$now = time();
	if (isset($studentid)) {
		$query = "INSERT INTO imas_content_track (userid,courseid,type,typeid,viewtime) VALUES ";
		$query .= "(:userid, :courseid, :type, :typeid, :viewtime)";
		$stm = $DBH->prepare($query);
		$stm->execute(array(':userid'=>$userid, ':courseid'=>$cid, ':type'=>'foviewfb', ':typeid'=>$forumid, ':viewtime'=>$now));
	}

	if (($isteacher || $istutor) && (isset($_POST['score']) || isset($_POST['newscore']))) {
		if ($istutor && $forumsettings['tutoredit'] != 1) {
			exit; //not auth for score change
		}
		//check for grades marked as newscore that aren't really new
		//shouldn't happen, but could happen if two browser windows open
		if (isset($_POST['newscore']) && is_array($_POST['newscore'])) {
			$keys = array_keys($_POST['newscore']);
			foreach ($keys as $k=>$v) {
				if (trim($v)=='') {unset($keys[$k]);}
			}
			if (count($keys)>0) {
				$kl = implode(',', array_map('intval', $keys));
				$stm = $DBH->prepare("SELECT refid FROM imas_grades WHERE gradetype='forum' AND gradetypeid=:gradetypeid AND userid=:userid AND refid IN ($kl)");
				$stm->execute(array(':gradetypeid'=>$forumid, ':userid'=>$uid));
				while($row = $stm->fetch(PDO::FETCH_NUM)) {
					$_POST['score'][$row[0]] = $_POST['newscore'][$row[0]];
					unset($_POST['newscore'][$row[0]]);
				}

			}
		}
		if (isset($_POST['score']) && is_array($_POST['score'])) {
			foreach($_POST['score'] as $k=>$sc) {
				if (trim($k)=='') {continue;}
				$sc = trim(Sanitize::onlyString($sc));
				$_POST['feedback'.$k] = Sanitize::incomingHtml(trim(Sanitize::onlyString($_POST['feedback'.$k] ?? '')));
				if ($_POST['feedback'.$k] == '<p></p>') {
					$_POST['feedback'.$k] = '';
				}
				if ($sc!='') {
					$stm = $DBH->prepare("UPDATE imas_grades SET score=:score,feedback=:feedback WHERE refid=:refid AND gradetype='forum' AND gradetypeid=:gradetypeid AND userid=:userid");
					$stm->execute(array(':score'=>$sc, ':feedback'=>$_POST['feedback'.$k], ':refid'=>$k, ':gradetypeid'=>$forumid, ':userid'=>$uid));
				} else {
					$stm = $DBH->prepare("DELETE FROM imas_grades WHERE refid=:refid AND gradetype='forum' AND gradetypeid=:gradetypeid AND userid=:userid");
					$stm->execute(array(':refid'=>$k, ':gradetypeid'=>$forumid, ':userid'=>$uid));
				}
			}
		}
		if (isset($_POST['newscore']) && is_array($_POST['newscore'])) {
			foreach($_POST['newscore'] as $k=>$sc) {
				if (trim($k)=='') {continue;}
				$sc = trim(Sanitize::onlyString($sc));
				$fb = Sanitize::incomingHtml(trim(Sanitize::onlyString($_POST['feedback'.$k] ?? '')));
				if ($sc!='') {
					$query = "INSERT INTO imas_grades (gradetype,gradetypeid,refid,userid,score,feedback) VALUES ";
					$query .= "(:gradetype, :gradetypeid, :refid, :userid, :score, :feedback)";
					$stm = $DBH->prepare($query);
					$stm->execute(array(':gradetype'=>'forum', ':gradetypeid'=>$forumid, ':refid'=>$k, ':userid'=>$uid, ':score'=>$sc, ':feedback'=>$fb));
				}
			}
		}
		if ($embedded) {
			echoSimplePageStart(_('Notice')); echo '<p>'._('Saved').'</p>';
			echo '<p><button type=button onclick="parent.GB_hide()">'._('Done').'</button></p>';
			echoSimplePageEnd();
			exit;
		} else {
			header('Location: ' . $GLOBALS['basesiteurl'] . "/course/gradebook.php?stu=$stu&cid=$cid&r=" . Sanitize::randomQueryStringParam());
		}
		exit;
	}
	
	$possiblepoints = $forumsettings['points'];
	$tutoredit = $forumsettings['tutoredit'];
	$caneditscore = (isset($teacherid) || (isset($tutorid) && ($tutoredit&1)==1));
	$showlink = ($caneditscore || time()<$forumsettings['enddate']);

	$pagetitle = "View Forum Grade";
	if ($caneditscore && $_SESSION['useed']!=0) {
		$useeditor = "noinit";
		$placeinhead = '<script type="text/javascript"> initeditor("divs","fbbox",null,true);</script>';
		$placeinhead .= '<style type="text/css">
		 .fbbox {
		 	min-width: 15em;
		 	min-height: 1em;
		 	margin: 0;
		 }
		 .fbbox p {
		 	padding: 1px;
		 }
		 .fbbox p + p {
		 	padding-top: .5em;
		 }
		 </style>';
	}
	if ($embedded) {
		$flexwidth = true;
		$nologo = true;
		$showlink = false;
	}
	require_once "../header.php";
	if (!$embedded) {
		echo "<div class=breadcrumb>$breadcrumbbase <a href=\"course.php?cid=$cid\">".Sanitize::encodeStringForDisplay($coursename)."</a> ";
		echo "&gt; <a href=\"gradebook.php?stu=".Sanitize::encodeUrlParam($stu)."&cid=".Sanitize::encodeUrlParam($cid)."\">Gradebook</a> ";
		echo "&gt; View Forum Grade</div>";
	}

	echo '<div id="headerviewforumgrade" class="pagetitle"><h1>View Forum Grade</h1></div>';
	echo "<p>Grades on forum <b>".Sanitize::encodeStringForDisplay($forumsettings['name'])."</b> for <b>".Sanitize::encodeStringForDisplay($forumsettings['FirstName'])." ".Sanitize::encodeStringForDisplay($forumsettings['LastName'])."</b></p>";

	if ($istutor && $tutoredit==2) {
		echo '<p>No access to scores for this forum</p>';
		require_once "../footer.php";
		exit;
	}

	$scores = array();
	$stm = $DBH->prepare("SELECT score,feedback,refid FROM imas_grades WHERE gradetype='forum' AND gradetypeid=:gradetypeid AND userid=:userid");
	$stm->execute(array(':gradetypeid'=>$forumid, ':userid'=>$uid));
	$totalpts = 0;
	while ($row = $stm->fetch(PDO::FETCH_NUM)) {
		$scores[$row[2]] = $row;
		$totalpts += $row[0];
	}

	if ($possiblepoints==0) {
		echo '<p>This forum is not a graded forum</p>';
	} else {
		echo "<p>Total: ". Sanitize::onlyInt($totalpts) ." out of ". Sanitize::onlyInt($possiblepoints)." </p>";
	}

	if ($caneditscore) {
		$embedstr = ($embedded?'&embed=true':'');
		echo "<form method=\"post\" action=\"viewforumgrade.php?cid=$cid&fid=$forumid&stu=$stu&uid=$uid$embedstr\">";
	}

	echo '<table class="gb"><thead><tr><th>Post</th><th>Points</th><th>Private Feedback</th></tr></thead><tbody>';
	$stm = $DBH->prepare("SELECT id,threadid,subject FROM imas_forum_posts WHERE forumid=:forumid AND userid=:userid");
	$stm->execute(array(':forumid'=>$forumid, ':userid'=>$uid));
	while ($row = $stm->fetch(PDO::FETCH_NUM)) {
		echo "<tr><td>";
		if ($showlink) {
			echo "<a href=\"$imasroot/forums/posts.php?cid=".Sanitize::courseId($cid)."&forum=".Sanitize::encodeUrlParam($forumid)."&thread=".Sanitize::encodeUrlParam($row[1])."\">";
		}
		echo Sanitize::encodeStringForDisplay($row[2]);
		if ($showlink) {
			echo '</a>';
		}
		echo "</td>";
		if ($caneditscore) {
			if (isset($scores[$row[0]])) {
				echo "<td><input type=text size=3 name=\"score[".Sanitize::encodeStringForDisplay($row[0])."]\" id=\"score".Sanitize::encodeStringForDisplay($row[0])."\" value=\"";
				echo Sanitize::encodeStringForDisplay($scores[$row[0]][0]);
			} else {
				echo "<td><input type=text size=3 name=\"newscore[".Sanitize::encodeStringForDisplay($row[0])."]\" id=\"score".Sanitize::encodeStringForDisplay($row[0])."\" value=\"";
			}
			echo "\" /> </td>";
			//echo "<td><textarea cols=40 rows=1 id=\"feedback".Sanitize::encodeStringForDisplay($row[0])."\" name=\"feedback[".Sanitize::encodeStringForDisplay($row[0])."]\">".Sanitize::encodeStringForDisplay($scores[$row[0]][1])."</textarea></td>";
			$postid = Sanitize::onlyInt($row[0]);
			if ($_SESSION['useed']==0) {
				echo "<td><textarea class=scorebox cols=\"40\" rows=\"1\" name=\"feedback$postid\" id=\"feedback$postid\">";
				if ($scores[$row[0]][1]!==null) {
					echo Sanitize::encodeStringForDisplay($scores[$row[0]][1]);
				}
				echo "</textarea></td>";
			} else {
				echo '<td><div class="fbbox" id="feedback'.$postid.'">';
				if (!empty($scores[$row[0]][1])) {
					echo Sanitize::outgoingHtml($scores[$row[0]][1]);
				}
				echo '</div></td>';
			}
		} else {
			if (isset($scores[$row[0]])) {
				echo '<td>'.Sanitize::encodeStringForDisplay($scores[$row[0]][0]).'</td>';
                echo '<td>'.Sanitize::outgoingHtml($scores[$row[0]][1]).'</td>';
			} else {
				echo "<td>-</td><td></td>";
			}
			
		}
		echo "</tr>";
	}
	if ($caneditscore || isset($scores[0])) {
		echo '<tr><td>Additional score</td>';
		if ($caneditscore) {
			if (isset($scores[0])) {
				echo "<td><input type=text size=3 name=\"score[0]\" id=\"score0\" value=\"";
				echo Sanitize::encodeStringForDisplay($scores[0][0]);
			} else {
				echo "<td><input type=text size=3 name=\"newscore[0]\" id=\"score0\" value=\"";
			}
			echo "\" /> </td>";
			//echo "<td><textarea cols=40 rows=1 id=\"feedback0\" name=\"feedback[0]\">".Sanitize::encodeStringForDisplay($scores[0][1])."</textarea></td>";
			if ($_SESSION['useed']==0) {
				echo "<td><textarea class=scorebox cols=\"40\" rows=\"1\" name=\"feedback0\" id=\"feedback0\">";
				if (isset($scores[0][1])) {
					echo Sanitize::encodeStringForDisplay($scores[0][1]);
				}
				echo "</textarea></td>";
			} else {
				echo '<td><div class="fbbox" id="feedback0">';
				if (isset($scores[0][1])) {
					echo Sanitize::outgoingHtml($scores[0][1]);
				}
				echo '</div></td>';
			}
		} else {
			echo '<td>'.Sanitize::encodeStringForDisplay($scores[0][0]).'</td>';
			echo '<td>'.Sanitize::encodeStringForDisplay($scores[0][1]).'</td>';
		}
		echo "</tr>";
	}
	echo '</tbody></table>';
	if ($caneditscore) {
		echo '<p><input type="submit" value="Save Scores" /></p>';
		echo '</form>';
	}
	require_once "../footer.php";
?>
