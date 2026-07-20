<?php
// IMathAS: gradeallq2 question intro - interquestion text + the top-level
// rubric box for the current question. Required from gradeallq2.php, whether
// rendering unsandboxed or sandboxed (self-redirected to
// $CFG['sandbox-domain'] - see that file's $gradeallq2Sandboxed). Assumes
// the including scope has defined $curqloc, $interquestion_text, $qid.
if (!isset($qid)) { exit; }

// convert curqloc to 0-indexed question location in original itemorder
// doesn't take into account only showing for 1st of group with n>1, but oh well
$curqlocpieces = explode('-', $curqloc);
$qlocref = $curqlocpieces[0] - 1;

// look up and display interquestion text for this question, if set
foreach ($interquestion_text as $data) {
	if ($qlocref >= $data['displayBefore'] && $qlocref <= $data['displayUntil']) {
		echo '<div class="introtext">' . $data['text'] . '</div>';
	}
}

$query = "SELECT imas_rubrics.id,imas_rubrics.rubrictype,imas_rubrics.rubric FROM imas_rubrics JOIN imas_questions ";
$query .= "ON imas_rubrics.id=imas_questions.rubric WHERE imas_questions.id=:id";
$stm = $DBH->prepare($query);
$stm->execute(array(':id'=>$qid));
if ($stm->rowCount()>0) {
	echo printrubrics(array($stm->fetch(PDO::FETCH_NUM)));
}
