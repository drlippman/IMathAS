<?php

namespace IMathAS\assess2\questions\answerboxes;

require_once __DIR__ . '/AnswerBox.php';
require_once __DIR__ . '/ChoiceLabelHelper.php';

use Sanitize;

class MatchingAnswerBox implements AnswerBox
{
    private $answerBoxParams;

    private $answerBox;
    private $jsParams = [];
    private $entryTip;
    private $correctAnswerForPart;
    private $previewLocation;

    public function __construct(AnswerBoxParams $answerBoxParams)
    {
        $this->answerBoxParams = $answerBoxParams;
    }

    public function generate(): void
    {
        global $RND, $myrights, $useeqnhelper, $showtips, $imasroot;

        $anstype = $this->answerBoxParams->getAnswerType();
        $qn = $this->answerBoxParams->getQuestionNumber();
        $multi = $this->answerBoxParams->getIsMultiPartQuestion();
        $isConditional = $this->answerBoxParams->getIsConditional();
        $partnum = $this->answerBoxParams->getQuestionPartNumber();
        $la = $this->answerBoxParams->getStudentLastAnswers();
        $options = $this->answerBoxParams->getQuestionWriterVars();
        $colorbox = $this->answerBoxParams->getColorboxKeyword();
        $assessmentId = $this->answerBoxParams->getAssessmentId();
        $showGbDetails = $this->answerBoxParams->getShowGbDetails();

        // FIXME: The following code needs to be updated
        //        - $qn is always the question number (never $qn+1)
        //        - $multi is now a boolean
        //        - $partnum is now available

        $out = '';
        $tip = '';
        $sa = '';
        $preview = '';

        $optionkeys = ['questiontitle', 'answertitle', 'matchlist', 'noshuffle',
            'displayformat', 'readerlabel', 'ansprompt', 'questionstem'];
        foreach ($optionkeys as $optionkey) {
            ${$optionkey} = getOptionVal($options, $optionkey, $multi, $partnum);
        }
        $questions = getOptionVal($options, 'questions', $multi, $partnum, 2);
        $answers = getOptionVal($options, 'answers', $multi, $partnum, 2);

        if ($multi) {$qn = ($qn + 1) * 1000 + $partnum;}

        if (!is_array($questions)) {
            echo _('Eeek!  $questions is not defined or needs to be an array');
            $questions = array();
        }
        if (!is_array($answers)) {
            echo _('Eeek!  $answers is not defined or needs to be an array');
            $answers = array();
        }
        if (!empty($matchlist)) {
            $matchlist = array_map('trim', explode(',', $matchlist));
            if (count($matchlist) != count($questions)) {
                echo _('$questions and $matchlist should have the same number of entries');
            }
        }
        if ($noshuffle == "questions" || $noshuffle == 'all') {
            $randqkeys = array_keys($questions);
        } else {
            $randqkeys = (array) $RND->array_rand($questions, count($questions));
            $RND->shuffle($randqkeys);
        }
        if ($noshuffle == "answers" || $noshuffle == 'all') {
            $randakeys = array_keys($answers);
        } else {
            $randakeys = (array) $RND->array_rand($answers, count($answers));
            $RND->shuffle($randakeys);
        }
        $_SESSION['choicemap'][$assessmentId][$qn] = array($randqkeys, $randakeys);
        if (!empty($GLOBALS['inline_choicemap'])) {
            $params['choicemap'] = encryptval(array($randqkeys, $randakeys), $GLOBALS['inline_choicemap']);
        }
        if (isset($GLOBALS['capturechoices'])) {
            $GLOBALS['choicesdata'][$qn] = array($randqkeys, $answers);
        }
        if (isset($GLOBALS['capturechoiceslivepoll'])) {
            /* TODO
        $params['livepoll_choices'] = $questions;
        $params['livepoll_ans'] = $answer;
        $params['livepoll_randkeys'] = $randakeys;
         */
        }

        $orderedQuestions = [];
        for ($i = 0; $i < count($randqkeys); $i++) {
            $orderedQuestions[$i] = $questions[$randqkeys[$i]];
        }
        $preparedQuestions = ChoiceLabelHelper::prepareChoices($orderedQuestions, 'numeric', _('Item'));
        $hasSeparatedNonInteractive = ChoiceLabelHelper::hasSeparatedNonInteractiveContent($preparedQuestions);

        $describedby = [];
        if (!empty($questionstem)) {
            $out .= '<span id="qstem'.$qn.'">'.$questionstem.'</span> ';
            $describedby[] = 'qstem'.$qn;
        }
        if ($hasSeparatedNonInteractive) {
            $out .= '<span id="qncontenthint'.$qn.'" class="sr-only">' .
                _('Items include additional content alongside each pull-down. Use reading mode to review the content for each item before selecting.') .
                '</span>';
            $describedby[] = 'qncontenthint'.$qn;
        }

        $ncol = 1;

        if (substr($displayformat, 1) == 'columnselect') {
            $ncol = $displayformat[0];
            $itempercol = ceil(count($randqkeys) / $ncol);
            $displayformat = 'select';
        } else if (substr($displayformat, 1) == 'columnstacked') {
            $ncol = $displayformat[0];
            $itempercol = ceil(count($randqkeys) / $ncol);
            $itemperanscol = ceil(count($randakeys) / $ncol);
        }
        if (substr($displayformat, 0, 8) == "limwidth") {
            $divstyle = 'style="max-width:' . floatval(substr($displayformat, 8)) . 'px;"';
        } else {
            $divstyle = '';
        }
        $out .= '<div id="qnwrap' . $qn . '" role="group" ';
        if ($colorbox != '') {
            $out .= 'class="' . $colorbox . '" ';
        }
        if (!empty($describedby)) {
            $out .= 'aria-describedby="' . implode(' ', $describedby) . '" ';
        }
        $out .= 'aria-label="' . $this->answerBoxParams->getQuestionIdentifierString() .
            (!empty($readerlabel) ? ' ' . Sanitize::encodeStringForDisplay($readerlabel) : '') . '">';
        if ($displayformat != "select") {
            $out .= '<p class="sr-only">' . _('The lettered choices are listed after the pull-downs.') . '</p>';
        }
        $out .= "<div class=\"match\" $divstyle>\n";
        if (!empty($questiontitle)) {
            $out .= "<p class=\"centered\">$questiontitle</p>\n";
        }
        $out .= "<ul class=\"nomark\">\n";
        if ($la == '' || is_array($la)) { // no reason for $la to be array, but catch case
            $las = array();
        } else {
            $las = explode("|", $la);
        }

        $letters = array_slice(explode(',', 'a,b,c,d,e,f,g,h,i,j,k,l,m,n,o,p,q,r,s,t,u,v,w,x,y,z,aa,ab,ac,ad,ae,af,ag,ah,ai,aj,ak,al,am,an,ao,ap,aq,ar,as,at,au,av,aw,ax,ay,az'), 0, count($answers));

        for ($i = 0; $i < count($randqkeys); $i++) {
            $qitem = $preparedQuestions[$i];
            if (isset($las[$randqkeys[$i]])) {
                $laval = $las[$randqkeys[$i]];
            } else {
                $laval = '-';
            }
            if ($ncol > 1) {
                if ($i > 0 && $i % $itempercol == 0) {
                    $out .= '</ul></div><div class="match"><ul class=nomark>';
                }
            }
            if (!$qitem['separated'] && (strpos($questions[$randqkeys[$i]], ' ') === false || strlen($questions[$randqkeys[$i]]) < 12)) {
                $out .= '<li class="nowrap">';
            } else {
                $out .= '<li>';
            }                    
            $out .= "<select name=\"qn$qn-$i\" id=\"qn$qn-$i\"";
            if ($showGbDetails && !$isConditional) {
                if (!empty($matchlist)) {
                    $correctKeys = array_map('trim', explode(' or ', $matchlist[$randqkeys[$i]]));
                } else {
                    $correctKeys = [(string) $randqkeys[$i]];
                }
                $out .= 'class="'. (in_array((string) $laval, $correctKeys, true) ? 'ansgrn' : 'ansred') .'"';
            }   
            $out .= '>';
            $out .= '<option value="-" ';
            if ($laval == '-' || strcmp($laval, '') == 0) {
                $out .= 'selected="1"';
            }
            $out .= '>' . ($ansprompt !== '' ? $ansprompt : '-') . '</option>';
            if ($displayformat == "select") {
                for ($j = 0; $j < count($randakeys); $j++) {
                    $out .= "<option value=\"" . $j . "\" ";
                    if (strcmp($laval, $randakeys[$j]) == 0) {
                        $out .= 'selected="1"';
                    }
                    $out .= ">" . str_replace('`', '', $answers[$randakeys[$j]]) . "</option>\n";
                }
            } else {
                foreach ($letters as $j => $v) {
                    //$out .= "<option value=\"$v\" ";
                    $out .= "<option value=\"$j\" ";
                    if (strcmp($laval, $randakeys[$j]) == 0) {
                        $out .= 'selected="1"';
                    }
                    $out .= ">$v</option>";
                }
            }
            $out .= "</select>&nbsp;<label for=\"qn$qn-$i\">{$qitem['labelHtml']}</label>";
            if ($qitem['separated']) {
                $out .= " <span class=\"choice-media\" data-for=\"qn$qn-$i\">{$qitem['mediaHtml']}</span>";
            }
            $out .= "</li>\n";
        }
        $out .= "</ul>\n";
        $out .= "</div>";

        if (empty($displayformat) || $displayformat != "select") {
            if (!empty($itemperanscol)) {
                $out .= "<div class=spacer>&nbsp;</div>";
            }
            $out .= "<div class=\"match\" $divstyle>\n";
            if (!empty($answertitle)) {
                $out .= "<p class=centered>$answertitle</p>\n";
            }

            // Letters are rendered as real text rather than CSS list markers,
            // since screenreaders don't reliably announce lower-alpha markers
            $out .= "<ul class=\"nomark matchans\">\n";
            $srprefix = '<span class="sr-only">' . _('Choice') . '&nbsp;</span>';
            for ($i = 0; $i < count($randakeys); $i++) {
                if ($ncol > 1 && $i > 0 && $i % $itemperanscol == 0) {
                    $out .= '</ul></div><div class="match"><ul class="nomark matchans">';
                }
                $ansHtml = ChoiceLabelHelper::injectGraphLabels($answers[$randakeys[$i]], _('Choice') . ' ' . $letters[$i]);
                $out .= '<li><span class="matchletter">' . $srprefix . $letters[$i] . '.</span> ' . $ansHtml . "</li>\n";
            }
            $out .= "</ul>";
            $out .= "</div>";
        }
        $out .= "<div class=spacer>&nbsp;</div>";
        $out .= '</div>';
        //$tip = "In each box provided, type the letter (a, b, c, etc.) of the matching answer in the right-hand column";
        if ($displayformat == "select") {
            $tip = _('In each pull-down, select the item that matches with the displayed item');
        } else {
            $tip = _('In each pull-down, select the letter (a, b, c, etc.) of the matching answer in the other list');
        }
        if (!$isConditional) {
            for ($i = 0; $i < count($randqkeys); $i++) {
                if (!empty($matchlist)) {
                    $anss = array_map('trim', explode(' or ', $matchlist[$randqkeys[$i]]));
                    $ansopts = [];
                    foreach ($anss as $v) {
                        $akey = array_search($v, $randakeys);
                        if ($displayformat == "select") {
                            $ansopts[] = $answers[$randakeys[$akey]];
                        } else {
                            $ansopts[] = $letters[$akey];
                        }
                    }
                    if ($displayformat == "select") {
                        $sa .= '<br/>' . implode(' or ', $ansopts);
                    } else if (count($ansopts) > 1) {
                        $sa .= '(' . implode(' or ', $ansopts) . ') ';
                    } else {
                        $sa .= $ansopts[0] . ' ';
                    }
                } else {
                    $akey = array_search($randqkeys[$i], $randakeys);
                    if ($displayformat == "select") {
                        $sa .= '<br/>' . $answers[$randakeys[$akey]];
                    } else {
                        $sa .= $letters[$akey] . " ";
                    }
                }
            }
        }

        // Done!
        $this->answerBox = $out;
        $this->entryTip = $tip;
        $this->correctAnswerForPart = (string) $sa;
        $this->previewLocation = $preview;
    }

    public function getAnswerBox(): string
    {
        return $this->answerBox;
    }

    public function getJsParams(): array
    {
        return $this->jsParams;
    }

    public function getEntryTip(): string
    {
        return $this->entryTip;
    }

    public function getCorrectAnswerForPart(): string
    {
        return $this->correctAnswerForPart;
    }

    public function getPreviewLocation(): string
    {
        return $this->previewLocation;
    }
}
