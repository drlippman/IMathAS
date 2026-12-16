# Security Mechanisms

The system has a number of security mechanisms in place, and can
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

## XSS

User input is sanitized on input and output, including running
HTML through htmlawed.

### Question scripts

Questions are written by instructors, and some question capabilities
need scripting (javascript and unsanitized HTML). Three settings control
what a question may do, based on its owner. Each is `true`, `false`, or
an array of the owner user ids it's true for.

- `$CFG['allow-question-script']` (default `true`): the question may
  use scripts. When allowed and the question contains scripts, it will 
  be displayed in a sandboxed iframe unless the option below is used. 
  Where script is not allowed, the question's output is
  sanitized and shown on the page: scripts and event handlers are
  removed, as are ids that look like ones the system generates (answer
  inputs, question wrappers, page layout); other ids are kept, so the
  question's CSS can use them. The reserved ids are listed in
  `imas_question_id_allowed` in `includes/htmLawed.php`. jsxgraph boards
  still work: each runs in its own sandboxed iframe
  (`assess2/jsxframe.php`), which gets the same origin as question
  frames (below): the sandbox domain's, if one is set, or else an
  opaque origin.

- `$CFG['allow-question-script-unsandboxed']` (default `false`): the
  question's scripts run directly on the page, unsanitized and not
  sandboxed. Meant for an array of trusted authors' user ids. Setting it
  to `true` does this for everyone, which lets any question writer run
  script as any user who views their questions; not recommended. An
  owner it's on for may use scripts even if `allow-question-script`
  doesn't include them.

- `$CFG['allow-question-style']` (default `true`): the question may use
  `<style>` blocks. Their rules are rewritten to apply only inside the
  question. Where it's not allowed, style blocks are removed.

  The CSS is rebuilt by `assess2/questions/CssScoper.php` rather than
  edited: it parses the CSS as a browser would and writes out only the
  rules it understood, each scoped under the question's wrapper. That keeps
  style rules, `@media`, `@supports`, `@container` and `@layer` blocks,
  and `@keyframes`. `html`, `body` and `:root` mean the question's
  wrapper. Everything else is dropped: `@import`, `@font-face` and other
  at-rules, rules nested in other rules, and selectors that reach the
  wrapper's siblings. The rules can still load images by URL, and style
  anything inside the question, as inline `style` attributes can.

  For a question on the page (not in the sandbox, and not an owner
  allowed scripts on the page), declarations are filtered as inline
  `style` attributes are: `position` other than `static`, `relative` or
  `absolute`, `z-index` above 10, `position-*`, `anchor-*` and `offset*`
  properties, custom properties (`--*`), and `var()` and `attr()` are
  dropped, in rules and in `@keyframes`, so the question can't cover the
  rest of the page.

  Keyframes are renamed to be the question's own, along with the
  `animation` declarations that use them, so they can't replace others
  on the page. They keep their names in the question sandbox, where the
  question has the page to itself and its scripts may set animations by
  name.

  In a sanitized question the blocks are also taken out before
  sanitizing and put back after, at the start of the question, without
  their attributes (other than `media`).

So by default the **question sandbox** is used: a question whose content
uses scripts (script tags, `on*` handlers, `javascript:` URLs) is shown
in a sandboxed iframe instead of on the page. Other questions are
sanitized and shown on the page as usual. Detection only needs to find
scripts that are meant to run: anything it misses is removed by the
sanitizer, not run on the page.

#### How the question sandbox works

The page gets a placeholder holding the question's HTML and params
(as data, never parsed as HTML on the page), plus hidden inputs
mirroring the question's answer inputs. `javascript/AMhelpers2.js`
turns the placeholder into an iframe running `assess2/qframe.php`,
with `sandbox="allow-scripts allow-popups allow-popups-to-escape-sandbox allow-modals"`,
and sends it the question by `postMessage`. `javascript/qsandboxframe.js`
in the frame renders the question and runs its scripts, and keeps the
page's mirror inputs up to date. The page submits those as usual. Before
submitting, the page asks the frame for its final values, which runs any
pre-submit callbacks the question registered.

The frame page needs no login and has nothing of its own to protect:
it only knows what the page sends it. Display preferences go in its
URL. It runs whatever HTML it's sent, so it sends a
`Content-Security-Policy: sandbox` header: the browser sandboxes it
however it's loaded, not only when the page frames it with a sandbox
attribute. With a sandbox domain set, it's only served from that domain. The frame's URL and origin come from the page's own config
(`header.php`), never from the placeholder, so a question writer who
forges a placeholder in a sanitized question only gets their content
run in a sandboxed frame.

The equation editor's palette is shown by the page, not the frame, so
the page's layout can't clip it: the frame tells the page where the
focused field is and its entry settings, and the page sends palette
actions back. The page builds the palette from those settings itself,
after checking them, never from HTML the frame sends.

