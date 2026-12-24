import test from 'node:test'
import assert from 'node:assert/strict'
import { head, safeJson } from '../seo.mjs'
const props = {
  title: 'CostBD',
  description: 'Demo',
  menu: { demo: true },
  path: '/product/phone',
  detail: {
    product: { name: 'Phone', brand: 'Brand', image: '/img.webp' },
    selected: { sku: 'P-1', label: 'Blue' },
    offers: [{ price_minor: 3999900 }, { price_minor: 4005000 }],
  },
}
test('demo offers excluded from indexing and price markup', () => {
  const tags = head(props, 'https://costbd.com')
  assert.match(tags, /noindex,follow/)
  assert.doesNotMatch(tags, /AggregateOffer/)
})
test('real prices in BDT and canonical URLs', () => {
  const tags = head({ ...props, menu: { demo: false } }, 'https://costbd.com')
  assert.match(tags, /"lowPrice":39999/)
  assert.match(tags, /"highPrice":40050/)
  assert.match(tags, /"offerCount":2/)
  assert.match(tags, /canonical" href="https:\/\/costbd.com\/product\/phone"/)
})
test('unsafe markup cannot break out of metadata or hydration payload', () => {
  const input = '</script><img src=x>'
  assert.ok(!head({ ...props, title: input }, 'https://costbd.com').includes('<img'))
  assert.ok(!safeJson(input).includes('<'))
  assert.equal(JSON.parse(safeJson(input)), input)
})

test('canonical pagination remains separate from the route', () => {
  const tags = head({path:'/products',canonical:'/products?page=2',title:'List',heading:'Products',
    menu:{demo:false},description:'Prices',list:{page:2,pages:3,items:[{name:'Phone',label:'256',slug:'phone',sku:'P-2'}]}},'https://costbd.com')
  assert.match(tags,/canonical" href="https:\/\/costbd.com\/products\?page=2"/)
  assert.match(tags,/prev" href="https:\/\/costbd.com\/products"/)
  assert.match(tags,/next" href="https:\/\/costbd.com\/products\?page=3"/)
  assert.match(tags,/ItemList/)
  assert.match(tags,/BreadcrumbList/)
})
test('variant social URLs and breadcrumbs escape untrusted characters', () => {
  const detail = {...props.detail, product:{...props.detail.product,category_slug:'phones',category:'</script><a>'}}
  const tags=head({...props,detail,menu:{demo:false},canonical:'/product/phone?sku=P-1'},'https://costbd.com')
  assert.ok(tags.includes('og:url" content="https://costbd.com/product/phone?sku=P-1"'))
  assert.ok(tags.includes('twitter:image'))
  assert.ok(!tags.includes('</script><a>'))
  const blocks=[...tags.matchAll(/<script type="application\/ld\+json">(.*?)<\/script>/g)].map(m=>JSON.parse(m[1]))
  assert.equal(blocks[1].itemListElement.length,3)
})
