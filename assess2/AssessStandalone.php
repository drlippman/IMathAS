<?php
/*
 * IMathAS: Assessment Standalone display class
 * (c) 2020 David Lippman
 */

/*

Javascript needs:
initq: like renderandtrack, set initvalues
  use helps to render helps in this mode
getChangedQuestions: get questions that have changed
doonsubmit: prep for submit

Behavior will be slightly different for form-submission vs ajax submission
Ideally handle both

*/

require_once __DIR__ . '/AssessUtils.php';
require_once __DIR__ . '/../filter/filter.php';
require_once __DIR__ . '/questions/QuestionGenerator.php';
require_once __DIR__ . '/questions/models/QuestionParams.php';
require_once __DIR__ . '/questions/models/ShowAnswer.php';
require_once __DIR__ . '/questions/ScoreEngine.php';
require_once __DIR__ . '/questions/models/ScoreQuestionParams.php';

use IMathAS\assess2\questions\models\Question;
use IMathAS\assess2\questions\QuestionGenerator;
use IMathAS\assess2\questions\models\QuestionParams;
use IMathAS\assess2\questions\models\ShowAnswer;
use IMathAS\assess2\questions\ScoreEngine;
use IMathAS\assess2\questions\models\ScoreQuestionParams;

class AssessStandalone {

  private $DBH = null;
  private $state = array();
  private $qdata = array();
  private $now = 0;
  private $question = null;

  /**
   * Construct object
   * @param object $DBH PDO Database Handler
   */
  public function __construct($DBH) {
    $this->DBH = $DBH;
    $this->now = time();
  }
  /*
   * setState($arr)
   * sets the state using an array of values.  Should have indexes:
   *  $arr['seeds'] = array of qn=>seed
   *  $arr['qsid'] = array of qn=>qsetid
   *  $arr['stuanswers'] = stuanswers for all questions, (qn+1)-indexed
   *  $arr['stuanswersval'] = stuanswersval for all questions, (qn+1)-indexed
   *  $arr['scorenonzero'] = scorenonzero for all questions, (qn+1)-indexed
   *  $arr['scoreiscorrect'] = scoreiscorrect for all questions, (qn+1)-indexed
   *  $arr['partattemptn'] = array of qn=>pn=>num of attempts made
   *  $arr['rawscores'] = array of qn=>pn=>rawscores
   *  $arr['wrongfmt'] = array of qn=>pn=>wrongfmt
   */
  public function setState($arr) {
      foreach (['stuanswers','stuanswersval','scorenonzero','scoreiscorrect','partattemptn','rawscores','wrongfmt'] as $f) {
          if (!isset($arr[$f])) {
              $arr[$f] = [];
          }
      }
      foreach ($arr['seeds'] as $qn=>$seed) {
        foreach (['scorenonzero','scoreiscorrect'] as $f) {
            if (!isset($arr[$f][$qn+1])) {
                $arr[$f][$qn+1] = -1;
            }
        }
        foreach (['partattemptn','rawscores'] as $f) {
            if (!isset($arr[$f][$qn])) {
                $arr[$f][$qn] = [];
            }
        }
      }
      $this->state = $arr;
  }

  /*
   * getState()
   * gets the state an associative array (see setState)
   */
  public function getState() {
    return $this->state;
  }

  /* setQuestionData($qsid, $data)
  * Sets question data
  */
  public function setQuestionData($qsid, $data) {
    $this->qdata[$qsid] = $data;
  }

  /**
   * Get the Question object.
   *
   * Note: This only returns a Question after calling displayQuestion().
   *
   * @return Question|null The Question object
   */
  public function getQuestion(): ?Question {
      return $this->question;
  }

  /*
   * loadQuestionData()
   * loads the questions from state
   */
  public function loadQuestionData() {
    $ph = Sanitize::generateQueryPlaceholders($this->state['qsid']);
    $stm = $this->DBH->prepare("SELECT * FROM imas_questionset WHERE id IN ($ph)");
    $stm->execute(array_values($this->state['qsid']));
    while ($row = $stm->fetch(PDO::FETCH_ASSOC)) {
      $this->qdata[$row['id']] = $row;
    }
  }

