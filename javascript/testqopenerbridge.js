// IMathAS: popup-side bridge for testquestion.php/testquestion2.php, letting
// them keep driving their window.opener's getnextprev/setlib/setlibnames/
// sethighlightrow functions and a few DOM fields (checkbox state,
// #fixedseedwrap/#fixedseeds) even after being self-redirected to
// $CFG['sandbox-domain'] (see sandboxdomainredirect.php), where
// window.opener is no longer same-origin. Same-origin case (no sandbox
// domain configured, or the opener happens to be on it too) keeps calling
// window.opener directly with no behavior change; only the cross-origin
// case routes through postMessage. Requires a page-global `mainDomainOrigin`
// var (the opener's origin) to be set before this file runs. Pairs with the
// generic dispatcher registered in general.js.
var tqOpenerBridgeSameOrigin = null; // null = not yet determined
var tqOpenerBridgePending = {};
var tqOpenerBridgeCallCounter = 0;

function tqOpenerIsSameOrigin() {
	if (tqOpenerBridgeSameOrigin !== null) { return tqOpenerBridgeSameOrigin; }
	if (!window.opener) {
		tqOpenerBridgeSameOrigin = false;
		return false;
	}
	try {
		void window.opener.document; // throws for a cross-origin opener
		tqOpenerBridgeSameOrigin = true;
	} catch (e) {
		tqOpenerBridgeSameOrigin = false;
	}
	return tqOpenerBridgeSameOrigin;
}

window.addEventListener('message', function(event) {
	if (typeof mainDomainOrigin === 'undefined' || !mainDomainOrigin || event.origin !== mainDomainOrigin) {
		return;
	}
	var msg = event.data;
	if (!msg || msg.type !== 'imathas-testq-response' || !msg.id || !tqOpenerBridgePending[msg.id]) {
		return;
	}
	var callback = tqOpenerBridgePending[msg.id];
	delete tqOpenerBridgePending[msg.id];
	callback(msg.result);
});

// Call an opener function or DOM accessor by name. Always takes a callback
// (even though the same-origin path invokes it synchronously, same as the
// direct calls this replaces) so call sites work uniformly either way.
function tqCallOpener(method, args, callback) {
	if (!window.opener || window.opener.closed) {
		if (callback) { callback(undefined); }
		return;
	}
	if (tqOpenerIsSameOrigin()) {
		var result;
		switch (method) {
			case 'getnextprev':
			case 'setlib':
			case 'setlibnames':
			case 'sethighlightrow':
				if (typeof window.opener[method] === 'function') {
					result = window.opener[method].apply(window.opener, args || []);
				}
				break;
			case 'getCheckboxState':
				var cbox = window.opener.document.getElementById(args[0]);
				result = cbox ? cbox.checked : null;
				break;
			case 'setCheckboxState':
				var cboxw = window.opener.document.getElementById(args[0]);
				if (cboxw) { cboxw.checked = args[1]; }
				break;
			case 'triggerCheckboxChange':
				var cbox2 = window.opener.document.getElementById(args[0]);
				if (cbox2) { window.opener.jQuery(cbox2).trigger('change'); }
				break;
			case 'getFixedSeedInfo':
				var wrap = window.opener.document.getElementById('fixedseedwrap');
				var inp = window.opener.document.getElementById('fixedseeds');
				result = { display: wrap ? wrap.style.display : null, value: inp ? inp.value : null };
				break;
			case 'setFixedSeeds':
				var inp2 = window.opener.document.getElementById('fixedseeds');
				if (inp2) { inp2.value = args[0]; }
				break;
		}
		if (callback) { callback(result); }
		return;
	}
	if (typeof mainDomainOrigin === 'undefined' || !mainDomainOrigin) {
		// cross-origin but no known trusted target origin - nothing safe to do
		if (callback) { callback(undefined); }
		return;
	}
	var id = null;
	if (callback) {
		id = 'tq' + (++tqOpenerBridgeCallCounter) + '-' + Date.now();
		tqOpenerBridgePending[id] = callback;
	}
	window.opener.postMessage({ type: 'imathas-testq-call', id: id, method: method, args: args || [] }, mainDomainOrigin);
}
