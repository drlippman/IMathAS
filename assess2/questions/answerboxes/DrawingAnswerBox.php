<?php

namespace IMathAS\assess2\questions\answerboxes;

require_once __DIR__ . '/AnswerBox.php';

use Sanitize;

class DrawingAnswerBox implements AnswerBox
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
        global $RND, $myrights, $useeqnhelper, $showtips, $imasroot, $staticroot;

        $anstype = $this->answerBoxParams->getAnswerType();
        $qn = $this->answerBoxParams->getQuestionNumber();
        $multi = $this->answerBoxParams->getIsMultiPartQuestion();
        $isConditional = $this->answerBoxParams->getIsConditional();
        $partnum = $this->answerBoxParams->getQuestionPartNumber();
        $la = $this->answerBoxParams->getStudentLastAnswers();
        $options = $this->answerBoxParams->getQuestionWriterVars();
        $colorbox = $this->answerBoxParams->getColorboxKeyword();

        $out = '';
        $tip = '';
        $sa = '';
        $preview = '';
        $params = [];

        $optionkeys = ['grid', 'snaptogrid', 'answerformat', 'readerlabel'];
        foreach ($optionkeys as $optionkey) {
            ${$optionkey} = getOptionVal($options, $optionkey, $multi, $partnum);
        }
        $optionkeys = ['answers','background'];
        foreach ($optionkeys as $optionkey) {
            ${$optionkey} = getOptionVal($options, $optionkey, $multi, $partnum, 1);
        }

        if (!is_array($answers)) {
            settype($answers, "array");
        }
        $answers = array_map('clean', $answers);
        if (empty($snaptogrid)) {
            $snaptogrid = 0;
        } else {
            $snapparts = explode(':', $snaptogrid);
            $snapparts = array_map('evalbasic', $snapparts);
            $snaptogrid = implode(':', $snapparts);
        }
        if ($multi) {$qn = ($qn + 1) * 1000 + $partnum;}
        $imgborder = 5;

        if (empty($answerformat)) {
            $answerformat = array('line', 'dot', 'opendot');
        } else if (!is_array($answerformat)) {
            $answerformat = array_map('trim', explode(',', $answerformat));
        }
        // piecewise: adds endpoint tools to restrict the domain of twopoint curves
        $piecewise = false;
        if ($answerformat[0] == 'twopoint' && ($pwloc = array_search('piecewise', $answerformat)) !== false) {
            $piecewise = true;
            array_splice($answerformat, $pwloc, 1);
            if (!empty($GLOBALS['inQuestionTesting']) &&
                (in_array('lineseg', $answerformat) || in_array('ray', $answerformat))
            ) {
                echo _('Warning: lineseg and ray should not be used with piecewise; in piecewise mode, restricted-domain lines in $answers are scored as full lines with the endpoints scored as dots, so lineseg or ray drawings will not match them.');
            }
        }

        if ($answerformat[0] == 'numberline') {
            $settings = array(-5, 5, 0, 0, 1, 0, 300, 50, "", "");
            $locky = 1;
            if (count($answerformat) == 1) {
                $answerformat[] = "lineseg";
                $answerformat[] = "dot";
                $answerformat[] = "opendot";
            }
        } else {
            $settings = array(-5, 5, -5, 5, 1, 1, 300, 300, "", "");
            $locky = 0;
        }
        if (!empty($grid)) {
            if (!is_array($grid)) {
                $grid = array_map('trim', explode(',', $grid));
            } else if (strpos($grid[0], ',') !== false) { //forgot to set as multipart?
                $grid = array();
            }
            for ($i = 0; $i < count($grid); $i++) {
                if ($grid[$i] != '') {
                    if (strpos($grid[$i], ':') !== false) {
                        $pts = explode(':', $grid[$i]);
                        foreach ($pts as $k => $v) {
                            if ($v[0] === "h") {
                                $pts[$k] = ($k<2) ? "h" . self::evalGridValue(substr($v, 1)) : $v;
                            } else {
                                $pts[$k] = ($k<2) ? self::evalGridValue($v) : $v;
                            }
                        }
                        $settings[$i] = implode(':', $pts);
                    } else {
                        $settings[$i] = self::evalGridValue($grid[$i]);
                    }
                }
            }

            $origxmin = $settings[0];
            if (strpos($settings[0], '0:') === 0) {
                $settings[0] = substr($settings[0], 2);
            }
            $origymin = $settings[2];
            if (strpos($settings[2], '0:') === 0) {
                $settings[2] = substr($settings[2], 2);
            }
            // a fraction or pi label step, like "pi/2" or "1/4": keep it as written so showplot
            // draws fraction labels; the grid step stays the evaluated number
            foreach ([4, 5] as $i) {
                if (!isset($grid[$i])) {
                    continue;
                }
                $rawlbl = trim(explode(':', $grid[$i])[0]);
                if ($rawlbl !== '' && $rawlbl[0] !== 'h' &&
                    (strpos($rawlbl, '/') !== false || strpos($rawlbl, 'pi') !== false)
                ) {
                    $pts = explode(':', $settings[$i]);
                    if (count($pts) == 1) {
                        $pts[1] = $pts[0];
                    }
                    $pts[0] = $rawlbl;
                    $settings[$i] = implode(':', $pts);
                }
            }
        } else {
            $origxmin = $settings[0];
            $origymin = $settings[2];
        }
        $settings[6] = intval($settings[6]);
        $settings[7] = intval($settings[7]);
        if (empty($background)) {$background = '';}

        if ($answerformat[0] == 'numberline') {
            $settings[2] = 0;
            $origymin = 0;
            $settings[3] = 0;
            if (strpos($settings[4], ':') !== false) {
                $settings[4] = explode(':', $settings[4]);
                if ($settings[4][0][0] == 'h') {
                    $sclinglbl = substr($settings[4][0], 1) . ':0:off';
                } else {
                    $sclinglbl = $settings[4][0];
                }
                $sclinggrid = $settings[4][1];
            } else {
                $sclinglbl = $settings[4];
                if ($sclinglbl > 1 && $sclinglbl < 6 && ($settings[1] - $settings[0]) < 10 * $sclinglbl) {
                    $sclinggrid = 1;
                } else {
                    $sclinggrid = 0;
                }

            }
        } else {
            $xname = '';
            $yname = '';
            if (strpos($settings[4], ':') !== false) {
                $settings[4] = explode(':', $settings[4]);
                $xlbl = $settings[4][0];
                $xgrid = $settings[4][1];
                if (count($settings[4])>2) {
                    $xname = $settings[4][2];
                }
            } else {
                $xlbl = $settings[4];
                $xgrid = $settings[4];
            }
            if (strpos($settings[5], ':') !== false) {
                $settings[5] = explode(':', $settings[5]);
                $ylbl = $settings[5][0];
                $ygrid = $settings[5][1];
                if (count($settings[5])>2) {
                    $yname = $settings[5][2];
                }
            } else {
                $ylbl = $settings[5];
                $ygrid = $settings[5];
            }
            $sclinglbl = "$xlbl:$ylbl";
            if ($xname != '' || $yname != '') {
                $sclinglbl .= ":$xname:$yname";
            }
            $sclinggrid = "$xgrid:$ygrid";
        }
        
        if ($snaptogrid !== 0) {
            list($newwidth, $newheight) = getsnapwidthheight($settings[0], $settings[1], $settings[2], $settings[3], $settings[6], $settings[7], $snaptogrid);
            if (abs($newwidth - $settings[6]) / $settings[6] < .1) {
                $settings[6] = $newwidth;
            }
            if (abs($newheight - $settings[7]) / $settings[7] < .1) {
                $settings[7] = $newheight;
            }
        }
        $livepoll = isset($GLOBALS['capturedrawinit']);
        // Combined mouse + keyboard entry (switchable client-side), except in
        // livepoll, and when graphs are text-only (then keyboard entry only).
        $dual = !$livepoll && $_SESSION['graphdisp'] > 0;
        $kbonly = !$livepoll && $_SESSION['graphdisp'] == 0;
        $startkb = (($_SESSION['userprefs']['drawentry'] ?? 1) == 0);
        if ($livepoll && $_SESSION['userprefs']['drawentry'] == 1 && $_SESSION['graphdisp'] == 0) {
            //can't imagine why someone would pick this, but if they do, need to set graphdisp to 2 temporarily
            $revertgraphdisp = true;
            $_SESSION['graphdisp'] = 2;
        } else {
            $revertgraphdisp = false;
        }
        if (!is_array($background) && substr($background, 0, 5) == "draw:") {
            $plot = showplot("", $origxmin, $settings[1], $origymin, $settings[3], $sclinglbl, $sclinggrid, $settings[6], $settings[7]);
            $altloc = strpos($background, 'alt:');
            if ($_SESSION['graphdisp'] > 0) {
                $insat = strpos($plot, ');', strpos($plot, 'axes')) + 2;
                if ($altloc === false) {
                    $drawcmd = substr($background, 5);
                } else {
                    $drawcmd = substr($background, 5, $altloc-5);
                }
                $plot = substr($plot, 0, $insat) . Sanitize::encodeStringForDisplay(str_replace("'", '"', $drawcmd)) . substr($plot, $insat);
            } else {
                if ($altloc === false) {
                    $plot .= _('Background drawing is generated by this script: ') . substr($background, 5);
                } else {
                    $plot = substr($background, $altloc + 4);
                }
            }
        } else if (!is_array($background) && $background == 'none') {
            $plot = showasciisvg("initPicture(0,10,0,10);", $settings[6], $settings[7]);
        } else if (!is_array($background) && $background == 'transparent') {
            $plot = '';  
        } else {
            $plot = showplot($background, $origxmin, $settings[1], $origymin, $settings[3], $sclinglbl, $sclinggrid, $settings[6], $settings[7]);
        }

        if ($settings[8] != "") {
        }

        $dotline = 0;
        $a11yinfo = '';
        $out .= '<div class="' . $colorbox . '" id="qnwrap' . $qn . '">';
        //$bg = getgraphfilename($plot);
        $bg = preg_replace('/.*script=\'(.*?[^\\\\])\'.*/', '$1', $plot);
        // the script attribute is HTML encoded; the JS sets it as an attribute value, so decode it
        $bg = html_entity_decode((string) $bg, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        if (isset($GLOBALS['hidedrawcontrols'])) {
            $out .= $plot;
        } else {
            $out .= '<p class="sr-only">' . $this->answerBoxParams->getQuestionIdentifierString() .
                (!empty($readerlabel) ? ' ' . Sanitize::encodeStringForDisplay($readerlabel) : '') . '</p>';
            if ($dual) {
                // must be captured before the toolbar code below modifies $answerformat
                $a11yinfo = implode(',', $answerformat);
                if ($piecewise) {
                    $a11yinfo .= ',piecewise';
                }
            }
            if ($kbonly || ($livepoll && $_SESSION['userprefs']['drawentry'] == 0)) { //accessible entry
                $def = 0;
                $a11yinfo = implode(',', $answerformat);
                if ($piecewise) {
                    $a11yinfo .= ',piecewise';
                }
                if ($_SESSION['graphdisp'] == 0) {
                    $a11yinfo .= ',noprev';
                }
                $out .= '<p>' . _('Graphing window to add drawings to:') . '</p>';
                if ($_SESSION['graphdisp'] > 0) {
                    $plot = str_replace('<embed', '<embed data-nomag=1', $plot); //hide mag
                    //overlay canvas over SVG.
                    if (empty($background)) {
                        // empty background isn't explorable, so need to force generation of text alternative to put in sr-only
                        $tempgraphdisp = $_SESSION['graphdisp'];
                        $_SESSION['graphdisp'] = 0;
                        $graphwindow = showplot($background, $origxmin, $settings[1], $origymin, $settings[3], $sclinglbl, $sclinggrid, $settings[6], $settings[7]);
                        $_SESSION['graphdisp'] = $tempgraphdisp;
                        $out .= '<div class="sr-only">' . Sanitize::outgoingHtml($graphwindow) . '</div>';
                    }
                    $out .= '<div class="drawcanvas" style="position:relative;width:' . $settings[6] . 'px;height:' . $settings[7] . 'px">';
                    $out .= '<div class="canvasbg" style="position:absolute;top:0px;left:0px;">' . $plot . '</div>';
                    $out .= '<div class="drawcanvasholder" style="position:relative;top:0;left:0;z-index:2">';
                    $out .= "<canvas id=\"canvas$qn\" width=\"{$settings[6]}\" height=\"{$settings[7]}\"></canvas>";
                    $out .= '</div></div>';    
                } else {
                    $out .= '<p>' . Sanitize::outgoingHtml($plot) . '</p>';
                }
                $out .= '<p tabindex="-1">' . _('Elements to draw:') . '</p>';
                $out .= '<ul class="a11ydraw" id="a11ydraw' . $qn . '"></ul>';
                $out .= '<p class="empty-state">' . _('No elements have been added yet') . '</p>';
                $out .= '<p><label>' . _('Add new drawing element');
                $out .= ': <select id="a11ydrawnew' . $qn . '"></select></label> ';
                $out .= '<button type="button" class="a11ydrawadd" data-qn="' . $qn . '">' . _('Add') . '</button></p>';
                if ($answerformat[0] == "polygon") {
                    $dotline = 1;
                } else if ($answerformat[0] == "closedpolygon") {
                    $answerformat[0] = "polygon";
                    $dotline = 2;
                }
                
            } else {
                if ($dual) {
                    $out .= '<div class="drawdual" id="drawdual' . $qn . '" data-mode="' . ($startkb ? 'kb' : 'mouse') . '">';
                    if (empty($background)) {
                        // empty background isn't explorable, so force generation of text alternative in sr-only
                        $tempgraphdisp = $_SESSION['graphdisp'];
                        $_SESSION['graphdisp'] = 0;
                        $graphwindow = showplot($background, $origxmin, $settings[1], $origymin, $settings[3], $sclinglbl, $sclinggrid, $settings[6], $settings[7]);
                        $_SESSION['graphdisp'] = $tempgraphdisp;
                        $out .= '<div class="sr-only">' . Sanitize::outgoingHtml($graphwindow) . '</div>';
                    } else {
                        $out .= '<div class="sr-only">' . _('Graph to adding drawings to:') . '</div>';
                    }
                }
                $plot = str_replace('<embed', '<embed data-nomag=1', $plot); //hide mag
                //overlay canvas over SVG.
                $out .= '<div class="drawcanvas" style="position:relative;width:' . $settings[6] . 'px;height:' . $settings[7] . 'px">';
                $out .= '<div class="canvasbg" style="position:absolute;top:0px;left:0px;">' . $plot . '</div>';
                $out .= '<div class="drawcanvasholder" style="position:relative;top:0;left:0;z-index:2">';
                $out .= "<canvas id=\"canvas$qn\" width=\"{$settings[6]}\" height=\"{$settings[7]}\"></canvas>";
                $out .= '</div></div>';

                if ($dual) {
                    // bar holds the mode toggle (always visible) and the mouse toolbar
                    $kbicon = $staticroot . '/img/drawkb.svg';
                    $mouseicon = $staticroot . '/img/drawmouse.svg';
                    $btnlabel = $startkb ? _('Switch to mouse drawing') : _('Switch to keyboard entry');
                    $btnclass = $startkb ? '' : ' sr-only showonfocus';
                    $out .= '<div class="drawbar" style="display:flex;align-items:center;gap:8px">';
                    $out .= '<button type="button" class="drawmodebtn' . $btnclass . '" data-qn="' . $qn . '"' .
                        ' data-kbicon="' . Sanitize::encodeStringForDisplay($kbicon) . '"' .
                        ' data-mouseicon="' . Sanitize::encodeStringForDisplay($mouseicon) . '"' .
                        ' aria-label="' . Sanitize::encodeStringForDisplay($btnlabel) . '"' .
                        ' title="' . Sanitize::encodeStringForDisplay($btnlabel) . '">' .
                        '<img src="' . Sanitize::encodeStringForDisplay($startkb ? $mouseicon : $kbicon) . '" alt="" width="20" height="20"/></button>';
                    // toolbar is mouse-only, so hide it from screenreaders
                    $out .= '<div class="drawmouse" aria-hidden="true"' . ($startkb ? ' hidden' : '') . '>';
                }
                $out .= "<div><span id=\"drawtools$qn\" class=\"drawtools\">";
                $out .= "<span data-drawaction=\"clearcanvas\" data-qn=\"$qn\">" . _('Clear All') . "</span> ";
                //if ($answerformat[0]=='freehand' && count($answerformat)==1) {
                //    $out .= "<span onclick=\"imathasDraw.clearlastline($qn)\">" . _('Clear Last') . "</span> ";
                //}
                $out .= _('Draw:') . " ";
                if ($answerformat[0] == 'inequality') {
                    $def = 10;
                    if (in_array('both', $answerformat)) {
                        $out .= "<img src=\"$staticroot/img/tpsvg/tpineq.svg\" data-drawaction=\"settool\" data-qn=\"$qn\" data-val=\"10\" class=\"sel\" alt=\"Linear inequality, solid line\"/>";
                        $out .= "<img src=\"$staticroot/img/tpsvg/tpineqdash.svg\" data-drawaction=\"settool\" data-qn=\"$qn\" data-val=\"10.2\" alt=\"Linear inequality, dashed line\"/>";
                        $out .= "<img src=\"$staticroot/img/tpsvg/tpineqparab.svg\" data-drawaction=\"settool\" data-qn=\"$qn\" data-val=\"10.3\" alt=\"Quadratic inequality, solid line\"/>";
                        $out .= "<img src=\"$staticroot/img/tpsvg/tpineqparabdash.svg\" data-drawaction=\"settool\" data-qn=\"$qn\" data-val=\"10.4\" alt=\"Quadratic inequality, dashed line\"/>";
                        $def = 10;
                    }
                    if (count($answerformat) == 1 || in_array('line', $answerformat)) {
                        $out .= "<img src=\"$staticroot/img/tpsvg/tpineq.svg\" data-drawaction=\"settool\" data-qn=\"$qn\" data-val=\"10\" class=\"sel\" alt=\"Linear inequality, solid line\"/>";
                        $out .= "<img src=\"$staticroot/img/tpsvg/tpineqdash.svg\" data-drawaction=\"settool\" data-qn=\"$qn\" data-val=\"10.2\" alt=\"Linear inequality, dashed line\"/>";
                        if (count($answerformat) == 1 || $answerformat[1] == 'line') {
                            $def = 10;
                        }
                    }
                    if (in_array('parab', $answerformat)) {
                        $out .= "<img src=\"$staticroot/img/tpsvg/tpineqparab.svg\" data-drawaction=\"settool\" data-qn=\"$qn\" data-val=\"10.3\" class=\"sel\" alt=\"Quadratic inequality, solid line\"/>";
                        $out .= "<img src=\"$staticroot/img/tpsvg/tpineqparabdash.svg\" data-drawaction=\"settool\" data-qn=\"$qn\" data-val=\"10.4\" alt=\"Quadratic inequality, dashed line\"/>";
                        if ($answerformat[1] == 'parab') {
                            $def = 10.3;
                        }
                    }
                    if (in_array('abs', $answerformat)) {
                        $out .= "<img src=\"$staticroot/img/tpsvg/tpineqabs.svg\" data-drawaction=\"settool\" data-qn=\"$qn\" data-val=\"10.5\" class=\"sel\" alt=\"Absolute Value inequality, solid line\"/>";
                        $out .= "<img src=\"$staticroot/img/tpsvg/tpineqabsdash.svg\" data-drawaction=\"settool\" data-qn=\"$qn\" data-val=\"10.6\" alt=\"Absolute Value inequality, dashed line\"/>";
                        if ($answerformat[1] == 'abs') {
                            $def = 10.5;
                        }
                    }

                } else if ($answerformat[0] == 'twopoint') {
                    $def = 5;
                    if (count($answerformat) == 1 || in_array('line', $answerformat)) {
                        $out .= "<img src=\"$staticroot/img/tpsvg/tpline.svg\" data-drawaction=\"settool\" data-qn=\"$qn\" data-val=\"5\" ";
                        if (count($answerformat) == 1 || $answerformat[1] == 'line') {$out .= 'class="sel" ';
                            $def = 5;}
                        $out .= ' alt="Line"/>';
                    }
                    if (in_array('dashedline', $answerformat)) {
                        $out .= "<img src=\"$staticroot/img/tpsvg/tplinedash.svg\" data-drawaction=\"settool\" data-qn=\"$qn\" data-val=\"5.1\" ";
                        if (count($answerformat) > 1 && $answerformat[1] == 'dashedline') {$out .= 'class="sel" ';
                            $def = 5.1;}
                        $out .= ' alt="Dashed Line"/>';
                    }
                    //$out .= "<img src=\"$staticroot/img/tpsvg/tpline2.svg\" onclick=\"settool(this,$qn,5.2)\"/>";
                    if (in_array('lineseg', $answerformat)) {
                        $out .= "<img src=\"$staticroot/img/tpsvg/tpline3.svg\" data-drawaction=\"settool\" data-qn=\"$qn\" data-val=\"5.3\" ";
                        if (count($answerformat) > 1 && $answerformat[1] == 'lineseg') {$out .= 'class="sel" ';
                            $def = 5.3;}
                        $out .= ' alt="Line segment"/>';
                    }
                    if (in_array('ray', $answerformat)) {
                        $out .= "<img src=\"$staticroot/img/tpsvg/tpline2.svg\" data-drawaction=\"settool\" data-qn=\"$qn\" data-val=\"5.2\" ";
                        if (count($answerformat) > 1 && $answerformat[1] == 'ray') {$out .= 'class="sel" ';
                            $def = 5.2;}
                        $out .= ' alt="Ray"/>';
                    }
                    if (in_array('vector', $answerformat)) {
                        $out .= "<img src=\"$staticroot/img/tpsvg/tpvec.svg\" data-drawaction=\"settool\" data-qn=\"$qn\" data-val=\"5.4\" ";
                        if (count($answerformat) > 1 && $answerformat[1] == 'vector') {$out .= 'class="sel" ';
                            $def = 5.4;}
                        $out .= ' alt="Vector"/>';
                    }
                    if (count($answerformat) == 1 || in_array('parab', $answerformat)) {
                        $out .= "<img src=\"$staticroot/img/tpsvg/tpparab.svg\" data-drawaction=\"settool\" data-qn=\"$qn\" data-val=\"6\" ";
                        if (count($answerformat) > 1 && $answerformat[1] == 'parab') {$out .= 'class="sel" ';
                            $def = 6;}
                        $out .= ' alt="Parabola"/>';
                    }
                    if (in_array('3pointparab', $answerformat)) {
                        $out .= "<img src=\"$staticroot/img/tpsvg/tp3pparab.svg\" data-drawaction=\"settool\" data-qn=\"$qn\" data-val=\"6.7\" ";
                        if (count($answerformat) > 1 && $answerformat[1] == '3pointparab') {$out .= 'class="sel" ';
                            $def = 6.7;}
                        $out .= ' alt="3 Point Parabola"/>';
                    }
                    if (in_array('horizparab', $answerformat)) {
                        $out .= "<img src=\"$staticroot/img/tpsvg/tphorizparab.svg\" data-drawaction=\"settool\" data-qn=\"$qn\" data-val=\"6.1\" ";
                        if (count($answerformat) > 1 && $answerformat[1] == 'horizparab') {$out .= 'class="sel" ';
                            $def = 6.1;}
                        $out .= ' alt="Horizontal parabola"/>';
                    }
                    if (in_array('halfparab', $answerformat)) {
                        $out .= "<img src=\"$staticroot/img/tpsvg/tphalfparab.svg\" data-drawaction=\"settool\" data-qn=\"$qn\" data-val=\"6.2\" ";
                        if (count($answerformat) > 1 && $answerformat[1] == 'halfparab') {$out .= 'class="sel" ';
                            $def = 6.2;}
                        $out .= ' alt="Half Parabola"/>';
                    }
                    if (in_array('cubic', $answerformat)) {
                        $out .= "<img src=\"$staticroot/img/tpsvg/tpcubic.svg\" data-drawaction=\"settool\" data-qn=\"$qn\" data-val=\"6.3\" ";
                        if (count($answerformat) > 1 && $answerformat[1] == 'cubic') {$out .= 'class="sel" ';
                            $def = 6.3;}
                        $out .= ' alt="Cubic"/>';
                    }
                    if (in_array('sqrt', $answerformat)) {
                        $out .= "<img src=\"$staticroot/img/tpsvg/tpsqrt.svg\" data-drawaction=\"settool\" data-qn=\"$qn\" data-val=\"6.5\" ";
                        if (count($answerformat) > 1 && $answerformat[1] == 'sqrt') {$out .= 'class="sel" ';
                            $def = 6.5;}
                        $out .= ' alt="Square root"/>';
                    }
                    if (in_array('cuberoot', $answerformat)) {
                        $out .= "<img src=\"$staticroot/img/tpsvg/tpcuberoot.svg\" data-drawaction=\"settool\" data-qn=\"$qn\" data-val=\"6.6\" ";
                        if (count($answerformat) > 1 && $answerformat[1] == 'cuberoot') {$out .= 'class="sel" ';
                            $def = 6.6;}
                        $out .= ' alt="Cube Root"/>';
                    }
                    if (count($answerformat) == 1 || in_array('abs', $answerformat)) {
                        $out .= "<img src=\"$staticroot/img/tpsvg/tpabs.svg\" data-drawaction=\"settool\" data-qn=\"$qn\" data-val=\"8\" ";
                        if (count($answerformat) > 1 && $answerformat[1] == 'abs') {$out .= 'class="sel" ';
                            $def = 8;}
                        $out .= ' alt="Absolute value"/>';
                    }
                    if (in_array('rational', $answerformat)) {
                        $out .= "<img src=\"$staticroot/img/tpsvg/tprat.svg\" data-drawaction=\"settool\" data-qn=\"$qn\" data-val=\"8.2\" ";
                        if (count($answerformat) > 1 && $answerformat[1] == 'rational') {$out .= 'class="sel" ';
                            $def = 8.2;}
                        $out .= ' alt="Rational"/>';
                    }
                    if (in_array('exp', $answerformat)) {
                        $out .= "<img src=\"$staticroot/img/tpsvg/tpexp.svg\" data-drawaction=\"settool\" data-qn=\"$qn\" data-val=\"8.3\" ";
                        if (count($answerformat) > 1 && $answerformat[1] == 'exp') {$out .= 'class="sel" ';
                            $def = 8.3;}
                        $out .= ' alt="Exponential"/>';
                    }
                    if (in_array('genexp', $answerformat)) {
                        $out .= "<img src=\"$staticroot/img/tpsvg/tpgenexp.svg\" data-drawaction=\"settool\" data-qn=\"$qn\" data-val=\"8.5\" ";
                        if (count($answerformat) > 1 && $answerformat[1] == 'genexp') {$out .= 'class="sel" ';
                            $def = 8.5;}
                        $out .= ' alt="General Exponential"/>';
                    }
                    if (in_array('log', $answerformat)) {
                        $out .= "<img src=\"$staticroot/img/tpsvg/tplog.svg\" data-drawaction=\"settool\" data-qn=\"$qn\" data-val=\"8.4\" ";
                        if (count($answerformat) > 1 && $answerformat[1] == 'log') {$out .= 'class="sel" ';
                            $def = 8.4;}
                        $out .= ' alt="Logarithm"/>';
                    }
                    if (in_array('genlog', $answerformat)) {
                        $out .= "<img src=\"$staticroot/img/tpsvg/tpgenlog.svg\" data-drawaction=\"settool\" data-qn=\"$qn\" data-val=\"8.6\" ";
                        if (count($answerformat) > 1 && $answerformat[1] == 'genlog') {$out .= 'class="sel" ';
                            $def = 8.6;}
                        $out .= ' alt="General Logarithm"/>';
                    }

                    if (count($answerformat) == 1 || in_array('circle', $answerformat)) {
                        $out .= "<img src=\"$staticroot/img/tpsvg/tpcirc.svg\" data-drawaction=\"settool\" data-qn=\"$qn\" data-val=\"7\" ";
                        if (count($answerformat) > 1 && $answerformat[1] == 'circle') {$out .= 'class="sel" ';
                            $def = 7;}
                        $out .= ' alt="Circle"/>';
                    }
                    if (in_array('ellipse', $answerformat)) {
                        $out .= "<img src=\"$staticroot/img/tpsvg/tpellipse.svg\" data-drawaction=\"settool\" data-qn=\"$qn\" data-val=\"7.2\" ";
                        if (count($answerformat) > 1 && $answerformat[1] == 'ellipse') {$out .= 'class="sel" ';
                            $def = 7.2;}
                        $out .= ' alt="Ellipse"/>';
                    }
                    if (in_array('hyperbola', $answerformat)) {
                        $out .= "<img src=\"$staticroot/img/tpsvg/tpverthyper.svg\" data-drawaction=\"settool\" data-qn=\"$qn\" data-val=\"7.4\" ";
                        if (count($answerformat) > 1 && $answerformat[1] == 'hyperbola') {$out .= 'class="sel" ';
                            $def = 7.4;}
                        $out .= ' alt="Vertical hyperbola"/>';
                        $out .= "<img src=\"$staticroot/img/tpsvg/tphorizhyper.svg\" data-drawaction=\"settool\" data-qn=\"$qn\" data-val=\"7.5\" ";
                        $out .= ' alt="Horizontal hyperbola"/>';
                    }
                    if (in_array('rect', $answerformat)) {
                        $out .= "<img src=\"$staticroot/img/tpsvg/tprect.svg\" data-drawaction=\"settool\" data-qn=\"$qn\" data-val=\"5.9\" ";
                        if (count($answerformat) > 1 && $answerformat[1] == 'rect') {$out .= 'class="sel" ';
                            $def = 5.9;}
                        $out .= ' alt="Rectangle"/>';
                    }
                    if (in_array('trapapprox', $answerformat)) {
                        $out .= "<img src=\"$staticroot/img/tpsvg/tptrapa.svg\" data-drawaction=\"settool\" data-qn=\"$qn\" data-val=\"5.8\" ";
                        if (count($answerformat) > 1 && $answerformat[1] == 'trapapprox') {$out .= 'class="sel" ';
                            $def = 5.8;}
                        $out .= ' alt="Trapezoid"/>';
                    }
                    if (in_array('trig', $answerformat)) {
                        $out .= "<img src=\"$staticroot/img/tpsvg/tpcos.svg\" data-drawaction=\"settool\" data-qn=\"$qn\" data-val=\"9\" ";
                        if (count($answerformat) > 1 && $answerformat[1] == 'trig') {$out .= 'class="sel" ';
                            $def = 9;}
                        $out .= ' alt="Cosine"/>';
                        $out .= "<img src=\"$staticroot/img/tpsvg/tpsin.svg\" data-drawaction=\"settool\" data-qn=\"$qn\" data-val=\"9.1\" alt=\"Sine\"/>";
                    }
                    if (in_array('tan', $answerformat)) {
                        $out .= "<img src=\"$staticroot/img/tpsvg/tptan.svg\" data-drawaction=\"settool\" data-qn=\"$qn\" data-val=\"9.2\" ";
                        if (count($answerformat) > 1 && $answerformat[1] == 'tan') {$out .= 'class="sel" ';
                            $def = 9.2;}
                        $out .= ' alt="Tangent"/>';
                    }
                    if (in_array('sec', $answerformat)) {
                        $out .= "<img src=\"$staticroot/img/tpsvg/tpsec.svg\" data-drawaction=\"settool\" data-qn=\"$qn\" data-val=\"9.3\" ";
                        if (count($answerformat) > 1 && $answerformat[1] == 'sec') {$out .= 'class="sel" ';
                            $def = 9.3;}
                        $out .= ' alt="Secant"/>';
                    }
                    if (count($answerformat) == 1 || in_array('dot', $answerformat)) {
                        $out .= "<img src=\"$staticroot/img/tpsvg/tpdot.svg\" data-drawaction=\"settool\" data-qn=\"$qn\" data-val=\"1\" ";
                        if (count($answerformat) > 1 && $answerformat[1] == 'dot') {$out .= 'class="sel" ';
                            $def = 1;}
                        $out .= ' alt="Dot"/>';
                    }
                    if (in_array('opendot', $answerformat)) {
                        $out .= "<img src=\"$staticroot/img/tpsvg/tpodot.svg\" data-drawaction=\"settool\" data-qn=\"$qn\" data-val=\"2\" ";
                        if (count($answerformat) > 1 && $answerformat[1] == 'opendot') {$out .= 'class="sel" ';
                            $def = 2;}
                        $out .= ' alt="Open dot"/>';
                    }
                    if (in_array('triangledot', $answerformat)) {
                        $out .= "<img src=\"$staticroot/img/tpsvg/tptridot.svg\" data-drawaction=\"settool\" data-qn=\"$qn\" data-val=\"4.1\" ";
                        if (count($answerformat) > 1 && $answerformat[1] == 'triangledot') {$out .= 'class="sel" ';
                            $def = 4.1;}
                        $out .= ' alt="Triangle marker"/>';
                    }
                    if (in_array('squaredot', $answerformat)) {
                        $out .= "<img src=\"$staticroot/img/tpsvg/tpsqdot.svg\" data-drawaction=\"settool\" data-qn=\"$qn\" data-val=\"4.2\" ";
                        if (count($answerformat) > 1 && $answerformat[1] == 'squaredot') {$out .= 'class="sel" ';
                            $def = 4.2;}
                        $out .= ' alt="Square marker"/>';
                    }
                    if ($piecewise) {
                        $out .= "<img src=\"$staticroot/img/tpsvg/tpendclosed.svg\" data-drawaction=\"settool\" data-qn=\"$qn\" data-val=\"11.1\" ";
                        $out .= 'alt="' . _('Closed endpoint') . '" title="' . _('Closed endpoint: click a graph to end it there. Drag the arrow to choose which part to keep') . '"/>';
                        $out .= "<img src=\"$staticroot/img/tpsvg/tpendopen.svg\" data-drawaction=\"settool\" data-qn=\"$qn\" data-val=\"11.2\" ";
                        $out .= 'alt="' . _('Open endpoint') . '" title="' . _('Open endpoint: click a graph to end it there. Drag the arrow to choose which part to keep') . '"/>';
                    }
                } else if ($answerformat[0] == 'numberline') {
                    $def = 0.5;
                    if (in_array('lineseg', $answerformat)) {
                        $out .= "<img src=\"$staticroot/img/tpsvg/numlines.svg\" data-drawaction=\"settool\" data-qn=\"$qn\" data-val=\"0.5\" ";
                        if (count($answerformat) == 1 || $answerformat[1] == 'lineseg') {$out .= 'class="sel" ';
                            $def = 0.5;}
                        $out .= ' alt="Line segments and rays" title="Line segments and rays"/>';
                    }
                    if (count($answerformat) == 1 || in_array('dot', $answerformat)) {
                        $out .= "<img src=\"$staticroot/img/tpsvg/tpdot.svg\" data-drawaction=\"settool\" data-qn=\"$qn\" data-val=\"1\" ";
                        if (count($answerformat) > 1 && $answerformat[1] == 'dot') {$out .= 'class="sel" ';
                            $def = 1;}
                        $out .= ' alt="Closed dot" title="Closed dot"/>';
                    }
                    if (in_array('opendot', $answerformat)) {
                        $out .= "<img src=\"$staticroot/img/tpsvg/tpodot.svg\" data-drawaction=\"settool\" data-qn=\"$qn\" data-val=\"2\" ";
                        if (count($answerformat) > 1 && $answerformat[1] == 'opendot') {$out .= 'class="sel" ';
                            $def = 2;}
                        $out .= ' alt="Open dot" title="Open dot"/>';
                    }
                } else {
                    if ($answerformat[0] == 'numberline') {
                        array_shift($answerformat);
                    }
                    for ($i = 0; $i < count($answerformat); $i++) {
                        if ($i == 0) {
                            $out .= '<span class="sel" ';
                        } else {
                            $out .= '<span ';
                        }
                        if ($answerformat[$i] == 'line') {
                            $out .= "data-drawaction=\"settool\" data-qn=\"$qn\" data-val=\"0\">" . _('Line') . "</span>";
                        } else if ($answerformat[$i] == 'lineseg') {
                            $out .= "data-drawaction=\"settool\" data-qn=\"$qn\" data-val=\"0.5\">" . _('Line Segment') . "</span>";
                        } else if ($answerformat[$i] == 'freehand') {
                            $out .= "data-drawaction=\"settool\" data-qn=\"$qn\" data-val=\"0.7\">" . _('Freehand Draw') . "</span>";
                        } else if ($answerformat[$i] == 'dot') {
                            $out .= "data-drawaction=\"settool\" data-qn=\"$qn\" data-val=\"1\">" . _('Dot') . "</span>";
                        } else if ($answerformat[$i] == 'opendot') {
                            $out .= "data-drawaction=\"settool\" data-qn=\"$qn\" data-val=\"2\">" . _('Open Dot') . "</span>";
                        } else if ($answerformat[$i] == 'polygon') {
                            $out .= "data-drawaction=\"settool\" data-qn=\"$qn\" data-val=\"0\">" . _('Polygon') . "</span>";
                            $dotline = 1;
                        } else if ($answerformat[$i] == 'closedpolygon') {
                            $out .= "data-drawaction=\"settool\" data-qn=\"$qn\" data-val=\"0\">" . _('Polygon') . "</span>";
                            $dotline = 2;
                            $answerformat[$i] = 'polygon';
                        }
                    }
                    if ($answerformat[0] == 'line') {
                        $def = 0;
                    } else if ($answerformat[0] == 'lineseg') {
                        $def = 0.5;
                    } else if ($answerformat[0] == 'freehand') {
                        $def = 0.7;
                    } else if ($answerformat[0] == 'dot') {
                        $def = 1;
                    } else if ($answerformat[0] == 'opendot') {
                        $def = 2;
                    } else if ($answerformat[0] == 'polygon') {
                        $def = 0;
                    } else {
                        $def = 0;
                    }
                }
                if (in_array($answerformat[0], ['inequality', 'twopoint', 'numberline'])) {
                    $out .= "<img src=\"$staticroot/img/tpsvg/tperaser.svg\" data-drawaction=\"settool\" data-qn=\"$qn\" data-val=\"-1\" alt=\"Eraser\" title=\""._('Eraser')."\"/>";
                } else {
                    $out .= "<span data-drawaction=\"settool\" data-qn=\"$qn\" data-val=\"-1\">" . _('Eraser') . "</span>";
                }
                $out .= '</span></div>';
                if ($dual) {
                    $out .= '</div></div>'; // .drawmouse, .drawbar
                    $out .= '<div class="drawkb"' . ($startkb ? '' : ' hidden') . '>';
                    $out .= '<p tabindex="-1">' . _('Elements to draw:') . '</p>';
                    $out .= '<ul class="a11ydraw" id="a11ydraw' . $qn . '"></ul>';
                    $out .= '<p class="empty-state">' . _('No elements have been added yet') . '</p>';
                    $out .= '<p><label>' . _('Add new drawing element');
                    $out .= ': <select id="a11ydrawnew' . $qn . '"></select></label> ';
                    $out .= '<button type="button" class="a11ydrawadd" data-qn="' . $qn . '">' . _('Add') . '</button></p>';
                    $out .= '</div></div>'; // .drawkb, .drawdual
                }
            }
            //fix la's that were encoded incorrectly
            $la = str_replace(',,', ',', $la);
            $la = str_replace(';,', ';', $la);

            $attributes = [
                'type' => 'hidden',
                'name' => "qn$qn",
                'id' => "qn$qn",
                'value' => $la,
                'autocomplete' => 'off',
                'aria-label' => $this->answerBoxParams->getQuestionIdentifierString() .
                (!empty($readerlabel) ? ' ' . Sanitize::encodeStringForDisplay($readerlabel) : ''),
            ];

            $settings = array_map('floatval', $settings);
            $params['canvas'] = [$qn, $bg, $settings[0], $settings[1], $settings[2], $settings[3], 5, $settings[6], $settings[7], $def, $dotline, $locky, $snaptogrid, $a11yinfo];
            if ($dual) {
                $params['canvas'][] = 1; // flag combined mouse/keyboard entry
            }

            $out .= '<input ' .
            Sanitize::generateAttributeString($attributes) .
                '" />';

            if (isset($GLOBALS['capturedrawinit'])) {
                $GLOBALS['drawinitdata'][$qn] = [$bg, $settings[0], $settings[1], $settings[2], $settings[3], 5, $settings[6], $settings[7], $def, $dotline, $locky, $snaptogrid, $a11yinfo];
                //$params['livepoll_drawinit'] = "'$bg',{$settings[0]},{$settings[1]},{$settings[2]},{$settings[3]},5,{$settings[6]},{$settings[7]},$def,$dotline,$locky,$snaptogrid";
                $params['livepoll_drawinit'] = $GLOBALS['drawinitdata'][$qn];
            }
        }
        $out .= '</div>';

        if ($revertgraphdisp) {
            $_SESSION['graphdisp'] = 0;
        }
        $tip = _('Enter your answer by drawing on the graph.');
        if (is_array($answers) && !$isConditional && (count($answers)>1 || $answers[0] !== '')) {
            $saarr = array();
            $rectcmds = array();
            $recttext = array();
            $ineqcolors = array("blue", "red", "green");
            $k = 0;
            $nlmarkers = []; // curve end markers: [ansidx][0 start/1 end] = 'open' or 'closed'
            $nlskip = [];
            if ($answerformat[0] == 'twopoint' || $answerformat[0] == 'numberline') {
                // "x+1,[3,5)" -> "x+1,3,5", with the endpoints drawn as markers on the curve
                $answers = expanddrawintervalanswers($answers, $answerformat[0], floatval($settings[0]), floatval($settings[1]), floatval($settings[2]), floatval($settings[3]), $nlmarkers);
            }
            if ($answerformat[0] == 'numberline') {
                // associate dots/opendots with line segment endpoints, so they display as
                // segment end markers rather than separate points
                $nldots = [];
                $nllines = [];
                foreach ($answers as $ai => $ans) {
                    if (is_array($ans) || $ans === '' || substr($ans, 0, 4) == 'alt:') { continue; }
                    $parts = array_map('trim', explode(',', $ans));
                    if (count($parts) == 2 || (count($parts) == 3 && ($parts[2] == 'open' || $parts[2] == 'closed'))) {
                        if (is_numeric($parts[0]) || is_nicenumber($parts[0])) {
                            $nldots[$ai] = [evalbasic($parts[0], true), (count($parts) == 3 && $parts[2] == 'open') ? 'open' : 'closed'];
                        }
                    } else if (count($parts) == 3 && $parts[1] !== '' && $parts[2] !== '') {
                        $nllines[$ai] = [
                            ($parts[1] === '-oo') ? null : evalbasic($parts[1], true),
                            ($parts[2] === 'oo') ? null : evalbasic($parts[2], true)
                        ];
                    }
                }
                $nltol = ($settings[1] - $settings[0]) / 1000;
                foreach ($nllines as $li => $ends) {
                    foreach ([0, 1] as $e) {
                        if ($ends[$e] === null) { continue; }
                        foreach ($nldots as $di => $dot) {
                            if (abs($dot[0] - $ends[$e]) < $nltol) {
                                $nlmarkers[$li][$e] = $dot[1];
                                $nlskip[$di] = true;
                                break;
                            }
                        }
                    }
                }
            }
            foreach ($answers as $ansidx => $ans) {
                if (is_array($ans)) {continue;} //shouldn't happen, unless user forgot to set question to multipart
                if ($ans == '') {continue;}
                if (isset($nlskip[$ansidx])) {continue;}
                if (substr($ans,0,4)=='alt:') {
                    $saarr[] = $ans;
                    continue;
                }
                $function = array_map('trim', explode(',', $ans));
                $defcolor = 'blue';
                $dashedline = false;
                if ($function[0] == 'optional') {
                    array_shift($function);
                    $defcolor = 'grey';
                }
                if ($function[0] == 'dashedline') {
                    array_shift($function);
                    $dashedline = true;
                }
                if (!empty($function[0]) && $function[0][0] === 'x') {
                    $function[0] = preg_replace('/x\s+(<|>|=)/','x$1', $function[0]);
                }
                if (count($function)==2 && ($function[1][0]==='<' || $function[1][0]==='>')) {
                    $val = substr($function[1],1);
                    if ($function[1][0]==='<') {
                        $function[1] = '-oo';
                        $function[2] = $val;
                    } else {
                        $function[1] = $val;
                        $function[2] = 'oo';
                    }
                }
                if ($answerformat[0] == 'inequality') {
                    $saarr[$k] = makepretty($function[0]) . ',' . $ineqcolors[$k % 3];
                } else {
                    if (count($function) == 3 && ($function[2] == 'triangle' || $function[2] == 'square')) { //solid triangle or square marker
                        $mx = evalbasic($function[0], true);
                        $my = evalbasic($function[1], true);
                        $mdx = 6 * ($settings[1] - $settings[0]) / ($settings[6] - 2 * $imgborder);
                        $mdy = 6 * ($settings[3] - $settings[2]) / ($settings[7] - 2 * $imgborder);
                        if ($function[2] == 'triangle') {
                            $mpts = [[$mx, $my + $mdy], [$mx + $mdx, $my - $mdy * 0.85], [$mx - $mdx, $my - $mdy * 0.85], [$mx, $my + $mdy]];
                            $recttext[] = sprintf(_('Triangle marker at (%s,%s), color %s.'), $mx, $my, $defcolor);
                        } else {
                            $mpts = [[$mx - $mdx * 0.85, $my - $mdy * 0.85], [$mx + $mdx * 0.85, $my - $mdy * 0.85], [$mx + $mdx * 0.85, $my + $mdy * 0.85], [$mx - $mdx * 0.85, $my + $mdy * 0.85], [$mx - $mdx * 0.85, $my - $mdy * 0.85]];
                            $recttext[] = sprintf(_('Square marker at (%s,%s), color %s.'), $mx, $my, $defcolor);
                        }
                        $mstr = implode(',', array_map(function ($p) { return '[' . $p[0] . ',' . $p[1] . ']'; }, $mpts));
                        $rectcmds[] = 'stroke="' . $defcolor . '";strokewidth=1;fill="' . $defcolor . '";path([' . $mstr . ']);fill="none";';
                    } else if (count($function) == 2 || (count($function) == 3 && ($function[2] == 'open' || $function[2] == 'closed'))) { //is dot
                        $saarr[$k] = $function[1] . ',' . $defcolor . ',' . $function[0] . ',' . $function[0];
                        if (count($function) == 2 || $function[2] == 'closed') {
                            $saarr[$k] .= ',closed';
                        } else {
                            $saarr[$k] .= ',open';
                        }
                        if ($locky == 1) {
                            $saarr[$k] .= ',,2';
                        }
                    } else if ($function[0] == 'vector') {
                        if (count($function) > 4) {
                            $xs = evalbasic($function[1],true);
                            $ys = evalbasic($function[2],true);
                            $dx = evalbasic($function[3],true) - $xs;
                            $dy = evalbasic($function[4],true) - $ys;
                            
                        } else {
                            $dx = evalbasic($function[1],true);
                            $dy = evalbasic($function[2],true);
                            $xs = 0;
                            $ys = 0;
                        }
                        $saarr[$k] = "[$xs + ($dx)*t, $ys + ($dy)*t],$defcolor,0,1,,arrow,2";
                    } else if ($function[0] == 'circle') { //is circle
                        $saarr[$k] = "[{$function[3]}*cos(t)+{$function[1]},{$function[3]}*sin(t)+{$function[2]}],$defcolor,0,6.31,,,2";
                    } else if ($function[0] == 'ellipse') {
                        $saarr[$k] = "[{$function[3]}*cos(t)+{$function[1]},{$function[4]}*sin(t)+{$function[2]}],$defcolor,0,6.31,,,2";
                    } else if ($function[0] == 'rect') { // form "rect,x1,y1,x2,y2"
                        $rx1 = evalbasic($function[1], true);
                        $ry1 = evalbasic($function[2], true);
                        $rx2 = evalbasic($function[3], true);
                        $ry2 = evalbasic($function[4], true);
                        $rectcmds[] = 'stroke="' . $defcolor . '";strokewidth=2;fillopacity=0.2;fill="trans' . $defcolor .'";rect([' . $rx1 . ',' . $ry1 . '],[' . $rx2 . ',' . ($ry2 + ($ry1==$ry2 ? (($settings[3] - $settings[2])/1000) : 0)) . ']);fill="none";';
                        $recttext[] = sprintf(_('Rectangle with opposite corners (%s,%s) and (%s,%s), color %s.'), $rx1, $ry1, $rx2, $ry2, $defcolor);
                    } else if ($function[0] == 'trapapprox') { // form "rect,x1,y1,x2,y2"
                        $rx1 = evalbasic($function[1], true);
                        $ry1 = evalbasic($function[2], true);
                        $rx2 = evalbasic($function[3], true);
                        $ry2 = evalbasic($function[4], true);
                        $rectcmds[] = 'stroke="' . $defcolor . '";strokewidth=2;fillopacity=0.2;fill="trans' . $defcolor .'";path([[' . $rx1 . ',' . $ry1 . '],[' . $rx2 . ',' . ($ry2 + ($ry1==$ry2 ? (($settings[3] - $settings[2])/1000) : 0)) . '],[' . $rx2 . ',0],[' . $rx1 . ',0],[' . $rx1 . ',' . $ry1 . ']]);fill="none";';
                        $recttext[] = sprintf(_('Trapezoid with one side on the x-axis and other side with corners (%s,%s) and (%s,%s), color %s.'), $rx1, $ry1, $rx2, $ry2, $defcolor);
                    } else if ($function[0] == 'verthyperbola') {
                        //(y-yc)^2/a^2 -  (x-xc)^2/b^2 = 1
                        $saarr[$k] = "sqrt($function[3]^2*(1+(x-$function[1])^2/($function[4])^2))+$function[2],$defcolor,,,,,2";
                        $k++;
                        $saarr[$k] = "-sqrt($function[3]^2*(1+(x-$function[1])^2/($function[4])^2))+$function[2],$defcolor,,,,,2";
                        $k++;
                        $saarr[$k] = "[$function[1]+$function[4]*t,$function[2]+$function[3]*t],#00C800,,,,,2,10";
                        $k++;
                        $saarr[$k] = "[$function[1]+$function[4]*t,$function[2]-$function[3]*t],#00C800,,,,,2,10";
                    } else if ($function[0] == 'horizhyperbola') {
                        //(x-xc)^2/a^2 - (y-yc)^2/b^2 = 1
                        $saarr[$k] = "[sqrt($function[3]^2*(1+(t-$function[2])^2/($function[4])^2))+{$function[1]},t],$defcolor,$settings[2],$settings[3],,,2";
                        $k++;
                        $saarr[$k] = "[-sqrt($function[3]^2*(1+(t-$function[2])^2/($function[4])^2))+{$function[1]},t],$defcolor,$settings[2],$settings[3],,,2";
                        $k++;
                        $saarr[$k] = "[$function[1]+$function[3]*t,$function[2]+$function[4]*t],#00C800,,,,,2,10";
                        $k++;
                        $saarr[$k] = "[$function[1]+$function[3]*t,$function[2]-$function[4]*t],#00C800,,,,,2,10";
                    } else if (substr($function[0], 0, 2) == 'x=') {
                        if (count($function) == 3) {
                            if ($function[1] == '-oo') {$function[1] = $settings[2] - .1 * ($settings[3] - $settings[2]);}
                            if ($function[2] == 'oo') {$function[2] = $settings[3] + .1 * ($settings[3] - $settings[2]);}
                            $saarr[$k] = '[' . substr(str_replace('y', 't', $function[0]), 2) . ',t],' . $defcolor . ',' . $function[1] . ',' . $function[2] . ',' .
                                ($nlmarkers[$ansidx][0] ?? '') . ',' . ($nlmarkers[$ansidx][1] ?? '') . ',2';
                        } else {
                            $saarr[$k] = '[' . substr(str_replace('y', 't', $function[0]), 2) . ',t],' . $defcolor . ',' . ($settings[2] - 1) . ',' . ($settings[3] + 1). ',,,2';
                            if ($dashedline) {
                                $saarr[$k] .= ',10';
                            }
                        }
                    } else { //is function
                        if (preg_match('/(sin[^\(]|cos[^\(]|tan[^\(]|sqrt[^\(]|log[^\(_]|log_\d+[^\d\(]|ln[^\(]|root[^\(]|root\([^\)]*?\)[^\(])/', $function[0], $m)) {
                            echo "Invalid notation on " . Sanitize::encodeStringForDisplay($function[0]) . ": missing function parens";
                            continue;
                        }
                        $saarr[$k] = $function[0] . ',' . $defcolor;
                        if (count($function) > 2) {
                            if ($function[1] == '-oo') {$function[1] = $settings[0] - .1 * ($settings[1] - $settings[0]);}
                            if ($function[2] == 'oo') {$function[2] = $settings[1] + .1 * ($settings[1] - $settings[0]);}
                            if ($locky && $function[1] < $settings[0]) {
                                $function[1] = $settings[0] - 10 * ($settings[1] - $settings[0]) / ($settings[6] - 10);
                            }
                            if ($locky && $function[2] > $settings[1]) {
                                $function[2] = $settings[1] + 10 * ($settings[1] - $settings[0]) / ($settings[6] - 10);
                            }
                            $saarr[$k] .= ',' . $function[1] . ',' . $function[2];
                            if ($locky) {
                                if ($function[1] == '-oo' || $function[1] < $settings[0]) { //left arrow
                                    $saarr[$k] .= ',arrow';
                                } else {
                                    $saarr[$k] .= ',';
                                }
                                if ($function[2] == 'oo' || $function[2] > $settings[1]) { //right arrow
                                    $saarr[$k] .= ',arrow';
                                } else {
                                    $saarr[$k] .= ',';
                                }
                            } else {
                                $saarr[$k] .= ',,';
                            }
                            if (!empty($nlmarkers[$ansidx])) {
                                $mkparts = explode(',', $saarr[$k]);
                                // indices: 0 expr, 1 color, 2 min, 3 max, 4 start marker, 5 end marker
                                if (isset($nlmarkers[$ansidx][0]) && empty($mkparts[4])) {
                                    $mkparts[4] = $nlmarkers[$ansidx][0];
                                }
                                if (isset($nlmarkers[$ansidx][1]) && empty($mkparts[5])) {
                                    $mkparts[5] = $nlmarkers[$ansidx][1];
                                }
                                $saarr[$k] = implode(',', $mkparts);
                            }
                            if ($locky == 1) {
                                $saarr[$k] .= ',3';
                            } else {
                                $saarr[$k] .= ',2';
                            }
                        } else {
                            $saarr[$k] .= ',,,,,';
                            if ($locky == 1 ) {
                                $saarr[$k] .= '3,';
                            } else {
                                $saarr[$k] .= '2,';
                            } 
                            if ($dashedline) {
                                $saarr[$k] .= '10';
                            }
                        }
                        //add asymptotes for rational function graphs
                        if (in_array('rational', $answerformat) && (strpos($function[0], '/x') !== false || preg_match('|/\([^\)]*x|', $function[0]))) {
                            $func = makeMathFunction(makepretty($function[0]), 'x');

                            $epsilon = ($settings[1] - $settings[0]) / 97;
                            $x1 = 1 / 4 * $settings[1] + 3 / 4 * $settings[0] + $epsilon;
                            $x2 = 1 / 2 * $settings[1] + 1 / 2 * $settings[0] + $epsilon;
                            $x3 = 3 / 4 * $settings[1] + 1 / 4 * $settings[0] + $epsilon;

                            $y1 = $func(['x' => $x1]);
                            $y2 = $func(['x' => $x2]);
                            $y3 = $func(['x' => $x3]);

                            $denom = -$x1 * $y2 + $x1 * $y3 + $x2 * $y1 - $x2 * $y3 - $x3 * $y1 + $x3 * $y2;
                            if ($denom == 0) { continue; }
                            $va = ($x1 * $x2 * $y1 - $x1 * $x2 * $y2 - $x1 * $x3 * $y1 + $x1 * $x3 * $y3 + $x2 * $x3 * $y2 - $x2 * $x3 * $y3) / ($denom);
                            $ha = (($x1 * $y1 - $x2 * $y2) - $va * ($y1 - $y2)) / ($x1 - $x2);

                            $k++;
                            $saarr[$k] = "$ha,#00C800,,,,,2,10";
                            $k++;
                            $saarr[$k] = "[$va,t],#00C800,,,,,2,10";
                        } else if (in_array('genexp', $answerformat) && preg_match('/\^(\(|x|\-|\+)/',$function[0])) { //exponential
                            $x1 = 1 / 4 * $settings[1] + 3 / 4 * $settings[0];
                            $x2 = 1 / 2 * $settings[1] + 1 / 2 * $settings[0];
                            $x3 = 3 / 4 * $settings[1] + 1 / 4 * $settings[0];

                            $func = makeMathFunction(makepretty($function[0]), 'x');
                            $y1 = $func(['x' => $x1]);
                            $y2 = $func(['x' => $x2]);
                            $y3 = $func(['x' => $x3]);

                            $base = safepow(($y3-$y2)/($y2-$y1), 1/($x3-$x2));
                            $str = ($y1 - $y2)/(safepow($base, $x2) - safepow($base, $x1));
                            $asy = $y1 + $str*safepow($base, $x1);
                            $k++;
                            if ($asy != 0) {
                                $saarr[$k] = "$asy,#00C800,,,,,2,10";
                            }
                        } else if ((in_array('log', $answerformat) || in_array('genlog', $answerformat)) && 
                            (($logloc = strpos($function[0],'log'))!==false ||
                            ($lnloc = strpos($function[0],'ln'))!==false)) { //is log

                            $nestd = 0; $vertasy = 0; $openright = true;
                            $startloc = strpos($function[0],'(',$logloc!==false?$logloc:$lnloc);
                            if ($function[0][$startloc-1] == '_') {
                                // is parens for base; skip to next paren
                                $startloc = strpos($function[0],'(',$startloc+1);
                            }
                            for ($i = $startloc; $i<strlen($function[0]); $i++) {
                                if ($function[0][$i]=='(') {
                                    $nestd++;
                                } else if ($function[0][$i]==')') {
                                    $nestd--;
                                    if ($nestd == 0 && $i>$startloc) {
                                        $loginside = substr($function[0], $startloc, $i-$startloc+1);
                                        if (strpos($loginside,'x')===false) { //found a log w/o variable
                                            //look for another one
                                            if (($logloc = strpos($function[0],'log', $i))!==false ||
                                                ($lnloc = strpos($function[0],'ln', $i))!==false) { //is another log
                                                $startloc = ($logloc!==false)?($logloc+3):($lnloc+2);
                                                continue;
                                            }
                                        }
                                        $inlogfunc = makeMathFunction(makepretty($loginside), 'x');
                                        if ($inlogfunc === false) { continue; }
                                        //We're going to assume inside is linear
                                        //Calculate (0,y0), (1,y1).  m=(y1-y0), y=(y1-y0)x+y0
                                        //solve for when this is =0
                                        // x = -y0/(y1-y0)
                                        $inlogy0 = $inlogfunc(['x'=>0]);
                                        $inlogy1 = $inlogfunc(['x'=>1]);
                                        $vertasy = -$inlogy0/($inlogy1 - $inlogy0);
                                        $opensright = ($inlogy1 > $inlogy0);
                                        break;
                                    }
                                } else if ($nestd == 0) {
                                    $startloc = $i+1; //reset start to handle log_2(x-5) and such
                                }
                            }
                            // adjust starting domain
                            $sapts = explode(',', $saarr[$k]);
                            if ($opensright) {
                                $sapts[2] = $vertasy + .0000001;
                            } else {
                                $sapts[3] = $vertasy - .0000001;
                            }
                            $saarr[$k] = implode(',', $sapts);
                            $k++;
                            if ($vertasy != 0) {
                                $saarr[$k] = "[$vertasy,t],#00C800,,,,,2,10";
                            }
                        } else if (in_array('tan', $answerformat) && 
                            (($p = strpos($function[0],'tan('))!==false || 
                             ($q = strpos($function[0],'cot('))!==false)) { //is tan
                            if ($p===false) { $p = $q;}
                            $nested = 1;
                            for ($i=$p+4;$i<strlen($function[0]);$i++) {
                                if ($function[0][$i]=='(') {$nested++;}
                                else if ($function[0][$i]==')') {$nested--;}
                                if ($nested==0) {break;}
                            }
                            if ($nested==0) {
                                $infunc = makepretty(substr($function[0],$p+4,$i-$p-4));
                                $infunc = makeMathFunction($infunc, 'x');
                                if ($infunc === false) { continue; }
                                $y0 = $infunc(['x'=>0]);
                                $y1 = $infunc(['x'=>1]);
                                $period = M_PI/abs($y1-$y0); //slope of inside function
                                $xint = -$y0/($y1-$y0);
                                if (strpos($function[0],'cot')!==false) {
                                    $xint += $period/2;
                                }
                                if ($period > ($settings[1] - $settings[0])/10) {
                                    for ($x=$xint+$period/2; $x < $settings[1]+1; $x += $period) {
                                        $k++;
                                        $saarr[$k] = "[$x,t],#00C800,,,,,2,10";
                                    }
                                    for ($x=$xint-$period/2; $x > $settings[0]; $x -= $period) {
                                        $k++;
                                        $saarr[$k] = "[$x,t],#00C800,,,,,2,10";
                                    }
                                }
                            }
                        }
                    }
                }
                $k++;
            }

            if ($background != '') {
                if ($_SESSION['graphdisp'] > 0) {
                    if (!is_array($background) && substr($background, 0, 5) == "draw:") {
                        $altloc = strpos($background, 'alt:');
                        if ($altloc === false) {
                            $drawcmd = substr($background, 5);
                        } else {
                            $drawcmd = substr($background, 5, $altloc-5);
                        }
                        $sa = showplot($saarr, $origxmin, $settings[1], $origymin, $settings[3], $sclinglbl, $sclinggrid, $settings[6], $settings[7]);
                        $insat = strpos($sa, ');', strpos($sa, 'axes')) + 2;
                        $sa = substr($sa, 0, $insat) . Sanitize::encodeStringForDisplay(str_replace("'", '"', $drawcmd)) . ';' . substr($sa, $insat);
                    } else if (!is_array($background) && ($background == 'none' || $background == 'transparent')) {
                        $sa = showasciisvg("initPicture(0,10,0,10);", $settings[6], $settings[7]);
                    } else {
                        if (!is_array($background)) {
                            settype($background, "array");
                        }
                        $saarr = array_merge($background, $saarr);
                        $sa = showplot($saarr, $origxmin, $settings[1], $origymin, $settings[3], $sclinglbl, $sclinggrid, $settings[6], $settings[7]);
                    }
                } else {
                    $sa = '';
                    if (!is_array($background) && substr($background, 0, 5) == "draw:") {
                        $altloc = strpos($background, 'alt:');
                        if ($altloc === false) {
                            $sa .= _('Background drawing is generated by this script: ') . substr($background, 5);
                        } else {
                            $sa .= _('Background: ') . substr($background, $altloc + 4);
                        }
                    } else if (!is_array($background) && ($background == 'none' || $background == 'transparent')) {
                        $sa = _('Empty drawing area');
                    } else {
                        if (!is_array($background)) {
                            settype($background, "array");
                        }
                        $sa .= _('Background: ');
                        $sa .= showplot($background, $origxmin, $settings[1], $origymin, $settings[3], $sclinglbl, $sclinggrid, $settings[6], $settings[7]);
                    }
                    $sa .= ' '._('Answer drawings: ');
                    $ansalt = showplot($saarr, $origxmin, $settings[1], $origymin, $settings[3], $sclinglbl, $sclinggrid, $settings[6], $settings[7]);
                    $sgloc = strpos($ansalt, '&nbsp;');
                    if ($sgloc !== false) {
                        $ansalt = substr($ansalt, $sgloc);
                    }
                    $sa .= $ansalt;
                }

            } else {
                $sa = showplot($saarr, $origxmin, $settings[1], $origymin, $settings[3], $sclinglbl, $sclinggrid, $settings[6], $settings[7]);
            }
            if (!empty($rectcmds)) {
                if ($_SESSION['graphdisp'] > 0) {
                    foreach ($rectcmds as $rectcmd) {
                        $sa = adddrawcommand($sa, $rectcmd);
                    }
                } else {
                    foreach ($recttext as $recttxt) {
                        $sa .= ' ' . $recttxt;
                    }
                }
            }
            if ($answerformat[0] == "polygon") {
                if ($_SESSION['graphdisp'] == 0) {
                    if ($dotline == 2) {
                        $sa = _('A closed polygon connecting these points: ');
                    } else {
                        $sa = _('A polygon connecting these points: ');
                    }
                    $sa .= '`('.implode('), (', $answers).')`';
                } else {
                    if ($dotline == 2) {
                        $cmd = 'fill="transblue";path([[' . implode('],[', $answers) . ']]);fill="blue";';
                    } else {
                        $cmd = 'stroke="blue";path([[' . implode('],[', $answers) . ']]);';
                    }
                    /*
                    for ($i = 0; $i < count($answers) - 1; $i++) {
                        $cmd .= 'dot([' . $answers[$i] . ']);';
                    }
                    */
                    $sa = adddrawcommand($sa, $cmd);
                }
            }
        }

        // Done!
        $this->answerBox = $out;
        $this->jsParams = $params;
        $this->entryTip = $tip;
        $this->correctAnswerForPart = '<div>' . $sa . '</div>';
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

    /**
     * A grid value as DrawingScorePart reads it (evalbasic with $doextra), so the student draws on
     * the window the grader maps their pixels back through; plain evalbasic() leaves "-2^3" or
     * "sqrt(64)" unevaluated. When that is not a finite number ('auto', '2**3') the grader cannot
     * use the window anyway, so keep the old reading: it preserves showplot's 'auto' and keeps NAN
     * out of json_encode().
     */
    private static function evalGridValue($v)
    {
        $val = evalbasic($v, true);
        if (!is_nicenumber($val)) {
            echo sprintf(_('Invalid grid value: %s'), $v);
            return 0;
        }
        return $val;
    }
}
