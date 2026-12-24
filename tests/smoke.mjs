import assert from 'node:assert/strict'
const base=process.env.BASE_URL||'http://127.0.0.1:8080'
const api=(process.env.API_URL||'http://127.0.0.1:8010')+'/api/v1'
const load=async(url,status=200)=>{
 const r=await fetch(url)
 assert.equal(r.status,status,url)
 return r.text()
}
const home=await load(base+'/')
assert.match(home,/<h1>One search/)
assert.match(home,/name="robots" content="noindex,follow"/)
assert.match(await load(base+'/product/apple-iphone-13-pro'),/Pixel Mart/)
assert.doesNotMatch(await load(base+'/sitemap.xml'),/<loc>/)
assert.match(await load(base+'/robots.txt'),/Disallow: \/go/)
await load(base+'/product/missing',404)
const menu=JSON.parse(await load(api+'/menu'))
assert.equal(menu.demo,true)
assert.equal(menu.categories.length,8)
const all=JSON.parse(await load(api+'/products?q=iphone&sort=low'))
assert.equal(all.total,2)
assert.equal(all.items[0].store_count,3)
assert.equal(all.items[0].total_minor,6999000)
console.log('PASS server HTML, discovery, variants, totals and HTTP status codes')
