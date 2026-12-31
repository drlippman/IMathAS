<?php 

require_once '../init.php';

if ($myrights < 20) {
    echo 'You do not have access to this page';
    exit;
}

if (isset($_GET['aid']) && isset($teacherid)) {
    $searchcontext = '';
    $aid = intval($_GET['aid']);
} else if (isset($_GET['did']) && isset($teacherid)) {
    $searchcontext = 'd';
    $aid = intval($_GET['did']);
} else {
    $searchcontext = 'c';
    $aid = Sanitize::courseId($_GET['cid'] ?? 0);
}


if (isset($_POST['libs']) && is_string($_POST['libs']) && $_POST['libs'] !== '') {
    $libs = explode(',', $_POST['libs']);
} else {
    $libs = [];
}
$searchtype = $_POST['searchtype'] ?? 'libs';
$searchstr = $_POST['search'] ?? '';
if (!isset($_GET['getassess'])) {
    $_SESSION['searchtype'.$searchcontext.$aid] = $searchtype;
    $_SESSION['searchin'.$searchcontext.$aid] = $libs;
    $_SESSION['lastsearch'.$searchcontext.$aid] = $searchstr;
    if ($searchtype == 'libs') {
        $_SESSION['lastsearchlibs'.$searchcontext.$aid] = implode(',', $libs);
    } else {
        unset($_SESSION['lastsearchlibs'.$searchcontext.$aid]);
    }
}

header('Content-Type: application/json; charset=utf-8');

if (isset($_GET['getassess']) && !empty($cid) && $cid !== 'admin') {
    // get assessment list 
    $stm = $DBH->prepare("SELECT itemorder FROM imas_courses WHERE id=:id");
    $stm->execute(array(':id'=>$cid));
    $items = unserialize($stm->fetchColumn(0));

    $itemassoc = array();
    $query = "SELECT ii.id AS itemid,ia.id,ia.name,ia.summary FROM imas_items AS ii JOIN imas_assessments AS ia ";
    $query .= "ON ii.typeid=ia.id AND ii.itemtype='Assessment' WHERE ii.courseid=:courseid AND ia.id<>:aid";
    $stm = $DBH->prepare($query);
    $stm->execute(array(':courseid'=>$cid, ':aid'=>($searchcontext=='c'?0:$aid)));
    while ($row = $stm->fetch(PDO::FETCH_ASSOC)) {
        $itemassoc[$row['itemid']] = $row;
    }

    $i=0;
    $page_assessmentList = array();
    function addtoassessmentlist($items) {
        global $page_assessmentList, $itemassoc, $i;
        foreach ($items as $item) {
            if (is_array($item)) {
                addtoassessmentlist($item['items']);
            } else if (isset($itemassoc[$item])) {
                $page_assessmentList[$i]['id'] = $itemassoc[$item]['id'];
                $page_assessmentList[$i]['name'] = $itemassoc[$item]['name'];
                $itemassoc[$item]['summary'] = strip_tags($itemassoc[$item]['summary']);
                if (strlen($itemassoc[$item]['summary'])>100) {
                    $itemassoc[$item]['summary'] = substr($itemassoc[$item]['summary'],0,97).'...';
                }
                $page_assessmentList[$i]['summary'] = $itemassoc[$item]['summary'];
                $i++;
            }
        }
    }
    addtoassessmentlist($items);
    echo json_encode($page_assessmentList);
    exit;
}

require_once '../includes/questionsearch.php';

$search = parseSearchString($searchstr);
$offset = intval($_POST['offset'] ?? 0);

$options = [];
if (!empty($search['unused']) && $searchcontext!='c') {
    // populate existing if unused is set
    $query = 'SELECT iqs.id FROM imas_questionset AS iqs
        JOIN imas_questions AS iq ON iq.questionsetid=iqs.id
        JOIN imas_assessments AS ia ON iq.assessmentid=ia.id
        WHERE iq.assessmentid=? AND ia.courseid=?';
    $stm = $DBH->prepare($query);
    $stm->execute(array($aid, $cid));
    $options['existing'] = $stm->fetchAll(PDO::FETCH_COLUMN, 0);
}
// only fetch lastmod/timesused if the user's column preferences include them
require_once '../includes/userprefs.php';
$qscolmask = getQsearchColMask($searchcontext=='c' ? 'manageq' : 'addq');
if ($qscolmask & 32) {
    $options['includelastmod'] = 1;
}
$options['includetimesused'] = ($qscolmask & 8) ? 1 : 0;

if ($searchcontext === '' && $searchtype == 'assess' && intval($_GET['aver'] ?? 0) > 1) {
    $options['includetext'] = 1;
}

if (($_GET['cid'] ?? '') === 'admin') {
    if ($myrights == 100) {
        $options['isadmin'] = true;
    } else if ($myrights > 74) {
        $options['isgroupadmin'] = $groupid;
    }
}
$res = searchQuestions($search, $userid, $searchtype, $libs, $options, $offset);

echo json_encode($res, JSON_INVALID_UTF8_IGNORE);

