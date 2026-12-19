<?php

namespace IMathAS\assess2\questions\answerboxes;

require_once __DIR__ . '/AnswerBox.php';
require_once __DIR__ . '/ChoiceLabelHelper.php';

use Sanitize;

class ChoicesAnswerBox implements AnswerBox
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
        $partnum = $this->answerBoxParams->getQuestionPartNumber();
        $la = $this->answerBoxParams->getStudentLastAnswers();
        $options = $this->answerBoxParams->getQuestionWriterVars();
        $colorbox = $this->answerBoxParams->getColorboxKeyword();
        $assessmentId = $this->answerBoxParams->getAssessmentId();
        $isConditional = $this->answerBoxParams->getIsConditional();

        $out = '';
        $tip = '';
        $sa = '';
        $preview = '';
        $style = '';
        $params = [];

        $optionkeys = ['displayformat', 'answer', 'noshuffle', 'readerlabel', 'ansprompt', 'questionstem'];
        foreach ($optionkeys as $optionkey) {
            ${$optionkey} = getOptionVal($options, $optionkey, $multi, $partnum);
        }
        $questions = getOptionVal($options, 'questions', $multi, $partnum, 2);
        if ($multi && !empty($GLOBALS['mqfillinparts'][$partnum])) {
            // part is used in a setupmathquillfillin; must be a select
            $displayformat = 'select';
        }

        if (!is_array($questions)) {
            echo _('Eeek!  $questions is not defined or needs to be an array');
            if ($multi) {
                echo ' ' . sprintf(_('(part %d)'), $partnum);
            }
            $questions = array();
        }

        if ($multi) {$qn = ($qn + 1) * 1000 + $partnum;}
        if ($noshuffle == "last" && count($questions)>0) {
            $randkeys = (array) $RND->array_rand(array_slice($questions, 0, count($questions) - 1), count($questions) - 1);
            $RND->shuffle($randkeys);
            array_push($randkeys, count($questions) - 1);
        } else if ($noshuffle == "all") {
            $randkeys = array_keys($questions);
        } else if (strlen($noshuffle) > 4 && substr($noshuffle, 0, 4) == "last") {
            $n = intval(substr($noshuffle, 4));
            if ($n > count($questions)) {
                $n = count($questions);
            }
            $randkeys = (array) $RND->array_rand(array_slice($questions, 0, count($questions) - $n), count($questions) - $n);
            $RND->shuffle($randkeys);
            for ($i = count($questions) - $n; $i < count($questions); $i++) {
                array_push($randkeys, $i);
            }
        } else {
            $randkeys = (array) $RND->array_rand($questions, count($questions));
            $RND->shuffle($randkeys);
        }
        $_SESSION['choicemap'][$assessmentId][$qn] = $randkeys;
        if (!empty($GLOBALS['inline_choicemap'])) {
            $params['choicemap'] = encryptval($randkeys, $GLOBALS['inline_choicemap']);
        }
        if (isset($GLOBALS['capturechoices'])) {
            $GLOBALS['choicesdata'][$qn] = $questions;
        }
        if (isset($GLOBALS['capturechoiceslivepoll'])) {
            $params['livepoll_choices'] = $questions;
            $params['livepoll_ans'] = $answer;
            $params['livepoll_randkeys'] = $randkeys;
        }

        if ($displayformat == 'column') {$displayformat = '2column';}

        if (substr($displayformat, 1) == 'column') {
            $ncol = $displayformat[0];
            $itempercol = ceil(count($randkeys) / $ncol);
            $displayformat = 'column';
        }

        $arialabel = $this->answerBoxParams->getQuestionIdentifierString() .
            (!empty($readerlabel) ? ' ' . Sanitize::encodeStringForDisplay($readerlabel) : '');

        $preparedChoices = [];
        $hasInteractiveGraphs = false;
        $hasSeparatedNonInteractive = false;
        if ($displayformat != "select") {
            $orderedChoices = [];
            for ($i = 0; $i < count($randkeys); $i++) {
                $orderedChoices[$i] = $questions[$randkeys[$i]];
            }
            $preparedChoices = ChoiceLabelHelper::prepareChoices($orderedChoices, 'alpha', _('Choice'));
            $hasInteractiveGraphs = ChoiceLabelHelper::hasInteractiveGraphs($preparedChoices);
            $hasSeparatedNonInteractive = ChoiceLabelHelper::hasSeparatedNonInteractiveContent($preparedChoices);
        }

        $describedby = [];
        if (!empty($questionstem)) {
            $out .= '<span id="qstem'.$qn.'">'.$questionstem.'</span> ';
            $describedby[] = 'qstem'.$qn;
        }
        if ($hasInteractiveGraphs) {
            $out .= '<span id="qngraphhint'.$qn.'" class="sr-only">' .
                _('Choices include interactive graphs. Press Tab to move to each graph, Enter to explore, or S while on a graph to select its choice.') .
                '</span>';
            $describedby[] = 'qngraphhint'.$qn;
        }
        if ($hasSeparatedNonInteractive) {
            $out .= '<span id="qncontenthint'.$qn.'" class="sr-only">' .
                _('Choices include additional content alongside each option. Use reading mode to review the content for each option before selecting.') .
                '</span>';
            $describedby[] = 'qncontenthint'.$qn;
        }
        $describedbyAttr = !empty($describedby) ? 'aria-describedby="' . implode(' ', $describedby) . '" ' : '';

        if ($displayformat == 'inline') {
            if ($colorbox != '') {$style .= ' class="' . $colorbox . '" ';} else { $style = '';}
            $out .= "<span $style id=\"qnwrap$qn\" role=radiogroup ";
            $out .= $describedbyAttr;
            $out .= 'aria-label="' . $arialabel . '">';
        } else if ($displayformat != 'select') {
            $classes = ['clearfix'];
            if ($colorbox != '') { 
                $classes[] = $colorbox;
            }
            if ($displayformat == 'horiz') {
                $classes[] = 'choicesflexrow';
            }

            $style = 'class="' . implode(' ', $classes) . '" ';
            $out .= "<div $style id=\"qnwrap$qn\" role=radiogroup ";
            $out .= $describedbyAttr;
            $out .= 'aria-label="' . $arialabel . '">';
        }
        if ($displayformat == "select") {
            $msg = '?';
            foreach ($questions as $qv) {
                if (is_array($qv)) {continue;}
                if (mb_strlen(html_entity_decode($qv)) > 3) { //strlen($qv)>2 && !($qv[0]=='&' && $qv[strlen($qv)-1]==';')) {
                    if ($ansprompt != '') {
                        $msg = $ansprompt;
                    } else {
                        $msg = _('Select an answer');
                    }
                    break;
                }
            }
            if ($colorbox != '') {$style .= ' class="' . $colorbox . '" ';} else { $style = '';}
            $out = "<select name=\"qn$qn\" id=\"qn$qn\" $style ";
            $out .= 'aria-label="' . $arialabel . '">';
            $out .= "<option value=\"NA\">$msg</option>\n";
        } else if ($displayformat == "horiz") {

        } else if ($displayformat == "inline") {

        } else if ($displayformat == 'column') {

        } else {
            $out .= '<ul class=nomark>';
        }

        for ($i = 0; $i < count($randkeys); $i++) {
            if ($displayformat == "horiz") {
                $item = $preparedChoices[$i];
                if ($item['separated']) {
                    $out .= "<div class=choice><div class=\"choice-media\" data-for=\"qn$qn-$i\">{$item['mediaHtml']}</div><input type=radio id=\"qn$qn-$i\" name=qn$qn value=$i ";
                    if (($la != '') && ($la == $randkeys[$i])) {$out .= "CHECKED";}
                    $out .= " /><label for=\"qn$qn-$i\">{$item['labelHtml']}</label></div>\n";
                } else {
                    $out .= "<div class=choice><label for=\"qn$qn-$i\">{$item['labelHtml']}</label><br/><input type=radio id=\"qn$qn-$i\" name=qn$qn value=$i ";
                    if (($la != '') && ($la == $randkeys[$i])) {$out .= "CHECKED";}
                    $out .= " /></div>\n";
                }
            } else if ($displayformat == "select") {
                $out .= "<option value=$i ";
                if (($la != '') && ($la != 'NA') && ($la == $randkeys[$i])) {$out .= "selected=1";}
                $out .= ">" . str_replace('`', '', $questions[$randkeys[$i]]) . "</option>\n";
            } else if ($displayformat == "inline") {
                $item = $preparedChoices[$i];
                $out .= "<input type=radio name=qn$qn value=$i id=\"qn$qn-$i\" ";
                if (($la != '') && ($la == $randkeys[$i])) {$out .= "CHECKED";}
                $out .= " /><label for=\"qn$qn-$i\">{$item['labelHtml']}</label>";
                if ($item['separated']) {
                    $out .= " <span class=\"choice-media\" data-for=\"qn$qn-$i\">{$item['mediaHtml']}</span>";
                }
            } else if ($displayformat == 'column') {
                $item = $preparedChoices[$i];
                if ($i % $itempercol == 0) {
                    if ($i > 0) {
                        $out .= '</ul></div>';
                    }
                    $out .= '<div class="match"><ul class=nomark>';
                }
                $out .= "<li><input class=\"unind\" type=radio name=qn$qn value=$i id=\"qn$qn-$i\" ";
                if (($la != '') && ($la == $randkeys[$i])) {$out .= "CHECKED";}
                $out .= " /><label for=\"qn$qn-$i\">{$item['labelHtml']}</label>";
                if ($item['separated']) {
                    $out .= " <span class=\"choice-media\" data-for=\"qn$qn-$i\">{$item['mediaHtml']}</span>";
                }
                $out .= "</li> \n";
            } else {
                $item = $preparedChoices[$i];
                $out .= "<li><input class=\"unind\" type=radio name=qn$qn value=$i id=\"qn$qn-$i\" ";
                if (($la != '') && ($la == $randkeys[$i])) {$out .= "CHECKED";}
                $out .= " /><label for=\"qn$qn-$i\">{$item['labelHtml']}</label>";
                if ($item['separated']) {
                    $out .= " <span class=\"choice-media\" data-for=\"qn$qn-$i\">{$item['mediaHtml']}</span>";
                }
                $out .= "</li> \n";
            }
        }
        if ($displayformat == "horiz") {
            //$out .= "<div class=spacer>&nbsp;</div>\n";
        } else if ($displayformat == "select") {
            $out .= "</select>\n";
        } else if ($displayformat == 'column') {
            $out .= "</ul></div>"; //<div class=spacer>&nbsp;</div>\n";
        } else if ($displayformat == "inline") {

        } else {
            $out .= "</ul>\n";
        }
        if ($displayformat == 'inline') {
            $out .= "</span>";
        } else if ($displayformat != 'select') {
            $out .= "</div>";
        }

        $tip = _('Select the best answer');
        if ($answer !== '' && !is_array($answer) && !$isConditional) {
            $anss = explode(' or ', $answer);
            $sapt = array();
            foreach ($anss as $v) {
                if (isset($questions[intval($v)])) {
                    $sapt[] = $questions[intval($v)];
                } 
            }
            $sa = implode(' or ', $sapt); //$questions[$answer];
        }

        // Done!
        $this->answerBox = $out;
        $this->jsParams = $params;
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
