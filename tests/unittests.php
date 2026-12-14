<?php
//Unit tests for specific functions
//(c) 2018 IMathAS

require_once "../init.php";

if ($myrights<100) {
	echo "Unauthorized";
	exit;
}


//each test is [string to look at, requiretimes, expected result]
$reqtimestests = [
	['3x^2+4x', 'x,=2,3,>0', 1],
	['3x+30x^2+4', '3,=2', 1],
	['3x+30x^2+4', '#3,=1', 1],
	['3 x', '3x,=1', 1], // ignore spaces except between numbers by default
	['3 5', '35,=1', 0], // don't treat these as equal
	['3 x', 'ignore_spaces,0,3x,=1', 0], // don't ignore the spaces
	['3 5', 'ignore_spaces,1,35,=1', 1], // ignore all spaces here
];

//each test is [string to test, answerformat, expected result]
$ansformattests = [
                ['4/6',  'fraction', true],
                ['4/6', 'reducedfraction', false]
];

//makexxpretty: each test is [input string, expected output]
$xxtests = [
    ['3+0+4','3+4'],
    ['3-0-4','3-4'],
    ['4x+x^0','4x+1'],
    ['x^0','1'],
    ['5(x+3)^0','5'],
    ['4+h_0-2','4+h_0-2'],
    ['3+0x-2+0(x-3)^2-4-(x+4)0-1','3-2-4-1'],
    ['3x=0','3x = 0'],
    ['3x=0x','3x = 0'],
    ['3x=-0','3x = 0'],
    ['0=3x','0 = 3x'],
    ['0x=3x','0 = 3x'],
    ['-0=3x','0 = 3x'],
    ['3x=', '3x ='],
    ['0^3+1x-1x+1/x+1x/y','x-x+1/x+x/y'],
    ['x^0y+x^0*y','y+y'],
    ['3x^1+x/1+x/12','3x+x+x/12'],
    ['(x+3)/1+x^1','(x+3)+x'],
    ['3+0<1x<0x+5','3 < x < 5'],
    ['x+1 leq 3', 'x+1 leq 3'],
	['2(x)(x+3)', '2(x)(x+3)'],
	['1-(x)', '1-(x)'],
	['1-(x+3)', '1-(x+3)'],
	['2^(x)', '2^(x)'],
	['(2,3)+(4,5)', '(2 , 3)+(4 , 5)'],
	['m^1p^2', 'm p^2'],
	['3 4 a b', '3 4a b']
];

require_once "../assessment/interpret5.php";
require_once "../assessment/macros.php";
require_once "../assess2/questions/answerboxhelpers.php";


echo '<h2>requiretime tests</h2>';
foreach ($reqtimestests as $test) {
	echo "Testing ".Sanitize::encodeStringForDisplay($test[0]);
	echo " against ".Sanitize::encodeStringForDisplay($test[1]);
	echo ": ";
	if (checkreqtimes($test[0], $test[1])==$test[2]) {
		echo '<span style="color:green">Pass</span>';
	} else {
		echo '<span style="color:red">Fail</span>';
	}
	echo '<br/>';
}

echo '<h2>answerformat tests</h2>';
foreach ($ansformattests as $test) {
	echo "Testing ".Sanitize::encodeStringForDisplay($test[0]);
	echo " with ".Sanitize::encodeStringForDisplay($test[1]);
	echo ": ";
	if (checkanswerformat($test[0], $test[1])==$test[2]) {
		echo '<span style="color:green">Pass</span>';
	} else {
		echo '<span style="color:red">Fail</span>';
	}
	echo '<br/>';
}

echo '<h2>makexxpretty tests</h2>';
foreach ($xxtests as $test) {
    $res = trim(makexxpretty($test[0]));
	echo "Testing ".Sanitize::encodeStringForDisplay($test[0]);
	echo ": ".Sanitize::encodeStringForDisplay($res)." vs ".Sanitize::encodeStringForDisplay($test[1]);
	echo ": ";
	if ($res==$test[1]) {
		echo '<span style="color:green">Pass</span>';
	} else {
		echo '<span style="color:red">Fail</span>';
	}
	echo '<br/>';
}



