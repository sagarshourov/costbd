import {translate} from './i18n.mjs'
export const safeJson = (data) =>
  JSON.stringify(data).replaceAll('<', '\\u003c').replaceAll('>', '\\u003e').replaceAll('&', '\\u0026')
export const esc = (value) =>
  String(value)
    .replaceAll('&', '&amp;')
    .replaceAll('<', '&lt;')
    .replaceAll('>', '&gt;')
    .replaceAll('"', '&quot;')
export function head({ title, description, path, canonical = path, detail, menu, noindex, list, heading, lang = "en" }, base) {
  const url = base + canonical
  const extra = []
  const json = obj => '<script type="application/ld+json">' + safeJson(obj) + '</script>'
  const crumbs = [[translate(lang,'Home'), base + '/']]
  if (detail?.product.category_slug) {
    crumbs.push([translate(lang,detail.product.category), base + '/category/' + encodeURIComponent(detail.product.category_slug)])
    crumbs.push([detail.product.name, url])
  } else if (heading && !noindex) crumbs.push([heading, url])
  if (crumbs.length > 1 && !menu.demo && !noindex) {
    extra.push(json({'@context':'https://schema.org','@type':'BreadcrumbList',
      itemListElement: crumbs.map(([name,item],i)=>({'@type':'ListItem',position:i+1,name,item}))}))
  }
  if (heading && list?.items?.length && !menu.demo && !noindex) {
    extra.push(json({'@context':'https://schema.org','@type':'ItemList',name:heading,url,
      itemListElement:list.items.map((row,i)=>({'@type':'ListItem',position:i+1,
        name:row.name+' '+row.label,url:base+'/product/'+encodeURIComponent(row.slug)+'?sku='+encodeURIComponent(row.sku)}))}))
  }
  if (list && heading && !noindex) {
    const pageUrl = n => esc(base + path + (n > 1 ? '?page=' + n : ''))
    if (list.page > 1) extra.push('<link rel="prev" href="'+pageUrl(list.page-1)+'">')
    if (list.page < list.pages) extra.push('<link rel="next" href="'+pageUrl(list.page+1)+'">')
  }
  extra.push('<meta property="og:locale" content="'+(lang==='bn'?'bn_BD':'en_BD')+'"><meta property="og:site_name" content="CostBD">',
    '<meta name="twitter:card" content="'+(detail?'summary_large_image':'summary')+'">',
    '<meta name="twitter:title" content="'+esc(title)+'">',
    '<meta name="twitter:description" content="'+esc(description)+'">')
  if (detail) extra.push('<meta name="twitter:image" content="'+esc(base + detail.product.image)+'">',
    '<meta property="og:image:alt" content="'+esc(detail.product.name)+'">')
  const d = detail
  const schema = { '@context': 'https://schema.org', '@type': 'WebSite', name: 'CostBD', url: base + '/' }
  if (d) {
    const { product, selected, offers } = d
    Object.assign(schema, {
      '@type': 'Product',
      name: product.name + ' ' + selected.label,
      sku: selected.sku,
      url,
      image: Array.from(new Set([product.image,...(product.gallery||[])])).map(url=>base+url),
      description,
      brand: { '@type': 'Brand', name: product.brand },
    })
    if (!menu.demo && offers.length) {
      const prices = offers.map((o) => o.price_minor / 100)
      schema.offers = {
        '@type': 'AggregateOffer',
        priceCurrency: 'BDT',
        lowPrice: Math.min(...prices),
        highPrice: Math.max(...prices),
        offerCount: offers.length,
      }
    }
  }
  return (
    '<title>' +
    esc(title) +
    '</title><meta name="description" content="' +
    esc(description) +
    '"><meta name="robots" content="' +
    (noindex || menu.demo ? 'noindex,follow' : 'index,follow') +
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
    (d ? '<meta property="og:image" content="' + esc(base + d.product.image) + '">' : '') +
    (d || path === '/' ? json(schema) : '') + extra.join('')
  )
}
