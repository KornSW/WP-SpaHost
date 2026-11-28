/*
 * KornSW SpaHost - host contract transport adapter (bootstrap 0.1.0, ALPHA host contract 0.1.0).
 * Inlined by the host into the head of every hosted app document, before any app script.
 *
 *   const response = await globalThis.appHost.invoke("GetContext", {});
 *   if (response.fault) { ... } else { use(response.return); }
 *
 * invoke() maps to "POST <serviceUrl><operation>" with the UJMW request wrapper as JSON body and returns the UJMW
 * response wrapper. HTTP errors (not allowed, session expired, server failure) reject the promise: they are
 * transport failures, never a reason to silently switch to a local store.
 */
(function () {
  "use strict";

  var config = window.kornswSpaHostConfig;
  try {
    delete window.kornswSpaHostConfig;
  } catch (ignored) {
    window.kornswSpaHostConfig = undefined;
  }
  if (!config || typeof window.fetch !== "function") {
    return;
  }

  var deferredUrl = config.deferredConfigUrl;
  var nonce = config.restNonce;
  var allowedOperations = config.operations || [];

  function post(operation, request) {
    var headers = { "Content-Type": "application/json", "Accept": "application/json" };
    if (nonce) {
      headers["X-WP-Nonce"] = nonce;
    }
    return window.fetch(config.serviceUrl + operation, {
      method: "POST",
      credentials: "same-origin",
      cache: "no-store",
      headers: headers,
      body: JSON.stringify(request || {})
    });
  }

  function refreshNonce() {
    return window.fetch(config.nonceRefreshUrl, { credentials: "same-origin", cache: "no-store" })
      .then(function (response) {
        if (!response.ok) {
          throw new Error("Host session expired.");
        }
        return response.text();
      })
      .then(function (text) {
        var value = String(text).trim();
        if (!/^[0-9a-f]{6,32}$/i.test(value)) {
          throw new Error("Host session expired.");
        }
        nonce = value;
      });
  }

  function transportError(operation, response) {
    var error = new Error("Host transport error (HTTP " + response.status + ") for operation " + operation + ".");
    error.name = "AppHostTransportError";
    error.status = response.status;
    return error;
  }

  function invokeConfigured(operation, request) {
    if (allowedOperations.indexOf(operation) < 0) {
      var error = new Error("Operation not offered by this host: " + operation);
      error.name = "AppHostTransportError";
      error.status = 404;
      return Promise.reject(error);
    }
    // Login and logout are host navigation (contract section 5): the page leaves the app and comes back afterwards.
    if (operation === "RequestLogin" && config.loginUrl) {
      window.location.assign(config.loginUrl);
      return Promise.resolve({ fault: null });
    }
    if (operation === "RequestLogout" && config.logoutUrl) {
      window.location.assign(config.logoutUrl);
      return Promise.resolve({ fault: null });
    }
    return post(operation, request)
      .then(function (response) {
        // A long-running app outlives the REST nonce (12-24 h): renew it once and repeat the call.
        if (response.status === 403 && nonce && config.nonceRefreshUrl) {
          return response.clone().json()
            .catch(function () {
              return null;
            })
            .then(function (body) {
              if (body && body.code === "rest_cookie_invalid_nonce") {
                return refreshNonce().then(function () {
                  return post(operation, request);
                });
              }
              return response;
            });
        }
        return response;
      })
      .then(function (response) {
        if (!response.ok) {
          throw transportError(operation, response);
        }
        return response.json();
      });
  }

  function unavailable(message, cause) {
    var error = new Error(message);
    error.name = "AppHostUnavailableError";
    error.cause = cause;
    return error;
  }

  function invoke(operation, request) {
    // Offline is not an authorization decision. Never fabricate a successful response or local settings.
    if (navigator.onLine === false) return Promise.reject(unavailable("Host is offline."));
    if (!deferredUrl) return Promise.resolve().then(function () { return invokeConfigured(operation, request); }).catch(function (error) {
      if (error instanceof TypeError) throw unavailable("Host transport unavailable.", error);
      throw error;
    });
    // Each invocation gets current identity, nonce and capabilities; never persist them.
    // Isolate overlapping invocations by serializing the session-config and operation pair.
    var run = deferredQueue.catch(function () {}).then(function () {
      return fetch(deferredUrl, {credentials:"same-origin", cache:"no-store", redirect:"error"})
        .then(function (response) {
          if (!response.ok) throw transportError(operation, response);
          return response.json();
        })
        .then(function (live) {
          if (!live || !Array.isArray(live.operations) || typeof live.serviceUrl !== "string") throw new Error("Invalid host session configuration.");
          config = live;
          nonce = live.restNonce;
          allowedOperations = live.operations;
          return invokeConfigured(operation, request);
        }).catch(function (error) {
          if (error instanceof TypeError) throw unavailable("Host transport unavailable.", error);
          throw error;
        }).finally(function () {
          config = {bootstrapVersion:"0.1.0"};
          nonce = null;
          allowedOperations = [];
        });
    });
    deferredQueue = run;
    return run;
  }

  var deferredQueue = Promise.resolve();
  var appHost = Object.freeze({
    bootstrapVersion: config.bootstrapVersion,
    invoke: invoke
  });
  Object.defineProperty(window, "appHost", { value: appHost, writable: false, configurable: false, enumerable: false });
})();
