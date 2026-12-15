<?php
//IMathAS:  Mass send email or message to students; called from List Users or Gradebook
//(c) 2006 David Lippman

require_once '../includes/checkdata.php';

	if (!isset($DBH)) {
		require_once "../init.php";
		if (isset($_GET['embed'])) {
			$calledfrom='embed';
			$_POST['submit'] = "Message";
			$flexwidth = true;
			$nologo = true;
		}
	}

	if (!(isset($teacherid))) {
		require_once "../header.php";
		echo "You need to log in as a teacher to access this page";
		require_once "../footer.php";
		exit;
	}

	if (isset($_POST['message'])) {
		$toignore = array();
		if (!empty($_POST['aidselect'])) {
			$limitaid = $_POST['aidselect'];
			$limittype = $_POST['limittype'];
			$stm = $DBH->prepare("SELECT ver FROM imas_assessments WHERE id=? AND courseid=?");
			$stm->execute(array($limitaid,$cid));
			$aver = $stm->fetchColumn(0);
			if ($aver === false) {
				echo 'Invalid assessement';
				exit;
			}

			if ($limittype=='comp') {
				if ($aver > 1) {
					$query = "SELECT iar.userid FROM imas_assessment_records AS iar WHERE ";
					$query .= "(iar.status&3)>0 AND iar.assessmentid=:assessmentid";
				} else {
					$query = "SELECT IAS.userid FROM imas_assessment_sessions AS IAS WHERE ";
					$query .= "IAS.bestscores NOT LIKE '%-1%' AND IAS.assessmentid=:assessmentid";
				}
				$stm = $DBH->prepare($query);
				$stm->execute(array(':assessmentid'=>$limitaid));
				while ($row = $stm->fetch(PDO::FETCH_NUM)) {
					$toignore[] = $row[0];
				}
			} else if ($limittype=='start') {
				if ($aver > 1) {
					$query = "SELECT iar.userid FROM imas_assessment_records AS iar WHERE ";
					$query .= "iar.assessmentid=:assessmentid";
				} else {
					$query = "SELECT IAS.userid FROM imas_assessment_sessions AS IAS WHERE ";
					$query .= "IAS.assessmentid=:assessmentid";
				}
				$stm = $DBH->prepare($query);
				$stm->execute(array(':assessmentid'=>$limitaid));
				while ($row = $stm->fetch(PDO::FETCH_NUM)) {
					$toignore[] = $row[0];
				}
			}
		}
		require_once "../includes/htmLawed.php";
		$messagePost = myhtmLawed($_POST['message']);
		$subjectPost = Sanitize::stripHtmlTags($_POST['subject']);
		if (trim($subjectPost)=='') {
			$subjectPost = '('._('none').')';
		}
		if ($_GET['masssend']=="Message") {
			$now = time();
			$tolist = implode(',', array_map('intval', explode(",",$_POST['tolist'])));
			$stm = $DBH->prepare("SELECT iu.FirstName,iu.LastName,iu.id,iu.msgnotify,iu.email,iu.FCMtoken 
				FROM imas_users AS iu JOIN imas_students AS istu ON istu.userid=iu.id 
				WHERE iu.id IN ($tolist) AND courseid=?");
			$stm->execute([$cid]);
			$emailaddys = array();
			$FCMtokens = array();
			$toarr = [];
			$fullnames = [];
			while ($row = $stm->fetch(PDO::FETCH_ASSOC)) {
				if (!in_array($row['id'],$toignore)) {
					$fullnames[$row['id']] = Sanitize::encodeStringForDisplay($row['LastName']. ', '.$row['FirstName']);
					$firstnames[$row['id']] = Sanitize::encodeStringForDisplay($row['FirstName']);
					$lastnames[$row['id']] = Sanitize::encodeStringForDisplay($row['LastName']);

					if ($row['msgnotify']==1 && $row['email']!='' && $row['email']!='none@none.com') {
						$emailaddys[$row['id']] = Sanitize::simpleASCII("{$row['FirstName']} {$row['LastName']}"). ' <'. Sanitize::emailAddress($row['email']) .'>';
					}
					if ($row['FCMtoken']!='') {
						$FCMtokens[$row['id']] = $row['FCMtoken'];
					}
					$toarr[] = $row['id'];
				}
			}

			if (isset($_POST['savesent'])) {
				$deleted = 0;
			} else {
				$deleted = 1; //deleted by sender
			}
			$stm = $DBH->prepare("SELECT FirstName,LastName FROM imas_users WHERE id=:id");
			$stm->execute(array(':id'=>$userid));
			$from = implode(' ', $stm->fetch(PDO::FETCH_NUM));

			require_once "../includes/email.php";
			require_once "../includes/FCM.php";

			foreach ($toarr as $msgto) {
				if (!in_array($msgto,$toignore)) {
					$message = str_replace(array('LastName','FirstName'),array($lastnames[$msgto],$firstnames[$msgto]), $messagePost);
					$query = "INSERT INTO imas_msgs (title,message,msgto,msgfrom,senddate,deleted,courseid) VALUES ";
					$query .= "(:title, :message, :msgto, :msgfrom, :senddate, :deleted, :courseid)";
					$stm = $DBH->prepare($query);
					$stm->execute(array(':title'=>$subjectPost, ':message'=>$message, ':msgto'=>$msgto, ':msgfrom'=>$userid,
						':senddate'=>$now, ':deleted'=>$deleted, ':courseid'=>$cid));
					$msgid = $DBH->lastInsertId();
					if (isset($emailaddys[$msgto])) {
						//email address is sanitized above
						send_msg_notification($emailaddys[$msgto], $from, $subjectPost, $cid, $coursename, $msgid);
					}
					if (isset($FCMtokens[$msgto])) {
						$url = $GLOBALS['basesiteurl'] . "/msgs/viewmsg.php?cid=".Sanitize::courseId($cid)."&msgid=$msgid";
						sendFCM($FCMtokens[$msgto], "Msg from: ".Sanitize::encodeStringForDisplay($from),
							Sanitize::encodeStringForDisplay($subjectPost), $url);
					}
				}
			}

			$tolist = array();
			if ($_POST['self']=="self") {
				$tolist[] = $userid;
			} else if ($_POST['self']=="allt") {
				$stm = $DBH->prepare("SELECT imas_users.id FROM imas_teachers,imas_users WHERE imas_teachers.courseid=:courseid AND imas_teachers.userid=imas_users.id ");
				$stm->execute(array(':courseid'=>$cid));
				while ($row = $stm->fetch(PDO::FETCH_NUM)) {
					$tolist[] = $row[0];
				}
			}
			$sentto = implode('<br/>', array_map('Sanitize::encodeStringForDisplay',$fullnames));
			// $_POST['message'] is sanitized by htmlLawed near line 40.
			$message = $messagePost . "<p>Instructor note: Message sent to these students from course ".Sanitize::encodeStringForDisplay($coursename).": <br/> <span class='pii-full-name'>".$sentto."</span> </p>\n";
			if (isset($_POST['tutorcopy'])) {
				$message .= '<p>A copy was sent to all tutors.</p>';
				$stm = $DBH->prepare("SELECT imas_users.id FROM imas_tutors,imas_users WHERE imas_tutors.courseid=:courseid AND imas_tutors.userid=imas_users.id ");
				$stm->execute(array(':courseid'=>$cid));
				while ($row = $stm->fetch(PDO::FETCH_NUM)) {
					$tolist[] = $row[0];
				}
			}
			foreach ($tolist as $msgto) {
				$query = "INSERT INTO imas_msgs (title,message,msgto,msgfrom,senddate,courseid) VALUES ";
				$query .= "(:title, :message, :msgto, :msgfrom, :senddate, :courseid)";
				$stm = $DBH->prepare($query);
				$stm->execute(array(':title'=>$subjectPost, ':message'=>$message, ':msgto'=>$msgto, ':msgfrom'=>$userid, ':senddate'=>$now, ':courseid'=>$cid));
			}

		} else {

			//$query = "SELECT imas_users.FirstName,imas_users.LastName,imas_users.email,imas_users.id ";
			//$query .= "FROM imas_students,imas_users WHERE imas_students.courseid='$cid' AND imas_students.userid=imas_users.id";
			$tolist = implode(',', array_map('intval', explode(",",$_POST['tolist'])));
			$stm = $DBH->prepare("SELECT iu.FirstName,iu.LastName,iu.id,iu.email
				FROM imas_users AS iu JOIN imas_students AS istu ON istu.userid=iu.id 
				WHERE iu.id IN ($tolist) AND courseid=?");
			$stm->execute([$cid]);
			$emailaddys = array();
			$fullnames = array();
			while ($row = $stm->fetch(PDO::FETCH_ASSOC)) {
				if (!in_array($row['id'],$toignore) && $row['email']!='' && $row['email']!='none@none.com') {
					$emailaddys[] = Sanitize::simpleASCII("{$row['FirstName']} {$row['LastName']}"). ' <'. Sanitize::emailAddress($row['email']) .'>';
					$firstnames[] = Sanitize::encodeStringForDisplay($row['FirstName']);
					$lastnames[] = Sanitize::encodeStringForDisplay($row['LastName']);
					$fullnames[] = Sanitize::encodeStringForDisplay($row['LastName'].', '.$row['FirstName']);
				}
			}

			$origmathdisp = $_SESSION['mathdisp'];
			$origgraphdisp = $_SESSION['graphdisp'];
			$_SESSION['mathdisp']=2;
			$_SESSION['graphdisp']=2;

			require_once "../filter/filter.php";
			$message = filter($messagePost);
			$message = preg_replace('/<img([^>])*src="\//','<img $1 src="'.$GLOBALS['basesiteurl'] .'/',$message);

			$stm = $DBH->prepare("SELECT FirstName,LastName,email FROM imas_users WHERE id=:id");
			$stm->execute(array(':id'=>$userid));
			$row = $stm->fetch(PDO::FETCH_NUM);
			$self = Sanitize::simpleASCII("{$row[0]} {$row[1]}"). ' <'. Sanitize::emailAddress($row[2]) .'>';

			$message = "<p><b>Note:</b>This email was sent by ".htmlentities($self)." from $installname. If you need to reply, make sure your reply goes to their email address.</p><p></p>".$message;
			$teacheraddys = array();
			if ($_POST['self']!="none") {
				$teacheraddys[] = $self;
			}

			require_once "../includes/email.php";

			foreach ($emailaddys as $k=>$addy) {
				send_email($addy, $sendfrom, $subjectPost,
					str_replace(array('LastName','FirstName'),array($lastnames[$k],$firstnames[$k]),$message),
					array($self), array(), 5);
			}

			$sentto = implode('<br/>', array_map('Sanitize::encodeStringForDisplay',$fullnames));
			$message .= "<p>Instructor note: Email sent to these students from course ".Sanitize::encodeStringForDisplay($coursename).": <br/> <span class='pii-full-name'>".$sentto."</span> </p>\n";
			if (isset($_POST['tutorcopy'])) {
				$message .= '<p>A copy was sent to all tutors.</p>';
			}
			if ($_POST['self']=="allt") {
				$query = "SELECT imas_users.FirstName,imas_users.LastName,imas_users.email,imas_users.id ";
				$query .= "FROM imas_teachers,imas_users WHERE imas_teachers.courseid=:courseid AND imas_teachers.userid=imas_users.id ";
				$query .= "AND imas_users.id<>:userid";
				$stm = $DBH->prepare($query);
				$stm->execute(array(':courseid'=>$cid, ':userid'=>$userid));
				while ($row = $stm->fetch(PDO::FETCH_NUM)) {
					if ($row[2]!='' && $row[2]!='none@none.com') {
						$teacheraddys[] = Sanitize::simpleASCII("{$row[0]} {$row[1]}"). ' <'. Sanitize::emailAddress($row[2]) .'>';
					}
				}
				$message .= "<p>A copy was also emailed to all instructors for this course</p>\n";
			}
			if (isset($_POST['tutorcopy'])) {
				$query = "SELECT imas_users.FirstName,imas_users.LastName,imas_users.email,imas_users.id ";
				$query .= "FROM imas_tutors JOIN imas_users ON imas_tutors.userid=imas_users.id WHERE imas_tutors.courseid=:courseid";
				$stm = $DBH->prepare($query);
				$stm->execute(array(':courseid'=>$cid));
				while ($row = $stm->fetch(PDO::FETCH_NUM)) {
					if ($row[2]!='' && $row[2]!='none@none.com') {
						$teacheraddys[] = Sanitize::simpleASCII("{$row[0]} {$row[1]}"). ' <'. Sanitize::emailAddress($row[2]) .'>';
					}
				}
			}

			foreach ($teacheraddys as $addy) {
				send_email($addy, $sendfrom, $subjectPost, $message, array($self), array(), 5);
			}

			$_SESSION['mathdisp'] = $origmathdisp;
			$_SESSION['graphdisp'] = $origgraphdisp;
		}
		if ($calledfrom=='lu') {
			header('Location: ' . $GLOBALS['basesiteurl'] . "/course/listusers.php?cid=$cid&r=" . Sanitize::randomQueryStringParam());
		} else if ($calledfrom=='gb') {
			header('Location: ' . $GLOBALS['basesiteurl'] . "/course/gradebook.php?cid=$cid&r=" . Sanitize::randomQueryStringParam());
		} else if ($calledfrom=='isolateassess') {
			header('Location: ' . $GLOBALS['basesiteurl'] . "/course/isolateassessgrade.php?cid=$cid&aid=".Sanitize::onlyInt($_GET['aid'])."&r=" . Sanitize::randomQueryStringParam());
		} else if ($calledfrom=='itemsearch') {
			header('Location: ' . $GLOBALS['basesiteurl'] . "/course/admin2.php?r=" . Sanitize::randomQueryStringParam());
		} else if ($calledfrom=='embed') {
			require_once "../header.php";
			echo '<p>'._('Messages Sent').'.';
			echo ' <button type="button" onclick="top.GB_hide()">'._('Close').'</button>';
			require_once "../footer.php";
		}
		exit;
	} else {
		$stm = $DBH->prepare("SELECT count(id) FROM imas_tutors WHERE courseid=:courseid");
		$stm->execute(array(':courseid'=>$cid));
		$hastutors = ($stm->fetchColumn(0)>0);

		$sendtype = $_POST['posted'] ?? $_POST['submit'] ?? $_GET['masssend'] ?? 'Message'; //E-mail or Message
		if ($sendtype !== 'E-mail') {
			$sendtype = 'Message';
		}
		$useeditor = "message";
		$pagetitle = "Send Mass $sendtype";
		require_once "../header.php";
		if ($calledfrom=='embed') {
			$_POST['checked'] = explode('-', Sanitize::onlyString($_GET['to'] ?? ''));
		} else {
            echo "<div class=breadcrumb>$breadcrumbbase ";
            if (empty($_COOKIE['fromltimenu'])) {
                echo " <a href=\"course.php?cid=$cid\">".Sanitize::encodeStringForDisplay($coursename)."</a> &gt; ";
            }
            if ($calledfrom=='lu') {
				echo "<a href=\"listusers.php?cid=$cid\">Roster</a> &gt; ";
			} else if ($calledfrom=='gb') {
				echo "<a href=\"gradebook.php?cid=$cid&gbmode=".Sanitize::encodeUrlParam($_GET['gbmode'] ?? '')."\">Gradebook</a> &gt; ";
			} else if ($calledfrom=='isolateassess') {
                echo '<a href="isolateassessgrade.php?cid='.$cid.'&aid='.$aid.'">'._('View Scores').'</a> &gt; ';  
            } //else if ($calledfrom=='itemsearch')
			echo "Send Mass ".Sanitize::encodeStringForDisplay($sendtype)."</div>\n";
			
		}
		if (empty($_POST['checked'])) {
			echo "No users selected.  ";
			if ($calledfrom=='lu') {
				echo "<a href=\"listusers.php?cid=$cid\">Try again</a>\n";
			} else if ($calledfrom=='gb') {
				echo "<a href=\"gradebook.php?cid=$cid&gbmode=".Sanitize::encodeUrlParam($_GET['gbmode'] ?? '')."\">Try again</a>\n";
			} else if ($calledfrom=='isolateassess') {
                echo '<a href="isolateassessgrade.php?cid='.$cid.'&aid='.$aid.'">'._('Try again').'</a>';  
            }
			require_once "../footer.php";
			exit;
		}
		echo '<div id="headermasssend" class="pagetitle">';
		echo "<h2>Send Mass ".Sanitize::encodeStringForDisplay($sendtype)."</h2>\n";
		echo '</div>';
		if ($calledfrom=='lu') {
			echo "<form method=post action=\"listusers.php?cid=$cid&masssend=".Sanitize::encodeUrlParam($sendtype)."\">\n";
		} else if ($calledfrom=='gb') {
			echo "<form method=post action=\"gradebook.php?cid=".Sanitize::courseId($cid)."&gbmode=".Sanitize::encodeUrlParam($_GET['gbmode'] ?? '')."&masssend=".Sanitize::encodeUrlParam($sendtype)."\">\n";
		} else if ($calledfrom=='itemsearch') {
			echo "<form method=post action=\"itemsearch.php?masssend=".Sanitize::encodeUrlParam($sendtype)."\">\n";
		} else if ($calledfrom=='isolateassess') {
            echo '<form method=post action="isolateassessgrade.php?cid='.$cid.'&aid='.$aid.'&masssend='.Sanitize::encodeUrlParam($sendtype).'">';  
        } else if ($calledfrom=='embed') {
			echo "<form method=post action=\"masssend.php?embed=true&cid=".Sanitize::courseId($cid)."&masssend=".Sanitize::encodeUrlParam($sendtype);
			if (isset($_GET['nolimit'])) {
				echo '&nolimit=true';
			}
			echo "\">\n";
		}
		echo "<span class=form><label for=\"subject\">Subject:</label></span>";
		echo "<span class=formright><input type=text size=50 name=subject id=subject value=\"\"></span><br class=form>\n";
		echo "<span class=form><label for=\"message\">Message:</label></span>";
		echo "<span class=left><div class=editor><textarea id=message name=message style=\"width: 100%;\" rows=20 cols=70> </textarea></div></span><br class=form>\n";
		echo "<p><i>Note:</i> <b>FirstName</b> and <b>LastName</b> can be used as form-mail fields that will autofill with each students' first/last name</p>";
		echo "<span class=form><label for=\"self\">Send copy to:</label></span>";
		echo "<span class=formright><input type=radio name=self id=self value=\"none\" checked=checked>Only Students<br/> ";
		echo "<input type=radio name=self id=self value=\"self\">Students and you<br/> ";
		echo "<input type=radio name=self id=self value=\"allt\">Students and all instructors of this course";
		if ($hastutors) {
			echo '<br/><input type="checkbox" name="tutorcopy" id="tutorcopy" value="tutorcopy">Also send a copy to tutors';
		}
		echo '</span><br class=form>';
		if ($sendtype=='Message') {
			echo '<span class="form"><label for="savesent">Save in sent messages?</label></span>';
			echo '<span class="formright"><input type="checkbox" name="savesent" id="savesent" checked="checked" /></span><br class="form" />';
		}

		if (!isset($_GET['nolimit'])) {
			echo "<span class=form>Limit send:</span>";
			echo "<span class=formright>";
			echo '<label>Only send to students who haven\'t <select name="limittype">';
			echo ' <option value="start" selected>started</option>';
			echo ' <option value="comp">tried every problem in</option>';
			echo '</select></label> <label>this assessment: ';
			echo "<select name=\"aidselect\" id=\"aidselect\">\n";
			echo "<option value=\"0\">Don't limit - send to all</option>\n";
			$stm = $DBH->prepare("SELECT id,name from imas_assessments WHERE courseid=:courseid ORDER BY name");
			$stm->execute(array(':courseid'=>$cid));
			while ($line=$stm->fetch(PDO::FETCH_ASSOC)) {
				printf("<option value=\"%d\" ", Sanitize::onlyInt($line['id']));
				if (isset($_GET['aid']) && ($_GET['aid']==$line['id'])) {echo "SELECTED";}
				echo ">".Sanitize::encodeStringForDisplay($line['name'])."</option>\n";
			}
			echo "</select></label>\n";
		}
		echo "<input type=hidden name=\"tolist\" value=\""
	. Sanitize::encodeStringForDisplay(implode(',',$_POST['checked'])) . "\">\n";
		echo "</span><br class=form />\n";
		echo "<div class=submit><input type=submit class=\"primary\" value=\"Send ".Sanitize::encodeStringForDisplay($sendtype)."\"></div>\n";
		echo "</form>\n";
		$tolist = implode(',', array_map('intval', $_POST['checked']));
		$stm = $DBH->prepare("SELECT iu.LastName,iu.FirstName,iu.SID FROM imas_users AS iu
			JOIN imas_students AS istu ON istu.userid=iu.id 
			WHERE iu.id IN ($tolist) AND istu.courseid=? ORDER BY LastName,FirstName");
		$stm->execute([$cid]);
		if (isset($_GET['nolimit'])) {
			echo '<p>Message will be sent to:<ul>';
		} else {
			echo '<p>Unless limited, message will be sent to:<ul>';
		}
		while ($row = $stm->fetch(PDO::FETCH_NUM)) {
			printf("<li><span class='pii-full-name'>%s, %s</span> (<span class='pii-username'>%s</span>)</li>",
				Sanitize::encodeStringForDisplay($row[0]),
				Sanitize::encodeStringForDisplay($row[1]),
				Sanitize::encodeStringForDisplay($row[2])
			);
		}
		echo '</ul>';
		require_once "../footer.php";
		exit;
	}

?>
