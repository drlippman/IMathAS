<?php
/*
Types:
inlinetext	In inline text summary		imas_inlinetext.id
linkedsum	In linked text summary		imas_linkedtext.id
linkedlink	Linked text main link		imas_linkedtext.id
linkedintext	In Linked text test		imas_linkedtext.id
linkedviacal	Linked text via Calendar	imas_linkedtext.id
extref		Button click in question	imas_questions.id
assessintro	Link in assessment intro	imas_assessments.id
assess		Link to assessment		imas_assessments.id
assesssum	Link in assessment summary	imas_assessments.id
wiki		Link to wiki			imas_wikis.id
wikiintext	Link in wiki text		imas_wikis.id
forumpost	new forum post			imas_forum_posts.id/imas_forum_threads.id,  info has imas_forums.id
forumreply	new forum reply			imas_forum_posts.id,  info has imas_forums.id ; imas_forum_threads.id
forummod	modify form post/reply		imas_forum_posts.id,  info has imas_forums.id ; imas_forum_threads.id
*/

$init_skip_csrfp = true;
require_once "../init.php";
require_once "../includes/ContentTrack.php";
if (isset($studentid) && !$inInstrStuView) {
	$now = time();
	if (isset($_POST['unloadinglinked'])) {
		$typeid = Sanitize::onlyInt($_POST['unloadinglinked']);
		$stm = $DBH->prepare("SELECT id FROM imas_content_track WHERE courseid=:courseid AND userid=:userid AND type='linkedlink' AND typeid=:typeid ORDER BY viewtime DESC LIMIT 1");
		$stm->execute(array(':courseid'=>$cid, ':userid'=>$userid, ':typeid'=>$typeid));
		$row = $stm->fetch(PDO::FETCH_NUM);
		if ($row !== false) {
			$stm = $DBH->prepare("UPDATE imas_content_track SET info=CONCAT(info,:info) WHERE id=:id");
			$stm->execute(array(':info'=>"::$now", ':id'=>$row[0]));
		}
	}
	if (isset($_POST['type'])) {
		ContentTrack::add($userid, $cid, Sanitize::simpleString($_POST['type']), Sanitize::onlyInt($_POST['typeid'] ?? 0), Sanitize::onlyString($_POST['info'] ?? ''), $now);
	}
}

?>
