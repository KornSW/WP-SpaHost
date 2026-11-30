/* Optional authorized static PWA support. Deliberately not part of appHost contract. */
(function () {
  "use strict";
  const script = document.currentScript;
  const workerUrl = new URL("kornsw-offline-worker.js", script.src).href;
  const scope = new URL("./", script.src).href;
  const state = {ready:false, version:null, persistent:null, updatePending:false, error:null};
  // True while the online reconciliation (access check, worker update, status) runs; the badge stays visible meanwhile.
  let syncing = false;
  function publish(values) {
    Object.assign(state, values);
    window.dispatchEvent(new CustomEvent("kornsw-offline-status", {detail:{...state}}));
    if (badge) badge.textContent = state.error ? "Offline: " + state.error : state.updatePending ? "Update ready · close all app windows" : state.ready ? "Offline ready" : "Preparing offline…";
    settleBadge();
  }
  let badge = null;
  let fadeTimer = null;
  const BADGE_FADE_MS = 5000;
  /** Shows the badge again (app start or switching back to the app). */
  function revealBadge() {
    if (!badge) return;
    clearTimeout(fadeTimer); fadeTimer = null;
    badge.style.opacity = "1"; badge.style.visibility = "visible";
    settleBadge();
  }
  /** Fades the badge out 5 s after a clean state: ready, no error, no pending update, reconciliation finished (or offline). */
  function settleBadge() {
    if (!badge) return;
    const clean = state.ready && !state.error && !state.updatePending && !syncing;
    if (!clean) { clearTimeout(fadeTimer); fadeTimer = null; badge.style.opacity = "1"; badge.style.visibility = "visible"; return; }
    if (fadeTimer || badge.style.opacity === "0") return;
    fadeTimer = setTimeout(() => { fadeTimer = null; badge.style.opacity = "0"; badge.style.visibility = "hidden"; }, BADGE_FADE_MS);
  }
  function showBadge() {
    badge = document.createElement("button");
    badge.type = "button";
    badge.textContent = "Preparing offline…";
    badge.setAttribute("aria-live","polite");
    badge.style.cssText = "position:fixed;bottom:8px;right:8px;z-index:2147483647;background:#24384b;color:white;border:1px solid #fff8;border-radius:6px;padding:6px 9px;font:12px system-ui;max-width:70vw;transition:opacity .8s,visibility .8s";
    badge.onclick = async () => {
      try {
        if (navigator.storage?.persist) publish({persistent:await navigator.storage.persist()});
        alert("Offline ready: " + state.ready + "\nPersistent storage: " + state.persistent + "\nVersion: " + (state.version || "—") + "\n" + (state.error || ""));
      } catch (e) { publish({error:String(e.message || e)}); }
    };
    document.body.append(badge);
    settleBadge();
  }
  window.kornswOfflineStatus = () => ({...state});
  if (document.body) showBadge(); else document.addEventListener("DOMContentLoaded", showBadge, {once:true});
  if (!window.isSecureContext || !navigator.serviceWorker || !window.caches || !crypto.subtle) { publish({error:"Secure browser context required"}); return; }
  async function status(reg) {
    const active = navigator.serviceWorker.controller;
    if (!active || active.scriptURL !== workerUrl) { publish({ready:false}); return; }
    const channel = new MessageChannel();
    const reply = new Promise(resolve => { const timer = setTimeout(()=>resolve({ready:false,error:"Status unavailable"}),5000); channel.port1.onmessage=e=>{clearTimeout(timer);resolve(e.data)}; });
    active.postMessage({type:"KORNSW_OFFLINE_STATUS"}, [channel.port2]);
    const result = await reply;
    publish({error:null,...result});
    publish({updatePending:!!reg.waiting});
  }
  let accessRevoked = false;
  function lock() {
    if (accessRevoked) return;
    accessRevoked = true;
    publish({ready:false,error:"Access revoked"});
    // Existing JS cannot be forcibly unloaded without navigation; replace all visible app UI immediately.
    const overlay=document.createElement("div");
    overlay.style.cssText="position:fixed;inset:0;z-index:2147483647;background:white;color:#222;padding:32px;font:16px system-ui";
    overlay.textContent="Application unavailable. Offline access has been withdrawn. Reopen online to sign in or request access.";
    document.body.replaceChildren(overlay);
    window.location.replace(scope);
  }
  navigator.serviceWorker.addEventListener("message",e=>{
    if(e.source?.scriptURL===workerUrl && e.data?.type==="KORNSW_OFFLINE_REVOKED") lock();
  });
  async function checkAccess() {
    const active=navigator.serviceWorker.controller;
    if(active?.scriptURL!==workerUrl) return;
    const channel=new MessageChannel();
    const result=new Promise(resolve=>{const t=setTimeout(()=>resolve(null),6000);channel.port1.onmessage=e=>{clearTimeout(t);resolve(e.data)};});
    active.postMessage({type:"KORNSW_OFFLINE_CHECK"},[channel.port2]);
    if((await result)?.allowed===false) lock();
  }
  async function start() {
    // Never replace an application-owned or broader-scope worker.
    const existing = await navigator.serviceWorker.getRegistration(scope);
    if (existing && (existing.scope !== scope || [existing.active,existing.waiting,existing.installing].some(w=>w && w.scriptURL !== workerUrl))) throw Error("Existing service worker conflict");
    const reg = existing || await navigator.serviceWorker.register(workerUrl,{scope,updateViaCache:"none"});
    if (navigator.storage?.persisted) publish({persistent:await navigator.storage.persisted()});
    if (navigator.storage?.persist && state.persistent === false) { try { publish({persistent:await navigator.storage.persist()}); } catch {} }
    const watch = () => { if (reg.installing) reg.installing.addEventListener("statechange",()=>status(reg).catch(()=>{})); };
    reg.addEventListener("updatefound",watch); watch();
    navigator.serviceWorker.addEventListener("controllerchange",()=>status(reg).catch(()=>{}));
    syncing = navigator.onLine;
    await status(reg);
    const update = async () => {
      syncing = true;
      try {
        await checkAccess();
        if (accessRevoked) return;
        try { await reg.update(); } catch {}
        await status(reg);
        if (!state.ready && navigator.onLine && navigator.serviceWorker.controller?.scriptURL === workerUrl && !reg.waiting && !reg.installing) {
          const channel = new MessageChannel();
          const result = new Promise(resolve=>{const t=setTimeout(()=>resolve({ready:false,error:"Repair timed out"}),120000);channel.port1.onmessage=e=>{clearTimeout(t);resolve(e.data)};});
          navigator.serviceWorker.controller.postMessage({type:"KORNSW_OFFLINE_REPAIR"},[channel.port2]);
          publish(await result);
        }
      } finally {
        syncing = false;
        settleBadge();
      }
    };
    window.addEventListener("online",update);
    document.addEventListener("visibilitychange",()=>{if(!document.hidden) { revealBadge(); if (navigator.onLine) update(); }});
    if (navigator.onLine) update();
    setInterval(()=>{if(navigator.onLine && !document.hidden && !accessRevoked) checkAccess();},30000);
  }
  start().catch(e=>publish({error:String(e.message||e)}));
})();
