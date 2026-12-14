<?php
// code is adapted from IMS-DEV sample code
// on code.google.com/p/ims-dev
require_once  'OAuth.php';

/**
 * A Trivial store for testing - no support for tokens
 */
class IMathASLTIOAuthDataStore extends OAuthDataStore {

    function lookup_consumer($consumer_key) {
        global $DBH;
        if (isset($GLOBALS['LTImode']) && $GLOBALS['LTImode']=="consumer") {
        	$stm = $DBH->prepare("SELECT secret FROM imas_external_tools WHERE ltikey=:ltikey");
        	$stm->execute(array(':ltikey'=>$consumer_key));
          $secret = $stm->fetchColumn(0);
        	if ($secret === false) {
        		return NULL;
        	}
        	$consumer = new OAuthConsumer($consumer_key,$secret);
		      return $consumer;
        }

        if (!is_string($consumer_key) || $consumer_key === '' || preg_match('/[:%\\\\\s]/', $consumer_key)) {
            return NULL;
        }

      	$keyparts = explode('_',$consumer_key);

      	if (in_array($keyparts[0], ['cid','placein','LTIkey','aid'])) {
      		if (!isset($keyparts[1]) || !ctype_digit($keyparts[1]) ||
      			count($keyparts) > 3 ||
      			(isset($keyparts[2]) && !in_array($keyparts[2], ['0', '1'], true))
      		) {
      			//course/assessment id must be purely numeric; MySQL would otherwise
      			//accept things like "123%" or "123abc" as id 123
      			return NULL;
      		}
      	} else if ($keyparts[0] === 'sso') {
      		if (empty($keyparts[1]) || count($keyparts) > 3 ||
      			(isset($keyparts[2]) && !in_array($keyparts[2], ['0', '1'], true))
      		) {
      			return NULL;
      		}
      	}

      	if ($keyparts[0]=='cid' || $keyparts[0]=='placein' || $keyparts[0]=='LTIkey') {
      		$stm = $DBH->prepare("SELECT ltisecret FROM imas_courses WHERE id=:id");
      		$stm->execute(array(':id'=>$keyparts[1]));
      	} else if ($keyparts[0]=='aid') {
      		$keyparts[1] = intval($keyparts[1]);
      		$query = "SELECT ic.ltisecret FROM imas_courses AS ic JOIN imas_assessments AS ia ON ";
      		$query .= "ic.id=ia.courseid WHERE ia.id=:id";
      		$stm = $DBH->prepare($query);
      		$stm->execute(array(':id'=>$keyparts[1]));
      	} else if ($keyparts[0]=='sso') {
      		$stm = $DBH->prepare("SELECT password,rights,groupid FROM imas_users WHERE SID=:SID AND (rights=11 OR rights=76 OR rights=77)");
      		$stm->execute(array(':SID'=>$keyparts[1]));
      	} else {
      		$stm = $DBH->prepare("SELECT password,rights,groupid FROM imas_users WHERE SID=:SID AND (rights=11 OR rights=76 OR rights=77)");
      		$stm->execute(array(':SID'=>$keyparts[0]));
      	}
      	$row = $stm->fetch(PDO::FETCH_NUM);
      	if ($row !== false) {
          $secret = $row[0];
      		if ($keyparts[0]=='cid' || $keyparts[0]=='aid' || $keyparts[0]=='placein' || $keyparts[0]=='LTIkey') {
      			$rights = 11;
      			$groupid = 0;
      		} else {
            $rights = $row[1];
            $groupid = $row[2];
      		}
      		if ($secret=='') {
      			//if secret isn't set, don't use blank as secret
      			return NULL;
      		}
      		 $consumer = new OAuthConsumer($consumer_key,$secret, NULL,$rights,$groupid);
      		 return $consumer;
        }
        return NULL;
    }

    function lookup_token($consumer, $token_type, $token) {
        return new OAuthToken($consumer, "");
    }

    // Return NULL if the nonce has not been used
    // Return $nonce if the nonce was previously used
    function lookup_nonce($consumer, $token, $nonce, $timestamp) {
        global $DBH;
        if (empty($nonce) || !is_string($nonce)) {
            return 'empty';
        }
        $stm = $DBH->prepare("SELECT id FROM imas_ltinonces WHERE nonce=:nonce");
        $stm->execute(array(':nonce'=>$nonce));
      	$noncecol = $stm->fetchColumn(0);
      	if ($noncecol !== false) {
      		return $noncecol;
      	} else {
      		return NULL;
      	}
    }

    //records nonce and deletes out old ones; returns false if a concurrent request already recorded it
    function record_nonce($nonce) {
      global $DBH;
      if (empty($nonce) || !is_string($nonce)) {
        return false;
      }
	    $now = time();
	    $stm = $DBH->prepare("INSERT INTO imas_ltinonces (nonce,time) VALUES (:nonce, :time)");
	    $stm->execute(array(':nonce'=>$nonce, ':time'=>$now));
      $myid = $DBH->lastInsertId();
      $stm = $DBH->prepare("SELECT MIN(id) FROM imas_ltinonces WHERE nonce=:nonce");
      $stm->execute(array(':nonce'=>$nonce));
      $minid = $stm->fetchColumn(0);
      if ($minid != $myid) {
        $stm = $DBH->prepare("DELETE FROM imas_ltinonces WHERE id=:id");
        $stm->execute(array(':id'=>$myid));
        return false;
      }
        if (rand(1,100) == 1) { // don't need to run every time; run with 1% probability
	        $old = $now - 5400; //old stuff - 90 minutes
            $stm = $DBH->query("DELETE FROM imas_ltinonces WHERE time<$old"); //known INT - safe
        }
      return true;
    }

    function mark_nonce_used($request) {
	    $nonce = @$request->get_parameter('oauth_nonce');
	    return $this->record_nonce($nonce);
    }

    function new_request_token($consumer) {
        return NULL;
    }

    function new_access_token($token, $consumer) {
        return NULL;
    }
}

?>
