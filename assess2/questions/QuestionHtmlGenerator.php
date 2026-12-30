<?php

namespace IMathAS\assess2\questions;

require_once __DIR__ . '/answerboxes/AnswerBoxParams.php';
require_once __DIR__ . '/answerboxes/AnswerBoxFactory.php';
require_once __DIR__ . '/models/Question.php';
require_once __DIR__ . '/CssScoper.php';
require_once __DIR__ . '/../../includes/questionsandbox.php';

use PDO;

use Rand;
use Sanitize;

use IMathAS\assess2\questions\answerboxes\AnswerBoxFactory;
use IMathAS\assess2\questions\answerboxes\AnswerBoxParams;
use IMathAS\assess2\questions\models\Question;
use IMathAS\assess2\questions\models\QuestionParams;
use IMathAS\assess2\questions\models\ShowAnswer;

/**
 * Class QuestionHtmlGenerator Generates questions and its components as HTML.
 *
 * Notes:
 *   - This is a refactor of displayq2.php.
 *   - Most code in here is being extracted as-is from displayq2.php,
 *     unless refactoring is simple or is necessary for OO-ness.
 */
class QuestionHtmlGenerator
{
    /**
     * Allowed variable names used by question writers in eval'd question code
     * that need to be packaged up and passed to other methods or objects.
     */
    const ALLOWED_QUESTION_WRITER_VARS = array(
        'ansprompt',
        'questionstem',
        'anstypes',
        'answeights',
        'answer',
        'answerboxsize',
        'answerformat',
        'answers',
        'answersize',
        'answertitle',
        'background',
        'displayformat',
        'domain',
        'grid',
        'helptext',
        'hidepreview',
        'matchlist',
        'noshuffle',
        'questions',
        'questiontitle',
        'reqdecimals',
        'reqsigfigs',
        'scoremethod',
        'showanswer',
        'showanswerstyle',
        'snaptogrid',
        'strflags',
        'variables',
        'readerlabel',
        'defaults'
    );

    // Answer types for which a question writer's $trylimit is honored.
    const TRYLIMIT_ANSTYPES = array('choices', 'multans', 'matching');

    // Variables that need to be packed up and passed to the answerbox generator.
    const VARS_FOR_ANSWERBOX_GENERATOR = array(
        'answeights',   // Overridden by question writer if exists.
    );

    /*
     * Local variables not checked for scripts when deciding whether to use the
     * question sandbox: system values, and student answers (a student typing
     * "<script>" shouldn't change how the question is shown).
     */
    const SANDBOX_SCAN_SKIP = array(
        'stuanswers' => 1,
        'stuanswersval' => 1,
        'autosaves' => 1,
        'stulastentry' => 1,
        'scorenonzero' => 1,
        'scoreiscorrect' => 1,
        'partattemptn' => 1,
        'quesData' => 1,
        'toevalqtxt' => 1,
        'toevalsoln' => 1,
        'qtextvars' => 1,
        'solnvars' => 1,
    );

    private $dbh;
    private $randWrapper;
    private $questionParams;

    private $errors = array();

    public function __construct(
        PDO $dbh,                       // Orig: $GLOBALS['DBH']
        Rand $randWrapper,              // Orig: $GLOBALS['RND']
        QuestionParams $questionParams
    )
    {
        $this->dbh = $dbh;
        $this->randWrapper = $randWrapper;
        $this->questionParams = $questionParams;
    }

    /**
     * Get all errors encountered during question HTML generation.
     *
     * @return array A simple array of error messages.
     */
    public function getErrors(): array
    {
        return $this->errors;
    }

