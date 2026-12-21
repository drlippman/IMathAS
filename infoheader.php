<?php
//echo "<center><h1><font color=red>MathAS will not be available Sunday October 8, 2017 from 5am-7am.</font></h1></center>";
$host = $_SERVER['HTTP_HOST'];
if($host == "moer-web1-dev.westus3.cloudapp.azure.com") {
 echo "<center><h1><font color=red>DEVELOPMENT SERVER. TESTING ONLY.</font></h1></center>";
 } 

if($host == "moer-dev.maricopa.edu") {
 echo "<center><h1><font color=red>DEVELOPMENT SERVER. TESTING ONLY.</font></h1></center>";
 }
//echo "<center><font color=red>If you previously used your MEID to login, the username has been changed. Please click <a href=";
//echo $GLOBALS['basesiteurl'];
//echo "/forms.php?action=lookupusername>here</a> to find your username.</font></center>";
//echo "<center><font color=red>Passwords have been reset as of December 15, 2017 @ 5pm (MST). Please <a href=";
//echo $GLOBALS['basesiteurl'];
//echo "/forms.php?action=resetpw>set</a> your password if you have not already.</font></center>";
?>
<div id="logo">
<img src="<?php echo $GLOBALS['basesiteurl'] ?>/banner-moer.png" alt="MOER Banner Image" height="150" width="250"/>
</div>