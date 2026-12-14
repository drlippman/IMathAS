<?php
/*
 * IMathAS: Assessment Settings Class
 * (c) 2019 David Lippman
 */

require_once __DIR__ . '/../includes/exceptionfuncs.php';
require_once __DIR__ . '/../includes/Rand.php';
require_once __DIR__ . '/../includes/sectiondates.php';
/**
 * Primary class for working with assessment settings
 */
class AssessInfo
{
  private $curAid = null;
  private $cid = null;
  private $DBH = null;
  private $assessData = null;
  private $questionData = array();
  private $questionSetData = array();
  private $exception = null;
  private $exceptionfunc = null;
  private $resetdata = array();
  private $sectionBase = null;
  private $sectionRows = null; // this assessment's section rows, by sectionKey; loaded on first use


 /**
  * Construct object and lookup settings.
  * @param object   $DBH      PDO Database Handler
  * @param integer  $aid      Assessment ID
  * @param integer  $cid      Course ID
  * @param mixed $questions   questions to load settings for.
  *                           accepts false for no load, 'all' for all,
  *                           or an array of question IDs.
  * @param bool $forcecodeload true to force load of question code
  */
  public function __construct($DBH, $aid, $cid, $questions = false, $forcecodeload = false) {
    $this->DBH = $DBH;
    $this->curAid = $aid;
    $this->cid = $cid;
    $this->loadAssessSettings();
    if ($questions !== false) {
      $get_code = ($this->assessData['displaymethod'] === 'full' || $forcecodeload);
      $this->loadQuestionSettings($questions, $get_code);
    }
  }

  /**
   * Return the current course ID
   * @return int Course ID
   */
  public function getCourseId() {
    return $this->cid;
  }

  /**
   * Return the current assessment ID
   * @return int  Assessment ID
   */
  public function getAssessmentId() {
    return $this->curAid;
  }

  /**
   * Load and normalize assessment settings.  Typically called internally.
   * @return void
   */
  public function loadAssessSettings() {
      $stm = $this->DBH->prepare("SELECT * FROM imas_assessments WHERE id=? AND courseid=?");
      $stm->execute(array($this->curAid, $this->cid));
      $assessData = $stm->fetch(PDO::FETCH_ASSOC);

      if ($assessData === false) {
        echo '{"error": "invalid_aid"}';
        exit;
      }

      $this->assessData = self::normalizeSettings($assessData);
      // remember course-default dates so section dates can be (re)applied per student
      $this->sectionBase = [
        'startdate' => $this->assessData['startdate'],
        'enddate' => $this->assessData['enddate'],
        'LPcutoff' => $this->assessData['LPcutoff'],
      ];

      $this->setAvailable();
  }

  /**
   * Apply (or clear) section dates over the assessment's default dates.
   * Must be called before setException, since individual exceptions are
   * evaluated relative to the section dates.
   * Safe to call repeatedly with different sections.
   * @param  string $section  the student's section ('' for none)
   * @return void
   */
  public function setSection($section) {
    if ($this->sectionBase === null) { return; }
    $row = $this->sectionBase;
    $row['id'] = $this->curAid;
    $row['date_by_lti'] = $this->assessData['date_by_lti'] ?? 0;
    $section = trim((string) $section);
    if ($section !== '' && empty($row['date_by_lti'])) {
      if ($this->sectionRows === null) {
        // one query for all sections, so per-student loops (gradeallq2,
        // AssessHelpers) don't query again for each section
        $this->sectionRows = array();
        $stm = $this->DBH->prepare("SELECT section,startdate,enddate,LPcutoff FROM imas_section_exceptions WHERE itemtype='A' AND itemid=?");
        $stm->execute(array($this->curAid));
        while ($r = $stm->fetch(PDO::FETCH_ASSOC)) {
          $this->sectionRows[sectionKey($r['section'])] = $r;
        }
      }
      $k = sectionKey($section);
      if (isset($this->sectionRows[$k])) {
        $row = applySectionAssess($row, array('A' => array($this->curAid => $this->sectionRows[$k])));
      }
    }
    $this->assessData['startdate'] = $row['startdate'];
    $this->assessData['enddate'] = $row['enddate'];
    $this->assessData['LPcutoff'] = $row['LPcutoff'];
    $this->assessData['enddate_in'] = $row['enddate'] - time() - 5;
    $this->assessData['latepass_enddate'] = self::calcLatepassEnddate(
      $row['enddate'], $row['LPcutoff'], $this->assessData['allowlate']);
    // keep reset data in sync, so setException resets to the section dates
    if (!empty($this->resetdata)) {
      foreach (['startdate','enddate','enddate_in','latepass_enddate'] as $key) {
        $this->resetdata[$key] = $this->assessData[$key];
      }
    }
    $this->setAvailable();
  }


  /**
   * Looks up and applies an exception, if one exists.
   * @param  integer   $uid       User ID to look up exception for
   * @param  boolean  $isstu      Whether the user is a student
   * @param  integer $latepasses  The number of latepasses the user has
   * @param  integer $latepasshrs How many hours latepasses extend due dates
   * @param  integer $courseenddate The course end date
   * @param  string|null  $stusection  The section to apply dates for, if known. If null and $isstu, it is looked up.
   * @return void
   */
  public function loadException($uid, $isstu, $latepasses=0, $latepasshrs=24, $courseenddate=2000000000, $stusection = null) {
    if ($stusection !== null) {
      // section provided (students, or section-limited tutors): apply section dates
      $this->setSection($stusection);
    } else if ($isstu) {
      $this->setSection(getStudentSection($this->cid, $uid));
    }
    if (!$isstu && $this->assessData['date_by_lti'] > 0 && isset($_SESSION['lti_duedate'])) {
      // fake exception for teachers from LTI
      $fakeexception = [
        'startdate' => 0,
        'enddate' => $_SESSION['lti_duedate'], 
        'islatepass' => 0, 
        'is_lti' => 1, 
        'waivereqscore' => 0
      ];
      $this->setException($uid, $fakeexception, $isstu, $latepasses, $latepasshrs, $courseenddate);
    } else if (!$isstu) {
      $this->setException($uid, false, $isstu, $latepasses, $latepasshrs, $courseenddate);
    } else {
      $query = "SELECT startdate,enddate,islatepass,is_lti,exceptionpenalty,exceptionpenaltyinterval,exceptionpenaltyscope,manualexceptionend,waivereqscore,timeext,attemptext ";
      $query .= "FROM imas_exceptions WHERE userid=? AND assessmentid=? AND itemtype='A'";
      $stm = $this->DBH->prepare($query);
      $stm->execute(array($uid, $this->curAid));
      $this->setException($uid, $stm->fetch(PDO::FETCH_ASSOC), $isstu, $latepasses, $latepasshrs, $courseenddate);
    }
  }

