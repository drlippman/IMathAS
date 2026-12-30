<?php
//IMathAS:  Question Preview
//(c) 2006 David Lippman

/*** master php includes *******/
$init_csrfp_scope = 'question';
require_once "../init.php";
require_once '../assess2/AssessStandalone.php';
require_once '../includes/questiondrafts.php';

$assessver = 2;
$courseUIver = 2;
$assessUIver = 2;
$inQuestionTesting = true;

 //set some page specific variables and counters
$overwriteBody = 0;
$body = "";
$pagetitle = _("Test Question");
$asid = 0;
$a11ymode = 0;

	//CHECK PERMISSIONS AND SET FLAGS
if ($myrights<20) {
 	$overwriteBody = 1;
	$body = _("You need to log in as a teacher to access this page");
} else {
	//data manipulation here
    $useeditor = "noinit";

    $cid = Sanitize::courseId($_GET['cid'] ?? 0);

    $isadmin = ($cid === 'admin' && $myrights == 100);
    $isgrpadmin = ($cid === 'admin' && $myrights >= 75);
    if (!empty($adminasteacher)) {
        if ($myrights == 100) {
            $isadmin = true;
        } else if ($myrights == 75) {
            $isgrpadmin = true;
        }
    }
    
	if (isset($_GET['a11ymode'])) {
		$a11ymode = intval($_GET['a11ymode']);
		if ($a11ymode > 0) {
			$origa11ysettings = [$_SESSION['userprefs']['graphdisp'], $_SESSION['userprefs']['drawentry'], $_SESSION['userprefs']['useeqed']];
			if (($a11ymode&1) == 1) {
				$_SESSION['userprefs']['graphdisp'] = 0;
				$_SESSION['userprefs']['useeqed'] = 0;
				$_SESSION['graphdisp'] = 0;
			}
			if (($a11ymode&2) == 2) {
				$_SESSION['userprefs']['drawentry'] = 0;
			}
		}
	}
  if (isset($_POST['a11yreview'])) {
	if (empty($_GET['qsetid'])) {
		exit;
	}
    if ($_POST['a11yreview'] === 'remove') {
      $query = 'DELETE FROM imas_a11yreviews WHERE qsetid=? AND userid=?';
      $stm = $DBH->prepare($query);
      $stm->execute([intval($_GET['qsetid']), $userid]);
    } else {
      $query = 'INSERT INTO imas_a11yreviews (qsetid,userid,review) VALUES (?,?,?)
        ON DUPLICATE KEY UPDATE review=VALUES(review)';
      $stm = $DBH->prepare($query);
      $stm->execute([intval($_GET['qsetid']), $userid, intval($_POST['a11yreview'])]);
    }
	$query = 'SELECT 
		SUM(CASE WHEN review=1 THEN 1 ELSE 0 END) AS positive_reviews,
		SUM(CASE WHEN review=0 THEN 1 ELSE 0 END) AS negative_reviews 
		FROM imas_a11yreviews WHERE qsetid=?';
	$stm = $DBH->prepare($query);
	$stm->execute([intval($_GET['qsetid'])]);
	$line = $stm->fetch(PDO::FETCH_ASSOC);
	$stm = $DBH->prepare('UPDATE imas_questionset SET a11ystatus=? WHERE id=?');
	$stm->execute([
		($line['positive_reviews']>0?1:0) + ($line['negative_reviews']>0?2:0)
		, intval($_GET['qsetid'])
	]);
    echo 'DONE';
    exit;
  }
    if (!empty($_POST['dellibitems']) && $myrights == 100) {
        $libid = $_POST['libid'];
        $uid = $_POST['uid'];
        $query = 'UPDATE imas_library_items SET deleted=1,lastmoddate=? 
            WHERE libid=? AND ownerid=?';
        $stm = $DBH->prepare($query);
        $stm->execute(array(time(), $libid, $uid));
        
        //now, resolve any unassigned issues
        //first, try to undelete the unassigned library item for any question with no undeleted library items
        $query = "UPDATE imas_library_items AS ili JOIN (SELECT qsetid FROM imas_library_items GROUP BY qsetid HAVING min(deleted)=1) AS tofix ON ili.qsetid=tofix.qsetid ";
        $query .= "JOIN imas_questionset AS iq ON ili.qsetid=iq.id ";
        $query .= "SET ili.deleted=0,ili.lastmoddate=".time()." WHERE ili.libid=0 AND iq.deleted=0";
        $stm = $DBH->query($query);
        
        //if any still have no undeleted library items, then they must not have an unassigned entry to undelete, so add it
        $query = "INSERT INTO imas_library_items (libid,qsetid,ownerid,junkflag,deleted,lastmoddate) ";
        $query .= "(SELECT 0,ili.qsetid,iq.ownerid,0,0,iq.lastmoddate FROM imas_library_items AS ili JOIN imas_questionset AS iq ON iq.id=ili.qsetid WHERE iq.deleted=0 GROUP BY ili.qsetid HAVING min(ili.deleted)=1)";
        $stm = $DBH->query($query);
    
        echo 'OK';
        exit;
    }

	if (isset($_GET['onlychk']) && $_GET['onlychk']==1) {
		$onlychk = 1;
	} else {
		$onlychk = 0;
	}
	$qsetid = Sanitize::onlyInt($_GET['qsetid'] ?? 0);
	$draftid = Sanitize::onlyInt($_GET['draftid'] ?? 0);
	$isNewDraft = false;
	$viewingDraft = false;
	$activeDraft = null;
	$draftLiveChanged = false;
	$draftUsedByOthers = false;
	$resultLibNames = null;

	if (($_GET['draftmsg'] ?? '') === 'discarded_new') {
		$overwriteBody = 1;
		$body = '<div class="draft-notice-ok" role="status"><strong>' . _('New question draft discarded.') . '</strong></div>'
			. '<p><button type="button" onclick="window.close()">' . _('Close Window') . '</button></p>';
	} else if (empty($qsetid) && empty($draftid)) {
		echo 'Missing qsetid';
		exit;
	} else {

	// Handle Publish / Discard draft actions from preview banner
	if (!empty($_POST['publishdraft'])) {
		header('Content-Type: application/json; charset=utf-8');
		if ($draftid > 0 && $qsetid === 0) {
			$res = qdraft_publish_by_id($DBH, $draftid, $userid, $groupid, $myrights, $isadmin, $isgrpadmin);
		} else {
			$res = qdraft_publish($DBH, $qsetid, $userid, $groupid, $myrights, $isadmin, $isgrpadmin);
		}
		echo json_encode($res);
		exit;
	}
	if (!empty($_POST['discarddraft'])) {
		header('Content-Type: application/json; charset=utf-8');
		if ($draftid > 0 && $qsetid === 0) {
			$ok = qdraft_discard_by_id($DBH, $draftid, $userid);
			echo json_encode(['ok' => $ok, 'isNew' => true, 'error' => $ok ? '' : _('Draft not found.')]);
		} else {
			$perm = qdraft_can_edit($DBH, $qsetid, $userid, $groupid, $myrights, $isadmin, $isgrpadmin);
			if ($perm === false) {
				echo json_encode(['ok' => false, 'error' => _('You do not have permission to modify this question.')]);
			} else {
				qdraft_discard($DBH, $qsetid, $userid);
				echo json_encode(['ok' => true, 'isNew' => false]);
			}
		}
		exit;
	}
	if (isset($_GET['formn']) && isset($_GET['loc'])) {
		$formn = Sanitize::encodeStringForJavascript($_GET['formn']);
		$loc = Sanitize::encodeStringForJavascript($_GET['loc']);
		if (isset($_GET['checked']) || isset($_GET['usecheck'])) {
			$chk = "&checked=0";
		} else {
			$chk = '';
		}
		if ($onlychk==1) {
		  $page_onlyChkMsg = "var prevnext = window.opener.getnextprev('$formn','$loc',true);";
		} else {
		  $page_onlyChkMsg = "var prevnext = window.opener.getnextprev('$formn','$loc');";
		}
	}

	if ($draftid > 0 && $qsetid === 0) {
		$activeDraft = qdraft_get_by_id($DBH, $draftid, $userid);
		if ($activeDraft === null) {
			$overwriteBody = 1;
			$body = '<div class="draft-info-bar" role="status">' . _('Draft not found (it may have already been saved to live or discarded).') . '</div>';
		} else if ((int) $activeDraft['qsetid'] > 0) {
			header('Location: ' . $GLOBALS['basesiteurl'] . '/course/testquestion2.php?cid=' . $cid . '&qsetid=' . (int) $activeDraft['qsetid'] . '&draft=1');
			exit;
		} else {
			$isNewDraft = true;
			$viewingDraft = true;
			$requestedDraft = true;
			$isquestionauthor = true;
			$liveLastMod = 0;
			$mya11yreview = false;
			$line = qdraft_build_new_line($DBH, $activeDraft, $userid);
			$pagetitle = _("[DRAFT] ") . _("Test Question");
		}
	} else {
  $query = "SELECT imas_users.email,imas_questionset.*, ";
  $query .= 'COUNT(CASE WHEN imas_a11yreviews.review=1 THEN 1 END) AS positive_reviews,';
  $query .= 'COUNT(CASE WHEN imas_a11yreviews.review=0 THEN 1 END) AS negative_reviews ';
  $query .= "FROM imas_questionset JOIN imas_users ON imas_users.id=imas_questionset.ownerid ";
  $query .= "LEFT JOIN imas_a11yreviews ON imas_questionset.id=imas_a11yreviews.qsetid ";
  $query .= "WHERE imas_questionset.id=:id GROUP BY imas_questionset.id";
  $stm = $DBH->prepare($query);
  $stm->execute(array(':id'=>$qsetid));
  $line = $stm->fetch(PDO::FETCH_ASSOC);
  if ($line === false) {
    echo _('Invalid question ID');
    exit;
  }
  $isquestionauthor = ($line['ownerid'] == $userid);
  $liveLastMod = (int) $line['lastmoddate'];
  $requestedDraft = !empty($_GET['draft']);
  $draftPerm = qdraft_can_edit($DBH, $qsetid, $userid, $groupid, $myrights, $isadmin, $isgrpadmin);
  if ($draftPerm !== false) {
    $activeDraft = qdraft_get($DBH, $qsetid, $userid);
    if ($activeDraft !== null && $requestedDraft) {
      $viewingDraft = true;
      $draftLiveChanged = ($activeDraft['base_lastmoddate'] > 0 && $liveLastMod > (int) $activeDraft['base_lastmoddate']);
      $draftUsedByOthers = qdraft_is_used_by_others($DBH, $qsetid, $userid);
      $line = qdraft_apply_to_line($line, $activeDraft, $DBH);
      $pagetitle = _("[DRAFT] ") . _("Test Question");
    }
  }
  $mya11yreview = false;
  if ($line['positive_reviews']>0 || $line['negative_reviews']>0) {
    $stm = $DBH->prepare('SELECT review FROM imas_a11yreviews WHERE qsetid=? AND userid=?');
    $stm->execute([$qsetid, $userid]);
    $mya11yreview = $stm->fetchColumn(0);
  }
	}

  if ($overwriteBody == 0) {
  $a2 = new AssessStandalone($DBH);
  $a2->setQuestionData($line['id'], $line);

  $hasSeqParts = preg_match('~(<p[^>]*>(<[^>]*>)*|\\n\s*\\n|<br\s*/?><br\s*/?>)\s*///+\s*((<[^>]*>)*</p[^>]*>|\\n\s*\\n|<br\s*/?><br\s*/?>)~', $line['qtext']);

  $qn = 27;  //question number to use during testing
  if (isset($_POST['state'])) {
    $state = json_decode($_POST['state'], true);
    $seed = intval($state['seeds'][$qn]);
  } else {
    if (isset($_GET['seed'])) {
  		$seed = Sanitize::onlyInt($_GET['seed']);
  	} else {
  		$seed = rand(0,10000);
  	}
    $state = array(
      'seeds' => array($qn => $seed),
      'qsid' => array($qn => $qsetid),
      'stuanswers' => array(),
      'stuanswersval' => array(),
      'scorenonzero' => array(($qn+1) => -1),
      'scoreiscorrect' => array(($qn+1) => -1),
      'partattemptn' => array($qn => array()),
      'rawscores' => array($qn => array()),
	  'useda11yalt' => array($qn => false)
    );
  }
  $a2->setState($state);

	if (isset($_POST['toscoreqn'])) {
    $toscoreqn = json_decode($_POST['toscoreqn'], true);
    $parts_to_score = array();
    if (isset($toscoreqn[$qn])) {
      foreach ($toscoreqn[$qn] as $pn) {
        $parts_to_score[$pn] = true;
      };
    }
    $res = $a2->scoreQuestion($qn, $parts_to_score);

	$scoretot = round(array_sum($res['scores']), 2);
	$score = $scoretot . '/1';
	if (count($res['scores'])>1) {
		$weightTot = array_sum($res['answeights']);
		$scaledWeights = array_map(function($w) use ($weightTot) {
			return $weightTot>0 ? round($w/$weightTot,4) : 0;
		}, $res['answeights']);
		$score .= ' (' . implode(', ', array_map(function($score, $weight) {
			return "$score/$weight";
		}, $res['scores'], $scaledWeights)) . ')';
	} 
	$page_scoreMsg =  "<p>"._("Score on last answer: ").Sanitize::encodeStringForDisplay($score)."</p>\n";

    if (!empty($res['errors'])) {
      $page_scoreMsg .= '<ul class="small">';
      foreach ($res['errors'] as $err) {
        $page_scoreMsg .= '<li>'.Sanitize::encodeStringForDisplay($err).'</li>';
      }
      $page_scoreMsg .= '</ul>';
    }
	} else {
		$page_scoreMsg = "";
		$_SESSION['choicemap'] = array();
	}
  
	if ($isNewDraft) {
		$page_formAction = "testquestion2.php?cid=$cid&draftid=".Sanitize::encodeUrlParam($draftid);
	} else {
		$page_formAction = "testquestion2.php?cid=$cid&qsetid=".Sanitize::encodeUrlParam($qsetid);
		if ($viewingDraft) {
			$page_formAction .= "&draft=1";
		}
	}

	if (isset($_POST['usecheck'])) {
		$page_formAction .=  "&checked=".Sanitize::encodeUrlParam($_GET['usecheck']);
	} else if (isset($_GET['checked'])) {
		$page_formAction .=  "&checked=".Sanitize::encodeUrlParam($_GET['checked']);
	}
	if (isset($_GET['formn'])) {
		$page_formAction .=  "&formn=".Sanitize::encodeUrlParam($_GET['formn']);
		$page_formAction .=  "&loc=".Sanitize::encodeUrlParam($_GET['loc']);
	}
	if (isset($_GET['onlychk'])) {
		$page_formAction .=  "&onlychk=".Sanitize::encodeUrlParam($_GET['onlychk']);
	}
	if (isset($_GET['fixedseeds'])) {
		$page_formAction .=  "&fixedseeds=1";
	}
	$a11yaction = $page_formAction;
	if ($a11ymode > 0) {
		$page_formAction .= '&a11ymode='.intval($a11ymode);
	}

	$lastmod = date("m/d/y g:i a",$line['lastmoddate']);

	if (isset($CFG['AMS']['showtips'])) {
		$showtips = $CFG['AMS']['showtips'];
	} else {
		$showtips = 1;
	}
	if (isset($CFG['AMS']['eqnhelper'])) {
		$eqnhelper = $CFG['AMS']['eqnhelper'];
	} else {
		$eqnhelper = 4;
	}
	if (!$isNewDraft) {
		if (($CFG['MySQL_ver'] ?? 0) >= 8) {
			$query = 'WITH RECURSIVE ancestors AS (
			SELECT l.id, l.name, l.parent, 0 AS depth, l.id AS root_libid
			FROM imas_libraries l
			INNER JOIN imas_library_items li ON l.id = li.libid
			WHERE li.qsetid = :qsetid
				AND l.deleted = 0
				AND li.deleted = 0

			UNION ALL

			SELECT l.id, l.name, l.parent, a.depth + 1, a.root_libid
			FROM imas_libraries l
			INNER JOIN ancestors a ON l.id = a.parent
			WHERE a.parent != 0 AND a.depth < 20
			),
			breadcrumbs AS (
			SELECT root_libid AS libid,
					GROUP_CONCAT(name ORDER BY depth DESC SEPARATOR " > ") AS breadcrumb
			FROM ancestors
			GROUP BY root_libid
			)
			SELECT l.name, u.LastName, u.FirstName, l.id AS libid, u.id AS uid,
				l.userights, u.groupid,
				b.breadcrumb
			FROM imas_libraries l
			JOIN imas_library_items li ON l.id = li.libid
			JOIN imas_users u ON li.ownerid = u.id
			JOIN breadcrumbs b ON l.id = b.libid
			WHERE l.deleted = 0
			AND li.deleted = 0
			AND li.qsetid = :qsetid;';
			$resultLibNames = $DBH->prepare($query);
		} else {
			$resultLibNames = $DBH->prepare("SELECT imas_libraries.name,imas_users.LastName,imas_users.FirstName,imas_libraries.id AS libid,imas_users.id AS uid,imas_libraries.userights,imas_users.groupid FROM imas_libraries,imas_library_items,imas_users  WHERE imas_libraries.id=imas_library_items.libid AND imas_libraries.deleted=0 AND imas_library_items.deleted=0 AND imas_library_items.ownerid=imas_users.id AND imas_library_items.qsetid=:qsetid");
		}
		$resultLibNames->execute(array(':qsetid'=>$qsetid));
	}
  } // end if ($overwriteBody == 0)
	} // end else (not discarded_new / missing qsetid)
}

