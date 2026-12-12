//IMathAS (c) 2007 David Lippman
//Flag toggles and pic rotation for message list

function togglecolor(threadid,tagged) {
	var imgchg = document.getElementById("tag"+threadid);
	if (tagged==1) {
		$('#tr'+threadid).addClass("tagged")
		imgchg.src = staticroot+"/img/flagfilled.svg";
	} else {
		$('#tr'+threadid).removeClass("tagged")
		imgchg.src = staticroot+"/img/flagempty.svg";
	}
	$(imgchg).parent('button').attr("aria-checked", tagged==1);
}

function toggletagged(threadid) {
	var trchg = document.getElementById("tr"+threadid);
	if ($('#tr'+threadid).hasClass("tagged")) {
		submitTagged(threadid,0);
	} else {
		submitTagged(threadid,1);
	}
	return false;
}

function submitTagged(thread,tagged) { 
  url = AHAHsaveurl + '&threadid='+thread+'&tagged='+tagged;
  if (window.XMLHttpRequest) { 
    req = new XMLHttpRequest(); 
  } else if (window.ActiveXObject) { 
    req = new ActiveXObject("Microsoft.XMLHTTP"); 
  } 
  if (typeof req != 'undefined') { 
    req.onreadystatechange = function() {ahahDone(url, thread, tagged);}; 
    req.open("GET", url, true); 
    req.send(""); 
  } 
}  

function ahahDone(url, threadid, tagged) { 
  if (req.readyState == 4) { // only if req is "loaded" 
    if (req.status == 200) { // only if "OK" 
	    if (req.responseText=='OK') {
		    togglecolor(threadid, tagged);
	    } else {
		    alert(req.responseText);
		    alert("Oops, error toggling the tag");
	    }
    } else { 
	   alert(" Couldn't save changes:\n"+ req.status + "\n" +req.statusText); 
    } 
  } 
}


var picsize = 0;
function rotatepics() {
	picsize = (picsize+1)%3;
	picshow(picsize);
}
// size 0: hide pictures, 1: small pictures, 2: large pictures.
// Visibility is controlled by the showpics class on the table (see msglist.php css)
function picshow(size) {
	var tbl = document.getElementById("myTable");
	tbl.classList.toggle("showpics", size != 0);
	if (size == 0) {
		return;
	}
	var els = tbl.querySelectorAll("img.userpic");
	for (var i=0; i<els.length; i++) {
		var src = els[i].getAttribute("src");
		if (size == 2) {
			els[i].setAttribute("src", src.replace("userimg_sm", "userimg_"));
		} else {
			els[i].setAttribute("src", src.replace(/userimg_(?!sm)/, "userimg_sm"));
		}
	}
}