  /**
   * Sets an exception
   * @param  integer  $uid   The user ID
   * @param  array|false   $exception   array of exception data, or false for none.
   *            startdate,enddate,islatepass,is_lti,exceptionpenalty,waivereqscore,timeext,attemptext
   * @param  boolean  $isstu      Whether the user is a student
   * @param  integer $latepasses  The number of latepasses the user has
   * @param  integer $latepasshrs How many hours latepasses extend due dates
   * @param  integer $courseenddate The course end date
   * @return void
   */
  public function setException($uid, $exception, $isstu, $latepasses=0, $latepasshrs=24, $courseenddate=2000000000) {

    if ($courseenddate == 2000000000) {
        $courseenddate = $GLOBALS['courseenddate'] ?? 2000000000;
    }
    // resets, in case we're using setException multiple times
    $resetkeys = ['overridepenalty','overrideinterval','overridescope','manualexceptionend',
        'current_late_penalty_pct','active_late_penalty','original_enddate','extended_with',
        'timeext','attemptext', 'startdate', 'enddate', 'enddate_in',
        'latepasses_avail', 'latepass_extendto', 'latepass_enddate'];
    if (empty($this->resetdata)) { // set reset data on first run
        foreach ($resetkeys as $key) {
            $this->resetdata[$key] = isset($this->assessData[$key]) ? $this->assessData[$key] : null;
        }
    } else {
        foreach ($resetkeys as $key) {
            if ($this->resetdata[$key] === null) {
                unset($this->assessData[$key]);
            } else {
                $this->assessData[$key] = $this->resetdata[$key];
            }
        }
    }

    // if latepass exception, and enddate is past course enddate, move back
    if ($exception !== false && $exception['enddate'] > $courseenddate && $exception['islatepass'] > 0) {
        $exception['enddate'] = $courseenddate;
    }

    $this->exception = $exception;

    $this->assessData['hasexception'] = ($this->exception !== false);

    if ($this->exception !== false && isset($this->exception['exceptionpenalty']) && $this->exception['exceptionpenalty'] !== null) {
      //per-student override of the default exception/latepass penalty. Note assessData's
      //own 'exceptionpenalty'/'exceptionpenaltyinterval' are left as the assessment's
      //default - the override is tracked separately so scope-aware calculations (see
      //getLatePenaltyParams()) can consider both the override and the default.
      $this->assessData['overridepenalty'] = $this->exception['exceptionpenalty'];
      $this->assessData['overrideinterval'] = $this->exception['exceptionpenaltyinterval'] ?? 0;
      $this->assessData['overridescope'] = $this->exception['exceptionpenaltyscope'] ?? 'both';
      $this->assessData['manualexceptionend'] = isset($this->exception['manualexceptionend']) ? intval($this->exception['manualexceptionend']) : null;
    }

    //precompute the currently-effective late penalty (using the true original due date,
    //before assessData['enddate'] potentially gets swapped below to a latepass-extended date)
    $origEnddate = $this->assessData['enddate'];
    $defaultPenalty = $this->assessData['exceptionpenalty'] ?? 0;
    $defaultInterval = $this->assessData['exceptionpenaltyinterval'] ?? 0;
    $overridePenalty = $this->assessData['overridepenalty'] ?? null;
    $overrideInterval = $this->assessData['overrideinterval'] ?? null;
    $overrideScope = $this->assessData['overridescope'] ?? 'both';
    $manualExceptionEnd = $this->assessData['manualexceptionend'] ?? null;
    $now = time();
    $this->assessData['current_late_penalty_pct'] = ExceptionFuncs::calcEffectiveLatePenaltyPct(
      $now, $origEnddate, $defaultPenalty, $defaultInterval,
      $overridePenalty, $overrideInterval, $overrideScope, $manualExceptionEnd
    );
    if ($overridePenalty !== null && ($overrideScope !== 'exception_only' || $manualExceptionEnd === null || $now <= $manualExceptionEnd)) {
      $this->assessData['active_late_penalty'] = ['penalty'=>$overridePenalty, 'interval'=>$overrideInterval];
    } else {
      $this->assessData['active_late_penalty'] = ['penalty'=>$defaultPenalty, 'interval'=>$defaultInterval];
    }

    if ($this->exception !== false && isset($this->exception['waivereqscore']) && ($this->exception['waivereqscore']&2) == 2) {
      //remove work cutoff
      $this->assessData['workcutoff'] = 0;
    }

    $this->exceptionfunc = new ExceptionFuncs($uid, $this->cid, $isstu, $latepasses, $latepasshrs);

    list($useexception, $latepassreason) =
        $this->exceptionfunc->getCanUseAssessException($this->exception, $this->assessData, false, true);
    $canuselatepass = ($latepassreason == 1);

    // use time limit extension even if rest of exception isn't used
    if ($this->exception !== false && !empty($this->exception['timeext'])) {
        $this->assessData['timeext'] = intval($this->exception['timeext']);
    }
    if ($this->exception !== false && !empty($this->exception['attemptext'])) {
        $this->assessData['attemptext'] = intval($this->exception['attemptext']);
        // apply additional attempts
        if ($this->assessData['submitby'] == 'by_assessment') {
            $this->assessData['allowed_attempts'] += $this->assessData['attemptext'];
        } else {
            // if question settings already loaded, apply extension
            foreach ($this->questionData as $i=>$set) {
                if ($set['regen'] != 1) {
                    $this->questionData[$i]['regens_max'] += $this->assessData['attemptext'];
                }
            }
        }
    }

    if ($useexception) {
      // exception format is [startdate, enddate, latepasses_used, is_lti]
      if (empty($this->exception['is_lti']) || $this->exception['islatepass'] > 0) {
        //if not LTI-set, or if LP used, show orig due date
        if (!empty($this->exception['is_lti']) && $this->exception['islatepass'] > 0) {
          // lti with latepasses: subtract latepasses to get original enddate
          // since original was an lti-set exception
          $hrstosubtract = intval($this->exception['islatepass']) * $latepasshrs;
          $this->assessData['original_enddate'] = strtotime("-".$hrstosubtract." hours", $this->exception['enddate']);
        } else {
          $this->assessData['original_enddate'] = $this->assessData['enddate'];
        }
        if ($this->exception['islatepass'] == 0) {
          $this->assessData['extended_with'] = array('type'=>'manual');
        } else {
          $this->assessData['extended_with'] = array(
            'type' => 'latepass',
            'n' => intval($this->exception['islatepass'])
          );
        }
      }
      $this->assessData['startdate'] = intval($this->exception['startdate']);
      $this->assessData['enddate'] = intval($this->exception['enddate']);
      $this->assessData['enddate_in'] = $this->assessData['enddate'] - time() - 5;

      $this->assessData['latepass_enddate'] = max($this->assessData['latepass_enddate'], $this->assessData['enddate']);
      $this->setAvailable();
    }

    $this->assessData['latepasses_avail'] = $latepasses;
    $this->assessData['latepass_reason'] = $latepassreason;
    //determine if latepasses can be used, and how many are needed
    if ($canuselatepass) {
      if (time() > $this->assessData['enddate']) {
        //past the end date - calc how many to reopen
        $LPneeded = $this->exceptionfunc->calcLPneeded($this->assessData['enddate']);
      } else {
        $LPneeded = 1;
      }

      $this->assessData['can_use_latepass'] = $LPneeded;
      $this->assessData['latepass_after'] = ($this->assessData['allowlate']>10);

      $LPcutoff = $this->assessData['LPcutoff'];
      if ($LPcutoff<$this->assessData['enddate']) {
        $LPcutoff = 0;  //ignore nonsensical values
      }
      $limitedByCourseEnd = (strtotime("+".($latepasshrs*$LPneeded)." hours", $this->assessData['enddate']) > $courseenddate && ($LPcutoff==0 || $LPcutoff>$courseenddate));
      $limitedByLPcutoff = ($LPcutoff>0 && strtotime("+".($latepasshrs*$LPneeded)." hours", $this->assessData['enddate']) > $LPcutoff && $LPcutoff<$courseenddate);
      if ($limitedByCourseEnd) {
        $this->assessData['latepass_extendto'] = $courseenddate;
      } else if ($limitedByLPcutoff) {
        $this->assessData['latepass_extendto'] = $LPcutoff;
      } else {
        $this->assessData['latepass_extendto'] = strtotime("+".($latepasshrs*$LPneeded)." hours", $this->assessData['enddate']);
      }
    } else {
      $this->assessData['can_use_latepass'] = 0;
    }
  }

  /**
   * Determine whether latepass use is being blocked by practice mode access
   * Also sets assessData['latepass_blocked_by_practice']
   * @return boolean
   */
  public function getLatePassStatus() {
    if ($this->assessData['hasexception']) {
      list($useexception,$LPblocked) =
        $this->exceptionfunc->getCanUseAssessException(
          $this->exception,
          $this->assessData,
          false,
          true
        );
    } else {
      $LPblocked = $this->exceptionfunc->getCanUseAssessLatePass($this->assessData, 0, true);
      //$this->exceptionfunc->getLatePassBlockedByView($this->assessData,0);
    }
    $this->assessData['latepass_status'] = $LPblocked;
    return $this->assessData['latepass_status'];
  }

  /**
   * Look up whether prereq has been waived
   * @return boolean true if prereq is waived
   */
  private function waiveReqScore () {
      if ($this->exception === null || $this->exception === false) {
        return false;
      } else {
        return (($this->exception['waivereqscore']&1)==1);
      }
  }

