<?php

// Add imas_question_drafts table for staging edits to existing questions and drafts of new/templated questions

$query = "CREATE TABLE IF NOT EXISTS `imas_question_drafts` (
    `id` INT(10) UNSIGNED NOT NULL AUTO_INCREMENT,
    `qsetid` INT(10) UNSIGNED NOT NULL DEFAULT '0',
    `userid` INT(10) UNSIGNED NOT NULL,
    `lastmoddate` INT(10) UNSIGNED NOT NULL DEFAULT '0',
    `base_lastmoddate` INT(10) UNSIGNED NOT NULL DEFAULT '0',
    `description` VARCHAR(254) NULL DEFAULT '',
    `userights` TINYINT(1) UNSIGNED NOT NULL DEFAULT '0',
    `license` TINYINT(1) UNSIGNED NOT NULL DEFAULT '1',
    `otherattribution` TEXT NOT NULL,
    `qtype` VARCHAR(20) NOT NULL DEFAULT '',
    `control` TEXT NOT NULL,
    `qcontrol` TEXT NOT NULL,
    `qtext` TEXT NOT NULL,
    `answer` TEXT NOT NULL,
    `solution` TEXT NOT NULL,
    `solutionopts` TINYINT(1) UNSIGNED NOT NULL DEFAULT '0',
    `extref` TEXT NOT NULL,
    `isrand` TINYINT(1) UNSIGNED NOT NULL DEFAULT '0',
    `a11yalttype` TINYINT(1) UNSIGNED NOT NULL DEFAULT '0',
    `a11yalt` INT(10) UNSIGNED NOT NULL DEFAULT '0',
    `replaceby` INT(10) UNSIGNED NOT NULL DEFAULT '0',
    `hasimg` TINYINT(1) UNSIGNED NOT NULL DEFAULT '0',
    `draftdata` MEDIUMTEXT NOT NULL,
    PRIMARY KEY (`id`),
    INDEX (`qsetid`, `userid`),
    INDEX (`userid`),
    INDEX (`lastmoddate`)
) ENGINE = InnoDB ROW_FORMAT=DYNAMIC COMMENT = 'Unpublished drafts of new or edited questions'";

$res = $DBH->query($query);
if ($res === false) {
    echo "<p>Query failed: ($query) : " . implode(' ', $DBH->errorInfo()) . "</p>";
    return false;
}

echo '<p style="color: green;">✓ created imas_question_drafts table</p>';

return true;
