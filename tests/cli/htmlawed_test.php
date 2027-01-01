<?php
/*
 * Regression tests for the HTML sanitizer: myhtmLawed and its hooks in
 * includes/htmLawed.php, and the Sanitize methods that use them.
 * Run: php tests/cli/htmlawed_test.php [-v]
 *
 * Most of these are hostile inputs with the output they give now. If you
 * change the sanitizer on purpose, check each changed output by hand before
 * updating it here.
 */

require __DIR__ . '/testlib.php';

$CFG = ['GEN' => ['noFileBrowser' => 1]];
$userid = 5;
$imasroot = '';
require IMAS_ROOT . '/includes/sanitize.php';

// each: [input, expected output]
$sets = [];

/*
 * myhtmLawed's default mode: the style attribute filter (no fixed/sticky
 * positioning, large z-index, or indirection through custom properties),
 * URL schemes, ids, and the attributes that tie a control to a form.
 */
$sets['general'] = [
    [
        '<iframe style="position:fixed;left:0;top:0;width:100vw;height:100vh;z-index:1000;background-color:#eef" src="https://www.evil.com"></iframe>',
        '<iframe style="left:0;top:0;width:100vw;height:100vh;background-color:#eef" src="https://www.evil.com"></iframe>'
    ],
    [
        '<div style="posit&#x69;on:fixed">a</div>',
        '<div>a</div>'
    ],
    [
        '<div style="posit&#x0069;on:FIXED">a</div>',
        '<div>a</div>'
    ],
    [
        '<div style="posit&#105on:fixed">a</div>',
        '<div>a</div>'
    ],
    [
        '<div style="posit&#x69on:fixed">a</div>',
        '<div>a</div>'
    ],
    [
        '<div style="posit\ion:fixed">a</div>',
        '<div style="posit on:fixed">a</div>'
    ],
    [
        '<div style="position:-webkit-sticky; position: sticky !important">a</div>',
        '<div>a</div>'
    ],
    [
        '<div style="--p:fixed;position:var(--p)">a</div>',
        '<div>a</div>'
    ],
    [
        '<div style="position:attr(data-p type(&lt;custom-ident&gt;))" data-p="fixed">a</div>',
        '<div data-p="fixed">a</div>'
    ],
    [
        '<div style="color:red;z-index:99999">a</div>',
        '<div style="color:red">a</div>'
    ],
    [
        '<div style="font-family:&quot;x;position:fixed;y&quot;">a</div>',
        '<div style="font-family:&quot;x;y&quot;">a</div>'
    ],
    [
        '<div style="background:url(a&quot;b);position:fixed;&quot;)">a</div>',
        '<div style="background:url(a&quot;b);&quot;)">a</div>'
    ],
    [
        '<div style="position-anchor:--x;anchor-name:--y;offset-path:path(\'M0 0\')">a</div>',
        '<div>a</div>'
    ],
    [
        '<div style="position:relative;top:-500px;z-index:9999;width:100vw;height:100vh">a</div>',
        '<div style="position:relative;top:-500px;width:100vw;height:100vh">a</div>'
    ],
    [
        '<div style="transform:translateY(-500px) scale(5)">a</div>',
        '<div style="transform:translateY(-500px) scale(5)">a</div>'
    ],
    [
        '<a href="https://evil.com" style="display:block;position:absolute;inset:0">x</a>',
        '<a href="https://evil.com" style="display:block;position:absolute;inset:0">x</a>'
    ],
    [
        '<dialog open style="position:fixed">x</dialog>',
        '<dialog open="open">x</dialog>'
    ],
    [
        '<div popover id="x">x</div>',
        '<div>x</div>'
    ],
    [
        '<p>a</p><style>p{color:red}</style><p>b</p><STYLE type="text/css">p{x:y}</STYLE>c<style>unclosed{}',
        '<p>a</p><p>b</p>c'
    ],
    [
        '<svg><style>*{position:fixed}</style></svg>',
        ''
    ],
    [
        '<link rel="stylesheet" href="https://evil.com/x.css"><meta http-equiv="refresh" content="0;url=https://evil.com">ok',
        'ok'
    ],
    [
        '<base href="https://evil.com/">',
        ''
    ],
    [
        '<object data="https://evil.com"></object><embed src="https://evil.com">',
        '<object data="https://evil.com"></object><embed src="https://evil.com" />'
    ],
    [
        '<p style="font-family:&quot;Times New Roman&quot;; background:url(data:image/png;base64,AAA=)">x</p>',
        '<p style="font-family:&quot;Times New Roman&quot;; background:url(denied:data:image/png;base64,AAA=)">x</p>'
    ],
    [
        '<div style="position:relative;top:0;left:0;z-index:2"><img style="position: absolute; left:0; top:0;z-index:1;width:100%;max-width:100%" src="a.gif" alt="Normal curve" /></div>',
        '<div style="position:relative;top:0;left:0;z-index:2"><img style="position: absolute; left:0; top:0;z-index:1;width:100%;max-width:100%" src="a.gif" alt="Normal curve" /></div>'
    ],
    [
        '<span style="transform:translate(-50%,-50%);position:absolute !important;z-index:-1">lbl</span>',
        '<span style="transform:translate(-50%,-50%);position:absolute !important;z-index:-1">lbl</span>'
    ],
    [
        '<p style="text-align:center;color:#c00">a<br>b</p><img src="x.png" alt="x"><hr>',
        '<p style="text-align:center;color:#c00">a<br />b</p><img src="x.png" alt="x" /><hr />'
    ],
    [
        '<table style="table-layout:fixed;background-attachment:fixed"><tr><td>1</td></tr></table>',
        '<table style="table-layout:fixed;background-attachment:fixed"><tr><td>1</td></tr></table>'
    ],
    [
        '<a href="javascript:alert(1)">a</a>',
        '<a href="denied:javascript:alert(1)">a</a>'
    ],
    [
        '<a href="JavaScript:alert(1)">a</a>',
        '<a href="denied:JavaScript:alert(1)">a</a>'
    ],
    [
        '<a href=" javascript:alert(1)">a</a>',
        '<a href="denied:javascript:alert(1)">a</a>'
    ],
    [
        '<a href="&#106;avascript:alert(1)">a</a>',
        '<a href="denied:&#106;avascript:alert(1)">a</a>'
    ],
    [
        '<a href="java&#x09;script:alert(1)">a</a>',
        '<a href="denied:java&#x9;script:alert(1)">a</a>'
    ],
    [
        '<a href="jav&#x0A;ascript:alert(1)">a</a>',
        '<a href="denied:jav&#xa;ascript:alert(1)">a</a>'
    ],
    [
        '<a href="data:text/html,x">a</a>',
        '<a href="denied:data:text/html,x">a</a>'
    ],
    [
        '<iframe src="javascript:alert(1)"></iframe>',
        '<iframe src="denied:javascript:alert(1)"></iframe>'
    ],
    [
        '<embed src="javascript:alert(1)">',
        '<embed src="denied:javascript:alert(1)" />'
    ],
    [
        '<span style="background:url(javascript:alert(1))">s</span>',
        '<span style="background:url(denied:javascript:alert(1))">s</span>'
    ],
    [
        '<iframe src="https://evil.com/x"></iframe>',
        '<iframe src="https://evil.com/x"></iframe>'
    ],
    [
        '<a href="https://x.com/a?b=c:d">ok</a>',
        '<a href="https://x.com/a?b=c:d">ok</a>'
    ],
    [
        '<a href="/course/course.php?cid=1">ok</a>',
        '<a href="/course/course.php?cid=1">ok</a>'
    ],
    [
        '<a href="mailto:a@b.c">ok</a>',
        '<a href="mailto:a@b.c">ok</a>'
    ],
    [
        '<a href="#top">ok</a>',
        '<a href="#top">ok</a>'
    ],
    [
        '<img src="https://x.com/a.png">',
        '<img src="https://x.com/a.png" alt="image" />'
    ],
    [
        '<a href="foo.html">rel</a>',
        '<a href="foo.html">rel</a>'
    ],
    [
        '<embed type="image/svg+xml" style="width: 300px; height: 200px; vertical-align: middle; float: none;" sscr="-4,4,-5,5,1,1,1,1,1,300,200,func,(x+1)(x-2),null,0,0,,,red,2,none" alt="" />',
        '<embed type="image/svg+xml" style="width: 300px; height: 200px; vertical-align: middle; float: none;" sscr="-4,4,-5,5,1,1,1,1,1,300,200,func,(x+1)(x-2),null,0,0,,,red,2,none" alt="" />'
    ],
    [
        '<a name="questionwrap3">x</a>',
        '<a name="questionwrap3">x</a>'
    ],
    [
        '<img name="qn6" src="a.png" alt="a">',
        '<img src="a.png" alt="a" />'
    ],
    [
        '<iframe name="x" src="https://e.com/"></iframe>',
        '<iframe src="https://e.com/"></iframe>'
    ],
    [
        '<map name="foo"></map>',
        '<map name="foo"></map>'
    ],
    [
        '<div id="mytable" class="c">x</div>',
        '<div class="c">x</div>'
    ],
    [
        '<button type="submit" FORMACTION="https://e.com/" formmethod="get" formtarget="_blank" formenctype="text/plain" formnovalidate form="theform" class="b">go</button>',
        '<button type="submit" class="b">go</button>'
    ],
    [
        '<input type="text" form="qform" name="a" value="1">',
        '<input type="text" name="a" value="1" />'
    ],
    [
        '<iframe srcdoc="&lt;b&gt;" src="https://e.com/"></iframe>',
        '<iframe src="https://e.com/"></iframe>'
    ],
    [
        '<p>Find x</p><input type="text" size="20" name="qn0" id="qn0" value="" autocomplete="off" aria-label="Question 1" class="text" /><span id="p0" class="previewspan"></span> <button type=button class="btn" id="pbtn0">Preview</button><select id="shaderegions0" onchange="x()"><option value="1L">a</option></select><span class="afterquestion"></span>',
        '<p>Find x</p><input type="text" size="20" name="qn0" value="" autocomplete="off" aria-label="Question 1" class="text" /><span class="previewspan"></span> <button type="button" class="btn">Preview</button><select><option value="1L">a</option></select><span class="afterquestion"></span>'
    ],
];

