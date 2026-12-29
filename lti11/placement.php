<?php
// IMathAS: LTI 1.1 placement resolution, course linking/copying, assessment
// matching, due-date sync/exceptions, and course enrollment

/**
 * Resolve the launch target after user authentication.
 *
 * Returns an associative array describing the target:
 *   - ['type' => 'aid', 'aid' => int]
 *   - ['type' => 'cid', 'cid' => int]
 *   - ['type' => 'folder', 'cid' => int, 'folderid' => string, 'loc' => string]
 *   - ['type' => 'ltihome', 'enroll_cid' => ?int]
 */
function lti11_resolve_target(int $userid): array {
    global $DBH;

    $mode = $_SESSION['lti_launch_mode'] ?? 'bare';
    $ltiorg = $_SESSION['ltiorg'] ?? '';
    $orglike = lti11_org_like($ltiorg);
    $contextid = $_SESSION['lti_context_id'] ?? '';
    $linkid = $_SESSION['lti_resource_link_id'] ?? '';
    $ltirole = $_SESSION['ltirole'] ?? 'learner';

    // 1. Deep linking / Canvas content selection -> always send instructors to ltihome.php.
    //    If a course connection already exists for this context, enroll the instructor there;
    //    otherwise leave it unlinked so ltihome.php prompts for a course connection (matching LTI 1.3).
    if ($mode === 'selection') {
        if ($ltirole !== 'instructor' || !lti11_user_can_teach($userid)) {
            lti11_report_error(_('You are not authorized to select content.'));
        }
        return [
            'type' => 'ltihome',
            'enroll_cid' => lti11_get_linked_course_id($contextid, $orglike),
        ];
    }

    // 2. Folder launch (custom_open_folder=<cid>-<folderid>)
    if ($mode === 'open_folder') {
        return lti11_resolve_open_folder($userid, $orglike, $contextid, $ltirole);
    }

    // 3. Assessment placement (custom_place_aid=<aid>) or bare launch:
    //    Check existing imas_lti_placements first.
    $stm = $DBH->prepare(
        "SELECT placementtype,typeid FROM imas_lti_placements "
        . "WHERE contextid=:contextid AND linkid=:linkid AND typeid>0 AND org LIKE :org"
    );
    $stm->execute(array(':contextid' => $contextid, ':linkid' => $linkid, ':org' => $orglike));
    $placementrow = $stm->fetch(PDO::FETCH_NUM);

    if ($placementrow !== false) {
        if ($placementrow[0] === 'course') {
            $cid = intval($placementrow[1]);
            lti11_verify_course_access($cid, $ltirole);
            return ['type' => 'cid', 'cid' => $cid];
        }
        if ($placementrow[0] === 'assess') {
            return ['type' => 'aid', 'aid' => intval($placementrow[1])];
        }
        lti11_report_error(_('Invalid placement type'));
    }

    // No existing placement yet
    if ($mode === 'place_aid') {
        return lti11_resolve_place_aid($userid, $ltiorg, $orglike, $contextid, $linkid, $ltirole);
    }

    // Bare launch with no existing placement
    if ($ltirole !== 'instructor' || !lti11_user_can_teach($userid)) {
        lti11_report_error(_('This placement is not yet set up'));
    }
    return [
        'type' => 'ltihome',
        'enroll_cid' => lti11_get_linked_course_id($contextid, $orglike),
    ];
}

/**
 * Look up the IMathAS course ID already linked to an LMS context, or null if none.
 */
function lti11_get_linked_course_id(string $contextid, string $orglike): ?int {
    global $DBH;
    $stm = $DBH->prepare("SELECT courseid FROM imas_lti_courses WHERE contextid=:contextid AND org LIKE :org");
    $stm->execute(array(':contextid' => $contextid, ':org' => $orglike));
    $cid = $stm->fetchColumn(0);
    return ($cid !== false) ? intval($cid) : null;
}

/**
 * Verify that a course exists and (for learners) is currently available.
 */
function lti11_verify_course_access(int $cid, string $ltirole): void {
    global $DBH;
    $stm = $DBH->prepare("SELECT available FROM imas_courses WHERE id=:id");
    $stm->execute(array(':id' => $cid));
    $avail = $stm->fetchColumn(0);
    if ($avail === false) {
        lti11_report_error(_('Course does not exist'));
    }
    if ($ltirole !== 'instructor' && !($avail == 0 || $avail == 2)) {
        lti11_report_error(_('This course is not available'));
    }
}

/**
 * Handle custom_open_folder=<cid>-<folderid>.
 * Returns a 'folder' target, or an 'ltihome' target when an instructor opens a
 * whole-course (folderid 0) link before the LMS course is linked.
 */
