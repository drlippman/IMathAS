<?php
/*
 * IMathAS: Helpers for public (not logged in) access to course content.
 *
 * Blocks in imas_courses.itemorder have a 'public' setting:
 *   0: not set (inherits from the parent block)
 *   1: text items and other non-assessment content is public
 *   2: as 1, and assessments are available through the anonymous practice tool
 *
 * The effective level of a block is:
 *   - 1 if the parent block's level is 1 (a level 1 block caps everything inside it)
 *   - otherwise the block's own setting, or the parent's level if the setting is 0
 * Level 0 means "not public".  Backwards compatible with the old boolean:
 * true was 1.
 */

/**
 * Effective public level inside a block
 * @param int $parentLevel  Effective level of the containing block (0 at top level)
 * @param mixed $blockPublic  The block's own 'public' setting (may be unset/bool)
 * @return int 0, 1 or 2
 */
function publicNextLevel($parentLevel, $blockPublic) {
    $parentLevel = intval($parentLevel);
    $blockPublic = intval($blockPublic);
    if ($parentLevel == 1) {
        return 1;
    }
    if ($blockPublic == 1 || $blockPublic == 2) {
        return $blockPublic;
    }
    return $parentLevel;
}

/**
 * Find the effective public level for an item (imas_items.id) in an itemorder
 * @param array $items   itemorder array (or block's items)
 * @param int $itemid    imas_items.id to find
 * @param int $level     effective level of the containing block
 * @return int  effective level, or 0 if the item isn't found or isn't public
 */
function publicLevelForItem($items, $itemid, $level = 0) {
    $res = publicLevelSearch($items, $itemid, $level);
    return $res === null ? 0 : $res;
}

function publicLevelSearch($items, $itemid, $level) {
    if (!is_array($items)) { return null; }
    foreach ($items as $item) {
        if (is_array($item)) {
            if (!isset($item['items'])) { continue; }
            $newlevel = publicNextLevel($level, $item['public'] ?? 0);
            $res = publicLevelSearch($item['items'], $itemid, $newlevel);
            if ($res !== null) {
                return $res;
            }
        } else if ($item == $itemid) {
            return $level;
        }
    }
    return null;
}

/**
 * SQL conditions (with one ? placeholder for the current time) for an
 * assessment that can be offered through the anonymous practice tool.
 */
function basicPublicAssessSQL() {
    return "ver>1 AND (avail=2 OR (avail=1 AND startdate<=?)) AND password=''";
}

/**
 * Can this assessment be taken anonymously? It must be in the course, be
 * available, a current version, have no password, and be in a block with
 * effective public level 2 (including levels inherited from, or lowered by,
 * parent blocks).
 * @param PDO $DBH
 * @param int $aid
 * @param int $cid
 * @return bool
 */
function assessIsPublic($DBH, $aid, $cid) {
    $stm = $DBH->prepare("SELECT id FROM imas_assessments WHERE id=? AND courseid=? AND " . basicPublicAssessSQL());
    $stm->execute(array($aid, $cid, time()));
    if ($stm->fetchColumn(0) === false) {
        return false;
    }
    $stm = $DBH->prepare("SELECT id FROM imas_items WHERE itemtype='Assessment' AND typeid=? AND courseid=?");
    $stm->execute(array($aid, $cid));
    $itemid = $stm->fetchColumn(0);
    $stm = $DBH->prepare("SELECT itemorder FROM imas_courses WHERE id=?");
    $stm->execute(array($cid));
    $itemorder = $stm->fetchColumn(0);
    if ($itemid === false || $itemorder === false) {
        return false;
    }
    return publicLevelForItem(unserialize($itemorder), $itemid) == 2;
}
