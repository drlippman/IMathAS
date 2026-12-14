<p style='color: red;'>System behavior change - config.php change may be needed.</p>
<p>Previously, instructors could write questions that include javascript and
    unsanitized HTML, which ran directly on the page. Now, by default,
    questions that use scripts are shown in a sandboxed iframe, isolated
    from the rest of the page; other questions are passed through a
    sanitizer. See security.md for details, including the optional
   <code>$CFG['sandbox-domain']</code>.</p>
<p>These config.php settings change that. Each can be <code>true</code>,
   <code>false</code>, or an array of question authors' user ids.</p>
<ul>
 <li><code>$CFG['allow-question-script']</code> (default true): set to false,
   or an array of user ids, to remove scripts from all, or all other
   authors', questions.</li>
 <li><code>$CFG['allow-question-script-unsandboxed']</code> (default false):
   set to an array of trusted authors' user ids to run their questions'
   scripts directly on the page, or to <code>true</code> to restore the old
   behavior for everyone (not recommended). This applies even to authors
   <code>$CFG['allow-question-script']</code> doesn't allow scripts for.</li>
 <li><code>$CFG['allow-question-style']</code> (default true): set to false,
   or an array of user ids, to remove <code>&lt;style&gt;</code> blocks from
   all, or all other authors', questions.</li>
</ul>
<?php
return true;
?>
