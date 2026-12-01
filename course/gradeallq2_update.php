<?php
// IMathAS: save handler for course/gradeallq2.php's "grade all of one
// question" gradebook page. 'question'-scope CSRF token; validate.php 403s
// it on $CFG['sandbox-domain']. Reached by gradeallq2.php's form POST, or
// its quicksave() ajax (&quick=true), both from the main domain - question
// content there renders in a sandboxed frame that holds no token.

$init_csrfp_scope = 'question';
require_once "../init.php";
require_once "../assess2/AssessInfo.php";
require_once "../assess2/AssessRecord.php";

$isteacher = isset($teacherid);
$istutor = isset($tutorid);
if (!$isteacher && !$istutor) {
	echo "You need to log in as a teacher or tutor to access this page";
	exit;
}

$cid = Sanitize::courseId($_GET['cid']);
$stu = $_GET['stu'];
$aid = Sanitize::onlyInt($_GET['aid']);
$qid = Sanitize::onlyInt($_GET['qid']);
if (isset($_GET['page'])) {
	$page = intval($_GET['page']);
} else {
	$page = -1;
}

$stm = $DBH->prepare("SELECT courseid,tutoredit,ver FROM imas_assessments WHERE id=:id");
$stm->execute(array(':id'=>$aid));
list($assesscourseid,$tutoredit,$aver) = $stm->fetch(PDO::FETCH_NUM);
if ($assesscourseid != $cid) {
	echo "Invalid assessment ID";
	exit;
}
if ($aver==1) {
	echo "Wrong page - use gradeallq.php for older assessments";
	exit;
}
if ($istutor && $tutoredit==2) {
	echo "You do not have access to update scores for this assessment";
	exit;
}
$canedit = ($isteacher || ($istutor && ($tutoredit&1)==1));
if (!$canedit) {
	echo "You do not have access to update scores for this assessment";
	exit;
}

// Load new assess info class
$assess_info = new AssessInfo($DBH, $aid, $cid, false);
$assess_info->loadQuestionSettings($qid, true, false);
$ptsposs = $assess_info->getQuestionSetting($qid, 'points_possible');

// allscores and allfeedbacks are indexed by userid
$allscores = array();
$allfeedbacks = array();
$grpscores = array();
$grpfeedbacks = array();
$locs = array();
foreach ($_POST as $k=>$v) {
	if (strpos($k,'-')!==false) {
		$kp = explode('-',$k);
		if ($kp[0]=='ud') {
			//ud-userid-ver-qn-pn
			$orig = $_POST['os-'.$kp[1].'-'.$kp[2].'-'.$kp[3].'-'.$kp[4]];
			if ($v != $orig) {
				if ($v=='N/A') {
					$allscores[$kp[1]][$kp[2].'-'.$kp[3]][$kp[4]] = -1;
				} else {
					$allscores[$kp[1]][$kp[2].'-'.$kp[3]][$kp[4]] = floatval($v);
				}
			}
		} else if ($kp[0]=='fb') {
			//fb-ver-qn-userid
			if ($v=='' || $v=='<p></p>') {
				$v = '';
			}
			$allfeedbacks[$kp[3]][$kp[1].'-'.$kp[2]] = $v;
		}
	}
}

if (isset($_POST['onepergroup']) && $_POST['onepergroup']==1) {
	foreach ($_POST['groupuid'] as $grp=>$uid) {
		if (isset($allscores[$uid])) {  // may not be set if score didn't change
			$grpscores[$grp] = $allscores[$uid];
		}
		$grpfeedbacks[$grp] = $allfeedbacks[$uid];
	}
	$onepergroup = true;
} else {
	$onepergroup = false;
}
$DBH->beginTransaction();
$query = "SELECT imas_users.LastName,imas_users.FirstName,imas_assessment_records.* FROM imas_users,imas_assessment_records ";
$query .= "WHERE imas_assessment_records.userid=imas_users.id AND imas_assessment_records.assessmentid=:assessmentid ";
if ($page != -1 && !$onepergroup && isset($_POST['userid'])) {
	$query .= " AND imas_users.id=:userid ";
}
$query .= "ORDER BY imas_users.LastName,imas_users.FirstName FOR UPDATE";

$stm = $DBH->prepare($query);
if ($page != -1 && !$onepergroup && isset($_POST['userid'])) {
	$stm->execute(array(':assessmentid'=>$aid, ':userid'=>$_POST['userid']));
} else {
	$stm->execute(array(':assessmentid'=>$aid));
}
$cnt = 0;
$updatedata = array();
$changesToLog = array();

