const { chromium } = require('playwright')
const assert = require('node:assert/strict')
const base = process.env.BASE_URL || 'http://127.0.0.1:8080'
async function test() {
  const browser = await chromium.launch({
    executablePath: process.env.CHROME_PATH || undefined,
    args: ['--no-sandbox'],
  })
  const errors = []
  let p
  try {
    // This suite writes to a fresh demo catalogue.
    const session = await (await fetch(base + '/panel-api/session')).json()
    assert.equal(session.demo, true)
    assert.equal(
      (
        await fetch(base + '/panel-api/login', {
          method: 'POST',
          headers: { 'Content-Type': 'application/json' },
          body: '{}',
        })
      ).status,
      419,
    )
    for (const role of ['Admin', 'Customer', 'Vendor']) {
      const path = '/' + role.toLowerCase()
      p = await browser.newPage({ viewport: { width: 1360, height: 900 } })
      p.on('pageerror', (e) => errors.push(e.message))
      p.setDefaultTimeout(6000)
      const click = (name) => p.getByRole('button', { name, exact: true }).first().click()
      const snap = async (name) => {
        await p.evaluate(() => document.fonts.ready)
        if (process.env.SCREEN_DIR)
          await p.screenshot({ path: process.env.SCREEN_DIR + '/CostBD-' + name + '.png', fullPage: true })
      }
      const response = await p.goto(base + path)
      assert.equal(response.status(), 200)
      assert.match(response.headers()['x-robots-tag'], /noindex/)
      if (role === 'Admin') {
        await p.goto(base, { waitUntil: 'networkidle' })
        await p.locator('.account-nav summary').click()
        await p.locator('.account-nav a[href="/admin"]').click()
        await p.waitForURL('**/admin')
      }
      await p.locator('input[name=password]').fill(process.env['DEMO_' + role.toUpperCase() + '_PASSWORD'])
      await click('Sign in')
      await p.locator('.metrics').waitFor()
      await p.reload({ waitUntil: 'networkidle' })
      await p.locator('.metrics').waitFor()
      await snap(role)
      console.log('PASS login and reload', role)
      if (role === 'Admin') {
        const first = p.locator('.offerline').first()
        await first.click()
        const url = p.locator('input[name=url]')
        const save = p.getByRole('button', { name: 'Save changes' })
        const confirm = p.locator('input[name=approve]')
        const link = 'https://partner.example/deal/iphone?ref=costbd'
        await url.fill(link)
        assert.ok(await save.isDisabled())
        await p.locator('input[name=affiliate]').check()
        assert.ok(await save.isDisabled())
        await confirm.check()
        await url.fill('https://other.example/item')
        assert.ok(!(await confirm.isChecked()))
        await url.fill(link)
        await confirm.check()
        await snap('Affiliate')
        await p.setViewportSize({ width: 390, height: 600 })
        assert.ok(await p.locator('dialog').evaluate((el) => el.scrollWidth <= el.clientWidth))
        await save.click()
        await p.locator('.ok').waitFor()
        await p.setViewportSize({ width: 1360, height: 900 })
        await p.reload()
        await first.click()
        assert.equal(await url.inputValue(), link)
        assert.ok(await confirm.isChecked())
        await click('Close')
        console.log('PASS admin affiliate domain confirmation, mobile save and reload')
        for (const tab of [
          'Products',
          'Categories',
          'Offers',
          'Stores',
          'Users',
          'Activity log',
          'Profile',
          'Overview',
        ]) {
          await click(tab)
          await p.locator('.heading h1').waitFor()
        }
      }
      if (role === 'Vendor') {
        await p.locator('.offerline').first().click()
        await p.locator('input[name=price]').fill('45678')
        await click('Save changes')
        await p.locator('.ok').waitFor()
        await p.reload()
        await p.locator('.offerline').first().click()
        assert.equal(Number(await p.locator('input[name=price]').inputValue()), 45678)
        await click('Close')
      }
      if (role === 'Customer') {
        await click('Edit target')
        await p.locator('input[name=target]').fill('54321')
        await click('Save changes')
        await p.locator('.ok').waitFor()
        await p.goto(base + '/account')
        await click('Edit target')
        assert.equal(Number(await p.locator('input[name=target]').inputValue()), 54321)
        await click('Close')
        const count = await p.getByRole('button', { name: 'Edit target' }).count()
        await p.goto(base + '/products', { waitUntil: 'networkidle' })
        const result = p.waitForResponse((r) => r.url().endsWith('/panel-api/watch'))
        await p.locator('article .heart:not(.on)').first().click()
        assert.equal((await result).status(), 200)
        await p.goto(base + '/user')
        await click('Saved products')
        await p.getByRole('button', { name: 'Set target' }).first().waitFor()
        assert.ok((await p.getByRole('button', { name: /^(Set|Edit) target$/ }).count()) > count)
      }
      await p.setViewportSize({ width: 390, height: 844 })
      await p.goto(base + path, { waitUntil: 'networkidle' })
      await p.locator('.metrics').waitFor()
      assert.ok(
        await p.evaluate(() => document.documentElement.scrollWidth <= innerWidth),
        role + ' mobile overflow',
      )
      await click('Open navigation')
      await click('Sign out')
      await p.locator('input[name=password]').waitFor()
      assert.ok(
        await p.evaluate(() => document.documentElement.scrollWidth <= innerWidth),
        role + ' login mobile overflow',
      )
      console.log('PASS actions, mobile and logout', role)
      await p.close()
    }
    // A new merchant registers from the storefront and awaits approval.
    const vendor = await browser.newPage()
    p = vendor
    p.setDefaultTimeout(9000)
    await p.goto(base + '/vendor')
    await p.getByText('Register a new store').click()
    const password = require('node:crypto').randomBytes(16).toString('hex')
    const id = Date.now()
    const shop = 'New Shop ' + id
    for (const [k, v] of Object.entries({
      email: 'shop' + id + '@shop.example',
      name: 'Vendor',
      host: 'shop' + id + '.example',
      store: shop,
      password,
      password_confirmation: password,
    })) {
      await p.locator('input[name=' + k + ']').fill(v)
    }
    await p.getByText('Submit registration').click()
    await p.locator('.waiting').waitFor()
    const admin = await browser.newPage()
    admin.setDefaultTimeout(9000)
    await admin.goto(base + '/admin')
    await admin.locator('input[name=password]').fill(process.env.DEMO_ADMIN_PASSWORD)
    await admin.getByRole('button', { name: 'Sign in', exact: true }).click()
    await admin.getByRole('button', { name: 'Stores', exact: true }).click()
    const approve = async () => {
      const row = admin.locator('tr').filter({ hasText: shop })
      await row.getByText('Approve', { exact: true }).click()
      await row.getByText('Pause', { exact: true }).waitFor()
    }
    await approve()
    await p.reload()
    await p.getByRole('button', { name: 'New offer' }).click()
    await p.locator('select[name=variant_id]').selectOption({ index: 1 })
    await p.locator('input[name=price]').fill('40000')
    await p.locator('input[name=delivery]').fill('50')
    await p.getByText('Save changes').click()
    await p.locator('.ok').waitFor()
    await admin.reload()
    await admin.getByRole('button', { name: 'Offers', exact: true }).click()
    await approve()
    await p.reload()
    await p.locator('.offerline .good').first().waitFor()
    console.log('PASS registration, store review, vendor submission and admin publication')
    assert.deepEqual(errors, [])
  } catch (e) {
    if (p && !p.isClosed()) console.error(errors, (await p.locator('body').innerText()).slice(-400))
    throw e
  } finally {
    await browser.close()
  }
}
test().catch((e) => {
  console.error(e)
  process.exitCode = 1
})
