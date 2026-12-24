import {languageFromCookie, metadata, translate} from './i18n.mjs'
import compression from 'compression'
import {menuCache} from './menu-cache.mjs'
import express from 'express'
import { Readable } from 'node:stream'
import { readFileSync } from 'node:fs'
import { render } from './dist/server/entry-server.js'
import { head, safeJson, esc } from './seo.mjs'
const app = express()
const api = (process.env.API_URL || 'http://127.0.0.1:8010').replace(/\/$/, '') + '/api/v1'
const base = new URL(process.env.SITE_URL || 'http://localhost:8080').origin
const html = readFileSync('dist/index.html', 'utf8')
const fail = (status) => {
  throw Object.assign(new Error('Upstream or route error'), { status })
}
async function get(path, params = {}) {
  const res = await fetch(api + path + '?' + new URLSearchParams(params), {
    signal: AbortSignal.timeout(6500),
    headers: { Accept: 'application/json' },
  })
  if (!res.ok) fail([404, 422].includes(res.status) ? res.status : 503)
  return res.json()
}
const navigation = menuCache(() => get('/menu'))
const compress = compression({threshold: 1024, level: 4})
app.disable('x-powered-by')
app.enable('strict routing')
app.enable('case sensitive routing')
app.use((req, res, next) => {
  res.set({
    'X-Content-Type-Options': 'nosniff',
    'Referrer-Policy': 'strict-origin-when-cross-origin',
    'Content-Security-Policy':
      "default-src 'self'; img-src 'self' blob: https:; script-src 'self'; style-src 'self' 'unsafe-inline'; object-src 'none'; frame-ancestors 'none'; base-uri 'none'",
  })
  next()
})
app.use(
  '/assets', compress,
  express.static('dist/assets', {
    index: false,
    redirect: false,
    immutable: true, maxAge: '1y',
    setHeaders: (res, file) => {
      if (file.endsWith('.html')) res.set('X-Robots-Tag', 'noindex')
    },
  }),
)
app.use('/panel-api', express.json({ limit: '256kb' }), express.raw({ type: 'multipart/form-data', limit: '48mb' }), async (req, res) => {
  if (!/^\/(?:[a-z]+(?:-[a-z]+)*|finance\/(?:review|withdraw))$/.test(req.path) || !['GET', 'POST'].includes(req.method)) fail(404)
  const headers = { Accept: 'application/json', Cookie: req.get('cookie') || '' }
  if (req.method === 'POST') {
    if ((!req.is('application/json') && !(['/product','/store','/profile','/store-page'].includes(req.path) && req.is('multipart/form-data'))) || !req.get('X-CSRF-TOKEN'))
      return res.status(419).json({ message: 'Missing session token.' })
    headers['X-CSRF-TOKEN'] = req.get('X-CSRF-TOKEN')
    headers['Content-Type'] = req.get('content-type')
  }
  const params = new URLSearchParams()
  if (req.method === 'GET') {
    for (const key of ['tab','q','section','template','coupon_status','order_status','page','per_page','id','merge_source','payments_page','accounts_page','clicks_page','conversions_page','postings_page','wallets_page','ledger_page','withdrawals_page','events_page','couriers_page'])
      if (typeof req.query[key] === 'string') params.set(key, req.query[key])
  }
  const upstream = await fetch(new URL('/panel-api' + req.path + '?' + params, api), {
    method: req.method,
    headers,
    body: req.method === 'POST' ? (Buffer.isBuffer(req.body) ? req.body : JSON.stringify(req.body)) : undefined,
    redirect: 'manual',
    signal: AbortSignal.timeout(['/product','/csv-import','/csv-download'].includes(req.path) ? 120000 : 15000),
  })
  if (upstream.ok && req.method === 'POST' && ['/brand','/moderate','/store','/profile','/store-page','/vendor','/product','/category','/csv-import'].includes(req.path)) navigation.clear()
  for (const cookie of upstream.headers.getSetCookie()) res.append('Set-Cookie', cookie)
  res.set({ 'Cache-Control': 'private, no-store', 'X-Robots-Tag': 'noindex, nofollow' })
  if (req.path === '/csv-download' && upstream.ok && upstream.headers.get('content-type')?.includes('text/csv')) {
    res.set('Content-Type', upstream.headers.get('content-type')); res.set('Content-Disposition', upstream.headers.get('content-disposition') || 'attachment; filename=export.csv');
    return Readable.fromWeb(upstream.body).on('error',()=>res.destroy()).pipe(res);
  }
  if (!upstream.headers.get('content-type')?.includes('application/json'))
    return res.status(503).json({ message: 'Cannot reach the panel API.' })
  return res.status(upstream.status).json(await upstream.json())
})
for (const alias of ['/account', '/user', '/account/', '/user/'])
  app.get(alias, (_, res) => res.redirect('/customer'))
