<?php
//IMathAS:  Mass change blocks of items on course page
//(c) 2014 David Lippman

/*** master php includes *******/
require_once "../init.php";
require_once "../includes/htmlutil.php";

/*** pre-html data manipulation, including function code *******/

//buildExistBlocksArray constructs $existblocks for use in generating
//the existing block select list on the html form
function buildExistBlocksArray($items,$parent) {
	global $existblocks;
	global $existblockids;
	global $existBlocksVals;
	global $existBlocksLabels;

	foreach ($items as $k=>$item) {
		if (is_array($item)) {
			$existblocks[$parent.'-'.($k+1)] = $item['name'];
			$existblockids[$parent.'-'.($k+1)] = $item['id'];
			if (count($item['items'])>0) {
				buildExistBlocksArray($item['items'],$parent.'-'.($k+1));
			}
		}
	}

	$i=0;
	foreach ($existblocks as $k=>$name) {
		$existBlocksVals[$i]=$k;
		$existBlocksLabels[$i]=$name;
		$i++;
	}
}

function updateBlocksArray(&$items,$tochg,$sets) {
	foreach ($items as $n=>$item) {
		if (is_array($item)) {
			if (in_array($item['id'], $tochg)) {
				foreach ($sets as $k=>$v) {
					if ($k == 'SH') {
                        for ($i=0;$i<3;$i++) {
                            if ($v[$i] !== null) {
                                $items[$n][$k][$i] = $v[$i];
                            }
                        }
                    } else if (is_array($v)) {
                        $items[$n][$k] = []; // reset first before adding
						foreach ($v as $kk=>$vv) {
							$items[$n][$k][$kk] = $vv;
						}
					} else {
						$items[$n][$k] = $v;
					}
				}
			}
			if (count($item['items'])>0) {
				updateBlocksArray($items[$n]['items'], $tochg, $sets);
			}
		}
	}
}


$overwriteBody = 0;
$body = "";

$cid = Sanitize::courseId($_GET['cid'] ?? 0);
$pagetitle = "Mass Change Block Settings";
$curBreadcrumb = "$breadcrumbbase <a href=\"course.php?cid=".$cid.'">'.Sanitize::encodeStringForDisplay($coursename ?? '')."</a> &gt; Mass Change Block Settings";

