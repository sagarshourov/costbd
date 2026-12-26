import test from 'node:test'
import assert from 'node:assert/strict'
import { head, safeJson } from '../seo.mjs'
const props = {
  title: 'CostBD',
  description: 'Phone prices',
  path: '/product/phone',
  detail: {
    product: { name: 'Phone', brand: 'Brand', image: '/img.webp' },
    selected: { sku: 'P-1', label: 'Blue' },
    offers: [{ price_minor: 3999900 }, { price_minor: 4005000 }],
  },
}
test('products without offers have no price markup', () => {
  const tags = head({...props, detail:{...props.detail, offers:[]}}, 'https://costbd.com')
  assert.match(tags, /content="index,follow"/)
  assert.doesNotMatch(tags, /AggregateOffer/)
})
test('real prices in BDT and canonical URLs', () => {
  const tags = head(props, 'https://costbd.com')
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
    description:'Prices',list:{page:2,pages:3,items:[{name:'Phone',label:'256',slug:'phone',sku:'P-2'}]}},'https://costbd.com')
  assert.match(tags,/canonical" href="https:\/\/costbd.com\/products\?page=2"/)
  assert.match(tags,/prev" href="https:\/\/costbd.com\/products"/)
  assert.match(tags,/next" href="https:\/\/costbd.com\/products\?page=3"/)
  assert.match(tags,/ItemList/)
  assert.match(tags,/BreadcrumbList/)
})
test('variant social URLs and breadcrumbs escape untrusted characters', () => {
  const detail = {...props.detail, product:{...props.detail.product,category_slug:'phones',category:'</script><a>'}}
  const tags=head({...props,detail,canonical:'/product/phone?sku=P-1'},'https://costbd.com')
  assert.ok(tags.includes('og:url" content="https://costbd.com/product/phone?sku=P-1"'))
  assert.ok(tags.includes('twitter:image'))
  assert.ok(!tags.includes('</script><a>'))
  const blocks=[...tags.matchAll(/<script type="application\/ld\+json">(.*?)<\/script>/g)].map(m=>JSON.parse(m[1]))
  assert.equal(blocks[1].itemListElement.length,3)
})

test('imported HTTPS product images keep their absolute URL',()=>{
  const imported=structuredClone(props)
  imported.detail.product.image='https://images.example/mixer.webp'
  const result=head(imported,'https://costbd.example')
  assert.doesNotMatch(result,/costbd\.examplehttps:/)
  assert.match(result,/https:\/\/images.example\/mixer.webp/)
})

import {productMeta} from '../seo.mjs'
test('imported label is not repeated when generating missing SEO fields',()=>{
  const result=productMeta({product:{name:'Moto Edge 70 Pro',meta_title:' ',description:'Moto Edge 70 Pro — edge70pro'},selected:{label:'edge70pro'}})
  assert.equal(result.title,'Moto Edge 70 Pro Price in Bangladesh | CostBD')
  assert.match(result.description,/Compare Moto Edge 70 Pro prices/)
})
test('custom metadata takes priority and distinct variants remain visible',()=>{
  const result=productMeta({product:{name:'Phone',meta_title:'My title',meta_description:'My custom copy'},selected:{label:'128GB'}})
  assert.deepEqual(result,{heading:'Phone 128GB',title:'My title',description:'My custom copy'})
})
test('gallery and site fallback for absent product photos',()=>{
  const data=structuredClone(props)
  data.detail.product.image=null
  data.detail.product.gallery=['javascript:void(0)','/uploads/photo.jpg']
  assert.match(head(data,'https://costbd.com'),/og:image" content="https:\/\/costbd.com\/uploads\/photo.jpg"/)
  data.detail.product.gallery=[]
  assert.match(head(data,'https://costbd.com'),/twitter:image" content="https:\/\/costbd.com\/skin\/scene0.webp"/)
})