/*
 * Sanitize::incomingHtml with $stricter, as for forum posts and messages:
 * iframes only from the allowed hosts, others become links; no scripts,
 * styles, forms, objects, data or aria attributes; embeds lose their src.
 */
$sets['strict'] = [
    [
        '<p>a</p><iframe src="https://www.youtube.com/embed/abc" width="560" style="position:fixed;z-index:999"></iframe><p>b</p>',
        '<p>a</p><iframe src="https://www.youtube.com/embed/abc" width="560"></iframe><p>b</p>'
    ],
    [
        '<iframe src="//www.desmos.com/calculator/x"></iframe>',
        '<iframe src="//www.desmos.com/calculator/x"></iframe>'
    ],
    [
        '<iframe src="https://evil.com/x">fallback <b>t</b></iframe>after',
        '<a href="https://evil.com/x" target="_blank" rel="noopener noreferrer">Embedded content from evil.com</a>fallback <b>t</b>after'
    ],
    [
        '<iframe src="https://youtube.com.evil.com/x"></iframe>',
        '<a href="https://youtube.com.evil.com/x" target="_blank" rel="noopener noreferrer">Embedded content from youtube.com.evil.com</a>'
    ],
    [
        '<iframe src="https://evilyoutube.com/x"></iframe>',
        '<a href="https://evilyoutube.com/x" target="_blank" rel="noopener noreferrer">Embedded content from evilyoutube.com</a>'
    ],
    [
        '<iframe src="https://www.youtube.com@evil.com/x"></iframe>',
        '<a href="https://www.youtube.com@evil.com/x" target="_blank" rel="noopener noreferrer">Embedded content from evil.com</a>'
    ],
    [
        '<iframe src="http://www.youtube.com/embed/x"></iframe>',
        '<a href="http://www.youtube.com/embed/x" target="_blank" rel="noopener noreferrer">Embedded content from youtube.com</a>'
    ],
    [
        '<iframe src="javascript:alert(1)//youtube.com"></iframe>',
        ''
    ],
    [
        '<iframe src="https://www.youtube.com/embed/x" srcdoc="&lt;script&gt;alert(1)&lt;/script&gt;"></iframe>',
        '<iframe src="https://www.youtube.com/embed/x"></iframe>'
    ],
    [
        '<iframe src="https://evil.com"><iframe src="https://www.youtube.com/embed/x"></iframe></iframe><iframe src="https://evil.com">',
        '<a href="https://evil.com" target="_blank" rel="noopener noreferrer">Embedded content from evil.com</a><iframe src="https://www.youtube.com/embed/x"></iframe><a href="https://evil.com" target="_blank" rel="noopener noreferrer">Embedded content from evil.com</a>'
    ],
    [
        '<iframe>no src</iframe>',
        'no src'
    ],
    [
        '<IFRAME SRC="https://evil.com"></IFRAME>x',
        '<a href="https://evil.com" target="_blank" rel="noopener noreferrer">Embedded content from evil.com</a>x'
    ],
    [
        '<object data="https://evil.com"><param name=a value=b>obj</object><embed src="https://evil.com"><applet code=x>ap</applet>',
        'obj<embed />ap'
    ],
    [
        '<div style="position:fixed">s</div><a href="x" onclick="y" data-x=1>l</a>',
        '<div>s</div><a href="x">l</a>'
    ],
    [
        '<p>a<iframe src="https://evil.com/x?a=1&amp;b=2" width="300">fallback</iframe>b</p>',
        '<p>a<a href="https://evil.com/x?a=1&amp;b=2" target="_blank" rel="noopener noreferrer">Embedded content from evil.com</a>fallbackb</p>'
    ],
    [
        '<iframe src="&#106;avascript:alert(1)"></iframe>',
        ''
    ],
    [
        '<iframe src="/course/x.php"></iframe>',
        ''
    ],
    [
        '<iframe srcdoc="<b>x</b>"></iframe>',
        'x"&gt;'
    ],
    [
        '<iframe src="http://a.com/&quot;onmouseover=&quot;x"></iframe>',
        '<a href="http://a.com/&quot;onmouseover=&quot;x" target="_blank" rel="noopener noreferrer">Embedded content from a.com</a>'
    ],
    [
        '<iframe src="https://www.evil.example.com/a?b=1&c=2" title="My &lt;b&gt;graph&lt;/b&gt; &quot;x&quot;"></iframe>',
        '<a href="https://www.evil.example.com/a?b=1&amp;c=2" target="_blank" rel="noopener noreferrer">My &lt;b&gt;graph&lt;/b&gt; &quot;x&quot; (evil.example.com)</a>'
    ],
    [
        '<iframe src="//site.com/x" title="Embedded iframe">Your browser does not support iframes</iframe>',
        '<a href="//site.com/x" target="_blank" rel="noopener noreferrer">Embedded content from site.com</a>Your browser does not support iframes'
    ],
    [
        '<iframe src="https://site.com/x" title="  "></iframe>',
        '<a href="https://site.com/x" target="_blank" rel="noopener noreferrer">Embedded content from site.com</a>'
    ],
    [
        '<iframe src=\'https://a.b/x\' title=\'a<script>alert(1)</script>\'></iframe>',
        '<a href="https://a.b/x" target="_blank" rel="noopener noreferrer">Embedded content from a.b</a>alert(1)\'&gt;'
    ],
    [
        '<embed type="image/svg+xml" style="width: 300px; height: 200px; vertical-align: middle; float: none;" sscr="-4,4,-5,5,1,1,1,1,1,300,200,func,(x+1)(x-2),null,0,0,,,red,2,none" alt="" />',
        '<embed type="image/svg+xml" style="width: 300px; height: 200px; vertical-align: middle; float: none;" sscr="-4,4,-5,5,1,1,1,1,1,300,200,func,(x+1)(x-2),null,0,0,,,red,2,none" alt="" />'
    ],
    [
        '<embed src="https://evil.com/x.svg" type="image/svg+xml">',
        '<embed type="image/svg+xml" />'
    ],
    [
        '<a name="qn6">x</a><img name="qn7" src="a.png" alt="a">',
        '<a name="qn6">x</a><img src="a.png" alt="a" />'
    ],
    [
        '<input type="submit" formaction="https://e.com/">',
        '<input type="submit" />'
    ],
];

