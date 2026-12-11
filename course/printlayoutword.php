<?php
//IMathAS:  Pandoc-based print to Word
//(c) 2014 David Lippman

/*** master php includes *******/
$init_csrfp_scope = 'question';
require_once "../init.php";


 //set some page specific variables and counters
$overwriteBody = 0;
$body = "";
$pagetitle = "Print Layout";

//CHECK PERMISSIONS AND SET FLAGS
if (!(isset($teacherid))) {
 	$overwriteBody = 1;
	$body = "You need to log in as a teacher to access this page";
} else if (!isset($CFG['GEN']['pandocserver']) && ($CFG['GEN']['pandocwasm'] ?? true) === false) {
	$overwriteBody = 1;
	$body = 'Word conversion is disabled in config';
} else {	//PERMISSIONS ARE OK, PERFORM DATA MANIPULATION

}

/******* begin html output ********/

if ($overwriteBody==1) {
	require_once "../header.php";
	echo $body;
	require_once "../footer.php";
	exit;
}

$aid = Sanitize::onlyInt($_GET['aid'] ?? 0);
if (!empty($_GET['from']) && $_GET['from'] == 'addq2') {
    $addq = 'addquestions2';
    $from = 'addq2';
} else {
    $addq = 'addquestions';
    $from = 'addq';
}
$stm = $DBH->prepare("SELECT itemorder,shuffle,defpoints,name,intro,displaymethod FROM imas_assessments WHERE id=:id AND courseid=:cid");
$stm->execute(array(':id'=>$aid, ':cid'=>$cid));
$line = $stm->fetch(PDO::FETCH_ASSOC);
if ($line === false) {
	echo 'Invalid aid';
	exit;
}

function getQuestions($line) {
	global $qn;
	$ioquestions = explode(",",$line['itemorder']);
	$questions = array();
	foreach($ioquestions as $k=>$q) {
		if (strpos($q,'~')!==false) {
			$sub = explode('~',$q);
			if (strpos($sub[0],'|')===false) { //backwards compat
				$questions[] = $sub[array_rand($sub,1)];
			} else {
				$grpqs = array();
				$grpparts = explode('|',$sub[0]);
				array_shift($sub);
				if ($grpparts[1]==1) { // With replacement
					for ($i=0; $i<$grpparts[0]; $i++) {
						$questions[] = $sub[array_rand($sub,1)];
					}
				} else if ($grpparts[1]==0) { //Without replacement
					shuffle($sub);
					for ($i=0; $i<min($grpparts[0],count($sub)); $i++) {
						$questions[] = $sub[$i];
					}
					//$grpqs = array_slice($sub,0,min($grpparts[0],count($sub)));
					if ($grpparts[0]>count($sub)) { //fix stupid inputs
						for ($i=count($sub); $i<$grpparts[0]; $i++) {
							$questions[] = $sub[array_rand($sub,1)];
						}
					}
				}
			}
		} else {
			$questions[] = $q;
		}
	}

    $pagebreaks = [];
    if (!empty($line['texts']) && $line['displaymethod'] === 'full') {
      foreach ($line['texts'] as $k=>$v) {
        if (!empty($v['ispage'])) {
            $pagebreaks[] = $v['displayBefore'];
        }
      }
    }

	if ($line['shuffle']&16 && count($questions)>0) {
        //shuffle all but first
        $firstq = array_shift($questions);
    }
    if ($line['shuffle']&32 && count($questions)>0) {
        //shuffle all but last
        $lastq = array_pop($questions);
    }
    if ($line['shuffle']&(1+16+32)) {
          // has any shuffle flag set
          if (!empty($pagebreaks)) {
            $shift = ($line['shuffle']&16)?1:0;
            $lastgroupq = 0;
            $newqout = [];
            foreach ($pagebreaks as $breakn=>$breakq) {
                if ($breakq === 0) { continue; }
                $thisgroup = [];
                for ($i=$lastgroupq; $i < $breakq - $shift; $i++) {
                    $thisgroup[] = $questions[$i];
                }
                $lastgroupq = $breakq - $shift;
                shuffle($thisgroup);
                $newqout = array_merge($newqout, array_values($thisgroup));
            }
            $thisgroup = [];
            for ($i=$lastgroupq;$i < count($questions); $i++) {
                $thisgroup[] = $questions[$i];
            }
            shuffle($thisgroup);
            $questions = array_merge($newqout, array_values($thisgroup));
          } else {
            shuffle($questions);
          }
    }
    if ($line['shuffle']&16 && !empty($firstq)) {
      array_unshift($questions, $firstq);
    }
    if ($line['shuffle']&32 && !empty($lastq)) {
        array_push($questions, $lastq);
    }

	$filtered = [];
	foreach ($questions as $q) {
		if (!empty($qn[$q])) {
			$filtered[] = $q;
		}
	}
	return $filtered;
}

$fixedn = array();
function getSeeds($line,$fixedseeds,$questions,$j) {
	global $aid, $fixedn;

	$seeds = array();
	if ($line['shuffle']&2) {  //all questions same random seed
		if ($line['shuffle']&4) { //all students same seed
			$seeds = array_fill(0,count($questions),$aid+$j);
		} else {
			$seeds = array_fill(0,count($questions),rand(1,9999));
		}
	} else {
		if ($line['shuffle']&4) { //all students same seed
			for ($i = 0; $i<count($questions);$i++) {
				if (isset($fixedseeds[$questions[$i]])) {
					$seeds[] = $fixedseeds[$questions[$i]][$j%count($fixedseeds[$questions[$i]])];
				} else {
				$seeds[] = $aid + $i + $j;
			}
			}
		} else {
			for ($i = 0; $i<count($questions);$i++) {
				if (isset($fixedseeds[$questions[$i]])) {
					$n = count($fixedseeds[$questions[$i]]);
					if (isset($fixedn[$questions[$i]])) {
						$x = $fixedn[$questions[$i]];
					} else {
						$x = rand(0,$n-1);
						$fixedn[$questions[$i]] = $x;
					}
					$seeds[] = $fixedseeds[$questions[$i]][($x+$j)%$n];
				} else {
					$seeds[] = rand(1,9999);
				}
			}
		}
	}
	return $seeds;
}

