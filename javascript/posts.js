var haschanges = false;
$(function() {
	$(".scorebox").on('keypress', function() {haschanges = true;});
});
function checkchgstatus(type,id) {
	//type: 0 reply, 1 modify
	if (haschanges) {
		if (type==0) {
			action = 'reply';
		} else if (type==1) {
			action = 'modify';
		}
		if (confirm("You have unsaved changes. Click OK to save changes before continuing, or Cancel to discard changes")) {
			$("form").append('<input type="hidden" name="actionrequest" value="'+action+':'+id+'"/>').submit();
			return false;
		} else {
			return true;
		}
	}
}
var contextSavedState = null;

function clearContextState() {
	if (contextSavedState !== null || $(".ctxbtn[aria-pressed='true']").length > 0) {
		$(".curactive").removeClass("curactive");
	}
	contextSavedState = null;
	$(".ctxbtn[aria-pressed='true']").attr("aria-pressed", "false");
}

function setGroupExpanded(postwrap, expanded) {
	var $pw = $(postwrap);
	var forumgrp = $pw.nextAll(".forumgrp").first();
	if (forumgrp.length === 0) {
		return;
	}
	var expcol = $pw.children(".block").find(".expcol")[0];
	if (expanded) {
		forumgrp.removeClass("hidden");
		if (expcol) {
			expcol.src = staticroot + '/img/collapse.svg';
			expcol.parentNode.setAttribute("aria-expanded", "true");
		}
	} else {
		forumgrp.addClass("hidden");
		if (expcol) {
			expcol.src = staticroot + '/img/expand.svg';
			expcol.parentNode.setAttribute("aria-expanded", "false");
		}
	}
}

function setPostShown(postwrap, shown) {
	var $pw = $(postwrap);
	var blockitems = $pw.children(".blockitems").first();
	var shbtn = $pw.children(".block").find(".shbtn")[0];
	if (blockitems.length === 0 || !shbtn) {
		return;
	}
	if (shown) {
		blockitems.removeClass("hidden");
		shbtn.textContent = _('Hide');
		shbtn.setAttribute("aria-expanded", "true");
	} else {
		blockitems.addClass("hidden");
		shbtn.textContent = _('Show');
		shbtn.setAttribute("aria-expanded", "false");
	}
}

function toggleshow(butn) {
	clearContextState();
	var $pw = $(butn).closest(".postwrap");
	var forumgrp = $pw.nextAll(".forumgrp").first();
	setGroupExpanded($pw, forumgrp.hasClass("hidden"));
}
function toggleitem(butn) {
	clearContextState();
	var $pw = $(butn).closest(".postwrap");
	var blockitems = $pw.children(".blockitems").first();
	setPostShown($pw, blockitems.hasClass("hidden"));
}
function expandall() {
	clearContextState();
	$(".expcol").each(function() {
		setGroupExpanded($(this).closest(".postwrap"), true);
	});
}
function collapseall() {
	clearContextState();
	$(".expcol").each(function() {
		setGroupExpanded($(this).closest(".postwrap"), false);
	});
}
function showall() {
	clearContextState();
	$(".shbtn").each(function() {
		setPostShown($(this).closest(".postwrap"), true);
	});
}
function hideall() {
	clearContextState();
	$(".shbtn").each(function() {
		setPostShown($(this).closest(".postwrap"), false);
	});
}

function getStickyOffset() {
	var sticky = document.querySelector(".stickyonscroll");
	return sticky ? sticky.getBoundingClientRect().height + 8 : 8;
}

function scrollToPost(target, smooth) {
	var offset = getStickyOffset();
	var targetTop = window.pageYOffset + target.getBoundingClientRect().top - offset;
	window.scrollTo({
		top: Math.max(0, targetTop),
		behavior: smooth ? "smooth" : "auto"
	});
}

function highlightPost(target) {
	$(".curactive").removeClass("curactive");
	$(target).addClass("curactive");
	if (typeof target.focus === "function") {
		try {
			target.focus({ preventScroll: true });
		} catch (e) {
			target.focus();
		}
	}
}

function jumptopost(postid, skipPushState) {
	var target = document.getElementById("post" + postid);
	if (!target) {
		return true;
	}
	$(target).parents(".forumgrp.hidden").each(function() {
		setGroupExpanded($(this).prevAll(".postwrap").first(), true);
	});
	setPostShown(target, true);

	if (!skipPushState && window.history && window.history.pushState) {
		var newHash = "#post" + postid;
		if (window.location.hash !== newHash) {
			var curState = window.history.state ? Object.assign({}, window.history.state) : {};
			curState.scrollY = window.pageYOffset;
			window.history.replaceState(curState, "");
			window.history.pushState({ postid: postid }, "", newHash);
		}
	}

	scrollToPost(target, true);
	highlightPost(target);
	return false;
}