    /**
     * Eval the question code (typically written by an instructor) and
     * generate all components for the question as HTML.
     *
     * Notes:
     * - Many locally scoped things are created in here during those evals.
     * - Some variable names must not be changed, as they are expected in
     *   question writer and eval'd code.
     *
     * TODO: Need to break this method up.
     *
     * @return Question An instance of Question with all components.
     */
    public function getQuestion(): Question
    {
        ob_start();

        $GLOBALS['inquestiondisplay'] = true;
        $GLOBALS['assessver'] = 2;

        $doShowAnswer = $this->questionParams->getShowAnswer();
        $doShowAnswerParts = $this->questionParams->getShowAnswerParts();
        $noDetailedSoln = $this->questionParams->getNoDetailedSoln();

        if (ShowAnswer::ALWAYS == $doShowAnswer) {
            $nosabutton = true;
        } else {
            $nosabutton = false;
        }

        // The following variables are expected by the question writer's code in interpret().
        $stuanswers = $this->questionParams->getAllQuestionAnswers();  // Contains ALL question answers.
        $stuanswersval = $this->questionParams->getAllQuestionAnswersAsNum();
        $autosaves = $this->questionParams->getAllQuestionAutosaves();
        $scorenonzero = $this->questionParams->getScoreNonZero();
        $scoreiscorrect = $this->questionParams->getScoreIsCorrect();
        $attemptn = $this->questionParams->getStudentAttemptNumber();
        $partattemptn = $this->questionParams->getStudentPartAttemptCount();
        $quesData = $this->questionParams->getQuestionData();
        $showHints = ($this->questionParams->getShowHints()&1)==1;
        $thisq = $this->questionParams->getQuestionNumber() + 1;
        $correctAnswerWrongFormat = $this->questionParams->getCorrectAnswerWrongFormat();
        $printFormat = $this->questionParams->getPrintFormat();
        $teacherInGb = $this->questionParams->getTeacherInGb();
        $showGbDetails = $this->questionParams->getShowGbDetails();
        $graphdispmode = $_SESSION['userprefs']['graphdisp'] ?? 1;
        if ($graphdispmode == 3) {
            $graphdispmode = 0; // use accessible alt
        }
        $drawentrymode = $_SESSION['userprefs']['drawentry'] ?? 1;

        if ($thisq != $this->questionParams->getDisplayQuestionNumber() + 1) {
            // adjust things so that $thisq is displayquestionnumber
            $dispqn = $this->questionParams->getDisplayQuestionNumber() + 1;
            $stuanswers = $this->reIndexArray($stuanswers, $thisq, $dispqn);
            $stuanswersval = $this->reIndexArray($stuanswersval, $thisq, $dispqn);
            $autosaves = $this->reIndexArray($autosaves, $thisq, $dispqn);
            $scorenonzero = $this->reIndexArray($scorenonzero, $thisq, $dispqn);
            $scoreiscorrect = $this->reIndexArray($scoreiscorrect, $thisq, $dispqn);
            $thisq = $dispqn;
        }

        $isbareprint = !empty($GLOBALS['isbareprint']); // lazy hack

        $thiscourseid = (isset($GLOBALS['cid']) && is_numeric($GLOBALS['cid'])) ?
            intval($GLOBALS['cid']) : 0;

        if ($printFormat) {
            $GLOBALS['capturechoiceslivepoll'] = true;
        }

        if ($quesData['qtype'] == "multipart" || $quesData['qtype'] == 'conditional') {
          // if multipart/condition only has one part, the stuanswers script will
          // un-array it
          if (isset($stuanswers[$thisq]) && !is_array($stuanswers[$thisq])) {
            $stuanswers[$thisq] = array($stuanswers[$thisq]);
            if (isset($stuanswersval[$thisq])) {
              $stuanswersval[$thisq] = array($stuanswersval[$thisq]);
            }
          }
        } else {
            // if $doShowAnswerParts is set for part 0, use it for global
            if (!empty($doShowAnswerParts[0])) {
                $doShowAnswer = true;
            }
            if (isset($stuanswers[$thisq]) && is_array($stuanswers[$thisq])) {
                // shouldn't be. Log and fix.
                $db_qsetid = $this->questionParams->getDbQuestionSetId();
                $logdata = "stuanswers is array in qid $db_qsetid: " . 
                    print_r($stuanswers[$thisq], true) . 
                    '; in script ' . $_SERVER['REQUEST_URI'] . 
                    ' user ' . $GLOBALS['userid'];
                $stm = $this->dbh->prepare("INSERT INTO imas_log (log,time) VALUES (?,?)");
                $stm->execute([$logdata, time()]);
                unset($stm);
                $stuanswers[$thisq] = $stuanswers[$thisq][0];
                if (isset($stuanswersval[$thisq]) && is_array($stuanswersval[$thisq])) {
                  $stuanswersval[$thisq] = $stuanswersval[$thisq][0];
                }
            }
        }

        $stulastentry = null;
        if (isset($stuanswers[$thisq])) {
            $stulastentry = $stuanswers[$thisq];
        }
        if (isset($autosaves[$thisq])) {
            if ($quesData['qtype'] == "multipart" || $quesData['qtype'] == 'conditional') {
                foreach ($autosaves[$thisq] as $iidx=>$kidx) {
                    $stulastentry[$iidx] = $kidx;
                }
            } else {
                if (isset($autosaves[$thisq][0])) {
                    $stulastentry = $autosaves[$thisq][0];
                } else {
                    $db_qsetid = $this->questionParams->getDbQuestionSetId();
                    $logdata = "autosave pn 0 unset for non-MP in $db_qsetid: " . 
                        print_r($autosaves[$thisq], true) . 
                        '; in script ' . $_SERVER['REQUEST_URI'] . 
                        ' user ' . $GLOBALS['userid'];
                    $stm = $this->dbh->prepare("INSERT INTO imas_log (log,time) VALUES (?,?)");
                    $stm->execute([$logdata, time()]);
                    unset($stm);
                }
            }
        }

        if ($quesData['qtype'] == "multipart") {
            // if multipart only has one part, need to re-array scoreiscorrect
            if (isset($scoreiscorrect[$thisq]) && !is_array($scoreiscorrect[$thisq])) {
                $scoreiscorrect[$thisq] = array($scoreiscorrect[$thisq]);
            }
            if (isset($scorenonzero[$thisq]) && !is_array($scorenonzero[$thisq])) {
                $scorenonzero[$thisq] = array($scorenonzero[$thisq]);
            }
        } else if ($quesData['qtype'] == "conditional" && is_array($scoreiscorrect[$thisq])) {
            $scoreiscorrect[$thisq] = $scoreiscorrect[$thisq][0];
            $scorenonzero[$thisq] = $scorenonzero[$thisq][0];
        }
        if ($attemptn == 0) {
          $GLOBALS['assess2-curq-iscorrect'] = -1;
        } else {
          if ($quesData['qtype'] != "multipart" && isset($partattemptn[0])) {
            $GLOBALS['assess2-curq-iscorrect'] = ($scoreiscorrect[$thisq] < 0 ? -1 : ($scoreiscorrect[$thisq]==1 ? 1 : 0));
          } else if ($quesData['qtype'] == "multipart") {
            $GLOBALS['assess2-curq-iscorrect'] = array();
            foreach ($partattemptn as $kidx=>$iidx) {
              if ($iidx==0 || !isset($scoreiscorrect[$thisq][$kidx])) {
                $GLOBALS['assess2-curq-iscorrect'][$kidx] = -1;
              } else {
                $GLOBALS['assess2-curq-iscorrect'][$kidx] = ($scoreiscorrect[$thisq][$kidx] < 0 ? -1 : ($scoreiscorrect[$thisq][$kidx]==1 ? 1 : 0));
              }
            }
          }
        }

        if ($quesData['hasimg'] > 0) {
            // We need to "unpack" this into locally scoped variables.
            foreach ($this->getImagesAsHtml() as $kidx => $iidx) {
                ${$kidx} = $iidx;
            }
        }

        // Use this question's RNG seed.
        $currentseed = $this->questionParams->getQuestionSeed();
        $this->randWrapper->srand($this->questionParams->getQuestionSeed());

        // Eval the question writer's question code.
        // In older questions, code is broken up into three parts.
        // In "modern" questions, the last two parts are empty.
        $GLOBALS['mqfillinparts'] = []; // set by setupmathquillfillin
        try {
          $db_qsetid = $this->questionParams->getDbQuestionSetId();
          $controlinterpcode = interpret('control', $quesData['qtype'], $quesData['control'], 1, [$db_qsetid]);
          if ($controlinterpcode !== 'error;') {
            eval($controlinterpcode);
          }
          unset($controlinterpcode);
          if (!empty($quesData['qcontrol'])) {
            eval(interpret('qcontrol', $quesData['qtype'], $quesData['qcontrol'], 1, [$db_qsetid]));
          }
          if (!empty($quesData['answer'])) {
            eval(interpret('answer', $quesData['qtype'], $quesData['answer'], 1, [$db_qsetid]));
          }
        } catch (\Throwable $t) {
          $errsource = basename($t->getFile());
          if (strpos($errsource, 'QuestionHtmlGenerator.php') !== false) {
            $errsource = _('Common Control');
          }
          $this->addError(
              _('Caught error while evaluating the code in this question: ')
              . $t->getMessage()
              . ' on line '
              . $t->getLine()
              . ' of '
              . $errsource
          );
          if (!empty($GLOBALS['CFG']['newrelic_log_question_errors']) && extension_loaded('newrelic')) {
            newrelic_add_custom_parameter('cur_qsid', $db_qsetid);
            newrelic_notice_error($t);
          }

        }

        $toevalqtxt = interpret('qtext', $quesData['qtype'], $quesData['qtext']);
        $qtextvars = array_merge($GLOBALS['interpretcurvars'], $GLOBALS['interpretcurarrvars']);

        if (!$teacherInGb) {
            $toevalqtxt = preg_replace('~(<p[^>]*>\[teachernote\].*?\[/teachernote\]</p>|\[teachernote\].*?\[/teachernote\])~ms','',$toevalqtxt);
        } else {
            $toevalqtxt = preg_replace_callback('~(<p[^>]*>\[teachernote\](.*?)\[/teachernote\]</p>|\[teachernote\](.*?)\[/teachernote\])~ms',
                function($matches) {
                    return '<div><input class=\\"dsbtn\\" type=\\"button\\" value=\\"'._('Show Instructor Note').'\\"/>' . 
                        '<div class=\\"hidden dsbox\\" id=\\"dsboxTN'.uniqid().'\\">' . 
                        (empty($matches[2]) ? $matches[3] : $matches[2]) . '</div></div>';
                },$toevalqtxt);
        }
        //                              1                 2                                 3            4
        if (preg_match_all('~\[if\s+\$?([\w_]*?)\s*(==|!=|>=|&gt;=|<=|&lt;=|>|&gt;|<|&lt;)\s*(\w+)\s*\]\s*(.*?)\[/if\]\n?~ms', $toevalqtxt, $QHG_all_matches, PREG_SET_ORDER)) {
            foreach ($QHG_all_matches as $QHG_match) {
                $keep = false;
                if (isset(${$QHG_match[1]})) {
                    if (in_array($QHG_match[1], $GLOBALS['disallowedvar'])) { continue; }
                    $val = ${$QHG_match[1]};

                    if (($QHG_match[2]=='==' && $val==$QHG_match[3]) ||
                        ($QHG_match[2]=='!=' && $val!=$QHG_match[3]) ||
                        (($QHG_match[2]=='>=' || $QHG_match[2]=='&gt;=') && $val>=$QHG_match[3]) ||
                        (($QHG_match[2]=='<=' || $QHG_match[2]=='&lt;=') && $val<=$QHG_match[3]) ||
                        (($QHG_match[2]=='>' || $QHG_match[2]=='&gt;') && $val>$QHG_match[3]) ||
                        (($QHG_match[2]=='<' || $QHG_match[2]=='&lt;') && $val<$QHG_match[3])
                    ) {
                        $keep = true;
                    }
                }
                if ($keep) {
                    $toevalqtxt = str_replace($QHG_match[0], $QHG_match[4], $toevalqtxt);
                } else {
                    $toevalqtxt = str_replace($QHG_match[0], '', $toevalqtxt);    
                }
            }
        }
        
        $toevalqtxt = str_replace('\\', '\\\\', $toevalqtxt);
        
        $toevalqtxt = str_replace(array('\\\\"', '\\\\$', '\\\\{', '\\\\}'),
            array('\\"', '\\$', '\\{', '\\}'), $toevalqtxt);

        $toevalsoln = interpret('qtext', $quesData['qtype'], $quesData['solution']);
        $solnvars = array_merge($GLOBALS['interpretcurvars'], $GLOBALS['interpretcurarrvars']);

        $toevalsoln = str_replace('\\', '\\\\', $toevalsoln);
        $toevalsoln = str_replace(array('\\\\"', '\\\\$', '\\\\{', '\\\\}'),
            array('\\"', '\\$', '\\{', '\\}'), $toevalsoln);
        $toevalsoln = preg_replace('/\$answerbox(\[.*?\])?/', '', $toevalsoln);
        
        // Reset the RNG to a known state after the question code has been eval'd.
        $this->randWrapper->srand($this->questionParams->getQuestionSeed() + 2);

        /*
         * Correct mistakes made by question writers.
         */

        if (isset($choices) && !isset($questions)) {
            $questions = $choices;
        }
        if (isset($variable) && !isset($variables)) {
            $variables = $variable;
        }

        /*
         * Massage some data.
         */

        if (isset($anstypes)) {
            // The question writer may have provided values as a comma delimited string.
            if (!is_array($anstypes)) {
                $anstypes = explode(",", $anstypes);
            }
            $anstypes = array_map('trim', $anstypes);
        }

        if ($quesData['qtype'] == 'conditional') {
            if (!isset($showanswer)) {
                $showanswer = _('Answers may vary');
            }
        }

        if ($printFormat) {
            if (isset($displayformat)) {
                if (is_array($displayformat)) {
                    foreach ($displayformat as $kidx => $iidx) {
                        if ($iidx == 'select' || preg_match('/\dcolumn/', $iidx)) {
                            unset($displayformat[$kidx]);
                        }
                    }
                } else if ($displayformat == 'select' || preg_match('/\dcolumn/', $displayformat)) {
                    unset($displayformat);
                }
            }
            unset($answersize);
        }

        /*
         * Apply defaults, if set
         */
        if (isset($defaults)) {
            foreach ($defaults as $kidx => $atIdx) {
                if (!in_array($kidx, self::ALLOWED_QUESTION_WRITER_VARS)) { continue; }
                if ($quesData['qtype'] == "multipart" && is_array($anstypes)) {
                    if (isset(${$kidx}) && !is_array(${$kidx})) { continue; } // scalar applies to all parts
                    for ($_pnidx=0; $_pnidx < count($anstypes); $_pnidx++) {
                        if (!isset(${$kidx}[$_pnidx])) {
                            ${$kidx}[$_pnidx] = $atIdx;
                        }
                    }
                } else if (!isset(${$kidx})) {
                    ${$kidx} = $atIdx;
                }
            }
        }

        /*
         * What this question's owner may do; see includes/questionsandbox.php.
         * Unless the owner's scripts may run on the page itself, question
         * writer HTML is sanitized. These variables are output as raw HTML by
         * answer boxes, show answer, and help text, outside the sanitized
         * question text. The answer box markup itself is system generated, and
         * needs its ids and handlers, so its question writer inputs are
         * sanitized instead.
         */
        $_ownerid = $quesData['ownerid'] ?? 0;
        $allowStyles = \qsandbox_owner_allowed('allow-question-style', true, $_ownerid);
        // an owner whose scripts may run on the page may use scripts,
        // whatever allow-question-script says
        $stripScripts = !\qsandbox_owner_allowed('allow-question-script-unsandboxed', false, $_ownerid);
        $allowScripts = !$stripScripts ||
            \qsandbox_owner_allowed('allow-question-script', true, $_ownerid);
        /*
         * If the owner may use scripts, but not on the page, a question that
         * uses scripts is not sanitized: it's shown in a sandboxed iframe
         * instead (see sandboxPlaceholder). The rest are still sanitized and
         * shown on the page. Detection only has to find scripts the writer
         * meant to run: anything it misses is removed by the sanitizer, not
         * run on the page. The question text isn't evaluated yet, so its
         * interpreted source is checked (which has any included question text,
         * and only the teacher notes and [if] blocks that will be shown),
         * along with the values the question code computed (which hold the
         * output of macros, like geogebra's). Print views can't use the frame,
         * nor can HTML that won't be on a page that runs imathasAssess.init
         * (noSandbox, like a question copied into a message).
         */
        $useSandbox = false;
        $skipSanitize = $isbareprint || $this->questionParams->getNoSanitize();
        if ($skipSanitize) {
            // caller isolates the output itself (e.g. printlayoutbare iframe or
            // printlayoutword inert parser/Weavon), so keep raw HTML (<svg>, <math>)
            $stripScripts = false;
        } else if ($stripScripts && $allowScripts && !$printFormat &&
            !$this->questionParams->getNoSandbox()
        ) {
            $useSandbox = $this->usesScripts([$toevalqtxt, $toevalsoln]) ||
                $this->usesScripts(array_diff_key(get_defined_vars(), self::SANDBOX_SCAN_SKIP));
            $stripScripts = !$useSandbox;
        }
        if ($stripScripts) {
            foreach (['ansprompt', 'questionstem', 'questions','questiontitle', 'answertitle', 'showanswer', 'helptext'] as $_htmlvar) {
                if (isset(${$_htmlvar})) {
                    ${$_htmlvar} = $this->sanitizeWriterHtml(${$_htmlvar});
                }
            }
            // $answers is displayed as HTML only by matching; for other types
            // (like drawing) it's answer data that must not be altered
            if (isset($answers)) {
                if ($quesData['qtype'] == 'matching') {
                    $answers = $this->sanitizeWriterHtml($answers);
                } else if (isset($anstypes) && is_array($answers)) {
                    foreach ($anstypes as $_pn => $_anstype) {
                        if ($_anstype == 'matching' && isset($answers[$_pn])) {
                            $answers[$_pn] = $this->sanitizeWriterHtml($answers[$_pn]);
                        }
                    }
                }
            }
        }

        /*
         * Package local variables for the answer box generator.
         */

        // These may have been defined by the question writer.
        $questionWriterVars = array();
        foreach (self::ALLOWED_QUESTION_WRITER_VARS as $optionKey) {
            if (!isset(${$optionKey})) {
                continue;
            }

            if ('answerformat' == $optionKey) {
                if (is_array($answerformat)) {
                    array_walk_recursive($answerformat, function(&$v, $k) {
                        $v = str_replace(' ', '', $v);
                    });
                } else {
                    $answerformat = str_replace(' ', '', $answerformat);
                }
            }
            $questionWriterVars[$optionKey] = ${$optionKey};
        }

        // These are also needed by the answer box generator.
        $varsForAnswerBoxGenerator = array();
        foreach (self::VARS_FOR_ANSWERBOX_GENERATOR as $vargenKey) {
            if (!isset(${$vargenKey})) {
                continue;
            }
            $varsForAnswerBoxGenerator[$vargenKey] = ${$vargenKey};
        }

        if (isset($GLOBALS['CFG']['hooks']['assess2/questions/question_html_generator'])) {
            require_once $GLOBALS['CFG']['hooks']['assess2/questions/question_html_generator'];
            if (isset($onBeforeAnswerBoxGenerator) && is_callable($onBeforeAnswerBoxGenerator)) {
                $onBeforeAnswerBoxGenerator();
            }
        }

        /*
         * Calculate answer weights and generate answer boxes.
         */

        // $answerbox must not be renamed, it is expected in eval'd code.
        $answerbox = $previewloc = null;
        $entryTips = $displayedAnswersForParts = $jsParams = [];

        if ($quesData['qtype'] == "multipart" || $quesData['qtype'] == 'conditional') {
            // $anstypes is question writer defined.
            if (empty($anstypes) || $anstypes[0]==='') {
              if ($GLOBALS['myrights'] > 10) {
                $this->addError('Error in question: missing $anstypes for multipart or conditional question');
              }
              $anstypes = array("number");
            }

            // Calculate answer weights.
            // $answeights - question writer defined
            if ($quesData['qtype'] == "multipart") {
                if (max(array_keys($anstypes)) != count($anstypes)-1) {
                    echo 'Error: $anstypes does not have consecutive indexes. This may cause scoring issues.';
                }
                if (isset($answeights)) {
        			if (!is_array($answeights)) {
        				$answeights = explode(",",$answeights);
                    }
                    if (count(array_filter(array_keys($answeights), 'is_int')) != count($answeights)) {
                        echo 'Error: All keys of $answeights should be numbers';
                        $answeights = array_fill_keys(array_keys($anstypes), 1);
                    }
                    if (count(array_filter($answeights, 'is_array')) > 0) {
                        echo 'Error: All elements of $answeights should be numbers, not arrays';
                        $answeights = array_fill_keys(array_keys($anstypes), 1);
                    }
                    $answeights = array_map('trim', $answeights);
                    if (count($answeights) != count($anstypes)) {
                        echo 'Error: length $answeights and $anstypes do not match';
                        $answeights = array_fill_keys(array_keys($anstypes), 1); 
                    }
                    $answeights = array_map(function($v) {
                        if (is_numeric($v)) { 
                            return $v;
                        } else {
                            $v = evalbasic($v);
                            return is_numeric($v) ? $v : 0;
                        }
                    }, $answeights);
                    ksort($answeights);
                    if (count(array_diff_key($anstypes, $answeights)) > 0) {
                        echo 'Error: length or keys of $answeights and $anstypes do not match';
                        // keys of $answeights don't match keys of $anstypes
                        $answeights = array_fill_keys(array_keys($anstypes), 1);
                    }
                    if (array_sum($answeights) == 0) {
                        $answeights = array_fill_keys(array_keys($anstypes), 1);
                    }
                } else {
                    if (count($anstypes)>1) {
                        $answeights = array_fill_keys(array_keys($anstypes), 1);
                    } else {
                        $answeights = array(1);
                    }
                }    
            }

            // Get the answers to all parts of this question.
            $lastAnswersAllParts = $stuanswers[$thisq] ?? [];
            if (isset($autosaves[$thisq])) {
              foreach ($autosaves[$thisq] as $iidx=>$kidx) {
                  $lastAnswersAllParts[$iidx] = $kidx;
              }
            }
            if (!is_array($lastAnswersAllParts)) {
              // multipart questions with one part get stored as single value;
              // turn back into an array
              $lastAnswersAllParts = array($lastAnswersAllParts);
            }


            /*
             *  For sequenial multipart, skip answerbox generation for parts
             *  that won't be shown.
             *
             */
            $skipAnswerboxGeneration = array();
            $seqGroupDone = array();
            if ($quesData['qtype'] == "multipart" ||
              ($quesData['qtype'] == "conditional" && isset($seqPartDone))
            ) {
              $_seqParts = preg_split('~(<p[^>]*>(<(span|em|strong)[^>]*>)*\s*///+\s*(<\/[^>]*>)*</p[^>]*>|<br\s*/?><br\s*/?>\s*(<(span|em|strong)[^>]*>)*\s*///+\s*(<\/[^>]*>)*\s*<br\s*/?><br\s*/?>)~', $toevalqtxt);
              if (count($_seqParts) > 1) {
                if ($quesData['qtype'] != "conditional") {
                  $seqPartDone = $this->questionParams->getSeqPartDone();
                }
 
                $_lastGroupDone = true;
                foreach ($_seqParts as $kidx=>$_seqPart) {
                  $_thisGroupDone = true;
                  preg_match_all('/(\$answerbox\[|\[AB)(\d+)\]/', $_seqPart, $iidx);

                  foreach ($iidx[2] as $_pnidx) {
                    if (!$_lastGroupDone) { // not ready for it - unset stuff
                      $skipAnswerboxGeneration[$_pnidx] = true;
                      $jsParams['hasseqnext'] = true;
                      $_thisGroupDone = false;
                    }
                    if ($seqPartDone !== true && empty($seqPartDone[$_pnidx]) && ($quesData['qtype'] == "conditional" || !empty($answeights[$_pnidx]))) {
                      $_thisGroupDone = false;
                      $jsParams['hasseqnext'] = true;
                    }
                  }
                  $seqGroupDone[$kidx] = $_thisGroupDone;
                  $_lastGroupDone = $_thisGroupDone;
                }
              }
            } else {
              unset($seqPartDone);
            }
            /*
			 * Original displayq2.php notes:
			 *
			 * $questionColor   // Orig: $qcol in displayq2.php
             *                     Question color (green, yellow, red)
			 * $answerBoxes     // Orig: $answerbox in displayq2.php
             *                     Contains answer boxes. (input fields)
             *                     Can be a string or an array of strings.
             *                     Non-multipart question = string
             *                     Multipart question = array of strings
			 * $entryTips[]     // Tooltips that appear under input fields.
			 * $displayedAnswersForParts[]
             *                  // Orig: $shanspt in displayq2.php
             *                     "show answer part"; the displayed answer for
             *                     each question part (not the scored answer)
			 * $previewloc[]
             *                  // Orig: $previewloc in displayq2.php
             *                     Sets if the preview is displayed after the
			 *                     question (default) or in a location defined
			 *                     by the question writer.
			 */

            // Generate answer boxes. (multipart question)
            foreach ($anstypes as $atIdx => $anstype) {
                if (!empty($skipAnswerboxGeneration[$atIdx])) {
                  $answerbox[$atIdx] = "";
                  $previewloc[$atIdx] = "";
                  continue;
                }
                $questionColor = ($quesData['qtype'] == "multipart")
                    ? $this->getAnswerColorFromRawScore(
                        $this->questionParams->getLastRawScores(), $atIdx, $answeights[$atIdx])
                    : '';

                if (isset($requestclearla)) {
                  $lastAnswersAllParts[$atIdx] = '';
                  $questionColor = '';
                }
                $answerBoxParams = new AnswerBoxParams();
                $answerBoxParams
                    ->setQuestionWriterVars($questionWriterVars)
                    ->setVarsForAnswerBoxGenerator($varsForAnswerBoxGenerator)
                    ->setAnswerType($anstype)
                    ->setQuestionNumber($this->questionParams->getDisplayQuestionNumber())
                    ->setIsMultiPartQuestion($this->isMultipart())
                    ->setIsConditional($quesData['qtype'] == "conditional")
                    ->setQuestionPartNumber($atIdx)
                    ->setQuestionPartCount(count($anstypes))
                    ->setAssessmentId($this->questionParams->getAssessmentId())
                    ->setStudentLastAnswers($lastAnswersAllParts[$atIdx] ?? '')
                    ->setColorboxKeyword($questionColor)
                    ->setShowGbDetails($showGbDetails)
                    ->setCorrectAnswerWrongFormat($correctAnswerWrongFormat[$atIdx] ?? false);

                try {
                  $answerBoxGenerator = AnswerBoxFactory::getAnswerBoxGenerator($answerBoxParams);
                  $answerBoxGenerator->generate();
                } catch (\Throwable $t) {
                  $this->addError(
                       _('Caught error while generating this question: ')
                       . $t->getMessage());
                  continue;
                }

                $answerbox[$atIdx] = $answerBoxGenerator->getAnswerBox();
                $answerbox[$atIdx] .= '<span class="afterquestion"></span>';
                $entryTips[$atIdx] = $answerBoxGenerator->getEntryTip();
                $qnRef = ($this->questionParams->getDisplayQuestionNumber()+1)*1000 + $atIdx;
                $jsParams[$qnRef] = $answerBoxGenerator->getJsParams();
                $jsParams[$qnRef]['qtype'] = $anstype;
                if ($stripScripts) {
                    $entryTips[$atIdx] = $this->sanitizeWriterHtml($entryTips[$atIdx]);
                    $jsParams[$qnRef] = $this->sanitizeTips($jsParams[$qnRef]);
                }
                if (!empty($disablePartsWhenCorrect[$atIdx]) || (!empty($disablePartsWhenCorrect) && !is_array($disablePartsWhenCorrect))) {
                    $jsParams[$qnRef]['disableoncorrect'] = 1;
                }
                $displayedAnswersForParts[$atIdx] = $answerBoxGenerator->getCorrectAnswerForPart();
                $previewloc[$atIdx] = $answerBoxGenerator->getPreviewLocation();

                if ($printFormat) {
                    $answerbox[$atIdx] = preg_replace('/<ul class="?nomark"?>(.*?)<\/ul>/s', '<ol style="list-style-type:upper-alpha">$1</ol>', $answerbox[$atIdx]);
                    $answerbox[$atIdx] = preg_replace('/<ol class="?lalpha"?/','<ol style="list-style-type:lower-alpha"', $answerbox[$atIdx]);
                    
                    if ($anstype === 'choices') {
                        $qanskey = array_search($jsParams[$qnRef]['livepoll_ans'], $jsParams[$qnRef]['livepoll_randkeys']);
                        $displayedAnswersForParts[$atIdx] = chr(65+$qanskey) . ': ' . $displayedAnswersForParts[$atIdx];    
                    }
                }
                // enact hidetips if set
                if (!empty($hidetips) && (!is_array($hidetips) || !empty($hidetips[$atIdx]))) {
                  unset($jsParams[$qnRef]['tip']);
                  unset($jsParams[$qnRef]['longtip']);
                }
            }
            $scoremethodwhole = '';
            if (isset($scoremethod)) {
                if (!is_array($scoremethod)) {
                    $scoremethodwhole = $scoremethod;
                } else if (!empty($scoremethod['whole'])) {
                    $scoremethodwhole = $scoremethod['whole'];
                }
            }
            if (($scoremethodwhole == 'acct' || 
                $scoremethodwhole == 'singlescore' ||
                $scoremethodwhole == 'allornothing'
              ) ||
              $quesData['qtype'] == 'conditional' && count($anstypes)>1
            ) {
              $jsParams['submitall'] = 1;
            }
        } else {

            if (!empty($GLOBALS['isquestionauthor'])) {
                if (isset($anstypes)) {
                    $this->addError('It looks like you have defined $anstypes; did you mean for this question to be Multipart?');
                    unset($anstypes);
                } else if (strpos($toevalqtxt, '$answerbox[') !== false) {
                    $this->addError('It looks like you have an $answerbox with part index; did you mean for this question to be Multipart?');
                }
            }
            // Generate answer boxes. (non-multipart question)
            $questionColor = $this->getAnswerColorFromRawScore(
                $this->questionParams->getLastRawScores(), 0, 1);

            $lastAnswer = $stuanswers[$thisq] ?? '';
            if (isset($autosaves[$thisq][0])) {
              $lastAnswer = $autosaves[$thisq][0];
            }

            if (is_array($lastAnswer)) { // happens with autosaves
              //  appears to be resolved before getting here now
              //  $lastAnswer = $lastAnswer[0];
            }

            if (isset($requestclearla)) {
              $lastAnswer = '';
              $questionColor = '';
            }

            $answerBoxParams = new AnswerBoxParams();
            $answerBoxParams
                ->setQuestionWriterVars($questionWriterVars)
                ->setVarsForAnswerBoxGenerator($varsForAnswerBoxGenerator)
                ->setAnswerType($quesData['qtype'])
                ->setQuestionNumber($this->questionParams->getDisplayQuestionNumber())
                ->setAssessmentId($this->questionParams->getAssessmentId())
                ->setIsMultiPartQuestion(false)
                ->setIsConditional(false)
                ->setStudentLastAnswers($lastAnswer)
                ->setColorboxKeyword($questionColor)
                ->setShowGbDetails($showGbDetails)
                ->setCorrectAnswerWrongFormat($correctAnswerWrongFormat[0] ?? false);

            try {
                $answerBoxGenerator = AnswerBoxFactory::getAnswerBoxGenerator($answerBoxParams);
                $answerBoxGenerator->generate();

                $answerbox = $answerBoxGenerator->getAnswerBox();
                $entryTips[0] = $answerBoxGenerator->getEntryTip();
                $qnRef = $this->questionParams->getDisplayQuestionNumber();
                $jsParams[$qnRef] = $answerBoxGenerator->getJsParams();
                $jsParams[$qnRef]['qtype'] = $quesData['qtype'];
                if ($stripScripts) {
                    $entryTips[0] = $this->sanitizeWriterHtml($entryTips[0]);
                    $jsParams[$qnRef] = $this->sanitizeTips($jsParams[$qnRef]);
                }
                $displayedAnswersForParts[0] = $answerBoxGenerator->getCorrectAnswerForPart();
                $previewloc = $answerBoxGenerator->getPreviewLocation();
            } catch (\Throwable $t) {
                $this->addError(
                    _('Caught error while generating this question: ')
                    . $t->getMessage());
                $answerbox = '';
            }

            if ($printFormat) {
                $answerbox = preg_replace('/<ul class="?nomark"?>(.*?)<\/ul>/s', '<ol style="list-style-type:upper-alpha">$1</ol>', $answerbox);
                $answerbox = preg_replace('/<ol class="?lalpha"?/','<ol style="list-style-type:lower-alpha"', $answerbox);

                if ($quesData['qtype'] == 'choices') {
                    $qanskey = array_search($jsParams[$qnRef]['livepoll_ans'], $jsParams[$qnRef]['livepoll_randkeys']);
                    $displayedAnswersForParts[0] = chr(65+$qanskey) . ': ' . $displayedAnswersForParts[0];
                }
            }

            // enact hidetips if set
            if (!empty($hidetips)) {
              unset($jsParams[$qnRef]['tip']);
              unset($jsParams[$qnRef]['longtip']);
            }
        }



        /*
         * Get hint HTML.
         */

        if (isset($hints) && is_array($hints) && count($hints) > 0 && $showHints) {
            // Eval'd question writer code expects this to be "$hintloc".
            if (isset($hintlabel) && is_array($hintlabel)) {
                echo '$hintlabel should be a single string';
                $hintlabel = '';
            }
            $hintloc = $this->getHintText($hints, $hintlabel ?? '', $thisq, $scoreiscorrect);
        }

        /*
         * Move the preview location based on $previewloc.
         *
         * The default position for the Preview button is immediately after
         * the answer box. If the question writer has defined a different
         * location for it, this moves it there.
         */

        $answerbox = $this->adjustPreviewLocation($answerbox, $toevalqtxt, $previewloc);

        // replace $showanswerloc[n] with [SABn] for later processing after eval
        $toevalqtxt = preg_replace('/\$showanswerloc\[(.*?)\]/','[SAB$1]', $toevalqtxt);
        // same with single $showanswerloc
        $toevalqtxt = str_replace('$showanswerloc', '[SAB]', $toevalqtxt);

        // incorporate $showanswer.  Really this should be done prior to the last line,
        // and remove the redundant logic from that function, but I don't want to refactor 
        // that much right now
        if (!empty($showanswer)) {
            if (!is_array($showanswer)) {
                $displayedAnswersForParts = [0 => $showanswer];
            } else {
                foreach ($showanswer as $iidx => $atIdx) {
                    $displayedAnswersForParts[$iidx] = $atIdx;
                }
            }
        }

        /*
         * When sanitizing, $answerbox and $previewloc in the question text
         * become placeholders, filled in after sanitizing: their markup is
         * system generated, with ids and handlers the sanitizer would strip.
         */
        if ($stripScripts) {
            $_sysAnswerbox = $answerbox ?? null;
            $_sysPreviewloc = $previewloc ?? null;
            if (isset($answerbox)) {
                $answerbox = $this->placeholdersFor($answerbox, 'AB');
            }
            if (isset($previewloc)) {
                $previewloc = $this->placeholdersFor($previewloc, 'PREVIEWLOC');
            }
        }

        /*
         * Eval the question code.
         *
         * Answer boxes are also added here, if $answerbox is defined in the
         * eval'd question code.
         *
         * Question content (raw HTML) is stored in: $evaledqtext
         */
        $GLOBALS['qgenbreak1'] = __LINE__;
        try {
          $prep = \genVarInit($qtextvars);
          $evalcode = $prep . "\$evaledqtext = \"$toevalqtxt\";";
          if (($evalerr = \validateInterpretedCode($evalcode)) !== '') {
              throw new \RuntimeException($evalerr);
          }
          eval($evalcode); // This creates $evaledqtext.

        /*
         * Eval the solution code.
         *
         * Solution content (raw HTML) is stored in: $evaledsoln
         */
         $GLOBALS['qgenbreak2'] = __LINE__;
         $prep = \genVarInit($solnvars);
         $evalcode = $prep . "\$evaledsoln = \"$toevalsoln\";";
         if (($evalerr = \validateInterpretedCode($evalcode)) !== '') {
             throw new \RuntimeException($evalerr);
         }
         eval($evalcode); // This creates $evaledsoln.

       } catch (\Throwable $t) {
          $this->addError(
              _('Caught error while evaluating the text in this question: ')
              . $t->getMessage());
          $evaledqtext = '';
          $evaledsoln = '';
        }

        // fix php 8.3 breaking change: \{$a} doesn't consume \ starting in 8.3, so let's eat it
        $evaledqtext = str_replace(['\\{','\\}'], ['{','}'], $evaledqtext);
        $evaledsoln = str_replace(['\\{','\\}'], ['{','}'], $evaledsoln);

        // sanitize if not allowed
        if ($stripScripts) {
            // style blocks, if allowed, are kept, scoped to the question
            if (!empty($GLOBALS['inQuestionTesting'])) {
                // in testing, check for invalid HTML and show error warning
                $qtextBadMarkup = false;
                $solnBadMarkup = false;
                $evaledqtext = $this->sanitizeWriterText($evaledqtext, $thisq, $allowStyles, $qtextBadMarkup);
                $evaledsoln = $this->sanitizeWriterText($evaledsoln, $thisq, $allowStyles, $solnBadMarkup);
                if ($qtextBadMarkup) {
                    $this->addError(_('Invalid HTML markup detected in Question Text (for example, text or an answerbox directly inside a list or table outside of <li> or <td>).'));
                }
                if ($solnBadMarkup) {
                    $this->addError(_('Invalid HTML markup detected in Detailed Solution (for example, text directly inside a list or table outside of <li> or <td>).'));
                }
            } else {
                $evaledqtext = $this->sanitizeWriterText($evaledqtext, $thisq, $allowStyles);
                $evaledsoln = $this->sanitizeWriterText($evaledsoln, $thisq, $allowStyles);
            }

            // restore the system markup; [AB#] is filled in below
            if (isset($_sysAnswerbox)) {
                $answerbox = $_sysAnswerbox;
            }
            if (isset($_sysPreviewloc)) {
                $previewloc = $_sysPreviewloc;
            }
            if (isset($previewloc) && strpos($evaledqtext, '[PREVIEWLOC') !== false) {
                $evaledqtext = $this->fillPlaceholders($evaledqtext, $previewloc, 'PREVIEWLOC');
            }
        } else {
            // scope CSS, or remove it if not allowed
            $evaledqtext = $this->scopeStyleBlocks($evaledqtext, $thisq, $allowStyles, !$useSandbox, $skipSanitize);
            $evaledsoln = $this->scopeStyleBlocks($evaledsoln, $thisq, $allowStyles, !$useSandbox, $skipSanitize);
        }

        /*
         * Handle [SAB#-#] notation
         */ 
        $usingSABrange = false;
        preg_match_all('/\[SAB(\d+)-(\d+)\]/', $evaledqtext, $matches, PREG_SET_ORDER);
        if (!empty($matches)) {
            $usingSABrange = true;
            foreach ($matches as $atIdx) {
                $_thisIsReady = true;
                for ($iidx=$atIdx[1];$iidx<=$atIdx[2];$iidx++) {
                    if (empty($doShowAnswerParts[$iidx]) && !$doShowAnswer) {
                        $_thisIsReady = false;
                        $doShowDetailedSoln = false;
                        for ($siidx=$atIdx[1]; $siidx < $atIdx[2]; $siidx++) {
                            $doShowAnswerParts[$siidx] = false;
                        }
                        break;
                    } else if ($iidx < $atIdx[2]) {
                        $doShowAnswerParts[$iidx] = false;
                    }
                }
                $doShowAnswerParts[$atIdx[2]] = $_thisIsReady;
                $evaledqtext = str_replace($atIdx[0], '[SAB'.$atIdx[2].']', $evaledqtext);
            }
        }

        /*
         * Possibly adjust the showanswer if it doesn't look right
         */
        $doShowDetailedSoln = false;
        if (isset($showanswer) && is_array($showanswer) && is_array($answerbox) && count($showanswer) < count($answerbox) && !$usingSABrange) {
            $showansboxloccnt = substr_count($evaledqtext,'$showanswerloc') + substr_count($evaledqtext,'[SAB');
            if ($showansboxloccnt > 0 && count($answerbox) > $showansboxloccnt && count($showanswer) == $showansboxloccnt) {
                // not enough showanswerloc boxes for all the parts.  
                /*
                  This approach combined to a single showanswer
                $questionWriterVars['showanswer'] = implode('<br>', $showanswer);
                $toevalqtxt = preg_replace('/(\$showanswerloc\[.*?\]|\[SAB.*?\])(\s*<br\/><br\/>)?/','', $toevalqtxt);
                */
                // this approach will only show the manually placed boxes, and only show them after all 
                // preceedingly-indexed parts have been cleared for answer showing.
                ksort($showanswer);
                $_lastPartUsed = -1;
                $_thisIsReady = true;
                $doShowDetailedSoln = true;
                foreach ($showanswer as $kidx=>$atIdx) {
                    $_thisIsReady = true;
                    for ($iidx=$_lastPartUsed+1; $iidx <= $kidx; $iidx++) {
                        if (empty($doShowAnswerParts[$iidx]) && !$doShowAnswer) {
                            $_thisIsReady = false;
                            $doShowDetailedSoln = false;
                            for ($siidx=$iidx; $siidx < $kidx; $siidx++) {
                                $doShowAnswerParts[$siidx] = false;
                            }
                            break;
                        } else if ($iidx < $kidx) {
                            $doShowAnswerParts[$iidx] = false;
                        }
                    }
                    $doShowAnswerParts[$kidx] = $_thisIsReady;
                    $_lastPartUsed = $kidx;
                }
                $doShowAnswer = false; // disable automatic display of answers
            }
        }

        /*
         * Get the "Show Answer" button location.
         */

        // the displayed answers come from $showanswer or the answer boxes,
        // which build them from question writer values like $answer
        if ($stripScripts && isset($displayedAnswersForParts)) {
            $displayedAnswersForParts = $this->sanitizeWriterHtml($displayedAnswersForParts);
        }

        // This variable must be named $showanswerloc, as it may be used by
        // the question writer.
        $showanswerloc = $this->getShowAnswerLocation($doShowAnswer, $doShowAnswerParts,
          $answerbox, $entryTips, $displayedAnswersForParts, $questionWriterVars,
          $anstypes ?? $quesData['qtype']);

        /*
         * Special answer box stuff.
         *
         * Replace [AB and/or [SAB, which has been placed into $evaledqtext
         * after being eval'd.
         */

        if (strpos($evaledqtext, '[AB') !== false) {
            if (is_array($answerbox)) {
                foreach ($answerbox as $iidx => $abox) {
                    if (strpos($evaledqtext, '[AB' . $iidx . ']') !== false) {
                        $evaledqtext = str_replace('[AB' . $iidx . ']', $abox, $evaledqtext);
                        $toevalqtxt .= '$answerbox[' . $iidx . ']';  //to prevent autoadd
                    }
                }
            } else {
                $evaledqtext = str_replace('[AB]', $answerbox, $evaledqtext);
                $toevalqtxt .= '$answerbox';
            }
        }

        if (strpos($evaledqtext, '[SAB') !== false) {

            if (!isset($showanswerloc)) { // $showanswerloc may be defined by the question writer.
                $evaledqtext = preg_replace('/\[SAB\d*\]/', '', $evaledqtext);
            } else if (is_array($showanswerloc)) {
                foreach ($showanswerloc as $iidx => $saloc) {
                    if (strpos($evaledqtext, '[SAB' . $iidx . ']') !== false) {
                        $evaledqtext = str_replace('[SAB' . $iidx . ']', $saloc, $evaledqtext);
                        $toevalqtxt .= '$showanswerloc[' . $iidx . ']';  //to prevent autoadd
                    }
                }
            } else {
                $evaledqtext = str_replace('[SAB]', $showanswerloc, $evaledqtext);
                $toevalqtxt .= '$showanswerloc';
            }
        }

        if (strpos($evaledsoln, '[SAB') !== false) {
            if (is_array($showanswerloc)) {
                foreach ($displayedAnswersForParts as $iidx => $sa) {
                    if (strpos($evaledsoln, '[SAB' . $iidx . ']') !== false) {
                        $evaledsoln = str_replace('[SAB' . $iidx . ']', $sa, $evaledsoln);
                    }
                }
            } else {
                $evaledsoln = str_replace('[SAB]', $displayedAnswersForParts[0], $evaledsoln);
            }
        }
        $detailedSolutionContent = $this->getDetailedSolutionContent($evaledsoln);

        /*
         *  Handle sequenial multipart, now that all answerboxes have been inserted
         *
         *  TODO: look earlier as well, and prevent answerbox generation in obvious
         *  cases where $answerbox or [AB#] is already in the question text
         */
        if (isset($seqPartDone)) {
          $seqParts = preg_split('~(<p[^>]*>(<(span|em|strong)[^>]*>)*\s*///+\s*(<\/[^>]*>)*</p[^>]*>|<br\s*/?><br\s*/?>\s*(<(span|em|strong)[^>]*>)*\s*///+\s*(<\/[^>]*>)*\s*<br\s*/?><br\s*/?>)~', $evaledqtext);
          if (count($seqParts) > 1) {
            $newqtext = '';
            $lastGroupDone = true;
            foreach ($seqParts as $k=>$seqPart) {
              $thisGroupDone = !empty($seqGroupDone[$k]);
              preg_match_all('/<(input|select|textarea)[^>]*name="?qn(\d+)/', $seqPart, $matches);
              foreach ($matches[2] as $qnrefnum) {
                $pn = $qnrefnum % 1000;
                if (!$lastGroupDone) { // not ready for it - unset stuff
                  unset($jsParams[$qnrefnum]);
                  unset($answerbox[$pn]);
                  if (is_array($showanswerloc)) {
                    unset($showanswerloc[$pn]);
                  }
                  $jsParams['hasseqnext'] = true;
                  $thisGroupDone = false;
                }
                if ($seqPartDone !== true && empty($seqPartDone[$pn]) && !empty($answeights[$pn])) {
                  $thisGroupDone = false;
                }
              }
              if ($lastGroupDone) { // add html to output
                $newqtext .= '<div tabindex="-1" class="seqsepwrap"><div class="seqscoreresult" hidden></div>';
                $newqtext .= '<p class="seqsep" role="heading">';
                $newqtext .= sprintf(_('Part %d of %d'), $k+1, count($seqParts));
                $newqtext .= '</p><div>' . $seqPart . '</div></div>';
              }
              $lastGroupDone = $thisGroupDone;
            }
            $evaledqtext = $newqtext;
          }
        }

        /*
         * For conditional question types, the entire question or answer box
         * block needs to be surrounded with a colored border when scored.
         *
         * Answer box generation still needs to happen, but we don't change
         * the color of those answer boxes. We do this instead.
         */

        if ($quesData['qtype'] == 'conditional') {
            $questionColor = $this->getAnswerColorFromRawScore(
                $this->questionParams->getLastRawScores(), 0, 1);
            if ($questionColor != '') {
                $evaledqtext = sprintf('<div class="%s">%s<br/></div>',
                        $questionColor, $evaledqtext);
            }
        }

        $evaledqtext = "<div class=\"question qscope$thisq\" role=region aria-label=\"" . _('Question') . ' ' 
            . ($this->questionParams->getDisplayQuestionNumber()+1) . "\">\n"
            . filter($evaledqtext);


        /*
         * Disable answer box inputs
         */

        if (strpos($toevalqtxt, '$answerbox') === false) {
            if (is_array($answerbox)) {
                foreach ($answerbox as $iidx => $abox) {
                    // These were previously echo statements.
                    $evaledqtext .= filter("<div class=\"toppad\">$abox</div>\n");
                    $evaledqtext .= "<div class=spacer>&nbsp;</div>\n";
                }
            } else {  //one question only
                // This was previously an echo statement.
                $evaledqtext .= filter("<div class=\"toppad\">$answerbox</div>\n");
            }
        }

        /*
         * For now, tack on the Show Answer buttons to the question code.
         * Later, we may handle these separately on the front-end
         */

        $sadiv = '';
        if (!is_array($showanswerloc) && $doShowAnswer &&
          strpos($toevalqtxt,'$showanswerloc')===false
        ) {
          $sadiv .= '<div>'.$showanswerloc.'</div>';
        } else if (is_array($showanswerloc)) {
          foreach ($showanswerloc as $iidx => $saloc) {
            // show part solution if $doShowAnswerParts for that part is enabled,
            // or if $doShowAnswer is set and $doShowAnswerParts isn't explicitly disabled
            if ((($doShowAnswer && (!isset($doShowAnswerParts[$iidx]) || $doShowAnswerParts[$iidx])) || 
                (is_array($doShowAnswerParts) && !empty($doShowAnswerParts[$iidx]))
              ) &&
              strpos($toevalqtxt,'$showanswerloc['.$iidx.']')===false
            ) {
              $sadiv .= '<div>'.$saloc.'</div>';
            } 
          }
        }
        // display detailed solution, if allowed and set
        if (!$noDetailedSoln && ($doShowAnswer || $doShowDetailedSoln) && ($quesData['solutionopts']&4)==4 && $quesData['solution'] != '') {
          if (($quesData['solutionopts']&1)==0) {
            $evaledsoln = "<div class=\"qscope$thisq\">".'<i>'._('This solution is for a similar problem, not your specific version').'</i><br/>'.$evaledsoln.'</div>';
          }
          if ($nosabutton) {
            $sadiv .= filter("<div class=\"qscope$thisq\"><p>" . _('Detailed Solution').'</p>'. $evaledsoln .'</div>');
          } else {
            $qnidx = $this->questionParams->getDisplayQuestionNumber();
            $sadiv .= "<div><input class=\"dsbtn\" type=button value=\""._('Show Detailed Solution')."\" />";
            $sadiv .= filter(" <div class=\"hidden dsbox qscope$thisq\" id=\"dsbox$qnidx\">$evaledsoln </div></div>\n");
          }
        }
        if ($sadiv !== '') {
          $evaledqtext .= '<div class="autoshowans">'.$sadiv.'</div>';
        }


        /*
         * Add help text / hints.
         */

        if (isset($helptext) && $showHints) {
            // This was previously an echo statement.
            $evaledqtext .= '<div><p class="tips">' . filter($helptext) . '</p></div>';
        }

        // This closes the div around the question text, before displaying
        // possible points and the current attempt number.
        $evaledqtext .= "\n</div>\n";

        /*
         * External references. (videos, etc)
         */

        $externalReferences = $this->getExternalReferences();

        // question writer per-part try limits
        $partTryLimits = self::normalizeTryLimit($trylimit ?? null,
            $quesData['qtype'], $anstypes ?? null);

        /*
		 * All done!
		 */

        $errors = ob_get_clean();
        if ($errors != '') {
          $this->addError($errors);
        }

        // system scripts, added after any sanitizing; in the sandbox they go
        // to the frame with the rest of the question
        $evaledqtext = $this->addPlot3dScripts($evaledqtext);

        if ($useSandbox) {
            // the page gets a placeholder; the question itself runs in the frame
            $evaledqtext = $this->sandboxPlaceholder($evaledqtext, $jsParams);
            // the page's copy of the params: only the frame shows the tips.
            // The livepoll choices are shown on the page (livepoll results)
            foreach ($jsParams as $kidx => $iidx) {
                if (is_array($iidx)) {
                    $jsParams[$kidx] = $this->sanitizeTips($iidx);
                    if (isset($iidx['livepoll_choices'])) {
                        $jsParams[$kidx]['livepoll_choices'] = $this->sanitizeWriterHtml($iidx['livepoll_choices']);
                    }
                }
            }
            // the choices captured for the gradebook's tries and autosaves
            // (AssessRecord::getPreviousTries) are shown on the page. Go by
            // the part refs, not $jsParams, which drops hidden sequential parts
            if (!empty($GLOBALS['choicesdata'])) {
                $qnBase = $this->questionParams->getDisplayQuestionNumber();
                foreach ($GLOBALS['choicesdata'] as $ref => $choices) {
                    if ($ref == $qnBase || intdiv((int) $ref, 1000) == $qnBase + 1) {
                        $GLOBALS['choicesdata'][$ref] = $this->sanitizeWriterHtml($choices);
                    }
                }
            }
            // these are also shown outside the question, on the page
            // (gradebook, showsoln), so they're sanitized
            $evaledsoln = $this->sanitizeWriterText($evaledsoln, $thisq, $allowStyles);
            $detailedSolutionContent = $this->getDetailedSolutionContent($evaledsoln);
            if (isset($displayedAnswersForParts)) {
                $displayedAnswersForParts = $this->sanitizeWriterHtml($displayedAnswersForParts);
            }
        }

        $question = new Question(
            $evaledqtext,
            $jsParams,
            ($quesData['qtype'] == "multipart" && isset($answeights)) ? $answeights : array(1),
            $evaledsoln,
            $detailedSolutionContent,
            $displayedAnswersForParts,
            $externalReferences
        );

        $question->setQuestionLastMod($quesData['lastmoddate']);
        $question->setPartTryLimits($partTryLimits);

        if (isset($onGetQuestion) && is_callable($onGetQuestion)) {
            $onGetQuestion();
        }

        return $question;
    }