if ($overwriteBody==1) {
	require_once "../header.php";
	echo $body;
} if (!isset($_REQUEST['versions'])) {

	require_once "../header.php";
    echo "<div class=breadcrumb>$breadcrumbbase ";
    if (empty($_COOKIE['fromltimenu'])) {
        echo " <a href=\"course.php?cid=$cid\">".Sanitize::encodeStringForDisplay($coursename)."</a> &gt; ";
    }
	echo "<a href=\"$addq.php?cid=$cid&aid=$aid\">"._('Add/Remove Questions')."</a> ";
	echo "&gt; "._('Print Test')."</div>\n";

    echo '<div class="cpmid">';
    if ($courseUIver == 1) {
        echo '<a href="printtest.php?cid='.$cid.'&amp;aid='.$aid.'&amp;from='.$from.'">'._('Generate for in-browser printing').'</a> | ';
    }
    echo '<a href="printlayoutbare.php?cid='.$cid.'&amp;aid='.$aid.'&amp;from='.$from.'">'._('Generate for cut-and-paste').'</a></div>';

	echo "<h1>"._('Generate Word Version')."</h1>";

  echo '<h2>'.Sanitize::encodeStringForDisplay($line['name']).'</h2>';

	echo '<p>'._('This page will help you create a copy of this assessment as a Word 2007+ file that you can then edit for printing.').'</p>';

	echo "<form method=\"post\" action=\"printlayoutword.php?cid=$cid&aid=$aid&from=$from\" class=\"nolimit\">\n";
	echo '<label class="form" for="versions">'._('Number of different versions to generate:').'</label><span class="formright"><input type=text name=versions id=versions value="1" size="3"></span><br class="form"/>';
	echo '<span class="form" id="formatlbl">'._('Format?').'</span><span class="formright" role="radiogroup" aria-labelledby="formatlbl"><label><input type="radio" name="format" value="trad" checked="checked" /> '._('Multiple forms of the whole assessment - Form A: 1 2 3, Form B: 1 2 3.').'</label><br/>';
	echo '<label><input type="radio" name="format" value="trad2" /> '._('Multiple forms of the whole assessment - Form A: 1 2 3, Form B: 1 2 3, but repick questions from question pools on each version, and reshuffle questions (if enabled in assessment settings) on each version.').'</label><br/>';
	echo '<label><input type="radio" name="format" value="inter"/> '._('Multiple forms grouped by question - 1a 1b 2a 2b').'</label></span><br class="form"/>';
	echo '<span class="form" id="keyslbl">'._('Generate answer keys?').'</span><span class="formright" role="radiogroup" aria-labelledby="keyslbl"> <label><input type=radio name=keys value=1 checked=1>'._('Yes').'</label> <label><input type=radio name=keys value=0>'._('No').'</label></span><br class="form"/>';
	echo '<label class="form" for="qsep">'._('Question separator:').'</label><span class="formright"><input type=text name="qsep" id="qsep" value="" /></span><br class="form"/>';
	echo '<label class="form" for="vsep">'._('Version separator:').'</label><span class="formright"><input type=text name="vsep" id="vsep" value="+++++++++++++++" aria-describedby="vsephelp" /> <span id="vsephelp">'._('Use PAGEBREAK for a page break').'</span></span><br class="form"/>';
	echo '<label class="form" for="showqn">'._('Include question numbers:').'</label><span class="formright"><input type="checkbox" name="showqn" id="showqn" checked="checked" /> </span><br class="form"/>';
	echo '<label class="form" for="showpts">'._('Include point values:').'</label><span class="formright"><input type="checkbox" name="showpts" id="showpts" checked="checked" /> </span><br class="form"/>';
	echo '<label class="form" for="hidetxtboxes">'._('Hide text entry lines?').'</label><span class="formright"><input type=checkbox name=hidetxtboxes id=hidetxtboxes checked="checked" ></span><br class="form"/>';
	echo '<label class="form" for="showtexts">'._('Include between-question text?').'</label><span class="formright"><input type=checkbox name=showtexts id=showtexts ></span><br class="form"/>';
	echo '<label class="form" for="detsoln">'._('Include detailed solutions?').'</label><span class="formright"><input type=checkbox name=detsoln id=detsoln ></span><br class="form"/>';

	echo '<p>'._('NOTE: In some versions of Word, variables in equations may appear incorrectly at first.  To fix this, select everything (Control-A), then under the Equation Tools menu, click Linear then Professional.').'</p>';

	echo '<div class="submit"><input type="submit" value="'._('Continue').'"/></div></form>';


} else {
  $GLOBALS['texdisp'] = true;
  $GLOBALS['texdoubleescape'] = true;
  $GLOBALS['hide-sronly'] = true;
  $texusealignsformatrix = true;

  $origmathdisp = $_SESSION['mathdisp'];
  $origgraphdisp = $_SESSION['graphdisp'];
  $_SESSION['graphdisp'] = 1;
  $_SESSION['mathdisp'] = 2;
  $loadgraphfilter = true;
  $hidedrawcontrols = true;
  $assessver = 2;

	//load filter
	$curdir = rtrim(dirname(__FILE__), '/\\');
	require_once "$curdir/../filter/filter.php";

	$out = '<!DOCTYPE html><html lang="en"><body>';

    $texts = [];
	if (($introjson=json_decode($line['intro'], true))!==null) { //is json intro
        $line['intro'] = $introjson[0];
        $line['texts'] = array_slice($introjson, 1);
	}

	$aname = $line['name'];

	$points = array();
	$qn = array();
	$fixedseeds = array();
	$stm = $DBH->prepare("SELECT id,points,questionsetid,fixedseeds FROM imas_questions WHERE assessmentid=?");
	$stm->execute([$aid]);
	while ($row = $stm->fetch(PDO::FETCH_NUM)) {
		if ($row[1]==9999) {
			$points[$row[0]] = $line['defpoints'];
		} else {
			$points[$row[0]] = $row[1];
		}
		$qn[$row[0]] = $row[2];
		if ($row[3]!==null && $row[3]!='') {
			$fixedseeds[$row[0]] = explode(',',$row[3]);
		}
	}

	if ($courseUIver > 1) {
		require_once '../assess2/AssessStandalone.php';
		$a2 = new AssessStandalone($DBH);
		$stm = $DBH->prepare("SELECT iqs.* FROM imas_questionset AS iqs JOIN imas_questions ON imas_questions.questionsetid=iqs.id WHERE imas_questions.assessmentid=:id");
		$stm->execute(array(':id'=>$aid));
		while ($qdata = $stm->fetch(PDO::FETCH_ASSOC)) {
			$a2->setQuestionData($qdata['id'], $qdata);
		}
	} else {
		require_once "../assessment/displayq2.php";
	}

	if (is_numeric($_REQUEST['versions'])) {
		$copies = $_REQUEST['versions'];
	} else {
		$copies = 1;
	}
	//add interlace output
	//add prettyprint along with text-based output option

    $sa = [];
    $detsol = [];
	if ($_REQUEST['format']=='trad' || $_REQUEST['format']=='trad2') {
		for ($j=0; $j<$copies; $j++) {
			if ($j==0 || $_REQUEST['format']=='trad2') {
				$questions = getQuestions($line);
				$numq = count($questions);
			}
			$seeds = getSeeds($line, $fixedseeds, $questions, $j);

			if ($j>0) { $out .= '<p>'.$_REQUEST['vsep'].'</p>';}

			$headerleft = '';
			$headerleft .= $line['name'];
			if ($copies>1) {
				$headerleft .= ' - Form ' . ($j+1);
			}
			if ((isset($_REQUEST['iname']) || isset($_REQUEST['cname'])) && isset($_REQUEST['aname'])) {
				$headerleft .= "<br/>";
			}
			$headerright = '';
			$out .= "<div class=q>\n";
			$out .= "<div class=hdrm>\n";

			$out .= "<div id=headerleft>$headerleft</div><div id=headerright>$headerright</div>\n";
			$out .= "<div id=intro>".printfilter($line['intro'])."</div>\n";
			$out .= "</div>\n";
			$out .= "</div>\n";


			for ($i=0; $i<$numq; $i++) {
                if ($i>0) { $out .= '<p>'.$_REQUEST['qsep'].'</p>';}
                if (!empty($_REQUEST['showtexts']) && !empty($line['texts'])) {
                    foreach ($line['texts'] as $k=>$v) {
                        if ($v['displayBefore'] == $i) {
                            if (!empty($v['ispage']) && !empty($v['pagetitle'])) {
                                $out .= '<p><b>'.printfilter(filter(Sanitize::encodeStringForDisplay(html_entity_decode($v['pagetitle'])))).'</b></p>';
                            }
                            $out .= '<div>'.printfilter(filter($v['text'])).'</div>';
                        }
                    }
                }
				if ($courseUIver > 1) {
					list($newout,$sa[$j][$i],$detsol[$j][$i]) = printq2($i,$qn[$questions[$i]],$seeds[$i],$points[$questions[$i]],isset($_REQUEST['showqn']),isset($_REQUEST['showpts']));
				} else {
					list($newout,$sa[$j][$i]) = printq($i,$qn[$questions[$i]],$seeds[$i],$points[$questions[$i]],isset($_REQUEST['showqn']),isset($_REQUEST['showpts']));
				}
				$out .= $newout;
			}
			if (!empty($_REQUEST['showtexts']) && !empty($line['texts'])) {
				foreach ($line['texts'] as $k=>$v) {
					if ($v['displayBefore'] >= $numq) {
						if (!empty($v['ispage']) && !empty($v['pagetitle'])) {
							$out .= '<p><b>'.printfilter(filter(Sanitize::encodeStringForDisplay(html_entity_decode($v['pagetitle'])))).'</b></p>';
						}
						$out .= '<div>'.printfilter(filter($v['text'])).'</div>';
					}
				}
			}

		}

		if ($_REQUEST['keys']>0) { //print answer keys
			for ($j=0; $j<$copies; $j++) {
				$out .= '<p>'.$_REQUEST['vsep'].'</p>';
				$out .= '<p><b>Key - Form ' . ($j+1) . "</b></p>\n";
				$out .= "<ol>\n";
				for ($i=0; $i<$numq; $i++) {
					$out .= '<li>';
					if (is_array($sa[$j][$i])) {
						$out .= printfilter(filter(implode(' ~ ',$sa[$j][$i])));
					} else {
						$out .= printfilter(filter($sa[$j][$i]));
					}
                    if (!empty($_REQUEST['detsoln']) && !empty($detsol[$j][$i])) {
                        $out .= printfilter(filter($detsol[$j][$i]));
                    }
					$out .= "</li>\n";
				}
				$out .= "</ol>\n";
				//if ($_REQUEST['keys']==2) {
				//	$out .= "<p class=pageb>&nbsp;</p>\n";
				//}
			}
		}
	} else if ($_REQUEST['format']=='inter') {
		$questions = getQuestions($line);
		$numq = count($questions);
		$seeds = [];
		for ($j=0; $j<$copies;$j++) {
			$seeds[$j] = getSeeds($line, $fixedseeds, $questions, $j);
		}

		$headerleft = '';
		$headerleft .= $line['name'];
		if ((isset($_REQUEST['iname']) || isset($_REQUEST['cname'])) && isset($_REQUEST['aname'])) {
			$headerleft .= "<br/>";
		}
		$headerright = '';
		$out .= "<div class=q>\n";
		$out .= "<div class=hdrm>\n";

		$out .= "<div id=headerleft>$headerleft</div><div id=headerright>$headerright</div>\n";
		$out .= "<div id=intro>".printfilter($line['intro'])."</div>\n";
		$out .= "</div>\n";
		$out .= "</div>\n";
		for ($i=0; $i<$numq; $i++) {
            if ($i>0) { $out .= '<p>'.$_REQUEST['qsep'].'</p>';}
            if (!empty($_REQUEST['showtexts']) && !empty($line['texts'])) {
                foreach ($line['texts'] as $k=>$v) {
                    if ($v['displayBefore'] == $i) {
                        if (!empty($v['ispage']) && !empty($v['pagetitle'])) {
                            $out .= '<p><b>'.printfilter(filter(Sanitize::encodeStringForDisplay(html_entity_decode($v['pagetitle'])))).'</b></p>';
                        }
                        $out .= '<div>'.printfilter(filter($v['text'])).'</div>';
                    }
                }
            }
			for ($j=0; $j<$copies;$j++) {
				if ($j>0) { $out .= '<p>'.$_REQUEST['qsep'].'</p>';}
				if ($courseUIver > 1) {
					list($newout,$sa[],$detsol[]) = printq2($i,$qn[$questions[$i]],$seeds[$j][$i],$points[$questions[$i]],isset($_REQUEST['showqn']),isset($_REQUEST['showpts']));
				} else {
				list($newout,$sa[]) = printq($i,$qn[$questions[$i]],$seeds[$j][$i],$points[$questions[$i]],isset($_REQUEST['showqn']),isset($_REQUEST['showpts']));
				}
				$out .= $newout;
			}
		}
		if (!empty($_REQUEST['showtexts'])) {
			foreach ($texts as $k=>$v) {
				if ($v['displayBefore'] >= $numq) {
					if (!empty($v['ispage']) && !empty($v['pagetitle'])) {
						$out .= '<p><b>'.printfilter(filter(Sanitize::encodeStringForDisplay(html_entity_decode($v['pagetitle'])))).'</b></p>';
					}
					$out .= '<div>'.printfilter(filter($v['text'])).'</div>';
				}
			}
		}
		if ($_REQUEST['keys']>0) { //print answer keys
			$out .= '<p>'.$_REQUEST['vsep'].'</p>';
			$out .= "<p><b>Key</b></p>\n";
			$out .= "<ol>\n";
			for ($i=0; $i<count($sa); $i++) {
				$out .= '<li>';
				if (is_array($sa[$i])) {
					$out .= printfilter(filter(implode(' ~ ',$sa[$i])));
				} else {
					$out .= printfilter(filter($sa[$i]));
				}
                if (!empty($_REQUEST['detsoln']) && !empty($detsol[$i])) {
                    $out .= printfilter(filter($detsol[$i]));
                }
				$out .= "</li>\n";
			}
			$out .= "</ol>\n";
		}
	}
	$licurl = $GLOBALS['basesiteurl'] . '/course/showlicense.php?id=' . implode('-',$qn);
	$out .= '<hr/><p style="font-size:70%">License info at: <a href="'.$licurl.'">'.$licurl.'</a></p>';
	$out .= '</body></html>';

	$out = preg_replace('|(<img[^>]*?)src="/|', '$1 src="'.$urlmode.Sanitize::domainNameWithPort($_SERVER['HTTP_HOST']).'/', $out);

	$pandocurl = '';
	if (isset($CFG['GEN']['pandocserver'])) {
		if (substr($CFG['GEN']['pandocserver'],0,4)=='http') {
			$pandocurl = $CFG['GEN']['pandocserver'];
		} else {
			$pandocurl = 'http://'.$CFG['GEN']['pandocserver'];
		}
	}
	// In-browser conversion using pandoc compiled to WebAssembly.
	// Enabled unless $CFG['GEN']['pandocwasm'] = false. By default pandoc.wasm loads from unpkg;
	// set $CFG['GEN']['pandocwasm'] to a URL to use a self-hosted copy (from the pandoc-wasm npm package).
	// jsDelivr won't serve pandoc.wasm (too large), but does serve the small JS wrapper.
	$usewasm = (($CFG['GEN']['pandocwasm'] ?? true) !== false);
	$pandocwasmurl = is_string($CFG['GEN']['pandocwasm'] ?? null) ? $CFG['GEN']['pandocwasm'] :
		'https://unpkg.com/pandoc-wasm@1.2.0/src/pandoc.wasm';
	$pandocwasmjs = $CFG['GEN']['pandocwasmjs'] ?? 'https://cdn.jsdelivr.net/npm/pandoc-wasm@1.2.0/core/+esm';

	require_once "../header.php";
	echo "<div class=breadcrumb>$breadcrumbbase <a href=\"course.php?cid=$cid\">".Sanitize::encodeStringForDisplay($coursename)."</a> ";
	echo "&gt; "._('Print Test')."</div>\n";

   	echo '<div class="cpmid">';
    if ($courseUIver == 1) {
        echo '<a href="printtest.php?cid='.$cid.'&amp;aid='.$aid.'&amp;from='.$from.'">'._('Generate for in-browser printing').'</a> | ';
    }
    echo '<a href="printlayoutbare.php?cid='.$cid.'&amp;aid='.$aid.'&amp;from='.$from.'">'._('Generate for cut-and-paste').'</a></div>';


	echo "<h1>"._('Generate Word Version')."</h1>";
	echo '<p>'._('Assessment is prepared, and ready for conversion').'.</p>';
	echo '<p>'._('NOTE: In some versions of Word, variables in equations may appear incorrectly at first.  To fix this, select everything (Control-A), then under the Equation Tools menu, click Linear then Professional.').'</p>';
	echo '<form id="theform" method="post" action="'.($pandocurl === '' ? '' : Sanitize::encodeStringForDisplay($pandocurl).'/html2docx.php').'">';
	echo '<p><label><input type="checkbox" name="darkgrid"> '._('Darken graph grid lines').'</label><br/>';
	echo '<label><input type="checkbox" name="usesvg" id="usesvg" checked="checked"> '._('Use scalable (SVG) graphs. Higher quality, but requires a recent version of Word.').'</label><br/>';
	echo '<label id="doubleimgslbl" style="display:none"><input type="checkbox" name="doubleimgs"> '._('Double image sizes').'</label></p>';

	echo '<p>';
	if ($usewasm) {
		echo '<button type="button" id="convertwasm">'._("Convert to Word").'</button> ';
	}
	if ($pandocurl !== '') {
		echo '<input type="submit" value="'.($usewasm ? _("Convert to Word using server") : _("Convert to Word")).'"/> ';
	}
	echo '<a href="printlayoutword.php?cid='.$cid.'&amp;aid='.$aid.'&amp;from='.$from.'">'._('Change print settings').'</a></p>';
	if ($usewasm) {
		echo '<p id="wasmstatus" role="status"></p>';
	}
	echo '<textarea name="html" style="visibility:hidden">'.Sanitize::encodeStringForDisplay($out).'</textarea>';
	echo '</form>';
	?>
	<script>
	// If SVG is selected, render the asciisvg <embed> graphs in the browser,
	// and replace them in the html with the generated svg (as data-URI images)
	// before the form is posted to the pandoc server.
	function embedsToSVG(html, darkgrid) {
		var wrap = document.createElement('div');
		wrap.style.cssText = 'position:absolute;left:-10000px;top:0;visibility:hidden';
		document.body.appendChild(wrap);
		wrap.innerHTML = html.replace(/^[\s\S]*?<body[^>]*>/i, '').replace(/<\/body>[\s\S]*$/i, '');
		try {
			if (typeof window.drawPics === 'function') {
				window.drawPics(wrap);
			}
			var embeds = wrap.querySelectorAll('embed');
			for (var i = 0; i < embeds.length; i++) {
				var emb = embeds[i];
				var id = emb.id.replace(/-embed$/, '');
				var svg = null;
				var cands = wrap.querySelectorAll('svg');
				for (var j = 0; j < cands.length; j++) {
					if (cands[j].id === id) { svg = cands[j]; break; }
				}
				if (svg === null) { continue; }
				// remove interactive/screen-reader extras
				var junk = svg.querySelectorAll('#magglass1,#magglass2,#magglass3,#pointerpos');
				for (var k = 0; k < junk.length; k++) { junk[k].remove(); }
				// remove -live, -help, -srlabel
				$(wrap).find('[id="' + id + '-live"],[id="' + id + '-help"],[id="' + id + '-srlabel"]').remove();
				var w = svg.getAttribute('width'), h = svg.getAttribute('height');
				svg.removeAttribute('style');
				svg.removeAttribute('aria-hidden');
				var xml = new XMLSerializer().serializeToString(svg);
				if (darkgrid) { xml = xml.replace(/stroke="#757575"/gi, 'stroke="#646464"'); }
				var img = document.createElement('img');
				img.setAttribute('src', 'data:image/svg+xml;base64,' + btoa(unescape(encodeURIComponent(xml))));
				if (w) { img.setAttribute('width', w); }
				if (h) { img.setAttribute('height', h); }
				img.setAttribute('alt', emb.getAttribute('alt') || svg.getAttribute('alt') || 'Graph');
				img.setAttribute('style', 'vertical-align: middle;');
				svg.remove();
				emb.parentNode.replaceChild(img, emb);
			}
			return '<!DOCTYPE html><html lang="en"><body>' + wrap.innerHTML + '</body></html>';
		} finally {
			wrap.remove();
		}
	}
	function toggleDoubleImgs() {
		document.getElementById('doubleimgslbl').style.display = document.getElementById('usesvg').checked ? 'none' : '';
	}
	document.getElementById('usesvg').addEventListener('change', toggleDoubleImgs);
	toggleDoubleImgs();
	document.getElementById('theform').addEventListener('submit', function(e) {
		if (!this.getAttribute('action')) { e.preventDefault(); return; }
		var ta = this.elements['html'];
		if (!document.getElementById('usesvg').checked || ta.dataset.svgdone) { return; }
		try {
			ta.value = embedsToSVG(ta.value, this.elements['darkgrid'].checked);
			ta.dataset.svgdone = 1;
		} catch (err) {
			console.log(err);
			document.getElementById('usesvg').checked = false; toggleDoubleImgs();
		}
	});
	</script>
	<?php
	if ($usewasm) {
		// Same as pagebreak.lua in the IMathAS-Extras pandoc server
		$pagebreaklua = <<<'LUA'
-- Converts page break markers to Word page breaks.
-- Supports:
--   * the literal text PAGEBREAK (legacy; same as pagebreak.php)
--   * <div class="pagebreak"></div>
--   * <div style="page-break-after: always"></div> (or break-after: page)

local page_break = '<w:r><w:br w:type="page" /></w:r>'

function Str(el)
  if el.text == 'PAGEBREAK' then
    return pandoc.RawInline('openxml', page_break)
  end
end

function Div(el)
  local style = el.attributes['style'] or ''
  if el.classes:includes('pagebreak')
      or style:match('page%-break%-after%s*:%s*always')
      or style:match('break%-after%s*:%s*page') then
    return pandoc.RawBlock('openxml', '<w:p>' .. page_break .. '</w:p>')
  end
end
LUA;
	?>
	<script>
	// In-browser conversion with pandoc compiled to WebAssembly.
	// pandoc.wasm has no network access, so every image is fetched here and
	// handed to pandoc as a local file.
	(function() {
		var cfg = <?php echo json_encode([
			'js' => $pandocwasmjs,
			'wasm' => $pandocwasmurl,
			'filename' => 'print'.$aid.'.docx',
			'lua' => $pagebreaklua,
			'loading' => _('Loading converter (about 17 MB the first time; it is cached after that)...'),
			'images' => _('Collecting images...'),
			'converting' => _('Converting...'),
			'done' => _('Done. The Word file has been downloaded.'),
			'failedimgs' => _('Some images could not be loaded and were replaced by their descriptions:'),
			'error' => _('Conversion failed:'),
			'oldbrowser' => _('This may be because your browser is out of date.')
		]); ?>;


		var pandocPromise = null;
		function loadPandoc() {
			if (pandocPromise === null) {
				pandocPromise = (async function() {
					var mod = await import(cfg.js);
					var resp = await fetch(cfg.wasm);
					if (!resp.ok) { throw new Error('pandoc.wasm: HTTP ' + resp.status); }
					return await mod.createPandocInstance(await resp.arrayBuffer());
				})();
				pandocPromise.catch(function() { pandocPromise = null; });
			}
			return pandocPromise;
		}

		function dataUrlToBlob(src) {
			var m = src.match(/^data:([^;,]*)((?:;[^;,]*)*),([\s\S]*)$/);
			if (!m) { throw new Error('bad data URI'); }
			var bytes;
			if (/;base64/i.test(m[2])) {
				var bin = atob(m[3]);
				bytes = new Uint8Array(bin.length);
				for (var i = 0; i < bin.length; i++) { bytes[i] = bin.charCodeAt(i); }
			} else {
				bytes = new TextEncoder().encode(decodeURIComponent(m[3]));
			}
			return new Blob([bytes], {type: m[1] || 'application/octet-stream'});
		}

		// Identify the image type from its content (like the server's finfo check),
		// so a non-image response (e.g. an html error page) isn't given to pandoc.
		// Returns the file extension, or null if it's not an allowed image type.
		async function sniffImage(blob) {
			var b = new Uint8Array(await blob.slice(0, 16).arrayBuffer());
			var ascii = String.fromCharCode.apply(null, b);
			if (b[0] === 0x89 && ascii.substring(1, 4) === 'PNG') { return 'png'; }
			if (b[0] === 0xFF && b[1] === 0xD8 && b[2] === 0xFF) { return 'jpg'; }
			if (ascii.substring(0, 4) === 'GIF8') { return 'gif'; }
			if (ascii.substring(0, 2) === 'BM') { return 'bmp'; }
			if (ascii.substring(0, 4) === 'RIFF' && ascii.substring(8, 12) === 'WEBP') { return 'webp'; }
			var head = await blob.slice(0, 4096).text();
			if (/^\s*(<\?xml[^>]*>\s*)?(<!--[\s\S]*?-->\s*)*(<!DOCTYPE[^>]*>\s*)?(<!--[\s\S]*?-->\s*)*<svg\b/i.test(head)) {
				return 'svg';
			}
			return null;
		}

		// Rasterize an SVG to PNG, for older versions of Word.
		function svgToPng(blob, w, h) {
			return new Promise(function(resolve, reject) {
				var url = URL.createObjectURL(new Blob([blob], {type: 'image/svg+xml'}));
				var im = new Image();
				im.onload = function() {
					var res = 2; // render at 2x for print quality
					var c = document.createElement('canvas');
					c.width = Math.round(w * res);
					c.height = Math.round(h * res);
					var ctx = c.getContext('2d');
					ctx.fillStyle = '#fff';
					ctx.fillRect(0, 0, c.width, c.height);
					ctx.drawImage(im, 0, 0, c.width, c.height);
					URL.revokeObjectURL(url);
					c.toBlob(function(b) { b ? resolve(b) : reject(new Error('toBlob failed')); }, 'image/png');
				};
				im.onerror = function() { URL.revokeObjectURL(url); reject(new Error('SVG load failed')); };
				im.src = url;
			});
		}

		async function getImageBlob(src) {
			if (src.substring(0, 5) === 'data:') {
				return dataUrlToBlob(src);
			}
			var resp = await fetch(new URL(src, location.href).href);
			if (!resp.ok) { throw new Error('HTTP ' + resp.status); }
			return await resp.blob();
		}

		// Replace each <img> with a reference to a local file in `files`.
		// Returns the list of images that could not be loaded.
		async function collectImages(doc, files, rasterize, doubleimgs) {
			var failed = [];
			var cache = {};
			var n = 0;
			var imgs = Array.prototype.slice.call(doc.querySelectorAll('img'));
			for (var i = 0; i < imgs.length; i++) {
				var img = imgs[i];
				var src = img.getAttribute('src') || '';
				try {
					if (!cache.hasOwnProperty(src)) {
						cache[src] = getImageBlob(src);
					}
					var blob = await cache[src];
					var ext = await sniffImage(blob);
					if (ext === null) { throw new Error('not a supported image type'); }
					var w = parseFloat(img.getAttribute('width')) || 0;
					var h = parseFloat(img.getAttribute('height')) || 0;
					if (rasterize && ext === 'svg') {
						if (!w || !h) { w = w || 300; h = h || 300; }
						var scale = doubleimgs ? 2 : 1;
						w *= scale; h *= scale;
						img.setAttribute('width', w);
						img.setAttribute('height', h);
						blob = await svgToPng(blob, w, h);
						ext = 'png';
					}
					var fname = 'img' + (n++) + '.' + ext;
					files[fname] = blob;
					img.setAttribute('src', fname);
				} catch (err) {
					console.log('Image failed: ' + src, err);
					var alt = img.getAttribute('alt') || '';
					failed.push(alt || src);
					img.replaceWith(doc.createTextNode(alt ? '[' + alt + ']' : '[image]'));
				}
			}
			return failed;
		}

		function downloadBlob(blob, filename) {
			var a = document.createElement('a');
			a.href = URL.createObjectURL(blob);
			a.download = filename;
			document.body.appendChild(a);
			a.click();
			a.remove();
			setTimeout(function() { URL.revokeObjectURL(a.href); }, 60000);
		}

		var btn = document.getElementById('convertwasm');
		var status = document.getElementById('wasmstatus');
		btn.addEventListener('click', async function() {
			var form = document.getElementById('theform');
			var usesvg = document.getElementById('usesvg').checked;
			var failed = [];
			btn.disabled = true;
			try {
				status.textContent = cfg.loading;
				var pandocP = loadPandoc(); // start the download while preparing the html

				// Graphs are always rendered in the browser here (to SVG, then
				// optionally rasterized), since there is no server-side renderer.
				var html = embedsToSVG(form.elements['html'].value, form.elements['darkgrid'].checked);
				var doc = new DOMParser().parseFromString(html, 'text/html');

				// mimetex images back to TeX, as the server does
				doc.querySelectorAll('img[src*="mimetex"]').forEach(function(img) {
					var q = img.getAttribute('src').split('?').slice(1).join('?');
					img.replaceWith(doc.createTextNode('\\\\(' + decodeURIComponent(q) + '\\\\)'));
				});

				// Any remaining inline <svg> (not from asciisvg graphs) becomes an image;
				// the server replaces these with [IMAGE - REPLACE].
				doc.querySelectorAll('svg').forEach(function(svg) {
					if (svg.parentNode && svg.parentNode.closest && svg.parentNode.closest('svg')) { return; }
					if (!svg.getAttribute('xmlns')) { svg.setAttribute('xmlns', 'http://www.w3.org/2000/svg'); }
					var img = doc.createElement('img');
					var xml = new XMLSerializer().serializeToString(svg);
					img.setAttribute('src', 'data:image/svg+xml;base64,' + btoa(unescape(encodeURIComponent(xml))));
					['width', 'height'].forEach(function(a) {
						var v = parseFloat(svg.getAttribute(a));
						if (v) { img.setAttribute(a, v); }
					});
					img.setAttribute('alt', svg.getAttribute('aria-label') || 'Image');
					svg.replaceWith(img);
				});

				var files = {'pagebreak.lua': cfg.lua};
				status.textContent = cfg.images;
				failed = await collectImages(doc, files, !usesvg, form.elements['doubleimgs'].checked);

				html = '<!DOCTYPE html><html lang="en"><body>' + doc.body.innerHTML + '</body></html>';
				html = html.replace(/&nbsp;/g, ' ');

				status.textContent = cfg.loading;
				var pandoc = await pandocP;
				status.textContent = cfg.converting;
				var res = await pandoc.convert({
					from: 'html+tex_math_double_backslash',
					to: 'docx',
					'output-file': 'output.docx',
					filters: ['pagebreak.lua']
				}, html, files);
				if (res.warnings && res.warnings.length) { console.log('pandoc warnings', res.warnings); }
				var out = res.files && res.files['output.docx'];
				if (!out) { throw new Error(res.stderr || 'no output'); }
				downloadBlob(new Blob([out], {type: 'application/vnd.openxmlformats-officedocument.wordprocessingml.document'}), cfg.filename);
				status.textContent = cfg.done + (failed.length ? ' ' + cfg.failedimgs + ' ' + failed.join(', ') : '');
			} catch (err) {
				console.log(err);
				var msg = cfg.error + ' ' + (err && err.message ? err.message : err);
				if (err instanceof WebAssembly.CompileError || err instanceof WebAssembly.LinkError || err instanceof SyntaxError) {
					msg += ' ' + cfg.oldbrowser;
				}
				status.textContent = msg;
			} finally {
				btn.disabled = false;
			}
		});
	})();
	</script>
	<?php
	}

	/*

	$data = 'html='.Sanitize::encodeUrlParam($out);

	$params = array (
            'http' => array (
                    'method' => 'POST',
                    'content' => $data,
                    'timeout' => 4.0,
                    'header' => "Content-type: application/x-www-form-urlencoded\r\n" .
                    "Content-Length: " . strlen ( $data ) . "\r\n"
            )
        );
        $ctx = stream_context_create ( $params );
        $fp = fopen ( 'http://'.$CFG['GEN']['pandocserver'].'/html2docx.php', 'rb', false, $ctx );

        header("Content-Type: application/vnd.openxmlformats-officedocument.wordprocessingml.document");
	header('Content-Disposition: attachment; filename="print'.$aid.'.docx"');
	header('Cache-Control: must-revalidate, post-check=0, pre-check=0');
	header('Pragma: public');

        fpassthru( $fp );
     */
	/*$filename = sys_get_temp_dir().'/print'.$aid;

	file_put_contents($filename.'.html', $out);
	exec($CFG['pandocpath'].' '.$filename.'.html -f html+tex_math_double_backslash -o '.$filename.'.docx');

	header("Content-Type: application/vnd.openxmlformats-officedocument.wordprocessingml.document");
	header('Content-Disposition: attachment; filename="print'.$aid.'.docx"');
	header('Cache-Control: must-revalidate, post-check=0, pre-check=0');
	header('Pragma: public');
	header('Content-Length: '.filesize($filename));
	readfile($filename.'.docx');
	*/
  $_SESSION['mathdisp'] = $origmathdisp;
  $_SESSION['graphdisp'] = $origgraphdisp;
  require_once "../footer.php";
	exit;
}