// Sanitize::outgoingHtml, as for content shown on a page
$sets['outgoing'] = [
    [
        '<button form="mainform" formaction="https://evil.example/x" formmethod="post" type="submit" name="a" value="b">Check</button>',
        '<button type="submit" name="a" value="b">Check</button>'
    ],
    [
        '<input type="submit" formaction="https://evil.example/x" form="f1" value="Go">',
        '<input type="submit" value="Go" />'
    ],
    [
        '<input type="image" src="https://evil.example/i.png" formaction="https://evil.example/x">',
        '<input type="image" src="https://evil.example/i.png" />'
    ],
    [
        '<input name="qn5" value="spoof" type="hidden"><textarea name="qn1000">x</textarea><select name="qn3"><option>a</option></select>',
        '<input name="qn5" value="spoof" type="hidden" /><textarea name="qn1000" rows="10" cols="50">x</textarea><select name="qn3"><option>a</option></select>'
    ],
    [
        '<div class="qsandboxsrc" data-qsb="eyJxbiI6M30=">x</div><div class="jxgsandboxsrc" data-board="a" data-code="YQ==" hidden></div>',
        '<div class="qsandboxsrc" data-qsb="eyJxbiI6M30=">x</div><div class="jxgsandboxsrc" data-board="a" data-code="YQ==" hidden="hidden"></div>'
    ],
    [
        '<canvas data-plot3d="abc" id="foo"></canvas>',
        '<canvas data-plot3d="abc"></canvas>'
    ],
    [
        '<a href="javascript:alert(1)">a</a><a href="data:text/html,x">b</a><a href="vbscript:x" target="_top">c</a>',
        '<a href="denied:javascript:alert(1)">a</a><a href="denied:data:text/html,x">b</a><a href="denied:vbscript:x" target="_top">c</a>'
    ],
    [
        '<iframe src="https://evil.example/" srcdoc="<script>alert(1)</script>" sandbox="allow-scripts allow-same-origin" name="x" allow="camera"></iframe>',
        '<iframe src="https://evil.example/">alert(1)" sandbox="allow-scripts allow-same-origin" name="x" allow="camera"&gt;</iframe>'
    ],
    [
        '<iframe src="data:text/html,<script>alert(1)</script>"></iframe><iframe src="javascript:alert(1)"></iframe>',
        '<iframe>alert(1)"&gt;</iframe><iframe src="denied:javascript:alert(1)"></iframe>'
    ],
    [
        '<object data="https://evil.example/x.swf" type="text/html"></object><embed src="https://evil.example/x" type="text/html"><applet code="x"></applet>',
        '<object data="https://evil.example/x.swf" type="text/html"></object><embed src="https://evil.example/x" type="text/html" /><applet code="x"></applet>'
    ],
    [
        '<base href="https://evil.example/"><meta http-equiv="refresh" content="0;url=https://evil.example">',
        ''
    ],
    [
        '<svg><a xlink:href="javascript:alert(1)"><text>x</text></a><script>alert(1)</script><foreignObject><img src=x onerror=alert(1)></foreignObject></svg>',
        '<a>x</a>alert(1)<img src="x" alt="image" />'
    ],
    [
        '<math><maction actiontype="statusline#http://evil" xlink:href="javascript:alert(1)">CLICK</maction></math>',
        'CLICK'
    ],
    [
        '<img src="x" usemap="#m"><map name="m"><area href="javascript:alert(1)" shape="rect" coords="0,0,9,9"></map>',
        '<img src="x" usemap="#m" alt="image" /><map name="m"><area href="denied:javascript:alert(1)" shape="rect" coords="0,0,9,9" alt="area" /></map>'
    ],
    [
        '<details ontoggle="alert(1)" open>x</details><div style="position:fixed;top:0;left:0;z-index:9999">o</div>',
        '<details open="open">x</details><div style="top:0;left:0">o</div>'
    ],
    [
        '<span class="AM">`\href{javascript:alert(1)}{x}`</span>',
        '<span class="AM">`\href{javascript:alert(1)}{x}`</span>'
    ],
    [
        '<embed type="image/svg+xml" sscr="x" script="alert(1)" src="javascript:alert(1)">',
        '<embed type="image/svg+xml" sscr="x" script="alert(1)" src="denied:javascript:alert(1)" />'
    ],
    [
        '<a href="#" data-enlarged="1" class="dsbtn textsegment" data-tip="<img src=x onerror=alert(1)>" title="t" name="n" accesskey="x">x</a>',
        '<a href="#" data-enlarged="1" class="dsbtn textsegment">" title="t" name="n" accesskey="x"&gt;x</a>'
    ],
    [
        '<form action="https://evil.example"><input name=x></form></form><label for="qn0">l</label>',
        '<input name="x" /><label for="qn0">l</label>'
    ],
    [
        '<a href="https://evil.example" ping="https://evil.example/p" rel="opener" target="_blank">x</a>',
        '<a href="https://evil.example" ping="https://evil.example/p" rel="opener" target="_blank">x</a>'
    ],
    [
        '<video src="https://evil.example/v" poster="javascript:alert(1)" autoplay></video><audio src="x" controls></audio>',
        '<video src="https://evil.example/v" poster="denied:javascript:alert(1)" autoplay=""></video><audio src="x" controls=""></audio>'
    ],
    [
        '<div contenteditable="true" tabindex="1" hidden="until-found" popover id="p" is="x-foo">x</div><button popovertarget="p" commandfor="p" command="show-modal">b</button>',
        '<div contenteditable="true" tabindex="1" hidden="hidden" is="x-foo">x</div><button>b</button>'
    ],
    [
        '<link rel="stylesheet" href="https://evil.example/a.css"><style>@import url(https://evil.example/a.css);</style>',
        ''
    ],
    [
        '<noscript><p title="</noscript><img src=x onerror=alert(1)>"></noscript><textarea></textarea><img src=x onerror=alert(1)>',
        '<noscript><p><img src="x" alt="image" />"&gt;</p></noscript><textarea rows="10" cols="50"></textarea><img src="x" alt="image" />'
    ],
    [
        '<select><style></select><img src=x onerror=alert(1)></style></select>',
        '<select></select>'
    ],
    [
        '<!--><img src=x onerror=alert(1)>--><![CDATA[<img src=x onerror=alert(1)>]]>',
        '&lt;![CDATA[&lt;img src=x onerror=alert(1)&gt;]]&gt;'
    ],
    [
        '<input value="x" autofocus onfocus="alert(1)" pattern="x" list="dl" dirname="d"><datalist><option value="a"></datalist>',
        '<input value="x" autofocus="" pattern="x" list="dl" dirname="d" /><datalist><option value="a"></option></datalist>'
    ],
    [
        '<img src="https://evil.example/a.png" srcset="https://evil.example/b.png 2x" lowsrc="javascript:alert(1)" dynsrc="javascript:alert(1)" longdesc="javascript:alert(1)">',
        '<img src="https://evil.example/a.png" srcset="https://evil.example/b.png 2x" longdesc="denied:javascript:alert(1)" alt="image" />'
    ],
    [
        '<table background="javascript:alert(1)"><tr><td background="https://evil.example/x">a</td></tr></table>',
        '<table><tr><td>a</td></tr></table>'
    ],
    [
        '<iframe src="https://evil.example/" sandbox="allow-scripts allow-same-origin" name="x" allow="camera; microphone; geolocation; display-capture" allowfullscreen credentialless loading="lazy" csp="x" referrerpolicy="unsafe-url"></iframe>',
        '<iframe src="https://evil.example/" sandbox="allow-scripts allow-same-origin" allowfullscreen="allowfullscreen"></iframe>'
    ],
    [
        '<iframe src="/assess2/index.php?cid=1" name="top"></iframe><iframe src="//evil.example/x"></iframe>',
        '<iframe src="/assess2/index.php?cid=1"></iframe><iframe src="//evil.example/x"></iframe>'
    ],
    [
        '<map name="qn5"></map><img name="qn6" src="x"><embed name="state" src="https://e.example/"><object name="imasroot"></object><a name="cid" href="https://e.example/">x</a>',
        '<map name="qn5"></map><img src="x" alt="image" /><embed name="state" src="https://e.example/" /><object name="imasroot"></object><a name="cid" href="https://e.example/">x</a>'
    ],
    [
        '<span class="AM">`x`</span> \(\href{javascript:alert(1)}{x}\) $$\href{javascript:alert(1)}{y}$$ [tex]\href{javascript:alert(1)}{z}[/tex]',
        '<span class="AM">`x`</span> \(\href{javascript:alert(1)}{x}\) $$\href{javascript:alert(1)}{y}$$ [tex]\href{javascript:alert(1)}{z}[/tex]'
    ],
    [
        '<a href="https://evil.example" class="abutton" role="button" aria-label="Submit" tabindex="0" draggable="true" data-base="x" data-qn="3" data-x="y">Submit</a>',
        '<a href="https://evil.example" class="abutton" role="button" aria-label="submit" tabindex="0" draggable="true" data-base="x" data-qn="3" data-x="y">Submit</a>'
    ],
];

