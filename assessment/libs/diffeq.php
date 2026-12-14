<?php

/* Differential equations functions

2023 David Lippman
*/

global $allowedmacros;
array_push($allowedmacros,"diffeq_slopefield", "diffeq_comparegensoln");

// func is either just y'(x,y), or x'(x,y),y'(x,y)
function diffeq_slopefield($func,$options=[]) {
    if ($func == '') { return ''; }
    $xmin = floatval($options['xmin'] ?? -4);
    $xmax = floatval($options['xmax'] ?? 4);
    $ymin = floatval($options['ymin'] ?? -4);
    $ymax = floatval($options['ymax'] ?? 4);
    $xgrid = floatval($options['xgrid'] ?? 0);
    $ygrid = floatval($options['ygrid'] ?? $xgrid);
    $xlbl = floatval($options['xlbl'] ?? 1);
    $ylbl = floatval($options['ylbl'] ?? $xlbl);
    $dx = floatval($options['dx'] ?? 1);
    $dy = floatval($options['dy'] ?? $dx);
    $vars = $options['vars'] ?? 'x,y';
    $width = floatval($options['width'] ?? 300);
    $height = floatval($options['height'] ?? 300);
    $format = $options['format'] ?? 'slopefield';
    if ($format == "vectorfield") {
        if (!isset($options['arrows'])) {$options['arrows'] = true;}
        if (!isset($options['norm'])) {$options['norm'] = false;}
    }
    $showarrows = !empty($options['arrows']) ? true : false;
    $labels = (!empty($options['labels'] ?? true)) ? 1 : 'null';
    $linewidth = floatval($options['linewidth'] ?? 1);
    $color = $options['color'] ?? 'blue';
    $len = floatval($options['length'] ?? 0.75);
    $norm = boolval($options['norm'] ?? true);
    $caption = $options['caption'] ?? '';
    

    $vs = array_map('trim', explode(',',$vars));
    if (!is_finite($xmin) || !is_finite($xmax) || !is_finite($ymin) || !is_finite($ymax) ||
        !is_finite($dx) || !is_finite($dy) ||
        $xmin >= $xmax || $ymin >= $ymax || $dx<=0 || $dy <= 0 || count($vs) != 2 ||
        ($xmax - $xmin) / $dx > 200 || ($ymax - $ymin) / $dy > 200) {
        echo 'invalid options to draw_slopefield';
        return '';
    }
    $ystretch = ($ymax-$ymin)/($xmax-$xmin);
    $len = min($dx,$dy/$ystretch)*$len;
    $xrnd = max(0,intval(floor(-log10(abs($xmax-$xmin))-1e-12))+5);
	$yrnd = max(0,intval(floor(-log10(abs($ymax-$ymin))-1e-12))+5);

    $funcparts = explode(',', $func);
    $issystem = (count($funcparts)==2);
    if ($issystem) {
        $xfunc = makeMathFunction($funcparts[0], $vars);
        $yfunc = makeMathFunction($funcparts[1], $vars);
        if ($xfunc === false || $yfunc === false) { return ''; }
    } else {
        $yfunc = makeMathFunction($funcparts[0], $vars);
        if ($yfunc === false) { return ''; }
        $vx = 1;
    }

    
    $xs = [];
    $ys = [];
    for ($i = 0; $xmin + $i*$dx < $xmax + $dx/2 && $i < 1000; $i++) { $xs[] = $xmin + $i*$dx; }
    for ($i = 0; $ymin + $i*$dy < $ymax + $dy/2 && $i < 1000; $i++) { $ys[] = $ymin + $i*$dy; }

    // The table is only needed when graphs aren't displayed; otherwise the graph is explorable.
    $explorable = true;
    $showtable = ($_SESSION['graphdisp']==0);
    $alt = '';
    if ($showtable) {
        $alt = '<table class=gridded><caption>';
        if (!empty($caption)) {
            $alt .= $caption;
        } else if ($format == 'vectorfield') {
            $alt .= _('Vector field. Each cell lists the vector at that point.');
        } else {
            $alt .= _('Slope field. Each cell lists the slope at that point.');
        }
        $alt .= '</caption><thead><tr><th></th>';
        foreach ($xs as $x) {
            $alt .= '<th>'.$vs[0].'='.round($x,$xrnd).'</th>';
        }
        $alt .= '</tr></thead><tbody>';
    } else {
        $alt = !empty($caption) ? $caption : ($format == 'vectorfield' ? _('Vector field.') : _('Slope field.'));
    }


    $out = "setBorder(10);initPicture($xmin,$xmax,$ymin,$ymax);axes($xlbl,$ylbl,$labels,$xgrid,$ygrid);stroke=\"$color\";fill=\"$color\";";
    if ($showarrows) {
        $out .= 'marker="arrow";';
        $pixlen = min($width/($xmax-$xmin)*$dx, $height/($ymax-$ymin)*$dy);
        $relsize = ($pixlen * .2)/15;
        $out .= "arrowrelsize=$relsize;";
        if ($linewidth > 1) {
            $out .= "arrowoffset=-".($linewidth).';';
        }
    }
    $out .= "strokewidth=$linewidth;";

    $data = [];
    $maxmag = 0;
    foreach ($xs as $xi=>$x) {
        $data[$xi] = [];
        foreach ($ys as $yi=>$y) {
            $vy = $yfunc([$vs[0]=>$x, $vs[1]=>$y]);
            if ($issystem) {
                $vx = $xfunc([$vs[0]=>$x, $vs[1]=>$y]);
            }
            if (!is_finite($vy) || !is_finite($vx)) {
                $data[$xi][$yi] = [];
            } else {
                $mag = sqrt($vx*$vx+$vy/$ystretch*$vy/$ystretch);
                if ($mag > $maxmag) {
                    $maxmag = $mag;
                }
                $data[$xi][$yi] = [$vx,$vy,$mag];
            }
        }
    }

    // Pass the grid values (not the equation) so the graph can be explored by keyboard.
    $jsvals = [];
    foreach ($ys as $yi=>$y) {
        $row = [];
        foreach ($xs as $xi=>$x) {
            $row[] = empty($data[$xi][$yi]) ? 'null' : '['.round($data[$xi][$yi][0],6).','.round($data[$xi][$yi][1],6).']';
        }
        $jsvals[] = '['.implode(',',$row).']';
    }
    if ($explorable) {
        $out .= 'fielddata(['.implode(',',array_map(function($v) use ($xrnd) { return round($v,$xrnd); }, $xs)).'],['.
            implode(',',array_map(function($v) use ($yrnd) { return round($v,$yrnd); }, $ys)).'],['.
            implode(',',$jsvals).'],'.($format == 'vectorfield' ? 'true' : 'false').');';
    }

    foreach ($ys as $yi=>$y) {
        if ($showtable) {
            $alt .= '<tr><th scope=row>'.$vs[1].'='.round($y,$yrnd).'</th>';
        }
        foreach ($xs as $xi=>$x) {
            if (empty($data[$xi][$yi])) {
                if ($showtable) { $alt .= '<td>-</td>'; }
                continue;
            }
            list($vx,$vy,$thismag) = $data[$xi][$yi];
            if ($showtable) {
                if ($format == "vectorfield") {
                    $alt .= '<td>&lang;' . round($vx, 2) .','. round($vy, 2). '&rang;</td>';
                } else {
                    $alt .= '<td>' . ($vx==0 ? _('undefined') : round($vy/$vx, 2)) . '</td>';
                }
            }
            $mag = $norm ? $thismag : $maxmag;
            if ($mag == 0) { continue; }
            if ($format == "vectorfield") {
                $x0 = round($x, $xrnd);
                $x1 = round($x + $vx*$len/$mag, $xrnd);
                $y0 = round($y, $yrnd);
                $y1 = round($y + $vy*$len/$mag, $yrnd);
            } else {
                $x0 = round($x - 0.5*$vx*$len/$mag, $xrnd);
                $x1 = round($x + 0.5*$vx*$len/$mag, $xrnd);
                $y0 = round($y - 0.5*$vy*$len/$mag, $yrnd);
                $y1 = round($y + 0.5*$vy*$len/$mag, $yrnd);
            }
            $out .= "line([$x0,$y0],[$x1,$y1]);";
        }
    }
    if ($explorable) {
        $out .= 'fieldend();';
    }
    if ($showtable) {
        $alt .= '</tbody></table>';
    }
    if ($_SESSION['graphdisp']==0) {
		return $alt;
	} else {
        return showasciisvg($out,$width*1,$height*1,$alt,$explorable);
	}

}

