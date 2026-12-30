<?php

class A11yScanner {

private $errors = [[],[],[]];
private $vidids = [];
private $vidlocs = [];
private $cid = 0;
private $DBH;

private $asciisvgpattern = '/\bshowasciisvg\(\s*(?:(?:"(?:[^"\\\\]|\\\\.)*+"|\'(?:[^\'\\\\]|\\\\.)*+\'|\((?:[^()"\']|"(?:[^"\\\\]|\\\\.)*+"|\'(?:[^\'\\\\]|\\\\.)*+\')*+\)|[^,()"\']++)++,\s*){0,2}(?:"(?:[^"\\\\]|\\\\.)*+"|\'(?:[^\'\\\\]|\\\\.)*+\'|\((?:[^()"\']|"(?:[^"\\\\]|\\\\.)*+"|\'(?:[^\'\\\\]|\\\\.)*+\')*+\)|[^,()"\']++)*+\s*\)/i';

public function __construct($DBH, $cid) {
    $this->DBH = $DBH;
    $this->cid = $cid;
}
public function scan($content, $field, $type, $itemname, $link='',$hasa11yalt=false,$link2=null,$errorlevel=1,$isquestion=false) {
    $addederror = false;
    // unescape \" and \' for HTML attribute checks without mangling nested quotes in PHP code
    $htmlcontent = str_replace(['\\\'', '\\"'], ["'", '"'], $content);
    // look for empty text, or missing alt text across all img tags
    if (preg_match_all('/<img\b[^>]*>/i', $htmlcontent, $matches)) {
        $hasmissingalt = false;
        $hasblankalt = false;
        foreach ($matches[0] as $imgtag) {
            if (preg_match('/(?<![\w-])alt\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s>]+))/i', $imgtag, $altmatch)) {
                $altval = ($altmatch[1] ?? '') . ($altmatch[2] ?? '') . ($altmatch[3] ?? '');
                if (trim($altval) == '' && !preg_match('/(?<![\w-])role\s*=\s*["\']?\s*(presentation|none)\b/i', $imgtag)) {
                    $hasblankalt = true;
                }
            } else {
                $hasmissingalt = true;
            }
        }
        if ($hasmissingalt) {
            $this->adderror($errorlevel,_('Missing alt text'), $field, $type, $itemname, $link, $link2);
            $addederror = true;
        }
        if ($hasblankalt) {
            $this->adderror($errorlevel,_('Blank alt text'), $field, $type, $itemname, $link, $link2); 
            $addederror = true;
        }
    }
    // look for data tables with no header cells. Tables with role="presentation"
    // (or role="none") are treated as layout tables and skipped.
    // Content for each table runs from its opening tag to the next </table>
    if (preg_match_all('/<table\b([^>]*)>/i', $htmlcontent, $matches, PREG_SET_ORDER|PREG_OFFSET_CAPTURE)) {
        foreach ($matches as $m) {
            if (preg_match('/(?<![\w-])role\s*=\s*["\']?\s*(presentation|none)\b/i', $m[1][0])) {
                continue;
            }
            $start = $m[0][1] + strlen($m[0][0]);
            $end = stripos($htmlcontent, '</table>', $start);
            $tablecontent = ($end === false) ? substr($htmlcontent, $start) : substr($htmlcontent, $start, $end - $start);
            if (!preg_match('/<th\b/i', $tablecontent)) {
                $this->adderror($errorlevel,_('Table with no header cells (th). If this is a layout table, add role="presentation" or "none"'), $field, $type, $itemname, $link, $link2);
                $addederror = true;
                break; // report once per item
            }
        }
    }
    // look for youtube videos
    if (preg_match_all('/((youtube\.com|youtu\.be)[^>\s"\']*?)["\']/i', $htmlcontent, $matches, PREG_SET_ORDER)) {
        foreach ($matches as $m) {
            if (($vidid = getvideoid($m[1])) !== '') {
                $this->vidids[] = $vidid;
                $this->vidlocs[$vidid] = [$field, $type, $itemname, $link];
            }
        }
    }
    
    if ($isquestion) {
        // look for asciisvg call with undefined alt text.
        // we'll assume if alt text is defined but blank that it was intentional.
        // Skip calls wrapped in replacealttext(...) or assigned to a variable passed to replacealttext() later.
        if (!$hasa11yalt && preg_match_all($this->asciisvgpattern, $content, $svgmatches, PREG_OFFSET_CAPTURE)) {
            $hasunreplacedsvg = false;
            foreach ($svgmatches[0] as $svgm) {
                $before = substr($content, 0, $svgm[1]);
                if (preg_match('/\breplacealttext\s*\(\s*$/i', $before)) {
                    continue;
                }
                if (preg_match('/(\$[a-zA-Z_]\w*(?:\[[^\]]+\])?)\s*\.?=\s*$/', $before, $varm)) {
                    $after = substr($content, $svgm[1] + strlen($svgm[0]));
                    if (preg_match('/\breplacealttext\s*\(\s*' . preg_quote($varm[1], '/') . '\s*,/i', $after)) {
                        continue;
                    }
                }
                $hasunreplacedsvg = true;
                break;
            }
            if ($hasunreplacedsvg) {
                $this->adderror($errorlevel,_('Likely useless auto-generated alt text from showasciisvg'), $field, $type, $itemname, $link, $link2); 
                $addederror = true;
            }
        }
        if (!$hasa11yalt && strpos($content,'textonimage(') !== false && 
            strpos($content,'replacealttext(') === false
        ) {
            // textonimage without replacealttext probably 
            $this->adderror($errorlevel,_('Potential issue: textonimage used without replacealttext'), $field, $type, $itemname, $link, $link2); 
            $addederror = true;
        }
        if (!$hasa11yalt && preg_match('/textonimage\([^\)]*\[AB/', $content) &&
            strpos($content,'readerlabel') === false
        ) {
            //textonimage with AB without readerlabel
            $this->adderror($errorlevel,_('Potential issue: [AB] in textonimage used without readerlabel'), $field, $type, $itemname, $link, $link2); 
            $addederror = true;
        }
        if (!$hasa11yalt && strpos($content,'jsxgraph') !== false && strpos($content,'graphdispmode')===false) {
            $this->adderror($errorlevel,_('Potential issue: question may use jsxgraph'), $field, $type, $itemname, $link, $link2); 
            $addederror = true;
        }
        if (!$hasa11yalt && strpos($content,'geogebra') !== false && strpos($content,'graphdispmode')===false) {
            $this->adderror($errorlevel,_('Potential issue: question may use geogebra'), $field, $type, $itemname, $link, $link2); 
            $addederror = true;
        }
    }
    
    if (!$addederror && $errorlevel == 2) {
        $this->adderror($errorlevel,_('Negative accessibility reviews'), $field, $type, $itemname, $link, $link2); 
    }
    return $addederror;
}
public function scancolors($items, $parent) {
    foreach ($items as $k=>$item) {
        if (is_array($item)) {
            $bnum = $k+1;
            if (!empty($item['colors'])) {
                list($titlebg,$titletext,$blockbg) = explode(',', $item['colors']);
                if ($this->calculateLuminosityRatio($titletext,$titlebg) < 4.5) {
                    $this->adderror(1,
                        _('Insufficient color contrast'), 
                        _('title text and background'), 
                        _('Block'),
                        $item['name'],
                        "course/addblock.php?cid=".$this->cid."&id=" . $parent.'-'.$bnum);
                }
            }
            if (!empty($item['items'])) {
                $this->scancolors($item['items'], $parent.'-'.$bnum);
            }
        }
    }
}

public function adderror($errorlevel,$descr, $loc, $itemtype, $itemname, $link, $link2 = null) {
    $this->errors[$errorlevel][] = [$descr, $loc, $itemtype, $itemname, $link2, $link];
}

public function geterrors() {
    return $this->errors;
}

public function a11ycheckvids() {
    global $CFG;
    if (count($this->vidids) > 0 && isset($CFG['YouTubeAPIKey'])) {
        $this->vidids = array_values(array_unique($this->vidids));
        $ph = Sanitize::generateQueryPlaceholders($this->vidids);
        $stm = $this->DBH->prepare("SELECT vidid,captioned,status FROM imas_captiondata WHERE vidid IN ($ph)");
        $stm->execute($this->vidids);
        $viddata = [];
        while ($row = $stm->fetch(PDO::FETCH_ASSOC)) {
            $viddata[$row['vidid']] = [$row['captioned'], $row['status']];
        }
        $vidtoqueue = [];
        foreach ($this->vidids as $vidid) {
            if (!isset($viddata[$vidid]) || ($viddata[$vidid][0] == 0 && $viddata[$vidid][1] == 0)) {
                $this->adderror(1, sprintf(_('Potentially uncaptioned video (ID %s; this video will be scanned in the next few days to check for captions)'), $vidid),
                    $this->vidlocs[$vidid][0],$this->vidlocs[$vidid][1],$this->vidlocs[$vidid][2],$this->vidlocs[$vidid][3]);
                if (!isset($viddata[$vidid])) {
                    $vidtoqueue[] = $vidid;
                }
            } else if ($viddata[$vidid][1] == 3) {
                $this->adderror(1, sprintf(_('Missing/broken or unscannable video (ID %s)'), $vidid),
                    $this->vidlocs[$vidid][0],$this->vidlocs[$vidid][1],$this->vidlocs[$vidid][2],$this->vidlocs[$vidid][3]);
            } else if ($viddata[$vidid][0] == 0 && $viddata[$vidid][1] > 0) {
                $this->adderror(1, sprintf(_('Uncaptioned video (ID %s)'), $vidid),
                    $this->vidlocs[$vidid][0],$this->vidlocs[$vidid][1],$this->vidlocs[$vidid][2],$this->vidlocs[$vidid][3]);
            }
        }
        if (count($vidtoqueue) > 0) {
            $insarr = [];
            $now = time();
            foreach ($vidtoqueue as $vidid) {
                array_push($insarr, $vidid, $now);
            }
            $ph = Sanitize::generateQueryPlaceholdersGrouped($insarr,2);
            $stm = $this->DBH->prepare("INSERT IGNORE INTO imas_captiondata (vidid,lastchg) VALUES $ph");
            $stm->execute($insarr);
        }
    }
}

// From https://github.com/gdkraus/wcag2-color-contrast

// calculates the luminosity of an given RGB color
// the color code must be in the format of RRGGBB
// the luminosity equations are from the WCAG 2 requirements
// http://www.w3.org/TR/WCAG20/#relativeluminancedef

private function calculateLuminosity($color) {

    $r = hexdec(substr($color, 0, 2)) / 255; // red value
    $g = hexdec(substr($color, 2, 2)) / 255; // green value
    $b = hexdec(substr($color, 4, 2)) / 255; // blue value
    if ($r <= 0.03928) {
        $r = $r / 12.92;
    } else {
        $r = pow((($r + 0.055) / 1.055), 2.4);
    }

    if ($g <= 0.03928) {
        $g = $g / 12.92;
    } else {
        $g = pow((($g + 0.055) / 1.055), 2.4);
    }

    if ($b <= 0.03928) {
        $b = $b / 12.92;
    } else {
        $b = pow((($b + 0.055) / 1.055), 2.4);
    }

    $luminosity = 0.2126 * $r + 0.7152 * $g + 0.0722 * $b;
    return $luminosity;
}

// calculates the luminosity ratio of two colors
// the luminosity ratio equations are from the WCAG 2 requirements
// http://www.w3.org/TR/WCAG20/#contrast-ratiodef

private function calculateLuminosityRatio($color1, $color2) {
    $color1 = ltrim(trim($color1), '#');
    $color2 = ltrim(trim($color2), '#');
    if (strlen($color1) == 3) {
        $color1 = $color1[0].$color1[0].$color1[1].$color1[1].$color1[2].$color1[2];
    }
    if (strlen($color2) == 3) {
        $color2 = $color2[0].$color2[0].$color2[1].$color2[1].$color2[2].$color2[2];
    }
    if (strlen($color1) != 6 || strlen($color2) != 6) {
        return 21;
    }
    $l1 = $this->calculateLuminosity($color1);
    $l2 = $this->calculateLuminosity($color2);

    if ($l1 > $l2) {
        $ratio = (($l1 + 0.05) / ($l2 + 0.05));
    } else {
        $ratio = (($l2 + 0.05) / ($l1 + 0.05));
    }
    return $ratio;
}

// returns an array with the results of the color contrast analysis
// it returns akey for each level (AA and AAA, both for normal and large or bold text)
// it also returns the calculated contrast ratio
// the ratio levels are from the WCAG 2 requirements
// http://www.w3.org/TR/WCAG20/#visual-audio-contrast (1.4.3)
// http://www.w3.org/TR/WCAG20/#larger-scaledef

private function evaluateColorContrast($color1, $color2) {
    $ratio = $this->calculateLuminosityRatio($color1, $color2);

    $colorEvaluation["levelAANormal"] = ($ratio >= 4.5 ? 'pass' : 'fail');
    $colorEvaluation["levelAALarge"] = ($ratio >= 3 ? 'pass' : 'fail');
    $colorEvaluation["levelAAMediumBold"] = ($ratio >= 3 ? 'pass' : 'fail');
    $colorEvaluation["levelAAANormal"] = ($ratio >= 7 ? 'pass' : 'fail');
    $colorEvaluation["levelAAALarge"] = ($ratio >= 4.5 ? 'pass' : 'fail');
    $colorEvaluation["levelAAAMediumBold"] = ($ratio >= 4.5 ? 'pass' : 'fail');
    $colorEvaluation["ratio"] = $ratio;

    return $colorEvaluation;
}

}