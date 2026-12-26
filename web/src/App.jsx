import {storeLink} from './outbound.mjs'
import Legal from './Legal'
import BrandDirectory, {BrandMark} from './BrandDirectory'
import StorePage from './StorePage'
import {HomeLogo} from './HomepageManager'
import {pageHeading} from '../i18n.mjs'
import {useLanguage} from './Language'
import React, { useState, useEffect, useRef } from 'react'
import {
  Heart,
  Search,
  ArrowRight,
  ArrowUpRight,
  ChevronDown,
  LayoutGrid,
  Flame,
  Store,
  ChartNoAxesCombined,
  Scale,
  ArrowLeft,
  Info,
  Gift, Tag, ShoppingBag,
} from 'lucide-react'

import { Header, Home, Footer, CategoryLinks, Help } from './Shop'
import { portal } from './portal-api'
const money = (n) =>
  n == null ? 'Unknown' : '৳' + (n / 100).toLocaleString('en-IN', { maximumFractionDigits: 2 })
import {productLink as link} from '../product-link.mjs'
function Title({ children, href, label }) {
  

  return (
    <div className="row">
      <h2>{children}</h2>
      {href && (
        <a href={href}>
          {label}
          <ArrowRight size={16} />
        </a>
      )}
    </div>
  )
}
function Save({ p, saved, toggle, ready }) {
  const { tr } = useLanguage()

  const on = saved.includes(p.sku)
  return (
    <button
      className={'heart ' + (on ? 'on' : '')}
      aria-label={(on ? tr("Unsave") + " " : tr("Save") + " ") + p.name}
      aria-pressed={on}
      disabled={!ready}
      onClick={() => toggle(p.sku)}
    >
      <Heart size={18} fill={on ? 'currentColor' : 'none'} />
    </button>
  )
}
function Card({ p, state }) {
  const { tr, digits, locale } = useLanguage()

  return (
    <article>
      <Save p={p} {...state} />
      {p.previous_minor > p.price_minor && (
        <span className="discount">
          −{digits(Math.floor((100 * (p.previous_minor - p.price_minor)) / p.previous_minor))}%
        </span>
      )}
      <a className="cardLink" href={link(p)}>
        <div className="photo">
          <img src={p.image} loading="lazy" decoding="async" alt={p.name} />
        </div>
        <h3>{p.name}</h3>
        <p>{p.label}</p>
        <div className="amount">
          {digits(tr(money(p.price_minor)))}{' '}
          {p.previous_minor && <s title={tr("Previous observed price")}>{digits(tr(money(p.previous_minor)))}</s>}
        </div>
        <div className="seller">
          <Store size={15} />
          {p.store}
          {p.store_count > 1 && <span>{locale==='bn-BD' ? 'আরও '+digits(p.store_count-1)+'টি দোকান' : '+'+(p.store_count-1)+' more'}</span>}
        </div>
        <span className="outline">
          <Scale size={17} />
          {tr("Compare prices")}
        </span>
      </a>
    </article>
  )
}
function Grid({ items, state }) {
  const { tr } = useLanguage()

  return items.length ? (
    <div className="grid">
      {items.map((p) => (
        <Card key={p.sku} p={p} state={state} />
      ))}
    </div>
  ) : (
    <div className="empty">
      <Search />
      <h2>{tr("No matching offers")}</h2>
      <p>{tr("Try another product or browse the full catalogue.")}</p>
      <a className="btn" href="/products">
        {tr("All products")}
      </a>
    </div>
  )
}
function Stores({ menu, homepage = false }) {
  const { tr } = useLanguage()
  return (
    <div className={homepage ? "shops homepage-shops modern-shops" : "shops modern-shops"}>
      {menu.stores.map((s) => (
        <a className="modern-store-card" key={s.slug} href={'/store/' + s.slug}>
          <div className="modern-store-identity">
            <span className="modern-store-logo"><HomeLogo item={s} /></span>
            <div className="modern-store-name"><strong>{s.name}</strong><small>{tr("Browse products")}</small></div>
          </div>
          <span className="modern-store-visit">{tr("Visit Store")} <ArrowRight size={15}/></span>
        </a>
      ))}
    </div>
  )
}
function History({ points }) {
  const { tr, digits, locale } = useLanguage()

  if (!points.length) return <p>{tr("More observations are needed for a price history.")}</p>
  const prices=points.map(x=>Number(x.price_minor)), low=Math.min(...prices), high=Math.max(...prices), latest=prices[prices.length-1];
  const coords=prices.map((p,i)=>[40+(points.length===1?320:i*640/(points.length-1)),35+(high===low?70:140*(high-p)/(high-low))]);
  return <div className="pd-history"><p>Observed item prices · delivery excluded</p><svg viewBox="0 0 720 210" role="img" aria-label="Observed price history"><path d="M40 35V175H680" fill="none" stroke="var(--line)"/><polyline points={coords.map(c=>c.join(',')).join(' ')} fill="none" stroke="var(--green)" strokeWidth="3"/>{coords.map(([x,y],i)=><circle key={i} cx={x} cy={y} r="5" fill="var(--green)"><title>{points[i].day}: {money(prices[i])}</title></circle>)}</svg><div className="pd-dates"><span>{points[0].day}</span><span>{points[points.length-1].day}</span></div><div className="pd-stats">{[['Lowest',low],['Latest observed',latest],['Highest',high]].map(([k,v])=><div key={k}><small>{k}</small><strong>{digits(money(v))}</strong></div>)}</div></div>
}
function PriceTarget({sku,state}) {
  const [target,setTarget]=useState(''), [message,setMessage]=useState(''), [busy,setBusy]=useState(false);
  async function submit(e){e.preventDefault();setBusy(true);setMessage('');try{await state.setTarget(sku,Math.round(Number(target)*100));setMessage('Price target saved. Check your customer panel for notifications.')}catch(e){setMessage(e.message)}finally{setBusy(false)}}
  return <div className="pd-alert"><strong>Waiting for a better price?</strong>{state.account?.user?.role==='customer'?<form onSubmit={submit}><input aria-label="Target price in BDT" type="number" min="0.01" max="1000000000" step="0.01" required placeholder="Target price (BDT)" value={target} onChange={e=>setTarget(e.target.value)}/><button className="btn" disabled={busy}>Alert me</button></form>:<a href="/customer">Sign in to set a price alert</a>}<p role="status">{message}</p></div>
}