/*
 * Question writer HTML for a question whose scripts are stripped, as
 * QuestionHtmlGenerator::sanitizeWriterHtml does it: script blocks replaced,
 * then Sanitize::outgoingQuestionHtml, which keeps ids unless they look like
 * the system's own, and drops the qsandboxsrc class.
 */
$sets['question'] = [
    [
        '<svg/onload=alert(1)>',
        ''
    ],
    [
        '<svg/onload=alert(1)></svg>',
        ''
    ],
    [
        '<img/src=x/onerror=alert(1)>',
        ''
    ],
    [
        '<img/src=x onerror=alert(1)>',
        ''
    ],
    [
        '<img src="x"onerror=alert(1)>',
        '<img src="x" alt="image" />'
    ],
    [
        '<img src=\'x\'onerror=alert(1)>',
        '<img src="x" alt="image" />'
    ],
    [
        '<img src=x/onerror=alert(1) alt=a>',
        '<img src="x/onerror=alert(1)" alt="a" />'
    ],
    [
        '<div/onclick=alert(1)>t</div>',
        't'
    ],
    [
        '<a/href="javascript:alert(1)">x</a>',
        'x'
    ],
    [
        '<a/href=x/onmouseover=alert(1)>x</a>',
        'x'
    ],
    [
        '<input/value=a/onfocus=alert(1)/autofocus>',
        ''
    ],
    [
        '<p title="a"onmouseover="alert(1)">t</p>',
        '<p title="a">t</p>'
    ],
    [
        '<details/open/ontoggle=alert(1)>x</details>',
        'x'
    ],
    [
        '<math><mi/xlink:href="javascript:alert(1)">x</mi></math>',
        'x'
    ],
    [
        '<body/onload=alert(1)>',
        ''
    ],
    [
        '<video/src=x/onerror=alert(1)>',
        ''
    ],
    [
        '<iframe/src=x/onload=alert(1)></iframe>',
        ''
    ],
    [
        '<script>alert(1)</script><p id="a">x</p>',
        'Scripts Disabled<p id="a">x</p>'
    ],
    [
        "<SCRIPT type=\"module\">\nimport x from \"y\"\n</SCRIPT>after",
        'Scripts Disabledafter'
    ],
    [
        '<script>a</script b><script src="x.js">',
        'a'
    ],
    [
        '<table id="mytable" class="c"><tr><td id="cell-a_1">x</td></tr></table>',
        '<table id="mytable" class="c"><tr><td id="cell-a_1">x</td></tr></table>'
    ],
    [
        '<p id="note">a</p><p id="note">b</p>',
        '<p id="note">a</p><p id="note">b</p>'
    ],
    [
        '<div id="questionwrap3"><input id="qn6" type="text" name="z"><span id="QN7">x</span><i id="mqinput-qn4">y</i><b id="GB_window">z</b></div>',
        '<div><input type="text" name="z" /><span>x</span><i>y</i><b>z</b></div>'
    ],
    [
        '<div id="q&#110;6">x</div>',
        '<div>x</div>'
    ],
    [
        '<div id="a b">x</div><div id="5x">y</div><div id="a.b">z</div><div id="a:b">w</div><div id="">v</div>',
        '<div>x</div><div>y</div><div>z</div><div>w</div><div>v</div>'
    ],
    [
        '<div id="aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa">x</div>',
        '<div>x</div>'
    ],
    [
        '<img name="fig" src="a.png" alt="a">',
        '<img src="a.png" alt="a" id="fig" />'
    ],
    [
        '<a name="questionwrap3">x</a>',
        '<a name="questionwrap3">x</a>'
    ],
    [
        '<button id="go" formaction="https://e.com/">x</button>',
        '<button id="go">x</button>'
    ],
    [
        '<p id="a" style="position:fixed">x</p>',
        '<p id="a">x</p>'
    ],
    [
        '<div class="qsandboxsrc" data-qsb="eyJxbiI6M30=">x</div>',
        '<div data-qsb="eyJxbiI6M30=">x</div>'
    ],
    [
        '<style>p{color:red}</style><p>x</p>',
        '<p>x</p>'
    ],
];

