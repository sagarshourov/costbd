const { chromium } = require('playwright')
const assert = require('node:assert/strict')
const base = process.env.BASE_URL || 'http://127.0.0.1:8080'
async function test() {
  const browser = await chromium.launch({
    executablePath: process.env.CHROME_PATH || undefined,
    args: ['--no-sandbox'],
  })
  try {
    const p = await browser.newPage({ viewport: { width: 1360, height: 960 } })
    const errors = []
    p.on('pageerror', (e) => errors.push(e.message))
    p.on('console', (m) => {
      if (m.type() === 'error') errors.push(m.text())
    })
    p.setDefaultTimeout(7000)
    const snap = async (name) => {
      await p.evaluate(() => document.fonts.ready)
      if (process.env.SCREEN_DIR)
        await p.screenshot({ path: process.env.SCREEN_DIR + '/' + name + '.png', fullPage: true })
    }
    await p.goto(base, { waitUntil: 'networkidle' })
    await snap('CostBD-Home')
    await p.locator('article .heart').first().click()
    await p.getByRole('link', { name: /Saved/ }).first().click()
    await p.locator('article').first().waitFor()
    assert.equal(await p.locator('article').count(), 1)
    await p.locator('article a').first().click()
    await p.locator('.offer').first().waitFor()
    assert.equal(await p.locator('.offer').count(), 3)
    await snap('CostBD-Product')
    await p.getByText('256 GB / Sierra Blue', { exact: true }).first().click()
    await p.waitForURL(/PRO-2/)
    await p.getByRole('button',{name:'Demo offer'}).first().click()
    assert.ok(await p.locator('dialog').isVisible())
    await p.keyboard.press('Escape')
    await p.getByRole('searchbox').fill('macbook')
    await p.getByRole('searchbox').press('Enter')
    await p.waitForURL(/q=macbook/)
    assert.match(await p.locator('article h3').first().innerText(), /MacBook/)
    await p.goto(base + '/products')
    await p.getByLabel("Brand",{exact:true}).selectOption("Dell")
    await p.waitForURL(/brand=Dell/)
    assert.match(await p.locator("article h3").first().innerText(), /Dell/)
    await p.getByLabel("Brand",{exact:true}).selectOption("")
    await p.waitForURL("**/products")
    await p.getByLabel('Sort products').selectOption('low')
    await p.waitForURL(/sort=low/)
    await p.getByText('Next', { exact: true }).click()
    await p.waitForURL(/page=2/)
    await p.setViewportSize({ width: 390, height: 844 })
    for (const url of [
      '/',
      '/deals',
      '/category/phones',
      '/product/apple-iphone-13-pro',
      '/stores',
      '/store/nova-store',
    ]) {
      await p.goto(base + url, { waitUntil: 'networkidle' })
      assert.ok(await p.evaluate(() => document.documentElement.scrollWidth <= innerWidth), url)
      if (url === '/') await snap('CostBD-Mobile')
    }
    assert.deepEqual(errors, [])
    console.log('PASS Chromium desktop and mobile journeys')
  } finally {
    await browser.close()
  }
}
test().catch((e) => {
  console.error(e)
  process.exitCode = 1
})
