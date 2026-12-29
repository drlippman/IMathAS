<?php
/*
 * IMathAS: Assessment Utilities Class
 * (c) 2019 David Lippman
 */

require_once __DIR__ . '/../filter/filter.php';

class AssessUtils
{
  /**
   * Email diagnostic results to the address set in the diagnostic setup, if any.
   * Call after the attempt has been submitted and totaled.
   * @param  int $diagid         The diagnostic ID
   * @param  int $userid         The student's user ID
   * @param  int $aid            The assessment ID
   * @param  float $score        The attempt score
   * @param  float $pointsPossible
   * @param  string $endmessage
   * @return void
   */
  public static function sendDiagResultsEmail($diagid, $userid, $aid, $score, $pointsPossible, $endmessage) {
    global $DBH, $sendfrom, $installname, $basesiteurl;
    $stm = $DBH->prepare('SELECT name,resultsemail,sel1name,sel2name FROM imas_diags WHERE id=?');
    $stm->execute(array($diagid));
    $diag = $stm->fetch(PDO::FETCH_ASSOC);
    if ($diag === false || trim($diag['resultsemail']) == '') {
      return;
    }
    $stm = $DBH->prepare('SELECT SID,FirstName,LastName,email FROM imas_users WHERE id=?');
    $stm->execute(array($userid));
    $user = $stm->fetch(PDO::FETCH_ASSOC);
    $stm = $DBH->prepare('SELECT name FROM imas_assessments WHERE id=?');
    $stm->execute(array($aid));
    $aname = $stm->fetchColumn();
    if ($user === false) {
      return;
    }
    // diag SID format is ID~term~courseid[~selector]
    $diagStuId = explode('~', $user['SID'])[0];
    $subject = sprintf(_('Diagnostic results: %s'), $diag['name']);
    // send_email sends as HTML, so use <br> and escape the plain-text values
    $message = '<p>' . Sanitize::encodeStringForDisplay(sprintf(_('Diagnostic: %s'), $diag['name'])) . '<br/>';
    $message .= Sanitize::encodeStringForDisplay(sprintf(_('Assessment: %s'), $aname)) . '<br/>';
    $message .= Sanitize::encodeStringForDisplay(sprintf(_('Student: %s, %s'), $user['LastName'], $user['FirstName'])) . '<br/>';
    $message .= Sanitize::encodeStringForDisplay(sprintf(_('ID: %s'), $diagStuId)) . '<br/>';
    // email field holds sel1val@sel2val; selector names starting with ! are literal
    $selvals = explode('@', $user['email'], 2);
    foreach (array(1, 2) as $i) {
      $selname = ltrim($diag['sel'.$i.'name'], '!');
      if ($selname !== '' && isset($selvals[$i - 1])) {
        $message .= Sanitize::encodeStringForDisplay($selname . ': ' . $selvals[$i - 1]) . '<br/>';
      }
    }
    $message .= Sanitize::encodeStringForDisplay(sprintf(_('Score: %1$s out of %2$s'), round($score, 2), round($pointsPossible, 2))) . '</p>';
    if (trim($endmessage) != '') {
      $message .= '<p>' . _('Diagnostic end message:') . '</p>';
      $message .= '<div>' . $endmessage . '</div>';
    }
    require_once __DIR__ . '/../includes/email.php';
    send_email($diag['resultsemail'], $sendfrom, $subject, $message, array(), array(), 5, true);
  }

  /**
    * Get the group ID and group members
    * @param  int $userid     The user ID
    * @param  int $groupsetid The group set ID
    * @return array           array(stugroupid, names), where names is an
    *                         array of userid=>array(firstname, lastname)
    */
  public static function getGroupMembers($userid, $groupsetid) {
    global $DBH;
    $query = 'SELECT iu.id,iu.FirstName,iu.LastName,isgm.stugroupid
              FROM imas_stugroupmembers AS isgm JOIN imas_users AS iu
              ON isgm.userid=iu.id WHERE isgm.stugroupid=(
                SELECT isgm.stugroupid FROM imas_stugroupmembers AS isgm
                JOIN imas_stugroups AS isg ON isg.id=isgm.stugroupid AND
                isg.groupsetid=? WHERE isgm.userid=?
              )';
    $stm = $DBH->prepare($query);
    $users = array();
    $stugroupid = 0;
    $stm->execute(array($groupsetid, $userid));
    while ($row = $stm->fetch(PDO::FETCH_ASSOC)) {
      $users[$row['id']] = $row['FirstName'] . ' ' . $row['LastName'];
      $stugroupid = $row['stugroupid'];
    }
    return array($stugroupid, $users);
  }

