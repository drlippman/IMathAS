<?php
//IMathAS - User Details page
//(c) 2017 David Lippman

//TODO:  fix diag delete breadcrumbs

require_once "../init.php";

$overwriteBody = 0;
$body = "";

if (($myspecialrights&4)!=4 && $myrights < 100) {
 	$overwriteBody = 1;
	$body = "You don't have authority to view this page.";
  $from = '';
  $list = 'self';
}  else {
  $showparam = Sanitize::onlyString($_GET['show'] ?? '');
  if ($myrights<75 || ($showparam !== '' && $showparam[0]=='u')) {  //only show own
    if ($myrights<75) {
      $showuser = $userid;
      $from = 'ld';
    } else {
      $showuser = Sanitize::onlyInt(substr($showparam,1));
      $from = 'ldu'.$showuser;
    }
    $query = "SELECT d.id,d.name,d.public,d.cid,ic.name AS cname FROM imas_diags as d ";
    $query .= "JOIN imas_courses AS ic ON d.cid=ic.id ";
    $query .= "WHERE d.ownerid=:ownerid ORDER BY d.name";
    $stm = $DBH->prepare($query);
    $stm->execute(array(':ownerid'=>$showuser));
    $diags = $stm->fetchAll(PDO::FETCH_ASSOC);

    $stm = $DBH->prepare("SELECT LastName,FirstName,groupid FROM imas_users WHERE id=:userid");
    $stm->execute(array(':userid'=>$showuser));
    $userdata = $stm->fetch(PDO::FETCH_ASSOC);
    if ($userdata === false) {
      echo "Invalid user";
      exit;
    }
    $userdisplayname = $userdata['LastName'] . ', ' . $userdata['FirstName'];

    if ($myrights == 75 && $userdata['groupid'] !== $groupid) {
      echo "Invalid user";
      exit;
    }

    $list = 'self';
  } else if ($myrights<100 || ($showparam !== '' && $showparam[0]=='g')) {  //show group's
    if ($myrights==100) {
      $showgroup = Sanitize::onlyInt(substr($showparam,1));
    } else {
      $showgroup = $groupid;
    }
    $from = 'ldg'.$showgroup;

    $query = "SELECT d.id,d.name,d.public,d.cid,ic.name AS cname,u.FirstName,u.LastName,u.id AS uid FROM imas_diags as d ";
    $query .= "JOIN imas_courses AS ic ON d.cid=ic.id ";
    $query .= "JOIN imas_users AS u ON u.id=d.ownerid ";
    $query .= "WHERE u.groupid=:groupid ORDER BY d.name";
    $stm = $DBH->prepare($query);
    $stm->execute(array(':groupid'=>$showgroup));
    $diags = $stm->fetchAll(PDO::FETCH_ASSOC);

    $stm = $DBH->prepare("SELECT name FROM imas_groups WHERE id=:groupid");
    $stm->execute(array(':groupid'=>$showgroup));
    $groupname = $stm->fetchColumn(0);
    $list = 'group';
  } else {  //show all
    $query = "SELECT d.id,d.name,d.public,d.cid,ic.name AS cname,u.FirstName,u.LastName,u.id AS uid,g.name AS gname FROM imas_diags as d ";
    $query .= "JOIN imas_courses AS ic ON d.cid=ic.id ";
    $query .= "JOIN imas_users AS u ON u.id=d.ownerid ";
    $query .= "LEFT JOIN imas_groups AS g ON u.groupid=g.id ";
    $query .= "ORDER BY d.name";
    $stm = $DBH->query($query);
    $diags = $stm->fetchAll(PDO::FETCH_ASSOC);
    $list = 'all';
    $from = 'ld';
  }
}

if ($myrights<75) {
  $curBreadcrumb = $breadcrumbbase;
} else {
  $curBreadcrumb = $breadcrumbbase .' <a href="admin2.php">'._('Admin').'</a> &gt; ';
  if ($list=='self') {
    $curBreadcrumb .= '<a href="userdetails.php?id='.$showuser.'">'._('User Details').'</a> &gt; ';
  } else if ($list=='group' && $myrights==100) {
    $curBreadcrumb .= '<a href="admin2.php?groupdetails='.$showgroup.'">'._('Group Details').'</a> &gt; ';
  }
}
$curBreadcrumb .= _('Diagnostics');

