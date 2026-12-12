<?php

namespace IMathAS\assess2\questions\answerboxes;

require_once __DIR__ . '/AnswerBox.php';

use Sanitize;

class EssayAnswerBox implements AnswerBox
{
    private $answerBoxParams;

    private $answerBox;
    private $jsParams;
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
        $isConditional = $this->answerBoxParams->getIsConditional();

        $out = '';
        $tip = '';
        $sa = '';
        $preview = '';
        $params = [];

        $optionkeys = ['answerboxsize', 'displayformat', 'scoremethod',
            'answer', 'readerlabel'];
        foreach ($optionkeys as $optionkey) {
            ${$optionkey} = getOptionVal($options, $optionkey, $multi, $partnum);
        }

        if ($multi) {$qn = ($qn + 1) * 1000 + $partnum;}

        if (empty($answerboxsize)) {
            if ($displayformat == 'editor') {
                $rows = 8;
            } else {
                $rows = 5;
            }
            $cols = 50;
        } else if (strpos($answerboxsize, ',') > 0) {
            list($rows, $cols) = explode(',', $answerboxsize);
            $rows = intval($rows);
            $cols = intval($cols);
        } else {
            $cols = 50;
            $rows = intval($answerboxsize);
        }
        $nopaste = false;
        if ($displayformat == 'editornopaste') {
            $nopaste = true;
            $displayformat = 'editor';
        }
        if ($displayformat == 'editor') {
            $rows += 5;
        }

        if (!isset($GLOBALS['useeditor'])) { // should be defined, but avoid errors if not
            $GLOBALS['useeditor'] = "noinit";
        }

        if ($GLOBALS['useeditor'] == 'review' || ($GLOBALS['useeditor'] == 'reviewifneeded' && trim($la) == '')) {
            if ($displayformat == 'pre') {
                $la = str_replace(['<','>'],['&lt;','&gt;'], $la);
            } else if ($displayformat != 'editor') {
                $la = preg_replace('/\n/', '<br/>', $la);
            }
            if ($colorbox == '') {
                $out .= '<div class="introtext" id="qnwrap' . $qn . '">';
            } else {
                $out .= '<div class="introtext ' . $colorbox . '" id="qnwrap' . $qn . '">';
            }
            if ($displayformat == 'pre') {
                $out .= '<pre>';
                $out .= $la;
                $out .= '</pre>';
            } else {
                $out .= filter($la);
            }
            
            $out .= "</div>";
        } else {
            $arialabel = $this->answerBoxParams->getQuestionIdentifierString() .
                (!empty($readerlabel) ? ' ' . Sanitize::encodeStringForDisplay($readerlabel) : '');

            if ($rows < 2) {
                $out .= "<input type=\"text\" class=\"text $colorbox\" size=\"$cols\" name=\"qn$qn\" id=\"qn$qn\" value=\"" . Sanitize::encodeStringForDisplay($la) . "\" ";
                $out .= 'aria-label="' . $arialabel . '" />';
            } else {
                if ($colorbox != '') {$out .= '<div class="' . $colorbox . '">';}
                $out .= "<textarea rows=\"$rows\" name=\"qn$qn\" id=\"qn$qn\" ";
                // $la is stored as HTML (via htmLawed). The editor reads the textarea's text as HTML,
                // so it needs the HTML double-encoded; a plain textarea should show the decoded text.
                $useeditor = ($displayformat == 'editor' && $_SESSION['userprefs']['useed'] == 1);
                if ($useeditor) {
                    $out .= "style=\"width:98%;\" class=\"mceEditor\" ";
                } else {
                    $out .= "cols=\"$cols\" ";
                }
                $out .= 'aria-label="' . $arialabel . '" ';
                $out .= sprintf(">%s</textarea>\n", Sanitize::encodeStringForDisplay($la, $useeditor));
                if ($colorbox != '') {$out .= '</div>';}
            }
            if ($displayformat == 'editor' && $_SESSION['userprefs']['useed'] == 1) {
                $params['usetinymce'] = 1;
                if ($nopaste) {
                    $params['nopaste'] = 1;
                }
            }
        }
        $tip .= _('Enter your answer as text.  This question is not automatically graded.');
        if (is_scalar($answer) && !$isConditional) {
            $sa .= $answer;
        }

        if ($scoremethod == 'takeanythingorblank') {
            $params['submitblank'] = 1;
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