$fns = [
    'general' => function ($h) { return myhtmLawed($h); },
    'strict' => function ($h) { return Sanitize::incomingHtml($h, true); },
    'outgoing' => function ($h) { return Sanitize::outgoingHtml($h); },
    'question' => function ($h) {
        $s = preg_replace('/<script.*?<\/script>/is', 'Scripts Disabled', $h);
        return Sanitize::outgoingQuestionHtml($s ?? $h);
    },
];
foreach ($sets as $name => $cases) {
    t_section($name);
    foreach ($cases as $i => [$in, $want]) {
        t_eq("$name #$i: " . substr($in, 0, 70), $fns[$name]($in), $want);
    }
}

/*
 * Whatever the expected outputs say, none may have a tag with an event
 * handler, a script or style element, or a URL with a script scheme.
 */
t_section('no live script in any output');
foreach ($sets as $name => $cases) {
    foreach ($cases as $i => [$in, $want]) {
        $out = $fns[$name]($in);
        $bad = [];
        if (preg_match('/<[a-z][^>]*\son[a-z]+\s*=/i', $out)) {
            $bad[] = 'event handler';
        }
        if (preg_match('/<(script|style|link|meta|base)\b/i', $out)) {
            $bad[] = 'script, style, link, meta or base tag';
        }
        if (preg_match('/\b(href|src|action|poster|data|background|xlink:href)\s*=\s*["\']?\s*(javascript|vbscript|data):/i', $out)) {
            $bad[] = 'script URL';
        }
        t_ok("$name #$i", empty($bad), implode(', ', $bad) . ': ' . t_show($out));
    }
}

t_section('ids: htmLawed turns name into id after deny_attribute');
// deny_attribute alone isn't enough: htmLawed makes an id from the name of
// an a, img, iframe or map after applying it, so the hook removes ids itself.
// (The name is one not used elsewhere here: htmLawed drops repeated ids.)
t_eq('htmLawed alone makes ids', htmLawed('<img name="qnfresh9" src="a.png" alt="a" />', ['deny_attribute' => 'id,on*']),
    '<img src="a.png" alt="a" id="qnfresh9" />');
t_eq('myhtmLawed does not', myhtmLawed('<img name="qn6" src="a.png" alt="a" />'), '<img src="a.png" alt="a" />');

t_section('question mode across calls');
// htmLawed's default drops an id seen earlier in the request, in any call;
// question mode must keep them, or the solution loses the question's ids
$q = function ($h) { return Sanitize::outgoingQuestionHtml($h); };
$q('<div id="mytable">x</div>');
t_eq('same id kept in a later call', $q('<div id="mytable">x</div>'), '<div id="mytable">x</div>');

