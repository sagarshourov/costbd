import {SocialLinks} from './SocialLinks'
import {BrandMark} from './BrandDirectory'
import {priceRail} from '../home-rails.mjs'
import React,{useState,useRef,useEffect} from 'react'
import {ArrowRight,ChevronDown,ChevronLeft,ChevronRight,Menu,X,Search,Heart,Truck,ShieldCheck,
  Headset,Package,Star,Tag,Flame,Scale,Zap,Mail,Smartphone,Laptop,House,Shirt,
  ShoppingBag,Plug,Refrigerator,Snowflake,Fan,CookingPot,CupSoda,AirVent,Microwave,Wind,
  Utensils,Gamepad2,Headphones,Grid2X2,WashingMachine,Droplets,BatteryCharging,
  Router,Watch,Volume2,Tv,Store,TicketPercent} from 'lucide-react'
import {LanguageButton,useLanguage} from './Language'
import {Cart} from './Commerce'
import {categoryTree} from './category-tree'
import {HomeLogo} from './HomepageManager'

const toCategory=c=>'/category/'+c.slug
import {productLink as toProduct} from '../product-link.mjs'
const pictograms=[
  [/headphone|accessor/i,Headphones,5],[/phone|tablet|mobile/i,Smartphone,1],[/laptop|computer|notebook/i,Laptop,2],
  [/kitchen|cook|stove|hotpot/i,CookingPot,7],[/home appliances|house/i,House,3],
  [/tv|television|monitor/i,Tv,4],[/beauty|grooming|skin/i,ShoppingBag,6],
  [/fashion|wear|shoes|clothing/i,Shirt,8],
  [/power bank/i,Zap],[/tag/i,Tag],[/fridge|freezer|refrigerator/i,Refrigerator],
  [/cooling|heater|geyser|cooler/i,Snowflake],[/fan/i,Fan],[/fryer|oven|microwave/i,Microwave],
  [/blender/i,CupSoda],[/conditioner/i,AirVent],[/hair|dryer/i,Wind],[/water/i,Droplets],
  [/power|ips|battery/i,BatteryCharging],[/wash|laundry|iron/i,WashingMachine,3],
  [/watch/i,Watch],[/router/i,Router],[/audio|speaker|sound/i,Volume2,5],
  [/gadget|cable|charger|gear/i,Plug,5],[/gaming/i,Gamepad2],[/utensil/i,Utensils],
]
const symbol=c=>pictograms.find(([pattern])=>pattern.test(c.name))||[null,Grid2X2]
function Icon({c,size=16}) {const I=symbol(c)[1];return <I size={size} aria-hidden="true"/>}
function TileIcon({c}) {
  const [broken,setBroken]=useState(false)
  const i=symbol(c)[2]
  const src=c.image&&c.image!=='/favicon.svg'?c.image:i?'/skin/icon'+i+'.webp':null
  return src&&!broken?<img src={src} alt="" onError={()=>setBroken(true)}/>:<Icon c={c} size={30}/>
}
function Logo(){
  const {lang}=useLanguage()
  return <a href="/" className="cb-logo" aria-label="Cost BD"><img src="/skin/icon0.webp" alt=""/><span>Cost <b>BD</b><small>{lang==='bn'?'স্মার্ট কেনাকাটা, বেশি সাশ্রয়':'Shop Smart, Save More'}</small></span></a>
}
function MenuLink({c,large=false}) {
  const {tr}=useLanguage()
  return <a className={large?'cb-strong':''} href={toCategory(c)}><Icon c={c} size={large?17:14}/>{tr(c.name)}</a>
}
function Mega({roots,close}) {
  const {lang,tr}=useLanguage()
  const first=useRef(null)
  useEffect(()=>{first.current?.focus({preventScroll:true})},[])
  return <section className="cb-mega" id="departments" aria-label={tr('All categories')}>
    <div className="cb-mega-title"><h2>{lang==='bn'?'পণ্যের ক্যাটাগরি':'Product categories'}</h2>
      <button type="button" aria-label={tr('Close')} ref={first} onClick={close}><X size={20}/></button></div>
    {roots.length===0&&<a href="/products">{tr('All products')} <ArrowRight size={16}/></a>}
    {roots.map(root=><section key={root.id} className="cb-group">
      <h3><MenuLink c={root} large/></h3>
      {root.children.length>0&&<div className="cb-children">{root.children.map(group=><div key={group.id}>
        <MenuLink c={group} large/>{group.children.map(leaf=><MenuLink key={leaf.id} c={leaf}/>)}
      </div>)}</div>}
    </section>)}
  </section>
}
// Keep the storefront shortcuts independent of the department grouping.
function featured(roots,flat) {
  const order=['mobiles-tablets','laptops-computers','home-appliances','tv-audio','gadgets-gears','beauty-personal-care','kitchen-appliances','fashion']
  const bySlug=new Map(flat.map(c=>[c.slug,c]))
  const links=order.map(slug=>bySlug.get(slug)).filter(Boolean)
  if(links.length!==order.length)return roots
  return [...links,...roots.filter(c=>!links.includes(c))]
}
function navigationLinks(roots,flat) {
  const links=featured(roots,flat)
  return links===roots?roots:links.filter(c=>c.slug!=='gadgets-gears')
}
export function Header({menu,params,path,saved,account,open,setOpen,help}) {
  const {lang,tr,digits}=useLanguage(),bn=lang==='bn'
  const ref=useRef(null), trigger=useRef(null)
  const {roots,flat}=categoryTree(menu.categories)
  const shortcuts=navigationLinks(roots,flat).slice(0,7)
  function close(){setOpen(false);trigger.current?.focus({preventScroll:true})}
  useEffect(()=>{
    if(!open)return
    const outside=e=>{if(!ref.current?.contains(e.target))setOpen(false)}
    const escape=e=>{if(e.key==='Escape')close()}
    document.addEventListener('pointerdown',outside)
    document.addEventListener('focusin',outside)
    document.addEventListener('keydown',escape)
    return ()=>{document.removeEventListener('pointerdown',outside);document.removeEventListener('focusin',outside);document.removeEventListener('keydown',escape)}
  },[open])
  return <header className="cb-head">
    <div className="cb-top">
      <span className="cb-country"><i/>{bn?'সারা বাংলাদেশে ডেলিভারি':'Delivering across Bangladesh'}</span>
      <a href="/customer#orders">{bn?'অর্ডার ট্র্যাক':'Track Order'}</a>
      <button onClick={help}>{bn?'সহায়তা':'Help'}</button>
      <a href={'/'+(account?.user?.role||'customer')}>{account?.user?tr('My panel'):bn?'লগইন / নিবন্ধন':'Login / Register'}</a>
      <div className="tools"><Cart account={account}/></div>
    </div>
    <div className="cb-brandbar">
      <Logo/>
      <form role="search" action="/products">
        <input aria-label={tr('Search products')} name="q" type="search" maxLength={80} defaultValue={params.q} placeholder={bn?'পণ্য খুঁজুন…':'Search for products...'}/>
        <button aria-label={tr('Search')}><Search size={17}/></button>
      </form>
      <div className="cb-utils"><LanguageButton/><a aria-label={tr('Saved')} href="/saved"><Heart size={19}/>{saved.length?digits(saved.length):null}</a></div>
    </div>
    <div ref={ref} className="cb-navigation">
      <button className="cb-all" ref={trigger} aria-expanded={open} aria-controls={open?'departments':undefined} onClick={()=>setOpen(!open)}>
        <Menu size={17}/>{bn?'সকল ক্যাটাগরি':'All Categories'}<ChevronDown size={14}/>
      </button>
      <nav aria-label={tr('Categories')}>
        {shortcuts.map(c=><a key={c.id} href={toCategory(c)} aria-current={path===toCategory(c)?'page':undefined}>
          <Icon c={c}/>{tr(({'Mobiles & Tablets':'Mobiles','Laptops & Computers':'Laptops','Beauty & Personal Care':'Beauty','Kitchen Appliances':'Kitchen'})[c.name]||c.name)}
        </a>)}
        {!roots.length&&<><a href="/products"><Package size={16}/>{tr('All products')}</a><a href="/deals"><Flame size={16}/>{tr("Today's deals")}</a><a href="/stores"><Store size={16}/>{tr('Stores')}</a></>}
      </nav>
      <a className="cb-brands" href="/brands" aria-current={path==='/brands'?'page':undefined}>{bn?'ব্র্যান্ড':'Brands'} <ArrowRight size={14}/></a>
      <button type="button" className="cb-more" aria-expanded={open} aria-controls={open?'departments':undefined} onClick={()=>setOpen(!open)}>{bn?'আরও':'More'} <ChevronDown size={14}/></button>
      {open&&<Mega roots={roots} close={close}/>}
    </div>
  </header>
}