 /**
  * Load question settings from the DB.
  * @param mixed $qids   Optional. questions to load settings for.
  *                      accepts false for no load, 'all' for all,
  *                      or an array of question IDs.
  *                      Default 'all'.
  * @param boolean $get_code  set True to load the question code and other fields
  *                           from imas_questionset.  Gets stored in $questionSetData
  * @param boolean $get_cats  whether to load question category info (def true)
  * @return void
  */
  public function loadQuestionSettings($qids = 'all', $get_code = false, $get_cats = true) {
    if (is_array($qids)) {
      if (count($qids) == 0) { return; }
      $ph = Sanitize::generateQueryPlaceholders($qids);
      $stm = $this->DBH->prepare("SELECT * FROM imas_questions WHERE id IN ($ph)");
      $stm->execute(array_values($qids));
    } else {
      $stm = $this->DBH->prepare('SELECT * FROM imas_questions WHERE assessmentid = ?');
      $stm->execute(array($this->curAid));
    }
    $qsids = array();
    $tolookupAids = array();
    $tolookupOutcomes = array();
    while ($qrow = $stm->fetch(PDO::FETCH_ASSOC)) {
      if (!$get_cats) {
        unset($qrow['category']);
      }
      $this->questionData[$qrow['id']] = self::normalizeQuestionSettings($qrow, $this->assessData);
      $qsids[] = $qrow['questionsetid'];
      if ($get_cats) {
        $this->questionData[$qrow['id']]['origcategory'] = $this->questionData[$qrow['id']]['category'];
        $category = &$this->questionData[$qrow['id']]['category'];

        if ($category === '') {
            // do nothing
        } else if (filter_var($category, FILTER_VALIDATE_INT) !== false) {
            if (intval($category) === 0) {
              $category = $this->assessData['defoutcome'];
            }
            $tolookupOutcomes[$qrow['id']] = $category;
        } else if (0==strncmp($category,"AID-",4)) {
            $tolookupAids[$qrow['id']] = substr($category, 4);
        }
      }
    }
    if (count($tolookupAids) > 0 && $get_cats) {
      $uniqAids = array_values(array_unique($tolookupAids));
      $ph = Sanitize::generateQueryPlaceholders($uniqAids);
      $stm = $this->DBH->prepare("SELECT id,name FROM imas_assessments WHERE id IN ($ph) AND courseid=?");
      $stm->execute(array_merge($uniqAids, array($this->cid)));
      $aidmap = array();
      while ($row = $stm->fetch(PDO::FETCH_ASSOC)) {
        $aidmap[$row['id']] = $row['name'];
      }
      foreach ($tolookupAids as $qid=>$aid) {
        // TODO: include enough for link to assessment too
        $this->questionData[$qid]['category'] = $aidmap[$aid] ?? null;
      }
    }
    if (count($tolookupOutcomes) > 0 && $get_cats) {
      $uniqOutcomes = array_values(array_unique($tolookupOutcomes));
      $ph = Sanitize::generateQueryPlaceholders($uniqOutcomes);
      $stm = $this->DBH->prepare("SELECT id,name FROM imas_outcomes WHERE id IN ($ph) AND courseid=?");
      $stm->execute(array_merge($uniqOutcomes, array($this->cid)));
      $outcomemap = array();
      while ($row = $stm->fetch(PDO::FETCH_ASSOC)) {
        $outcomemap[$row['id']] = $row['name'];
      }
      foreach ($tolookupOutcomes as $qid=>$oid) {
        $this->questionData[$qid]['category'] = $outcomemap[$oid] ?? null;
      }
    }
    if ($get_code && count($qsids) > 0) {
      $ph = Sanitize::generateQueryPlaceholders($qsids);
      $stm = $this->DBH->prepare("SELECT * FROM imas_questionset WHERE id IN ($ph)");
      $stm->execute(array_values($qsids));
      while ($qsrow = $stm->fetch(PDO::FETCH_ASSOC)) {
        $this->questionSetData[$qsrow['id']] = $qsrow;
      }
    }
  }

  /**
   * Applies a time limit multiplier
   * @param  array $multiplier  Time limit multiplier
   * @return void
   */
  public function applyTimelimitMultiplier($multiplier) {
    $this->assessData['timelimit_multiplier'] = $multiplier;
  }

  /**
   * Extracts settings from assessData
   * @param  array $keys  Array of string keys into assessData to return
   * @return array        Associative array of extracted settings
   */
  public function extractSettings($keys) {
    $out = array();
    foreach ($keys as $key) {
      if ($key == 'interquestion_text' && !isset($this->assessData['textmap'])) {
        $this->generateTextMap();
      }
      if (isset($this->assessData[$key])) {
        $out[$key] = $this->assessData[$key];
      }
    }
    return $out;
  }

  /**
   * Gets question settings that will be output in question object
   * @return array        Associative array of extracted settings
   */
  public function getQuestionSettings($id) {
    $by_q = array('regens_max');
    $base = array('tries_max','retry_penalty','retry_penalty_after',
      'showans','showans_aftern','points_possible','extracredit','questionsetid',
      'category', 'withdrawn', 'jump_to_answer','showwork');
    $out = array();
    if (!isset($this->questionData[$id])) {
        return false;
    }
    foreach ($base as $field) {
        if (isset($this->questionData[$id][$field])) {
            $out[$field] = $this->questionData[$id][$field];
        } else {
            $out[$field] = null;
        }
    }
    if ($this->assessData['submitby'] == 'by_question') {
      foreach ($by_q as $field) {
        $out[$field] = $this->questionData[$id][$field];
      }
    }
    if (!isset($this->assessData['textmap'])) {
        $this->generateTextMap();
    }
    if (isset($this->assessData['textmap'][$id])) {
        $out['text'] = $this->assessData['textmap'][$id];
    }
    // Note: 'dispname' for drill mode is computed in AssessRecord::getQuestionObject()
    // instead of here, since group/pool questions need the question NUMBER (not just
    // the qid) to compute a stable per-slot numbered label - see getDrillDispname().
    return $out;
  }

  /**
   * Gets a setting from assessData by key
   * @param  string $key  Key into assessData to return
   * @return mixed        value of assessData[key]
   */
  public function getSetting($key) {
    if (isset($this->assessData[$key])) {
      return $this->assessData[$key];
    } else if ($key === 'original_enddate' && isset($this->assessData['enddate'])) {
      return $this->assessData['enddate'];
    } else {
      return false;
    }
  }

  /**
   * Get the late-penalty settings needed to resolve the effective penalty at any
   * given submission timestamp (assessment default + optional per-student override).
   * Pass these (in order) to ExceptionFuncs::calcEffectiveLatePenaltyPct().
   * @return array [defaultPenalty, defaultInterval, overridePenalty, overrideInterval,
   *                overrideScope, manualExceptionEnd]
   */
  public function getLatePenaltyParams() {
    return [
      $this->assessData['exceptionpenalty'] ?? 0,
      $this->assessData['exceptionpenaltyinterval'] ?? 0,
      $this->assessData['overridepenalty'] ?? null,
      $this->assessData['overrideinterval'] ?? null,
      $this->assessData['overridescope'] ?? 'both',
      $this->assessData['manualexceptionend'] ?? null,
    ];
  }

  /**
   * Override an assessment setting value
   * @param  string $key   the setting name
   * @param  string $value the value to override with
   * @return void
   */
  public function overrideSetting($key, $value) {
    $this->assessData[$key] = $value;
  }

  /**
   * Get a setting value from the question Data
   * @param  int $id    The question ID
   * @param  string $field  The setting field to grab
   * @return mixed  the setting value
   */
  public function getQuestionSetting($id, $field) {
    if (!isset($this->questionData[$id][$field])) {
        return false;
    }
    return $this->questionData[$id][$field];
  }

  public function getAllQuestionPoints() {
    $out = array();
    foreach ($this->questionData as $qid=>$v) {
      $out[$qid] = $v['points_possible'];
    }
    return $out;
  }

  public function getAllQuestionPointsAndCats() {
    $out = array();
    foreach ($this->questionData as $qid=>$v) {
      $out[$qid] = ['points'=>$v['points_possible'], 'cat'=>($v['origcategory'] ?? 0)];
    }
    return $out;
  }

  /**
   * Get the questionset code data
   * @param  int $qsid   questionset ID
   * @return array of data for the question code
   */
  public function getQuestionSetData($qsid) {
    // load if not pre-loaded
    if (!isset($this->questionSetData[$qsid])) {
      $stm = $this->DBH->prepare("SELECT * FROM imas_questionset WHERE id=?");
      $stm->execute([$qsid]);
      // null (not false) if no such question, so it fits ?array type hints
      $this->questionSetData[$qsid] = $stm->fetch(PDO::FETCH_ASSOC) ?: null;
    }
    return $this->questionSetData[$qsid];
  }