The page treats everything from the frame as untrusted: messages must
come from a known frame and origin, can only set the mirror inputs of
that frame's own question, and are size limited. The generic message
handlers in `general.js` and `assess2supp.js` (frame resizing by
element id, setting answer box values) ignore messages from question
frames.

The frame's origin:

- By default the frame has an opaque origin (no `allow-same-origin`).
  It can't read the site's cookies, storage or pages, and requests it
  makes are cross-origin. Questions can't use `localStorage` there.
  Loading MathJax 4 from this server (`$CFG['GEN']['uselocaljs']`) and
  web fonts needs `Access-Control-Allow-Origin` on js/json/font files;
  the included `.htaccess` sets this. Set the equivalent on other web
  servers.

  Browsers may log a warning that a frame with both `allow-scripts` and
  `allow-same-origin` can escape its sandbox. That's when the frame is
  same-origin with the page that frames it, which this setup never allows.
  
  Some features may work differently or not at all in an opaque origin 
  frame. Geogebra will not load. The text editor will be put in inline 
  mode.

- If `$CFG['sandbox-domain']` is set (like `https://sb.site.com`;
  protocol and domain only, `$imasroot` is added), the frame is served
  from that domain with `allow-same-origin`, so questions can use
  `localStorage` (shared by all questions on that domain). Since every
  frame there has the same origin, script in one can reach the others on
  the same page (sandboxed questions and jsxgraph boards alike), and so
  change another sandboxed question's answers. Browsers also don't cache
  what an opaque-origin frame loads, so this domain makes frames load
  faster. Point the
  domain at this same install. `init.php` refuses every page on that
  domain except the frame pages (`assess2/qframe.php`,
  `assess2/jsxframe.php`), since question script there can make
  same-origin requests to it, with any cookies the browser sends. It
  must be a different host than the one users reach the site on: that
  host would only serve the frame page.

  For the best isolation, use a different registrable domain than the
  site's (`site-sandbox.com` for `www.site.com`). If the sandbox domain
  is instead another subdomain of the site's domain (`sb.site.com`), set
  `$CFG['GEN']['domainlevel'] = 'host'`. That makes the session cookie a
  `__Host-` cookie, which does two things. The cookie is only sent to
  the site's exact host, so not to the sandbox domain. And question
  script on the sandbox domain can't replace it: script on `sb.site.com`
  can set cookies for all of `site.com`, which the site would otherwise
  accept as its own session cookie, letting a question put the viewer in
  a session the question's writer controls. A numeric `domainlevel` that
  leaves the sandbox domain out only does the first of these.  Also be
  sure `$basesiteurl` (or `$GLOBALS['basesiturl']`) is a static URL 
  using the main site host, not something constructed from HTTP_HOST.

Files: the frame has no session, so it can't load private files
(`getfile.php`) with the viewer's usual signed URLs. In HTML sent to the
frame, those are re-signed with a short-lived signature (6 hours) that
`getfile.php` accepts without a session. Essay editor uploads in the
frame go through the page, which has the session, and come back with the
same kind of URL. When an essay is saved, these URLs are turned back into
stored form, as usual. Files from file upload answers go to the page as
copies, and the page submits them.

What the question sandbox does not cover:

- Script in a sandboxed question can do anything with its own question:
  read the student's answers to it, set them, or submit it. That's the
  same control the question writer has over the question anyway. That
  includes files: it can upload files to the student's files for the
  assessment through the essay editor, and read files shown in the
  question, or send their session-less URLs elsewhere, where they work
  until they expire.
- Like any website, the frame can make blind cross-site requests, such
  as `<img>` loads or form posts; CSRF protection (`$CFG['use_csrfp']`)
  is what stops those from changing anything.
- Print views and the legacy (v1) assessment player don't use the
  sandbox: print views show the sanitized question, and the legacy
  player shows questions unsanitized.
- In the frame, the essay editor's file manager (browsing previously
  uploaded files) is turned off; uploading new files works.

## Rate Limiting

You can set `$CFG['GEN']['ratelimit']` a number of seconds (like 0.2)
to limit the rate at which pages can be accessed/refreshed.

## Embed pages

Set `$CFG['GEN']['embedsecret']` to define a signature secret for
public embedded question pages.

## Cross-Site Request Forgery

Enable `$CFG['use_csrfp']` to use CSRF tokens to prevent forged
cross-site POST requests. Keep this enabled if question scripts are
allowed, sandboxed or not.

Note that the file upload whitelist won't allow `.html` or `.js`
files by default if you're using a local filestore, and if
using AWS S3, it will always use the AWS domain for those types
of files, ensuring no same-site requests are coming from
user uploaded files.
