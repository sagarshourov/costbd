// Run against a fresh seeded demo. Uses an unsaved sample cart and tests responsive layouts.
const { chromium } = require('playwright')
const assert = require('node:assert/strict')
const base = process.env.BASE_URL || 'http://127.0.0.1:8080'
const button = (p, name) => p.getByRole('button', { name, exact: true }).first().click()
async function main() {
  assert.equal((await (await fetch(base + '/panel-api/session')).json()).demo, true)
  const browser = await chromium.launch({
    executablePath: process.env.CHROME_PATH || undefined,
    args: ['--no-sandbox'],
  })
  const errors = []
  async function signIn(role) {
    const p = await browser.newPage()
    p.setDefaultTimeout(8000)
    p.on('pageerror', (e) => errors.push(e.message))
    await p.goto(base + '/' + role)
    await p.fill('[name=password]', process.env['DEMO_' + role.toUpperCase() + '_PASSWORD'])
    await button(p, 'Sign in')
    await p.locator('.metrics').waitFor()
    return p
  }
  try {
    async function layout(p, name) {
      for (const width of [1280, 360]) {
        for (const lang of ['en', 'bn']) {
          if (lang === 'bn') await p.locator('.language-choice').first().click()
          await p.setViewportSize({ width, height: 900 })
          if (name === 'checkout') {
            if (await p.locator('#cart-popover').isHidden()) await p.locator('.cart-toggle').click()
            await p.locator('#cart-popover').waitFor()
            const box = await p.locator('#cart-popover').boundingBox()
            assert.ok(box.x >= -1 && box.x + box.width <= width + 1 && box.y + box.height <= 900)
          }
          await p.evaluate(async () => {
            await document.fonts.ready
            await Promise.all(
              document
                .getAnimations()
                .filter((a) => a.transitionProperty === 'transform')
                .map((a) => a.finished.catch(() => {})),
            )
          })
          assert.equal(await p.locator('html').getAttribute('lang'), lang + '-BD')
          const clipped = await p.evaluate(() => {
            const root = document.documentElement
            return [root, ...document.querySelectorAll('.module,.checkout-grid,.basket form,.module form')]
              .filter(
                (e) => e.scrollWidth > e.clientWidth + 2 || (e !== root && e.scrollHeight > e.clientHeight + 2),
              )
              .map((e) => [e.className, e.scrollWidth, e.clientWidth, e.scrollHeight, e.clientHeight])
          })
          console.log(name, width, lang, clipped)
          assert.deepEqual(clipped, [])
          if (process.env.UI_CAPTURE)
            await p.screenshot({ path: process.env.UI_CAPTURE + name + width + lang + '.png' })
          if (lang === 'bn') await p.locator('.language-choice').first().click()
        }
      }
      await p.setViewportSize({ width: 1280, height: 900 })
    }
    for (const [role, tabs] of Object.entries({
      customer: ['Orders', 'Notifications'],
      vendor: ['Finance', 'Security'],
      admin: ['Finance', 'Payments', 'Affiliate', 'Publishers', 'Couriers', 'Deals'],
    })) {
      const p = await signIn(role)
      for (const tab of tabs) {
        await button(p, tab)
        await p.waitForLoadState('networkidle')
        await p.locator('.module').waitFor()
        if (tab === 'Orders') await p.locator('.blank').waitFor()
        if (tab === 'Payments') {
          await p.getByText('bKash', { exact: true }).click()
          await p.locator('input[type=tel]').waitFor()
        }
        if (tab === 'Deals') {
          await button(p, 'Next')
          await p.locator('.module input[type=search]').fill('Apple')
          await button(p, 'Edit deal')
          await p.locator('.deal-editor').waitFor()
        }
        await layout(p, role + tab)
        if (tab === 'Notifications' && (await p.locator('.module article button').count())) {
          await button(p, 'Mark read')
          await p.locator('.module .badge').first().waitFor()
        }
        if (tab === 'Payments') {
          const phone = p.locator('input[type=tel]')
          await phone.fill('012')
          assert.equal(await phone.evaluate((e) => e.validity.valid), false)
          await p.getByText('bKash', { exact: true }).click()
          await button(p, 'Save methods')
          await p.getByText('Saved', { exact: true }).last().waitFor()
        }
        if (tab === 'Couriers') {
          await p.getByPlaceholder('Courier name').fill('Layout courier')
          await button(p, 'Save courier')
          await button(p, 'Edit')
          assert.equal(await p.getByPlaceholder('Courier name').inputValue(), 'Layout courier')
          await button(p, 'New courier')
          assert.equal(await p.getByPlaceholder('Courier name').inputValue(), '')
        }
      }
      if (role === 'customer') {
        await p.goto(base + '/saved', { waitUntil: 'networkidle' })
        const top = () => p.locator('main').evaluate((e) => e.getBoundingClientRect().top)
        const initial = await top()
        const toggle = p.locator('header .cart-toggle')
        await toggle.click()
        await p.locator('#cart-popover').waitFor()
        assert.equal(await top(), initial)
        await p.keyboard.press('Escape')
        await p.locator('#cart-popover').waitFor({ state: 'hidden' })
        await toggle.click()
        await p.locator('header input[type=search]').click()
        await p.locator('#cart-popover').waitFor({ state: 'hidden' })
        await p.evaluate(() =>
          window.dispatchEvent(
            new CustomEvent('costbd-add', {
              detail: {
                name: 'Apple HomePod mini',
                store: 'Gadget Bay',
                quantity: 4,
                offer_id: 1,
                price_minor: 6565500,
                delivery_minor: 0,
              },
            }),
          ),
        )
        await p.getByLabel('Quantity').fill('3')
        await p.getByRole('button', { name: 'Place order' }).waitFor()
        await layout(p, 'checkout')
        await toggle.click()
        await p.locator('.cart-close').click()
        await toggle.click()
        await p.locator('.basket a[href="/customer#orders"]').click()
        await p.locator('.module .blank').waitFor()
      }
      await p.close()
    }
    assert.deepEqual(errors, [])
  } finally {
    await browser.close()
  }
}
main().catch((e) => {
  console.error(e)
  process.exitCode = 1
})