  /**
   * Returns time limit adjusted with time limit multiplier
   * @return [type] [description]
   */
  public function getAdjustedTimelimit() {
    return $this->assessData['timelimit_multiplier'] * $this->assessData['timelimit'];
  }

  /**
   * Returns time limit grace adjusted with time limit multiplier
   * @return [type] [description]
   */
  public function getAdjustedTimelimitGrace() {
    return $this->assessData['timelimit_multiplier'] * $this->assessData['overtime_grace'];
  }

 /**
  * Gets a flattened array of all question IDs for the assessment.
  * @return array Array of all question IDs in assessment.
  */
  public function getAllQuestionIds() {
    $out = array();
    foreach ($this->assessData['itemorder'] as $qid) {
      if (is_array($qid)) {
        $out = array_merge($out, $qid['qids']);
      } else {
        $out[] = $qid;
      }
    }
    return $out;
  }

 /**
  * Gets the number of questions in the assessment.
  * @return integer number of questions
  */
  public function getQuestionCount() {
    $cnt = 0;
    foreach ($this->assessData['itemorder'] as $qid) {
      if (is_array($qid)) {
        if ($qid['type'] == 'pool') {
          $cnt += $qid['n'];
        }
      } else {
        $cnt++;
      }
    }
    return $cnt;
  }

  /**
   * Get whether the assessment has a password
   * @return boolean true if requires a password
   */
  public function hasPassword() {
    return ($this->assessData['password'] != '');
  }

  /**
   * Check if the password is correct.
   *
   * @param  string $pw The password entered by the user
   * @return boolean    True if password is correct, or if there is
   *                    no password on the assessment
   *
   * Note: IP-based passwords are handled in the initial load setting
   * normalization, so those aren't checked here.
   */
  public function checkPassword($pw) {
    $pw = trim($pw);
    if ($this->assessData['password'] == '' ||
        $this->assessData['password'] == $pw) {
          return true;
    }
    if ($this->assessData['password'] != '') {
      $pwpts = array_map('trim', explode(';', $this->assessData['password']));
      foreach ($pwpts as $apw) {
        if ($apw !== '' && $apw == $pw) {
          return true;
        }
      }
      // see if it's a one-time password. Try deleting it; if successful, was valid
      $stm = $this->DBH->prepare("DELETE FROM imas_onetime_pw WHERE assessmentid=? AND code=?");
      $stm->execute([$this->curAid, $pw]);
      if ($stm->rowCount() > 0) {
        return true;
      }
    }
    return false;
  }

  /*
    Override the "available" setting, and enddate and timelimit
   */
  public function overrideAvailable($val, $overrideTimelimit=true) {
    if ($this->assessData['available'] !== 'yes' && $val == 'yes') {
      // necessary to override to prevent due date timer from causing problems
      $this->assessData['enddate'] = 2000000000;
    }
    if ($overrideTimelimit) {
      $this->assessData['timelimit'] = 0;
    }
    $this->assessData['available'] = $val;
  }

  /**
   * Set the 'available' assessData based on other settings
   */
  private function setAvailable() {
    $now = time();
    if ($this->assessData['avail'] == 0) {
      //hard hidden
      $available = 'hidden';
    } else if ($now < $this->assessData['startdate']) {
      //before start date
      $available = 'notyet';
    } else if ($now < $this->assessData['enddate'] + 10) {
      //currently available
      $available = 'yes';
    } else if ($this->assessData['allow_practice']) {
      //past due, allow late
      $available = 'practice';
    } else {
      $available = 'pastdue';
    }
    $this->assessData['available'] = $available;
  }

  /**
   * Check whether a prereq exists and if the requirements have been met
   * Updates assessData['available'] if not.
   *
   * @param  int $uid   The user ID
   * @return void
   */
  public function checkPrereq($uid) {
    if ($this->assessData['available'] == 'practice') { return; } // don't block in practice mode
    if ($this->assessData['reqscorejson'] != '' &&
        !$this->waiveReqScore()
    ) {
      require_once '../includes/reqscorefuncs.php';

      [$meetsPrereq, $prereqStr] = meetsReqScore(json_decode($this->assessData['reqscorejson'],true), true);
      
      if (!$meetsPrereq) {
        $this->assessData['available'] = 'needprereq';
        $this->assessData['reqscorevalue'] = $prereqStr;
      }
    }
  }

  /**
   * Determine whether we are showing scores during the assessment
   * @return boolean  true if showing scores during
   */
  public function showScoresDuring() {
    return ($this->assessData['showscores'] == 'during');
  }

  /**
   * Determine whether we are showing detailed scores at end of assessment attempt
   * @return boolean  true if showing scores at end
   */
  public function showScoresAtEnd() {
    $showscores = $this->assessData['showscores'];
    return ($showscores == 'during' || $showscores == 'at_end');
  }

  /**
   * Determine whether we are reshowing questions in gb / addwork
   * @return boolean  true if showing question at end
   */
  public function reshowQuestionsInGb() {
    //$showscores = $this->assessData['showscores'];
    //return ($showscores == 'at_end' || $showscores == 'during');
    $viewingb = $this->assessData['viewingb'];
    return ($viewingb == 'immediately' || $viewingb == 'after_take' ||
      ($viewingb == 'after_due' && time() > $this->assessData['enddate']) ||
      ($viewingb == 'after_lp' && time() > $this->assessData['latepass_enddate'])
    );
  }

  /**
   * Determine whether we are reshowing questions at end
   * @return boolean  true if showing question at end
   */
  public function reshowQuestionsAtEnd() {
    $showscores = $this->assessData['showscores'];
    $viewingb = $this->assessData['viewingb'];
    return ($showscores == 'at_end' || $showscores == 'during' ||
      $viewingb == 'immediately' || $viewingb == 'after_take' ||
      ($viewingb == 'after_due' && time() > $this->assessData['enddate']) ||
      ($viewingb == 'after_lp' && time() > $this->assessData['latepass_enddate']));
  }