  /**
   * Filters an array of potential group members, keeping only students enrolled
   * in the groupset's course who are not already in a group in the same groupsetid
   * (and optionally in the same section).
   * @param  array|string $potential_group_members  Potential group member userids
   * @param  int          $groupsetid               The groupset ID to look in
   * @param  int          $courseid                 Optional course ID to require
   * @param  string|null  $section                  Optional section to require (for isgroup==4)
   * @return array                                  Filtered array of valid userids
   */
  public static function checkPotentialGroupMembers($potential_group_members, $groupsetid, $courseid = 0, $section = null) {
    global $DBH;
    if (!is_array($potential_group_members)) {
      if ($potential_group_members == '') {
        return array();
      }
      $potential_group_members = explode(',', $potential_group_members);
    }
    $potential_group_members = array_values(array_unique(array_filter(
      array_map('intval', $potential_group_members),
      function ($v) { return $v > 0; }
    )));
    if (count($potential_group_members) == 0) {
      return array();
    }
    $ph = Sanitize::generateQueryPlaceholders($potential_group_members);

    // Keep only enrolled students in the groupset's course who are not already in a group
    $query = "SELECT istu.userid FROM imas_students AS istu
              JOIN imas_stugroupset AS isgs ON isgs.courseid=istu.courseid AND isgs.id=?
              LEFT JOIN (
                imas_stugroupmembers AS isgm
                JOIN imas_stugroups AS isg ON isg.id=isgm.stugroupid AND isg.groupsetid=?
              ) ON isgm.userid=istu.userid
              WHERE istu.userid IN ($ph) AND isgm.userid IS NULL";
    $params = array_merge(array($groupsetid, $groupsetid), $potential_group_members);
    if ($courseid > 0) {
      $query .= " AND istu.courseid=?";
      $params[] = $courseid;
    }
    if ($section !== null) {
      $query .= " AND istu.section=?";
      $params[] = $section;
    }
    $stm = $DBH->prepare($query);
    $stm->execute($params);
    return array_map('intval', $stm->fetchAll(PDO::FETCH_COLUMN, 0));
  }

  /**
   * Copy the imas_assessment_records for the given user/assessment to a
   * set of other users
   * @param  int $uid          User ID for the source record
   * @param  int $assessmentid Assessment ID
   * @param  array $users      Array of user IDs to copy to
   * @return void
   */
  public static function copyRecord($uid, $assessmentid, $users) {
    global $DBH;

    $stm = $DBH->prepare('SELECT * from imas_assessment_records WHERE userid=? AND assessmentid=?');
    $stm->execute(array($uid, $assessmentid));
    $source = $stm->fetch(PDO::FETCH_ASSOC);
    $fields = implode(',', array_map('intval', array_diff(array_keys($source), array('userid'))));

    // this isn't super-efficient, but avoids having to send the full assessment
    // record between PHP and the DB multiple times.
    $query = "INSERT INTO imas_assessment_records (userid,$fields) ";
    $query .= "(SELECT (?,$fields) FROM imas_assessment_records WHERE userid=? AND assessmentid=?)";
    $insstm = $DBH->prepare($query);
    foreach ($users as $newuid) {
      $insstm->execute(array($newuid, $uid, $assessmentid));
    }
  }


  /**
    * Get the group members
    * @param  int $groupid    The imas_stugroups ID
    * @return array           array of userid=>array(firstname, lastname)
    */
  public static function getGroupMembersByGroupId($groupid) {
    global $DBH;
    $query = 'SELECT iu.id,iu.FirstName,iu.LastName
              FROM imas_stugroupmembers AS isgm JOIN imas_users AS iu
              ON isgm.userid=iu.id WHERE isgm.stugroupid=?';
    $stm = $DBH->prepare($query);
    $users = array();
    $stm->execute(array($groupid));
    while ($row = $stm->fetch(PDO::FETCH_ASSOC)) {
      $users[$row['id']] = $row['FirstName'] . ' ' . $row['LastName'];
    }
    return $users;
  }

