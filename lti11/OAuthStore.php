<?php
// IMathAS: LTI 1.1 OAuth Data Store (restricted to current key types)
// Accepts only:
//   - Course-stored keys: LTIkey_(\d+)(_[01])? (placein_(\d+)(_[01])? is treated as equivalent)
//   - College-wide keys:  imas_users.SID with rights IN (11, 76, 77)

require_once __DIR__ . '/../includes/ltioauthstore.php';

class LTI11OAuthDataStore extends IMathASLTIOAuthDataStore {

    /**
     * Look up an OAuth consumer for LTI 1.1 launches.
     * Rejects legacy key formats (cid_, aid_, sso_) and malformed keys.
     *
     * @param string $consumer_key
     * @return OAuthConsumer|null
     */
    function lookup_consumer($consumer_key) {
        global $DBH;

        if (!is_string($consumer_key) || $consumer_key === '' || preg_match('/[:%\\\\\s]/', $consumer_key)) {
            return null;
        }

        // Course-stored key: LTIkey_<courseid>[_(0|1)]; placein_<courseid>[_(0|1)] is equivalent
        if (preg_match('/^(?:LTIkey|placein)_(\d+)(?:_([01]))?$/', $consumer_key, $m)) {
            $stm = $DBH->prepare("SELECT ltisecret FROM imas_courses WHERE id=:id");
            $stm->execute(array(':id' => intval($m[1])));
            $secret = $stm->fetchColumn(0);
            if ($secret === false || $secret === '') {
                return null;
            }
            return new OAuthConsumer($consumer_key, $secret, null, 11, 0);
        }

        // Reject legacy prefixes and malformed LTIkey_/placein_ keys
        if (preg_match('/^(cid|aid|placein|sso|LTIkey)_/', $consumer_key)) {
            return null;
        }

        // College-wide key: username (SID) of a user with rights 11, 76, or 77
        $stm = $DBH->prepare("SELECT password,rights,groupid FROM imas_users WHERE SID=:SID AND (rights=11 OR rights=76 OR rights=77)");
        $stm->execute(array(':SID' => $consumer_key));
        $row = $stm->fetch(PDO::FETCH_NUM);
        if ($row === false || $row[0] === '') {
            return null;
        }

        return new OAuthConsumer($consumer_key, $row[0], null, intval($row[1]), intval($row[2]));
    }
}
