<?php 
// Add/remove Teachers
// IMathAS (c) 2018 David Lippman

require_once "../init.php";
require_once "../includes/TeacherAuditLog.php";

if ($myrights<40) {
	echo "Not authorized to view this page";
	exit;
}
$cid = Sanitize::onlyInt($_GET['id'] ?? 0);

if ($cid==0) {
	echoSimplePage(_('Invalid course ID'), _('Error'));
	exit;
}

$stm = $DBH->prepare("SELECT ic.name,ic.ownerid,iu.groupid FROM imas_courses AS ic JOIN imas_users AS iu ON ic.ownerid=iu.id WHERE ic.id=?");
$stm->execute(array($cid));
$crow = $stm->fetch(PDO::FETCH_NUM);
if ($crow === false) {
	echoSimplePage(_('Invalid course ID'), _('Error'));
	exit;
}
list($coursename, $courseownerid, $coursegroupid) = $crow;

if (!($myrights==100 || ($myrights>=75 && $coursegroupid==$groupid) || $courseownerid==$userid)) {
	echo "Not authorized to to change teachers on this course.";
	exit;
}

//utility function
function getTeachers($cid) {
	global $DBH;
	
	$query = "SELECT iu.id,iu.LastName,iu.FirstName,ig.name FROM imas_users AS iu LEFT JOIN imas_groups AS ig ON iu.groupid=ig.id ";
	$query .= "JOIN imas_teachers AS it ON it.userid=iu.id WHERE it.courseid=? ORDER BY LastName, FirstName";
	$stm = $DBH->prepare($query);
	$stm->execute(array($cid));
	$out = array();
	while ($row = $stm->fetch(PDO::FETCH_ASSOC)) {
		if ($row['name']==null) {
			$row['name'] = _('Default');
		}
		$userdisplayname = $row['LastName'].', '.$row['FirstName'].' ('.$row['name'].')';
		$out[] = array("id"=>Sanitize::onlyInt($row['id']), "name"=>Sanitize::encodeStringForDisplay($userdisplayname));
	}
	return $out;
}

//returns the subset of $uids that are students in the course
function getCurrentStudents($cid, $uids) {
	global $DBH;
	$uids = array_map('intval', $uids);
	if (count($uids) == 0) {
		return array();
	}
	$ph = Sanitize::generateQueryPlaceholders($uids);
	$stm = $DBH->prepare("SELECT userid FROM imas_students WHERE courseid=? AND userid IN ($ph)");
	$stm->execute(array_merge([$cid], $uids));
	return $stm->fetchAll(PDO::FETCH_COLUMN, 0);
}

