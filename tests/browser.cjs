const {chromium} = require('playwright')
const assert = require('node:assert/strict')
const base = process.env.BASE_URL || 'http://127.0.0.1:8080'
async function check(browser) {
  const errors = []
  const page = await browser.newPage()
  page.setDefaultTimeout(8500)
  page.on('pageerror', err => errors.push(err.message))
  for (const width of [390,1280]) {
    await page.setViewportSize({width,height:860})
    for (const path of ['/','/products','/brands','/stores','/admin','/customer','/vendor']) {
      const response = await page.goto(base+path)
      assert.equal(response.status(),200,path)
      if (['/admin','/vendor','/customer'].includes(path)) {
        assert.equal(await page.locator('input[name=email]').inputValue(),'')
        assert.equal(await page.locator('input[name=password]').inputValue(),'')
        assert.equal(await page.locator('.entry input[name=code]').count(),0)
        assert.deepEqual(await page.locator('.entry aside a').evaluateAll(links=>links.map(a=>a.pathname)),['/vendor','/customer'])
      }
      assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=window.innerWidth+1),path+' at '+width)
    }
  }
  assert.deepEqual(errors,[])
  console.log('PASS desktop and mobile catalog and blank sign-in forms')
}
;(async()=>{
  const browser=await chromium.launch({executablePath:process.env.CHROMIUM_PATH || undefined})
  try { await check(browser) } finally {await browser.close()}
})().catch(e=>{console.error(e);process.exitCode=1})
