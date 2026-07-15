// Wrapper-side counterpart to assess2/vue-src/src/sandboxRpc.js (and the
// vanilla-JS RPC used by course/gradeallq2.php). Runs in the trusted wrapper
// page that hosts a sandboxed (no allow-same-origin) assessment player
// iframe. The sandboxed frame holds no CSRF token and can't make a real
// request itself, so it postMessages a request here; this listens, checks
// the endpoint name against a fixed allowlist (never forwards an
// attacker-suppliable URL), performs the real request using this window's
// own CSRF token, and posts the JSON result back to the iframe that asked.
//
// Also handles 'imathas-sandbox-navigate' requests the same way: target is
// an allowlisted name mapped to a function that builds the real URL (using
// this wrapper's own already-known cid/aid/uid/exiturl wherever possible,
// not values the frame supplies), never a URL sent by the frame itself.
//
// And 'imathas-sandbox-cookie-read'/'-write' requests: document.cookie is
// unreachable from inside the sandboxed frame (throws without
// allow-same-origin), so specific, narrow, low-sensitivity cookies (e.g. a
// filter-preference cookie) can be proxied here too. cookieNamePattern is a
// RegExp checked against the requested cookie name before doing anything -
// this must stay narrow (never a blanket allow), since a permissive pattern
// would hand sandboxed content a path to read/write cookies it has no
// business touching, including the session cookie.
//
// Also handles 'imathas-sandbox-state' broadcasts from the frame: onStateMap
// maps a state key (e.g. 'floatingSave') to a callback the wrapper uses to
// update its own chrome - for things like a floating action button that has
// to actually live in the wrapper (outside the iframe) for position:fixed
// to pin to the real browser viewport. Call triggerSandboxAction() to send
// the frame an action request back (e.g. that button's click), which the
// frame handles via sandboxRpc.js's onSandboxTrigger().
//
// And 'imathas-sandbox-gbshow' requests: opens window.GB_show() here in the
// wrapper instead of in the frame, since GB_show's overlay is position:fixed
// and needs the real (unsandboxed) viewport to display correctly - the
// modal content itself is safe either way (sanitized on its own page), this
// is purely about the overlay rendering right. modalUrlPrefixes is an array
// of allowed URL prefixes checked before opening - never opens a URL the
// frame supplies without checking it against this allowlist first, same
// discipline as the endpoint/navigate allowlists above.
//
// endpointMap entries may be a bare URL string (dataType defaults to
// 'json') or { url, dataType } (e.g. dataType: 'text', for an endpoint like
// gradeallq2.php's own ?update=true that returns a plain string rather than
// JSON).
//
// Usage: initSandboxProxy(iframeElement,
//   { endpointName: 'real/url.php', otherEndpoint: { url: '...', dataType: 'text' }, ... },
//   { targetName: function(params) { return 'real/url.php?...'; }, ... },
//   /^gvaf\d+$/,
//   { floatingSave: function(data) { ... } },
//   [apibase + '../course/sendmsgmodal.php?', apibase + '../course/exception.php?'])

