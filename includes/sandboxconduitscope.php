<?php
// IMathAS: signs the cid/aid/uid scope a sandbox conduit iframe (see
// course/gradeallq2_conduit.php, assess2/index_conduit.php,
// assess2/gbviewassess_conduit.php) is allowed to act within, so the *real*,
// trusted top-level page render can hand it to the conduit directly in its
// URL. The sandboxed pages (gradeallq2.php/index.php/gbviewassess.php)
// render untrusted, instructor-authored question content in the same JS
// realm as their own page chrome, so a malicious question can already call
// sandboxAjax() (or rewrite the conduit iframe's src directly) with any
// cid/aid/uid it likes - the conduit verifies the signature itself below
// rather than trusting the query string, so it gains nothing: it can't
// produce a valid signature for a cid/aid/uid the trusted page didn't
// actually sign.


function sandboxConduitScopeMessage(array $scope): string {
    return ($scope['cid'] ?? '') . '|' . ($scope['aid'] ?? '') . '|' . ($scope['uid'] ?? '') . '|' . ($scope['qid'] ?? '');
}

// Returns the query params (cid, aid, uid if given, sig) to append to the
// conduit's iframe src.
function issueSandboxConduitScope(array $scope): array {
    $params = ['cid' => $scope['cid'], 'aid' => $scope['aid']];
    if (isset($scope['uid'])) {
        $params['uid'] = $scope['uid'];
    }
    if (isset($scope['qid'])) {
        $params['qid'] = $scope['qid'];
    }
    $params['sig'] = hash_hmac('sha256', sandboxConduitScopeMessage($scope), session_id());
    return $params;
}

// Verifies the current request's cid/aid/uid/sig query params against this
// session's signing key, returning the verified scope, or null if missing/
// tampered with.
function verifySandboxConduitScope(): ?array {
    if (!isset($_GET['cid'], $_GET['aid'], $_GET['sig'])) {
        return null;
    }
    $scope = [
        'cid' => Sanitize::onlyInt($_GET['cid']),
        'aid' => Sanitize::onlyInt($_GET['aid']),
    ];
    if (isset($_GET['uid'])) {
        $scope['uid'] = Sanitize::onlyInt($_GET['uid']);
    }
    if (isset($_GET['qid'])) {
        $scope['qid'] = Sanitize::onlyInt($_GET['qid']);
    }
    $expected = hash_hmac('sha256', sandboxConduitScopeMessage($scope), session_id());
    if (!hash_equals($expected, (string)$_GET['sig'])) {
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