t_section('question id rule');
// ids a question writer may use
foreach (['mytable', 'fig2', 'step-3', 'results', 'answer', 'table1', 'canvas', 'tcell', 'swatch',
    'slider', 'P', 'note_1', 'qtable', 'main', 'content', 'tips', 'link', 'img', 'tab'] as $id) {
    t_ok("allowed: $id", imas_question_id_allowed($id));
}
// ids that are, or look like, the system's own
foreach (['qn5', 'QN5', 'qn1002-3', 'qnwrap5', 'qstem5', 'qstem1002', 'questionwrap3','tc5', 'qs5', 'sw5', 'p5', 'pbtn1000',
    'tips5', 'ans5-0', 'scorebox5', 'mqeditor', 'mqinput-qn5', 'GB_window', 'eh', 'ehdd', 'state',
    'app', 'header', 'MathJax-script', 'mjx-container', 'tinymce', 'mce_0', "ok\n", 'jQuery',
    'imasroot', 'canvas5', 'previewloctemp0', 'fb3', 'showansbtn5', 'results5', 'img3', '',
    'a b', '5x', 'a.b', 'a:b', str_repeat('a', 65)] as $id) {
    t_ok('reserved: ' . json_encode($id), !imas_question_id_allowed($id));
}

t_section('formhoverover tip survives sanitizing, and is sanitized');
// formhoverover puts its tip in a <template> inside a <span>. template is a
// block element to htmLawed, so this relies on the block_in_inline option:
// without it the template tags are stripped and the tip shows inline.
$GLOBALS['allowedmacros'] = [];
require_once IMAS_ROOT . '/assessment/macros/html.php';
$hover = function ($tip) {
    return '<p>' . formhoverover('H', $tip) . ' after</p>';
};
// formhoverover's output as the sanitizer gives it back, for a tip that's
// already clean
$hoverOut = function ($tip) {
    return '<p><span role="button" tabindex="0" class="link" data-tiptemplate="">H<template>'
        . $tip . '</template></span> after</p>';
};
$general = $fns['general'];
foreach (['general', 'outgoing', 'question'] as $mode) {
    t_eq("$mode: plain tip", $fns[$mode]($hover('a <b>b</b>')), $hoverOut('a <b>b</b>'));
    // table and list in an inline element, with script removed
    t_eq("$mode: hostile tip", $fns[$mode]($hover(
        '<table><tbody><tr><td>a</td></tr></tbody></table><ul><li>b</li></ul><p>p</p>'
        . '<img src="a.png" alt="a" onerror="alert(1)">'
        . '<a href="javascript:alert(1)">c</a><div style="position:fixed">d</div>'
    )), $hoverOut(
        '<table><tbody><tr><td>a</td></tr></tbody></table><ul><li>b</li></ul><p>p</p>'
        . '<img src="a.png" alt="a" />'
        . '<a href="denied:javascript:alert(1)">c</a><div>d</div>'
    ));
    t_eq("$mode: template in tip is sanitized",
        $fns[$mode]($hover('<template><b onclick="alert(1)">b</b></template>')),
        $hoverOut('<template><b>b</b>&lt;/template&gt;</template>'));
    // a </template> in the tip can't end the template early: any one is
    // escaped, even one closing a template in the tip (so a formhoverover in
    // a tip shows a stray </template>; tips aren't interactive, so it
    // couldn't work anyway)
    t_eq("$mode: closing template tag in tip", $fns[$mode]($hover('a</template><b>x</b>')),
        $hoverOut('a&lt;/template&gt;<b>x</b>'));
    t_eq("$mode: closing template tag, other case", $fns[$mode]($hover('a</TEMPLATE><b>x</b>')),
        $hoverOut('a&lt;/template&gt;<b>x</b>'));
}
t_eq('backticks stay encoded', $q($hover('`x^2`')), $hoverOut('&#96;x^2&#96;'));
t_eq('question: allowed id kept, reserved id removed',
    $q($hover('<i id="myfig">a</i><i id="qn5">b</i>')), $hoverOut('<i id="myfig">a</i><i>b</i>'));
t_eq('general: ids removed', $general($hover('<i id="myfig">a</i>')), $hoverOut('<i>a</i>'));
t_eq('strict: tip not shown', $fns['strict']($hover('<b>b</b>')),
    '<p><span role="button" class="link">H<template><b>b</b></template></span> after</p>');

// private file URLs in a tip, pre-signed or already signed by filter() in
// formhoverover, must come out signed for the viewer
$CFG['GEN']['filepresecret'] = str_repeat('p', 32);
$CFG['GEN']['filesigsecret'] = str_repeat('s', 32);
$pre = '<img src="' . str_replace('&', '&amp;', filesig_presignedurl('ufiles/5/a.png', '')) . '" alt="a" />';
foreach (['pre-signed' => $pre, 'signed' => signfileurls($pre)] as $form => $img) {
    foreach (['general' => 'outgoing', 'question' => 'question'] as $label => $mode) {
        preg_match('~<template>(.*)</template>~s', $fns[$mode]($hover($img)), $m);
        $tip = $m[1] ?? '';
        t_ok("$label: $form file URL comes out signed",
            preg_match('~src="/getfile\.php\?u=5&(amp;)?e=\d+&(amp;)?s=\w+&(amp;)?k=ufiles/5/a\.png"~', $tip) === 1, $tip);
    }
}

t_section('block_in_inline option');
// [input, output by default, output with block_in_inline set]
foreach ([
    ['<span>abc <table><tr><td>bcd</td></tr></table> efg</span>',
        '<span>abc bcd efg</span>',
        '<span>abc <table><tr><td>bcd</td></tr></table> efg</span>'],
    ['<b>abc <div>bcd</div> efg</b>', '<b>abc bcd efg</b>', '<b>abc <div>bcd</div> efg</b>'],
    ['<span><ul><li>a</li></ul></span>', '<span>a</span>', '<span><ul><li>a</li></ul></span>'],
    ['<h2>a <div>b</div></h2>', '<h2>a b</h2>', '<h2>a <div>b</div></h2>'],
    ['<span><del><div>x</div></del></span>', '<span><del>x</del></span>', '<span><del><div>x</div></del></span>'],
    // still balanced
    ['<span>a <div>b</span> c</div>', '<span>a b</span> c', '<span>a <div>b</div></span> c'],
    ['<span><div>unclosed', '<span>unclosed</span>', '<span><div>unclosed</div></span>'],
    // p is still closed before a block, as browsers do
    ['<p>a <table><tr><td>b</td></tr></table> c</p>',
        '<p>a </p><table><tr><td>b</td></tr></table> c',
        '<p>a </p><table><tr><td>b</td></tr></table> c'],
    // other parent-child rules still hold
    ['<span><tr><td>x</td></tr></span>', '<span>x</span>', '<span>x</span>'],
    ['<a href="x"><span><a href="y">z</a></span></a>',
        '<a href="x"><span></span></a><a href="y">z</a>',
        '<a href="x"><span></span></a><a href="y">z</a>'],
] as $i => [$in, $def, $on]) {
    t_eq("default #$i", htmLawed($in), $def);
    t_eq("off #$i", htmLawed($in, ['block_in_inline' => 0]), $def);
    t_eq("on #$i", htmLawed($in, ['block_in_inline' => 1]), $on);
    t_eq("myhtmLawed on #$i", myhtmLawed($in, ['block_in_inline' => 1]), $on);
}
// the option doesn't stick to later calls
htmLawed('<span><div>x</div></span>', ['block_in_inline' => 1]);
t_eq('not kept for the next call', htmLawed('<span><div>x</div></span>'), '<span>x</span>');
// on by default in myhtmLawed, so in every Sanitize mode
$in = '<span>abc <table><tr><td>bcd</td></tr></table> efg</span>';
t_eq('myhtmLawed default', myhtmLawed($in), $in);
t_eq('myhtmLawed with other config', myhtmLawed($in, ['comment' => 0]), $in);
t_eq('incomingHtml', Sanitize::incomingHtml($in), $in);
t_eq('incomingHtml stricter', Sanitize::incomingHtml($in, true), $in);
t_eq('incomingHtml trimmed', Sanitize::incomingHtml('<span>a <div>bcdefgh</div></span>', false, 15),
    '<span>a <div>bc (remainder truncated due to length)</div></span>');