//process AJAX post-backs
if (isset($_POST['remove']) && is_array($_POST['remove'])) {
	$toremove = array_values(array_diff(array_map('intval', $_POST['remove']), array($courseownerid)));
	if (count($toremove) > 0) {
		$ph = Sanitize::generateQueryPlaceholders($toremove);
		$stm = $DBH->prepare("DELETE FROM imas_teachers WHERE userid IN ($ph) AND courseid=?");
		$stm->execute(array_merge($toremove, [$cid]));

		TeacherAuditLog::addTracking(
			$cid,
			"Course Settings Change",
			null,
			[
				'action' => 'Remove Teachers',
				'removed' => $toremove
			]
		);
	}
	
	echo json_encode(getTeachers($cid), JSON_HEX_TAG);
	exit;
} else if (isset($_POST['add']) && is_array($_POST['add'])) {
	$stm = $DBH->prepare("SELECT userid FROM imas_teachers WHERE courseid=?");
	$stm->execute(array($cid));
	$existing = $stm->fetchAll(PDO::FETCH_COLUMN, 0);
	$toadd = array_diff(array_map('intval', $_POST['add']), $existing);
	if (count($toadd) > 0) {
		// unenroll any who are currently students
		$currentstus = getCurrentStudents($cid, $toadd);
		if (count($currentstus) > 0) {
			require_once "../includes/unenroll.php";
			unenrollstu($cid, $currentstus);
		}
		// remove any tutor records
		$ph = Sanitize::generateQueryPlaceholders($toadd);
		$stm = $DBH->prepare("SELECT userid FROM imas_tutors WHERE courseid=? AND userid IN ($ph)");
		$stm->execute(array_merge([$cid], array_values($toadd)));
		$tutorsremoved = array_map('intval', $stm->fetchAll(PDO::FETCH_COLUMN, 0));
		if (count($tutorsremoved) > 0) {
			$stm = $DBH->prepare("DELETE FROM imas_tutors WHERE courseid=? AND userid IN ($ph)");
			$stm->execute(array_merge([$cid], array_values($toadd)));
			TeacherAuditLog::addTracking(
				$cid,
				"Roster Action",
				null,
				array(
					'action' => 'Remove Tutors',
					'ids' => $tutorsremoved
				)
			);
		}
	}
	$exarr = array();
	foreach ($toadd as $uid) {
		$exarr[] = $uid;
		$exarr[] = $cid;
	}
	if (count($exarr) > 0) {
		$ph = Sanitize::generateQueryPlaceholdersGrouped($exarr,2);
		$stm = $DBH->prepare("INSERT INTO imas_teachers (userid,courseid) VALUES $ph");
		$stm->execute($exarr);

		TeacherAuditLog::addTracking(
		$cid,
		"Course Settings Change",
		null,
		[
			'action' => 'Add Teachers',
			'added' => $toadd
		]
	);
	}
	
	echo json_encode(getTeachers($cid), JSON_HEX_TAG);
	exit;
} else if (isset($_POST['loadgroup'])) {
	$stm = $DBH->prepare("SELECT userid FROM imas_teachers WHERE courseid=?");
	$stm->execute(array($cid));
	$existing = $stm->fetchAll(PDO::FETCH_COLUMN, 0);
	
	$ph = Sanitize::generateQueryPlaceholders($existing);
	$stm = $DBH->prepare("SELECT id,LastName,FirstName,rights FROM imas_users WHERE id NOT IN ($ph) AND groupid=? AND rights>19 ORDER BY LastName,FirstName");
	$existing[] = $coursegroupid;
	$stm->execute($existing);
	$rows = array();
	while ($row = $stm->fetch(PDO::FETCH_ASSOC)) {
		if ($row['rights']==76 || $row['rights']==77) {continue;}
		$rows[] = $row;
	}
	$currentstus = getCurrentStudents($cid, array_column($rows, 'id'));
	$out = array();
	foreach ($rows as $row) {
		$out[] = array("id"=>$row['id'], "name"=>$row['LastName'].', '.$row['FirstName'],
			"isstudent"=>in_array($row['id'], $currentstus));
	}
	echo json_encode($out, JSON_HEX_TAG);
	exit;
} else if (isset($_POST['search'])) {
	$stm = $DBH->prepare("SELECT userid FROM imas_teachers WHERE courseid=?");
	$stm->execute(array($cid));
	$existing = $stm->fetchAll(PDO::FETCH_COLUMN, 0);
	
	require_once "../includes/userutils.php";
	$possible_teachers = searchForUser(Sanitize::stripHtmlTags($_POST['search']), true, true);
	$rows = array();
	foreach ($possible_teachers as $row) {
		if (in_array($row['id'], $existing)) { continue; }
		$rows[] = $row;
	}
	$currentstus = getCurrentStudents($cid, array_column($rows, 'id'));
	$out = array();
	foreach ($rows as $row) {
		$out[] = array("id"=>$row['id'], "name"=>$row['LastName'].', '.$row['FirstName'].' ('.$row['name'].')',
			"isstudent"=>in_array($row['id'], $currentstus));
	}
	echo json_encode($out, JSON_HEX_TAG);
	exit;
}

