<?php
	//IMathAS (c) 2006 David Lippman
	//Filter file - converts ASCIIsvg and ASCIImath to image tags
	//if needed

	//load in filters as needed
	$filterdir = rtrim(dirname(__FILE__), '/\\');
	//require_once "$filterdir/simplelti/simplelti.php";
	if ((isset($_SESSION['mathdisp']) && $_SESSION['mathdisp']==2 ) || isset($loadmathfilter)) { //use image fallback for math
		require_once "$filterdir/math/ASCIIMath2TeX.php";
		$AMT = new AMtoTeX;
	}
	if ((isset($_SESSION['graphdisp']) && $_SESSION['graphdisp']==2) || isset($loadgraphfilter)) { //use image fallback for graphs
		require_once "$filterdir/graph/asciisvgimg.php";
		$AS = new AStoIMG;
		require_once "$filterdir/../includes/filehandler.php";
	}
	if ((!isset($_SESSION['graphdisp']) || $_SESSION['graphdisp']==0)) {
		require_once "$filterdir/graph/sscrtotext.php";
	}
	function mathfiltercallback($arr) {
		global $AMT,$mathimgurl,$coursetheme;
		//$arr[1] = str_replace(array('&ne;','&quot;','&lt;','&gt;','&le;','&ge;'),array('ne','"','lt','gt','le','ge'),$arr[1]);
		$arr[1] = str_replace(array('&ne;','&quot;','&le;','&ge;','<','>'),array('ne','"','le','ge','&lt;','&gt;'),$arr[1]);
		$tex = $AMT->convert($arr[1]);
		if (trim($tex)=='') {
			return '';
		} else {
			if (isset($coursetheme) && strpos($coursetheme,'_dark')!==false) {
				$tex = '\\reverse '.$tex;
			}
			if (!empty($GLOBALS['texdisp'])) {
				if (isset($GLOBALS['texdoubleescape'])) {
					return ' \\\\('.htmlentities($tex).'\\\\) ';
				} else {
					return ' '.htmlentities($tex).' ';
				}
			} else {
				return ('<img style="vertical-align: middle;" src="'.$mathimgurl.'?'.rawurlencode($tex).'" alt="'.str_replace('"','&quot;',$arr[1]).'">');
			}
		}
	}
	function svgsscrtotextcallback($arr) {
		if (trim($arr[2])=='') {return '';}
		return '['.shortscriptToText($arr[2]).']';
	}
	function svgfiltersscrcallback($arr) {
		global $filterdir, $AS, $imasroot;
		if (trim($arr[2])=='') {return $arr[0];}

		if (!isset($AS) || $AS===null) {
			require_once "$filterdir/graph/asciisvgimg.php";
			$AS = new AStoIMG;
		}

		if (strpos($arr[0],'style')!==FALSE) {
			$sty = preg_replace('/.*style\s*=\s*(.)(.+?)\1.*/',"$2",$arr[0]);
		} else {
			$sty = "vertical-align: middle;";
		}
		$fn = md5($arr[2]);
		if (!doesfileexist('graphimg', $fn.'.png')) {
			$AS->AStoIMG(300,300);
			$AS->processShortScript($arr[2]);
			$AS->outputimage($filterdir.'/graph/imgs/'.$fn.'.png');
			$gurl = relocategraphfileifneeded($filterdir.'/graph/imgs/'.$fn.'.png', $fn.'.png');
		} else {
			$gurl = getgraphfileurl($fn.'.png');
		}
		return ('<img src="'.$gurl.'" style="'.$sty.'" alt="Graphs"/>');
	}
	function svgfilterscriptcallback($arr) {
		global $filterdir, $AS, $imasroot;
		if (trim($arr[2])=='') {return $arr[0];}

		if (!isset($AS) || $AS===null) {
			require_once "$filterdir/graph/asciisvgimg.php";
			$AS = new AStoIMG;
		}

		$w = preg_replace('/.*\bwidth\s*=\s*.?(\d+).*/',"$1",$arr[0]);
		$h = preg_replace('/.*\bheight\s*=\s*.?(\d+).*/',"$1",$arr[0]);

		if ($w === $arr[0]) {
			$w = 200;
		}
		if ($h === $arr[0]) {
			$h = 200;
		}

		if (strpos($arr[0],'style')!==FALSE) {
			$sty = preg_replace('/.*style\s*=\s*(.)(.+?)\1.*/',"$2",$arr[0]);
		} else {
			$sty = "vertical-align: middle;";
		}
		$fn = md5($arr[2].$w.$h);

		if (!doesfileexist('graphimg', $fn.'.png')) {
			$AS->AStoIMG($w+0,$h+0);
			$AS->processScript($arr[2]);
			$AS->outputimage($filterdir.'/graph/imgs/'.$fn.'.png');
			$gurl = relocategraphfileifneeded($filterdir.'/graph/imgs/'.$fn.'.png', $fn.'.png');
		} else {
			$gurl = getgraphfileurl($fn.'.png');
		}
		return ('<img src="'.$gurl.'" style="'.$sty.'" alt="Graphs"/>');
	}

	function filter($str) {
		global $userfullname,$urlmode,$imasroot,$filterdir;
		if ($urlmode == 'https://') {
			$str = str_replace(array('http://www.youtube.com','http://youtu.be'),array('https://www.youtube.com','https://youtu.be'), $str);
		}
        $str = str_replace('"http://quietube.com/v.php/http','"http', $str);
		if (strpos($str,'getfile.php?')!==false) { //pre-signed private file URLs -> signed for this viewer
			require_once "$filterdir/../includes/filehandler.php";
			$str = signfileurls($str);
		}
		if (strip_tags($str)==$str) {
			$str = str_replace("\n","<br/>\n",$str);
		}
		$str = str_replace('alt="decorative"', 'alt="" role="presentation"', $str);
		if ($_SESSION['graphdisp']==0) {
			if (strpos($str,'embed')!==FALSE) {
				$str = preg_replace('/<embed[^>]*alt="([^"]*)"[^>]*>/',"[$1]", $str);
				//$str = preg_replace('/<embed[^>]*sscr[^>]*>/',"[Graph with no description]", $str);
				$str = preg_replace_callback('/<\s*embed[^>]*?sscr=(.)(.+?)\1.*?>/s','svgsscrtotextcallback',$str);
			}
            $str = preg_replace('/<canvas[^>]*aria-label="([^"]*)"[^>]*>.*?<\/canvas>/'," $1 ", $str);
		}
		if ($_SESSION['mathdisp']==2) {
			// Not in scripts: math there, like jsxgraph labels, is put on the
			// page by the script, and rendered then (javascript/mathimgshim.js).
			// Odd parts are the scripts.
			$parts = preg_split('/(<script\b.*?<\/script\s*>)/is', $str, -1, PREG_SPLIT_DELIM_CAPTURE);
			if ($parts === false) {
				$parts = array($str);
			}
			foreach ($parts as $i=>$part) {
				if ($i % 2 == 1) {
					continue;
				}
				$part = str_replace('\\`','&grave;',$part);
				if (strpos($part,'`')!==FALSE) {
					$part = preg_replace_callback('/`(.*?)`/s', 'mathfiltercallback', $part);
				}
				$parts[$i] = str_replace('&grave;','`',$part);
			}
			$str = implode('', $parts);
		}
		if ($_SESSION['graphdisp']==2) {
			if (strpos($str,'embed')!==FALSE) {
				$str = preg_replace_callback('/<\s*embed[^>]*?sscr=(.)(.+?)\1.*?>/s','svgfiltersscrcallback',$str);
				$str = preg_replace_callback('/<\s*embed[^>]*?script=(.)(.+?)\1.*?>/s','svgfilterscriptcallback',$str);
			}
		} else {
			$str = str_replace("<embed type='image/svg+xml'","<embed type='image/svg+xml' wmode=\"transparent\" ",$str);
			$str = str_replace("src=\"$imasroot/javascript/d.svg\"","",$str);
		}

		if (strpos($str,'[WA')!==false) {
			$search = '/\[WA:\s*(.+?)\s*\]/';

			if (preg_match_all($search, $str, $res, PREG_SET_ORDER)){
				foreach ($res as $resval) {
					// the widget id goes into the tag's attributes: letters and digits only
					$waid = preg_replace('/[^A-Za-z0-9_\-]/', '', $resval[1]);
					if ($waid === '') {
						continue;
					}
					$tag = '<script type="text/javascript" id="WolframAlphaScript'.$waid.'" src="'.$urlmode.'www.wolframalpha.com/widget/widget.jsp?id='.$waid.'"></script>';
					$str = str_replace($resval[0], $tag, $str);
				}
			}
		}

		if (strpos($str,'[EMBED')!==false) {
			$search = '/\[EMBED:\s*([^\]]+)\]/';
            $zindex = 50;
			if (preg_match_all($search, $str, $res, PREG_SET_ORDER)){
				foreach ($res as $resval) {
                    $respt = explode(',',$resval[1]);
                    
                    if (substr($respt[0],0,3)=='QID') {
                        $url = implode('&',$respt);
                        $w = '100%';
                        $h = '200';
                        $qs = preg_replace('/[^\w=&]/','', trim(substr($url,3)));
                        $uniqid = uniqid('eq2');
                        $url = $GLOBALS['basesiteurl'] . '/embedq2.php?frame_id='.$uniqid.'&id='.$qs;
                        $tag = '<div id="'.$uniqid.'wrap" class="embedwrap">';
                        $tag .= "<iframe id=\"$uniqid\" width=\"$w\" height=\"$h\" src=\"$url\" style=\"z-index:$zindex\" frameborder=\"0\">";
                        $tag .= '</iframe></div>';
                        //$str = str_replace($resval[0], $tag, $str);
                        $str = substr_replace($str, $tag, strpos($str, $resval[0]), strlen($resval[0]));
                        $zindex--;
                        continue;
                    }

					if (isset($respt[3])) {
						$nobord = true;
						array_pop($respt);
					} else {
						$nobord = false;
					}
					if (count($respt)==1) {
						$url = $respt[0]; $w = 600; $h = 400;
					} else if (count($respt)<3) {
						continue;
					} else {
						if (strpos($respt[2],'http')!==false) {
							list ($w,$h,$url) = $respt;
						} else {
							list ($url,$w,$h) = $respt;
						}
					}
                    $url = trim(str_replace(array('"','&nbsp;'),'',$url));
                    $w = preg_replace('/[^\d%]/', '', (string)$w);
                    $h = preg_replace('/[^\d%]/', '', (string)$h);
                    if ($w === '') { $w = 600; }
                    if ($h === '') { $h = 400; }
                    if (substr($url,0,18)=='https://tegr.it/y/') {
						$url = preg_replace('/[^\w:\/\.]/','',$url);
						//$tag = '<script type="text/javascript" src="'.$url.'"></script>';
						$url = "$imasroot/course/embedhelper.php?w=".Sanitize::encodeUrlParam($w)."&amp;h=".Sanitize::encodeUrlParam($h)."&amp;type=tegrity&amp;url=".Sanitize::encodeUrlParam($url);
						$tag = "<iframe width=\"$w\" height=\"$h\" src=\"$url\" frameborder=\"0\"></iframe>";

					} else {
						// only http(s) or site-relative; a literal prefix check can't be
						// fooled by browser URL parsing (e.g. stripped tabs/control chars)
						if (!preg_match('~^(https?://|/)~i', $url)) {
							continue;
						}
						// $url comes from stored HTML, so keep existing entities like &amp;
						$url = Sanitize::encodeStringForDisplay($url);
						$tag = "<iframe width=\"$w\" height=\"$h\" src=\"$url\" ";
						if ($nobord) {
							$tag .= 'frameborder="0" ';
						}
						$tag .= "></iframe>";
					}
					$str = str_replace($resval[0], $tag, $str);
				}
			}
		}

		if (strpos($str,'[CDF')!==false) {
			$search = '/\[CDF:\s*([^,]+),([^,]+),([^,\]]+)\]/';

			if (preg_match_all($search, $str, $res, PREG_SET_ORDER)){
				foreach ($res as $resval) {
					/*if (!isset($GLOBALS['has_set_cdf_embed_script'])) {
						$GLOBALS['has_set_cdf_embed_script'] = true;
						$tag = '<script type="text/javascript" src="'.$urlmode.'www.wolfram.com/cdf-player/plugin/v2.1/cdfplugin.js"></script><script type="text/javascript">var cdf = new cdfplugin();';
					} else {
						$tag = '<script type="text/javascript">';
					}
					if (strpos($resval[3],'http')!==false) {
						list ($junk,$w,$h,$url) = $resval;
					} else {
						list ($junk,$url,$w,$h) = $resval;
					}

					$tag .= "cdf.embed('$url',$w,$h);</script>";
					$str = str_replace($resval[0], $tag, $str);
					*/
					if (strpos($resval[3],'http')!==false) {
						list ($junk,$w,$h,$url) = $resval;
					} else {
						list ($junk,$url,$w,$h) = $resval;
					}
					$w = preg_replace('/[^\d%]/', '', $w);
					$h = preg_replace('/[^\d%]/', '', $h);
					$url = "$imasroot/course/embedhelper.php?w=$w&amp;h=$h&amp;type=cdf&amp;url=".Sanitize::encodeUrlParam($url);
					$tag = "<iframe width=\"$w\" height=\"$h\" src=\"$url\" frameborder=\"0\"></iframe>";
					$str = str_replace($resval[0], $tag, $str);
				}
			}
		}
		return $str;
	}
	function filtergraph($str) {
		if ($_SESSION['graphdisp']==2) {
			if (strpos($str,'embed')!==FALSE) {
				$str = preg_replace_callback('/<\s*embed.*?sscr=(.)(.+?)\1.*?>/','svgfiltersscrcallback',$str);
				$str = preg_replace_callback('/<\s*embed.*?script=(.)(.+?)\1.*?>/','svgfilterscriptcallback',$str);
			}
		}
		return $str;
	}
	function forcefiltergraph($str) {
		global $filterdir;
		if (strpos($str,'embed')!==FALSE) {
			$str = preg_replace_callback('/<\s*embed.*?sscr=(.)(.+?)\1.*?>/','svgfiltersscrcallback',$str);
			$str = preg_replace_callback('/<\s*embed.*?script=(.)(.+?)\1.*?>/','svgfilterscriptcallback',$str);
		}
		return $str;
	}
	function forcefiltermath($str) {
		$str = str_replace('\\`','&grave;',$str);
		if (strpos($str,'`')!==FALSE) {
			$str = preg_replace_callback('/`(.*?)`/s', 'mathfiltercallback', $str);
		}
		$str = str_replace('&grave;','`',$str);
		return $str;
	}
	function getgraphfilename($str) {
		$str = forcefiltergraph($str);
		preg_match('/\/graph\/imgs\/(\w+\.png)/',$str,$matches);
		return ($matches[1]);
	}
	function getgraphfilenames($str) {
		preg_match_all('/\/graph\/imgs\/(\w+\.png)/',$str,$matches,PREG_PATTERN_ORDER);
		return ($matches[1]);
	}
	function mathentitycleanup($arr) {
		$arr[1] = str_replace(array('<','>'),array('&lt;','&gt;'),$arr[1]);
		return '`'.$arr[1].'`';
	}
	function printfilter($str, $stripbuttons = true) {
		global $imasroot;
		$str = preg_replace('/<canvas.*?\'(\w+\.png)\'.*?\/script>/','<div><img src="'.$imasroot.'/filter/graph/imgs/$1" alt="Graph"/></div>',$str);
		$str = preg_replace('/<script.*?\/script>/is','',$str);  //strip scripts
		// strip sandboxed jsxgraph board sources: their base64 data-code survives the
		// editor but only runs in a question's sandbox iframe, never here
		$str = preg_replace('/<div\b[^>]*\bjxgsandboxsrc\b[^>]*>.*?<\/div>/is', '', $str);
		// strip jsxgraph boards (assessment/libs/jsxgraph.php jsx_setupboard): with the
		// script gone, the sized wrapper is just a blank box. The editor may drop the
		// board div's id and fill it with an &nbsp;
		$str = preg_replace('/<div\b[^>]*\bjxgboardwrapper\b[^>]*>\s*(?:<div\b[^>]*\bsr-only\b[^>]*>.*?<\/div>\s*)?<div\b[^>]*>(?:\s|&nbsp;|&#160;|\xC2\xA0)*<\/div>\s*<\/div>/is', '', $str);
		$str = preg_replace(
			'/\s+on[a-z]+\s*=\s*(?:"[^"]*"|\'[^\']*\'|[^\s>]+)/i',
			'',
			$str
		); // strip inline javascript
        $str = preg_replace('/<input[^>]*Preview[^>]*>/','',$str); //strip preview buttons
        $str = preg_replace('/<button[^>]*>Preview.*?<\/button>/s','',$str); //strip preview buttons
		if ($stripbuttons) {
			$str = preg_replace('/<input[^>]*button[^>]*>/','',$str); //strip buttons
			$str = preg_replace('/<button[^>]*>.*?<\/button>/s','',$str); //strip buttons
		}

		if (isset($_POST['hidetxtboxes'])) {
			$str = preg_replace('/<input[^>]*text[^>]*>/','',$str);
			$str = preg_replace('/<input[^>]*(radio|checkbox)[^>]*>/','',$str);
			$str = preg_replace('/<select.*?\/select>/s','',$str);
		} else {
			$str = preg_replace('/<input[^>]*text[^>]*>/','__________________',$str);
			$str = preg_replace('/<input[^>]*(radio|checkbox)[^>]*>/','__',$str);
			$str = preg_replace('/<select.*?\/select>/s','____',$str);
		}
		$str = preg_replace('/<table/','<table cellspacing="0"',$str);
		$str = preg_replace('/`\s*([a-zA-Z])\s*`/','<i>$1</i>',$str);

		$str = preg_replace('/<input[^>]*hidden[^>]*>/','',$str); //strip hidden fields
		if (strpos($str,'`')!==FALSE) {
			$str = preg_replace_callback('/`(.*?)`/s', 'mathentitycleanup', $str);
		}
		return $str;
	}


?>