  /**
  * Select an initial set of questions and seeds for an assessment record.
  * @param  boolean $ispractice   Optional. Set true if generating for practice mode.
  *                               Default false.
  * @param  integer $attempt      Optional.  The attempt # for by-assessment attempts.
  *                               Default 0.
  * @param  boolean $oldquestions Optional. An array of previous questions
  *                               used in the asessment.
  * @param  boolean $oldseeds     Optional. An array of previous seeds
  **                              used in the asessment.
  * @return array                 array($questions, $seeds), where each is
  *                               an array of values
  */
  public function assignQuestionsAndSeeds($ispractice = false, $attempt = 0, $oldquestions = false, $oldseeds = false) {
    $qout = array();
    $seeds = array();
    $RND = new Rand();

    if ($this->assessData['shuffle']&4) {
      // if set for all students same random seed, it makes sense they'd get
      // the same questions from pool and shuffle order as well
      $RND->srand($this->curAid + $attempt + ($ispractice ? 1000 : 0));
    }
    if ($oldquestions !== false && $oldseeds !== false) {
      $oldseeds = array_combine($oldquestions, $oldseeds);
    }
    foreach ($this->assessData['itemorder'] as $qid) {
      //if is some type of grouping of questions
      if (is_array($qid)) {
        if ($qid['type'] == 'pool') {
          if ($qid['replace'] == true) {
            //select with replacement
            for ($i=0; $i < $qid['n']; $i++) {
              $qout[] = intval($qid['qids'][$RND->array_rand($qid['qids'], 1)]);
            }
          } else {
            //select without replacement
            if ($oldquestions !== false) {
              //if we have old questions, put the unused questions first
              //in selection
              $unused = array_diff($qid['qids'], $oldquestions);
              $used = array_intersect($qid['qids'], $oldquestions);
              $RND->shuffle($unused);
              $RND->shuffle($used);
              $qid['qids'] = array_merge($unused, $used);
            } else {
              $RND->shuffle($qid['qids']);
            }

            for ($i=0; $i < min($qid['n'], count($qid['qids'])); $i++) {
              $qout[] = intval($qid['qids'][$i]);
            }
            //if we want more than there are questions
            if ($qid['n'] > count($qid['qids'])) {
              for ($i = count($qid['qids']); $i < $qid['n']; $i++) {
                $qout[] = intval($qid['qids'][$RND->array_rand($qid['qids'], 1)]);
              }
            }
          }
        }
      } else {
        $qout[] = intval($qid);
      }
    }

    if ($this->assessData['shuffle']&16 && count($qout)>0) {
        //shuffle all but first
        $firstq = array_shift($qout);
    }
    if ($this->assessData['shuffle']&32 && count($qout)>0) {
        //shuffle all but last
        $lastq = array_pop($qout);
    }
    if ($this->assessData['shuffle']&(1+16+32)) {
          // has any shuffle flag set
          if (!empty($this->assessData['pagebreaks'])) {
            $shift = ($this->assessData['shuffle']&16)?1:0;
            $lastgroupq = 0;
            $newqout = [];
            foreach ($this->assessData['pagebreaks'] as $breakn=>$breakq) {
                if ($breakq === 0) { continue; }
                $thisgroup = [];
                for ($i=$lastgroupq; $i < $breakq - $shift; $i++) {
                    $thisgroup[] = $qout[$i];
                }
                $lastgroupq = $breakq - $shift;
                $RND->shuffle($thisgroup);
                $newqout = array_merge($newqout, $thisgroup);
            }
            $thisgroup = [];
            for ($i=$lastgroupq;$i < count($qout); $i++) {
                $thisgroup[] = $qout[$i];
            }
            $RND->shuffle($thisgroup);
            $qout = array_merge($newqout, $thisgroup);
          } else {
            $RND->shuffle($qout);
          }
    }
    if ($this->assessData['shuffle']&16 && !empty($firstq)) {
      array_unshift($qout, $firstq);
    }
    if ($this->assessData['shuffle']&32 && !empty($lastq)) {
        array_push($qout, $lastq);
    }

    //pick seeds
    if ($this->assessData['shuffle']&2) { //all questions same seed
      if ($this->assessData['shuffle']&4) { //all students same seed
        $seeds = array_fill(0, count($qout), $ispractice?$this->curAid+100:$this->curAid);
      } else {
        $fixedseeds = false;
        // if there are fixedseeds, pick one from the intersection
        // if no intersection, pick randomly and ignore them
        foreach ($qout as $i=>$qid) {
          if (!empty($this->questionData[$qid]['fixedseeds'])) {
            if ($fixedseeds === false) {
              $fixedseeds = $this->questionData[$qid]['fixedseeds'];
            } else {
              $fixedseeds = array_intersect($fixedseeds, $this->questionData[$qid]['fixedseeds']);
            }
            if (count($fixedseeds)==0) {
              break;
            }
          }
        }
        if ($fixedseeds !== false && count($fixedseeds) > 0) {
          if (count($fixedseeds)==1) {
            $newseed = $fixedseeds[0];
          } else {
            shuffle($fixedseeds);
            do {
              $newseed = array_pop($fixedseeds);
            } while ($oldseeds !== false && $newseed == $oldseeds[$oldquestions[0]]);
          }
        } else {
          do {
            $newseed = rand(1,9999);
          } while ($oldseeds !== false && $newseed == $oldseeds[$oldquestions[0]]);
        }
        $seeds = array_fill(0, count($qout), $newseed);
      }
    } else {
      if ($this->assessData['shuffle']&4) { //all students same seed
        foreach ($qout as $i=>$qid) {
          if (!empty($this->questionData[$qid]['fixedseeds'])) {
            //using fixed seed list
            $n = count($this->questionData[$qid]['fixedseeds']);
            $seeds[] = $this->questionData[$qid]['fixedseeds'][($ispractice?1:0) % $n];
          } else {
            //pick seed based on assessment ID
            $seeds[] = $i + $this->curAid + $attempt + ($ispractice?100:0);
          }
        }
      } else { //regular selection
        foreach ($qout as $i=>$qid) {
          if (!empty($this->questionData[$qid]['fixedseeds'])) {
            //using fixed seed list
            if ($oldseeds !== false && count($this->questionData[$qid]['fixedseeds']) > 1) {
              //if we have oldseeds, remove it from selection
              $unused = array_diff($this->questionData[$qid]['fixedseeds'], $oldseeds[$qid]);
              $newseed = $unused[array_rand($unused, 1)];
            } else {
              $n = count($this->questionData[$qid]['fixedseeds']);
              $newseed = $this->questionData[$qid]['fixedseeds'][rand(0, $n-1)];
            }
          } else {
            //random seed
            $looplimit = 0;
            do {
              $newseed = rand(1,9999);
            } while ($looplimit < 10 && $oldseeds !== false && $oldseeds[$qid] == $newseed);
          }
          $seeds[] = $newseed;
        }
      }
    }
    return array($qout, $seeds);
  }


  /**
  * Regen the question ID and seed.  Only changes the question if it was pooled.
  * Attempts to ensure the new question ID from a pool is previously unused.
  *
  * @param  boolean $oldquestion  The previous assigned question.
  * @param  boolean $oldseeds     An array of previous seeds used for this question.
  * @param  boolean $oldquestions Optional. An array of previous questions
  *                               used in the asessment.
  * @return array                 array($question, $seed)
  */
  public function regenQuestionAndSeed($oldquestion, $oldseeds, $oldquestions=array()) {
    $newq = $oldquestion;  //by default, reuse same question
    if (!in_array($oldquestion, $this->assessData['itemorder'])) {
      //the question must be in a grouping.  Find the group.
      foreach ($this->assessData['itemorder'] as $qid) {
        if (is_array($qid) && in_array($oldquestion, $qid['qids'])) {
          if ($qid['type'] == 'pool' && $qid['n'] < count($qid['qids'])) {
            // only do redraw if not picking n from n
            $group = $qid['qids'];
            $grouptype = $qid['type'];
          }
          break;
        }
      }
      //if it's a pool, pick an unused question from the pool
      if (isset($group) && $grouptype == 'pool') {
        $unused = array_diff($group, $oldquestions);
        if (count($unused) == 0) {
          //if all of them have been used, just make sure we don't pick
          //the current one again
          $unused = array_diff($group, array($oldquestion));
        }
        $newq = $unused[array_rand($unused,1)];
      }
    }
    if (!isset($this->questionData[$newq])) {
        $this->loadQuestionSettings([$newq], true);
    }

    if ($this->assessData['shuffle']&2) {
      //all questions same seed - don't regen
      $newseed = $oldseeds[0];
    } else {
      if (!empty($this->questionData[$newq]['fixedseeds'])) {
        //using fixed seed list. find any unused seeds
        if (count($this->questionData[$newq]['fixedseeds']) == 1) {
          //only one seed so use it
          $newseed = $this->questionData[$newq]['fixedseeds'][0];
        } else if ($this->assessData['shuffle']&4) {
          //all stu same seed using fixed seed list, pick next in list
          $n = count($this->questionData[$newq]['fixedseeds']);
          $newseed = $this->questionData[$newq]['fixedseeds'][(count($oldseeds)) % $n];
        } else {
          $unused = array_diff($this->questionData[$newq]['fixedseeds'], $oldseeds);
          if (count($unused) == 0) {
            //if all used, just make sure it's not the same as the last
            $unused = array_diff($this->questionData[$newq]['fixedseeds'], array($oldseeds[count($oldseeds)-1]));
          }
          $newseed = $unused[array_rand($unused, 1)];
        }
      } else if ($this->assessData['shuffle']&4) {
        // all stu same seed - increment seed by 1
        $newseed = max($oldseeds) + 1;
      } else {
        //regular seed pick
        $looplimit = 0;
        do {
          $newseed = rand(1,9999);
          $looplimit++;
        } while ($looplimit < 10 && in_array($newseed, $oldseeds));
      }
    }
    // make sure they're ints
    $newq = intval($newq);
    $newseed = intval($newseed);
    return array($newq, $newseed);
  }