require_once "../includes/checkdata.php";
while($line=$stm->fetch(PDO::FETCH_ASSOC)) {
	if (isset($tutorid) && !tutor_can_access_user($line['userid'], $cid)) { continue; }
	
	$GLOBALS['assessver'] = $line['ver'];

	if ((!$onepergroup && (isset($allscores[$line['userid']]) || isset($allfeedbacks[$line['userid']]))) ||
		($onepergroup && (isset($grpscores[$line['agroupid']]) || isset($grpfeedbacks[$line['agroupid']])))
	) {
		$assess_record = new AssessRecord($DBH, $assess_info, false);
		$assess_record->setRecord($line);

		// AssessRecord functions expect score scores in form 'scored-qn-pn',
		// and feedbacks in form 'scored-qn'
		$scoresToSet = array();
		$feedbackToSet = array();
		$allQns = array();
		if ($onepergroup) {
			if ($line['agroupid']==0) { continue;}
			if (isset($grpscores[$line['agroupid']])) {
				foreach ($grpscores[$line['agroupid']] as $loc=>$sv) {
					$allQns[] = $loc;
					foreach($sv as $pn=>$spv) {
						$scoresToSet[$loc.'-'.$pn] = $spv;
					}
				}
			}
			if (isset($grpfeedbacks[$line['agroupid']])) {
				foreach ($grpfeedbacks[$line['agroupid']] as $loc=>$sv) {
					$allQns[] = $loc;
					$feedbackToSet[$loc] = $sv;
				}
			}
		} else {
			if (isset($allscores[$line['userid']])) {
				foreach ($allscores[$line['userid']] as $loc=>$sv) {
					$allQns[] = $loc;
					foreach($sv as $pn=>$spv) {
						$scoresToSet[$loc.'-'.$pn] = $spv;
					}
				}
			}
			if (isset($allfeedbacks[$line['userid']])) {
				foreach ($allfeedbacks[$line['userid']] as $loc=>$sv) {
					$allQns[] = $loc;
					$feedbackToSet[$loc] = $sv;
				}
			}
		}

		$adjustedScores = $assess_record->convertGbScoreOverrides($scoresToSet, $ptsposs);
		$adjustedFeedbacks = $assess_record->convertGbFeedbacks($feedbackToSet);
		$changes = $assess_record->setGbScoreOverrides($adjustedScores);
		$assess_record->setGbFeedbacks($adjustedFeedbacks);
		$manuallastchange = null;
		if (!empty($_POST['domanualrelease'])) {
			if ($assess_record->setManuallyReleased(true)) {
				$changes['manually_released'] = 1;
				$manuallastchange = $assess_record->getLastChange();
			}
		}

		if (count($adjustedScores) > 0 ||
			count($adjustedFeedbacks) > 0 ||
			!empty($changes['manually_released'])
		) {
			$assess_record->saveRecord();
		}

		if (!empty($changes)) {
			$changesToLog[$line['userid']] = $changes;
		}

		// Normally it'd only make sense to update LTI scores that changed. But
		// this is a common trick to force score resends, so until another way
		// is added, this is removed:  count($adjustedScores) > 0 &&
		if (strlen($line['lti_sourcedid'])>1) {
			//update LTI score
			require_once "../includes/ltioutcomes.php";
			$gbscore = $assess_record->getGbScore();
			calcandupdateLTIgrade($line['lti_sourcedid'],$aid,$line['userid'],$gbscore['gbscore'],true, -1, !empty($changes['manually_released']), $manuallastchange);
		}
	}
}

if (count($changesToLog)>0) {
	TeacherAuditLog::addTracking(
		$cid,
		"Change Grades",
		$aid,
		array(
			'qid'=>$qid,
			'changes'=>$changesToLog
		)
	);
}
$DBH->commit();

if (isset($_GET['quick'])) {
	echo "saved";
} else if ($page == -1 || isset($_POST['islaststu'])) {
	if ($page == -1 && !empty($_POST['prevqid'])) {
		$redirectUrl = $GLOBALS['basesiteurl'] . "/course/gradeallq2.php?"
			. Sanitize::generateQueryStringFromMap(array('stu' => $stu, 'cid' => $cid, 'aid' => $aid,
			'qid' => intval($_POST['prevqid']), 'r' => Sanitize::randomQueryStringParam(),));
	} else if ($page == -1 && !empty($_POST['nextqid'])) {
		$redirectUrl = $GLOBALS['basesiteurl'] . "/course/gradeallq2.php?"
			. Sanitize::generateQueryStringFromMap(array('stu' => $stu, 'cid' => $cid, 'aid' => $aid,
			'qid' => intval($_POST['nextqid']), 'r' => Sanitize::randomQueryStringParam(),));
	} else {
		$redirectUrl = $GLOBALS['basesiteurl'] . "/course/gb-itemanalysis2.php?"
			. Sanitize::generateQueryStringFromMap(array('stu' => $stu, 'cid' => $cid, 'aid' => $aid,
				'r' => Sanitize::randomQueryStringParam(),));
	}
	header('Location: ' . $redirectUrl);
} else {
	$page++;
	$redirectUrl = $GLOBALS['basesiteurl'] . "/course/gradeallq2.php?"
		. Sanitize::generateQueryStringFromMap(array('stu' => $stu, 'cid' => $cid, 'aid' => $aid,
		'qid' => $qid, 'page' => $page, 'r' => Sanitize::randomQueryStringParam(),));
	header('Location: ' . $redirectUrl);
}
