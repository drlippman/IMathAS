// RPC shim used by assess2/index.php when running sandboxed. That page is
// served directly from $CFG['sandbox-domain'] as a normal, real-origin
// top-level page. It is never issued a real CSRF token ($init_skip_csrfp in
// index.php, since it renders untrusted, instructor-authored question
// content), so it can't make a real request itself. A hidden iframe
// (#apiconduit) pointing at a small conduit page on the *main* site
// (assess2/index_conduit.php) holds the real token and is the only thing
// that makes real network calls - sandboxAjax() proxies to it over
// postMessage (javascript/sandboxapiconduit.js is the other end).
// assess2/gbviewassess.php runs on the main domain (questions render in a
// sandboxed frame instead), so it always takes the direct path below.
//
// The same compiled bundle also still runs unsandboxed (no sandbox domain 
// configured), signaled by window.imathasSandboxed
// being unset - in that case sandboxAjax() falls back to exactly what the
// direct $.ajax() call did before, so there is one code path for both modes
// rather than a second bundle to maintain.
//
// sandboxAjax() mirrors the small subset of the $.ajax(...) options/return
// shape actually used by the store files (qs, data, type; a jQuery Deferred
// promise supporting .done/.fail/.always) so call sites only need to swap
// the endpoint URL for an allowlisted endpoint name, not restructure their
// .done()/.fail() handlers.

const pending = {};
let callCounter = 0;
let conduitEl = null;
let conduitOrigin = null;
let conduitReady = false;
const outbox = [];

// conduitEl.src is already the full URL the PHP page rendered (it has to be,
// to load the iframe at all) - its origin is derived from that rather than
// threading a second, separately-computed var through from PHP.
export function initSandboxRpc () {
  conduitEl = document.getElementById('apiconduit');
  if (!conduitEl) {
    return;
  }
  conduitOrigin = new URL(conduitEl.src, window.location.href).origin;
  window.addEventListener('message', (event) => {
    if (event.source !== conduitEl.contentWindow || event.origin !== conduitOrigin) {
      return;
    }
    const msg = event.data;
    if (!msg) {
      return;
    }
    if (msg.type === 'imathas-sandbox-conduit-ready') {
      // flush anything queued before the conduit's own listener existed to
      // receive it - a postMessage sent earlier would just have been dropped
      conduitReady = true;
      outbox.forEach((queuedMsg) => conduitEl.contentWindow.postMessage(queuedMsg, conduitOrigin));
      outbox.length = 0;
      return;
    }
    if (msg.type !== 'imathas-sandbox-api-response' || !msg.id || !pending[msg.id]) {
      return;
    }
    const deferred = pending[msg.id];
    delete pending[msg.id];
    if (msg.ok) {
      deferred.resolve(msg.data, 'success');
    } else {
      deferred.reject(
        { responseJSON: msg.data, status: msg.httpStatus || 0 },
        msg.textStatus || 'error',
        msg.errorThrown || ''
      );
    }
  });
}

function sendToConduit (msg) {
  if (conduitReady) {
    conduitEl.contentWindow.postMessage(msg, conduitOrigin);
  } else {
    outbox.push(msg);
  }
}

// endpoint: allowlisted endpoint name - the conduit maps this to a real URL,
// this page never supplies or influences a URL directly.
// options.qs: query string suffix (same one the direct $.ajax calls used to
// append to the URL - the real endpoint still independently validates
// cid/aid/uid/etc server-side against the session, same as today).
// options.data: plain object or a FormData instance.
// options.url: only used on the unsandboxed fallback path, for the rare
// endpoint (e.g. tinymce8/upload_handler.php) that doesn't live at
// APIbase + endpoint + '.php' - never sent over postMessage, since on the
// sandboxed path the conduit's own endpointMap is what decides the real URL.
export function sandboxAjax (endpoint, options) {
  options = options || {};
  const isFormData = typeof FormData !== 'undefined' && options.data instanceof FormData;

  if (endpoint == 'loadassess' && !options.qs.match(/reset/) && window.initassessdata) {
    return window.jQuery.Deferred().resolve(window.initassessdata).promise();
  }

  if (!window.imathasSandboxed) {
    // unsandboxed fallback: same request the direct $.ajax call used to make
    return window.jQuery.ajax({
      url: (options.url || (window.APIbase + endpoint + '.php')) + (options.qs || ''),
      type: options.type || 'GET',
      dataType: options.dataType || 'json',
      data: options.data,
      processData: !isFormData,
      contentType: isFormData ? false : undefined,
      xhrFields: { withCredentials: true },
      crossDomain: true
    });
  }

  const deferred = window.jQuery.Deferred();
  const id = 'rpc' + (++callCounter) + '-' + Date.now() + '-' + Math.random().toString(36).slice(2);
  let payload = options.data;
  if (isFormData) {
    payload = Array.from(options.data.entries());
  }
  pending[id] = deferred;
  sendToConduit({
    type: 'imathas-sandbox-api-call',
    id,
    endpoint,
    qs: options.qs || '',
    method: options.type || 'GET',
    data: payload,
    isFormData
  });
  return deferred.promise();
}

// Link to the player (index.php) for this same assessment. When sandboxed,
// it stays on the sandbox domain and carries the scope signature the page
// was launched with (window.sandboxSelfQs, set by the PHP page - see
// includes/sandboxconduitscope.php), since a link through the main domain
// would need a fresh launch. Otherwise relUrl is resolved against APIbase if
// given, else left relative, as before.
export function assess2PageUrl (relUrl, APIbase) {
  if (window.sandboxSelfQs) {
    return relUrl + window.sandboxSelfQs;
  }
  return (APIbase || '') + relUrl;
}

// Link to gbviewassess.php. It only runs on the main domain (its questions
// render in a sandboxed frame), so from the sandboxed player this goes
// straight there via APIbase (always the main domain's assess2/) rather
// than through the sandbox domain's redirect.
export function gbviewassessUrl (relUrl) {
  return (window.APIbase || '') + relUrl;
}