  /**
   * Overrides assessment settings with practice mode defaults
   * @return void
   */
  public function overridePracticeSettings() {
    if ($this->assessData['displaymethod'] != 'video_cued' &&
     ($this->assessData['displaymethod'] != 'full' || empty($this->assessData['pagebreaks']))
    ) {
      $this->assessData['displaymethod'] = 'skip';
    }
    if ($this->assessData['ansingb'] == 'never') {
        $newshowans = 'never';
    } else {
        $newshowans = 'after_n';
    }
    $this->assessData['submitby'] = 'by_question';
    $this->assessData['showscores'] = 'during';
    $this->assessData['showans'] = $newshowans;
    if ($newshowans == 'after_n') {
        $this->assessData['showans_aftern'] = 1;
    }
    $this->assessData['deftries'] = 999; // unlimited
    $this->assessData['defregens'] = 999; // unlimited
    $this->assessData['shuffle'] &= ~4;  // disable "all stu same version"
    $this->assessData['timelimit'] = 0;
    $this->assessData['isgroup'] = 0; // no group for practice
    $this->assessData['retake_penalty'] = array('penalty'=>0, 'n'=>1);
    unset($this->assessData['allowed_attempts']);
    foreach ($this->questionData as $i=>$v) {
      $this->questionData[$i]['tries_max'] = 999; // unlimited
      $this->questionData[$i]['regens_max'] = 999; // unlimited
      $this->questionData[$i]['retry_penalty'] = 0;
      $this->questionData[$i]['showans'] = $newshowans;
      if ($newshowans == 'after_n') {
        $this->questionData[$i]['showans_aftern'] = 1;
      }
    }
  }

  /**
   * Redeem LatePass(es) to extend the assessment
   * @param  int  $uid              User ID
   * @param  integer $latepasshrs   Number of hours a latepass extends assessments
   * @param  integer $courseenddate The course end date
   * @return boolean  True if latepass successfully redeemed
   */
  public function redeemLatePass($uid, $latepasshrs=24, $courseenddate=2000000000) {
    $now = time();
    if ($this->assessData['can_use_latepass'] > 0) {
      $LPneeded = $this->assessData['can_use_latepass'];
      $LPcutoff = $this->assessData['LPcutoff'];
      $enddate = $this->getSetting('original_enddate');
      if ($LPcutoff < $enddate) { 
        $LPcutoff = 0; // ignore nonsensical cutoff
      }
      $stm = $this->DBH->prepare("UPDATE imas_students SET latepass=latepass-:lps WHERE userid=:userid AND courseid=:courseid AND latepass>=:lps2");
      $stm->execute(array(
        ':lps'=>$LPneeded,
        ':lps2'=>$LPneeded,
        ':userid'=>$uid,
        ':courseid'=>$this->cid
      ));
      if ($stm->rowCount()>0) {
        $enddate = min(
          strtotime("+".($latepasshrs*$LPneeded)." hours", $this->assessData['enddate']),
          $courseenddate
        );
        if ($LPcutoff>0) {
          $enddate = min($enddate, $LPcutoff);
        }
        if ($this->assessData['hasexception']) { //already have exception
          $stm = $this->DBH->prepare("UPDATE imas_exceptions SET enddate=:enddate,islatepass=islatepass+:lps WHERE userid=:userid AND assessmentid=:assessmentid AND itemtype='A'");
          $stm->execute(array(':lps'=>$LPneeded, ':userid'=>$uid,
            ':assessmentid'=>$this->curAid, ':enddate'=>$enddate));
        } else {
          $stm = $this->DBH->prepare("INSERT INTO imas_exceptions (userid,assessmentid,startdate,enddate,islatepass,itemtype) VALUES (:userid, :assessmentid, :startdate, :enddate, :islatepass, :itemtype)");
          $stm->execute(array(':userid'=>$uid, ':assessmentid'=>$this->curAid,
            ':startdate'=>$this->assessData['startdate'], ':enddate'=>$enddate,
            ':islatepass'=>$LPneeded, ':itemtype'=>'A'));
        }
        return true;
      }
    }
    return false;
  }

  /**
   * Parses and reformats viddata
   * @return array JSON object with video id and cues
   */
  public function getVideoCues() {
    if ($this->assessData['viddata'] === '') {
      return array();
    }
    $viddata = json_decode($this->assessData['viddata'], true);
    if ($viddata !== null) {
      return $viddata;
    }
    $tmpdata = unserialize($this->assessData['viddata']);
    $out = array();
    $vidid = array_shift($tmpdata);
    if (is_array($vidid)) {
      $out['vidid'] = $vidid[0];
      $out['vidar'] = $vidid[1];
    } else {
      $out['vidid'] = $vidid;
      $out['vidar'] = "16:9";
    }
    if (strlen($out['vidid']) > 11) {
      // invalid video ID; may have left query string in; strip it out
      $out['vidid'] = substr($out['vidid'], 0, 11);
    }
    $out['cues'] = array();
    foreach ($tmpdata as $cue=>$data) {
      $out['cues'][$cue] = array(
        'title' => $data[0]
      );
      if (isset($data[1])) {
        $out['cues'][$cue]['time'] = abs(intval($data[1]));
        $out['cues'][$cue]['skipseg'] = (is_numeric($data[1]) && $data[1] < 0);
      }
      if (isset($data[2])) {
        $out['cues'][$cue]['qn'] = intval($data[2]);
      }
      if (isset($data[3])) {
        $out['cues'][$cue]['followuptime'] = intval($data[3]);
        $out['cues'][$cue]['followuplink'] = $data[4];
        $out['cues'][$cue]['followuptitle'] = $data[5];
      }
    }
    return $out;
  }

 /**
  * Normalizes question settings pulled from the database
  * and replaces them with defaults when appropriate.
  *
  * @param  array $settings  Question settings assoc array from database.
  * @param  array $defaults  Assessment settings assoc array.
  * @return array            Normalized $settings array.
  */
  public static function normalizeQuestionSettings($settings, $defaults) {

    if ($settings['points'] == 9999) {
      $settings['points_possible'] = $defaults['defpoints'];
    } else {
      $settings['points_possible'] = $settings['points'];
    }
    unset($settings['points']);
    if ($settings['attempts'] == 9999) {
      $settings['tries_max'] = $defaults['deftries'];
    } else {
      $settings['tries_max'] = $settings['attempts'];
    }
    if ($settings['penalty'] == 9999) {
      $settings['retry_penalty'] = $defaults['defpenalty'];
      $settings['retry_penalty_after'] = $defaults['defpenalty_after'];
    } else {
      if ($settings['penalty'] === '') { $settings['penalty'] = '0'; }
      if ($settings['penalty'][0]==='L') {
        $settings['retry_penalty_after'] = 'last';
        $settings['retry_penalty'] = intval(substr($settings['penalty'], 1));
      } else if ($settings['penalty'][0]==='S') {
        $settings['retry_penalty_after'] = intval($settings['penalty'][1]);
        $settings['retry_penalty'] = intval(substr($settings['penalty'], 2));
      } else {
        $settings['retry_penalty_after'] = 1;
        $settings['retry_penalty'] = intval($settings['penalty']);
      }
    }

    if ($settings['regen'] == 1 || $defaults['submitby'] == 'by_assessment') {
      $settings['regens_max'] = 1;
    } else {
      $settings['regens_max'] = $defaults['defregens'];
      if (!empty($defaults['attemptext'])) {
          // extend attempts if exception set
          $settings['regens_max'] += $defaults['attemptext'];
      }
    }

    $settings['jump_to_answer'] = false;
    if ($settings['showans'] == '0') {
      $settings['showans'] = $defaults['showans'];
      if ($settings['showans'] == 'after_n') {
        $settings['showans_aftern'] = $defaults['showans_aftern'];
      } else {
        $settings['showans_aftern'] = 0;
      }
      $settings['jump_to_answer'] = $defaults['jump_to_answer'];
    } else if (is_numeric($settings['showans'])) {
      $settings['showans'] = 'after_n';
      $settings['showans_aftern'] = intval($settings['showans']);
    }
    if ($settings['showans'] == 'N') {
      $settings['showans'] = 'never';
    }
    /* question showans limited to never / default

    else if ($settings['showans'] == 'L') {
      $settings['showans'] = 'after_lastattempt';
    } else if ($settings['showans'] == 'J') {
      $settings['showans'] = 'after_lastattempt';
      $settings['jump_to_answer'] = true;
    } else if ($settings['showans'] == 'T') {
      $settings['showans'] = 'after_attempt';
    } else if ($settings['showans'] == 'W') {
      $settings['showans'] = 'with_score';
    }
    */

    if ($settings['showhints'] == -1) {
      $settings['showhints'] = $defaults['showhints'];
    }

    if ($settings['showwork'] == -1) {
      if ($defaults['singleshowwork']&8) { // single; no question
        $settings['showwork'] = 0; 
      } else {
        $settings['showwork'] = $defaults['showwork'];
      }
    }

    if (!empty($settings['fixedseeds'])) {
      $settings['fixedseeds'] = array_map('intval', explode(',', $settings['fixedseeds']));
    } else {
      $settings['fixedseeds'] = null;
    }

    foreach ($settings as $k=>$v) {
      //convert numeric strings to numbers
      if (is_string($v) && is_numeric($v)) {
        $settings[$k] = $v + 0;
      }
    }

    return $settings;
  }