function diffeq_comparegensoln($a,$b,$vars,$const,$tol='.001',$domain='-10,10') {
    if ($a=='' || $b=='') { return false;}
    if (!is_array($vars)) {
        $vars = array_map('trim', explode(',', $vars));
    }
    if (!is_array($const)) {
        $const = array_map('trim', explode(',', $const));
    }
    if (strval($tol)[0]=='|') {
        $abstolerance = floatval(substr($tol,1));
    }
    
    $allvars = implode(',',$vars).','.implode(',',$const);
    list($variables, $tps, $flist) = numfuncGenerateTestpoints($allvars, $domain);
    $vlist = implode(",",$variables);
    $a = numfuncPrepForEval($a, $variables);
    $b = numfuncPrepForEval($b, $variables);

    $afunc = makeMathFunction($a, $vlist, [], $flist, true);
    $bfunc= makeMathFunction($b, $vlist, [], $flist, true);
    if ($afunc === false || $bfunc === false) {
        if (!empty($GLOBALS['inQuestionTesting'])) {
            echo "<p>Debug info: one function failed to compile.</p>";
        }
        return false;
    }

    $avals = [];
    $bvals = [];
    $varcnt = count($vars);
    for ($idx=-1; $idx < count($const); $idx++) {
        for ($i = 0; $i < 20; $i++) {
            $varvals = array();
            for($j=0; $j < count($vars); $j++) {
                $varvals[$vars[$j]] = $tps[$i][$j];
            }
            for($j=0; $j < count($const); $j++) {
                $varvals[$const[$j]] = ($j==$idx)?$tps[$i][$varcnt]:0;
            }
            $avals[$idx][$i] = $afunc($varvals);
            $bvals[$idx][$i] = $bfunc($varvals);

            if ($avals[$idx][$i]===false || $bvals[$idx][$i]===false) {
                return false;
            }
            if ($idx > -1) {
                if (isset($avals[-1][$i]) && !isNaN($avals[-1][$i])) {
                    $avals[$idx][$i] -= $avals[-1][$i];
                }
                if (isset($bvals[-1][$i]) && !isNaN($bvals[-1][$i])) {
                    $bvals[$idx][$i] -= $bvals[-1][$i];
                }
            }
        }
    }
    $usedbs = [];
    for ($ai=-1;$ai<count($const);$ai++) {
        for ($bi=($ai==-1)?-1:0;$bi<($ai==-1?0:count($const));$bi++) {
            if (!empty($usedbs[$bi])) { continue; } // only use each once
            $cntnana = 0;
            $cntnanb = 0;
            $diffnan = 0;
            $cntzero = 0;
            $cntbothzero = 0;
            $ratios = [];
            for ($i = 0; $i < 20; $i++) {
                $aval = $avals[$ai][$i];
                $bval = $bvals[$bi][$i];
                if (isNaN($aval)) {
                    $cntnana++; 
                    if (isNaN($bval)) {
                        $cntnanb++;
                    } else {
                        $diffnan++;
                    }
                    continue;
                } else if (isNaN($bval)) {
                    $cntnanb++;
                    $diffnan++;
                    continue;
                } else if ($ai > -1 && abs($aval)>.00000001 && is_numeric($bval)) {
                    $ratios[] = $bval/$aval;
                    if (abs($bval)<=.00000001 && $aval!=0) {
                        $cntzero++;
                    }
                } else if ($ai > -1 && abs($aval)<=.00000001 && is_numeric($bval) && abs($bval)<=.00000001) {
                    $cntbothzero++;
                }
                // for yp (ai==-1), difference is tested after loop, allowing
                // it to differ by a combination of homogeneous solutions
            }
            if ($cntnana==20 || $cntnanb==20 || ($ai==-1 && $diffnan>1)) {
                // either function evaluated to nan at all points, or for yp, nans are diff
                return false;
            }
            if ($ai==-1) {
                // particular parts may differ by a combo of homogeneous solns
                // (absorbing constants). Least-squares fit b_p - a_p to a's basis.
                $n = count($const);
                $rows = [];
                for ($i = 0; $i < 20; $i++) {
                    if (isNaN($avals[-1][$i]) || isNaN($bvals[-1][$i])) { continue; }
                    if (abs($tps[$i][$varcnt]) < 1e-6) { continue; } // can't normalize basis
                    $row = [];
                    for ($k = 0; $k < $n; $k++) {
                        // basis was evaluated with constant = tps value; normalize to 1
                        $row[$k] = $avals[$k][$i] / $tps[$i][$varcnt];
                    }
                    $row[$n] = $bvals[-1][$i] - $avals[-1][$i];
                    $skip = false;
                    foreach ($row as $v) {
                        if (isNaN($v)) { $skip = true; break; }
                    }
                    if (!$skip) { $rows[$i] = $row; }
                }
                // normal equations M c = rhs
                $M = [];
                for ($r = 0; $r < $n; $r++) {
                    $M[$r] = array_fill(0, $n + 1, 0);
                    foreach ($rows as $row) {
                        for ($c = 0; $c < $n; $c++) {
                            $M[$r][$c] += $row[$r] * $row[$c];
                        }
                        $M[$r][$n] += $row[$r] * $row[$n];
                    }
                }
                // gaussian elimination with partial pivoting
                $coef = array_fill(0, $n, 0);
                $piv = [];
                for ($c = 0; $c < $n; $c++) {
                    $best = $c;
                    for ($r = $c; $r < $n; $r++) {
                        if (abs($M[$r][$c]) > abs($M[$best][$c])) { $best = $r; }
                    }
                    if (abs($M[$best][$c]) < 1e-9) { continue; } // dependent; leave coef 0
                    $tmp = $M[$c]; $M[$c] = $M[$best]; $M[$best] = $tmp;
                    for ($r = 0; $r < $n; $r++) {
                        if ($r == $c) { continue; }
                        $f = $M[$r][$c] / $M[$c][$c];
                        for ($cc = $c; $cc <= $n; $cc++) {
                            $M[$r][$cc] -= $f * $M[$c][$cc];
                        }
                    }
                    $piv[] = $c;
                }
                foreach ($piv as $c) {
                    $coef[$c] = $M[$c][$n] / $M[$c][$c];
                }
                foreach ($rows as $i => $row) {
                    $resid = $row[$n];
                    for ($k = 0; $k < $n; $k++) {
                        $resid -= $coef[$k] * $row[$k];
                    }
                    if (isset($abstolerance)) {
                        if (abs($resid) > $abstolerance-1E-12) {return false;}
                    } else {
                        if (abs($resid)/(abs($avals[-1][$i])+.0001) > $tol-1E-12) {return false;}
                    }
                }
            }
            if ($ai>-1) {
                $match = false;
                if ($cntbothzero > 18-min($cntnana,$cntnanb)) {
                    $match = true;
                } else if (count($ratios)>2 && count($ratios)!=$cntzero) {
                    $meanratio = array_sum($ratios)/count($ratios);
                    $match = true;
                    for ($i=0; $i<count($ratios); $i++) {
                        if (isset($abstolerance)) {
                            if (abs($ratios[$i]-$meanratio) > $abstolerance+1E-12) {$match = false; break;}
                        } else {
                            if ((abs($ratios[$i]-$meanratio)/(abs($meanratio)+.0001) > $tol+1E-12)) {$match = false; break;}
                        }
                    }
                }
                if ($match) {
                    $usedbs[$bi] = 1;
                    continue 2; // continue to next ai
                }
            }
        }
    }
    // see if we matched all
    return (count($usedbs)==count($const)); 
}
