<?php

// Add user_id index to imas_passkeys
$DBH->beginTransaction();

$chk = $DBH->query("SHOW INDEX FROM `imas_passkeys` WHERE Key_name = 'user_id'");
if ($chk && $chk->fetch() === false) {
    $query = 'ALTER TABLE `imas_passkeys` ADD INDEX `user_id` (`user_id`)';
    $res = $DBH->query($query);
    if ($res === false) {
        echo "<p>Query failed: ($query) : " . implode(' ', $DBH->errorInfo()) . "</p>";
        $DBH->rollBack();
        return false;
    }
}

if ($DBH->inTransaction()) { $DBH->commit(); }
echo '<p style="color: green;">✓ add user_id index to imas_passkeys</p>';

return true;