function lti11_resolve_open_folder(
    int $userid,
    string $orglike,
    string $contextid,
    string $ltirole
): array {
    global $DBH;

    $openFolder = $_SESSION['open_folder'] ?? null;
    if (!is_array($openFolder) || count($openFolder) !== 2) {
        lti11_report_error(_('invalid folder identifier in folder view launch'));
    }
    $linkcid = intval($openFolder[0]);
    $folderid = (string) $openFolder[1];

    // Folder launches never establish a course connection themselves. For whole-course
    // launches (folderid === '0'), follow the linked course if already established, or send
    // instructors to ltihome.php to link one (matching LTI 1.3); for specific folders, the
    // folder's course must match the linked course.
    $stm = $DBH->prepare("SELECT courseid FROM imas_lti_courses WHERE contextid=:contextid AND org LIKE :org");
    $stm->execute(array(':contextid' => $contextid, ':org' => $orglike));
    $courselinkcid = $stm->fetchColumn(0);

    if ($courselinkcid === false) {
        if ($ltirole !== 'instructor' || !lti11_user_can_teach($userid)) {
            lti11_report_error(_('Course connection not established yet.  Notify your instructor they need to click this link to set it up.'));
        }
        if ($folderid !== '0') {
            lti11_report_error(_('This course in the LMS is not associated with the course this link was originally created for, so folder links must be recreated.'));
        }
        return ['type' => 'ltihome', 'enroll_cid' => null];
    } else if (intval($courselinkcid) !== $linkcid) {
        if ($folderid === '0') {
            $linkcid = intval($courselinkcid);
        } else {
            lti11_report_error(_('This course in the LMS is not associated with the course this link was originally created for, so folder links must be recreated.'));
        }
    }

    // Look up course and locate target folder
    $stm = $DBH->prepare("SELECT itemorder,available FROM imas_courses WHERE id=:id");
    $stm->execute(array(':id' => $linkcid));
    $row = $stm->fetch(PDO::FETCH_NUM);
    if ($row === false) {
        lti11_report_error(_('invalid course identifier in folder view launch'));
    }
    if ($ltirole !== 'instructor' && !($row[1] == 0 || $row[1] == 2)) {
        lti11_report_error(_('This course is not available'));
    }

    if ($folderid === '0') {
        $loc = '0';
    } else {
        $items = unserialize($row[0]);
        $loc = is_array($items) ? lti11_find_folder($items, $folderid, '0') : '';
    }
    if ($loc === '') {
        lti11_report_error(_('invalid folder identifier in folder view launch'));
    }

    return [
        'type' => 'folder',
        'cid' => $linkcid,
        'folderid' => $folderid,
        'loc' => $loc,
    ];
}

/**
 * Handle unplaced custom_place_aid=<aid> launch: establish course link (copying if needed),
 * find or copy the assessment into the linked course, and record imas_lti_placements.
 */
function lti11_resolve_place_aid(
    int $userid,
    string $ltiorg,
    string $orglike,
    string $contextid,
    string $linkid,
    string $ltirole
): array {
    global $DBH;

    $placeaid = intval($_SESSION['place_aid'] ?? 0);
    $stm = $DBH->prepare('SELECT courseid,name FROM imas_assessments WHERE id=:aid');
    $stm->execute(array(':aid' => $placeaid));
    $row = $stm->fetch(PDO::FETCH_NUM);
    if ($row === false) {
        $aidExists = false;
        $aidsourcename = '';
        $aidsourcecid = -1;
        // Fall back to refcid query param if the original assessment was deleted
        if (!empty($_SESSION['lti_refcid'])) {
            $refcid = intval($_SESSION['lti_refcid']);
            $stm = $DBH->prepare('SELECT id FROM imas_courses WHERE id=?');
            $stm->execute(array($refcid));
            if ($stm->fetchColumn(0) !== false) {
                $aidsourcecid = $refcid;
            }
        }
    } else {
        $aidExists = true;
        $aidsourcecid = intval($row[0]);
        $aidsourcename = (string) $row[1];
    }

    // Check if this LMS context is already linked to an IMathAS course
    $stm = $DBH->prepare('SELECT courseid,copiedfrom FROM imas_lti_courses WHERE contextid=:contextid AND org LIKE :org');
    $stm->execute(array(':contextid' => $contextid, ':org' => $orglike));
    $lticourserow = $stm->fetch(PDO::FETCH_NUM);

    if ($lticourserow === false) {
        if ($aidsourcecid <= 0) {
            lti11_report_error(_('The originally linked assignment does not appear to exist anymore.') . " (Debug info: 2a-$placeaid)");
        }
        if ($ltirole !== 'instructor' || !lti11_user_can_teach($userid)) {
            lti11_report_error(_('Course link not established yet.  Notify your instructor they need to click this assignment to set it up.'));
        }
        list($destcid, $copiedfromcid) = lti11_connect_course_for_aid($userid, $placeaid, $aidsourcecid);
    } else {
        $destcid = intval($lticourserow[0]);
        $copiedfromcid = intval($lticourserow[1]);
    }

    $aid = lti11_find_or_copy_assess($placeaid, $aidsourcecid, $aidsourcename, $aidExists, $destcid, $copiedfromcid);

    $stm = $DBH->prepare(
        "INSERT INTO imas_lti_placements (org,contextid,linkid,placementtype,typeid) "
        . "VALUES (:org, :contextid, :linkid, :placementtype, :typeid)"
    );
    $stm->execute(array(
        ':org' => $ltiorg,
        ':contextid' => $contextid,
        ':linkid' => $linkid,
        ':placementtype' => 'assess',
        ':typeid' => $aid,
    ));

    return ['type' => 'aid', 'aid' => $aid];
}

