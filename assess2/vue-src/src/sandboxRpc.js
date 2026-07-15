// RPC shim used by content running inside the sandboxed assessment player
// iframe (see the sandboxing plan). The sandboxed frame is given no CSRF
// token and must never make a real network request itself - sandboxing
// alone doesn't stop a credentialed fetch() from this frame, only
// withholding the token does. So every call that used to be a direct
// window.$.ajax() is instead postMessage'd to the trusted wrapper window,
// which holds the token, performs the real request against a fixed
// endpoint allowlist, and posts the result back here.
//
// The same compiled bundle also still runs unsandboxed (feature flag off,
// or old pages not yet migrated), signaled by window.imathasSandboxed being
// unset - in that case these functions fall back to exactly what the direct
// $.ajax()/window.location calls did before, so there is one code path for
// both modes rather than a second bundle to maintain.
//
// sandboxAjax() mirrors the small subset of the $.ajax(...) options/return
// shape actually used by the store files (qs, data, type; a jQuery Deferred
// promise supporting .done/.fail/.always) so call sites only need to swap
// the endpoint URL for an allowlisted endpoint name, not restructure their
// .done()/.fail() handlers.

const pending = {};
const pendingCookieReads = {};
const triggerHandlers = {};
let callCounter = 0;
let cookieCallCounter = 0;
let trustedOrigin = null;