function Detail({ detail, state }) {
  const { tr, digits, locale } = useLanguage()

  const { product: p, variants, selected, offers, history, specs } = detail
  const [itemSort, setSort] = useState(false)
  const [galleryImage,setGalleryImage]=useState(null)
  const gallery=Array.from(new Set([p.image,...(p.gallery||[])].filter(Boolean)))
  const rows = itemSort ? [...offers].sort((a, b) => a.price_minor - b.price_minor) : offers
  const best = offers[0]
  const lowest = offers.length ? Math.min(...offers.map(o=>Number(o.price_minor))) : null
  const entries = Object.entries(specs || {}).filter(([k,v])=>v!=null && v!=='')
  const specText = v => typeof v==='object' ? JSON.stringify(v) : String(v)
  const related = detail.related || []
  const [storeOffer, setStoreOffer] = useState(null)
  const activeOffer = offers.find(o => String(o.offer_id) === storeOffer) || best
  return (
    <>
      <div className="crumb">
        <a href="/">{tr("Home")}</a> / <a href={'/category/' + p.category_slug}>{tr(p.category)}</a> / {p.name}
      </div>
      <section className="detail comparison-detail">
        <div className="mainPic">
          <img fetchPriority="high" src={gallery.includes(galleryImage)?galleryImage:p.image} alt={p.name} /><div className="product-thumbnails">{gallery.map(url=><button key={url} type="button" aria-label="View product image" aria-pressed={(galleryImage||p.image)===url} onClick={()=>setGalleryImage(url)}><img src={url} alt=""/></button>)}</div>
          <Save p={{ ...p, ...selected }} {...state} />
        </div>
        <div>
          <span className="eyebrow">{p.brand}</span>
          <h1>{p.name}</h1>
          <div className="pills">
            {variants.map((v) => (
              <a key={v.sku} href={link({ ...p, ...v })} className={v.sku === selected.sku ? 'picked' : ''}>
                {v.label}
              </a>
            ))}
          </div>
          <p>
            {selected.label}
          </p>
          </div><div className="comparison-summary">
          {best ? (
            <>
              <p>
                {tr("Item price range")} {tr("across")} {digits(offers.length)}{' '}
                {tr(offers.length === 1 ? 'store' : 'stores')}
              </p>
              <div className="amount">{digits(money(Math.min(...offers.map(o=>o.price_minor))))}{offers.length>1 && <> – {digits(money(Math.max(...offers.map(o=>o.price_minor))))}</>}</div>
              <div className="store-picker">
                <label htmlFor="store-offer">{tr("Select store")}</label>
                <select id="store-offer" value={String(activeOffer.offer_id)} onChange={e=>setStoreOffer(e.target.value)}>
                  {offers.map(o=><option key={o.offer_id} value={o.offer_id}>{o.store} — {digits(money(o.price_minor))}</option>)}
                </select>
                <strong>{activeOffer.store}: {digits(money(activeOffer.price_minor))}</strong>
                <small>{tr("Delivery")}: {digits(tr(money(activeOffer.delivery_minor)))} · {tr("Total")}: {digits(tr(money(activeOffer.total_minor)))}</small>
                {activeOffer.purchase_type !== 'external' ? <button className="btn" onClick={()=>window.dispatchEvent(new CustomEvent('costbd-add',{detail:{...activeOffer,name:p.name}}))}>{tr("Add to cart")}</button> : <a className="btn" {...storeLink(activeOffer)}>{tr("Visit store")} <ArrowUpRight size={16}/></a>}
                <a className="outline" href="#offers">{tr("Compare prices")}</a>
              </div>
            </>
          ) : (
            <p>{tr("No fresh in-stock offers for this configuration.")}</p>
          )}
        </div>
      </section>
      <PriceTarget sku={selected.sku} state={state}/>
      <section className="pd-panel"><h2>{p.name}: key facts</h2><div className="pd-facts">{[['Brand',p.brand],['Model / variant',selected.label],['Category',p.category],['Stores compared',new Set(offers.map(o=>o.store_slug)).size],['Lowest available price',money(lowest)],['Official price',specs?.['Official price']||'Not available'],['Last checked',offers.map(o=>o.observed_at).filter(Boolean).sort().pop()||'Not available']].map(([k,v])=><div key={k}><span>{k}</span><strong>{v}</strong></div>)}</div>{entries.length>0&&<ul className="pd-highlights">{entries.slice(0,5).map(([k,v])=><li key={k}>{k}: {specText(v)}</li>)}</ul>}</section>
      <section id="offers" className="comparison-table">
        <div className="row">
          <h2>{tr("Store prices")}</h2>
          <select
            aria-label={tr("Sort store prices")}
            value={itemSort ? 'item' : 'total'}
            onChange={(e) => setSort(e.target.value === 'item')}
          >
            <option value="total">{tr("Lowest known total")}</option>
            <option value="item">{tr("Lowest item price")}</option>
          </select>
        </div>
        <div className="offers">
          {rows.map((o) => (
            <div className="offer" key={o.offer_id}>
              <div>
                {o.store_logo&&<img className="store-logo" src={o.store_logo} alt="" loading="lazy" referrerPolicy="no-referrer" onError={e=>e.currentTarget.hidden=true}/>}<strong>{o.store}</strong>
                <small>{tr(o.purchase_type==='vendor'?'Vendor marketplace':o.purchase_type==='direct'?'Direct purchase':o.affiliate?'Affiliate link':'External store')}</small> {o === best && o.total_minor != null && <em>{tr("Best total")}</em>}
                <small>
                  {tr("Checked")}{' '}
                  {new Date(o.observed_at.replace(' ', 'T') + 'Z').toLocaleString(locale, {
                    timeZone: 'Asia/Dhaka',
                    month: 'short',
                    day: 'numeric',
                    hour: '2-digit',
                    minute: '2-digit',
                  })}{' '}
                  {tr("Dhaka")}
                </small>
              </div>
              <div>
                {digits(tr(money(o.price_minor)))}
                <small>{tr("Item price")} · {tr("In stock")}</small>{o.original_minor>o.price_minor && <small><del>{digits(money(o.original_minor))}</del> · Store-listed saving {digits(money(o.original_minor-o.price_minor))}</small>}{o.previous_minor>o.price_minor && <em>{tr("Save")} {digits(money(o.previous_minor-o.price_minor))}</em>}
              </div>
              <div>
                {o.delivery_minor === 0 ? tr("Free") : digits(tr(money(o.delivery_minor)))}
                <small>{tr("Delivery")}</small>
              </div>
              <div>
                <strong>{digits(tr(money(o.total_minor)))}</strong>
                <small>{tr("Total")}</small>
              </div>
              {o.purchase_type && o.purchase_type !== 'external' ? (
                <button className="btn" onClick={()=>window.dispatchEvent(new CustomEvent('costbd-add',{detail:{...o,name:p.name}}))}>{tr("Add to cart")}</button>
              ) : (
                <a className="btn" {...storeLink(o)}>
                  {tr("Buy on")} {o.store} <ArrowUpRight size={16} />
                </a>
              )}
            </div>
          ))}
        </div>
        {best?.previous_minor && (
          <p className="note">
            {tr("Previous price")} {digits(tr(money(best.previous_minor)))} ·{' '}
            {tr("Lowest price observed at this store in the 30 days before the drop")}
          </p>
        )}
        <p className="note">
          {tr("Unknown delivery is excluded from total ranking. Confirm the final price with the store.")}
          {offers.some((o) => o.affiliate) ? " " + tr("CostBD may earn a commission from store links.") : ''}
        </p>
      </section>
      <Title>
        <ChartNoAxesCombined size={22} />
        {tr("30-day price history")}
      </Title>
      <History points={history || []} />
      <section className="pd-panel"><h2>Specifications</h2>{entries.length?<dl className="pd-specs">{entries.map(([k,v])=><div key={k}><dt>{k}</dt><dd>{specText(v)}</dd></div>)}</dl>:<p>No specifications provided.</p>}</section>
      <section className="pd-panel"><h2>About {p.name}</h2><p className="pd-description">{p.description || 'No product description provided.'}</p>{specs?.['Bangla description']&&<p lang="bn" className="pd-bangla">{specText(specs['Bangla description'])}</p>}</section>
      <section className="pd-panel pd-faq"><h2>Frequently asked questions</h2><details><summary>What is the current lowest available price?</summary><p>{money(lowest)}</p></details><details><summary>How many stores are compared?</summary><p>{new Set(offers.map(o=>o.store_slug)).size} stores with eligible offers.</p></details><details><summary>How can I buy this product?</summary><p>Choose an available store above. External offers open the seller website; direct offers can be added to your cart.</p></details></section>
      {related.length>0&&<><section className="pd-panel"><h2>Compare similar products</h2><div className="pd-alternatives">{related.slice(0,3).map(r=><a key={r.sku} href={link(r)}><strong>{r.name}</strong><span>From {money(r.price_minor)}</span></a>)}</div></section><Title>More in {p.category}</Title><Grid items={related} state={state}/></>}
    </>
  )
}
function Saved({ state }) {
  const { tr } = useLanguage()

  const [items, setItems] = useState(null)
  useEffect(() => {
    if (!state.ready) return
    let alive = true
    Promise.all(
      state.saved.map(async (sku) => {
        const r = await fetch('/saved-data/' + encodeURIComponent(sku))
        if (r.status === 404) return null
        if (!r.ok) throw new Error()
        return r.json()
      }),
    )
      .then((rows) => {
        if (alive) setItems(rows.filter(Boolean))
      })
      .catch(() => {
        if (alive) setItems(false)
      })
    return () => {
      alive = false
    }
  }, [state.ready, state.saved])
  if (items === null) return <p>{tr("Loading saved products…")}</p>
  if (!items) return <p>{tr("Could not load your list. Please refresh the page.")}</p>
  return (
    <>
      {items.length ? (
        <Grid items={items} state={state} />
      ) : (
        <div className="empty">
          <Heart />
          <h2>{tr("No saved offers available")}</h2>
          <p>{tr("Tap a heart to save products to your list.")}</p>
          <a className="btn" href="/products">
            {tr("Browse products")}
          </a>
        </div>
      )}
      {items.length < state.saved.length && (
        <button className="outline" onClick={() => state.clearUnavailable(items)}>
          {tr("Remove unavailable items")}
        </button>
      )}
    </>
  )
}
function DealsIntro({coupons = []}) {
  const {tr, locale} = useLanguage()
  const [copied, setCopied] = useState('')
  const [copyError, setCopyError] = useState(false)
  const bn = locale === 'bn-BD'
  return <>
    <section className="deals-hero">
      <div><span className="deals-kicker"><Flame size={17}/>{bn ? 'আজকের সেরা অফার' : 'TODAY’S TOP OFFERS'}</span>
      <h2>{bn ? 'তুলনা করুন, আরও সাশ্রয় করুন' : 'Great deals. Smarter savings.'}</h2>
      <p>{bn ? 'বিভিন্ন দোকানের দাম ও কুপন তুলনা করুন।' : 'Discover price drops and store coupons in one place.'}</p>
      <a href="#deal-products">{bn ? 'অফার দেখুন' : 'Explore deals'} <ArrowRight size={17}/></a></div>
      <div className="deals-art" aria-hidden="true"><Tag size={105} strokeWidth={1.2}/><Gift size={70} strokeWidth={1.4}/></div>
    </section>
    {coupons?.length > 0 && <section className="deals-coupons"><div className="deals-section-title"><Tag size={23}/><div><h2>{tr('Store coupons')}</h2><p>{bn ? 'কেনার আগে কুপন কোড কপি করুন' : 'Copy a code before shopping'}</p></div></div>
      <div className="deals-coupon-grid">{coupons.map(c=>{const key=c.store+'|'+c.code; return <article key={key} className="deals-ticket"><div className="deals-ticket-icon"><Tag size={24}/></div><div className="deals-ticket-body"><strong>{c.store}</strong><p>{c.terms}</p><small>{tr('Expires')} {c.ends_at} UTC</small></div><button type="button" aria-label={(bn?'কপি করুন ':'Copy coupon ')+c.code} onClick={async()=>{try{await navigator.clipboard.writeText(c.code);setCopied(key);setCopyError(false)}catch{setCopyError(true);setCopied('')}}}>{copied===key?(bn?'কপি হয়েছে':'Copied!'):c.code}<small>{copied===key?'✓':bn?'কপি করুন':'Copy code'}</small></button></article>})}</div>
      <small role="status">{copyError?(bn?'কোডটি নিজে কপি করুন।':'Copy unavailable. Please select the code manually.'):tr('Confirm eligibility with the store.')}</small>
    </section>}
    <div id="deal-products"/>
  </>
}
function Listing({ path, list, params, heading, menu, state, coupons, brandPage }) {
  const { tr, digits } = useLanguage()

  const url = (page) => {
    const query = new URLSearchParams({...params, page})
    if (page === 1) query.delete('page')
    return path + (query.size ? '?' + query : '')
  }
  return (
    <>
      <div className="crumb">
        <a href="/">{tr("Home")}</a> / {brandPage&&<><a href="/brands">{tr("All brands")}</a> / </>}{heading}
      </div>
      <CategoryLinks menu={menu} path={path}/>
      {path === '/deals' && <DealsIntro coupons={coupons} />}
      <div className="row">
        <h1 className={brandPage?'brand-page-title':undefined}>{brandPage?.logo&&<BrandMark item={brandPage}/>}{heading}</h1>
        {list && (
          <div className="listing-filters">
          {!brandPage&&<select aria-label={tr('Brand')} value={params.brand || ''} onChange={event=>{
            const query=new URLSearchParams(params)
            query.delete('page')
            if (event.target.value) query.set('brand',event.target.value)
            else query.delete('brand')
            location.assign(path+(query.size?'?'+query:''))
          }}>
            <option value="">{tr('All brands')}</option>
            {(menu.brands || []).map(brand=><option key={brand} value={brand}>{brand}</option>)}
          </select>}
          <select
            aria-label={tr("Sort products")}
            value={params.sort || 'popular'}
            onChange={(e) =>
              location.assign(path + '?' + new URLSearchParams({ ...params, page: 1, sort: e.target.value }))
            }
          >
            <option value="popular">{tr("Featured first")}</option>
            <option value="low">{tr("Total, low to high")}</option>
            <option value="high">{tr("Total, high to low")}</option>
          </select>
          </div>
        )}
      </div>
      {path === '/saved' ? (
        <Saved state={state} />
      ) : path === '/stores' ? (
        <Stores menu={menu} />
      ) : (
        <>
          <p>
            {digits(list.total)} {tr(list.total === 1 ? 'configuration' : 'configurations')} {tr("· Item prices in BDT · Ranked by known totals")}
          </p>
          <Grid items={list.items} state={state} />
          {list.pages > 1 && (
            <nav className="pages">
              {list.page > 1 && (
                <a href={url(list.page - 1)}>
                  <ArrowLeft />
                  {tr("Previous")}
                </a>
              )}
              {digits(list.page)} / {digits(list.pages)}
              {list.page < list.pages && (
                <a href={url(list.page + 1)}>
                  {tr("Next")}
                  <ArrowRight />
                </a>
              )}
            </nav>
          )}
        </>
      )}
    </>
  )
}
export default function App(props) {
  const { tr, lang } = useLanguage()

  const [open,setOpen]=useState(false)
  const dialog=useRef(null)
  const help=()=>{setOpen(false);dialog.current.showModal()}
  const [account, setAccount] = useState(null)
  const [saveError, setSaveError] = useState('')
  const saving = useRef(false)
  const [saved, set] = useState([]),
    [ready, mark] = useState(false),
    [warn, warning] = useState(false)
  const key = 'costbd.live.saved'
  useEffect(() => {
    try {
      const a = JSON.parse(localStorage.getItem(key) || '[]')
      if (Array.isArray(a)) set(a.filter((v) => typeof v === 'string').slice(0, 50))
    } catch {
      warning(true)
    }
    portal('session')
      .then((session) => {
        setAccount(session)
        if (session.user?.role === 'customer') set(session.saved)
      })
      .catch(() => setSaveError(tr("Account connection unavailable. Saves will stay on this device.")))
      .finally(() => mark(true))
  }, [key])
  async function persist(a) {
    if (!ready || saving.current) return
    if (account?.user?.role === 'customer') {
      saving.current = true
      setSaveError('')
      try {
        const add = a.filter((sku) => !saved.includes(sku))
        const remove = saved.filter((sku) => !a.includes(sku))
        if (add.length && saved.length >= 50) throw new Error(tr("Your list is full. Remove a product first."))
        for (const sku of [...remove, ...add]) {
          const result = await portal('watch', { sku, remove: remove.includes(sku) }, account.csrf)
          set(result.saved)
        }
      } catch (e) {
        setSaveError(e.message)
      } finally {
        saving.current = false
      }
      return
    }
    set(a)
    try {
      localStorage.setItem(key, JSON.stringify(a))
    } catch {
      warning(true)
    }
  }
  const state = {
    saved,
    ready,
    account,
    setTarget: async (sku,target_minor)=>{if(!account?.csrf) throw new Error('Please sign in.');const result=await portal('watch',{sku,target_minor},account.csrf);set(result.saved)},
    toggle: (sku) =>
      persist(saved.includes(sku) ? saved.filter((i) => i !== sku) : [sku, ...saved].slice(0, 50)),
    clearUnavailable: (items) => persist(items.map((p) => p.sku)),
  }
  return (
    <div className={props.path==='/'?'cb-site cb-front':props.directory||props.brandPage?'cb-site cb-brand-view':'cb-site'}>
      <Header {...props} saved={saved} account={account} {...{open,setOpen,help}} />
      <Help dialog={dialog}/>
      <main className={props.shop && !props.detail ? "wrap store-page-wrap" : props.path === "/deals" ? "wrap deals-page" : props.path === "/" ? "cb-home" : "wrap"}>
        {saveError && !props.legal && <p role="alert">{tr(saveError)}</p>}
        {warn && <p role="alert">{tr("This browser cannot save your list permanently.")}</p>}
        {props.path !== '/deals' && props.path !== '/' && !props.shop && props.coupons?.length > 0 && <section><h2>{tr("Store coupons")}</h2>{props.coupons.map(c=><article key={c.store+c.code} style={{padding:16,border:"1px solid #ddd",marginBottom:10,borderRadius:8}}><strong>{c.code} · {c.store}</strong><p>{c.terms}</p><small>{tr("Expires")} {c.ends_at} {tr("UTC · Confirm eligibility with the store.")}</small></article>)}</section>}
        {props.legal ? <Legal path={props.path}/> : props.directory ? <BrandDirectory items={props.directory}/> : props.detail ? (
          <Detail key={props.detail.selected.sku} {...props} state={state} />
        ) : props.shop ? (
          <StorePage {...props} state={state} Card={Card} Save={Save} />
        ) : props.path === '/' ? (
          <Home {...props} state={state} showMenu={()=>{window.scrollTo(0,0);setOpen(true)}} />
        ) : (
          <Listing {...props} heading={pageHeading(props, lang)} state={state} />
        )}
      </main>
      <Footer menu={props.menu} links={props.links} help={help}/>
    </div>
  )
}
