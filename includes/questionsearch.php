<?php

// Question search utilities

/**
 * parses a search string to pull out special
 * @param  string $str The search string
 * @return array      a parsed array with these possible keys:
 *    id:       an question ID number to search for
 *    author:   an author name
 *    type:     question type
 *    regex:    regex to use in the search
 *    terms:    array of keywords
 **/
function parseSearchString($str)
{
    $out = array();
    preg_match_all('/(author|type|uid|id|regex|used|avgtime|mine|intext|unused|notext|private|public|res|order|lastmod|created|avgscore|isrand|isbroken|wronglib)(:|=)("[^"]+?"|\w+)/', $str, $matches, PREG_SET_ORDER);
    if (count($matches) > 0) {
        foreach ($matches as $match) {
            $out[$match[1]] = str_replace('"', '', $match[3]);
        }
        $str = preg_replace('/(author|type|uid|id|regex|used|avgtime|mine|intext|unused|notext|private|public|res|order|lastmod|created|avgscore|isrand|isbroken|wronglib)(:|=)("[^"]+?"|\w+)/', '', $str);
    }

    $out['terms'] = preg_split('/\s+|(?<=[a-zA-Z]{3})-(?=[a-zA-Z])|(?<=[a-zA-Z])-(?=[a-zA-Z]{3})/', trim($str));
    foreach ($out['terms'] as $k => $v) {
        if ($v=='') { 
            unset($out['terms'][$k]);
        }
        if ($v == 'isbroken') {
            $out['isbroken'] = 1;
            unset($out['terms'][$k]);
        }
        if (ctype_digit($v) && !isset($out['id']) && count($out['terms']) == 1) {
            $out['id'] = $v;
            break;
        }
    }
    // if searching id, don't need terms
    if (isset($out['id'])) {
        unset($out['terms']);
    }
    return $out;
}

/**
 * Search the question library
 * @param  array $search an array with one or more of these possible keys:
 *    id:       an question ID number to search for
 *    author:   an author name
 *    type:     question type
 *    regex:    regex to use in the search
 *    avgtime:  Average time: min,max
 *    mine:     1 to limit to mine only
 *    unused:   1 to exclude existing
 *    private:  0 to exclude private questions
 *    public:   0 to exclude public questions
 *    isrand:   1 to exclude non-rand
 *    isbroken: 1 to limit to broken questions
 *    wronglib: 1 to limit to questions marked as in wrong library
 *    intext:   1 to search in qtext/control instead of description (only allowed on mine=1)
 *    res:      resources
 *    lastmod:  lastmod date range: "lower,upper"
 *    created:  created date range: "lower,upper"
 *    terms:    array of keywords
 * @param int  $userid   userid of searcher
 * @param string $searchtype  'all' to search all libs, 'libs' to search libs, 'assess' to search assessments
 * @param array $libs an array of libraries or assessments to search
 * @param array $options, with these possible keys:
 *    existing:  array   question IDs to not include in results if unused is set
 *    hidereplaceby: boolean  true to hide questions with replaceby set (def: false)
 *    skipfederated: boolean  true to skip questions in federated libraries (def: false)
 *    getowner: boolean true to include owners name (def: false)
 *    isadmin: boolean  user is search as admin (def false)
 *    isgroupadmin: int  user is searching as group admin (pass group id)
 *    includelastmod: boolean true to include lastmod date (def: false)
 *    includetimesused: boolean false to skip imas_questions count query (def: true)
 * @param int  offset  offset when doing paginated results
 * @param int  max   maximum number of rows to return
 * @return array|string search results array or error message
 */
