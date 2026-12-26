import {productLink} from './product-link.mjs'
import {translate} from './i18n.mjs'
export const safeJson = (data) =>
  JSON.stringify(data).replaceAll('<', '\\u003c').replaceAll('>', '\\u003e').replaceAll('&', '\\u0026')
export const esc = (value) =>
  String(value)
    .replaceAll('&', '&amp;')
    .replaceAll('<', '&lt;')
    .replaceAll('>', '&gt;')
    .replaceAll('"', '&quot;')
export function head({ title, description, path, canonical = path, detail, noindex, list, heading, lang = "en" }, base) {
  const url = base + canonical
  const imageUrl = path => /^https:\/\//i.test(path) ? path : /^\/(?!\/)/.test(path) ? base + path : null
  const photos = detail ? [...new Set([detail.product.image,...(detail.product.gallery||[])].map(imageUrl).filter(Boolean))] : []
  const image = imageUrl(detail?.share_image) || photos[0] || imageUrl('/skin/scene0.webp')
  const alt = detail ? productMeta(detail).heading : heading || 'CostBD' 
  const extra = []
  const json = obj => '<script type="application/ld+json">' + safeJson(obj) + '</script>'
  const crumbs = [[translate(lang,'Home'), base + '/']]
  if (detail?.product.category_slug) {
    crumbs.push([translate(lang,detail.product.category), base + '/category/' + encodeURIComponent(detail.product.category_slug)])
    crumbs.push([detail.product.name, url])
  } else if (heading && !noindex) crumbs.push([heading, url])
  if (crumbs.length > 1 && !noindex) {
    extra.push(json({'@context':'https://schema.org','@type':'BreadcrumbList',
      itemListElement: crumbs.map(([name,item],i)=>({'@type':'ListItem',position:i+1,name,item}))}))
  }
  if (heading && list?.items?.length && !noindex) {
    extra.push(json({'@context':'https://schema.org','@type':'ItemList',name:heading,url,
      itemListElement:list.items.map((row,i)=>({'@type':'ListItem',position:i+1,
        name:row.name+' '+row.label,url:base+productLink(row)}))}))
  }
  if (list && heading && !noindex) {
    const pageUrl = n => esc(base + path + (n > 1 ? '?page=' + n : ''))
    if (list.page > 1) extra.push('<link rel="prev" href="'+pageUrl(list.page-1)+'">')
    if (list.page < list.pages) extra.push('<link rel="next" href="'+pageUrl(list.page+1)+'">')
  }
  extra.push('<meta property="og:locale" content="'+(lang==='bn'?'bn_BD':'en_BD')+'"><meta property="og:site_name" content="CostBD">',
    '<meta name="twitter:card" content="'+'summary_large_image'+'">',
    '<meta name="twitter:title" content="'+esc(title)+'">',
    '<meta name="twitter:description" content="'+esc(description)+'">')
  extra.push('<meta name="twitter:image" content="'+esc(image)+'"><meta name="twitter:image:alt" content="'+esc(alt)+'">',
    '<meta property="og:image:alt" content="'+esc(alt)+'"><meta property="og:image:secure_url" content="'+esc(image)+'">')
  if (image.startsWith(base+'/share/')) extra.push('<meta property="og:image:type" content="image/jpeg"><meta property="og:image:width" content="1200"><meta property="og:image:height" content="630">')
  const d = detail
  const schema = { '@context': 'https://schema.org', '@type': 'WebSite', name: 'CostBD', url: base + '/' }
  if (d) {
    const { product, selected, offers } = d
    Object.assign(schema, {
      '@type': 'Product',
      name: alt,
      sku: selected.sku,
      url,
      ...(photos.length?{image:photos}:{}),
      description,
      brand: { '@type': 'Brand', name: product.brand },
    })
    if (offers.some(o=>o.price_minor>0)) {
      const prices = offers.filter(o=>o.price_minor>0).map((o) => o.price_minor / 100)
      extra.push('<meta property="product:price:amount" content="'+Math.min(...prices)+'"><meta property="product:price:currency" content="BDT">')
      schema.offers = {
        '@type': 'AggregateOffer',
        priceCurrency: 'BDT',
        lowPrice: Math.min(...prices),
        highPrice: Math.max(...prices),
        offerCount: prices.length,
      }
    }
  }
  return (
    (noindex?'':'<meta name="googlebot" content="max-image-preview:large">') + '<title>' +
    esc(title) +
    '</title><meta name="description" content="' +
    esc(description) +
    '"><meta name="robots" content="' +
    (noindex ? 'noindex,follow' : 'index,follow') +
    '"><link rel="canonical" href="' +
    esc(url) +
    '">' +
    '<meta property="og:title" content="' +
    esc(title) +
    '"><meta property="og:description" content="' +
    esc(description) +
    '"><meta property="og:url" content="' +
    esc(url) +
    '"><meta property="og:type" content="' +
    (d ? 'product' : 'website') +
    '">' +
    '<meta property="og:image" content="' + esc(image) + '">' +
    (d || path === '/' ? json(schema) : '') + extra.join('')
  )
}
export function productMeta({product,selected}) {
  const clean=v=>String(v??'').replace(/<[^>]*>/g,'').replace(/\s+/g,' ').trim()
  const key=v=>v.toLowerCase().replace(/[^\p{L}\p{N}]/gu,'')
  const name=clean(product.name),label=clean(selected.label),copy=clean(product.description)
  const heading=key(name).includes(key(label))||['default','regular','standard'].includes(key(label))?name:name+' '+label
  return {heading,title:clean(product.meta_title)||heading+' Price in Bangladesh | CostBD',
    description:clean(product.meta_description)||([...copy].length>=50?[...copy].slice(0,160).join(''):'Compare '+heading+' prices in Bangladesh. Check store offers, availability and delivery charges on CostBD.')}
}
