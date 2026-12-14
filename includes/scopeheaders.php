<?php
// IMathAS: security headers backing up the CSRF token scopes
//
// CSRF tokens are scoped (see csrfp/simplecsrfp.php): pages that render
// untrusted (instructor-authored) question code only ever hold a 'question'
// token, and admin actions need an 'admin' token. Script in a question page
// runs on our origin, so it can always read a default-scope token (by loading
// a default-scope page in an iframe, say); the admin token is what must stay
// out of its reach. These headers, sent on admin-scope pages, close off the
// ways script could get at an admin page's DOM:
//
//  frame-ancestors 'none' keeps script from loading an admin page in a
//    (same-origin) iframe and reading its DOM.
//  Cross-Origin-Opener-Policy leaves an admin page opened with window.open()
//    with no link back to the page that opened it.
//
// Fetching an admin page from script is handled in csrfp: the admin token is
// only rendered into top-level page loads (see withholdToken), and browsers
// that don't say what kind of request it is never get one.
//
// Called from validate.php, with the page's $init_csrfp_scope.

/**
 * admin/actions.php actions (and the admin/forms.php pages that submit them)
 * that need an 'admin' token. The rest (course settings, course delete,
 * remove self as co-teacher, ...) are used by teachers, often inside an LMS
 * iframe, so they stay in the default scope.
 */
function adminScopeActions(): array {
    return ['chgrights', 'newadmin', 'deladmin', 'resetpwd', 'anonuser',
        'deloldusers', 'listgroups', 'addgroup', 'modgroup', 'mergegroups',
        'delgroup', 'listltidomaincred', 'modltidomaincred', 'delltidomaincred',
        'listfedpeers', 'modfedpeers', 'delfedpeers', 'removediag', 'entermfa'];
}

function sendScopeSecurityHeaders(string $scopeList): void {
    if (headers_sent()) {
        return;
    }
    $primary = trim(explode(',', $scopeList)[0]);
    if ($primary === 'admin') {
        sendAdminScopeHeaders();
    }
}

function sendAdminScopeHeaders(): void {
    // Note frame-ancestors checks every ancestor, so admin-scope pages can't
    // be used inside an LMS iframe either.
    header("Content-Security-Policy: frame-ancestors 'none'");
    header('X-Frame-Options: DENY');
    header('Cross-Origin-Opener-Policy: same-origin');
}
