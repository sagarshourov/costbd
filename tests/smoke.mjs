import assert from 'node:assert/strict'
const base = process.env.BASE_URL || 'http://127.0.0.1:8080'
const api = process.env.API_URL || 'http://127.0.0.1:8010'
const load = async (url, status = 200) => {
  const response = await fetch(url)
  assert.equal(response.status, status, url)
  return response
}
const home = await (await load(base + '/')).text()
assert.match(home, /name="robots" content="index,follow"/)
for (const path of ['/products','/deals','/brands','/stores','/saved','/admin','/vendor','/customer']) {
  await load(base + path)
}
assert.match(await (await load(base+'/robots.txt')).text(), /Sitemap: .*\/sitemap.xml/)
assert.match(await (await load(base+'/sitemap.xml')).text(), /<loc>[^<]+\/products<\/loc>/)
const session = await (await load(base+'/panel-api/session')).json()
assert.equal(session.user, null)
assert.ok(session.csrf)
for (const path of ['admin-summary','admin-products','admin-records']) {
  await load(base + '/panel-api/' + path,401)
}
const menu = await (await load(api+'/api/v1/menu')).json()
assert.deepEqual(Object.keys(menu).sort(), ['brands','categories','stores'])
const data = await (await load(api+'/api/v1/home')).json()
if (process.env.EXPECT_EMPTY === '1') {
  assert.deepEqual(menu, {brands:[], categories:[], stores:[]})
  assert.deepEqual(data, {deals:{items:[],total:0},list:{items:[],total:0},homeStores:[],comparisons:[]})
  assert.match(home,/No product offers are available right now/)
}
console.log('PASS storefront, sitemap, session, protected panels and catalog')