echo '<h2>section dates overlay tests</h2>';
require_once "../includes/sectiondates.php";
$secbase = ['id'=>5, 'startdate'=>1000, 'enddate'=>2000, 'LPcutoff'=>3000, 'date_by_lti'=>0];
// each test is [description, row, section map, expected fields (subset of result)]
$sectests = [
	['no section row: unchanged', $secbase, ['A'=>[]], ['startdate'=>1000, 'enddate'=>2000, 'LPcutoff'=>3000]],
	['NULL fields inherit', $secbase, ['A'=>[5=>['startdate'=>null, 'enddate'=>2500, 'LPcutoff'=>null]]], ['startdate'=>1000, 'enddate'=>2500, 'LPcutoff'=>3000]],
	['0 start is a real value (always)', $secbase, ['A'=>[5=>['startdate'=>0, 'enddate'=>null, 'LPcutoff'=>null]]], ['startdate'=>0, 'enddate'=>2000]],
	['2000000000 end is a real value (no due date)', $secbase, ['A'=>[5=>['startdate'=>null, 'enddate'=>2000000000, 'LPcutoff'=>null]]], ['enddate'=>2000000000]],
	['LPcutoff before new end is dropped', $secbase, ['A'=>[5=>['startdate'=>null, 'enddate'=>4000, 'LPcutoff'=>null]]], ['enddate'=>4000, 'LPcutoff'=>0]],
	['date_by_lti ignores section dates', array_merge($secbase, ['date_by_lti'=>1]), ['A'=>[5=>['startdate'=>null, 'enddate'=>2500, 'LPcutoff'=>null]]], ['enddate'=>2000]],
	['other assessment ids are not affected', $secbase, ['A'=>[6=>['startdate'=>null, 'enddate'=>2500, 'LPcutoff'=>null]]], ['enddate'=>2000]],
];
foreach ($sectests as $test) {
	$res = applySectionAssess($test[1], $test[2]);
	$ok = true;
	foreach ($test[3] as $k=>$v) {
		if ($res[$k] != $v) { $ok = false; }
	}
	echo "Testing ".Sanitize::encodeStringForDisplay($test[0]).": ";
	echo $ok ? '<span style="color:green">Pass</span>' : '<span style="color:red">Fail</span>';
	echo '<br/>';
}
// original dates are kept as default_*
$res = applySectionAssess($secbase, ['A'=>[5=>['startdate'=>null, 'enddate'=>2500, 'LPcutoff'=>null]]]);
echo "Testing default_enddate is kept: ".(($res['default_enddate'] == 2000) ? '<span style="color:green">Pass</span>' : '<span style="color:red">Fail</span>').'<br/>';
// forum overlay
$forumrow = ['id'=>9, 'startdate'=>1000, 'enddate'=>2000, 'postby'=>1500, 'replyby'=>1800];
$res = applySectionForum($forumrow, ['F'=>[9=>['startdate'=>null, 'enddate'=>null, 'postby'=>0, 'replyby'=>2500]]]);
echo "Testing forum overlay (postby 0 kept): ".(($res['postby'] === 0 && $res['replyby'] == 2500 && $res['enddate'] == 2000) ? '<span style="color:green">Pass</span>' : '<span style="color:red">Fail</span>').'<br/>';
// forum shown always: section start/end ignored, postby/replyby still apply
$res = applySectionForum($forumrow + ['avail'=>2], ['F'=>[9=>['startdate'=>5000, 'enddate'=>6000, 'postby'=>null, 'replyby'=>2500]]]);
echo "Testing forum avail=2 ignores section start/end: ".(($res['startdate'] == 1000 && $res['enddate'] == 2000 && $res['replyby'] == 2500) ? '<span style="color:green">Pass</span>' : '<span style="color:red">Fail</span>').'<br/>';
// course-wide helper
$csd = CourseSectionDates::fromData(
	['North'=>['A'=>[5=>['startdate'=>null, 'enddate'=>2600, 'LPcutoff'=>null], 7=>['startdate'=>null, 'enddate'=>2600, 'LPcutoff'=>null]],
		'F'=>[9=>['startdate'=>null, 'enddate'=>null, 'postby'=>null, 'replyby'=>2500]]]],
	[101=>' north ', 102=>'South'],
	[7=>true]
);
$adates = ['startdate'=>1000, 'enddate'=>2000, 'LPcutoff'=>3000];
$sectests2 = [
	['section name matching is trimmed and case-insensitive', $csd->assessDates(5, ' NORTH ', $adates)['enddate'] == 2600],
	['per-user lookup uses the student\'s section', $csd->assessDatesForUser(5, 101, $adates)['enddate'] == 2600],
	['student in another section gets defaults', $csd->assessDatesForUser(5, 102, $adates)['enddate'] == 2000],
	['unknown student gets defaults', $csd->assessDatesForUser(5, 999, $adates)['enddate'] == 2000],
	['LTI-dated assessment ignores section dates', $csd->assessDates(7, 'North', $adates)['enddate'] == 2000],
	['LPcutoff before section end is dropped', $csd->assessDates(5, 'North', ['startdate'=>1000, 'enddate'=>2000, 'LPcutoff'=>2300])['LPcutoff'] == 0],
	['forum dates by section', $csd->forumDates(9, 'north', $forumrow)['replyby'] == 2500],
	['rowsFor matches case-insensitively', count($csd->rowsFor('NORTH', 'A')) == 2 && count($csd->rowsFor('South', 'A')) == 0],
	['empty helper', CourseSectionDates::fromData([])->isEmpty() && !$csd->isEmpty()],
];
foreach ($sectests2 as $test) {
	echo "Testing ".Sanitize::encodeStringForDisplay($test[0]).": ";
	echo $test[1] ? '<span style="color:green">Pass</span>' : '<span style="color:red">Fail</span>';
	echo '<br/>';
}