  public function getOpVal($options, $key, $default=null) {
      if (isset($options[$key])) {
          return $options[$key];
      } else if (isset($this->state[$key])) {
          return $this->state[$key];
      } else {
          return $default;
      }
  }

  /*
   * displayQuestion($qn, $options)
   * displays the question $qn, using details from state
   * Values in $options can override the state values
   */
  public function displayQuestion($qn, $options=[]) {
    $qsid = $this->state['qsid'][$qn];
    $attemptn = empty($this->state['partattemptn'][$qn]) ? 0 : max($this->state['partattemptn'][$qn]);
    $maxtries = $this->getOpVal($options, 'maxtries', 0);
    // optional per-part try limits, pn => limit (like from the question
    // writer's $trylimit), capped at maxtries
    $maxtriesParts = $this->getOpVal($options, 'maxtries_parts', []);
    $partMaxTries = function ($pn) use ($maxtries, $maxtriesParts) {
      if (is_array($maxtriesParts) && isset($maxtriesParts[$pn])) {
        $v = intval($maxtriesParts[$pn]);
        return ($maxtries > 0) ? min($v, $maxtries) : $v;
      }
      return $maxtries;
    };
    $showansafter = $this->getOpVal($options, 'showansafter', 0);

    $hidescoremarkers = !empty($this->getOpVal($options, 'hidescoremarkers', false));

    $useda11yalt = false;

    if ($attemptn == 0 || !empty($this->state['useda11yalt'][$qn])) {
      if (!empty($this->state['useda11yalt'][$qn]) ||
          (($this->qdata[$qsid]['a11yalttype']&1)==1 && in_array($_SESSION['userprefs']['graphdisp'] ?? 1, [0, 3])) ||
          (($this->qdata[$qsid]['a11yalttype']&2)==2 && ($_SESSION['userprefs']['drawentry'] ?? 1)==0)
      ) {
        $qsid = $this->qdata[$qsid]['a11yalt'];
        // temp swap to load question data
        $origqsid = $this->state['qsid'][$qn];
        $this->state['qsid'][$qn] = $qsid;
        $this->loadQuestionData();
        $this->state['qsid'][$qn] = $origqsid;
        $useda11yalt = true;
      }
    }

    $showansparts = array();
    $showans = false;

    if (isset($options['showansparts']) && is_array($options['showansparts'])) {
      // caller decides which parts show answers; skip showansafter derivation
      $seqPartDone = array();
      foreach ($this->state['rawscores'][$qn] ?? [] as $pn=>$sc) {
        if ($hidescoremarkers || $sc == -2) {
          $seqPartDone[$pn] = (($this->state['partattemptn'][$qn][$pn] ?? 0) > 0);
        } else if ($partMaxTries($pn) > 0 &&
          ($this->state['partattemptn'][$qn][$pn] ?? 0) >= $partMaxTries($pn)
        ) {
          $seqPartDone[$pn] = true;
        } else {
          $seqPartDone[$pn] = ($sc>.98);
        }
      }
      foreach ($options['showansparts'] as $pn=>$v) {
        if (!empty($v)) {
          $showansparts[$pn] = true;
        }
      }
      $showans = count($options['showansparts']) > 0 &&
        count($showansparts) == count($options['showansparts']);
    } else if (!empty($options['showallparts'])) {
      $seqPartDone = true;
      $showans = true;
    } else {
      $seqPartDone = array();
      if (!empty($this->state['rawscores'][$qn])) {
        foreach ($this->state['rawscores'][$qn] as $pn=>$sc) {
            if ($hidescoremarkers || $sc == -2) {
                $seqPartDone[$pn] = ($this->state['partattemptn'][$qn][$pn] > 0);
            } else if ($partMaxTries($pn) > 0 &&
              $this->state['partattemptn'][$qn][$pn] >= $partMaxTries($pn)
            ) {
                $seqPartDone[$pn] = true;
            } else {
                $seqPartDone[$pn] = ($sc>.98);
            }
            if ($showansafter > 0 && 
                ($this->state['partattemptn'][$qn][$pn] >= $showansafter || $sc>.98)
            ) {
                $showansparts[$pn] = true;
            } 
        }
        $showans = true;
        if (!is_array($this->state['scoreiscorrect'][$qn+1])) {
            $showans = $showansparts[0] ?? false;
        } else {
            foreach ($this->state['scoreiscorrect'][$qn+1] as $pn=>$sc) {
                if (empty($showansparts[$pn])) {
                    $showans = false;
                    break;
                }
            }
        }
      }
    }

    $showans = (!empty($this->getOpVal($options, 'showans', false)) || $showans) &&
        !$this->getOpVal($options, 'hideans', false);
    $showhints = $this->getOpVal($options, 'showhints', 7);
    $rawscores = $this->state['rawscores'][$qn] ?? [];

    if ($hidescoremarkers) {
        $rawscores = array();
    }

    // showans is show-for-all override
    // showansparts is per-part show ans

    $correctAnswerWrongFormat = array();
    if (!empty($this->state['wrongfmt'][$qn])) {
        foreach ($this->state['wrongfmt'][$qn] as $pn=>$v) {
            $correctAnswerWrongFormat[$pn] = ($v>0);
        }
    }
    $questionParams = new QuestionParams();
    $questionParams
        ->setDbQuestionSetId($qsid)
        ->setQuestionData($this->qdata[$qsid])
        ->setQuestionNumber($qn)
        ->setQuestionId(0)
        ->setAssessmentId(0)
        ->setQuestionSeed($this->state['seeds'][$qn])
        ->setShowHints($showhints)
        ->setShowAnswer($showans)
        ->setShowAnswerParts($showansparts)
        ->setShowAnswerButton(true)
        ->setStudentAttemptNumber($attemptn)
        ->setStudentPartAttemptCount($this->state['partattemptn'][$qn])
        ->setAllQuestionAnswers($this->state['stuanswers'])
        ->setAllQuestionAnswersAsNum($this->state['stuanswersval'])
        ->setScoreNonZero($this->state['scorenonzero'])
        ->setScoreIsCorrect($this->state['scoreiscorrect'])
        ->setLastRawScores($rawscores)
        ->setSeqPartDone($seqPartDone)
        ->setCorrectAnswerWrongFormat($correctAnswerWrongFormat);

    if (!empty($options['printformat'])) {
        $questionParams->setPrintFormat(true);
    }
    // for HTML that won't be on a page that runs imathasAssess.init
    if (!empty($options['nosandbox'])) {
        $questionParams->setNoSandbox(true);
    }
    // for callers that isolate/consume HTML without inserting it into the main page DOM
    if (!empty($options['nosanitize'])) {
        $questionParams->setNoSanitize(true);
    }
    if (!empty($options['showteachernotes'])) {
        $questionParams->setTeacherInGb(true);
    }

    $questionGenerator = new QuestionGenerator($this->DBH,
        $GLOBALS['RND'], $questionParams);
    $question = $questionGenerator->getQuestion();
    $this->question = $question;

    list($qout,$scripts) = $this->parseScripts($question->getQuestionContent());
    $jsparams = $question->getJsParams();

    if (count($scripts) > 0) {
      $jsparams['scripts'] = $scripts;
    }
    $jsparams['helps'] = $question->getExternalReferences();

    $answeights = $question->getAnswerPartWeights();

    if (!empty($options['includeans'])) {
      $jsparams['ans'] = $question->getCorrectAnswersForParts();
    }

    if ($maxtries > 0) {
      $disabled = array();
      // TODO: is this correct?  Need it to work for conditional, but
      // seems like it'd also hit singlescore
      if (count($answeights)==1 && count($this->state['partattemptn'][$qn])>1
        && $this->state['partattemptn'][$qn][0] >= $maxtries
      ) {
        $disabled[] = 'all';
      } else {
        foreach($this->state['partattemptn'][$qn] as $pn=>$att) {
          if ($att >= $partMaxTries($pn)) {
            $disabled[] = $pn;
          }
        }
      }
      $jsparams['maxtries'] = $maxtries;
      $jsparams['partatt'] = $this->state['partattemptn'][$qn];
      $jsparams['disabled'] = $disabled;
    }

    $outarr = array(
        'html' => $qout, 
        'jsparams' => $jsparams, 
        'useda11yalt' => $useda11yalt,
        'answeights' => $answeights,
        // question writer's per-part try limits ($trylimit), pn => limit
        'trylimit' => $question->getPartTryLimits(),
        'errors'=>$question->getErrors()
    );

    if (!empty($options['includeans'])) {
        $outarr['soln'] = $question->getSolutionContentDetailed();
        $outarr['solnopts'] = $this->qdata[$qsid]['solutionopts'];
    }

    return $outarr;
  }