function initSandboxProxy(iframeEl, endpointMap, navigateMap, cookieNamePattern, onStateMap, modalUrlPrefixes) {
	navigateMap = navigateMap || {};
	onStateMap = onStateMap || {};
	modalUrlPrefixes = modalUrlPrefixes || [];
	window.addEventListener('message', function(event) {
		if (event.source !== iframeEl.contentWindow) {
			return; // only handle messages from our own sandboxed frame
		}
		var msg = event.data;
		if (msg && msg.type === 'imathas-sandbox-navigate' && msg.target) {
			var buildUrl = navigateMap[msg.target];
			if (buildUrl) {
				window.location = buildUrl(msg.params || {});
			}
			return;
		}
		if (msg && msg.type === 'imathas-sandbox-state' && msg.key) {
			var stateHandler = onStateMap[msg.key];
			if (stateHandler) {
				stateHandler(msg.data);
			}
			return;
		}
		if (msg && msg.type === 'imathas-sandbox-gbshow' && msg.url) {
			var urlOk = modalUrlPrefixes.some(function(prefix) {
				return msg.url.indexOf(prefix) === 0;
			});
			if (urlOk && typeof window.GB_show === 'function') {
				window.GB_show(msg.caption, msg.url, msg.width, msg.height, msg.overlay, msg.posstyle, msg.showbelow, msg.callback);
			}
			return;
		}
		if (msg && msg.type === 'imathas-sandbox-cookie-read' && msg.id) {
			var readValue = null;
			if (cookieNamePattern && cookieNamePattern.test(msg.name || '')) {
				readValue = readCookie(msg.name);
			}
			iframeEl.contentWindow.postMessage({
				type: 'imathas-sandbox-cookie-response',
				id: msg.id,
				value: readValue
			}, '*');
			return;
		}
		if (msg && msg.type === 'imathas-sandbox-cookie-write' && msg.name) {
			if (cookieNamePattern && cookieNamePattern.test(msg.name)) {
				setCookie(msg.name, msg.value, msg.expires || 0);
			}
			return;
		}
		if (!msg || msg.type !== 'imathas-sandbox-api-call' || !msg.id) {
			return;
		}
		var endpointCfg = endpointMap[msg.endpoint];
		if (!endpointCfg) {
			// unknown/unlisted endpoint - refuse rather than guess a URL
			iframeEl.contentWindow.postMessage({
				type: 'imathas-sandbox-api-response',
				id: msg.id,
				ok: false,
				textStatus: 'error',
				errorThrown: 'unknown endpoint'
			}, '*');
			return;
		}
		var baseUrl = (typeof endpointCfg === 'string') ? endpointCfg : endpointCfg.url;
		var dataType = (typeof endpointCfg === 'string') ? 'json' : (endpointCfg.dataType || 'json');
		// for endpoints whose real handler always responds with a redirect on
		// success (e.g. gradeallq2.php's full-form submit, as opposed to its
		// quicksave variant) - the wrapper just navigates itself there rather
		// than relaying a response body the frame doesn't need, since the
		// whole page (frame included) is about to reload anyway
		var navigateOnSuccess = (typeof endpointCfg === 'object') && endpointCfg.navigateOnSuccess;
		var data = msg.data;
		if (msg.isFormData) {
			var fd = new FormData();
			(data || []).forEach(function(pair) { fd.append(pair[0], pair[1]); });
			data = fd;
		}
		// jQuery's jqXHR wrapper doesn't expose the native XHR's
		// responseURL property, so it has to be read off the real
		// XMLHttpRequest via the xhr option instead of the .done() callback's
		// jqXHR argument (which would always be undefined for this).
		var nativeXhr = null;
		jQuery.ajax({
			url: baseUrl + (msg.qs || ''),
			type: msg.method || 'GET',
			dataType: dataType,
			data: data,
			processData: !msg.isFormData,
			contentType: msg.isFormData ? false : undefined,
			xhr: function() {
				nativeXhr = jQuery.ajaxSettings.xhr();
				return nativeXhr;
			}
		}).done(function(response, textStatus, xhr) {
			var responseURL = nativeXhr ? nativeXhr.responseURL : undefined;
			if (navigateOnSuccess) {
				window.location = responseURL || baseUrl;
				return;
			}
			// iframe has an opaque origin, so there's no real origin to
			// target - '*' is correct/required here. Safe because we've
			// already confirmed event.source === iframeEl.contentWindow,
			// i.e. we're replying to our own frame, not broadcasting.
			iframeEl.contentWindow.postMessage({
				type: 'imathas-sandbox-api-response',
				id: msg.id,
				ok: true,
				data: response,
				// final URL after following any redirect - same-origin
				// requests only, so this is readable
				responseURL: responseURL
			}, '*');
		}).fail(function(xhr, textStatus, errorThrown) {
			iframeEl.contentWindow.postMessage({
				type: 'imathas-sandbox-api-response',
				id: msg.id,
				ok: false,
				data: (dataType === 'json' ? xhr.responseJSON : xhr.responseText) || null,
				httpStatus: xhr.status,
				textStatus: textStatus,
				errorThrown: errorThrown
			}, '*');
		});
	});
}

// Ask the sandboxed frame to run an action it's registered via
// onSandboxTrigger() (sandboxRpc.js) - e.g. the wrapper's own floating Save
// button's click, which needs to run the frame's Vue submitChanges() since
// the wrapper has no direct access to it.
function triggerSandboxAction(iframeEl, action, params) {
	iframeEl.contentWindow.postMessage({
		type: 'imathas-sandbox-trigger',
		action: action,
		params: params || {}
	}, '*');
}
