<?php
$host = $_SERVER['HTTP_HOST'];
if ($host == "moer.maricopa.edu") {
//echo "<center><font color=red><br>Uploading is temporarily disabled</font></center>";
	//echo "<center><font color=black><br>Moer will be undergoing maintenance October 2, 2024 @ 12:01 AM </font></center>";
 }
if ($host == "moer-web-1.westus3.cloudapp.azure.com" or $host == "moer-web-2.westus3.cloudapp.azure.com" or $host == "moer-web-3.westus3.cloudapp.azure.com" ) {
 echo "<center><font color=red><br>Click <a href=https://moer.maricopa.edu>here</a> to go back to regular MOER site when finished</font></center>";
 }

if ($coursetheme=='otbsreader.css') {
    $nologo = true;
}
if (!isset($flexwidth) && ($coursetheme=='otbs_fw.css' || $coursetheme=='otbs.css' || $coursetheme=='embed_fw.css' || $coursetheme=='embedsans_fw.css' || $coursetheme=='otbs17_fw.css' || $coursetheme=='otbs17.css')) {
    $smallheaderlogo = '<img src="'.$imasroot.'/img/collapse.gif"/>';
?>
<div id="headercontent" role="navigation" aria-label="System Navigation">
<div id="headerrightlinks">
<?php
$usernameinheader = true;
if (isset($userid)) {
    if ($myrights > 5) {
        echo "&nbsp;<br/><a href=\"#\" onclick=\"GB_show('Account Settings','$imasroot/forms.php?action=chguserinfo&greybox=true',800,'auto')\" title=\"Account Settings\"><span id=\"myname\">$userfullname</span> <img style=\"vertical-align:top\" src=\"$imasroot/img/gears.png\" alt=\"\"/></a><br/>";
    } else {
        echo '&nbsp;<br/><span id="myname">'.$userfullname.'</span><br/>';
    }
}
?>
</div>
<div id="headerbarlogo"><a href="<?php echo $imasroot;?>/index.php"><img src="<?php echo $imasroot;?>/banner-moer.png" alt="Moer" height="50" /></a>
<span id="headermidlinks">
<?php
if (isset($userid)) {
    echo "<a href=\"$imasroot/index.php\">Home</a> | ";
    echo '<a href="#" onclick="jQuery(\'#homemenu\').css(\'left\',jQuery(this).offset().left+\'px\');mopen(\'homemenu\',0)" onmouseout="mclosetime()">My Classes <img src="'.$imasroot.'/img/smdownarrow.png" style="vertical-align:middle" alt=""/></a> | ';

    if (isset($teacherid)) {
        echo "<a href=\"$imasroot/help.php?section=coursemanagement\">Help</a> ";
    } else {
        echo "<a href=\"$imasroot/help.php?section=usingimas\">Help</a> ";
    }
    echo "| <a href=\"$imasroot/actions.php?action=logout\">Log Out</a>";
    echo '</span>';
    echo '<div id="homemenu" class="ddmenu" onmouseover="mcancelclosetime()" onmouseout="mclosetime()"></div>';
} else {
    echo '</span>';
}
echo '</div>'; //headerbarlogo
?>
<div id="headermenu">
  <a href="#" tabindex=0 id="topnavmenu" aria-expanded="false" aria-controls="headermobilemenulist">
      <img src="<?php echo $imasroot;?>/img/menu.png" alt="Options" class="mida"/>
  </a>
</div>
<?php
echo '</div>'; //headercontent
?>
<div class="headermobilemenu">
    <ul id="headermobilemenulist" role="menu" aria-labelledby="topnavmenu" aria-hidden="true">
      <?php
        if ($myrights > 5) {
        //echo "<li><a href=\"#\" onclick=\"GB_show('Account Settings','$imasroot/forms.php?action=chguserinfo&greybox=true',800,'auto')\" title=\"Account Settings\">Account Settings</a></li>";
    }
    /*
    echo '<li><a href="'.$imasroot.'/index.php">Home</a></li>';
    if (isset($teacherid)) {
        echo "<li><a href=\"$imasroot/help.php?section=coursemanagement\">Help</a></li>";
    } else {
        echo "<li><a href=\"$imasroot/help.php?section=usingimas\">Help</a></li>";
    }
    */
    if ($myrights>0) {
        //echo "<li><a href=\"$imasroot/actions.php?action=logout\">Log Out</a></li>";
    }
      ?>
  </ul>
</div>
<?php
$nologo = true;
$haslogout = true;
} else if (isset($CFG['GEN']['hidedefindexmenu'])) {
    unset($CFG['GEN']['hidedefindexmenu']);
}
?>