for (const role of ['admin', 'customer', 'vendor']) {
  app.get(['/' + role, '/' + role + '/', '/' + role + '/login'], (req, res) => {
    const lang = languageFromCookie(req.headers.cookie)
    const title = translate(lang,role[0].toUpperCase() + role.slice(1) + ' panel')+' | CostBD'
    res.vary('Cookie').set('Content-Language',lang+'-BD')
    res.set({ 'Cache-Control': 'private, no-store', 'X-Robots-Tag': 'noindex, nofollow' }).send(
      html
        .replace('lang="en-BD"', 'lang="'+lang+'-BD"')
        .replace('<!--meta-->', '<title>' + title + '</title><meta name="robots" content="noindex,nofollow">')
        .replace('<!--app-->', '<noscript>Enable JavaScript to sign in to CostBD.</noscript>')
        .replace(
          '<!--data-->',
          '<script type="application/json" id="data">' + safeJson({ role, lang }) + '</script>',
        ),
    )
  })
}

app.use('/uploads', express.static('/var/www/uploads', { index: false, redirect: false, maxAge: '1h' }))
app.use('/images', express.static('public/images', { index: false, redirect: false, maxAge: '1d' }))
app.use(express.static('public', { index: false, redirect: false }))
app.get('/saved-data/:sku', async (req, res) => {
  const data = await get('/products', { sku: req.params.sku, limit: 1 })
  if (!data.items.length) fail(404)
  res.set({ 'Cache-Control': 'no-store', 'X-Robots-Tag': 'noindex' }).json(data.items[0])
})
app.get('/healthz', async (req, res) => {
  await get('/menu')
  res.send('ok')
})
app.get('/robots.txt', async (req, res) => {
  const { demo } = await get('/menu')
  res
    .type('text')
    .send(
      'User-agent: *\nDisallow: /go/\nDisallow: /saved\n' +
        (demo ? '' : 'Sitemap: ' + base + '/sitemap.xml\n'),
    )
})
app.get('/sitemap.xml', compress, async (req, res) => {
  const menu = await get('/menu')
  const catalog = menu.demo ? null : await get('/sitemap')
  const paths = menu.demo
    ? []
    : [
        '/',
        '/products',
        '/deals',
        '/stores',
        ...menu.categories.map((c) => '/category/' + c.slug),
        ...menu.stores.map((s) => '/store/' + s.slug),
        ...catalog.slugs.map(s => '/product/' + encodeURIComponent(s)),
        ...(catalog.variants || []).map(v => '/product/' + encodeURIComponent(v.slug) + '?sku=' + encodeURIComponent(v.sku)),
      ]
  res
    .type('application/xml')
    .send(
      '<?xml version="1.0" encoding="UTF-8"?><urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' +
        paths.map((p) => '<url><loc>' + esc(base + p) + '</loc></url>').join('') +
        '</urlset>',
    )
})
app.get('/api/v1/publisher-go/:code', async (req,res)=>{
  const {code}=req.params
  if (!/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/i.test(code)) fail(404)
  const result=await fetch(api+'/publisher-go/'+code,{redirect:'manual',signal:AbortSignal.timeout(6000)})
  const target=result.headers.get('location')
  if(result.status!==302 || !target || new URL(target).protocol!=='https:') fail(404)
  res.set({'Cache-Control':'no-store','X-Robots-Tag':'noindex, nofollow'}).redirect(target)
})
app.get('/go/:id', async (req, res) => {
  if (!/^\d+$/.test(req.params.id)) fail(404)
  const upstream = await fetch(api + '/go/' + req.params.id, {
    redirect: 'manual',
    signal: AbortSignal.timeout(6000),
  })
  if (upstream.status !== 302) fail(404)
  res
    .set({ 'Cache-Control': 'no-store', 'X-Robots-Tag': 'noindex' })
    .redirect(upstream.headers.get('location'))
})
app.get(
  ['/', '/deals', '/products', '/category/:category', '/stores', '/store/:store', '/product/:slug', '/saved'],
  compress, async (req, res) => {
    const menu = await navigation.read()
    const { category, store, slug } = req.params
    const path = req.path
    if ([category, store, slug].some((value) => value && !/^[a-z0-9-]+$/.test(value))) fail(404)
    const params = Object.fromEntries(
      Object.entries(req.query).filter(
        ([k, v]) => ['page', 'sort', 'q', 'sku', 'brand', ...(store ? ['category','min_price','max_price','deals'] : [])].includes(k) && typeof v === 'string' && v,
      ),
    )
    const lang = languageFromCookie(req.headers.cookie)
    res.vary('Cookie').set('Content-Language',lang+'-BD')
    const props = {
      lang,
      path,
      canonical: path,
      menu,
      params,
      title: 'Compare prices & find deals in Bangladesh | CostBD',
      description:
        'Compare store prices, check delivery fees and follow price changes on phones, laptops, audio and more in Bangladesh.',
    }
    if (slug) {
      props.detail = await get('/products/' + encodeURIComponent(slug), params.sku ? { sku: params.sku } : {})
      const { product, selected, variants } = props.detail
      props.title = product.meta_title || product.name + ' ' + selected.label + ' price in Bangladesh | CostBD'
      props.description = product.meta_description || product.description + ' ' + selected.label + '.'
      props.canonical='/product/'+encodeURIComponent(product.slug)
      if (selected.sku !== variants[0].sku) props.canonical += '?sku=' + encodeURIComponent(selected.sku)
    } else if (path === '/') {
      Object.assign(props, await get('/home'))
      props.coupons = await get('/coupons')
    } else {
      const cat = menu.categories.find((c) => c.slug === category),
        shop = menu.stores.find((s) => s.slug === store)
      if ((category && !cat) || (store && !shop)) fail(404)
      if (shop) props.shop = {...shop,...await get('/stores/'+encodeURIComponent(shop.slug)+'/page')}
      props.heading =
        cat?.name ||
        shop?.name ||
        { '/stores': 'All stores', '/deals': 'Today’s deals', '/saved': 'Saved products' }[path] ||
        (params.q ? 'Results for “' + params.q + '”' : 'All products')
      props.title = props.heading + ' | CostBD Bangladesh'
      props.description =
        'Explore ' +
        props.heading +
        ' on CostBD. Compare current prices, stock and delivery charges from stores across Bangladesh.'
      props.noindex = !!(params.q || params.brand || params.sku || params.sort || params.category || params.min_price || params.max_price || params.deals || path === '/saved')
      if (!['/stores', '/saved'].includes(path)) {
        props.list = await get('/products', {
          ...params,
          ...(category ? { category } : {}),
          ...(store ? { store } : {}),
          ...(path === '/deals' ? { deals: 1 } : {}),
        })
        if (!props.list.total && path !== '/deals') props.noindex = true
        if (props.list.page > props.list.pages) fail(404)
        if (props.list.page > 1) {
          props.canonical += '?page=' + props.list.page
          props.title += ' · Page ' + props.list.page
        }
      }
    }
    if (store) props.coupons = await get('/coupons', {store})
    if (path === '/deals') {
      props.coupons = await get('/coupons')
      if (!props.coupons.length && !props.list.total) props.noindex = true
    }
    res.set('Cache-Control', 'no-store').send(
      html
        .replace('lang="en-BD"', 'lang="'+lang+'-BD"')
        .replace('<!--meta-->', () => head(metadata(props,lang), base))
        .replace('<!--app-->', () => render(props))
        .replace(
          '<!--data-->',
          () => '<script type="application/json" id="data">' + safeJson(props) + '</script>',
        ),
    )
  },
)
app.use((req, res) => fail(404))
app.use((err, req, res, next) => {
  const status = [404, 422].includes(err.status) ? err.status : 503
  if (status === 503) console.error(err)
  res
    .status(status)
    .set('X-Robots-Tag', 'noindex')
    .send(
      '<!doctype html><meta name="viewport" content="width=device-width"><title>CostBD</title><main style="margin:12% auto;max-width:36rem;font:18px system-ui;color:#11283a"><a href="/" style="color:#008655">CostBD</a><h1>' +
        (status === 404
          ? 'Page not found'
          : status === 422
            ? 'Please check your search'
            : 'Catalogue temporarily unavailable') +
        '</h1><a href="/products">Return to products</a></main>',
    )
})
app.listen(Number(process.env.PORT || 8080), '0.0.0.0')
