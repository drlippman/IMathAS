<?php
// The image uploading pages like file_manager and upload_handler need to work
// from default scope and question scope. So for those, set the 
// scope based on which domain they were called from
require_once '../includes/sanitize.php';
require_once "../config.php";
$sandboxDomain = rtrim($CFG['sandbox-domain'] ?? '', '/');
$sandboxHostPort = preg_replace('#^https?://#i', '', $sandboxDomain);
$onSandboxHost = isset($_SERVER['HTTP_HOST']) &&
    strcasecmp($_SERVER['HTTP_HOST'], $sandboxHostPort) === 0;
// Primary (issued/rendered) scope still follows the request's own domain, as
// before - but accept the *other* scope too, since these endpoints are also
// reached by conduit pages that proxy a request on behalf of the sandboxed
// side while themselves running on the main domain (e.g.
// course/gradeallq2_conduit.php holds a 'question'-scope token but calls
// upload_handler.php from the main host, which would otherwise only accept
// 'default'). Without this, that conduit-proxied call gets rejected as a
// CSRF failure despite carrying a legitimate, just-differently-scoped token.
if ($onSandboxHost) {
    $init_csrfp_scope = 'question';
} else {
    $init_csrfp_scope = 'default,question';
}