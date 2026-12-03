<?php
// IMathAS: signed launch scope for the sandboxed assess2 player.
//
// The sandboxed player (assess2/index.php) runs on $CFG['sandbox-domain']
// and renders untrusted, instructor-authored question content. It can only
// act through a hidden conduit iframe on the main domain, and that conduit
// only acts within the cid/aid scope signed here. (The gradebook pages,
// course/gradeallq2.php and assess2/gbviewassess.php, no longer use this:
// they run on the main domain and render questions in a sandboxed frame -
// see gradebook-isolation-plan.md.)
//
// Every page on the sandbox domain is same-origin with every other, so a
// malicious question can fetch() any sandbox page, or open one in a window
// it controls. So a scope signature must never be *minted* on the sandbox
// domain - a sandbox page only passes along a signature it was handed in
// its URL, after checking it matches its own cid/aid/uid. Signatures are
// minted only on the main domain, by:
//
//  - sandboxLaunchGate(): the main-domain hit of one of those pages. It
//    mints only for navigations a sandbox page can't have started
//    (Sec-Fetch-Site same-origin/none); anything else gets a confirmation
//    page the user has to click through. Both are served as real HTML
//    documents (not redirects) with COOP and frame-ancestors, so a sandbox
//    page can't frame them to clickjack the click, or keep a window handle
//    to read the signed URL they navigate to.
//  - sandboxLaunchUrl(): for trusted server-side redirects (LTI launches,
//    diag, the gradeallq2 save handler) that need to send the user
//    straight to the sandbox page.
//
// See security.md for the remaining limitations.

