import test from 'node:test'
import assert from 'node:assert/strict'
import {digitsFor,languageFromCookie,translate,metadata,pageHeading} from '../i18n.mjs'
import {head} from '../seo.mjs'

test('only the exact language preference opts into Bangla',()=>{
  assert.equal(languageFromCookie(),'en')
  assert.equal(languageFromCookie('costbd_lang=bn; a=b'),'bn')
  assert.equal(languageFromCookie('a=b; costbd_lang=bn'),'bn')
  assert.equal(languageFromCookie('other_costbd_lang=bn'),'en')
  assert.equal(languageFromCookie('costbd_lang=bn-en'),'en')
})
test('display digits and translation fallback preserve unknown labels',()=>{
  assert.equal(digitsFor('bn','৳1,234.50'),'৳১,২৩৪.৫০')
  assert.equal(digitsFor('en',23),23)
  assert.equal(translate('bn','Phones'),'ফোন')
  assert.equal(translate('bn','My Shop 123'),'My Shop 123')
  assert.equal(translate('bn','constructor'),'constructor')
  assert.equal(translate('en','Security'),'Security')
})
test('Bangla metadata keeps canonical links and merchant names intact',()=>{
  const page={lang:'bn',heading:'Phones',path:'/store/phones',menu:{demo:false},canonical:'/store/phones?page=2',list:{page:2,pages:2}}
  assert.equal(pageHeading(page,'bn'),'Phones')
  const html=head(metadata(page,'bn'),'https://costbd.com')
  assert.match(html,/bn_BD/)
  assert.match(html,/পৃষ্ঠা ২/)
  assert.match(html,/phones\?page=2/)
  assert.equal(metadata(page,'en'),page)
})
test('search input stays escaped in translated metadata',()=>{
  const props={lang:'bn',path:'/products',menu:{demo:false},heading:'Search',params:{q:'</title><img>'},noindex:true}
  const html=head(metadata(props,'bn'),'https://costbd.com')
  assert.ok(html.includes('অনুসন্ধানের ফলাফল'))
  assert.ok(!html.includes('<img>'))
})