function searchQuestions($search, $userid, $searchtype, $libs = array(), $options = array(), $offset = 0, $max = 200)
{
    global $DBH, $groupid, $cid;

    if (!empty($GLOBALS['CFG']['GEN']['use_qsearch_table']) && $searchtype != 'assess') {
        return searchQuestionsNarrow($search, $userid, $searchtype, $libs, $options, $offset, $max);
    }

    $searchand = [];
    $searchvals = [];
    $origterms = $search['terms'] ?? [];
    $stopwords = ['about','are','com','for','from','how','that','the','this','was','what','when','where','who','will','with','und','www'];

    if ($searchtype != 'all' && !is_array($libs)) {
        $libs = explode(',', $libs);
    }

    if (!empty($search['type'])) {
        $types = array_map('trim', explode(',', $search['type']));
        $typesearch = [];
        foreach ($types as $type) {
            $typesearch[] = 'iq.qtype=?';
            $searchvals[] = $type;
        }
        $searchand[] = '(' . implode(' OR ', $typesearch) . ')';
    }
    if (!empty($search['author'])) {
        if (ctype_digit($search['author'])) {
            $searchand[] = 'iq.ownerid=?';
            $searchvals[] = $search['author'];
        } else {
            $names = preg_split('/([,\s]+)/', trim($search['author']), -1, PREG_SPLIT_DELIM_CAPTURE);
            if (count($names) == 1) {
                $searchand[] = 'iq.author LIKE ?';
                $searchvals[] = $names[0] . ',' . '%';
            } else if (trim($names[1]) == ',') {
                $searchand[] = 'iq.author LIKE ?';
                $searchvals[] = $names[0] . ',' . $names[2] . '%';
            } else {
                $searchand[] = '(iq.author LIKE ? OR iq.author LIKE ?)';
                $searchvals[] = $names[0] . ',' . $names[2] . '%';
                $searchvals[] = $names[2] . ',' . $names[0] . '%';
            }
            $authorbool = [];
            if (isset($names[0]) && strlen($names[0])>2 && !in_array(strtolower($names[0]), $stopwords)) {
                $authorbool[] = '+'.$names[0];
            }
            if (isset($names[2]) && strlen($names[2])>2 && !in_array(strtolower($names[2]), $stopwords)) {
                $authorbool[] = '+'.$names[2];
            }
            if (count($authorbool)>0) {
                $searchand[] = 'MATCH(iq.author) AGAINST(? IN BOOLEAN MODE)';
                $searchvals[] = implode(' ', $authorbool);
            }
        }
    }
    $searchintext = false;
    if (!empty($search['intext']) && 
        (!empty($search['mine']) || 
            (!empty($search['author']) && ctype_digit($search['author']))
        )
    ) {
        $searchintext = true;
    }
    if (!empty($search['regex'])) {
        if ($searchintext) {
            $searchand[] = '(iq.control REGEXP ? OR iq.qtext REGEXP ?)';
            $searchvals[] = $search['regex'];
            $searchvals[] = $search['regex'];
        } else {
            $searchand[] = 'iq.description REGEXP ?';
            $searchvals[] = $search['regex'];
        }
    }
    if (!empty($search['terms'])) {
        $wholewords = array();
        $haspos = false;
        foreach ($search['terms'] as $k => $v) {
            if ($v[0] != '!' && ctype_alnum($v) && strlen($v) > 2 && !in_array(strtolower($v), $stopwords)) {
                $haspos = true;
                break;
            }
        }
        if ($haspos && !$searchintext) {
            // rolled back: didn't seem to help, maybe made it worse
            //&& ($searchtype == 'all' || ($searchtype == 'libs' && count($libs)>5))
            foreach ($search['terms'] as $k => $v) {
                $sgn = '+';
                if ($v[0] == '!') {
                    $sgn = '-';
                    $v = substr($v, 1);
                }
                if (ctype_alnum($v) && strlen($v) > 2 && !in_array(strtolower($v), $stopwords)) {
                    $wholewords[] = $sgn . $v . '*';
                    unset($search['terms'][$k]);
                }
            }
            if (count($wholewords) > 0) {
                $searchand[] = 'MATCH(iq.description) AGAINST(? IN BOOLEAN MODE)';
                $searchvals[] = implode(' ', $wholewords);
            }
        }
        if (count($search['terms']) > 0) {
            foreach ($search['terms'] as $k => $v) {
                if ($v[0] == '!') {
                    $v = substr($v, 1);
                    if ($searchintext) {
                        $searchand[] = '(iq.qtext NOT LIKE ? AND iq.control NOT LIKE ?)';
                    } else {
                        $searchand[] = 'iq.description NOT LIKE ?';
                    }
                } else {
                    if ($searchintext) {
                        $searchand[] = '(iq.qtext LIKE ? OR iq.control LIKE ?)';
                    } else {
                        $searchand[] = 'iq.description LIKE ?';
                    }
                }
                $searchvals[] = '%' . str_replace('%', '\\%', $v) . '%';
                if ($searchintext) {
                    $searchvals[] = '%' . str_replace('%', '\\%', $v) . '%';
                }
            }
        }
    }

    if (!empty($search['avgtime'])) {
        $avgtimeparts = explode(',', $search['avgtime']);
        if (!empty($avgtimeparts[0])) {
            $searchand[] = 'iq.meantime > ?';
            $searchvals[] = $avgtimeparts[0];
        }
        if (!empty($avgtimeparts[1])) {
            $searchand[] = 'iq.meantime < ?';
            $searchvals[] = $avgtimeparts[1];
        }
        $searchand[] = 'iq.meantimen > 3';
    }
    if (!empty($search['avgscore'])) {
        $avgscoreparts = explode(',', $search['avgscore']);
        if (!empty($avgscoreparts[0])) {
            $searchand[] = 'iq.meanscore > ?';
            $searchvals[] = $avgscoreparts[0];
        }
        if (!empty($avgscoreparts[1])) {
            $searchand[] = 'iq.meanscore < ?';
            $searchvals[] = $avgscoreparts[1];
        }
        $searchand[] = 'iq.meanscoren > 3';
    }
    if (!empty($search['lastmod'])) {
        $lastmodparts = explode(',', $search['lastmod']);
        if (!empty($lastmodparts[0])) {
            $searchand[] = 'iq.lastmoddate > ?';
            $searchvals[] = strtotime($lastmodparts[0]);
        }
        if (!empty($lastmodparts[1])) {
            $searchand[] = 'iq.lastmoddate < ?';
            $searchvals[] = strtotime($lastmodparts[1]);
        }
    }
    if (!empty($search['uid'])) {
        $searchand[] = 'iq.uniqueid = ?';
        $searchvals[] = str_replace(['UID','uid'],'', $search['uid']);
    }
    if (!empty($search['created'])) {
        $createdparts = explode(',', $search['created']);
        if (!empty($createdparts[0])) {
            $searchand[] = 'iq.uniqueid > ?';
            $searchvals[] = strtotime($createdparts[0]) . '000000';
        }
        if (!empty($createdparts[1])) {
            $searchand[] = 'iq.uniqueid < ?';
            $searchvals[] = strtotime($createdparts[1]) . '999999';
        }
    }
    if (!empty($search['mine'])) {
        $searchand[] = 'iq.ownerid=?';
        $searchvals[] = $userid;
    }
    if (!empty($search['res'])) {
        $helps = explode(',', $search['res']);
        if (in_array('help', $helps)) {
            $searchand[] = 'LENGTH(iq.extref)>0';
        }
        if (in_array('cap', $helps)) {
            $searchand[] = "iq.extref LIKE '%!!1%'";
        }
        if (in_array('soln', $helps)) {
            $searchand[] = '(LENGTH(iq.solution) > 0 AND (iq.solutionopts&5)=5)';
        }
        if (in_array('WE', $helps)) {
            $searchand[] = '(LENGTH(iq.solution) > 0 AND (iq.solutionopts&2)=2)';
        }
    }
    if (isset($search['isrand'])) {
        $searchand[] = 'iq.isrand=' . ($search['isrand'] == '0' ? 0 : 1);
    }
    if (isset($search['isbroken'])) {
        $searchand[] = 'iq.broken=' . ($search['isbroken'] == '0' ? 0 : 1);
    }
    if (isset($search['wronglib'])) {
        $searchand[] = 'ili.junkflag=' . ($search['wronglib'] == '0' ? 0 : 1);
    }
    $searchquery = '';
    if (count($searchand) > 0) {
        $searchquery = '(' . implode(' AND ', $searchand) . ')';
    }
    // do this last, since this will be an OR with other stuff
    // TODO: extend to allow searching for multiple IDs
    $basicidsearch = false;
    if (isset($search['id'])) {
        $ids = explode(',', $search['id']);
        $idors = [];
        foreach ($ids as $id) {
            $idors[] = 'iq.id=?';
            $searchvals[] = $id;
        }
        $idsearch = implode(' OR ', $idors);
        if ($searchquery === '') {
            $searchquery = '(' . $idsearch . ')';
            $basicidsearch = true;
        } else {
            $searchquery = '(' . $searchquery . ' OR ' . $idsearch . ')';
        }
    }

    $libquery = '';
    $lib2query = '';
    $assessquery = '';
    $libnames = [];
    $libshortnames = [];
    $dolibbreadcrumbs = false;
    $libsIncludesUnassigned = false;
    $numNumberedLibs = 0;
    if ($searchtype == 'libs' && count($libs) > 0) {
        $llist = implode(',', array_map('intval', $libs));
        $sortorder = [];
        if ($GLOBALS['CFG']['MySQL_ver'] ?? 0 >= 8) {
            $dolibbreadcrumbs = true;
            $query = "WITH RECURSIVE ancestors AS (
            SELECT id, name, parent, 0 AS depth, id AS root_libid
            FROM imas_libraries
            WHERE id IN ($llist)

            UNION ALL

            -- Recursive case: walk up to parent
            SELECT l.id, l.name, l.parent, a.depth + 1, a.root_libid
            FROM imas_libraries l
            INNER JOIN ancestors a ON l.id = a.parent
            WHERE a.parent != 0
            ),
            breadcrumbs AS (
            SELECT root_libid AS libid,
                    GROUP_CONCAT(name ORDER BY depth DESC SEPARATOR ' > ') AS breadcrumb
            FROM ancestors
            GROUP BY root_libid
            )
            SELECT il.name, il.id, il.sortorder, b.breadcrumb
            FROM imas_libraries AS il 
            JOIN breadcrumbs b ON il.id = b.libid ";
        } else {
            $query = "SELECT il.name,il.id,il.sortorder FROM imas_libraries AS il ";
        }
        if (!empty($options['isgroupadmin'])) {
            $query .= "JOIN imas_users ON imas_users.id=il.ownerid ";
        }
        $query .= "WHERE il.id IN ($llist) ";
        $libqarr = [];
        if (!empty($options['isadmin'])) {
            // no additional conditions needed
        } else if (!empty($options['isgroupadmin'])) {
            $query .= "AND (imas_users.groupid=? OR il.userights>2 OR il.groupid=?)";
            $libqarr = [$groupid,$groupid];
        } else {
            $query .= "AND ((il.ownerid=? OR il.userights>2) OR (il.userights>0 AND il.groupid=?))";
            $libqarr = [$userid, $groupid];
        }
        $stm = $DBH->prepare($query);
        $stm->execute($libqarr);
        while ($row = $stm->fetch(PDO::FETCH_ASSOC)) {
            $libnames[$row['id']] = Sanitize::encodeStringForDisplay($row['breadcrumb'] ?? $row['name']);
            $sortorder[$row['name']] = $row['sortorder'];
            if ($dolibbreadcrumbs) {
                $libshortnames[$row['id']] = Sanitize::encodeStringForDisplay($row['name']);
            }
        }
        $numNumberedLibs = count($libnames);
        $llist = implode(',', array_map('intval', array_keys($libnames)));
        if (in_array(0, $libs)) {
            $libnames[0] = _('Unassigned');
            $libsIncludesUnassigned = true;
            if ($dolibbreadcrumbs) {
                $libshortnames[0] = _('Unassigned');
            }
        }
        if ($llist != '') {
            $libquery = "ili.libid IN ($llist) AND ";
            $lib2query = "ili2.libid IN ($llist) AND ";
        } else if (!$libsIncludesUnassigned) {
            return 'No accessible libraries selected';
        }
    } else if ($searchtype == 'libs') {
        return 'No accessible libraries selected';
    } else if ($searchtype == 'assess' && count($libs) == 0) {
        return 'No assessments selected';
    } else if ($searchtype == 'assess') {
        $includetext = !empty($options['includetext']) && empty($search['notext']);
        if ($includetext) {
            $qonlykeys = ['id', 'author', 'type', 'regex', 'uid', 'avgtime', 'avgscore', 'lastmod', 'created', 'mine', 'res', 'isrand', 'isbroken', 'wronglib', 'private', 'public', 'intext'];
            foreach ($qonlykeys as $qk) {
                if (isset($search[$qk]) && $search[$qk] !== '') {
                    $includetext = false;
                    break;
                }
            }
        }
        $llist = implode(',', array_map('intval', $libs));
        $stm = $DBH->prepare("SELECT id,name,itemorder,intro FROM imas_assessments WHERE id IN ($llist) AND (courseid=? OR courseid IN (SELECT courseid FROM imas_teachers WHERE userid=?))");
        $stm->execute([$cid, $userid]);
        $aidnames = [];
        $qidmap = [];
        $assesstextitems = [];
        $aidhasqs = [];
        $makeTextRow = function ($srcAid, $segIdx, $seq, $seg) use ($origterms) {
            $rawtext = isset($seg['text']) && is_string($seg['text']) ? $seg['text'] : '';
            $rawtitle = isset($seg['pagetitle']) && is_string($seg['pagetitle']) ? $seg['pagetitle'] : '';
            $plainSearch = trim(preg_replace('/\s+/', ' ', html_entity_decode(strip_tags($rawtitle . ' ' . $rawtext), ENT_QUOTES | ENT_HTML5, 'UTF-8')));
            foreach ($origterms as $v) {
                if ($v === '') { continue; }
                if ($v[0] === '!') {
                    $needle = substr($v, 1);
                    if ($needle !== '' && stripos($plainSearch, $needle) !== false) {
                        return null;
                    }
                } else {
                    if (stripos($plainSearch, $v) === false) {
                        return null;
                    }
                }
            }
            $snippet = trim(preg_replace('/\s+/', ' ', html_entity_decode(strip_tags($rawtext), ENT_QUOTES | ENT_HTML5, 'UTF-8')));
            if (mb_strlen($snippet) > 45) {
                $snippet = mb_substr($snippet, 0, 42) . '...';
            }
            return [
                'id' => 'text:' . $srcAid . ':' . $segIdx,
                'rowtype' => 'text',
                'aid' => $srcAid,
                'textidx' => $segIdx,
                'grp' => $srcAid,
                'qn' => $seq,
                'text' => Sanitize::outgoingHtml($rawtext),
                'description' => Sanitize::encodeStringForDisplay($snippet),
                'ispage' => !empty($seg['ispage']) ? 1 : 0,
                'pagetitle' => Sanitize::encodeStringForDisplay($rawtitle),
                'qtype' => 'text',
                'ownershort' => '',
                'times' => '',
                'meantime' => '',
                'meantimen' => 0,
                'lastmod' => '',
                'extrefval' => 0,
                'mine' => 0,
                'canedit' => 0,
                'userights' => 2,
                'isrand' => 1,
                'broken' => 0,
                'junkflag' => 0,
                'libitemid' => 0
            ];
        };
        while ($row = $stm->fetch(PDO::FETCH_NUM)) {
            $srcAid = intval($row[0]);
            $aidnames[$srcAid] = Sanitize::encodeStringForDisplay($row[1]);
            $segsByBefore = [];
            if ($includetext && $row[3] !== '') {
                $introjson = json_decode($row[3], true);
                if (is_array($introjson)) {
                    for ($si = 0; $si < count($introjson); $si++) {
                        if (is_array($introjson[$si]) && isset($introjson[$si]['displayBefore'])) {
                            $db = intval($introjson[$si]['displayBefore']);
                            $segsByBefore[$db][] = ['idx' => $si, 'seg' => $introjson[$si]];
                        }
                    }
                }
            }
            $items = ($row[2] !== '') ? explode(',', $row[2]) : [];
            $seq = 0;
            $qncnt = 0;
            foreach ($items as $item) {
                if (isset($segsByBefore[$qncnt])) {
                    foreach ($segsByBefore[$qncnt] as $entry) {
                        $trow = $makeTextRow($srcAid, $entry['idx'], $seq++, $entry['seg']);
                        if ($trow !== null) {
                            $assesstextitems[] = $trow;
                        }
                    }
                    unset($segsByBefore[$qncnt]);
                }
                if (strpos($item, '~') !== false) {
                    $subs = explode('~', $item);
                    if (strpos($subs[0], '|') !== false) {
                        $grpparts = explode('|', array_shift($subs));
                        $pickN = max(1, intval($grpparts[0]));
                    } else {
                        $pickN = 1;
                    }
                    foreach ($subs as $subqid) {
                        $qidmap[$subqid] = array($srcAid, $seq++);
                        $aidhasqs[$srcAid] = true;
                    }
                    $qncnt += $pickN;
                } else if ($item !== '') {
                    $qidmap[$item] = array($srcAid, $seq++);
                    $aidhasqs[$srcAid] = true;
                    $qncnt++;
                }
            }
            if (count($segsByBefore) > 0) {
                ksort($segsByBefore);
                foreach ($segsByBefore as $entries) {
                    foreach ($entries as $entry) {
                        $trow = $makeTextRow($srcAid, $entry['idx'], $seq++, $entry['seg']);
                        if ($trow !== null) {
                            $assesstextitems[] = $trow;
                        }
                    }
                }
            }
        }
        $llist = implode(',', array_map('intval', array_keys($aidnames)));
        $assessquery = "ia.id IN ($llist)";
        if ($llist=='') {
            return 'No assessments selected';
        }
    }

    $rightsand = []; // for libid>0
    $rightsand2 = []; // for libid=0
    $searchvals2 = $searchvals;
    $noprivate = isset($search['private']) && $search['private'] == 0;
    if ($noprivate) {
        $rightsand[] = 'iq.userights>0';
        $rightsand2[] = 'iq.userights>0';
    }
    if (isset($search['public']) && $search['public'] == 0) { // no public
        $rightsand[] = 'iq.userights=0';
        $rightsand2[] = 'iq.userights=0';
    }
    if (!empty($search['mine'])) {
        $rightsand[] = '(iq.ownerid=?)';
        $searchvals[] = $userid;
        $rightsand2[] = '(iq.ownerid=?)';
        $searchvals2[] = $userid;
    } else {
        if (!empty($options['isadmin'])) {
            // no additional restrictions
        } else if (!empty($options['isgroupadmin'])) {
            $admingroupid = $options['isgroupadmin'];
            if (!$noprivate && $searchtype != 'assess') {
                $rightsand[] = '(imas_users.groupid=? OR iq.userights>0)';
                $searchvals[] = $admingroupid;
                // groupid limit for unassigned is handled by separate query; only need here if no libquery
                if ($libquery == '') {
                    $rightsand2[] = '(imas_users.groupid=? OR iq.userights>0)';
                    $searchvals2[] = $admingroupid;
                }
            }
            if ($searchtype != 'assess' && isset($search['id'])) {
                // no unassigned is handled by libquery; only need here if no libquery
                if ($libquery == '') {
                    $rightsand[] = '(ili.libid > 0 OR imas_users.groupid=? OR iq.id=?)';
                    $searchvals[] = $admingroupid;
                    $searchvals[] = $search['id'];
                }
                $rightsand2[] = '(imas_users.groupid=? OR iq.id=?)';
                $searchvals2[] = $admingroupid;
                $searchvals2[] = $search['id'];
            } else if ($searchtype != 'assess') {
                // no unassigned is handled by libquery; only need here if no libquery
                if ($libquery == '') {
                    $rightsand[] = '(ili.libid > 0 OR imas_users.groupid=?)';
                    $searchvals[] = $admingroupid;
                }
                $rightsand2[] = '(imas_users.groupid=?)';
                $searchvals2[] = $admingroupid;
            }
        } else {
            if (!$noprivate && $searchtype != 'assess') {
                $rightsand[] = '(iq.ownerid=? OR iq.userights>0)';
                $searchvals[] = $userid;
                $rightsand2[] = '(iq.ownerid=? OR iq.userights>0)';
                $searchvals2[] = $userid;
            }
            if ($searchtype != 'assess' && isset($search['id'])) {
                // no unassigned is handled by libquery; only need here if no libquery
                if ($libquery == '') {
                    $rightsand[] = '(ili.libid > 0 OR iq.ownerid=? OR iq.id=?)';
                    $searchvals[] = $userid;
                    $searchvals[] = $search['id'];
                }
                $rightsand2[] = '(iq.ownerid=? OR iq.id=?)';
                $searchvals2[] = $userid;
                $searchvals2[] = $search['id'];
            } else if ($searchtype != 'assess') {
                // no unassigned is handled by libquery; only need here if no libquery
                if ($libquery == '') {
                    $rightsand[] = '(ili.libid > 0 OR iq.ownerid=?)';
                    $searchvals[] = $userid;
                }
                $rightsand2[] = '(iq.ownerid=?)';
                $searchvals2[] = $userid;
            }
        }
    }
    if (count($rightsand) > 0) {
        $rightsquery = '(' . implode(' AND ', $rightsand) . ')';
    } else {
        $rightsquery = '';
    }
    if (count($rightsand2) > 0) {
        $rightsquery2 = '(' . implode(' AND ', $rightsand2) . ')';
    } else {
        $rightsquery2 = '';
    }

    if ($searchtype == 'all' && empty($wholewords) && !$searchintext && !empty($search['terms']) && empty($search['mine'])) {
        return _('Cannot search all libraries without at least one 3+ letter word in the search terms');
    }
    if ($searchtype == 'all' && $searchquery === '') {
        return 'Cannot search all libraries without a search term';
    }

    $query = '(';
    $piecesUsed = 0;
    // library and unassigned searches are separated for efficiency;
    // the self-join used for libraries is very inefficient for unassigned, and
    // unassigned is never in another library
    if ($searchtype == 'assess' || $searchtype == 'all' || ($searchtype == 'libs' && $libquery != '')) {
        $query .= 'SELECT iq.id, iq.description, iq.userights, iq.qtype, iq.extref,';
        $query .= 'iq.ownerid, iq.meantime, iq.vartime, iq.meanscore,iq.meantimen,iq.isrand,
        imas_users.LastName, imas_users.FirstName, imas_users.groupid,
        LENGTH(iq.solution) AS hassolution,iq.solutionopts,iq.broken';
        if ($searchtype == 'assess') {
            $query .= ',iaq.id AS qid, ia.id AS aid ';
        } else {
            $query .= ',ili.libid, ili.junkflag, ili.id AS libitemid ';
        }
        if ((!empty($search['order']) && $search['order']=='newest') || !empty($options['includelastmod'])) {
            $query .= ',iq.lastmoddate ';
        }
        $query .= 'FROM imas_questionset AS iq ';
        $query .= 'JOIN imas_users ON iq.ownerid=imas_users.id ';
        if ($searchtype == 'assess') {
            $query .= 'JOIN imas_questions AS iaq ON iaq.questionsetid=iq.id
            JOIN imas_assessments AS ia ON iaq.assessmentid = ia.id ';
        } else {
            $query .= 'JOIN imas_library_items AS ili ON ' . $libquery . ' ili.qsetid=iq.id AND ili.deleted=0 ';
            if ($searchtype == 'all' || ($searchtype == 'libs' && $numNumberedLibs > 1)) {
                $query .= 'LEFT JOIN imas_library_items AS ili2 ON ' . $lib2query . ' ili2.qsetid=iq.id AND ili2.deleted=0 AND ili2.id < ili.id ';
            }
        }
        
        // begin WHERE
        $query .= 'WHERE iq.deleted=0 ';
        // TODO: Add group BY iq.id to eliminate duplicates from multiple libraries
        if (!empty($options['hidereplaceby'])) {
            $query .= ' AND iq.replaceby=0';
        }

        // NOTE: replaced string solution with int hassolution (=0 means no solution)

        if ($searchquery !== '') {
            $query .= ' AND ' . $searchquery;
        }
        if (!empty($options['skipfederated'])) {
            $query .= ' AND iq.id NOT IN (SELECT iq.id FROM imas_questionset
        AS iq JOIN imas_library_items as ili on ili.qsetid=iq.id AND ili.deleted=0
        JOIN imas_libraries AS il ON ili.libid=il.id AND il.deleted=0 WHERE
        il.federationlevel>0)';
        }
        if (!empty($options['existing']) && !empty($search['unused'])) {
            $existingq = implode(',', array_map('intval', $options['existing']));
            $query .= " AND iq.id NOT IN ($existingq)";
        }
        if ($searchtype == 'assess') {
            $query .= ' AND ' . $assessquery;
        } else if ($searchtype == 'all' || ($searchtype == 'libs' && $numNumberedLibs > 1)) {
            $query .= ' AND ili2.id IS NULL ';
        }

        if ($rightsquery !== '') {
            $query .= ' AND ' . $rightsquery;
        }
        if ($libsIncludesUnassigned) {
            $query .= ' UNION ALL ';
        }
        $piecesUsed += 1;
    }
    if ($libsIncludesUnassigned) {
        // libs search - search separately for unassigned
        $query .= 'SELECT iq.id, iq.description, iq.userights, iq.qtype, iq.extref,';
        $query .= 'iq.ownerid, iq.meantime,iq.vartime, iq.meanscore,iq.meantimen,iq.isrand,
        imas_users.LastName, imas_users.FirstName, imas_users.groupid,
        LENGTH(iq.solution) AS hassolution,iq.solutionopts,iq.broken';
        $query .= ',ili.libid, ili.junkflag, ili.id AS libitemid ';
        if ((!empty($search['order']) && $search['order']=='newest') || !empty($options['includelastmod'])) {
            $query .= ',iq.lastmoddate ';
        }
        $query .= 'FROM imas_questionset AS iq ';
        $query .= 'JOIN imas_users ON iq.ownerid=imas_users.id ';
        $query .= 'JOIN imas_library_items AS ili ON ili.libid=0 AND ili.qsetid=iq.id AND ili.deleted=0 ';
        
        // begin WHERE
        $query .= 'WHERE iq.deleted=0 ';
        // TODO: Add group BY iq.id to eliminate duplicates from multiple libraries
        if (!empty($options['hidereplaceby'])) {
            $query .= ' AND iq.replaceby=0';
        }

        // NOTE: replaced string solution with int hassolution (=0 means no solution)

        if ($searchquery !== '') {
            $query .= ' AND ' . $searchquery;
        }

        if (!empty($options['existing']) && !empty($search['unused'])) {
            $existingq = implode(',', array_map('intval', $options['existing']));
            $query .= " AND iq.id NOT IN ($existingq)";
        }
  
        if ($rightsquery2 !== '') {
            $query .= ' AND ' . $rightsquery2;
        }
        $piecesUsed += 2;
    }
    $query .= ')';
    
    
    if ($searchtype == 'assess') {
        $query .= ' ORDER BY aid ';
    } else {
        if (!empty($search['order']) && $search['order']=='newest') {
            if ($searchtype == 'libs') {
                $query .= ' ORDER BY libid,iq.lastmoddate DESC ';
            } else {
                $query .= ' ORDER BY iq.lastmoddate DESC ';
            }
        } else if ($searchtype == 'libs' && count($libs) > 1) {
            $query .= ' ORDER BY libid '; // , iq.id
        } else {
            // removed so we don't have to find all records and do filesort
            //$query .= ' ORDER BY iq.id ';
        }
    }
    if (!empty($max) && intval($max) > 0) {
        $query .= ' LIMIT ' . intval($max);
        if (!empty($offset) && intval($offset) > 0 && $offset < 1000000000) {
            $query .= ' OFFSET ' . intval($offset);
        }
    }

    $stm = $DBH->prepare($query);
    if ($piecesUsed == 3) {
        $stm->execute(array_merge($searchvals, $searchvals2));
    } else if ($piecesUsed == 2) {
        $stm->execute($searchvals2);
    } else {
        $stm->execute($searchvals);
    }
    $res = [];
    $qsids = [];
    while ($row = $stm->fetch(PDO::FETCH_ASSOC)) {
        $row['description'] = Sanitize::encodeStringForDisplay($row['description']);
        if (!empty($options['getowner'])) {
            $row['ownername'] = Sanitize::encodeStringForDisplay($row['LastName'].', '.$row['FirstName']);
        }
        $row['ownershort'] = Sanitize::encodeStringForDisplay($row['LastName'].','.substr($row['FirstName'],0,1));
        unset($row['LastName']);
        unset($row['FirstName']);
        $row['extrefval'] = 0;
        if ($row['extref']!='') {
            $extref = explode('~~',$row['extref']);
            $hasvid = false;  $hasother = false; $hascap = false;
            foreach ($extref as $v) {
                if (substr($v,0,5)=="video" || strpos($v,'youtube.com')!==false || strpos($v,'youtu.be')!==false) {
                    $row['extrefval'] |= 1; // has video
                    if (strpos($v,'!!1')!==false) {
                        $row['extrefval'] |= 2; // video captioned
                    } 
                } else {
                    $row['extrefval'] |= 4; // has other extref
                }
            }
        }
        if ($row['hassolution']>0 && ($row['solutionopts']&2)==2) {
            $row['extrefval'] |= 8; // has written example
        }
        // don't need to send these to frontend
        unset($row['extref']);
        unset($row['solutionopts']);
        unset($row['hassolution']);
        $row['meantime'] = round($row['meantime']/60,1);
        $row['meanscore'] = round($row['meanscore']);
        $row['sdtime'] = round(sqrt($row['vartime']) / 60, 2);
        unset($row['vartime']);
        $row['mine'] = ($row['ownerid'] == $userid) ? 1 : 0;
        $row['canedit'] = ($row['ownerid'] == $userid || 
            !empty($options['isadmin']) ||
            (!empty($options['isgroupadmin']) && $options['isgroupadmin'] == $row['groupid']) ||
            $row['userights'] == 4 ||
            ($row['userights'] == 3 && $groupid == $row['groupid'])
        ) ? 1 : 0;
        if (!empty($options['includelastmod'])) {
            $row['lastmod'] = tzdate("m/d/y", $row['lastmoddate']);
        }
        $res[] = $row;
        $qsids[] = intval($row['id']);
    }

    // pull timesused
    $doTimesUsed = !isset($options['includetimesused']) || !empty($options['includetimesused']);
    if ($doTimesUsed && count($qsids)>0) {
        $allusedqids = implode(',', array_unique($qsids));
        $stm = $DBH->query("SELECT questionsetid,COUNT(id) FROM imas_questions WHERE questionsetid IN ($allusedqids) GROUP BY questionsetid");
        $timesused = [];
        while ($row = $stm->fetch(PDO::FETCH_NUM)) {
            $timesused[$row[0]] = $row[1];
        }
        foreach ($res as $k=>$v) {
            $res[$k]['times'] = !empty($timesused[$v['id']]) ? $timesused[$v['id']] : 0;
        }
    } else {
        foreach ($res as $k=>$v) {
            $res[$k]['times'] = 0;
        }
    }

    $rawcount = count($res); // before filtering, for paging

    // do sorting if needed
    if ($searchtype == 'assess') {
        // skip questions not in the assessment's itemorder (orphaned rows)
        $res = array_values(array_filter($res, function ($v) use ($qidmap) {
            return isset($qidmap[$v['qid']]);
        }));
        foreach ($res as $k => $v) {
            $res[$k]['grp'] = $qidmap[$v['qid']][0];
            $res[$k]['qn'] = $qidmap[$v['qid']][1];
        }
        if (!empty($includetext) && !empty($assesstextitems)) {
            if ($offset == 0 && $rawcount < $max) {
                $res = array_merge($res, $assesstextitems);
            } else {
                $aidRange = [];
                $firstAid = null;
                $lastAid = null;
                foreach ($res as $v) {
                    $g = $v['grp'];
                    if ($firstAid === null) { $firstAid = $g; }
                    $lastAid = $g;
                    if (!isset($aidRange[$g])) {
                        $aidRange[$g] = [$v['qn'], $v['qn']];
                    } else {
                        if ($v['qn'] < $aidRange[$g][0]) { $aidRange[$g][0] = $v['qn']; }
                        if ($v['qn'] > $aidRange[$g][1]) { $aidRange[$g][1] = $v['qn']; }
                    }
                }
                foreach ($assesstextitems as $trow) {
                    $g = $trow['grp'];
                    if (!isset($aidhasqs[$g])) {
                        if ($offset == 0) {
                            $res[] = $trow;
                        }
                    } else if (isset($aidRange[$g])) {
                        $minQn = ($offset == 0 || $g !== $firstAid) ? -1 : $aidRange[$g][0];
                        $maxQn = ($rawcount < $max || $g !== $lastAid) ? PHP_INT_MAX : $aidRange[$g][1];
                        if ($trow['qn'] >= $minQn && $trow['qn'] <= $maxQn) {
                            $res[] = $trow;
                        }
                    }
                }
            }
        }
        usort($res, function ($a, $b) use ($search) {
            if ($a['grp'] != $b['grp']) {
                return ($a['grp'] < $b['grp']) ? -1 : 1;
            } else if ($a['qn'] != $b['qn']) {
                return ($a['qn'] < $b['qn']) ? -1 : 1;
            } else if (!empty($search['order']) && $search['order']=='newest') {
                return (($b['lastmoddate'] ?? 0) - ($a['lastmoddate'] ?? 0));
            } else {
                return ($a['id'] < $b['id']) ? -1 : 1;
            }
        });
        $out = ['qs' => $res, 'names' => $aidnames, 'type'=>'assess'];
    } else if ($searchtype == 'libs') {
        usort($res, function ($a, $b) use ($sortorder,$search) {
            if ($a['libid'] != $b['libid']) {
                return ($a['libid'] < $b['libid']) ? -1 : 1;
            } else if ($a['broken'] != $b['broken']) {
                return ($a['broken'] < $b['broken']) ? -1 : 1;
            } else if ($a['junkflag'] != $b['junkflag']) {
                return ($a['junkflag'] < $b['junkflag']) ? -1 : 1;
            } else if (!empty($search['order']) && $search['order']=='newest') {
                return ($b['lastmoddate'] - $a['lastmoddate']);
            } else if (!empty($sortorder[$a['libid']])) { // alpha
                return strnatcasecmp($a['descr'], $b['descr']);
            } else {
                return ($a['id'] < $b['id']) ? -1 : 1;
            }
        });
        $out = ['qs' => $res, 'names' => $libnames, 'shortnames' => $libshortnames, 'type'=>'libs'];
    } else {
        $out = ['qs' => $res, 'type'=>'all', 'names' => []];
    }
    $out['offset'] = $offset;
    if ($rawcount == $max) {
        $out['next'] = $offset + $max;
    }
    if ($offset > 0) {
        $out['prev'] = $offset - $max;
    }
    return $out;
}

