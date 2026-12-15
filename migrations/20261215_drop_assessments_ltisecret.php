<?php

// Drop unused imas_assessments.ltisecret column.
// aid_### LTI 1.1 keys use the course's ltisecret for both launch and grade passback.

$chk = $DBH->query("SHOW COLUMNS FROM `imas_assessments` LIKE 'ltisecret'");
if ($chk && $chk->fetch() !== false) {
    $query = 'ALTER TABLE `imas_assessments` DROP COLUMN `ltisecret`';
    $res = $DBH->query($query);
    if ($res === false) {
        echo "<p>Query failed: ($query) : " . implode(' ', $DBH->errorInfo()) . "</p>";
        return false;
    }
}

echo '<p style="color: green;">✓ dropped imas_assessments.ltisecret</p>';

return true;