$from = 'admin2';
$rawfrom = Sanitize::onlyString($_GET['from'] ?? '');
if ($rawfrom !== '') {
	if ($rawfrom=='home') {
		$from = 'home';
		$backloc = '../index.php';
	} else if ($rawfrom=='admin2') {
		$from = 'admin2';
		$backloc = 'admin2.php';
	} else if (substr($rawfrom,0,2)=='ud') {
		$userdetailsuid = Sanitize::onlyInt(substr($rawfrom,2));
		$from = 'ud'.$userdetailsuid;
		$backloc = 'userdetails.php?id='.Sanitize::encodeUrlParam($userdetailsuid);
	} else if (substr($rawfrom,0,2)=='gd') {
		$groupdetailsgid = Sanitize::onlyInt(substr($rawfrom,2));
		$from = 'gd'.$groupdetailsgid;
		$backloc = 'admin2.php?groupdetails='.Sanitize::encodeUrlParam($groupdetailsgid);
	}
}

if (!empty($CFG['GEN']['uselocaljs'])) {
	$placeinhead = '<script type="text/javascript" src="'.$staticroot.'/javascript/vue3-4-31.min.js"></script>';
} else {
    $placeinhead = '<script src="https://cdnjs.cloudflare.com/ajax/libs/vue/3.4.31/vue.global.prod.min.js" integrity="sha512-Dg9zup8nHc50WBBvFpkEyU0H8QRVZTkiJa/U1a5Pdwf9XdbJj+hZjshorMtLKIg642bh/kb0+EvznGUwq9lQqQ==" crossorigin="anonymous" referrerpolicy="no-referrer"></script>';
}
$placeinhead .= '<style type="text/css">
 [v-cloak] { display: none;}
 .fade-enter-active {
  transition: all 0.2s ease-out;
}
.fade-leave-active {
  transition: all 0.1s ease-out;
}

.fade-enter, .fade-leave-to {
  opacity: 0;
}
.fade-leave-active {
	position: absolute;
	z-index: 0;
}
.fade-move {
	transition: transform .2s;
}
</style>';

$pagetitle = _('Add/Remove Teachers');

require_once "../header.php";

echo "<div class=breadcrumb>$breadcrumbbase ";
if ($from == 'admin') {
	echo "<a href=\"admin2.php\">Admin</a> &gt; ";
} else if ($from == 'admin2') {
	echo '<a href="admin2.php">'._('Admin').'</a> &gt; ';
} else if (substr($rawfrom,0,2)=='ud') {
	echo '<a href="admin2.php">'._('Admin').'</a> &gt; <a href="'.$backloc.'">'._('User Details').'</a> &gt; ';
} else if (substr($rawfrom,0,2)=='gd') {
	echo '<a href="admin2.php">'._('Admin').'</a> &gt; <a href="'.$backloc.'">'._('Group Details').'</a> &gt; ';
}
echo "$pagetitle</div>\n";
echo '<div class="pagetitle"><h1>'.$pagetitle.' - '.Sanitize::encodeStringForDisplay($coursename).'</h1></div>';
?>

<div id="app" v-cloak>
<div id="currentteachers">
	<h2>Current Teachers</h2>
	<p>With selected: <button @click="removeTeachers()">Remove as teacher</button>
	   <span v-if="processingRemove" class="noticetext">Saving Changes... <img alt="" src="<?php echo $staticroot;?>/img/updating.gif"></span>
	</p>
	<transition-group name="fade" tag="ul" class="nomark">
		<li v-for="teacher in existingTeachers" :key="teacher.id">
            <label><input type=checkbox :value="teacher.id" :disabled="teacher.id==courseOwner"> <span class="pii-full-name">{{teacher.name}}</span></label>
		</li>
	</transition-group>
</div>
<div id="potentialteachers">
	<h2>Potential Teachers</h2>
	<p><button @click="loadGroup()">List my group members</button>
		or <label>lookup a teacher: <input v-model="toLookup" size=30></label>
		<button @click="searchTeacher()" :disabled="toLookup.length==0">Search</button>
		<span v-if="processingSearch" class="noticetext">Looking up teachers... <img alt="" src="<?php echo $staticroot;?>/img/updating.gif"></span>
		<span v-if="processingAdd" class="noticetext">Adding teachers... <img alt="" src="<?php echo $staticroot;?>/img/updating.gif"></span>
	</p>
	<p v-if="searchResults !== null && searchResults.length==0">No teachers found</p>
	<p v-if="searchResults !== null && searchResults.length>0">
		<button @click="addTeachers()">Add selected</button>
	</p>
	<transition-group name="fade" tag="ul" class="nomark" v-if="searchResults !== null && searchResults.length>0">
		<li v-for="teacher in searchResults" :key="teacher.id">
            <label><input type=checkbox :value="teacher.id"> <span class="pii-full-name">{{teacher.name}}</span><em v-if="teacher.isstudent"> (currently a student)</em></label>
		</li>
	</transition-group>
	<p v-if="anyStu" class="small">Note: If you add someone currently a student in this course as a teacher, they will be unenrolled as a student and any scores will be discarded.</p>