export function initSandboxRpc (origin) {
  trustedOrigin = origin;
  window.addEventListener('message', (event) => {
    if (event.source !== window.parent || event.origin !== trustedOrigin) {
      return;
    }
    const msg = event.data;
    if (!msg) {
      return;
    }
    if (msg.type === 'imathas-sandbox-cookie-response' && msg.id && pendingCookieReads[msg.id]) {
      const resolve = pendingCookieReads[msg.id];
      delete pendingCookieReads[msg.id];
      resolve(msg.value);
      return;
    }
    if (msg.type === 'imathas-sandbox-trigger' && msg.action && triggerHandlers[msg.action]) {
      triggerHandlers[msg.action](msg.params || {});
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

// Broadcast a piece of UI state to the wrapper (fire-and-forget, no-op when
// unsandboxed). For wrapper-rendered chrome that mirrors this frame's state
// - e.g. a floating action button that has to actually live in the wrapper
// for position:fixed to pin to the real browser viewport rather than the
// iframe's own box.
export function sandboxBroadcastState (key, data) {
  if (!window.imathasSandboxed) {
    return;
  }
  window.parent.postMessage({
    type: 'imathas-sandbox-state',
    key,
    data
  }, trustedOrigin);
}

// Register a handler for an action the wrapper's own chrome triggers (e.g.
// that floating button's click), since the wrapper can't call this frame's
// Vue methods directly - only unsandboxed, a no-op registration target.
export function onSandboxTrigger (action, handler) {
  triggerHandlers[action] = handler;
}

// Read/write a specific, wrapper-allowlisted cookie (currently just the
// 'gvaf<aid>' filter-preference cookie). Not a general cookie bridge - the
// wrapper only honors cookie names matching its own allowlist pattern, since
// blindly proxying arbitrary cookie names would hand the sandboxed content
// a path to read/write cookies it has no business touching (e.g. the
// session cookie). document.cookie is unreachable directly from here (throws
// in a sandboxed iframe lacking allow-same-origin), so this is a real
// postMessage round-trip, not a convenience wrapper.
// Returns a Promise resolving to the cookie's string value, or null.
export function sandboxReadCookie (name) {
  if (!window.imathasSandboxed) {
    return Promise.resolve(window.readCookie(name));
  }
  return new Promise((resolve) => {
    const id = 'cookie' + (++cookieCallCounter) + '-' + Date.now();
    pendingCookieReads[id] = resolve;
    window.parent.postMessage({
      type: 'imathas-sandbox-cookie-read',
      id,
      name
    }, trustedOrigin);
  });
}

// Fire-and-forget, matching setCookie's existing void/synchronous-looking
// usage at call sites - same allowlist restriction as sandboxReadCookie.
export function sandboxSetCookie (name, value, expires) {
  if (!window.imathasSandboxed) {
    window.setCookie(name, value, expires);
    return;
  }
  window.parent.postMessage({
    type: 'imathas-sandbox-cookie-write',
    name,
    value,
    expires: expires || 0
  }, trustedOrigin);
}

// Open a "greybox" modal (window.GB_show) in the *wrapper* rather than in
// this frame's own document. GB_show's #GB_overlay is position:fixed,
// width/height:100% - meant to cover the whole browser viewport, but inside
// a sandboxed iframe that just covers the iframe's own box, so it has to
// actually run in the wrapper's (unsandboxed) document to look right. The
// modal content itself (sendmsgmodal.php etc.) is safe running in a nested
// iframe either way - htmLawed/TinyMCE-sanitized on that page's own end -
// this bridge is purely about the overlay chrome rendering correctly, not
// about the modal content's trustworthiness. The wrapper still validates
// url against its own allowlist of modal page prefixes before opening it,
// same discipline as the API-call/navigate proxies - this frame's script
// could otherwise ask the (unsandboxed) wrapper to open an arbitrary URL.
// posstyle/showbelow/callback are the same optional trailing args
// window.GB_show() itself takes - callback in particular is a plain
// {label, func} object (func is looked up by name on the modal's own nested
// GB_frame, not an actual function reference), so it survives postMessage
// structured-cloning same as any other plain data here.
export function sandboxGBShow (caption, url, width, height, overlay, posstyle, showbelow, callback) {
  if (!window.imathasSandboxed) {
    window.GB_show(caption, url, width, height, overlay, posstyle, showbelow, callback);
    return;
  }
  window.parent.postMessage({
    type: 'imathas-sandbox-gbshow',
    caption,
    url,
    width,
    height,
    overlay,
    posstyle,
    showbelow,
    callback
  }, trustedOrigin);
}

// Navigate the *wrapper* window (one level up - always our own page,
// regardless of whether the wrapper itself is further embedded, e.g. via
// LTI). Deliberately not window.top: if this app is LTI-embedded, window.top
// is the LMS's own page, not us. And deliberately not a direct cross-frame
// window.parent.location assignment: a sandboxed frame without an
// appropriate navigation token may not be permitted to navigate an
// ancestor that isn't the tab's true top-level context, so this goes
// through the same postMessage bridge as everything else instead.
//
// target/params: used on the sandboxed path - the wrapper decides the real
// URL from its own server-rendered cid/aid/uid/exiturl (target is an
// allowlisted name, never a URL from the frame; params carries only small,
// low-sensitivity extras like nextstu's destination uid, sanitized as an
// integer by the wrapper before use).
// directUrl: used on the unsandboxed fallback path only, exactly the URL
// the direct window.location assignment used before this existed - never
// sent over postMessage.
export function sandboxNavigate (target, params, directUrl) {
  if (!window.imathasSandboxed) {
    window.location = directUrl;
    return;
  }
  window.parent.postMessage({
    type: 'imathas-sandbox-navigate',
    target,
    params: params || {}
  }, trustedOrigin);
}

// endpoint: allowlisted endpoint name - the wrapper maps this to a real URL,
// the frame never supplies or influences a URL directly.
// options.qs: query string suffix (same one the direct $.ajax calls used to
// append to the URL - the real endpoint still independently validates
// cid/aid/uid/etc server-side against the session, same as today).
// options.data: plain object or a FormData instance.
// options.url: only used on the unsandboxed fallback path, for the rare
// endpoint (e.g. tinymce8/upload_handler.php) that doesn't live at
// APIbase + endpoint + '.php' - never sent over postMessage, since on the
// sandboxed path the wrapper's own endpointMap is what decides the real URL.
export function sandboxAjax (endpoint, options) {
  options = options || {};
  const isFormData = typeof FormData !== 'undefined' && options.data instanceof FormData;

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
  window.parent.postMessage({
    type: 'imathas-sandbox-api-call',
    id,
    endpoint,
    qs: options.qs || '',
    method: options.type || 'GET',
    data: payload,
    isFormData
  }, trustedOrigin);
  return deferred.promise();
}
