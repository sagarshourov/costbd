// Run only against a fresh disposable demo. Creates sample listings, orders and returns.
const {chromium}=require('playwright')
const assert=require('node:assert/strict')
const base=process.env.BASE_URL || 'http://127.0.0.1:8080'
const button=(p,name)=>p.getByRole('button',{name,exact:true}).first().click()
async function send(p,path,data) {
  const csrf=(await (await p.request.get(base+'/panel-api/session')).json()).csrf
  const r=await p.request.post(base+'/panel-api/'+path,{headers:{'X-CSRF-TOKEN':csrf,Accept:'application/json'},data})
  assert.equal(r.status(),200,path+' '+(await r.text()).slice(0,140))
  return r.json()
}
async function main(){
  assert.equal((await (await fetch(base+'/panel-api/session')).json()).demo,true)
  const browser=await chromium.launch({executablePath:process.env.CHROME_PATH||undefined,args:['--no-sandbox']})
  const errors=[]
  async function signIn(role){
    const p=await browser.newPage()
    p.setDefaultTimeout(8000)
    p.on('pageerror',e=>errors.push(e.message))
    await p.goto(base+'/'+role)
    await p.fill('[name=password]',process.env['DEMO_'+role.toUpperCase()+'_PASSWORD'])
    await button(p,'Sign in')
    await p.locator('.metrics').waitFor()
    return p
  }
  try{
    const admin=await signIn('admin'), vendor=await signIn('vendor'), customer=await signIn('customer')
    const offer={id:1,variant_id:1,store_id:1,price_minor:10000,delivery_minor:500,in_stock:true,purchase_type:'vendor',quantity:2}
    await send(admin,'offer',offer)
    await send(admin,'couriers',{name:'QA Courier',active:true})
    await customer.goto(base+'/product/apple-iphone-13-pro',{waitUntil:'networkidle'})
    await button(customer,'Add to cart')
    for(const [key,value] of Object.entries({recipient:'QA Buyer',phone:'01700000000',address:'Demo street'}))
      await customer.fill('[name='+key+']',value)
    await button(customer,'Place order')
    await customer.getByText(/Order confirmed for processing/).waitFor()
    await button(vendor,'Orders')
    await button(vendor,'confirmed')
    await vendor.getByLabel('Courier',{exact:true}).selectOption({label:'QA Courier'})
    await vendor.getByPlaceholder('Tracking number').fill('QA001')
    await button(vendor,'shipped')
    await button(vendor,'delivered')
    await vendor.getByText(/collected/).waitFor()
    await customer.goto(base+'/customer')
    await button(customer,'Orders')
    await customer.getByPlaceholder('Reason for returning all items').fill('Demo return')
    await button(customer,'Request return')
    await customer.getByText('requested · Demo return',{exact:true}).waitFor()
    await vendor.reload()
    await button(vendor,'Orders')
    await button(vendor,'Accept return')
    await vendor.getByText('accepted · Demo return',{exact:true}).waitFor()
    await button(admin,'Orders')
    await admin.getByPlaceholder('Refund amount (BDT)').fill('50')
    await button(admin,'Approve refund')
    await admin.getByPlaceholder('Actual refund transaction reference').fill('DEMO-RF-1')
    await button(admin,'Record completed refund')
    await admin.getByText('refunded · Demo return',{exact:true}).waitFor()
    console.log('PASS cart, COD, fulfilment, return, approval and refund recording')
    await send(admin,'offer',{...offer,id:4,variant_id:2,purchase_type:'external',affiliate:true,
      url:'https://shop.example.org/item?sub=COSTBD_CLICK_TOKEN',approved_affiliate_host:'shop.example.org'})
    await send(customer,'publisher-apply',{})
    const publisher=(await (await admin.request.get(base+'/panel-api/publishers')).json()).accounts[0]
    await send(admin,'publisher-review',{id:publisher.id,state:'approved'})
    const {link}=await send(customer,'publisher-link',{offer_id:4})
    const r=await fetch(base+'/api/v1/publisher-go/'+link.code,{redirect:'manual'})
    assert.equal(r.status,302)
    assert.match(r.headers.get('location'),/^https:\/\/shop\.example\.org\/item\?sub=[a-f0-9-]{36}$/)
    assert.equal((await (await customer.request.get(base+'/panel-api/publisher')).json()).clicks,1)
    assert.deepEqual(errors,[])
    console.log('PASS public publisher link and one attributed click without following the retailer redirect')
  }finally{await browser.close()}
}
main().catch(e=>{console.error(e);process.exitCode=1})
