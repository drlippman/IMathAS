<?php
// Indexes used by lti/admin/sendzeros.php
// Each index is only added if no existing index already starts with the
// same leading columns, to avoid duplicates.

if (!function_exists('migrationHasIndexPrefix')) {
	function migrationHasIndexPrefix($DBH, $table, $cols) {
		$stm = $DBH->prepare('SELECT index_name, seq_in_index, column_name
			FROM information_schema.statistics
			WHERE table_schema = DATABASE() AND table_name = ?
			ORDER BY index_name, seq_in_index');
		$stm->execute(array($table));
		$indexes = array();
		while ($row = $stm->fetch(PDO::FETCH_NUM)) {
			$indexes[$row[0]][(int) $row[1] - 1] = strtolower($row[2]);
		}
		foreach ($indexes as $idxcols) {
			if (array_slice($idxcols, 0, count($cols)) === $cols) {
				return true;
			}
		}
		return false;
	}
}

$toadd = array(
	array('imas_assessments', array('enddate'), 'ALTER TABLE imas_assessments ADD INDEX `enddate` (`enddate`)'),
	array('imas_exceptions', array('enddate'), 'ALTER TABLE imas_exceptions ADD INDEX `enddate` (`enddate`)'),
	array('imas_section_exceptions', array('itemtype', 'enddate'), 'ALTER TABLE imas_section_exceptions ADD INDEX `type_enddate` (`itemtype`, `enddate`)'),
);

foreach ($toadd as $item) {
	list($table, $cols, $query) = $item;
	$label = $table . '(' . implode(',', $cols) . ')';
	if (migrationHasIndexPrefix($DBH, $table, $cols)) {
		echo '<p>Index on ' . $label . ' already exists; skipped</p>';
		continue;
	}
	$res = $DBH->query($query);
	if ($res === false) {
		echo "<p>Query failed: ($query) : " . implode(' ', $DBH->errorInfo()) . "</p>";
		return false;
	}
	echo '<p style="color: green;">✓ added index on ' . $label . '</p>';
}

return true;
