const test=require("node:test");
const assert=require("node:assert/strict");
const vm=require("node:vm");
const fs=require("node:fs");
const {webcrypto,createHash}=require("node:crypto");
const source=fs.readFileSync("kornsw-spahost/assets/js/offline-worker.js","utf8");
const scope="https://example.test/apps/demo/", access=scope+"kornsw-offline-access.json", shell="kornsw-offline-shell.html", asset="app.js";
const files={[shell]:"<html>demo</html>",[asset]:"console.log('demo')"};
const hashes=Object.fromEntries(Object.entries(files).map(([p,v])=>[p,createHash("sha256").update(v).digest("hex")]));
const version="v1", cacheName="kornsw-offline:"+scope+":"+version;
function harness(){
 const data=new Map(), notices=[];let downloads=0, unregisters=0, mode="allowed";
 const caches={async open(name){if(!data.has(name))data.set(name,new Map());const m=data.get(name);return {async match(k){return m.get(k)?.clone()},async put(k,v){m.set(k,v.clone())},async delete(k){return m.delete(k)}}},async keys(){return [...data.keys()]},async delete(n){return data.delete(n)}};
 function start(config={enabled:true,version,files:hashes,entry:"index.html",spaFallback:true}){
  const events={}; const self={registration:{scope,async unregister(){unregisters++;return true}},location:{origin:"https://example.test"},clients:{async matchAll(){return [{url:scope,postMessage(m){notices.push(m.type)}}]},async claim(){}},addEventListener(k,v){events[k]=v},async skipWaiting(){}};
  const fetch=async address=>{const u=typeof address==="string"?address:address.url;if(mode==="offline")throw Error("offline");if(u===access){if(mode==="error")return new Response("proxy error",{status:503});if(mode==="proxy403")return new Response("proxy",{status:403});return new Response(JSON.stringify({protocol:"kornsw-offline-access/1",allowed:mode==="allowed",state:mode}),{status:mode==="allowed"?200:403})}downloads++;if(mode!=="allowed")return new Response("denied",{status:403});return new Response(files[u.slice(scope.length)]||"network");};
  vm.runInNewContext(source,{CONFIG:config,self,caches,fetch,Response,URL,AbortController,setTimeout,clearTimeout,crypto:webcrypto,Uint8Array,console});
  async function dispatch(name,extra={}){let p;events[name]({waitUntil(x){p=x},respondWith(x){p=x},...extra});return await p}
  return {install:()=>dispatch("install"),activate:()=>dispatch("activate"),navigate:()=>dispatch("fetch",{request:{method:"GET",url:scope,mode:"navigate"}}),asset:()=>dispatch("fetch",{request:{method:"GET",url:scope+asset,mode:"cors"}}),async check(){let answer;await dispatch("message",{data:{type:"KORNSW_OFFLINE_CHECK"},ports:[{postMessage(v){answer=v}}]});return answer.allowed}};
 }
 return {start,caches,data,notices,set mode(m){mode=m},get downloads(){return downloads},get unregisters(){return unregisters}};
}
test("soft revoke survives worker restart and offline; allow restores without downloading",async()=>{
 const h=harness();let w=h.start();await w.install();await w.activate();assert.equal(h.downloads,2);
 h.mode="offline";assert.equal(await (await w.navigate()).text(),files[shell]);
 h.mode="error";assert.equal(await w.check(),true);
 h.mode="proxy403";assert.equal(await w.check(),true);
 h.mode="denied";assert.equal(await w.check(),false);assert.ok(h.notices.includes("KORNSW_OFFLINE_REVOKED"));assert.equal(h.unregisters,0);assert.ok(h.data.has(cacheName));
 h.mode="offline";w=h.start();assert.equal((await w.navigate()).status,403);assert.equal((await w.asset()).status,403);
 h.mode="error";assert.equal(await w.check(),false);
 h.mode="allowed";assert.equal(await w.check(),true);assert.ok(h.notices.includes("KORNSW_OFFLINE_RESTORED"));assert.equal(await (await w.navigate()).text(),files[shell]);assert.equal(h.downloads,2);
});
test("administrative retirement removes only this application's version caches",async()=>{
 const h=harness(),w=h.start();await w.install();await w.activate();await h.caches.open("other-app");h.mode="retired";assert.equal(await w.check(),false);assert.equal(h.unregisters,1);assert.equal(h.data.has(cacheName),false);assert.equal(h.data.has("other-app"),true);
});
test("missing gate cannot authorize a cached cold start",async()=>{
 const h=harness(),w=h.start();await w.install();await w.activate();await h.caches.delete("kornsw-offline-gate:"+scope);h.mode="offline";assert.equal((await w.navigate()).status,403);
});
test("new worker installation requires current authorization",async()=>{
 const h=harness();h.mode="denied";await assert.rejects(h.start().install());assert.equal(h.downloads,0);
});
test("staged release reuses byte-identical static resources",async()=>{
 const h=harness(),w=h.start();await w.install();await w.activate();const next=h.start({enabled:true,version:"v2",files:hashes,entry:"index.html",spaFallback:true});await next.install();assert.equal(h.downloads,2);assert.ok(h.data.has(cacheName));await next.activate();assert.equal(h.data.has(cacheName),false);
});