    /**
     * Normalize a question writer's $trylimit into per-part try limits.
     * Only honored for choices, multans, and matching parts. A scalar
     * (or a non-array in a multipart question) applies to all eligible
     * parts. Not honored in conditional questions.
     *
     * @param mixed  $trylimit  The question writer's $trylimit, or null
     * @param string $qtype     The question type
     * @param mixed  $anstypes  The question writer's $anstypes (multipart)
     * @return array  part number => try limit (int >= 1), only for parts
     *                with a valid limit; empty if none.
     */
    public static function normalizeTryLimit($trylimit, string $qtype, $anstypes): array
    {
        if ($trylimit === null || $trylimit === '') {
            return array();
        }
        if (is_string($trylimit) && strpos($trylimit, ',') !== false) {
            $trylimit = explode(',', $trylimit);
        }
        $out = array();
        if ($qtype === 'multipart') {
            if (!is_array($anstypes)) {
                return array();
            }
            if (!is_array($trylimit)) {
                $trylimit = array_fill_keys(array_keys($anstypes), $trylimit);
            }
            foreach ($trylimit as $pn => $v) {
                if (!is_int($pn) || !isset($anstypes[$pn]) ||
                    !in_array($anstypes[$pn], self::TRYLIMIT_ANSTYPES, true)
                ) {
                    continue;
                }
                if (is_string($v)) {
                    $v = trim($v);
                }
                if (!is_numeric($v) || intval($v) < 1) {
                    continue;
                }
                $out[$pn] = intval($v);
            }
            ksort($out);
        } else if (in_array($qtype, self::TRYLIMIT_ANSTYPES, true)) {
            $v = is_array($trylimit) ? ($trylimit[0] ?? null) : $trylimit;
            if (is_string($v)) {
                $v = trim($v);
            }
            if (is_numeric($v) && intval($v) >= 1) {
                $out[0] = intval($v);
            }
        }
        return $out;
    }