export function CategoryLinks({menu,path}) {
  const {tr}=useLanguage()
  const current=categoryTree(menu.categories).flat.find(c=>toCategory(c)===path)
  if(!current)return null
  return <div className="cb-paths">{current.ancestors.map(a=><a href={toCategory(a)} key={a.id}>{tr(a.name)} <ChevronRight size={13}/></a>)}
    {current.children.map(c=><MenuLink key={c.id} c={c} large/>)}</div>
}
function Promo({small=false,max,ids}) {
  const {lang,digits}=useLanguage(),bn=lang==='bn'
  const [index,select]=useState(0)
  const slides=[
    [bn?'এই সপ্তাহের সেরা অফার':'Best Deal This Week',bn?'স্মার্ট কেনাকাটা':'Smarter Shopping',bn?'সাথে':'with',bn?'সেরা ব্র্যান্ড। সেরা দাম। সবসময়।':'Top Brands. Best Price. Always.','/products'],
    [bn?'বিশেষ অফার':'Limited Time Offer',bn?'সেরা টেক ডিল':'Top Tech Deals',bn?'এ':'on',bn?'সেরা পণ্য। আরও সাশ্রয়।':'Great Products. Greater Savings.',max?'/deals':'/products'],
    [bn?'দাম তুলনা করুন':'Compare Prices',bn?'পছন্দের দোকান':'Discover Stores',bn?'এ':'on',bn?'একসাথে দেখুন বিভিন্ন দোকানের দাম।':'Compare stores. Shop wisely.','/stores']
  ]
  const Heading=small?"h2":"h1"
  const n=ids[index%ids.length]-1
  const [tag,title,prep,caption,href]=slides[n]
  return <section className={'cb-promo '+(small?'cb-small ':'cb-main ')+('scene-'+n)}>
    <div className="cb-copy">
      <span className="cb-badge"><Zap size={14} fill="currentColor"/>{tag}</span>
      <Heading>{title}<br/>{prep} <strong>Cost BD</strong></Heading>
      <p>{caption}</p>
      <a className="cb-cta" href={href}>{bn?'কিনুন':'Shop Now'} <ArrowRight size={17}/></a>
    </div>
    {!small&&max>0&&<a className="cb-rebate" href="/deals">{bn?'সর্বোচ্চ':'Up to'}<b>{digits(max)}%</b>{bn?'ছাড়':'OFF'}</a>}
    {!small&&ids.length>1&&[-1,1].map(d=><button className={'cb-step '+(d<0?'prev':'next')} key={d} aria-label={d<0?'Previous banner':'Next banner'} onClick={()=>select((index+d+ids.length)%ids.length)}>{d<0?<ChevronLeft/>:<ChevronRight/>}</button>)}
    {ids.length>1&&<div className="cb-dots">{ids.map((_,i)=><button key={i} aria-label={'Slide '+(i+1)} aria-pressed={index===i} onClick={()=>select(i)}/>)}</div>}
  </section>
}
function Benefits({ids}){
  const bn=useLanguage().lang==='bn'
  const rows=[
    [Truck,'Delivery','Across Bangladesh','ডেলিভারি','সারা বাংলাদেশে'],
    [ShieldCheck,'Payment','Check options','পেমেন্ট','পদ্ধতি দেখুন'],
    [Headset,'Customer Care','Help & support','গ্রাহক সেবা','সহায়তা'],
    [Package,'Returns','Check store terms','রিটার্ন','শর্ত দেখুন'],
    [Star,'Best Price','Compare stores','সেরা দাম','দাম তুলনা করুন']
  ]
  return <section className="cb-perks" style={{gridTemplateColumns:"repeat("+ids.length+",minmax(0,1fr))"}}>{ids.map(id=>rows[id-1]).map(([I,title,desc,t,d])=><div key={title}><I size={34} strokeWidth={1.8}/><div><b>{bn?t:title}</b>{bn?d:desc}</div></div>)}</section>
}
function RailTitle({title,href,action,drop=false}){
  const {lang}=useLanguage(),text=<>{lang==='bn'?'সব দেখুন':'View All'} <ArrowRight size={15}/></>
  return <div className="cb-rail-title"><h2>{drop&&<Flame size={20} fill="orange" color="#ff7800"/>}{title}</h2>
    {action?<button onClick={action}>{text}</button>:<a href={href}>{text}</a>}</div>
}
const discount=p=>p.previous_minor>p.price_minor?Math.floor(100*(p.previous_minor-p.price_minor)/p.previous_minor):0
function Price({p}){
  const {digits}=useLanguage()
  const money=n=>digits('৳'+(n/100).toLocaleString('en-IN',{maximumFractionDigits:2}))
  const old=p.previous_minor||p.original_minor
  return <div className="cb-price"><b>{money(p.price_minor)}</b>{old>p.price_minor&&<s>{money(old)}</s>}</div>
}
function Products({rows,state,drop=false,listed=false}) {
  const {lang,tr,digits}=useLanguage(),bn=lang==='bn'
  const ref=useRef()
  const [scrollable,setScrollable]=useState(false)
  useEffect(()=>{
    const el=ref.current
    if(!el)return
    const observer=new ResizeObserver(()=>setScrollable(el.scrollWidth>el.clientWidth+1))
    observer.observe(el)
    return ()=>observer.disconnect()
  },[rows.length])
  function slide(direction) {
    const el=ref.current
    const last=el.scrollWidth-el.clientWidth
    const step=el.firstElementChild.offsetWidth+8
    el.scrollTo({left:direction===1&&el.scrollLeft>=last-2?0:direction===-1&&el.scrollLeft<=1?last:el.scrollLeft+direction*step,behavior:'smooth'})
  }
  if (!rows.length && !drop)return null
  return <section className={'cb-rail '+(drop?'drops':'updated')}>
    <RailTitle drop={drop} title={drop?(bn?'আজকের মূল্যছাড়':'Today’s Price Drops'):(bn?'সর্বশেষ আপডেট করা দাম':'Just Updated Prices')} href={drop?'/deals':'/products'}/>
    {drop&&rows.length>0&&<p className="cb-drop-note">{listed?(bn?'সম্প্রতি আপডেট হওয়া পণ্যে দোকানের দেওয়া তালিকামূল্য থেকে ছাড়।':'Store discounts on recently updated products, based on listed prices.'):(bn?'আজ চালু থাকা অফার। ছাড় আগে শুরু হয়ে থাকতে পারে।':'Active today · Some price drops began earlier.' )}</p>}
    {!rows.length&&<div className="cb-rail-empty"><span>{bn?'আজ কোনো সক্রিয় মূল্যছাড় নেই।':'No active price drops today.'}</span><a href="/products">{bn?'পণ্য দেখুন':'Browse products'} <ArrowRight size={15}/></a></div>}
    <div className="cb-scroll" ref={ref}>
      {rows.map(p=>{
        const active=state.saved.includes(p.sku)
        const off=discount({...p,previous_minor:p.previous_minor||p.original_minor})
        return <div key={p.sku} className="cb-product">
          {off>0&&<span className="cb-sale">-{digits(off)}%</span>}
          <button className="cb-heart" aria-label={tr(active?'Unsave':'Save')+' '+p.name} aria-pressed={active} disabled={!state.ready} onClick={()=>state.toggle(p.sku)}><Heart size={16} fill={active?'currentColor':'none'}/></button>
          <a href={toProduct(p)}><img loading="lazy" alt="" src={p.image}/><h3>{p.name}</h3><Price p={p}/></a>
        </div>
      })}
    </div>
    {scrollable&&[-1,1].map(d=><button key={d} className={'cb-step '+(d<0?'prev':'next')} aria-label={tr(d<0?'Previous':'Next')} onClick={()=>slide(d)}>{d<0?<ChevronLeft/>:<ChevronRight/>}</button>)}
  </section>
}
function Compare({rows}) {
  const {lang,digits}=useLanguage(),bn=lang==='bn'
  return <div className="cb-compare">
    <h2><Scale/>{bn?'দাম তুলনা করুন':'Compare Prices – Find the Best Deal'}</h2>
    <div>{rows.map(p=><a key={p.sku} href={toProduct(p)+'#offers'}>
      <img src={p.image} alt=""/><div><h3>{p.name}</h3><Price p={p}/></div>
      <b>{digits(p.store_count)} {bn?'দোকান':'Stores'}</b>
    </a>)}</div>
    {!rows.length&&<p>{bn?'একই পণ্যের বিভিন্ন দোকানের দাম এখানে দেখুন।':'Offers for the same product from multiple stores will appear here.'}</p>}
    <a href="/products">{bn?'আরও তুলনা করুন':'View More Comparisons'} <ArrowRight size={15}/></a>
  </div>
}
function PopularBrands({brands}){
  const {lang,digits}=useLanguage(),bn=lang==='bn'
  return <section className="cb-rail updated cb-popular">
    <RailTitle title={bn?'জনপ্রিয় ব্র্যান্ড':'Popular Brands'} href="/brands"/>
    {brands.length?<div className="cb-brand-grid">{brands.map(item=>
      <a key={item.slug} href={'/brand/'+encodeURIComponent(item.slug)} aria-label={item.name}>
        <BrandMark item={item}/>
        <small>{digits(item.product_count)}{bn?'টি পণ্য':Number(item.product_count)===1?' product':' products'}</small>
      </a>)}</div>:<div className="cb-rail-empty">{bn?'এই মুহূর্তে জনপ্রিয় ব্র্যান্ডের তালিকা পাওয়া যাচ্ছে না।':'Popular brands are currently unavailable.'}</div>}
  </section>
}
export function Home({menu,list,deals,layout,topBrands=[],comparisons=[],homeStores,state,coupons=[],showMenu}) {
  const {lang,tr}=useLanguage(),bn=lang==='bn'
  const {roots,flat}=categoryTree(menu.categories)
  const byId=new Map(flat.map(c=>[Number(c.id),c]))
  const tiles=layout?layout.categories.map(id=>byId.get(Number(id))).filter(Boolean):
    [...roots,...flat.filter(c=>c.parent_id)].slice(0,16)
  const hero=layout?.hero??[1,2,3],promo=layout?.promo??[2,3,1],benefits=layout?.benefits??[1,2,3,4,5]
  const limits=layout?.limits??{deals:5,comparisons:3,list:8,brands:8}
  const drops=priceRail(deals.items,layout?.manualDeals?[]:list.items)
  const max=Math.max(0,...deals.items.map(discount))
  const tickets=layout?.coupons??coupons.slice(0,1)
  return <>
    {!!hero.length&&<Promo max={max} ids={hero}/>}
    {!!benefits.length&&<Benefits ids={benefits}/>}
    {limits.list>0&&!list.total&&!deals.total&&<p className="cb-empty">{bn?'এই মুহূর্তে কোনো পণ্যের অফার পাওয়া যাচ্ছে না।':'No product offers are available right now.'}</p>}
    <Products rows={list.items} state={state}/>
    {(limits.comparisons>0||promo.length>0)&&<div className="cb-pair">
      {limits.comparisons>0&&<Compare rows={comparisons}/>}
      {!!promo.length&&<Promo small max={max} ids={promo}/>}
    </div>}
    {limits.deals>0&&<Products rows={drops.rows.slice(0,limits.deals)} listed={drops.listed} state={state} drop/>}
    {tiles.length>0&&<section className="cb-cats"><RailTitle title={bn?'ক্যাটাগরি অনুযায়ী কিনুন':'Shop by Category'} action={showMenu}/>
      <div>{tiles.map(c=><a key={c.id} href={toCategory(c)}><TileIcon c={c}/>{tr(c.name)}</a>)}</div></section>}
    {limits.brands>0&&<PopularBrands brands={layout?.brands??topBrands}/>}
    {tickets.map(ticket=><a key={ticket.id??ticket.code} className="cb-ticket" href="/deals"><TicketPercent size={18}/>{tr('Store coupons')} · {ticket.code} · {ticket.store} <ArrowRight size={16}/></a>)}
    {!!homeStores?.length&&<div className="cb-merchants"><a href="/stores">{tr('Top Stores')} <ArrowRight size={14}/></a>
      {homeStores.map(s=><a key={s.slug} href={'/store/'+s.slug}><HomeLogo item={s}/>{s.name}</a>)}</div>}
  </>
}
function Newsletter(){
  const {lang}=useLanguage(),bn=lang==='bn'
  const [status,set]=useState('')
  async function submit(e) {
    e.preventDefault()
    const form=e.currentTarget
    set('sending')
    try {
      const response=await fetch('/newsletter',{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify({email:form.elements.email.value})})
      if(!response.ok)throw Error()
      form.reset()
      set('subscribed')
    } catch {set('error')}
  }
  return <div className="cb-news">
    <div><Mail size={30}/><div><b>{bn?'নিউজলেটার':'Subscribe Newsletter'}</b><span>{bn?'অফারের খবর পান':'Get exclusive deals & updates!'}</span></div></div>
    <form onSubmit={submit}><input type="email" name="email" required maxLength={254} placeholder={bn?'আপনার ইমেইল':'Your email address'} aria-label="Email address"/><button aria-label="Subscribe" disabled={status==='sending'}><ArrowRight size={18}/></button></form>
    <small role="status">{status==='subscribed'?(bn?'ধন্যবাদ! ইমেইল সংরক্ষিত হয়েছে।':'Thanks! Your email has been saved.'):status==='error'?(bn?'আবার চেষ্টা করুন।':'Please try again later.') : ''}</small>
  </div>
}
export function Footer({menu,help,links={}}){
  const {lang,tr}=useLanguage(),bn=lang==='bn'
  const [remote,setRemote]=useState(null),[topic,setTopic]=useState('about')
  const info=useRef(null)
  useEffect(()=>{
    if(menu.categories.length||menu.social)return
    const c=new AbortController()
    fetch('/api/v1/menu',{signal:c.signal}).then(r=>r.ok?r.json():null).then(v=>{if(v?.categories)setRemote(v)}).catch(()=>{})
    return ()=>c.abort()
  },[menu])
  const source=remote||menu
  const {roots,flat}=categoryTree(source.categories)
  const categories=[...new Map([...navigationLinks(roots,flat),...flat].map(c=>[c.id,c])).values()].slice(0,5)
  const topics={
    about:[bn?'আমাদের সম্পর্কে':'About Us',bn?'CostBD-তে বাংলাদেশের বিভিন্ন দোকানে একই পণ্যের দাম, মজুত এবং ডেলিভারি খরচ তুলনা করতে পারেন।':'CostBD helps shoppers in Bangladesh compare prices, availability and delivery costs for the same product across stores. Save a product or set a price alert in your customer account.'],
    returns:[bn?'ফেরত নীতি':'Return Policy',bn?'অন্য দোকানে কেনাকাটার ক্ষেত্রে সেই দোকানের ফেরত নীতি প্রযোজ্য। CostBD অর্ডারের জন্য গ্রাহক প্যানেলে অর্ডারটি খুলে ফেরতের সুযোগ দেখুন।':'For purchases on another website, contact that store and follow its return policy. For purchases placed on CostBD, open your order in the customer panel to check available return options. Include your order number when requesting help.'],
    faq:[bn?'সাধারণ প্রশ্ন':'FAQs',bn?'দাম কীভাবে তুলনা করব? একই ভ্যারিয়েন্ট নির্বাচন করে ডেলিভারিসহ মোট দাম দেখুন। বিজ্ঞপ্তি কীভাবে পাব? গ্রাহক হিসেবে লগইন করে কাঙ্ক্ষিত দাম নির্ধারণ করুন।':<> <b>How do I compare prices?</b><br/>Choose the same variant and compare the total including delivery.<br/><br/><b>How do I get price alerts?</b><br/>Sign in as a customer and enter a target price on the product page.</>]
  }
  const open=k=>{setTopic(k);info.current.showModal()}
  return <div role="contentinfo" className="cb-foot">
    <div className="cb-cols">
      <div><Logo/><SocialLinks links={source.social??links}/></div>
      <div><b>{bn?'দ্রুত লিংক':'Quick Links'}</b>
        <a href="/">{tr('Home')}</a><button onClick={()=>open('about')}>{topics.about[0]}</button>
        <a href="mailto:support@costbd.com">{bn?'যোগাযোগ':'Contact Us'}</a>
        <a href="/customer#orders">{bn?'অর্ডার ট্র্যাক':'Track Order'}</a>
        <button onClick={()=>open('faq')}>{topics.faq[0]}</button>
      </div>
      <div><b>{tr('Categories')}</b>
        {categories.map(c=><a key={c.id} href={toCategory(c)} title={tr(c.name)}>{tr(c.name)}</a>)}
        {!categories.length&&<a href="/products">{tr('All products')}</a>}
      </div>
      <div><b>{bn?'গ্রাহক সেবা':'Customer Care'}</b>
        <button onClick={help}>{bn?'সহায়তা':'Help Center'}</button>
        <button onClick={()=>open('returns')}>{topics.returns[0]}</button>
        <a href="/terms-of-service">{bn?'সেবার শর্তাবলি':'Terms & Conditions'}</a>
        <a href="/privacy-policy">{bn?'গোপনীয়তা নীতি':'Privacy Policy'}</a>
        <a href="/sitemap.xml">{bn?'সাইট ম্যাপ':'Site Map'}</a>
      </div>
      <Newsletter/>
    </div>
    <div className="cb-legal"><span>© {new Date().getUTCFullYear()} Cost BD. All rights reserved.</span><span>Made with <Heart size={14} fill="#ed100e" color="#ed100e"/> in Bangladesh</span></div>
    <dialog ref={info} className="cb-help" aria-labelledby="foot-topic">
      <div className="cb-mega-title"><h2 id="foot-topic">{topics[topic][0]}</h2><button aria-label={tr('Close')} onClick={()=>info.current.close()}><X/></button></div>
      <p>{topics[topic][1]}</p>
      {topic==='returns'&&<a className="cb-cta" href="/customer#orders">{tr('My orders')} <ArrowRight size={16}/></a>}
    </dialog>
  </div>
}
export function Help({dialog}){
  const {lang,tr}=useLanguage(),bn=lang==='bn'
  return <dialog ref={dialog} className="cb-help">
    <div className="cb-mega-title"><h2>{bn?'সহায়তা':'Help Center'}</h2><button onClick={()=>dialog.current.close()} aria-label={tr('Close')}><X/></button></div>
    <h3>{tr('Compare prices')}</h3><p>{bn?'একই ভ্যারিয়েন্টের পণ্য বেছে নিন। দোকানে গিয়ে চূড়ান্ত দাম ও ডেলিভারি খরচ যাচাই করুন।':'Select the same variant to compare stores. Confirm delivery costs and the final total with the seller.'}</p>
    <h3>{bn?'অর্ডার ও রিটার্ন':'Orders & returns'}</h3>
    <p>{bn?'অন্য সাইটের অর্ডারের জন্য সেই দোকানে যোগাযোগ করুন। Cost BD অর্ডারের জন্য আপনার অ্যাকাউন্ট খুলুন।':'For external purchases, contact the merchant directly. For Cost BD purchases, open your order to view delivery updates and available return options.'}</p>
    <a className="cb-cta" href="/customer#orders">{tr('My orders')} <ArrowRight size={16}/></a>
  </dialog>
}