function saveThreadState() {
	var state = [];
	$(".postwrap").each(function() {
		var $pw = $(this);
		var grp = $pw.nextAll(".forumgrp").first();
		var pb = $pw.children(".blockitems").first();
		state.push({
			el: this,
			grpExpanded: grp.length ? !grp.hasClass("hidden") : null,
			postShown: pb.length ? !pb.hasClass("hidden") : null
		});
	});
	return state;
}

function focuschain(butn, postid) {
	var target = document.getElementById("post" + postid);
	if (!target) {
		return;
	}
	var isActive = butn.getAttribute("aria-pressed") === "true";
	var oldTop = target.getBoundingClientRect().top;

	if (isActive) {
		if (contextSavedState !== null) {
			for (var i = 0; i < contextSavedState.length; i++) {
				var entry = contextSavedState[i];
				if (entry.grpExpanded !== null) {
					setGroupExpanded(entry.el, entry.grpExpanded);
				}
				if (entry.postShown !== null) {
					setPostShown(entry.el, entry.postShown);
				}
			}
		} else {
			expandall();
			showall();
		}
		clearContextState();
	} else {
		if (contextSavedState === null) {
			contextSavedState = saveThreadState();
		}
		$(".ctxbtn[aria-pressed='true']").attr("aria-pressed", "false");
		butn.setAttribute("aria-pressed", "true");

		var ancestorGrps = $(target).parents(".forumgrp");
		var targetGrp = $(target).nextAll(".forumgrp").first();
		var keepGrps = ancestorGrps.add(targetGrp).add(targetGrp.find(".forumgrp"));
		var keepPosts = $(target).add(ancestorGrps.prev(".postwrap")).add(targetGrp.find(".postwrap"));

		keepGrps.each(function() {
			setGroupExpanded($(this).prev(".postwrap"), true);
		});
		$(".forumgrp").not(keepGrps).each(function() {
			setGroupExpanded($(this).prev(".postwrap"), false);
		});
		keepPosts.each(function() {
			setPostShown(this, true);
		});
		$(".postwrap").not(keepPosts).each(function() {
			setPostShown(this, false);
		});

		$(".curactive").removeClass("curactive");
		$(target).addClass("curactive");
	}

	var desiredTop = Math.max(getStickyOffset(), oldTop);
	var newTop = target.getBoundingClientRect().top;
	window.scrollBy(0, newTop - desiredTop);
}

function savelike(el) {
	var img = $(el).children("img")[0];
	var like = (img.src.match(/gray/))?1:0;
	var postid = el.id.substring(8);
	$(el).after('<img style="vertical-align: middle" src="'+staticroot+'/img/updating.gif" id="updating" alt="Updating"/>');
	$.ajax({
		url: "recordlikes.php",
		data: {cid: cid, postid: postid, like: like},
		dataType: "json"
	}).done(function(msg) {
		if (msg.aff==1) {
			img.title = msg.msg;
			$('#likecnt'+postid).text(msg.cnt>0?msg.cnt:'');
			img.className = "likeicon"+msg.classn;
			if (like==0) {
				img.src = img.src.replace("liked","likedgray");
			} else {
				img.src = img.src.replace("likedgray","liked");
			}
			$(el).attr("aria-checked", like==1);
		}
		$('#updating').remove();
	});
}
function toggletagged(id) {
	var cursrc = $("#tag"+id).attr("src");
	var settag = cursrc.match(/filled/)?0:1;
	$.ajax({url: "savetagged.php?cid="+cid+"&threadid="+id+"&tagged="+settag})
	   .done(function(msg) { if (msg=="OK") {
	   	if (settag==0) { $("#tag"+id).attr("src",cursrc.replace(/filled/,"empty"));}
	   	else {$("#tag"+id).attr("src",cursrc.replace(/empty/,"filled"));}
	   }});
}

var newposts = [];
var lastnew = -1;
$(function() {
	newposts = $(".newglow");
	if (newposts.length > 0) {
		$("#nextnew").show();
	}
	var m = window.location.hash.match(/^#post(\d+)$/);
	if (m) {
		setTimeout(function() {
			jumptopost(m[1], true);
		}, 0);
	}
	window.addEventListener("popstate", function(e) {
		if (e.state && e.state.postid) {
			jumptopost(e.state.postid, true);
		} else {
			var hm = window.location.hash.match(/^#post(\d+)$/);
			if (hm) {
				jumptopost(hm[1], true);
			} else if (e.state && typeof e.state.scrollY === "number") {
				window.scrollTo({ top: e.state.scrollY, behavior: "smooth" });
			}
		}
	});
});
function shownextnew() {
	$(".curactive").removeClass("curactive");
	var nextnew = (lastnew + 1)%newposts.length;
	$(newposts[nextnew]).focus().addClass("curactive");
	lastnew = nextnew;
}