/**
 * Prompt the instructor to associate or copy a course for an unlinked LMS context,
 * or process their docoursecopy selection and record imas_lti_courses.
 *
 * @return array{0:int, 1:int} [$destcid, $copiedfromcid]
 */
function lti11_connect_course_for_aid(int $userid, int $placeaid, int $aidsourcecid): array {
    global $DBH, $CFG, $imasroot, $staticroot, $installname, $coursetheme, $mathimgurl;

    // Check whether instructor teaches the source course
    $stm = $DBH->prepare('SELECT id FROM imas_teachers WHERE courseid=:aidsourcecid AND userid=:userid');
    $stm->execute(array(':aidsourcecid' => $aidsourcecid, ':userid' => $userid));
    $isSourceTeacher = ($stm->fetch(PDO::FETCH_NUM) !== false);

    // Fetch source course metadata
    $stm = $DBH->prepare('SELECT jsondata,UIver,copyrights,ownerid FROM imas_courses WHERE id=:aidsourcecid');
    $stm->execute(array(':aidsourcecid' => $aidsourcecid));
    list($aidsourcejsondata, $sourceUIver, $aidsourcecopyrights, $aidsourceownerid) = $stm->fetch(PDO::FETCH_NUM) ?: [null, 2, 0, 0];
    $canCopyOrigin = ($aidsourcecopyrights >= 0 || $isSourceTeacher || intval($aidsourceownerid) === $userid);
    $aidsourcejsondata = ($aidsourcejsondata !== null) ? json_decode($aidsourcejsondata, true) : null;
    $blockLTICopyOfCopies = (is_array($aidsourcejsondata) && !empty($aidsourcejsondata['blockLTICopyOfCopies']));

    // Find other courses the instructor teaches that descend from both source course and assessment
    $query = "SELECT DISTINCT ic.id,ic.name FROM imas_courses AS ic "
        . "JOIN imas_teachers AS imt ON ic.id=imt.courseid AND imt.userid=:userid "
        . "JOIN imas_assessments AS ia ON ic.id=ia.courseid "
        . "WHERE ic.available<4 AND ic.ancestors REGEXP :cregex AND ia.ancestors REGEXP :aregex "
        . "ORDER BY ic.name";
    $stm = $DBH->prepare($query);
    $stm->execute(array(
        ':userid' => $userid,
        ':cregex' => MYSQL_LEFT_WRDBND . $aidsourcecid . MYSQL_RIGHT_WRDBND,
        ':aregex' => MYSQL_LEFT_WRDBND . $placeaid . MYSQL_RIGHT_WRDBND,
    ));
    $othercourses = array();
    while ($row = $stm->fetch(PDO::FETCH_NUM)) {
        $othercourses[intval($row[0])] = $row[1];
    }

    // Handle postback if instructor submitted the course connection form
    if (isset($_POST['docoursecopy'])) {
        lti11_verify_postback_token();
        $action = (string) $_POST['docoursecopy'];
        $doCopy = false;
        $sourcecid = 0;
        $destcid = 0;
        $ltilog = [];

        if ($action === 'useexisting' && $isSourceTeacher) {
            $destcid = $aidsourcecid;
            $ltilog = ['copy' => 'useorig', 'cid' => $destcid];
        } else if ($action === 'useother' && !empty($_POST['useothercoursecid'])) {
            $destcid = intval($_POST['useothercoursecid']);
            $stm = $DBH->prepare('SELECT id FROM imas_teachers WHERE courseid=? AND userid=?');
            $stm->execute(array($destcid, $userid));
            if ($stm->fetchColumn(0) === false) {
                lti11_report_error(_('Invalid course.'));
            }
            $ltilog = ['copy' => 'useother', 'cid' => $destcid];
        } else if ($action === 'makecopy') {
            if (!$canCopyOrigin) {
                lti11_report_error(_('This course is not available for copying.'));
            }
            $doCopy = true;
            $sourcecid = $aidsourcecid;
            $ltilog = ['copy' => 'copyorig', 'cid' => $sourcecid];
        } else if ($action === 'copyother' && !empty($_POST['othercoursecid'])) {
            $sourcecid = intval($_POST['othercoursecid']);
            if ($blockLTICopyOfCopies || !isset($othercourses[$sourcecid])) {
                lti11_report_error(_('Invalid course.'));
            }
            $doCopy = true;
            $ltilog = ['copy' => 'copyother', 'cid' => $sourcecid];
        } else {
            lti11_report_error(_('Invalid course selection.'));
        }

        if ($doCopy) {
            $stm = $DBH->prepare('SELECT rights,groupid FROM imas_users WHERE id=?');
            $stm->execute(array($userid));
            $urow = $stm->fetch(PDO::FETCH_NUM);
            if ($urow === false || intval($urow[0]) <= 19) {
                lti11_report_error(_('Your account does not have sufficient rights to create a course.'));
            }
            // Populate globals expected by includes/copycourse.php and onAddCourse hook
            $GLOBALS['userid'] = $userid;
            $GLOBALS['myrights'] = intval($urow[0]);
            $GLOBALS['groupid'] = intval($urow[1]);

            $newUIver = (isset($_POST['usenewassess']) || empty($CFG['assess_upgrade_optout']));
            require_once __DIR__ . '/../includes/copycourse.php';
            $destcid = intval(copycourse($sourcecid, $_SESSION['lti_context_label'], $newUIver));
            $copiedfromcid = $sourcecid;
        } else {
            $copiedfromcid = 0;
        }

        $stm = $DBH->prepare(
            "INSERT INTO imas_lti_courses (org,contextid,courseid,copiedfrom,contextlabel) "
            . "VALUES (:org, :contextid, :courseid, :copiedfrom, :contextlabel)"
        );
        $stm->execute(array(
            ':org' => $_SESSION['ltiorg'],
            ':contextid' => $_SESSION['lti_context_id'],
            ':courseid' => $destcid,
            ':copiedfrom' => $copiedfromcid,
            ':contextlabel' => $_SESSION['lti_context_label'],
        ));

        $ltilog['contextid'] = $_SESSION['lti_context_id'];
        $ltilog['action'] = 'Establish LTI course connection';
        require_once __DIR__ . '/../includes/TeacherAuditLog.php';
        TeacherAuditLog::addTracking(
            $destcid,
            'Course Settings Change',
            $destcid,
            $ltilog
        );

        return [$destcid, $copiedfromcid];
    }

    // No postback yet: display course association/copy form
    // Remember userid in pending slot without creating an authenticated session yet
    $_SESSION['lti_pending_userid'] = $userid;

    $nologo = true;
    $flexwidth = true;
    $placeinhead = '<style type="text/css"> ul.nomark {margin-left: 20px;} ul.nomark li {text-indent: -20px;}</style>';
    require_once __DIR__ . '/../header.php';

    $otherForUse = array();
    foreach ($othercourses as $k => $v) {
        if ($k !== $aidsourcecid) {
            $otherForUse[$k] = $v;
        }
    }

    $advuseother = '';
    if (count($otherForUse) > 0) {
        $advuseother .= '<li><button type="button" class="linkbutton small" style="margin-left:20px;" onclick="$(this).hide().next(\'span\').show();return false;">' . _('Show advanced options') . '</button> ';
        $advuseother .= '<span style="display:none;"><label id="useotherlabel"><input name="docoursecopy" type="radio" value="useother" /> ';
        $advuseother .= _('Associate this LMS course with an existing course: ');
        $advuseother .= '</label><select name="useothercoursecid" aria-labelledby="useotherlabel">';
        foreach ($otherForUse as $k => $v) {
            $advuseother .= '<option value="' . $k . '">' . Sanitize::encodeStringForDisplay($v . ' (Course ID ' . $k . ')') . '</option>';
        }
        $advuseother .= '</select>';
        $advuseother .= '<br/>' . sprintf(_('Using this option means students in this LMS course will show up in the Roster and Gradebook of the %s course you associate it with.'), Sanitize::encodeStringForDisplay($installname)) . '</span></li>';
    }

    echo '<form method="post" action="' . Sanitize::encodeStringForDisplay(lti11_self_path()) . '">';
    echo '<input type="hidden" name="lti_csrf_token" value="' . Sanitize::encodeStringForDisplay(lti11_get_postback_token()) . '" />';

    $safeInstall = Sanitize::encodeStringForDisplay($installname);
    if ($isSourceTeacher) {
        echo "<p>Your LMS course is not yet associated with a course on $safeInstall.  The assignment associated with this "
            . "link is located in a $safeInstall course you are already a teacher of (course ID $aidsourcecid). "
            . "Would you like to associate this LMS course with that $safeInstall course?  This means "
            . "that your students in your LMS course will show up in the Roster and Gradebook in that "
            . "$safeInstall course.  If you don't want to use your existing $safeInstall course, "
            . "a copy of the $safeInstall assignments can be made for you automatically and associated with "
            . "this LMS course.</p>"
            . "<ul class=\"nomark\">"
            . "<li><label><input name=\"docoursecopy\" type=\"radio\" value=\"useexisting\" checked onclick=\"$('#usenew').hide()\" /> Associate this LMS course with my existing course (ID $aidsourcecid) on $safeInstall</label></li>"
            . "<li><label><input name=\"docoursecopy\" type=\"radio\" value=\"makecopy\" onclick=\"$('#usenew').show()\"/> Create a copy of my existing course (ID $aidsourcecid) on $safeInstall</label></li>";
        if (count($othercourses) > 0 && !$blockLTICopyOfCopies) {
            echo '<li><label id="copyotherlabel"><input name="docoursecopy" type="radio" value="copyother" onclick="$(\'#usenew\').show()" /> Create a copy of another course: </label><select name="othercoursecid" aria-labelledby="copyotherlabel">';
            foreach ($othercourses as $k => $v) {
                echo '<option value="' . $k . '">' . Sanitize::encodeStringForDisplay($v . ' (Course ID ' . $k . ')') . '</option>';
            }
            echo '</select></li>';
            echo $advuseother;
        }
        echo "</ul>";
        if ($sourceUIver == 1) {
            if (!empty($CFG['assess_upgrade_optout'])) {
                echo '<p id="usenew" style="display:none;"><label><input type="checkbox" name="usenewassess" value="1" checked /> Use new assessment interface (only applies if copying)</label></p>';
            } else {
                echo '<input type="hidden" name="usenewassess" value="1">';
            }
        }
        echo "<p>The first option is best if this is your first time using this $safeInstall course.  The second option "
            . "may be preferable if you have copied the course in your LMS and want your students records to "
            . "show in a separate $safeInstall course.</p>"
            . "<p><input type=\"submit\" class=\"primary\" value=\"Continue\"/> (this may take a few moments - please be patient)</p>";
    } else {
        if (!$canCopyOrigin && (count($othercourses) == 0 || $blockLTICopyOfCopies)) {
            lti11_report_error(_('This course is not available for copying.'));
        }
        echo "<p>Your LMS course is not yet associated with a course on $safeInstall.  The assignment associated with this "
            . "link is located in a $safeInstall course you are not a teacher of (course ID $aidsourcecid). "
            . "To use this content, a copy of the assignments will be made for you automatically, "
            . "and this LMS course will be associated with that copy in $safeInstall.  This will allow you to make changes to the assignments "
            . "without affecting the original course, and will ensure your student records are housed in your own "
            . "$safeInstall course.</p>";
        if (count($othercourses) > 0 && !$blockLTICopyOfCopies) {
            echo '<ul class="nomark">';
            if ($canCopyOrigin) {
                echo "<li><label><input name=\"docoursecopy\" type=\"radio\" value=\"makecopy\" checked /> Create a copy of the original course (ID $aidsourcecid) on $safeInstall</label></li>";
            }
            echo '<li><label id="copyotherlabel"><input name="docoursecopy" type="radio" value="copyother"'.($canCopyOrigin ? '' : ' checked').' /> Create a copy of another course: </label><select name="othercoursecid" aria-labelledby="copyotherlabel">';
            foreach ($othercourses as $k => $v) {
                echo '<option value="' . $k . '">' . Sanitize::encodeStringForDisplay($v . ' (Course ID ' . $k . ')') . '</option>';
            }
            echo '</select></li>';
            echo $advuseother;
            echo '</ul>';
        } else {
            echo '<input name="docoursecopy" type="hidden" value="makecopy" />';
        }
        if ($sourceUIver == 1) {
            if (!empty($CFG['assess_upgrade_optout'])) {
                echo '<p><label><input type="checkbox" name="usenewassess" value="1" checked /> Use new assessment interface (only applies if copying)</label></p>';
            } else {
                echo '<input type="hidden" name="usenewassess" value="1">';
            }
        }
        echo "<p><input type=\"submit\" class=\"primary\" value=\"Create a copy on $safeInstall\"/> (this may take a few moments - please be patient)</p>";
    }

    echo '</form>';
    require_once __DIR__ . '/../footer.php';
    exit;
}