</div>
<div class="sr-only" id="statusbar" aria-live="polite" aria-atomic="true">{{statusmessage}}</div>
</div>
<script type="text/javascript">
const { createApp } = Vue;
createApp({
	data: function() {
        return {
            processingRemove: false,
            processingSearch: false,
            processingAdd: false,
            existingTeachers: <?php echo json_encode(getTeachers($cid));?>,
            courseOwner: <?php echo Sanitize::onlyInt($courseownerid);?>,
            toLookup: "",
            searchResults: null,
            lastSearchType: '',
			statusmessage: ''
        };
	},
	computed: {
		anyStu: function () {
			if (this.searchResults?.length) {
				for (var i=0; i<this.searchResults.length; i++) {
					if (this.searchResults[i].isstudent) {
						return true;
					}
				}
			}
			return false;
		}
	},
	methods: {
		removeTeachers: function() {
			var toremove = $("#currentteachers input:checked").map(function(){ return $(this).val();}).get();
			if (toremove.length>0 && confirm("Are you SURE you want to remove these teachers?")) {
				var self = this;
				this.processingRemove = true;
				this.statusmessage = 'Removing teachers';
				$.ajax({
					dataType: "json",
					type: "POST",
					url: window.location.href,
					data: {remove: toremove},
				}).done(function(msg) {
					self.existingTeachers = msg;
					self.statusmessage = 'Done';
				}).always(function() {
					self.processingRemove = false;
					$("#currentteachers input:checked").prop("checked", false);
					if (self.lastSearchType=='group') {
						self.loadGroup();
					} else if (self.lastSearchType=='search') {
						self.searchTeacher();
					}
				});
				//todo: add error handling
			}
		}, 
		addTeachers: function() {
			var toadd = $("#potentialteachers input:checked").map(function(){ return $(this).val();}).get();
			if (toadd.length>0) {
				var self = this;
				this.processingAdd = true;
				this.statusmessage = 'Adding teachers';
				$.ajax({
					dataType: "json",
					type: "POST",
					url: window.location.href,
					data: {add: toadd},
				}).done(function(msg) {
					self.statusmessage = 'Done';
					self.existingTeachers = msg;
					var i = self.searchResults.length;
					while (i--) {
						if (toadd.indexOf(self.searchResults[i].id)!==-1) {
							self.searchResults.splice(i, 1);
						}
					}
				}).always(function() {
					self.processingAdd = false;
					$("#potentialteachers input:checked").prop("checked", false);
				});
				//todo: add error handling
			}
		},
		loadGroup: function() {
			this.processingSearch = true;
			this.statusmessage = 'Loading teachers';
			this.lastSearchType = 'group';
			var self = this;
			$.ajax({
				dataType: "json",
				type: "POST",
				url: window.location.href,
				data: {loadgroup: 1},
			}).done(function(msg) {
				self.statusmessage = 'Done';
				self.searchResults = msg;
			}).always(function() {
				self.processingSearch = false;
			});
			//todo: add error handling
		},
		searchTeacher: function() {
			if (this.toLookup != '') {
				this.processingSearch = true;
				this.statusmessage = 'Searching';
				this.lastSearchType = 'search';
				var self = this;
				$.ajax({
					dataType: "json",
					type: "POST",
					url: window.location.href,
					data: {search: this.toLookup},
				}).done(function(msg) {
					self.statusmessage = 'Done';
					self.searchResults = msg;
				}).always(function() {
					self.processingSearch = false;
				});
				//todo: add error handling
			}
		}
	}
}).mount('#app');
</script>
<?php
require_once "../footer.php";
