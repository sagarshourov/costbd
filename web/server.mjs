import {popularBrands} from './home-rails.mjs'
import {languageFromCookie, metadata, translate} from './i18n.mjs'
import compression from 'compression'
import {menuCache} from './menu-cache.mjs'
import express from 'express'
import { Readable } from 'node:stream'
import { readFileSync } from 'node:fs'
import { render } from './dist/server/entry-server.js'
import { productMeta, head, safeJson, esc } from './seo.mjs'
import {policyPaths,policyProps} from './policy.mjs'
const loading=readFileSync('loading.html','utf8')
const app = express()
app.get('/boot.css',(_,res)=>res.sendFile('boot.css',{root:'public'}))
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
    if ((!req.is('application/json') && !(['/product','/store','/profile','/store-page','/brand'].includes(req.path) && req.is('multipart/form-data'))) || !req.get('X-CSRF-TOKEN'))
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
  if (upstream.ok && req.method === 'POST' && ['/footer-settings','/brand','/moderate','/store','/profile','/store-page','/vendor','/product','/category','/csv-import'].includes(req.path)) navigation.clear()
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
        .replace('<!--app-->', loading+'<noscript>Enable JavaScript to sign in to CostBD.</noscript>')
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
app.post('/newsletter',express.json({limit:'2kb'}),async (req,res)=>{
  if(!req.is('application/json')) return res.sendStatus(415)
  const response=await fetch(api+'/newsletter',{method:'POST',headers:{'Content-Type':'application/json',Accept:'application/json'},
    body:JSON.stringify({email:req.body?.email}),signal:AbortSignal.timeout(6500)})
  res.set('Cache-Control','no-store').status(response.status).json({ok:response.ok})
})
app.get('/healthz', async (req, res) => {
  await get('/menu')
  res.send('ok')
})
app.get('/robots.txt', async (req, res) => {
  res
    .type('text')
    .send(
      'User-agent: *\nDisallow: /saved\n' +
        'Sitemap: ' + base + '/sitemap.xml\n',
    )
})
app.get('/sitemap.xml', compress, async (req, res) => {
  const menu = await get('/menu')
  const catalog = await get('/sitemap')
  const paths = [
        '/',
        ...policyPaths,
        '/products',
        '/deals',
        '/stores',
        '/brands',
        ...(await get('/brands')).filter(b=>b.product_count>0).map(b=>'/brand/'+encodeURIComponent(b.slug)),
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
async function visit(req,res,endpoint) {
  res.set({'Cache-Control':'private, no-store','X-Robots-Tag':'noindex, nofollow'})
  if(!endpoint) return res.status(404).end()
  const result=await fetch(api+endpoint,{
    method:req.method,redirect:'manual',signal:AbortSignal.timeout(10000),
    headers:{Accept:'application/json'}
  })
  const target=result.headers.get('location')
  await result.body?.cancel()
  if(result.status===429) return res.status(429).end()
  if(result.status>=500) return res.status(503).end()
  if(result.status!==302 || !target?.startsWith('https://') || !URL.canParse(target) ||
      new URL(target).username || new URL(target).password || target.includes('\\')) return res.status(404).end()
  res.status(302).set('Location',target).end()
}
app.get(['/go/p/:code','/api/v1/publisher-go/:code'],(req,res)=>{
  const {code}=req.params
  return visit(req,res,/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/i.test(code)?'/publisher-go/'+code:null)
})
app.get(['/go/:id','/api/v1/go/:id'],(req,res)=>{
  const {id}=req.params
  return visit(req,res,/^[1-9][0-9]{0,17}$/.test(id)?'/go/'+id:null)
})
app.get(policyPaths,compress,(req,res)=>{
  const lang=languageFromCookie(req.headers.cookie)
  const props=policyProps(req.path,lang)
  res.vary('Cookie').set('Content-Language',lang+'-BD').send(html.replace('lang="en-BD"','lang="'+lang+'-BD"')
    .replace('<!--meta-->',()=>head(metadata(props,lang),base)).replace('<!--app-->',()=>render(props))
    .replace('<!--data-->',()=>'<script type="application/json" id="data">'+safeJson(props)+'</script>'))
})
app.get(
  ['/', '/deals', '/products', '/brands', '/brand/:brandSlug', '/category/:category', '/stores', '/store/:store', '/product/:slug', '/saved'],
  compress, async (req, res) => {
    const menu = await navigation.read()
    const { category, store, slug, brandSlug } = req.params
    const path = req.path
    if ([category, store, slug, brandSlug].some((value) => value && !/^[a-z0-9-]+$/.test(value))) fail(404)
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
      links: Object.fromEntries(['facebook','youtube','instagram','tiktok'].map(key=>[key,process.env[key.toUpperCase()+'_URL']]).filter(([,url])=>url?.startsWith('https://'))),
      menu,
      params,
      title: 'Compare prices & find deals in Bangladesh | CostBD',
      description:
        'Compare store prices, check delivery fees and follow price changes on phones, laptops, audio and more in Bangladesh.',
    }
    if (slug) {
      props.detail = await get('/products/' + encodeURIComponent(slug), params.sku ? { sku: params.sku } : {})
      const { product, selected, variants } = props.detail
      Object.assign(props,productMeta(props.detail))
      props.canonical='/product/'+encodeURIComponent(product.slug)
      if (selected.sku !== variants[0].sku) props.canonical += '?sku=' + encodeURIComponent(selected.sku)
      if ((/-csv-[0-9a-f]{20}$/.test(slug) && slug!==product.slug) ||
          (/^CSV-[0-9a-f]{64}$/i.test(params.sku||'') && params.sku!==selected.sku) ||
          (params.sku && params.sku===variants[0].sku)) {
        const extras=new URL(req.originalUrl,'http://localhost').searchParams
        extras.delete('sku')
        return res.redirect(301,props.canonical+(extras.size?(props.canonical.includes('?')?'&':'?')+extras.toString():''))
      }
    } else if (path === '/brands') {
      props.directory = await get('/brands')
      props.heading = 'All brands'
      props.title = 'All brands A–Z | CostBD Bangladesh'
      props.description = 'Browse brands in Bangladesh, find products and compare current store prices on CostBD.'
    } else if (path === '/') {
      const home=await get('/home')
      Object.assign(props,home)
      if(!home.layout){
        const [coupons,brands]=await Promise.all([get('/coupons').catch(()=>[]),get('/brands').catch(()=>[])])
        Object.assign(props,{coupons,topBrands:popularBrands(brands)})
      }
    } else {
      const cat = menu.categories.find((c) => c.slug === category),
        shop = menu.stores.find((s) => s.slug === store)
      if ((category && !cat) || (store && !shop)) fail(404)
      if (brandSlug) {
        props.brandPage = await get('/brands/'+encodeURIComponent(brandSlug))
        delete params.brand
      }
      if (shop) props.shop = {...shop,...await get('/stores/'+encodeURIComponent(shop.slug)+'/page')}
      props.heading =
        props.brandPage?.name || cat?.name ||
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
          ...(brandSlug ? { brand: props.brandPage.name } : {}),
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
