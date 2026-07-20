<?php
// IMathAS: Shared assessment JS payload (jQuery, general.js, math renderer,
// mathparser, ASCIIsvg, tinymce). Extracted from header.php so it can also
// be loaded standalone inside sandboxed assessment player iframes, which are
// separate documents/windows and don't inherit header.php's globals.
// Assumes the including scope has already defined: $staticroot, $imasroot,
// $CFG, $_SESSION, $cid, $teacherid, $tutorid, $useeditor, $mathimgurl,
// $coursetheme, $myrights (same assumptions header.php already makes).
// Set $skipMathRendering = true beforehand to skip the math renderer
// (MathJax/Katex/image) and ASCIIsvg/mathparser loading - for pages that
// render none of that themselves, e.g. a sandboxing wrapper page whose
// iframe (not the wrapper itself) does all question/math rendering.
if (!isset($imasroot)) { exit; }
?>
<script>
var imasroot = '<?php echo $imasroot; ?>'; var cid = <?php echo (isset($cid) && is_numeric($cid))?$cid:0; ?>;
var basesiteurl = '<?php echo $basesiteurl; ?>';
var staticroot = '<?php echo $staticroot; ?>';
var sandboxDomainOrigin = <?php echo json_encode(!empty($CFG['sandbox-domain']) ? rtrim($CFG['sandbox-domain'], '/') : ''); ?>;
var uselocaljs = <?php echo !empty($CFG['GEN']['uselocaljs']) ? 'true' : 'false'; ?>;
var usertype = <?php if (isset($teacherid)) { echo 2; } else if (isset($tutorid)) { echo 1; } else { echo 0; }?>;
<?php if (!empty($CFG['nocommathousandsseparator'])) { echo 'var commasep = false;'; } ?>
<?php if (isset($CFG['S3']['altendpoint'])) { echo 'var altfilesendpoint = "'.Sanitize::encodeStringForDisplay($CFG['S3']['altendpoint']).'";';} ?>
</script>
<script src="<?php echo $staticroot;?>/javascript/general.js?v=071126b"></script>
<?php
// override allowedImgDomains if set in config
if (isset($CFG['GEN']['allowedImgDomains'])) {
	echo '<script>allowedImgDomains = ' . $CFG['GEN']['allowedImgDomains'] . ';</script>';
}
if (isset($CFG['locale'])) {
	$lang = substr($CFG['locale'],0,2);
	if (file_exists(rtrim(dirname(__FILE__), '/\\').'/../i18n/locale/'.$lang.'/messages.js')) {
		echo '<script src="'.$staticroot.'/i18n/locale/'.$lang.'/messages.js"></script>';
	}
}
if (isset($coursetheme) && strpos($coursetheme,'_dark')!==false) {$mathdarkbg = true;} else {$mathdarkbg = false;}
if (isset($ispublic) && $ispublic && !isset($_SESSION['mathdisp'])) {
	$_SESSION['mathdisp'] = 1;
	$_SESSION['graphdisp'] = 1;
}

