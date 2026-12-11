<?php

//also make sure you have in the header:
// $placeinhead = "<script type=\"text/javascript\" src=\"$imasroot/javascript/jstz_min.js?v=102226\" ></script>";
// and

function showUserPrefsForm($limited = false) {
	global $CFG, $tzname;

	require_once dirname(__FILE__)."/htmlutil.php";

	$prefs = array();
	$prefs['mathdisp'] = array(
		'9'=>_('MathJax 4'),
		'6'=>_('Katex - faster display'),
		'2'=>_('Image-based display'),
		'0'=>_('Calculator-style linear display, like x^2/3'));
	$prefs['graphdisp'] = array(
		'1'=>_('SVG in browser - highest quality'),
		'3'=>_('Text-explorable SVG, text alternatives otherwise'),
		'2'=>_('Imaged-based - visual alternative'),
		'0'=>_('Text alternatives - tables or charts in place of graphs'));
	$prefs['drawentry'] = array(
		'1'=>_('Mouse-based visual drawing entry'),
		'0'=>_('Keyboard and text-based drawing entry alternative'));
	$prefs['useed'] = array(
		'1'=>_('Rich text editor with formatting buttons'),
		'0'=>_('Plain text entry'));
	$prefs['useeqed'] = array(
		'1'=>_('Equation editor with entry palette'),
		'0'=>_('Calculator-style text entry'));
	$prefs['tztype'] = array(
		'0'=>_('Use timezone as reported by the browser'),
		'1'=>_('Use a specific timezone for this session only'),
		'2'=>_('Always show times based on a specific timezone'));
	$prefs['usertheme'] = array(
		'0'=>_('Use instructor chosen course theme'));
	if (isset($CFG['GEN']['stuthemes'])) {
		foreach ($CFG['GEN']['stuthemes'] as $k=>$v) {
			$prefs['usertheme'][$k] = $v;
		}
	} else {
		$prefs['usertheme']['highcontrast.css']=_('High contrast, dark on light');
		$prefs['usertheme']['highcontrast_dark.css']=_('High contrast, light on dark');
	}
	$prefs['livepreview'] = array(
		'1'=>_('Show live preview of answer entry as I type'),
		'0'=>_('Only show a preview when I click the Preview button'));
	$prefdefaults = array(
		'mathdisp'=>9,
		'graphdisp'=>1,
		'drawentry'=>1,
		'useed'=>1,
		'useeqed'=>1,
		'tztype'=>0,
		'usertheme'=>0,
		'livepreview'=>0);
	if (!$limited) {
		$prefdescript = array(
			'mathdisp'=>_('Math Display'),
			'graphdisp'=>_('Graph Display'),
			'drawentry'=>_('Drawing Entry'),
			'useed'=>_('Text Editor'),
			'useeqed'=>_('Math Entry'),
			'usertheme'=>_('Course styling and contrast'),
			'livepreview'=>_('Live preview'),
			'tztype'=>_('Time Zone'));
	} else {
		$prefdescript = array(
			'mathdisp'=>_('Math Display'),
			'graphdisp'=>_('Graph Display'),
			'drawentry'=>_('Drawing Entry'),
			'useed'=>_('Text Editor'),
			'useeqed'=>_('Math Entry'),
			'livepreview'=>_('Live preview'));
	}

	foreach($prefdefaults as $k=>$v) {
		if (isset($CFG['UP'][$k]) && isset($prefs[$k][$CFG['UP'][$k]])) {
			$prefdefaults[$k] = $CFG['UP'][$k];
		}
		//mark default etnry with *
		$prefs[$k][$prefdefaults[$k]] = '* '.$prefs[$k][$prefdefaults[$k]];
	}
	$_SESSION['userprefs']['tztype'] = isset($_SESSION['userprefs']['tzname'])?2:0;

	$timezones = DateTimeZone::listIdentifiers(DateTimeZone::ALL_WITH_BC);

	echo '<fieldset id="userinfoprefs"><legend>'._('Accessibility and Display Preferences').'</legend>';
	echo '<p>'._('Default settings are indicated with a *').'</p>';
	foreach ($prefdescript as $key=>$descrip) {
		echo '<span class=form><label for="'.$key.'">'.$descrip.'</label></span>';
		echo '<span class=formright>';
		writeHtmlSelect($key,array_keys($prefs[$key]), array_values($prefs[$key]), isset($_SESSION['userprefs'][$key])?$_SESSION['userprefs'][$key]:$prefdefaults[$key]);
		if ($key=='tztype') {
			echo '<span id="tzset" style="display:none;"><br/>';
			echo '<label for="settimezone">'._('Set timezone to:').'</label> <select name="settimezone" id="settimezone">';
			foreach ($timezones as $tz) {
				echo '<option value="'.$tz.'" '.($tz==$tzname?'selected':'').'>'.$tz.'</option>';
			}
			echo '</select></span>';
			echo '<script type="text/javascript"> $(function() {
				var oldval = $("#tztype option[value=0]").text();
				$("#tztype option[value=0]").text(oldval + ": "+jstz.determine().name());
				if ($("#tztype").val()==0 && $("#settimezone").val()!=jstz.determine().name()) {
					$("#tztype").val(1);
				}
				$("#tztype").on("change", function() {
					if ($(this).val()==0) {
						$("#tzset").hide();
						$("#settimezone").val(jstz.determine().name());
					} else {
						$("#tzset").show();
					}
					}).trigger("change");});</script>';
		}
		echo '</span><br class=form />';
	}
	echo '</fieldset>';

}

