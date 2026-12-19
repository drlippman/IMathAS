<?php
//IMathAS:  Main admin page
//(c) 2006 David Lippman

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
} else {	//PERMISSIONS ARE OK, PERFORM DATA MANIPULATION

}

/******* begin html output ********/
$nologo = true;
if ($overwriteBody==1) {
	require_once "../header.php";
	echo $body;
	require_once "../footer.php";
	exit;
}
$cid = Sanitize::courseId($_GET['cid'] ?? 0);
$aid = Sanitize::onlyInt($_GET['aid'] ?? 0);
if (!empty($_GET['from']) && $_GET['from'] == 'addq2') {
    $addq = 'addquestions2';
    $from = 'addq2';
} else {
    $addq = 'addquestions';
    $from = 'addq';
}
$assessver = 2;
$isdiag = false;

if (!isset($_POST['versions'])) {
	require_once "../header.php";
    echo "<div class=breadcrumb>$breadcrumbbase ";
    if (empty($_COOKIE['fromltimenu'])) {
        echo " <a href=\"course.php?cid=$cid\">".Sanitize::encodeStringForDisplay($coursename)."</a> &gt; ";
    }
	echo "<a href=\"$addq.php?cid=$cid&aid=$aid\">Add/Remove Questions</a> ";
	echo "&gt; Print Test</div>\n";

    $canword = isset($CFG['GEN']['pandocserver']) || ($CFG['GEN']['pandocwasm'] ?? true) !== false;
    if ($courseUIver == 1 || $canword) {
        echo '<div class="cpmid">';
        if ($courseUIver == 1) {
            echo '<a href="printtest.php?cid='.$cid.'&amp;aid='.$aid.'&amp;from='.$from.'">Generate for in-browser printing</a>';
        }
	if ($canword) {
            if ($courseUIver == 1) {
                echo ' | ';
	}
            echo '<a href="printlayoutword.php?cid='.$cid.'&amp;aid='.$aid.'&amp;from='.$from.'">Generate for Word</a>';
        }
	echo '</div>';
    }
	echo "<h1>Copy-and-Paste Print Version</h1>";

	echo '<p>This page will help you create a copy of this assessment that you should be able to cut and ';
	echo 'paste into Word or another word processor and adjust layout for printing</p>';

	echo "<form method=post action=\"printlayoutbare.php?cid=$cid&aid=$aid&from=$from\">\n";
	echo '<label for="versions" class="form">Number of different versions to generate:</label><span class="formright"><input type=text name=versions id=versions value="1" size="3"></span><br class="form"/>';
	echo '<span class="form" id="formatlabel">Format?</span><span class="formright" role="radiogroup" aria-labelledby="formatlabel"><label><input type="radio" name="format" value="trad" checked="checked" /> Form A: 1 2 3, Form B: 1 2 3</label><br/><label><input type="radio" name="format" value="inter"/> 1a 1b 2a 2b</label></span><br class="form"/>';
	echo '<span class="form" id="keyslabel">Generate answer keys?</span><span class="formright" role="radiogroup" aria-labelledby="keyslabel"> <label><input type=radio name=keys value=1 checked=1>Yes</label> <label><input type=radio name=keys value=0>No</label></span><br class="form"/>';
	echo '<label for="qsep" class="form">Question separator:</label><span class="formright"><input type=text name="qsep" id="qsep" value="" /></span><br class="form"/>';
	echo '<label for="vsep" class="form">Version separator:</label><span class="formright"><input type=text name="vsep" id="vsep" value="+++++++++++++++" /> </span><br class="form"/>';
	echo '<span class="form" id="mathdisplabel">Math display:</span><span class="formright" role="radiogroup" aria-labelledby="mathdisplabel"><label><input type="radio" name="mathdisp" value="img" checked="checked" /> Images</label> <label><input type="radio" name="mathdisp" value="text"/> Text</label> <label><input type="radio" name="mathdisp" value="tex"/> TeX</label> <label><input type="radio" name="mathdisp" value="textandimg"/> Images, then again in text</label><br/><label><input type="radio" name="mathdisp" value="rendered"/> Rendered math (may not copy well)</label></span><br class="form"/>';
	echo '<label for="showqn" class="form">Include question numbers and point values:</label><span class="formright"><input type="checkbox" name="showqn" id="showqn" checked="checked" /> </span><br class="form"/>';
	echo '<label for="hidetxtboxes" class="form">Hide text entry lines?</label><span class="formright"><input type=checkbox name=hidetxtboxes id=hidetxtboxes ></span><br class="form"/>';
	echo '<label for="detsoln" class="form">Include detailed solutions?</label><span class="formright"><input type=checkbox name=detsoln id=detsoln ></span><br class="form"/>';

	echo '<div class="submit"><input type=submit class="primary" value="Continue"></div></form>';
	require_once "../footer.php";

} else {
	$origmathdisp = $_SESSION['mathdisp'] ?? null;
	$renderedMath = (isset($_POST['mathdisp']) && $_POST['mathdisp'] === 'rendered');
	if ($renderedMath) {
		if (isset($_SESSION['userprefs']['mathdisp'])) {
			$_SESSION['mathdisp'] = $_SESSION['userprefs']['mathdisp'];
		}
	} else if (isset($_POST['mathdisp']) && $_POST['mathdisp']=='text') {
		$_SESSION['mathdisp'] = 0;
	} else {
		$_SESSION['mathdisp'] = 2;
	}
	if (isset($_POST['mathdisp']) && $_POST['mathdisp']=='tex') {
		$GLOBALS['texdisp'] = true;
	}
	if (isset($_POST['mathdisp']) && $_POST['mathdisp']=='textandimg') {
		$printtwice = 2;
	} else {
		$printtwice = 1;
	}
	$origgraphdisp = $_SESSION['graphdisp'] ?? null;
	$_SESSION['graphdisp'] = 2;
	$frameMathdisp = $_SESSION['mathdisp'] ?? 0;

	$stm = $DBH->prepare("SELECT itemorder,shuffle,defpoints,name,intro FROM imas_assessments WHERE id=:id AND courseid=:cid");
	$stm->execute(array(':id'=>$aid, ':cid'=>$cid));
	$line = $stm->fetch(PDO::FETCH_ASSOC);
	if ($line === false) {
		$_SESSION['graphdisp'] = $origgraphdisp;
		$_SESSION['mathdisp'] = $origmathdisp;
		echo 'Invalid aid';
		exit;
	}
	$loadgraphfilter = true;
	require_once "../filter/filter.php";
	if (($introjson=json_decode($line['intro']))!==null) { //is json intro
		$line['intro'] = $introjson[0];
	}

	$ioquestions = explode(",",$line['itemorder']);
	$aname = $line['name'];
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

	$points = array();
	$qn = array();
	$fixedseeds = array();
	$qlist = array_map('Sanitize::onlyInt', $questions);
	$query_placeholders = Sanitize::generateQueryPlaceholders($qlist);
	$stm = $DBH->prepare("SELECT id,points,questionsetid,fixedseeds FROM imas_questions WHERE id IN ($query_placeholders)");
	$stm->execute($qlist);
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


	$numq = count($questions);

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


	if (is_numeric($_POST['versions'])) {
		$copies = $_POST['versions'];
	} else {
		$copies = 1;
	}
	//add interlace output
	//add prettyprint along with text-based output option
	$seeds = array();
	for ($j=0; $j<$copies; $j++) {
		$seeds[$j] = array();
		if ($line['shuffle']&2) {  //all questions same random seed
			if ($line['shuffle']&4) { //all students same seed
				$seeds[$j] = array_fill(0,count($questions),$aid+$j);
			} else {
				$seeds[$j] = array_fill(0,count($questions),rand(1,9999));
			}
		} else {
			if ($line['shuffle']&4) { //all students same seed
				for ($i = 0; $i<count($questions);$i++) {
					if (isset($fixedseeds[$questions[$i]])) {
						$seeds[$j][] = $fixedseeds[$questions[$i]][$j%count($fixedseeds[$questions[$i]])];
					} else {
					$seeds[$j][] = $aid + $i + $j;
				}
				}
			} else {
				for ($i = 0; $i<count($questions);$i++) {
					if (isset($fixedseeds[$questions[$i]])) {
						$n = count($fixedseeds[$questions[$i]]);
						if (isset($fixedn[$i])) {
							$x = $fixedn[$i];
						} else {
							$x = rand(0,$n-1);
							$fixedn[$i] = $x;
						}
						$seeds[$j][] = $fixedseeds[$questions[$i]][($x+$j)%$n];
					} else {
					$seeds[$j][] = rand(1,9999);
				}
			}
		}
	}
	}

	ob_start();
	for ($pt=0;$pt<$printtwice;$pt++) {
		if ($pt==1) {
			$_SESSION['mathdisp'] = 0;
			echo Sanitize::encodeStringForDisplay($_POST['vsep']).'<br/>';;

		}
        $sa = [];
        $detsol = [];
		if ($_POST['format']=='trad') {
			for ($j=0; $j<$copies; $j++) {
				if ($j>0) { echo Sanitize::encodeStringForDisplay($_POST['vsep']).'<br/>';}

				$headerleft = '';
				$headerleft .= Sanitize::encodeStringForDisplay($line['name']);
				if ($copies>1) {
					$headerleft .= ' - Form ' . ($j+1);
				}
				if ((isset($_POST['iname']) || isset($_POST['cname'])) && isset($_POST['aname'])) {
					$headerleft .= "<br/>";
				}
				$headerright = '';
				echo "<div class=q>\n";
				echo "<div class=hdrm>\n";

				echo "<div id=headerleft>$headerleft</div><div id=headerright>$headerright</div>\n";
				// $line['intro'] contains HTML.
				printf("<div id=intro>%s</div>\n", Sanitize::outgoingHtml($line['intro']));
				echo "</div>\n";
				echo "</div>\n";


				for ($i=0; $i<$numq; $i++) {
					if ($i>0) { echo Sanitize::encodeStringForDisplay($_POST['qsep']);}
                    if ($courseUIver > 1) {
                        list($newout,$sa[$j][$i],$detsol[$j][$i])= printq2($i,$qn[$questions[$i]],$seeds[$j][$i],$points[$questions[$i]],isset($_POST['showqn']));
                    } else {
					    $sa[$j][$i] = printq($i,$qn[$questions[$i]],$seeds[$j][$i],$points[$questions[$i]],isset($_POST['showqn']));
				    }
			}
			}

			if ($_POST['keys']>0) { //print answer keys
				for ($j=0; $j<$copies; $j++) {
					echo Sanitize::encodeStringForDisplay($_POST['vsep']).'<br/>';
					echo '<b>Key - Form ' . ($j+1) . "</b>\n";
					echo "<ol>\n";
					for ($i=0; $i<$numq; $i++) {
						echo '<li>';
						if (is_array($sa[$j][$i])) {
							echo printfilter(filter(implode(' ~ ',$sa[$j][$i])));
						} else {
						  echo printfilter(filter($sa[$j][$i]));
						}
                        if (!empty($_REQUEST['detsoln']) && !empty($detsol[$j][$i])) {
                            echo printfilter(filter($detsol[$j][$i]));
                        }
						echo "</li>\n";
					}
					echo "</ol>\n";
					//if ($_POST['keys']==2) {
					//	echo "<p class=pageb>&nbsp;</p>\n";
					//}
				}
			}
		} else if ($_POST['format']=='inter') {

			$headerleft = '';
			$headerleft .= Sanitize::encodeStringForDisplay($line['name']);
			if ((isset($_POST['iname']) || isset($_POST['cname'])) && isset($_POST['aname'])) {
				$headerleft .= "<br/>";
			}
			$headerright = '';
			echo "<div class=q>\n";
			echo "<div class=hdrm>\n";

			echo "<div id=headerleft>$headerleft</div><div id=headerright>$headerright</div>\n";
			// $line['intro'] contains HTML.
			printf("<div id=intro>%s</div>\n", Sanitize::outgoingHtml($line['intro']));
			echo "</div>\n";
			echo "</div>\n";
			for ($i=0; $i<$numq; $i++) {
				if ($i>0) { echo Sanitize::encodeStringForDisplay($_POST['qsep']);}
				for ($j=0; $j<$copies;$j++) {
					if ($j>0) { echo Sanitize::encodeStringForDisplay($_POST['qsep']);}
                    if ($courseUIver > 1) {
                        list($newout,$sa[],$detsol[]) = printq2($i,$qn[$questions[$i]],$seeds[$j][$i],$points[$questions[$i]],isset($_POST['showqn']));
                    } else {
					$sa[] = printq($i,$qn[$questions[$i]],$seeds[$j][$i],$points[$questions[$i]],isset($_POST['showqn']));
				}
			}
			}
			if ($_POST['keys']>0) { //print answer keys
				echo Sanitize::encodeStringForDisplay($_POST['vsep']).'<br/>';
				echo "<b>Key</b>\n";
				echo "<ol>\n";
				for ($i=0; $i<count($sa); $i++) {
					echo '<li>';
					if (is_array($sa[$i])) {
					  echo printfilter(filter(implode(' ~ ',$sa[$i])));
					} else {
					  echo printfilter(filter($sa[$i]));
					}
                    if (!empty($_REQUEST['detsoln']) && !empty($detsol[$i])) {
                        echo printfilter(filter($detsol[$i]));
                    }
					echo "</li>\n";
				}
				echo "</ol>\n";
			}
		}
	}
	$licurl = $GLOBALS['basesiteurl'] . '/course/showlicense.php?id=' . implode('-',$qn);
	echo '<hr/><p style="font-size:70%">License info at: <a href="'.Sanitize::url($licurl).'">'.Sanitize::encodeStringForDisplay($licurl).'</a></p>';

	$printbody = ob_get_clean();
	$_SESSION['graphdisp'] = $origgraphdisp;
	$_SESSION['mathdisp'] = $origmathdisp;

	// The sandboxed iframe has an opaque origin (no session cookie), and Word
	// fetches pasted images without a session too, so re-sign private file URLs
	// and expand root-relative URLs to the main site origin.
	if (strpos($printbody, 'getfile.php?') !== false) {
		require_once __DIR__ . '/../includes/filehandler.php';
		$printbody = sandboxfileurls($printbody);
	}
	$baseParts = parse_url($GLOBALS['basesiteurl']);
	$siteOrigin = ($baseParts['scheme'] ?? rtrim($urlmode, ':/')) . '://' .
		($baseParts['host'] ?? Sanitize::domainNameWithPort($_SERVER['HTTP_HOST'])) .
		(isset($baseParts['port']) ? ':' . $baseParts['port'] : '');
	if (preg_match('~^https?://~i', $staticroot)) {
		$absStatic = $staticroot;
	} else if (strncmp($staticroot, '//', 2) === 0) {
		$absStatic = rtrim($urlmode, '/') . $staticroot;
	} else {
		$absStatic = $siteOrigin . $staticroot;
	}
	$printbody = preg_replace('/\b(src|href)=(["\'])\/(?!\/)/i', '$1=$2' . $siteOrigin . '/', $printbody) ?? $printbody;

	$needMathJs = $renderedMath && !empty($frameMathdisp) && $frameMathdisp != 2;
	$enc = function ($s) {
		return htmlspecialchars((string) $s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
	};
	$lang = isset($CFG['locale']) ? substr($CFG['locale'], 0, 2) : 'en';
	$baseHref = $GLOBALS['basesiteurl'] . '/course/';

	if (!$needMathJs) {
		$csp = "script-src 'none'; connect-src 'none'; object-src 'none'; form-action 'none';";
		$sandboxAttr = 'allow-popups allow-popups-to-escape-sandbox';
		$mathHead = '';
	} else {
		do {
			$cspNonce = bin2hex(random_bytes(16));
		} while (strpos($printbody, $cspNonce) !== false);
		$sandboxAttr = 'allow-scripts allow-popups allow-popups-to-escape-sandbox';
		$mathHead = '';
		if ($frameMathdisp == 6) {
			// KaTeX
			$csp = "script-src 'nonce-$cspNonce'; connect-src 'none'; object-src 'none'; form-action 'none';";
			$absMathImg = '';
			if (!empty($mathimgurl)) {
				if (preg_match('~^(https?:)?//~i', $mathimgurl)) {
					$absMathImg = $mathimgurl;
				} else if ($mathimgurl[0] === '/') {
					$absMathImg = $siteOrigin . $mathimgurl;
				} else {
					$absMathImg = $GLOBALS['basesiteurl'] . '/' . $mathimgurl;
				}
			}
			$mathHead .= '<link rel="stylesheet" href="' . $enc($absStatic . '/katex/katex.min.css') . '">' . "\n";
			$mathHead .= '<script nonce="' . $cspNonce . '" src="' . $enc($absStatic . '/javascript/jquery.min.js') . '"></script>' . "\n";
			$mathHead .= '<script nonce="' . $cspNonce . '">var AMTcgiloc = ' .
				json_encode($absMathImg, JSON_HEX_TAG | JSON_UNESCAPED_SLASHES) .
				'; var noMathRender = false; var usingASCIIMath = true; var AMnoMathML = true; var MathJaxCompatible = true; var mathRenderer = "Katex";</script>' . "\n";
			$mathHead .= '<script nonce="' . $cspNonce . '" src="' . $enc($absStatic . '/javascript/ASCIIMathTeXImg_min.js?v=121926') . '"></script>' . "\n";
			$mathHead .= '<script nonce="' . $cspNonce . '" src="' . $enc($absStatic . '/katex/katex.min.js') . '"></script>' . "\n";
			$mathHead .= '<script nonce="' . $cspNonce . '" src="' . $enc($absStatic . '/katex/auto-render.js?v=121926') . '"></script>' . "\n";
			$mathHead .= '<script nonce="' . $cspNonce . '">setupKatexAutoRender();</script>' . "\n";
		} else {
			// MathJax 3 or 4
			$uselocaljs = !empty($CFG['GEN']['uselocaljs']);
			$mj3Base = 'https://cdn.jsdelivr.net/npm/mathjax@3.2.2/';
			$mj4Base = $uselocaljs ? ($absStatic . '/javascript/mathjax4/') : 'https://cdn.jsdelivr.net/npm/mathjax@4.1.3/';
			if ($frameMathdisp == 8) {
				$mjAllowed = $mj3Base;
				$mjDispInit = 8;
			} else {
				$mjAllowed = $mj4Base . ' ' . $mj3Base;
				$mjDispInit = 9;
			}
			$csp = "script-src 'nonce-$cspNonce' $mjAllowed; connect-src $mjAllowed; object-src 'none'; form-action 'none';";
			$mathHead .= '<script nonce="' . $cspNonce . '">var mathjaxdisp = ' . $mjDispInit .
				'; var uselocaljs = ' . ($uselocaljs ? 'true' : 'false') .
				'; var staticroot = ' . json_encode($absStatic, JSON_HEX_TAG | JSON_UNESCAPED_SLASHES) .
				'; function sendLTIresizemsg() {}</script>' . "\n";
			if ($mjDispInit > 8) {
				$mathHead .= '<script nomodule nonce="' . $cspNonce . '">mathjaxdisp = 8;</script>' . "\n";
			}
			$mathHead .= '<script nonce="' . $cspNonce . '" src="' . $enc($absStatic . '/javascript/mathjaxconfig.js?v=121926') . '"></script>' . "\n";
			if ($frameMathdisp == 8) {
				$mathHead .= '<script nonce="' . $cspNonce . '" src="' . $mj3Base . 'es5/startup.js" integrity="sha256-hPTsSQQbEqba3F0Wibq8gPQXQ1z8vYkOxxLjdBUru4g=" crossorigin="anonymous" id="MathJax-script"></script>' . "\n";
			} else {
				if ($uselocaljs) {
					$mathHead .= '<script type="module" nonce="' . $cspNonce . '" src="' . $enc($mj4Base . 'startup.js?v=121926') . '" id="MathJax-script"></script>' . "\n";
				} else {
					$mathHead .= '<script type="module" nonce="' . $cspNonce . '" src="' . $mj4Base . 'startup.js" integrity="sha256-E6MD6uh5DFx57dsq/dPSIzi+b+WeC1JuvJLQC4jZih0=" crossorigin="anonymous" id="MathJax-script"></script>' . "\n";
				}
				$mathHead .= '<script nomodule nonce="' . $cspNonce . '" src="' . $mj3Base . 'es5/startup.js" integrity="sha256-hPTsSQQbEqba3F0Wibq8gPQXQ1z8vYkOxxLjdBUru4g=" crossorigin="anonymous" id="MathJax-script-fb"></script>' . "\n";
			}
			$mathHead .= '<style>span.AM { font-size: 105%; }</style>' . "\n";
		}
	}

	$frameHead = '<meta charset="utf-8">' . "\n";
	$frameHead .= '<meta http-equiv="Content-Security-Policy" content="' . $enc($csp) . '">' . "\n";
	$frameHead .= '<base href="' . $enc($baseHref) . '" target="_blank">' . "\n";
	$frameHead .= '<link rel="stylesheet" href="' . $enc($absStatic . '/assessment/mathtest.css?v=121926') . '" type="text/css">' . "\n";
	$frameHead .= '<link rel="stylesheet" href="' . $enc($absStatic . '/assessment/print.css?v=121926') . '" type="text/css">' . "\n";
	$frameHead .= $mathHead;
	$frameHead .= '<style>
		body { background: #fff; margin: 12px; }
		.pageb { clear: both; padding: 0; margin: 0; page-break-after: always; border-bottom: 1px dashed #aaa; }
	</style>' . "\n";

	$srcdoc = '<!DOCTYPE html><html lang="' . $enc($lang) . '"><head>' . $frameHead . '</head><body>' . $printbody . '</body></html>';

	echo '<!DOCTYPE html><html lang="' . $enc($lang) . '"><head><meta charset="utf-8">';
	echo '<meta name="viewport" content="width=device-width, initial-scale=1">';
	echo '<title>' . $enc($installname . ' - ' . $pagetitle) . '</title>';
	echo '<style>
		html, body { margin: 0; padding: 0; height: 100%; font-family: sans-serif; }
		body { display: flex; flex-direction: column; }
		.printbar {
			display: flex; flex-wrap: wrap; align-items: center; gap: 12px;
			padding: 8px 12px; background: #f3f4f6; border-bottom: 1px solid #ccc;
			font-size: 14px;
		}
		.printbar .printtip { color: #444; }
		#printframe { flex: 1; width: 100%; border: 0; }
		@media print { .printbar { display: none; } }
	</style></head><body>';
	echo '<div class="printbar">';
	echo '<a href="course.php?cid=' . $cid . '">Return to course page</a>';
	echo '<a href="printlayoutbare.php?cid=' . $cid . '&amp;aid=' . $aid . '&amp;from=' . $from . '">Change options</a>';
	echo '<span class="printtip">Click inside the document below and press Ctrl+A, Ctrl+C (Cmd+A, Cmd+C on Mac) to copy.</span>';
	echo '</div>';
	echo '<iframe id="printframe" title="Print Layout" sandbox="' . $sandboxAttr . '" srcdoc="' . $enc($srcdoc) . '"></iframe>';
	echo '</body></html>';
	if (isset($DBH)) {
		$DBH = null;
	}
}

function printq2($qn,$qsetid,$seed,$pts,$showpts) {
    global $a2,$isfinal,$imasroot,$urlmode;
    
    $GLOBALS['isbareprint'] = true;
    
	$state = array(
		'seeds' => array($qn => $seed),
		'qsid' => array($qn => $qsetid)
	);
	$a2->setState($state);
	$res = $a2->displayQuestion($qn, ['includeans'=>true, 'printformat'=>true, 'nosanitize'=>true]);

	$retstrout = "<div class=q>";
	if ($isfinal) {
		$retstrout .= "<div class=\"trq$qn\">\n";
	} else {
		$retstrout .= "<div class=m id=\"trq$qn\">\n";
	}
	if ($showpts) {
		$retstrout .= ($qn+1).'. ('.$pts.' pts) ';
	}
	$retstrout .= "<div>\n";
	$retstrout .= printfilter($res['html']) . '</div>';
    $retstrout .= '</div></div>';
    
    echo $retstrout;

	//return $res['jsparams']['ans'];
    return array($retstrout, $res['jsparams']['ans'], (($res['solnopts']&5)==5)?$res['soln']:'');
}

function printq($qn,$qsetid,$seed,$pts,$showpts) {
	global $DBH,$RND,$isfinal,$imasroot,$urlmode;
	$isbareprint = true;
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
			list($answerbox[$kidx],$tips[$kidx],$shans[$kidx]) = makeanswerbox($anstype,$kidx,$laparts[$kidx],$options,$qn+1);
      if (!isset($showanswer)) {
        $showanswer = array();
      }
      if (is_array($showanswer) && !isset($showanswer[$kidx])) {
        $showanswer[$kidx] = $shans[$kidx];
      }
		}
	} else {
		list($answerbox,$tips[0],$shans[0]) = makeanswerbox($qdata['qtype'],$qn,$la,$options,0);
    if (!isset($showanswer)) {
      $showanswer = $shans[0];
    }
	}

	echo "<div class=q>";
	if ($isfinal) {
		echo "<div class=\"trq$qn\">\n";
	} else {
		echo "<div class=m id=\"trq$qn\">\n";
	}
	if ($showpts) {
		echo ($qn+1).'. ('.Sanitize::encodeStringForDisplay($pts).' pts) ';
	}
	echo "<div>\n";
	//echo $toevalqtext;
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

	echo printfilter(filter($evaledqtext));
	echo "</div>\n"; //end question div


	if (strpos($toevalqtxt,'$answerbox')===false) {
		if (is_array($answerbox)) {
			foreach($answerbox as $iidx=>$abox) {
			  echo printfilter(filter("<div>$abox</div>\n"));
				echo "<div class=spacer>&nbsp;</div>\n";
			}
		} else {  //one question only
		  echo printfilter(filter("<div>$answerbox</div>\n"));
		}


	}


	echo "</div>";//end m div

	echo "&nbsp;";
	echo "</div>\n"; //end q div
	if (!isset($showanswer)) {
		return $shans;
	} else {
    if (is_array($showanswer)) {
      ksort($showanswer);
    }
		return $showanswer;
	}
}