if (empty($skipMathRendering)) {
if ((isset($useeditor) && $_SESSION['useed']==1) || // using editor
	(isset($_SESSION['mathdisp']) && $_SESSION['mathdisp']==6) // katex
) {
	echo '<script>var AMTcgiloc = "'.$mathimgurl.'";';
	if (!empty($CFG['GEN']['mathcgisvg'])) {
		echo 'var AMTcgilocUseSVG = true;';
	}
	if (isset($_SESSION['mathdisp']) && $_SESSION['mathdisp']==2 && $mathdarkbg) {
		echo 'var mathbg = "dark";';
	}
	echo '</script>';
	echo "<script src=\"$staticroot/javascript/ASCIIMathTeXImg_min.js?ver=061426\"></script>\n";
}
if (!isset($_SESSION['mathdisp'])) {
	echo '<script>var AMnoMathML = true;var ASnoSVG = true;var AMisGecko = 0;var AMnoTeX = false;var mathRenderer="none";</script>';
} else if ($_SESSION['mathdisp']==6) { // Katex
	echo '<script src="'.$staticroot.'/katex/katex.min.js"></script>';
	echo '<link rel="stylesheet" href="'.$staticroot.'/katex/katex.min.css">';
	echo '<script src="'.$staticroot.'/katex/auto-render.js?v=111025"></script>';
	echo '<script>setupKatexAutoRender();</script>';
	echo '<script>noMathRender = false; var usingASCIIMath = true; var AMnoMathML = true; var MathJaxCompatible = true; var mathRenderer = "Katex";</script>';
	//echo '<style>span.AM { font-size: 105%;}</style>';
} else if ($_SESSION['mathdisp']==2) {
	echo "<script>var usingASCIIMath = false; var AMnoMathML=true; var MathJaxCompatible = false; var mathRenderer=\"Image\";function rendermathnode(el,callback) {AMprocessNode(el);} if(typeof callback=='function'){callback();}</script>";
} else if ($_SESSION['mathdisp'] == 8) { // mathjax 3
	echo '<script>var mathjaxdisp = 8;</script>';
    echo "<script src=\"$staticroot/javascript/mathjaxconfig.js?ver=061426\"></script>\n";
    echo '<script src="https://cdn.jsdelivr.net/npm/mathjax@3/es5/startup.js" id="MathJax-script"></script>';
	echo '<style>span.AM { font-size: 105%;} </style>';
} else if ($_SESSION['mathdisp'] > 0) { // mathjax
	echo '<script>var mathjaxdisp = 9;</script>'; // default MJ 4
	echo '<script nomodule>mathjaxdisp = 8;</script>'; // fallback to MJ 3 for old browsers
    echo "<script src=\"$staticroot/javascript/mathjaxconfig.js?ver=061426\"></script>\n";
	if (!empty($CFG['GEN']['uselocaljs'])) {
    	echo '<script type="module" src="'.$staticroot.'/javascript/mathjax4/startup.js?ver=020426" id="MathJax-script"></script>';
	} else {
		echo '<script type="module" src="https://cdn.jsdelivr.net/npm/mathjax@4/startup.js" id="MathJax-script"></script>';
	}
	echo '<script nomodule src="https://cdn.jsdelivr.net/npm/mathjax@3/es5/startup.js" id="MathJax-script-fb"></script>';
	echo '<style>span.AM { font-size: 105%;} </style>';
} else if ($_SESSION['mathdisp']==0) { // none
	echo "<script>var usingASCIIMath = false; var AMnoMathML=true; var MathJaxCompatible = false; var mathRenderer=\"none\";function rendermathnode(el,callback) {if(typeof callback=='function'){callback();}}</script>";
}
echo "<script src=\"$staticroot/javascript/mathparser_min.js?v=031126\"></script>\n";
if (isset($_SESSION['graphdisp']) && $_SESSION['graphdisp']==1) {
	echo "<script src=\"$staticroot/javascript/ASCIIsvg_min.js?v=070426\"></script>\n";
	echo "<script>var usingASCIISvg = true;</script>";
	//echo "<script src=\"$imasroot/course/editor/plugins/AsciiSvg/ASCIIsvgAddon.js\"></script>\n";
} else if (isset($_SESSION['graphdisp'])) {
	echo "<script>var usingASCIISvg = false; var ASnoSVG=true;</script>";
}
}


if (isset($useeditor) && $_SESSION['useed']==1) {
    echo '<script src="'.$staticroot.'/tinymce8/tinymce.min.js?v=060225" referrerpolicy="origin" crossorigin="anonymous"></script>';

	echo "\n";
	echo '<script>';
	echo 'var coursetheme = "'.$coursetheme.'";';
	echo 'var tinymceUseSnippets = '.($myrights>10?1:0).';';
	if (!isset($CFG['GEN']['noFileBrowser'])) {
		echo 'var filePickerCallBackFunc = filePickerCallBack;';
	} else {
		echo 'var filePickerCallBackFunc = null;';
	}
	if ($useeditor!="noinit" && $useeditor != "review" && $useeditor != "reviewifneeded") {
		echo 'initeditor("exact","'.$useeditor.'");';
	}
	echo '</script>';
}