function storeUserPrefs() {
	global $CFG, $DBH, $userid, $tzname;

	//save user prefs.  Get existing
	$currentuserprefs = array();
	$stm = $DBH->prepare("SELECT item,id,value FROM imas_user_prefs WHERE userid=:id");
	$stm->execute(array(':id'=>$userid));
	while ($row = $stm->fetch(PDO::FETCH_NUM)) {
		$currentuserprefs[$row[0]] = array($row[1],$row[2]);
	}
	$prefdefaults = array(
		'mathdisp'=>9,
		'graphdisp'=>1,
		'drawentry'=>1,
		'useed'=>1,
		'useeqed'=>1,
		'usertheme'=>0,
		'livepreview'=>0);
	foreach($prefdefaults as $k=>$v) {
		if (!isset($_POST[$k])) { continue; }
		$pval = Sanitize::onlyString($_POST[$k]);
		$_SESSION['userprefs'][$k] = $pval;
		if (isset($CFG['UP'][$k])) {
			$prefdefaults[$k] = $CFG['UP'][$k];
		}
		if (strcmp($pval, (string)$prefdefaults[$k])==0) { //selected default
			if (isset($currentuserprefs[$k])) {
				$stm = $DBH->prepare("DELETE FROM imas_user_prefs WHERE id=:id");
				$stm->execute(array(':id'=>$currentuserprefs[$k][0]));
				if ($k=='usertheme') {
					unset($_SESSION['userprefs'][$k]);
					unset($_SESSION['coursetheme']);
				}
			}
		} else {
			if (isset($currentuserprefs[$k])) {
				if (strcmp((string)$currentuserprefs[$k][1], $pval)!=0) {
					//new value - update
					$stm = $DBH->prepare("UPDATE imas_user_prefs SET value=:value WHERE id=:id");
					$stm->execute(array(':value'=>$pval, ':id'=>$currentuserprefs[$k][0]));
				}
			} else { //no current value - create new pref entry
				$stm = $DBH->prepare("INSERT INTO imas_user_prefs (item,value,userid) VALUES (:item,:value,:userid)");
				$stm->execute(array(':item'=>$k, ':value'=>$pval, ':userid'=>$userid));
			}
		}
	}
	//use timezone from form - either browser reported or set val
	$tzname = '';
    if (isset($_POST['settimezone'])) {
        $tzname = Sanitize::stripHtmlTags($_POST['settimezone']);
        if ($tzname !== '' && @date_default_timezone_set($tzname)) {
            $_SESSION['tzname'] = $tzname;
        } else {
            $tzname = '';
        }
    }
	if (($_POST['tztype'] ?? 0) == 2 && $tzname !== '') { //using a permanant fixed timezone - record it
		$_SESSION['userprefs']['tzname'] = $tzname;
		if (isset($currentuserprefs['tzname'])) {
			$stm = $DBH->prepare("UPDATE imas_user_prefs SET value=:value WHERE id=:id");
			$stm->execute(array(':value'=>$tzname, ':id'=>$currentuserprefs['tzname'][0]));
		} else {
			$stm = $DBH->prepare("INSERT INTO imas_user_prefs (item,value,userid) VALUES ('tzname',:value,:userid)");
			$stm->execute(array(':value'=>$tzname, ':userid'=>$userid));
		}
	} else { //no permanant fixed timezone, delete tzname record if exists
		unset($_SESSION['userprefs']['tzname']);
		if (isset($currentuserprefs['tzname'])) {
			$stm = $DBH->prepare("DELETE FROM imas_user_prefs WHERE id=:id");
			$stm->execute(array(':id'=>$currentuserprefs['tzname'][0]));
		}
	}
	foreach(array('graphdisp','mathdisp','useed') as $key) {
		$_SESSION[$key] = $_SESSION['userprefs'][$key];
	}
}

// Selectable columns for qsearch.js results, per context.
// Bit values are shared with the COLDEFS in javascript/qsearch.js.
// The selection is stored in imas_user_prefs as an integer bitmask
// under item 'qscols_addq' or 'qscols_manageq'.
function getQsearchColDefs() {
	$cols = array(
		1 => _('Info and Features'),
		2 => _('Owner'),
		4 => _('Question Type'),
		8 => _('Times Used'),
		16 => _('Average Time for First Try'),
		32 => _('Last Modified Date'),
		64 => _('ID')
	);
	return array('addq' => $cols, 'manageq' => $cols);
}

