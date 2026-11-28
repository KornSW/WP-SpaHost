/* Generated per app; no user credentials or application API caching. */
"use strict";
const scope = self.registration.scope;
const prefix = "kornsw-offline:" + scope + ":";
const cacheName = prefix + (CONFIG.version || "retired");
const url = path => new URL(path.split("/").map(encodeURIComponent).join("/"), scope).href;
const shell = url("kornsw-offline-shell.html");
const marker = url("kornsw-offline-inventory.json");
const hex = bytes => Array.from(new Uint8Array(bytes), n => n.toString(16).padStart(2,"0")).join("");
const digest = async response => hex(await crypto.subtle.digest("SHA-256", await response.clone().arrayBuffer()));
async function complete(cache) {
  const record = await cache.match(marker);
  if (!record) return false;
  const saved = await record.json();
  if (saved.version !== CONFIG.version) return false;
  for (const path of Object.keys(CONFIG.files)) if (!(await cache.match(url(path)))) return false;
  return true;
}
self.addEventListener("install", event => {
  if (!CONFIG.enabled) { event.waitUntil(self.skipWaiting()); return; }
  event.waitUntil((async () => {
    const cache = await caches.open(cacheName);
    try {
      if (await complete(cache)) return;
      await cache.delete(marker);
      for (const [path, expected] of Object.entries(CONFIG.files)) {
        const address = url(path);
        const response = await fetch(address, {cache:"no-store", credentials:"omit", redirect:"error"});
        if (!response.ok || response.type === "opaque" || await digest(response) !== expected)
          throw new Error("Incomplete or changed resource: " + path);
        await cache.put(address, response);
      }
      await cache.put(marker, new Response(JSON.stringify({version:CONFIG.version}), {headers:{"Content-Type":"application/json"}}));
      // Do not skipWaiting: old tabs keep their old complete version until closed.
    } catch (error) { await caches.delete(cacheName); throw error; }
  })());
});
self.addEventListener("activate", event => {
  event.waitUntil((async () => {
    if (CONFIG.enabled && !(await complete(await caches.open(cacheName)))) throw new Error("Incomplete release");
    for (const name of await caches.keys()) if (name.startsWith(prefix) && (!CONFIG.enabled || name !== cacheName)) await caches.delete(name);
    await self.clients.claim();
    if (!CONFIG.enabled) await self.registration.unregister();
  })());
});
self.addEventListener("message", event => {
  if (event.data?.type !== "KORNSW_OFFLINE_STATUS" || !event.ports[0]) return;
  event.waitUntil((async () => {
    let ready = false;
    try { ready = CONFIG.enabled && await complete(await caches.open(cacheName)); } catch {}
    event.ports[0].postMessage({ready, version:CONFIG.version || null});
  })());
});
self.addEventListener("fetch", event => {
  if (!CONFIG.enabled || event.request.method !== "GET") return;
  const target = new URL(event.request.url);
  if (!target.href.startsWith(scope) || target.origin !== self.location.origin) return;
  const relative = target.pathname.slice(new URL(scope).pathname.length);
  const key = target.origin + target.pathname;
  const known = Object.keys(CONFIG.files).some(path => url(path) === key);
  const navigation = event.request.mode === "navigate" && (relative === "" || key === url(CONFIG.entry) || (CONFIG.spaFallback && !relative.split("/").pop().includes(".")));
  if (!known && !navigation) return;
  event.respondWith((async () => {
    const cache = await caches.open(cacheName);
    // Queries on static asset URLs are only cache-busters; no dynamic endpoints are included.
    if (!(await cache.match(marker))) return fetch(event.request);
    const hit = await cache.match(navigation ? shell : key);
    if (hit) return hit;
    // Never mix assets from an incomplete old release with a new server release.
    return new Response("Offline resources unavailable. Reopen online to repair.", {status:503, headers:{"Content-Type":"text/plain"}});
  })());
});
