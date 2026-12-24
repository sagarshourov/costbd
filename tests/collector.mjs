// Run against a disposable demo database only. Uses a historical observation.
import assert from 'node:assert/strict'
const api=(process.env.API_URL||'http://127.0.0.1:8010')+'/api/v1'
assert.equal((await (await fetch(api+'/menu')).json()).demo,true)
const token=process.env.COSTBD_TOKEN
assert.ok(token)
const payload={external_key:'apple-iphone-13-pro-0',sku:'APPLE-IPHONE-13-PRO-1',currency:'BDT',observed_at:new Date(Date.now()-40*86400000).toISOString().replace(/\.\d{3}Z$/,'Z'),price_minor:7900000,delivery_minor:0,in_stock:true}
async function send(body){
 return fetch(api+'/stores/pixel-mart/observations',{method:'POST',headers:{Accept:'application/json','Content-Type':'application/json',Authorization:'Bearer '+token},body:JSON.stringify(body)})
}
assert.equal((await (await send(payload)).json()).status,'historical')
assert.equal((await (await send(payload)).json()).status,'duplicate')
assert.equal((await send({...payload,price_minor:8000000})).status,409)
console.log('PASS late arrival, retry and conflict')