function printq2($qn,$qsetid,$seed,$pts,$showqn,$showpts) {
	global $a2,$isfinal,$imasroot,$urlmode;
	$state = array(
		'seeds' => array($qn => $seed),
		'qsid' => array($qn => $qsetid)
	);
	$a2->setState($state);
	// TODO: Some way to override or rewrite matrix answersize, and choices list numbering
	$res = $a2->displayQuestion($qn, ['includeans'=>true, 'printformat'=>true, 'showallparts'=>true, 'hideans'=>true]);

	$retstrout = "<div class=q>";
	if ($isfinal) {
		$retstrout .= "<div class=\"trq$qn\">\n";
	} else {
		$retstrout .= "<div class=m id=\"trq$qn\">\n";
	}
	if ($showqn) {
		$retstrout .= ($qn+1).'. ';
	}
	if ($showpts) {
		$retstrout .= '('.$pts.' pts) ';
	}
	$retstrout .= "<div>\n";
	$retstrout .= printfilter($res['html']) . '</div>';
	$retstrout .= '</div></div>';

	return array($retstrout, $res['jsparams']['ans'], (($res['solnopts']&5)==5)?$res['soln']:'');
}

function printq($qn,$qsetid,$seed,$pts,$showqn,$showpts) {
	global $RND,$DBH,$isfinal,$imasroot,$urlmode;
	$RND->srand($seed);
	$stm = $DBH->prepare("SELECT qtype,control,qcontrol,qtext,answer,hasimg FROM imas_questionset WHERE id=:id");
	$stm->execute(array(':id'=>$qsetid));
	$qdata = $stm->fetch(PDO::FETCH_ASSOC);

	if ($qdata['hasimg']>0) {
		$stm = $DBH->prepare("SELECT var,filename,alttext FROM imas_qimages WHERE qsetid=:qsetid");
		$stm->execute(array(':qsetid'=>$qsetid));
		while ($row = $stm->fetch(PDO::FETCH_NUM)) {
			if (substr($row[1],0,4)=='http') {
				${$row[0]} = "<img src=\"{$row[1]}\" alt=\"".htmlentities($row[2],ENT_QUOTES)."\" />";
			} else if(isset($GLOBALS['CFG']['GEN']['AWSforcoursefiles']) && $GLOBALS['CFG']['GEN']['AWSforcoursefiles'] == true) {
				${$row[0]} = "<img src=\"{$urlmode}{$GLOBALS['AWSbucket']}.s3.amazonaws.com/qimages/{$row[1]}\" alt=\"".htmlentities($row[2],ENT_QUOTES)."\" />";
			} else {
				${$row[0]} = "<img src=\"$imasroot/assessment/qimages/{$row[1]}\" alt=\"".htmlentities($row[2],ENT_QUOTES)."\" />";
			}
		}
	}
	try {
		eval(interpret('control',$qdata['qtype'],$qdata['control']));
		eval(interpret('qcontrol',$qdata['qtype'],$qdata['qcontrol']));
		$toevalqtxt = interpret('qtext',$qdata['qtype'],$qdata['qtext']);
		$toevalqtxt = str_replace('\\','\\\\',$toevalqtxt);
		$toevalqtxt = str_replace(array('\\\\n','\\\\"','\\\\$','\\\\{'),array('\\n','\\"','\\$','\\{'),$toevalqtxt);
		$RND->srand($seed+1);
		eval(interpret('answer',$qdata['qtype'],$qdata['answer']));
	} catch (Throwable $thrownerror) {
		if ($GLOBALS['myrights']>10) {
			echo '<p>Caught error in evaluating a function in a question: ';
			echo Sanitize::encodeStringForDisplay($thrownerror->getMessage());
			echo '</p>';
		}
	}
	$RND->srand($seed+2);
	$la = '';

	if (isset($choices) && !isset($questions)) {
		$questions =& $choices;
	}
	if (isset($variable) && !isset($variables)) {
		$variables =& $variable;
	}
	if ($displayformat=="select") {
		unset($displayformat);
	}

	//pack options
	if (isset($ansprompt)) {$options['ansprompt'] = $ansprompt;}
	if (isset($displayformat)) {$options['displayformat'] = $displayformat;}
	if (isset($answerformat)) {$options['answerformat'] = $answerformat;}
	if (isset($questions)) {$options['questions'] = $questions;}
	if (isset($answers)) {$options['answers'] = $answers;}
	if (isset($answer)) {$options['answer'] = $answer;}
	if (isset($questiontitle)) {$options['questiontitle'] = $questiontitle;}
	if (isset($answertitle)) {$options['answertitle'] = $answertitle;}
	if (isset($answersize)) {$options['answersize'] = $answersize;}
	if (isset($variables)) {$options['variables'] = $variables;}
	if (isset($domain)) {$options['domain'] = $domain;}
	if (isset($answerboxsize)) {$options['answerboxsize'] = $answerboxsize;}
	if (isset($hidepreview)) {$options['hidepreview'] = $hidepreview;}
	if (isset($matchlist)) {$options['matchlist'] = $matchlist;}
	if (isset($noshuffle)) {$options['noshuffle'] = $noshuffle;}
	if (isset($reqdecimals)) {$options['reqdecimals'] = $reqdecimals;}
	if (isset($grid)) {$options['grid'] = $grid;}
	if (isset($background)) {$options['background'] = $background;}

	if ($qdata['qtype']=="multipart") {
		if (!is_array($anstypes)) {
			$anstypes = explode(",",$anstypes);
		}
		$laparts = explode("&",$la);
		foreach ($anstypes as $kidx=>$anstype) {
			if (($anstype=='matrix' || $anstype=='calcmatrix') && isset($answersize)) {
				$oldoptionsanswersize = $options['answersize'];
				unset($options['answersize']);
			}
			list($answerbox[$kidx],$tips[$kidx],$shans[$kidx]) = makeanswerbox($anstype,$kidx,$laparts[$kidx],$options,$qn+1);
			if (($anstype=='matrix' || $anstype=='calcmatrix') && isset($answersize)) {
				$options['answersize'] = $oldoptionsanswersize;
			}
      if ($anstype=='choices' || $anstype=='multans') {
        $answerbox[$kidx] = str_replace(['<ul class=nomark>','</ul>'],
          ['<ol style="list-style-type:upper-alpha">', '</ol>'],
          $answerbox[$kidx]);
      }
      if (!isset($showanswer)) {
        $showanswer = array();
      }
      if (is_array($showanswer) && !isset($showanswer[$kidx])) {
        $showanswer[$kidx] = $shans[$kidx];
      }
		}
    } else {
        if ($qdata['qtype']=='matrix' || $qdata['qtype']=='calcmatrix') {
            unset($options['answersize']); //pandoc doesn't like nested tables
        }
        list($answerbox,$tips[0],$shans[0]) = makeanswerbox($qdata['qtype'],$qn,$la,$options,0);
        if ($qdata['qtype']=='choices' || $qdata['qtype']=='multans') {
            $answerbox = str_replace(['<ul class=nomark>','</ul>'],
                ['<ol style="list-style-type:upper-alpha">', '</ol>'],
                $answerbox);
        }
        if (!isset($showanswer)) {
        $showanswer = $shans[0];
        }
	}

	$retstrout .= "<div class=q>";
	if ($isfinal) {
		$retstrout .= "<div class=\"trq$qn\">\n";
	} else {
		$retstrout .= "<div class=m id=\"trq$qn\">\n";
	}
	if ($showqn) {
		$retstrout .= ($qn+1).'. ';
	}
	if ($showpts) {
		$retstrout .= '('.$pts.' pts) ';
	}
	$retstrout .= "<div>\n";
	//$retstrout .= $toevalqtext;
	eval(qtextEvalCode('evaledqtext', $toevalqtxt));
  // fix [AB] fields
  if (strpos($evaledqtext,'[AB')!==false) {
		if (is_array($answerbox)) {
			foreach($answerbox as $iidx=>$abox) {
				if (strpos($evaledqtext,'[AB'.$iidx.']')!==false) {
					$evaledqtext = str_replace('[AB'.$iidx.']', $abox, $evaledqtext);
					$toevalqtxt .= '$answerbox['.$iidx.']';  //to prevent autoadd
				}
			}
		} else {
			$evaledqtext = str_replace('[AB]', $answerbox, $evaledqtext);
			$toevalqtxt .= '$answerbox';
		}
	}
  // remove [SAB] fields
  $evaledqtext = preg_replace('/\[SAB\d*\]/','',$evaledqtext);

	$retstrout .= printfilter(filter($evaledqtext));
	$retstrout .= "</div>\n"; //end question div

	if (strpos($toevalqtxt,'$answerbox')===false) {
		if (is_array($answerbox)) {
			foreach($answerbox as $iidx=>$abox) {
				$retstrout .= printfilter(filter("<div>$abox</div>\n"));
				$retstrout .= "<div class=spacer>&nbsp;</div>\n";
			}
		} else {  //one question only
			$retstrout .= printfilter(filter("<div>$answerbox</div>\n"));
		}


	}


	$retstrout .= "</div>";//end m div

	$retstrout .= "&nbsp;";
	$retstrout .= "</div>\n"; //end q div
	if (!isset($showanswer)) {
		return array($retstrout,$shans);
	} else {
    if (is_array($showanswer)) {
      ksort($showanswer);
    }
		return array($retstrout,$showanswer);
	}
}