/**
 * Find the corresponding assessment in $destcid for $placeaid (via direct match,
 * ancestor walk-back, loose ancestor match, or title match), or copy it in if needed.
 */
function lti11_find_or_copy_assess(
    int $placeaid,
    int $aidsourcecid,
    string $aidsourcename,
    bool $aidExists,
    int $destcid,
    int $copiedfromcid
): int {
    global $DBH;

    // 1. Assessment is already in the destination course
    if ($aidExists && $destcid === $aidsourcecid) {
        return $placeaid;
    }

    // 2. Destination was copied directly from the assessment's source course: check immediate ancestor
    if ($aidsourcecid > 0 && $copiedfromcid === $aidsourcecid) {
        $anregex = '^([0-9]+:)?' . $placeaid . MYSQL_RIGHT_WRDBND;
        $stm = $DBH->prepare("SELECT id FROM imas_assessments WHERE ancestors REGEXP :ancestors AND courseid=:destcid");
        $stm->execute(array(':ancestors' => $anregex, ':destcid' => $destcid));
        $aidcol = $stm->fetchColumn(0);
        if ($aidcol !== false) {
            return intval($aidcol);
        }
    }

    // 3. Multi-generation course ancestor walk-back
    if ($aidsourcecid > 0) {
        $stm = $DBH->prepare("SELECT ancestors FROM imas_courses WHERE id=?");
        $stm->execute(array($destcid));
        $ancStr = (string) $stm->fetchColumn(0);
        $ancestors = ($ancStr !== '') ? explode(',', $ancStr) : [];
        $ciddepth = array_search((string) $aidsourcecid, $ancestors);

        if ($ciddepth !== false) {
            // Fast path: newer "cid:aid" ancestor entries
            $anregex = MYSQL_LEFT_WRDBND . $aidsourcecid . ':' . $placeaid . MYSQL_RIGHT_WRDBND;
            $stm = $DBH->prepare("SELECT id,ancestors FROM imas_assessments WHERE ancestors REGEXP :ancestors AND courseid=:destcid");
            $stm->execute(array(':ancestors' => $anregex, ':destcid' => $destcid));
            while ($res = $stm->fetch(PDO::FETCH_ASSOC)) {
                $aidanc = explode(',', $res['ancestors']);
                $isok = true;
                for ($i = 0; $i <= $ciddepth; $i++) {
                    if (!isset($aidanc[$i])) {
                        $isok = false;
                        break;
                    }
                    $ancparts = explode(':', $aidanc[$i]);
                    if (count($ancparts) < 2 || $ancparts[0] != $ancestors[$i]) {
                        $isok = false;
                        break;
                    }
                    if ($i == $ciddepth && intval($ancparts[1]) !== $placeaid) {
                        $isok = false;
                        break;
                    }
                }
                if ($isok) {
                    return intval($res['id']);
                }
            }

            // Fallback: older DB-per-hop walk-back for assessments without cid:aid prefixes
            array_unshift($ancestors, $destcid);
            $aidtolookfor = $placeaid;
            $foundsubaid = true;
            for ($i = $ciddepth; $i >= 0; $i--) {
                $stm = $DBH->prepare("SELECT id FROM imas_assessments WHERE ancestors REGEXP :ancestors AND courseid=:cid");
                $stm->execute(array(
                    ':ancestors' => '^([0-9]+:)?' . $aidtolookfor . MYSQL_RIGHT_WRDBND,
                    ':cid' => $ancestors[$i],
                ));
                $found = $stm->fetchColumn(0);
                if ($found !== false) {
                    $aidtolookfor = intval($found);
                } else {
                    $foundsubaid = false;
                    break;
                }
            }
            if ($foundsubaid) {
                return $aidtolookfor;
            }
        }
    }

    // 4. Loose match: assessment ID anywhere in ancestors list in destination course
    $anregex = MYSQL_LEFT_WRDBND . $placeaid . MYSQL_RIGHT_WRDBND;
    $stm = $DBH->prepare("SELECT id,name,ancestors FROM imas_assessments WHERE ancestors REGEXP :ancestors AND courseid=:destcid");
    $stm->execute(array(':ancestors' => $anregex, ':destcid' => $destcid));
    $res = $stm->fetchAll(PDO::FETCH_ASSOC);
    if (count($res) === 1) {
        return intval($res[0]['id']);
    }
    if (count($res) > 1) {
        foreach ($res as $k => $row) {
            $pos = strpos($row['ancestors'], (string) $placeaid);
            $res[$k]['loc'] = ($pos === false) ? PHP_INT_MAX : $pos;
            if ($aidsourcename !== '' && $row['name'] === $aidsourcename) {
                return intval($row['id']);
            }
        }
        usort($res, function ($a, $b) {
            return $a['loc'] - $b['loc'];
        });
        return intval($res[0]['id']);
    }

    // Cannot proceed further if the original assessment no longer exists
    if (!$aidExists) {
        lti11_report_error(_('The originally linked assignment does not appear to exist anymore.') . " (Debug info: 2b-$placeaid)");
    }

    // 5. Fallback: assessment with identical title in destination course
    $stm = $DBH->prepare("SELECT id FROM imas_assessments WHERE name=:name AND courseid=:courseid");
    $stm->execute(array(':name' => $aidsourcename, ':courseid' => $destcid));
    $aidcol = $stm->fetchColumn(0);
    if ($aidcol !== false) {
        return intval($aidcol);
    }

    // 6. Copy assessment from source course into destination course
    $stm = $DBH->prepare("SELECT id FROM imas_items WHERE itemtype='Assessment' AND typeid=:typeid");
    $stm->execute(array(':typeid' => $placeaid));
    if ($stm->fetchColumn(0) === false) {
        lti11_report_error(sprintf(_('Error.  Assessment ID %s not found.'), "'$placeaid'"));
    }

    require_once __DIR__ . '/../includes/copycourse.php';
    return intval(copyassess($placeaid, $destcid));
}

