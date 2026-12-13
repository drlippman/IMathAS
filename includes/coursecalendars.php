<?php
// Helpers for limiting calendars to one per displayed course page.
//
// The calendar uses fixed element ids and global JS state, so only one can
// work on a page.  The main course page displays the top level along with the
// contents of expanded/collapsed blocks; Folder and TreeReader style blocks
// display as separate pages, so each can hold its own calendar.

/**
 * Whether a block displays as its own page (Folder or TreeReader style)
 */
function isSeparatePageBlock($block)
{
    return isset($block['SH']) && strlen($block['SH']) > 1 &&
        ($block['SH'][1] == 'F' || $block['SH'][1] == 'T');
}

/**
 * Given an itemorder array and a block path like "0-3-2", returns the
 * items array of the page that block displays on: the contents of the deepest
 * Folder/TreeReader block along the path, or the top level.
 */
function getDisplayPageItems($items, $blockpath)
{
    $pageitems = $items;
    $sub = $items;
    $tree = explode('-', $blockpath);
    for ($i = 1; $i < count($tree); $i++) {
        $idx = intval($tree[$i]) - 1;
        if (!isset($sub[$idx]) || !is_array($sub[$idx]) ||
            !isset($sub[$idx]['items']) || !is_array($sub[$idx]['items'])
        ) {
            break;
        }
        if (isSeparatePageBlock($sub[$idx])) {
            $pageitems = $sub[$idx]['items'];
        }
        $sub = $sub[$idx]['items'];
    }
    return $pageitems;
}

/**
 * Whether any item id in $lookup (keyed by imas_items.id) displays directly
 * in $items, including inside blocks that display on the same page.
 */
function pageItemsContain($items, $lookup)
{
    foreach ($items as $item) {
        if (is_array($item)) {
            if (isSeparatePageBlock($item) || !isset($item['items']) || !is_array($item['items'])) {
                continue;
            }
            if (pageItemsContain($item['items'], $lookup)) {
                return true;
            }
        } else if (isset($lookup[$item])) {
            return true;
        }
    }
    return false;
}

/**
 * Whether the page that block $blockpath displays on already has a calendar.
 *
 * $items: the course's full itemorder array.  If null, it is loaded.
 */
function displayPageHasCalendar($cid, $blockpath, $items = null)
{
    global $DBH;
    static $calids = array();
    static $itemorders = array();

    if (!isset($calids[$cid])) {
        $calids[$cid] = array();
        $stm = $DBH->prepare("SELECT id FROM imas_items WHERE courseid=:courseid AND itemtype='Calendar'");
        $stm->execute(array(':courseid' => $cid));
        while ($id = $stm->fetchColumn(0)) {
            $calids[$cid][$id] = true;
        }
    }
    if (count($calids[$cid]) == 0) {
        return false;
    }
    if ($items === null) {
        if (!isset($itemorders[$cid])) {
            $stm = $DBH->prepare("SELECT itemorder FROM imas_courses WHERE id=:id");
            $stm->execute(array(':id' => $cid));
            $itemorders[$cid] = unserialize($stm->fetchColumn(0));
            if (!is_array($itemorders[$cid])) {
                $itemorders[$cid] = array();
            }
        }
        $items = $itemorders[$cid];
    }
    return pageItemsContain(getDisplayPageItems($items, $blockpath), $calids[$cid]);
}
