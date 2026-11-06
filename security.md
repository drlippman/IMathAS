# Security Mechanisms

The has a number of security mechanisms in place, and can
operate at a few different levels depending on your risk
scenario and preferences.

## Authentication

User logins normally require username and password. Users
have the option to enable TOTP MFA. You can require
admins enable MFA for admin actions by setting `$CFG['reqadminmfa']`.

You can allow passkeys as an alternative login method by
enabling `$CFG['allow_passkeys']` and ensuring your loginpage
includes the needed passkey login code; see `loginpage.php.dist`.

You can allow Google signin as an alternative login method by 
enabling `$CFG['allow_google_login']`, and setting the needed
id and secret in the CFG, and adding the necessary code to your
loginpage.php.

## Cross-Site Request Forgery

There are a few levels/options here, depending on your need.

- Default: No CSRFP protection. This is useful for testing and 
  development

- Basic: Enable `$CFG['use_csrfp']`. This uses CSRF tokens to 
  prevent forged cross-site POST requests. 

- Advanced: Since the system allows question writers to write 
  raw HTML and Javascript, there is the potential for a 
  malicious instuctor to write questions that initiate same-site
  requests. To prevent this the system can sandbox 
  question display onto a separate domain. This requires setting 
  up a second subdomain that shares a cookie with the main domain.  
  That can be www.site.com and sb.site.com with domainlevel -2, 
  or sub.site.com and sb.sub.site.com with domainlevel -3. Set
  `$CFG['base-domain']` to `https://www.site.com` and 
  `$CFG['sandbox-domain']` to `https://sb.site.com`.  Do not
  include any path in these, only protocol and domain; imasroot
  will be appended for path when needed. 

Note that even with the Advanced setup, a malicious question 
can make some post requests to question displaying pages, or 
postMessage requests through the sandboxing conduit. As much 
as possible, the scope of what it can touch is limited to 
minimize the potential impact.  

Note that if using the Advanced approach, uploads through the 
editor will stop working on legacy assessment pages (showtest, 
gb-viewasid, etc.)

Note that the file upload whitelist won't allow `.html` or `.js`
files by default if you're using a local filestore, and if 
using AWS S3, it will always use the AWS domain for those types
of files, ensuring no same-site requests are coming from
user uploaded files.

For testing on a development server, you can likely use
`http://www.test.localhost` and `http://sb.test.localhost` for 
your main and sandbox domains, with 
`$CFG['GEN']['domainlevel'] = -2` to set the cookie as 
`.test.localhost`.

## XSS

User input is sanitized on input and output, including running
HTML through htmlawed. The exception is question text authored
by instructors, which can be raw html and allow scripting.  
See above for how to mitigate the risk associated with this.

## Rate Limiting

You can set `$CFG['GEN']['ratelimit']` a number of seconds (like 0.2) 
to limit the rate at  which pages can be accessed/refreshed.

## Embed pages

Set `$CFG['GEN']['embedsecret']` to define a signature secret for
public embedded question pages.