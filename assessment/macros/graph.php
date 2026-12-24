<?php

// graphing macros

array_push(
    $GLOBALS['allowedmacros'],
    'showplot',
    'addplotborder',
    'replacealttext',
    'addlabel',
    'addlabelabs',
    'adddrawcommand',
    'mergeplots',
    'addfractionaxislabels',
    'connectthedots',
    'showasciisvg',
    'arraystodots',
    'arraystodoteqns',
    'textonimage',
    'changeimagesize',
    'addimageborder',
    'invertplot'
);

// Escapes a value for use inside a quoted string of an ASCIIsvg script that is
// held in an embed's script attribute. HTML entities are decoded first, as the
// browser would have decoded them in the attribute. The output has no quotes,
// &, < or >, so it can't end the string or the attribute.
function asciisvgstr($s) {
    $s = imas_fix_legacy_entities($s);
    $s = html_entity_decode((string) $s, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    $s = json_encode($s, JSON_HEX_QUOT | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_TAG |
        JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_IGNORE);
    return ($s === false) ? '' : substr($s, 1, -1);
}

//$funcs can be a string or an array of strings.  Each string should have format:
//"function,color,xmin,xmax,startmarker,endmarker,strokewidth,strokedash"
//not all entries are required.  To skip middle ones, leave them empty
function showplot($funcs) { //optional arguments:  $xmin,$xmax,$ymin,$ymax,labels,grid,width,height
    if (!is_array($funcs)) {
        settype($funcs, "array");
    }
    $settings = array(-5, 5, -5, 5, 1, 1, 200, 200);
    for ($i = 1; $i < func_num_args(); $i++) {
        $v = func_get_arg($i);
        if ($v === null) {
            $v = 0;
        }
        if (!is_scalar($v)) {
            echo 'Invalid input ' . ($i + 1) . ' to showplot';
        } else {
            $settings[$i - 1] = $v;
        }
    }
    $fqonlyx = false;
    $fqonlyy = false;
    if (strpos($settings[0], '0:') !== false) {
        $fqonlyx = true;
        $settings[0] = substr($settings[0], 2);
    }
    if (strpos($settings[2], '0:') !== false) {
        $fqonlyy = true;
        $settings[2] = substr($settings[2], 2);
    }
    $yminauto = false;
    $ymaxauto = false;
    if (substr($settings[2], 0, 4) == 'auto') {
        $yminauto = true;
        if (strpos($settings[2], ':') !== false) {
            $ypts = explode(':', $settings[2]);
            $settings[2] = $ypts[1];
        } else {
            $settings[2] = -5;
        }
    }
    if (substr($settings[3], 0, 4) == 'auto') {
        $ymaxauto = true;
        if (strpos($settings[3], ':') !== false) {
            $ypts = explode(':', $settings[3]);
            $settings[3] = $ypts[1];
        } else {
            $settings[3] = 5;
        }
    }
    $winxmin = is_numeric($settings[0]) ? $settings[0] : -5;
    $winxmax = is_numeric($settings[1]) ? $settings[1] : 5;
    $ymin = is_numeric($settings[2]) ? $settings[2] : -5;
    $ymax = is_numeric($settings[3]) ? $settings[3] : 5;
    $plotwidth = (is_numeric($settings[6]) && $settings[6] > 0) ? $settings[6] : 200;
    $plotheight = (is_numeric($settings[7]) && $settings[7] > 0) ? $settings[7] : 200;
    $noyaxis = false;
    $noxaxis = false;
    if (is_numeric($ymin) && is_numeric($ymax) && $ymin == 0 && $ymax == 0) {
        $ymin = -0.5;
        $ymax = 0.5;
        $noyaxis = true;
        $settings[2] = -0.5;
        $settings[3] = 0.5;
    }
    $xxmin = $winxmin - 5 * ($winxmax - $winxmin) / $plotwidth;
    $xxmax = $winxmax + 5 * ($winxmax - $winxmin) / $plotwidth;
    $yymin = $ymin - 5 * ($ymax - $ymin) / $plotheight;
    $yymax = $ymax + 5 * ($ymax - $ymin) / $plotheight;

    //$commands = "setBorder(5); initPicture({$settings[0]},{$settings[1]},{$settings[2]},{$settings[3]});";
    //$alt = "Graph, window x {$settings[0]} to {$settings[1]}, y {$settings[2]} to {$settings[3]}.";
    $commands = '';
    $alt = '';
    // labels may give a fraction or pi-multiple step, like "pi/2" or "1/4"; those are
    // drawn using addfractionaxislabels after the rest of the plot is built
    $fracx = null;
    $fracy = null;
    $isfracstep = function ($s) {
        $s = trim($s);
        return ((strpos($s, '/') !== false || strpos($s, 'pi') !== false) &&
            preg_match('/^\d*\.?\d*\*?(pi)?(\/\d+)?$/', $s));
    };
    if (strpos($settings[4], ':')) {
        $lbl = explode(':', $settings[4]);
        if ($isfracstep($lbl[0])) {
            $fracx = trim($lbl[0]);
            $lbl[0] = 1;
        }
        if (isset($lbl[1]) && $isfracstep($lbl[1])) {
            $fracy = trim($lbl[1]);
            $lbl[1] = 1;
        }
        $lbl[0] = evalbasic($lbl[0], true, true);
        $lbl[1] = evalbasic($lbl[1], true, true);
    } else {
        if ($isfracstep($settings[4])) {
            $fracx = $fracy = trim($settings[4]);
            $settings[4] = 1;
        }
        $settings[4] = evalbasic($settings[4], true, true);
        $lbl = [];
    }
    if (is_numeric($settings[4]) && $settings[4] > 0) {
        $commands .= 'axes(' . $settings[4] . ',' . $settings[4] . ',1';
    } else if (isset($lbl[0]) && is_nicenumber($lbl[0])) {
        if ($lbl[0] == 0) {
            $lbl[0] = 1;
            $noxaxis = true;
        }
        if ($lbl[1] == 0) {
            $lbl[1] = 1;
            $noyaxis = true;
        }
        if (!isset($lbl[2]) || $lbl[2] != 'off') {  //allow xscl:yscl:off for ticks but no labels
            $commands .= 'axes(' . $lbl[0] . ',' . $lbl[1] . ',1';
        } else {
            $commands .= 'axes(' . $lbl[0] . ',' . $lbl[1] . ',null';
        }
    } else {
        $commands .= 'axes(1,1,null';
    }

    if (strpos($settings[5], ':')) {
        $settings[5] = str_replace(array('(', ')'), '', $settings[5]);
        $grid = explode(':', $settings[5]);
        foreach ($grid as $i => $v) {
            $grid[$i] = evalbasic($v, true, true);
        }
    } else {
        $settings[5] = evalbasic($settings[5], true, true);
    }
    if (is_numeric($settings[5]) && $settings[5] > 0) {
        $commands .= ',' . $settings[5] . ',' . $settings[5];
    } else if (isset($grid[0]) && is_numeric($grid[0])) {
        $commands .= ',' . $grid[0] . ',' . $grid[1];
    } else {
        $commands .= ',0,0';
        //$commands .= ');';
    }

    if ($noyaxis == true || $noxaxis == true) {
        $commands .= ',' . ($noxaxis ? 0 : 1) . ',' . ($noyaxis ? 0 : 1) . ',1);';
    } else if ($fqonlyx || $fqonlyy) {
        $commands .= ',' . ($fqonlyx ? '"fq"' : 1) . ',' . ($fqonlyy ? '"fq"' : 1) . ');';
    } else {
        $commands .= ');';
    }
    $xvar = 'x';
    $yvar = 'y';
    $hasaxislabels = false;
    if (isset($lbl) && count($lbl) > 3) {
        // kept as given for the text alternative; escaped where used in the script
        $xvar = $lbl[2];
        $yvar = $lbl[3];
        if ($xvar != '' && $xvar != 'off') {
            // ASnoreg: keep axis labels out of the explorable elements; the window description covers them
            $commands .= "ASnoreg++;text([{$winxmax},0],\"" . asciisvgstr($xvar) . "\",\"aboveleft\");ASnoreg--;";
        }
        if ($yvar != '') {
            $commands .= "ASnoreg++;text([0,{$ymax}],\"" . asciisvgstr($yvar) . "\",\"belowright\");ASnoreg--;";
        }
        $hasaxislabels = true;
        // pass axis names to asciisvg for the keyboard-explore descriptions
        $plainx = ($xvar != '' && $xvar != 'off') ? asciisvgstr(str_replace(['"', '\\', '`'], '', $xvar)) : '';
        $plainy = asciisvgstr(str_replace(['"', '\\', '`'], '', $yvar));
        if ($plainx != '' || $plainy != '') {
            $commands .= "axislabels(\"{$plainx}\",\"{$plainy}\");";
        }
    }
    $absymin = 1E10;
    $absymax = -1E10;
    $globalalt = '';
    $allcolors = [];
    $labelassoc = [];
    if ($_SESSION['graphdisp'] == 0) {
        foreach ($funcs as $k=>$function) {
            if (is_array($function) || $function == '') {
                continue;
            }
            if (substr($function,0,5) == 'text,') {
                $function = str_replace('\\,', '&x44;', $function);
                $function = listtoarray($function);
                if (isset($function[7])) {
                    $labelassoc[$function[7]] = $function[3];
                    $funcs[$k] = '';
                }
            }
        }
    }
    foreach ($funcs as $k=>$function) {
        if (is_array($function)) {
            echo _('Input to showplot should be a single function or array of functions, with parameters added with commas after, not as an array');
            continue;
        }
        if ($function == '') {
            continue;
        }
        if (substr($function, 0, 4) == 'alt:') {
            $globalalt = substr($function, 4);
            continue;
        }
        $function = str_replace('\\,', '&x44;', $function);
        $function = listtoarray($function);
        if (!isset($function[0]) || $function[0] === '') {
            continue;
        }
        //correct for parametric
        $isparametric = false;
        $isineq = false;
        $isxequals = false;
        //has y= when it shouldn't
        if ($function[0][0] == 'y') {
            $function[0] = preg_replace('/^\s*y\s*=?/', '', $function[0]);
            if ($function[0] === '') {
                continue;
            }
        }

        // rewrite "y,color,x,x,closed" as dot
        if (
            count($function) > 4 && $function[0] != 'dot' && $function[0] != 'text' && is_numeric($function[0]) &&
            $function[2] == $function[3] && ($function[4] == 'closed' || $function[4] == 'open')
        ) {
            $function = ['dot', $function[2], $function[0], $function[4], $function[1]];
        }

        if ($function[0] == 'dot') {  //dot,x,y,[closed,color,label,labelloc]
            if (!isset($function[4]) || $function[4] == '') {
                $function[4] = 'black';
            }

            $path = 'stroke="' . asciisvgstr($function[4]) . '";';
            $path .= 'dot([' . evalbasic($function[1], true) . ',' . evalbasic($function[2], true) . ']';
            $coord = '(' . $function[1] . ',' . $function[2] . ')';
            if (isset($function[3]) && $function[3] == 'open') {
                $path .= ',"open"';
                if ($noyaxis) {
                    $alt .= sprintf(_('Open dot at %s'), $function[1]);
                } else {
                    $alt .= sprintf(_('Open dot at %s'), $coord);
                }
            } else {
                $path .= ',"closed"';
                if ($noyaxis) {
                    $alt .= sprintf(_('Solid dot at %s'), $function[1]);
                } else {
                    $alt .= sprintf(_('Dot at %s'), $coord);
                }
            }
            $alt .= ', color ' . $function[4];
            $allcolors[] = $function[4];

            if (isset($function[5]) && $function[5] != '') {
                $function[5] = str_replace('&x44;', ',', $function[5]);
                if (!isset($function[6])) {
                    $function[6] = 'above';
                }
                $path .= ',"' . asciisvgstr($function[5]) . '"';
                $path .= ',"' . asciisvgstr($function[6]) . '"';
                $alt .= ', labeled ' . $function[5];
            }
            $alt .= '. ';
            $path .= ');';
            $commands .= $path;
            continue; //skip the stuff below
        } else if ($function[0] == 'text') {  //text,x,y,textstring,color,loc,angle
            $function[3] = str_replace('&x44;', ',', $function[3]);
            if (!isset($function[4]) || $function[4] == '') {
                $function[4] = 'black';
            }
            if (!isset($function[5]) || $function[5] == '') {
                $function[5] = 'centered';
            }
            if (!isset($function[6]) || $function[6] == '') {
                $function[6] = 0;
            } else {
                $function[6] = intval($function[6]);
            }
            // color is passed as an argument, so it applies to this label only
            $path = 'text([' . evalbasic($function[1], true) . ',' . evalbasic($function[2], true) . '],"' . asciisvgstr($function[3]) . '","' . asciisvgstr($function[5]) . '",' . $function[6] . ',null,null,null,"' . asciisvgstr($function[4]) . '");';
            $coord = '(' . $function[1] . ',' . $function[2] . ')';
            $alt .= sprintf(_('Text label, color %s, at %s reading: %s'), $function[4], $coord, $function[3]) . '. ';
            $allcolors[] = $function[4];
            $commands .= $path;
            continue; //skip the stuff below
        } else if ($function[0][0] == '[') { //strpos($function[0],"[")===0) {
            $isparametric = true;
            $xfunc = makepretty(str_replace("[", "", $function[0]));
            $evalxfunc = makeMathFunction($xfunc, "t", [], '', true);
            $yfunc = makepretty(str_replace("]", "", $function[1]));
            $evalyfunc = makeMathFunction($yfunc, "t", [], '', true);
            array_shift($function);
            if ($evalxfunc === false || $evalyfunc === false) {
                continue;
            }
        } else if ($function[0][0] == '<' || $function[0][0] == '>') {
            $isineq = true;
            if ($function[0][1] == '=') {
                $ineqtype = substr($function[0], 0, 2);
                $func = makepretty(substr($function[0], 2));
            } else {
                $ineqtype = $function[0][0];
                $func = makepretty(substr($function[0], 1));
            }
            $evalfunc = makeMathFunction($func, "x", [], '', true);
            if ($evalfunc === false) {
                continue;
            }
        } else if (strlen($function[0]) > 1 && $function[0][0] == 'x' && ($function[0][1] == '<' || $function[0][1] == '>' || $function[0][1] == '=')) {
            $isxequals = true;
            if ($function[0][1] == '=') {
                $val = substr($function[0], 2);
                if (!is_numeric($val)) {
                    // convert to parametric
                    $isxequals = false;
                    $isparametric = true;
                    $yfunc = "t";
                    $evalyfunc = makeMathFunction("t", "t");
                    $xfunc = makepretty(str_replace('y', 't', $val));
                    $evalxfunc = makeMathFunction($xfunc, "t", [], '', true);
                    if ($evalxfunc === false || $evalyfunc === false) {
                        continue;
                    }
                }
            } else {
                $isineq = true;
                if ($function[0][2] == '=') {
                    $ineqtype = substr($function[0], 1, 2);
                    $val = substr($function[0], 3);
                } else {
                    $ineqtype = $function[0][1];
                    $val = substr($function[0], 2);
                }
                // only a number is written into the script
                if (!is_numeric($val)) {
                    $val = evalbasic($val, true);
                    if (!is_nicenumber($val)) {
                        continue;
                    }
                }
            }
        } else {
            $func = makepretty($function[0]);
            $evalfunc = makeMathFunction($func, "x", [], '', true);
            if ($evalfunc === false) {
                continue;
            }
        }

        //even though ASCIIsvg has a plot function, we'll calculate it here to hide the function

        $alt .= "Start Graph";
        $path = '';
        if (isset($function[1]) && $function[1] != '') {
            $path .= 'stroke="' . asciisvgstr($function[1]) . '";';
            $alt .= ", color {$function[1]}";
            $allcolors[] = $function[1];
        } else {
            $path .= "stroke=\"black\";";
            $alt .= ", color black";
            $allcolors[] = 'black';
        }
        if (isset($labelassoc[$k])) {
            $alt .= ', labeled ' . $labelassoc[$k];
        }
        if (isset($function[6]) && $function[6] != '') {
            $path .= 'strokewidth="' . asciisvgstr($function[6]) . '";';
        } else {
            $path .= "strokewidth=\"1\";";
        }
        if ($isineq && strlen($ineqtype) == 1) {  //is < or >
            $path .= "strokedasharray=\"5\";";
            $alt .= ", Dashed";
        } else if (isset($function[7]) && $function[7] != '') {
            if (is_numeric($function[7]) && $function[7] > 0) {
                $path .= "strokedasharray=\"{$function[7]}\";";
                $alt .= ", Dashed";
            } else if ($function[7] == "dash") {
                $path .= "strokedasharray=\"5\";";
                $alt .= ", Dashed";
            } else {
                $path .= "strokedasharray=\"none\";";
            }
        } else {
            $path .= "strokedasharray=\"none\";";
        }
        $path .= "fill=\"none\";";

        // Optional 9th field: above/below/left/right. Doesn't draw any shading (the caller does),
        // but notes the shading direction on this function for the keyboard explorer.
        $shadenote = '';
        if (!$isineq && isset($function[8]) && in_array($function[8], ['above', 'below', 'left', 'right'])) {
            $shadenote = $function[8];
        }

        if ($isxequals) { //handle x-equals case separately
            if (isset($function[2]) && $function[2] != '') {
                $thisymin = evalbasic($function[2], true, true);
            } else {
                $thisymin = $yymin;
            }
            if (isset($function[3]) && $function[3] != '') {
                $thisymax = evalbasic($function[3], true, true);
            } else {
                $thisymax = $yymax;
            }
            $alt .= "<table class=stats><thead><tr><th>$xvar</th><th>$yvar</th></thead></tr><tbody>";
            $alt .= "<tr><td>$val</td><td>$thisymin</td></tr>";
            $alt .= "<tr><td>$val</td><td>$thisymax</td></tr>";
            $alt .= '</tbody></table>';
            if ($isineq || $shadenote !== '') {
                $path .= "ASmarkShadeStart();";
            }
            $path .= "line([$val,$thisymin],[$val,$thisymax]);";
            if (isset($function[5]) && $function[5] == 'open') {
                $path .= "dot([$val,$thisymax],\"open\");";
                $alt .= "Open dot at ($val,$thisymax). ";
            } else if (isset($function[5]) && $function[5] == 'closed') {
                $path .= "dot([$val,$thisymax],\"closed\");";
                $alt .= "Closed dot at ($val,$thisymax). ";
            } else if (isset($function[5]) && $function[5] == 'arrow') {
                $path .= "arrowhead([$val,$thisymin],[$val,$thisymax]);";
                $alt .= "Arrow at ($val,$thisymax). ";
            }
            if (isset($function[4]) && $function[4] == 'open') {
                $path .= "dot([$val,$thisymin],\"open\");";
                $alt .= "Open dot at ($val,$thisymin). ";
            } else if (isset($function[4]) && $function[4] == 'closed') {
                $path .= "dot([$val,$thisymin],\"closed\");";
                $alt .= "Closed dot at ($val,$thisymin). ";
            } else if (isset($function[4]) && $function[4] == 'arrow') {
                $path .= "arrowhead([$val,$thisymax],[$val,$thisymin]);";
                $alt .= "Arrow at ($val,$thisymin). ";
            }
            if ($shadenote !== '') {
                $path .= "ASshaded(\"$shadenote\");";
            }
            if ($isineq) {
                $path .= "stroke=\"none\";strokedasharray=\"none\";";
                if (isset($function[1]) && ($function[1] == 'red' || $function[1] == 'green')) {
                    $path .= 'fill="trans' . asciisvgstr($function[1]) . '";';
                } else {
                    $path .= "fill=\"transblue\";";
                }
                // ASnoreg: the shading isn't explorable; it's described as part of the line
                if ($ineqtype[0] == '<') {
                    $path .= "ASnoreg++;rect([$xxmin,$thisymin],[$val,$thisymax]);ASnoreg--;ASshaded(\"left\");";
                    $alt .= "Shaded left";
                } else {
                    $path .= "ASnoreg++;rect([$val,$thisymin],[$xxmax,$thisymax]);ASnoreg--;ASshaded(\"right\");";
                    $alt .= "Shaded right";
                }
            }
            $commands .= $path;
            continue;
        }
        $avoid = array();
        $domainlimited = false;
        if (isset($function[2]) && $function[2] != '') {
            $xmin = evalbasic($function[2], true, true);
            $domainlimited = true;
            if (!is_numeric($xmin)) {
                echo "Invalid function xmin $xmin";
                continue;
            }
        } else {
            $xmin = $winxmin;
        }
        if (isset($function[3]) && $function[3] != '') {
            $xmaxarr = explode('!', $function[3]);
            if ($xmaxarr[0] != '') {
                $xmax = evalbasic($xmaxarr[0], true, true);
            } else {
                $xmax = $winxmax;
            }
            if (!is_numeric($xmax)) {
                echo "Invalid function xmax $xmax";
                continue;
            }
            if (count($xmaxarr) > 1) {
                $avoid = array_slice($xmaxarr, 1);
                sort($avoid);
            }
            $domainlimited = true;
        } else {
            $xmax = $winxmax;
        }

        if ($_SESSION['graphdisp'] == 0) {
            if (is_numeric($function[0]) && $noyaxis) {
                // TODO!  Not sure this is right. Maybe oversimplifies the graph in some cases
                if ($xmin < $winxmin) {
                    $xmin = 'negative infinity';
                }
                if ($xmax > $winxmax) {
                    $xmax = 'infinity';
                }
                $alt .= ". Line segment from $xmin to $xmax. ";
                continue;
            } else if (($xmax - $xmin > 2 && $xmax==(int)$xmax && $xmin==(int)$xmin) || $xmax == $xmin) {
                $dx = 1;
                $stopat = min(10000, ($xmax - $xmin) + 1);
            } else {
                $dx = ($xmax - $xmin) / 10;
                $stopat = 11; //($domainlimited?10:11);
            }
            if ($xmax != $xmin) {
                $alt .= "<table class=stats><thead><tr><th>$xvar</th><th>$yvar</th></thead></tr><tbody>";
            } else if ($alt !== '') {
                $alt .= '. ';
            }
        } else {
            $dx = ($xmax - $xmin + ($domainlimited ? 0 : 10 * ($xmax - $xmin) / $plotwidth)) / 100;
            $stopat = ($domainlimited ? 101 : 102);
            if ($xmax == $xmin) {
                $stopat = 1;
            }
        }
        if ($xmax == $xmin) {
            $xrnd = 6;
            $yrnd = ($ymax == $ymin) ? 6 : max(0, intval(floor(-log10(abs($ymax - $ymin)) - 1e-12)) + 5);
        } else {
            $xrnd = max(0, intval(floor(-log10(abs($xmax - $xmin)) - 1e-12)) + 5);
            $yrnd = ($ymax == $ymin) ? 6 : max(0, intval(floor(-log10(abs($ymax - $ymin)) - 1e-12)) + 5);
        }

        $lasty = 0;
        $lastl = 0;
        $px = null;
        $py = null;
        $pyorig = null;
        $pathstr = '';
        $firstpoint = false;
        $nextavoid = null;
        $fx = array();
        $fy = array();
        $yyaltmin = -1e10;//$yymin - .5 * ($yymax - $yymin);
        $yyaltmax = 1e10; //$yymax + .5 * ($yymax - $yymin);
        if (count($avoid) > 0) {
            $nextavoid = array_shift($avoid);
        }
        $adaptive = false;
        if (!$isparametric && $_SESSION['graphdisp'] != 0 && $xmax > $xmin && $ymax > $ymin) {
            // adaptive sampling: more points where the curve bends, fewer where it's straight
            $xpad = $domainlimited ? 0 : 5 * ($xmax - $xmin) / $plotwidth;
            list($xs, $ys, $brk) = adaptiveplotsamples(
                $evalfunc,
                $xmin + 1E-10 - $xpad,
                $xmax - 1E-10 + $xpad,
                $plotwidth / ($xmax - $xmin),
                $plotheight / ($ymax - $ymin),
                $ymin - ($ymax - $ymin),
                $ymax + ($ymax - $ymin)
            );
            $stopat = count($xs);
            $adaptive = true;
        }
        for ($i = 0; $i < $stopat; $i++) {
            if ($isparametric) {
                $t = $xmin + $dx * $i + 1E-10;
                if (in_array($t, $avoid)) {
                    continue;
                }
                $x = $evalxfunc(['t' => $t]);
                $yorig = $evalyfunc(['t' => $t]);
                if (isNaN($x) || isNaN($yorig)) {
                    continue;
                }
                $x = cleanround($x, $xrnd); //round(eval("return ($xfunc);"),3);
                $y = cleanround($yorig, $yrnd); //round(eval("return ($yfunc);"),3);
                if ($xmax != $xmin && $y > $yyaltmin && $y < $yyaltmax && $_SESSION['graphdisp'] == 0) {
                    $alt .= "<tr><td>$x</td><td>$y</td></tr>";
                }
            } else {
                if ($adaptive) {
                    $x = $xs[$i];
                } else {
                    $x = $xmin + $dx * $i + (($i < $stopat / 2) ? 1E-10 : -1E-10) - (($domainlimited || $_SESSION['graphdisp'] == 0) ? 0 : 5 * abs($xmax - $xmin) / $plotwidth);
                }
                if (in_array($x, $avoid)) {
                    continue;
                }
                //echo $func.'<br/>';
                $yorig = $adaptive ? $ys[$i] : $evalfunc(['x' => $x]);

                if (isNaN($yorig)) {
                    if ($lastl != 0) {
                        if ($py !== null) {
                            $pathstr .= ",[$px,$py]";
                        }
                        $pathstr .= ']);';
                        $lastl = 0;
                        $px = null;
                        $py = null;
                    }
                    continue;
                }
                $y = cleanround($yorig, $yrnd); //round(eval("return ($func);"),3);
                $x = cleanround($x, $xrnd);
                if ($xmax != $xmin && $y > $yyaltmin && $y < $yyaltmax && $_SESSION['graphdisp'] == 0) {
                    $alt .= "<tr><td>$x</td><td>$y</td></tr>";
                }
            }

            if ($i < 2 || $i == $stopat - 2) {
                $fx[$i] = $x;
                $fy[$i] = $y;
            }

            if (isNaN($y)) {
                continue;
            }

            if ($py === null) { //starting line

            } else if ($y > $yymax || $y < $yymin) { //going or still out of bounds
                if ($py <= $yymax && $py >= $yymin) { //going out

                    $origy = $y;
                    if ($isparametric) {
                        $y = $evalyfunc(['t' => $t - 1E-10]);
                        $tempy = $evalyfunc(['t' => $t - $dx / 100 - 1E-10]);
                        $temppy = $evalyfunc(['t' => $t - $dx + $dx / 100]);
                    } else {
                        $y = $evalfunc(['x' => $x - 1E-10]);
                        $tempy = $evalfunc(['x' => $x - $dx / 100 - 1E-10]);
                        $temppy = $evalfunc(['x' => $px + 1 / pow(10, $xrnd)]);
                    }

                    if ($temppy > $pyorig) { //if ($tempy<$y) { // going up
                        $iy = $yymax;
                        //if jumping from top of graph to bottom, change value
                        //for interpolation purposes
                        if ($y < $yymin) {
                            $y = $yymax + .5 * ($ymax - $ymin);
                        }
                    } else { //going down
                        $iy = $yymin;
                        if ($y > $yymax) {
                            $y = $yymin - .5 * ($ymax - $ymin);
                        }
                    }
                    $ix = ($y != $py) ? round(($x - $px) * ($iy - $py) / ($y - $py) + $px, $xrnd) : round(($x + $px) / 2, $xrnd);
                    if ($lastl == 0) {
                        $pathstr .= "path([";
                    } else {
                        $pathstr .= ",";
                    }
                    $pathstr .= "[$px,$py],[$ix,$iy]]);";
                    if ($y < $yymax && $y > $yymin) { // lost out of boundness. restore orig
                        $y = $origy;
                    }
                    $lastl = 0;
                } else { //still out

                }
            } else if ($py > $yymax || $py < $yymin) { //coming or staying in bounds?
                if ($y <= $yymax && $y >= $yymin) { //coming in
                    //need to determine which direction.  Let's calculate an extra value
                    //and need un-rounded y-value for comparison
                    if ($isparametric) {
                        $y = $evalyfunc(['t' => $t - 1E-10]);
                        $tempy = $evalyfunc(['t' => $t - $dx / 100 - 1E-10]);
                    } else {
                        $y = $evalfunc(['x' => $x - 1E-10]);
                        // step size is variable when adaptively sampled
                        $tempy = $evalfunc(['x' => $x - ($adaptive ? $x - $px : $dx) / 100 - 1E-10]);
                    }
                    if ($tempy > $y) { //seems to be coming down
                        $iy = $yymax;
                        if ($py < $yymin) {
                            $py = $yymax + .5 * ($ymax - $ymin);
                        }
                    } else { //coming from bottom
                        $iy = $yymin;
                        if ($py > $yymax) {
                            $py = $yymin - .5 * ($ymax - $ymin);
                        }
                    }
                    $ix = ($y != $py) ? round(($x - $px) * ($iy - $py) / ($y - $py) + $px, $xrnd) : round(($x + $px) / 2, $xrnd);
                    if ($lastl == 0) {
                        $pathstr .= "path([";
                    } else {
                        $pathstr .= ",";
                    }
                    $pathstr .= "[$ix,$iy]";
                    $lastl++;
                } else { //still out

                }
            } else if ($adaptive && !empty($brk[$i])) {
                // sampler found a jump discontinuity between the previous point
                // and this one. End the path at the previous point (a lone point is dropped)
                if ($lastl > 0) {
                    $pathstr .= ",[$px,$py]]);";
                }
                $lastl = 0;
                if ($py < $absymin) {
                    $absymin = $py;
                }
                if ($py > $absymax) {
                    $absymax = $py;
                }
            } else { //all in
                if ($lastl == 0) {
                    $pathstr .= "path([";
                } else {
                    $pathstr .= ",";
                }
                $pathstr .= "[$px,$py]";
                $lastl++;
                if (
                    $nextavoid !== null && $x > $nextavoid &&
                    abs($y - $py) > .4 * ($yymax - $yymin)
                ) {
                    // graph jumps over domain gap; break it
                    $ix = ($px + $nextavoid) / 2;
                    $iy = ($py < .5 * ($yymax + $yymin)) ? $yymin : $yymax;
                    $pathstr .= ",[$ix,$iy]]);";
                    $ix = ($x + $nextavoid) / 2;
                    $iy = ($y < .5 * ($yymax + $yymin)) ? $yymin : $yymax;
                    $pathstr .= "path([[$ix,$iy]";
                    $lastl = 1;
                }
                if ($i == $stopat - 1 && $lastl > 0) {
                    $pathstr .= ",[$x,$y]";
                }
                if ($py < $absymin) {
                    $absymin = $py;
                }
                if ($py > $absymax) {
                    $absymax = $py;
                }
            }
            $px = $x;
            $py = $y;
            $pyorig = $yorig;

            if ($nextavoid !== null && $x > $nextavoid) {
                // grab next avoid point
                if (count($avoid) > 0) {
                    $nextavoid = array_shift($avoid);
                } else {
                    $nextavoid = null;
                }
            }
            /*if (abs($y-$lasty) > ($ymax-$ymin)) {
				if ($lastl > 1) { $pathstr .= ']);'; $lastl = 0;}
				$lasty = $y;
			} else {
				if ($lastl == 0) {$pathstr .= "path([";} else { $pathstr .= ",";}
				$pathstr .= "[$x,$y]";
				$lasty = $y;
				$lastl++;
				if ($y<$absymin) {
					$absymin = $y;
				}
				if ($y>$absymax) {
					$absymax = $y;
				}
			}
			*/
        }

        if ($lastl > 0) {
            $pathstr .= "]);";
        }
        // Pass the start/end markers into the first/last path() call, so that the graph's
        // keyboard navigation treats them as ends of the path rather than separate dots.
        // Only done when the path really starts/ends at the marker location. If the curve is
        // clipped there (leaves the graph window), the marker would be off-screen, so it is skipped.
        $startattached = false;
        $endattached = false;
        $pathout = $pathstr;
        $mkjs = ['open' => '"open"', 'closed' => '"closed"', 'arrow' => '"arrow"'];
        $pieces = preg_split('/(?<=\]\);)/', $pathstr, -1, PREG_SPLIT_NO_EMPTY);
        $npieces = count($pieces);
        if ($npieces > 0) {
            if (
                isset($function[4]) && isset($mkjs[$function[4]]) && isset($fx[0]) &&
                strpos($pieces[0], "path([[{$fx[0]},{$fy[0]}],") === 0
            ) {
                $startattached = true;
            }
            if (
                isset($function[5]) && isset($mkjs[$function[5]]) &&
                substr($pieces[$npieces - 1], -strlen(",[$x,$y]]);")) === ",[$x,$y]]);"
            ) {
                $endattached = true;
            }
        }
        if ($startattached || $endattached) {
            foreach ($pieces as $pi => $piece) {
                $smk = ($pi == 0 && $startattached) ? $mkjs[$function[4]] : 'null';
                $emk = ($pi == $npieces - 1 && $endattached) ? $mkjs[$function[5]] : 'null';
                if ($smk != 'null' || $emk != 'null') {
                    $pieces[$pi] = substr($piece, 0, -2) . ",null,\"\",$smk,$emk);";
                }
            }
            $pathout = implode('', $pieces);
        }
        if ($isineq || $shadenote !== '') {
            $path .= "ASmarkShadeStart();";
        }
        $path .= $pathout;
        if ($shadenote !== '') {
            $path .= "ASshaded(\"$shadenote\");";
        }
        if ($xmax != $xmin && $_SESSION['graphdisp'] == 0) {
            $alt .= "</tbody></table>\n";
        }

        if ($isineq) {
            // combine multiple paths together
            if ($domainlimited) {
                $thisxxmin = $xmin;
                $thisxxmax = $xmax;
            } else {
                $thisxxmin = $xxmin;
                $thisxxmax = $xxmax;
            }
            $pathstr = str_replace(']);path([', ',', $pathstr);
            $pathstr = substr($pathstr, 0, -3);
            preg_match('/^path\(\[\[(-?[\d\.]+),(-?[\d\.]+).*(-?[\d\.]+),(-?[\d\.]+)\]$/', $pathstr, $matches);
            if (isset($matches[4])) {
                $sig = ($thisxxmax - $thisxxmin) / 100;
                $ymid = ($yymax + $yymin) / 2;
                if ($ineqtype[0] == '<') {
                    if (abs($matches[3] - $thisxxmax) > $sig && $matches[4] > $ymid) {
                        $pathstr .= ",[$thisxxmax,$yymax]"; //need to add upper right corner
                    }
                    $pathstr .= ",[$thisxxmax,$yymin],[$thisxxmin,$yymin]";
                    if (abs($matches[1] - $thisxxmin) > $sig  && $matches[2] > $ymid) {
                        $pathstr .= ",[$thisxxmin,$yymax]"; //need to add upper left corner
                    }
                    $pathstr .= ']);';
                } else {
                    if (abs($matches[3] - $thisxxmax) > $sig && $matches[4] < $ymid) {
                        $pathstr .= ",[$thisxxmax,$yymin]"; //need to add lower right corner
                    }
                    $pathstr .= ",[$thisxxmax,$yymax],[$thisxxmin,$yymax]";
                    if (abs($matches[1] - $thisxxmin) > $sig  && $matches[2] < $ymid) {
                        $pathstr .= ",[$thisxxmin,$yymin]"; //need to add lower left corner
                    }
                    $pathstr .= ']);';
                }
                if (isset($function[1])) {
                    $path .= 'fill="trans' . asciisvgstr($function[1]) . '";';
                } else {
                    $path .= "fill=\"transblue\";";
                }
                $path .= "stroke=\"none\";strokedasharray=\"none\";ASnoreg++;$pathstr" .
                    "ASnoreg--;ASshaded(\"" . ($ineqtype[0] == '<' ? 'below' : 'above') . "\");";
            } else {
                if (($ineqtype[0] == '<' && $y>$ymax) || 
                    ($ineqtype[0] == '>' && $y<$ymin)
                ) {
                    $path .= 'stroke="none";';
                    if (isset($function[1])) {
                        $path .= 'fill="trans' . asciisvgstr($function[1]) . '";';
                    } else {
                        $path .= "fill=\"transblue\";";
                    }
                    $path .= "ASnoreg++;rect([$thisxxmin,$yymin],[$thisxxmax,$yymax]);ASnoreg--;" .
                        "ASshaded(\"" . ($ineqtype[0] == '<' ? 'below' : 'above') . "\");";
                }
            }
        }
        // the dots/arrows themselves were drawn by path() above, if the path reaches that point
        if (isset($function[5]) && $function[5] == 'open') {
            $alt .= "Open dot at ($x,$y). ";
        } else if (isset($function[5]) && $function[5] == 'closed') {
            $alt .= "Closed dot at ($x,$y). ";
        } else if (isset($function[5]) && $function[5] == 'arrow' && isset($fx[$stopat - 2])) {
            $alt .= "Arrow at ($x,$y). ";
        }
        if (isset($function[4]) && $function[4] == 'open' && isset($fx[0])) {
            $alt .= "Open dot at ({$fx[0]},{$fy[0]}). ";
        } else if (isset($function[4]) && $function[4] == 'closed' && isset($fx[0])) {
            $alt .= "Closed dot at ({$fx[0]},{$fy[0]}). ";
        } else if (isset($function[4]) && $function[4] == 'arrow' && isset($fx[1])) {
            $alt .= "Arrow at ({$fx[0]},{$fy[0]}). ";
        }

        $commands .= $path;
    }
    if ($yminauto) {
        $ymin = max($absymin, $ymin);
    }
    if ($ymaxauto) {
        $ymax = min($absymax, $ymax);
    }
    $commands = "setBorder(5); initPicture({$winxmin},{$winxmax},{$ymin},{$ymax});" . $commands;
    if ($hasaxislabels) {
        $alt = "Graphing window shows horizontal axis" .
            ($xvar == '' ? '' : " labeled $xvar") . ": {$winxmin} to {$winxmax}" .
            ($noyaxis? "" : ", vertical axis" .
                ($yvar == '' ? '' : " labeled $yvar") . ": {$ymin} to {$ymax}") . '.&nbsp;' . $alt;
    } else {
        $alt = "Graphing window shows horizontal axis: {$winxmin} to {$winxmax}" . 
            ($noyaxis?"":", vertical axis: {$ymin} to {$ymax}") . '.&nbsp;' . $alt;
    }

    if ($_SESSION['graphdisp'] == 0) {
        if (count(array_unique($allcolors)) == 1) {
            $alt = str_replace(', color ' . $allcolors[0], '', $alt);
        }
        $out = ($globalalt == '') ? $alt : $globalalt;
        if ($fracx !== null) {
            $out = addfractionaxislabels($out, $fracx);
        }
        return $out;
    } else {
        $out = "<embed type='image/svg+xml' align='middle' width='$plotwidth' height='$plotheight' script='".Sanitize::encodeStringForDisplay($commands)."' />\n";
        if ($fracx !== null) {
            $out = addfractionaxislabels($out, $fracx);
        }
        if ($fracy !== null) {
            $out = addfractionaxislabels($out, $fracy, 'y');
        }
        return $out;
    }
}

/*
 Adaptively sample $f(['x'=>x]) over [$xa,$xb].
 Starts with a uniform grid of $nseed intervals, then recursively bisects any
 interval whose midpoint is more than $tol screen pixels from the chord joining
 its endpoints. y is clamped to [$ylo,$yhi] before comparing, so wildly
 off-screen values don't trigger refinement. Intervals with an undefined
 endpoint or midpoint are also bisected (down to $maxdepth) to locate domain
 edges and asymptotes.
 A jump discontinuity is flagged when an interval that is still too curved at
 $maxdepth has both ends on screen, a vertical gap over $jumppx pixels, and a
 gap that hasn't shrunk (>=90%) since the previous bisection. A continuous
 steep curve's gap shrinks as the interval does; a jump's doesn't.
 $pxperx, $pxpery: pixels per unit in x and y.
 Returns [array of x, array of raw f values, array of break flags]
 where $brk[i] is set if point i shouldn't be connected to point i-1.
*/
function adaptiveplotsamples($f, $xa, $xb, $pxperx, $pxpery, $ylo, $yhi, $nseed = 47, $maxdepth = 7, $tol = 0.25, $maxpts = 2500, $jumppx = 3) {
    // odd seed count so the grid is unlikely to line up with a function's period
    $nseed = is_nicenumber($nseed) ? min(1000, max(1, (int)$nseed)) : 47;
    $maxdepth = is_nicenumber($maxdepth) ? min(20, max(0, (int)$maxdepth)) : 7;
    $xs = [$xa];
    $ys = [$f(['x' => $xa])];
    $brk = [];
    $screeny = function ($y) use ($ylo, $yhi, $pxpery) {
        return $pxpery * min($yhi, max($ylo, $y));
    };
    $rec = function ($x0, $y0, $x1, $y1, $d, $pgap) use (&$rec, &$xs, &$ys, &$brk, $f, $screeny, $ylo, $yhi, $maxdepth, $tol, $maxpts, $jumppx) {
        $nan0 = isNaN($y0);
        $nan1 = isNaN($y1);
        $gap = ($nan0 || $nan1) ? 0 : abs($screeny($y1) - $screeny($y0));
        if ($d < $maxdepth && count($xs) < $maxpts) {
            $xm = ($x0 + $x1) / 2;
            if ($xm == $x0 || $xm == $x1) {
                $xs[] = $x1;
                $ys[] = $y1;
                return;
            }
            $ym = $f(['x' => $xm]);
            $nanm = isNaN($ym);
            if ($nan0 && $nan1 && $nanm) {
                $split = false;
            } else if ($nan0 || $nan1 || $nanm) {
                $split = true;
            } else {
                $split = abs($screeny($ym) - ($screeny($y0) + $screeny($y1)) / 2) > $tol;
            }
            if ($split) {
                $rec($x0, $y0, $xm, $ym, $d + 1, $gap);
                $rec($xm, $ym, $x1, $y1, $d + 1, $gap);
                return;
            }
        } else if (
            $d >= $maxdepth && !$nan0 && !$nan1 && $gap > $jumppx && $gap >= 0.9 * $pgap &&
            $y0 >= $ylo && $y0 <= $yhi && $y1 >= $ylo && $y1 <= $yhi
        ) {
            $brk[count($xs)] = 1;
        }
        $xs[] = $x1;
        $ys[] = $y1;
    };
    $step = ($xb - $xa) / $nseed;
    $x0 = $xa;
    $y0 = $ys[0];
    for ($j = 1; $j <= $nseed; $j++) {
        $x1 = ($j == $nseed) ? $xb : $xa + $step * $j;
        $y1 = $f(['x' => $x1]);
        $rec($x0, $y0, $x1, $y1, 0, 0);
        $x0 = $x1;
        $y0 = $y1;
    }
    return [$xs, $ys, $brk];
}

function addplotborder($plot,$left, $bottom = 5, $right = 5, $top = 5) {
    $border = implode(',', array_map('floatval', [$left, $bottom, $right, $top]));
    return preg_replace("/setBorder\(.*?\);/", "setBorder($border);", $plot);
    //return str_replace("setBorder(5)","setBorder($left,$bottom,$right,$top)",$plot);

}

function replacealttext($plot, $alttext) {
    if ($_SESSION['graphdisp'] == 0) {
        return $alttext;
    } else {
        if (strpos($plot, 'alt="') !== false) { // remove alt attribute because svg will be aria-hidden
            $plot = preg_replace('/alt="[^"]*"/', 'alt=""', $plot);
        }
        if (strpos($plot, 'data-noexplore') === false && empty($GLOBALS['hide-sronly'])) {
            $plot = str_replace('<embed ', '<embed data-noexplore="1" ', $plot);
        }
        // put alt in sr-only
        if (empty($GLOBALS['hide-sronly'])) {
            if (strpos($plot,'class="sr-only"') !== false) { // replace
                $plot = preg_replace('/class="sr-only">.*?<wbr\/><\//', 'class="sr-only">'.$alttext.'<wbr/></', $plot);
            } else {
                $plot .= '<div class="sr-only">' . $alttext . '<wbr/></div>';
            }
        }
        return $plot;
    }
}

// for addlabel and addlabelabs: when $opts is an array, returns $defaults with
// any of the keys color, loc, angle, size, alt, weight, style, background overridden by $opts
function addlabel_options($opts, $defaults) {
    if (is_array($opts)) {
        foreach (['color', 'loc', 'angle', 'size', 'alt', 'weight', 'style', 'background'] as $key) {
            if (isset($opts[$key])) {
                $defaults[$key] = $opts[$key];
            }
        }
    }
    return $defaults;
}

// for addlabel and addlabelabs: the style, weight, size, color, background arguments of text/textabs
function addlabel_fontargs($o) {
    $str = function ($v) {
        return ($v === null || $v === '') ? 'null' : '"' . asciisvgstr($v) . '"';
    };
    $size = (is_numeric($o['size']) && $o['size'] > 0) ? floatval($o['size']) : 'null';
    return $str($o['style']) . ',' . $str($o['weight']) . ",$size," .
        '"' . asciisvgstr($o['color']) . '",' . $str($o['background'] ?? null);
}

// $color can instead be an array with any of the keys
// color, loc, angle, size, alt, weight, style, background
function addlabel($plot, $x, $y, $lbl, $color = "black", $loc = "", $angle = 0, $size = 0, $alt = null) {
    if (is_array($color)) {
        $o = addlabel_options($color, ['color' => 'black', 'loc' => '', 'angle' => 0, 'size' => 0,
            'alt' => null, 'weight' => null, 'style' => null]);
    } else {
        $o = ['color' => $color, 'loc' => $loc, 'angle' => $angle, 'size' => $size,
            'alt' => $alt, 'weight' => null, 'style' => null];
    }
    if ($_SESSION['graphdisp'] == 0) {
        if ($o['alt'] === null) {
            return $plot . "Label &quot;$lbl&quot; at ($x,$y). ";
        } else {
            return $plot . $o['alt'];
        }
    }
    // $x and $y can be expressions, so they are only encoded for the attribute
    $x = Sanitize::encodeStringForDisplay($x);
    $y = Sanitize::encodeStringForDisplay($y);
    $lbl = asciisvgstr(strip_tags($lbl));
    $loc = asciisvgstr($o['loc']);
    $angle = asciisvgstr($o['angle']);

    // font settings are passed as arguments, so they apply to this label only
    $outstr = "text([$x,$y],\"$lbl\",\"$loc\",\"$angle\"," . addlabel_fontargs($o) . ");";
    $plot = str_replace("' />", "$outstr' />", $plot);
    return $plot;
}

// $color can instead be an array with any of the keys
// color, loc, angle, size, alt, weight, style, background
function addlabelabs($plot, $x, $y, $lbl, $color='black', $loc='', $angle='', $alt=null) {
    if (is_array($color)) {
        $o = addlabel_options($color, ['color' => 'black', 'loc' => '', 'angle' => '', 'size' => 0,
            'alt' => null, 'weight' => null, 'style' => null]);
    } else {
        $o = ['color' => $color, 'loc' => $loc, 'angle' => $angle, 'size' => 0,
            'alt' => $alt, 'weight' => null, 'style' => null];
    }
    if ($_SESSION['graphdisp'] == 0) {
        if ($o['alt'] === null) {
            return $plot . "Label &quot;$lbl&quot; at pixel coordinates ($x,$y). ";
        } else {
            return $plot . $o['alt'];
        }
    }
    $x = Sanitize::encodeStringForDisplay($x);
    $y = Sanitize::encodeStringForDisplay($y);
    $lbl = asciisvgstr($lbl);
    $loc = asciisvgstr($o['loc']);
    $angle = asciisvgstr($o['angle']);
    // font settings are passed as arguments, so they apply to this label only
    $outstr = "textabs([$x,$y],\"$lbl\",\"$loc\",\"$angle\",null," . addlabel_fontargs($o) . ");";
    $plot = str_replace("' />", "$outstr' />", $plot);
    return $plot;
}

function adddrawcommand($plot, $cmd) {
    $cmd = str_replace("'", '"', $cmd);
    $end = "' />";
    if (preg_match("/'(\s+alt=\"[^\"]*\")?\s*\/>/", $cmd, $m)) {
        $end = $m[0];
    }
    return str_replace("' />", Sanitize::encodeStringForDisplay($cmd) . $end, $plot);
}

function mergeplots($plota) {
    $n = func_num_args();
    if ($n == 1) {
        return $plota;
    }
    $plota = preg_replace('/<span.*?<\/span>/', '', $plota);
    for ($i = 1; $i < $n; $i++) {
        $plotb = func_get_arg($i);
        if ($_SESSION['graphdisp'] == 0) {
            $newtext = preg_replace('/^Graphs.*?y:.*?to.*?\.\s/', '', $plotb);
            $plota .= $newtext;
        } else {
            $plotb = preg_replace('/<span.*?<\/span>/', '', $plotb);
            $newcmds = preg_replace('/^.*?initPicture\(.*?\);\s*(axes\(.*?\);)?(.*?)\'\s*\/>.*$/', '$2', $plotb);
            $plota = str_replace("' />", trim($newcmds) . "' />", $plota);
        }
    }
    return $plota;
}

function addfractionaxislabels($plot, $step, $axis = "x") {
    if ($_SESSION['graphdisp'] == 0) {
        return $plot .= "Horizontal axis labels in steps of " . Sanitize::encodeStringForDisplay($step) . ".";
    }
    if (strpos($step, '/') === false) {
        $num = $step;
        $den = 1;
    } else {
        list($num, $den) = explode('/', $step);
    }
    $ispi = false;
    if (strpos($num, 'pi') !== false) {
        $ispi = true;
        $num = str_replace(['*pi', 'pi'], '', $num);
        if ($num == '') {
            $num = 1;
        }
    }
    if (!is_numeric($num) || !is_numeric($den) || $den == 0) {
        echo 'invalid step in addfractionaxislabels';
        return $plot;
    }

    preg_match('/initPicture\(([\-\d\.]+),([\-\d\.]+),([\-\d\.]+),([\-\d\.]+)\)/', $plot, $matches);
    
    if (!isset($matches[4])) {
        echo "addfractionaxislabels: input must be a plot";
        return $plot;
    }
    if ($axis === 'x') {
        $min = $matches[1];
        $max = $matches[2];
        $crossrange = $matches[4] - $matches[3];
    } else if ($axis === 'y') {
        $min = $matches[3];
        $max = $matches[4];
        $crossrange = $matches[2] - $matches[1];
    }
    $stepn = $num / $den;
    if ($ispi) {
        $stepn *= M_PI;
    }
    if ($stepn == 0) {
        echo "error: bad step size on pilabels";
        return;
    }
    if (in_array($_SESSION['graphdisp'] ?? 0, [1, 3])) {
        // SVG: asciisvg's axes() accepts a fraction string for the step, and draws the
        // ticks and fraction labels itself (not explorable, and used for keyboard steps)
        $jsstep = (($ispi && $num == 1) ? '' : $num) . ($ispi ? 'pi' : '') . ($den == 1 ? '' : '/' . $den);
        if ($axis === 'x') {
            return preg_replace('/axes\([^,]*,/', 'axes("' . $jsstep . '",', $plot, 1);
        } else {
            return preg_replace('/axes\(([^,]*),[^,]*,/', 'axes($1,"' . $jsstep . '",', $plot, 1);
        }
    }
    $tm = -.02 * $crossrange;
    $tx = .02 * $crossrange;
    $step = ceil($min / $stepn);
    $totstep = ceil(($max - $min) / $stepn);
    if (!is_finite($totstep) || $totstep > 1000) {
        echo "error: too many steps in addfractionaxislabels";
        return $plot;
    }

    $outst = 'fontfill="black";strokewidth=0.5;stroke="black";';
    for ($i = 0; $i < $totstep; $i++) {
        $av = $step * $stepn;
        if (abs($av) < .01) {
            $step++;
            continue;
        }
        $g = gcd($step * $num, $den);
        $n = ($step * $num) / $g;
        $d = $den / $g;
        if ($ispi) {
            if ($n == 1) {
                $ld = '&pi;';
            } else if ($n == -1) {
                $ld = '-&pi;';
            } else {
                $ld = "$n&pi;";
            }
        } else {
            $ld = $n;
        }
        
        // image output
        if ($d != 1) {
            $ld .= "/$d";
        }
        if ($axis === 'x') {
            $outst .= "line([$av,$tm],[$av,$tx]); text([$av,$tm],\"$ld\",\"below\");";
        } else if ($axis === 'y') {
            $outst .= "line([$tm,$av],[$tx,$av]); text([$tm,$av],\"$ld\",\"left\");";
        }
        $step++;
    }
    // suppress the default axis labels by changing the dx/dy to negative
    if ($axis === 'x') {
        $plot = preg_replace('/axes\(.*?,/', 'axes(-100,', $plot);
    } else if ($axis === 'y') {
        $plot = preg_replace('/axes\((.*?),.*?,/', 'axes($1,-100,', $plot);
    }
    return str_replace("' />", "$outst' />", $plot);
}

function connectthedots($xarray, $yarray, $color = 'black', $thick = 1, $startdot = '', $enddot = '') {
    if (!is_array($xarray) || !is_array($yarray)) {
        echo "Error: x array and y array need to be arrays";
        return [];
    }
    if (count($xarray) != count($yarray)) {
        echo "Error: x array and y array need to have the same number of elements";
        return [];
    }
    $outarr = array();
    for ($i = 1; $i < count($xarray); $i++) {
        if ($i == 1) {
            $ed = $startdot;
        } else {
            $ed = '';
        }
        if ($i == count($xarray) - 1) {
            $sd = $enddot;
        } else {
            $sd = '';
        }
        if (!isset($xarray[$i]) || !isset($xarray[$i - 1]) || !isset($yarray[$i]) || !isset($yarray[$i - 1])) {
            echo "error: connectthedots needs arrays without missing elements";
            return [];
        }
        if ($xarray[$i - 1] == $xarray[$i]) {
            //vertical line
            $outarr[] = "[{$xarray[$i]},t],$color,{$yarray[$i]},{$yarray[$i - 1]},$sd,$ed,$thick";
        } else {
            $xd = $xarray[$i - 1] - $xarray[$i];
            $yd = $yarray[$i - 1] - $yarray[$i];
            $outarr[] = "[{$xarray[$i]}+t*($xd),{$yarray[$i]}+t*($yd)],$color,0,1,$sd,$ed,$thick";
        }
    }
    return $outarr;
}

function showasciisvg($script, $width = 200, $height = 200, $alt = null, $explorable = true) {
    if (is_array($width)) {
        echo "second argument to showasciisvg should be an integer, not an array";
        $width = 200;
        $height = 200;
        $alt = '';
    }
    $width = is_numeric($width) ? $width : 200;
    $height = is_numeric($height) ? $height : 200;
    $script = preg_replace('~//.*?$~m', '', $script); //remove comments
    $script = preg_replace('~/\*.*?\*/~s', '', $script);
    $script = str_replace(["\r\n", "\r"], "\n", $script); // normalize line endings
    $instr = false;
    $brackdepth = 0;
    $parendepth = 0;
    $strchar = null;
    for ($i = 0; $i < strlen($script); $i++) {
        $c = $script[$i];
        if ($c == '"' || $c == "'") {
            if ($instr && $c === $strchar) {
                $instr = false;
            } else if (!$instr) {
                $instr = true;
                $strchar = $c;
            }
        } else if ($c == '[' && !$instr) {
            $brackdepth++;
        } else if ($c == '(' && !$instr) {
            $parendepth++;
        } else if ($c == ']' && !$instr) {
            $brackdepth--;
        } else if ($c == ')' && !$instr) {
            $parendepth--;
        } else if ($c == "\n" && !$instr && $brackdepth == 0 && $parendepth == 0) {
            $script[$i] = ';';
        } else if ($c == "\n") {
            $script[$i] = ' ';
        }
    }
    $script = str_replace("'", '"', $script);
    $script = Sanitize::encodeStringForDisplay($script);
    if ($alt === null && (!$explorable || $_SESSION['graphdisp'] == 0)) {
        $alt = "[Graphs generated by this script: $script]";
    }
    if ($_SESSION['graphdisp'] == 0) {
        return $alt;
    }
    // $explorable = false: graph is hidden from assistive tech and not keyboard-explorable;
    // the text alternative in $alt is used instead.
    $noexp = (!$explorable && empty($GLOBALS['hide-sronly'])) ? " data-noexplore='1'" : '';
    $out = "<embed type='image/svg+xml' align='middle' width='$width' height='$height'$noexp script='$script' />";
    if (empty($GLOBALS['hide-sronly']) && !empty($alt)) {
        $out .= '<div class="sr-only">' . $alt . '<wbr/></div>';
    }
    return $out;
}

function arraystodots($x, $y) {
    if (!is_array($x) || !is_array($y)) {
        echo "Error: inputs to arraystodots must be arrays";
        return [];
    }
    $out = array();
    for ($i = 0; $i < count($x); $i++) {
        if (is_array($x[$i]) || is_array($y[$i])) {
            echo "Error: inputs to arraystodots must be arrays of numbers";
            return [];
        }
        $out[] = $x[$i] . ',' . $y[$i];
    }
    return $out;
}

function arraystodoteqns($x, $y, $color = 'blue') {
    if (!is_array($x) || !is_array($y)) {
        echo "Error: inputs to arraystodoteqns must be arrays";
        return [];
    }
    if (count($x) != count($y)) {
        echo "arraystodoteqns x and y should have same length";
    }
    $out = array();
    for ($i = 0; $i < count($x); $i++) {
        if (is_array($x[$i]) || is_array($y[$i])) {
            echo "Error: inputs to arraystodoteqns must be arrays of numbers";
            return [];
        }
        if (isset($y[$i])) {
            $out[] = "dot," . $x[$i] . ',' . $y[$i] . ',closed,' . $color;
        }
    }
    return $out;
}

function textonimage() {
    $args = func_get_args();
    $img = array_shift($args);
    if (count($args)==1 && is_array($args[0])) {
        $args = $args[0];
    }

    if (substr($img, 0, 4) == 'http') {
        $img = '<img src="' . Sanitize::encodeStringForDisplay($img) . '" alt="" />';
    }

    $out = '<div style="position: relative;" class="txtimgwrap">';
    $out .= '<div class="txtimgwrap" style="position:relative;top:0px;left:0px;">' . $img . '</div>';

    $align = '';
    while (count($args) > 2) {
        $text = array_shift($args);
        if ($text == "centerelements") {
            $align = 'transform:translate(-50%,-50%);';
            continue;
        }
        $left = floatval(array_shift($args));
        $top = floatval(array_shift($args));
        $hidden = (strpos($text, '[AB') === false) ? 'aria-hidden=true' : '';
        if ($_SESSION['graphdisp'] == 0) {
            if ($hidden == '') {
                $out .= "<span>$text</span>";
            }
        } else {
            $out .= "<div $hidden style=\"position:absolute;top:{$top}px;left:{$left}px;{$align}\">$text</div>";
        }
    }
    $out .= '</div>';
    return $out;
}

function changeimagesize($img, $w, $h = '') {
    $img = preg_replace('/(width|height)\s*=\s*"?\d+"?/', '', $img);
    $img = preg_replace('/(width|height):\s*\w+;/', '', $img);
    $sizestr = 'width=' . Sanitize::onlyInt($w);
    if ($h != '') {
        $sizestr .= ' height=' . Sanitize::onlyInt($h);
    }
    $img = str_replace('<img', '<img ' . $sizestr, $img);
    return $img;
}

function addimageborder($img, $w = 1, $m = 0) {
    $style = 'border:' . intval($w) . 'px solid black;';
    if ($m > 0) {
        $style .= 'margin:' . intval($m) . 'px;';
    }
    if (strpos($img, 'style=') !== false) {
        $img = str_replace('style="', 'style="' . $style, $img);
    } else {
        $img = str_replace('<img ', '<img style="' . $style . '" ', $img);
    }
    return $img;
}

function invertplot($plot) {
    $plot = preg_replace_callback('/\[([^,\[\]]*?),([^,\[\]]*?)\]/', function($m) {
        return '['.$m[2].','.$m[1].']';
    }, $plot);
    return $plot;
}