 /**
  * Get latest date latepass can extend to
  * @param  int $enddate   the (default or section) due date
  * @param  int $LPcutoff  latepass cutoff, 0 for none
  * @param  int $allowlate the allowlate setting
  * @return int
  */
  private static function calcLatepassEnddate($enddate, $LPcutoff, $allowlate) {
    if ($allowlate == 0) {
        $lp_enddate = $enddate;
    } else {
        $allowlate = ($allowlate % 10) - 1; // ignore "allow use after"
        if ($allowlate == 0) { // this is now "unlimited"
            $lp_enddate = 2000000000;
        } else {
            $lp_enddate = strtotime("+".($GLOBALS['latepasshrs']*$allowlate)." hours", $enddate);
        }
    }
    $lp_enddate = min($lp_enddate, $GLOBALS['courseenddate']);
    if ($LPcutoff > 0) {
        $lp_enddate = min($lp_enddate, $LPcutoff);
    }
    return $lp_enddate;
  }

 /**
  * Normalizes assessment settings pulled from the database
  * @param  array $settings   Assessment settings assoc array from the database.
  * @return array             Normalized $settings.
  */
  public static function normalizeSettings($settings) {
    // set global assessUIver
    $GLOBALS['assessUIver'] = $settings['ver'];
    $GLOBALS['useeqnhelper'] = ($settings['eqnhelper'] > 0);
    $GLOBALS['showtips'] = $settings['showtips'];

    $settings['enddate_in'] = $settings['enddate'] - time() - 5;

    // adjust for language change
    $settings['deftries'] = $settings['defattempts'];

    //break apara defpenalty, defregenpenalty
    if ($settings['defpenalty'] === '') {
        $settings['defpenalty'] = '0';
    }
    if ($settings['defpenalty'][0]==='L') {
      $settings['defpenalty_after'] = 'last';
      $settings['defpenalty'] = intval(substr($settings['defpenalty'], 1));
    } else if ($settings['defpenalty'][0]==='S') {
      $settings['defpenalty_after'] = intval($settings['defpenalty'][1]);
      $settings['defpenalty'] = intval(substr($settings['defpenalty'], 2));
    } else {
      $settings['defpenalty_after'] = 1;
    }

    if ($settings['defregenpenalty'] === '') {
        $settings['defregenpenalty'] = '0';
    }
    if ($settings['defregenpenalty'][0]==='S') {
      $settings['defregenpenalty_after'] = intval($settings['defregenpenalty'][1]);
      $settings['defregenpenalty'] = intval(substr($settings['defregenpenalty'], 2));
    } else {
      $settings['defregenpenalty_after'] = 1;
      $settings['defregenpenalty'] = intval($settings['defregenpenalty']);
    }
    $settings['retake_penalty'] = array(
      'penalty' => intval($settings['defregenpenalty']),
      'n' => intval($settings['defregenpenalty_after'])
    );

    // if LivePoll, force all stu same random seed
    // force by-question submission
    if ($settings['displaymethod'] === 'livepoll') {
      $settings['shuffle'] = $settings['shuffle'] | 4;
      $settings['submitby'] = 'by_question';
    }

    //if video cued but no viddata, override
    if ($settings['displaymethod'] === 'video_cued' &&
        $settings['viddata'] == ''
    ) {
        $settings['displaymethod'] = 'skip';
    }

    //if by-assessment, define attempt values
    if ($settings['submitby'] == 'by_assessment') {
      $settings['allowed_attempts'] = $settings['defregens'];
    }

    $settings['jump_to_answer'] = false;
    //unpack showans after_#
    if (strlen($settings['showans']) === 7) {
      $settings['showans_aftern'] = intval(substr($settings['showans'], 6));
      $settings['showans'] = 'after_n';
    } else if ($settings['showans'] === 'jump_to_answer') {
      $settings['jump_to_answer'] = true;
      $settings['showans'] = 'after_lastattempt';
    }



    //unpack minscore
    if ($settings['minscore'] > 10000) {
      $settings['minscore'] = $settings['minscore'] - 10000;
      $settings['minscore_type'] = 'percent';
    } else {
      $settings['minscore_type'] = 'points';
    }

    //unpack timelimit
    if ($settings['timelimit'] < 0 || $settings['overtime_grace'] == 0) {
      $settings['timelimit'] = abs($settings['timelimit']);
      $settings['timelimit_type'] = 'kick_out';
      $settings['overtime_grace'] = 0;
    } else {
      $settings['timelimit_type'] = 'allow_overtime';
    }
    $settings['timelimit_multiplier'] = 1;

    //unpack noprint
    $settings['lock_for_assess'] = ($settings['noprint'] & 2);
    $settings['no_detailed_soln'] = ($settings['noprint'] & 4);
    $settings['noprint'] = ($settings['noprint'] & 1);

    //unpack intro
    $introjson = json_decode($settings['intro'], true);
    $pagebreaks = [];
    if ($introjson === null) {
      $settings['interquestion_text'] = array();
    } else {
      $settings['intro'] = $introjson[0];
      $settings['interquestion_text'] = array_slice($introjson, 1);
      foreach ($settings['interquestion_text'] as $k=>$v) {
        if (isset($v['pagetitle'])) {
          $settings['interquestion_text'][$k]['pagetitle'] = html_entity_decode($v['pagetitle']);
        }
        if ($settings['displaymethod'] !== 'full') {
            unset($settings['interquestion_text'][$k]['ispage']);
        } else if (!empty($v['ispage'])) {
            $pagebreaks[] = $v['displayBefore'];
        }
      }
    }
    $settings['pagebreaks'] = $pagebreaks;

    // decode entities in title
    $settings['name'] = html_entity_decode($settings['name']);

    //unpack resources
    $settings['resources'] = array();
    if ($settings['extrefs'] !== '') {
      $settings['extrefs'] = json_decode($settings['extrefs']);
      if ($settings['extrefs'] !== null) {
        $settings['resources'] = $settings['extrefs'];
      }
    }
    unset($settings['extrefs']);

    //unpack drilljson
    $settings['drillsettings'] = array('style' => 'time_maxcorrect', 'n' => 10, 'dispnames' => new stdClass());
    if ($settings['displaymethod'] === 'drill' && $settings['drilljson'] != '') {
      $dj = json_decode($settings['drilljson'], true);
      if (is_array($dj)) {
        $settings['drillsettings']['style'] = $dj['style'] ?? 'time_maxcorrect';
        $settings['drillsettings']['n'] = intval($dj['n'] ?? 10);
        if (!empty($dj['dispnames'])) {
          $settings['drillsettings']['dispnames'] = $dj['dispnames'];
        }
      }
    }
    unset($settings['drilljson']);

    // handle help features
    $settings['help_features'] = array(
      'message' => ($settings['msgtoinstr'] == 1),
      'forum' => intval($settings['posttoforum'])
    );
    unset($settings['msgtoinstr']);
    unset($settings['posttoforum']);

    //rename points possible
    $settings['points_possible'] = $settings['ptsposs'];
    unset($settings['ptsposs']);

    //unpack practice mode
    if ($settings['reviewdate'] == 2000000000) {
      $settings['allow_practice'] = true;
    } else {
      $settings['allow_practice'] = false;
    }

    //handle IP-form passwords
    $userIP = $_SERVER['HTTP_CF_CONNECTING_IP']
        ?? $_SERVER['HTTP_X_FORWARDED_FOR']
        ?? $_SERVER['REMOTE_ADDR']
        ?? $_SERVER['HTTP_CLIENT_IP']
        ?? '';
    if ($settings['password'] != '' &&
      preg_match('/^\d{1,3}\.(\*|\d{1,3})\.(\*|\d{1,3})\.[\d\*\-]+/', $settings['password']) &&
      AssessUtils::isIPinRange($userIP, $settings['password'])
    ) {
      $settings['password'] = '';
    }

    //handle safe exam browser passwords
    if ($settings['password'] != '' && !empty($_SERVER['HTTP_X_SAFEEXAMBROWSER_REQUESTHASH'])) {
      $testhash = hash("sha256", $GLOBALS['urlmode'].$_SERVER['HTTP_HOST'].$_SERVER['REQUEST_URI'] . trim($settings['password']));
      if ($testhash == $_SERVER['HTTP_X_SAFEEXAMBROWSER_REQUESTHASH']) {
        $settings['password'] = '';
      }
    }

    // fix old-format reqscore "grey out"
    /*if ($settings['reqscore'] < 0) {
        $settings['reqscoretype'] |= 1;
        $settings['reqscore'] = abs($settings['reqscore']);
    }*/

    // parse out earlybonus parts
    if (!isset($settings['earlybonus'])) {
      $settings['earlybonus'] = 0;
    }
    $settings['earlybonus'] = [$settings['earlybonus']%100, floor($settings['earlybonus'] / 100)]; 

    $settings['latepass_enddate'] = self::calcLatepassEnddate(
      $settings['enddate'], $settings['LPcutoff'], $settings['allowlate']);

    //unpack itemorder
    $itemorder = json_decode($settings['itemorder'], true);
    //temp handling of old format
    if ($itemorder === null) {
      if ($settings['itemorder'] === '') {
        $order = [];
      } else {
        $order = explode(',', $settings['itemorder']);
        foreach ($order as $k=>$v) {
            $sub = explode('~', $v);
            if (count($sub)>1) {
            $pts = explode('|', $sub[0]);
            if (count($pts)==1) { //really old assessment format
                $order[$k] = array(
                'type' => 'pool',
                'n' => 1,
                'replace' => 0,
                'qids' => array_map('intval', $sub),
                'grouplabel' => ''
                );
            } else {
                $order[$k] = array(
                'type' => 'pool',
                'n' => $pts[0],
                'replace' => ($pts[1]==1),
                'qids' => array_map('intval', array_slice($sub, 1)),
                'grouplabel' => $pts[2] ?? ''
                );
            }
            } else {
            $order[$k] = intval($v);
            }
        }
      }
      $settings['itemorder'] = $order;
    } else if (!is_array($itemorder)) {
      $settings['itemorder'] = array($itemorder);
    } else {
      $settings['itemorder'] = $itemorder;
    }

    foreach ($settings as $k=>$v) {
      //convert numeric strings to numbers
      if (is_string($v) && is_numeric($v) && $k != 'name') {
        $settings[$k] = $v + 0;
      }
    }

    $settings['showworktype'] = ($settings['showwork'] & 4);
    $settings['singleshowwork'] = ($settings['showwork'] & 11);
    $settings['showwork'] = ($settings['showwork'] & 3);

    return $settings;
  }