  /*
   * scoreQuestion($qn, $parts_to_score)
   * scores the question $qn, using details from state
   * $parts_to_score: array of pn=>bool for whether to score the part
   */
  public function scoreQuestion($qn, $parts_to_score = true) {
    $qsid = $this->state['qsid'][$qn];

    if (!empty($this->state['useda11yalt'][$qn])) {
      $qsid = $this->qdata[$qsid]['a11yalt'];
      $origqsid = $this->state['qsid'][$qn];
      $this->state['qsid'][$qn] = $qsid;
      $this->loadQuestionData();
      $this->state['qsid'][$qn] = $origqsid;
      $useda11yalt = true;
    }

    $attemptn = empty($this->state['partattemptn'][$qn]) ? 0 : max($this->state['partattemptn'][$qn]);

    $scoreEngine = new ScoreEngine($this->DBH, $GLOBALS['RND']);

    $scoreQuestionParams = new ScoreQuestionParams();
    $scoreQuestionParams
        ->setUserRights($GLOBALS['myrights'])
        ->setRandWrapper($GLOBALS['RND'])
        ->setQuestionNumber($qn)
        ->setQuestionData($this->qdata[$qsid])
        ->setAssessmentId(0)
        ->setDbQuestionSetId($qsid)
        ->setQuestionSeed($this->state['seeds'][$qn])
        ->setGivenAnswer($_POST['qn'.$qn] ?? '')
        ->setAttemptNumber($attemptn)
        ->setAllQuestionAnswers($this->state['stuanswers'])
        ->setAllQuestionAnswersAsNum($this->state['stuanswersval'])
        ->setPartsToScore($parts_to_score)
        ->setQnpointval(1);

    $scoreResult = $scoreEngine->scoreQuestion($scoreQuestionParams);

    $scores = $scoreResult['scores'];
    $rawparts = $scoreResult['rawScores'];
    $partla = $scoreResult['lastAnswerAsGiven'];
    $partlaNum = $scoreResult['lastAnswerAsNumber'];

    foreach ($partla as $k=>$v) {
      if ($parts_to_score === true || !empty($parts_to_score[$k])) {
        if (empty($this->state['partattemptn'][$qn])) {
          $this->state['partattemptn'][$qn] = array($k=>1);
        } else if (!isset($this->state['partattemptn'][$qn][$k])) {
          $this->state['partattemptn'][$qn][$k] = 1;
        } else {
          $this->state['partattemptn'][$qn][$k]++;
        }
        if ($this->qdata[$qsid]['qtype'] == 'multipart' || $this->qdata[$qsid]['qtype'] == 'conditional') {
          if (!isset($this->state['stuanswers'][$qn+1]) || !is_array($this->state['stuanswers'][$qn+1])) {
            $this->state['stuanswers'][$qn+1] = array();
          }
          if (!isset($this->state['stuanswersval'][$qn+1]) || !is_array($this->state['stuanswersval'][$qn+1])) {
            $this->state['stuanswersval'][$qn+1] = array();
          }
          $this->state['stuanswers'][$qn+1][$k] = $v;
          $this->state['stuanswersval'][$qn+1][$k] = $partlaNum[$k] ?? '';
        } else {
          $this->state['stuanswers'][$qn+1] = $v;
          $this->state['stuanswersval'][$qn+1] = $partlaNum[$k] ?? '';
        }
        if (!empty($scoreResult['correctAnswerWrongFormat'][$k])) {
            if (!isset($this->state['wrongfmt'])) {
                $this->state['wrongfmt'] = array();
            }
            if (!isset($this->state['wrongfmt'][$qn])) {
                $this->state['wrongfmt'][$qn] = array();
            }
            $this->state['wrongfmt'][$qn][$k] = 1;
        } else if (!empty($this->state['wrongfmt'][$qn][$k])) {
            unset($this->state['wrongfmt'][$qn][$k]);
        }
      }
      if (isset($rawparts[$k])) {
        if ($parts_to_score === true || !empty($parts_to_score[$k]) ||
            (isset($this->state['rawscores'][$qn][$k]) &&
            $this->state['rawscores'][$qn][$k] >= 0 && 
            !empty($this->state['partattemptn'][$qn][$k]))
        ) { // rec if scored, and update existing
            $this->state['rawscores'][$qn][$k] = $rawparts[$k];
        } else if (empty($this->state['rawscores'][$qn][$k])) {
            // if we're not scoring this, and state doesn't have a score, 
            // then zero out the score, since we haven't recorded it.
            $rawparts[$k] = 0;
            $scores[$k] = 0;
        }
      }
    }

    $allPartsAns = (count($this->state['partattemptn'][$qn]) >= count($scoreResult['answeights']));
    $score = array_sum($scores);
    if (count($scoreResult['answeights']) > 1) {
      $this->state['scorenonzero'][$qn+1] = array();
      $this->state['scoreiscorrect'][$qn+1] = array();
      foreach ($partla as $k=>$v) {
        if (!isset($this->state['rawscores'][$qn][$k])) {
          $this->state['scorenonzero'][$qn+1][$k] = -1;
          $this->state['scoreiscorrect'][$qn+1][$k] = -1;
        } else {
          $this->state['scorenonzero'][$qn+1][$k] = ($this->state['rawscores'][$qn][$k]>0) ? 1 : 0;
          $this->state['scoreiscorrect'][$qn+1][$k] = ($this->state['rawscores'][$qn][$k]>.98) ? 1 : 0;
        }
      }
    } else {
      $this->state['scorenonzero'][$qn+1] = ($score > 0) ? 1 : 0;
      $this->state['scoreiscorrect'][$qn+1] = ($score > .98) ? 1 : 0;
    }

    $returnData = [
        'scores'=>$scores,
        'raw'=>$rawparts,
        'answeights'=>$scoreResult['answeights'],
        'errors'=>$scoreResult['errors'],
        'allans'=>$allPartsAns,
        'scoreMethod'=>$scoreResult['scoreMethod'] ?? false,
        // question writer's per-part try limits ($trylimit), pn => limit
        'trylimit'=>$scoreResult['trylimit'] ?? []
    ];

    if (isset($GLOBALS['CFG']['hooks']['assess2/assess_standalone'])) {
        require_once $GLOBALS['CFG']['hooks']['assess2/assess_standalone'];
        $returnData = onScoreQuestionReturn($returnData, $scoreResult);
    }

    return $returnData;
  }

