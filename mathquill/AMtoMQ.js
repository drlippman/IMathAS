/*


TODO:

Create eval version of MQtoAM and display version: different handling of abs, emptyset
add back space after nodes; compensate with trim on removebrackets




AMtoMQ.js
(c) 2019 David Lippman

Converts AsciiMath in MathQuill's version of TeX

Based on ASCIIMathML, Version 1.4.7 Aug 30, 2005, (c) Peter Jipsen http://www.chapman.edu/~jipsen
Modified with TeX conversion for IMG rendering Sept 6, 2006 (c) David Lippman http://www.pierce.ctc.edu/dlippman
Licensed under GNU General Public License (at http://www.gnu.org/copyleft/gpl.html)
*/
var AMtoMQ = function(){
var decimalsign = '.';

var CONST = 0, UNARY = 1, BINARY = 2, INFIX = 3, LEFTBRACKET = 4,
    RIGHTBRACKET = 5, SPACE = 6, UNDEROVER = 7, DEFINITION = 8,
    LEFTRIGHT = 9, TEXT = 10; // token types

var AMQsqrt = {input:"sqrt", tag:"msqrt", output:"sqrt", ttype:UNARY},
  AMQroot  = {input:"root", tag:"mroot", output:"root", ttype:BINARY},
  AMQfrac  = {input:"frac", tag:"mfrac", output:"/",    ttype:BINARY},
  AMQdiv   = {input:"/",    tag:"mfrac", output:"/",    ttype:INFIX},
  AMQover  = {input:"stackrel", tag:"mover", output:"stackrel", ttype:BINARY},
  AMQsub   = {input:"_",    tag:"msub",  output:"_",    ttype:INFIX},
  AMQsup   = {input:"^",    tag:"msup",  output:"^",    ttype:INFIX},
  AMQtext  = {input:"text", tag:"mtext", output:"text", ttype:TEXT},
  AMQmbox  = {input:"mbox", tag:"mtext", output:"mbox", ttype:TEXT},
  AMQquote = {input:"\"",   tag:"mtext", output:"mbox", ttype:TEXT};

var AMQsymbols = [
//some greek symbols
{input:"alpha",  tag:"mi", ttype:CONST},
{input:"beta",   tag:"mi", ttype:CONST},
{input:"chi",    tag:"mi", ttype:CONST},
{input:"delta",  tag:"mi", ttype:CONST},
{input:"Delta",  tag:"mo", ttype:CONST},
{input:"epsi",   tag:"mi", tex:"epsilon", ttype:CONST},
{input:"varepsilon", tag:"mi", ttype:CONST},
{input:"eta",    tag:"mi", ttype:CONST},
{input:"gamma",  tag:"mi", ttype:CONST},
{input:"Gamma",  tag:"mo", ttype:CONST},
{input:"iota",   tag:"mi", ttype:CONST},
{input:"kappa",  tag:"mi", ttype:CONST},
{input:"lambda", tag:"mi", ttype:CONST},
{input:"Lambda", tag:"mo", ttype:CONST},
{input:"mu",     tag:"mi", ttype:CONST},
{input:"nu",     tag:"mi", ttype:CONST},
{input:"omega",  tag:"mi", ttype:CONST},
{input:"Omega",  tag:"mo", ttype:CONST},
{input:"phi",    tag:"mi", ttype:CONST},
{input:"varphi", tag:"mi", ttype:CONST},
{input:"Phi",    tag:"mo", ttype:CONST},
{input:"pi",     tag:"mi", ttype:CONST},
{input:"Pi",     tag:"mo", ttype:CONST},
{input:"psi",    tag:"mi", ttype:CONST},
{input:"Psi",    tag:"mi", ttype:CONST},
{input:"rho",    tag:"mi", ttype:CONST},
{input:"sigma",  tag:"mi", ttype:CONST},
{input:"Sigma",  tag:"mo", ttype:CONST},
{input:"tau",    tag:"mi", ttype:CONST},
{input:"theta",  tag:"mi", ttype:CONST},
{input:"vartheta", tag:"mi", ttype:CONST},
{input:"Theta",  tag:"mo", ttype:CONST},
{input:"upsilon", tag:"mi", ttype:CONST},
{input:"xi",     tag:"mi", ttype:CONST},
{input:"Xi",     tag:"mo", ttype:CONST},
{input:"zeta",   tag:"mi", ttype:CONST},

//binary operation symbols
{input:"*",  tag:"mo", tex:"cdot", ttype:CONST},
{input:"-:", tag:"mo", tex:"div", ttype:CONST},
{input:"sum", tag:"mo", ttype:UNDEROVER},
{input:"^^",  tag:"mo", tex:"wedge", ttype:CONST},
{input:"xor",  tag:"mo", tex:"oplus", ttype:CONST},
{input:"oplus",  tag:"mo", tex:"oplus", ttype:CONST},
{input:"ominus",  tag:"mo", tex:"ominus", ttype:CONST},
{input:"neg",  tag:"mo", tex:"neg", ttype:CONST},
//{input:"^^^", tag:"mo", tex:"bigwedge", ttype:UNDEROVER},
{input:"vv",  tag:"mo", tex:"vee", ttype:CONST},
//{input:"vvv", tag:"mo", tex:"bigvee", ttype:UNDEROVER},
{input:"nn",  tag:"mo", tex:"cap", ttype:CONST},
//{input:"nnn", tag:"mo", tex:"bigcap", ttype:UNDEROVER},
{input:"uu",  tag:"mo", tex:"cup", ttype:CONST},
//{input:"U",  tag:"mo", tex:"cup", ttype:CONST},
//{input:"uuu", tag:"mo", tex:"bigcup", ttype:UNDEROVER},
{input:"xx", tex:"times", ttype:CONST},
{input:"setminus", tag:"mo", ttype:CONST},

//binary relation symbols
{input:"!=",  tag:"mo", tex:"ne", ttype:CONST},
//{input:":=",  tag:"mo", output:":=",     ttype:CONST},
//{input:"lt",  tag:"mo", output:"<",      ttype:CONST},
//{input:"gt",  tag:"mo", output:">",      ttype:CONST},
{input:"<=",  tag:"mo", tex:"le", ttype:CONST},
//{input:"lt=", tag:"mo", tex:"leq", ttype:CONST},
//{input:"gt=",  tag:"mo", tex:"geq", ttype:CONST},
{input:">=",  tag:"mo", tex:"ge", ttype:CONST},
{input:"geq", tag:"mo", ttype:CONST},
{input:"-<",  tag:"mo", tex:"prec", ttype:CONST},
//{input:"-lt", tag:"mo", ttype:CONST},
//{input:">-",  tag:"mo", tex:"succ", ttype:CONST},
{input:"-<=", tag:"mo", tex:"preceq", ttype:CONST},
{input:">-=", tag:"mo", tex:"succeq", ttype:CONST},
{input:"in",  tag:"mo", ttype:CONST},
{input:"!in", tag:"mo", tex:"notin", ttype:CONST},
{input:"sub", tag:"mo", tex:"subset", ttype:CONST},
{input:"sup", tag:"mo", tex:"supset", ttype:CONST},
{input:"sube", tag:"mo", tex:"subseteq", ttype:CONST},
{input:"supe", tag:"mo", tex:"supseteq", ttype:CONST},
{input:"-=",  tag:"mo", output:"\u2261", tex:"equiv", ttype:CONST},
{input:"~=",  tag:"mo", output:"\u2245", tex:"cong", ttype:CONST},
{input:"~~",  tag:"mo", output:"\u2248", tex:"approx", ttype:CONST},
{input:"prop", tag:"mo", output:"\u221D", tex:"propto", ttype:CONST},
{input:"~",  tag:"mo", output:"~", tex:"sim", ttype:CONST},

//grouping brackets
{input:"(", tag:"mo", output:"(", ttype:LEFTBRACKET},
{input:")", tag:"mo", output:")", ttype:RIGHTBRACKET},
{input:"[", tag:"mo", output:"[", ttype:LEFTBRACKET},
{input:"]", tag:"mo", output:"]", ttype:RIGHTBRACKET},
{input:"{", tag:"mo", output:"{", tex:"{", ttype:LEFTBRACKET, notexcopy:true},
{input:"}", tag:"mo", output:"}", tex:"}", ttype:RIGHTBRACKET, notexcopy:true},
{input:"|", tag:"mo", output:"|", ttype:LEFTRIGHT},
//{input:"||", tag:"mo", output:"||", ttype:LEFTRIGHT},
{input:"(:", tag:"mo", tex:"langle", ttype:LEFTBRACKET},
{input:":)", tag:"mo", tex:"rangle", ttype:RIGHTBRACKET},
{input:"<<", tag:"mo", tex:"langle", ttype:LEFTBRACKET},
{input:">>", tag:"mo", tex:"rangle", ttype:RIGHTBRACKET},
{input:"{:", tag:"mo", tex:"linvis", ttype:LEFTBRACKET},
{input:":}", tag:"mo", tex:"rinvis", ttype:RIGHTBRACKET},

//miscellaneous symbols
{input:"int",  tag:"mo", ttype:CONST},
{input:"+-",   tag:"mo", tex:"pm", ttype:CONST},
{input:"O/",   tag:"mo", tex:"emptyset", ttype:CONST},
{input:"oo",   tag:"mo", tex:"infty", ttype:CONST},
{input:"rarr", tag:"mo", tex:"rightarrow", ttype:CONST},
{input:"->",   tag:"mo", tex:"to", ttype:CONST},
{input:"=>",  tag:"mo", tex:"implies", ttype:CONST},
{input:"<=>", tag:"mo", tex:"iff", ttype:CONST},
{input:"lArr", tag:"mo", tex:"Leftarrow", ttype:CONST},
{input:"rArr", tag:"mo", tex:"Rightarrow", ttype:CONST},
{input:"larr", tag:"mo", tex:"leftarrow", ttype:CONST},
{input:"harr", tag:"mo", tex:"leftrightarrow", ttype:CONST},
{input:"rightleftharpoons", tag:"mo", ttype:CONST},
{input:"CC",  tag:"mo", tex:"mathbb{C}", ttype:CONST, notexcopy:true},
{input:"NN",  tag:"mo", tex:"mathbb{N}", ttype:CONST, notexcopy:true},
{input:"QQ",  tag:"mo", tex:"mathbb{Q}", ttype:CONST, notexcopy:true},
{input:"RR",  tag:"mo", tex:"mathbb{R}", ttype:CONST, notexcopy:true},
{input:"ZZ",  tag:"mo", tex:"mathbb{Z}", ttype:CONST, notexcopy:true},
{input:"f",   tag:"mi", output:"f",      ttype:UNARY, func:true, val:true},
//{input:"g",   tag:"mi", output:"g",      ttype:UNARY, func:true, val:true},
//{input:"''", tag:"mo", output:"''", val:true},
//{input:"'''", tag:"mo", output:"'''", val:true},
//{input:"''''", tag:"mo", output:"''''", val:true},
{input:"degree",  tag:"mo", ttype:CONST},
{input:"degrees", output:"degree", ttype:DEFINITION},
{input:"AA",  tag:"mo", tex:"forall", ttype:CONST},
{input:"EE",  tag:"mo", tex:"exists", ttype:CONST},


//standard functions
{input:"sin",  tag:"mo", ttype:UNARY, func:true},
{input:"cos",  tag:"mo", ttype:UNARY, func:true},
{input:"tan",  tag:"mo", ttype:UNARY, func:true},
{input:"arcsin",  tag:"mo", ttype:UNARY, func:true},
{input:"arccos",  tag:"mo", ttype:UNARY, func:true},
{input:"arctan",  tag:"mo", ttype:UNARY, func:true},
{input:"arcsec",  tag:"mo", ttype:UNARY, func:true},
{input:"arccsc",  tag:"mo", ttype:UNARY, func:true},
{input:"arccot",  tag:"mo", ttype:UNARY, func:true},
{input:"sinh", tag:"mo", ttype:UNARY, func:true},
{input:"cosh", tag:"mo", ttype:UNARY, func:true},
{input:"tanh", tag:"mo", ttype:UNARY, func:true},
{input:"cot",  tag:"mo", ttype:UNARY, func:true},
{input:"coth",  tag:"mo", ttype:UNARY, func:true},
{input:"sech",  tag:"mo", ttype:UNARY, func:true},
{input:"csch",  tag:"mo", ttype:UNARY, func:true},
{input:"sec",  tag:"mo", ttype:UNARY, func:true},
{input:"csc",  tag:"mo", ttype:UNARY, func:true},
{input:"log",  tag:"mo", ttype:UNARY, func:true},
{input:"ln",   tag:"mo",  ttype:UNARY, func:true},
{input:"abs",   tag:"mo",  ttype:UNARY},
{input:"norm",   tag:"mo",  ttype:UNARY},

{input:"innerfield", tag:"mo", output:"MathQuillMathField", ttype:UNARY},

{input:"Sin",  tag:"mo", output:"sin", ttype:UNARY, func:true},
{input:"Cos",  tag:"mo", output:"cos", ttype:UNARY, func:true},
{input:"Tan",  tag:"mo", output:"tan", ttype:UNARY, func:true},
{input:"Arcsin",  tag:"mo", output:"arcsin", ttype:UNARY, func:true},
{input:"Arccos",  tag:"mo", output:"arccos", ttype:UNARY, func:true},
{input:"Arctan",  tag:"mo", output:"arctan", ttype:UNARY, func:true},
{input:"Sinh", tag:"mo", output:"sinh", ttype:UNARY, func:true},
{input:"Sosh", tag:"mo", output:"cosh", ttype:UNARY, func:true},
{input:"Tanh", tag:"mo", output:"tanh", ttype:UNARY, func:true},
{input:"Cot",  tag:"mo", output:"cot", ttype:UNARY, func:true},
{input:"Sec",  tag:"mo", output:"sec", ttype:UNARY, func:true},
{input:"Csc",  tag:"mo", output:"csc", ttype:UNARY, func:true},
{input:"Log",  tag:"mo", output:"log", ttype:UNARY, func:true},
{input:"Ln",   tag:"mo", output:"ln",  ttype:UNARY, func:true},
{input:"Abs",   tag:"mo", output:"abs",  ttype:UNARY, func:true},

{input:"int",  tag:"mo", output:"\u222B", tex:null, ttype:CONST},
{input:"...",  tag:"mo", output:"...",    tex:"ldots", ttype:CONST},
{input:"del",  tag:"mo", output:"\u2202", tex:"partial", ttype:CONST},
{input:"grad", tag:"mo", output:"\u2207", tex:"nabla", ttype:CONST},

//commands with argument
AMQsqrt, AMQroot, AMQfrac, AMQdiv, AMQover, AMQsub, AMQsup,
{input:"Sqrt", tag:"msqrt", output:"sqrt", ttype:UNARY},
{input:"hat", tag:"mover", ttype:UNARY, tex:"widehat", acc:true},
{input:"bar", tag:"mover", tex:"overline", ttype:UNARY, acc:true},
{input:"vec", tag:"mover", ttype:UNARY, acc:true},
{input:"tilde", tag:"mover", ttype:UNARY, tex:"widetilde", acc:true},
{input:"dot", tag:"mover",  ttype:UNARY, acc:true},
{input:"mathbb", tag:"mstyle", ttype:UNARY},
{input:"ddot", tag:"mover", ttype:UNARY, acc:true},
//{input:"ul", tag:"munder", tex:"underline", ttype:UNARY, acc:true},
AMQtext, AMQmbox, AMQquote
//{input:"var", tag:"mstyle", atname:"fontstyle", atval:"italic", output:"var", ttype:UNARY},
//{input:"color", tag:"mstyle", ttype:BINARY}


];

function compareNames(s1,s2) {
  if (s1.input > s2.input) return 1
  else return -1;
}

var AMQnames = []; //list of input symbols

function AMQinitSymbols() {
  var texsymbols = [], i;
  for (i=0; i<AMQsymbols.length; i++) {
	  if (AMQsymbols[i].tex && !(typeof AMQsymbols[i].notexcopy == "boolean" && AMQsymbols[i].notexcopy)) {
		  texsymbols[texsymbols.length] = {input:AMQsymbols[i].tex,
		  tag:AMQsymbols[i].tag, output:(AMQsymbols[i].output||null), ttype:AMQsymbols[i].ttype,
		  acc:(AMQsymbols[i].acc||false)};
	  }
  }
  AMQsymbols = AMQsymbols.concat(texsymbols);
  AMQsymbols.sort(compareNames);
  for (i=0; i<AMQsymbols.length; i++) AMQnames[i] = AMQsymbols[i].input;

}

function AMQremoveCharsAndBlanks(str,n) {
//remove n characters and any following blanks
  var st;
  if (str.charAt(n)=="\\" && str.charAt(n+1)!="\\" && str.charAt(n+1)!=" ")
    st = str.slice(n+1);
  else st = str.slice(n);
  for (var i=0; i<st.length && st.charCodeAt(i)<=32; i=i+1);
  return st.slice(i);
}

function AMQposition(arr, str, n) {
// return position >=n where str appears or would be inserted
// assumes arr is sorted
  if (n==0) {
    var h,m;
    n = -1;
    h = arr.length;
    while (n+1<h) {
      m = (n+h) >> 1;
      if (arr[m]<str) n = m; else h = m;
    }
    return h;
  } else
    for (var i=n; i<arr.length && arr[i]<str; i++);
  return i; // i=arr.length || arr[i]>=str
}

function AMQgetSymbol(str) {
//return maximal initial substring of str that appears in names
//return null if there is none
  var k = 0; //new pos
  var j = 0; //old pos
  var mk; //match pos
  var st;
  var tagst;
  var match = "";
  var more = true;
  for (var i=1; i<=str.length && more; i++) {
    st = str.slice(0,i); //initial substring of length i
    j = k;
    k = AMQposition(AMQnames, st, j);
    if (k<AMQnames.length && str.slice(0,AMQnames[k].length)==AMQnames[k]){
      match = AMQnames[k];
      mk = k;
      i = match.length;
    }
    more = k<AMQnames.length && str.slice(0,AMQnames[k].length)>=AMQnames[k];
  }
  AMQpreviousSymbol=AMQcurrentSymbol;
  if (match!=""){
    AMQcurrentSymbol=AMQsymbols[mk].ttype;
    return AMQsymbols[mk];
  }
// if str[0] is a digit or - return maxsubstring of digits.digits
  AMQcurrentSymbol=CONST;
  k = 1;
  st = str.slice(0,1);
  var integ = true;

  while ("0"<=st && st<="9" && k<=str.length) {
    st = str.slice(k,k+1);
    k++;
  }
  if (st == decimalsign) {
    st = str.slice(k,k+1);
    k++;
    if ("0"<=st && st<="9") {
      integ = false;
      while ("0"<=st && st<="9" && k<=str.length) {
        st = str.slice(k,k+1);
        k++;
      }
    }
  }
  if ((integ && k>1) || k>2) {
    st = str.slice(0,k-1);
    tagst = "mn";
  } else {
    k = 2;
    st = str.slice(0,1); //take 1 character
    tagst = (("A">st || st>"Z") && ("a">st || st>"z")?"mo":"mi");
  }
  if (st=="-" && str.charAt(1)!==' ' && AMQpreviousSymbol==INFIX) {
    AMQcurrentSymbol = INFIX;
    return {input:st, tag:tagst, output:st, ttype:UNARY, func:true, val:true};
  }
  return {input:st, tag:tagst, output:st, ttype:CONST, val:true}; //added val bit
}

function AMQTremoveBrackets(node) {

  var st;
  if (node.charAt(0)=='{' && node.charAt(node.length-1)=='}') {
    var leftchop = 0;

    st = node.substr(1,5);
    if (st=='\\left') {
    	    st = node.charAt(6);
    	    if (st=="(" || st=="[" || st=="{") {
    	    	    leftchop = 7;
    	    } else {
    	    	    st = node.substr(6,7);
    	    	    if (st=='\\lbrace') {
    	    	    	    leftchop = 13;
    	    	    }
    	    }
    } else {
    	    st = node.charAt(1);
    	    if (st=="(" || st=="[") {
    	    	    leftchop = 2;
    	    }
    }
    if (leftchop>0) {
    	    //st = node.charAt(node.length-7);
    	    st = node.substr(node.length-8);
    	    if (st=="\\right)}" || st=="\\right]}" || st=='\\right.}') {
    	    	    node = '{'+node.substr(leftchop);
    	    	    node = node.substr(0,node.length-8)+'}';
    	    } else if (st=='\\rbrace}') {
    	    	    node = '{'+node.substr(leftchop);
    	    	    node = node.substr(0,node.length-14)+'}';
    	    }
    }
  }
  return node;
}

/*Parsing ASCII math expressions with the following grammar
v ::= [A-Za-z] | greek letters | numbers | other constant symbols
u ::= sqrt | text | bb | other unary symbols for font commands
b ::= frac | root | stackrel         binary symbols
l ::= ( | [ | { | (: | {:            left brackets
r ::= ) | ] | } | :) | :}            right brackets
S ::= v | lEr | uS | bSS             Simple expression
I ::= S_S | S^S | S_S^S | S          Intermediate expression
E ::= IE | I/I                       Expression
Each terminal symbol is translated into a corresponding mathml node.*/

var AMQnestingDepth,AMQpreviousSymbol,AMQcurrentSymbol;

function AMQTgetTeXsymbol(symb) {
	if (typeof symb.val == "boolean" && symb.val) {
		pre = '';
	} else {
		pre = '\\';
	}
	if (!symb.hasOwnProperty('tex') || symb.tex == null) {
    if (symb.hasOwnProperty('output') && symb.output !== null) {
      return (pre+symb.output);
    } else {
		  return (pre+symb.input);
    }
	} else {
		return (pre+symb.tex);
	}
}
function AMQTgetTeXbracket(symb) {
	if (!symb.hasOwnProperty('tex') || symb.tex == null) {
		return (symb.input);
	} else {
		return ('\\'+symb.tex);
	}
}

function AMQTparseSexpr(str) { //parses str and returns [node,tailstr]
  var symbol, node, result, i, st,// rightvert = false,
    newFrag = '';
  str = AMQremoveCharsAndBlanks(str,0);
  symbol = AMQgetSymbol(str);             //either a token or a bracket or empty

  if (symbol == null || symbol.ttype == RIGHTBRACKET && AMQnestingDepth > 0) {
    return [null,str];
  }
  if (symbol.ttype == DEFINITION) {
    str = symbol.output+AMQremoveCharsAndBlanks(str,symbol.input.length);
    symbol = AMQgetSymbol(str);
  }
  switch (symbol.ttype) {
  case UNDEROVER:
  case CONST:
    str = AMQremoveCharsAndBlanks(str,symbol.input.length);

     var texsymbol = AMQTgetTeXsymbol(symbol);
     if (texsymbol.charAt(0)=="\\" || symbol.tag=="mo") return [texsymbol,str];
     else return ['{'+texsymbol+'}',str];

  case LEFTBRACKET:   //read (expr+)
    AMQnestingDepth++;
    str = AMQremoveCharsAndBlanks(str,symbol.input.length);

    result = AMQTparseExpr(str,true);
    AMQnestingDepth--;
    if (result[0].match(/bmatrix/)) {
      // special case for bmatrix to avoid double brackets
      node = result[0].substring(0,result[0].length-7);
      return [node, result[1]];
    }

    var leftchop = 0;
    if (result[0].substr(0,6)=="\\right") {
    	    st = result[0].charAt(6);
    	    if (st==")" || st=="]" || st=="}") {
    	    	    leftchop = 6;
    	    } else if (st==".") {
    	    	    leftchop = 7;
    	    } else {
    	    	    st = result[0].substr(6,7);
    	    	    if (st=='\\rbrace') {
    	    	    	    leftchop = 13;
    	    	    }
    	    }
    }
    if (leftchop>0) {
	    result[0] = result[0].substr(leftchop);
	    if (typeof symbol.invisible == "boolean" && symbol.invisible)
		    node = '{'+result[0]+'}';
	    else {
		    node = '{'+AMQTgetTeXbracket(symbol) + result[0]+'}';
	    }
    } else {
	    if (typeof symbol.invisible == "boolean" && symbol.invisible)
            //node = '{\\left.'+result[0]+'}';
            node = '{'+result[0]+'}';
	    else {
		    node = '{\\left'+AMQTgetTeXbracket(symbol) + result[0]+'}';
	    }
    }
    return [node,result[1]];
  case TEXT:
      if (symbol!=AMQquote) str = AMQremoveCharsAndBlanks(str,symbol.input.length);
      if (str.charAt(0)=="{") i=str.indexOf("}");
      else if (str.charAt(0)=="(") i=str.indexOf(")");
      else if (str.charAt(0)=="[") i=str.indexOf("]");
      else if (symbol==AMQquote) i=str.slice(1).indexOf("\"")+1;
      else i = 0;
      if (i==-1) i = str.length;
      st = str.slice(1,i);
      //if (st.charAt(0) == " ") {
	//      newFrag = '\\ ';
      //}
      newFrag += '\\text{'+st+'}';
     // if (st.charAt(st.length-1) == " ") {
//	      newFrag += '\\ ';
  //    }
      str = AMQremoveCharsAndBlanks(str,i+1);
      return [newFrag,str];
  case UNARY:
      str = AMQremoveCharsAndBlanks(str,symbol.input.length);
      result = AMQTparseSexpr(str);
      if (result[0]==null) return ['{'+AMQTgetTeXsymbol(symbol)+'}',str];
      if (typeof symbol.func == "boolean" && symbol.func) { // functions hack
        st = str.charAt(0);
        if (st=="^" || st=="_" || st=="/" || st=="|" || st=="," || (symbol.input.length==1 && symbol.input.match(/\w/) && st!="(")) {
          return ['{'+AMQTgetTeXsymbol(symbol)+'}',str];
        } else {
		node = '{'+AMQTgetTeXsymbol(symbol)+'{'+result[0]+'}}';
		return [node,result[1]];
        }
      }
      result[0] = AMQTremoveBrackets(result[0]);
      if (symbol.input == "sqrt") {           // sqrt
	      return ['\\sqrt{'+result[0]+'}',result[1]];
      } else if (symbol.input == "abs") {           // sqrt
	      return ['\\left|{'+result[0]+'}\\right|',result[1]];
      } else if (symbol.input == "norm") {           // sqrt
	      return ['\\left\\lVert{'+result[0]+'}\\right\\rVert',result[1]];
      } else if (symbol.input == "cancel") {           // cancel
	      return ['\\cancel{'+result[0]+'}',result[1]];
      } else if (typeof symbol.rewriteleftright != "undefined") {  // abs, floor, ceil
	      return ['{\\left'+symbol.rewriteleftright[0]+result[0]+'\\right'+symbol.rewriteleftright[1]+'}',result[1]];
      } else if (typeof symbol.acc == "boolean" && symbol.acc) {   // accent
	      //return ['{'+AMQTgetTeXsymbol(symbol)+'{'+result[0]+'}}',result[1]];
	      return [AMQTgetTeXsymbol(symbol)+'{'+result[0]+'}',result[1]];
      } else {                        // font change command
	      return ['{'+AMQTgetTeXsymbol(symbol)+'{'+result[0]+'}}',result[1]];
      }
  case BINARY:
    str = AMQremoveCharsAndBlanks(str,symbol.input.length);
    result = AMQTparseSexpr(str);
    if (result[0]==null) return ['{'+AMQTgetTeXsymbol(symbol)+'}',str];
    result[0] = AMQTremoveBrackets(result[0]);
    var result2 = AMQTparseSexpr(result[1]);
    if (result2[0]==null) return ['{'+AMQTgetTeXsymbol(symbol)+'}',str];
    result2[0] = AMQTremoveBrackets(result2[0]);
    if (symbol.input=="color") {
    	newFrag = '{\\color{'+result[0].replace(/[\{\}]/g,'')+'}'+result2[0]+'}';
    } else  if (symbol.input=="root") {
	    newFrag = '{\\sqrt['+result[0]+']{'+result2[0]+'}}';
    } else {
	    newFrag = '{'+AMQTgetTeXsymbol(symbol)+'{'+result[0]+'}{'+result2[0]+'}}';
    }
    return [newFrag,result2[1]];
  case INFIX:
    str = AMQremoveCharsAndBlanks(str,symbol.input.length);
    return [symbol.output,str];
  case SPACE:
    str = AMQremoveCharsAndBlanks(str,symbol.input.length);
    return ['{\\quad\\text{'+symbol.input+'}\\quad}',str];
  case LEFTRIGHT:
//    if (rightvert) return [null,str]; else rightvert = true;
    AMQnestingDepth++;
    str = AMQremoveCharsAndBlanks(str,symbol.input.length);
    result = AMQTparseExpr(str,false);
    AMQnestingDepth--;
    var st = "";
    st = result[0].charAt(result[0].length -1);
//alert(result[0].lastChild+"***"+st);
    if (st == "|") { // its an absolute value subterm
	    node = '{\\left|'+result[0]+'}';
      return [node,result[1]];
    } else { // the "|" is a \mid
      node = '{\\mid}';
      return [node,str];
    }

  default:
//alert("default");
    str = AMQremoveCharsAndBlanks(str,symbol.input.length);
    return ['{'+AMQTgetTeXsymbol(symbol)+'}',str];
  }
}

function AMQTparseIexpr(str) {
  var symbol, sym1, sym2, node, result;
  str = AMQremoveCharsAndBlanks(str,0);
  sym1 = AMQgetSymbol(str);
  result = AMQTparseSexpr(str);
  node = result[0];
  str = result[1];
  symbol = AMQgetSymbol(str);
  if (symbol.ttype == INFIX && symbol.input != "/") {
    str = AMQremoveCharsAndBlanks(str,symbol.input.length);
   // if (symbol.input == "/") result = AMQTparseIexpr(str); else
    result = AMQTparseSexpr(str);
    if (result[0] == null) // show box in place of missing argument
	    result[0] = '{}';
    else result[0] = AMQTremoveBrackets(result[0]);
    str = result[1];
//    if (symbol.input == "/") AMQTremoveBrackets(node);
    if (symbol.input == "_") {
      sym2 = AMQgetSymbol(str);
      if (sym2.input == "^") {
        str = AMQremoveCharsAndBlanks(str,sym2.input.length);
        var res2 = AMQTparseSexpr(str);
        res2[0] = AMQTremoveBrackets(res2[0]);
        str = res2[1];
        node = '{' + node;
       	node += '_{'+result[0]+'}';
	node += '^{'+res2[0]+'}';
        node += '}';
      } else {
        node += '_{'+result[0]+'}';
      }
    } else { //must be ^
      //node = '{'+node+'}^{'+result[0]+'}';
      node = node+'^{'+result[0]+'}';
    }
    if (typeof sym1.func != 'undefined' && sym1.func) {
    	sym2 = AMQgetSymbol(str);
    	if (sym2.ttype != INFIX && sym2.ttype != RIGHTBRACKET) {
    		result = AMQTparseIexpr(str);
    		node = '{'+node+result[0]+'}';
    		str = result[1];
    	}
    }
  }

  return [node,str];
}

var AMQTallowmatrices = true;
function AMQTparseExpr(str,rightbracket) {
  var symbol, node, result, i, nodeList = [],
  newFrag = '';
  var addedright = false;
  do {
    str = AMQremoveCharsAndBlanks(str,0);
    result = AMQTparseIexpr(str);
    node = result[0];
    str = result[1];
    symbol = AMQgetSymbol(str);
    if (symbol.ttype == INFIX && symbol.input == "/") {
      str = AMQremoveCharsAndBlanks(str,symbol.input.length);
      result = AMQTparseIexpr(str);

      if (result[0] == null) // show box in place of missing argument
	      result[0] = '{}';
      else result[0] = AMQTremoveBrackets(result[0]);
      str = result[1];
      node = AMQTremoveBrackets(node);
      node = '\\frac' + '{'+ node + '}';
      node += '{'+result[0]+'}';
      newFrag += node;
      symbol = AMQgetSymbol(str);
    }  else if (node!=undefined) newFrag += node;
  } while ((symbol.ttype != RIGHTBRACKET &&
           (symbol.ttype != LEFTRIGHT || rightbracket)
           || AMQnestingDepth == 0) && symbol!=null && symbol.output!="");
  if (symbol.ttype == RIGHTBRACKET || symbol.ttype == LEFTRIGHT) {
//    if (AMQnestingDepth > 0) AMQnestingDepth--;
	var len = newFrag.length;
	if (AMQTallowmatrices && len>2 && newFrag.charAt(0)=='{' && newFrag.indexOf(',')>0) { //could be matrix (total rewrite from .js)
		var right = newFrag.charAt(len - 2);
		if (right==')' || right==']') {
			var left = newFrag.charAt(6);
			if ((left=='(' && right==')' && symbol.output != '}') || (left=='[' && right==']')) {
				var mxout = '\\begin{matrix}';
				var pos = new Array(); //position of commas
				pos.push(0);
				var matrix = true;
				var mxnestingd = 0;
				var subpos = [];
				subpos[0] = [0];
				var lastsubposstart = 0;
				var mxanynestingd = 0;
				for (i=1; i<len-1; i++) {
					if (newFrag.charAt(i)==left) mxnestingd++;
					if (newFrag.charAt(i)==right) {
						mxnestingd--;
						if (mxnestingd==0 && newFrag.charAt(i+2)==',' && newFrag.charAt(i+3)=='{') {
							pos.push(i+2);
							lastsubposstart = i+2;
							subpos[lastsubposstart] = [i+2];
						}
					}
					if (newFrag.charAt(i)=='[' || newFrag.charAt(i)=='(' || newFrag.charAt(i)=='{') { mxanynestingd++;}
					if (newFrag.charAt(i)==']' || newFrag.charAt(i)==')' || newFrag.charAt(i)=='}') { mxanynestingd--;}
					if (newFrag.charAt(i)==',' && mxanynestingd==1) {
						subpos[lastsubposstart].push(i);
					}
				}
				pos.push(len);
				var lastmxsubcnt = -1;
				if (mxnestingd==0 && pos.length>0) {
					for (i=0;i<pos.length-1;i++) {
						if (i>0) mxout += '\\\\';
						if (i==0) {
							//var subarr = newFrag.substr(pos[i]+7,pos[i+1]-pos[i]-15).split(',');
							if (subpos[pos[i]].length==1) {
								var subarr = [newFrag.substr(pos[i]+7,pos[i+1]-pos[i]-15)];
							} else {
								var subarr = [newFrag.substring(pos[i]+7,subpos[pos[i]][1])];
								for (var j=2;j<subpos[pos[i]].length;j++) {
									subarr.push(newFrag.substring(subpos[pos[i]][j-1]+1,subpos[pos[i]][j]));
								}
								subarr.push(newFrag.substring(subpos[pos[i]][subpos[pos[i]].length-1]+1,pos[i+1]-8));
							}
						} else {
							//var subarr = newFrag.substr(pos[i]+8,pos[i+1]-pos[i]-16).split(',');
							if (subpos[pos[i]].length==1) {
								var subarr = [newFrag.substr(pos[i]+8,pos[i+1]-pos[i]-16)];
							} else {
								var subarr = [newFrag.substring(pos[i]+8,subpos[pos[i]][1])];
								for (var j=2;j<subpos[pos[i]].length;j++) {
									subarr.push(newFrag.substring(subpos[pos[i]][j-1]+1,subpos[pos[i]][j]));
								}
								subarr.push(newFrag.substring(subpos[pos[i]][subpos[pos[i]].length-1]+1,pos[i+1]-8));
							}
						}
						if (lastmxsubcnt>0 && subarr.length!=lastmxsubcnt) {
							matrix = false;
						} else if (lastmxsubcnt==-1) {
							lastmxsubcnt=subarr.length;
						}
						mxout += subarr.join('&');
					}
				}
				mxout += '\\end{matrix}';
				if (matrix) { newFrag = mxout;}
			}
		}
	}

    str = AMQremoveCharsAndBlanks(str,symbol.input.length);

    if (typeof symbol.invisible != "boolean" || !symbol.invisible) {
      node = '\\right'+AMQTgetTeXbracket(symbol); //AMQcreateMmlNode("mo",document.createTextNode(symbol.output));
      newFrag += node;
      addedright = true;
    } else {
	    //newFrag += '\\right.';
	    addedright = true;
    }

  }
  if(AMQnestingDepth>0 && !addedright) {
      newFrag += '\\right)'; //adjust for non-matching left brackets.  should be \\right. but MQ can't handle that
      //todo: adjust for non-matching right brackets
  }
  return [newFrag,str];
}

AMQinitSymbols();

return function(str,elid,nomatrices) {
 AMQnestingDepth = 0;
 AMQTallowmatrices = (nomatrices !== true);
 
  str = str.replace(/(&nbsp;|\u00a0|&#160;|{::})/g,"");
  if (typeof elid !== 'undefined' && document.getElementById(elid) && 
    document.getElementById(elid).getAttribute("data-mq").match(/(ntuple|string)/)
  ) {
    str = str.replace(/<([^<].*?,.*?[^>])>/g,"<<$1>>");
  }
  str = str.replace(/&gt;/g,">");
  str = str.replace(/&lt;/g,"<");
  str = str.replace(/\s*\bor\b\s*/g,'" or "');
  str = str.replace(/all\s+real\s+numbers/g,'"all real numbers"');
  str = str.replace(/(\)|\])\s*u\s*(\(|\[)/g,"$1U$2");
  str = str.replace(/\bDNE\b/gi,'"DNE"');
  if (typeof elid !== 'undefined' && document.getElementById(elid) && 
    document.getElementById(elid).getAttribute("data-mq").match(/interval/)
  ) {
      str = str.replace(/\bU\b/g,'cup');
  }  
 
  if (str.match(/\S/)==null) {
	  return "";
  }
  var out = AMQTparseExpr(str.replace(/^\s+/g,""),false)[0];
  out = out.replace(/mathbb{{{(.*?)}}}/g, 'mathbb{$1}');
  out = out.replace(/{(\d+)}(?={\d+})/g, '{$1}\\ ');
  return out;
}
}();

/*
\left| expr \right| to  abs(expr)
\left( expression \right)  to   (expression)
\sqrt{expression}  to sqrt(expression)
\nthroot{n}{expr}  to  root(n)(expr)
\frac{num}{denom} to (num)/(denom)
\langle whatever \rangle   to   < whatever >                 **not done yet
\begin{matrix} a&b\\c&d  \end{matrix}    to  [(a,b),(c,d)]   **not done yet

n\frac{num}{denom} to n num/denom
*/
function MQtoAM(tex,display) {
  var nested,lb,rb,isfuncleft,curpos,c,i;
	tex = tex.replace(/\\:/g,' ');
  tex = tex.replace(/\\operatorname{(\w+)}/g,' $1');
	if (!display) {
    while ((i = tex.lastIndexOf('\\left|'))!=-1) { //found a left |)
      rb = tex.indexOf('\\right|',i+1);
			if (rb!=-1) {  //have a right |  - replace with abs( )
        isfuncleft = tex.substring(0,i).match(/(arcsinh|arccosh|arctanh|arcsech|arccsch|arccoth|arcsin|arccos|arctan|arcsec|arccsc|arccot|sinh|cosh|tanh|sech|csch|coth|ln|log|exp|sin|cos|tan|sec|csc|cot)(\^\d+)?$/);
				tex = tex.substring(0,rb) + ")" + (isfuncleft?')':'') + tex.substring(rb+7);
				tex = tex.substring(0,i) + (isfuncleft?'(':'') + "abs(" + tex.substring(i+6);
			} else {
				tex = tex.substring(0,i) + "|" + tex.substring(i+6);
			}
		}
		tex = tex.replace(/\\text{\s*or\s*}/g,' or ');
		tex = tex.replace(/\\text{all\s+real\s+numbers}/g,'all real numbers');
    tex = tex.replace(/\\text{DNE}/g,'DNE');
		tex = tex.replace(/\\varnothing/g,'DNE');
		tex = tex.replace(/\\Re/g,'all real numbers');
	} else {
		tex = tex.replace(/\\Re/g,' RR ');
    tex = tex.replace(/\\varnothing/g,' \\emptyset ');
    tex = tex.replace(/\\mathbb{([RCNZQ])}/g,' $1$1 ');
	}
  while ((i = tex.lastIndexOf('\\left\\lVert'))!=-1) { //found a left ||)
    rb = tex.indexOf('\\right\\rVert',i+1);
    if (rb!=-1) {  //have a right ||  - replace with norm( )
      // if sin||x||, conver to sin(norm(x))
      isfuncleft = false;
      if (!display) {
        isfuncleft = tex.substring(0,i).match(/(arcsinh|arccosh|arctanh|arcsech|arccsch|arccoth|arcsin|arccos|arctan|arcsec|arccsc|arccot|sinh|cosh|tanh|sech|csch|coth|ln|log|exp|sin|cos|tan|sec|csc|cot)(\^\d+)?$/);
      }
      tex = tex.substring(0,rb) + ")" + (isfuncleft?')':'') + tex.substring(rb+12);
      tex = tex.substring(0,i) + (isfuncleft?'(':'') + "norm(" + tex.substring(i+11);
    } else {
      tex = tex.substring(0,i) + "||" + tex.substring(i+11);
    }
  }
  tex = tex.replace(/\\begin{bmatrix}(.*?)\\end{bmatrix}/g, function(m, p) {
    return '[(' + p.replace(/\\\\/g,'),(').replace(/&/g,',') + ')]';
  });
  tex = tex.replace(/\\left(\\{|\[|\(|\\linvis|\.|\|)\\begin{matrix}(.*?)\\end{matrix}\\right(\\}|\]|\)|\\rinvis|\.|\|)/g, function(m, lb, p, rb) {
    lb = lb.replace(/(\.)/,'\\linvis');
    rb = rb.replace(/(\.)/,'\\rinvis');
    return '\\left' + lb + '(' + p.replace(/\\\\/g,'),(').replace(/&/g,',') + ')' + '\\right' + rb;
  });
	tex = tex.replace(/\\le(?=(\b|\d))/g,' <= ');
	tex = tex.replace(/\\ge(?=(\b|\d))/g,' >= ');
  tex = tex.replace(/\\ne(?=(\b|\d))/g,' != ');
  tex = tex.replace(/\+\-/g,' + - '); // ensure spacing so it doesn't interpret as +-
  tex = tex.replace(/\\pm/g,' +- ');
	tex = tex.replace(/\\approx/g,' ~~ ');
  tex = tex.replace(/\\leftarrow/g,' larr ');
  tex = tex.replace(/\\leftrightarrow/g,' leftrightarrow ');
	tex = tex.replace(/(\\arrow|\\rightarrow)/g,' rarr ');
    tex = tex.replace(/\\rightleftharpoons/g,' rightleftharpoons ');
    // move to intervalscorepart tex = tex.replace(/\\cup/g,'U');
    tex = tex.replace(/\\sim/g,' ~ ');
    tex = tex.replace(/\\vee/g,' vv ').replace(/\\wedge/g,' ^^ ');
    tex = tex.replace(/\\Rightarrow/g,' => ').replace(/\\Leftrightarrow/g,' <=> ');
    tex = tex.replace(/\\times/g,' xx ');
	tex = tex.replace(/\\left\\{/g,'lbrace').replace(/\\right\\}/g,'rbrace');
	tex = tex.replace(/\\left/g,'');
	tex = tex.replace(/\\right/g,'');
	tex = tex.replace(/\\langle/g,' << ');
	tex = tex.replace(/\\rangle/g,' >> ');
	tex = tex.replace(/\\cdot/g,'*');
	tex = tex.replace(/\\infty/g,' oo ').replace(/-\s+oo/g, '-oo');
	tex = tex.replace(/\\nthroot/g,'root');
  tex = tex.replace(/\\overline/g,'bar').replace(/\\widehat/g,'hat').replace(/\\widetilde/g,'tilde');
  tex = tex.replace(/\\mid/g,'|');
	tex = tex.replace(/\\/g,' ');
	tex = tex.replace(/sqrt\[(.*?)\]/g,'root($1)');
	tex = tex.replace(/(\d)frac/g,'$1 frac');
    tex = tex.replace(/degree/g,'degree '); // prevent degreesin from becoming degree in

	while ((i=tex.indexOf('frac{'))!=-1) { //found a fraction start
		nested = 1;
		curpos = i+5;
		while (nested>0 && curpos<tex.length-1) {
			curpos++;
			c = tex.charAt(curpos);
			if (c=='{') { nested++;}
			else if (c=='}') {nested--;}
		}
		if (nested==0) {
			tex = tex.substring(0,i)+"("+tex.substring(i+5,curpos)+")/"+tex.substring(curpos+1);
		} else {
			tex = tex.substring(0,i) + tex.substring(i+4);
		}
   }

  //separate un-braced subscripts using latex rules
  tex = tex.replace(/_(\w)(\w)/g, '_$1 $2');
  tex = tex.replace(/(\^|_){([+\-])}/g, '$1$2');  // restore previous behavior
  tex = tex.replace(/(\^|_)([+\-])([^\^])/g, '$1$2 $3');  
	tex = tex.replace(/\^(\w)(\w)/g, '^$1 $2');
	tex = tex.replace(/_{([\d\.]+)}(\w)/g,'_$1 $2');
  tex = tex.replace(/_{([\d\.]+)}([^\w])/g,'_$1$2');
	tex = tex.replace(/_{([\d\.]+)}$/g,'_$1');
  tex = tex.replace(/_{(\w+)}$/g,'_($1)');
	tex = tex.replace(/{/g,'(').replace(/}/g,')');
	tex = tex.replace(/lbrace/g,'{').replace(/rbrace/g,'}');
  tex = tex.replace(/linvis/g,'{:').replace(/rinvis/g,':}');
	tex = tex.replace(/\(([\d\.]+)\)\/\(([\d\.]+)\)/g,'$1/$2 ');  //change (2)/(3) to 2/3
	tex = tex.replace(/\/\(([\d\.]+)\)/g,'/$1 ');  //change /(3) to /3
	tex = tex.replace(/\(([\d\.]+)\)\//g,'$1/');  //change (3)/ to 3/
	tex = tex.replace(/\/\(([a-zA-Z])\)/g,'/$1 ');  //change /(x) to /x
	tex = tex.replace(/(^|[^a-zA-Z])\(([a-zA-Z])\)\//g,'$1$2/');  //change (x)/ to x/
  tex = tex.replace(/\^\((-?[\d\.]+)\)(\d)/g,'^$1 $2');
  tex = tex.replace(/\^\(-1\)/g,'^-1');
  tex = tex.replace(/\^\((-?[\d\.]+)\)/g,'^$1');
  tex = tex.replace(/\/\(([a-zA-Z])\^([\d\.]+)\)/g,'/$1^$2 ');  //change /(x^n) to /x^n
	tex = tex.replace(/\(([a-zA-Z])\^([\d\.]+)\)\//g,'$1^$2/');  //change (x^n)/ to x^n/
  tex = tex.replace(/text\(([^)]*)\)/g, '$1');
  tex = tex.replace(/\(\s*(\w)/g,'($1').replace(/(\w)\s*\)/g,'$1)');
  return tex.replace(/\s+/g,' ').replace(/^\s+|\s+$/g,'');
}