// The HMAC key. Kept in the session rather than derived from session_id(),
// so it survives session_regenerate_id().
function sandboxScopeKey(): string {
    if (empty($_SESSION['sandboxscopekey'])) {
        $_SESSION['sandboxscopekey'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['sandboxscopekey'];
}

// The scope keys each purpose is signed over. 'assess2' covers the player
// (index.php) for one assessment and one student record: uid is the
// student a teacher is viewing as, or 0 for the viewer's own record. It's
// signed (not just pinned by the conduit) because a question can read the
// page's signature and reuse it in a conduit or player URL of its own.
function sandboxScopeKeys(string $purpose): array {
    switch ($purpose) {
        case 'assess2':
            return ['cid', 'aid', 'uid'];
    }
    throw new InvalidArgumentException('Unknown sandbox scope purpose');
}

function sandboxScopeSig(string $purpose, array $scope): string {
    $parts = [$purpose];
    foreach (sandboxScopeKeys($purpose) as $key) {
        $parts[] = (string)intval($scope[$key] ?? 0);
    }
    return hash_hmac('sha256', implode('|', $parts), sandboxScopeKey());
}

function sandboxScopeSigValid(string $purpose, array $scope, $sig): bool {
    return is_string($sig) && $sig !== '' &&
        hash_equals(sandboxScopeSig($purpose, $scope), $sig);
}

// Query params for a conduit iframe src: the scope values plus sig.
function issueSandboxConduitScope(string $purpose, array $scope, ?string $sig = null): array {
    $params = [];
    foreach (sandboxScopeKeys($purpose) as $key) {
        $params[$key] = intval($scope[$key] ?? 0);
    }
    $params['sig'] = $sig ?? sandboxScopeSig($purpose, $scope);
    return $params;
}

// For a conduit page: verifies its own scope (cid/aid/uid)/sig query params,
// returning the verified scope (as strings, for the JS-side comparison) or
// null if missing/tampered with.
function verifySandboxConduitScope(string $purpose): ?array {
    $scope = [];
    foreach (sandboxScopeKeys($purpose) as $key) {
        if (!isset($_GET[$key])) {
            return null;
        }
        $scope[$key] = (string)Sanitize::onlyInt($_GET[$key]);
    }
    if (!sandboxScopeSigValid($purpose, $scope, $_GET['sig'] ?? '')) {
        return null;
    }
    return $scope;
}

// True if the current request is being served from $CFG['sandbox-domain'].
function onSandboxHost(): bool {
    global $CFG;
    if (empty($CFG['sandbox-domain'])) {
        return false;
    }
    $hostPort = preg_replace('#^https?://#i', '', rtrim($CFG['sandbox-domain'], '/'));
    return isset($_SERVER['HTTP_HOST']) && strcasecmp($_SERVER['HTTP_HOST'], $hostPort) === 0;
}

function sandboxOriginOf(string $url): string {
    $p = parse_url($url);
    if (empty($p['scheme']) || empty($p['host'])) {
        return '';
    }
    return strtolower($p['scheme']) . '://' . strtolower($p['host']) .
        (isset($p['port']) ? ':' . intval($p['port']) : '');
}

// The current request's query params, minus the launch-control ones.
function sandboxCurrentQuery(array $extra = []): array {
    $query = $_GET;
    unset($query['sbsig'], $query['saved']);
    return array_merge($query, $extra);
}

// Sandbox-domain URL for $path (relative to imasroot, e.g. '/assess2/') with
// a freshly minted signature. Only call from the main domain, from code a
// sandbox page can't steer into minting a scope of its choosing.
function sandboxLaunchUrl(string $purpose, array $scope, string $path, array $query): string {
    $query['sbsig'] = sandboxScopeSig($purpose, $scope);
    return $GLOBALS['sandboxbaseurl'] . $path . '?' . http_build_query($query);
}

// Remembers the origin(s) of the LMS framing an LTI launch, for
// sandboxFrameAncestors(). $urls are extra candidate URLs from the launch
// itself (e.g. the launch_presentation return_url). Best-effort: admins
// can list LMS origins explicitly in $CFG['frame-ancestors'].
function sandboxRecordFrameOrigins(array $urls = []): void {
    global $CFG;
    if (!empty($_SERVER['HTTP_ORIGIN'])) {
        $urls[] = $_SERVER['HTTP_ORIGIN'];
    }
    if (!empty($_SERVER['HTTP_REFERER'])) {
        $urls[] = $_SERVER['HTTP_REFERER'];
    }
    $own = [sandboxOriginOf($GLOBALS['basesiteurl'])];
    if (!empty($CFG['sandbox-domain'])) {
        $own[] = sandboxOriginOf($CFG['sandbox-domain']);
    }
    $origins = $_SESSION['sandbox_frame_origins'] ?? [];
    foreach ($urls as $url) {
        if (!is_string($url)) { continue; }
        $origin = sandboxOriginOf($url);
        if ($origin !== '' && strpos($origin, 'https://') === 0 &&
            !in_array($origin, $own, true) && !in_array($origin, $origins, true)
        ) {
            $origins[] = $origin;
        }
    }
    $_SESSION['sandbox_frame_origins'] = array_slice($origins, -10);
}

// The frame-ancestors source list for launch/confirmation pages: this site
// plus the LMS(es) it's legitimately embedded in - never the sandbox
// domain. Returns null when no policy should be sent: an LTI session whose
// LMS origin isn't known (sending 'self' alone would break the LMS iframe).
function sandboxFrameAncestors(): ?string {
    global $CFG;
    $sources = ["'self'"];
    if (!empty($CFG['frame-ancestors'])) {
        $sources = array_merge($sources, (array)$CFG['frame-ancestors']);
    }
    $sources = array_merge($sources, $_SESSION['sandbox_frame_origins'] ?? []);
    $isLti = isset($_SESSION['ltiitemtype']) || isset($_SESSION['ltirole']) ||
        isset($_SESSION['lti_user_id']);
    if (count($sources) === 1 && $isLti) {
        return null;
    }
    $sandboxOrigin = !empty($CFG['sandbox-domain']) ? sandboxOriginOf($CFG['sandbox-domain']) : '';
    $sources = array_filter(array_unique($sources), function ($s) use ($sandboxOrigin) {
        return $s !== '' && $s !== $sandboxOrigin && preg_match('/^[^\s;,]+$/', $s);
    });
    return implode(' ', $sources);
}

function sandboxSendGateHeaders(): void {
    header('Cross-Origin-Opener-Policy: same-origin');
    header('Cache-Control: no-store, no-cache, must-revalidate');
    header('X-Content-Type-Options: nosniff');
    $ancestors = sandboxFrameAncestors();
    if ($ancestors !== null) {
        header("Content-Security-Policy: frame-ancestors $ancestors", false);
    }
}

// Short human description of what a launch opens, for the confirmation
// page, so the user can see what they're agreeing to open.
function sandboxScopeDescription(string $purpose, array $scope): string {
    global $DBH;
    $stm = $DBH->prepare('SELECT ia.name,ic.name FROM imas_assessments AS ia JOIN imas_courses AS ic ON ia.courseid=ic.id WHERE ia.id=? AND ic.id=?');
    $stm->execute([intval($scope['aid'] ?? 0), intval($scope['cid'] ?? 0)]);
    $row = $stm->fetch(PDO::FETCH_NUM);
    if ($row === false) {
        return '';
    }
    $desc = sprintf(_('%s in %s'), $row[0], $row[1]);
    // Name the student a teacher would be viewing as, so a question can't
    // pass off a confirmation for another student's record as their own
    // preview. Only for teachers, and only students in this course, so the
    // page can't be used to look up names.
    $uid = intval($scope['uid'] ?? 0);
    if ($uid > 0 && isset($GLOBALS['teacherid'])) {
        $stm = $DBH->prepare('SELECT iu.LastName,iu.FirstName FROM imas_users AS iu JOIN imas_students AS istu ON istu.userid=iu.id WHERE iu.id=? AND istu.courseid=?');
        $stm->execute([$uid, intval($scope['cid'] ?? 0)]);
        $stu = $stm->fetch(PDO::FETCH_NUM);
        if ($stu !== false) {
            $desc .= ' - ' . sprintf(_('viewing as %s'), $stu[0] . ', ' . $stu[1]);
        }
    }
    return $desc;
}

// $headScript is emitted before the stylesheets, so it runs without waiting
// for them to load.
function sandboxRenderGatePage(string $title, string $bodyHtml, string $headScript = ''): void {
    global $staticroot, $coursetheme;
    sandboxSendGateHeaders();
    echo '<!DOCTYPE html><html><head><meta charset="utf-8">';
    echo $headScript;
    echo '<meta name="viewport" content="width=device-width, initial-scale=1">';
    echo '<title>' . Sanitize::encodeStringForDisplay($title) . '</title>';
    echo '<link rel="stylesheet" href="' . $staticroot . '/imascore.css?ver=102426" type="text/css">';
    if (!empty($coursetheme)) {
        $theme = str_replace(['_fw1920', '_fw1000', '_fw'], '', $coursetheme);
        echo '<link rel="stylesheet" href="' . $staticroot . '/themes/' .
            Sanitize::encodeStringForDisplay($theme) . '?v=081225" type="text/css">';
    }
    echo '</head><body><div class="mainbody" style="padding:1em;">' . $bodyHtml . '</div></body></html>';
    exit;
}

// Gate for the sandboxed assess2 pages. Call after the page's
// own access checks and before any output.
//
// - No sandbox domain configured: returns null; render as normal.
// - Main domain: never returns. Navigations a sandbox page can't have
//   started get a launch page that mints the scope and moves on to the
//   sandbox domain; anything else gets a confirmation page whose button
//   re-requests this URL as a same-origin navigation.
// - Sandbox domain: returns the verified signature (for the conduit src
//   and self-links), or redirects to the main domain to get one.
function sandboxLaunchGate(string $purpose, array $scope): ?string {
    global $CFG;
    if (empty($CFG['sandbox-domain'])) {
        return null;
    }
    $path = parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH);
    $imasroot = $GLOBALS['imasroot'] ?? '';
    if ($imasroot !== '' && strpos($path, $imasroot) === 0) {
        $path = substr($path, strlen($imasroot));
    }

    if (onSandboxHost()) {
        $sig = $_GET['sbsig'] ?? '';
        if (sandboxScopeSigValid($purpose, $scope, $sig)) {
            // keep the signed URL out of cross-origin Referers even if the
            // server's default policy is looser
            header('Referrer-Policy: strict-origin-when-cross-origin');
            return $sig;
        }
        // No (valid) signature - e.g. an old bookmark. Send it through the
        // main-domain gate, which will ask for confirmation.
        header('Location: ' . $GLOBALS['basesiteurl'] . $path . '?' . http_build_query(sandboxCurrentQuery()));
        exit;
    }

    // Main domain. Sec-Fetch-Site is 'same-origin' for a navigation started
    // by a main-domain page, 'none' for a typed URL/bookmark, 'same-site'
    // when started by a sandbox page, and 'cross-site' from elsewhere (which
    // a sandbox page can bounce through). It's missing in older browsers;
    // those are let through (see security.md).
    $site = $_SERVER['HTTP_SEC_FETCH_SITE'] ?? '';
    $trusted = ($site === 'same-origin' || $site === 'none' || $site === '');
    if ($trusted && ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET' && empty($_GET['saved'])) {
        $extra = [];
        // the pages detect the tree reader from their Referer, which this
        // extra hop replaces - carry it forward
        if (strpos($_SERVER['HTTP_REFERER'] ?? '', 'treereader') !== false) {
            $extra['treereader'] = 1;
        }
        $url = sandboxLaunchUrl($purpose, $scope, $path, sandboxCurrentQuery($extra));
        sandboxRenderGatePage(_('Loading...'),
            '<p>' . _('Loading...') . '</p>' .
            '<noscript><a href="' . Sanitize::encodeStringForDisplay($url) . '">' . _('Continue') . '</a></noscript>',
            '<script>location.replace(' . json_encode($url) . ' + location.hash);</script>'
        );
    }

    $continueUrl = $GLOBALS['basesiteurl'] . $path . '?' . http_build_query(sandboxCurrentQuery());
    $desc = sandboxScopeDescription($purpose, $scope);
    $body = '';
    if (!empty($_GET['saved'])) {
        $body .= '<p><strong>' . _('Your changes have been saved.') . '</strong></p>';
    }
    if ($desc !== '') {
        $body .= '<p>' . Sanitize::encodeStringForDisplay($desc) . '</p>';
    }
    $body .= '<p><a class="abutton primary" href="' . Sanitize::encodeStringForDisplay($continueUrl) . '">' . _('Continue') . '</a></p>';
    sandboxRenderGatePage(_('Continue'), $body);
}

// URL for assess2/index.php, for trusted server-side redirects (LTI
// launches, an LTI-limited session being returned to its assessment) where
// the cid/aid come from the verified launch or the session, never from
// anything a sandbox page controls. Mints the scope directly so the user
// doesn't hit a confirmation page: those launches arrive cross-site from
// the LMS, which the main-domain gate would otherwise refuse to mint for.
function assess2LaunchUrl($cid, $aid, array $extra = []): string {
    global $CFG;
    $query = array_merge(['cid' => intval($cid), 'aid' => intval($aid)], $extra);
    if (empty($CFG['sandbox-domain'])) {
        return $GLOBALS['basesiteurl'] . '/assess2/?' . http_build_query($query);
    }
    return sandboxLaunchUrl('assess2', $query, '/assess2/', $query);
}