t_eq('outgoingHtml', Sanitize::outgoingHtml($in), $in);
t_eq('outgoingQuestionHtml', Sanitize::outgoingQuestionHtml($in), $in);

t_section('strict iframe hosts');
foreach ([
    'https://www.youtube.com/embed/x' => true,
    '//youtube.com/embed/x' => true,
    'https://player.vimeo.com/video/1' => true,
    'https://www.desmos.com/calculator/x' => true,
    'https://www.geogebra.org/material/iframe/id/1' => true,
    'https://www.youtube.com./embed/x' => true,
    'https://WWW.YOUTUBE.COM/embed/x' => true,
    'https://www.youtube.com&#47;embed' => true,
    'http://www.youtube.com/embed/x' => false,
    'https://youtube.com.evil.com/x' => false,
    'https://evilyoutube.com/x' => false,
    'https://www.youtube.com@evil.com/x' => false,
    'https://evil.com/?https://youtube.com' => false,
    'javascript:alert(1)//youtube.com' => false,
    '/embed/x' => false,
    '' => false,
] as $src => $want) {
    t_eq('src ' . json_encode($src), imas_iframe_src_allowed($src), $want);
}
$CFG['GEN']['stricterIframeHosts'] = ['example.org'];
t_eq('configured hosts: listed', imas_iframe_src_allowed('https://a.example.org/x'), true);
t_eq('configured hosts: default no longer allowed', imas_iframe_src_allowed('https://www.youtube.com/embed/x'), false);
unset($CFG['GEN']['stricterIframeHosts']);

t_section('a < that is not a tag');
// htmLawed reads from any < to the next >: a lone < must not swallow a tag
t_eq('<= before a closing tag', Sanitize::outgoingQuestionHtml('<p>Solve: `5x^2+4x-1 <= 0`</p>'),
    '<p>Solve: `5x^2+4x-1 &lt;= 0`</p>');
t_eq('<= before an opening tag', myhtmLawed('x <= 3 <b>bold</b> end'), 'x &lt;= 3 <b>bold</b> end');
t_eq('< next to a digit', myhtmLawed('<p>3<5 and 2 < 4</p>'), '<p>3&lt;5 and 2 &lt; 4</p>');
t_eq('</ not a closing tag', myhtmLawed('a </ b <i>i</i>'), 'a &lt;/ b <i>i</i>');
t_eq('< in an attribute', myhtmLawed('<embed sscr="x<=2" />'), '<embed sscr="x&lt;=2" />');
$bad = null;
Sanitize::outgoingQuestionHtml('<p>x <= 0</p>', $bad);
t_eq('not reported as invalid markup', $bad, false);

t_section('< in backtick math');
foreach ([
    'x<y' => ['<p>If `x<y` then `y>x`</p>', '<p>If `x&lt;y` then `y&gt;x`</p>'],
    'looks like a tag with attributes' => ['<p>`a<b and c>d`</p>', '<p>`a&lt;b and c&gt;d`</p>'],
    'chained, then markup' => ['<p>`0<x<=5` and <b>bold</b></p>', '<p>`0&lt;x&lt;=5` and <b>bold</b></p>'],
    'math over lines' => ["`x\n<y`", "`x\n&lt;y`"],
    'in an attribute' => ['<span title="`x<y`">t</span>', '<span title="`x&lt;y`">t</span>'],
    'after other math' => ['`x` <b>y</b> `z<w`', '`x` <b>y</b> `z&lt;w`'],
    // a stray backtick must not turn the markup after it into text
    'stray backtick before a closing tag' => ['don`t <b>x</b> and `a<b` ok', 'don`t <b>x</b> and `a&lt;b` ok'],
    'stray backtick before a void tag' => ['it`s <br> then `p<q`', 'it`s <br /> then `p&lt;q`'],
    'stray backtick in an attribute' => ['<img alt="it`s" src="a.png"> <b>b</b> `m<n`', '<img alt="it`s" src="a.png" /> <b>b</b> `m&lt;n`'],
    'stray backtick before <name>' => ['it`s <i>x `q<r`', 'it`s <i>x `q&lt;r`</i>'],
] as $name => list($in, $want)) {
    t_eq($name, myhtmLawed($in), $want);
}

