/*
   Canvas-based function drawing script
   (c) David Lippman, part of www.imathas.com
   Quadratic inequality code contributed by Cam Joyce
   GNU 2 Licensed - see license in IMathAS distribution

   HTML should have <canvas id="canvas##"></canvas>
   and include a <script> tag that defines
   canvases[##] = [##,'background img',xmin,xmax,ymin,ymax,border,imgwidth,imgheight,defmode,dotline,locky];
   where
   	background img is filename is a specific directory (anyone else would need
   	  	to adjust the directory in the code)
   	xmin,xmax,ymin,ymax,border are based on the background image coordinates.
   	    	these are not used by the JS, but could be to convert from
   	    	pixel locations to graph coordinate locations
   	imgwidth, imgheight are the pixels of the canvas element
   	defmode is the default tool that should be selected (see below for modes)
   	dotline will, if true, add dots at the end of line segments in mode 0.
   		this is useful for drawing polygons
   	locky will, if true, only allow drawing along the center x-axis.
   		this is useful for numberline graphing

   Will automatically output to <input id="qn##" />

   JS can interact with the drawing item by calling:
      clearcanvas(##)
      settool(this,##,mode)
   where ## is the ## in the canvas id, and mode is one of:

   targets.mode
   	0:  set of line segments / freeform drawing
   	0.5: single line segment (basic tool)
   	0.7:  freeform drawing on mousedown only (no click-line)
   	1: solid dot
   	2: open dot
   tptypes
	4.1: solid triangle marker (single point marker)
	4.2: solid square marker (single point marker)
	5: line
	5.1:  dashed line
	5.2:  ray (no arrow)
	5.3:  line segment
	5.4:  vector
	5.9:  rectangle
	5.8:  trapezoidal-approx
	6: parabola
	6.1: horiz parabola
	6.2: half parabola
	6.3: cubic
	6.5: square root
	6.6: cube root
	6.7: three point parab
	7: circle (only works on square grids)
	7.2: ellipse
	7.4: vertical hyperbola
	7.5: horizontal hyperbola
	8: abs value
	8.2: linear/linear rational
	8.3: exponential (unshifted)
	8.4: log (unshifted)
	8.5: exponential (shifted)
	8.6: log (shifted)
	9: cosine
	9.1: sine
	9.2: tangent
	9.3: secant
   ineqtypes
   	10: linear >= or <=
   	10.2: linear < or >
	10.3: quadratic <= or =>
	10.4: quadratic < or >
    10.5: abs < or >
    10.6: abs <= or >=
   piecewise endpoint tools (restrict the domain of an existing twopoint curve)
	11.1: closed endpoint
	11.2: open endpoint
*/

var canvases = new Array();
var drawla = new Array();