/**
 * Load an assessment record and apply LTI due-date synchronization, section dates,
 * and per-student due-date exceptions.
 *
 * @return array{0:array, 1:?array} [$assessLine, $exceptionRow]
 */
function lti11_apply_assess_dates(int $aid, int $userid, int $now): array {
    global $DBH, $installname;

    $stm = $DBH->prepare(
        "SELECT id,courseid,startdate,enddate,reviewdate,LPcutoff,avail,allowlate,date_by_lti "
        . "FROM imas_assessments WHERE id=:id"
    );
    $stm->execute(array(':id' => $aid));
    $line = $stm->fetch(PDO::FETCH_ASSOC);
    if ($line === false) {
        lti11_report_error(_('This assignment does not appear to exist anymore.') . " (Debug info: 3-$aid)");
    }

    $cid = intval($line['courseid']);
    $ltirole = $_SESSION['ltirole'] ?? 'learner';

    // Sync default due date when configured for dates-by-LTI
    if (isset($_SESSION['lti_duedate']) && ($line['date_by_lti'] == 1 || $line['date_by_lti'] == 2)) {
        $newdatebylti = ($ltirole === 'instructor') ? 2 : 3;
        $stm = $DBH->prepare(
            "UPDATE imas_assessments SET startdate=:startdate,enddate=:enddate,date_by_lti=:datebylti WHERE id=:id"
        );
        $stm->execute(array(
            ':startdate' => min($now, $_SESSION['lti_duedate']),
            ':enddate' => $_SESSION['lti_duedate'],
            ':datebylti' => $newdatebylti,
            ':id' => $aid,
        ));
        $line['startdate'] = min($now, $_SESSION['lti_duedate']);
        $line['enddate'] = $_SESSION['lti_duedate'];
        $line['date_by_lti'] = $newdatebylti;
    }

    $GLOBALS['courseenddate'] = $line['enddate'];

    if (!isset($_SESSION['lti_duedate']) && $line['date_by_lti'] == 1) {
        if ($ltirole === 'instructor') {
            $err = 'Your ' . $installname . ' course is set to use dates sent by the LMS, but the LMS did not send a date. ';
            $err .= 'Your "App Config" may be old and not contain the necessary info. ';
            $err .= 'In Canvas, go to Settings -> Apps -> View App Configurations ';
            $err .= 'and edit the ' . $installname . ' app. (If you cannot edit it, you may have to ask your ';
            $err .= 'Canvas admin to edit the app). In the "Custom Fields" box, ';
            $err .= 'enter this: canvas_assignment_due_at=$Canvas.assignment.dueAt.iso8601';
            lti11_report_error($err);
        } else {
            lti11_report_error(_('Tell your teacher that Canvas is not sending due dates.'));
        }
    }

    $exceptionrow = null;
    if ($ltirole !== 'instructor') {
        if ($line['date_by_lti'] == 0) {
            require_once __DIR__ . '/../includes/sectiondates.php';
            $line = applySectionAssess($line, loadSectionDates($cid, getStudentSection($cid, $userid)));
        }
        $stm = $DBH->prepare(
            "SELECT startdate,enddate,islatepass,is_lti FROM imas_exceptions "
            . "WHERE userid=:userid AND assessmentid=:assessmentid AND itemtype='A'"
        );
        $stm->execute(array(':userid' => $userid, ':assessmentid' => $aid));
        $row = $stm->fetch(PDO::FETCH_ASSOC);
        $exceptionrow = ($row !== false) ? $row : null;

        if ($exceptionrow !== null) {
            if (isset($_SESSION['lti_duedate']) && $line['date_by_lti'] > 0 && $_SESSION['lti_duedate'] != $exceptionrow['enddate']) {
                if ($exceptionrow['islatepass'] == 0 || $_SESSION['lti_duedate'] > $exceptionrow['enddate']) {
                    $newstart = min($now, $line['startdate'], $exceptionrow['startdate']);
                    $stm = $DBH->prepare(
                        "UPDATE imas_exceptions SET startdate=:startdate,enddate=:enddate,is_lti=1,islatepass=0,manualexceptionend=:enddate2 "
                        . "WHERE userid=:userid AND assessmentid=:assessmentid AND itemtype='A'"
                    );
                    $stm->execute(array(
                        ':startdate' => $newstart,
                        ':enddate' => $_SESSION['lti_duedate'],
                        ':enddate2' => $_SESSION['lti_duedate'],
                        ':userid' => $userid,
                        ':assessmentid' => $aid,
                    ));
                    $exceptionrow['startdate'] = $newstart;
                    $exceptionrow['enddate'] = $_SESSION['lti_duedate'];
                    $exceptionrow['islatepass'] = 0;
                    $exceptionrow['is_lti'] = 1;
                }
            }
        } else if ($line['date_by_lti'] == 3 &&
            isset($_SESSION['lti_duedate']) &&
            ($line['enddate'] != $_SESSION['lti_duedate'] || $now < $line['startdate'])
        ) {
            $newstart = min($now, $_SESSION['lti_duedate']);
            $stm = $DBH->prepare(
                "INSERT INTO imas_exceptions (startdate,enddate,islatepass,is_lti,manualexceptionend,userid,assessmentid,itemtype) "
                . "VALUES (?,?,?,?,?,?,?,'A')"
            );
            $stm->execute(array($newstart, $_SESSION['lti_duedate'], 0, 1, $_SESSION['lti_duedate'], $userid, $aid));
            $exceptionrow = [
                'startdate' => $newstart,
                'enddate' => $_SESSION['lti_duedate'],
                'islatepass' => 0,
                'is_lti' => 1,
            ];
        }
    }

    return [$line, $exceptionrow];
}

