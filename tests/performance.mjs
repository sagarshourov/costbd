import assert from 'node:assert/strict'
const origin = process.env.BASE_URL || 'http://127.0.0.1:8080'
const read = async path => {
  const res=await fetch(origin+path,{headers:{'Accept-Encoding':'gzip'}})
  assert.equal(res.status,200,path)
  return res
}
const page=await read('/products?page=2')
assert.equal(page.headers.get('content-encoding'),'gzip')
assert.match(page.headers.get('cache-control'),/no-store/)
const html=await page.text()
assert.match(html,/rel="canonical" href="[^"]+\/products\?page=2"/)
assert.doesNotMatch(html,/\?page=2\?/)
assert.match(html,/class="pages"><a href="\/products"/)
const asset=await read(html.match(/src="(\/assets\/[^"]+\.js)"/)[1])
assert.match(asset.headers.get('cache-control'),/immutable/)
assert.equal(asset.headers.get('content-encoding'),'gzip')
for (const path of ['/admin','/panel-api/session','/saved']) {
  const res=await read(path)
  assert.match(res.headers.get('cache-control'),/no-store/)
}
const variant = await read('/product/apple-iphone-13-pro?sku=APPLE-IPHONE-13-PRO-2')
assert.match(await variant.text(),/rel="canonical" href="[^"]+\/product\/apple-iphone-13-pro\?sku=APPLE-IPHONE-13-PRO-2"/)
console.log('PASS compression, cache policy, canonical variant and page links')
