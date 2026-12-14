window.MathJax = {
    loader: {
        load: ["input/asciimath", "output/svg", "ui/menu"]
    },
    options: {
        ignoreHtmlClass: "skipmathrender",
        renderActions: {
            addattr: [150,
                function (doc) {for (const math of doc.math) {MathJax.config.addDataAttr(math, doc)}},
                function (math, doc) {MathJax.config.addDataAttr(math, doc)}
            ]
        }
    },
    output: {
        linebreaks: {
            inline: false
        },
    },
    addDataAttr: function (math, doc) {
        math.typesetRoot.setAttribute("data-asciimath", math.math);
    },
    startup: {
        ready: function() {
        var AM = MathJax.InputJax.AsciiMath.AM;
        AM.newsymbol({input: "^@", tag:"mo", output:"\u00B0", ttype:AM.TOKEN.CONST});
        AM.newsymbol({input: "o-", tag:"mo", output:"\u2296", ttype:AM.TOKEN.CONST});
        AM.newsymbol({input: "ominus", tag:"mo", output:"\u2296", ttype:AM.TOKEN.CONST});
        AM.newsymbol({input: "rightleftharpoons", tag:"mo", output:"\u21CC", ttype:AM.TOKEN.CONST});
        AM.newsymbol({input: "hbar", tag:"mi", output:"\u210F", ttype:AM.TOKEN.CONST});
        AM.newsymbol({input: "iint", tag:"mo", output:"\u222C", ttype:AM.TOKEN.CONST});
        AM.newsymbol({input: "iiint", tag:"mo", output:"\u222D", ttype:AM.TOKEN.CONST});
        AM.newsymbol({input: "thinspace", tag:"mo", output:"\u202F", ttype:AM.TOKEN.CONST});
        AM.newsymbol({input:"mlt", tag:"mo", output:"\u226A", ttype:AM.TOKEN.CONST});
        AM.newsymbol({input:"mgt", tag:"mo", output:"\u226B", ttype:AM.TOKEN.CONST});
        AM.newsymbol({input:"ll", tag:"mo", output:"\u226A", ttype:AM.TOKEN.CONST});
        AM.newsymbol({input:"gg", tag:"mo", output:"\u226B", ttype:AM.TOKEN.CONST});

        ["arcsec","arccsc","arccot","arcsinh","arccosh","arctanh"].forEach(function(v) {
            AM.newsymbol({input:v, tag:"mi", output:v, ttype:AM.TOKEN.UNARY, func:true});
        });
        if (mathjaxdisp > 8) { // MJ4
            const {SpeechExplorer} = MathJax._.a11y.explorer.KeyExplorer;
            Object.assign(SpeechExplorer.prototype, {
                MouseDown(event) {
                    this.clicked = true;
                    if (this.document.infoIcon.contains(event.target)) this.stopEvent(event);
                },
                DblClick() {},
                Click(event) {
                    this.clicked = null;
                    if (this.document.infoIcon.contains(event.target)) {
                        this.stopEvent(event);
                        this.help();
                    }
                }
            });
            const proto = MathJax._.ui.menu.Menu.Menu.prototype;
            const merge = proto.mergeUserSettings;
            proto.mergeUserSettings = function () {
                const renderer = this.settings.renderer;  // page's choice
                merge.call(this);
                this.settings.renderer = renderer;
            };
        }
        MathJax.startup.defaultReady();
        if (mathjaxdisp > 8) {
            const doc = MathJax.startup.document;
            doc.menu.menu.findID('Settings', 'Renderer').disable();
        }
        MathJax.startup.promise.then(sendLTIresizemsg);
        }
    }
};

if (mathjaxdisp == 8) {
    window.MathJax.loader.load.push("a11y/semantic-enrich");
    window.MathJax.options['sre'] = {speech:"shallow"};
} else if (mathjaxdisp > 8) { // MJ4
    window.MathJax.loader.load.push("a11y/explorer");
    //window.MathJax.loader.load.push("ui/no-dark-mode");
    window.MathJax.options.sre = {style:"Fraction_GeneralEndFrac"};
}
if (uselocaljs) {
    window.MathJax.output.fontPath = staticroot+'/javascript/mathjax4/mathjax-newcm-font';
}

var noMathRender = false; var usingASCIIMath = true; var AMnoMathML = true; 
var MathJaxCompatible = true; var mathRenderer="MathJax";

function rendermathnode(node,callback) {
    if (window.MathJax && window.MathJax.typesetPromise) {
        if (typeof callback != "function") {
            callback = function () {};
        }
        MathJax.typesetClear([node]);
        MathJax.typesetPromise([node]).then(sendLTIresizemsg).then(callback);
    } else {
        setTimeout(function() {rendermathnode(node, callback);}, 100);
    }
}