if (!(isset($teacherid))) { // loaded by a NON-teacher
	$overwriteBody=1;
	$body = "You need to log in as a teacher to access this page";
} else {
	$stm = $DBH->prepare("SELECT itemorder FROM imas_courses WHERE id=:id");
	$stm->execute(array(':id'=>$cid));
	$items = unserialize($stm->fetchColumn(0));
	if (!is_array($items)) {
		$items = array();
	}
	if (isset($_POST['checked']) && is_array($_POST['checked'])) { //form posted, update the blocks
		$checked = array();
		foreach ($_POST['checked'] as $id) {
			$id = intval($id);
			if ($id != 0) {
				$checked[] = $id;
			}
		}

		$sets = array();
		if (isset($_POST['chgavail'])) {
			$sets['avail'] = intval($_POST['avail']);
		}
		if (isset($_POST['chgshowhide']) || isset($_POST['chgavailbeh']) || isset($_POST['chggreyout'])) {
			$sets['SH'] = array(null,null,null);
		}
		if (isset($_POST['chgshowhide'])) {
			$sets['SH'][0] = $_POST['showhide'];
		}
		if (isset($_POST['chgavailbeh'])) {
			$sets['SH'][1] = $_POST['availbeh'];
		}
		if (isset($_POST['chggreyout'])) {
			$sets['SH'][2] = $_POST['contentbehavior'];
		}
		if (isset($_POST['chginnav'])) {
			$sets['innav'] = !empty($_POST['innav']) ? 1 : 0;
		}
		if (isset($_POST['chggrouplimit'])) {
			if (!empty($_POST['grouplimit']) && is_array($_POST['grouplimit'])) {
				$grouplimit = $_POST['grouplimit'];
			} else {
				$grouplimit = array();
			}
			$sets['grouplimit'] = $grouplimit;
		}
		if (isset($_POST['chgcolors'])) {
			if ($_POST['colors']=="def") {
				$colors = '';
			} else if ($_POST['colors']=="copy") {
				$blocktreecol = explode('-', Sanitize::onlyString($_POST['copycolors'] ?? ''));
				$sub2 = $items;
				$colors = '';
				for ($i=1;$i<count($blocktreecol);$i++) {
					$bidx = Sanitize::onlyInt($blocktreecol[$i]) - 1;
					if (!isset($sub2[$bidx]) || !is_array($sub2[$bidx]) || !isset($sub2[$bidx]['items']) || !is_array($sub2[$bidx]['items'])) { break; }
					$colors = $sub2[$bidx]['colors'] ?? '';
					$sub2 = $sub2[$bidx]['items']; //-1 to adjust for 1-indexing
				}
			} else {
				$colors = $_POST['titlebg'].','.$_POST['titletxt'].','.$_POST['bi'];
			}
			$sets['colors'] = $colors;
		}

		updateBlocksArray($items,$checked,$sets);
		$itemorder = serialize($items);
		$stm = $DBH->prepare("UPDATE imas_courses SET itemorder=:itemorder WHERE id=:id");
		$stm->execute(array(':itemorder'=>$itemorder, ':id'=>$cid));
		$btf = isset($_GET['btf']) ? '&folder=' . Sanitize::encodeUrlParam($_GET['btf']) : '';
		header('Location: ' . $GLOBALS['basesiteurl'] . "/course/course.php?cid=$cid$btf&r=" . Sanitize::randomQueryStringParam());

		exit;

	} else { //it is a teacher but the form has not been posted
		$existblocks = array();
		$existblockids = array();
		$existBlocksVals = array();
		$existBlocksLabels = array();
		buildExistBlocksArray($items,'0');

		$page_sectionlistval = [];//array("none");
		$page_sectionlistlabel = [];//array("No restriction");
		$stm = $DBH->prepare("SELECT DISTINCT section FROM imas_students WHERE courseid=:courseid ORDER BY section");
		$stm->execute(array(':courseid'=>$cid));
		while ($row = $stm->fetch(PDO::FETCH_NUM)) {
			if ($row[0] === null || trim($row[0]) === '') { continue; }
			$page_sectionlistval[] = 's-'.$row[0];
			$page_sectionlistlabel[] = 'Section '.$row[0];
		}

		$titlebg = "#DDDDFF";
		$titletxt = "#000000";
		$bi = "#EEEEFF";
		$usedef = 1;
		$fixedheight = 0;
		$grouplimit = array();
	}
}