/******* begin html output ********/
$_SESSION['coursetheme'] = $coursetheme;
$flexwidth = true; //tells header to use non _fw stylesheet
$nologo = true;

$useeqnhelper = $eqnhelper ?? 0;
$placeinhead = '<link rel="stylesheet" type="text/css" href="'.$staticroot.'/assess2/vue/css/style.css?v='.$lastvueupdate.'" />';
$placeinhead .= '<link rel="stylesheet" type="text/css" href="'.$staticroot.'/assess2/print.css?v='.$lastvueupdate.'" media="print">';
if (!empty($CFG['assess2-use-vue-dev'])) {
  $placeinhead .= '<script src="'.$staticroot.'/mathquill/mathquill.min.js?v=122826" type="text/javascript"></script>';
  $placeinhead .= '<script src="'.$staticroot.'/javascript/drawing.js?v=121926" type="text/javascript"></script>';
  $placeinhead .= '<script src="'.$staticroot.'/javascript/AMhelpers2.js?v=121926" type="text/javascript"></script>';
  $placeinhead .= '<script src="'.$staticroot.'/javascript/eqntips.js?v=121926" type="text/javascript"></script>';
  $placeinhead .= '<script src="'.$staticroot.'/mathquill/AMtoMQ.js?v=122026" type="text/javascript"></script>';
  $placeinhead .= '<script src="'.$staticroot.'/mathquill/mqeditor.js?v=121926" type="text/javascript"></script>';
  $placeinhead .= '<script src="'.$staticroot.'/mathquill/mqedlayout.js?v=121926" type="text/javascript"></script>';
} else {
  $placeinhead .= '<script src="'.$staticroot.'/mathquill/mathquill.min.js?v=122826" type="text/javascript"></script>';
  $placeinhead .= '<script src="'.$staticroot.'/javascript/assess2_min.js?v='.$lastvueupdate.'" type="text/javascript"></script>';
}

