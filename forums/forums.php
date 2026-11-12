<?php
	//Listing of all forums for a course - not being used
	//(c) 2006 David Lippman

	require_once "../init.php";
	if (!isset($teacherid) && !isset($tutorid) && !isset($studentid)) {
	   require_once "../header.php";
	   echo "You are not enrolled in this course.  Please return to the <a href=\"../index.php\">Home Page</a> and enroll\n";
	   require_once "../footer.php";
	   exit;
    }
    $isteacher = isset($teacherid);

	if (!isset($_GET['cid'])) {
		exit;
	}

	$cid = Sanitize::courseId($_GET['cid']);

	if (isset($_POST['searchsubmit'])) {
		if (trim($_POST['search'])=='' && empty($_POST['tagfiltersel'])) {
			$_GET['clearsearch'] = true;
		}
	}

	if (isset($_GET['clearsearch'])) {
		unset($_SESSION['forumsearchstr'.$cid]);
		unset($_SESSION['forumsearchtype'.$cid]);
		unset($_SESSION['forumsearchtag'.$cid]);
		$searchtype = "none";
        $searchstr = '';
        $searchtag = '';
	} else if(isset($_POST['searchsubmit'])) {
		$searchstr = trim($_POST['search']);
		$searchtype = $_POST['searchtype'];
		$searchtag = $_POST['tagfiltersel'] ?? '';
		$_SESSION['forumsearchstr'.$cid] = $searchstr;
		$_SESSION['forumsearchtype'.$cid] = $searchtype;
		$_SESSION['forumsearchtag'.$cid] = $searchtag;
	} else if (isset($_SESSION['forumsearchstr'.$cid])) {
		$searchstr = $_SESSION['forumsearchstr'.$cid];
		$searchtype = $_SESSION['forumsearchtype'.$cid];
		$searchtag = $_SESSION['forumsearchtag'.$cid];
	} else {
        $searchtype = "none";
        $searchstr = "";
        $searchtag = '';
	}


	$pagetitle = "Forums";
	$placeinhead = "<style type=\"text/css\">\n@import url(\"$staticroot/forums/forums.css\");\n</style>\n";
	$placeinhead .= '<script type="text/javascript" src="'.$staticroot.'/javascript/thread.js?v=021326"></script>';
	$placeinhead .= '<script type="text/javascript" src="'.$staticroot.'/javascript/forumthreadcache.js?v=090226"></script>';
	$placeinhead .= "<script type=\"text/javascript\">var AHAHsaveurl = '" . $GLOBALS['basesiteurl'] . "/forums/savetagged.php?cid=$cid';</script>";

	require_once "../header.php";
	echo "<div class=breadcrumb>$breadcrumbbase <a href=\"../course/course.php?cid=$cid\">".Sanitize::encodeStringForDisplay($coursename)."</a> &gt; ";
	if ($searchtype != 'none') {
		echo "<a href=\"forums.php?cid=$cid&amp;clearsearch=true\">Forum List</a> &gt; ";
	}
	echo "Forums</div>\n";

	//get general forum info and page order
	$now = time();
	$query = "SELECT * FROM imas_forums WHERE imas_forums.courseid=:courseid";
	$hassectiondates = (!$isteacher && isset($studentid) && !$inInstrStuView && !empty($studentinfo['section']));
	if ($hassectiondates) {
		//start date check has to wait until section dates are applied
		$query .= " AND (imas_forums.avail=2 OR imas_forums.avail=1)";
	} else if (!$isteacher) {
		//check for avail or past startdate; we'll do an enddate check later
		$query .= " AND (imas_forums.avail=2 OR (imas_forums.avail=1 AND imas_forums.startdate<$now))";
	}
	$stm = $DBH->prepare($query);
	$stm->execute(array(':courseid'=>$cid));
	$lines = $stm->fetchALL(PDO::FETCH_ASSOC);
	$anyforumsgroup = false;
	$forumdata = array();
	$anyforumsgroup = false;
	foreach ($lines as $line) {
		$forumdata[$line['id']] = $line;
		if ($line['groupsetid']>0) {
			$anyforumsgroup = true;
		}
	}

	// section dates for students
	if (isset($studentid) && !$inInstrStuView && !empty($studentinfo['section'])) {
		require_once "../includes/sectiondates.php";
		$secmap = loadSectionDates($cid, $studentinfo['section']);
		foreach ($forumdata as $fid=>$fd) {
			$forumdata[$fid] = applySectionForum($fd, $secmap);
			if ($forumdata[$fid]['avail']==1 && $forumdata[$fid]['startdate']>=$now) {
				unset($forumdata[$fid]);
			}
		}
	}
	// section dates for section-limited tutors (display only; tutors still see all forums)
	if (isset($tutorid) && !isset($teacherid) && !empty($tutorsection)) {
		require_once "../includes/sectiondates.php";
		$secmap = loadSectionDates($cid, $tutorsection);
		foreach ($forumdata as $fid=>$fd) {
			$forumdata[$fid] = applySectionForum($fd, $secmap);
		}
	}
	//pull exceptions, as they may extend the enddate
	$exceptions = array();
	if (isset($studentid) && !$inInstrStuView && count($forumdata)>0) {
		require_once "../includes/exceptionfuncs.php";
		$exceptionfuncs = new ExceptionFuncs($userid, $cid, true, $studentinfo['latepasses'], $latepasshrs);
		$ph = Sanitize::generateQueryPlaceholders($forumdata);
		$stm = $DBH->prepare("SELECT startdate,enddate,islatepass,is_lti,waivereqscore,itemtype,assessmentid FROM imas_exceptions WHERE assessmentid in ($ph) AND userid=? AND (itemtype='F' OR itemtype='P' OR itemtype='R')");
		$stm->execute(array_merge(array_keys($forumdata), array($userid)));
		while ($row = $stm->fetch(PDO::FETCH_ASSOC)) {
            if (!isset($forumdata[$row['assessmentid']])) { continue; } // lingering exception for nonexistant forum
			$exceptionresult = $exceptionfuncs->getCanUseLatePassForums($row, $forumdata[$row['assessmentid']]);
			$forumdata[$row['assessmentid']]['enddate'] = $exceptionresult[7];
		}
	}
	$itemsassoc = array();
	$stm = $DBH->prepare("SELECT id,typeid FROM imas_items WHERE courseid=:courseid AND itemtype='Forum'");
	$stm->execute(array(':courseid'=>$cid));
	while ($row = $stm->fetch(PDO::FETCH_NUM)) {
		$itemsassoc[$row[0]] = $row[1];
	}

	$stm = $DBH->prepare("SELECT itemorder FROM imas_courses WHERE id=:id");
	$result = $stm->execute(array(':id'=>$cid));
	$itemorder =  unserialize($stm->fetchColumn(0));
	$forumcourseorder = array();
	$forumhidden = array();
	function flattenitems($items,&$addto,&$hiddenarr,$ishidden) {
		global $itemsassoc, $isteacher;
		foreach ($items as $item) {
			if (is_array($item)) {
                if (!empty($item['items'])) {
				    flattenitems($item['items'],$addto,$hiddenarr,$ishidden||(($item['avail'] ?? 1)==0));
                }
			} else if (isset($itemsassoc[$item])) { // is a forum 
				$addto[] = $itemsassoc[$item];
				if ($ishidden) {
					$hiddenarr[] = $itemsassoc[$item];
				}
			} 
		}
	}
	flattenitems($itemorder,$forumcourseorder,$forumhidden,false);

	//construct tag list selector
	$taginfo = array();
	foreach ($forumcourseorder as $forumid) {
		if (!isset($forumdata[$forumid])) { continue; }
		$taglist = $forumdata[$forumid]['taglist'];
		if ($taglist=='') { continue;}
		$p = strpos($taglist,':');
		$catname = substr($taglist,0,$p);
		if (!isset($taginfo[$catname])) {
			$taginfo[$catname] = explode(',',substr($taglist,$p+1));
		} else {
			$newtags = array_diff(explode(',',substr($taglist,$p+1)), $taginfo[$catname]);
			foreach ($newtags as $tag) {
				$taginfo[$catname][] = $tag;
			}
		}
	}
	if (count($taginfo)==0) {
		$tagfilterselect = '';
	} else {
		if (count($taginfo)>1) {
			$tagfilterselect = 'Category: ';
		} else {
			$tagfilterselect = $catname .': ';
		}
		$tagfilterselect .= '<select name="tagfiltersel">';
		$tagfilterselect .= '<option value="">All</option>';
		foreach ($taginfo as $catname=>$tagarr) {
			if (count($taginfo)>1) {
				$tagfilterselect .= '<optgroup label="'.$catname.'">';
			}
			foreach ($tagarr as $tag) {
				$tagfilterselect .= '<option value="'.$tag.'"';
				if ($tag==$searchtag) { $tagfilterselect .= ' selected="selected"';}
				$tagfilterselect .= '>'.$tag.'</option>';
			}
			if (count($taginfo)>1) {
				$tagfilterselect .= '</optgroup>';
			}
		}
		$tagfilterselect .= '</select>';
	}
	echo '<div class="cpmid">';
	echo '<a href="newthreads.php?cid='.$cid.'">'._('New Forum Posts').'</a> | ';
	echo '<a href="flaggedthreads.php?cid='.$cid.'">'._('Flagged Forum Posts').'</a>';
	echo '</div>';

	if ($searchtype=='none') {
		echo '<div id="headerforums" class="pagetitle"><h1>Forums</h1></div>';
	} else {
		echo '<div id="headerforums" class="pagetitle"><h1>Forum Search Results</h1></div>';
	}