//anything in the placeinhead variable is inserted in the html doc between the HEAD tags
$placeinhead = "<script type=\"text/javascript\">
function init() {
	var inp1 = document.getElementById(\"titlebg\");
	attachColorPicker(inp1);
	var inp2 = document.getElementById(\"titletxt\");
	attachColorPicker(inp2);
	var inp3 = document.getElementById(\"bi\");
	attachColorPicker(inp3);
	$('#titlebg,#titletxt,#bi').on('input', updateColors);
}
var imgBase = '$staticroot/javascript/cpimages';
$(document).ready(init);
$(function() {
	$('.chgbox').change(function() {
			$(this).parents('tr').toggleClass('odd');
	});
});
function updateColors(e) {
	var id = e.target.id;
	var haserr = false;
	if (!e.target.value.match(/#[A-Fa-f0-9]{6}/)) {
		e.target.setAttribute('aria-invalid', true);
		e.target.setAttribute('aria-describedby', e.target.id + 'err');
		document.getElementById(e.target.id + 'err').textContent = 'Invalid format';
		haserr = true;
	} else {
		if (id=='titlebg' || id=='titletxt') {
			if (!checkContrast(document.getElementById('titletxt').value, document.getElementById('titlebg').value)) {
				document.getElementById('titletxt').setAttribute('aria-invalid', true);
				document.getElementById('titletxt').setAttribute('aria-describedby', 'titlecolorerr');
				document.getElementById('titlebg').setAttribute('aria-invalid', true);
				document.getElementById('titlebg').setAttribute('aria-describedby', 'titlecolorerr');
				document.getElementById('titlecolorerr').textContent = 'Insufficient contrast';
				haserr = true;
			} else {
				document.getElementById('titlebg').removeAttribute('aria-describedby');
				document.getElementById('titletxt').removeAttribute('aria-describedby');
				document.getElementById('titletxt').setAttribute('aria-invalid', false);
				document.getElementById('titlebg').setAttribute('aria-invalid', false);
				document.getElementById('titlecolorerr').textContent = '';
			}
		}
	}
		
	if (!haserr) {
		e.target.setAttribute('aria-invalid', false);
		e.target.removeAttribute('aria-describedby');
		document.getElementById(e.target.id + 'err').textContent = '';
	}
	if (id=='titlebg') {
		document.getElementById('ex1').style.backgroundColor = e.target.value;
	}
	if (id=='titletxt') {
		document.getElementById('ex1').style.color = e.target.value;
	}
	if (id=='bi') {
		document.getElementById('ex2').style.backgroundColor = e.target.value;
	}
	document.getElementById('colorcustom').checked = true;
}
</script>";
$placeinhead .= "<style type=\"text/css\">img {	behavior:	 url(\"$imasroot/javascript/pngbehavior.htc\");} table td {border-bottom: 1px solid #ccf;}</style>";
$placeinhead .= '<style type="text/css">
@media screen and (max-width: 600px) {
	table.gb, table.gb > tbody, table.gb > tbody > tr, table.gb > tbody > tr > td {
		display: block;
		width: 100%;
		border-bottom: 0;
	}
	table.gb > thead {
		display: none;
	}
	table.gb > tbody > tr {
		border: 1px solid #ccc;
		margin-bottom: 12px;
	}
	table.gb > tbody > tr > td:first-child::before {
		content: "Change? ";
		font-weight: bold;
	}
	table.gb td.r {
		text-align: left;
	}
	table[role=presentation], table[role=presentation] tr, table[role=presentation] td {
		display: block;
	}
	.multiselect-dropdown {
		max-width: 400px;
		width: auto !important;
	}
}
</style>';
$placeinhead .= "<script type=\"text/javascript\" src=\"$staticroot/javascript/colorpicker.js?v=121426\"></script>";
$placeinhead .= "<script type=\"text/javascript\" src=\"$staticroot/javascript/contrastcheck.js\"></script>";
$placeinhead .= "<script type=\"text/javascript\" src=\"$staticroot/javascript/DatePicker.js\"></script>";
$placeinhead .= "<script type=\"text/javascript\" src=\"$staticroot/javascript/multiselect-dropdown.js\"></script>";

/******* begin html output ********/
require_once "../header.php";

if ($overwriteBody==1) {
	echo $body;
} else {
?>

<div class=breadcrumb>
	<?php echo $curBreadcrumb; ?>
</div>
<form id="qform" method="post" action="chgblocks.php?cid=<?php echo $cid;?>">
<h2><?php echo _('Blocks to Change');?></h2>
Check: <button type="button" class="linkbutton" onclick="return chkAllNone('qform','checked[]',true)"><?php echo _('All');?></button>
<button type="button" class="linkbutton" onclick="return chkAllNone('qform','checked[]',false)"><?php echo _('None');?></button>
<ul class="nomark">
<?php
foreach ($existblocks as $pos=>$name) {
	echo '<li><label><input type="checkbox" name="checked[]" value="' . Sanitize::encodeStringForDisplay($existblockids[$pos]) . '"/>';
	$n = substr_count($pos,"-")-1;
	for ($i=0;$i<$n;$i++) {
		echo '&nbsp;&nbsp;';
	}
	echo Sanitize::encodeStringForDisplay($name) . '</label></li>';
}
?>
</ul>
<p>With selected, make changes below
<fieldset>
<legend>Block Options</legend>
<table class="gb" id="opttable">
<caption class="sr-only">Settings</caption>
<thead>
<tr><th>Change?</th><th>Option</th><th>Setting</th></tr>
</thead>
<tbody>
	<tr>
		<td><input type="checkbox" name="chgavail" class="chgbox" aria-labelledby="lavail"/></td>
		<td class="r" id="lavail">Show:</td>
		<td role=radiogroup aria-labelledby="lavail">
			<label><input type=radio name="avail" value="0"/>Hide</label><br/>
			<label><input type=radio name="avail" value="1"/>Show by Dates</label><br/>
			<label><input type=radio name="avail" value="2" checked="checked"/>Show Always</label>
		</td>
	</tr>
	<tr>
		<td><input type="checkbox" name="chgavailbeh" class="chgbox" aria-labelledby="lavailbeh"/></td>
		<td class="r" id="lavailbeh">When available:</td>
		<td>
			<select name="availbeh" aria-labelledby="lavailbeh">
			<option value="O" selected="selected">Show Expanded</option>
			<option value="C">Show Collapsed</option>
			<option value="F">Show as Folder</option>
			<option value="T">Show as TreeReader</option>
			</select>
		</td>
	</tr>
	<tr>
		<td><input type="checkbox" name="chgshowhide" class="chgbox" aria-labelledby="lshowhide"/></td>
		<td class="r" id="lshowhide">When not available:</td>
		<td>
			<select name="showhide" aria-labelledby="lshowhide">
			<option value="H" selected="selected">Hide from Students</option>
			<option value="S">Show Collapsed/as folder</option>
			</select>
		</td>
	</tr>

	<tr>
		<td><input type="checkbox" name="chggreyout" class="chgbox" aria-labelledby="lgreyout"/></td>
		<td class="r" id="lgreyout">For assignments within this block,<br/>when they are not available:</td>
		<td>
		<?php
			writeHtmlSelect('contentbehavior',array(0,1,2,3),array(
				_('Hide'),
				_('Show greyed out before start date, hide after end date'),
				_('Hide before start date, show greyed out after end date'),
				_('Show greyed out before and after'),
			), 0,null,null,'aria-labelledby="lgreyout"');
		?>
		</td>
	</tr>
	<tr>
		<td><input type="checkbox" name="chggrouplimit" class="chgbox" aria-labelledby="lgrouplimit"/></td>
		<td class="r" id="lgrouplimit">Restrict access to students in section:</td>
		<td>
			<?php writeHtmlSelect('grouplimit[]',$page_sectionlistval,$page_sectionlistlabel,0,null,null,'aria-labelledby="lgrouplimit" multiple'); ?>
		</td>
	</tr>
    <tr>
		<td><input type="checkbox" name="chginnav" class="chgbox" aria-labelledby="linnav"/></td>
		<td class="r" id="linnav">Quick Links:</td>
		<td>
			<label><input type=checkbox name=innav value=1 /> List block in student left navigation</label>
		</td>
	</tr>
	<tr>
		<td><input type="checkbox" name="chgcolors" class="chgbox" aria-labelledby="lchgcolors"/></td>
		<td class="r" id="lchgcolors">Block colors:</td>
		<td>
			<label><input type=radio name="colors" value="def" checked="checked"/>Use defaults</label><br/>
			<label><input type=radio name="colors" value="copy"/>Copy colors from block</label>:

			<?php
			writeHtmlSelect("copycolors",$existBlocksVals,$existBlocksLabels,null,null,null,'aria-label="block to copy colors from"');
			?>

			<br />&nbsp;<br/>
			<label><input type=radio name="colors" id="colorcustom" value="custom"/>Use custom:
			<table style="display: inline; border-collapse: collapse; margin-left: 15px;" role="presentation">
				<tr>
					<td id="ex1" style="border: 1px solid #000;background-color:#DDDDFF;color:#000000;">Sample Title Cell</td>
				</tr>
				<tr>
					<td id="ex2" style="border: 1px solid #000;background-color:#EEEEFF">&nbsp;sample content cell</td>
				</tr>
			</table>
			<br/>
			<table style=" margin-left: 30px;" role="presentation">
				<tr>
					<td><label for="titlebg">Title Background:</label> </td>
					<td><input type=text id="titlebg" name="titlebg" value="#DDDDFF" />
					<span id=titlebgerr class=noticetext></span>
					</td>
				</tr>
				<tr>
					<td><label for="titletxt">Title Text:</label> </td>
					<td><input type=text id="titletxt" name="titletxt" value="#000000" />
					<span id=titletxterr class=noticetext></span> <span id=titlecolorerr class=noticetext></span>
					</td>
				</tr>
				<tr>
					<td><label for="bi">Items Background:</label> </td>
					<td><input type=text id="bi" name="bi" value="#EEEEFF" />
					<span id=bierr class=noticetext></span>
					</td>
				</tr>
			</table>

		</td>
	</tr>
</tbody>
</table>
<div class=submit><input type=submit class="primary" value="<?php echo _('Apply Changes')?>"></div>
</form>
<?php
}
echo '<script>MultiselectDropdown({style: {width: "400px"}, placeholder: "'._('No restriction').'"});</script>';

require_once "../footer.php";
?>
