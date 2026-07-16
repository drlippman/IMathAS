// IMathAS: dispatcher for the hidden RPC conduit iframe used by
// assess2/index.php and assess2/gbviewassess.php when running sandboxed
// (assess2/index_conduit.php and assess2/gbviewassess_conduit.php load this
// script). This page is the *only* thing on either side of the bridge that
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
// endpointMap entries may be a bare URL string (dataType defaults to
// 'json') or { url, dataType } (e.g. dataType: 'text', or a url outside the
// usual apibase, like tinymce8/upload_handler.php).
function initSandboxApiConduit(endpointMap) {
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
		var endpointCfg = endpointMap[msg.endpoint];
		if (!endpointCfg) {
			// unknown/unlisted endpoint - refuse rather than guess a URL
			window.parent.postMessage({
				type: 'imathas-sandbox-api-response',
				id: msg.id,
				ok: false,
				textStatus: 'error',
				errorThrown: 'unknown endpoint'
			}, sandboxDomainOrigin);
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
		jQuery.ajax({
			url: baseUrl + (msg.qs || ''),
			type: msg.method || 'GET',
			dataType: dataType,
			data: data,
			processData: !msg.isFormData,
			contentType: msg.isFormData ? false : undefined
		}).done(function(response) {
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
