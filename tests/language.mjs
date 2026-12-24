import assert from 'node:assert/strict'
const base = process.env.BASE_URL || 'http://127.0.0.1:8080'
const check = async (path, language, phrase) => {
  const res = await fetch(base + path, {headers:{Cookie:'costbd_lang='+language}})
  assert.equal(res.status, 200, path)
  assert.equal(res.headers.get('content-language'),language+'-BD')
  assert.match(res.headers.get('vary'),/cookie/i)
  const html=await res.text()
  assert.ok(html.includes('lang="'+language+'-BD"'))
  assert.ok(html.includes(phrase),path+' missing '+phrase)
}
await Promise.all([
  check('/','bn','একবার খুঁজুন।'), check('/','en','One search.'),
  check('/products?q='+encodeURIComponent('আইফোন ২৫৬'),'bn','APPLE-IPHONE-13-PRO-2'),
  check('/product/apple-iphone-13-pro','bn','দোকানভিত্তিক দাম'),
  check('/vendor','bn','বিক্রেতা প্যানেল'),check('/admin','bn','অ্যাডমিন প্যানেল'),
  check('/customer','bn','ক্রেতা প্যানেল')
])
console.log('PASS language isolation, server rendering, panel titles and Bangla search')