    /**
     * Determine if this question is a multi-part question.
     *
     * @return bool True if this is a multi-part question. False if not.
     */
    private function isMultipart(): bool
    {
        $qdata = $this->questionParams->getQuestionData();

        return 'multipart' == $qdata['qtype'] || 'conditional' == $qdata['qtype'];
    }

    /**
     * Get all question images as full HTML strings. (<img/> tags)
     *
     * Note: Original variable names (value of $imageName in this method) must
     *       be available during question code eval.
     *
     * @return array A hashmap of complete, raw HTML strings containing images.
     */
    private function getImagesAsHtml(): array
    {
        $qdata = $this->questionParams->getQuestionData();
        if (isset($qdata['qimages']) && is_array($qdata['qimages'])) {
            $rows = array();
            foreach ($qdata['qimages'] as $img) {
                $rows[] = array($img['var'], $img['filename'], $img['alttext']);
            }
        } else {
            $stm = $this->dbh->prepare("SELECT
                var, filename, alttext FROM imas_qimages WHERE qsetid = :qsetid");
            $stm->execute(array(':qsetid' => $this->questionParams->getDbQuestionSetId()));
            $rows = $stm->fetchAll(PDO::FETCH_NUM);
        }

        $imagesAsHtml = array();
        if (!empty($GLOBALS['CFG']['GEN']['AWSforcoursefiles'])) {
            if (isset($GLOBALS['CFG']['S3']['altendpoint'])) {
                $endpoint = 'https://'.$GLOBALS['CFG']['S3']['altendpoint'];
            } else {
                $endpoint = 'https://'.$GLOBALS['AWSbucket'].'.s3';
                if (isset($GLOBALS['CFG']['S3']['region'])) {
                    $endpoint .= '.' . $GLOBALS['CFG']['S3']['region'];
                }
                $endpoint .= '.amazonaws.com';
            }
        }
        foreach ($rows as $row) {
            $imageName = $row[0];
            $filename = $row[1]; // This can be a complete URL or a filename.
            $altText = $row[2];

            // Note: In displayq2.php, the original variable name is the
            //       $imageName, and it must be available during question eval.
            //       Original code: ${row[0]} = "<img tag/>"
            if (substr($filename, 0, 4) == 'http') {
                $imagesAsHtml[$imageName] =
                    sprintf('<img src="%s" alt="%s" />',
                        $filename, htmlentities($altText, ENT_QUOTES));
            } else if (!empty($GLOBALS['CFG']['GEN']['AWSforcoursefiles'])) {
                $imagesAsHtml[$imageName] =
                    sprintf('<img src="%s/qimages/%s" alt="%s" />',
                        $endpoint, $filename,
                        htmlentities($altText, ENT_QUOTES));
            } else {
                $imagesAsHtml[$imageName] =
                    sprintf('<img src="%s/assessment/qimages/%s" alt="%s" />',
                        $GLOBALS['imasroot'], $filename,
                        htmlentities($altText, ENT_QUOTES));
            }
        }

        return $imagesAsHtml;
    }

    /**
     * Get hint text for question and/or individual parts.
     *
     * @param array $hints As provided by the question writer.
     * @param string $hintlabel 
     * @param int $thisq
     * @param array $scoreiscorrect
     * @return string|array The hint text.
     */
    private function getHintText(array $hints, string $hintlabel, int $thisq, array $scoreiscorrect)
    {
        $qdata = $this->questionParams->getQuestionData();
        $attemptn = $this->questionParams->getStudentAttemptNumber();

        $hintloc = '';

        $lastkey = max(array_keys($hints));

        if ($qdata['qtype'] == "multipart" && is_array($hints[$lastkey])) { //individual part hints
            $hintloc = array();
            $partattemptn = $this->questionParams->getStudentPartAttemptCount();

            foreach ($hints as $iidx => $hintpart) {
                if (!is_array($hintpart)) { continue; } // mixed formats
                $lastkey = max(array_keys($hintpart));
                $hintloc[$iidx] = '';
                if (is_array($hintpart[$lastkey])) {  // has "show for group of questions"
                    $usenum = 10000;
                    $allcorrect = true;
                    $maxatt = 0;
                    $showfor = array_map('intval', $hintpart[$lastkey][1]);
                    foreach ($showfor as $subpn) {
                        if (!isset($partattemptn[$subpn])) {
                            $partattemptn[$subpn] = 0;
                        }
                        if (isset($scoreiscorrect[$thisq][$subpn]) && $scoreiscorrect[$thisq][$subpn] == 1) {
                            continue; // don't consider correct
                        } else {
                            $allcorrect = false;
                        }
                        if ($partattemptn[$subpn] > $lastkey && $lastkey < $usenum) {
                            $usenum = $lastkey;
                        } else if ($partattemptn[$subpn] < $usenum) {
                            $usenum = $partattemptn[$subpn];
                        }
                    }
                    if ($allcorrect) {
                        $maxatt = min($partattemptn)-1;
                        if ($maxatt > $lastkey) {
                            $usenum = $lastkey;
                        } else {
                            $usenum = max($maxatt,0);
                        }
                    }
                    if ($usenum == 10000) { 
                        continue;
                    }
                    if (!empty($hintpart[$usenum]) && is_array($hintpart[$usenum])) {
                        $hintpart[$usenum] = $hintpart[$usenum][0];
                    }
                } else {
                    if (!isset($partattemptn[$iidx])) {
                        $partattemptn[$iidx] = 0;
                    }
                    if ($partattemptn[$iidx] > $lastkey) {
                        $usenum = $lastkey;
                    } else {
                        $usenum = $partattemptn[$iidx];
                        if (!empty($scoreiscorrect[$thisq][$iidx]) && $scoreiscorrect[$thisq][$iidx]==1) {
                            $usenum--;
                        }
                    }
                }
                if (!empty($hintpart[$usenum])) {
                    if (strpos($hintpart[$usenum], '</div>') !== false) {
                        $hintloc[$iidx] = $hintpart[$usenum];
                    } else if (strpos($hintpart[$usenum], 'button"') !== false) {
                        $hintloc[$iidx] = "<p>{$hintpart[$usenum]}</p>\n";
                    } else if (!empty($hintlabel)) {
                        $hintloc[$iidx] = "<p>$hintlabel {$hintpart[$usenum]}</p>\n";
                    } else {
                        $hintloc[$iidx] = "<p><i>" . _('Hint:') . "</i> {$hintpart[$usenum]}</p>\n";
                    }
                }
            }
        } else { //one hint for question
            if ($attemptn > $lastkey) {
                $usenum = $lastkey;
            } else {
                $usenum = $attemptn;
                if (isset($scoreiscorrect) && ( 
                    (!is_array($scoreiscorrect[$thisq]) && $scoreiscorrect[$thisq] == 1) ||
                    (is_array($scoreiscorrect[$thisq]) && min($scoreiscorrect[$thisq]) == 1)
                )) {
                    $usenum--;  // if correct, use prior hint
                } 
            }

            if (!empty($hints[$usenum])) {
                if (!is_string($hints[$usenum])) { // shouldn't be, but a hack to get old bad code from throwing errors.
                    $hintloc = $hints[$usenum]; 
                } else if (strpos($hints[$usenum], '</div>') !== false) {
                    $hintloc = $hints[$usenum];
                } else if (strpos($hints[$usenum], 'button"') !== false) {
                    $hintloc = "<p>{$hints[$usenum]}</p>\n";
                } else if (!empty($hintlabel)) {
                    $hintloc = "<p>$hintlabel {$hints[$usenum]}</p>\n";
                } else {
                    $hintloc = "<p><i>" . _('Hint:') . "</i> {$hints[$usenum]}</p>\n";
                }
            }
        }
        return $hintloc;
    }

    /**
     * Place the location of the preview button based on $previewloc.
     *
     * If the question writer defined $previewloc, we move the preview from
     * the default location to the location defined by the question writer.
     *
     * @param string|array $answerbox String for single answer box, array for multiple.
     * @param string $toevalqtxt The question code to be eval'd.
     * @param string|array $previewloc May be defined by the question writer.
     * @return string|array
     */
    private function adjustPreviewLocation($answerbox, string $toevalqtxt, $previewloc)
    {
        $qnidx = $this->questionParams->getDisplayQuestionNumber();

        if (is_array($answerbox)) {
            foreach ($answerbox as $iidx => $abox) {
                if (strpos($toevalqtxt, "\$previewloc[$iidx]") === false) {
                    if (strpos($answerbox[$iidx], "previewloctemp$iidx") !== false) {
                        $answerbox[$iidx] = str_replace(
                            '<span id="previewloctemp' . $iidx . '"></span>',
                            $previewloc[$iidx], $answerbox[$iidx]);
                    } else {
                        $answerbox[$iidx] .= $previewloc[$iidx];
                    }
                }
            }
        } else {
            if (strpos($toevalqtxt, '$previewloc') === false) {
                if (strpos($answerbox, "previewloctemp$qnidx") !== false) {
                    $answerbox = str_replace(
                        '<span id="previewloctemp' . $qnidx . '"></span>',
                        $previewloc, $answerbox);
                } else {
                    $answerbox .= $previewloc;
                }
            }
        }

        return $answerbox;
    }

    /**
     * Get the "Show Answer" button location.
     *
     * @param int $doShowAnswer @see ShowAnswer
     * @param array|string $doShowAnswerParts @see ShowAnswer
     * @param string|array $answerBoxes String for single answer box, array for multiple.
     * @param array $entryTips Tooltips displayed for answer boxes.
     * @param array $displayedAnswersForParts
     * @param array $questionWriterVars
     * @param array|string $anstypes or qtype
     * @return array|string
     */
    private function getShowAnswerLocation(int $doShowAnswer,
                                           $doShowAnswerParts,
                                           $answerBoxes,
                                           array $entryTips,
                                           array $displayedAnswersForParts,
                                           array $questionWriterVars,
                                           $procanstypes
    )
    {
        $qnidx = $this->questionParams->getDisplayQuestionNumber();
        $shanspt = $displayedAnswersForParts;

        if (ShowAnswer::ALWAYS == $doShowAnswer) {
            $doshowans = true;
            $nosabutton = true;
        } else {
            $doshowans = ($doShowAnswer > 0);
            $nosabutton = false;
        }

        // We need to "unpack" this into locally scoped variables.
        foreach ($questionWriterVars as $k => $v) {
            ${$k} = $v;
        }

        /*
         * Business logic begins here.
         */

        if (isset($showanswer) && !is_array($showanswer)) {
            $showanswer = $this->fixDegrees($showanswer, $procanstypes);
        } else if (isset($showanswer)) {
            foreach ($showanswer as $k=>$v) {
                if ($v === null || !isset($procanstypes[$k])) {continue;}
                $showanswer[$k] = $this->fixDegrees($v, $procanstypes[$k]);
            }
        }
        if (!is_array($shanspt)) {
            $shanspt = $this->fixDegrees($shanspt, $procanstypes);
        } else {
            foreach ($shanspt as $k=>$v) {
                if ($v === null) {continue;}
                $shanspt[$k] = $this->fixDegrees($v, 
                    is_array($procanstypes) ? ($procanstypes[$k] ?? '') : $procanstypes);
            }
        }
        
        $showanswerloc = '';

        if (isset($showanswer) && !is_array($showanswer) && $doshowans) {  //single showanswer defined
            $showanswerloc = (isset($showanswerstyle) && $showanswerstyle == 'inline') ? '<span>' : '<div>';
            if ($nosabutton) {
                $showanswerloc .= filter(_('Answer:') . " $showanswer\n");
            } else {
                $showanswerloc .= "<input class=\"sabtn\" type=button value=\"" . _('Show Answer') . "\" />";
                $showanswerloc .= filter(" <span id=\"ans$qnidx\" class=\"hidden\">$showanswer </span>\n");
            }
            $showanswerloc .= (isset($showanswerstyle) && $showanswerstyle == 'inline') ? '</span>' : '</div>';
        } else if (!isset($showanswer) || is_array($showanswer)) {
            $showanswerloc = array();
            foreach ($entryTips as $iidx => $entryTip) {
              $showanswerloc[$iidx] = '';
              if ($doshowans || (is_array($doShowAnswerParts) && !empty($doShowAnswerParts[$iidx]))) {
                if ((!isset($showanswer) || (is_array($showanswer) && !isset($showanswer[$iidx]))) && $shanspt[$iidx] !== '') {
                    if (strpos($shanspt[$iidx], '[AB') !== false) {
                        foreach ($shanspt as $subiidx => $sarep) {
                            if (strpos($shanspt[$iidx], '[AB' . $subiidx . ']') !== false) {
                                $shanspt[$iidx] = str_replace('[AB' . $subiidx . ']', $sarep, $shanspt[$iidx]);
                                $shanspt[$subiidx] = '';
                            }
                        }
                    }
                    if ($nosabutton) {
                        $showanswerloc[$iidx] .= "<span id=\"showansbtn$qnidx-$iidx\">" . filter(_('Answer:') . " {$shanspt[$iidx]}</span>\n");
                    } else {
                        $showanswerloc[$iidx] .= "<input id=\"showansbtn$qnidx-$iidx\" class=\"sabtn\" type=button value=\"" . _('Show Answer') . "\" />"; //AMprocessNode(document.getElementById(\"ans$qnidx-$iidx\"));'>";
                        // $shanspt can contain HTML.
                        $showanswerloc[$iidx] .= filter(" <span id=\"ans$qnidx-$iidx\" class=\"hidden\">{$shanspt[$iidx]}</span>\n");
                    }
                } else if (isset($showanswer) && is_array($showanswer) && isset($showanswer[$iidx])) { //use part specific showanswer
                    if ($nosabutton) {
                        $showanswerloc[$iidx] .= "<span id=\"showansbtn$qnidx-$iidx\">" . filter(_('Answer:') . " {$showanswer[$iidx]}</span>\n");
                    } else {
                        $showanswerloc[$iidx] .= "<input id=\"showansbtn$qnidx-$iidx\" class=\"sabtn\" type=button value=\"" . _('Show Answer') . "\" />";// AMprocessNode(document.getElementById(\"ans$qnidx-$iidx\"));'>";
                        $showanswerloc[$iidx] .= filter(" <span id=\"ans$qnidx-$iidx\" class=\"hidden\">{$showanswer[$iidx]}</span>\n");
                    }
                }
                if ($showanswerloc[$iidx] == '') {
                  unset($showanswerloc[$iidx]);
                } else {
                  $showanswerloc[$iidx] = (isset($showanswerstyle) && $showanswerstyle == 'inline')
                    ? '<span>'.$showanswerloc[$iidx].'</span>'
                    : '<div>'.$showanswerloc[$iidx].'</div>';
                }
              }
            }
            if (!is_array($answerBoxes) && count($showanswerloc) < 2) { //not a multipart question
                $showanswerloc = str_replace($qnidx . '-0"', $qnidx . '"', $showanswerloc[0] ?? '');
            }
        }

        return $showanswerloc;
    }

    /**
     * Get external references for this question.
     *
     * @return array External references as raw HTML.
     */
    private function getExternalReferences(): array
    {
        $showhints = $this->questionParams->getShowHints();
        $qdata = $this->questionParams->getQuestionData();
        $qnidx = $this->questionParams->getDisplayQuestionNumber();
        $qidx = $this->questionParams->getDbQuestionSetId();
        $qid = $this->questionParams->getQuestionId();
        $qref = '';

        $externalReferences = [];
        
        $extrefwidth = isset($GLOBALS['CFG']['GEN']['extrefsize']) ? $GLOBALS['CFG']['GEN']['extrefsize'][0] : 700;
        $extrefheight = isset($GLOBALS['CFG']['GEN']['extrefsize']) ? $GLOBALS['CFG']['GEN']['extrefsize'][1] : 500;
        $vidextrefwidth = isset($GLOBALS['CFG']['GEN']['vidextrefsize']) ? $GLOBALS['CFG']['GEN']['vidextrefsize'][0] : 873;
        $vidextrefheight = isset($GLOBALS['CFG']['GEN']['vidextrefsize']) ? $GLOBALS['CFG']['GEN']['vidextrefsize'][1] : 500;


        if (($showhints&2)==2 && $qdata['extref'] != '') {
            $extref = explode('~~', $qdata['extref']);

            if ($qid > 0 && (!isset($_SESSION['isteacher'])
                    || $_SESSION['isteacher'] == false) && !isset($_SESSION['stuview'])) {
                $qref = $qid . '-' . ($qnidx + 1);
            } 
            for ($i = 0; $i < count($extref); $i++) {
                $extrefpt = explode('!!', $extref[$i]);
                if (count($extrefpt) < 2) {
                    continue;
                }
                $extrefLabel = Sanitize::stripHtmlTags($extrefpt[0]);
                $extrefUrl = Sanitize::url(trim($extrefpt[1]));
                if ($extrefUrl === '' || !preg_match('/^https?:\/\//i', $extrefUrl)) {
                    continue;
                }
                $extrefDescr = !empty($extrefpt[3]) ? Sanitize::stripHtmlTags($extrefpt[3]) : '';
                if (strpos($extrefUrl,'youtube.com/watch')!==false ||
                            strpos($extrefUrl,'youtu.be/')!==false ||
                            strpos($extrefUrl,'vimeo.com/')!==false
                        ) {
                    $extrefUrl = $GLOBALS['basesiteurl'] . "/assessment/watchvid.php?url=" . Sanitize::encodeUrlParam($extrefUrl);
                    $externalReferences[] = [
                        'label' => $extrefLabel,
                        'url' => $extrefUrl,
                        'w' => $vidextrefwidth,
                        'h' => $vidextrefheight,
                        'ref' => $qref,
                        'descr' => $extrefDescr
                    ];
                    //$externalReferences .= formpopup($extrefpt[0], $extrefpt[1], $vidextrefwidth, $vidextrefheight, "button", true, "video", $qref);
                } else {
                    //$externalReferences .= formpopup($extrefpt[0], $extrefpt[1], $extrefwidth, $extrefheight, "button", true, "text", $qref);
                    if (strpos($extrefUrl, '3playmedia.com') !== false) {
                        $thiswidth = 840;
                        $thisheight = 560;
                    } else {
                        $thiswidth = $extrefwidth;
                        $thisheight = $extrefheight;
                    }
                    $externalReferences[] = [
                        'label' => $extrefLabel,
                        'url' => $extrefUrl,
                        'w' => $thiswidth,
                        'h' => $thisheight,
                        'ref' => $qref,
                        'descr' => $extrefDescr
                    ];
                }
            }
        }
        if (($showhints&4)==4 && ($qdata['solutionopts'] & 2) == 2 && $qdata['solution'] != '') {
            $sig = hash_hmac('sha256', $qidx, $_SESSION['secsalt']);
            $addr = $GLOBALS['basesiteurl'] . "/assessment/showsoln.php?id=" . $qidx . '&sig=' . urlencode($sig);
            $addr .= '&t=' . ($qdata['solutionopts'] & 1) . '&cid=' . $GLOBALS['cid'];
            if ($GLOBALS['cid'] == 'embedq' && isset($GLOBALS['theme'])) {
                $addr .= '&theme=' . Sanitize::encodeUrlParam($GLOBALS['theme']);
            }
            //$externalReferences .= formpopup(_("Written Example"), $addr, $extrefwidth, $extrefheight, "button", true, "soln", $qref);
            $externalReferences[] = [
                'label' => 'ex',
                'url' => $addr,
                'w' => $extrefwidth,
                'h' => $extrefheight,
                'ref' => $qref
            ]; 
        }

        return $externalReferences;
    }

    /**
     * Get the detailed solution content.
     *
     * @param string $solutionContent The (non-detailed, eval'd) solution content.
     * @return string The detailed solution content.
     */
    private function getDetailedSolutionContent(string $solutionContent)
    {
        $solutionOptions = $this->questionParams->getQuestionData()['solutionopts'];

        $detailedSolutionContent = '<div id="writtenexample" class="review" role=region aria-label="'
            . _('Written Example') . '">' . $solutionContent . '</div>';
        if (($solutionOptions & 1) == 0) {
            $detailedSolutionContent = '<i>' . _('This solution is for a similar problem, not your specific version') . '</i><br/>' . $solutionContent;
        }

        return $detailedSolutionContent;
    }

    /**
     * Get the color for the answerbox for a single part.
     *
     * @param array|null $allScores Scores for all parts of the question.
     * @param int $partNumber The question part number.
     * @param float $answerWeight The answer weight for the question part.
     * @return string An answer box color class name.
     */
    private function getAnswerColorFromRawScore(?array $allScores,
                                                int $partNumber,
                                                float $answerWeight): string
    {
        if (empty($allScores) || !isset($allScores[$partNumber]) || $answerWeight == 0) {
            return '';
        }
        if ($allScores[$partNumber] < 0) {
            return '';
        }
        if ($allScores[$partNumber] == 0) {
            return 'ansred';
        }
        if ($allScores[$partNumber] > .98) {
            return 'ansgrn';
        }

        return 'ansyel';
    }

    /**
     * Get a raw HTML string containing an <img> tag, indicating correctness.
     *
     * @param string $color One of: ansred, ansgrn, ansorg, ansyel.
     * @return string A raw HTML string containing an <img> tag.
     */
    private function getColoredMark(string $color): string
    {
        global $imasroot;

        if (isset($GLOBALS['nocolormark'])) {
            return '';
        }

        if ($color == 'ansred') {
            return '<img class="scoreboxicon" src="' . $imasroot
                . '/img/redx.gif" width="8" height="8" alt="' . _('Incorrect') . '"/>';
        }
        if ($color == 'ansgrn') {
            return '<img class="scoreboxicon" src="' . $imasroot
                . '/img/gchk.gif" width="10" height="8" alt="' . _('Correct') . '"/>';
        }
        if ($color == 'ansorg') {
            return '<img class="scoreboxicon" src="' . $imasroot
                . '/img/orgx.gif" width="8" height="8" alt="' . _('Correct answer, but wrong format') . '"/>';
        }
        if ($color == 'ansyel') {
            return '<img class="scoreboxicon" src="' . $imasroot
                . '/img/ychk.gif" width="10" height="8" alt="' . _('Partially correct') . '"/>';
        }

        return '';
    }

    /**
     * Add an error message to the array of errors encountered.
     *
     * @param string $errorMessage The error message.
     */
    private function addError(string $errorMessage): void
    {
        $this->errors[] = $errorMessage;
    }

    private function fixDegrees($str, $atype) 
    {
        if ($str === null) { return ''; }
        if (is_array($atype) || $atype == 'choices' || $atype == 'multans' || $atype == 'string') {
            return $str;
        }
        return preg_replace_callback('/`(.*?)`/s', function($m) {
            return '`' . str_replace(['degrees','degree'],'^@', $m[1]).'`';
        }, $str);
    }

    /*
     * Reindex arrays like stuanswers when the display question number is different than $thisq,
     * so that any $thisq references to these arrays will work
     */
    private function reIndexArray(array $arr, int $thisq, int $dispqn) {
        $diff = $dispqn - $thisq;
        foreach ($arr as $k=>$v) {
            // duplicate rather than replace, so any absolute references should still work
            $arr[$k+$diff] = $v;
        }
        return $arr;
    }

    /**
     * Whether question writer content has scripts meant to run: script tags,
     * on* handlers, javascript: URLs, or iframe srcdoc. Inline <svg> and
     * <math> count too: the sanitizer strips them, and the sandbox keeps them.
     * jsxgraph boards don't count: without scripts they still run, in their
     * own sandboxed frame.
     *
     * @param mixed $val A string, or an array of them (nested arrays are
     *                   checked a few levels deep). Other values are ignored.
     */
    private function usesScripts($val, int $depth = 0, int &$jsxcnt = 0): bool
    {
        if (is_array($val)) {
            if ($depth > 4) {
                return false;
            }
            foreach ($val as $k => $v) {
                if ((is_string($k) && $this->usesScripts($k, $depth + 1, $jsxcnt)) ||
                    $this->usesScripts($v, $depth + 1, $jsxcnt)
                ) {
                    return true;
                }
            }
            return false;
        }
        if (!is_string($val) ||
            (strpos($val, '<') === false && stripos($val, 'javascript') === false)
        ) {
            return false;
        }
        if (strpos($val,'data-jsxboard')!==false) {
            $jsxcnt += substr_count($val,'data-jsxboard');
            if ($jsxcnt > 1) {
                return true;
            }
        }
        $val = preg_replace('/<script\b[^>]*\bdata-jsx(board|lib)\b[^>]*>.*?<\/script>/is', '', $val) ?? $val;
        return preg_match('/<script\b|<[a-z][^>]*\son[a-z]+\s*=|javascript\s*:|<iframe\b[^>]*\bsrcdoc\b|<(svg|math)\b/i', $val) === 1;
    }

    /**
     * For a question shown in the question sandbox: the markup the page gets
     * in place of the question. javascript/AMhelpers2.js (imathasAssess.init)
     * turns it into a sandboxed iframe that runs assess2/qframe.php, and hands
     * the frame the question HTML and its params from data-qsb.
     *
     * The frame's answer inputs are mirrored on the page by hidden inputs, made
     * here so they're there right away, for code that reads or disables the
     * inputs before init. The frame keeps their values up to date, and the
     * page submits them as usual.
     *
     * Anyone can write a placeholder like this by hand into a question that
     * is sanitized; that's fine, as its content only ever runs in the frame.
     */
    private function sandboxPlaceholder(string $html, array $jsParams): string
    {
        $qn = $this->questionParams->getDisplayQuestionNumber();
        // the frame has no session, so private file links need session-less signatures
        if (strpos($html, 'getfile.php?') !== false) {
            require_once __DIR__ . '/../../includes/filehandler.php';
            $html = sandboxfileurls($html);
        }
        $params = array();
        foreach ($jsParams as $k => $v) {
            if (is_int($k) || ctype_digit((string) $k)) {
                $params[$k] = $v;
            }
        }
        $data = json_encode(array(
            'qn' => $qn,
            'html' => $html,
            'params' => (object) $params
        ), JSON_INVALID_UTF8_IGNORE);
        return '<div class="qsandboxsrc" data-qsb="' . base64_encode($data) . '">' .
            '<div class="qsb-mirrors" hidden>' . $this->sandboxMirrors($html, $qn) . '</div>' .
            '<p class="qsb-loading">' . _('Loading question...') . '</p>' .
            '</div>';
    }

    /**
     * Hidden inputs mirroring the question's answer inputs (names qnN, tcN,
     * qsN in this question's numbering), with their starting values.
     * Text inputs and selects become hidden inputs; radios, checkboxes,
     * file inputs and textareas keep their kind, as the page's submit code
     * treats those differently.
     */
    private function sandboxMirrors(string $html, int $qn): string
    {
        if (!preg_match('/<(input|select|textarea)\b/i', $html)) {
            return '';
        }
        $nameRegex = '/^(qn|tc|qs)(' . $qn . '\b|' . ($qn + 1) . '\d{3}(?!\d))/';
        $idRegex = '/^(qn|tc|qs)[\w\-]*$/';
        $prevErrors = libxml_use_internal_errors(true);
        if (class_exists('\Dom\HTMLDocument')) {
            $doc = \Dom\HTMLDocument::createFromString(
                '<!DOCTYPE html><html><head><meta charset="utf-8"></head><body>' . $html . '</body></html>',
                LIBXML_NOERROR
            );
        } else {
            $doc = new \DOMDocument();
            $doc->loadHTML('<?xml encoding="utf-8"?><div>' . $html . '</div>',
                LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD | LIBXML_NOERROR);
        }
        libxml_clear_errors();
        libxml_use_internal_errors($prevErrors);

        $enc = function ($s) {
            return htmlspecialchars((string) $s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        };
        $out = '';
        foreach (['input', 'select', 'textarea'] as $tag) {
            foreach ($doc->getElementsByTagName($tag) as $el) {
                $name = $el->getAttribute('name') ?? '';
                if (!preg_match($nameRegex, $name)) {
                    continue;
                }
                $id = $el->getAttribute('id') ?? '';
                $attrs = ' name="' . $enc($name) . '"';
                // only this question's ids, like its names: qn0 can't take qn1's
                if ($id !== '' && preg_match($idRegex, $id) && preg_match($nameRegex, $id)) {
                    $attrs .= ' id="' . $enc($id) . '"';
                }
                if ($el->hasAttribute('disabled')) {
                    $attrs .= ' disabled';
                }
                if ($tag == 'textarea') {
                    $out .= '<textarea' . $attrs . '>' . $enc($el->textContent) . '</textarea>';
                    continue;
                }
                if ($tag == 'select') {
                    if ($el->hasAttribute('multiple')) {
                        continue;
                    }
                    $value = null;
                    foreach ($el->getElementsByTagName('option') as $opt) {
                        $optval = $opt->hasAttribute('value') ? $opt->getAttribute('value') : trim($opt->textContent);
                        if ($value === null || $opt->hasAttribute('selected')) {
                            $value = $optval;
                        }
                        if ($opt->hasAttribute('selected')) {
                            break;
                        }
                    }
                    $out .= '<input type="hidden"' . $attrs . ' value="' . $enc($value ?? '') . '">';
                    continue;
                }
                $type = strtolower($el->getAttribute('type') ?? '');
                if ($type == 'radio' || $type == 'checkbox') {
                    $value = $el->hasAttribute('value') ? $el->getAttribute('value') : 'on';
                    $out .= '<input type="' . $type . '"' . $attrs . ' value="' . $enc($value) . '"' .
                        ($el->hasAttribute('checked') ? ' checked' : '') . '>';
                } else if ($type == 'file') {
                    $out .= '<input type="file"' . $attrs . '>';
                } else if (!in_array($type, ['button', 'submit', 'reset', 'image'])) {
                    $out .= '<input type="hidden"' . $attrs . ' value="' . $enc($el->getAttribute('value') ?? '') . '">';
                }
            }
        }
        return $out;
    }

    /**
     * plot3d and spacecurve (assessment/libs/plot3d.php) output a canvas with
     * its data in data-plot3d, and no script, so they work in questions whose
     * scripts are removed. If the question has one, this adds the scripts that
     * draw them: the viewer, and a call that sets up every such canvas. The
     * page runs them like any other script in the question content.
     *
     * Anyone can write such a canvas by hand; that's fine, as the viewer only
     * reads numbers from its data (see Viewer3D.initAll).
     */
    private function addPlot3dScripts(string $html): string
    {
        if (strpos($html, 'data-plot3d=') === false) {
            return $html;
        }
        return $html .
            '<script src="' . $GLOBALS['staticroot'] . '/javascript/3dviewer.js?v=121926"></script>' .
            '<script>Viewer3D.initAll();</script>';
    }

    /*
     * For when question scripts are disabled: turns each jsxgraph board script
     * (assessment/libs/jsxgraph.php, marked data-jsxboard) into an inert,
     * hidden placeholder, which javascript/AMhelpers2.js runs in a sandboxed
     * iframe. Drops the library-loading scripts (marked data-jsxlib), which the
     * iframe loads itself. Anyone can write such a placeholder by hand; that's
     * fine, since its code only ever runs in the sandbox.
     */
    private function sandboxJsxBoards(string $html): string {
        if (strpos($html, 'data-jsx') === false) {
            return $html;
        }
        // on a regex failure (null), leave the html: its scripts just get stripped
        $out = preg_replace('/<script\b[^>]*\bdata-jsxlib\b[^>]*>.*?<\/script>/is', '', $html);
        if ($out === null) {
            return $html;
        }
        $out2 = preg_replace_callback(
            '/<script\b[^>]*\bdata-jsxboard=([\'"])(\w+)\1[^>]*>(.*?)<\/script>/is',
            function ($m) {
                return '<div hidden class="jxgsandboxsrc" data-board="' . $m[2] .
                    '" data-code="' . base64_encode($m[3]) . '"></div>';
            },
            $out
        );
        return $out2 ?? $out;
    }

    /**
     * Sanitize question writer HTML, for questions whose owner can't use
     * scripts: removes scripts, on* handlers, style/link tags, and ids that
     * look like the system's own (see Sanitize::outgoingQuestionHtml).
     *
     * @param mixed $html A string, or an array of them (nested arrays are
     *                    handled). Values that aren't strings are left as is.
     * @return mixed
     */
    private function sanitizeWriterHtml($html, &$hadInvalidMarkup = null)
    {
        $checkInvalid = (func_num_args() > 1);
        if (is_array($html)) {
            foreach ($html as $k => $v) {
                if ($checkInvalid) {
                    $subInvalid = false;
                    $html[$k] = $this->sanitizeWriterHtml($v, $subInvalid);
                    if ($subInvalid) {
                        $hadInvalidMarkup = true;
                    }
                } else {
                    $html[$k] = $this->sanitizeWriterHtml($v);
                }
            }
            return $html;
        }
        if (!is_string($html) || $html === '') {
            return $html;
        }
        // on a regex failure (null), htmLawed still removes the script tags
        $stripped = preg_replace('/<script.*?<\/script>/is', 'Scripts Disabled', $html);
        if ($checkInvalid) {
            return Sanitize::outgoingQuestionHtml($stripped ?? $html, $hadInvalidMarkup);
        }
        return Sanitize::outgoingQuestionHtml($stripped ?? $html);
    }

    // a <style> block: 1 is its attributes, 2 its CSS
    const STYLE_BLOCK_REGEX = '~<style\b([^>]*)>(.*?)(?:</style\b[^>]*>|$)~is';

    /**
     * Sanitize the question text or solution, like sanitizeWriterHtml, with
     * jsxgraph boards moved to their sandboxed iframes. The sanitizer removes
     * <style> blocks, so if the owner may use styles they're taken out first,
     * and put back at the start afterwards, scoped to the question.
     *
     * @param int|string $thisq
     */
    private function sanitizeWriterText(string $html, $thisq, bool $allowStyles, &$hadInvalidMarkup = null): string
    {
        $styles = '';
        if ($allowStyles && stripos($html, '<style') !== false) {
            $nostyles = preg_replace_callback(self::STYLE_BLOCK_REGEX, function ($m) use (&$styles, $thisq) {
                $styles .= $this->safeStyleBlock($m[1], $m[2], $thisq);
                return '';
            }, $html);
            if ($nostyles === null) {
                // on a regex failure, the sanitizer removes the style blocks
                $styles = '';
            } else {
                $html = $nostyles;
            }
        }
        $body = $this->sandboxJsxBoards($html);
        if (func_num_args() > 3) {
            return $styles . $this->sanitizeWriterHtml($body, $hadInvalidMarkup);
        }
        return $styles . $this->sanitizeWriterHtml($body);
    }

    /**
     * A <style> block that's safe to show on the page in a sanitized
     * question: its rules only apply inside the question (see CssScoper),
     * nothing in it can end the block, and the writer's attributes are
     * dropped (media is rebuilt).
     *
     * @param int|string $thisq
     */
    private function safeStyleBlock(string $attrs, string $css, $thisq): string
    {
        $css = CssScoper::scope($css, ".qscope$thisq");
        if ($css === '') {
            return '';
        }
        // CssScoper doesn't write "</", which could end the block; make sure
        $css = str_replace('</', '<\\/', $css);

        $media = '';
        if (preg_match('/\bmedia\s*=\s*(["\'])(.*?)\1/is', $attrs, $m)) {
            $media = ' media="' . htmlspecialchars($m[2], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '"';
        }
        return '<style' . $media . '>' . $css . '</style>';
    }

    /**
     * For a question that isn't sanitized: scope its <style> blocks to the
     * question (see CssScoper), in place, or remove them if the owner can't
     * use styles. Positioning isn't limited: the question is either in the
     * sandbox, where it can't reach the page, or its owner is trusted with
     * scripts on the page, which can do more than CSS.
     *
     * @param int|string $thisq
     * @param bool $renameKeyframes  False in the question sandbox, where the
     *   question has the page to itself, so its scripts can use its
     *   keyframes by the names it gave them.
     */
    private function scopeStyleBlocks(string $html, $thisq, bool $allowStyles, bool $renameKeyframes, bool $limitPositioning = false): string
    {
        if (stripos($html, '<style') === false) {
            return $html;
        }
        $out = preg_replace_callback(self::STYLE_BLOCK_REGEX, function ($m) use ($thisq, $allowStyles, $renameKeyframes, $limitPositioning) {
            if (!$allowStyles) {
                return '';
            }
            if ($limitPositioning) {
                return $this->safeStyleBlock($m[1], $m[2], $thisq);
            }
            return '<style' . $m[1] . '>' . CssScoper::scope($m[2], ".qscope$thisq", $renameKeyframes, false) . '</style>';
        }, $html);
        return $out ?? ($allowStyles ? $html : '');
    }

    /**
     * Sanitize the entry tips in an answer box's JS params, which can include
     * question writer values (like $variables) and are shown as HTML.
     */
    private function sanitizeTips(array $params): array
    {
        foreach (['tip', 'longtip'] as $key) {
            if (isset($params[$key])) {
                $params[$key] = $this->sanitizeWriterHtml($params[$key]);
            }
        }
        return $params;
    }

    /**
     * Placeholders standing in for system markup in the question text:
     * [PREFIX#] for each entry of an array, or [PREFIX] for a string.
     *
     * @param string|array $markup
     * @return string|array
     */
    private function placeholdersFor($markup, string $prefix)
    {
        if (!is_array($markup)) {
            return '[' . $prefix . ']';
        }
        $out = [];
        foreach ($markup as $k => $v) {
            $out[$k] = '[' . $prefix . $k . ']';
        }
        return $out;
    }

    /**
     * Replace the placeholders made by placeholdersFor with the markup.
     *
     * @param string|array $markup
     */
    private function fillPlaceholders(string $html, $markup, string $prefix): string
    {
        if (!is_array($markup)) {
            return str_replace('[' . $prefix . ']', (string) $markup, $html);
        }
        foreach ($markup as $k => $v) {
            $html = str_replace('[' . $prefix . $k . ']', (string) $v, $html);
        }
        return $html;
    }

}