var imathasDraw = (function($) {
var mouseisdown = false;
var targets = new Array();
var imgs = new Array();
var targetOuts = new Array();
var lines = new Array();
var dots = new Array();
var odots = new Array();
var tplines = new Array();
var tptypes = new Array();
var ineqlines = new Array();
var ineqtypes = new Array();
var curLine = null;
var drawstyle = [];
var drawlocky = [];
var curTPcurve = null;
var curIneqcurve = null; //inequalities
var ineqcolors = ["rgb(0,0,255)","rgb(255,0,0)","rgb(0,255,0)"];
var ineqacolors = ["rgba(0,0,255,.4)","rgba(255,0,0,.4)","rgba(0,255,0,.4)"];
var asymcolor = "rgb(0,200,0)";
var dragObj = null;
var oldpointpos = null;
var curTarget = null;
var curCursor = null;
var nocanvaswarning = false;
var hasTouch = false;
var didMultiTouch = false;
var clickmightbenewcurve = false;
var hasTouchTimer = null;
var isSafari = /^((?!chrome|android).)*safari/i.test(navigator.userAgent);
var tpModeN = {
	"4.1": 1, "4.2": 1,
	"5": 2, "5.1": 2, "5.2": 2, "5.3": 2, "5.4": 2, "5.8": 2, "5.9": 2,
	"6": 2, "6.1": 2, "6.2": 2, "6.3": 2, "6.5": 2, "6.6": 2, "6.7": 3,
	"7": 2, "7.2": 2, "7.4": 2, "7.5": 2,
	"8": 2, "8.2": 2, "8.3": 2, "8.4": 2, "8.5": 3, "8.6": 3,
	"9": 2, "9.1": 2, "9.2": 3, "9.3": 2,
	"10": 3, "10.2": 3, "10.3": 3, "10.4": 3};
var tpHasAsymp = { "7.4": 1, "7.5": 1, "8.2": 1, "8.5": 1, "8.6": 1};
// twopoint types that are functions of x, so can have their domain restricted (piecewise answerformat).
// A restricted curve has a .dom property on its tplines entry: {l: xpix|null, ls: 1|2, r: xpix|null, rs: 1|2}
// where null means unbounded on that side, and 1/2 are closed/open endpoint dots
var tpPiecewiseTypes = {
	"5": 1, "5.1": 1, "6": 1, "6.2": 1, "6.3": 1, "6.5": 1, "6.6": 1, "6.7": 1,
	"8": 1, "8.2": 1, "8.3": 1, "8.4": 1, "8.5": 1, "8.6": 1,
	"9": 1, "9.1": 1, "9.2": 1, "9.3": 1};
var epHover = null; // preview of endpoint placement in endpoint tool modes

function reset() {
	clearAllDrawListners();
	targets.length = 0;
	imgs.length = 0;
	targetOuts.length = 0;
	lines.length = 0;
	dots.length = 0;
	odots.length = 0;
	tplines.length = 0;
	tptypes.length = 0;
	ineqlines.length = 0;
	ineqtypes.length = 0;
	drawstyle.length = 0;
	drawlocky.length = 0;
	curTarget = null;
	curLine = null;
	dragObj = null;
	curTPcurve = null;
	curIneqcurve = null;
}

function clearcanvas(tarnum, overridedis) {
    if (targetOuts[tarnum] && targetOuts[tarnum].disabled && !overridedis) { return; }
    if (!lines.hasOwnProperty(tarnum)) { return; }
	lines[tarnum].length = 0;
	dots[tarnum].length = 0;
	odots[tarnum].length = 0;
	tplines[tarnum].length = 0;
	tptypes[tarnum].length = 0;
	ineqlines[tarnum].length = 0;
	ineqtypes[tarnum].length = 0;
    curTarget = tarnum;
    if (targets[tarnum].type == 'canvas') {
        drawTarget();
    }
    if (targets[tarnum].dual) {
        // keyboard entry rows now match the (empty) canvas; also clear any leftover 6th typed-text section
        $("#a11ydraw"+tarnum).empty();
        updateA11yEmpty(tarnum);
        targets[tarnum].a11ydirty = false;
        if (targetOuts[tarnum] && targetOuts[tarnum].value !== '' && targetOuts[tarnum].value !== ';;;;;;;;') {
            targetOuts[tarnum].value = ';;;;;;;;';
            $(targetOuts[tarnum]).trigger("input").trigger("change");
        }
    }
	curTarget = null;
	curLine = null;
	dragObj = null;
}

function clearlastline(tarnum) {
	if (lines[tarnum].length>0) {
		lines[tarnum].length = lines[tarnum].length-1;
	}
	curTarget = tarnum;
	drawTarget();
	curTarget = null;
	curLine = null;
	dragObj = null;
}

function addA11yTarget(canvdata, thisdrawla, imgpath) {
	var tarnum = canvdata[0];
	// dual: canvas target already created by addTarget; this adds keyboard entry to it
	var dual = !!canvdata[14];
	var ansformats = canvdata[13].split(',');
    var vispreview = true;
    if (!dual && ansformats[ansformats.length - 1] == 'noprev') {
        vispreview = false;
        ansformats.pop();
    }
    var piecewise = false;
    if (ansformats.indexOf('piecewise') > -1) {
        piecewise = true;
        ansformats.splice(ansformats.indexOf('piecewise'), 1);
    }
	var xmin = canvdata[2];
	var xmax = canvdata[3];
	var ymin = canvdata[4];
	var ymax = canvdata[5];
	if (ymin==ymax) { //numberlines
		ymin = -1; ymax = 1;
	}
	var imgborder = canvdata[6];
	var imgwidth = canvdata[7];
	var imgheight = canvdata[8];
	var tarel = document.getElementById("a11ydraw"+tarnum);
	if (tarel == null) {
		var canvel = document.getElementById("canvas"+tarnum);
		if (canvel && !vispreview) { // non-interactive previous attempt display
			var newdiv = $("<div>").append($("<p>", {text: _('Drawn Elements:')}));
			tarel = document.createElement("ul");
			tarel.setAttribute("id", "allydraw" + tarnum);
			newdiv.append(tarel);
			$(canvel).replaceWith(newdiv);
		}
	}
    if (tarel) {
        // Enter in a points field commits it (same as blur) without submitting
        // the question or moving focus. Delegated to .a11ydrawpts so it covers
        // rows added later without intercepting piecewise bound (.a11ybx) inputs.
        $(tarel).off("keydown.a11ydraw").on("keydown.a11ydraw", "input.a11ydrawpts", function(ev) {
            if (ev.key === 'Enter' && !ev.isComposing) {
                ev.preventDefault();
                updatea11ydraw(this, true);
            }
        });
    }
    targetOuts[tarnum] = document.getElementById('qn'+tarnum);
    var activedraw = !!document.getElementById("a11ydrawnew"+tarnum);
    if (targetOuts[tarnum].disabled) {
        if (activedraw) {
            document.getElementById("a11ydrawnew"+tarnum).disabled = true;
        }
        $(".a11ydrawadd[data-qn="+tarnum+"]").prop('disabled', true);
    }
	if (dual) {
		targets[tarnum].dual = true;
		targets[tarnum].vispreview = true;
		targets[tarnum].a11yel = tarel;
		targets[tarnum].kbmode = false;
		targets[tarnum].a11ydirty = false;
	} else {
		targets[tarnum] = {type:'a11y', el: tarel, a11yel: tarel, vispreview: vispreview, xmin: xmin, xmax: xmax, ymin: ymin, ymax: ymax, imgborder: imgborder, imgwidth: imgwidth, imgheight: imgheight};
		if (vispreview) {
			targets[tarnum].canv = document.getElementById("canvas"+tarnum);
		}
		targets[tarnum].pixperx = (imgwidth - 2*imgborder)/(xmax-xmin);
		targets[tarnum].pixpery = (ymin==ymax)?1:((imgheight - 2*imgborder)/(ymax-ymin));
	}
	targets[tarnum].piecewise = piecewise;
	// keyboard-entry conversions use these; they can differ from the canvas
	// target's own ymin/pixpery for numberlines
	targets[tarnum].aymin = ymin;
	targets[tarnum].apixpery = (ymin==ymax)?1:((imgheight - 2*imgborder)/(ymax-ymin));
	var afgroup;
	targets[tarnum].isnumberline = (ansformats[0]=="numberline");
	//massae ansformats array to account for default behaviors
	if (ansformats[0]=="inequality") {
		afgroup = ansformats.shift();
		if (ansformats.length==0) {
			ansformats = ["line"];
		} else if (ansformats[0]=="both") {
			ansformats = ["line","parab"];
		}
	} else if (ansformats[0]=="twopoint") {
		afgroup = ansformats.shift();
		if (ansformats.length==0) {
			ansformats = ["line","parab","abs","circle","dot"];
		}
	} else if (ansformats[0]=="numberline") {
		afgroup = "numberline";
		ansformats.shift();
	} else {
		afgroup = "basic";
	}

	targets[tarnum].afgroup = afgroup;
	var types = {
		"inequality": {
			"line": [
				{"mode":10, "descr":_("Linear inequality with solid line"), inN: 3, "input":_("Enter 2 points on the line, then a third point in the shaded region")},
				{"mode":10.2, "descr":_("Linear inequality with dashed line"), inN: 3, "input":_("Enter 2 points on the line, then a third point in the shaded region")}
			],
			"parab": [
				{"mode":10.3, "descr":_("Parabolic inequality with solid line"), inN: 3, "input":_("Enter the vertex, then another point on the parabola, then a third point in the shaded region")},
				{"mode":10.4, "descr":_("Parabolic inequality with dashed line"), inN: 3, "input":_("Enter the vertex, then another point on the parabola, then a third point in the shaded region")}
            ],
            "abs": [
				{"mode":10.5, "descr":_("Absolute value inequality with solid line"), inN: 3, "input":_("Enter the corner point of the absolute value, then another point on the graph, then a third point in the shaded region")},
				{"mode":10.6, "descr":_("Absolute value inequality with dashed line"), inN: 3, "input":_("Enter the corner point of the absolute value, then another point on the graph, then a third point in the shaded region")}
			]
		},
		"twopoint": {
			"line": [{"mode":5, "descr":_("Line"), inN: 2, "input":_("Enter two points on the line")}],
			"dashedline": [{"mode":5.1, "descr":_("Dashed Line"), inN: 2, "input":_("Enter two points on the dashed line")}],
			"lineseg": [{"mode":5.3, "descr":_("Line segment"), inN: 2, "input":_("Enter the starting and ending point of the line segment")}],
			"ray": [{"mode":5.2, "descr":_("Ray"), inN: 2, "input":_("Enter the starting point of the ray and another point on the ray")}],
			"parab": [{"mode":6, "descr":_("Parabola"), inN: 2, "input":_("Enter the vertex, then another point on the parabola")}],
			"3pointparab": [{"mode":6.7, "descr":_("Parabola"), inN: 3, "input":_("Enter three points on the parabola")}],
			"horizparab": [{"mode":6.1, "descr":_("Parabola opening right or left"), inN: 2, "input":_("Enter the vertex, then another point on the parabola")}],
			"halfparab": [{"mode":6.2, "descr":_("Half Parabola"), inN: 2, "input":_("Enter the vertex, then another point on the half parabola")}],
			"cubic": [{"mode":6.3, "descr":_("Cubic"), inN: 2, "input":_("Enter the inflection point, then another point on the cubic")}],
			"sqrt": [{"mode":6.5, "descr":_("Square root"), inN: 2, "input":_("Enter the starting point of the square root, then another point on the graph")}],			
			"cuberoot": [{"mode":6.6, "descr":_("Cube root"), inN: 2, "input":_("Enter the inflection point of the cube root, then another point on the graph")}],
			"abs": [{"mode":8, "descr":_("Absolute value"), inN: 2, "input":_("Enter the corner point of the absolute value, then another point on the graph")}],
			"rational": [{"mode":8.2, "descr":_("Rational"), inN: 2, "input":_("Enter the point where the vertical and horizontal asymptote cross, then a point on the graph")}],
			"exp": [{"mode":8.3, "descr":_("Exponential"), inN: 2, "input":_("Enter two points on the graph")}],
			"log": [{"mode":8.4, "descr":_("Logarithm"), inN: 2, "input":_("Enter two points on the graph")}],
			"genexp": [{"mode":8.5, "descr":_("Shifted Exponential"), inN: 3, "input":_("Enter a point on the asymptote, then enter two points on the graph")}],
			"genlog": [{"mode":8.6, "descr":_("Shifted Logarithm"), inN: 3, "input":_("Enter a point on the asymptote, then enter two points on the graph")}],
			"circle": [{"mode":7, "descr":_("Circle"), inN: 2, "input":_("Enter the center point of the circle, then a point on the graph")}],
			"ellipse": [{"mode":7.2, "descr":_("Ellipse"), inN: 2, "input":_("Enter the center point of the ellipse, then a point offset from the center by the horizontal radius and vertical radius")}],
			"hyperbola": [
				{"mode":7.4, "descr":_("Vertical hyperbola"), inN: 2, "input":_("Enter the center point of the hyperbola, then a point (x,y) where x is the x-coordinate of the co-vertex and y is the y-coordinate of the vertex")},
				{"mode":7.5, "descr":_("Horizontal hyperbola"), inN: 2, "input":_("Enter the center point of the hyperbola, then a point (x,y) where x is the x-coordinate of the vertex and y is the y-coordinate of the co-vertex")},
			],
			"dot": [{"mode":1, "descr":_("Solid dot"), inN: 1, "input":_("Enter the coordinates of the dot")}],
			"opendot": [{"mode":2, "descr":_("Open dot"), inN: 1, "input":_("Enter the coordinates of the dot")}],
			"trig": [
				{"mode":9, "descr":_("Cosine"), inN: 2, "input":_("Enter a point at the start of a phase, then a point half a phase further")},
				{"mode":9.1, "descr":_("Sine"), inN: 2, "input":_("Enter a point at the start of a phase, then a point a quarter phase further")}
			],
			"triangledot": [{"mode":4.1, "descr":_("Triangle marker"), inN: 1, "input":_("Enter the coordinates of the triangle")}],
			"squaredot": [{"mode":4.2, "descr":_("Square marker"), inN: 1, "input":_("Enter the coordinates of the square")}],
			"tan": [{"mode":9.2, "descr":_("Tangent"), inN: 3, "input":_("Enter the inflection point of the tangent, then a point on a vertical asymptote, then a point on the graph")}],
			"sec": [{"mode":9.3, "descr":_("Secant"), inN: 2, "input":_("Enter a point at a peak of the secant and a point at the trough of the next segment")}],
			"vector": [{"mode":5.4, "descr":_("Vector"), inN: 2, "input":_("Enter the starting and ending point of the vector")}],
			"trapapprox": [{"mode":5.8, "descr":_("Trapezoid"), inN: 2, "input":_("Two corners of the trapezoid will be on the x-axis. Enter the other two corners")}],
			"rect": [{"mode":5.9, "descr":_("Rectangle"), inN: 2, "input":_("Enter two opposite corners of the rectangle")}],
		},
		"basic": {
			"line": [{"mode":0, "descr":_("Lines"), inN: "list", "input":_("Enter a list of points to connect with lines")}],
			"lineseg": [{"mode":0.5, "descr":_("Line segment"), inN: 2, "input":_("Enter the starting and ending point of the line segment")}],
			"freehand": [{"mode":0.7, "descr":_("Freehand"), inN: "list", "input":_("Enter a list of points to connect with lines")}],
			"dot": [{"mode":1, "descr":_("Solid dot"), inN: 1, "input":_("Enter the coordinates of the dot")}],
			"opendot": [{"mode":2, "descr":_("Open dot"), inN: 1, "input":_("Enter the coordinates of the dot")}],
			"polygon": [{"mode":0, "descr":_("Polygon"), inN: "list", "input":_("Enter a list of points for dots to connect with lines"), "dotline":1}],
			"closedpolygon": [{"mode":0, "descr":_("Polygon"), inN: "list", "input":_("Enter a list of points for dots to connect with lines"), "dotline":2}],
		},
		"numberline": {
			"lineseg": [
				{"mode":0.5, "descr":_("Line segment"), inN: 2, "input":_("Enter the starting and ending values of the line segment, separated by a comma")},
				{"mode":0.8, "descr":_("Ray to the left"), inN: 1, "input":_("Enter the value the ray goes left from")},
				{"mode":0.9, "descr":_("Ray to the right"), inN: 1, "input":_("Enter the value the ray goes right from")},
			],
			"dot": [{"mode":1, "descr":_("Solid dot"), inN: 1, "input":_("Enter the value of the solid dot")}],
			"opendot": [{"mode":2, "descr":_("Open dot"), inN: 1, "input":_("Enter the value of the open dot")}],
		}
	};

    if (lines[tarnum]==null) {lines[tarnum] = new Array();}
	if (dots[tarnum]==null) {dots[tarnum] = new Array();}
	if (odots[tarnum]==null) {odots[tarnum] = new Array();}
	if (tplines[tarnum]==null) {tplines[tarnum] = new Array();}
	if (tptypes[tarnum]==null) {tptypes[tarnum] = new Array();}
	if (ineqlines[tarnum]==null) {ineqlines[tarnum] = new Array();}
	if (ineqtypes[tarnum]==null) {ineqtypes[tarnum] = new Array();}

	var defmode, inputmodes = [], selects = [], input, moderef=[],op;
	for (var i=0;i<ansformats.length;i++) {
		if (types[afgroup].hasOwnProperty(ansformats[i])) {
			if (i==0) {
				defmode = types[afgroup][ansformats[i]][0].mode;
			}
			for (var j=0;j<types[afgroup][ansformats[i]].length;j++) {
				moderef[types[afgroup][ansformats[i]][j].mode] = types[afgroup][ansformats[i]][j];
				inputmodes.push(types[afgroup][ansformats[i]][j].mode);
				op = '<option value="'+types[afgroup][ansformats[i]][j].mode+'"';
				op += ' data-af="'+ansformats[i]+'">'+types[afgroup][ansformats[i]][j].descr+'</option>';
				selects.push(op);
			}
		}
    }
    if (activedraw) {
        document.getElementById("a11ydrawnew"+tarnum).innerHTML = selects;
    }
	targets[tarnum].defmode = defmode;
	targets[tarnum].inputmodes = inputmodes;
	targets[tarnum].selects = selects;
	targets[tarnum].moderef = moderef;
	// modes that can represent a drawn line (used to label canvas-drawn lines)
	var linemodes = [];
	for (var i=0;i<inputmodes.length;i++) {
		if (inputmodes[i] < 1 && inputmodes[i] != 0.8 && inputmodes[i] != 0.9 && linemodes.indexOf(inputmodes[i]) == -1) {
			linemodes.push(inputmodes[i]);
		}
	}
	targets[tarnum].linemodes = linemodes;

	//how can we restore what the student entered, if we're allowing
	//things like (2/3, 0)?  Either we convert that to a decimal, or
	// we have to store original typed answer.
	//maybe new drawla[5] for that purpose?
	//need to be able to get acccess to drawla from here
    //TODO:  Check if thisdrawla was defined
    if (activedraw || !vispreview) {
        if (thisdrawla == null && lines.hasOwnProperty(tarnum)) {
            rebuildA11yRows(tarnum);
        } else if (thisdrawla != null) {
            for (var i=0;i<thisdrawla.length;i++) {
                //format:  mode, "entered answer"[, "piecewise bounds"]
                //but somehow have to preserve parens in the entered answer??
                adda11ydraw(tarnum, thisdrawla[i][0], thisdrawla[i][1].replace(/\[/g,"(").replace(/\]/g,")"),
                    (thisdrawla[i].length > 2) ? String(thisdrawla[i][2]).replace(/\[/g,"(").replace(/\]/g,")") : '');
            }
        }
    }
    updateA11yEmpty(tarnum);
    if (dual) {
        targets[tarnum].a11ydirty = false;
        var wrap = document.getElementById("drawdual"+tarnum);
        var startkb = (wrap && wrap.getAttribute('data-mode') === 'kb');
        var stored = null;
        try {
            stored = window.localStorage.getItem('imathasdrawmode');
        } catch (e) {}
        if (!stored && typeof window.imathasDrawMode === 'string') {
            stored = window.imathasDrawMode;
        }
        if (stored === 'kb') { startkb = true; }
        else if (stored === 'mouse') { startkb = false; }
        setDualMode(tarnum, startkb, false);
    } else if (vispreview) {
        initBackground(targets[tarnum].canv, tarnum, imgpath, imgwidth, imgheight, true);
    }

}

/*
  Rebuild the keyboard-entry rows from the arrays of drawn objects
  (what the canvas tools produce).
*/
function rebuildA11yRows(tarnum) {
	var thistarg = targets[tarnum];
	var moderef = thistarg.moderef;
	var lm = thistarg.linemodes;
	$("#a11ydraw"+tarnum).empty();
	updateA11yEmpty(tarnum);
	var fmt = function(pts) {
		return thistarg.isnumberline ? pixcoordstovalues(pts, tarnum) : pixcoordstopointlist(pts, tarnum);
	};
	var add = function(mode, val, bounds) {
		if (moderef.hasOwnProperty(mode)) {
			adda11ydraw(tarnum, mode, val, bounds);
		}
	};
	for (var i=0;i<lines[tarnum].length;i++) {
		var pts = lines[tarnum][i];
		if (lm.length == 0 || pts.length < 2) { continue; }
		var m = pts.linemode;
		if (m === undefined || lm.indexOf(m) == -1) {
			m = lm[0];
		}
		if (m == 0.5 && pts.length != 2) {
			// segment mode can't hold this many points
			m = lm.indexOf(0) != -1 ? 0 : (lm.indexOf(0.7) != -1 ? 0.7 : m);
		}
		add(m, fmt(pts));
	}
	for (var i=0;i<dots[tarnum].length;i++) {
		add(1, fmt(dots[tarnum][i]));
	}
	for (var i=0;i<odots[tarnum].length;i++) {
		add(2, fmt(odots[tarnum][i]));
	}
	for (var i=0;i<tplines[tarnum].length;i++) {
		if (tplines[tarnum][i].length != tpModeN[tptypes[tarnum][i]]) { continue; } // incomplete
		var boundstr = '';
		if (tpIsBounded(tarnum, i)) {
			var dom = tplines[tarnum][i].dom, bparts = [];
			if (dom.l !== null) { bparts.push('l:' + dom.ls + ':' + pixxtocoord(dom.l, tarnum)); }
			if (dom.r !== null) { bparts.push('r:' + dom.rs + ':' + pixxtocoord(dom.r, tarnum)); }
			boundstr = bparts.join('|');
		}
		add(tptypes[tarnum][i], fmt(tplines[tarnum][i]), boundstr);
	}
	for (var i=0;i<ineqlines[tarnum].length;i++) {
		if (ineqlines[tarnum][i].length < 3) { continue; } // incomplete
		add(ineqtypes[tarnum][i], fmt(ineqlines[tarnum][i]));
	}
	thistarg.a11ydirty = false;
}

/*
  Switch a combined (dual) drawing item between mouse and keyboard entry.
  userinit is true when triggered by the student, rather than at setup
*/
function setDualMode(tarnum, kb, userinit) {
	var t = targets[tarnum];
	if (!t || !t.dual) { return; }
	if (kb && !t.kbmode && t.a11ydirty) {
		rebuildA11yRows(tarnum);
	}
	if (kb) {
		// abandon anything half-drawn with the mouse
		curLine = null; curTPcurve = null; curIneqcurve = null; dragObj = null; epHover = null;
		if (curTarget == tarnum) { curTarget = null; }
	}
	t.kbmode = kb;
	var wrap = $("#drawdual"+tarnum);
	wrap.attr('data-mode', kb ? 'kb' : 'mouse');
	wrap.find('.drawmouse').prop('hidden', kb);
	wrap.find('.drawkb').prop('hidden', !kb);
	var btn = wrap.find('.drawmodebtn');
	var btnlabel = kb ? _('Switch to mouse drawing') : _('Switch to keyboard entry');
	btn.attr({'aria-label': btnlabel, title: btnlabel});
	btn.find('img').attr('src', kb ? btn.attr('data-mouseicon') : btn.attr('data-kbicon'));
	// in mouse mode the button is visually hidden until focused
	btn.toggleClass('sr-only showonfocus', !kb);
	if (userinit) {
		try { window.localStorage.setItem('imathasdrawmode', kb ? 'kb' : 'mouse'); } catch (e) {}
		// redraw canvas so mouse control handles hide in keyboard mode and show in mouse mode
		var oldCur = curTarget;
		curTarget = tarnum;
		drawTarget(null, null, true);
		curTarget = oldCur;
		setariastatus(kb ? _('Switched to keyboard entry') : _('Switched to mouse drawing'));
		if (kb) {
			var first = wrap.find('.a11ydrawrow input').first();
			if (first.length) { first.focus(); } else { $("#a11ydrawnew"+tarnum).focus(); }
		}
	}
}
function toggleDualMode(tarnum) {
	if (targets[tarnum] && targets[tarnum].dual) {
		setDualMode(tarnum, !targets[tarnum].kbmode, true);
	}
}

function adda11ydraw(tarnum,initmode,defval,defbounds) {
	var thistarg = targets[tarnum];
	var mode = (typeof initmode === 'undefined' || initmode === null || initmode === '')
		? document.getElementById("a11ydrawnew"+tarnum).value : initmode;
	var val = defval || "";
    var afgroup = thistarg.afgroup;
    var n = thistarg.a11yel.getElementsByTagName("li").length+1;
    var disabled = targetOuts[tarnum].disabled ? ' disabled ' : '';
    var numname = '<span class="sr-only draweln">'+_('Drawing element ') + n + '</span>';
    html = numname;
    html += thistarg.moderef[mode].descr + '.<br/>';
	html += '<label><span class="a11ydrawinstr"></span><br/>';
    html += '<input type="text" class="a11ydrawpts" data-n="'+thistarg.moderef[mode].inN+'" ' + disabled;
    html += 'onblur="imathasDraw.updatea11ydraw(this)"/></label>';
	html += '<button type="button" class="imgbutton" onclick="imathasDraw.removea11ydraw(this)"' + disabled + '>';
	html += _("Remove")+' '+numname+'</button>';
	var li = $("<li>", {class:"a11ydrawrow", "data-mode":mode}).html(html);
	// val is a saved student answer: set it as a value, never as markup
	li.find("input.a11ydrawpts").val(val);
	$(thistarg.a11yel).append(li);
	updateA11yEmpty(tarnum);
	li.find(".a11ydrawinstr").text(thistarg.moderef[mode].input);
	if (thistarg.piecewise && tpPiecewiseTypes.hasOwnProperty(mode)) {
		var addbtn = $("<button>", {type: "button", class: "a11yaddbound", text: _("Add bound")})
			.prop('disabled', targetOuts[tarnum].disabled)
			.on('click', function() {
				adda11ybound(li, tarnum, 'l', 1, '', true);
			});
		li.find("label").first().after($("<div>", {class: "a11ybounds"}), addbtn);
		if (defbounds) {
			var bparts = defbounds.split('|');
			for (var i=0; i<bparts.length; i++) {
				var bpart = bparts[i].split(':');
				if (bpart.length == 3) {
					adda11ybound(li, tarnum, bpart[0], bpart[1], bpart[2], false);
				}
			}
		}
	}
	if (!defval) {
		li.find("input").first().focus();
	}
}

// piecewise bound on a keyboard-entry twopoint element:
//   "The graph ends on the [left/right] at x = [__] with a [closed/open dot]"
function adda11ybound(li, tarnum, side, style, xval, dofocus) {
	var existing = li.find(".a11yboundrow");
	if (existing.length >= 2) { return; }
	if (existing.length == 1) {
		side = (existing.find(".a11ybside").val() == 'l') ? 'r' : 'l';
	}
	var isdisabled = targetOuts[tarnum].disabled;
	var row = $("<div>", {class: "a11yboundrow"});
	var sidesel = $("<select>", {class: "a11ybside"}).append(
		$("<option>", {value: "l", text: _("left")}),
		$("<option>", {value: "r", text: _("right")})
	).val(side);
	var xin = $("<input>", {type: "text", class: "a11ybx", size: 8}).val(xval);
	var stylesel = $("<select>", {class: "a11ybstyle"}).append(
		$("<option>", {value: "1", text: _("closed dot")}),
		$("<option>", {value: "2", text: _("open dot")})
	).val(String(style) == '2' ? '2' : '1');
	var rembtn = $("<button>", {type: "button", class: "imgbutton", text: _("Remove bound")});
	row.append(
		$("<label>").append(document.createTextNode(_("The graph ends on the") + ' '), sidesel), ' ',
		$("<label>").append(document.createTextNode(_("at x =") + ' '), xin), ' ',
		$("<label>").append(document.createTextNode(_("with a") + ' '), stylesel), ' ',
		rembtn
	);
	row.find("select,input,button").prop('disabled', isdisabled);
	sidesel.on('change', function() {
		// only one bound per side; flip the other bound
		var other = li.find(".a11yboundrow").not(row);
		if (other.length > 0) {
			other.find(".a11ybside").val(sidesel.val() == 'l' ? 'r' : 'l');
		}
		updatea11ybound(row);
	});
	stylesel.on('change', function() { updatea11ybound(row); });
	xin.on('blur', function() { updatea11ybound(row); });
	xin.on('keydown', function(event) {
		if (event.key === 'Enter' && !event.isComposing) {
			event.preventDefault();
			updatea11ybound(row, true);
		}
	});
	rembtn.on('click', function() {
		var qn = parseInt(li.closest('.a11ydraw').attr("id").substring(8));
		row.remove();
		li.find(".a11yaddbound").show().focus();
		setariastatus(_('Removed bound'));
		encodea11ydraw(qn);
	});
	li.find(".a11ybounds").append(row);
	li.find(".a11yaddbound").toggle(li.find(".a11yboundrow").length < 2);
	if (dofocus) {
		// start of the sentence, so its label "The graph ends on the" is read
		sidesel.focus();
	}
}

function updatea11ybound(row, fromEnter) {
	var li = row.closest(".a11ydrawrow");
	var qn = parseInt(li.closest('.a11ydraw').attr("id").substring(8));
	encodea11ydraw(qn);
	var res = row.data('bres');
	if (res && res.err) {
		if (res.err != 'empty') {
			setariastatus(a11yBoundErrMsg(res.err));
		}
	} else if (res) {
		var msg = (res.style == 2) ? _('Open dot at') : _('Closed dot at');
		setariastatus(msg + ' (' + res.xv + ', ' + res.yv + ')');
	} else if (fromEnter) {
		setariastatus(_("Graph Updated"));
	}
}

function a11yBoundErrMsg(err) {
	if (err == 'badx') {
		return _('Error: Enter a number for the x-value where the graph ends');
	} else if (err == 'order') {
		return _('Error: The left end of the graph must be to the left of the right end');
	} else if (err == 'undef') {
		return _('Error: The graph is not defined at this x-value');
	}
	return '';
}

// raw entered bounds for a keyboard-entry element, as "l:1:-2|r:2:3", to restore entry
function getA11yBoundStr(li) {
	var parts = [];
	$(li).find(".a11yboundrow").each(function(k, row) {
		var xstr = $(row).find(".a11ybx").val().replace(/["\\|:]/g, '').trim();
		parts.push($(row).find(".a11ybside").val() + ':' + $(row).find(".a11ybstyle").val() + ':' + xstr);
	});
	return parts.join('|');
}

// sets the domain of twopoint curve tpidx from the bounds entered in li,
// and records the result of each bound in its row's bres data
function readA11yBounds(li, tarnum, tpidx) {
	var thistarg = targets[tarnum];
	var vals = [];
	$(li).find(".a11yboundrow").each(function(k, row) {
		var res = {
			side: $(row).find(".a11ybside").val(),
			style: parseInt($(row).find(".a11ybstyle").val()),
			err: null
		};
		var xstr = $(row).find(".a11ybx").val().trim();
		if (xstr === '') {
			res.err = 'empty';
		} else {
			var xv;
			try {
				xv = evalMathParser(xstr);
			} catch(e) {
				xv = NaN;
			}
			if (!isFinite(xv)) {
				res.err = 'badx';
			} else {
				res.xv = Math.round(xv*100)/100;
				res.xp = (xv - thistarg.xmin)*thistarg.pixperx + thistarg.imgborder;
			}
		}
		vals.push([row, res]);
	});
	if (vals.length == 2 && !vals[0][1].err && !vals[1][1].err &&
		vals[0][1].side != vals[1][1].side
	) {
		var lo = (vals[0][1].side == 'l') ? vals[0][1] : vals[1][1];
		var hi = (vals[0][1].side == 'l') ? vals[1][1] : vals[0][1];
		if (lo.xp >= hi.xp) {
			lo.err = 'order';
			hi.err = 'order';
		}
	}
	var dom = {l: null, ls: 1, r: null, rs: 1};
	tplines[tarnum][tpidx].dom = dom;
	for (var k=0; k<vals.length; k++) {
		var res = vals[k][1];
		if (!res.err) {
			var yp = tpEvalY(tarnum, tpidx, res.xp);
			if (!isFinite(yp)) {
				res.err = 'undef';
			} else {
				dom[res.side] = res.xp;
				dom[res.side+'s'] = res.style;
				res.yv = Math.round(((thistarg.imgheight - yp - thistarg.imgborder)/thistarg.apixpery + thistarg.aymin)*100)/100;
			}
		}
		$(vals[k][0]).data('bres', res);
	}
}

function showA11yBoundErrors(tarnum) {
	$("#a11ydraw"+tarnum).find(".a11yboundrow").each(function(k, row) {
		var xin = $(row).find(".a11ybx");
		$(row).find(".noticetext").remove();
		xin.removeAttr('aria-invalid').removeAttr('aria-describedby');
		var res = $(row).data('bres');
		if (res && res.err && res.err != 'empty') {
			var errid = uniqid('a11ydrawerr');
			$(row).append($("<span>", {class: "noticetext", id: errid}).append('<br/>', document.createTextNode(a11yBoundErrMsg(res.err))));
			xin.attr('aria-invalid', true).attr('aria-describedby', errid);
		}
	});
}

// show "no elements" message only while the keyboard-entry list is empty
function updateA11yEmpty(tarnum) {
	var ul = document.getElementById("a11ydraw"+tarnum);
	if (ul) {
		$(ul).next('.empty-state').prop('hidden', ul.children.length > 0);
	}
}

function removea11ydraw(el) {
    setariastatus(_('Removed drawing element'));
    var ul = $(el).closest("ul");
    $(el).parent().remove();
    updateA11yEmpty(ul.attr("id").substring(8));
    ul.find("li").each(function(i,el) {
        var numname = _('Drawing element ') + (i+1);
        $(el).find(".draweln").html(numname);
    });
    ul.prev().focus();
	encodea11ydraw(ul.attr("id").substring(8));
}
function changea11ydraw(tarel, tarnum) {
	var curmode = $(tarel).val();
	var modedata = targets[tarnum].moderef[curmode];
	$(tarel).closest("li").find(".a11ydrawinstr").text(modedata.input);
	encodea11ydraw();
}
function updatea11ydraw(el, fromEnter) {
	var qn = parseInt($(el).closest('.a11ydraw').attr("id").substring(8));
    var err = 0;
    var elval = el.value.trim();
	var pts;
	if (targets[qn].isnumberline) {
		pts = elval.split(/\s*,\s*/);
	} else {
		if (elval.charAt(0) != '(' || elval.slice(-1) != ')') {
			err |= 1;
		}
		pts = elval.slice(1,-1).split(/\)\s*,\s*\(/);
		for (var i=0; i<pts.length;i++) {
			var subpts = pts[i].split(/,/);
			if (subpts.length != 2) {
				err |= 1;
			}
			for (var j=0; j<subpts.length; j++) {
				if (subpts[j].trim().length == 0) {
					err |= 1;
				}
			}
		}
	}
	var inN = el.getAttribute('data-n');
	if (inN.match(/\d/) && pts.length != parseInt(inN)) {
		err |= 2;
	}
    if (el.parentNode.parentNode.lastChild.className == 'noticetext') {
        el.parentNode.parentNode.removeChild(el.parentNode.parentNode.lastChild);
    }
    if (err) {
        el.setAttribute('aria-invalid', true);
        var errspan = document.createElement("span");
        errspan.id = uniqid('a11ydrawerr');
        errspan.className = "noticetext"
        if ((err&1)==1) {
            errspan.innerHTML = '<br>'+_('Error: Invalid format for points. Give points as open parenthesis number comma number close parenthesis. Separate points with a comma.');
            setariastatus(_('Error: Invalid format for points'));
        } else {
            errspan.innerHTML = '<br>'+_('Error: Incorrect number of points. Expecting ') + inN;
            setariastatus(_('Error: Incorrect number of points'));
        }
        el.parentNode.parentNode.appendChild(errspan);
        el.setAttribute('aria-describedby', errspan.id);
    } else {
        el.removeAttribute('aria-invalid');
        el.removeAttribute('aria-describedby');
        setariastatus(fromEnter ? _("Graph Updated") : "");
    }

	encodea11ydraw(qn);
}
// vals is a point [x,y] or a list of points; returns "(x,y)" or "(x,y),(x,y),..."
function pixcoordstopointlist(vals,tarnum) {
	var thistarg = targets[tarnum];
	if (Array.isArray(vals[0])) {
		// list of points
		return vals.map(function(v) { return pixcoordstopointlist(v, tarnum); }).join(",");
	}
	var x,y;
	x = (vals[0] - thistarg.imgborder)/thistarg.pixperx + thistarg.xmin;
	y = (thistarg.imgheight - vals[1] - thistarg.imgborder)/thistarg.apixpery + thistarg.aymin;
	x = Math.round(x*100)/100;
	y = Math.round(y*100)/100;
	return "("+x+","+y+")";
}
function pixxtocoord(xp, tarnum) {
	var thistarg = targets[tarnum];
	return Math.round(((xp - thistarg.imgborder)/thistarg.pixperx + thistarg.xmin)*100)/100;
}
// numberlines: vals is a point or list of points; returns "x" or "x1,x2,..."
function pixcoordstovalues(vals,tarnum) {
	var thistarg = targets[tarnum];
	if (!Array.isArray(vals[0])) { vals = [vals]; }
	var out = [];
	for (var i=0; i<vals.length; i++) {
		var x = (vals[i][0] - thistarg.imgborder)/thistarg.pixperx + thistarg.xmin;
		out.push(Math.round(x*100)/100);
	}
	return out.join(",");
}
function encodea11ydraw(qn) {
    if (typeof qn == 'undefined') {
        qn = -1;
    }
    var oldCurTarget = curTarget;
	for (var tarnum in targets) {  
        if (qn > -1 && qn != tarnum) { continue; }
        var thistarg = targets[tarnum];
        // dual targets only encode from the keyboard rows while in keyboard mode;
        // otherwise the rows may be stale vs the canvas
        if (thistarg.type != 'a11y' && !(thistarg.dual && thistarg.kbmode)) { continue; }
        if (qn > -1 && qn == tarnum) {
            curTarget = tarnum;
        }
        lines[tarnum].length = 0;
        dots[tarnum].length = 0;
        odots[tarnum].length = 0;
        tplines[tarnum].length = 0;
        tptypes[tarnum].length = 0;
        ineqlines[tarnum].length = 0;
        ineqtypes[tarnum].length = 0;
        
		var enclines = [];
		var encdots = [];
		var encodots = [];
		var enctplines = [];
		var enctpineq = [];
		var saveinput = [];
		var afgroup = targets[tarnum].afgroup;
		$("#a11ydraw"+tarnum).find(".a11ydrawrow").each(function(i,el) {
            var input = $(el).find("input.a11ydrawpts").val();
            var mode = el.getAttribute('data-mode');
            var expectedn = $(el).find("input.a11ydrawpts").attr('data-n');
			if (mode == 0.8 || mode == 0.9) {
				expectedn++; // adjust because we add a second point
			}
			$(el).find(".a11yboundrow").data('bres', null);
			var boundstr = getA11yBoundStr(el);
			saveinput.push("["+mode+',"'+input+'"' + (boundstr !== '' ? ',"'+boundstr+'"' : '') + "]");
			var outpts = [];
			var outptsraw = [];
			if (targets[tarnum].isnumberline && !input.match(/\(/)) {
				// numberline list of values
				var yorig = thistarg.imgheight - (0 - thistarg.aymin)*thistarg.apixpery - thistarg.imgborder;
				input = input.split(/\s*,\s*/);
				for (var i=0;i<input.length;i+=1) {
					if (input[i] === 'oo') {
						input[i] = thistarg.xmax;
					} else if (input[i] === '-oo') {
						input[i] = thistarg.xmin;
					} else {
						try {
							input[i] = evalMathParser(input[i]);
						} catch(e) {
							input[i] = NaN;
						}
					}
					input[i] = (input[i] - thistarg.xmin)*thistarg.pixperx + thistarg.imgborder;
					if (mode == 0.8 && input.length == 1) { // ray left
						var leftx = 0;
						outpts.push(Math.round(leftx)+',' + Math.round(yorig));
						outptsraw.push([leftx, yorig]);
					}
					outpts.push(Math.round(input[i])+',' + Math.round(yorig));
					outptsraw.push([input[i], yorig]);
					if (mode == 0.9 && input.length == 1) { // ray right
						var rightx = thistarg.imgwidth;
						outpts.push(Math.round(rightx)+',' + Math.round(yorig));
						outptsraw.push([rightx, yorig]);
					}
				}
			} else {
				input = input.replace(/[\(\)]/g,'').split(/\s*,\s*/);
				for (var i=1;i<input.length;i+=2) {
					if (input[i-1] === 'oo') {
						input[i-1] = thistarg.xmax;
					} else if (input[i-1] === '-oo') {
						input[i-1] = thistarg.xmin;
					} else {
						try {
							input[i-1] = evalMathParser(input[i-1]);
						} catch(e) {
							input[i-1] = NaN;
						}
					}
					try {
						input[i] = evalMathParser(input[i]);
					} catch(e) {
						input[i] = NaN;
					}
					input[i-1] = (input[i-1] - thistarg.xmin)*thistarg.pixperx + thistarg.imgborder;
					input[i] = thistarg.imgheight - (input[i] - thistarg.aymin)*thistarg.apixpery - thistarg.imgborder;
					outpts.push(Math.round(input[i-1])+','+Math.round(input[i]));
					outptsraw.push([input[i-1], input[i]]);
				}
			}
            if (expectedn !== 'list' && expectedn != outpts.length) {
                return;
            }
			if (mode==1) {
				encdots.push('('+outpts.join('),(')+')');
                dots[tarnum].push(outptsraw);
			} else if (mode==2) {
				encodots.push('('+outpts.join('),(')+')');
                odots[tarnum].push(outptsraw);
			} else if (mode<1) {
				enclines.push('('+outpts.join('),(')+')');
                outptsraw.linemode = parseFloat(mode);
                lines[tarnum].push(outptsraw);
			} else if (mode>=4 && mode<10) {
                tplines[tarnum].push(outptsraw);
                tptypes[tarnum].push(mode);
                var tpidx = tplines[tarnum].length - 1;
                var domenc = '';
                if (thistarg.piecewise && tpPiecewiseTypes.hasOwnProperty(mode)) {
                    readA11yBounds(el, tarnum, tpidx);
                    if (tpIsBounded(tarnum, tpidx)) {
                        domenc = encodeTPDomain(tarnum, tpidx);
                    }
                }
				enctplines.push('('+mode+','+outpts.join(',')+domenc+')');
			} else if (mode>=10) {
				enctpineq.push('('+mode+','+outpts.join(',')+')');
                ineqlines[tarnum].push(outptsraw);
                ineqtypes[tarnum].push(mode);
			}
		});
		if (thistarg.piecewise) {
			showA11yBoundErrors(tarnum);
		}
		targetOuts[tarnum].value = enclines.join(';')+';;'+encdots.join(',')+';;'+encodots.join(',')+';;'+enctplines.join(',')+';;'+enctpineq.join(',')+';;'+saveinput.join(',');
		$(targetOuts[tarnum]).trigger("input").trigger("change");
	}
    if (qn > -1 && targets[qn].vispreview) {
        drawTarget(null,null,true);
    }
    curTarget = oldCurTarget;
}

function addTarget(tarnum,target,imgpath,formel,xmin,xmax,ymin,ymax,imgborder,imgwidth,imgheight,defmode,dotline,locky,snaptogrid,skipencode) {
	var tarel = document.getElementById(target);

	if ($(tarel).is(":hidden")) {
		$(tarel).on("mouseover.imathasdrawwait touchstart.imathasdrawwait", function() {
				$(tarel).off("mouseover.imathasdrawwait touchstart.imathasdrawwait");
				initCanvases(tarnum);
		});
	}
	tarel.style.userSelect = "none";
	tarel.style.webkitUserSelect = "none";
	tarel.style.MozUserSelect = "none";

	var tarpos = getPosition(tarel);

	targets[tarnum] = {type:'canvas', el: tarel, left: tarpos.x, top: tarpos.y, width: tarel.offsetWidth, height: tarel.offsetHeight, xmin: xmin, xmax: xmax, ymin: ymin, ymax: ymax, imgborder: imgborder, imgwidth: imgwidth, imgheight: imgheight, mode: defmode, dotline: dotline};
	if (typeof snaptogrid=="string" && snaptogrid.indexOf(":")!=-1) {
		snaptogrid = snaptogrid.split(":");
		targets[tarnum].snaptogridx = 1*snaptogrid[0];
		targets[tarnum].snaptogridy = 1*snaptogrid[1];
	} else {
		targets[tarnum].snaptogridx = 1*snaptogrid;
		targets[tarnum].snaptogridy = 1*snaptogrid;
	}
	targets[tarnum].pixperx = (imgwidth - 2*imgborder)/(xmax-xmin);
	targets[tarnum].pixpery = (ymin==ymax)?1:((imgheight - 2*imgborder)/(ymax-ymin));

    targetOuts[tarnum] = document.getElementById(formel);

	if (lines[tarnum]==null) {lines[tarnum] = new Array();}
	if (dots[tarnum]==null) {dots[tarnum] = new Array();}
	if (odots[tarnum]==null) {odots[tarnum] = new Array();}
	if (tplines[tarnum]==null) {tplines[tarnum] = new Array();}
	if (tptypes[tarnum]==null) {tptypes[tarnum] = new Array();}
	if (ineqlines[tarnum]==null) {ineqlines[tarnum] = new Array();}
	if (ineqtypes[tarnum]==null) {ineqtypes[tarnum] = new Array();}
	if (defmode>=4) {
		drawstyle[tarnum] = 1;
	} else {
		drawstyle[tarnum] = 0;
	}
    drawlocky[tarnum] = locky;
	initBackground(tarel, tarnum, imgpath, imgwidth, imgheight, !!skipencode);
}

function initBackground(tarel, tarnum, imgpath, imgwidth, imgheight, skipencode) {
    if (imgpath.match(/initPicture/)) {
		if ($(tarel).closest('.drawcanvasholder').length == 0) {
			$(tarel).removeClass("drawcanvas").wrap($("<div>", {
				class: "drawcanvas",
				style: "position:relative;width:"+imgwidth+"px;height:"+imgheight+"px"
			})).wrap($("<div>", {
				class: "drawcanvasholder",
				style: "position:absolute;top:0;left:0;z-index:2"
			}));
			$(tarel).closest('.drawcanvas').prepend($('<div>', {
				class: "canvasbg",
				style: "position:absolute;top:0;left:0"
			}).append($("<embed>", {
				"data-nomag": 1,
				type: "image/svg+xml",
				align: "middle",
				width: imgwidth,
				height: imgheight,
				script: imgpath
			}).attr("width",imgwidth).attr("height",imgheight)));
		}
		imgs[tarnum] = null;
		var oldcurTarget = curTarget;
		curTarget = tarnum;
		drawTarget(null,null,skipencode);
		setTimeout(function() { window.drawPics($(tarel).closest('.drawcanvas')[0]);}, 30);
		curTarget = oldcurTarget;
	} else if (imgpath !== '') {
		imgs[tarnum] = new Image();
		imgs[tarnum].onload = function() {
			var oldcurTarget = curTarget;
			curTarget = tarnum;
			drawTarget(null,null,skipencode);
			curTarget = oldcurTarget;
		};
		imgs[tarnum].src = imgpath;
	} else {
		imgs[tarnum] = null;
		var oldcurTarget = curTarget;
		curTarget = tarnum;
		drawTarget(null,null,skipencode);
		curTarget = oldcurTarget;
	}
}

function settool(curel,tarnum,mode) {
	var mydiv = document.getElementById("drawtools"+tarnum);
	var mycel       = mydiv.getElementsByTagName("span");
	for (var i=0; i<mycel.length; i++) {
		mycel[i].className = '';
	}
	mycel       = mydiv.getElementsByTagName("img");
	for (var i=0; i<mycel.length; i++) {
		mycel[i].className = '';
	}
	curel.className = "sel";

	setDrawMode(tarnum,mode);
	curTarget = tarnum;
	drawTarget();
}
function setDrawMode(tarnum,mode) {
	targets[tarnum].mode = mode;
	setCursor('pen', tarnum);
}
function setDotLine(tarnum,onoff) {
	targets[tarnum].dotline = onoff;
}

function drawTarget(x,y,skipencode) {
	try {
        if (targets[curTarget].canv) {
            var ctx = targets[curTarget].canv.getContext('2d');
        } else {
		    var ctx = targets[curTarget].el.getContext('2d');
        }
	} catch(e) {
		if (!nocanvaswarning) {
			nocanvaswarning = true;
			alert("Your browser does not support drawing answer entry.  Please try again using Internet Explorer 6+ (Windows), FireFox 1.5+ (Win/Mac), Safari 1.3+ (Mac), Opera 9+ (Win/Mac), or Camino (Mac)");
		}
	}

	ctx.fillStyle = "rgb(0,0,255)";
	ctx.lineWidth = 2;
	ctx.strokeStyle = "rgb(0,0,255)";
	ctx.clearRect(0,0,targets[curTarget].imgwidth,targets[curTarget].imgheight);
	if (imgs[curTarget] !== null) {
		ctx.drawImage(imgs[curTarget],0,0);
	}
	ctx.beginPath();
	for (var i=0;i<ineqlines[curTarget].length; i++) {
		var colornum = i%3;
		ctx.strokeStyle = ineqcolors[colornum];
		ctx.fillStyle = ineqcolors[colornum];
		//is an inequality
		var slope = null;
		var x2 = null; var x3 = null;
		var y2 = null; var y3 = null;
		if (ineqlines[curTarget][i].length==3) { //three points set
			x2 = ineqlines[curTarget][i][1][0];
			y2 = ineqlines[curTarget][i][1][1];
			x3 = ineqlines[curTarget][i][2][0];
			y3 = ineqlines[curTarget][i][2][1];
		} else if (ineqlines[curTarget][i].length==2) { //two points set
			x2 = ineqlines[curTarget][i][1][0];
			y2 = ineqlines[curTarget][i][1][1];
			x3 = x;
			y3 = y;
		} else if (curIneqcurve==i && x!= null && ineqlines[curTarget][i].length==1) {
			x2 = x;
			y2 = y;
		}
		if (x3 != null) { //third point is set or varying; plot dot at point and shade that side
			ctx.save();
			ctx.fillStyle = ineqacolors[colornum];
			//ctx.fillStyle = "rgba(0,0,255,0.4)";
			//ctx.fillStyle = "rgb(0,255,0)";
			ctx.beginPath();

			if(ineqtypes[curTarget][i] <= 10.2){//linear inequality
				if (x2!=ineqlines[curTarget][i][0][0]) {
					var slope = (y2 - ineqlines[curTarget][i][0][1])/(x2-ineqlines[curTarget][i][0][0]);
				}
				if (Math.abs(x2-ineqlines[curTarget][i][0][0])<1 || Math.abs(slope)>100) {
					ctx.moveTo(ineqlines[curTarget][i][0][0],0);
					ctx.lineTo(ineqlines[curTarget][i][0][0],targets[curTarget].imgheight);
					if (x3>x2) {//shade right
						ctx.lineTo(targets[curTarget].imgwidth,targets[curTarget].imgheight);
						ctx.lineTo(targets[curTarget].imgwidth,0);
						ctx.closePath();
					} else {
						ctx.lineTo(0,targets[curTarget].imgheight);
						ctx.lineTo(0,0);
						ctx.closePath();
					}
				} else {
					var yb = slope*(x3 - x2) + y2;
					var yleft = ineqlines[curTarget][i][0][1] - slope*ineqlines[curTarget][i][0][0];
					var yright = ineqlines[curTarget][i][0][1] + slope*(targets[curTarget].imgwidth-ineqlines[curTarget][i][0][0]);

					ctx.moveTo(0,yleft);
					ctx.lineTo(targets[curTarget].imgwidth,yright);
					if (y3 > yb) { //shade above
						ctx.lineTo(targets[curTarget].imgwidth,targets[curTarget].imgheight);
						ctx.lineTo(0,targets[curTarget].imgheight);
						ctx.closePath();
					} else { //shade below
						ctx.lineTo(targets[curTarget].imgwidth,0);
						ctx.lineTo(0,0);
						ctx.closePath();
					}
				}
			} else if (ineqtypes[curTarget][i] <= 10.4) {//quadratic inequality shading
				shadeParabola(ctx,ineqlines[curTarget][i][0][0],ineqlines[curTarget][i][0][1],x2,y2,x3,y3,targets[curTarget].imgwidth,targets[curTarget].imgheight);
			} else { //abs inequality shading
                if (Math.abs(x2-ineqlines[curTarget][i][0][0])>1) { // only draw if not vertical
                    var slope = (y2 - ineqlines[curTarget][i][0][1])/(x2-ineqlines[curTarget][i][0][0]);
                    if (x2<ineqlines[curTarget][i][0][0]) {  //want slope on right
						slope *= -1;
                    }
                    var yb = slope*Math.abs(x3 - ineqlines[curTarget][i][0][0]) + ineqlines[curTarget][i][0][1];
                    var yleft = ineqlines[curTarget][i][0][1] + slope*ineqlines[curTarget][i][0][0];
					var yright = ineqlines[curTarget][i][0][1] + slope*(targets[curTarget].imgwidth-ineqlines[curTarget][i][0][0]);
                    if (y3 > yb) { //shade above
                        ctx.moveTo(targets[curTarget].imgwidth,targets[curTarget].imgheight);
                        ctx.lineTo(0,targets[curTarget].imgheight);
                    } else {
                        ctx.moveTo(targets[curTarget].imgwidth,0);
                        ctx.lineTo(0,0);
                    }
                    ctx.lineTo(0,yleft);
					ctx.lineTo(ineqlines[curTarget][i][0][0],ineqlines[curTarget][i][0][1]);
					ctx.lineTo(targets[curTarget].imgwidth,yright);
                }
            }
			ctx.fill();
			ctx.restore();
		}
		ctx.beginPath();

		if (x2 != null) { //at least one point set
			if(ineqtypes[curTarget][i] <= 10.2){//linear inequality
				if (x2!=ineqlines[curTarget][i][0][0]) {
					var slope = (y2 - ineqlines[curTarget][i][0][1])/(x2-ineqlines[curTarget][i][0][0]);
				}
				if (Math.abs(x2-ineqlines[curTarget][i][0][0])<1 || Math.abs(slope)>100) { //vert line
					//document.getElementById("ans0-0").innerHTML = 'vert';
					if(ineqtypes[curTarget][i]==10.2) {
						if (dragObj != null && dragObj.mode>=10 && dragObj.mode<11 && dragObj.num==i && dragObj.subnum==0) {
							ctx.dashedLine(ineqlines[curTarget][i][1][0],ineqlines[curTarget][i][1][1],ineqlines[curTarget][i][1][0],targets[curTarget].imgheight);
							ctx.dashedLine(ineqlines[curTarget][i][1][0],ineqlines[curTarget][i][1][1],ineqlines[curTarget][i][1][0],0);
						} else {
							ctx.dashedLine(ineqlines[curTarget][i][0][0],ineqlines[curTarget][i][0][1],ineqlines[curTarget][i][0][0],targets[curTarget].imgheight);
							ctx.dashedLine(ineqlines[curTarget][i][0][0],ineqlines[curTarget][i][0][1],ineqlines[curTarget][i][0][0],0);
						}
					} else {
						ctx.moveTo(ineqlines[curTarget][i][0][0],0);
						ctx.lineTo(ineqlines[curTarget][i][0][0],targets[curTarget].imgheight);
						ctx.stroke();
					}
				} else {
					//document.getElementById("ans0-0").innerHTML = slope;
					var yleft = ineqlines[curTarget][i][0][1] - slope*ineqlines[curTarget][i][0][0];
					var yright = ineqlines[curTarget][i][0][1] + slope*(targets[curTarget].imgwidth-ineqlines[curTarget][i][0][0]);
					//TODO:  fix for very large slopes;
					if (ineqtypes[curTarget][i]==10.2) {
						if (dragObj != null && dragObj.mode>=10 && dragObj.mode<11 && dragObj.num==i && dragObj.subnum==0) {
							ctx.dashedLine(ineqlines[curTarget][i][1][0],ineqlines[curTarget][i][1][1],targets[curTarget].imgwidth,yright);
							ctx.dashedLine(ineqlines[curTarget][i][1][0],ineqlines[curTarget][i][1][1],0,yleft);
						} else {
							ctx.dashedLine(ineqlines[curTarget][i][0][0],ineqlines[curTarget][i][0][1],targets[curTarget].imgwidth,yright);
							ctx.dashedLine(ineqlines[curTarget][i][0][0],ineqlines[curTarget][i][0][1],0,yleft);
						}
					} else {
						ctx.moveTo(0,yleft);
						ctx.lineTo(targets[curTarget].imgwidth,yright);
						ctx.stroke();
					}
				}
			} else if (ineqtypes[curTarget][i] <= 10.4) {//quadratic inequality
				var vx = ineqlines[curTarget][i][0][0];
				var vy = ineqlines[curTarget][i][0][1];
				if (x2 != vx) {
					ctx.save();
					if (ineqtypes[curTarget][i]==10.4) {//dashed parabola
						ctx.setLineDash([8,8]);
					}
					// draw each half out from the vertex, so dashes are anchored there
					if (y2==vy) {
						ctx.moveTo(vx,vy);
						ctx.lineTo(0,vy);
						ctx.moveTo(vx,vy);
						ctx.lineTo(targets[curTarget].imgwidth,vy);
					} else {
						var stretch = (y2 - vy)/((x2 - vx)*(x2 - vx));
						var qy = (y2>vy) ? targets[curTarget].imgheight : 0;
						var dx = Math.sqrt((qy - vy)/stretch);
						// quadratic bezier with horizontal tangent at vertex is exact
						ctx.moveTo(vx,vy);
						ctx.quadraticCurveTo(vx + dx/2,vy,vx + dx,qy);
						ctx.moveTo(vx,vy);
						ctx.quadraticCurveTo(vx - dx/2,vy,vx - dx,qy);
					}
					ctx.stroke();
					ctx.restore();
				}
			} else { //abs ineq
                if (x2!=ineqlines[curTarget][i][0][0]) {
                    var slope = (y2 - ineqlines[curTarget][i][0][1])/(x2-ineqlines[curTarget][i][0][0]);
                    if (x2<ineqlines[curTarget][i][0][0]) {  //want slope on right
						slope *= -1;
                    }
                    var yleft = ineqlines[curTarget][i][0][1] + slope*ineqlines[curTarget][i][0][0];
					var yright = ineqlines[curTarget][i][0][1] + slope*(targets[curTarget].imgwidth-ineqlines[curTarget][i][0][0]);

					if (ineqtypes[curTarget][i]==10.6) {
						if (dragObj != null && dragObj.mode>=10 && dragObj.mode<11 && dragObj.num==i && dragObj.subnum==0) {
							ctx.dashedLine(ineqlines[curTarget][i][0][0],ineqlines[curTarget][i][0][1],targets[curTarget].imgwidth,yright);
							ctx.dashedLine(ineqlines[curTarget][i][0][0],ineqlines[curTarget][i][0][1],0,yleft);
						} else {
							ctx.dashedLine(ineqlines[curTarget][i][0][0],ineqlines[curTarget][i][0][1],targets[curTarget].imgwidth,yright);
							ctx.dashedLine(ineqlines[curTarget][i][0][0],ineqlines[curTarget][i][0][1],0,yleft);
						}
					} else {
                        ctx.moveTo(0,yleft);
                        ctx.lineTo(ineqlines[curTarget][i][0][0],ineqlines[curTarget][i][0][1]);
						ctx.lineTo(targets[curTarget].imgwidth,yright);
						ctx.stroke();
					}
                }
            }
		}
        if (ineqtypes[curTarget][i] == targets[curTarget].mode || targets[curTarget].mode==-1) {
            ctx.beginPath();
            for (var j=0; j<ineqlines[curTarget][i].length; j++) {
                if (j==2) {
                    ctx.arc(ineqlines[curTarget][i][j][0],ineqlines[curTarget][i][j][1],4,0,Math.PI*2,true);
                    ctx.fill();
                } else {
                    ctx.fillRect(ineqlines[curTarget][i][j][0]-3,ineqlines[curTarget][i][j][1]-3,6,6);
                }
            }
            if (ineqlines[curTarget][i].length==1 && x2!=null) {
                ctx.fillRect(x2-3,y2-3,6,6);
            }
        }
		ctx.beginPath();
	}
	ctx.fillStyle = "rgb(0,0,255)";
	if (drawlocky[curTarget]==1) {
		ctx.lineWidth = 4;
	} else {
		ctx.lineWidth = 2;
	}
	ctx.strokeStyle = "rgb(0,0,255)";
	for (var i=0;i<tplines[curTarget].length; i++) {
		drawTPCurveWithDomain(ctx, i, x, y);
	}
	drawTPEndpoints(ctx);
	if (curTPcurve === null && tpHasAsymp.hasOwnProperty(targets[curTarget].mode)) { //has asymptotes
		ctx.strokeStyle = "rgb(200,200,200)";

		if (targets[curTarget].mode == 8.5) { //shifted exp, no current curve
			ctx.dashedLine(5,y,targets[curTarget].imgwidth,y);
		} else if (targets[curTarget].mode == 8.6) { //shifted log, no current curve
			ctx.dashedLine(x,5,x,targets[curTarget].imgwidth);
		} else if (targets[curTarget].mode == 8.2) { //rational
			ctx.dashedLine(5,y,targets[curTarget].imgwidth,y);
			ctx.dashedLine(x,5,x,targets[curTarget].imgheight);
		} else if (targets[curTarget].mode == 7.4 || targets[curTarget].mode == 7.5) { //hyperbola
			ctx.dashedLine(x,y,targets[curTarget].imgwidth,y+(targets[curTarget].imgwidth-x));
			ctx.dashedLine(x,y,targets[curTarget].imgwidth,y-(targets[curTarget].imgwidth-x));
			ctx.dashedLine(x,y,0,y-x);
			ctx.dashedLine(x,y,0,y+x);
		}
		ctx.beginPath();
		ctx.strokeStyle = "rgb(0,0,255)";
	}

	var linefirstx, linefirsty, linelastx, linelasty;
	ctx.fillStyle = 'rgba(0,0,255,.5)';
	for (var i=0;i<lines[curTarget].length; i++) {
		ctx.beginPath();
		for (var j=0;j<lines[curTarget][i].length; j++) {
			if (j==0) {
				ctx.moveTo(lines[curTarget][i][j][0],lines[curTarget][i][j][1]);
				linefirstx = lines[curTarget][i][j][0];
				linefirsty = lines[curTarget][i][j][1];
			} else {
				ctx.lineTo(lines[curTarget][i][j][0],lines[curTarget][i][j][1]);
				linelastx = lines[curTarget][i][j][0];
				linelasty = lines[curTarget][i][j][1];
			}
		}
		if (i==curLine && x!=null) {
			ctx.lineTo(x,y);
			linelastx = x;
			linelasty = y;
		}
		var arrowsize = targets[curTarget].imgwidth*.02;
		if (drawlocky[curTarget]==1 && linelastx>targets[curTarget].imgwidth*.98) {
			ctx.moveTo(linelastx,linelasty);
			ctx.lineTo(linelastx-arrowsize,linelasty+arrowsize);
			ctx.moveTo(linelastx,linelasty);
			ctx.lineTo(linelastx-arrowsize,linelasty-arrowsize);
		} else if (drawlocky[curTarget]==1 && linefirstx>targets[curTarget].imgwidth*.98) {
			ctx.moveTo(linefirstx,linefirsty);
			ctx.lineTo(linefirstx-arrowsize,linefirsty+arrowsize);
			ctx.moveTo(linefirstx,linefirsty);
			ctx.lineTo(linefirstx-arrowsize,linefirsty-arrowsize);
		}
		if (drawlocky[curTarget]==1 && linelastx<targets[curTarget].imgwidth*.02) {
			ctx.moveTo(linelastx,linelasty);
			ctx.lineTo(linelastx+arrowsize,linelasty+arrowsize);
			ctx.moveTo(linelastx,linelasty);
			ctx.lineTo(linelastx+arrowsize,linelasty-arrowsize);
		} else if (drawlocky[curTarget]==1 && linefirstx<targets[curTarget].imgwidth*.02) {
			ctx.moveTo(linefirstx,linefirsty);
			ctx.lineTo(linefirstx+arrowsize,linefirsty+arrowsize);
			ctx.moveTo(linefirstx,linefirsty);
			ctx.lineTo(linefirstx+arrowsize,linefirsty-arrowsize);
		}
		ctx.stroke();
		if (targets[curTarget].mode==-1) {
			ctx.fillStyle = "rgb(255,0,0)";
			for (var j=0;j<lines[curTarget][i].length; j++) {
				ctx.fillRect(lines[curTarget][i][j][0]-3,lines[curTarget][i][j][1]-3,6,6);
			}
			ctx.fillStyle = 'rgba(0,0,255,.5)';
		}
		if (targets[curTarget].dotline>1) {
			var ml = lines[curTarget][i].length-1;
			if (ml<1) {continue;}
			if (Math.pow((linelastx - linefirstx),2)+Math.pow((linelasty - linefirsty),2)<25) {
				//ctx.fillStyle('rgba(0,0,255,.5)');
				ctx.moveTo(lines[curTarget][i][0][0],lines[curTarget][i][0][1]);
				for (var j=1;j<lines[curTarget][i].length; j++) {
					ctx.lineTo(lines[curTarget][i][j][0],lines[curTarget][i][j][1]);
				}
				ctx.closePath();
				ctx.fill();
			}
		}
	}
	ctx.fillStyle = 'rgb(0,0,255)';
	ctx.beginPath();
	for (var i=0; i<dots[curTarget].length; i++) {
		ctx.moveTo(dots[curTarget][i][0]+5,dots[curTarget][i][1]);
		ctx.arc(dots[curTarget][i][0],dots[curTarget][i][1],5,0,Math.PI*2,true);
	}
	ctx.fill();
	if (targets[curTarget].dotline>0) {
		ctx.beginPath();
		for (var i=0;i<lines[curTarget].length; i++) {
			for (var j=0;j<lines[curTarget][i].length; j++) {
				if ((j==0) || Math.pow((lines[curTarget][i][j][0] - lines[curTarget][i][j-1][0]),2)+Math.pow((lines[curTarget][i][j][1] - lines[curTarget][i][j-1][1]),2)>25) {
					ctx.moveTo(lines[curTarget][i][j][0]+5,lines[curTarget][i][j][1]);
					ctx.arc(lines[curTarget][i][j][0],lines[curTarget][i][j][1],5,0,Math.PI*2,true);
				}
			}
		}
		ctx.fill();
	}

	ctx.fillStyle = "rgb(255,255,255)";
	ctx.beginPath();
	for (var i=0; i<odots[curTarget].length; i++) {
		ctx.moveTo(odots[curTarget][i][0]+5,odots[curTarget][i][1]);
		ctx.arc(odots[curTarget][i][0],odots[curTarget][i][1],4,0,Math.PI*2,true);
	}
	if (targets[curTarget].mode<3) {
		ctx.fill();
	} else {
		ctx.stroke();
	}
	ctx.lineWidth = 2;
	ctx.beginPath();
	for (var i=0; i<odots[curTarget].length; i++) {
		ctx.moveTo(odots[curTarget][i][0]+5,odots[curTarget][i][1]);
		ctx.arc(odots[curTarget][i][0],odots[curTarget][i][1],4,0,Math.PI*2,true);
	}
	ctx.stroke();

	for (var i=0;i<tplines[curTarget].length; i++) {
		//draw control points
		if (!targets[curTarget].kbmode && (tptypes[curTarget][i]==targets[curTarget].mode || targets[curTarget].mode==-1) && tpModeN[tptypes[curTarget][i]] > 1) {
			ctx.fillStyle = "rgb(255,0,0)";
			for (var j=0; j<tplines[curTarget][i].length; j++) {
				ctx.fillRect(tplines[curTarget][i][j][0]-3,tplines[curTarget][i][j][1]-3,6,6);
			}
			if (tplines[curTarget][i].length<tpModeN[targets[curTarget].mode] && x!=null && curTPcurve==i) {
				ctx.fillRect(x-3,y-3,6,6);
			}
			ctx.fillStyle = "rgb(0,0,255)";
		}
	}
    if (skipencode !== true) {
	    encodeDraw();
    }
	//targetOuts[curTarget].value =  php_serialize(lines[curTarget]) + ';;'+php_serialize(dots[curTarget])+ ';;'+php_serialize(odots[curTarget]);

}

// Builds the path (and draws any asymptotes) for twopoint curve i, without the final stroke
function drawTPCurvePath(ctx, i, x, y) {
	if (tptypes[curTarget][i]==4.1 || tptypes[curTarget][i]==4.2) {//solid triangle or square marker
		var mx = tplines[curTarget][i][0][0];
		var my = tplines[curTarget][i][0][1];
		ctx.beginPath();
		if (tptypes[curTarget][i]==4.1) {
			ctx.moveTo(mx, my-6);
			ctx.lineTo(mx+6, my+5);
			ctx.lineTo(mx-6, my+5);
			ctx.closePath();
		} else {
			ctx.rect(mx-5, my-5, 10, 10);
		}
		ctx.fill();
		ctx.beginPath();
	} else if (tptypes[curTarget][i]>=5 && tptypes[curTarget][i]<5.5) {//if a tpline
		var slope = null;
		var x2 = null;
		var y2 = null; var u, uperp;
		if (tplines[curTarget][i].length==2) {  //if two points set
			x2 = tplines[curTarget][i][1][0];
			y2 = tplines[curTarget][i][1][1];
		} else if (curTPcurve==i && x!=null && tplines[curTarget][i].length==1) {  //one point set, use mouse pos for third
			x2 = x;
			y2 = y;
		}
		if (x2 != null) { //at least one point set
			if (tptypes[curTarget][i]==5.3 || tptypes[curTarget][i]==5.4) {
				ctx.moveTo(tplines[curTarget][i][0][0],tplines[curTarget][i][0][1]);
				ctx.lineTo(x2,y2);
				if (tptypes[curTarget][i]==5.4) {
					var u = [x2 - tplines[curTarget][i][0][0], y2 - tplines[curTarget][i][0][1]];
					var d = Math.sqrt(u[0]*u[0]+u[1]*u[1]);
					if (d > 0.0001) {
					 	 u = [u[0]/d, u[1]/d];
					 	 uperp = [-u[1],u[0]];
					 	 ctx.moveTo(x2 - 15*u[0]-4*uperp[0],y2-15*u[1]-5*uperp[1]);
					 	 ctx.lineTo(x2,y2);
					 	 ctx.moveTo(x2 - 15*u[0]+4*uperp[0],y2-15*u[1]+5*uperp[1]);
					 	 ctx.lineTo(x2,y2);
					 }
				}
			} else {
				if (x2!=tplines[curTarget][i][0][0]) {
					var slope = (y2 - tplines[curTarget][i][0][1])/(x2-tplines[curTarget][i][0][0]);
				}
				if (Math.abs(x2-tplines[curTarget][i][0][0])<1 || Math.abs(slope)>100) { //vert line
					//document.getElementById("ans0-0").innerHTML = 'vert';
					if (tptypes[curTarget][i]==5.1) {
						ctx.dashedLine(tplines[curTarget][i][0][0],0,tplines[curTarget][i][0][0],targets[curTarget].imgheight);
					} else if (tptypes[curTarget][i]==5.2) {
						ctx.moveTo(tplines[curTarget][i][0][0],tplines[curTarget][i][0][1]);
						if (y2>tplines[curTarget][i][0][1]) {
							ctx.lineTo(tplines[curTarget][i][0][0],targets[curTarget].imgheight);
						} else {
							ctx.lineTo(tplines[curTarget][i][0][0],0);
						}
					} else {
						ctx.moveTo(tplines[curTarget][i][0][0],0);
						ctx.lineTo(tplines[curTarget][i][0][0],targets[curTarget].imgheight);
					}
				} else {
					var yleft = tplines[curTarget][i][0][1] - slope*tplines[curTarget][i][0][0];
					var yright = tplines[curTarget][i][0][1] + slope*(targets[curTarget].imgwidth-tplines[curTarget][i][0][0]);

					//document.getElementById("ans0-0").innerHTML = slope;
					var yleft = tplines[curTarget][i][0][1] - slope*tplines[curTarget][i][0][0];
					var yright = tplines[curTarget][i][0][1] + slope*(targets[curTarget].imgwidth-tplines[curTarget][i][0][0]);
					if (tptypes[curTarget][i]==5.1) {
						ctx.dashedLine(tplines[curTarget][i][0][0],tplines[curTarget][i][0][1],targets[curTarget].imgwidth,yright);
						ctx.dashedLine(tplines[curTarget][i][0][0],tplines[curTarget][i][0][1],0,yleft);
					} else if (tptypes[curTarget][i]==5.2) {
						ctx.moveTo(tplines[curTarget][i][0][0],tplines[curTarget][i][0][1]);
						if (x2>tplines[curTarget][i][0][0]) {
							ctx.lineTo(targets[curTarget].imgwidth,yright);
						} else {
							ctx.lineTo(0,yleft);
						}
					} else {
						//TODO:  fix for very large slopes;
						ctx.moveTo(0,yleft);
						ctx.lineTo(targets[curTarget].imgwidth,yright);
					}
				}
			}
		}
	} else if (tptypes[curTarget][i]==5.9) { //if a tp rectangle
		var y2 = null;
		var x2 = null;
		if (tplines[curTarget][i].length==2) {
			x2 = tplines[curTarget][i][1][0];
			y2 = tplines[curTarget][i][1][1];
		} else if (curTPcurve==i && x!=null && tplines[curTarget][i].length==1) {
			x2 = x;
			y2 = y;
		}
		if (x2 != null) {
			var x1 = tplines[curTarget][i][0][0];
			var y1 = tplines[curTarget][i][0][1];
			ctx.moveTo(x1,y1);
			ctx.lineTo(x2,y1);
			ctx.lineTo(x2,y2);
			ctx.lineTo(x1,y2);
			ctx.closePath();
			ctx.save();
			ctx.fillStyle = "rgba(0,0,255,0.2)"; // 20% opacity fill matching the rgb(0,0,255) stroke used for tplines
			ctx.fill();
			ctx.restore();
		}
	} else if (tptypes[curTarget][i]==5.8) { //if a tp trapezoid
		var y2 = null;
		var x2 = null;
		if (tplines[curTarget][i].length==2) {
			x2 = tplines[curTarget][i][1][0];
			y2 = tplines[curTarget][i][1][1];
		} else if (curTPcurve==i && x!=null && tplines[curTarget][i].length==1) {
			x2 = x;
			y2 = y;
		}
		if (x2 != null) {
			var x1 = tplines[curTarget][i][0][0];
			var y1 = tplines[curTarget][i][0][1];
			var originy = targets[curTarget].ymax*targets[curTarget].pixpery + targets[curTarget].imgborder;
			ctx.moveTo(x1,originy);
			ctx.lineTo(x1,y1);
			ctx.lineTo(x2,y2);
			ctx.lineTo(x2,originy);
			ctx.closePath();
			ctx.save();
			ctx.fillStyle = "rgba(0,0,255,0.2)"; // 20% opacity fill matching the rgb(0,0,255) stroke used for tplines
			ctx.fill();
			ctx.restore();
		}
	} else if (tptypes[curTarget][i]==6 || tptypes[curTarget][i]==6.1 || tptypes[curTarget][i]==6.2) {//if a tp parabola
		var y2 = null;
		var x2 = null;
		if (tplines[curTarget][i].length==2) {
			x2 = tplines[curTarget][i][1][0];
			y2 = tplines[curTarget][i][1][1];
		} else if (curTPcurve==i && x!=null && tplines[curTarget][i].length==1) {
			x2 = x;
			y2 = y;
		}
		if (x2 != null) {
			if (tptypes[curTarget][i]==6) {
				if (y2==tplines[curTarget][i][0][1]) {
					ctx.moveTo(0,y2);
					ctx.lineTo(targets[curTarget].imgwidth,y2);
				} else if (x2 == tplines[curTarget][i][0][0]) {
					ctx.moveTo(x2,tplines[curTarget][i][0][1]);
					if (y2>tplines[curTarget][i][0][1]) {
						ctx.lineTo(x2,targets[curTarget].imgheight);
					} else {
						ctx.lineTo(x2,0);
					}
				} else {
					var stretch = (y2 - tplines[curTarget][i][0][1])/((x2 - tplines[curTarget][i][0][0])*(x2 - tplines[curTarget][i][0][0]));
					if (y2>tplines[curTarget][i][0][1]) {
						//crosses at y=imgheight
						var inta = Math.sqrt((targets[curTarget].imgheight - tplines[curTarget][i][0][1])/stretch)+tplines[curTarget][i][0][0];
						var intb = -1*Math.sqrt((targets[curTarget].imgheight - tplines[curTarget][i][0][1])/stretch)+tplines[curTarget][i][0][0];
						var cnty = tplines[curTarget][i][0][1] - (targets[curTarget].imgheight - tplines[curTarget][i][0][1]);
						var qy = targets[curTarget].imgheight;
					} else {
						var inta = Math.sqrt((0 - tplines[curTarget][i][0][1])/stretch)+tplines[curTarget][i][0][0];
						var intb = -1*Math.sqrt((0 - tplines[curTarget][i][0][1])/stretch)+tplines[curTarget][i][0][0];
						var cnty = 2*tplines[curTarget][i][0][1];
						var qy = 0;
					}
					var cp1x = inta + 2.0/3.0*(tplines[curTarget][i][0][0] - inta);
					var cp1y = qy + 2.0/3.0*(cnty - qy);
					var cp2x = cp1x + (intb - inta)/3.0;
					var cp2y = cp1y;
					ctx.moveTo(inta,qy);
					ctx.bezierCurveTo(cp1x,cp1y,cp2x,cp2y,intb,qy);
				}
			} else if (tptypes[curTarget][i]==6.1) {
				if (x2==tplines[curTarget][i][0][0]) {
					ctx.moveTo(x2,0);
					ctx.lineTo(x2,targets[curTarget].imgheight);
				} else if (y2 == tplines[curTarget][i][0][1]) {
					ctx.moveTo(tplines[curTarget][i][0][0],y2);
					if (x2>tplines[curTarget][i][0][0]) {
						ctx.lineTo(targets[curTarget].imgwidth,y2);
					} else {
						ctx.lineTo(0,y2);
					}
				} else {
					var stretch = (x2 - tplines[curTarget][i][0][0])/((y2 - tplines[curTarget][i][0][1])*(y2 - tplines[curTarget][i][0][1]));
					if (x2>tplines[curTarget][i][0][0]) {
						//crosses at x=imgwidth
						var inta = Math.sqrt((targets[curTarget].imgwidth - tplines[curTarget][i][0][0])/stretch)+tplines[curTarget][i][0][1];
						var intb = -1*Math.sqrt((targets[curTarget].imgwidth - tplines[curTarget][i][0][0])/stretch)+tplines[curTarget][i][0][1];
						var cntx = tplines[curTarget][i][0][0] - (targets[curTarget].imgwidth - tplines[curTarget][i][0][0]);
						var qx = targets[curTarget].imgwidth;
					} else {
						var inta = Math.sqrt((0 - tplines[curTarget][i][0][0])/stretch)+tplines[curTarget][i][0][1];
						var intb = -1*Math.sqrt((0 - tplines[curTarget][i][0][0])/stretch)+tplines[curTarget][i][0][1];
						var cntx = 2*tplines[curTarget][i][0][0];
						var qx = 0;
					}
					var cp1y = inta + 2.0/3.0*(tplines[curTarget][i][0][1] - inta);
					var cp1x = qx + 2.0/3.0*(cntx - qx);
					var cp2y = cp1y + (intb - inta)/3.0;
					var cp2x = cp1x;
					ctx.moveTo(qx,inta);
					ctx.bezierCurveTo(cp1x,cp1y,cp2x,cp2y,qx,intb);
				}
			} else if (tptypes[curTarget][i]==6.2) {
				if (y2==tplines[curTarget][i][0][1]) {
					ctx.moveTo(tplines[curTarget][i][0][0],y2);
					ctx.lineTo(x2 < tplines[curTarget][i][0][0] ? 0 : targets[curTarget].imgwidth,y2);
				} else if (x2 == tplines[curTarget][i][0][0]) {
					ctx.moveTo(x2,tplines[curTarget][i][0][1]);
					if (y2>tplines[curTarget][i][0][1]) {
						ctx.lineTo(x2,targets[curTarget].imgheight);
					} else {
						ctx.lineTo(x2,0);
					}
				} else {
					var stretch = (y2 - tplines[curTarget][i][0][1])/((x2 - tplines[curTarget][i][0][0])*(x2 - tplines[curTarget][i][0][0]));
					var xm = (x2 < tplines[curTarget][i][0][0]) ? -1 : 1;
                        if (y2>tplines[curTarget][i][0][1]) {
						//crosses at y=imgheight
                            var xs = Math.sqrt((targets[curTarget].imgheight - tplines[curTarget][i][0][1])/stretch);
						var qy = targets[curTarget].imgheight;
					} else {
                            var xs = Math.sqrt((0 - tplines[curTarget][i][0][1])/stretch);
						var qy = 0;
					}
                        if (x2 < tplines[curTarget][i][0][0]) {
                            xs *= -1;
                        }
					var cp1x = tplines[curTarget][i][0][0] + 1.0/3.0*xs;
					var cp1y = tplines[curTarget][i][0][1];
					var cp2x = tplines[curTarget][i][0][0] + 2.0/3.0*xs;
					var cp2y = tplines[curTarget][i][0][1] + 1.0/3.0*stretch*xs*xs;
					ctx.moveTo(tplines[curTarget][i][0][0],tplines[curTarget][i][0][1]);
					ctx.bezierCurveTo(cp1x,cp1y,cp2x,cp2y,tplines[curTarget][i][0][0] + xs,qy);
				}
                }
		}
	} else if (tptypes[curTarget][i]==6.7) {//if a 3p parab
		var y2 = null;
		var x2 = null;
		var y3 = null;
		var x3 = null;
		if (tplines[curTarget][i].length==3) {
			x2 = tplines[curTarget][i][1][0];
			y2 = tplines[curTarget][i][1][1];
			x3 = tplines[curTarget][i][2][0];
			y3 = tplines[curTarget][i][2][1];
		} else if (tplines[curTarget][i].length==2) {
			x2 = tplines[curTarget][i][1][0];
			y2 = tplines[curTarget][i][1][1];
			x3 = x;
			y3 = y;
		} else if (curTPcurve==i && x!=null && tplines[curTarget][i].length==1) {
			x2 = x;
			y2 = y;
		}
		if (x3 != null && x1!=x2 && x2!=x3) {
			var x1 = tplines[curTarget][i][0][0];
			var y1 = tplines[curTarget][i][0][1];
			if (y1==y2 && y3==y2) {
				ctx.moveTo(0,y3);
				ctx.lineTo(targets[curTarget].imgwidth,y3);
			} else {
				var a = (x1*(y3-y2) + x2*(y1-y3) + x3*(y2-y1))/((x1-x2)*(x1-x3)*(x2-x3));
				var b = (y2-y1)/(x2-x1) - a*(x1+x2);
				var c = y1 - a*x1*x1 - b*x1;
				var h = -b/(2*a);
				var k  = (4*a*c - b*b)/(4*a);
				if (a>0) {
					//crosses at y=imgheight
					var inta = Math.sqrt((targets[curTarget].imgheight - k)/a)+h;
					var intb = -1*Math.sqrt((targets[curTarget].imgheight - k)/a)+h;
					var cnty = k - (targets[curTarget].imgheight - k);
					var qy = targets[curTarget].imgheight;
				} else {
					var inta = Math.sqrt((0 - k)/a)+h;
					var intb = -1*Math.sqrt((0 - k)/a)+h;
					var cnty = 2*k;
					var qy = 0;
				}
				var cp1x = inta + 2.0/3.0*(h - inta);
				var cp1y = qy + 2.0/3.0*(cnty - qy);
				var cp2x = cp1x + (intb - inta)/3.0;
				var cp2y = cp1y;
				ctx.moveTo(inta,qy);
				ctx.bezierCurveTo(cp1x,cp1y,cp2x,cp2y,intb,qy);
			}
		}
	} else if (tptypes[curTarget][i]==6.5) {//if a tp sqrtt
		var y2 = null;
		var x2 = null;
		if (tplines[curTarget][i].length==2) {
			x2 = tplines[curTarget][i][1][0];
			y2 = tplines[curTarget][i][1][1];
		} else if (curTPcurve==i && x!=null && tplines[curTarget][i].length==1) {
			x2 = x;
			y2 = y;
		}
		if (x2 != null && x2!=tplines[curTarget][i][0][0]) {
			if (y2==tplines[curTarget][i][0][1]) {
				ctx.moveTo(tplines[curTarget][i][0][0],y2);
				if (x2 > tplines[curTarget][i][0][0]) {
					ctx.lineTo(targets[curTarget].imgwidth,y2);
				} else {
					ctx.lineTo(0,y2);
				}
			} else {
				var flip = (x2 < tplines[curTarget][i][0][0])?-1:1;
				var stretch = (y2-tplines[curTarget][i][0][1])/Math.sqrt(flip*(x2-tplines[curTarget][i][0][0]));
				ctx.moveTo(tplines[curTarget][i][0][0],tplines[curTarget][i][0][1]);
				curx = tplines[curTarget][i][0][0]; cury = tplines[curTarget][i][0][1];

				do {
					curx += flip*3;
                        cury = stretch*Math.sqrt(flip*(curx - tplines[curTarget][i][0][0])) + tplines[curTarget][i][0][1];
					ctx.lineTo(curx, cury);
				} while (curx > 0 && curx < targets[curTarget].imgwidth && cury > 0 && cury < targets[curTarget].imgheight);
			}
		}
	} else if (tptypes[curTarget][i]==6.3) {//if a tp cubic
		var y2 = null;
		var x2 = null;
		if (tplines[curTarget][i].length==2) {
			x2 = tplines[curTarget][i][1][0];
			y2 = tplines[curTarget][i][1][1];
		} else if (curTPcurve==i && x!=null && tplines[curTarget][i].length==1) {
			x2 = x;
			y2 = y;
		}
		if (x2 != null && x2!=tplines[curTarget][i][0][0]) {
			if (y2==tplines[curTarget][i][0][1]) {
				ctx.moveTo(0,y2);
				ctx.lineTo(targets[curTarget].imgwidth,y2);
			} else {
				var stretch = (y2-tplines[curTarget][i][0][1])/safepow(x2-tplines[curTarget][i][0][0], 3);
				var cury = 0;
				for (var curx=0;curx < targets[curTarget].imgwidth+4;curx += 1) {
					cury = stretch*safepow(curx-tplines[curTarget][i][0][0],3) + tplines[curTarget][i][0][1];
					if (cury<-100) { cury = -100;}
					if (cury>targets[curTarget].imgheight+100) { cury=targets[curTarget].imgheight+100;}
					if (curx==0) {
						ctx.moveTo(curx,cury);
					} else {
						ctx.lineTo(curx,cury);
					}
				}
			}
		}
	} else if (tptypes[curTarget][i]==6.6) {//if a tp cube root
		var y2 = null;
		var x2 = null;
		if (tplines[curTarget][i].length==2) {
			x2 = tplines[curTarget][i][1][0];
			y2 = tplines[curTarget][i][1][1];
		} else if (curTPcurve==i && x!=null && tplines[curTarget][i].length==1) {
			x2 = x;
			y2 = y;
		}
		if (x2 != null && x2!=tplines[curTarget][i][0][0]) {
			if (y2==tplines[curTarget][i][0][1]) {
				ctx.moveTo(0,y2);
				ctx.lineTo(targets[curTarget].imgwidth,y2);
			} else {
				var stretch = (y2-tplines[curTarget][i][0][1])/safepow(x2-tplines[curTarget][i][0][0], 1/3);
				var cury = 0;
				for (var curx=0;curx < targets[curTarget].imgwidth+4;curx += 1) {
					cury = stretch*safepow(curx-tplines[curTarget][i][0][0], 1/3) + tplines[curTarget][i][0][1];
					//if (curx==90) {console.log(originy+","+tplines[curTarget][i][0][0]+","+tplines[curTarget][i][0][1]+","+curx+","+cury)};
					if (cury<-100) { cury = -100;}
					if (cury>targets[curTarget].imgheight+100) { cury=targets[curTarget].imgheight+100;}
					if (curx==0) {
						ctx.moveTo(curx,cury);
					} else {
						ctx.lineTo(curx,cury);
					}
				}
			}
		}
	} else if (tptypes[curTarget][i]>=7 && tptypes[curTarget][i]<8) {//if a tp circle
		var y2 = null;
		var x2 = null;
		if (tplines[curTarget][i].length==2) {
			x2 = tplines[curTarget][i][1][0];
			y2 = tplines[curTarget][i][1][1];
		} else if (curTPcurve==i && x!=null && tplines[curTarget][i].length==1) {
			x2 = x;
			y2 = y;
		}
		if (x2 != null && (x2!=tplines[curTarget][i][0][0] || y2!=tplines[curTarget][i][0][1])) {
			if (tptypes[curTarget][i]==7) { //is a tp circle
                    // old code: required square grid
				//var rad = Math.sqrt((x2-tplines[curTarget][i][0][0])*(x2-tplines[curTarget][i][0][0]) + (y2-tplines[curTarget][i][0][1])*(y2-tplines[curTarget][i][0][1]));
				//ctx.arc(tplines[curTarget][i][0][0],tplines[curTarget][i][0][1],rad,0,2*Math.PI,true);
                    // new code: draw as ellipse
                    var dx = Math.abs(x2-tplines[curTarget][i][0][0]);
				var dy = Math.abs(y2-tplines[curTarget][i][0][1]);
                    // convert to coordinate values to find radius
                    var dxv = dx / targets[curTarget].pixperx;
                    var dyv = dy / targets[curTarget].pixpery;
                    var rad = Math.sqrt(dxv*dxv+dyv*dyv);
                    ctx.save(); // save state
				ctx.beginPath();
                    // scale to grid
                    var rx = rad*targets[curTarget].pixperx;
                    var ry = rad*targets[curTarget].pixpery;
				ctx.translate(tplines[curTarget][i][0][0]-rx, tplines[curTarget][i][0][1]-ry);
				ctx.scale(rx, ry);
				ctx.arc(1, 1, 1, 0, 2 * Math.PI, false);
				ctx.restore(); // restore to original state
			} else if (tptypes[curTarget][i]==7.2) { //if a tp ellipse
				var rx = Math.abs(x2-tplines[curTarget][i][0][0]);
				var ry = Math.abs(y2-tplines[curTarget][i][0][1]);
				if (curTPcurve==i || (dragObj != null && dragObj.num==i)) {
					ctx.strokeStyle = "rgb(0,255,255)";
					ctx.lineWidth = 1;
					ctx.dashedLine(x2,y2,x2-2*(x2-tplines[curTarget][i][0][0]),y2,5);
					ctx.dashedLine(x2,y2,x2,y2-2*(y2-tplines[curTarget][i][0][1]),5);
					ctx.dashedLine(x2,y2-2*(y2-tplines[curTarget][i][0][1]),x2-2*(x2-tplines[curTarget][i][0][0]),y2-2*(y2-tplines[curTarget][i][0][1]),5);
					ctx.dashedLine(x2-2*(x2-tplines[curTarget][i][0][0]),y2,x2-2*(x2-tplines[curTarget][i][0][0]),y2-2*(y2-tplines[curTarget][i][0][1]),5);
					ctx.lineWidth = 2;
				}
				ctx.strokeStyle = "rgb(0,0,255)";
				ctx.save(); // save state
				ctx.beginPath();
				ctx.translate(tplines[curTarget][i][0][0]-rx, tplines[curTarget][i][0][1]-ry);
				ctx.scale(rx, ry);
				ctx.arc(1, 1, 1, 0, 2 * Math.PI, false);
				ctx.restore(); // restore to original state
			} else if (tptypes[curTarget][i]==7.4) { //if a tp vert hyperbola
				var b = Math.abs(x2-tplines[curTarget][i][0][0]);
				var a = Math.abs(y2-tplines[curTarget][i][0][1]);
				var m = Math.abs(a/b);
				ctx.strokeStyle = asymcolor;
				ctx.dashedLine(tplines[curTarget][i][0][0],tplines[curTarget][i][0][1],targets[curTarget].imgwidth,tplines[curTarget][i][0][1]+m*(targets[curTarget].imgwidth-tplines[curTarget][i][0][0]));
				ctx.dashedLine(tplines[curTarget][i][0][0],tplines[curTarget][i][0][1],targets[curTarget].imgwidth,tplines[curTarget][i][0][1]-m*(targets[curTarget].imgwidth-tplines[curTarget][i][0][0]));
				ctx.dashedLine(tplines[curTarget][i][0][0],tplines[curTarget][i][0][1],0,tplines[curTarget][i][0][1]-m*tplines[curTarget][i][0][0]);
				ctx.dashedLine(tplines[curTarget][i][0][0],tplines[curTarget][i][0][1],0,tplines[curTarget][i][0][1]+m*tplines[curTarget][i][0][0]);
				if (curTPcurve==i || (dragObj != null && dragObj.num==i)) {
					ctx.strokeStyle = "rgb(0,255,255)";
					ctx.lineWidth = 1;
					ctx.dashedLine(x2,y2,x2-2*(x2-tplines[curTarget][i][0][0]),y2,5);
					ctx.dashedLine(x2,y2,x2,y2-2*(y2-tplines[curTarget][i][0][1]),5);
					ctx.dashedLine(x2,y2-2*(y2-tplines[curTarget][i][0][1]),x2-2*(x2-tplines[curTarget][i][0][0]),y2-2*(y2-tplines[curTarget][i][0][1]),5);
					ctx.dashedLine(x2-2*(x2-tplines[curTarget][i][0][0]),y2,x2-2*(x2-tplines[curTarget][i][0][0]),y2-2*(y2-tplines[curTarget][i][0][1]),5);
					ctx.lineWidth = 2;
				}
				ctx.beginPath();
				ctx.strokeStyle = "rgb(0,0,255)";
				for (var curx=0;curx < targets[curTarget].imgwidth+4;curx += 3) {
					cury = tplines[curTarget][i][0][1] + Math.sqrt((Math.pow(curx-tplines[curTarget][i][0][0], 2)/(b*b) + 1)*a*a);
					if (cury<-100) { cury = -100;}
					if (cury>targets[curTarget].imgheight+100) { cury=targets[curTarget].imgheight+100;}
					if (curx==0) {
						ctx.moveTo(curx,cury);
					} else {
						ctx.lineTo(curx,cury);
					}
				}
				ctx.stroke();
				ctx.beginPath();
				for (var curx=0;curx < targets[curTarget].imgwidth+4;curx += 3) {
					cury = tplines[curTarget][i][0][1] - Math.sqrt((Math.pow(curx-tplines[curTarget][i][0][0], 2)/(b*b) + 1)*a*a);
					if (cury<-100) { cury = -100;}
					if (cury>targets[curTarget].imgheight+100) { cury=targets[curTarget].imgheight+100;}
					if (curx==0) {
						ctx.moveTo(curx,cury);
					} else {
						ctx.lineTo(curx,cury);
					}
				}
			} else if (tptypes[curTarget][i]==7.5) { //if a tp horiz hyperbola
				var a = Math.abs(x2-tplines[curTarget][i][0][0]);
				var b = Math.abs(y2-tplines[curTarget][i][0][1]);
				var m = Math.abs(b/a);
				ctx.strokeStyle = asymcolor;
				ctx.dashedLine(tplines[curTarget][i][0][0],tplines[curTarget][i][0][1],targets[curTarget].imgwidth,tplines[curTarget][i][0][1]+m*(targets[curTarget].imgwidth-tplines[curTarget][i][0][0]));
				ctx.dashedLine(tplines[curTarget][i][0][0],tplines[curTarget][i][0][1],targets[curTarget].imgwidth,tplines[curTarget][i][0][1]-m*(targets[curTarget].imgwidth-tplines[curTarget][i][0][0]));
				ctx.dashedLine(tplines[curTarget][i][0][0],tplines[curTarget][i][0][1],0,tplines[curTarget][i][0][1]-m*tplines[curTarget][i][0][0]);
				ctx.dashedLine(tplines[curTarget][i][0][0],tplines[curTarget][i][0][1],0,tplines[curTarget][i][0][1]+m*tplines[curTarget][i][0][0]);
				if (curTPcurve==i || (dragObj != null && dragObj.num==i)) {
					ctx.strokeStyle = "rgb(0,255,255)";
					ctx.lineWidth = 1;
					ctx.dashedLine(x2,y2,x2-2*(x2-tplines[curTarget][i][0][0]),y2,5);
					ctx.dashedLine(x2,y2,x2,y2-2*(y2-tplines[curTarget][i][0][1]),5);
					ctx.dashedLine(x2,y2-2*(y2-tplines[curTarget][i][0][1]),x2-2*(x2-tplines[curTarget][i][0][0]),y2-2*(y2-tplines[curTarget][i][0][1]),5);
					ctx.dashedLine(x2-2*(x2-tplines[curTarget][i][0][0]),y2,x2-2*(x2-tplines[curTarget][i][0][0]),y2-2*(y2-tplines[curTarget][i][0][1]),5);
					ctx.lineWidth = 2;
				}
				ctx.beginPath();
				ctx.strokeStyle = "rgb(0,0,255)";
				for (var cury=0;cury < targets[curTarget].imgwidth+4;cury += 3) {
					curx = tplines[curTarget][i][0][0] + Math.sqrt((Math.pow(cury-tplines[curTarget][i][0][1], 2)/(b*b) + 1)*a*a);
					if (curx<-100) { curx = -100;}
					if (curx>targets[curTarget].imgwidth+100) { curx=targets[curTarget].imgwidth+100;}
					if (cury==0) {
						ctx.moveTo(curx,cury);
					} else {
						ctx.lineTo(curx,cury);
					}
				}
				ctx.stroke();
				ctx.beginPath();
				for (var cury=0;cury < targets[curTarget].imgwidth+4;cury += 3) {
					curx = tplines[curTarget][i][0][0] - Math.sqrt((Math.pow(cury-tplines[curTarget][i][0][1], 2)/(b*b) + 1)*a*a);
					if (curx<-100) { curx = -100;}
					if (curx>targets[curTarget].imgwidth+100) { curx=targets[curTarget].imgwidth+100;}
					if (cury==0) {
						ctx.moveTo(curx,cury);
					} else {
						ctx.lineTo(curx,cury);
					}
				}
			}
		}
	} else if (tptypes[curTarget][i]==8) {//if a tp absolute value
		var slope = null;
		var x2 = null;
		var y2 = null;
		if (tplines[curTarget][i].length==2) {  //if two points set
			x2 = tplines[curTarget][i][1][0];
			y2 = tplines[curTarget][i][1][1];
		} else if (curTPcurve==i && x!=null && tplines[curTarget][i].length==1) {  //one point set, use mouse pos for third
			x2 = x;
			y2 = y;
		}
		if (x2 != null) { //at least one point set
			if (x2!=tplines[curTarget][i][0][0]) {
				var slope = (y2 - tplines[curTarget][i][0][1])/(x2-tplines[curTarget][i][0][0]);
				if (x2<tplines[curTarget][i][0][0]) {  //want slope on right
					slope *= -1;
				}
			}
			if (Math.abs(x2-tplines[curTarget][i][0][0])<1 || Math.abs(slope)>100) { //vert line
				ctx.moveTo(tplines[curTarget][i][0][0],tplines[curTarget][i][0][1]);
				if (y2>tplines[curTarget][i][0][1]) {
					ctx.lineTo(tplines[curTarget][i][0][0],targets[curTarget].imgheight);
				} else {
					ctx.lineTo(tplines[curTarget][i][0][0],0);
				}
			} else {
				var yleft = tplines[curTarget][i][0][1] + slope*tplines[curTarget][i][0][0];
				var yright = tplines[curTarget][i][0][1] + slope*(targets[curTarget].imgwidth-tplines[curTarget][i][0][0]);
				ctx.moveTo(0,yleft);
				ctx.lineTo(tplines[curTarget][i][0][0],tplines[curTarget][i][0][1]);
				ctx.lineTo(targets[curTarget].imgwidth,yright);

			}

		}
	} else if (tptypes[curTarget][i]==8.3) {//if a tp exponential (unshifted)
		var y2 = null;
		var x2 = null;
		if (tplines[curTarget][i].length==2) {
			x2 = tplines[curTarget][i][1][0];
			y2 = tplines[curTarget][i][1][1];
		} else if (curTPcurve==i && x!=null && tplines[curTarget][i].length==1) {
			x2 = x;
			y2 = y;
		}
		if (x2 != null && x2!=tplines[curTarget][i][0][0]) {
			if (y2==tplines[curTarget][i][0][1]) {
				ctx.moveTo(0,y2);
				ctx.lineTo(targets[curTarget].imgwidth,y2);
			} else {
				// (x1, y1) (x2, y2)
				// b^(x2-x1) = y2/y1
				// a = y1/b^x1

				var originy = targets[curTarget].ymax*targets[curTarget].pixpery + targets[curTarget].imgborder;
				var adjy1 = originy - tplines[curTarget][i][0][1];
				var adjy2 = originy - y2;
				if (adjy1*adjy2>0 && x2 != tplines[curTarget][i][0][0]) {
					var expbase = safepow(adjy2/adjy1, 1/(x2-tplines[curTarget][i][0][0]));
					var stretch = adjy2/safepow(expbase,x2);
					ctx.moveTo(tplines[curTarget][i][0][0],tplines[curTarget][i][0][1]);
					var cury = 0;
					for (var curx=0;curx < targets[curTarget].imgwidth+4;curx += 3) {
						cury = originy - stretch*safepow(expbase,curx);
						if (cury<-100) { cury = -100;}
						if (cury>targets[curTarget].imgheight+100) { cury=targets[curTarget].imgheight+100;}
						if (curx==0) {
							ctx.moveTo(curx,cury);
						} else {
							ctx.lineTo(curx,cury);
						}
					}
				}
			}
		}
	} else if (tptypes[curTarget][i]==8.4) {//if a tp log (unshifted)
		var y2 = null;
		var x2 = null;
		if (tplines[curTarget][i].length==2) {
			x2 = tplines[curTarget][i][1][0];
			y2 = tplines[curTarget][i][1][1];
		} else if (curTPcurve==i && x!=null && tplines[curTarget][i].length==1) {
			x2 = x;
			y2 = y;
		}
		if (x2 != null && x2!=tplines[curTarget][i][0][0] && y2!=tplines[curTarget][i][0][1]) {
			// Treat as x = ab^y
			// (x1, y1) (x2, y2)
			// b^(y2-y1) = x2/x1
			// a = x1/b^y1

			var originx = -targets[curTarget].xmin*targets[curTarget].pixperx + targets[curTarget].imgborder;
			var adjx1 = originx - tplines[curTarget][i][0][0];
			var adjx2 = originx - x2;
			if (adjx1*adjx2>0 && y2 != tplines[curTarget][i][0][1]) {
				var expbase = safepow(adjx2/adjx1, 1/(y2-tplines[curTarget][i][0][1]));
				var stretch = adjx2/safepow(expbase,y2);
				ctx.moveTo(tplines[curTarget][i][0][0],tplines[curTarget][i][0][1]);
				var cury = 0;
				for (var cury=0;cury < targets[curTarget].imgheight+4;cury += 3) {
					curx = originx - stretch*safepow(expbase,cury);
					if (curx<-100) { curx = -100;}
					if (curx>targets[curTarget].imgwidth+100) { curx=targets[curTarget].imgwidth+100;}
					if (cury==0) {
						ctx.moveTo(curx,cury);
					} else {
						ctx.lineTo(curx,cury);
					}
				}
			}

		}
	} else if (tptypes[curTarget][i]==8.5) {//if a 3p exponential (shifted)
		var y2 = null;
		var x2 = null;
		var y3 = null;
		var x3 = null;
		if (tplines[curTarget][i].length==3) {
			x2 = tplines[curTarget][i][1][0];
			y2 = tplines[curTarget][i][1][1];
			x3 = tplines[curTarget][i][2][0];
			y3 = tplines[curTarget][i][2][1];
		} else if (tplines[curTarget][i].length==2) {
			x2 = tplines[curTarget][i][1][0];
			y2 = tplines[curTarget][i][1][1];
			x3 = x;
			y3 = y;
		} else if (curTPcurve==i && x!=null && tplines[curTarget][i].length==1) {
			x2 = x;
			y2 = y;
		}
		var y1 = tplines[curTarget][i][0][1];
		ctx.strokeStyle = asymcolor;
		ctx.dashedLine(5,y1,targets[curTarget].imgwidth,y1);
		ctx.beginPath();
		ctx.strokeStyle = "rgb(0,0,255)";
		if (x3 != null && x3!=x2) {
			if (y3==y2) {
				ctx.moveTo(0,y3);
				ctx.lineTo(targets[curTarget].imgwidth,y3);
			} else {
				// (x2, y2-y1) (x3, y3-y1)
				// b^(x3-x2) = (y3-y1)/(y2-y1)
				// a = (y3-y1)/b^x3

				var adjy2 = y1 - y2;
				var adjy3 = y1 - y3;
				if (adjy2*adjy3>0 && x3 != x2) {
					var expbase = safepow(adjy3/adjy2, 1/(x3-x2));
					var stretch = adjy3/safepow(expbase,x3);
					ctx.moveTo(x2,y2);
					var cury = 0;
					for (var curx=0;curx < targets[curTarget].imgwidth+4;curx += 3) {
						cury = y1 - stretch*safepow(expbase,curx);
						if (cury<-100) { cury = -100;}
						if (cury>targets[curTarget].imgheight+100) { cury=targets[curTarget].imgheight+100;}
						if (curx==0) {
							ctx.moveTo(curx,cury);
						} else {
							ctx.lineTo(curx,cury);
						}
					}
				}
			}
		}
	} else if (tptypes[curTarget][i]==8.6) {//if a 3p log (shifted)
		var y2 = null;
		var x2 = null;
		var y3 = null;
		var x3 = null;
		if (tplines[curTarget][i].length==3) {
			x2 = tplines[curTarget][i][1][0];
			y2 = tplines[curTarget][i][1][1];
			x3 = tplines[curTarget][i][2][0];
			y3 = tplines[curTarget][i][2][1];
		} else if (tplines[curTarget][i].length==2) {
			x2 = tplines[curTarget][i][1][0];
			y2 = tplines[curTarget][i][1][1];
			x3 = x;
			y3 = y;
		} else if (curTPcurve==i && x!=null && tplines[curTarget][i].length==1) {
			x2 = x;
			y2 = y;
		}
		var x1 = tplines[curTarget][i][0][0];
		ctx.strokeStyle = asymcolor;
		ctx.dashedLine(x1,5,x1,targets[curTarget].imgheight);
		ctx.beginPath();
		ctx.strokeStyle = "rgb(0,0,255)";
		if (x3 != null && x3!=x2 && y3!=y2) {
			// treat as x = ab^y + c
			// (x2-x1, y2) (x3-x1, y3)
			// b^(y3-y2) = (x3-x1)/(x2-x1)
			// a = (x2-x1)/b^y2

			var adjx2 = x2 - x1;
			var adjx3 = x3 - x1;
			if (adjx2*adjx3>0) {
				var expbase = safepow(adjx3/adjx2, 1/(y3-y2));
				var stretch = adjx3/safepow(expbase,y3);
				ctx.moveTo(x2,y2);
				var curx = 0;
				for (var cury=0;cury < targets[curTarget].imgheight+4;cury += 3) {
					curx = x1 + stretch*safepow(expbase,cury);
					if (curx<-100) { curx = -100;}
					if (curx>targets[curTarget].imgwidth+100) { curx=targets[curTarget].imgwidth+100;}
					if (cury==0) {
						ctx.moveTo(curx,cury);
					} else {
						ctx.lineTo(curx,cury);
					}
				}
			}
		}
	} else if (tptypes[curTarget][i]==8.2) {//if a tp linear/linear rational
		var y2 = null;
		var x2 = null;
		if (tplines[curTarget][i].length==2) {
			x2 = tplines[curTarget][i][1][0];
			y2 = tplines[curTarget][i][1][1];
		} else if (curTPcurve==i && x!=null && tplines[curTarget][i].length==1) {
			x2 = x;
			y2 = y;
		}
		ctx.strokeStyle = asymcolor;
		ctx.dashedLine(5,tplines[curTarget][i][0][1],targets[curTarget].imgwidth,tplines[curTarget][i][0][1]);
		ctx.dashedLine(tplines[curTarget][i][0][0],5,tplines[curTarget][i][0][0],targets[curTarget].imgheight);
		ctx.beginPath();
		ctx.strokeStyle = "rgb(0,0,255)";
		if (x2 != null && x2!=tplines[curTarget][i][0][0] && y2!=tplines[curTarget][i][0][1]) {

			//y = c/(x-p) + k
			var stretch = (y2 - tplines[curTarget][i][0][1])*(x2 - tplines[curTarget][i][0][0]);

			for (var curx=tplines[curTarget][i][0][0]-1;curx>-4;curx -= 3) {
				cury = stretch/(curx - tplines[curTarget][i][0][0]) + tplines[curTarget][i][0][1];
				if (cury<-100) { cury = -100;}
				if (cury>targets[curTarget].imgheight+100) { cury=targets[curTarget].imgheight+100;}
				if (curx==tplines[curTarget][i][0][0]-1) {
					ctx.moveTo(curx,cury);
				} else {
					ctx.lineTo(curx,cury);
				}
			}
			for (var curx=tplines[curTarget][i][0][0]+1;curx<targets[curTarget].imgwidth+4;curx += 3) {
				cury = stretch/(curx - tplines[curTarget][i][0][0]) + tplines[curTarget][i][0][1];
				if (cury<-100) { cury = -100;}
				if (cury>targets[curTarget].imgheight+100) { cury=targets[curTarget].imgheight+100;}
				if (curx==tplines[curTarget][i][0][0]+1) {
					ctx.moveTo(curx,cury);
				} else {
					ctx.lineTo(curx,cury);
				}
			}
			ctx.stroke();
		}
	} else if (tptypes[curTarget][i]==9  || tptypes[curTarget][i]==9.1 ) {//if a tp sin/cos
		var y2 = null;
		var x2 = null;
		if (tplines[curTarget][i].length==2) {
			x2 = tplines[curTarget][i][1][0];
			y2 = tplines[curTarget][i][1][1];
		} else if (curTPcurve==i && x!=null && tplines[curTarget][i].length==1) {
			x2 = x;
			y2 = y;
		}
		if (x2 != null && x2!=tplines[curTarget][i][0][0]) {
			if (y2==tplines[curTarget][i][0][1]) {
				ctx.moveTo(0,y2);
				ctx.lineTo(targets[curTarget].imgwidth,y2);
			} else {
				if (tptypes[curTarget][i]==9) {
					var amp = -1*Math.abs(y2-tplines[curTarget][i][0][1])/2;
					var mid = (y2+tplines[curTarget][i][0][1])/2;
					var stretch = Math.PI/Math.abs(x2-tplines[curTarget][i][0][0]);
					var horizs = (y2 < tplines[curTarget][i][0][1])?x2:tplines[curTarget][i][0][0];
				} else if (tptypes[curTarget][i]==9.1) {
					var amp = -1*Math.abs(y2-tplines[curTarget][i][0][1]);
					var mid = tplines[curTarget][i][0][1];
					var stretch = 0.5*Math.PI/Math.abs(x2-tplines[curTarget][i][0][0]);
					var horizs = (y2 < tplines[curTarget][i][0][1])?x2:(x2+2*Math.abs(x2-tplines[curTarget][i][0][0]));
				}

				var cury = 0;
				for (var curx=0;curx < targets[curTarget].imgwidth+4;curx += 3) {
					cury = amp*Math.cos(stretch*(curx - horizs)) + mid;
					if (curx==0) {
						ctx.moveTo(curx,cury);
					} else {
						ctx.lineTo(curx,cury);
					}
				}
			}
		}
	} else if (tptypes[curTarget][i]==9.2) {//if a tp tangent
		var y2 = null;
		var x2 = null;
		var y3 = null;
		var x3 = null;
		if (tplines[curTarget][i].length==3) {
			x2 = tplines[curTarget][i][1][0];
			y2 = tplines[curTarget][i][1][1];
			x3 = tplines[curTarget][i][2][0];
			y3 = tplines[curTarget][i][2][1];
		} else if (tplines[curTarget][i].length==2) {
			x2 = tplines[curTarget][i][1][0];
			y2 = tplines[curTarget][i][1][1];
			x3 = x;
			y3 = y;
		} else if (curTPcurve==i && x!=null && tplines[curTarget][i].length==1) {
			x2 = x;
			y2 = y;
		}
		var x1 = tplines[curTarget][i][0][0];
		var y1 = tplines[curTarget][i][0][1];
		var asymp = [];
		if (x2 != null && Math.abs(x2-x1)>2) {
			// draw asymptotes
			// y = atan(b(x-h))+k    b=pi/period
			ctx.strokeStyle = asymcolor;
			var mid = y1;
			var horizs = x1;
			var period = 2*Math.round(Math.abs(x2-x1));
			var n=0;
			while (x2 + period*n < targets[curTarget].imgwidth) {
				// draw asymptote
				ctx.dashedLine(x2 + period*n,0,x2 + period*n,targets[curTarget].imgheight);
				asymp.push(x2 + period*n);
				n++;
			}
			n=-1;
			while (x2 + period*n > 0) {
				// draw asymptote
				ctx.dashedLine(x2 + period*n,0,x2 + period*n,targets[curTarget].imgheight);
				asymp.push(x2 + period*n);
				n--;
			}
			ctx.beginPath();
			ctx.strokeStyle = "rgb(0,0,255)";
			if (x3 != null && x3!=x2 && x3!=x1 && y3!=y1 && (Math.round(Math.abs(2*(x3-x1)))%period) != 0) {
				// draw curve
				// y = atan(b(x-h))+k    b=pi/period
				var stretch = Math.PI/period;
				var amp = (y3-y1)/Math.tan(stretch*(x3-x1));
				
				asymp.push(targets[curTarget].imgwidth+1);
				asymp.sort(function(a,b) { return a - b; });

				var leftstart=0, rightend, cury;
				for (var cursec=0;cursec<asymp.length;cursec++) {
					rightend = asymp[cursec];
					if (cursec > 0) {
						leftstart = asymp[cursec - 1] + 1;
					}
					for (var curx=leftstart;curx < rightend;curx += 1) {
						cury = amp*Math.tan(stretch*(curx - horizs)) + mid;
						if ((cursec > 0 && curx == leftstart) || 
							(cursec < asymp.length - 1 && rightend-curx <= 1)
						) {
							if (cury > y1 && cury < targets[curTarget].imgheight) {
								cury = targets[curTarget].imgheight;
							} else if (cury < y1 && cury > 0) {
								cury = 0;
							}
						}
						if (curx==leftstart) {
							ctx.moveTo(curx,cury);
						} else {
							ctx.lineTo(curx,cury);
						}
					}
				}
			}
		}
	} else if (tptypes[curTarget][i]==9.3 ) {//if a tp sec/csc
		var y2 = null;
		var x2 = null;
		if (tplines[curTarget][i].length==2) {
			x2 = tplines[curTarget][i][1][0];
			y2 = tplines[curTarget][i][1][1];
		} else if (curTPcurve==i && x!=null && tplines[curTarget][i].length==1) {
			x2 = x;
			y2 = y;
		}
		if (x2 != null && x2!=tplines[curTarget][i][0][0] && y2!=tplines[curTarget][i][0][1]) {
			var amp = -1*Math.abs(y2-tplines[curTarget][i][0][1])/2;
			var mid = (y2+tplines[curTarget][i][0][1])/2;
			var period = Math.abs(x2-tplines[curTarget][i][0][0]);
			var stretch = Math.PI/period;
			var horizs = (y2 < tplines[curTarget][i][0][1])?x2:tplines[curTarget][i][0][0];

			ctx.strokeStyle = asymcolor;
			var n=0;
			var asymbase = (x2+tplines[curTarget][i][0][0])/2;
			var asymp = [];
			while (asymbase + period*n < targets[curTarget].imgwidth) {
				// draw asymptote
				ctx.dashedLine(asymbase + period*n,0,asymbase + period*n,targets[curTarget].imgheight);
				asymp.push(asymbase + period*n);
				n++;
			}
			n=-1;
			while (asymbase + period*n > 0) {
				// draw asymptote
				ctx.dashedLine(asymbase + period*n,0,asymbase + period*n,targets[curTarget].imgheight);
				asymp.push(asymbase + period*n);
				n--;
			}
			ctx.beginPath();
			ctx.strokeStyle = "rgb(0,0,255)";
			asymp.push(targets[curTarget].imgwidth+1);
			asymp.sort(function(a,b) { return a - b; });

			var leftstart=0, rightend, cury;
			for (var cursec=0;cursec<asymp.length;cursec++) {
				rightend = asymp[cursec];
				if (cursec > 0) {
					leftstart = asymp[cursec - 1] + 1;
				}
				for (var curx=leftstart;curx < rightend;curx += 1) {
					cury = amp/Math.cos(stretch*(curx - horizs)) + mid;
					if ((cursec > 0 && curx == leftstart) || 
						(cursec < asymp.length - 1 && rightend-curx <= 1)
					) {
						if (cury-mid > amp && cury < targets[curTarget].imgheight) {
							cury = targets[curTarget].imgheight;
						} else if (cury-mid < amp && cury > 0) {
							cury = 0;
						}
					}
					if (curx==leftstart) {
						ctx.moveTo(curx,cury);
					} else {
						ctx.lineTo(curx,cury);
					}
				}
			}
		}
	}
}

/*
  Piecewise (domain-restricted) twopoint curves
*/
function isEndpointMode(mode) {
	return (mode == 11.1 || mode == 11.2);
}
// curve is complete, and a type that can have its domain restricted
function tpCanBound(tarnum, i) {
	return (tpPiecewiseTypes.hasOwnProperty(tptypes[tarnum][i]) &&
		tplines[tarnum][i].length == tpModeN[tptypes[tarnum][i]]);
}
function tpIsBounded(tarnum, i) {
	var dom = tplines[tarnum][i].dom;
	return (!!dom && (dom.l !== null || dom.r !== null) && tpCanBound(tarnum, i));
}

// y pixel value of twopoint curve i at x pixel value xp, or NaN if undefined there.
// Must match the curve drawn by drawTPCurvePath
function tpEvalY(tarnum, i, xp) {
	var p = tplines[tarnum][i];
	var tar = targets[tarnum];
	var x1 = p[0][0], y1 = p[0][1];
	var x2 = p.length > 1 ? p[1][0] : null, y2 = p.length > 1 ? p[1][1] : null;
	var x3 = p.length > 2 ? p[2][0] : null, y3 = p.length > 2 ? p[2][1] : null;
	var slope, stretch, base, amp, mid, horizs, period, v;
	switch (1*tptypes[tarnum][i]) {
		case 5:
		case 5.1:
			if (Math.abs(x2-x1)<1) { return NaN; }
			slope = (y2-y1)/(x2-x1);
			if (Math.abs(slope)>100) { return NaN; }
			return y1 + slope*(xp-x1);
		case 6:
		case 6.2:
			if (x2 == x1) { return NaN; }
			if (tptypes[tarnum][i] == 6.2 && (xp-x1)*(x2-x1) < 0) { return NaN; }
			return (y2-y1)/((x2-x1)*(x2-x1))*(xp-x1)*(xp-x1) + y1;
		case 6.7:
			if (x1==x2 || x2==x3 || x1==x3) { return NaN; }
			var a = (x1*(y3-y2) + x2*(y1-y3) + x3*(y2-y1))/((x1-x2)*(x1-x3)*(x2-x3));
			var b = (y2-y1)/(x2-x1) - a*(x1+x2);
			var c = y1 - a*x1*x1 - b*x1;
			return a*xp*xp + b*xp + c;
		case 6.5:
			if (x2 == x1) { return NaN; }
			var flip = (x2 < x1) ? -1 : 1;
			if (flip*(xp-x1) < 0) { return NaN; }
			if (y2 == y1) { return y1; }
			return (y2-y1)/Math.sqrt(flip*(x2-x1))*Math.sqrt(flip*(xp-x1)) + y1;
		case 6.3:
			if (x2 == x1) { return NaN; }
			return (y2-y1)/Math.pow(x2-x1,3)*Math.pow(xp-x1,3) + y1;
		case 6.6:
			if (x2 == x1) { return NaN; }
			return (y2-y1)/Math.cbrt(x2-x1)*Math.cbrt(xp-x1) + y1;
		case 8:
			if (Math.abs(x2-x1)<1) { return NaN; }
			slope = (y2-y1)/(x2-x1);
			if (x2 < x1) { slope *= -1; }
			if (Math.abs(slope)>100) { return NaN; }
			return y1 + slope*Math.abs(xp-x1);
		case 8.2:
			if (x2 == x1 || y2 == y1 || xp == x1) { return NaN; }
			return (y2-y1)*(x2-x1)/(xp-x1) + y1;
		case 8.3:
			if (x2 == x1) { return NaN; }
			if (y2 == y1) { return y1; }
			var originy = tar.ymax*tar.pixpery + tar.imgborder;
			if ((originy-y1)*(originy-y2) <= 0) { return NaN; }
			base = Math.pow((originy-y2)/(originy-y1), 1/(x2-x1));
			stretch = (originy-y2)/Math.pow(base, x2);
			return originy - stretch*Math.pow(base, xp);
		case 8.5:
			if (x3 == x2) { return NaN; }
			if (y3 == y2) { return y3; }
			if ((y1-y2)*(y1-y3) <= 0) { return NaN; }
			base = Math.pow((y1-y3)/(y1-y2), 1/(x3-x2));
			stretch = (y1-y3)/Math.pow(base, x3);
			return y1 - stretch*Math.pow(base, xp);
		case 8.4: // drawn as x = originx - stretch*base^y
			if (x2 == x1 || y2 == y1) { return NaN; }
			var originx = -tar.xmin*tar.pixperx + tar.imgborder;
			if ((originx-x1)*(originx-x2) <= 0) { return NaN; }
			base = Math.pow((originx-x2)/(originx-x1), 1/(y2-y1));
			stretch = (originx-x2)/Math.pow(base, y2);
			v = (originx-xp)/stretch;
			return (v > 0) ? Math.log(v)/Math.log(base) : NaN;
		case 8.6: // drawn as x = x1 + stretch*base^y
			if (x3 == x2 || y3 == y2) { return NaN; }
			if ((x2-x1)*(x3-x1) <= 0) { return NaN; }
			base = Math.pow((x3-x1)/(x2-x1), 1/(y3-y2));
			stretch = (x3-x1)/Math.pow(base, y3);
			v = (xp-x1)/stretch;
			return (v > 0) ? Math.log(v)/Math.log(base) : NaN;
		case 9:
		case 9.1:
			if (x2 == x1) { return NaN; }
			if (y2 == y1) { return y1; }
			if (tptypes[tarnum][i] == 9) {
				amp = -1*Math.abs(y2-y1)/2;
				mid = (y2+y1)/2;
				stretch = Math.PI/Math.abs(x2-x1);
				horizs = (y2 < y1) ? x2 : x1;
			} else {
				amp = -1*Math.abs(y2-y1);
				mid = y1;
				stretch = 0.5*Math.PI/Math.abs(x2-x1);
				horizs = (y2 < y1) ? x2 : (x2+2*Math.abs(x2-x1));
			}
			return amp*Math.cos(stretch*(xp-horizs)) + mid;
		case 9.2:
			if (Math.abs(x2-x1) <= 2) { return NaN; }
			period = 2*Math.round(Math.abs(x2-x1));
			if (x3 == x2 || x3 == x1 || y3 == y1 || (Math.round(Math.abs(2*(x3-x1)))%period) == 0) { return NaN; }
			stretch = Math.PI/period;
			if (Math.abs(Math.cos(stretch*(xp-x1))) < 1e-6) { return NaN; }
			amp = (y3-y1)/Math.tan(stretch*(x3-x1));
			return amp*Math.tan(stretch*(xp-x1)) + y1;
		case 9.3:
			if (x2 == x1 || y2 == y1) { return NaN; }
			amp = -1*Math.abs(y2-y1)/2;
			mid = (y2+y1)/2;
			stretch = Math.PI/Math.abs(x2-x1);
			horizs = (y2 < y1) ? x2 : x1;
			v = Math.cos(stretch*(xp-horizs));
			if (Math.abs(v) < 1e-6) { return NaN; }
			return amp/v + mid;
	}
	return NaN;
}

// draw twopoint curve i, clipped to its domain if it has one
function drawTPCurveWithDomain(ctx, i, x, y) {
	if (!tpIsBounded(curTarget, i)) {
		drawTPCurvePath(ctx, i, x, y);
		ctx.stroke();
		ctx.beginPath();
		return;
	}
	var dom = tplines[curTarget][i].dom;
	var mode = targets[curTarget].mode;
	if (tptypes[curTarget][i] == mode || mode == -1 || isEndpointMode(mode)) {
		// faint full curve, so control points outside the domain stay visibly connected
		ctx.save();
		ctx.globalAlpha = 0.3;
		ctx.setLineDash([4,4]);
		ctx.beginPath();
		drawTPCurvePath(ctx, i, x, y);
		ctx.stroke();
		ctx.restore();
	}
	var left = (dom.l === null) ? -10 : dom.l;
	var right = (dom.r === null) ? targets[curTarget].imgwidth + 10 : dom.r;
	ctx.save();
	ctx.beginPath();
	ctx.rect(left, -10, right - left, targets[curTarget].imgheight + 20);
	ctx.clip();
	ctx.beginPath();
	drawTPCurvePath(ctx, i, x, y);
	ctx.stroke();
	ctx.restore();
	ctx.beginPath();
}

// color is the dot color; defaults to the drawing blue
function drawEndpointDot(ctx, ex, ey, style, color) {
	color = color || "rgb(0,0,255)";
	ctx.beginPath();
	if (style == 2) {
		ctx.arc(ex, ey, 4, 0, 2*Math.PI, true);
		ctx.fillStyle = "rgb(255,255,255)";
		ctx.fill();
		ctx.strokeStyle = color;
		ctx.stroke();
	} else {
		ctx.arc(ex, ey, 5, 0, 2*Math.PI, true);
		ctx.fillStyle = color;
		ctx.fill();
	}
}

// for a curve with only one bound, the position of the handle at the end of the
// arrow showing which side is kept, or null if there isn't one
function epDirHandle(tarnum, i) {
	if (!tpIsBounded(tarnum, i)) { return null; }
	var dom = tplines[tarnum][i].dom;
	if (dom.l !== null && dom.r !== null) { return null; }
	var side = (dom.l !== null) ? 'l' : 'r';
	var ex = dom[side];
	var ey = tpEvalY(tarnum, i, ex);
	if (!isFinite(ey)) { return null; }
	var hx = ex + ((side == 'l') ? 30 : -30);
	hx = Math.max(4, Math.min(targets[tarnum].imgwidth - 4, hx));
	return {side: side, ex: ex, ey: ey, x: hx, y: ey};
}

function drawTPEndpoints(ctx) {
	ctx.save();
	ctx.lineWidth = 2;
	ctx.strokeStyle = "rgb(0,0,255)";
	var showcontrols = !targets[curTarget].kbmode && isEndpointMode(targets[curTarget].mode);
	for (var i=0; i<tplines[curTarget].length; i++) {
		if (!tpIsBounded(curTarget, i)) { continue; }
		var dom = tplines[curTarget][i].dom;
		if (showcontrols) {
			// grey arrow pointing to the kept side, with a handle to change it
			var handle = epDirHandle(curTarget, i);
			if (handle !== null) {
				var adir = (handle.x > handle.ex) ? 1 : -1;
				ctx.save();
				ctx.strokeStyle = "rgb(150,150,150)";
				ctx.beginPath();
				ctx.moveTo(handle.ex + 7*adir, handle.y);
				ctx.lineTo(handle.x, handle.y);
				ctx.moveTo(handle.x - 7*adir, handle.y - 5);
				ctx.lineTo(handle.x, handle.y);
				ctx.lineTo(handle.x - 7*adir, handle.y + 5);
				ctx.stroke();
				ctx.restore();
			}
		}
		var sides = ['l','r'];
		for (var s=0; s<2; s++) {
			if (dom[sides[s]] === null) { continue; }
			var ey = tpEvalY(curTarget, i, dom[sides[s]]);
			if (!isFinite(ey)) { continue; }
			// in endpoint tool mode, draw dots red like other control points (keeping open/closed visible)
			drawEndpointDot(ctx, dom[sides[s]], ey, dom[sides[s]+'s'], showcontrols ? "rgb(255,0,0)" : null);
		}
		if (showcontrols && handle !== null) {
			ctx.fillStyle = "rgb(255,0,0)";
			ctx.fillRect(handle.x-3, handle.y-3, 6, 6);
		}
	}
	if (epHover !== null && epHover.tarnum == curTarget && isEndpointMode(targets[curTarget].mode)) {
		ctx.globalAlpha = 0.5;
		drawEndpointDot(ctx, epHover.x, epHover.y, epHover.style);
	}
	ctx.restore();
}

// appends ",xL,yL,styleL,xR,yR,styleR" to a twopoint encoding; style 0 means unbounded
function encodeTPDomain(tarnum, i) {
	var dom = tplines[tarnum][i].dom;
	var out = '';
	var sides = ['l','r'];
	for (var s=0; s<2; s++) {
		var bx = dom[sides[s]];
		var by = (bx === null) ? NaN : tpEvalY(tarnum, i, bx);
		if (bx === null || !isFinite(by)) {
			out += ',0,0,0';
		} else {
			out += ','+roundToDec(bx,4)+','+roundToDec(by,4)+','+dom[sides[s]+'s'];
		}
	}
	return out;
}

function epSnapX(tarnum, xp) {
	if (targets[tarnum].snaptogridx > 0) {
		return snaptogrid({x: xp, y: 0}, tarnum).x;
	}
	return xp;
}

// find the boundable curve closest to (mx,my), only considering the part currently shown
// and skipping curves that already have both bounds
function findNearTPCurve(tarnum, mx, my) {
	var best = null;
	var bestdist = hasTouch ? 15 : 8;
	for (var i=tplines[tarnum].length-1; i>=0; i--) {
		if (!tpCanBound(tarnum, i)) { continue; }
		var dom = tplines[tarnum][i].dom;
		if (dom) {
			if (dom.l !== null && dom.r !== null) { continue; }
			if (dom.l !== null && mx < dom.l) { continue; }
			if (dom.r !== null && mx > dom.r) { continue; }
		}
		var cy = tpEvalY(tarnum, i, mx);
		if (!isFinite(cy)) { continue; }
		var dist = Math.abs(cy - my);
		// adjust for slope to approximate perpendicular distance
		var ya = tpEvalY(tarnum, i, mx-1);
		var yb = tpEvalY(tarnum, i, mx+1);
		if (isFinite(ya) && isFinite(yb)) {
			var s = (yb - ya)/2;
			dist = dist/Math.sqrt(1 + s*s);
		}
		if (dist < bestdist) {
			best = i;
			bestdist = dist;
		}
	}
	return best;
}

// endpoint tool pressed down at raw (unsnapped) mouse position
function startEndpoint(rawOff) {
	var i = findNearTPCurve(curTarget, rawOff.x, rawOff.y);
	if (i === null) { return; }
	var style = (targets[curTarget].mode == 11.2) ? 2 : 1;
	var curve = tplines[curTarget][i];
	var ex = epSnapX(curTarget, rawOff.x);
	if (!isFinite(tpEvalY(curTarget, i, ex))) {
		ex = rawOff.x;
	}
	if (!curve.dom) {
		curve.dom = {l: null, ls: 1, r: null, rs: 1};
	}
	var dom = curve.dom;
	var side;
	if (dom.l === null && dom.r === null) {
		// first bound: default to keeping the larger part of the window, and grab the
		// direction handle so a drag picks the side to keep; it can be changed later with that handle
		side = (ex > targets[curTarget].imgwidth/2) ? 'r' : 'l';
		dragObj = {mode: 11, num: i, side: side, dir: true};
	} else {
		// second bound always goes on the open side
		side = (dom.l === null) ? 'l' : 'r';
		if ((side == 'l' && ex > dom.r - 2) || (side == 'r' && ex < dom.l + 2)) {
			return;
		}
		dragObj = {mode: 11, num: i, side: side};
	}
	dom[side] = ex;
	dom[side+'s'] = style;
	setCursor('move');
}

// drag of an endpoint
function moveEndpoint(rawOff) {
	var dom = tplines[curTarget][dragObj.num].dom;
	if (dragObj.dir) {
		// direction handle of a lone bound: which side of the dot it's on is the side kept.
		// The dot stays put.
		if (dom.l !== null && dom.r !== null) { return; } // locked by a second bound
		var ex = dom[dragObj.side];
		var dx = rawOff.x - ex;
		if (Math.abs(dx) > 4) {
			var side = (dx < 0) ? 'r' : 'l'; // handle on the left keeps the left part, so this is a right bound
			if (side != dragObj.side) {
				dom[side] = ex;
				dom[side+'s'] = dom[dragObj.side+'s'];
				dom[dragObj.side] = null;
				dragObj.side = side;
			}
		}
		return;
	}
	var ex = epSnapX(curTarget, rawOff.x);
	if (ex < 0 || ex > targets[curTarget].imgwidth) { return; }
	if (dragObj.side == 'l' && dom.r !== null && ex > dom.r - 2) { return; }
	if (dragObj.side == 'r' && dom.l !== null && ex < dom.l + 2) { return; }
	if (!isFinite(tpEvalY(curTarget, dragObj.num, ex))) { return; }
	dom[dragObj.side] = ex;
}

// update endpoint placement preview; returns true if it changed
function updateEndpointHover(tarnum, rawOff) {
	var newhover = null;
	if (rawOff !== null && isEndpointMode(targets[tarnum].mode)) {
		var i = findNearTPCurve(tarnum, rawOff.x, rawOff.y);
		if (i !== null) {
			var ex = epSnapX(tarnum, rawOff.x);
			var ey = tpEvalY(tarnum, i, ex);
			if (isFinite(ey)) {
				newhover = {tarnum: tarnum, x: ex, y: ey, style: (targets[tarnum].mode == 11.2) ? 2 : 1};
			}
		}
	}
	var changed = (JSON.stringify(newhover) != JSON.stringify(epHover));
	epHover = newhover;
	return changed;
}

function deleteCurve(curveType,num,subnum) {
	if (curveType==11) { //piecewise endpoint: remove that bound
		tplines[curTarget][num].dom[subnum] = null;
		drawTarget();
		return;
	}
	if (curveType==1) { //if dot, delete dot
		dots[curTarget].splice(num,1);
	} else if (curveType==2) { //if open dot, delete dot
		odots[curTarget].splice(num,1);
	} else if (curveType>=0 && curveType<1) {
		lines[curTarget].splice(num,1);
	} else if (curveType>=4 && curveType<10) { //if twopoint, delete line
		tplines[curTarget].splice(num,1);
		tptypes[curTarget].splice(num,1);
		curTPcurve = null;
	} else if (curveType>=10 && curveType<11) { //if ineq, delete ineq
		ineqlines[curTarget].splice(num,1);
		ineqtypes[curTarget].splice(num,1);
		curIneqcurve = null;
	}
	drawTarget();
}
function roundToDec(val, dec) {
    // no reason for any of the values to be anything but integers
    return Math.round(val);
    //return Math.round(val*Math.pow(10,dec))/Math.pow(10,dec);
}
function encodeDraw() {
	var out = '';
	var outline = [];
	for (var i=0;i<lines[curTarget].length; i++) {
		var prevlen = lines[curTarget][i].length;
		if (targets[curTarget].dotline == 0) {
			outline = pathsimplify(lines[curTarget][i]);
		} else {
			outline = lines[curTarget][i];
		}
		if (i!=0) {
			out += ';';
		}
		for (var j=0;j<outline.length; j++) {
			if (j!=0) {
				out += ',';
			}
			out +=	'('+roundToDec(outline[j][0],4)+','+roundToDec(outline[j][1],4)+')';

		}
	}
	out += ';;';
	for (var i=0; i<dots[curTarget].length; i++) {
		if (i!=0) {
			out += ',';
		}
		out += '('+roundToDec(dots[curTarget][i][0],4)+','+roundToDec(dots[curTarget][i][1],4)+')';
	}
	out += ';;';
	for (var i=0; i<odots[curTarget].length; i++) {
		if (i!=0) {
			out += ',';
		}
		out += '('+roundToDec(odots[curTarget][i][0],4)+','+roundToDec(odots[curTarget][i][1],4)+')';
	}
	out += ';;';
	var tplineout = [];
	var tpoutstr = '';
	for (var i=0; i<tplines[curTarget].length; i++) {
		if (tplines[curTarget][i].length==tpModeN[tptypes[curTarget][i]]) {
			tpoutstr = '('+tptypes[curTarget][i];
			for (var j=0; j<tplines[curTarget][i].length; j++) {
				tpoutstr += ','+roundToDec(tplines[curTarget][i][j][0],4)+','+roundToDec(tplines[curTarget][i][j][1],4);
			}
			if (tpIsBounded(curTarget, i)) {
				tpoutstr += encodeTPDomain(curTarget, i);
			}
			tplineout.push(tpoutstr + ')');
		}
	}
	out += tplineout.join(",");
	out += ';;';
	var tpineqout = [];
	for (var i=0; i<ineqlines[curTarget].length; i++) {
		//if (i!=0) {
		//	out += ',';
		//}
		if (ineqlines[curTarget][i].length>2) {
			tpineqout.push('('+ineqtypes[curTarget][i]+','+roundToDec(ineqlines[curTarget][i][0][0],4)+','+roundToDec(ineqlines[curTarget][i][0][1],4)+','+roundToDec(ineqlines[curTarget][i][1][0],4)+','+roundToDec(ineqlines[curTarget][i][1][1],4)+','+roundToDec(ineqlines[curTarget][i][2][0],4)+','+roundToDec(ineqlines[curTarget][i][2][1],4)+')');
		}
	}
	out += tpineqout.join(",");
	var curval = targetOuts[curTarget].value;
	if (targets[curTarget].dual && curval.split(';;').slice(0,5).join(';;') == out) {
		// only the typed-text section differs; nothing changed on canvas
		return;
	}
	if (curval != out) {
		if (targets[curTarget].dual) {
			targets[curTarget].a11ydirty = true;
		}
		var dochange = (targetOuts[curTarget].value != '' || out != ';;;;;;;;');
		targetOuts[curTarget].value = out;
		if (dochange) {
			$(targetOuts[curTarget]).trigger("input").trigger("change");
		}
	}
}
var clickcnt=0;
function drawMouseDown(ev) {
	clickcnt++;
	clearAllDrawListners();
	if (hasTouch && ev.originalEvent.touches.length>1) {
		//hasTouch = false;
		didMultiTouch = true;
		//$(".tips").html("multi mousedown");
		//$(document).on("mousemove.imathasdraw", drawMouseMove);
		$(document).on("touchend.imathasdraw", drawMouseUp);
		return true;  //bypass when multitouching to prevent interference with pinch zoom
	} else {
		//$(".tips").html("other mousedown");
	}
	if (hasTouch) {
		window.clearTimeout(hasTouchTimer);
		$(document).off("mousemove.imathasdraw");
		$(".drawcanvas").on("touchstart.imathasdraw", function(ev) { hasTouch=true; drawMouseDown(ev);});
		$(".drawcanvas").on("touchmove.imathasdraw", drawMouseMove);
		$(document).on("touchend.imathasdraw", drawMouseUp);
		$(document).on("touchcancel.imathasdraw", drawMouseUp);
	} else {
		$(document).on("mousemove.imathasdraw", drawMouseMove);
		$(document).on("mouseup.imathasdraw", drawMouseUp);
	}
	var mousePos = mouseCoords(ev);
	//see if mouse click is inside a target; if so, select it (unless currently in a line from another target)
	if (curTarget==null || (curLine==null && curTPcurve==null && curIneqcurve==null)) {
		for (i in targets) {
			if ($(targets[i].el).is(':hidden') || targets[i].type != 'canvas' || targets[i].kbmode) {continue;} // skip hidden
			var tarelpos = getPosition(targets[i].el);
			if (tarelpos.x<mousePos.x && (tarelpos.x+targets[i].width>mousePos.x) &&
				tarelpos.y<mousePos.y && (tarelpos.y+targets[i].height>mousePos.y) &&
				ev.target == targets[i].el
			) {
				curTarget = i;
				break;
			}
		}
	}

    if (curTarget!=null) { //is a target currectly in action?
        if (targetOuts[curTarget].disabled) { return; }
		ev.preventDefault();  //prevent scrolling
		mouseisdown = true;
		var tarelpos = getPosition(targets[curTarget].el);
		//$(".tips").html(curTPcurve+","+clickcnt);
		var mouseOff = {x:(mousePos.x - tarelpos.x), y: (mousePos.y-tarelpos.y)};

		//are we inside target region?
		if (mouseOff.x>-1 && mouseOff.x<targets[curTarget].width && mouseOff.y>-1 && mouseOff.y<targets[curTarget].height) {
			/*  not necessary
			if( navigator.userAgent.match(/Android/i) ) {
				ev.preventDefault(); //prevent pinch-zoom too
			}
			*/
			var rawOff = {x: mouseOff.x, y: mouseOff.y};
			if (targets[curTarget].snaptogridx > 0) {mouseOff = snaptogrid(mouseOff,curTarget);}
			if (drawlocky[curTarget]==1) {
				mouseOff.y = targets[curTarget].imgheight/2;
			}
			epHover = null;

			//see if current point

			var foundpt = findnearpoint(curTarget,mouseOff,rawOff);
			if (foundpt!=null) {
				if (targets[curTarget].mode==-1) { //if in erase
					deleteCurve(foundpt[0], foundpt[1], foundpt[2]);
					return;
				}
				if (curLine!=null && foundpt[0]<1 && curLine!=foundpt[1]) {
					foundpt = null;
				} else if (curTPcurve!=null & foundpt[0]>=4 && foundpt[0]<10 && curTPcurve!=foundpt[1]) {
					foundpt = null;
				} else if (curIneqcurve!=null && foundpt[0]>=10 && foundpt[0]<11 && curIneqcurve!=foundpt[1]) {
					foundpt = null;
				}
			}

			if (foundpt==null) { //not a current point
				setCursor('pendown');
				//targets[curTarget].el.style.cursor = 'url('+imasroot+'/img/pendown.cur), auto';
				if (targets[curTarget].mode==1) {//if in dot mode
					dots[curTarget].push([mouseOff.x,mouseOff.y]);
					dragObj = {mode: 1, num: dots[curTarget].length-1};
					//targets[curTarget].el.style.cursor = 'move';
				} else if (targets[curTarget].mode==2) {//if in open dot mode
					odots[curTarget].push([mouseOff.x,mouseOff.y]);
					dragObj = {mode: 2, num: odots[curTarget].length-1};
					//targets[curTarget].el.style.cursor = 'move';
				} else if (targets[curTarget].mode==0 || targets[curTarget].mode==0.7) { //in line mode
					if (curLine==null) { //start new line
						lines[curTarget].push([[mouseOff.x,mouseOff.y]]);
						curLine = lines[curTarget].length-1;
						lines[curTarget][curLine].linemode = parseFloat(targets[curTarget].mode);
					} else {//in existing line
						lines[curTarget][curLine].push([mouseOff.x,mouseOff.y]);
					}
				} else if (targets[curTarget].mode==0.5) { //in single line mode
					if (curLine==null) { //start new line
						lines[curTarget].push([[mouseOff.x,mouseOff.y]]);
						curLine = lines[curTarget].length-1;
						lines[curTarget][curLine].linemode = 0.5;
					} else {//in existing line
						lines[curTarget][curLine].push([mouseOff.x,mouseOff.y]);
						curLine = null;
						dragObj = null;
					}
				} else if (targets[curTarget].mode>=4 && targets[curTarget].mode<10) {//in twopoint mode
					if (curTPcurve==null) { //start new tpline
						tplines[curTarget].push([[mouseOff.x,mouseOff.y]]);
						curTPcurve = tplines[curTarget].length-1;
						tptypes[curTarget][curTPcurve] = targets[curTarget].mode;
						if (tpModeN[targets[curTarget].mode]==1) {
							//single point marker; done, like a dot. allow dragging
							dragObj = {mode: targets[curTarget].mode, num: curTPcurve, subnum: 0};
							curTPcurve = null;
						} else {
							mouseisdown = false;
						}
					} else {//in existing line
						tplines[curTarget][curTPcurve].push([mouseOff.x,mouseOff.y]);
						if (tplines[curTarget][curTPcurve].length==tpModeN[targets[curTarget].mode]) {
							//second point is set.  switch to drag and end line
							dragObj = {mode: targets[curTarget].mode, num: curTPcurve, subnum: (tpModeN[targets[curTarget].mode]-1)};
							curTPcurve = null;
						} else {
                            mouseisdown = false; // treat like click and release
                        }
					}
				} else if (targets[curTarget].mode>=10 && targets[curTarget].mode<11) {//in ineqline mode
					if (curIneqcurve==null) { //start new tpline
						ineqlines[curTarget].push([[mouseOff.x,mouseOff.y]]);
						curIneqcurve = ineqlines[curTarget].length-1;
						ineqtypes[curTarget][curIneqcurve] = targets[curTarget].mode;
						mouseisdown = false;
					} else {//in existing line
						ineqlines[curTarget][curIneqcurve].push([mouseOff.x,mouseOff.y]);
						if (ineqlines[curTarget][curIneqcurve].length==2) {
							dragObj = {mode: targets[curTarget].mode, num: curIneqcurve, subnum: 1};
						} else if (ineqlines[curTarget][curIneqcurve].length==3) {
							//second point is set.  switch to drag and end line
							dragObj = {mode: targets[curTarget].mode, num: curIneqcurve, subnum: 2};
							curIneqcurve = null;
						}
					}
				} else if (isEndpointMode(targets[curTarget].mode)) { //piecewise endpoint tool
					startEndpoint(rawOff);
				}
			} else { //clicked on current point
				if (foundpt[0]==0 || foundpt[0]==0.5) { //if point is on line
					if (curLine==null) {//not current in line
						setCursor('move');
						//targets[curTarget].el.style.cursor = 'move';
						//start dragging
						dragObj = {mode: targets[curTarget].mode, num: foundpt[1], subnum: foundpt[2]};
						oldpointpos = lines[curTarget][foundpt[1]][foundpt[2]];
						if (foundpt[2] == lines[curTarget][foundpt[1]].length-1 && targets[curTarget].mode==0) {
							//if last point in line, continue line too
							curLine = foundpt[1];
						} else if (foundpt[2] == 0 && targets[curTarget].mode==0) {
							curLine = foundpt[1];
							lines[curTarget][curLine].reverse();
							dragObj.subnum = lines[curTarget][curLine].length-1;
						}
						clickmightbenewcurve = true;
					} else { //already in line
						if (foundpt[1]==curLine && foundpt[2] == lines[curTarget][foundpt[1]].length-1) {
							//clicked last point; end line
							if (lines[curTarget][curLine].length<2) {
								lines[curTarget].splice(curLine,1);
							}
							curLine = null;
						} else if (targets[curTarget].dotline>1 && foundpt[1]==curLine && foundpt[2]==0) {
							//clicked on first point, and are in closed poly mode.  Set point to same as first point and end line
							lines[curTarget][curLine].push(lines[curTarget][curLine][0]);
							curLine = null;
						} else {
							//if (foundpt[1]!=curLine) { //so long as point is not on current line, add it
								setCursor('pendown');
								//targets[curTarget].el.style.cursor = 'url('+imasroot+'/img/pendown.cur), auto';
								lines[curTarget][curLine].push([mouseOff.x,mouseOff.y]);
							//}
						}
					}
				} else if (foundpt[0]==1) { //if point is a dot
					setCursor('move');
					//targets[curTarget].el.style.cursor = 'move';
					dragObj = {mode: 1, num: foundpt[1]};
				} else if (foundpt[0]==2) { //if point is a open dot
					setCursor('move');
					//targets[curTarget].el.style.cursor = 'move';
					dragObj = {mode: 2, num: foundpt[1]};
				} else if (foundpt[0]>=4 && foundpt[0]<10) { //if point is on twopoint
					if (curTPcurve == null) {
						setCursor('move');
						//targets[curTarget].el.style.cursor = 'move';
						//start dragging
						dragObj = {mode: foundpt[0], num: foundpt[1], subnum: foundpt[2]};
						oldpointpos = tplines[curTarget][foundpt[1]][foundpt[2]];
						clickmightbenewcurve = (tpModeN[foundpt[0]] > 1);
						//curTPcurve = foundpt[1];
					}
				} else if (foundpt[0]>=10 && foundpt[0]<11) { //if point is on ineqline
					if (curIneqcurve == null) {
						setCursor('move');
						//targets[curTarget].el.style.cursor = 'move';
						//start dragging
						dragObj = {mode: foundpt[0], num: foundpt[1], subnum: foundpt[2]};
						oldpointpos = ineqlines[curTarget][foundpt[1]][foundpt[2]];
						//curIneqcurve = foundpt[1];
						clickmightbenewcurve = true;
					}
				} else if (foundpt[0]==11 && foundpt[3]=='dir') { //direction handle of a piecewise endpoint
					setCursor('move');
					dragObj = {mode: 11, num: foundpt[1], side: foundpt[2], dir: true};
				} else if (foundpt[0]==11) { //if point is a piecewise endpoint
					// switch it to the current tool's dot style, and allow dragging it along the curve
					setCursor('move');
					tplines[curTarget][foundpt[1]].dom[foundpt[2]+'s'] = (targets[curTarget].mode == 11.2) ? 2 : 1;
					dragObj = {mode: 11, num: foundpt[1], side: foundpt[2]};
				}

			}
			drawTarget();
		} else {  //clicked outside currect target region
			if (curLine!=null) {
				if (lines[curTarget][curLine].length<2) {
					lines[curTarget].splice(curLine,1);
				}
				setCursor('pen');
				//targets[curTarget].el.style.cursor = 'url('+imasroot+'/img/pen.cur), auto';
			}
			if (curTPcurve != null) {
				if (tplines[curTarget][curTPcurve].length<tpModeN[targets[curTarget].mode]) {
					tplines[curTarget].splice(curTPcurve,1);
					tptypes[curTarget].splice(curTPcurve,1);
				}
				setCursor('pen');
				//targets[curTarget].el.style.cursor = 'url('+imasroot+'/img/pen.cur), auto';
			}
			if (curIneqcurve != null) {
				if (ineqlines[curTarget][curIneqcurve].length<3) {
					ineqlines[curTarget].splice(curIneqcurve,1);
					ineqtypes[curTarget].splice(curIneqcurve,1);
				}
				setCursor('pen');
				//targets[curTarget].el.style.cursor = 'url('+imasroot+'/img/pen.cur), auto';
			}
			curLine = null;
			curTPcurve = null;
			curIneqcurve = null;
			dragObj = null;
			drawTarget();
			curTarget = null;

		}
		//ev.preventDefault();
	}

}

function findnearpoint(thetarget,mouseOff,rawOff) {
	if (hasTouch) {
		var chkdist = Math.max(15*window.innerWidth/screen.width,15);
		chkdist *= chkdist;
	} else if (targets[thetarget].mode==-1) {
		var chkdist = 50;
	} else {
		var chkdist = 25;
	}

	if (targets[thetarget].mode==0 || targets[thetarget].mode==0.5 || targets[thetarget].mode==-1) { //if in line mode
		for (var i=lines[thetarget].length-1; i>=0; i--) { //check lines
			for (var j=lines[thetarget][i].length-1; j>=0; j--) {
				var dist = Math.pow(lines[thetarget][i][j][0]-mouseOff.x,2) + Math.pow(lines[thetarget][i][j][1]-mouseOff.y,2);
				if (dist<chkdist) {
					return [targets[thetarget].mode==-1?0:targets[thetarget].mode,i,j];
				}
			}
		}
	}
	if (targets[thetarget].mode==1 || targets[thetarget].mode==-1) {
		for (var i=dots[thetarget].length-1; i>=0; i--) { //check dots
			if (Math.pow(dots[thetarget][i][0]-mouseOff.x,2) + Math.pow(dots[thetarget][i][1]-mouseOff.y,2)<chkdist) {
				return [1,i];
			}
		}
	}
	if (targets[thetarget].mode==2 || targets[thetarget].mode==-1) {
		for (var i=odots[thetarget].length-1; i>=0; i--) { //check opendots
			if (Math.pow(odots[thetarget][i][0]-mouseOff.x,2) + Math.pow(odots[thetarget][i][1]-mouseOff.y,2)<chkdist) {
				return [2,i];
			}
		}
	}
	if (isEndpointMode(targets[thetarget].mode) || targets[thetarget].mode==-1) { //piecewise endpoints
		// endpoints are snapped in x only, so compare against the unsnapped position
		var epOff = rawOff || mouseOff;
		var sides = ['l','r'];
		for (var i=tplines[thetarget].length-1; i>=0; i--) {
			if (!tpIsBounded(thetarget, i)) { continue; }
			for (var s=0; s<2; s++) {
				var ex = tplines[thetarget][i].dom[sides[s]];
				if (ex === null) { continue; }
				var ey = tpEvalY(thetarget, i, ex);
				if (isFinite(ey) && Math.pow(ex-epOff.x,2) + Math.pow(ey-epOff.y,2)<chkdist) {
					return [11,i,sides[s]];
				}
			}
		}
		if (targets[thetarget].mode != -1) {
			// direction handles of curves with a single bound
			for (var i=tplines[thetarget].length-1; i>=0; i--) {
				var handle = epDirHandle(thetarget, i);
				if (handle !== null && Math.pow(handle.x-epOff.x,2) + Math.pow(handle.y-epOff.y,2)<chkdist) {
					return [11,i,handle.side,'dir'];
				}
			}
		}
	}
	if ((targets[thetarget].mode>=4 && targets[thetarget].mode<10) || targets[thetarget].mode==-1) { //if in tpline mode
		for (var i=tplines[thetarget].length-1; i>=0; i--) { //check lines
			for (var j=tplines[thetarget][i].length-1; j>=0; j--) {
				if (tptypes[thetarget][i]!=targets[thetarget].mode && targets[thetarget].mode!=-1) {
					continue;
				}

				var dist = Math.pow(tplines[thetarget][i][j][0]-mouseOff.x,2) + Math.pow(tplines[thetarget][i][j][1]-mouseOff.y,2);
				if (dist<chkdist) {
					return [tptypes[thetarget][i],i,j];
				}
			}
		}
	}
	if ((targets[thetarget].mode>=10 && targets[thetarget].mode<11) || targets[thetarget].mode==-1) { //if in ineqline mode
		for (var i=ineqlines[thetarget].length-1; i>=0; i--) { //check inqs
			for (var j=ineqlines[thetarget][i].length-1; j>=0; j--) {
				if (ineqtypes[thetarget][i]!=targets[thetarget].mode && targets[thetarget].mode!=-1) {
					continue;
				}
				var dist = Math.pow(ineqlines[thetarget][i][j][0]-mouseOff.x,2) + Math.pow(ineqlines[thetarget][i][j][1]-mouseOff.y,2);
				if (dist<chkdist) {
					return [ineqtypes[thetarget][i],i,j];
				}
			}
		}
	}
	return null;
}

var lastdrawmouseup = null;
function drawMouseUp(ev) {
	//$(".tips").html("mouseup" + curTarget + dragObj);
	var mousePos = mouseCoords(ev);
	mouseisdown = false;
	if (curTarget!=null) {
        if (targetOuts[curTarget].disabled) { return; }
		var tarelpos = getPosition(targets[curTarget].el);
		var mouseOff = {x:(mousePos.x - tarelpos.x), y: (mousePos.y-tarelpos.y)};
		if (targets[curTarget].snaptogridx > 0) {mouseOff = snaptogrid(mouseOff,curTarget);}
		var releaseInTarget = (mouseOff.x>-1 && mouseOff.x<targets[curTarget].width && mouseOff.y>-1 && mouseOff.y<targets[curTarget].height);
		if (clickmightbenewcurve==true) {
			if (targets[curTarget].mode>=4 && targets[curTarget].mode<10) {
				tplines[curTarget].push([[mouseOff.x,mouseOff.y]]);
				curTPcurve = tplines[curTarget].length-1;
				tptypes[curTarget][curTPcurve] = targets[curTarget].mode;
			} else if (targets[curTarget].mode>=10 && targets[curTarget].mode<11) {//in ineqline mode
				ineqlines[curTarget].push([[mouseOff.x,mouseOff.y]]);
				curIneqcurve = ineqlines[curTarget].length-1;
				ineqtypes[curTarget][curIneqcurve] = targets[curTarget].mode;
			}
		}
		if (lastdrawmouseup!=null && mousePos.x==lastdrawmouseup.x && mousePos.y==lastdrawmouseup.y) {
			//basically a double-click which IE can handle
			if (curLine!=null && dragObj==null) {
				if (lines[curTarget][curLine].length<2) {
					lines[curTarget].splice(curLine,1);
				}
				curLine = null;
				dragObj = null;
				drawTarget();
			}
		}
		if (curLine != null && dragObj==null) {
			if (targets[curTarget].mode==0.5 && lines[curTarget][curLine].length>1) {
				curLine = null;
				dragobj = null;
				drawTarget();
			} else if (targets[curTarget].mode==0.7) {
				curLine = null;
				dragobj = null;
				drawTarget();
			}
		}
		if (curTPcurve!=null && tplines[curTarget][curTPcurve].length<tpModeN[targets[curTarget].mode]) {
			if (didMultiTouch || !releaseInTarget) {
				tplines[curTarget].splice(curTPcurve,1);
				tptypes[curTarget].splice(curTPcurve,1);
				curTPcurve = null;
				drawTarget();
			} else if (findnearpoint(curTarget,mouseOff)==null) {
                tplines[curTarget][curTPcurve].push([mouseOff.x,mouseOff.y]);
                if (tplines[curTarget][curTPcurve].length == tpModeN[targets[curTarget].mode]) {
                    curTPcurve = null;
                }
				drawTarget();
			}
		}
		if (curIneqcurve!=null && ineqlines[curTarget][curIneqcurve].length==1) {
			if (didMultiTouch || !releaseInTarget) {
				ineqlines[curTarget].splice(curIneqcurve,1);
				ineqtypes[curTarget].splice(curIneqcurve,1);
				curIneqcurve = null;
				drawTarget();
			} else if (findnearpoint(curTarget,mouseOff)==null) {
				ineqlines[curTarget][curIneqcurve].push([mouseOff.x,mouseOff.y]);
				drawTarget();
			}
		}
		if (curLine==null && curTPcurve == null && targets[curTarget].mode != -1) {
			setCursor('move');
			//targets[curTarget].el.style.cursor = 'move';
		} else {
			setCursor('pen');
			//targets[curTarget].el.style.cursor = 'url('+imasroot+'/img/pen.cur), auto';
		}
		if (typeof ev != 'undefined') {
			ev.preventDefault();
		}
	}
	lastdrawmouseup = mousePos;
	if (curTarget!=null && dragObj!=null) { //is a target currectly in action, and dragging
		var tarelpos = getPosition(targets[curTarget].el);

		//are we inside target region?
		if (mouseOff.x>-1 && mouseOff.x<targets[curTarget].width && mouseOff.y>-1 && mouseOff.y<targets[curTarget].height) {
			if (dragObj.mode==0 && targets[curTarget].dotline>1) {
				if (dragObj.subnum==0 || dragObj.subnum==lines[curTarget][dragObj.num].length-1) {
					//first or last dot being moved
					if (Math.pow((lines[curTarget][dragObj.num][0][0] - lines[curTarget][dragObj.num][lines[curTarget][dragObj.num].length-1][0]),2)+Math.pow((lines[curTarget][dragObj.num][0][1] - lines[curTarget][dragObj.num][lines[curTarget][dragObj.num].length-1][1]),2)<25) {
						if (dragObj.subnum==0) {
							lines[curTarget][dragObj.num][lines[curTarget][dragObj.num].length-1][0] = lines[curTarget][dragObj.num][0][0];
							lines[curTarget][dragObj.num][lines[curTarget][dragObj.num].length-1][1] = lines[curTarget][dragObj.num][0][1];
						} else {
							lines[curTarget][dragObj.num][0][0] = lines[curTarget][dragObj.num][lines[curTarget][dragObj.num].length-1][0];
							lines[curTarget][dragObj.num][0][1] = lines[curTarget][dragObj.num][lines[curTarget][dragObj.num].length-1][1];
						}
						curLine = null;
						drawTarget();
					}
				}
			}

			dragObj = null;

		} else {
			if (drawlocky[curTarget]==1) {
				mouseOff.y = targets[curTarget].imgheight/2;
			}
			if (dragObj.mode==1) { //if dot, delete dot
				dots[curTarget].splice(dragObj.num,1);
			} else if (dragObj.mode==2) { //if open dot, delete dot
				odots[curTarget].splice(dragObj.num,1);
			} else if (dragObj.mode==0.5) {
				lines[curTarget].splice(dragObj.num,1);
			} else if (dragObj.mode==0) { //if line, return pt to orig pos
				lines[curTarget][dragObj.num][dragObj.subnum] = oldpointpos;
			} else if (dragObj.mode==11) { //if piecewise endpoint, remove that bound
				tplines[curTarget][dragObj.num].dom[dragObj.side] = null;
			} else if (dragObj.mode>=4 && dragObj.mode<10) { //if twopoint, delete line
				tplines[curTarget].splice(dragObj.num,1);
				tptypes[curTarget].splice(dragObj.num,1);
				//tplines[curTarget][dragObj.num][dragObj.subnum] = oldpointpos;
				curTPcurve = null;
			} else if (dragObj.mode>=10 && dragObj.mode<11) { //if ineq, delete ineq
				ineqlines[curTarget].splice(dragObj.num,1);
				ineqtypes[curTarget].splice(dragObj.num,1);
				//ineqlines[curTarget][dragObj.num][dragObj.subnum] = oldpointpos;
				curIneqcurve = null;
			}
			dragObj = null;
			drawTarget();
		}
	}
	didMultiTouch = false;
	if (hasTouch) {
		hasTouchTimer = window.setTimeout(function () {
			hasTouch = false;
			clearAllDrawListners();
			$(document).on("mousemove.imathasdraw", drawMouseMove);
			$(".drawcanvas").on("touchstart.imathasdraw", function(ev) { hasTouch=true; drawMouseDown(ev);});
			$(document).on("mousedown.imathasdraw", drawMouseDown);
		}, 350);
	} else {
		clearAllDrawListners();
		$(document).on("mousemove.imathasdraw", drawMouseMove);
		$(".drawcanvas").on("touchstart.imathasdraw", function(ev) { hasTouch=true; drawMouseDown(ev);});
		$(document).on("mousedown.imathasdraw", drawMouseDown);
	}
}

var mouseintarget = -1;
function drawMouseMove(ev) {
	var tempTarget = null;
	clickmightbenewcurve = false;
	var mousePos = mouseCoords(ev);

	//$(".tips").html("move"+didMultiTouch);
	//document.getElementById("ans0-0").innerHTML = dragObj + ';' + curTPcurve;
	//if (curTarget==null) {
		for (i in targets) {
			if ($(targets[i].el).is(':hidden') || targets[i].type != 'canvas' || targets[i].kbmode) {continue;} // skip hidden
			var tarelpos = getPosition(targets[i].el);
			if (tarelpos.x<mousePos.x && (tarelpos.x+targets[i].width>mousePos.x) &&
				tarelpos.y<mousePos.y && (tarelpos.y+targets[i].height>mousePos.y) &&
				ev.target == targets[i].el
			) {
				tempTarget = i;
				break;
			}
		}
	//}

	if (tempTarget!=null) {
        if (targetOuts[tempTarget].disabled) { return; }
		mouseintarget = tempTarget;
		var tarelpos = getPosition(targets[tempTarget].el);
		var mouseOff = {x:(mousePos.x - tarelpos.x), y: (mousePos.y-tarelpos.y)};
		var rawOff = {x: mouseOff.x, y: mouseOff.y};
		if (targets[tempTarget].snaptogridx > 0) {mouseOff = snaptogrid(mouseOff,tempTarget);}
		if (drawlocky[tempTarget]==1) {
			mouseOff.y = targets[tempTarget].imgheight/2;
		}
		if (mouseOff.x>-1 && mouseOff.x<targets[tempTarget].width && mouseOff.y>-1 && mouseOff.y<targets[tempTarget].height) {
			if (dragObj==null) {
				if (curLine==null) {
					var foundpt = findnearpoint(tempTarget,mouseOff,rawOff);
					if (foundpt==null) {
						setCursor('pen', tempTarget);
						//targets[tempTarget].el.style.cursor = 'url('+imasroot+'/img/pen.cur), auto';
					} else {
						if (targets[tempTarget].mode != -1) {
							setCursor('move', tempTarget);
						}
						//targets[tempTarget].el.style.cursor = 'move';
					}
				}
			}
		}
	} else {
		if (mouseintarget != null && mouseintarget != -1) {
			epHover = null;
			if (curTarget != null) {
				drawTarget();
			} else {
				curTarget = mouseintarget;
				drawTarget();
				curTarget = null;
			}
			mouseintarget = -1;
		}
	}
	/*
	$("#curtarget").text(curTarget);
	$("#temptarget").text(tempTarget);
	$("#mouseintarget").text(mouseintarget);
	*/

	if (curTarget!=null) {
		if (ev.originalEvent.touches && ev.originalEvent.touches.length>1) {
			didMultiTouch = true;
			//$(".tips").html("multi mousemove");
			return true;  //bypass when multitouching to prevent interference with pinch zoom
		} else if (typeof ev != 'undefined') {
			ev.preventDefault();
		}
		var tarelpos = getPosition(targets[curTarget].el);
		var mouseOff = {x:(mousePos.x - tarelpos.x), y: (mousePos.y-tarelpos.y)};
		var rawOff = {x: mouseOff.x, y: mouseOff.y};
		if (targets[curTarget].snaptogridx > 0) {mouseOff = snaptogrid(mouseOff,curTarget);}
		if (drawlocky[curTarget]==1) {
			mouseOff.y = targets[curTarget].imgheight/2;
		}
		//are we inside target region?
		if (mouseOff.x>-1 && mouseOff.x<targets[curTarget].width && mouseOff.y>-1 && mouseOff.y<targets[curTarget].height) {
			if (dragObj==null) { //notdragging{
				if (targets[curTarget].mode==-1) { //erasing
					var foundpt = findnearpoint(curTarget,mouseOff,rawOff);
					if (foundpt!=null) {
						if (mouseisdown) {
							deleteCurve(foundpt[0], foundpt[1], foundpt[2]);
						} else {
							setCursor('not-allowed');
						}
					} else {
						setCursor('default');
					}
					return;
				}
				if (curLine!=null) {
					if (mouseisdown && (targets[curTarget].mode==0 || targets[curTarget].mode==0.7)) {
						var last = lines[curTarget][curLine].length-1;
						var dist = Math.pow(lines[curTarget][curLine][last][0]-mouseOff.x,2) + Math.pow(lines[curTarget][curLine][last][1]-mouseOff.y,2);
						//add point to line
						if (dist>25) {
							lines[curTarget][curLine].push([mouseOff.x,mouseOff.y]);
							drawTarget();
						} else {
							drawTarget(mouseOff.x,mouseOff.y);
						}
					} else if (mouseisdown && targets[curTarget].mode==0.5) {
						var last = lines[curTarget][curLine].length-1;
						if (last==0) {
							var dist = Math.pow(lines[curTarget][curLine][last][0]-mouseOff.x,2) + Math.pow(lines[curTarget][curLine][last][1]-mouseOff.y,2);
							if (dist>25) {
								lines[curTarget][curLine].push([mouseOff.x,mouseOff.y]);
								drawTarget();
							} else {
								drawTarget(mouseOff.x,mouseOff.y);
							}
						} else {
							lines[curTarget][curLine][last] = [mouseOff.x,mouseOff.y];
							drawTarget();
						}

					} else {
						//draw temp line
						drawTarget(mouseOff.x,mouseOff.y);
					}
				} else if (curTPcurve!=null) {
					if (mouseisdown) {
						drawTarget();
					} else {
						drawTarget(mouseOff.x,mouseOff.y);
					}

				} else if (curIneqcurve!=null) {
					if (mouseisdown) {
						drawTarget();
					} else {
						drawTarget(mouseOff.x,mouseOff.y);
					}

				} else { //see if we're near a point
					var foundpt = findnearpoint(curTarget,mouseOff,rawOff);
					if (foundpt==null) {
						setCursor('pen');
						//targets[curTarget].el.style.cursor = 'url('+imasroot+'/img/pen.cur), auto';

						if (tpHasAsymp.hasOwnProperty(targets[curTarget].mode) && tempTarget !== null) {
							drawTarget(mouseOff.x,mouseOff.y);
						} else if (isEndpointMode(targets[curTarget].mode) && updateEndpointHover(curTarget, rawOff)) {
							drawTarget();
						}
					} else {
						epHover = null;
						drawTarget();
						if (targets[curTarget].mode != -1) {
							setCursor('move');
						}
						//targets[curTarget].el.style.cursor = 'move';
					}

				}
			} else { //dragging
				setCursor('move');
				//targets[curTarget].el.style.cursor = 'move';
				if (dragObj.mode==0 || dragObj.mode==0.5) {
					lines[curTarget][dragObj.num][dragObj.subnum] = [mouseOff.x,mouseOff.y];
				} else if (dragObj.mode==1) {
					dots[curTarget][dragObj.num] = [mouseOff.x,mouseOff.y];
				} else if (dragObj.mode==2) {
					odots[curTarget][dragObj.num] = [mouseOff.x,mouseOff.y];
				} else if (dragObj.mode==11) {
					moveEndpoint(rawOff);
				} else if (dragObj.mode>=4 && dragObj.mode<10) {
					tplines[curTarget][dragObj.num][dragObj.subnum] = [mouseOff.x,mouseOff.y];
				} else if (dragObj.mode>=10 && dragObj.mode<11) {
					ineqlines[curTarget][dragObj.num][dragObj.subnum] = [mouseOff.x,mouseOff.y];
				}
				drawTarget();
			}
			return false;
		} else if (curIneqcurve!=null && !mouseisdown) {
			drawTarget();
		}
	} else if (tempTarget != null && mouseintarget != -1) {
		curTarget = tempTarget;
		if (tpHasAsymp.hasOwnProperty(targets[curTarget].mode)) {
				drawTarget(mouseOff.x,mouseOff.y);
		} else if (isEndpointMode(targets[curTarget].mode) && updateEndpointHover(curTarget, rawOff)) {
				drawTarget();
		}
		curTarget = null;
	}

}
function setCursor(cursor, target) {
	target = target || curTarget;
	if (targets[target].mode == -1) {
		if (cursor != 'not-allowed') {
			cursor = 'default';
		}
	}
	if (targets[target].cursor != cursor) {
		var fmt = isSafari ? 'png' : 'svg';
		if (cursor=='move' || cursor=='default' || cursor=='not-allowed') {
			targets[target].el.style.cursor = cursor;
		} else if (cursor=='pen') {
			targets[target].el.style.cursor = 'url('+staticroot+'/img/penup.'+fmt+') 0 0, auto';
		} else if (cursor=='pendown') {
			targets[target].el.style.cursor = 'url('+staticroot+'/img/pendown.'+fmt+') 0 20, auto';
		}
		targets[target].cursor = cursor;
	}
}
function mouseCoords(ev){

	ev = ev || window.event;

	if (hasTouch) {
		var touch = ev.originalEvent.changedTouches[0] || ev.originalEvent.touches[0];
		return {x:touch.pageX, y:touch.pageY};
	}

	if(ev.pageX || ev.pageY){
		return {x:ev.pageX, y:ev.pageY};
	}
	var dd = document.documentElement, db = document.body;
	if (dd && (dd.scrollTop || dd.scrollLeft)) {
		var SL = dd.scrollLeft;
		var ST = dd.scrollTop;
	} else if (db) {
		var SL = db.scrollLeft;
		var ST = db.scrollTop;
	} else {
		var SL = 0;
		var ST = 0;
	}

	return {
		x:ev.clientX + SL,
		y:ev.clientY + ST
	};

}

function snaptogrid(mousepos, curt) {
	var posx = mousepos.x - targets[curt].imgborder + targets[curt].xmin*targets[curt].pixperx;
	var posy = mousepos.y - targets[curt].imgborder - targets[curt].ymax*targets[curt].pixpery;
	posx = Math.round(Math.round(posx/(targets[curt].pixperx*targets[curt].snaptogridx))*targets[curt].pixperx*targets[curt].snaptogridx + targets[curt].imgborder  - targets[curt].xmin*targets[curt].pixperx);
	posy = Math.round(Math.round(posy/(targets[curt].pixpery*targets[curt].snaptogridy))*targets[curt].pixpery*targets[curt].snaptogridy + targets[curt].imgborder  + targets[curt].ymax*targets[curt].pixpery);
	return {x: posx, y: posy};
}

function getMouseOffset(target, ev){

	var docPos    = getPosition(target);
	var mousePos  = mouseCoords(ev);
	return {x:mousePos.x - docPos.x, y:mousePos.y - docPos.y};
}

function getPosition(e){
	if (e.className.match(/hidden/)) {
		return {x:-10000, y:-10000};
	}
	var pos = $(e).offset();
	return {x: pos.left, y: pos.top};
}


function clearAllDrawListners() {
	$(document).off("mousedown.imathasdraw").off("mousemove.imathasdraw").off("mouseup.imathasdraw");
	$(document).off("touchstart.imathasdraw").off("touchmove.imathasdraw").off("touchend.imathasdraw").off("touchcancel.imathasdraw");
	$(".drawcanvas").off("touchstart.imathasdraw").off("touchmove.imathasdraw").off("touchend.imathasdraw").off("touchcancel.imathasdraw");
}
function initCanvases(k) {
	clearAllDrawListners();
	$(document).on("mousemove.imathasdraw", drawMouseMove);
	$(".drawcanvas").on("touchstart.imathasdraw", function(ev) { hasTouch=true; drawMouseDown(ev);});
	$(document).on("mousedown.imathasdraw", drawMouseDown);

	try {

		CanvasRenderingContext2D.prototype.dashedLine = function(x1, y1, x2, y2, dashLen) {
		    if (dashLen == undefined) dashLen = 10;

			if (y1 < 0 && y1 != y2) {
				x1 = x1 - y1*(x2-x1)/(y2-y1);
				y1 = 0;
			} else if (y1 > targets[curTarget].imgheight && y1 != y2) {
				x1 = x1 + (targets[curTarget].imgheight - y1)*(x2-x1)/(y2-y1);
				y1 = targets[curTarget].imgheight;
			}
		    this.beginPath();
		    this.moveTo(x1, y1);

		    var dX = x2 - x1;
		    var dY = y2 - y1;
		    var dashes = Math.sqrt(dX * dX + dY * dY) / dashLen;
		    var dashX = dX / dashes;
		    var dashY = dY / dashes;
		    dashes = Math.floor(dashes);

		    var q = 0;
		    while (q++ < dashes && y1>-1 && y1<targets[curTarget].imgheight+1 && x1>-1 && x1<targets[curTarget].imgwidth+1) {
		     x1 += dashX;
		     y1 += dashY;
		     this[q % 2 == 0 ? 'moveTo' : 'lineTo'](x1, y1);
		    }
		    this[q % 2 == 0 ? 'moveTo' : 'lineTo'](x2, y2);

		    this.stroke();
		    this.closePath();
		};
	} catch(e) { }
	for (var i in canvases) {
		if (typeof(k)=='undefined' || k==i) {
			var thisdrawla = null;
			if (drawla[i]!=null && drawla[i].length>2) {
				lines[canvases[i][0]] = drawla[i][0];
				dots[canvases[i][0]] = drawla[i][1];
				odots[canvases[i][0]] = drawla[i][2];
				tptypes[canvases[i][0]] = [];
				tplines[canvases[i][0]] = [];
				if (drawla[i].length>3 && drawla[i][3].length>0) {
					for (var j=0; j<drawla[i][3].length;j++) {
						tptypes[canvases[i][0]][j] = drawla[i][3][j][0];
						tplines[canvases[i][0]][j] = [];
						for (var ptidx=0; ptidx<tpModeN[tptypes[canvases[i][0]][j]]; ptidx++) {
							tplines[canvases[i][0]][j].push(drawla[i][3][j].slice(1+2*ptidx,3+2*ptidx));
						}
						// piecewise domain: xL,yL,styleL,xR,yR,styleR after the points
						var domidx = 1+2*tpModeN[tptypes[canvases[i][0]][j]];
						if (drawla[i][3][j].length >= domidx+6) {
							var domraw = drawla[i][3][j];
							tplines[canvases[i][0]][j].dom = {
								l: (domraw[domidx+2] > 0) ? domraw[domidx] : null,
								ls: (domraw[domidx+2] > 0) ? domraw[domidx+2] : 1,
								r: (domraw[domidx+5] > 0) ? domraw[domidx+3] : null,
								rs: (domraw[domidx+5] > 0) ? domraw[domidx+5] : 1
							};
						}
					}
				}
				ineqtypes[canvases[i][0]] = [];
				ineqlines[canvases[i][0]] = [];
				if (drawla[i].length>4 && drawla[i][4].length>0) {
					for (var j=0; j<drawla[i][4].length;j++) {
						//CHECK
						ineqtypes[canvases[i][0]][j] = drawla[i][4][j][0];
						ineqlines[canvases[i][0]][j] = [drawla[i][4][j].slice(1,3),drawla[i][4][j].slice(3,5),drawla[i][4][j].slice(5)];
					}
				}
				if (drawla[i].length>5) {
					thisdrawla = drawla[i][5];
				}
			} else if (drawla[i] != null && JSON.stringify(drawla[i])=='[[]]') {
                clearcanvas(canvases[i][0], true);
            } 
            var bgpath = '';
            if (canvases[i][1].match(/initPicture/)) {
                bgpath = canvases[i][1];
            } else if (canvases[i][1] !== '') {
                bgpath = imasroot+'/filter/graph/imgs/'+canvases[i][1];
            }
			if (canvases[i][14]) {
				// combined mouse + keyboard entry
				addTarget(canvases[i][0],'canvas'+canvases[i][0],bgpath,'qn'+canvases[i][0],canvases[i][2],canvases[i][3],canvases[i][4],canvases[i][5],canvases[i][6],canvases[i][7],canvases[i][8],canvases[i][9],canvases[i][10],canvases[i][11],canvases[i][12],true);
				addA11yTarget(canvases[i], thisdrawla, bgpath);
			} else if (canvases[i][13] !== '') {
				addA11yTarget(canvases[i], thisdrawla, bgpath);
			} else {
				addTarget(canvases[i][0],'canvas'+canvases[i][0],bgpath,'qn'+canvases[i][0],canvases[i][2],canvases[i][3],canvases[i][4],canvases[i][5],canvases[i][6],canvases[i][7],canvases[i][8],canvases[i][9],canvases[i][10],canvases[i][11],canvases[i][12]);
			}
		}
	}
}

if (typeof(initstack)!='undefined') {
	initstack.push(initCanvases);
} else {
	$(function() {
		initCanvases();
	});
}


/*
normal distribution slider code

For each normal grapher on the page, include this html, and push the id (number on the end of each id) to normslider.idnums
<div class="normgrapher">
<p>Shade: <select id="shaderegions0" onchange="chgnormtype(this.id.substring(12));"><option value="1L">Left of a value</option><option value="1R">Right of a value</option>
<option value="2B">Between two values</option><option value="2O">2 regions</option></select>. Click and drag and arrows to adjust the values.


<div style="position: relative; width: 500px; height:220px;padding:0px;background:#fff;">
<div style="position: absolute; left:0; top:0; height:200px; width:0px; background:#00f; z-index:-1" id="normleft0">&nbsp;</div>
<div style="position: absolute; right:0; top:0; height:200px; width:0px; background:#00f; z-index:-1" id="normright0">&nbsp;</div>
<img style="position: absolute; left:0; top:0;" src="img/normalcurve.gif"/>
<img style="position: absolute; top:142px;left:0px;cursor:pointer;" id="slid10" src="img/uppointer.gif"/>
<img style="position: absolute; top:142px;left:0px;cursor:pointer;" id="slid20" src="img/uppointer.gif"/>
<div style="position: absolute; top:170px;left:0px;" id="slid1txt0">-2.5</div>
<div style="position: absolute; top:170px;left:0px;" id="slid2txt0">1.6</div>
</div>

reads/writes values from "qn"+id

*/
var normslider = {idnums:[], curslider:{el: null, startpos: [0,0], outnode: null}};
function addnormslider(k, rendernow) {
	if (arraysearch(k,normslider.idnums)==-1) { //not in there yet.  First load
		normslider.idnums.push(k);
		if (rendernow === true) {
			slideronpageload(k);
		}
	} else {
		//resubmit.  Must be on embedded reload.  call pageload
		slideronpageload(k);
	}
}
function slideronpageload(k) {
	var el,id;
	for(var i=0; i<normslider.idnums.length; i++) {
		if (typeof(k)=='undefined' || k==normslider.idnums[i]) {
			id = normslider.idnums[i];
			initnormslider(id);
			$("#slid1"+id).on("touchstart.normslider mousedown.normslider", onsliderstart);
			$("#slid2"+id).on("touchstart.normslider mousedown.normslider", onsliderstart);
		}
	}
}
if (typeof(initstack)!='undefined') {
	initstack.push(slideronpageload);
}
function initnormslider(id) {
	var type, p1, p2, v;
	var str = document.getElementById("qn"+id).value;
	if (v = str.match(/\(-oo,([\-\d\.]+)\)U\(([\-\d\.]+),oo\)/)) {
		type = 3;
		p1 = v[1];
		p2 = v[2];
	} else if (v = str.match(/\(-oo,([\-\d\.]+)\)/)) {
		type = 0;
		p1 = v[1];
		p2 = 2.5;
	} else if (v = str.match(/\(([\-\d\.]+),oo\)/)) {
		type = 1;
		p1 = v[1];
		p2 = 2.5;
	} else if (v = str.match(/\(([\-\d\.]+),([\-\d\.]+)\)/)) {
		type = 2;
		p1 = v[1];
		p2 = v[2];
	} else {
		type = 0;
		p1 = -1.5;
		p2 = 2.5;
	}
	document.getElementById("slid1"+id).style.left = (p1*60+250-6)+"px";
	document.getElementById("slid2"+id).style.left = (p2*60+250-6)+"px";
	document.getElementById("shaderegions"+id).selectedIndex = type;
	//alert(document.getElementById("shaderegions").selectedIndex +","+ type + ","+p1+","+p2);
	normslider.curslider.type = document.getElementById("shaderegions"+id).value;
	chgnormtype(id);

}
function onsliderstart(ev) {
	ev = ev || window.event;
	if (ev.originalEvent.touches && ev.originalEvent.touches.length>0) {
		hasTouch = true;
		$(document).on("touchmove.normslider", onsliderchange);
		$(document).on("touchend.normslider", onsliderstop);
	} else {
		$(document).on("mousemove.normslider", onsliderchange);
		$(document).on("mouseup.normslider", onsliderstop);
		//normslider.curslider.el.parentNode.onmousemove = onsliderchange;
	}
	normslider.curslider.el = ev.target || ev.srcElement;
	normslider.curslider.id = normslider.curslider.el.id.substring(5);
	normslider.curslider.type = document.getElementById("shaderegions"+normslider.curslider.id).value;
	normslider.curslider.outnode = document.getElementById(normslider.outputid);
	normslider.curslider.startpos = getMouseOffset(normslider.curslider.el,ev);
	normslider.curslider.el.parentNode.style.cursor = 'pointer';
	var parentpos = getPosition(normslider.curslider.el.parentNode);
	if (ev.preventDefault) {ev.preventDefault()};
	return false;
}
function onsliderchange(ev) {
	var id = normslider.curslider.id;
	ev = ev || window.event;
	var curpos = getMouseOffset(normslider.curslider.el.parentNode,ev);
	if (curpos.x<5 || curpos.x>normslider.curslider.el.parentNode.offsetWidth-5 || curpos.y<5 || curpos.y>normslider.curslider.el.parentNode.offsetHeight-5) {
		return;
	}
	var posx =  Math.round((curpos.x-normslider.curslider.startpos.x - 10)/6)*6+10;
	normslider.curslider.el.style.left = posx + "px";

	normupdatevalues(id);

	if (ev.preventDefault) {ev.preventDefault()};
	return false;
}
function onsliderstop(ev) {
	if (normslider.curslider.el !== null) {
		hasTouch = false;
		$(document).off("touchmove.normslider touchend.normslider");
		$(document).off("mousemove.normslider mouseup.normslider");
		normslider.curslider.el.parentNode.style.cursor = '';
		normslider.curslider.el = null;
	}
}
function normupdatevalues(id) {

	var p1 = parseInt(document.getElementById("slid1"+id).style.left)+6;
	var p2 = parseInt(document.getElementById("slid2"+id).style.left)+6;
	var minp = Math.min(p1,p2);
	var maxp = Math.max(p1,p2);
	if (normslider.curslider.type=='2O') {
		document.getElementById("normleft"+id).style.width = (minp+1) + "px";
	} else if (normslider.curslider.type=='1L') {
		document.getElementById("normleft"+id).style.width = (p1+1) + "px";
	} else if (normslider.curslider.type=='2B') {
		document.getElementById("normleft"+id).style.left = (minp) + "px";
		document.getElementById("normleft"+id).style.width = (maxp-minp+1) + "px";
	}
	if (normslider.curslider.type=='2O') {
		document.getElementById("normright"+id).style.width = (500-maxp) + "px";
	} else if (normslider.curslider.type=='1R') {
		document.getElementById("normright"+id).style.width = (500-p1) + "px";
	}
	var lbl1val = (-4+(p1 - 10)/60).toFixed(1);
	var lbl2val =(-4+(p2 - 10)/60).toFixed(1);
	var lbl1 = document.getElementById("slid1txt"+id);
	lbl1.innerHTML = lbl1val;
	lbl1.style.left = (p1-6) + "px";
	var lbl2 = document.getElementById("slid2txt"+id);
	lbl2.innerHTML = lbl2val;
	lbl2.style.left = (p2-6) + "px";
	var minlbl = Math.min(lbl1val,lbl2val);
	var maxlbl = Math.max(lbl1val,lbl2val);
	if (normslider.curslider.type=='2O') {
		var outstr = "(-oo,"+minlbl+")U("+maxlbl+",oo)";
	} else if (normslider.curslider.type=='2B') {
		var outstr = "("+minlbl+","+maxlbl+")";
	} else if (normslider.curslider.type=='1L') {
		var outstr = "(-oo,"+lbl1val+")";
	} else if (normslider.curslider.type=='1R') {
		var outstr = "("+lbl1val+",oo)";
	}
    document.getElementById("qn"+id).value = outstr;
    $("#qn"+id).trigger("input").trigger("change");
}

function chgnormtype(id) {
	var type = document.getElementById("shaderegions"+id).value;
	normslider.curslider.type = type;
	var p1 = parseInt(document.getElementById("slid1"+id).style.left)+6;
	var p2 = parseInt(document.getElementById("slid2"+id).style.left)+6;
	var minp = Math.min(p1,p2);
	var maxp = Math.max(p1,p2);
	if (type == "1R" || type == "1L") {
		document.getElementById("slid2"+id).style.display = "none";
		document.getElementById("slid2txt"+id).style.display = "none";
		if (type=="1R") {
			document.getElementById("normleft"+id).style.display = "none";
			document.getElementById("normright"+id).style.display = "";
			document.getElementById("normright"+id).style.right = 0+"px";
			document.getElementById("normright"+id).style.width = (500-p1)+"px";
		} else {
			document.getElementById("normright"+id).style.display = "none";
			document.getElementById("normleft"+id).style.display = "";
			document.getElementById("normleft"+id).style.left = 0+"px";
			document.getElementById("normleft"+id).style.width = p1+"px";
		}
	} else if (type=='2O') {
		document.getElementById("slid2"+id).style.display = "";
		document.getElementById("slid2txt"+id).style.display = "";
		document.getElementById("normleft"+id).style.display = "";
		document.getElementById("normright"+id).style.display = "";
		document.getElementById("normright"+id).style.right = 0+"px";
		document.getElementById("normleft"+id).style.left = 0+"px";
		document.getElementById("normright"+id).style.width = (500-maxp)+"px";
		document.getElementById("normleft"+id).style.width = minp+"px";
	} else if (type=='2B') {
		document.getElementById("slid2"+id).style.display = "";
		document.getElementById("slid2txt"+id).style.display = "";
		document.getElementById("normleft"+id).style.display = "";
		document.getElementById("normright"+id).style.display = "none";
		document.getElementById("normleft"+id).style.left = minp+"px";
		document.getElementById("normleft"+id).style.width = (maxp-minp)+"px";
	}
	normupdatevalues(id);
}

//a parabola given two points,
//context to draw on - ctx
//the vertex - (Vx,Vy)
//another point on the parabola - (x,y)
//point to determine which side to shade (shX,shY)
//screen width - sw
//screen height - sh
function shadeParabola(ctx,Vx,Vy,x,y,shX,shY,sw,sh){
	ctx.beginPath();
	if (y==Vy) {//horizontal line across screen
		ctx.moveTo(0,y);
		ctx.lineTo(sw,y);
		if(shY < Vy){//top half
			ctx.lineTo(sw,0);
			ctx.lineTo(0,0);
		}
		else{
			ctx.lineTo(sw,sh);
			ctx.lineTo(0,sh);
		}
	}
	else {
		//find out where the parabola touches the edge of the screen
        	var a = (y-Vy)/((x-Vx)*(x-Vx));
		var b = -2*a*Vx;
	    	var shift = 0;
		if(y > Vy){//hits image height, not 0
			shift = sh;
		}
        	var c = a*Vx*Vx+Vy - shift;

        	//calculate control points
		var discr = Math.sqrt(b*b-4*a*c);
		c += shift;
        	var p0x = (-b - discr)/(2*a);
		var p0y = a*p0x*p0x + b*p0x + c;

		var p2x = (-b + discr)/(2*a);
		var p2y = p0y;

        	if(p2x < p0x){
            		var temp = p0x;
            		p0x = p2x;
            		p2x = temp;
        	}

		var m0 = 2*a*(p0x-Vx);
		var b0 = p0y - m0*p0x;
		var m2 = -m0;
		var b2 = p2y - m2*p2x;

		var p1x = (b0-b2)/(m2-m0);
		var p1y = m0*p1x+b0;//either line, but use p1x

		if(a<0 && shY < a*shX*shX+b*shX+c || a>0 && shY > a*shX*shX+b*shX+c){//shade inside parabola
			ctx.moveTo(p0x,p0y);
			ctx.quadraticCurveTo(p1x,p1y,p2x,p2y);
		}
		else{
			var otherY = sh;
			if(Math.abs(p0y-sh) < 2)
				otherY = 0;

			ctx.moveTo(0,p0y);
			ctx.lineTo(p0x,p0y);
			ctx.quadraticCurveTo(p1x,p1y,p2x,p2y);
			ctx.lineTo(sw,p2y);
			ctx.lineTo(sw,otherY);
			ctx.lineTo(0,otherY);
		}
	}
	ctx.closePath();
}

var drawexport = {
	reset:reset,
	initCanvases:initCanvases,
	clearcanvas:clearcanvas,
	clearlastline:clearlastline,
	settool:settool,
	addnormslider:addnormslider,
	chgnormtype:chgnormtype,
	adda11ydraw:adda11ydraw,
	toggleDualMode:toggleDualMode,
	changea11ydraw:changea11ydraw,
	encodea11ydraw:encodea11ydraw,
	updatea11ydraw:updatea11ydraw,
	removea11ydraw:removea11ydraw
};
return drawexport;
}(jQuery));


/*
 The following code is (c) 2017, Vladimir Agafonkin
 Simplify.js, a high-performance JS polyline simplification library
 mourner.github.io/simplify-js
*/

(function () { 'use strict';

// to suit your point format, run search/replace for '[0]' and '[1]';
// for 3D version, see 3d branch (configurability would draw significant performance overhead)

// square distance between 2 points
function getSqDist(p1, p2) {

    var dx = p1[0] - p2[0],
        dy = p1[1] - p2[1];

    return dx * dx + dy * dy;
}

// square distance from a point to a segment
function getSqSegDist(p, p1, p2) {

    var x = p1[0],
        y = p1[1],
        dx = p2[0] - x,
        dy = p2[1] - y;

    if (dx !== 0 || dy !== 0) {

        var t = ((p[0] - x) * dx + (p[1] - y) * dy) / (dx * dx + dy * dy);

        if (t > 1) {
            x = p2[0];
            y = p2[1];

        } else if (t > 0) {
            x += dx * t;
            y += dy * t;
        }
    }

    dx = p[0] - x;
    dy = p[1] - y;

    return dx * dx + dy * dy;
}
// rest of the code doesn't care about point format

// basic distance-based simplification
function simplifyRadialDist(points, sqTolerance) {

    var prevPoint = points[0],
        newPoints = [prevPoint],
        point;

    for (var i = 1, len = points.length; i < len; i++) {
        point = points[i];

        if (getSqDist(point, prevPoint) > sqTolerance) {
            newPoints.push(point);
            prevPoint = point;
        }
    }

    if (prevPoint !== point) newPoints.push(point);

    return newPoints;
}

function simplifyDPStep(points, first, last, sqTolerance, simplified) {
    var maxSqDist = sqTolerance,
        index;

    for (var i = first + 1; i < last; i++) {
        var sqDist = getSqSegDist(points[i], points[first], points[last]);

        if (sqDist > maxSqDist) {
            index = i;
            maxSqDist = sqDist;
        }
    }

    if (maxSqDist > sqTolerance) {
        if (index - first > 1) simplifyDPStep(points, first, index, sqTolerance, simplified);
        simplified.push(points[index]);
        if (last - index > 1) simplifyDPStep(points, index, last, sqTolerance, simplified);
    }
}

// simplification using Ramer-Douglas-Peucker algorithm
function simplifyDouglasPeucker(points, sqTolerance) {
    var last = points.length - 1;

    var simplified = [points[0]];
    simplifyDPStep(points, 0, last, sqTolerance, simplified);
    simplified.push(points[last]);

    return simplified;
}

// both algorithms combined for awesome performance
function simplify(points, tolerance, highestQuality) {

    if (points.length <= 2) return points;

    var sqTolerance = tolerance !== undefined ? tolerance * tolerance : 1;

    points = highestQuality ? points : simplifyRadialDist(points, sqTolerance);
    points = simplifyDouglasPeucker(points, sqTolerance);

    return points;
}

window.pathsimplify = simplify;

})();
