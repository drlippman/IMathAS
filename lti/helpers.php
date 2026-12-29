<?php

if (isset($GLOBALS['CFG']['hooks']['lti'])) {
    require_once $GLOBALS['CFG']['hooks']['lti'];
    /**
     * see ltihooks.php.dist for details
     */
}

/**
 * Return a standardized role value based on an array of roles provided by the
 * LMS
 *
 * @param  array  $roles  roles array provided by the LMS
 * @return string  'Learner' or 'Instructor'
 */
function standardize_role(array $roles): string {
  $contextPriorities = [
    'membership'=>3,
    'institution'=>2,
    'system'=>1
  ];
  $instructorRoles = ['Administrator','Faculty','Instructor','ContentDeveloper'];
  $currentRole = 'Learner';
  $currentPriority = 0;
  foreach ($roles as $role) {
    if (in_array($role, $instructorRoles)) {
      $currentRole = 'Instructor';
      $currentPriority = 1;
    } else if (preg_match('~http://purl.imsglobal.org/vocab/lis/v2/(membership|institution|system)(/person)?(#|/)(\w+)~', $role, $m)) {
      if ($contextPriorities[$m[1]] == $currentPriority && in_array($m[4], $instructorRoles)) {
        // if the LMS sent two roles at same level, use the Instructor one
        $currentRole = 'Instructor';
      } else if ($contextPriorities[$m[1]] > $currentPriority) {
        $currentPriority = $contextPriorities[$m[1]] ;
        if (in_array($m[4], $instructorRoles)) {
          $currentRole = 'Instructor';
        } else {
          $currentRole = 'Learner';
        }
      }
    }
  }
  return $currentRole;
}

/**
 * Parses the launch data to find the user's name, if provided
 * @param  array  $data launch data
 * @return false|array of (firstname,lastname)
 */
function parse_name_from_launch(array $data) {
  if (!empty($data['given_name']) || !empty($data['family_name'])) {
    $first = $data['given_name'];
    $last = $data['family_name'];
    return array($first,$last);
  } else if (!empty($data['name'])) {
    $last = $data['name'];
    return array('',$last);
  } else {
    return false;
  }
}

/**
 * Parse target link to determine what it's pointing to
 * @param  string   $targetlink  the target_link_uri the LMS provided
 * @param  Database $db
 * @return array  ('type'=>, 'refcid'=> ) and possibly others
 */
function parse_target_link(string $targetlink, \IMSGlobal\LTI\Database $db): array {
  $linkquery = parse_url($targetlink, PHP_URL_QUERY);
  if ($linkquery === null) {
    return [];
  }
  parse_str($linkquery, $param);

  if (!empty($param['refaid'])) {
    $sourcecid = $db->get_course_from_aid($param['refaid']);
    // if sourcecid is null, then original assess was deleted;
    // we'll try to work around it. If sourcecid is defined but
    // doesn't match, log it and use the authoritative DB courseid.
    if ($sourcecid !== null && isset($param['refcid']) && $sourcecid != $param['refcid']) {
      $stm = $GLOBALS['DBH']->prepare("INSERT INTO imas_log (time,log) VALUES (?,?)");
      $stm->execute([time(), "Inconsistent refcid on $targetlink"]);
    }
    $refcid = ($sourcecid !== null) ? $sourcecid : ($param['refcid'] ?? null);
    $out = ['type'=>'aid', 'refaid'=>$param['refaid'], 'refcid'=>$refcid];
  } else if (!empty($param['refblock'])) {
    $out = ['type'=>'block', 'refblock'=>$param['refblock'], 'refcid'=>$param['refcid']];
  } else if (!empty($param['custom_place_aid']) || !empty($param['place_aid'])) {
    // must come before the refcid-only check, since cc exports include
    // refcid alongside custom_place_aid
    $refaid = !empty($param['custom_place_aid']) ? $param['custom_place_aid'] : $param['place_aid'];
    $refcid = $db->get_course_from_aid($refaid);
    if ($refcid === null && !empty($param['refcid'])) {
      // original assessment was deleted; fall back to the course id in the link
      $refcid = $param['refcid'];
    }
    $out = ['type'=>'aid', 'refaid'=>$refaid, 'refcid'=>$refcid];
  } else if (!empty($param['refcid'])) {
    $out = ['type'=>'course', 'refcid'=>$param['refcid']];
  } else if (function_exists('lti_parse_target_link')) {
    $out = lti_parse_target_link($targetlink);
  } else {
    $out = array();
  }
  return $out;
}

/**
 * Whether local HTTP/localhost LTI endpoints are explicitly allowed for development.
 * Never derived from the client-controlled HTTP_HOST header.
 */
function lti_is_local_dev(): bool {
  return !empty($GLOBALS['CFG']['LTI']['allow_localhost'])
    || (function_exists('isDevEnvironment') && isDevEnvironment());
}

/**
 * Validate a browser-facing return URL (redirect or form action).
 * Requires https:// (or http://localhost only when explicitly allowed for local dev).
 */
function lti_is_safe_return_url($url): bool {
  if (!is_string($url) || trim($url) === '') {
    return false;
  }
  $parts = parse_url(trim($url));
  if ($parts === false || empty($parts['scheme']) || empty($parts['host'])) {
    return false;
  }
  if (isset($parts['user']) || isset($parts['pass'])) {
    return false;
  }
  $scheme = strtolower($parts['scheme']);
  if ($scheme === 'https') {
    return true;
  }
  if ($scheme === 'http' && strtolower($parts['host']) === 'localhost' && lti_is_local_dev()) {
    return true;
  }
  return false;
}

/**
 * Validate a server-side outbound URL against SSRF.
 * Requires https:// (or http://localhost only when explicitly allowed for local dev),
 * no embedded credentials, and all resolved DNS A/AAAA IPs must be public.
 */
function lti_is_safe_url($url): bool {
  if (!lti_is_safe_return_url($url)) {
    return false;
  }
  $parts = parse_url(trim($url));
  $host = trim($parts['host'], '[]');
  if (strtolower($host) === 'localhost' && lti_is_local_dev()) {
    return true;
  }
  $ips = [];
  if (filter_var($host, FILTER_VALIDATE_IP)) {
    $ips[] = $host;
  } else {
    $records = @dns_get_record($host, DNS_A | DNS_AAAA);
    if (is_array($records)) {
      foreach ($records as $rec) {
        if (!empty($rec['ip'])) {
          $ips[] = $rec['ip'];
        } else if (!empty($rec['ipv6'])) {
          $ips[] = $rec['ipv6'];
        }
      }
    }
    if (empty($ips)) {
      $resolved = @gethostbynamel($host);
      if (is_array($resolved)) {
        $ips = $resolved;
      }
    }
  }
  if (empty($ips)) {
    return false;
  }
  foreach ($ips as $ip) {
    if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
      return false;
    }
  }
  return true;
}