  private function generateTextMap() {
    if (($this->assessData['shuffle']&(1+16+32)) === 0) {
        // no shuffling; skip textmap
        return;
    }
    $textmap = [];
    if (count($this->assessData['interquestion_text']) > 0) {
        $curqn = 0;
        $lastitemfirsttext = 0;
        foreach ($this->assessData['itemorder'] as $item) {
            $thistextmap = [];
            $storedfirst = false;
            for ($i=$lastitemfirsttext; $i < count($this->assessData['interquestion_text']); $i++) {
                $curtext = $this->assessData['interquestion_text'][$i];
                if ($curqn >= $curtext['displayBefore'] && $curqn <= $curtext['displayUntil']) {
                    if (!empty($curtext['ispage'])) {
                        foreach ($thistextmap as $v) {
                            $this->assessData['interquestion_text'][$v]['beforebreak'] = true;
                        }
                        $thistextmap = [];
                        $storedfirst = false;
                        continue; 
                    }
                    $thistextmap[] = $i;
                    if (!$storedfirst) {
                        $lastitemfirsttext = $i;
                        $storedfirst = true;
                    }
                } else if ($curtext['displayBefore'] > $curqn) { // getting too big; stop
                    break;
                }
            }
            if (is_array($item)) { // is a grouping
                if (count($thistextmap) > 0) {
                    foreach ($item['qids'] as $qid) {
                        $textmap[$qid] = $thistextmap;
                    }
                }
                $curqn += $item['n'];
            } else {
                if (count($thistextmap) > 0) {
                    $textmap[$item] = $thistextmap;
                }
                $curqn++;
            }
        }
        foreach ($this->assessData['interquestion_text'] as $k=>$v) {
            if ($v['displayBefore'] >= $curqn) {
                $this->assessData['interquestion_text'][$k]['atend'] = 1;
            }
            if (empty($v['ispage']) && empty($v['beforebreak'])) { 
                // keep original position for pages and text before the break
                unset($this->assessData['interquestion_text'][$k]['displayBefore']);
                unset($this->assessData['interquestion_text'][$k]['displayUntil']);
            }
            unset($this->assessData['interquestion_text'][$k]['beforebreak']);
        }
    }
    $this->assessData['textmap'] = $textmap;
  }

  /**
   * Checks to see if the intro needs any processing and does it
   * @return void
   */
  public function processIntro () {
    if (!isset($this->assessData['intro'])) {
      return false;
    }
    if (preg_match('/ImportFrom:\s*([a-zA-Z]+)(\d+)/',$this->assessData['intro'],$matches)==1) {
      if (strtolower($matches[1])=='link') {
        $stm = $this->DBH->prepare('SELECT text FROM imas_linkedtext WHERE id=:id');
        $stm->execute(array(':id'=>$matches[2]));
        $vals = $stm->fetch(PDO::FETCH_NUM);
        $this->assessData['intro'] = str_replace($matches[0], $vals[0], $this->assessData['intro']);
      } else if (strtolower($matches[1])=='assessment') {
        $stm = $this->DBH->prepare('SELECT intro FROM imas_assessments WHERE id=:id');
        $stm->execute(array(':id'=>$matches[2]));
        $vals = $stm->fetch(PDO::FETCH_NUM);
        $this->assessData['intro'] = str_replace($matches[0], $vals[0], $this->assessData['intro']);
      }
  	}
  }

  /**
   * Loads new message and forum post counts for LTI users
   * @return void
   */
  public function loadLTIMsgPosts($uid, $canviewall) {
    global $coursemsgset;

    if (isset($_SESSION['ltiitemtype']) && $_SESSION['ltiitemtype']==0) {
      if ($coursemsgset < 4 && $this->assessData['help_features']['message']==true) {
        $this->assessData['lti_showmsg'] = 1;
        // get msg count
        $stm = $this->DBH->prepare("SELECT COUNT(id) FROM imas_msgs WHERE msgto=:msgto AND courseid=:courseid AND viewed=0 AND deleted<2");
            $stm->execute(array(':msgto'=>$uid, ':courseid'=>$this->cid));
            $this->assessData['lti_msgcnt'] = intval($stm->fetchColumn(0));
      }
      if (!empty($this->assessData['help_features']['forum'])) {
        // get new post count
        $query = "SELECT COUNT(imas_forum_threads.id) FROM imas_forum_threads ";
        $query .= "LEFT JOIN imas_forum_views as mfv ON mfv.threadid=imas_forum_threads.id AND mfv.userid=:userid ";
        $query .= "WHERE imas_forum_threads.forumid=:forumid AND ";
        $query .= "imas_forum_threads.lastposttime<:now AND ";
        $query .= "(imas_forum_threads.lastposttime>mfv.lastview OR (mfv.lastview IS NULL)) ";
        $qarr = array(':now'=>time(), ':forumid'=>$this->assessData['help_features']['forum'], ':userid'=>$uid);
        if (!$canviewall) {
            $query .= "AND (imas_forum_threads.stugroupid=0 OR imas_forum_threads.stugroupid IN (SELECT stugroupid FROM imas_stugroupmembers WHERE userid=:userid2 )) ";
            $qarr[':userid2']=$uid;
        }
        $stm = $this->DBH->prepare($query);
        $stm->execute($qarr);
        $this->assessData['lti_forumcnt'] = intval($stm->fetchColumn(0));
      }
    }
  }

}