/******* begin html output ********/
$placeinhead = "<script type=\"text/javascript\" src=\"$staticroot/javascript/tablesorter.js?v=120326\"></script>\n";
$placeinhead .= '<script type="text/javascript">
$(function() {
  var html = \'<span class="dropdown"><a role="button" tabindex=0 class="dropdown-toggle" data-toggle="dropdown" aria-haspopup="true" aria-expanded="false"><img src="'.$staticroot.'/img/gears.svg" alt="Options"/></a>\';
  html += \'<ul role="menu" class="dropdown-menu">\';
  $("tr td:first-child").css("clear","both").each(function (i,el) {
    var href = $(el).find("a").attr("href");
    var did = href.substr(href.indexOf("id=")+3);
    thishtml = html + \' <li><a href="diagsetup.php?from='.$from.'&id=\'+did+\'">'._('Modify').'</a></li>\';
    thishtml += \' <li><a href="forms.php?from=home&action=removediag&id=\'+did+\'">'._('Delete').'</a></li>\';
    thishtml += \' <li><a href="diagonetime.php?from='.$from.'&id=\'+did+\'">'._('One-time Passwords').'</a></li>\';
    thishtml += \'</ul></span> \';
    $(el).prepend(thishtml);

  });
  $(".dropdown-toggle").dropdown();
});
</script>';
require_once "../header.php";

if ($overwriteBody==1) {
  echo $body;
} else {
  echo '<div class=breadcrumb>',$curBreadcrumb, '</div>';
  echo '<div id="headerdiaglist" class="pagetitle"><h1>'._('Diagnostics');
  if ($list=='self') {
    echo ': <span class="pii-full-name">'.Sanitize::encodeStringForDisplay($userdisplayname) . '</span>';
  } else if ($list=='group') {
    echo ': '.Sanitize::encodeStringForDisplay($groupname);
  }
  echo '</h1></div>';
	echo '<div class="cpmid">';
	echo '<a href="diagsetup.php">'._('Add New Diagnostic').'</a>';
	echo '</div>';
  if (count($diags)==0) {
    echo '<p>'._('No Diagnostics to display').'</p>';
  } else {
    echo '<table class="gb" id="diaglist"><thead><tr>';
    echo '<th>'._('Name').'</th>';
    echo '<th>'._('Available').'</th>';
    echo '<th>'._('Public').'</th>';
    echo '<th>'._('Course').'</th>';
    if ($list=='group' || $list=='all') {
      echo '<th>'._('Owner').'</th>';
    }
    if ($list=='all') {
      echo '<th>'._('Group').'</th>';
    }
    echo '</tr></thead><tbody>';
    $alt = 0;
    foreach ($diags as $diag) {
      if ($alt==0) {echo "<tr class=even>"; $alt=1;} else {echo "<tr class=odd>"; $alt=0;}
      echo '<td><a href="../diag/index.php?id='.Sanitize::encodeUrlParam($diag['id']).'">';
      echo Sanitize::encodeStringForDisplay($diag['name']).'</a></td>';
      echo '<td>',(($diag['public']&1) ? _("Yes") : _("No")),'</td>';
      echo '<td>',(($diag['public']&2) ? _("Yes") : _("No")),'</td>';
      echo '<td><a href="../course/course.php?cid='.Sanitize::encodeUrlParam($diag['cid']).'">';
      echo Sanitize::encodeStringForDisplay($diag['cname']).'</a></td>';
      if ($list=='group' || $list=='all') {
        echo '<td><span class="pii-full-name">',Sanitize::encodeStringForDisplay($diag['LastName'].', '.$diag['FirstName']),'</span></td>';
      }
      if ($list=='all') {
      	if ($diag['gname']===null) {
      		$diag['gname'] = _('Default');
      	}
        echo '<td>',Sanitize::encodeStringForDisplay($diag['gname']),'</td>';
      }
    }
    echo '</tbody></table>';
    if ($list=='all') {
      echo '<script type="text/javascript">initSortTable("diaglist",Array("S","S","S","S","S","S"),true);</script>';
    } else if ($list=='group') {
      echo '<script type="text/javascript">initSortTable("diaglist",Array("S","S","S","S","S"),true);</script>';
    } else {
      echo '<script type="text/javascript">initSortTable("diaglist",Array("S","S","S","S"),true);</script>';
    }
  }
}
require_once "../footer.php";