/**
 * Optimized question search backed by the narrow `imas_qsearch` table.
 * Enabled via $CFG['GEN']['use_qsearch_table'] = true (see util/setup_qsearch_table.php).
 * Falls back to `imas_questionset` for `intext:1` (control/qtext) searches.
 */
function searchQuestionsNarrow($search, $userid, $searchtype, $libs = array(), $options = array(), $offset = 0, $max = 200)
{
    global $DBH, $groupid;

    $stopwords = ['about','are','com','for','from','how','that','the','this','was','what','when','where','who','will','with','und','www'];

    if ($searchtype != 'all' && !is_array($libs)) {
        $libs = explode(',', $libs);
    }

    // 1. Resolve accessible libraries first so we can gate FULLTEXT / intext by candidate size
    $libquery = '';
    $lib2query = '';
    $libnames = [];
    $libshortnames = [];
    $sortorder = [];
    $dolibbreadcrumbs = false;
    $libsIncludesUnassigned = false;
    $numNumberedLibs = 0;
    $llist = '';

    if ($searchtype == 'libs' && count($libs) > 0) {
        $llist = implode(',', array_map('intval', $libs));
        if ((float)($GLOBALS['CFG']['MySQL_ver'] ?? 0) >= 8) {
            $dolibbreadcrumbs = true;
            $query = "WITH RECURSIVE ancestors AS (
            SELECT id, name, parent, 0 AS depth, id AS root_libid
            FROM imas_libraries
            WHERE id IN ($llist)

            UNION ALL

            SELECT l.id, l.name, l.parent, a.depth + 1, a.root_libid
            FROM imas_libraries l
            INNER JOIN ancestors a ON l.id = a.parent
            WHERE a.parent != 0
            ),
            breadcrumbs AS (
            SELECT root_libid AS libid,
                    GROUP_CONCAT(name ORDER BY depth DESC SEPARATOR ' > ') AS breadcrumb
            FROM ancestors
            GROUP BY root_libid
            )
            SELECT il.name, il.id, il.sortorder, b.breadcrumb
            FROM imas_libraries AS il 
            JOIN breadcrumbs b ON il.id = b.libid ";
        } else {
            $query = "SELECT il.name,il.id,il.sortorder FROM imas_libraries AS il ";
        }
        if (!empty($options['isgroupadmin'])) {
            $query .= "JOIN imas_users ON imas_users.id=il.ownerid ";
        }
        $query .= "WHERE il.id IN ($llist) ";
        $libqarr = [];
        if (!empty($options['isadmin'])) {
            // no additional conditions needed
        } else if (!empty($options['isgroupadmin'])) {
            $query .= "AND (imas_users.groupid=? OR il.userights>2 OR il.groupid=?)";
            $libqarr = [$groupid, $groupid];
        } else {
            $query .= "AND ((il.ownerid=? OR il.userights>2) OR (il.userights>0 AND il.groupid=?))";
            $libqarr = [$userid, $groupid];
        }
        $stm = $DBH->prepare($query);
        $stm->execute($libqarr);
        while ($row = $stm->fetch(PDO::FETCH_ASSOC)) {
            $libnames[$row['id']] = Sanitize::encodeStringForDisplay($row['breadcrumb'] ?? $row['name']);
            $sortorder[$row['name']] = $row['sortorder'];
            if ($dolibbreadcrumbs) {
                $libshortnames[$row['id']] = Sanitize::encodeStringForDisplay($row['name']);
            }
        }
        $numNumberedLibs = count($libnames);
        $llist = implode(',', array_map('intval', array_keys($libnames)));
        if (in_array(0, $libs)) {
            $libnames[0] = _('Unassigned');
            $libsIncludesUnassigned = true;
            if ($dolibbreadcrumbs) {
                $libshortnames[0] = _('Unassigned');
            }
        }
        if ($llist != '') {
            $libquery = "ili.libid IN ($llist) AND ";
            $lib2query = "ili2.libid IN ($llist) AND ";
        } else if (!$libsIncludesUnassigned) {
            return 'No accessible libraries selected';
        }
    } else if ($searchtype == 'libs') {
        return 'No accessible libraries selected';
    }

    // 2. Capped row-count gate: skip FULLTEXT when ownerid or selected libraries are already small
    $ownerFilterId = 0;
    if (!empty($search['mine'])) {
        $ownerFilterId = intval($userid);
    } else if (!empty($search['author']) && ctype_digit($search['author'])) {
        $ownerFilterId = intval($search['author']);
    }
    $effectiveOwnerId = $ownerFilterId;
    if ($effectiveOwnerId === 0 && $searchtype == 'libs' && $libsIncludesUnassigned && $llist === ''
        && empty($options['isadmin']) && empty($options['isgroupadmin'])
    ) {
        $effectiveOwnerId = intval($userid);
    }

    $smallSubsetLimit = intval($GLOBALS['CFG']['GEN']['qsearch_small_subset_limit'] ?? 2000);
    $smallSubset = false;
    $smallLibSubset = false;

    if ($smallSubsetLimit > 0 && $effectiveOwnerId > 0) {
        $stm = $DBH->prepare("SELECT COUNT(*) FROM (SELECT 1 FROM imas_qsearch WHERE ownerid = ? LIMIT " . ($smallSubsetLimit + 1) . ") AS t");
        $stm->execute([$effectiveOwnerId]);
        if (intval($stm->fetchColumn()) <= $smallSubsetLimit) {
            $smallSubset = true;
        }
    }
    if ($smallSubsetLimit > 0 && !$smallSubset && $searchtype == 'libs' && $llist !== '' && !$libsIncludesUnassigned) {
        $stm = $DBH->query("SELECT COUNT(*) FROM (SELECT 1 FROM imas_library_items WHERE libid IN ($llist) AND deleted = 0 LIMIT " . ($smallSubsetLimit + 1) . ") AS t");
        if (intval($stm->fetchColumn()) <= $smallSubsetLimit) {
            $smallSubset = true;
            $smallLibSubset = true;
        }
    }

    $searchintext = false;
    if (!empty($search['intext']) && ($ownerFilterId > 0 || $smallLibSubset)) {
        $searchintext = true;
    }

    // Use imas_qsearch for all non-intext searches; fall back to imas_questionset when scanning control/qtext
    $useNarrow = !$searchintext;
    $baseTable = $useNarrow ? 'imas_qsearch' : 'imas_questionset';

    // 3. Build search predicates
    $searchand = [];
    $searchvals = [];

    if (!empty($search['type'])) {
        $types = array_map('trim', explode(',', $search['type']));
        $typesearch = [];
        foreach ($types as $type) {
            $typesearch[] = 'iq.qtype=?';
            $searchvals[] = $type;
        }
        $searchand[] = '(' . implode(' OR ', $typesearch) . ')';
    }
    if (!empty($search['author'])) {
        if (ctype_digit($search['author'])) {
            $searchand[] = 'iq.ownerid=?';
            $searchvals[] = $search['author'];
        } else {
            $names = preg_split('/([,\s]+)/', trim($search['author']), -1, PREG_SPLIT_DELIM_CAPTURE);
            if (count($names) == 1) {
                $searchand[] = 'iq.author LIKE ?';
                $searchvals[] = $names[0] . ',' . '%';
            } else if (trim($names[1]) == ',') {
                $searchand[] = 'iq.author LIKE ?';
                $searchvals[] = $names[0] . ',' . $names[2] . '%';
            } else {
                $searchand[] = '(iq.author LIKE ? OR iq.author LIKE ?)';
                $searchvals[] = $names[0] . ',' . $names[2] . '%';
                $searchvals[] = $names[2] . ',' . $names[0] . '%';
            }
            $authorbool = [];
            if (isset($names[0]) && strlen($names[0])>2 && !in_array(strtolower($names[0]), $stopwords)) {
                $authorbool[] = '+'.$names[0];
            }
            if (isset($names[2]) && strlen($names[2])>2 && !in_array(strtolower($names[2]), $stopwords)) {
                $authorbool[] = '+'.$names[2];
            }
            if (count($authorbool)>0 && !$smallSubset) {
                $searchand[] = 'MATCH(iq.author) AGAINST(? IN BOOLEAN MODE)';
                $searchvals[] = implode(' ', $authorbool);
            }
        }
    }
    if (!empty($search['regex'])) {
        if ($searchintext) {
            $searchand[] = '(iq.control REGEXP ? OR iq.qtext REGEXP ?)';
            $searchvals[] = $search['regex'];
            $searchvals[] = $search['regex'];
        } else {
            $searchand[] = 'iq.description REGEXP ?';
            $searchvals[] = $search['regex'];
        }
    }

    $wholewords = [];
    if (!empty($search['terms'])) {
        $minWildLen = intval($GLOBALS['CFG']['GEN']['qsearch_min_wild_len'] ?? 5);
        $haspos = false;
        foreach ($search['terms'] as $k => $v) {
            if ($v === '' || $v[0] === '!') {
                continue;
            }
            $vcheck = (substr($v, -1) === '*') ? substr($v, 0, -1) : $v;
            if (ctype_alnum($vcheck) && strlen($vcheck) > 2 && !in_array(strtolower($vcheck), $stopwords)) {
                $haspos = true;
                break;
            }
        }
        if ($haspos && !$searchintext && !$smallSubset) {
            foreach ($search['terms'] as $k => $v) {
                $sgn = '+';
                if ($v[0] === '!') {
                    $sgn = '-';
                    $v = substr($v, 1);
                }
                $explicitWild = false;
                if (substr($v, -1) === '*') {
                    $explicitWild = true;
                    $v = substr($v, 0, -1);
                }
                if (ctype_alnum($v) && strlen($v) > 2 && !in_array(strtolower($v), $stopwords)) {
                    $wild = ($explicitWild || strlen($v) >= $minWildLen) ? '*' : '';
                    $wholewords[] = $sgn . $v . $wild;
                    unset($search['terms'][$k]);
                }
            }
            if (count($wholewords) > 0) {
                $searchand[] = 'MATCH(iq.description) AGAINST(? IN BOOLEAN MODE)';
                $searchvals[] = implode(' ', $wholewords);
            }
        }
        if (count($search['terms']) > 0) {
            foreach ($search['terms'] as $k => $v) {
                $isNeg = ($v[0] === '!');
                if ($isNeg) {
                    $v = substr($v, 1);
                }
                if (substr($v, -1) === '*') {
                    $vbase = substr($v, 0, -1);
                    if (ctype_alnum($vbase) && strlen($vbase) > 2) {
                        $v = $vbase;
                    }
                }
                $likeVal = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $v) . '%';
                if ($isNeg) {
                    if ($searchintext) {
                        $searchand[] = '(iq.qtext NOT LIKE ? AND iq.control NOT LIKE ?)';
                        $searchvals[] = $likeVal;
                        $searchvals[] = $likeVal;
                    } else {
                        $searchand[] = 'iq.description NOT LIKE ?';
                        $searchvals[] = $likeVal;
                    }
                } else {
                    if ($searchintext) {
                        $searchand[] = '(iq.qtext LIKE ? OR iq.control LIKE ?)';
                        $searchvals[] = $likeVal;
                        $searchvals[] = $likeVal;
                    } else {
                        $searchand[] = 'iq.description LIKE ?';
                        $searchvals[] = $likeVal;
                    }
                }
            }
        }
    }

    if (!empty($search['avgtime'])) {
        $avgtimeparts = explode(',', $search['avgtime']);
        if (!empty($avgtimeparts[0])) {
            $searchand[] = 'iq.meantime > ?';
            $searchvals[] = $avgtimeparts[0];
        }
        if (!empty($avgtimeparts[1])) {
            $searchand[] = 'iq.meantime < ?';
            $searchvals[] = $avgtimeparts[1];
        }
        $searchand[] = 'iq.meantimen > 3';
    }
    if (!empty($search['avgscore'])) {
        $avgscoreparts = explode(',', $search['avgscore']);
        if (!empty($avgscoreparts[0])) {
            $searchand[] = 'iq.meanscore > ?';
            $searchvals[] = $avgscoreparts[0];
        }
        if (!empty($avgscoreparts[1])) {
            $searchand[] = 'iq.meanscore < ?';
            $searchvals[] = $avgscoreparts[1];
        }
        $searchand[] = 'iq.meanscoren > 3';
    }
    if (!empty($search['lastmod'])) {
        $lastmodparts = explode(',', $search['lastmod']);
        if (!empty($lastmodparts[0])) {
            $searchand[] = 'iq.lastmoddate > ?';
            $searchvals[] = strtotime($lastmodparts[0]);
        }
        if (!empty($lastmodparts[1])) {
            $searchand[] = 'iq.lastmoddate < ?';
            $searchvals[] = strtotime($lastmodparts[1]);
        }
    }
    if (!empty($search['uid'])) {
        $searchand[] = 'iq.uniqueid = ?';
        $searchvals[] = str_replace(['UID','uid'], '', $search['uid']);
    }
    if (!empty($search['created'])) {
        $createdparts = explode(',', $search['created']);
        if (!empty($createdparts[0])) {
            $searchand[] = 'iq.uniqueid > ?';
            $searchvals[] = strtotime($createdparts[0]) . '000000';
        }
        if (!empty($createdparts[1])) {
            $searchand[] = 'iq.uniqueid < ?';
            $searchvals[] = strtotime($createdparts[1]) . '999999';
        }
    }
    if (!empty($search['mine'])) {
        $searchand[] = 'iq.ownerid=?';
        $searchvals[] = $userid;
    }
    if (!empty($search['res'])) {
        $helps = explode(',', $search['res']);
        if ($useNarrow) {
            if (in_array('help', $helps)) {
                $searchand[] = '(iq.resflags & 5) > 0';
            }
            if (in_array('cap', $helps)) {
                $searchand[] = '(iq.resflags & 2) = 2';
            }
            if (in_array('soln', $helps)) {
                $searchand[] = '(iq.resflags & 16) = 16';
            }
            if (in_array('WE', $helps)) {
                $searchand[] = '(iq.resflags & 8) = 8';
            }
        } else {
            if (in_array('help', $helps)) {
                $searchand[] = 'LENGTH(iq.extref)>0';
            }
            if (in_array('cap', $helps)) {
                $searchand[] = "iq.extref LIKE '%!!1%'";
            }
            if (in_array('soln', $helps)) {
                $searchand[] = '(LENGTH(iq.solution) > 0 AND (iq.solutionopts&5)=5)';
            }
            if (in_array('WE', $helps)) {
                $searchand[] = '(LENGTH(iq.solution) > 0 AND (iq.solutionopts&2)=2)';
            }
        }
    }
    if (isset($search['isrand'])) {
        $searchand[] = 'iq.isrand=' . ($search['isrand'] == '0' ? 0 : 1);
    }
    if (isset($search['isbroken'])) {
        $searchand[] = 'iq.broken=' . ($search['isbroken'] == '0' ? 0 : 1);
    }
    if (isset($search['wronglib'])) {
        $jf = ($search['wronglib'] == '0' ? 0 : 1);
        if ($searchtype == 'all') {
            $searchand[] = "EXISTS (SELECT 1 FROM imas_library_items AS ili_w WHERE ili_w.qsetid = iq.id AND ili_w.deleted = 0 AND ili_w.junkflag = $jf)";
        } else {
            $searchand[] = "ili.junkflag=$jf";
        }
    }

    $searchquery = '';
    if (count($searchand) > 0) {
        $searchquery = '(' . implode(' AND ', $searchand) . ')';
    }

    $idInts = [];
    if (isset($search['id'])) {
        $ids = explode(',', $search['id']);
        $idors = [];
        foreach ($ids as $id) {
            $idors[] = 'iq.id=?';
            $searchvals[] = $id;
            $iv = intval(trim($id));
            if ($iv > 0) {
                $idInts[] = $iv;
            }
        }
        $idsearch = implode(' OR ', $idors);
        if ($searchquery === '') {
            $searchquery = '(' . $idsearch . ')';
        } else {
            $searchquery = '(' . $searchquery . ' OR ' . $idsearch . ')';
        }
    }

    // 4. Build rights predicates (separate param arrays for branch 1 and unassigned branch 2)
    $rightsand = [];
    $rightsvals = [];
    $rightsand2 = [];
    $rightsvals2 = [];
    $noprivate = isset($search['private']) && $search['private'] == 0;
    if ($noprivate) {
        $rightsand[] = 'iq.userights>0';
        $rightsand2[] = 'iq.userights>0';
    }
    if (isset($search['public']) && $search['public'] == 0) {
        $rightsand[] = 'iq.userights=0';
        $rightsand2[] = 'iq.userights=0';
    }

    $needUsersJoinInQ1 = false;
    $idInSql = count($idInts) > 0 ? implode(',', array_unique($idInts)) : '';

    if (!empty($search['mine'])) {
        $rightsand[] = 'iq.ownerid=?';
        $rightsvals[] = $userid;
        $rightsand2[] = 'iq.ownerid=?';
        $rightsvals2[] = $userid;
        if ($searchtype == 'all') {
            $rightsand[] = 'EXISTS (SELECT 1 FROM imas_library_items AS ili_e WHERE ili_e.qsetid = iq.id AND ili_e.deleted = 0)';
        }
    } else if (!empty($options['isadmin'])) {
        if ($searchtype == 'all') {
            $rightsand[] = 'EXISTS (SELECT 1 FROM imas_library_items AS ili_e WHERE ili_e.qsetid = iq.id AND ili_e.deleted = 0)';
        }
    } else if (!empty($options['isgroupadmin'])) {
        $needUsersJoinInQ1 = true;
        $admingroupid = $options['isgroupadmin'];
        if (!$noprivate) {
            $rightsand[] = '(imas_users.groupid=? OR iq.userights>0)';
            $rightsvals[] = $admingroupid;
            if ($libquery == '') {
                $rightsand2[] = '(imas_users.groupid=? OR iq.userights>0)';
                $rightsvals2[] = $admingroupid;
            }
        }
        if ($searchtype == 'all') {
            if ($idInSql !== '') {
                $rightsand[] = "EXISTS (SELECT 1 FROM imas_library_items AS ili_e WHERE ili_e.qsetid = iq.id AND ili_e.deleted = 0 AND (ili_e.libid > 0 OR imas_users.groupid = ? OR iq.id IN ($idInSql)))";
            } else {
                $rightsand[] = 'EXISTS (SELECT 1 FROM imas_library_items AS ili_e WHERE ili_e.qsetid = iq.id AND ili_e.deleted = 0 AND (ili_e.libid > 0 OR imas_users.groupid = ?))';
            }
            $rightsvals[] = $admingroupid;
        } else {
            if ($idInSql !== '') {
                $rightsand2[] = "(imas_users.groupid = ? OR iq.id IN ($idInSql))";
            } else {
                $rightsand2[] = 'imas_users.groupid = ?';
            }
            $rightsvals2[] = $admingroupid;
        }
    } else {
        if (!$noprivate) {
            $rightsand[] = '(iq.ownerid=? OR iq.userights>0)';
            $rightsvals[] = $userid;
            $rightsand2[] = '(iq.ownerid=? OR iq.userights>0)';
            $rightsvals2[] = $userid;
        }
        if ($searchtype == 'all') {
            if ($idInSql !== '') {
                $rightsand[] = "EXISTS (SELECT 1 FROM imas_library_items AS ili_e WHERE ili_e.qsetid = iq.id AND ili_e.deleted = 0 AND (ili_e.libid > 0 OR iq.ownerid = ? OR iq.id IN ($idInSql)))";
            } else {
                $rightsand[] = 'EXISTS (SELECT 1 FROM imas_library_items AS ili_e WHERE ili_e.qsetid = iq.id AND ili_e.deleted = 0 AND (ili_e.libid > 0 OR iq.ownerid = ?))';
            }
            $rightsvals[] = $userid;
        } else {
            if ($idInSql !== '') {
                $rightsand2[] = "(iq.ownerid = ? OR iq.id IN ($idInSql))";
            } else {
                $rightsand2[] = 'iq.ownerid = ?';
            }
            $rightsvals2[] = $userid;
        }
    }

    if ($searchtype == 'all' && empty($wholewords) && !$searchintext && !empty($search['terms']) && $ownerFilterId === 0) {
        return _('Cannot search all libraries without at least one 3+ letter word in the search terms');
    }
    if ($searchtype == 'all' && $searchquery === '') {
        return 'Cannot search all libraries without a search term';
    }

    // 5. Query 1: Fetch only matching IDs (+ libid/libitemid for libs) using covering indexes
    $orderNewest = (!empty($search['order']) && $search['order'] == 'newest');
    $hasBranch1 = ($searchtype == 'all' || ($searchtype == 'libs' && $libquery != ''));
    $hasBranch2 = $libsIncludesUnassigned;
    $isUnion = ($hasBranch1 && $hasBranch2);
    $maxInt = (!empty($max) && intval($max) > 0) ? intval($max) : 0;
    $offsetInt = (!empty($offset) && intval($offset) > 0 && $offset < 1000000000) ? intval($offset) : 0;
    $branchLimit = ($maxInt > 0) ? ($offsetInt + $maxInt) : 0;

    $existingNotIn = '';
    if (!empty($options['existing']) && !empty($search['unused'])) {
        $existingq = implode(',', array_map('intval', $options['existing']));
        if ($existingq !== '') {
            $existingNotIn = "iq.id NOT IN ($existingq)";
        }
    }

    $skipFedClause = '';
    if (!empty($options['skipfederated'])) {
        $skipFedClause = 'NOT EXISTS (SELECT 1 FROM imas_library_items AS ili_f '
            . 'JOIN imas_libraries AS il_f ON ili_f.libid = il_f.id AND il_f.deleted = 0 '
            . 'WHERE ili_f.qsetid = iq.id AND ili_f.deleted = 0 AND il_f.federationlevel > 0)';
    }

    $branches = [];
    $execParams = [];

    if ($hasBranch1) {
        $sel = ($searchtype == 'all') ? 'SELECT iq.id' : 'SELECT iq.id, ili.libid, ili.id AS libitemid';
        if ($isUnion && $orderNewest) {
            $sel .= ', iq.lastmoddate';
        }
        $sql = $sel . " FROM {$baseTable} AS iq ";
        if ($needUsersJoinInQ1) {
            $sql .= 'JOIN imas_users ON iq.ownerid=imas_users.id ';
        }
        if ($searchtype == 'libs') {
            $sql .= 'JOIN imas_library_items AS ili ON ' . $libquery . ' ili.qsetid=iq.id AND ili.deleted=0 ';
            if ($numNumberedLibs > 1) {
                $sql .= 'LEFT JOIN imas_library_items AS ili2 ON ' . $lib2query . ' ili2.qsetid=iq.id AND ili2.deleted=0 AND ili2.id < ili.id ';
            }
        }
        $where = [];
        if (!$useNarrow) {
            $where[] = 'iq.deleted=0';
        }
        if (!empty($options['hidereplaceby'])) {
            $where[] = 'iq.replaceby=0';
        }
        if ($searchquery !== '') {
            $where[] = $searchquery;
        }
        if ($skipFedClause !== '') {
            $where[] = $skipFedClause;
        }
        if ($existingNotIn !== '') {
            $where[] = $existingNotIn;
        }
        if ($searchtype == 'libs' && $numNumberedLibs > 1) {
            $where[] = 'ili2.id IS NULL';
        }
        if (count($rightsand) > 0) {
            $where[] = '(' . implode(' AND ', $rightsand) . ')';
        }
        if (count($where) > 0) {
            $sql .= 'WHERE ' . implode(' AND ', $where);
        }
        if ($isUnion) {
            $sql .= $orderNewest ? ' ORDER BY ili.libid, iq.lastmoddate DESC' : ' ORDER BY ili.libid';
            if ($branchLimit > 0) {
                $sql .= ' LIMIT ' . $branchLimit;
            }
            $branches[] = '(' . $sql . ')';
        } else {
            if ($orderNewest) {
                $sql .= ($searchtype == 'libs') ? ' ORDER BY ili.libid, iq.lastmoddate DESC' : ' ORDER BY iq.lastmoddate DESC';
            } else if ($searchtype == 'libs' && count($libs) > 1) {
                $sql .= ' ORDER BY ili.libid';
            }
            if ($maxInt > 0) {
                $sql .= ' LIMIT ' . $maxInt;
                if ($offsetInt > 0) {
                    $sql .= ' OFFSET ' . $offsetInt;
                }
            }
            $branches[] = $sql;
        }
        $execParams = array_merge($execParams, $searchvals, $rightsvals);
    }

    if ($hasBranch2) {
        $sel = 'SELECT iq.id, ili.libid, ili.id AS libitemid';
        if ($isUnion && $orderNewest) {
            $sel .= ', iq.lastmoddate';
        }
        $sql = $sel . " FROM {$baseTable} AS iq ";
        if ($needUsersJoinInQ1) {
            $sql .= 'JOIN imas_users ON iq.ownerid=imas_users.id ';
        }
        $sql .= 'JOIN imas_library_items AS ili ON ili.libid=0 AND ili.qsetid=iq.id AND ili.deleted=0 ';
        $where = [];
        if (!$useNarrow) {
            $where[] = 'iq.deleted=0';
        }
        if (!empty($options['hidereplaceby'])) {
            $where[] = 'iq.replaceby=0';
        }
        if ($searchquery !== '') {
            $where[] = $searchquery;
        }
        if ($existingNotIn !== '') {
            $where[] = $existingNotIn;
        }
        if (count($rightsand2) > 0) {
            $where[] = '(' . implode(' AND ', $rightsand2) . ')';
        }
        if (count($where) > 0) {
            $sql .= 'WHERE ' . implode(' AND ', $where);
        }
        if ($isUnion) {
            $sql .= $orderNewest ? ' ORDER BY ili.libid, iq.lastmoddate DESC' : ' ORDER BY ili.libid';
            if ($branchLimit > 0) {
                $sql .= ' LIMIT ' . $branchLimit;
            }
            $branches[] = '(' . $sql . ')';
        } else {
            if ($orderNewest) {
                $sql .= ' ORDER BY iq.lastmoddate DESC';
            }
            if ($maxInt > 0) {
                $sql .= ' LIMIT ' . $maxInt;
                if ($offsetInt > 0) {
                    $sql .= ' OFFSET ' . $offsetInt;
                }
            }
            $branches[] = $sql;
        }
        $execParams = array_merge($execParams, $searchvals, $rightsvals2);
    }

    if ($isUnion) {
        $query = implode(' UNION ALL ', $branches);
        $query .= $orderNewest ? ' ORDER BY libid, lastmoddate DESC' : ' ORDER BY libid';
        if ($maxInt > 0) {
            $query .= ' LIMIT ' . $maxInt;
            if ($offsetInt > 0) {
                $query .= ' OFFSET ' . $offsetInt;
            }
        }
    } else {
        $query = $branches[0];
    }

    $stm = $DBH->prepare($query);
    $stm->execute($execParams);
    $hits = $stm->fetchAll(PDO::FETCH_ASSOC);

    // 6. Query 2: Hydrate the <=200 matched rows by PK (+ imas_users + junkflag)
    $res = [];
    $qsids = [];
    if (count($hits) > 0) {
        $hitIds = [];
        $hitLibItemIds = [];
        foreach ($hits as $h) {
            $hitIds[] = intval($h['id']);
            if ($searchtype == 'libs' && !empty($h['libitemid'])) {
                $hitLibItemIds[] = intval($h['libitemid']);
            }
        }
        $uniqueIdsSql = implode(',', array_unique($hitIds));

        if ($useNarrow) {
            $hydSql = 'SELECT iq.id, iq.description, iq.userights, iq.qtype, iq.resflags, '
                . 'iq.ownerid, iq.meantime, iq.vartime, iq.meanscore, iq.meantimen, iq.isrand, iq.broken, iq.lastmoddate, '
                . 'imas_users.LastName, imas_users.FirstName, imas_users.groupid '
                . "FROM imas_qsearch AS iq JOIN imas_users ON iq.ownerid=imas_users.id WHERE iq.id IN ($uniqueIdsSql)";
        } else {
            $hydSql = 'SELECT iq.id, iq.description, iq.userights, iq.qtype, iq.extref, '
                . 'iq.ownerid, iq.meantime, iq.vartime, iq.meanscore, iq.meantimen, iq.isrand, iq.broken, iq.lastmoddate, '
                . 'LENGTH(iq.solution) AS hassolution, iq.solutionopts, '
                . 'imas_users.LastName, imas_users.FirstName, imas_users.groupid '
                . "FROM imas_questionset AS iq JOIN imas_users ON iq.ownerid=imas_users.id WHERE iq.id IN ($uniqueIdsSql)";
        }
        $byId = [];
        $hydStm = $DBH->query($hydSql);
        while ($row = $hydStm->fetch(PDO::FETCH_ASSOC)) {
            $byId[intval($row['id'])] = $row;
        }

        $junkByLibItem = [];
        if ($searchtype == 'libs' && count($hitLibItemIds) > 0) {
            $libItemSql = implode(',', array_unique($hitLibItemIds));
            $jfStm = $DBH->query("SELECT id, junkflag FROM imas_library_items WHERE id IN ($libItemSql)");
            while ($jfRow = $jfStm->fetch(PDO::FETCH_NUM)) {
                $junkByLibItem[intval($jfRow[0])] = intval($jfRow[1]);
            }
        }

        foreach ($hits as $h) {
            $qid = intval($h['id']);
            if (!isset($byId[$qid])) {
                continue;
            }
            $row = $byId[$qid];
            if ($searchtype == 'libs') {
                $liid = intval($h['libitemid']);
                $row['libid'] = $h['libid'];
                $row['libitemid'] = $liid;
                $row['junkflag'] = $junkByLibItem[$liid] ?? 0;
            } else {
                $row['libid'] = 0;
                $row['libitemid'] = 0;
                $row['junkflag'] = 0;
            }

            $row['description'] = Sanitize::encodeStringForDisplay($row['description']);
            if (!empty($options['getowner'])) {
                $row['ownername'] = Sanitize::encodeStringForDisplay($row['LastName'].', '.$row['FirstName']);
            }
            $row['ownershort'] = Sanitize::encodeStringForDisplay($row['LastName'].','.substr($row['FirstName'], 0, 1));
            unset($row['LastName']);
            unset($row['FirstName']);

            if ($useNarrow) {
                $row['extrefval'] = intval($row['resflags']) & 15;
                unset($row['resflags']);
            } else {
                $row['extrefval'] = 0;
                if ($row['extref'] != '') {
                    $extref = explode('~~', $row['extref']);
                    foreach ($extref as $v) {
                        if (substr($v, 0, 5) == "video" || strpos($v, 'youtube.com') !== false || strpos($v, 'youtu.be') !== false) {
                            $row['extrefval'] |= 1;
                            if (strpos($v, '!!1') !== false) {
                                $row['extrefval'] |= 2;
                            }
                        } else {
                            $row['extrefval'] |= 4;
                        }
                    }
                }
                if ($row['hassolution'] > 0 && ($row['solutionopts'] & 2) == 2) {
                    $row['extrefval'] |= 8;
                }
                unset($row['extref']);
                unset($row['solutionopts']);
                unset($row['hassolution']);
            }

            $row['meantime'] = round($row['meantime'] / 60, 1);
            $row['meanscore'] = round($row['meanscore']);
            $row['sdtime'] = round(sqrt($row['vartime']) / 60, 2);
            unset($row['vartime']);
            $row['mine'] = ($row['ownerid'] == $userid) ? 1 : 0;
            $row['canedit'] = ($row['ownerid'] == $userid ||
                !empty($options['isadmin']) ||
                (!empty($options['isgroupadmin']) && $options['isgroupadmin'] == $row['groupid']) ||
                $row['userights'] == 4 ||
                ($row['userights'] == 3 && $groupid == $row['groupid'])
            ) ? 1 : 0;
            if (!empty($options['includelastmod'])) {
                $row['lastmod'] = tzdate("m/d/y", $row['lastmoddate']);
            } else if (!$orderNewest) {
                unset($row['lastmoddate']);
            }
            $res[] = $row;
            $qsids[] = $qid;
        }
    }

    // 7. Pull timesused only when requested (defaults to true for backwards compatibility)
    $doTimesUsed = !isset($options['includetimesused']) || !empty($options['includetimesused']);
    if ($doTimesUsed && count($qsids) > 0) {
        $allusedqids = implode(',', array_unique($qsids));
        $stm = $DBH->query("SELECT questionsetid,COUNT(id) FROM imas_questions WHERE questionsetid IN ($allusedqids) GROUP BY questionsetid");
        $timesused = [];
        while ($row = $stm->fetch(PDO::FETCH_NUM)) {
            $timesused[$row[0]] = $row[1];
        }
        foreach ($res as $k => $v) {
            $res[$k]['times'] = !empty($timesused[$v['id']]) ? $timesused[$v['id']] : 0;
        }
    } else {
        foreach ($res as $k => $v) {
            $res[$k]['times'] = 0;
        }
    }

    $rawcount = count($res);

    if ($searchtype == 'libs') {
        usort($res, function ($a, $b) use ($sortorder, $search) {
            if ($a['libid'] != $b['libid']) {
                return ($a['libid'] < $b['libid']) ? -1 : 1;
            } else if ($a['broken'] != $b['broken']) {
                return ($a['broken'] < $b['broken']) ? -1 : 1;
            } else if ($a['junkflag'] != $b['junkflag']) {
                return ($a['junkflag'] < $b['junkflag']) ? -1 : 1;
            } else if (!empty($search['order']) && $search['order'] == 'newest') {
                return ($b['lastmoddate'] - $a['lastmoddate']);
            } else if (!empty($sortorder[$a['libid']])) { // alpha
                return strnatcasecmp($a['descr'], $b['descr']);
            } else {
                return ($a['id'] < $b['id']) ? -1 : 1;
            }
        });
        $out = ['qs' => $res, 'names' => $libnames, 'shortnames' => $libshortnames, 'type' => 'libs'];
    } else {
        $out = ['qs' => $res, 'type' => 'all', 'names' => []];
    }
    $out['offset'] = $offset;
    if ($maxInt > 0 && $rawcount == $maxInt) {
        $out['next'] = $offset + $maxInt;
    }
    if ($offset > 0) {
        $out['prev'] = $offset - $maxInt;
    }
    return $out;
}

