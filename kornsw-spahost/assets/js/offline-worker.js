/* Generated per app. Static resources only; simple authorization gate, not DRM. */
"use strict";
const scope = self.registration.scope;
const prefix = "kornsw-offline:" + scope + ":";
const cacheName = prefix + (CONFIG.version || "retired");
const url = path => new URL(path.split("/").map(encodeURIComponent).join("/"), scope).href;
const shell = url("kornsw-offline-shell.html");
const marker = url("kornsw-offline-inventory.json");
const accessUrl = url("kornsw-offline-access.json");
const gateName = "kornsw-offline-gate:" + scope;
const known = new Set(Object.keys(CONFIG.files || {}).map(url));
let checking = null, preparing = null, retired = false;
const hex = bytes => Array.from(new Uint8Array(bytes), n => n.toString(16).padStart(2,"0")).join("");
const digest = async response => hex(await crypto.subtle.digest("SHA-256", await response.clone().arrayBuffer()));

async function gateState() {
  if (retired) return "retired";
  const record = await (await caches.open(gateName)).match(accessUrl);
  // Missing gate is not an offline authorization, even if a version cache survives eviction.
  if (!record) return "unknown";
  const value = await record.text();
  return value === "allowed" || value === "retired" ? value : "denied";
}
async function setGate(value) {
  await (await caches.open(gateName)).put(accessUrl, new Response(value));
}
async function notify(type) {
  for (const client of await self.clients.matchAll({type:"window",includeUncontrolled:true})) {
    if (client.url.startsWith(scope)) client.postMessage({type});
  }
}
async function hardRetire() {
  if (retired) return;
  retired = true;
  await setGate("retired");
  if (preparing) { try { await preparing; } catch {} }
  for (const name of await caches.keys()) if (name.startsWith(prefix)) await caches.delete(name);
  await notify("KORNSW_OFFLINE_REVOKED");
  await self.registration.unregister();
  // Keep a tiny tombstone for still-running old controlled clients; no package data remains.
}
async function probe() {
  if (checking) return checking;
  checking = (async()=>{
    const controller = new AbortController();
    const timer = setTimeout(()=>controller.abort(),3500);
    try {
      const response = await fetch(accessUrl,{cache:"no-store",credentials:"same-origin",redirect:"error",signal:controller.signal});
      if (response.status !== 200 && response.status !== 403) return "unknown";
      const body = await response.json();
      if (body.protocol !== "kornsw-offline-access/1") return "unknown";
      if (response.status === 403 && body.allowed === false) return body.state === "retired" ? "retired" : "denied";
      if (response.status === 200 && body.allowed === true && (!body.state || body.state === "allowed")) return "allowed";
    } catch {} finally { clearTimeout(timer); }
    return "unknown";
  })().finally(()=>{checking=null;});
  return checking;
}
let verification = null;
async function verifyAccess() {
  if (retired) return false;
  if (verification) return verification;
  verification = (async()=>{
    const result = await probe();
    if (result === "retired") { await hardRetire(); return false; }
    if (retired) return false;
    const before = await gateState();
    if (result === "denied") {
      await setGate("denied");
      if (before !== "denied") await notify("KORNSW_OFFLINE_REVOKED");
      return false;
    }
    if (result === "allowed") {
      await setGate("allowed");
      if (before !== "allowed") await notify("KORNSW_OFFLINE_RESTORED");
      return true;
    }
    return before === "allowed";
  })().finally(()=>{verification=null;});
  return verification;
}
function blocked() {
  // This is host-generated, not the application. Retry online/foreground/periodically while visible.
  // The network-only navigation lets the ordinary WordPress login/access flow run.
  const html = '<!doctype html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Application unavailable</title></head><body style="font:16px system-ui;max-width:36rem;margin:12vh auto;padding:1rem"><h1>Application unavailable</h1><p>Offline access is currently unavailable. Reconnect or sign in to restore access.</p><p><button id="retry">Check access</button> <a href="?kornsw-offline-online=1">Open online / sign in</a></p><p id="status" role="status"></p><script>(function(){let busy=false;async function check(){if(busy||!navigator.onLine)return;const w=navigator.serviceWorker.controller;if(!w){document.getElementById("status").textContent="Open online to continue.";return;}busy=true;const c=new MessageChannel();const r=await new Promise(resolve=>{const t=setTimeout(()=>resolve(null),8000);c.port1.onmessage=e=>{clearTimeout(t);resolve(e.data)};w.postMessage({type:"KORNSW_OFFLINE_CHECK"},[c.port2]);});busy=false;if(r&&r.allowed===true)location.reload();else document.getElementById("status").textContent="Access not yet restored.";}document.getElementById("retry").onclick=check;window.addEventListener("online",check);document.addEventListener("visibilitychange",()=>{if(!document.hidden)check()});navigator.serviceWorker.addEventListener("message",e=>{if(e.source===navigator.serviceWorker.controller&&e.data&&e.data.type==="KORNSW_OFFLINE_RESTORED")location.reload()});setInterval(()=>{if(!document.hidden)check()},30000);check();})();<\/script></body></html>';
  return new Response(html,{status:403,headers:{"Content-Type":"text/html; charset=utf-8","Cache-Control":"no-store"}});
}
async function complete(cache) {
  const record = await cache.match(marker);
  if (!record) return false;
  try {
    const saved = await record.json();
    if (saved.version !== CONFIG.version) return false;
    for (const path of Object.keys(CONFIG.files)) if (!(await cache.match(url(path)))) return false;
    return true;
  } catch { return false; }
}
async function prepare() {
  if (preparing) return preparing;
  preparing = (async()=>{
    if (retired || await gateState() !== "allowed") throw Error("Offline access unavailable");
    const cache = await caches.open(cacheName);
    if (await complete(cache)) return;
    await cache.delete(marker);
    try {
      // Reuse verified identical bytes from the last complete version rather than redownload.
      const oldCaches = (await caches.keys()).filter(name=>name.startsWith(prefix)&&name!==cacheName);
      for (const [path, expected] of Object.entries(CONFIG.files)) {
        const address = url(path);
        let response = await cache.match(address);
        if (!response || await digest(response) !== expected) {
          response = null;
          for (const name of oldCaches) {
            const candidate = await (await caches.open(name)).match(address);
            if (candidate && await digest(candidate) === expected) { response=candidate; break; }
          }
        }
        if (!response) response = await fetch(address,{cache:"no-store",credentials:"same-origin",redirect:"error"});
        if (!response.ok || response.type === "opaque" || await digest(response) !== expected) throw Error("Incomplete or changed resource: "+path);
        await cache.put(address,response);
      }
      if (retired || await gateState() !== "allowed") throw Error("Offline access unavailable");
      await cache.put(marker,new Response(JSON.stringify({version:CONFIG.version}),{headers:{"Content-Type":"application/json"}}));
    } catch(error) { await caches.delete(cacheName); throw error; }
  })().finally(()=>{preparing=null;});
  return preparing;
}
self.addEventListener("install",event=>{
  if (!CONFIG.enabled) {event.waitUntil(self.skipWaiting());return;}
  event.waitUntil((async()=>{
    if (await probe() !== "allowed") throw Error("Online authorization required");
    await setGate("allowed");
    await prepare();
  })());
});
self.addEventListener("activate",event=>{
  event.waitUntil((async()=>{
    if (!CONFIG.enabled) { await hardRetire(); return; }
    if (!(await complete(await caches.open(cacheName)))) throw Error("Incomplete release");
    for (const name of await caches.keys()) if (name.startsWith(prefix)&&name!==cacheName) await caches.delete(name);
    await self.clients.claim();
  })());
});
self.addEventListener("message",event=>{
  const type=event.data?.type, port=event.ports[0];
  if (!port || !CONFIG.enabled) return;
  if (type==="KORNSW_OFFLINE_CHECK") {
    event.waitUntil(verifyAccess().then(allowed=>port.postMessage({allowed})));
  } else if (type==="KORNSW_OFFLINE_REPAIR") {
    event.waitUntil((async()=>{
      if (await probe() !== "allowed" || !(await verifyAccess())) throw Error("Online authorization required");
      await prepare();
      port.postMessage({ready:true,version:CONFIG.version});
    })().catch(()=>port.postMessage({ready:false,error:"Offline repair failed"})));
  } else if (type==="KORNSW_OFFLINE_STATUS") {
    event.waitUntil((async()=>{
      const state=await gateState();
      const ready=state==="allowed"&&await complete(await caches.open(cacheName));
      port.postMessage({ready,version:CONFIG.version,accessState:state});
    })().catch(()=>port.postMessage({ready:false,error:"Offline status unavailable"})));
  }
});
self.addEventListener("fetch",event=>{
  if (!CONFIG.enabled || event.request.method!=="GET") return;
  const target=new URL(event.request.url);
  if (!target.href.startsWith(scope)||target.origin!==self.location.origin) return;
  const relative=target.pathname.slice(new URL(scope).pathname.length);
  if (["kornsw-offline-access.json","kornsw-host-session.json","kornsw-offline-worker.js","kornsw-offline-inventory.json"].includes(relative)) return;
  if (event.request.mode==="navigate"&&target.searchParams.get("kornsw-offline-online")==="1") {
    event.respondWith((async()=>{
      await verifyAccess();
      // Network-only even while denied: the normal WordPress login or access-denied page is authoritative.
      return fetch(event.request,{cache:"no-store"}).catch(()=>blocked());
    })());
    return;
  }
  const key=target.origin+target.pathname;
  const navigation=event.request.mode==="navigate"&&(relative===""||key===url(CONFIG.entry)||(CONFIG.spaFallback&&!relative.split("/").pop().includes(".")));
  if (!known.has(key)&&!navigation) return;
  event.respondWith((async()=>{
    if (navigation ? !(await verifyAccess()) : await gateState()!=="allowed") return blocked();
    const cache=await caches.open(cacheName);
    if (navigation&&!(await complete(cache))) await cache.delete(marker);
    if (!(await cache.match(marker))) {
      return fetch(event.request).catch(()=>new Response("Offline installation incomplete. Reconnect and reopen the app.",{status:503,headers:{"Content-Type":"text/plain"}}));
    }
    const hit=await cache.match(navigation?shell:key);
    if (await gateState()!=="allowed") return blocked();
    if (hit) return hit;
    return new Response("Offline resources unavailable. Reopen online to repair.",{status:503,headers:{"Content-Type":"text/plain"}});
  })());
});