$placeinhead .= '<script src="'.$staticroot.'/javascript/assess2supp.js?v=121926" type="text/javascript"></script>';
$placeinhead .= '<link rel="stylesheet" type="text/css" href="'.$staticroot.'/mathquill/mathquill-basic.css?v=122826">
  <link rel="stylesheet" type="text/css" href="'.$staticroot.'/mathquill/mqeditor.css?v='.$lastvueupdate.'">';
$placeinhead .= '<style>
  form > hr { border: 0; border-bottom: 1px solid #ddd;}
  .draft-banner {
    background: #fff4cc;
    border: 2px solid #d97706;
    border-left: 6px solid #b45309;
    border-radius: 4px;
    padding: 10px 14px;
    margin: 8px 0 12px 0;
    color: #1f2937;
  }
  .draft-badge {
    display: inline-block;
    background: #b45309;
    color: #fff;
    font-weight: bold;
    font-size: 0.78em;
    letter-spacing: 0.05em;
    padding: 2px 7px;
    border-radius: 3px;
    vertical-align: middle;
    margin-right: 6px;
  }
  .draft-banner-actions {
    margin-top: 8px;
    display: flex;
    flex-wrap: wrap;
    gap: 8px;
    align-items: center;
  }
  .draft-notice-ok {
    background: #ecfdf5;
    border: 1px solid #059669;
    border-left: 5px solid #047857;
    border-radius: 4px;
    padding: 8px 12px;
    margin: 8px 0 12px 0;
    color: #065f46;
  }
  .draft-info-bar {
    background: #fffbeb;
    border: 1px solid #f59e0b;
    border-radius: 4px;
    padding: 7px 12px;
    margin: 8px 0 12px 0;
  }
  .discardDraftBtn {
    color: #991b1b;
  }
</style>';
$placeinhead .= '<script>
  function draftBaseLiveUrl(msg, newQsetid) {
    var url = window.location.href
      .replace(/([?&])draft=[^&]*(&|$)/g, "$1")
      .replace(/([?&])draftid=[^&]*(&|$)/g, "$1")
      .replace(/([?&])draftmsg=[^&]*(&|$)/g, "$1")
      .replace(/[?&]+$/, "");
    if (newQsetid) {
      url = url.replace(/([?&])qsetid=[^&]*(&|$)/g, "$1").replace(/[?&]+$/, "");
      url += (url.indexOf("?") > -1 ? "&" : "?") + "qsetid=" + parseInt(newQsetid);
    }
    if (msg) {
      url += (url.indexOf("?") > -1 ? "&" : "?") + "draftmsg=" + encodeURIComponent(msg);
    }
    return url;
  }
  function publishDraftFromPreview(liveChanged) {
    if (liveChanged) {
      if (!confirm("'._('Warning: The live question was modified after this draft was started. Save this draft to live and overwrite those changes?').'")) {
        return;
      }
    }
    $("#draftActionStatus").text("'._('Saving draft to live...').'");
    $.post({
      url: window.location.href,
      data: {publishdraft: 1},
      dataType: "json"
    }).done(function(res) {
      if (res && res.ok) {
        try {
          if (window.opener && !window.opener.closed && window.opener.onDraftResolved) {
            window.opener.onDraftResolved("published", res);
          }
        } catch (e) {}
        window.location.href = draftBaseLiveUrl("published", res.isNew ? res.qsetid : 0);
      } else {
        $("#draftActionStatus").text("");
        alert((res && res.error) ? res.error : "'._('Error saving draft to live.').'");
      }
    }).fail(function() {
      $("#draftActionStatus").text("");
      alert("'._('Error saving draft to live.').'");
    });
  }
  function discardDraftFromPreview(isNew) {
    var msg = isNew
      ? "'._('Discard this unpublished new question draft? All unsaved work on this new question will be permanently deleted.').'"
      : "'._('Discard your unpublished draft and revert to the live version of this question?').'";
    if (!confirm(msg)) {
      return;
    }
    $("#draftActionStatus").text("'._('Discarding draft...').'");
    $.post({
      url: window.location.href,
      data: {discarddraft: 1},
      dataType: "json"
    }).done(function(res) {
      if (res && res.ok) {
        var wasNew = !!(isNew || res.isNew);
        try {
          if (window.opener && !window.opener.closed && window.opener.onDraftResolved) {
            window.opener.onDraftResolved(wasNew ? "discarded_new" : "discarded");
          }
        } catch (e) {}
        window.location.href = draftBaseLiveUrl(wasNew ? "discarded_new" : "discarded");
      } else {
        $("#draftActionStatus").text("");
        alert((res && res.error) ? res.error : "'._('Error discarding draft.').'");
      }
    }).fail(function() {
      $("#draftActionStatus").text("");
      alert("'._('Error discarding draft.').'");
    });
  }
  function loadNewVersion() {
    location.href = location.href.replace(/&seed=\w+/g,"");
  }
  function showAllParts(seed) {
    location.href = location.href.replace(/&seed=\w+/g,"") + "&seed=" + seed + "&showallparts=true";
  }
  function showPartSteps(seed) {
    location.href = location.href.replace(/&seed=\w+/g,"").replace(/&showallparts=\w+/,"") + "&seed=" + seed;
  }
  function changea11ymode(el) {
    let seed = document.getElementById("seed").value;
	location.href = location.href.replace(/&a11ymode=\d+/g,"") + "&seed=" + seed + "&a11ymode="+el.value;
  }  
  function dellibitems(libid,uid,el) {
      $.post({
          url: window.location.href,
          data: {dellibitems: 1, libid: libid, uid: uid}
      }).done(function(msg) {
          $(el).parent().slideUp();
      });
  }
  function makea11yreview() {
    GB_show("'._('Accessibility Review').'","a11yreview.php", 500, "auto", true);
  }
  function removea11yreview() {
    senda11yreview("remove");
  }
  function senda11yreview(val) {
    $.post({
      url: window.location.href,
      data: {a11yreview:val}
    }).done(function(msg) {
      window.location.reload();
    });
  }

  $(function() {
	if (window.opener && window.opener.setlib) {
		$("#liblist li").each(function(i,el) {
			let libid = el.id.substr(3);
			$(el).find("span").first().after(
				$("<a></a>", {href:"#", class:"small"}).text("'._('List library').'")
				  .on("click", function(e) {
				  	window.opener.setlib(libid);
					window.opener.setlibnames(this.previousElementSibling.innerText);
					e.preventDefault();
				  })
			).after(" ");
		});
 	}
  });
  </script>';
if (($a11ymode&1)==1 || ($a11ymode&4)==4) {
	$placeinhead .= '<script>
	$(function() {
		$(".questionpane > .question > .question img").each(function() {
		console.log(this);
			if (!this.hasAttribute("alt")) {
				$(this).after("<span class=\"small noticetext\"><br/>Accessibility preview note: this image has no alt text</span>");
			} else if ($(this).attr("role")=="presentation") {
				$(this).after("<span class=\"small noticetext\"><br/>Accessibility preview note: this image has been marked as decorative</span>");
			} else if ($(this).attr("alt")=="") {
				$(this).after("<span class=\"small noticetext\"><br/>Accessibility preview note: this image has blank alt text</span>");
			} else {
				var $span = $("<span class=\"small noticetext\"><br/>Accessibility preview note: this image has alt text: </span>");
				$span.append(document.createTextNode($(this).attr("alt")));
				$(this).after($span);
			}
		});
	});
	</script>
	';
}
if (($a11ymode&1)==1 || ($a11ymode&4)==4) {
	$placeinhead .= '<style>
	.questionpane > .question > .question .sr-only,
	.questionpane > .question > .question .screenreader {
		position: static;
		width: auto;
		height: auto;
		overflow: visible;
		border: 1px solid #ccc;
		padding: 5px;
		color: #666;
		display:inline-block;
	}
	.questionpane > .question > .question .sr-only::before,
	.questionpane > .question > .question .screenreader::before {
		display: block;
		color: #f33;
		content: "Accessibility preview note: This text is only visible to screenreaders";
		font-size: 70%;
	}
	</style>
	';
}
require_once "../header.php";

if ($overwriteBody==1) {
	echo $body;
} else { //DISPLAY BLOCK HERE
	$useeditor = 1;
	$brokenurl = $GLOBALS['basesiteurl'] . "/course/savebrokenqflag.php?qsetid=".Sanitize::encodeUrlParam($qsetid).'&flag=';
	?>
	<script type="text/javascript">
		var BrokenFlagsaveurl = '<?php echo $brokenurl;?>';
		function submitBrokenFlag(tagged) {
		  url = BrokenFlagsaveurl + tagged;
		  if (window.XMLHttpRequest) {
		    req = new XMLHttpRequest();
		  } else if (window.ActiveXObject) {
		    req = new ActiveXObject("Microsoft.XMLHTTP");
		  }
		  if (typeof req != 'undefined') {
		    req.onreadystatechange = function() {submitBrokenFlagDone(tagged);};
		    req.open("GET", url, true);
		    req.send("");
		  }
		}

		function submitBrokenFlagDone(tagged) {
		  if (req.readyState == 4) { // only if req is "loaded"
		    if (req.status == 200) { // only if "OK"
			    if (req.responseText=='OK') {
				    toggleBrokenFlagmsg(tagged);
			    } else {
				    alert(req.responseText);
				    alert("<?php echo _('Oops, error toggling the flag'); ?>");
			    }
		    } else {
			   alert("<?php echo _('Couldn\'t save changes:'); ?>\n"+ req.status + "\n" +req.statusText);
		    }
		  }
		}
		function toggleBrokenFlagmsg(tagged) {
			document.getElementById("brokenmsgbad").style.display = (tagged==1)?"block":"none";
			document.getElementById("brokenmsgok").style.display = (tagged==1)?"none":"block";
			if (tagged==1) {alert("<?php echo _('Make sure you also contact the question author or support so they know why you marked the question as broken'); ?>");}
		}

		$(window).on('beforeunload', function() {
			if (window.opener && !window.opener.closed  && window.opener.sethighlightrow) {
				window.opener.sethighlightrow(-1);
			}
		});
	</script>
	<?php
	if (isset($_GET['formn']) && isset($_GET['loc'])) {
		echo '<p><span id="prev"></span> <span id="next"></span> <span id="chkspan"></span> <span id="remaining"></span></p>';
		echo "<script type=\"text/javascript\">";
		echo "var numchked = -1;";
    echo "$(function() {";
		echo "if (window.opener && !window.opener.closed && window.opener.sethighlightrow && window.opener.getnextprev) {";
		echo " window.opener.sethighlightrow(\"$loc\"); ";
		echo $page_onlyChkMsg;
    echo 'var next = document.getElementById("next");';
    echo 'var prev = document.getElementById("prev");';
    echo 'var remaining = document.getElementById("remaining");';
    echo 'var chkspan = document.getElementById("chkspan");';
		echo " if (prevnext[0][1]>0){
				  prev.innerHTML = '<a href=\"testquestion2.php?cid=$cid$chk&formn=$formn&onlychk=$onlychk&loc='+prevnext[0][0]+'&qsetid='+prevnext[0][1]+'\">"._("Prev")."</a>';
			  } else {
				  prev.innerHTML = '"._("Prev")."';
			  }
			  if (prevnext[1][1]>0){
				  next.innerHTML = '<a href=\"testquestion2.php?cid=$cid$chk&formn=$formn&onlychk=$onlychk&loc='+prevnext[1][0]+'&qsetid='+prevnext[1][1]+'\">"._("Next")."</a> ';
			  } else {
				  next.innerHTML = '"._("Next")." ';
			  }
			  if (prevnext[2]!=null) {
			  	chkspan.innerHTML = ' <span id=\"numchked\">'+prevnext[2]+'</span> "._("checked")."';
				  numchked = prevnext[2];
			  }
			  if (prevnext[3]!=null) {
			  	remaining.innerHTML = ' '+prevnext[3]+' "._("remaining")."';
			  }
			}
    });
			</script>";
	}

	if (isset($_GET['checked'])) {
		echo "<p id=usecheckwrap><input type=\"checkbox\" name=\"usecheck\" id=\"usecheck\" value=\""._("Mark Question for Use")."\" onclick=\"parentcbox.checked=this.checked;togglechk(this.checked)\" ";
		echo "/> "._("Mark Question for Use")."</p>";
		echo "
		  <script type=\"text/javascript\">
		  var parentcbox = opener.document.getElementById(\"$loc\");
		  if (!parentcbox) {
		  	$('#usecheckwrap').hide();
		  } else {
		  	$('#usecheckwrap').show();
		  	document.getElementById(\"usecheck\").checked = parentcbox.checked;
		  }
		  function togglechk(ischk) {
			  if (numchked!=-1) {
				if (ischk) {
					numchked++;
				} else {
					numchked--;
				}
				document.getElementById(\"numchked\").innerHTML = numchked;
              }
              if (parentcbox) {
                  opener.$(parentcbox).trigger('change');
              }
		  }
		  </script>";
	}
	if (isset($_GET['fixedseeds'])) {
		echo "<p id=\"fixedseedbox\" style=\"display:none\">";
		echo "Seed: $seed. <input type=\"checkbox\" name=\"useinfixed\" id=\"useinfixed\" onclick=\"chguseinfixed(this.checked)\" ";
		echo "/> Include in fixed seed list</p>";
		echo '<script type="text/javascript">
		$(function() {
			var dofixed = opener.document.getElementById("fixedseedwrap").style.display;
			if (dofixed!="none") {
				var fixedseedlist = opener.document.getElementById("fixedseeds").value;
				if (fixedseedlist.match(/\b'.$seed.'\b/)) {
					$("#useinfixed").prop("checked",true);
				}
				$("#fixedseedbox").show();
			}
		});
		function chguseinfixed(state) {
			var fixedseedlist = opener.document.getElementById("fixedseeds").value;
			if (state==true) {
				if (!fixedseedlist.match(/\b'.$seed.'\b/)) {
					if (fixedseedlist=="") {
						fixedseedlist = "'.$seed.'";
					} else {
						fixedseedlist += ",'.$seed.'";
					}
				}
			} else {
				fixedseedlist = fixedseedlist.replace(/\b'.$seed.'(,|$)/,"").replace(/,$/,"");
			}
			opener.document.getElementById("fixedseeds").value = fixedseedlist;
		}
		</script>';
	}

	if ($viewingDraft) {
		echo '<div class="draft-banner" role="status">';
		if ($isNewDraft) {
			echo '<div><span class="draft-badge">' . _('NEW DRAFT PREVIEW') . '</span>';
			echo '<strong>' . _('You are previewing a new unpublished question draft.') . '</strong> ';
			if (!empty($activeDraft['lastmoddate'])) {
				echo sprintf(_('Saved %s.'), Sanitize::encodeStringForDisplay(tzdate('m/d/y g:i a', $activeDraft['lastmoddate']))) . ' ';
			}
			echo _('It has not been added to the live question bank yet.') . '</div>';
		} else {
			echo '<div><span class="draft-badge">' . _('DRAFT PREVIEW') . '</span>';
			echo '<strong>' . _('You are viewing an unpublished draft of this question.') . '</strong> ';
			if (!empty($activeDraft['lastmoddate'])) {
				echo sprintf(_('Saved %s.'), Sanitize::encodeStringForDisplay(tzdate('m/d/y g:i a', $activeDraft['lastmoddate']))) . ' ';
			}
			echo _('The live question has not been changed.') . '</div>';
		}
		if ($draftLiveChanged) {
			echo '<div class="noticetext" style="margin-top:6px;font-weight:bold;">';
			echo sprintf(_('Warning: The live question was modified on %s after this draft was started. Saving this draft to live will overwrite those changes.'), Sanitize::encodeStringForDisplay(tzdate('m/d/y g:i a', $liveLastMod)));
			echo '</div>';
		}
		if ($draftUsedByOthers) {
			echo '<div class="noticetext small" style="margin-top:4px;">';
			echo _('Note: This question is used in at least one assessment that is not yours.');
			echo '</div>';
		}
		echo '<div class="draft-banner-actions">';
		echo '<button type="button" class="primary" onclick="publishDraftFromPreview(' . ($draftLiveChanged ? 'true' : 'false') . ')">' . _('Save Draft to Live') . '</button>';
		echo '<button type="button" class="discardDraftBtn" onclick="discardDraftFromPreview(' . ($isNewDraft ? 'true' : 'false') . ')">' . _('Discard Draft') . '</button>';
		if (!$isNewDraft) {
			$liveUrl = str_replace('&draft=1', '', $page_formAction);
			echo '<a href="' . Sanitize::encodeStringForDisplay($liveUrl) . '" class="small">' . _('View Live Version') . '</a>';
		}
		echo '<span id="draftActionStatus" class="small noticetext"></span>';
		echo '</div>';
		echo '</div>';
	} else {
		if (($_GET['draftmsg'] ?? '') === 'published') {
			echo '<div class="draft-notice-ok" role="status"><strong>' . _('Draft saved to live question.') . '</strong> ' . _('You are now viewing the live version.') . '</div>';
		} else if (($_GET['draftmsg'] ?? '') === 'discarded') {
			echo '<div class="draft-notice-ok" role="status"><strong>' . _('Draft discarded.') . '</strong> ' . _('You are now viewing the live version.') . '</div>';
		} else if ($requestedDraft) {
			echo '<div class="draft-info-bar" role="status">' . _('No unpublished draft found — showing the live version of this question.') . '</div>';
		}
		if ($activeDraft !== null) {
			$draftUrl = $page_formAction . '&draft=1';
			echo '<div class="draft-info-bar" role="status">';
			echo '<span class="draft-badge">' . _('DRAFT EXISTS') . '</span> ';
			echo sprintf(_('You have an unpublished draft for this question (saved %s).'), Sanitize::encodeStringForDisplay(tzdate('m/d/y g:i a', $activeDraft['lastmoddate']))) . ' ';
			echo '<a href="' . Sanitize::encodeStringForDisplay($draftUrl) . '">' . _('Preview Draft') . '</a>';
			echo '</div>';
		}
	}

	echo $page_scoreMsg;
	echo '<script type="text/javascript"> function whiteout() { e=document.getElementsByTagName("div");';
	echo 'for (i=0;i<e.length;i++) { if (e[i].className=="question") {e[i].style.backgroundColor="#fff";}}}</script>';
	echo "<form method=post class=\"questionwrap\" enctype=\"multipart/form-data\" action=\"$page_formAction\" onsubmit=\"return dopresubmit($qn,false)\">\n";
	echo "<input type=hidden id=seed name=seed value=\"$seed\">\n";

  // DO DISPLAY
  echo '<hr/>';
  $starttime = microtime(true);
  $disp = $a2->displayQuestion($qn, [
    'showans' => true,
    'showallparts' => ($hasSeqParts && !empty($_GET['showallparts'])),
    'showteachernotes' => true
  ]);
  //update useda11yalt if changed
  if ($disp['useda11yalt'] != $state['useda11yalt'][$qn]) {
	$state['useda11yalt'][$qn] = $disp['useda11yalt'];
	$a2->setState($state);
  }
  $gentime = microtime(true) - $starttime;
  if (isset($_SESSION['userprefs']['useeqed']) && $_SESSION['userprefs']['useeqed'] == 0) {
      $disp['jsparams']['noMQ'] = true;
  }
  if (!empty($disp['errors']) || !empty($disp['trylimit'])) {
    echo '<ul class="small">';
	if (!empty($disp['errors'])) {
		foreach ($disp['errors'] as $err) {
			echo '<li>'.Sanitize::encodeStringForDisplay($err).'</li>';
		}
	}
	if (!empty($disp['trylimit'])) {
		if ($line['qtype'] === 'multipart') {
			echo '<li>'._('Note: This question limits tries on some parts.') . ' ';
			foreach ($disp['trylimit'] as $pn => $v) {
				echo sprintf(_('Part index %d limits tries to %d.'), $pn, $v) . ' ';
			}
			echo '</li>';
		} else {
			echo '<li>'.sprintf(_('Note: This question limits tries to %d.'), reset($disp['trylimit'])).'</li>';
		}
	}
    echo '</ul>';
  }

  echo '<div class="questionpane skipmathrender">';
  echo '<div class="question" id="questionwrap'.$qn.'">';
  echo $disp['html'];
  echo '</div></div>';
  echo '<script>$(function() {
    initq('.$qn.','.json_encode($disp['jsparams']).');
  });</script>';
  echo '<input type=hidden name=toscoreqn value=""/>';
  echo '<input type=hidden name=state value="'. Sanitize::encodeStringForDisplay(json_encode($a2->getState())) .'" />';
	echo '<hr/>';
  echo '<div class="submitbtnwrap">';
  echo "<input type=submit class=\"primary\" value=\""._("Submit")."\">";
  if ($hasSeqParts) {
    if (!empty($_GET['showallparts'])) {
      echo '<button type=button onclick="showPartSteps('.$seed.')">'._('Show steps').'</button>';
    } else {
      echo '<button type=button onclick="showAllParts('.$seed.')">'._('Show all parts').'</button>';
    }
  }
  echo '<button type=button onclick="loadNewVersion()">'._('New Version').'</button>';
  echo '</div>';
	echo "</form>\n";

	if (isset($CFG['GEN']['sendquestionproblemsthroughcourse'])) {
		$sendtype = 'msg';
		$sendtitle = (_('Message owner'));
		$sendcid = $CFG['GEN']['sendquestionproblemsthroughcourse'];
	} else {
		$sendtype = 'email';
		$sendtitle = _('Email owner');
		$sendcid = $cid;
	}
	if (isset($CFG['GEN']['qerrorsendto'])) {
		if (is_array($CFG['GEN']['qerrorsendto'])) {
			if (empty($CFG['GEN']['qerrorsendto'][3])) { //if not also sending to owner
				$sendtype = $CFG['GEN']['qerrorsendto'][1];
			}
			$sendtitle = $CFG['GEN']['qerrorsendto'][2];
		} else {
			$sendtype = 'email';
			$sendtitle = _('Contact support');
		}
	}

    if (strpos($disp['html'], 'dsboxTN') !== false) {
        echo '<p class=small>' . _('Note: Instructor Notes only show in the gradebook for instructors. They will not display to students ever.') . '</p>';
    }

	if ($isNewDraft) {
		echo '<p>' . _('Question ID:') . ' ' . _('<em>New draft (not yet saved to live)</em>.') . ' ';
		echo '<span class="small subdued">'._('Seed:').' '.Sanitize::onlyInt($seed) . '.</span> ';
		echo '<span class="small subdued">'._('Generated in ').round(1000*$gentime).'ms</span> ';
		echo '<a href="moddataset.php?cid='. Sanitize::courseId($cid) . '&draftid=' . Sanitize::onlyInt($draftid).'" target="_blank">';
		echo _('Edit Draft') . '</a>';
		echo '</p>';
	} else {
		printf("<p>"._("Question ID:")." %s.  ", Sanitize::encodeStringForDisplay($qsetid));
		echo '<span class="small subdued">'._('Seed:').' '.Sanitize::onlyInt($seed) . '.</span> ';
	    echo '<span class="small subdued">'._('Generated in ').round(1000*$gentime).'ms</span> ';
	  if ($line['ownerid'] == $userid) {
	    echo '<a href="moddataset.php?cid='. Sanitize::courseId($cid) . '&id=' . Sanitize::onlyInt($qsetid).'" target="_blank">';
	    echo _('Edit Question') . '</a>';
	  } else {
		  echo "<button type=\"button\" class=\"linkbutton\" onclick=\"GB_show('$sendtitle','$imasroot/course/sendmsgmodal.php?sendtype=$sendtype&cid=" . Sanitize::courseId($sendcid) . '&quoteq='.Sanitize::encodeUrlParam("0-{$qsetid}-{$seed}-reperr-{$assessver}"). "',800,'auto',true,'',null,{label:'"._('Send Message')."',func:'sendmsg'})\">$sendtitle</button> "._("to report problems");
	  }
	  echo '</p>';
	}

	printf("<p>"._("Description:")." %s</p><p>"._("Author:")." <span class='pii-full-name'>%s</span></p>",
        Sanitize::encodeStringForDisplay($line['description']),
        Sanitize::encodeStringForDisplay($line['author']));
	echo "<p>"._("Last Modified:")." $lastmod</p>";
	if ($line['deleted']==1) {
		echo '<p class=noticetext>'._('This question has been marked for deletion.  This might indicate there is an error in the question. ');
		echo _('It is recommended you discontinue use of this question when possible').'</p>';
	}
	if ($line['replaceby']>0) {
	  echo '<p class=noticetext>'.sprintf(_('This message has been marked as deprecated, and it is recommended you use question ID %s instead.  You can find this question by searching all libraries with the ID number as the search term'),$line['replaceby']).'</p>';
	}

	echo '<p id="brokenmsgbad" class=noticetext style="display:'.(($line['broken']==1)?"block":"none").'">'._('This question has been marked as broken.  This indicates there might be an error with this question.  Use with caution.').'  <button type="button" class="linkbutton" onclick="submitBrokenFlag(0);return false;">'._('Unmark as broken').'</button></p>';
	//echo '<p id="brokenmsgok" style="display:'.(($line['broken']==0)?"block":"none").'"><a href="#" onclick="submitBrokenFlag(1);return false;">Mark as broken</a> if there appears to be an error with the question.</p>';

	echo '<p>'._('License').': ';
	$license = array('Copyrighted','IMathAS Community License','Public Domain','Creative Commons Attribution-NonCommercial-ShareAlike','Creative Commons Attribution-ShareAlike');
	echo $license[$line['license']];
	if ($line['otherattribution']!='') {
		echo '<br/>'._('Other Attribution: ').Sanitize::encodeStringForDisplay($line['otherattribution']);
	}
	echo '</p>';

	if ($line['a11yalttype'] > 0) {
		$a11ylabels = [_('no'),_('visual alt'),_('mouse alt'),_('visual or mouse alt')];
		echo '<p>'.sprintf(_('Uses accessible alternative for %s'), $a11ylabels[$line['a11yalttype']]);
		echo ': <a href="testquestion2.php?cid='.$cid.'&qsetid='.intval($line['a11yalt']).'">';
		echo intval($line['a11yalt']).'</a></p>';
	}

	if (!$isNewDraft) {
		echo '<p>'._('Accessibility Reviews: ');
		echo sprintf(_('%d "looks good", %d "needs work". '),
		  $line['positive_reviews'], $line['negative_reviews']);
		if ($mya11yreview !== false) {
			echo _('Your review: ');
			echo ($mya11yreview==1?_('Looks good'):_('Needs work'));
			echo '<button onclick="removea11yreview()" class="slim">'._('Remove Review').'</button>';
		} else {
	    echo '<button onclick="makea11yreview()" class="slim">'._('Review').'</button>';
	  }
		echo '</p>';

		echo '<p>'._('Question is in these libraries:').'</p>';
		echo '<ul id="liblist">';
		while ($row = $resultLibNames->fetch(PDO::FETCH_ASSOC)) {
	        if ($row['userights'] > 2 ||
	            ($row['userights'] > 0 && ($row['groupid'] == $groupid || $isadmin)) ||
	            ($row['userights'] == 0 && ($row['uid'] == $userid || $isadmin || ($isgrpadmin && $row['groupid'] == $groupid)))
	        ) {
	            echo '<li id="lib'. Sanitize::onlyInt($row['libid']) .'">';
	            if ($row['userights'] == 0) {
	                echo '<span style="color:red">';
	            } else if ($row['userights'] < 3) {
	                echo '<span style="color:#0c0">';
	            } else {
	                echo '<span>';
	            }
	            echo Sanitize::encodeStringForDisplay($row['breadcrumb'] ?? $row['name']) . '</span>';

				if ($isadmin) {
	                printf(' (<span class="pii-full-name">%s, %s</span>)',
	                    Sanitize::encodeStringForDisplay($row['LastName']), Sanitize::encodeStringForDisplay($row['FirstName']));
	                echo ' <button type="button" class="linkbutton small" onclick="if(confirm(\'Are you sure?\')){dellibitems('.Sanitize::onlyInt($row['libid']).',';
	                echo Sanitize::onlyInt($row['uid']).',this);} return false;">';
	                echo _('Remove all questions in this library added by this person');
	                echo '</button>';
	            }
	            echo '</li>';
	        }
		}
		echo '</ul>';
	}

	if ($line['ancestors']!='') {
        $line['ancestors'] = str_replace(',',', ',$line['ancestors']);
		$line['ancestors'] = explode(',', $line['ancestors']);
		foreach ($line['ancestors'] as $k=>$ancestorqsid) {
			$line['ancestors'][$k] = '<a href="testquestion2.php?cid='.$cid.'&qsetid='.intval($ancestorqsid).'">'.intval($ancestorqsid).'</a>';
		}
		echo "<p>"._("Derived from:")." ".implode(', ', $line['ancestors']);
		if ($line['ancestorauthors']!='') {
			echo '<br/>'._('Created by: ').Sanitize::encodeStringForDisplay($line['ancestorauthors']);
		}
		echo "</p>";
	} else if ($line['ancestorauthors']!='') {
		echo '<p>'._('Derived from work by: ').Sanitize::encodeStringForDisplay($line['ancestorauthors']).'</p>';
	}
	if ($myrights==100) {
		echo '<p>'._('UniqueID: ').Sanitize::encodeStringForDisplay($line['uniqueid']).'</p>';
	}
  echo '<p>'._('Test with accessibility settings').': ';
  echo '<select onchange="changea11ymode(this)">';
  echo '<option value=0'.($a11ymode==0?' selected':'').'>'._('Default').'</option>';
  echo '<option value=4'.($a11ymode==4?' selected':'').'>'._('Default, but show screenreader-only text').'</option>';
  echo '<option value=2'.($a11ymode==2?' selected':'').'>'._('Mouse alt').'</option>';
  echo '<option value=3'.($a11ymode==3?' selected':'').'>'._('Visual and mouse alt').'</option>';
  echo '</select>';
  echo '</p>';
  
}
$placeinfooter = '<div id="ehdd" class="ehdd" style="display:none;">
  <span id="ehddtext"></span>
  <span onclick="showeh(curehdd);" style="cursor:pointer;">'._('[more..]').'</span>
</div>
<div id="eh" class="eh"></div>';

if ($a11ymode > 0) {
	$_SESSION['userprefs']['graphdisp'] = $origa11ysettings[0];
	$_SESSION['graphdisp'] = $origa11ysettings[0];
	$_SESSION['userprefs']['drawentry'] = $origa11ysettings[1];
	$_SESSION['userprefs']['useeqed'] = $origa11ysettings[2];
}

require_once "../footer.php";

?>