function outputSearchUI($searchtype = 'libs', $searchterms = '', $search_results = ['names' => ''], $page = '') {
    global $staticroot, $cid;
?>
<div id="fullqsearchwrap">
    <div id="searcherror" class="noticetext" aria-live=polite aria-atomic=true></div>
<div id="qsearchbarswrap">
<div class="flexrow wrap dropdown searchbar">
    <div class="dropdown">
        <button id="cursearchtype" type="button" class="dropdown-toggle arrow-down" data-toggle="dropdown" aria-haspopup="true" aria-expanded="false">
            <?php
            if ($searchtype == 'all') {
                echo _('All Libraries');
            } else if ($searchtype == 'libs') {
                echo _('In Libraries');
            } else if ($searchtype == 'assess') {
                echo _('In Assessments');
            }
            ?>
        </button>
        <ul class="dropdown-menu" id="searchtypemenu">
            <li><a href="#" role="button" onclick="alllibs(); return false;">
                <?php echo _('All Libraries'); ?>
            </a></li>
            <li><a href="#" role="button" onclick="libselect(); return false;">
                <?php echo _('Select Libraries...'); ?>
            </a></li>
            <?php 
            if ($cid != 'admin' && $cid > 0) {
                echo '<li><a href="#" role="button" onclick="assessselect(); return false;">';
                echo _('Select Assessments...');
                echo '</a></li>';
            }
            ?>
        </ul>
    </div>
    <div style="flex-grow:1" class="flexrow">
        <div id="searchwrap" <?php if ($searchterms !== '') { echo 'class="hastext"';} ?>>
            <input type=text name=search id=search  
                value="<?php echo Sanitize::encodeStringForDisplay($searchterms); ?>" aria-label="<?php echo _('Search terms') ?>">
            <button type=button onclick="clearSearch()" 
                id="searchclear" aria-label="Clear Search">&times;</button>
        </div>
        <div class="dropdown splitbtn" id="searchbtngrp" >
            <button type="button" class="primary" onclick="startQuestionSearch()">
                <?php echo _('Search');?>
            </button><button type="button" id="advsearchbtn" class="primary dropdown-toggle arrow-down" data-toggle="dropdown" aria-haspopup="true" aria-expanded="false">
                <span class="sr-only"><?php echo _('Advanced Search'); ?></span>
            </button>

            <div class="dropdown-menu dropdown-menu-right advsearch">
                <div class="mform" id="advsearchform">
                    <div><label for="search-words"><?php echo _('Has words');?>:</label>
                        <input id="search-words"/></div>
                    <div><label for="search-exclude"><?php echo _('Doesn\'t have');?>:</label> 
                        <input id="search-exclude"/></div>
                    <div><label for="search-author"><?php echo _('Author');?>:</label> 
                        <input id="search-author"/></div>
                    <div><label for="search-id"><?php echo _('ID');?>:</label> 
                        <input id="search-id"></div>
                    <div><label for="search-type"><?php echo _('Type');?>:</label> 
                        <select id="search-type">
                            <option value=""><?php echo _('All');?></option>
                            <optgroup label="Number">
                                <option value="number">Number</option>
                                <option value="calculated">Calculated Number</option>
                                <option value="complex">Complex</option>
                                <option value="calccomplex">Calculated Complex</option>
                            </optgroup>
                            <optgroup label="Selecting from Options">
                                <option value="choices">Multiple-Choice</option>
                                <option value="multans">Multiple-Answer</option>
                                <option value="matching">Matching</option>
                            </optgroup>
                            <option value="numfunc">Algebraic Expression (Function)</option>
                            <optgroup label="Text Entry / Upload">
                                <option value="string">String</option>
                                <option value="essay">Essay</option>
                                <option value="file">File Upload</option>
                            </optgroup>
                            <option value="draw">Drawing</option>
                            <optgroup label="N-Tuple">
                                <option value="ntuple">Numeric N-Tuple</option>
                                <option value="calcntuple">Calculated N-Tuple</option>
                                <option value="complexntuple">Complex N-Tuple</option>
                                <option value="calccomplexntuple">Calculated Complex N-Tuple</option>
                                <option value="algntuple">Algebraic N-Tuple</option>
                            </optgroup>
                            <optgroup label="Matrix">
                                <option value="matrix">Numeric Matrix</option>
                                <option value="calcmatrix">Calculated Matrix</option>
                                <option value="complexmatrix">Complex Matrix</option>
                                <option value="calccomplexmatrix">Calculated Complex Matrix</option>
                                <option value="algmatrix">Algebraic Matrix</option>
                            </optgroup>
                            <optgroup label="Interval">
                                <option value="interval">Numeric Interval</option>
                                <option value="calcinterval">Calculated Interval</option>
                            </optgroup>
                            <optgroup label="Chemical">
							    <option value="chemeqn">Chemical Equation</option>
                                <option value="molecule">Molecule</option>
                            </optgroup>
                            <option value="multipart">Multipart</option>
                            <option value="conditional">Conditional</option>
                        </select></div>
                    <div><?php echo _('Avg Time');?>: <div>
                        <input size=2 id="search-avgtime-min" aria-label="<?php echo _('Average Time Minimum');?>"> 
                        to 
                        <input size=2 id="search-avgtime-max" aria-label="<?php echo _('Average Time Maximum');?>">
                    </div></div>
                    <div><?php echo _('Avg Score');?>:<div>
                        <input size=2 id="search-avgscore-min" aria-label="<?php echo _('Average score Minimum');?>">% 
                        to 
                        <input size=2 id="search-avgscore-max" aria-label="<?php echo _('Average score Maximum');?>">%
                    </div></div>
                    <div><?php echo _('Last Modified');?>: <div>
                        <input class=dateinput id="search-lastmod-min" name="search-lastmod-min" aria-label="<?php echo _('last modified minimum date');?>">
                        <button type="button" class="linkbutton" onClick="displayDatePicker('search-lastmod-min', this); return false"><img src="<?php echo $staticroot;?>/img/cal.svg" alt="Calendar"/></button>
                        to 
                        <input class=dateinput id="search-lastmod-max" name="search-lastmod-max" aria-label="<?php echo _('last modified maximum date');?>">
                        <button type="button" class="linkbutton" onClick="displayDatePicker('search-lastmod-max', this); return false"><img src="<?php echo $staticroot;?>/img/cal.svg" alt="Calendar"/></button>
                    </div></div>
                    <div><?php echo _('Created');?>: <div>
                        <input class=dateinput id="search-created-min" name="search-created-min" aria-label="<?php echo _('created minimum date');?>">
                        <button type="button" class="linkbutton" onClick="displayDatePicker('search-created-min', this); return false"><img src="<?php echo $staticroot;?>/img/cal.svg" alt="Calendar"/></button>
                        to 
                        <input class=dateinput id="search-created-max" name="search-created-max" aria-label="<?php echo _('created maximum date');?>">
                        <button type="button" class="linkbutton" onClick="displayDatePicker('search-created-max', this); return false"><img src="<?php echo $staticroot;?>/img/cal.svg" alt="Calendar"/></button>
                    </div></div>
                    <p><label><input type=checkbox id="search-mine" onclick="$('#search-intext-wrap').toggle(this.checked)"><?php echo _('Mine Only');?></label> 
<?php
    if ($page == 'addquestions') {
                    echo '<label><input type=checkbox id="search-unused">' . _('Exclude Added') . '</label> ';
                    echo '<label id="search-notext-wrap" style="display:none;"><input type=checkbox id="search-notext">' . _('Exclude Text') . '</label> ';
    }
?>
                        <label><input type=checkbox id="search-nopriv"><?php echo _('Exclude Private');?></label> 
                        <label><input type=checkbox id="search-nopub"><?php echo _('Exclude Public');?></label> 
                        <label><input type=checkbox id="search-newest"><?php echo _('Newest First');?></label> 
                        <label><input type=checkbox id="search-nounrand"><?php echo _('Exclude non-randomized');?></label> 
                        <label id="search-intext-wrap" style="display:none;"><input type=checkbox id="search-intext"><?php echo _('Search question code');?></label>
                    </p>
                    <p><?php echo _('Helps');?>: 
                        <label><input type=checkbox id="search-res-help" value="help"><?php echo _('Resource');?></label> 
                        <label><input type=checkbox id="search-res-cap" value="cap"><?php echo _('Captioned Video');?></label> 
                        <label><input type=checkbox id="search-res-WE" value="WE"><?php echo _('Written Example');?></label> 
                        <label><input type=checkbox id="search-res-soln" value="soln"><?php echo _('Detailed Solution');?></label>
                    </p>
                    <p><label><input type=checkbox id="search-broken"><?php echo _('Broken');?></label> 
                        <label><input type=checkbox id="search-wronglib"><?php echo _('Marked wrong library');?></label> 
                    </p>
                    <div>
                        <div style="flex-grow:1">
                        </div>
                        <button type="button" class="primary" onclick="doAdvSearch()">
                            <?php echo _('Search');?>
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
<div class="selectedlibs short" <?php if ($searchtype=='all') { echo 'style="display:none;"';}?>>
    <span id="libnames" tabindex="-1">
        <?php  
        echo Sanitize::encodeStringForDisplay(implode(', ', $search_results['shortnames'] ?? $search_results['names'] ?? []));  
        ?>
    </span>
    <button class="viewall" onclick="this.style.display='none';this.parentNode.classList.remove('short');document.getElementById('libnames').focus();">
        <?php echo _('View all');?>
    </button>
</div>
</div>

<?php
    echo '<div id="searchspinner" style="display:none;">' . _('Searching') . '...<br/><img alt="" src="../img/updating.gif"/></div>';

}