t_section('legacy entities without semicolons');
foreach ([
    'nbsp before closing tag' => ['<p>&nbsp</p>', '<p>&nbsp;</p>'],
    'nbsp before space' => ['a&nbsp b', 'a&nbsp; b'],
    'repeated nbsp before text' => ['<p>a&nbsp&nbspb</p>', '<p>a&nbsp;&nbsp;b</p>'],
    'nbsp before digit and equals' => ['<p>Step&nbsp1: x&nbsp=&nbsp5</p>', '<p>Step&nbsp;1: x&nbsp;=&nbsp;5</p>'],
    'already terminated nbsp' => ['<p>&nbsp;</p>', '<p>&nbsp;</p>'],
    'escaped nbsp untouched' => ['<p>&amp;nbsp</p>', '<p>&amp;nbsp</p>'],
    'lt, gt, amp, quot' => ['<p>a &lt b &gt c &amp d &quot e</p>', '<p>a &lt; b &gt; c &amp; d &quot; e</p>'],
    'lt/gt before = and digits in text' => ['<p>x &lt= 5, y &gt= 0, 3&lt5, &plusmn5, 2&times3</p>', '<p>x &lt;= 5, y &gt;= 0, 3&lt;5, &plusmn;5, 2&times;3</p>'],
    'plain text without tags' => ['a&nbsp&nbspb and x &lt= 5', 'a&nbsp;&nbsp;b and x &lt;= 5'],
    'uppercase legacy entities' => ['<p>&LT &GT &AMP &QUOT &COPY &REG</p>', '<p>&LT; &GT; &AMP; &QUOT; &COPY; &REG;</p>'],
    'math and latin-1 symbols' => ['<p>90&deg, &plusmn 2, 3 &times 4 &divide 2, &frac12</p>', '<p>90&deg;, &plusmn; 2, 3 &times; 4 &divide; 2, &frac12;</p>'],
    'accented latin-1' => ['<p>caf&eacute and pi&ntilde;ata</p>', '<p>caf&eacute; and pi&ntilde;ata</p>'],
    'non-legacy entities stay literal' => ['<p>x &le 5 and y &ge 0 and &NBSP</p>', '<p>x &amp;le 5 and y &amp;ge 0 and &amp;NBSP</p>'],
    'longer valid entities not broken' => ['<p>&ltimes; &notin; &parallel; &timesb; &copysr;</p>', '<p>&ltimes; &notin; &parallel; &timesb; &copysr;</p>'],
    'URL query params in href untouched' => [
        '<a href="page.php?a=1&lt=2&gt=3&amp=4&copy=5&reg=6&nbsp=7&nbsp1=8&lti=9">x</a>',
        '<a href="page.php?a=1&amp;lt=2&amp;gt=3&amp;amp=4&amp;copy=5&amp;reg=6&amp;nbsp=7&amp;nbsp1=8&amp;lti=9">x</a>'
    ],
    'entities in alt attribute' => ['<img src="a.png" alt="a &lt b &amp c &nbsp d" />', '<img src="a.png" alt="a &lt; b &amp; c &nbsp; d" />'],
    'quot in attribute cannot break out' => ['<img src="a.png" alt="&quot onerror=alert(1)" />', '<img src="a.png" alt="&quot; onerror=alert(1)" />'],
    'hex numeric entities without semicolon' => ['<p>&#x2753 and &#x1F914! &#X2753</p>', '<p>&#x2753; and &#x1f914;! &#x2753;</p>'],
    'decimal numeric entities without semicolon' => ['<p>&#128512 and &#176C and &#00065</p>', '<p>&#128512; and &#176;C and &#65;</p>'],
    'plain text numeric entities without tags' => ['&#x2753 &#x1F914 &#128512', '&#x2753; &#x1f914; &#128512;'],
    'already terminated numeric entities untouched' => ['<p>&#123; &#x2753; &#x1F914;</p>', '<p>&#123; &#x2753; &#x1f914;</p>'],
    'escaped numeric entities untouched' => ['<p>&amp;#x2753 &amp;#123</p>', '<p>&amp;#x2753 &amp;#123</p>'],
    'amp without semicolon before numeric stays literal' => ['<p>&amp#x2753</p>', '<p>&amp;#x2753</p>'],
    'numeric entity in attribute' => ['<img src="a.png" alt="&#x2753 &#x1F914=1" />', '<img src="a.png" alt="&#x2753; &#x1f914;=1" />'],
    'numeric quote in attribute cannot break out' => ['<img src="a.png" alt="&#34 onerror=alert(1)" />', '<img src="a.png" alt="&#34; onerror=alert(1)" />'],
    'numeric colon in javascript href still blocked' => ['<a href="javascript&#58alert(1)">x</a>', '<a href="denied:javascript&#58;alert(1)">x</a>'],
    'hex numeric colon in javascript href still blocked' => ['<a href="javascript&#x3a alert(1)">x</a>', '<a href="denied:javascript&#x3a; alert(1)">x</a>'],
    'invalid/out-of-range numeric entities do not gain a stray semicolon' => [
        '<p>&#0 &#128 &#xD800 &#x110000 &#123456789 &#x12345678 &#x1F914and</p>',
        '<p>&amp;#0 &amp;#128 &amp;#xD800 &amp;#x110000 &amp;#123456789 &amp;#x12345678 &amp;#x1F914and</p>'
    ],
    'outgoingQuestionHtml' => ['<table><tr><td>&nbsp</td></tr></table>', '<table><tr><td>&nbsp;</td></tr></table>'],
] as $name => list($in, $want)) {
    $fn = ($name === 'outgoingQuestionHtml') ? $q : $general;
    t_eq($name, $fn($in), $want);
}
$bad = null;
Sanitize::outgoingQuestionHtml('<p>&nbsp &#x2753 &#x1F914</p>', $bad);
t_eq('legacy and numeric entities without semicolon not reported as invalid markup', $bad, false);

t_section('CSV download links');
$csv = 'data:text/csv;charset=UTF-8,' . rawurlencode("\"Height, in\",\"<b>&'\"\n1.5,-2\n,\"a+b\"");
$link = '<a download="data.csv" href="' . $csv . '">Download CSV</a>';
t_eq('question: kept', $q($link), $link);
t_eq('question: same when sanitized again', $q($q($link)), $link);
$bad = null;
Sanitize::outgoingQuestionHtml($link, $bad);
t_eq('question: not reported as invalid markup', $bad, false);
t_eq('general: still blocked', $general($link), str_replace('data:', 'denied:data:', $link));
t_eq('event handler still removed', $q(str_replace('<a ', '<a onclick="alert(1)" ', $link)), $link);
foreach ([
    'no download attribute' => '<a href="data:text/csv;charset=UTF-8,a">x</a>',
    'other extension' => '<a download="a.csv.html" href="data:text/csv;charset=UTF-8,a">x</a>',
    'html type' => '<a download="a.csv" href="data:text/html,x">x</a>',
    'html type with csv in the data' => '<a download="a.csv" href="data:text/html,data:text/csv;charset=UTF-8,a">x</a>',
    'extra type parameter' => '<a download="a.csv" href="data:text/csv;charset=UTF-8;base64,YQ">x</a>',
    'second type' => '<a download="a.csv" href="data:text/csv;charset=UTF-8,text/html,a">x</a>',
    'unencoded markup' => '<a download="a.csv" href="data:text/csv;charset=UTF-8,<b>">x</a>',
    'entity in the data' => '<a download="a.csv" href="data:text/csv;charset=UTF-8,&#60;b">x</a>',
    'javascript' => '<a download="a.csv" href="javascript:alert(1)">x</a>',
    'iframe' => '<iframe src="data:text/csv;charset=UTF-8,a"></iframe>',
] as $name => $in) {
    $out = $q($in);
    t_ok("still blocked: $name", !preg_match('/(href|src)="\s*(data|javascript):/i', $out), $out);
}

t_done();
