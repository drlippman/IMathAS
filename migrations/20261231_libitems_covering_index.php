<?php
// Extend imas_library_items(libid, deleted) to cover qsetid so library-driven
// question searches and row-count checks are pure covering index scans, and
// drop the redundant single-column `deleted` index.

$stm = $DBH->query("SELECT index_name, seq_in_index, column_name
	FROM information_schema.statistics
	WHERE table_schema = DATABASE() AND table_name = 'imas_library_items'
	ORDER BY index_name, seq_in_index");
if ($stm === false) {
	echo "<p>Query failed inspecting imas_library_items indexes: " . implode(' ', $DBH->errorInfo()) . "</p>";
	return false;
}

$indexes = array();
while ($row = $stm->fetch(PDO::FETCH_NUM)) {
	$indexes[$row[0]][(int) $row[1] - 1] = strtolower($row[2]);
}

$hasLibDelQset = false;
foreach ($indexes as $cols) {
	if (array_slice($cols, 0, 3) === array('libid', 'deleted', 'qsetid')) {
		$hasLibDelQset = true;
		break;
	}
}

$alters = array();
if (!$hasLibDelQset) {
	$alters[] = 'ADD INDEX `lib_del_qset` (`libid`, `deleted`, `qsetid`)';
}
if (isset($indexes['libid']) && ($indexes['libid'] === array('libid') || $indexes['libid'] === array('libid', 'deleted'))) {
	$alters[] = 'DROP INDEX `libid`';
}
if (isset($indexes['deleted']) && $indexes['deleted'] === array('deleted')) {
	$alters[] = 'DROP INDEX `deleted`';
}

if (count($alters) > 0) {
	$query = 'ALTER TABLE `imas_library_items` ' . implode(', ', $alters);
	$res = $DBH->query($query);
	if ($res === false) {
		echo "<p>Query failed: ($query) : " . implode(' ', $DBH->errorInfo()) . "</p>";
		return false;
	}
	echo '<p style="color: green;">✓ updated imas_library_items indexes (' . implode(', ', $alters) . ')</p>';
} else {
	echo '<p>imas_library_items covering index already present; skipped</p>';
}

return true;
