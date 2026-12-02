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
  will be appended for path when needed. Set both, and keep
  `$CFG['use_csrfp']` enabled: the sandbox relies on CSRF tokens.

  If the site is embedded in an LMS via LTI, also set
  `$CFG['frame-ancestors']` to the LMS origins that frame it, e.g.
  `['https://*.instructure.com', 'https://moodle.myschool.edu']`
  (CSP `frame-ancestors` sources; never include the sandbox domain).
  See "Sandbox launch scope" below.

Note that even with the Advanced setup, a malicious question 
can make some post requests to question displaying pages, or 
postMessage requests through the sandboxing conduit. As much 
as possible, the scope of what it can touch is limited to 
minimize the potential impact.  

### Sandbox launch scope

The assess2 player (`assess2/index.php`) only acts through a
conduit on the main domain, limited to one assessment. That scope
is signed, and
signatures are only issued on the main domain, never by a sandbox
page, since a malicious question can fetch or open any sandbox
page. Links to these pages go to the main domain, which issues the
signature and moves on to the sandbox domain, but only for
navigations started by a main-domain page or typed by the user
(`Sec-Fetch-Site`). Anything else, such as a link from a sandbox
page or another site, gets a "Continue" confirmation page instead.
LTI launches issue the signature directly.

The launch and confirmation pages send `frame-ancestors` (this site,
`$CFG['frame-ancestors']`, and LMS origins recorded from LTI
launches) and `Cross-Origin-Opener-Policy`, so a sandbox page can't
frame them to trick a click, or keep a window handle to read the
signed URL. If an LTI session's LMS origin can't be determined and
`$CFG['frame-ancestors']` isn't set, no `frame-ancestors` is sent,
so the LMS iframe keeps working, but without that protection.

Known limits:
- Within one assessment, a malicious question can act on any
  student's record that the viewer can.
- Browsers that don't send `Sec-Fetch-Site` (e.g. Safari before
  16.4) are always given the signature without confirmation.
- Inside an LMS iframe a question can still navigate its own frame
  to a confirmation page for another assessment; it only gets that
  scope if the user clicks Continue, so the page names the
  assessment and course.
- The legacy pages (showtest, gb-viewasid, gradeallq, testquestion,
  etc.) share one session-wide `questionview` token that page
  script can read, so a question on one of them can act on any of
  those pages for anything the viewer can access. The legacy
  gradebook pages (gb-viewasid, gradeallq, gb-rescoreq) are limited
  further: on the sandbox domain they only answer page loads
  (`Sec-Fetch-Dest` document or iframe), so script can't `fetch()`
  them. They can still be read through a hidden same-origin iframe,
  since that can't be told apart from an LMS embedding them. That
  only exposes legacy (v1) assessment data, which newer courses
  don't have. A teacher acting as a student in a legacy assessment
  (`showtest.php?actas=`) has to start it from a top-level page,
  so question script can't start it to change a student's scores.
  Browsers without `Sec-Fetch-Dest` aren't checked.

### Gradebook question frame

The gradebook pages `course/gradeallq2.php` and
`assess2/gbviewassess.php` run on the main domain and keep student
names, scores, feedback and saving there. The question content
(student answers, shown work, other tries) renders in a single
sandboxed iframe on the sandbox domain (`assess2/qrender.php`),
which gets only anonymous render data by `postMessage`: no names,
no token, and no way to save. Question script can see the answers
in that frame, but not whose they are, and can't change scores.

The frame page sends a `connect-src` CSP that excludes the main
domain. If questions need to `fetch()` from another host, add it
to `$CFG['qrender-connect-src']` (array of CSP host sources).
Image, script and embed loads are not restricted.

To check this after changes, use the hostile question in
`tests/hostile-question.html` (instructions at its top). Its
script tries each of the following and reports PASS/FAIL. Expected
results, in the frame (gradeallq2, gbviewassess):

| Attempt | Expected |
|---|---|
| Read the parent page, or the top page's URL | Blocked (cross-origin) |
| `window.open`, form submit | Blocked (frame sandbox: no popups, no forms) |
| Navigate the top page | Blocked (no `allow-top-navigation`) |
| Navigate the frame itself to another site | Blocked (page's `frame-src`) |
| Click a link in the question | Page asks first, showing the URL |
| `fetch()` main-domain endpoints | Blocked (frame's `connect-src`) |
| `fetch()` question-scope endpoints or default pages on the sandbox domain | 403 |
| `fetch()` CSRF-skipping pages (e.g. `ltihome.php`) on the sandbox domain | 403 unless the page sets `$init_sandbox_ok` |
| `fetch()` legacy gradebook pages | 403 (navigation only) |
| Hidden iframe: gb-viewasid `asid=new` on a new-format assessment | "Invalid assessment ID" |
| Hidden iframe: showtest `actas=` | "Please open this page in its own tab." |
| Forged messages to the page (huge height, fake save, bad ids, link spam, popup overlay) | Ignored or clamped; no link prompt unless the user just clicked (browsers without `navigator.userActivation`: at most one) |
| general.js's generic iframe messages (`lti.frameResize`, `imathas.update`) | Ignored from the question frame |
| Read the session cookie | Not visible (httponly) |

Known gaps, by design: the frame can read legacy (v1) gradebook
pages through a same-origin iframe; it can make blind `<img>`/iframe
requests like any website (GET-triggered writes need separate CSRF
hardening); and WebRTC/DNS-prefetch channels aren't restricted.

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
HTML through htmlawed. Some question writing capabilities require
question text authored by instructors to allow scripting. To enable
this, set `$CFG['allow-question-script'] = true;`.
See the sandbox approach above for how to mitigate the risk associated with this.

## Rate Limiting

You can set `$CFG['GEN']['ratelimit']` a number of seconds (like 0.2) 
to limit the rate at  which pages can be accessed/refreshed.

## Embed pages

Set `$CFG['GEN']['embedsecret']` to define a signature secret for
public embedded question pages.