function getQsearchColDefault($context) {
	return $context == 'manageq' ? (1|2|4|8|32|64) : (1|2|4|8|16);
}

function getQsearchColMask($context) {
	$key = 'qscols_'.$context;
	if (isset($_SESSION['userprefs'][$key]) && is_numeric($_SESSION['userprefs'][$key])) {
		return intval($_SESSION['userprefs'][$key]);
	}
	return getQsearchColDefault($context);
}

function showQsearchColsForm() {
	$defs = getQsearchColDefs();
	$titles = array(
		'addq' => _('Add/Remove Questions page'),
		'manageq' => _('Manage Questions page')
	);
	echo '<details id="userinfoqscols"><summary>'._('Question search results columns').'</summary>';
	echo '<p>'._('The selection checkbox, description, and actions columns are always shown.').'</p>';
	echo '<input type=hidden name="qscols_present" value="1"/>';
	foreach ($defs as $context => $cols) {
		$mask = getQsearchColMask($context);
		echo '<span class=form>'.$titles[$context].'</span><span class=formright>';
		foreach ($cols as $bit => $label) {
			$id = 'qscols_'.$context.'_'.$bit;
			echo '<label for="'.$id.'"><input type=checkbox id="'.$id.'" name="qscols_'.$context.'[]" value="'.$bit.'"';
			if ($mask & $bit) { echo ' checked'; }
			echo '/> '.$label.'</label><br/>';
		}
		echo '</span><br class=form />';
	}
	echo '</details>';
}

function storeQsearchColPrefs() {
	global $DBH, $userid;
	if (empty($_POST['qscols_present'])) { return; }
	$defs = getQsearchColDefs();
	foreach ($defs as $context => $cols) {
		$key = 'qscols_'.$context;
		$mask = 0;
		if (!empty($_POST[$key]) && is_array($_POST[$key])) {
			foreach ($_POST[$key] as $bit) {
				if (isset($cols[intval($bit)])) {
					$mask |= intval($bit);
				}
			}
		}
		$stm = $DBH->prepare("SELECT id FROM imas_user_prefs WHERE userid=:userid AND item=:item");
		$stm->execute(array(':userid'=>$userid, ':item'=>$key));
		$existing = $stm->fetchColumn(0);
		if ($mask == getQsearchColDefault($context)) {
			if ($existing !== false) {
				$stm = $DBH->prepare("DELETE FROM imas_user_prefs WHERE id=:id");
				$stm->execute(array(':id'=>$existing));
			}
			unset($_SESSION['userprefs'][$key]);
		} else {
			if ($existing !== false) {
				$stm = $DBH->prepare("UPDATE imas_user_prefs SET value=:value WHERE id=:id");
				$stm->execute(array(':value'=>$mask, ':id'=>$existing));
			} else {
				$stm = $DBH->prepare("INSERT INTO imas_user_prefs (item,value,userid) VALUES (:item,:value,:userid)");
				$stm->execute(array(':item'=>$key, ':value'=>$mask, ':userid'=>$userid));
			}
			$_SESSION['userprefs'][$key] = $mask;
		}
	}
}

function generateuserprefs($uid) {
	global $DBH, $CFG;

	$_SESSION['userprefs'] = array();
	$prefdefaults = array(
		'mathdisp'=>9,
		'graphdisp'=>1,
		'drawentry'=>1,
		'useed'=>1,
		'useeqed'=>1,
		'livepreview'=>0);

	if (strpos(basename($_SERVER['PHP_SELF']),'upgrade.php')===false) {
		$stm = $DBH->prepare("SELECT item,value FROM imas_user_prefs WHERE userid=:id");
		$stm->execute(array(':id'=>$uid));
		while ($row = $stm->fetch(PDO::FETCH_NUM)) {
			$_SESSION['userprefs'][$row[0]] = $row[1];
		}
		if (isset($_SESSION['userprefs']['tzname'])) {
			$_POST['tzname'] = $_SESSION['userprefs']['tzname'];
		}
		foreach($prefdefaults as $key=>$def) {
			if (isset($_SESSION['userprefs'][$key])) {
				//keep it
			} else if (isset($CFG['UP'][$key])) {
				$_SESSION['userprefs'][$key] = $CFG['UP'][$key];
			} else {
				$_SESSION['userprefs'][$key] = $prefdefaults[$key];
			}
		}
		// adjust old MJ mathdisp options
		if ($_SESSION['userprefs']['mathdisp'] == 1 || 
			$_SESSION['userprefs']['mathdisp'] == 3 || 
			$_SESSION['userprefs']['mathdisp'] == 7 || 
			$_SESSION['userprefs']['mathdisp'] == 8
		) {
			$_SESSION['userprefs']['mathdisp'] = 9;
		}
		foreach(array('graphdisp','mathdisp','useed') as $key) {
			if (isset($_SESSION['userprefs'][$key])) {
				$_SESSION[$key] = $_SESSION['userprefs'][$key];
			}
		}
	}
}

?>
