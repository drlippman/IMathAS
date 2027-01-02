<?php
//IMathAS:  Modify a question's code
//(c) 2006 David Lippman
//
//license options:
//0 - contains copywrited content
//1 - IMathAS community license (GPL + CC-BY)
//2 - Public domain
//3 - CC-BY-SA-NC
//4 - CC-BY-SA

	require_once "../init.php";
	require_once '../includes/videodata.php';
	require_once '../includes/htmlutil.php';
	require_once '../includes/a11yscan.php';
	require_once '../includes/questiondrafts.php';

	if ($myrights<20) {
		require_once "../header.php";
		echo _("You need to log in as a teacher to access this page");
		require_once "../footer.php";
		exit;
	}

	// variable names question code and image variables may not use (keep in sync with interpret5.php)
	$disallowedvar = array('link','qidx','qnidx','seed','qdata','toevalqtxt','la','laarr','shanspt','GLOBALS','laparts','anstype','kidx','iidx','tips','optionsPack','partla','partnum','score','disallowedvar','allowedmacros','allowedConstants','wherecount','whilecount','forloopcnt','_forends','countcnt','myrights','myspecialrights','this','quesData','toevalsoln','doShowAnswer','doShowAnswerParts','teacherInGb','_SERVER','_POST','_GET','_FILES','_REQUEST','_SESSION','_COOKIE','_ENV','DBH','stm');

	// Determine if this is an AJAX quicksave call
	$quicksave = isset($_GET['quick']) ? true : false;
	$draftid = isset($_GET['draftid']) ? intval($_GET['draftid']) : 0;
	$savedraft = (isset($_GET['draft']) && $_GET['draft'] == '1');

 	$cid = Sanitize::courseId($_GET['cid'] ?? '0');
	$isadmin = false;
	$isgrpadmin = false;
	if ($cid==='admin') {
		if ($myrights==100) {
			$isadmin = true;
		} else if ($myrights==75) {
			$isgrpadmin = true;
		}
	}

	if (isset($adminasteacher) && $adminasteacher) {
		if ($myrights == 100) {
			$isadmin = true;
		} else if ($myrights==75) {
			$isgrpadmin = true;
		}
	}

	if (isset($_GET['frompot'])) {
		$frompot = 1;
	} else {
		$frompot = 0;
    }
    if (!empty($_GET['from']) && $_GET['from'] == 'addq2') {
        $addq = 'addquestions2';
        $from = 'addq2';
    } else {
        $addq = 'addquestions';
        $from = 'addq';
    }
    $viewonly = false;
    if (!empty($_GET['viewonly']) || !empty($_POST['viewonly']) ) {
        $viewonly = true;
    }

	$testqpage = (!isset($courseUIver) || $courseUIver>1) ? 'testquestion2.php' : 'testquestion.php';

	$outputmsg = '';
	$errmsg = '';
	$a11yerr = '';
	if (!empty($_GET['draftdiscarded'])) {
		$outputmsg = _('Draft discarded. Showing live version of question.');
	}

	// Handle Discard Draft action (works for both existing question drafts and new/templated drafts)
	if (!empty($_POST['discarddraft']) && !$viewonly) {
		if (isset($_GET['id']) && !isset($_GET['template'])) {
			$qsetid = intval($_GET['id']);
			$perm = qdraft_can_edit($DBH, $qsetid, $userid, $groupid, $myrights, $isadmin, $isgrpadmin);
			if ($perm !== false) {
				qdraft_discard($DBH, $qsetid, $userid);
			}
			if ($quicksave) {
				exit(json_encode(['discarded' => true, 'isNew' => false]));
			}
			$redirParams = [];
			if (isset($_GET['cid'])) { $redirParams['cid'] = $cid; }
			if (isset($_GET['daid'])) { $redirParams['daid'] = $_GET['daid']; }
			if (isset($_GET['aid'])) {
				$redirParams['aid'] = $_GET['aid'];
				$redirParams['from'] = $from;
			}
			$redirParams['id'] = $qsetid;
			if (isset($_GET['qid'])) { $redirParams['qid'] = $_GET['qid']; }
			if ($frompot == 1) { $redirParams['frompot'] = 1; }
			$redirParams['draftdiscarded'] = 1;
			header('Location: ' . $GLOBALS['basesiteurl'] . '/course/moddataset.php?' . http_build_query($redirParams));
			exit;
		} else if ($draftid > 0) {
			qdraft_discard_by_id($DBH, $draftid, $userid);
			if ($quicksave) {
				exit(json_encode(['discarded' => true, 'isNew' => true]));
			}
			if (!empty($_GET['daid'])) {
				header('Location: ' . $GLOBALS['basesiteurl'] . '/course/adddrillassess.php?cid=' . $cid . '&daid=' . Sanitize::onlyInt($_GET['daid']));
			} else if (isset($_GET['aid'])) {
				header('Location: ' . $GLOBALS['basesiteurl'] . '/course/' . $addq . '.php?cid=' . $cid . '&aid=' . Sanitize::onlyInt($_GET['aid']));
			} else {
				header('Location: ' . $GLOBALS['basesiteurl'] . '/course/manageqset.php?cid=' . $cid);
			}
			exit;
		}
	}

	if (isset($_POST['qtext'])) {
		require_once "../includes/filehandler.php";
		$now = time();
		foreach (array('qcontrol','answer','solution') as $v) {
			if (!isset($_POST[$v])) {$_POST[$v] = '';}
		}
		$_POST['qtext'] = Sanitize::replaceSmartQuotes($_POST['qtext']);
		$_POST['control'] = Sanitize::replaceSmartQuotes($_POST['control'] ?? '');
		$_POST['qcontrol'] = Sanitize::replaceSmartQuotes($_POST['qcontrol'] ?? '');
		$_POST['answer'] = Sanitize::replaceSmartQuotes($_POST['answer'] ?? '');
		$_POST['solution'] = Sanitize::replaceSmartQuotes($_POST['solution'] ?? '');
		$_POST['qtext'] = preg_replace('/<span\s+class="AM"[^>]*>(.*?)<\/span>/sm','$1', $_POST['qtext']);
		$_POST['solution'] = preg_replace('/<span\s+class="AM"[^>]*>(.*?)<\/span>/sm','$1', $_POST['solution']);

		if (trim($_POST['solution'])=='<p></p>') {
			$_POST['solution'] = '';
		}

		if (strpos($_POST['qtext'],'data:image')!==false) {
			require_once "../includes/htmLawed.php";
			$_POST['qtext'] = convertdatauris($_POST['qtext']);
		}

		//handle help references
		$existingDraft = null;
		if (isset($_GET['id']) && !isset($_GET['templateid'])) {
			$existingDraft = qdraft_get($DBH, intval($_GET['id']), $userid);
		} else if ($draftid > 0) {
			$existingDraft = qdraft_get_by_id($DBH, $draftid, $userid);
		}
		if ($existingDraft !== null || isset($_GET['id']) || isset($_GET['templateid'])) {
			if ($existingDraft !== null) {
				$extref = $existingDraft['extref'];
			} else {
				$stm = $DBH->prepare("SELECT extref FROM imas_questionset WHERE id=:id");
				if (isset($_GET['id'])) {
					$stm->execute(array(':id'=>$_GET['id']));
				} else {
					$stm->execute(array(':id'=>$_GET['templateid']));
				}
				$extref = $stm->fetchColumn(0);
			}
			if ($extref=='') {
				$extref = array();
			} else {
				$extref = explode('~~',$extref);
			}

			$newextref = array();
			for ($i=0;$i<count($extref);$i++) {
				if (!isset($_POST["delhelp-$i"])) {
					if (!empty($_POST["forcecaptioned-$i"])) {
						$extrefpt = explode('!!', $extref[$i]);
						if ($extrefpt[0] == 'video' && count($extrefpt) > 2 && $extrefpt[2] == 0) {
							$extrefpt[2] = 1;
							$extref[$i] = implode('!!', $extrefpt);
						}
					}
					$newextref[] = $extref[$i];
				}
			}
		} else {
			$newextref = array();
		}
		//DO we need to add a checkbox or something for updating this if captions are added later?
		if (isset($_POST['helpurl']) && $_POST['helpurl']!='') {
			$vidid = getvideoid($_POST['helpurl']);
			if ($vidid=='') {
				if (strpos($_POST['helpurl'],'ableplayer.php')!==false &&
					strpos($_POST['helpurl'],'vtt')!==false) {
						$captioned = 1;
				} else if (strpos($_POST['helpurl'],'3playmedia.com')!==false) {
					$captioned = 1;
				} else {
					$captioned = 0;
				}
			} else if (isset($CFG['YouTubeAPIKey'])) {
                $captioned = getCaptionDataByVidId($vidid, true);
				if ($captioned === false || $captioned === '404') {
					$captioned = 0;
				}
            }
            $helpdescr = str_replace(['!!','~~'],'',Sanitize::stripHtmlTags($_POST['helpdescr']));
			$newextref[] = Sanitize::simpleString($_POST['helptype'])
				. '!!'
				. Sanitize::url(trim($_POST['helpurl']))
				. '!!'
				. $captioned
				. '!!'
				. $helpdescr;
		}
		$extref = implode('~~',$newextref);
		if ($myrights == 100 && isset($_POST['doreplaceby'])) {
			$replaceby = intval($_POST['replaceby']);
		} else {
			$replaceby = 0;
		}
		$solutionopts = 0;
		if (isset($_POST['usesrand'])) {
			$solutionopts += 1;
		}
		if (isset($_POST['useashelp'])) {
			$solutionopts += 2;
		}
		if (isset($_POST['usewithans'])) {
			$solutionopts += 4;
		}
		$_POST['qtext'] = str_replace(array('<!--','-->'),array('&&&L!--','--&&&G'),$_POST['qtext']);
        $_POST['qtext'] = preg_replace_callback('/(<script[^>]*>)(.*?)<\/script>/sm', function($matches) {
            return $matches[1] . str_replace(array("<",">"),array("&&&L","&&&G"), $matches[2]) . '</script>';
        }, $_POST['qtext']);
		$_POST['qtext'] = preg_replace('/<(\/?\w[^<>]*?)>/',"&&&L$1&&&G",$_POST['qtext']);
		$_POST['qtext'] = str_replace(array("<",">"),array("&lt;","&gt;"),$_POST['qtext']);
		$_POST['qtext'] = str_replace(array("&&&L","&&&G"),array("<",">"),$_POST['qtext']);
        $_POST['solution'] = str_replace(array('<!--','-->'),array('&&&L!--','--&&&G'),$_POST['solution']);
		$_POST['solution'] = preg_replace('/<([^<>]+?)>/',"&&&L$1&&&G",$_POST['solution']);
		$_POST['solution'] = str_replace(array("<",">"),array("&lt;","&gt;"),$_POST['solution']);
		$_POST['solution'] = str_replace(array("&&&L","&&&G"),array("<",">"),$_POST['solution']);

		if ($_POST['a11yalttype']>0 && is_numeric($_POST['a11yalt'])) {
			$a11yalttype = intval($_POST['a11yalttype']);
			$a11yalt = intval($_POST['a11yalt']);
		} else {
			$a11yalttype = 0;
			$a11yalt = 0;
		}

        $isrand = preg_match('/((shuffle|getprimes?|rand[a-zA-Z]*)\s*\(|randweights)/',$_POST['control']) ? 1 : 0;
        if (!$isrand) { // check any included code
            preg_match_all('/includecodefrom\(\s*(\d+)\s*\)/',$_POST['control'],$matches,PREG_PATTERN_ORDER);
            if (!empty($matches[1])) {
                $ph = Sanitize::generateQueryPlaceholders($matches[1]);
                $stm = $DBH->prepare("SELECT control FROM imas_questionset WHERE id IN ($ph)");
                $stm->execute($matches[1]);
                while ($row = $stm->fetch(PDO::FETCH_ASSOC)) {
                    $isrand = preg_match('/(shuffle|getprimes?|rand[a-zA-Z]*)\(/',$row['control']) ? 1 : 0;
                    if ($isrand) { break; }
                }
            }
        }

		$imagesAlreadySynced = false;
		if (isset($_GET['id'])) { //modifying existing
			$qsetid = intval($_GET['id']);
			$isok = true;
			if ($savedraft && !$viewonly && !isset($_POST['justupdatelibs'])) {
				$perm = qdraft_can_edit($DBH, $qsetid, $userid, $groupid, $myrights, $isadmin, $isgrpadmin);
				if ($perm === false) {
					$isok = false;
					$errmsg .= '<p>' . _('You do not have permission to modify this question.') . '</p>';
				} else {
					$liveRow = $perm['row'];
					if (!$perm['can_change_rights']) {
						$draftUserights = (int) $liveRow['userights'];
						$draftLicense = (int) $liveRow['license'];
						$draftOtherAttr = $liveRow['otherattribution'];
					} else {
						$draftUserights = isset($_POST['userights']) ? intval($_POST['userights']) : (int) $liveRow['userights'];
						$draftLicense = isset($_POST['license']) ? intval($_POST['license']) : (int) $liveRow['license'];
						$draftOtherAttr = $_POST['addattr'] ?? $liveRow['otherattribution'];
					}
					$draftReplaceby = ($myrights == 100) ? $replaceby : (int) $liveRow['replaceby'];

					// Build updated draft image list without touching live imas_qimages
					$baseImages = ($existingDraft !== null && isset($existingDraft['meta']['images']) && is_array($existingDraft['meta']['images']))
						? $existingDraft['meta']['images']
						: qdraft_load_live_images($DBH, $qsetid);
					$uploadedFiles = ($existingDraft !== null && isset($existingDraft['meta']['uploaded_files']) && is_array($existingDraft['meta']['uploaded_files']))
						? $existingDraft['meta']['uploaded_files']
						: [];

					$newDraftImages = [];
					$removedFiles = [];
					$maxDraftImgIdx = 0;
					foreach ($baseImages as $img) {
						$imgId = (string) $img['id'];
						if (preg_match('/^d(\d+)$/', $imgId, $m)) {
							$maxDraftImgIdx = max($maxDraftImgIdx, (int) $m[1]);
						}
						if (isset($_POST['delimg-' . $imgId])) {
							if (!empty($img['filename'])) {
								$removedFiles[] = $img['filename'];
							}
							continue;
						}
						$var = $img['var'];
						$alt = $img['alttext'];
						if (isset($_POST['imgvar-' . $imgId])) {
							$newvar = preg_replace('/[^\w\[\]]/', '', $_POST['imgvar-' . $imgId]);
							$newalt = Sanitize::stripHtmlTags($_POST['imgalt-' . $imgId] ?? '');
							if (trim($newvar) === '') {
								$errmsg .= '<p>' . _('Need to specify variable for image to be referenced by') . '</p>';
							} else if (in_array($newvar, $disallowedvar)) {
								$errmsg .= '<p>' . Sanitize::encodeStringForDisplay($newvar) . ' is not an allowed variable name</p>';
							} else {
								$var = $newvar;
								$alt = $newalt;
							}
						}
						$newDraftImages[] = [
							'id' => $img['id'],
							'var' => $var,
							'filename' => $img['filename'],
							'alttext' => $alt
						];
					}

					// Handle newly uploaded image for draft
					$uploadedImg = qdraft_handle_image_upload(
						'imgfile',
						$_POST['newimgvar'] ?? '',
						$_POST['newimgalt'] ?? '',
						$disallowedvar,
						$errmsg
					);
					if ($uploadedImg !== null) {
						$maxDraftImgIdx++;
						$newDraftImages[] = [
							'id' => 'd' . $maxDraftImgIdx,
							'var' => $uploadedImg['var'],
							'filename' => $uploadedImg['filename'],
							'alttext' => $uploadedImg['alttext']
						];
						$uploadedFiles[] = $uploadedImg['filename'];
					}

					$keptDraftFilenames = [];
					foreach ($newDraftImages as $img) {
						if (!empty($img['filename'])) {
							$keptDraftFilenames[$img['filename']] = true;
						}
					}
					$filesToCleanup = [];
					$keptUploadedFiles = [];
					foreach (array_unique($uploadedFiles) as $fn) {
						if (isset($keptDraftFilenames[$fn])) {
							$keptUploadedFiles[] = $fn;
						} else {
							$filesToCleanup[] = $fn;
						}
					}
					foreach ($removedFiles as $fn) {
						if (!isset($keptDraftFilenames[$fn])) {
							$filesToCleanup[] = $fn;
						}
					}

					$draftMeta = [
						'images' => $newDraftImages,
						'uploaded_files' => $keptUploadedFiles,
						'cleara11yreviews' => !empty($_POST['cleara11yreviews']),
						'undelete' => isset($_POST['undelete'])
					];

					qdraft_save($DBH, $qsetid, $userid, [
						'lastmoddate' => $now,
						'description' => $_POST['description'],
						'userights' => $draftUserights,
						'license' => $draftLicense,
						'otherattribution' => $draftOtherAttr,
						'qtype' => $_POST['qtype'],
						'control' => $_POST['control'],
						'qcontrol' => $_POST['qcontrol'],
						'qtext' => $_POST['qtext'],
						'answer' => $_POST['answer'],
						'solution' => $_POST['solution'],
						'solutionopts' => $solutionopts,
						'extref' => $extref,
						'isrand' => $isrand,
						'a11yalttype' => $a11yalttype,
						'a11yalt' => $a11yalt,
						'replaceby' => $draftReplaceby,
						'hasimg' => count($newDraftImages) > 0 ? 1 : 0,
						'meta' => $draftMeta
					], (int) $liveRow['lastmoddate']);

					if (!empty($filesToCleanup)) {
						qdraft_cleanup_unused_files($DBH, $filesToCleanup, 0);
					}

					$outputmsg .= _('Draft saved. Changes are not live yet.') . ' ';
					$imagesAlreadySynced = true;
				}
			} else {
			if ($isgrpadmin) {
				$query = "SELECT iq.id,iq.ownerid,iq.userights,iq.license,iq.otherattribution,imas_users.groupid FROM imas_questionset AS iq,imas_users ";
				$query .= "WHERE iq.id=:id AND iq.ownerid=imas_users.id AND (imas_users.groupid=:groupid OR iq.userights>2)";
				$stm = $DBH->prepare($query);
				$stm->execute(array(':id'=>$_GET['id'], ':groupid'=>$groupid));
				$row = $stm->fetch(PDO::FETCH_ASSOC);
				if ($row === false) {
					$isok = false;
				} else {
					if ($row['userights'] > 3 && $row['groupid'] != $groupid) {
						// is a "allow mod by all" and not in group; cannot change userights or license or attrib
						$_POST['userights'] = $row['userights'];
						$_POST['license'] = $row['license'];
						$_POST['addattr'] = $row['otherattribution'];
					}
				}
			}
			if (!$isadmin && !$isgrpadmin) {  //check is owner or is allowed to modify
				$query = "SELECT iq.id,iq.ownerid,iq.userights,iq.license,iq.otherattribution,imas_users.groupid FROM imas_questionset AS iq,imas_users ";
				$query .= "WHERE iq.id=:id AND iq.ownerid=imas_users.id AND (iq.ownerid=:ownerid OR (iq.userights=3 AND imas_users.groupid=:groupid) OR iq.userights>3)";
				$stm = $DBH->prepare($query);
				$stm->execute(array(':id'=>$_GET['id'], ':ownerid'=>$userid, ':groupid'=>$groupid));
				$row = $stm->fetch(PDO::FETCH_ASSOC);
				if ($row === false) {
					$isok = false;
				} else {
					if ($row['ownerid'] != $userid &&
						($row['userights'] != 3 || $row['groupid'] != $groupid)
					) {
						// cannot change userights or license or attrib
						$_POST['userights'] = $row['userights'];
						$_POST['license'] = $row['license'];
						$_POST['addattr'] = $row['otherattribution'];
					}
				}
			}
            if ($viewonly) { // view only: don't save edits
                $isok = false;
            }

			//checked separately above now
			//if (!$isadmin && !$isgrpadmin) { $query .= " AND (ownerid='$userid' OR userights>2);";}
			if ($isok && !isset($_POST['justupdatelibs'])) {
				$query = "UPDATE imas_questionset SET description=:description,author=:author,userights=:userights,license=:license,";
				$query .= "otherattribution=:otherattribution,qtype=:qtype,control=:control,qcontrol=:qcontrol,solution=:solution,isrand=:isrand,";
				$query .= "qtext=:qtext,answer=:answer,lastmoddate=:lastmoddate,extref=:extref,replaceby=:replaceby,solutionopts=:solutionopts,";
				$query .= "a11yalttype=:a11yalttype,a11yalt=:a11yalt";
				if (isset($_POST['undelete'])) {
					$query .= ',deleted=0';
				}
				$query .= " WHERE id=:id";
				$stm = $DBH->prepare($query);
				$stm->execute(array(':description'=>$_POST['description'], ':author'=>$_POST['author'], ':userights'=>$_POST['userights'],
					':license'=>$_POST['license'], ':otherattribution'=>($_POST['addattr'] ?? ''), ':qtype'=>$_POST['qtype'], ':control'=>$_POST['control'],
					':qcontrol'=>$_POST['qcontrol'], ':solution'=>$_POST['solution'], ':isrand'=>$isrand, ':qtext'=>$_POST['qtext'], ':answer'=>$_POST['answer'],
					':lastmoddate'=>$now, ':extref'=>$extref, ':replaceby'=>$replaceby, ':solutionopts'=>$solutionopts, ':id'=>$_GET['id'],
					':a11yalttype'=>$a11yalttype, ':a11yalt'=>$a11yalt
				));
				require_once __DIR__ . '/../includes/qsearchsync.php';
				qsearchSyncIds($DBH, $_GET['id']);

				if ($existingDraft !== null) {
					$outputmsg .= _("Draft saved to live question.")." ";
				} else if ($stm->rowCount()>0) {
					$outputmsg .= _("Question Updated.")." ";
				} else {
					$outputmsg .= _("Library Assignments Updated.")." ";
				}

				if (!empty($_POST['cleara11yreviews'])) {
					// delete reviews
					$stm = $DBH->prepare("DELETE FROM imas_a11yreviews WHERE qsetid=?");
					$stm->execute([$_GET['id']]);
					// disable bad review flag in a11ystatus
					$stm = $DBH->prepare("UPDATE imas_questionset SET a11ystatus=a11ystatus&~2 WHERE id=?");
					$stm->execute([$_GET['id']]);
				}

				if ($existingDraft !== null) {
					// Delete the draft row before syncing/cleaning up images so unused draft uploads are properly cleaned up
					$stmDelDraft = $DBH->prepare("DELETE FROM imas_question_drafts WHERE qsetid=:qsetid AND userid=:userid");
					$stmDelDraft->execute(array(':qsetid'=>$qsetid, ':userid'=>$userid));
				}

				if ($existingDraft !== null && isset($existingDraft['meta']['images']) && is_array($existingDraft['meta']['images'])) {
					// Reconcile draft images (including newly added draft images & deletions) against live imas_qimages
					$finalImages = [];
					foreach ($existingDraft['meta']['images'] as $img) {
						$imgId = (string) $img['id'];
						if (isset($_POST['delimg-' . $imgId])) {
							continue;
						}
						$var = $img['var'];
						$alt = $img['alttext'];
						if (isset($_POST['imgvar-' . $imgId])) {
							$newvar = preg_replace('/[^\w\[\]]/', '', $_POST['imgvar-' . $imgId]);
							$newalt = Sanitize::stripHtmlTags($_POST['imgalt-' . $imgId] ?? '');
							if (trim($newvar) === '') {
								$errmsg .= '<p>' . _('Need to specify variable for image to be referenced by') . '</p>';
							} else if (in_array($newvar, $disallowedvar)) {
								$errmsg .= "<p>".Sanitize::encodeStringForDisplay($newvar)." is not an allowed variable name</p>";
							} else {
								$var = $newvar;
								$alt = $newalt;
							}
						}
						$finalImages[] = [
							'id' => $img['id'],
							'var' => $var,
							'filename' => $img['filename'],
							'alttext' => $alt
						];
					}
					$uploadedImg = qdraft_handle_image_upload(
						'imgfile',
						$_POST['newimgvar'] ?? '',
						$_POST['newimgalt'] ?? '',
						$disallowedvar,
						$errmsg
					);
					if ($uploadedImg !== null) {
						$finalImages[] = [
							'id' => 'new',
							'var' => $uploadedImg['var'],
							'filename' => $uploadedImg['filename'],
							'alttext' => $uploadedImg['alttext']
						];
					}
					qdraft_sync_images_to_live(
						$DBH,
						$qsetid,
						$finalImages,
						qdraft_collect_candidate_files($existingDraft)
					);
					$imagesAlreadySynced = true;
				} else {
					$stm = $DBH->prepare("SELECT id,filename,var,alttext FROM imas_qimages WHERE qsetid=:qsetid");
					$stm->execute(array(':qsetid'=>$_GET['id']));
					$imgrows = $stm->fetchAll(PDO::FETCH_NUM);
					$imgcnt = count($imgrows);
					$deletedLiveFiles = [];
					foreach ($imgrows as $row) {
						if (isset($_POST['delimg-'.$row[0]])) {
							$stm2 = $DBH->prepare("DELETE FROM imas_qimages WHERE id=:id");
							$stm2->execute(array(':id'=>$row[0]));
							$deletedLiveFiles[] = $row[1];
							$imgcnt--;
							if ($imgcnt==0) {
								$stm2 = $DBH->prepare("UPDATE imas_questionset SET hasimg=0 WHERE id=:id");
								$stm2->execute(array(':id'=>$_GET['id']));
							}
						} else if (isset($_POST['imgvar-'.$row[0]])) {
							$newvar = preg_replace('/[^\w\[\]]/','', $_POST['imgvar-'.$row[0]]);
							$newalt = Sanitize::stripHtmlTags($_POST['imgalt-'.$row[0]] ?? '');
							if ($row[2]!=$newvar || $row[3]!=$newalt) {
								if (trim($newvar) === '') {
									$errmsg .= '<p>' . _('Need to specify variable for image to be referenced by') . '</p>';
								} else if (in_array($newvar,$disallowedvar)) {
									$errmsg .= "<p>".Sanitize::encodeStringForDisplay($newvar)." is not an allowed variable name</p>";
								} else {
									$stm2 = $DBH->prepare("UPDATE imas_qimages SET var=:var,alttext=:alttext WHERE id=:id");
									$stm2->execute(array(':var'=>$newvar, ':alttext'=>$newalt, ':id'=>$row[0]));
								}
							}
						}
					}
					if (!empty($deletedLiveFiles)) {
						qdraft_cleanup_unused_files($DBH, $deletedLiveFiles, 0);
					}
				}
				if ($replaceby!=0) {
					$query = 'UPDATE imas_questions JOIN imas_assessments ON imas_assessments.id=imas_questions.assessmentid ';
					$query .= 'LEFT JOIN imas_assessment_sessions ON imas_questions.assessmentid = imas_assessment_sessions.assessmentid ';
					$query .= 'SET imas_questions.questionsetid=:replaceby WHERE imas_assessments.ver=1 AND ';
					$query .= 'imas_assessment_sessions.id IS NULL AND imas_questions.questionsetid=:questionsetid';
					$stm = $DBH->prepare($query);
					$stm->execute(array(':replaceby'=>$replaceby, ':questionsetid'=>$qsetid));

					$query = 'UPDATE imas_questions JOIN imas_assessments ON imas_assessments.id=imas_questions.assessmentid ';
					$query .= 'LEFT JOIN imas_assessment_records ON imas_questions.assessmentid = imas_assessment_records.assessmentid ';
					$query .= 'SET imas_questions.questionsetid=:replaceby WHERE imas_assessments.ver>1 AND ';
					$query .= 'imas_assessment_records.userid IS NULL AND imas_questions.questionsetid=:questionsetid';
					$stm = $DBH->prepare($query);
					$stm->execute(array(':replaceby'=>$replaceby, ':questionsetid'=>$qsetid));

				}
			}
			}

		} else { //adding new (brand-new, templated, or existing new-question draft)
			$effectiveTemplateId = isset($_GET['templateid'])
				? intval($_GET['templateid'])
				: intval($existingDraft['meta']['templateid'] ?? 0);

			if ($savedraft && !$viewonly) {
				// Save brand-new / templated question to imas_question_drafts without creating a live imas_questionset row
				if ($existingDraft !== null && isset($existingDraft['meta']['images']) && is_array($existingDraft['meta']['images'])) {
					$baseImages = $existingDraft['meta']['images'];
				} else if ($effectiveTemplateId > 0) {
					$baseImages = qdraft_load_live_images($DBH, $effectiveTemplateId);
				} else {
					$baseImages = [];
				}
				$uploadedFiles = ($existingDraft !== null && isset($existingDraft['meta']['uploaded_files']) && is_array($existingDraft['meta']['uploaded_files']))
					? $existingDraft['meta']['uploaded_files']
					: [];

				$newDraftImages = [];
				$removedFiles = [];
				$maxDraftImgIdx = 0;
				foreach ($baseImages as $img) {
					$imgId = (string) $img['id'];
					if (preg_match('/^d(\d+)$/', $imgId, $m)) {
						$maxDraftImgIdx = max($maxDraftImgIdx, (int) $m[1]);
					}
				}
				foreach ($baseImages as $img) {
					$imgId = (string) $img['id'];
					if (isset($_POST['delimg-' . $imgId])) {
						if (!empty($img['filename'])) {
							$removedFiles[] = $img['filename'];
						}
						continue;
					}
					$var = $img['var'];
					$alt = $img['alttext'];
					if (isset($_POST['imgvar-' . $imgId])) {
						$newvar = preg_replace('/[^\w\[\]]/', '', $_POST['imgvar-' . $imgId]);
						$newalt = Sanitize::stripHtmlTags($_POST['imgalt-' . $imgId] ?? '');
						if (trim($newvar) === '') {
							$errmsg .= '<p>' . _('Need to specify variable for image to be referenced by') . '</p>';
						} else if (in_array($newvar, $disallowedvar)) {
							$errmsg .= '<p>' . Sanitize::encodeStringForDisplay($newvar) . ' is not an allowed variable name</p>';
						} else {
							$var = $newvar;
							$alt = $newalt;
						}
					}
					// Normalize template image IDs into draft IDs so they are always inserted on publish
					if (!preg_match('/^d\d+$/', $imgId)) {
						$maxDraftImgIdx++;
						$assignedId = 'd' . $maxDraftImgIdx;
					} else {
						$assignedId = $imgId;
					}
					$newDraftImages[] = [
						'id' => $assignedId,
						'var' => $var,
						'filename' => $img['filename'],
						'alttext' => $alt
					];
				}

				$uploadedImg = qdraft_handle_image_upload(
					'imgfile',
					$_POST['newimgvar'] ?? '',
					$_POST['newimgalt'] ?? '',
					$disallowedvar,
					$errmsg
				);
				if ($uploadedImg !== null) {
					$maxDraftImgIdx++;
					$newDraftImages[] = [
						'id' => 'd' . $maxDraftImgIdx,
						'var' => $uploadedImg['var'],
						'filename' => $uploadedImg['filename'],
						'alttext' => $uploadedImg['alttext']
					];
					$uploadedFiles[] = $uploadedImg['filename'];
				}

				$keptDraftFilenames = [];
				foreach ($newDraftImages as $img) {
					if (!empty($img['filename'])) {
						$keptDraftFilenames[$img['filename']] = true;
					}
				}
				$filesToCleanup = [];
				$keptUploadedFiles = [];
				foreach (array_unique($uploadedFiles) as $fn) {
					if (isset($keptDraftFilenames[$fn])) {
						$keptUploadedFiles[] = $fn;
					} else {
						$filesToCleanup[] = $fn;
					}
				}
				foreach ($removedFiles as $fn) {
					if (!isset($keptDraftFilenames[$fn])) {
						$filesToCleanup[] = $fn;
					}
				}

				$draftMakelocal = isset($_GET['makelocal'])
					? intval($_GET['makelocal'])
					: intval($existingDraft['meta']['makelocal'] ?? 0);
				$draftMakelocalCid = is_numeric($cid)
					? intval($cid)
					: intval($existingDraft['meta']['makelocal_cid'] ?? 0);

				$draftMeta = [
					'templateid' => $effectiveTemplateId,
					'makelocal' => $draftMakelocal,
					'makelocal_cid' => $draftMakelocalCid,
					'libs' => $_POST['libs'] ?? '',
					'images' => $newDraftImages,
					'uploaded_files' => $keptUploadedFiles,
					'cleara11yreviews' => false,
					'undelete' => false
				];

				$draftid = qdraft_save($DBH, 0, $userid, [
					'lastmoddate' => $now,
					'description' => $_POST['description'],
					'userights' => isset($_POST['userights']) ? intval($_POST['userights']) : ($CFG['GEN']['newQuestionUseRights'] ?? 0),
					'license' => isset($_POST['license']) ? intval($_POST['license']) : ($CFG['GEN']['deflicense'] ?? 1),
					'otherattribution' => $_POST['addattr'] ?? '',
					'qtype' => $_POST['qtype'],
					'control' => $_POST['control'],
					'qcontrol' => $_POST['qcontrol'],
					'qtext' => $_POST['qtext'],
					'answer' => $_POST['answer'],
					'solution' => $_POST['solution'],
					'solutionopts' => $solutionopts,
					'extref' => $extref,
					'isrand' => $isrand,
					'a11yalttype' => $a11yalttype,
					'a11yalt' => $a11yalt,
					'replaceby' => ($myrights == 100) ? $replaceby : 0,
					'hasimg' => count($newDraftImages) > 0 ? 1 : 0,
					'meta' => $draftMeta
				], 0, $draftid);

				if (!empty($filesToCleanup)) {
					qdraft_cleanup_unused_files($DBH, $filesToCleanup, 0);
				}

				$_GET['draftid'] = $draftid;
				unset($_GET['templateid']);
				$outputmsg .= _('Draft saved. This new question has not been added to the live question bank yet.') . ' ';
				$imagesAlreadySynced = true;
				$isok = true;
			} else {
			$mt = microtime();
			$uqid = substr($mt,11).substr($mt,2,6);
			$ancestors = ''; $ancestorauthors = '';
			if ($effectiveTemplateId > 0) {
				$stm = $DBH->prepare("SELECT ancestors,author,ancestorauthors FROM imas_questionset WHERE id=:id");
				$stm->execute(array(':id'=>$effectiveTemplateId));
				$row = $stm->fetch(PDO::FETCH_NUM);
				if ($row !== false) {
					list($ancestors,$lastauthor,$ancestorauthors) = $row;
					if ($ancestors!='') {
						$ancestors = $effectiveTemplateId . ','. $ancestors;
					} else {
						$ancestors = $effectiveTemplateId;
					}
					if ($ancestorauthors!='') {
						$aaarr = explode('; ',$ancestorauthors);
						if (!in_array($lastauthor,$aaarr)) {
							$ancestorauthors = $lastauthor.'; '.$ancestorauthors;
						}
					} else if ($lastauthor != $_POST['author']) {
						$ancestorauthors = $lastauthor;
					}
				}
			}
			$query = "INSERT INTO imas_questionset (uniqueid,adddate,lastmoddate,description,ownerid,author,userights,license,otherattribution,qtype,control,qcontrol,qtext,answer,hasimg,ancestors,ancestorauthors,extref,replaceby,solution,solutionopts,isrand,a11yalttype,a11yalt) VALUES ";
			$query .= "(:uniqueid, :adddate, :lastmoddate, :description, :ownerid, :author, :userights, :license, :otherattribution, :qtype, :control, :qcontrol, :qtext, :answer, :hasimg, :ancestors, :ancestorauthors, :extref, :replaceby, :solution, :solutionopts, :isrand, :a11yalttype, :a11yalt);";
			$stm = $DBH->prepare($query);
			$stm->execute(array(':uniqueid'=>$uqid, ':adddate'=>$now, ':lastmoddate'=>$now, ':description'=>$_POST['description'], ':ownerid'=>$userid,
				':author'=>$_POST['author'], ':userights'=>$_POST['userights'], ':license'=>$_POST['license'], ':otherattribution'=>($_POST['addattr'] ?? ''),
				':qtype'=>$_POST['qtype'], ':control'=>$_POST['control'], ':qcontrol'=>$_POST['qcontrol'], ':qtext'=>$_POST['qtext'], ':answer'=>$_POST['answer'],
				':hasimg'=>$_POST['hasimg'], ':ancestors'=>$ancestors, ':ancestorauthors'=>$ancestorauthors, ':extref'=>$extref, ':replaceby'=>$replaceby,
				':solution'=>$_POST['solution'], ':solutionopts'=>$solutionopts, ':isrand'=>$isrand, ':a11yalttype'=>$a11yalttype, ':a11yalt'=>$a11yalt));
			$qsetid = $DBH->lastInsertId();
			$_GET['id'] = $qsetid;
			require_once __DIR__ . '/../includes/qsearchsync.php';
			qsearchSyncIds($DBH, $qsetid);

			if ($existingDraft !== null) {
				// Delete the draft row before syncing/cleaning up images
				$stmDelDraft = $DBH->prepare("DELETE FROM imas_question_drafts WHERE id = :id");
				$stmDelDraft->execute([':id' => (int) $existingDraft['id']]);
				$draftid = 0;
				unset($_GET['draftid']);

				$finalImages = [];
				if (isset($existingDraft['meta']['images']) && is_array($existingDraft['meta']['images'])) {
					foreach ($existingDraft['meta']['images'] as $img) {
						$imgId = (string) $img['id'];
						if (isset($_POST['delimg-' . $imgId])) {
							continue;
						}
						$var = $img['var'];
						$alt = $img['alttext'];
						if (isset($_POST['imgvar-' . $imgId])) {
							$newvar = preg_replace('/[^\w\[\]]/', '', $_POST['imgvar-' . $imgId]);
							$newalt = Sanitize::stripHtmlTags($_POST['imgalt-' . $imgId] ?? '');
							if (trim($newvar) === '') {
								$errmsg .= '<p>' . _('Need to specify variable for image to be referenced by') . '</p>';
							} else if (in_array($newvar, $disallowedvar)) {
								$errmsg .= "<p>".Sanitize::encodeStringForDisplay($newvar)." is not an allowed variable name</p>";
							} else {
								$var = $newvar;
								$alt = $newalt;
							}
						}
						$finalImages[] = [
							'id' => $img['id'],
							'var' => $var,
							'filename' => $img['filename'],
							'alttext' => $alt
						];
					}
				}
				$uploadedImg = qdraft_handle_image_upload(
					'imgfile',
					$_POST['newimgvar'] ?? '',
					$_POST['newimgalt'] ?? '',
					$disallowedvar,
					$errmsg
				);
				if ($uploadedImg !== null) {
					$finalImages[] = [
						'id' => 'new',
						'var' => $uploadedImg['var'],
						'filename' => $uploadedImg['filename'],
						'alttext' => $uploadedImg['alttext']
					];
				}
				qdraft_sync_images_to_live(
					$DBH,
					(int) $qsetid,
					$finalImages,
					qdraft_collect_candidate_files($existingDraft)
				);
				$imagesAlreadySynced = true;
			} else if (isset($_GET['templateid'])) {
				$stm = $DBH->prepare("SELECT var,filename,alttext,id FROM imas_qimages WHERE qsetid=:qsetid");
				$stm->execute(array(':qsetid'=>$_GET['templateid']));
				while ($row = $stm->fetch(PDO::FETCH_NUM)) {
					if (!isset($_POST['delimg-'.$row[3]])) {
						if (isset($_POST['imgvar-'.$row[3]])) {
							$newvar = preg_replace('/[^\w\[\]]/','', $_POST['imgvar-'.$row[3]]);
							$newalt = Sanitize::stripHtmlTags($_POST['imgalt-'.$row[3]] ?? '');
							if ($row[0]!=$newvar || $row[2]!=$newalt) {
								if (trim($newvar) !== '' && !in_array($newvar,$disallowedvar)) {
									$row[0] = $newvar;
								}
								$row[2] = $newalt;
							}
						}
						$stm2 = $DBH->prepare("INSERT INTO imas_qimages (qsetid,var,filename,alttext) VALUES (:qsetid, :var, :filename, :alttext)");
						$stm2->execute(array(':qsetid'=>$qsetid, ':var'=>$row[0], ':filename'=>$row[1], ':alttext'=>$row[2]));
					}
				}
			}

			$madelocal = false;
			$makelocalid = isset($_GET['makelocal'])
				? Sanitize::onlyInt($_GET['makelocal'])
				: intval($existingDraft['meta']['makelocal'] ?? 0);
			if ($makelocalid > 0 && isset($teacherid)) {
				//only allow repointing a question in an assessment in this course
				$stm = $DBH->prepare("SELECT iq.id FROM imas_questions AS iq JOIN imas_assessments AS ia ON iq.assessmentid=ia.id WHERE iq.id=:id AND ia.courseid=:cid");
				$stm->execute(array(':id'=>$makelocalid, ':cid'=>$cid));
				if ($stm->fetchColumn(0) !== false) {
					$stm = $DBH->prepare("UPDATE imas_questions SET questionsetid=:questionsetid WHERE id=:id");
					$stm->execute(array(':questionsetid'=>$qsetid, ':id'=>$makelocalid));
					$madelocal = true;
				}
			}
			if ($madelocal) {
				$outputmsg .= " "._("Local copy of Question Created")." ";
				$frompot = 0;
			} else {
				$outputmsg .= " "._("Question Added to QuestionSet.")." ";
				$frompot = 1;
			}
			$isok = true;
			}
		}

		if ($isok && !$imagesAlreadySynced) {
			//upload image files if attached
			if (!empty($_FILES['imgfile']['name'])) {
				$newvar = preg_replace('/[^\w\[\]]/','', $_POST['newimgvar']);
				if (!is_uploaded_file($_FILES['imgfile']['tmp_name'])) {
					switch($_FILES['imgfile']['error']){
					case 1:
					case 2: //uploaded file exceeds the MAX_FILE_SIZE directive that was specified in the html form
					  $errmsg .= _("The file you are trying to upload is too big.");
					  break;
					case 3: //uploaded file was only partially uploaded
					  $errmsg .= _("The file you are trying upload was only partially uploaded.");
					  break;
					default: //a default error, just in case!  :)
					  $errmsg .= _("There was a problem with your upload.");
					  break;
						}
				} else if (trim($newvar)=='') {
					$errmsg .= "<p>"._("Need to specify variable for image to be referenced by")."</p>";
				} else if (in_array($newvar,$disallowedvar)) {
					$errmsg .= "<p>".sprintf(_("%s is not an allowed variable name"),Sanitize::encodeStringForDisplay($newvar))."</p>";
				} else {
					$uploaddir = rtrim(dirname(__FILE__), '/\\') .'/../assessment/qimages/';
					//$filename = basename($_FILES['imgfile']['name']);
					$userfilename = preg_replace('/[^\w\.\-]/','',basename(str_replace('\\','/',$_FILES['imgfile']['name'])));
					$filename = $userfilename;

					//$uploadfile = $uploaddir . $filename;
					//$t=0;
					//while(file_exists($uploadfile)){
					//	$filename = substr($filename,0,strpos($userfilename,"."))."_$t".strstr($userfilename,".");
					//	$uploadfile=$uploaddir.$filename;
					//	$t++;
					//}
					$result_array = getimagesize($_FILES['imgfile']['tmp_name']);
					$extension = pathinfo($_FILES['imgfile']['name'], PATHINFO_EXTENSION);
					$mimetype = mime_content_type($_FILES['imgfile']['tmp_name']);
					$is_alt_img = (in_array($mimetype, ['image/svg+xml']) &&
						in_array($extension, ['svg']));
					if ($result_array === false && !$is_alt_img) {
						$errmsg .= "<p>"._("File is not image file")."</p>";
					} else {
						if (($filename=storeuploadedqimage('imgfile',$filename))!==false) {
						//if (move_uploaded_file($_FILES['imgfile']['tmp_name'], $uploadfile)) {
							//echo "<p>File is valid, and was successfully uploaded</p>\n";
							$newalt = Sanitize::stripHtmlTags($_POST['newimgalt']);
							$stm = $DBH->prepare("INSERT INTO imas_qimages (var,qsetid,filename,alttext) VALUES (:var, :qsetid, :filename, :alttext)");
							$stm->execute(array(':var'=>$newvar, ':qsetid'=>$qsetid, ':filename'=>$filename, ':alttext'=>$newalt));
							$stm = $DBH->prepare("UPDATE imas_questionset SET hasimg=1 WHERE id=:id");
							$stm->execute(array(':id'=>$qsetid));
						} else {
							echo "<p>"._("Error uploading image file!")."</p>\n";
							exit;
						}
					}
				}
			}
		}

		//update libraries (skip when saving a draft so live assignments are untouched)
		if (!$savedraft) {
		$newlibs = explode(",",$_POST['libs']);

		if (in_array('0',$newlibs)) { //we'll handle unassigned as a special case
			array_shift($newlibs);
		}

		if ($_POST['libs']=='') {
			$newlibs = array();
		}

		$allcurrentlibs = array();
		$alldeletedlibs = array();
		//$query = "SELECT ili.libid,ili.deleted FROM imas_library_items AS ili JOIN imas_libraries AS il ON ";
		//$query .= "ili.libid=il.id OR ili.libid=0 WHERE ili.qsetid=:qsetid";
		$query = "SELECT libid,deleted FROM imas_library_items WHERE qsetid=:qsetid";
		$stm = $DBH->prepare($query);
		$stm->execute(array(':qsetid'=>$qsetid));
		while($row = $stm->fetch(PDO::FETCH_NUM)) {
			if ($row[1]==0) {
				$allcurrentlibs[] = $row[0];
			} else {
				$alldeletedlibs[] = $row[0];
			}
		}
		if ($isadmin) {
			$haverightslibs = $allcurrentlibs;
		} else {
			if ($isgrpadmin) {
				$query = "SELECT ili.libid FROM imas_library_items AS ili,imas_users WHERE ili.ownerid=imas_users.id ";
				$query .= "AND (imas_users.groupid=:groupid OR ili.libid=0) AND ili.deleted=0 AND ili.qsetid=:qsetid";
				$stm = $DBH->prepare($query);
				$stm->execute(array(':groupid'=>$groupid, ':qsetid'=>$qsetid));
			} else {
				//unassigned, or owner and lib not closed or mine
				$query = "SELECT DISTINCT ili.libid FROM imas_library_items AS ili LEFT JOIN imas_libraries AS il ON ";
				$query .= "ili.libid=il.id AND il.deleted=0 WHERE ili.qsetid=:qsetid AND ili.deleted=0 AND ";
				$query .= "(ili.libid=0 OR (ili.ownerid=:ownerid AND (il.ownerid=:ownerid2 OR il.userights%3<>1)))";

				//$query = "SELECT ili.libid FROM imas_library_items AS ili JOIN imas_libraries AS il ON ";
				//$query .= "(ili.libid=il.id OR ili.libid=0) AND il.deleted=0 WHERE ili.qsetid=:qsetid AND ili.deleted=0 ";
				//$query .= " AND ((ili.ownerid=:ownerid AND (il.ownerid=:ownerid2 OR il.userights%3<>1)) OR ili.libid=0)";
				$stm = $DBH->prepare($query);
				$stm->execute(array(':qsetid'=>$qsetid, ':ownerid'=>$userid, ':ownerid2'=>$userid));
			}
			$haverightslibs = array();
			while($row = $stm->fetch(PDO::FETCH_NUM)) {
				$haverightslibs[] = $row[0];
			}
		}

		//remove any that we have the rights to but are not in newlibs
		$toremove = array_values(array_diff($haverightslibs,$newlibs));
		//undelete any libs that are new and in deleted libs
		$toundelete = array_values(array_intersect($newlibs,$alldeletedlibs));
		//add any new librarys that are not current and aren't being undeleted
		$toadd = array_values(array_diff($newlibs,$allcurrentlibs,$toundelete));

		//no selected libs, we're removing all current libs (or none of either)
		// nothing to undelete, nothing to add.
		// Create unassigned
		if (count($newlibs)==0 && count($toremove)==count($allcurrentlibs) && count($toundelete)==0 && count($toadd)==0) {
			if (in_array(0, $alldeletedlibs)) {  //have unassigned to undelete
				$toundelete[] = 0;
			} else if (count($toremove)==1 && $toremove[0]==0) { //already have an unassigned - don't delete it
				array_shift($toremove);
			} else { //create new unassigned
				$toadd[] = 0;
			}
		}

		$now = time();
		if (count($toundelete)>0) {
			foreach($toundelete as $libid) {
				$stm = $DBH->prepare("UPDATE imas_library_items SET deleted=0,lastmoddate=:now,ownerid=:ownerid WHERE qsetid=:qsetid AND libid=:libid");
				$stm->execute(array(':libid'=>$libid, ':qsetid'=>$qsetid, ':now'=>$now, ':ownerid'=>$userid));
			}
		}
		if (count($toadd)>0) {
			foreach($toadd as $libid) {
				$stm = $DBH->prepare("INSERT INTO imas_library_items (libid,qsetid,ownerid,lastmoddate) VALUES (:libid, :qsetid, :ownerid, :now)");
				$stm->execute(array(':libid'=>$libid, ':qsetid'=>$qsetid, ':ownerid'=>$userid, ':now'=>$now));
			}
		}
		if (count($toremove)>0) {
			foreach($toremove as $libid) {
				$stm = $DBH->prepare("UPDATE imas_library_items SET deleted=1,lastmoddate=:now WHERE libid=:libid AND qsetid=:qsetid");
				$stm->execute(array(':libid'=>$libid, ':qsetid'=>$qsetid, ':now'=>$now));
			}
		}
		} // end if (!$savedraft)

		if (!$savedraft) {
			if (isset($_GET['daid'])) {
				$outputmsg .=  "<a href=\"adddrillassess.php?cid=$cid&daid=".Sanitize::onlyInt($_GET['daid'])."\">"._("Return to Drill Assessment")."</a>\n";
			} else if (!isset($_GET['aid'])) {
				$outputmsg .= "<a href=\"manageqset.php?cid=$cid\">"._("Return to Question Set Management")."</a>\n";
			} else {
				if ($frompot==1 && !empty($qsetid)) {
					$modquestion = (!empty($courseUIver) && $courseUIver > 1) ? 'modquestion2.php' : 'modquestion.php';
					$outputmsg .=  "<a href=\"$modquestion?qsetid=$qsetid&cid=$cid&aid=".Sanitize::onlyInt($_GET['aid'])."&from=$from&process=true&usedef=true\">"._("Add Question to Assessment using Defaults")."</a> | \n";
					$outputmsg .=  "<a href=\"$modquestion?qsetid=$qsetid&cid=$cid&aid=".Sanitize::onlyInt($_GET['aid'])."&from=$from\">"._("Add Question to Assessment")."</a> | \n";
				}
				$outputmsg .=  "<a href=\"$addq.php?cid=$cid&aid=".Sanitize::onlyInt($_GET['aid'])."\">"._("Return to Assessment")."</a>\n";
			}
		}
		if (!empty($_POST['test']) && $_POST['test']=="Save and Test Question") {
			$outputmsg .= "<script>addr = '$imasroot/course/$testqpage?cid=$cid&qsetid=".Sanitize::encodeUrlParam($_GET['id'])."';";
			//echo "function previewit() {";
			$outputmsg .= "previewpop = window.open(addr,'Testing','width='+(.4*screen.width)+',height='+(.8*screen.height)+',scrollbars=1,resizable=1,status=1,top=20,left='+(.6*screen.width-20));\n";
			$outputmsg .= "previewpop.focus();";
			$outputmsg .= "</script>";
			//echo "}";
			//echo "window.onload = previewit;";
		} else if ($quicksave){
			// Don't echo or die if in quicksave mode.
		} else {
			if ($errmsg == '' && !empty($_GET['daid'])) {
				header('Location: ' . $GLOBALS['basesiteurl'] . '/course/adddrillassess.php?cid='.$cid.'&daid='.Sanitize::onlyInt($_GET['daid']).'&r='.Sanitize::randomQueryStringParam());
			} else if ($errmsg == '' && !isset($_GET['aid'])) {
				header('Location: ' . $GLOBALS['basesiteurl'] . '/course/manageqset.php?cid='.$cid.'&r='.Sanitize::randomQueryStringParam());
			} else if ($errmsg == '' && $frompot==0) {
				header('Location: ' . $GLOBALS['basesiteurl'] . '/course/'.$addq.'.php?cid='.$cid.'&aid='.Sanitize::onlyInt($_GET['aid']).'&r='.Sanitize::randomQueryStringParam());
			} else {
				require_once "../header.php";
				echo $errmsg;
				echo $outputmsg;
				require_once "../footer.php";
			}
			exit;
		}
	}
	$stm = $DBH->prepare("SELECT firstName,lastName FROM imas_users WHERE id=:id");
	$stm->execute(array(':id'=>$userid));
	$row = $stm->fetch(PDO::FETCH_NUM);
	$myname = $row[1].','.$row[0];
	$hasDraft = false;
	$isNewDraft = false;
	$draftLastMod = 0;
	$liveLastMod = 0;
	$draftLiveChanged = false;
	$draftClearA11y = false;
	$draftUndelete = false;
	$originalLicenseVal = -1;
	if (isset($_GET['id'])) {
			$query = "SELECT imas_questionset.*,imas_users.groupid FROM imas_questionset,imas_users WHERE ";
			$query .= "imas_questionset.ownerid=imas_users.id AND imas_questionset.id=:id";
			$stm = $DBH->prepare($query);
			$stm->execute(array(':id'=>$_GET['id']));
			$line = $stm->fetch(PDO::FETCH_ASSOC);
            if ($line === false) {
                echo _('Invalid question ID');
                exit;
            }
			$originalLicenseVal = (int) $line['license'];
			$liveLastMod = (int) $line['lastmoddate'];

			$myq = ($line['ownerid']==$userid);
			if ($isadmin || ($isgrpadmin && $line['groupid']==$groupid) || ($line['userights']==3 && $line['groupid']==$groupid) || $line['userights']>3) {
				$myq = true;
			}
			$namelist = explode(", mb ",$line['author']);
			if ($myq && !in_array($myname,$namelist)) {
				$namelist[] = $myname;
			}
			if (isset($_GET['template'])) {
				$author = $myname;
				$myq = true;
			} else {
				$author = implode(", mb ",$namelist);
			}
			/* No longer needed with encodeStringForDisplay
			foreach ($line as $k=>$v) {
				$line[$k] = str_replace('&','&amp;',$v);
			}*/

			// Load unpublished draft if editing an existing question with edit permissions
			$activeDraft = null;
			if (!isset($_GET['template']) && $myq && !$viewonly) {
				$activeDraft = qdraft_get($DBH, intval($_GET['id']), $userid);
				if ($activeDraft !== null) {
					$hasDraft = true;
					$draftLastMod = (int) $activeDraft['lastmoddate'];
					$draftLiveChanged = ($activeDraft['base_lastmoddate'] > 0 && $liveLastMod > (int) $activeDraft['base_lastmoddate']);
					$draftClearA11y = !empty($activeDraft['meta']['cleara11yreviews']);
					$draftUndelete = !empty($activeDraft['meta']['undelete']);
					$line = qdraft_apply_to_line($line, $activeDraft, $DBH);
				}
			}

			$inlibs = array();
			if($line['extref']!='') {
				$extref = explode('~~',$line['extref']);
			} else {
				$extref = array();
			}
			$images = array();
			$images['vars'] = array();
			$images['files'] = array();
			$images['alttext'] = array();
			if ($activeDraft !== null && isset($activeDraft['meta']['images']) && is_array($activeDraft['meta']['images'])) {
				$images = qdraft_images_to_editor_format($activeDraft['meta']['images']);
			} else {
				$stm = $DBH->prepare("SELECT id,var,filename,alttext FROM imas_qimages WHERE qsetid=:qsetid");
				$stm->execute(array(':qsetid'=>$_GET['id']));
				while ($row = $stm->fetch(PDO::FETCH_NUM)) {
					$images['vars'][$row[0]] = $row[1];
					$images['files'][$row[0]] = $row[2];
					$images['alttext'][$row[0]] = $row[3];
				}
			}
			if (isset($_GET['template'])) {
				$stm = $DBH->prepare("SELECT deflib,usedeflib FROM imas_users WHERE id=:id");
				$stm->execute(array(':id'=>$userid));
				list($deflib,$usedeflib) = $stm->fetch(PDO::FETCH_NUM);

				if (isset($_GET['makelocal'])) {
					$inlibs[] = $deflib;
					$line['description'] .= " (local for $userfullname)";
				} else {
					$line['description'] .= " (copy by $userfullname)";
					if ($usedeflib==1) {
						$inlibs[] = $deflib;
					} else {
						$query = "SELECT imas_libraries.id,imas_libraries.ownerid,imas_libraries.userights,imas_libraries.groupid ";
						$query .= "FROM imas_libraries,imas_library_items WHERE imas_library_items.libid=imas_libraries.id ";
						$query .= "AND imas_library_items.qsetid=:qsetid AND imas_library_items.deleted=0";
						$stm = $DBH->prepare($query);
						$stm->execute(array(':qsetid'=>$_GET['id']));
						while ($row = $stm->fetch(PDO::FETCH_NUM)) {
							if ($row[2] == 8 || ($row[3]==$groupid && ($row[2]%3==2)) || $row[1]==$userid) {
								$inlibs[] = $row[0];
							}
						}
					}
				}
				/*$query = "SELECT imas_library_items.libid FROM imas_library_items,imas_libraries WHERE ";
				$query .= "imas_library_items.libid=imas_libraries.id AND (imas_libraries.ownerid=$userid OR imas_libraries.userights=2) ";
				$query .= "AND qsetid='{$_GET['id']}'";
				$result = mysql_query($query) or die("Query failed : $query" . mysql_error());
				while ($row = mysql_fetch_row($result)) {
					$inlibs[] = $row[0];
				}*/
				$locklibs = array();
				$addmod = _("Add Question");
				$stm = $DBH->prepare("SELECT qrightsdef FROM imas_users WHERE id=:id");
                $stm->execute(array(':id'=>$userid));
                $qrightsdef = $stm->fetchColumn(0);
				$line['userights'] = $CFG['GEN']['newQuestionUseRights'] ?? 0;

			} else {
				if ($isadmin) {
					$stm = $DBH->prepare("SELECT DISTINCT libid FROM imas_library_items WHERE qsetid=:qsetid AND imas_library_items.deleted=0");
					$stm->execute(array(':qsetid'=>$_GET['id']));
				} else if ($isgrpadmin) {
					$query = "SELECT DISTINCT ili.libid FROM imas_library_items AS ili,imas_users WHERE ili.ownerid=imas_users.id ";
					$query .= "AND imas_users.groupid=:groupid AND ili.qsetid=:qsetid AND ili.deleted=0";
					$stm = $DBH->prepare($query);
					$stm->execute(array(':groupid'=>$groupid, ':qsetid'=>$_GET['id']));
				} else {
					$stm = $DBH->prepare("SELECT DISTINCT libid FROM imas_library_items WHERE qsetid=:qsetid AND ownerid=:ownerid AND deleted=0");
					$stm->execute(array(':qsetid'=>$_GET['id'], ':ownerid'=>$userid));
				}
				//$query = "SELECT libid FROM imas_library_items WHERE qsetid='{$_GET['id']}' AND imas_library_items.ownerid='$userid'";
				while ($row = $stm->fetch(PDO::FETCH_NUM)) {
					$inlibs[] = $row[0];
				}

				$locklibs = array();
				if (!$isadmin) {
					if ($isgrpadmin) {
						$query = "SELECT ili.libid FROM imas_library_items AS ili,imas_users WHERE ili.ownerid=imas_users.id ";
						$query .= "AND imas_users.groupid!=:groupid AND ili.qsetid=:qsetid AND ili.deleted=0";
						$stm = $DBH->prepare($query);
						$stm->execute(array(':qsetid'=>$_GET['id'], ':groupid'=>$groupid));
					} else if (!$isadmin) {
						$stm = $DBH->prepare("SELECT libid FROM imas_library_items WHERE qsetid=:qsetid AND imas_library_items.ownerid!=:userid AND deleted=0");
						$stm->execute(array(':qsetid'=>$_GET['id'], ':userid'=>$userid));
					}
					//$query = "SELECT libid FROM imas_library_items WHERE qsetid='{$_GET['id']}' AND imas_library_items.ownerid!='$userid'";
					while ($row = $stm->fetch(PDO::FETCH_NUM)) {
						$locklibs[] = $row[0];
					}
				}
				$addmod = _("Modify Question");
				//$query = "SELECT count(imas_questions.id) FROM imas_questions,imas_assessments,imas_courses WHERE imas_assessments.id=imas_questions.assessmentid ";
				//$query .= "AND imas_assessments.courseid=imas_courses.id AND imas_questions.questionsetid=:questionsetid AND imas_courses.ownerid<>:userid";
				$query = "SELECT imas_questions.id FROM imas_questions,imas_assessments,imas_courses WHERE imas_assessments.id=imas_questions.assessmentid ";
				$query .= "AND imas_assessments.courseid=imas_courses.id AND imas_questions.questionsetid=:questionsetid AND imas_courses.ownerid<>:userid LIMIT 1";
				$stm = $DBH->prepare($query);
				$stm->execute(array(':questionsetid'=>$_GET['id'], ':userid'=>$userid));
				$inusecnt = $stm->fetchColumn(0);
			}

			if (count($inlibs)==0 && count($locklibs)==0) {
				$inlibs = array(0);
			}
			$inlibs = implode(",",$inlibs);
			$locklibs = implode(",",$locklibs);

			if (trim($line['qcontrol'])!='') {
				$line['control'] .= "\n\n".$line['qcontrol'];
				$line['qcontrol'] = '';
			}
			if (trim($line['answer'])!='') {
				$line['control'] .= "\n\n".$line['answer'];
				$line['answer'] = '';
			}

			$line['qtext'] = preg_replace('/<span class="AM">(.*?)<\/span>/','$1',$line['qtext']);

			$stm = $DBH->prepare("SELECT count(userid) FROM imas_a11yreviews WHERE qsetid=? AND review=0");
			$stm->execute([$_GET['id']]);
			$bada11yreviews = $stm->fetchColumn(0);
	} else if ($draftid > 0) {
			$activeDraft = qdraft_get_by_id($DBH, $draftid, $userid);
			if ($activeDraft === null) {
				if ($quicksave) {
					exit(json_encode([
						'errmsg' => _('Draft not found (it may have already been saved to live or discarded).'),
						'outputmsg' => '',
						'a11yerr' => '',
						'images' => ['vars' => [], 'files' => [], 'alttext' => []],
						'extref' => []
					]));
				}
				require_once "../header.php";
				echo '<p class="noticetext">' . _('Draft not found (it may have already been saved to live or discarded).') . '</p>';
				require_once "../footer.php";
				exit;
			}
			if ((int) $activeDraft['qsetid'] > 0) {
				header('Location: ' . $GLOBALS['basesiteurl'] . '/course/moddataset.php?cid=' . $cid . '&id=' . (int) $activeDraft['qsetid']);
				exit;
			}
			$myq = true;
			$hasDraft = true;
			$isNewDraft = true;
			$draftLastMod = (int) $activeDraft['lastmoddate'];
			$line = qdraft_build_new_line($DBH, $activeDraft, $userid);
			if (!empty($activeDraft['meta']['templateid'])) {
				$stmLic = $DBH->prepare("SELECT license FROM imas_questionset WHERE id = :id");
				$stmLic->execute([':id' => (int) $activeDraft['meta']['templateid']]);
				$tLic = $stmLic->fetchColumn(0);
				if ($tLic !== false) {
					$originalLicenseVal = (int) $tLic;
				}
			}
			$extref = ($line['extref'] !== '') ? explode('~~', $line['extref']) : [];
			$images = (isset($activeDraft['meta']['images']) && is_array($activeDraft['meta']['images']))
				? qdraft_images_to_editor_format($activeDraft['meta']['images'])
				: ['vars' => [], 'files' => [], 'alttext' => []];
			$inlibs = trim((string) ($activeDraft['meta']['libs'] ?? ''));
			if ($inlibs === '') {
				$inlibs = '0';
			}
			$locklibs = '';
			$author = $myname;
			$bada11yreviews = 0;
			if (trim($line['qcontrol']) != '') {
				$line['control'] .= "\n\n" . $line['qcontrol'];
				$line['qcontrol'] = '';
			}
			if (trim($line['answer']) != '') {
				$line['control'] .= "\n\n" . $line['answer'];
				$line['answer'] = '';
			}
			$line['qtext'] = preg_replace('/<span class="AM">(.*?)<\/span>/', '$1', $line['qtext']);
			$addmod = _("Add Question");
	} else {
			$myq = true;
            $line = array();
			$line['description'] = _("Enter description here");
			$stm = $DBH->prepare("SELECT qrightsdef FROM imas_users WHERE id=:id");
            $stm->execute(array(':id'=>$userid));
            $qrightsdef = $stm->fetchColumn(0);
			$line['userights'] = $CFG['GEN']['newQuestionUseRights'] ?? 0;
            $line['author'] = '';
			$line['license'] = isset($CFG['GEN']['deflicense'])?$CFG['GEN']['deflicense']:1;
            $line['otherattribution'] = '';
			$line['qtype'] = "number";
			$line['control'] = '';
			$line['qcontrol'] = '';
			$line['qtext'] = '';
			$line['answer'] = '';
			$line['solution'] = '';
			$line['solutionopts'] = 6;
			$line['hasimg'] = 0;
			$line['deleted'] = 0;
			$line['replaceby'] = 0;
			$line['a11yalttype'] = 0;
			$line['a11yalt'] = '';
			$searchaid = isset($_GET['aid']) ? Sanitize::onlyInt($_GET['aid']) : 0;
			if (isset($_GET['aid']) && isset($_SESSION['lastsearchlibs'.$searchaid])) {
				$inlibs = $_SESSION['lastsearchlibs'.$searchaid];
			} else if (isset($_SESSION['lastsearchlibs'.$cid])) {
				//$searchlibs = explode(",",$_SESSION['lastsearchlibs']);
				$inlibs = $_SESSION['lastsearchlibs'.$cid];
			} else {
				$inlibs = $userdeflib;
			}
			if (is_array($inlibs)) {
				$inlibs = implode(',', $inlibs);
			}
			$inlibs = (string) ($inlibs ?? '0');
			$locklibs='';
			$images = array();
			$extref = array();
			$author = $myname;
			$bada11yreviews = 0;
			$inlibssafe = implode(',', array_map('intval', explode(',',$inlibs)));
			if (!isset($_GET['id']) || isset($_GET['template'])) {
				$oklibs = array();
				$stm = $DBH->query("SELECT id,ownerid,userights,groupid FROM imas_libraries WHERE id IN ($inlibssafe)");
				while ($row = $stm->fetch(PDO::FETCH_NUM)) {
					if ($row[2] == 8 || ($row[3]==$groupid && ($row[2]%3==2)) || $row[1]==$userid) {
						$oklibs[] = $row[0];
					}
				}
				if (count($oklibs)>0) {
					$inlibs = implode(",",$oklibs);
				} else {$inlibs = '0';}
			}

			$addmod = _("Add Question");
	}
    $canedit = $myq;
    if ($viewonly) {
        $canedit = false;
    }
	if (!$canedit) {
		$addmod = _('View Question Code');
	}
	$canDraft = $canedit;

	$inlibssafe = implode(',', array_map('intval', explode(',',$inlibs)));

	$lnames = array();
	if (substr($inlibs,0,1)==='0') {
		$lnames[] = "Unassigned";
	}
	$stm = $DBH->query("SELECT name FROM imas_libraries WHERE id IN ($inlibssafe)");
	while ($row = $stm->fetch(PDO::FETCH_NUM)) {
		$lnames[] = $row[0];
	}
	$lnames = implode(", ",$lnames);

    $olnames = '';
    if ($locklibs != '') {
        $locklibssafe = implode(',', array_map('intval', explode(',',$locklibs)));
        $olnames = [];
        $stm = $DBH->query("SELECT name FROM imas_libraries WHERE id IN ($locklibssafe)");
        while ($row = $stm->fetch(PDO::FETCH_NUM)) {
            $olnames[] = $row[0];
        }
        $olnames = implode(", ",$olnames);
    }

	$a11yscan = new A11yScanner($DBH, $cid);
	$a11yscan->scan($line['control'].';;'.$line['qtext'], '', '', '', '', false, null, 1, true);
	$a11yscan->a11ycheckvids();
	$errors = $a11yscan->geterrors();
	$a11yerr = '';
	foreach ($errors[1] as $err) {
		if ($err[0] == _('Table with no header cells (th). If this is a layout table, add role="presentation" or "none"')) {
			$a11yerr .= Sanitize::encodeStringForDisplay(_('Table with no header cells (th). If this is a layout table, add role="presentation" or "none".')) . ' ' 
			. sprintf(Sanitize::encodeStringForDisplay(_('If it is a data table, you can the %stable fixer%s to help adjust it.')), '<a href="../docs/helpers/tablefixer.html" target="_blank">', '</a>');
		} else {
			$a11yerr .= Sanitize::encodeStringForDisplay($err[0]).'. ';			
		}
	}
	if (count($extref)>0) {
		for ($i=0;$i<count($extref);$i++) {
			$extrefpt = explode('!!',$extref[$i]);
			if ($extrefpt[0]=='video' && count($extrefpt)>2 && $extrefpt[2]==0) {
				$a11yerr .= sprintf(_('Uncaptioned video (%s). '), Sanitize::encodeStringForDisplay($extrefpt[1]));
			}
		}
	}
	if (!empty($images['alttext'])) {
		foreach ($images['alttext'] as $imn=>$alt) {
			if (empty($alt)) {
				$a11yerr .= sprintf(_('Blank alt text on image variable %s'), Sanitize::encodeStringForDisplay($images['vars'][$imn]));
			}
		}
	}
	if ($a11yerr !== '') {
		$a11yerr = '<span class="noticetext">'._('Potential Accessibility Issue:').'</span> '.$a11yerr;
	}

	// Build form action
	$formAction = "moddataset.php?process=true"
		. (isset($_GET['cid']) ? "&cid=$cid" : "")
		. (isset($_GET['daid']) ? "&daid=".Sanitize::encodeUrlParam($_GET['daid']) : "")
		. (isset($_GET['aid']) ? "&aid=".Sanitize::encodeUrlParam($_GET['aid'])."&from=$from" : "")
		. ((isset($_GET['id']) && !isset($_GET['template'])) ? "&id=".Sanitize::encodeUrlParam($_GET['id']) : "")
		. (isset($_GET['template']) ? "&templateid=".Sanitize::encodeUrlParam($_GET['id']) : "")
		. ((!isset($_GET['id']) && $draftid > 0) ? "&draftid=".Sanitize::encodeUrlParam($draftid) : "")
		. (isset($_GET['makelocal']) ? "&makelocal=".Sanitize::encodeUrlParam($_GET['makelocal']) : "")
        . ($frompot==1 ? "&frompot=1" : "");

	// If in quick-save mode, build return packet and exit here
	if ($quicksave) {
		// Build return packet
		$qsPacket = array();
		$qsPacket['formAction'] = $formAction; // Form action
		$qsPacket['images'] = $images; //  Images array
		$qsPacket['outputmsg'] = $outputmsg; // output message
		$qsPacket['errmsg'] = $errmsg;
		$qsPacket['a11yerr'] = $a11yerr;
		$extrefqs = array();
		for ($i=0;$i<count($extref);$i++) {
			$extrefpt = explode('!!',$extref[$i]);
			$type = ucfirst(Sanitize::simpleString($extrefpt[0]));
			if ($extrefpt[0]=='video' && count($extrefpt)>2 && $extrefpt[2]==1) {
				$type .= ' (cc)';
			}
            $extrefqs[$i] = array($type,Sanitize::encodeUrlForHref($extrefpt[1]));
            if (!empty($extrefpt[3])) {
                $extrefqs[$i][2] = Sanitize::encodeStringForDisplay($extrefpt[3]);
            }
		}
		$qsPacket['extref'] = $extrefqs;
		$qsPacket['id'] = isset($_GET['id']) ? intval($_GET['id']) : 0;
		$qsPacket['draftid'] = $draftid;
		$qsPacket['isDraft'] = $hasDraft;
		$qsPacket['isNewDraft'] = $isNewDraft;
		$qsPacket['canDraft'] = $canDraft;
		$qsPacket['draftLastMod'] = $hasDraft ? tzdate('m/d/y g:i a', $draftLastMod) : '';
		$qsPacket['liveChanged'] = $draftLiveChanged;
		$qsPacket['liveLastMod'] = $draftLiveChanged ? tzdate('m/d/y g:i a', $liveLastMod) : '';
		if ($isNewDraft && $draftid > 0) {
			$qsPacket['previewUrl'] = "$imasroot/course/testquestion2.php?cid=$cid&draftid=$draftid";
		} else if ($hasDraft && !empty($_GET['id'])) {
			$qsPacket['previewUrl'] = "$imasroot/course/testquestion2.php?cid=$cid&qsetid=" . intval($_GET['id']) . "&draft=1";
		} else {
			$qsPacket['previewUrl'] = "$imasroot/course/$testqpage?cid=$cid&qsetid=" . intval($_GET['id'] ?? 0);
		}
		// Build img base url
		if (isset($GLOBALS['CFG']['GEN']['AWSforcoursefiles']) && $GLOBALS['CFG']['GEN']['AWSforcoursefiles'] == true){
			$qsPacket['imgUrlBase'] = $urlmode."{$GLOBALS['AWSbucket']}.s3.amazonaws.com/qimages/";
		} else {
			$qsPacket['imgUrlBase'] = "$imasroot/assessment/qimages/";
		}
		// Return the packet
		exit(json_encode($qsPacket, JSON_INVALID_UTF8_IGNORE));
	}

	/// Start display ///
	$pagetitle = ($hasDraft ? _("[DRAFT] ") : "") . _("Question Editor");
	$placeinhead = '';

	$useeditor = "noinit";
	$editorquestionids = "qtext,solution"; //question editors: uploads stored publicly
	$placeinhead .= '<script type="text/javascript" src="'.$staticroot.'/javascript/cm6/dist/codemirror6.min.js?v=123126b18118"></script>';
	$placeinhead .= '<link rel="stylesheet" href="'.$staticroot.'/javascript/cm6/dist/codemirror6.min.css?v=123126787072">';

	//$placeinhead .= '<script src="//sagecell.sagemath.org/embedded_sagecell.js"></script>'.PHP_EOL;
	$placeinhead .= '<script type="text/javascript">
	  var editoron = 0; var seditoron = 0;';
	if (!isset($CFG['GEN']['noFileBrowser'])) {
		$placeinhead .= 'var filePickerCallBackFunc = filePickerCallBack;';
	} else {
		$placeinhead .= 'var filePickerCallBackFunc = null;';
	}

	if (isset($_GET['id'])) {
		$placeinhead .= 'var originallicense = '.$originalLicenseVal.';';
	} else {
		$placeinhead .= 'var originallicense = -1;';
	}
	$placeinhead .=  'var initFormAction = "' . $formAction . '";';
	$placeinhead .= 'var basetestaddr = "' . $imasroot. '/course/'.$testqpage.'?cid='.$cid.'&qsetid=";';
	$placeinhead .= 'var basedrafttestaddr = "' . $imasroot. '/course/testquestion2.php?cid='.$cid.'&qsetid=";';
	$placeinhead .= 'var inittestaddr = basetestaddr +"'.Sanitize::encodeUrlParam($_GET['id'] ?? 0).'";';
	$placeinhead .= 'var initdrafttestaddr = basedrafttestaddr +"'.Sanitize::encodeUrlParam($_GET['id'] ?? 0).'";';
	$placeinhead .= 'var canedit = ' . ($canedit ? "true" : "false") . ';';
	$placeinhead .= 'var canDraft = ' . ($canDraft ? "true" : "false") . ';';
	$placeinhead .= 'var hasDraft = ' . ($hasDraft ? "true" : "false") . ';';
	$placeinhead .= 'var isNewDraft = ' . ($isNewDraft ? "true" : "false") . ';';
	$placeinhead .= 'var currentDraftId = ' . ($isNewDraft ? intval($draftid) : 0) . ';';
	$modquestion = (!empty($courseUIver) && $courseUIver > 1) ? 'modquestion2.php' : 'modquestion.php';
	$placeinhead .= 'var draftReturnContext = ' . json_encode([
		'cid' => $cid,
		'hasAid' => isset($_GET['aid']),
		'aid' => isset($_GET['aid']) ? Sanitize::onlyInt($_GET['aid']) : 0,
		'hasDaid' => isset($_GET['daid']),
		'daid' => isset($_GET['daid']) ? Sanitize::onlyInt($_GET['daid']) : 0,
		'from' => $from,
		'addq' => $addq,
		'modquestion' => $modquestion,
		'frompot' => $frompot
	], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) . ';';

	$placeinhead .= '</script>';
	$placeinhead .= '<script type="text/javascript" src="'.$staticroot.'/javascript/moddataset.js?v=010127"></script>';

	$placeinhead .= "<script src=\"$staticroot/javascript/solver.js?v=121926\" type=\"text/javascript\"></script>\n";
	$placeinhead .= '<style type="text/css">.cm-editor {font-size: medium;border: 1px solid #ccc;}
		#ccbox .cm-editor, #qtbox .cm-editor, #solutionwrapper .cm-editor {max-height:70vh;}
		#ccbox .cm-scroller, #qtbox .cm-scroller, #solutionwrapper .cm-scroller {min-height:150px;}
			.boxexpanded .cm-editor {max-height:none !important; min-height: 90vh;}
			.sizetoggle svg {width:1em; height:1em; vertical-align:-0.125em; fill:none; stroke:currentColor; stroke-width:1.5;}
			.sizetoggle .icon-collapse, .sizetoggle[aria-pressed=true] .icon-expand {display:none;}
			.sizetoggle[aria-pressed=true] .icon-collapse {display:inline;}
		
		.cm-editor { -webkit-text-size-adjust: 100%; }
        .dd-active {background-color: #eef;}
		#description { width: 98% }
		.draft-banner {
			background: #fff4cc;
			border: 2px solid #d97706;
			border-left: 6px solid #b45309;
			border-radius: 4px;
			padding: 10px 14px;
			margin: 10px 0 14px 0;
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
		.draft-stale-warn {
			margin-top: 6px;
			font-weight: bold;
		}
		.discardDraftBtn {
			color: #991b1b;
		}
		.draft-editor-wrap {
			border-left: 6px solid #b45309;
			padding-left: 10px;
		}
		</style>';
	$placeinhead .= "<link href=\"$staticroot/course/solver.css?v=121926\" rel=\"stylesheet\">";
	$placeinhead .= "<style>.quickSaveButton {display:none;}</style>";

	require_once "../header.php";


	if (isset($_GET['aid'])) {
		echo "<div class=breadcrumb>$breadcrumbbase <a href=\"course.php?cid=$cid\">".Sanitize::encodeStringForDisplay($coursename)."</a> ";
		echo "&gt; <a href=\"$addq.php?aid=".Sanitize::onlyInt($_GET['aid'])."&cid=$cid\">"._("Add/Remove Questions")."</a> &gt; ".Sanitize::encodeStringForDisplay($addmod)."</div>";

	} else if (isset($_GET['daid'])) {
		echo "<div class=breadcrumb>$breadcrumbbase <a href=\"course.php?cid=$cid\">".Sanitize::encodeStringForDisplay($coursename)."</a> ";
		echo "&gt; <a href=\"adddrillassess.php?daid=".Sanitize::encodeUrlParam($_GET['daid'])."&cid=$cid\">"._("Add Drill Assessment")."</a> &gt; ".Sanitize::encodeStringForDisplay($addmod)."</div>";
	} else {
		if ($cid==="admin") {
			echo "<div class=breadcrumb>$breadcrumbbase <a href=\"../admin/admin2.php\">Admin</a> ";
			echo "&gt; <a href=\"manageqset.php?cid=admin\">"._("Manage Question Set")."</a> &gt; ".Sanitize::encodeStringForDisplay($addmod)."</div>\n";
		} else {
			echo "<div class=breadcrumb><a href=\"../index.php\">"._("Home")."</a> ";
			if ($cid>0) {
				echo "&gt; <a href=\"course.php?cid=$cid\">".Sanitize::encodeStringForDisplay($coursename)."</a>";
			}
			echo " &gt; <a href=\"manageqset.php?cid=$cid\">"._("Manage Question Set")."</a> &gt; ".Sanitize::encodeStringForDisplay($addmod)."</div>\n";
		}

	}

	echo '<div id="headermoddataset" class="pagetitle">';
	echo "<h1>" , Sanitize::encodeStringForDisplay($addmod);
	echo ' <span id="headerDraftBadge" class="draft-badge"' . ($hasDraft ? '' : ' style="display:none;"') . '>' . _('DRAFT') . '</span>';
	echo "</h1>\n";
	echo '</div>';

	echo '<div id="draftBanner" class="draft-banner" role="status"' . ($hasDraft ? '' : ' style="display:none;"') . '>';
	echo '<div><span class="draft-badge">' . _('DRAFT') . '</span>';
	echo '<strong id="draftBannerTitle">' . ($isNewDraft
		? _('You are editing a new unpublished question draft.')
		: _('You are editing an unpublished draft of this question.')) . '</strong> ';
	echo '<span id="draftModInfo">';
	if ($hasDraft && $draftLastMod > 0) {
		echo sprintf(_('Last saved %s.'), Sanitize::encodeStringForDisplay(tzdate('m/d/y g:i a', $draftLastMod)));
	}
	echo '</span> ';
	echo '<span id="draftBannerSub">' . ($isNewDraft
		? _('This question has not been added to the live question bank yet. If you leave this page without saving to live, this draft will be discarded.')
		: _('Changes will not affect the live question until you save them to live.')) . '</span>';
	echo '</div>';
	echo '<div id="draftStaleWarn" class="noticetext draft-stale-warn"' . ($draftLiveChanged ? '' : ' style="display:none;"') . '>';
	if ($draftLiveChanged) {
		echo sprintf(_('Warning: The live question was modified on %s after this draft was started. Saving this draft to live will overwrite those changes.'), Sanitize::encodeStringForDisplay(tzdate('m/d/y g:i a', $liveLastMod)));
	}
	echo '</div>';
	echo '<div class="draft-banner-actions">';
	echo '<button type="button" class="primary" onclick="quickSaveQuestion(true)">' . _('Save Changes to Live') . '</button>';
	echo '<button type="button" onclick="quickSaveQuestion(false)">' . _('Save Draft and Preview') . '</button>';
	echo '<button type="button" class="discardDraftBtn" onclick="discardDraft()">' . _('Discard Draft') . '</button>';
	$livePreviewHref = $imasroot . '/course/testquestion2.php?cid=' . $cid . '&qsetid=' . Sanitize::encodeUrlParam($_GET['id'] ?? 0);
	echo '<a id="previewLiveLink" href="' . Sanitize::encodeStringForDisplay($livePreviewHref) . '" target="TestingLive" class="small"' . ($isNewDraft ? ' style="display:none;"' : '') . '>' . _('Preview Live Version') . '</a>';
	echo '</div>';
	echo '</div>';

	echo "<div id='errmsgContainer' class='noticetext".($errmsg==''?'':' cpmid')."'>$errmsg</div>";
	echo "<div id='outputmsgContainer'".($outputmsg==''?'':' class=cpmid').">$outputmsg</div>";
	echo "<div id='a11yerrContainer' class='".($a11yerr==''?'':' cpmid')."'>$a11yerr</div>";

	if (strpos($line['control'],'end stored values - Tutorial Style')!==false) {
		echo '<p>'._('This question appears to be a Tutorial Style question.').'  <a href="modtutorialq.php?'.Sanitize::encodeStringForDisplay($_SERVER['QUERY_STRING']).'">'._('Open in the tutorial question editor').'</a></p>';
	}

	if ($line['deleted']==1) {
		echo '<p class=noticetext>'._('This question has been marked for deletion.  This might indicate there is an error in the question. It is recommended you discontinue use of this question when possible').'</p>';
	}

	if (isset($inusecnt) && $inusecnt>0 && $canedit) {
		/*
		echo '<p class=noticetext>'._('This question is currently being used in ');
		if ($inusecnt>1) {
			echo Sanitize::onlyInt($inusecnt)._(' assessments that are not yours.  ');
		} else {
			echo _('one assessment that is not yours.  ');
		}
		*/
		echo '<p class=noticetext>'._('This question is currently being used in at least one assessment that is not yours. ');
		echo _('In consideration of the other users, if you want to make changes other than minor fixes to this question, consider creating a new version of this question instead.').'  </p>';
	}
	if (isset($_GET['qid'])) {
		echo "<p>".sprintf(_("%sTemplate this question%s for use in this assessment.  "),"<a href=\"moddataset.php?id=" . Sanitize::onlyInt($_GET['id']) . "&cid=$cid&aid=".Sanitize::onlyInt($_GET['aid'])."&template=true&makelocal=" . Sanitize::onlyInt($_GET['qid']) . "\">","</a>");
		echo _("This will let you modify the question for this assessment only without affecting the library version being used in other assessments.")."</p>";
	}
    if (!$myq && !$canedit) {
		echo "<p class=noticetext>"._("This question is not set to allow you to modify the code.  You can only view the code and make additional library assignments")."</p>";
	} else if ($viewonly) {
		echo "<p class=noticetext>"._("This view will not allow you to modify the code.  You can only view the code and make additional library assignments")."</p>";
    } 
	if ($canedit && $bada11yreviews>0) {
		echo '<p class="noticetext a11ynegrev">'.sprintf(_('This question has received %d "needs work" accessibility reviews.'), $bada11yreviews).'</p>';
	}
?>
<form id=mainform enctype="multipart/form-data" method=post action="<?php echo $formAction; // Sanitized near line 806 ?>">
<?php
if ($viewonly) {
    echo '<input type=hidden name=viewonly value=1 />';
}
?>
<input type="hidden" name="hasimg" value="<?php echo Sanitize::encodeStringForDisplay($line['hasimg']);?>"/>
<p>
<label for=description><?php echo _('Description');?></label>:<br>
<textarea cols=60 rows=4 name=description id=description <?php if (!$canedit) echo "disabled";?>><?php echo Sanitize::encodeStringForDisplay($line['description'], true);?></textarea>
</p>
<p>
<?php echo _('Author');?>: <?php echo Sanitize::encodeStringForDisplay($line['author']); ?> <input type="hidden" name="author" value="<?php echo Sanitize::encodeStringForDisplay($author); ?>">
</p>
<?php
if (!isset($line['ownerid']) || isset($_GET['template']) || $line['ownerid']==$userid || ($line['userights']==3 && $line['groupid']==$groupid) || $isadmin || ($isgrpadmin && $line['groupid']==$groupid)) {
    echo '<p>';
	echo '<label for=userights>'._('Use Rights:').'</label> <select name="userights" id="userights">';
	echo "<option value=\"0\" ";
	if ($line['userights']==0) {echo "SELECTED";}
	echo ">"._("Private")."</option>\n";
	echo "<option value=\"2\" ";
	if ($line['userights']==2) {echo "SELECTED";}
	echo ">"._("Allow use by all")."</option>\n";
	echo "<option value=\"3\" ";
	if ($line['userights']==3) {echo "SELECTED";}
	echo ">"._("Allow use by all and modifications by group")."</option>\n";
	echo "<option value=\"4\" ";
	if ($line['userights']==4) {echo "SELECTED";}
	echo ">"._("Allow use by all and modifications by all")."</option>\n";
	echo '</select><br>';
	echo '<label for=license>' . _('License:').'</label> <select name="license" id="license" onchange="checklicense()">';
	echo '<option value="0" '.($line['license']==0?'selected':'').'>Copyrighted</option>';
	echo '<option value="1" '.($line['license']==1?'selected':'').'>IMathAS / WAMAP / MyOpenMath Community License</option>';
	echo '<option value="2" '.($line['license']==2?'selected':'').'>Public Domain</option>';
	echo '<option value="3" '.($line['license']==3?'selected':'').'>Creative Commons Attribution-NonCommercial-ShareAlike</option>';
	echo '<option value="4" '.($line['license']==4?'selected':'').'>Creative Commons Attribution-ShareAlike</option>';
	echo '</select><span id="licensewarn" class=noticetext style="font-size:80%;"></span>';
	if ($line['otherattribution']=='') {
		echo '<br><button type="button" class="linkbutton" onclick="$(\'#addattrspan\').show();$(this).hide();return false;">'._('Add additional attribution').'</button>';
		echo '<span id="addattrspan" style="display:none;">';
	} else {
		echo '<br><span id="addattrspan">';
	}
	echo '<label for=addattr>'._('Additional Attribution').'</label>: <input type="text" size="80" name="addattr" id="addattr" value="'.Sanitize::encodeStringForDisplay($line['otherattribution'], true).'"/>';
	if ($line['otherattribution']!='') {
		echo '<br><span class=noticetext style="font-size:80%">'._('You should only modify the attribution if you are SURE you are removing all portions of the question that require the attribution').'</span>';
	}
	echo '</span>';
    echo '</p>';
}
?>
<script>
var curlibs = '<?php echo Sanitize::encodeStringForJavascript($inlibs);?>';
var locklibs = '<?php echo Sanitize::encodeStringForJavascript($locklibs);?>';
</script>
<p>
<?php echo _('My library assignments:'); ?> <span id="libnames"><?php echo Sanitize::encodeStringForDisplay($lnames);?></span><input type=hidden name="libs" id="libs" value="<?php echo Sanitize::encodeStringForDisplay($inlibs);?>">
<button type="button" onClick="libselect()"><?php echo _("Select Libraries"); ?></button>
<?php
if (isset($_GET['id']) && $canedit) {
	echo '<span id=libonlysubmit style="display:none"><input type=submit name=justupdatelibs value="Save Library Change Only"/></span>';
} 
if ($olnames !== '') {
    echo '<br><span class="small">' . _("Other's library assignments: ") . $olnames. '</span>';
}
?>
</p>
<div class="pdiv">
<?php echo _('Question type:'); ?> 
<div style="display:inline-block" class="dropdown" id="qtypedd">
    <button class="btn btn-default dropdown-toggle" type="button" data-toggle="dropdown">Select Type</button>
    <ul class="dropdown-menu">
      <li class="dropdown-submenu">
        <a href="#">Number</a>
        <ul class="dropdown-menu">
          <li><a href="#" data-sn="number" data-ln="Number">Numeric</a></li>
          <li><a href="#" data-sn="calculated" data-ln="Calculated Number">Calculated</a></li>
          <li><a href="#" data-sn="complex" data-ln="Complex Number">Complex</a></li>
          <li><a href="#" data-sn="calccomplex" data-ln="Calculated Complex Number">Calculated Complex</a></li>
        </ul>
      </li>
      <li class="dropdown-submenu">
        <a href="#">Selecting from Options</a>
        <ul class="dropdown-menu">
          <li><a href="#" data-sn="choices">Multiple-choice</a></li>
          <li><a href="#" data-sn="multans">Multiple-answer</a></li>
          <li><a href="#" data-sn="matching">Matching</a></li>
        </ul>
      </li>
      <li><a href="#" data-sn="numfunc">Algebraic Expression (Function)</a></li>
      <li class="dropdown-submenu">
        <a href="#">Text Entry / Upload</a>
        <ul class="dropdown-menu">
          <li><a href="#" data-sn="string">String</a></li>
          <li><a href="#" data-sn="essay">Essay</a></li>
          <li><a href="#" data-sn="file">File Upload</a></li>
         </ul>
      </li>
      <li><a href="#" data-sn="draw">Drawing</a></li>
      <li class="dropdown-submenu">
        <a href="#">N-Tuple</a>
        <ul class="dropdown-menu">
          <li><a href="#" data-sn="ntuple" data-ln="N-Tuple">Numeric</a></li>
          <li><a href="#" data-sn="calcntuple" data-ln="Calculated N-Tuple">Calculated</a></li>
          <li><a href="#" data-sn="complexntuple" data-ln="Complex N-Tuple">Complex</a></li>
          <li><a href="#" data-sn="calccomplexntuple" data-ln="Calculated Complex N-Tuple">Calculated Complex</a></li>
          <li><a href="#" data-sn="algntuple" data-ln="Algebraic N-Tuple">Algebraic</a></li>
        </ul>
      </li>
      <li class="dropdown-submenu">
        <a href="#">Matrix</a>
        <ul class="dropdown-menu">
          <li><a href="#" data-sn="matrix" data-ln="Matrix">Numeric</a></li>
          <li><a href="#" data-sn="calcmatrix" data-ln="Calculated Matrix">Calculated</a></li>
          <li><a href="#" data-sn="complexmatrix" data-ln="Complex Matrix">Complex</a></li>
          <li><a href="#" data-sn="calccomplexmatrix" data-ln="Calculated Complex Matrix">Calculated Complex</a></li>
          <li><a href="#" data-sn="algmatrix" data-ln="Algebraic Matrix">Algebraic</a></li>
        </ul>
      </li>
      <li class="dropdown-submenu">
        <a href="#">Interval</a>
        <ul class="dropdown-menu">
          <li><a href="#" data-sn="interval" data-ln="Interval">Numeric</a></li>
          <li><a href="#" data-sn="calcinterval" data-ln="Calculated Interval">Calculated</a></li>
        </ul>
      </li>
      <li class="dropdown-submenu">
        <a href="#">Chemical</a>
        <ul class="dropdown-menu">
          <li><a href="#" data-sn="chemeqn" data-ln="Chemical Equation">Equation</a></li>
          <li><a href="#" data-sn="molecule" data-ln="Chemical Molecule">Molecule</a></li>
        </ul>
      </li>
      <li><a href="#" data-sn="multipart">Multipart</a></li>
      <li><a href="#" data-sn="conditional">Conditional</a></li>
    </ul>
</div>
<input type=hidden name=qtype id=qtype value="<?php echo Sanitize::encodeStringForDisplay($line['qtype']);?>" />
</div>
<p>
<button type="button" class="linkbutton" onclick="window.open('<?php echo $imasroot;?>/help.php?section=writingquestions','Help','width='+(.35*screen.width)+',height='+(.7*screen.height)+',scrollbars=1,resizable=1,status=1,top=20,left='+(screen.width*.6));return false;"><?php echo _('Writing Questions Help'); ?></button> |
<button type="button" class="linkbutton" onclick="window.open('<?php echo $imasroot;?>/assessment/libs/libhelp.php','Help','width='+(.35*screen.width)+',height='+(.7*screen.height)+',scrollbars=1,resizable=1,status=1,top=20,left='+(screen.width*.6));return false;"><?php echo _('Macro Library Help'); ?></button>
<?php if (!isset($_GET['id']) && $draftid == 0) {
	echo ' | <a href="modtutorialq.php?'.Sanitize::encodeStringForDisplay($_SERVER['QUERY_STRING']).'">'._('Tutorial Style editor').'</a>';
}?>
</p>
<div id="draftEditorWrap"<?php echo $hasDraft ? ' class="draft-editor-wrap"' : ''; ?>>
<div id=ccbox class="skipmathrender">
<?php
function sizeToggleButton($id) {
	return '<button type="button" class="sizetoggle" aria-pressed="false" aria-label="'._('Expand to fit content').'" title="'._('Expand to fit content').'" onclick="toggleboxsize(\''.$id.'\')">'
	. '<svg class="icon-expand" viewBox="0 0 16 16" aria-hidden="true"><path d="M4 6l4-4 4 4M4 10l4 4 4-4"/></svg>'
	. '<svg class="icon-collapse" viewBox="0 0 16 16" aria-hidden="true"><path d="M4 2l4 4 4-4M4 14l4-4 4 4"/></svg>'
	. '</button> ';
}
?>
<label for=control><?php echo _('Common Control'); ?></label>: <?php echo sizeToggleButton('control'); ?>
<input type=button id="solveropenbutton" value="Solver">
<button type="submit" class="saveLiveBtn"><?php echo $canDraft ? _("Save to Live") : _("Save"); ?></button>
<input type=submit name=test value="Save and Test Question" class="saveandtest" />
<button type="button" class="quickSaveButton" onclick="quickSaveQuestion()"><?php echo $canDraft ? _('Save Draft and Preview') : _('Quick Save and Preview'); ?></button>
<span class="noticetext quickSaveNotice"></span>
<BR>
<textarea style="width: 100%" cols=60 rows=<?php echo min(35,max(20,substr_count($line['control'],"\n")+3));?> id=control name=control <?php if (!$canedit) echo _("disabled");?>><?php echo Sanitize::encodeStringForDisplay($line['control'], true);?></textarea>
</div>


<div id=qtbox class="skipmathrender">
<label for=qtext><?php echo _('Question Text'); ?></label>: <?php echo sizeToggleButton('qtext'); ?>
<button type="button" onclick="toggleeditor('qtext')" ><?php echo _("Toggle Editor"); ?></button>
<button type="submit" class="saveLiveBtn"><?php echo $canDraft ? _("Save to Live") : _("Save"); ?></button>
<input type=submit name=test value="Save and Test Question" class="saveandtest" />
<button type="button" class="quickSaveButton" onclick="quickSaveQuestion()"><?php echo $canDraft ? _('Save Draft and Preview') : _('Quick Save and Preview'); ?></button>
<span class="noticetext quickSaveNotice"></span>
<BR>
<textarea style="width: 100%" cols=60 rows=<?php echo min(35,max(10,substr_count($line['qtext'],"\n")+3));?> id="qtext" name="qtext" <?php if (!$canedit) echo "readonly=\"readonly\"";?>><?php echo Sanitize::encodeStringForDisplay($line['qtext'], true);?></textarea>
</div>

<?php
if ($line['solution']=='') {
	echo '<p><button type="button" class="linkbutton" onclick="$(this).parent().hide();$(\'#solutionwrapper\').show();initsolneditor();return false;">'._('Add a detailed solution').'</button></p>';
	echo '<div id="solutionwrapper" class="skipmathrender" style="display:none;">';
} else {
	echo '<div id="solutionwrapper" class="skipmathrender">';
}
?>
<label for="solution"><?php echo _('Detailed Solution:'); ?></label>
<?php echo sizeToggleButton('solution'); ?>
<button type="button" onclick="toggleeditor('solution')" ><?php echo _("Toggle Editor"); ?></button>
<button type="submit" class="saveLiveBtn"><?php echo $canDraft ? _("Save to Live") : _("Save"); ?></button>
<input type=submit name=test value="Save and Test Question" class="saveandtest" />
<button type="button" class="quickSaveButton" onclick="quickSaveQuestion()"><?php echo $canDraft ? _('Save Draft and Preview') : _('Quick Save and Preview'); ?></button>
<br>
<label><input type="checkbox" name="usesrand" value="1" <?php if (($line['solutionopts']&1)==1) {echo 'checked="checked"';};?>
   onclick="$('#userandnote').toggle()">
<?php echo _('Uses random variables from the question, or question is not randomized.'); ?></label>
 <span id="userandnote" <?php if (($line['solutionopts']&1)==1) {echo 'style="display:none;"';}?>>
   <i><?php echo _('Be sure to include the question you are solving in the text'); ?></i>
 </span><br>
<label><input type="checkbox" name="useashelp" value="2" <?php if (($line['solutionopts']&2)==2) {echo 'checked="checked"';};?>>
<?php echo _('Use this as a "written example" help button'); ?></label><br>
<label><input type="checkbox" name="usewithans" value="4" <?php if (($line['solutionopts']&4)==4) {echo 'checked="checked"';};?>>
<?php echo _('Display with the "Show Answer"'); ?></label><br>
<textarea style="width: 100%" cols=60 rows=<?php echo min(35,max(10,substr_count($line['solution'],"\n")+1));?> id="solution" name="solution" <?php if (!$canedit) echo "readonly=\"readonly\"";?>><?php echo Sanitize::encodeStringForDisplay($line['solution'], true);?></textarea>
</div>
</div>
<div id=imgbox>
<input type="hidden" name="MAX_FILE_SIZE" value="500000" />
<label for=imgfile><?php echo _('Image file:'); ?></label> 
	<input type="file" name="imgfile" id="imgfile" <?php if (!$canedit) {echo 'disabled';};?>/>
  <label for=newimgvar><?php echo _('assign to variable:'); ?></label> 
    <input type="text" name="newimgvar" id="newimgvar" size="6" <?php if (!$canedit) {echo 'disabled';};?>/>
  <label for="newimgalt"><?php echo _('Description:'); ?></label> 
    <textarea rows=1 cols=30 name="newimgalt" id="newimgalt" <?php if (!$canedit) {echo 'disabled';};?>></textarea><br>
<div id="imgListContainer" style="display:<?php echo (isset($images['vars']) && count($images['vars'])>0) ? 'block' : 'none'; ?>">
	<?php echo _('Images:'); ?>
	<ul id='imgList'>
<?php
if (isset($images['vars']) && count($images['vars'])>0) {
	foreach ($images['vars'] as $id=>$var) {
		if (substr($images['files'][$id],0,4)=='http') {
			$urlimg = $images['files'][$id];
		} else if (isset($GLOBALS['CFG']['GEN']['AWSforcoursefiles']) && $GLOBALS['CFG']['GEN']['AWSforcoursefiles'] == true) {
			$urlimg = $urlmode."{$GLOBALS['AWSbucket']}.s3.amazonaws.com/qimages/{$images['files'][$id]}";
		} else {
			$urlimg = "$imasroot/assessment/qimages/{$images['files'][$id]}";
		}
		echo "<li>";
		echo "<label for=\"imgvar-$id\">"._("Variable:")."</label> <input type=\"text\" name=\"imgvar-$id\" id=\"imgvar-$id\" value=\"\$".Sanitize::encodeStringForDisplay($var)."\" size=\"10\" ".($canedit?'':'disabled')."/> <a href=\"".Sanitize::url($urlimg)."\" target=\"_blank\">View</a> ";
		echo "<label for=\"imgalt-$id\">"._("Description:")."</label> <textarea rows=1 cols=30 name=\"imgalt-$id\" id=\"imgalt-$id\" ".($canedit?'':'disabled').">".Sanitize::encodeStringForDisplay($images['alttext'][$id])."</textarea> ";
		echo "<label><input type=checkbox name=\"delimg-$id\" ".($canedit?'':'disabled')."/> Delete?</label>";
		echo "</li>";
	}
}
?>
	</ul>
</div>
<label for=helptype><?php echo _('Help button: Type:'); ?></label> <select name="helptype" id="helptype" <?php if (!$canedit) {echo 'disabled';};?>>
 <option value="video"><?php echo _('Video'); ?></option>
 <option value="read"><?php echo _('Read'); ?></option>
 </select>
 <label for=helpurl><?php echo _('URL')?></label>: <input type="text" name="helpurl" id="helpurl" size="30" <?php if (!$canedit) {echo 'disabled';};?>/>
 <label for=helpdescr><?php echo _('Description')?></label>: <input type="text" name="helpdescr" id="helpdescr" size="30" <?php if (!$canedit) {echo 'disabled';};?>/>
 <br>
<?php
echo '<div id="helpbtnwrap" ';
if (count($extref)==0) {
	echo 'class="hidden"';
}
echo ">"._("Help buttons:")."<br>";
echo '<ul id="helpbtnlist">';
if (count($extref)>0) {
	for ($i=0;$i<count($extref);$i++) {
		$extrefpt = explode('!!',$extref[$i]);
		echo '<li>Type: '.Sanitize::encodeStringForDisplay(ucfirst($extrefpt[0]));
		if ($extrefpt[0]=='video' && count($extrefpt)>2 && $extrefpt[2]==1) {
			echo ' (cc)';
		}
		echo ', URL: <a href="'.Sanitize::url($extrefpt[1]).'">'.Sanitize::encodeStringForDisplay($extrefpt[1])."</a>. ";
		if (!empty($extrefpt[3])) {
			echo _('Description') . ': ' . Sanitize::encodeStringForDisplay($extrefpt[3]) . '. ';
		}
		echo "<label><input type=\"checkbox\" name=\"delhelp-$i\" ".($canedit?'':'disabled').'/> '._('Delete?').'</label>';
		if ($extrefpt[0]=='video' && count($extrefpt)>2 && $extrefpt[2]==0) {
			echo "<input type=\"hidden\" name=\"forcecaptioned-$i\" id=\"forcecaptioned-$i\" value=\"0\" />";
		}
		echo '</li>';
	}
}
echo '</ul></div>'; //helpbtnlist, helpbtnwrap

echo '<p><label for=a11yalttype>'._('Use accessible alternative').':</label> ';
$allylabels = [_('no'),_('visual alt'),_('mouse alt'),_('visual or mouse alt')];
writeHtmlSelect ('a11yalttype',[0,1,2,3],$allylabels,$line['a11yalttype'],null,null,'onchange="changea11ytype()"');
echo ' <label>'._('Accessible alt ID').' <input type=text size=10 name=a11yalt value="'.($line['a11yalt']==0?'':Sanitize::encodeStringForDisplay($line['a11yalt'])).'"/></label>';
echo '<span id=a11yaltwarn' . ($line['a11yalt'] > 0 ? '' : ' style="display:none"').'> ';
echo '<span class=noticetext><br>'._('It is likely you should not be using this option. Read the help for details.').'</span></span> ';
echo '<a href="../help.php?section=a11yalt" target="_blank">'._('Help').'</a>';
echo '</p>';

if ($canedit && $bada11yreviews>0) {	
	echo '<p class="a11ynegrev">'.sprintf(_('This question has received %d "needs work" accessibility reviews.'), $bada11yreviews).' ';
	echo _('If you have fixed the issues, you can clear the accessibility reviews.');
	echo '<br><label><input type=checkbox name=cleara11yreviews value=1 '.($draftClearA11y ? 'checked="checked" ' : '').'/> '._('Clear all accessiblity reviews').'</label></p>';
}

if ($myrights==100) {
	echo '<p><label>'._('Mark question as deprecated and suggest alternative?').' <input type="checkbox" name="doreplaceby" ';
	if ($line['replaceby']!=0) {
		echo 'checked="checked"';
	}
	echo '/></label> <label>'._('Suggested replacement ID:').' <input type="text" size="5" name="replaceby" value="';
	if ($line['replaceby']>0) {
		echo $line['replaceby'];
	}
	echo '"/></label>.  <i>'._('Do not use this unless you know what you\'re doing').'</i></p>';
}
if ($line['deleted']==1 && ($myrights==100 || $line['ownerid']==$userid)) {
	echo '<p>'._('This question is currently marked as deleted.').' <label><input type="checkbox" name="undelete"'.($draftUndelete ? ' checked="checked"' : '').'> '._('Un-delete question').'</label></p>';
}
?>
</div>
<p>
<button type="submit" class="saveLiveBtn"><?php echo $canDraft ? _("Save to Live") : _("Save"); ?></button>
<input type=submit name=test value="Save and Test Question" class="saveandtest" />
<button type="button" class="quickSaveButton" onclick="quickSaveQuestion()"><?php echo $canDraft ? _('Save Draft and Preview') : _('Quick Save and Preview'); ?></button>
<button type="button" class="discardDraftBtn" onclick="discardDraft()"<?php if (!$hasDraft) echo ' style="display:none;"'; ?>><?php echo _('Discard Draft'); ?></button>
<span class="noticetext quickSaveNotice"></span>
</p>
</form>

<?php
$placeinfooter='
<div id="solverpopup" style="display: none" class="solverpopup">
	<div id="solvertopbar">
		<button type="button" id="solverclosebutton" class="closebtn" aria-label="Close"></button>
		<span>Solver</span>
	</div>
	<div id="solverinsides">
	<div id="operationselect">
	Select and drag or copy an expression from your question code.
	<img id="solverinputhelpicon" src="'.$staticroot.'/img/help.svg" alt="Help"><br>
	<div id="solverinputhelp" style="display: none;">
	</div>
	<input id="imathastosage" type="text" size="30">
	<select id="solveroperation" name="solveroperation">
		<option id="solverchoose" value="">Choose</option>
		<option id="solversolve" value="solve">Solve</option>
		<option id="solversimplify" value="simplify">Simplify</option>
		<option id="solverdiff" value="diff">Differentiate</option>
		<option id="solverint" value="integral">Integrate</option>
		<option id="solverplot" value="plot">Plot</option>
		</select>
	<button id="solvergobutton" type="button">Go</button>
	</div>
	<div id="sagemathcode" style="display: none;"></div>
	<div id="sagecellcontainer">
		<div id="sagecell"></div>
		<img id="solverhelpicon" src="'.$staticroot.'/img/help.svg" alt="Help"><br>
	</div>
	<div id="solverhelpbody" style="display: none">
	</div>
	<div id="sagecelloutput"></div>
    <div id="sagetocontroldiv" style="display: none;" >
		Drag this to the Common Control box or use the buttons below.
	<img id="solveroutputhelpicon" src="'.$staticroot.'/img/help.svg" alt="Help"><br>
	<div id="sagetocontrolresult">
		<p><span id="sagetocontrol" draggable="true"></span></p>
	</div>
	</div>
	<div id="solveroutputhelp" style="display: none;">
	</div>
	<input id="solverappendalone" type="button" value="Insert in Common Control">
	<input id="solverappend" type="button" value="Insert as $answer">
	</div>
</div>
';
?>

<?php
	require_once "../footer.php";
?>