  private function parseScripts($html) {
    $scripts = [];
    $htmlout = '';
    $pos = 0;
    while (($scriptStart = strpos($html, '<script', $pos)) !== false) {
      // Add content before script tag to clean HTML
      $htmlout .= substr($html, $pos, $scriptStart - $pos);

      // Find the end of the opening script tag
      $tagEnd = strpos($html, '>', $scriptStart);
      if ($tagEnd === false) {
        $pos += 7;
        break;
      }

      // Extract the opening tag (including attributes)
      $openingTag = substr($html, $scriptStart, $tagEnd - $scriptStart + 1);
      
      // Find the closing script tag
      $scriptEnd = strpos($html, '</script>', $tagEnd);
      if ($scriptEnd === false) {
        $pos = $tagEnd + 1;
        break;
      }
      
      // Extract script content between tags
      $scriptContent = trim(substr($html, $tagEnd + 1, $scriptEnd - $tagEnd - 1));

      if (strlen($scriptContent) == 0 && preg_match('/src\s*=\s*"(.*?)"/', $openingTag, $sub)) {
        if (preg_match('/\sintegrity\s*=\s*["\']([^"\']+)["\']/i', $openingTag, $intsub)) {
          $scripts[] = array('src', $sub[1], trim($intsub[1]));
        } else {
          $scripts[] = array('src', $sub[1]);
        }
      } else {
        if (preg_match('/document\.write.*?script.*?src\s*=\s*"(.*?)"/', $scriptContent, $sub)) {
          $scripts[] = array('src', $sub[1]);
        }
        $scripts[] = array('code', $scriptContent);
      }

      // Move position past the closing script tag
      $pos = $scriptEnd + 9; // length of '</script>'
    }
    // Add remaining HTML after last script tag
    $htmlout .= substr($html, $pos);

    return array($htmlout, $scripts);
  }
  
}
