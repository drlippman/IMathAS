<?php

$DBH->beginTransaction();

$query = 'CREATE TABLE `imas_section_exceptions` (
  `id` INT(10) UNSIGNED NOT NULL AUTO_INCREMENT,
  `courseid` INT(10) UNSIGNED NOT NULL,
  `itemtype` CHAR(1) NOT NULL,
  `itemid` INT(10) UNSIGNED NOT NULL,
  `section` VARCHAR(40) NOT NULL,
  `startdate` INT(10) UNSIGNED NULL DEFAULT NULL,
  `enddate` INT(10) UNSIGNED NULL DEFAULT NULL,
  `LPcutoff` INT(10) UNSIGNED NULL DEFAULT NULL,
  `postby` INT(10) UNSIGNED NULL DEFAULT NULL,
  `replyby` INT(10) UNSIGNED NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `item_section` (`itemtype`, `itemid`, `section`),
  KEY `course_section` (`courseid`, `section`)
) ENGINE=InnoDB ROW_FORMAT=DYNAMIC';
$res = $DBH->query($query);
if ($res===false) {
	echo "<p>Query failed: ($query) : " . $DBH->errorInfo() . "</p>";
	$DBH->rollBack();
	return false;
}

if ($DBH->inTransaction()) { $DBH->commit(); }
echo '<p style="color: green;">✓ created imas_section_exceptions</p>';

return true;