/**
 * Enroll an instructor (as teacher if rights > 19, else tutor) or learner (as student,
 * or enable stuview if already a teacher on the course) in course $cid.
 *
 * @return array{timelimitmult:float, latepasses:int, latepassmult:float, setstuviewon:bool}
 */
function lti11_enroll_user(int $userid, int $cid): array {
    global $DBH;

    $timelimitmult = 1.0;
    $latepasses = 0;
    $latepassmult = 1.0;
    $setstuviewon = false;

    if (($_SESSION['ltirole'] ?? 'learner') === 'instructor') {
        $stm = $DBH->prepare("SELECT id FROM imas_teachers WHERE userid=:userid AND courseid=:courseid");
        $stm->execute(array(':userid' => $userid, ':courseid' => $cid));
        if ($stm->fetch(PDO::FETCH_NUM) === false) {
            $stm = $DBH->prepare("SELECT id FROM imas_tutors WHERE userid=:userid AND courseid=:courseid");
            $stm->execute(array(':userid' => $userid, ':courseid' => $cid));
            if ($stm->fetch(PDO::FETCH_NUM) === false) {
                if (lti11_user_can_teach($userid)) {
                    $stm = $DBH->prepare("INSERT INTO imas_teachers (userid,courseid) VALUES (:userid, :courseid)");
                    $stm->execute(array(':userid' => $userid, ':courseid' => $cid));
                    require_once __DIR__ . '/../includes/TeacherAuditLog.php';
                    TeacherAuditLog::addTracking(
                        $cid,
                        'Course Settings Change',
                        null,
                        [
                            'action' => 'Add Teachers',
                            'added' => $userid,
                            'via' => 'auto by LTI',
                        ]
                    );
                } else {
                    $stm = $DBH->prepare("INSERT INTO imas_tutors (userid,courseid) VALUES (:userid, :courseid)");
                    $stm->execute(array(':userid' => $userid, ':courseid' => $cid));
                    require_once __DIR__ . '/../includes/TeacherAuditLog.php';
                    TeacherAuditLog::addTracking(
                        $cid,
                        'Roster Action',
                        null,
                        [
                            'action' => 'Add Tutors',
                            'IDs' => $userid,
                            'via' => 'auto by LTI',
                        ]
                    );
                }
            }
        }
    } else {
        $stm = $DBH->prepare("SELECT timelimitmult,latepass,latepassmult FROM imas_students WHERE userid=:userid AND courseid=:courseid");
        $stm->execute(array(':userid' => $userid, ':courseid' => $cid));
        $studentrow = $stm->fetch(PDO::FETCH_NUM);
        if ($studentrow === false) {
            $stm = $DBH->prepare("SELECT id FROM imas_teachers WHERE userid=:userid AND courseid=:courseid");
            $stm->execute(array(':userid' => $userid, ':courseid' => $cid));
            if ($stm->fetch(PDO::FETCH_NUM) === false) {
                $stm = $DBH->prepare("SELECT id FROM imas_tutors WHERE userid=:userid AND courseid=:courseid");
                $stm->execute(array(':userid' => $userid, ':courseid' => $cid));
                if ($stm->fetch(PDO::FETCH_NUM) === false) {
                    $stm = $DBH->prepare("SELECT deflatepass FROM imas_courses WHERE id=:id");
                    $stm->execute(array(':id' => $cid));
                    $deflatepass = intval($stm->fetchColumn(0));
                    $stm = $DBH->prepare(
                        "INSERT INTO imas_students (userid,courseid,section,latepass) "
                        . "VALUES (:userid, :courseid, :section, :latepass)"
                    );
                    $stm->execute(array(
                        ':userid' => $userid,
                        ':courseid' => $cid,
                        ':section' => $_SESSION['lti_context_label'] ?? '',
                        ':latepass' => $deflatepass,
                    ));
                    require_once __DIR__ . '/../includes/setSectionGroups.php';
                    setSectionGroups($userid, $cid, $_SESSION['lti_context_label'] ?? '');
                    $latepasses = $deflatepass;
                }
            } else {
                $_SESSION['ltirole'] = 'instructor';
                $setstuviewon = true;
            }
        } else {
            $timelimitmult = floatval($studentrow[0]);
            $latepasses = intval($studentrow[1]);
            $latepassmult = floatval($studentrow[2]);
        }
    }

    return [
        'timelimitmult' => $timelimitmult,
        'latepasses' => $latepasses,
        'latepassmult' => $latepassmult,
        'setstuviewon' => $setstuviewon,
    ];
}
