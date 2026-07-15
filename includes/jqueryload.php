<?php
// IMathAS: jQuery load, extracted from header.php so it can also be loaded
// standalone (before includes/assessmentscripts.php, which - like most of
// this codebase's JS - assumes jQuery already exists) inside sandboxed
// assessment player iframes, which are separate documents/windows and don't
// inherit header.php's own script loading.
if (!isset($imasroot)) { exit; }
if (!empty($CFG['GEN']['uselocaljs'])) {
	echo '<script src="'.$staticroot.'/javascript/jquery.min.js"></script>';
} else {
    echo '<script src="https://cdn.jsdelivr.net/npm/jquery@3.6.1/dist/jquery.min.js" integrity="sha256-o88AwQnZB+VDvE9tvIXrMQaPlFFSUTR+nldQm1LuPXQ=" crossorigin="anonymous"></script>';
	echo '<script>window.jQuery || document.write(\'<script src="'.$staticroot.'/javascript/jquery.min.js"><\/script>\')</script>';
}
if (empty($_SESSION['tzoffset']) && !empty($CFG['static_server'])) {
    echo '<script src="'.$CFG['static_server'].'/javascript/staticcheck.js"></script>';
}