?>


	<div id="forumsearch">
	<form method="post" action="forums.php?cid=<?php echo $cid;?>">
		<p>
		<label for="search">Search</label>: <input type=text id="search" name="search" value="<?php echo Sanitize::encodeStringForDisplay($searchstr);?>" />
		<span role="radiogroup" aria-label="what to search">
		<label><input type="radio" name="searchtype" value="thread" <?php if ($searchtype!='posts') {echo 'checked="checked"';}?>/>All thread subjects</label>
		<label><input type="radio" name="searchtype" value="posts" <?php if ($searchtype=='posts') {echo 'checked="checked"';}?>/>All posts</label>
		</span>
		<?php
		if ($tagfilterselect != '') {
			echo "Limit by $tagfilterselect";
		}
		?>
		<input name="searchsubmit" type="submit" value="Search"/>
		</p>
	</form>
	</div>
<?php
if ($searchtype == 'thread') {
	//doing a search of thread subjects
	$now = time();
	$searchstr = trim(str_replace(' and ', ' ',$searchstr));

	$query = "SELECT imas_forums.id AS forumid,imas_forum_posts.id,imas_forum_posts.subject,imas_users.FirstName,imas_users.LastName,imas_forum_posts.postdate,imas_forums.name,imas_forum_posts.files,imas_forum_threads.views,imas_forum_posts.tag,imas_forum_posts.isanon,imas_forum_views.tagged ";
	$query .= "FROM imas_forum_posts JOIN imas_forums ON imas_forum_posts.forumid=imas_forums.id ";
	$query .= "JOIN imas_users ON imas_users.id=imas_forum_posts.userid ";
	$query .= "JOIN imas_forum_threads ON imas_forum_threads.id=imas_forum_posts.threadid AND imas_forum_threads.lastposttime<? ";
	$query .= "LEFT JOIN imas_forum_views ON imas_forum_threads.id=imas_forum_views.threadid AND imas_forum_views.userid=? ";
	$query .= "WHERE imas_forums.courseid=? AND imas_forum_posts.id=imas_forum_posts.threadid "; //these are indexed fields, but parent is not
	$arr = array($now, $userid, $cid );
	if ($searchstr != '') {
		$searchterms = explode(" ", $searchstr);
		$searchlikes = "(imas_forum_posts.subject LIKE ?".str_repeat(" AND imas_forum_posts.subject LIKE ?",count($searchterms)-1).") ";
		foreach ($searchterms as $t) {
			$arr[] = "%$t%";
		}
		$query .= "AND $searchlikes ";
	}
	if ($searchtag != '') {
		$query .= "AND imas_forum_posts.tag=?";
		$arr[] = $searchtag;
	}
	if (!$isteacher) {
		require_once "../includes/sectiondates.php";
		$query .= "AND " . forumOpenCondition($userid, [$cid], $now) . " ";
	}
	if ($anyforumsgroup && !$isteacher) {
		$query .= "AND (imas_forum_threads.stugroupid=0 OR imas_forum_threads.stugroupid IN (SELECT stugroupid FROM imas_stugroupmembers WHERE userid=?)) ";
		$arr[] = $userid;
	}
	$query .= ' ORDER BY imas_forum_threads.lastposttime DESC LIMIT 200';

	$stm = $DBH->prepare($query);
	$stm->execute($arr);
	$result=$stm->fetchALL(PDO::FETCH_ASSOC);
	$threaddata = array();
	$threadids = array();

	foreach($result as $line) {
		if (!$isteacher && in_array($line['forumid'], $forumhidden)) { continue; }
		$threaddata[$line['id']] = $line;
		$threadids[] = $line['id'];
	}
	if (count($threadids)==0) {
		echo 'No results';
	} else {
		$limthreads = implode(',', array_map('intval', $threadids));
    	$query = "SELECT threadid,COUNT(id) AS postcount,MAX(postdate) AS maxdate FROM imas_forum_posts ";
		$query .= "WHERE threadid IN ($limthreads) GROUP BY threadid";
		$stm = $DBH->query($query);

		$postcount = array();
		$maxdate = array();
		while ($row = $stm->fetch(PDO::FETCH_NUM)) {
			$postcount[$row[0]] = $row[1] - 1;
			$maxdate[$row[0]] = $row[2];
		}
		arsort($maxdate);
		echo '<table class=forum><thead>';
		echo '<tr><th>Topic</th><th>Started By</th><th>Forum</th><th>Replies</th><th>Views</th><th>Last Post Date</th></tr></thead><tbody>';
		foreach ($maxdate as $tid=>$date) {
			$line = $threaddata[$tid];
			if (isset($postcount[$line['id']])) {
				$posts = $postcount[$line['id']];
				$lastpost = tzdate("F j, Y, g:i a",$maxdate[$line['id']]);
			} else {
				$posts = 0;
				$lastpost = '';
			}
			echo "<tr id=\"tr" . Sanitize::onlyInt($line['id']) . "\" ";
			if ($line['tagged']==1) {echo 'class="tagged"';}
			echo "><td>";
			echo '<div class=flexgroup><span style="flex-grow:1">';
			echo "<b><a class=\"threadlink\" href=\"posts.php?cid=$cid&forum=" . Sanitize::encodeUrlParam($line['forumid']) . "&thread=" . Sanitize::encodeUrlParam($line['id']) . "&type=threadsearch&page=1\">" . Sanitize::encodeStringForDisplay($line['subject']) . "</a></b></span>";

			if ($line['tag']!='') { //category tags
				echo '<span class="forumcattag">' . Sanitize::encodeStringForDisplay($line['tag']) . '</span> ';
			}

			echo '<button type=button class="plain nopad" onclick="toggletagged('.Sanitize::onlyInt($line['id']).');" role="switch" aria-checked="'.($line['tagged']==1?'true':'false').'" aria-label="'._('Tag post').'">';
			if ($line['tagged']==1) {
				echo "<img class=\"pointer\" id=\"tag".Sanitize::onlyInt($line['id'])."\" src=\"$staticroot/img/flagfilled.svg\" alt=\"\"/>";
			} else {
				echo "<img class=\"pointer\" id=\"tag".Sanitize::onlyInt($line['id'])."\" src=\"$staticroot/img/flagempty.svg\" alt=\"\"/>";
			}
			echo '</button>';

			if ($isteacher) { 
				echo '<span class="dropdown">';
				echo '<a tabindex=0 class="dropdown-toggle" id="dropdownMenu'.Sanitize::onlyInt($line['id']).'" data-toggle="dropdown" aria-haspopup="true" aria-expanded="false">';
				echo ' <img src="'.$staticroot.'/img/gears.svg" class="mida" alt="Options"/>';
				echo '</a>';
				echo '<ul class="dropdown-menu" role="menu" aria-labelledby="dropdownMenu'.Sanitize::onlyInt($line['id']).'">';
				echo "<li><a href=\"thread.php?cid=$cid&forum=". Sanitize::onlyInt($line['forumid'])."&move=". Sanitize::onlyInt($line['id']) ."\">Move</a></li> ";
				echo "<li><a href=\"thread.php?cid=$cid&forum=". Sanitize::onlyInt($line['forumid'])."&modify=" .Sanitize::onlyInt($line['id'])."\">Modify</a></li> ";
				echo "<li><a href=\"thread.php?cid=$cid&forum=". Sanitize::onlyInt($line['forumid'])."&remove=".Sanitize::onlyInt($line['id'])."\">Remove</a></li>";
				echo '</ul></span>';
			}

			echo "</div></td>";

			if ($line['isanon']==1) {
				$name = "Anonymous";
			} else {
				$name = "{$line['LastName']}, {$line['FirstName']}";
			}
			echo "<td><span class='pii-full-name'>" . Sanitize::encodeStringForDisplay($name);
			echo "</span></td>\n";
			echo "<td class=\"c\"><a href=\"thread.php?cid=$cid&forum=" . Sanitize::encodeStringForDisplay($line['forumid']) . "\">" . Sanitize::encodeStringForDisplay($line['name']) . "</a></td>";
			echo "<td class=c>$posts</td><td class=c>" . Sanitize::encodeStringForDisplay($line['views']) . " </td><td class=c>$lastpost ";
			echo "</td></tr>\n";
		}
		echo '</tbody></table>';
		echo '<script>ForumThreadCache.seedFromPage({type: "threadsearch", tagfilter: "", numpages: 1});</script>';
	}




} else if ($searchtype == 'posts') {
	//doing a search of all posts
	if (!isset($CFG['CPS']['itemicons'])) {
	   $itemicons = array('web'=>'web.png', 'doc'=>'doc.png', 'wiki'=>'wiki.png',
		'html'=>'html.png', 'forum'=>'forum.png', 'pdf'=>'pdf.png',
		'ppt'=>'ppt.png', 'zip'=>'zip.png', 'png'=>'image.png', 'xls'=>'xls.png',
		'gif'=>'image.png', 'jpg'=>'image.png', 'bmp'=>'image.png',
		'mp3'=>'sound.png', 'wav'=>'sound.png', 'wma'=>'sound.png',
		'swf'=>'video.png', 'avi'=>'video.png', 'mpg'=>'video.png',
		'nb'=>'mathnb.png', 'mws'=>'maple.png', 'mw'=>'maple.png');
	 } else {
	   $itemicons = $CFG['CPS']['itemicons'];
	 }
	require_once "../includes/filehandler.php";
	$now = time();
	if ($searchstr != '') {
		$searchstr = trim(str_replace(' and ', ' ',$searchstr));
		$searchterms = explode(" ", $searchstr);
		$searchlikesarr = array();
		foreach ($searchterms as $t) {
			$searchlikesarr[] = '(imas_forum_posts.message LIKE ? OR imas_forum_posts.subject LIKE ? OR imas_users.LastName LIKE ?)';
		}
		$searchlikes = implode(' AND ', $searchlikesarr);
	}
	$query = "SELECT imas_forums.id AS forumid,imas_forum_posts.id,imas_forum_posts.threadid,imas_forum_posts.subject,imas_forum_posts.message,imas_users.FirstName,imas_users.LastName,imas_forum_posts.postdate,imas_forums.name,imas_forum_posts.files,imas_forum_posts.isanon ";
	$query .= "FROM imas_forum_posts JOIN imas_forums ON imas_forum_posts.forumid=imas_forums.id ";
	$query .= "JOIN imas_users ON imas_users.id=imas_forum_posts.userid ";
	$array = array();
	if ($anyforumsgroup && !$isteacher) {
		$query .= "JOIN imas_forum_threads ON imas_forum_threads.id=imas_forum_posts.threadid AND imas_forum_threads.lastposttime<?";
		$array[] = $now;
	}
	$query .= "WHERE imas_forums.courseid=? ";
	$array[]= $cid;
	if ($searchstr != '') {
		$query .= " AND ($searchlikes) ";
		foreach ($searchterms as $t) {
			$array[] = "%$t%";
			$array[] = "%$t%";
			$array[] = "%$t%";
		}
	}
	if ($searchtag != '') {
		$query .= "AND imas_forum_posts.tag=? ";
		$array[]= $searchtag;
	}
	if (!$isteacher) {
		require_once "../includes/sectiondates.php";
		$query .= "AND " . forumOpenCondition($userid, [$cid], $now) . " AND (imas_forums.settings&16)=0 ";
	}
	if ($anyforumsgroup && !$isteacher) {
		$query .= "AND (imas_forum_threads.stugroupid=0 OR imas_forum_threads.stugroupid IN (SELECT stugroupid FROM imas_stugroupmembers WHERE userid=?)) ";
		$array[]= $userid;
	}
	$query .= " ORDER BY imas_forum_posts.postdate DESC LIMIT 200";

	$stm = $DBH->prepare($query);
	$stm->execute($array);
  $result=$stm->fetchALL(PDO::FETCH_ASSOC);
	// $result = mysql_query($query) or die("Query failed : $query " . mysql_error());
	if ($result==0) {
		echo '<p>No results</p>';
	}
	foreach ($result as $line) {
		if (!$isteacher && in_array($line['forumid'], $forumhidden)) { continue; }
		echo "<div class=block>";
		echo "<b>" . Sanitize::encodeStringForDisplay($line['subject']) ."</b>";
		echo ' (in ' . Sanitize::encodeStringForDisplay($line['name']).')';
		if ($line['isanon']==1) {
			$name = "Anonymous";
		} else {
			$name = "{$line['LastName']}, {$line['FirstName']}";
		}
		echo "<br/>Posted by: <span class='pii-full-name'>" . Sanitize::encodeStringForDisplay($name) . "</span>, ";
		echo tzdate("F j, Y, g:i a",$line['postdate']);

		echo "</div><div class=blockitems>";
		if($line['files']!='') {
			$fl = explode('@@',$line['files']);
			if (count($fl)>2) {
				echo '<p><b>Files:</b> ';//<ul class="nomark">';
			} else {
				echo '<p><b>File:</b> ';
			}
			for ($i=0;$i<count($fl)/2;$i++) {
				//if (count($fl)>2) {echo '<li>';}
				echo '<a href="'.getprivfileurl('ffiles/'.$line['id'].'/'.$fl[2*$i+1]).'" target="_blank">';
				$extension = ltrim(strtolower(strrchr($fl[2*$i+1],".")),'.');
				if (isset($itemicons[$extension])) {
					echo "<img alt=\"".Sanitize::encodeStringForDisplay($extension)."\" src=\"$staticroot/img/{$itemicons[$extension]}\" class=\"mida\"/> ";
				} else {
					echo "<img alt=\"doc\" src=\"$staticroot/img/doc.png\" class=\"mida\"/> ";
				}
				echo Sanitize::encodeStringForDisplay($fl[2*$i]) . '</a> ';
				//if (count($fl)>2) {echo '</li>';}
			}
			//if (count($fl)>2) {echo '</ul>';}
			echo '</p>';
		}
		echo Sanitize::outgoingHtml(filter($line['message']));
		echo "<p><a href=\"posts.php?cid=" . Sanitize::courseId($cid) . "&forum=" . Sanitize::onlyInt($line['forumid']) . "&thread=" . Sanitize::onlyInt($line['threadid']) . "&type=postsearch\">Show full thread</a></p>";
		echo "</div>\n";
	}

} else {
	if (count($forumdata)==0) {
		if ($isteacher) {
			echo '<p>There are no forums in this class yet.  You can add forums from the course page.</p>';
		} else {
			echo '<p>There are no active forums at this time.</p>';
		}
	} else {
	//default display

?>
	<table class=forum>
	<thead>
	<tr><th>Forum Name</th><th>Threads</th><th>Last Post Date</th></tr>
	</thead>
	<tbody>
<?php
	$query = "SELECT imas_forums.id,COUNT(imas_forum_threads.id),MAX(imas_forum_threads.lastposttime) FROM imas_forums LEFT JOIN imas_forum_threads ON ";
	$query .= "imas_forums.id=imas_forum_threads.forumid AND imas_forum_threads.lastposttime<:now ";
	$query .= "WHERE imas_forums.courseid=:courseid ";
	$qarr = array(':now'=>$now, ':courseid'=>$cid);
	if ($anyforumsgroup && !isset($teacherid)) {
		$query .= "AND (imas_forum_threads.stugroupid=0 OR imas_forum_threads.stugroupid IN (SELECT stugroupid FROM imas_stugroupmembers WHERE userid=:userid )) ";
		$qarr[':userid']=$userid;
	}
	$query .= "GROUP BY imas_forums.id";
	$stm = $DBH->prepare($query);
	$stm->execute($qarr);
	$result=$stm->fetchALL(PDO::FETCH_NUM);
	foreach ($result as $row) {
		$threadcount[$row[0]] = $row[1];
		$maxdate[$row[0]] = $row[2];
	}

	/*
	// This query was very slow, and we don't really need to report the number of posts

	$query = "SELECT imas_forums.id,COUNT(imas_forum_posts.id) AS postcount,MAX(imas_forum_posts.postdate) AS maxdate FROM imas_forums LEFT JOIN imas_forum_posts ON ";
	$query .= "imas_forums.id=imas_forum_posts.forumid ";
	if ($anyforumsgroup && !isset($teacherid)) {
		$query .= "LEFT JOIN imas_forum_threads ON imas_forum_posts.threadid=imas_forum_threads.id ";
	}
	$query .= "WHERE imas_forums.courseid=:courseid ";
	$qarr = array(':courseid'=> $cid);
	if ($anyforumsgroup && !isset($teacherid)) {
		$query .= "AND (imas_forum_threads.stugroupid=0 OR imas_forum_threads.stugroupid IN (SELECT stugroupid FROM imas_stugroupmembers WHERE userid=:userid )) ";
		$qarr[':userid']=$userid;
	}
	$query .= "GROUP BY imas_forums.id";
	$stm = $DBH->prepare($query);
	$stm->execute($qarr);

	// $result = mysql_query($query) or die("Query failed : $query " . mysql_error());
	$result=$stm->fetchALL(PDO::FETCH_NUM);
	foreach ($result as $row){
		$postcount[$row[0]] = $row[1];
		$maxdate[$row[0]] = $row[2];
	}
	*/

	$query = "SELECT imas_forums.id, COUNT(imas_forum_threads.id) FROM imas_forum_threads ";
	$query .= "JOIN imas_forums ON imas_forum_threads.forumid=imas_forums.id AND imas_forums.courseid=:courseid ";
	$query .= "LEFT JOIN imas_forum_views as mfv ON mfv.threadid=imas_forum_threads.id AND mfv.userid=:userid ";
	$query .= "WHERE imas_forum_threads.lastposttime<:now  AND imas_forum_threads.lastposttime>:old ";
	$query .= "AND (imas_forum_threads.lastposttime>mfv.lastview OR (mfv.lastview IS NULL)) ";
	$array = array(':now'=>$now, ':old'=>$now - 365*24*60*60, ':courseid'=>$cid, ':userid'=>$userid);
	if ($anyforumsgroup && !isset($teacherid)) {
		$query .= "AND (imas_forum_threads.stugroupid=0 OR imas_forum_threads.stugroupid IN (SELECT stugroupid FROM imas_stugroupmembers WHERE userid=:userid )) ";
		$array[':userid']=$userid;
	}
	$query .= "GROUP BY imas_forums.id";
	$stm = $DBH->prepare($query);
	$stm->execute($array);
	$result=$stm->fetchALL(PDO::FETCH_NUM);
	foreach($result as $row) {
		$newcnt[$row[0]] = $row[1];
	}

	foreach ($forumcourseorder as $forumid) {
		if (!isset($forumdata[$forumid])) { continue; }
		$forumblockhidden = in_array($forumid, $forumhidden);
		$line = $forumdata[$forumid];

		if (!$isteacher && (!($line['avail']==2 || ($line['avail']==1 && $line['startdate']<$now && $line['enddate']>$now)) || $forumblockhidden)) {
				continue;
		}
		echo "<tr><td>";
		echo '<div class="flexrow"><span style="flex-grow:1">';
        if (($line['avail']==2 || ($line['avail']==1 && $line['startdate']<$now && $line['enddate']>$now)) && !$forumblockhidden) {
            echo '<b>';
        } else {
            echo '<i>';
        }
        echo "<a href=\"thread.php?cid=$cid&forum={$line['id']}\">".Sanitize::encodeStringForDisplay($line['name'])."</a></b> ";
        if (($line['avail']==2 || ($line['avail']==1 && $line['startdate']<$now && $line['enddate']>$now)) && !$forumblockhidden) {
            echo '</b>';
        } else {
            echo '</i> <i class="small info">'._('Hidden').'</i> ';
        }
		if (!empty($newcnt[$line['id']])) {
			 echo "<a href=\"thread.php?cid=$cid&forum=" . Sanitize::onlyInt($line['id']) . "&type=new\" class=noticetext >New Posts (" . Sanitize::encodeStringForDisplay($newcnt[$line['id']]) . ")</a>";
		}
		echo '</span>';
		if ($isteacher) {
			echo '<span>';
			echo "<a href=\"../course/addforum.php?cid=$cid&id={$line['id']}\">Modify</a> ";
			echo '</span>';
        }
		echo "</div></td>\n";
		if (isset($threadcount[$line['id']]) && $threadcount[$line['id']] > 0) {
			$threads = $threadcount[$line['id']];
			//$posts = $postcount[$line['id']];
			$lastpost = tzdate("F j, Y, g:i a",$maxdate[$line['id']]);
		} else {
			$threads = 0;
			//$posts = 0;
			$lastpost = '';
		}
		echo "<td class=c>" . Sanitize::onlyInt($threads) . "</td><td class=c>" . Sanitize::encodeStringForDisplay($lastpost) . "</td></tr>\n";
	}
?>
	</tbody>
	</table>
<?php
	}
}
	require_once "../footer.php";
?>
