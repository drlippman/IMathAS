// IMathAS: dispatcher for the hidden RPC conduit iframe used by
// assess2/index.php when running sandboxed, and by the legacy pages' editor
// uploads (assess2/index_conduit.php and assessment/sandboxconduit.php load
// this script). This page is the *only* thing on either side of the bridge that
// holds a real CSRF token ($init_csrfp_scope set in the conduit files, vs
// $init_skip_csrfp in the Vue-app pages) - it never renders any
// question-derived content, so it's safe for it to be the one making real
// requests. The Vue app (running top-level on the sandbox domain, so it
// can't safely be handed a real token itself - see
// assess2/vue-src/src/sandboxRpc.js) proxies its API calls here over
// postMessage instead.
//
// event.origin is checked against sandboxDomainOrigin (set inline by the
// conduit page itself, from $CFG['sandbox-domain']) - the *only* thing
// allowed to drive this conduit is a page actually running on the
// configured sandbox domain, never a wildcard, since this iframe's origin
// isn't opaque and it can be embedded by anyone who knows its URL - without
// this check, any page could embed it and ride the current user's session
// through the hidden iframe to make real requests.
//
// conduitScope (2nd arg) is the {cid, aid} (plus qid for gradeallq2) this
// conduit was authorized for: the conduit page verified the signature in
// its own URL (see includes/sandboxconduitscope.php, which also explains
// where signatures are minted) and passes the verified values down. Every
// call's qs is checked against it below: any key it pins must match, or the
// call is refused, so a malicious question can't ride this conduit's real
// CSRF token into another course/assessment the current user happens to
// have access to.
//
// endpointMap entries may be a bare URL string (dataType defaults to
// 'json') or { url, dataType, navigateOnSuccess } (e.g. dataType: 'text', or
// a url outside the usual apibase, like tinymce8/upload_handler.php).
// navigateOnSuccess is for an endpoint whose real handler wants to send the
// caller to a different page on success (e.g. gradeallq2_update.php's
// full-form submit, as opposed to its quicksave variant) - the real endpoint
// must respond with that target URL as plain response *data*, not an HTTP
// redirect: an actual redirect would have to be auto-followed by this same-
// origin ajax call, and its target (gradeallq2.php) is often itself
// self-redirect-to-sandbox-domain territory, i.e. cross-origin from here -
// which CORS blocks for a script-followed redirect (unlike a real top-level
// navigation, which isn't subject to CORS at all). So instead of the normal
// response message, this posts an 'imathas-sandbox-navigate-to' message
// with that URL so the (real, visible) parent page navigates itself there
// as a genuine top-level navigation; this hidden iframe navigating itself
// would do nothing visible anyway.
function initSandboxApiConduit(endpointMap, conduitScope) {
	conduitScope = conduitScope || {};
	function refuse(id, errorThrown) {
		window.parent.postMessage({
			type: 'imathas-sandbox-api-response',
			id: id,
			ok: false,
			textStatus: 'error',
			errorThrown: errorThrown
		}, sandboxDomainOrigin);
	}
	// Parses a leading-'?' query string into an ordered list of [key, value]
	// pairs. Returns null if qs isn't a plain query string: the caller is
	// untrusted, and qs is never concatenated onto the endpoint URL as-is
	// (see buildQs), so anything that isn't a query string is refused
	// outright rather than "cleaned up".
	function parseQs(qs) {
		if (qs === undefined || qs === null || qs === '') {
			return [];
		}
		if (typeof qs !== 'string' || qs.charAt(0) !== '?' || qs.indexOf('#') !== -1) {
			return null;
		}
		var pairs = [];
		try {
			qs.slice(1).split('&').forEach(function(pair) {
				if (!pair) { return; }
				var eq = pair.indexOf('=');
				var key = decodeURIComponent((eq === -1 ? pair : pair.slice(0, eq)).replace(/\+/g, ' '));
				var val = decodeURIComponent((eq === -1 ? '' : pair.slice(eq + 1)).replace(/\+/g, ' '));
				pairs.push([key, val]);
			});
		} catch (e) {
			return null; // malformed percent-encoding
		}
		return pairs;
	}
	// Rebuilds a query string from parsed pairs with every key and value
	// re-encoded, so nothing in it can change the URL's path (no raw '/',
	// '..', '?', '#' survive) - the request always goes to exactly the
	// allowlisted endpoint URL.
	function buildQs(pairs) {
		if (!pairs.length) { return ''; }
		return '?' + pairs.map(function(p) {
			return encodeURIComponent(p[0]) + '=' + encodeURIComponent(p[1]);
		}).join('&');
	}
	// The name PHP will register a param under: PHP drops leading spaces and
	// treats 'aid[]' / 'aid[x]' as the 'aid' param, so compare scope keys by
	// this base name (and refuse any scope key not given in plain form).
	function baseParamName(key) {
		key = key.replace(/^ +/, '');
		var br = key.indexOf('[');
		return br === -1 ? key : key.slice(0, br);
	}
	// csrfProtector reads the token from the POST body before the header,
	// so a caller-supplied token field would override this conduit's own
	// token - letting a token stolen elsewhere be replayed through here.
	var CSRFP_FIELD = 'csrfp-token';
	function dataHasCsrfpField(data, isFormData) {
		if (data === undefined || data === null) {
			return false;
		}
		if (isFormData) {
			return !Array.isArray(data) || data.some(function(pair) {
				return !Array.isArray(pair) || baseParamName(String(pair[0])) === CSRFP_FIELD;
			});
		}
		if (typeof data === 'string') {
			var pairs = parseQs('?' + data);
			return pairs === null || pairs.some(function(p) {
				return baseParamName(p[0]) === CSRFP_FIELD;
			});
		}
		if (typeof data === 'object') {
			return Object.keys(data).some(function(k) {
				return baseParamName(k) === CSRFP_FIELD;
			});
		}
		return false;
	}
	window.addEventListener('message', function(event) {
		if (event.source !== window.parent || typeof sandboxDomainOrigin === 'undefined' ||
			!sandboxDomainOrigin || event.origin !== sandboxDomainOrigin
		) {
			return;
		}
		var msg = event.data;
		if (!msg || msg.type !== 'imathas-sandbox-api-call' || !msg.id) {
			return;
		}
		// A malicious question runs in the same JS realm as this page's own
		// chrome, so it can call sandboxAjax() (or postMessage this conduit
		// directly) with any cid/aid/uid it likes. Refuse anything that names
		// one outside what this conduit was actually authorized for, rather
		// than trusting the caller's qs.
		var qsPairs = parseQs(msg.qs);
		if (qsPairs === null) {
			refuse(msg.id, 'invalid query string');
			return;
		}
		// Every key conduitScope pins (cid, aid, and qid for gradeallq2) must
		// match exactly; keys it doesn't pin (e.g. uid for assess2) pass
		// through to the endpoint's own server-side checks.
		for (var i = 0; i < qsPairs.length; i++) {
			var key = baseParamName(qsPairs[i][0]);
			if (key === CSRFP_FIELD) {
				refuse(msg.id, 'invalid query string');
				return;
			}
			if (Object.prototype.hasOwnProperty.call(conduitScope, key) &&
				(qsPairs[i][0] !== key || qsPairs[i][1] !== conduitScope[key])
			) {
				refuse(msg.id, 'scope mismatch');
				return;
			}
		}
		var method = String(msg.method || 'GET').toUpperCase();
		if (method !== 'GET' && method !== 'POST') {
			refuse(msg.id, 'invalid method');
			return;
		}
		if (dataHasCsrfpField(msg.data, msg.isFormData)) {
			refuse(msg.id, 'invalid data');
			return;
		}
		var endpointCfg = (typeof msg.endpoint === 'string' &&
			Object.prototype.hasOwnProperty.call(endpointMap, msg.endpoint)) ? endpointMap[msg.endpoint] : null;
		if (!endpointCfg) {
			// unknown/unlisted endpoint - refuse rather than guess a URL
			refuse(msg.id, 'unknown endpoint');
			return;
		}
		var baseUrl = (typeof endpointCfg === 'string') ? endpointCfg : endpointCfg.url;
		var dataType = (typeof endpointCfg === 'string') ? 'json' : (endpointCfg.dataType || 'json');
		var data = msg.data;
		if (msg.isFormData) {
			var fd = new FormData();
			(data || []).forEach(function(pair) { fd.append(pair[0], pair[1]); });
			data = fd;
		}
		var navigateOnSuccess = (typeof endpointCfg === 'object') && endpointCfg.navigateOnSuccess;
		jQuery.ajax({
			url: baseUrl + buildQs(qsPairs),
			type: method,
			dataType: dataType,
			data: data,
			processData: !msg.isFormData,
			contentType: msg.isFormData ? false : undefined
		}).done(function(response) {
			if (navigateOnSuccess) {
				window.parent.postMessage({
					type: 'imathas-sandbox-navigate-to',
					url: response
				}, sandboxDomainOrigin);
				return;
			}
			window.parent.postMessage({
				type: 'imathas-sandbox-api-response',
				id: msg.id,
				ok: true,
				data: response
			}, sandboxDomainOrigin);
		}).fail(function(xhr, textStatus, errorThrown) {
			window.parent.postMessage({
				type: 'imathas-sandbox-api-response',
				id: msg.id,
				ok: false,
				data: (dataType === 'json' ? xhr.responseJSON : xhr.responseText) || null,
				httpStatus: xhr.status,
				textStatus: textStatus,
				errorThrown: errorThrown
			}, sandboxDomainOrigin);
		});
	});
	// Tell the parent this conduit is ready to receive calls. A postMessage
	// sent before this listener above was registered would just be dropped,
	// so the parent (sandboxRpc.js) queues calls until it sees this.
	if (window.parent !== window && typeof sandboxDomainOrigin !== 'undefined' && sandboxDomainOrigin) {
		window.parent.postMessage({ type: 'imathas-sandbox-conduit-ready' }, sandboxDomainOrigin);
	}
}