  /**
   * Check if the given IP address is in the desired range
   *
   * @param  string  $userip The user's IP address to check
   * @param  string  $range  The IP range to try.
   *                         This is a comma-separated list of IPs,
   *                         and elements may include * for wildcard or
   *                         value-value for ranges like
   *                         12.3.5.*, or 12.34.6.12-35
   * @return boolean         true if userip is in the range
   */
  public static function isIPinRange($userip, $range) {
    $ips = array_map('trim', explode(',', $range));
    // might be multiple userips listed; use first
    $userips = array_map('trim', explode(',', $userip));
    $userip = explode('.', $userips[0]);
	  $isoneIPok = false;
    foreach ($ips as $ip) {
      $ip = explode('.', $ip);
      $thisIPok = true;
      for ($i=0;$i<4;$i++) {
        $pts = explode('-', $ip[$i]);
        if (count($pts) == 2 && $userip[$i] >= $pts[0] && $userip[$i] <= $pts[1]) {
          continue;
        } else if ($ip[$i] == '*') {
          continue;
        } else if ($ip[$i] == $userip[$i]) {
          continue;
        } else {
          $thisIPok = false;
          break;
        }
      }
      if ($thisIPok) {
            $isoneIPok = true;
            break;
        }
    }
    return $isoneIPok;
  }

  public static function getEndMsg($endmsg, $score, $possible) {
    if ($endmsg === '') {
      return '';
    }
    if ($possible > 0) {
        $average = round(100*$score/$possible,1);
    } else {
        $average = 0;
    }

    $endmsg = unserialize($endmsg);
    $redirecturl = '';
    $outmsg = '';
    if (isset($endmsg['msgs'])) {
      foreach ($endmsg['msgs'] as $sc=>$msg) { //array must be reverse sorted
        if (($endmsg['type']==0 && $score>=$sc) || ($endmsg['type']==1 && $average>=$sc)) {
          $outmsg = $msg;
          break;
        }
      }
      if ($outmsg=='') {
        $outmsg = $endmsg['def'];
      }
      if (strpos($outmsg,'redirectto:')!==false) {
        $redirecturl = trim(substr($outmsg,11));
        $outmsg = "<input type=\"button\" value=\"". _('Continue'). "\" onclick=\"window.location.href='$redirecturl'\"/>";
      } else {
        $outmsg = '<p>'.$outmsg.'</p>';
        if (!empty($endmsg['commonmsg']) && $endmsg['commonmsg']!='<p></p>') {
            $outmsg .= $endmsg['commonmsg'];
        }
      }
    }
    return $outmsg === '' ? '' : filter($outmsg);
  }

  public static function formLTIsourcedId($uids, $aid, $asArray = false) {
    global $studentinfo, $DBH;  
    if (is_array($uids)) {
        $uids = array_map('intval', $uids);
    } else {
        $uids = [intval($uids)];
    }
    if (!empty($_SESSION['lti_lis_result_sourcedid'.$aid]) &&
        !empty($_SESSION['lti_outcomeurl'])
    ) {
        return $_SESSION['lti_lis_result_sourcedid'.$aid].':|:'.$_SESSION['lti_outcomeurl'].':|:'.$_SESSION['lti_origkey'].':|:'.$_SESSION['lti_keylookup'];
    } else if (!empty($studentinfo['lticourseid'])) {
        $stm = $DBH->prepare('SELECT contextid,org FROM imas_lti_courses WHERE id=?');
        $stm->execute(array($studentinfo['lticourseid']));
        $row = $stm->fetch(PDO::FETCH_ASSOC);
        $platformid = substr($row['org'], 6); // strip off LTI13-
        $ltiuserid = [];
        if (empty($_SESSION['lti_user_id']) || count($uids)>1 || $asArray) {
            if (count($uids)>0) {
                $uidlist = implode(',', $uids);
                $stm = $DBH->prepare("SELECT userid,ltiuserid FROM imas_ltiusers WHERE userid in ($uidlist) AND org=?");
                $stm->execute(array($row['org']));
                while ($row = $stm->fetch(PDO::FETCH_NUM)) {
                    $ltiuserid[$row[0]] = $row[1];
                }
            }
        } else {
            $ltiuserid = [$uids[0] => $_SESSION['lti_user_id']];
        }
        // look up lineitemurl
        $stm = $DBH->prepare('SELECT lineitem FROM imas_lti_lineitems WHERE itemtype=0 AND typeid=? AND lticourseid=?');
        $stm->execute(array($aid, $studentinfo['lticourseid']));
        $lineitemurl = $stm->fetchColumn(0);
        if ($lineitemurl !== false) {
            $sourcedids = [];
            foreach ($ltiuserid as $uid=>$ltiuserid) {
                $sourcedids[$uid] = 'LTI1.3:|:'.$ltiuserid.':|:'.$lineitemurl.':|:'.$platformid;
            }
            if (count($uids)==1 && !$asArray) {
                return $sourcedids[$uids[0]];
            } else {
                return $sourcedids;
            }
        }
    }
    return '';
  }
}
