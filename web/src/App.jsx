import StorePage from './StorePage'
import {HomeLogo} from './HomepageManager'
import {pageHeading} from '../i18n.mjs'
import {useLanguage, LanguageButton} from './Language'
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
  X,
  Info,
  UserRound,
  Gift, PackageSearch, Tag, ShoppingBag,
} from 'lucide-react'

import { Cart } from './Commerce'
import { portal } from './portal-api'
const money = (n) =>
  n == null ? 'Unknown' : '৳' + (n / 100).toLocaleString('en-IN', { maximumFractionDigits: 2 })
const link = (p) => '/product/' + p.slug + '?sku=' + encodeURIComponent(p.sku)
function Brand() {
  

  return (
    <a href="/" className="brand">
      <img alt="" width="34" height="34" src="/favicon.svg" />
      Cost<span>BD</span>
    </a>
  )
}
function Header({ menu, saved, params, path, account }) {
  const { tr, digits } = useLanguage()

  const ref = useRef()
  useEffect(() => {
    const close = (e) => {
      if (!ref.current?.contains(e.target) || e.key === 'Escape') ref.current?.removeAttribute('open')
    }
    document.addEventListener('pointerdown', close)
    document.addEventListener('keydown', close)
    return () => {
      document.removeEventListener('pointerdown', close)
      document.removeEventListener('keydown', close)
    }
  }, [])
  return (
    <header>
      <div className="wrap bar">
        <Brand />
        <form action="/products" role="search">
          <Search size={20} />
          <input
            type="search"
            name="q"
            maxLength={80}
            defaultValue={params.q}
            aria-label={tr("Search products")}
            placeholder={tr("Search products or stores…")}
          />
          <button>{tr("Search")}</button>
        </form>
        <div className="tools">
          <LanguageButton />
          <details className="account-nav">
            <summary>
              <UserRound size={20} />
              {account?.user ? tr("My panel") : tr("Sign in")}
              <ChevronDown size={13} />
            </summary>
            <div className="drop">
              <a href="/customer">{tr("Customer panel")}</a>
              <a href="/vendor">{tr("Vendor panel")}</a>
              <a href="/admin">{tr("Admin panel")}</a>
            </div>
          </details>
          <a href="/saved" aria-label={tr("Saved")}>
            <Heart size={21} />
            {tr("Saved")}{saved.length > 0 && <b>{digits(saved.length)}</b>}
          </a>
          <Cart account={account} demo={menu.demo} />
          <a href="/stores">
            <Store size={21} />
            {tr("Stores")}
          </a>
        </div>
      </div>
      <div className="wrap nav">
        <details ref={ref}>
          <summary>
            <LayoutGrid size={17} />
            {tr("All categories")}
            <ChevronDown size={15} />
          </summary>
          <div className="drop">
            {menu.categories.map((c) => (
              <a href={'/category/' + c.slug} key={c.slug}>
                {tr(c.name)}
              </a>
            ))}
            <a href="/products">{tr("All products")}</a>
          </div>
        </details>
        <nav>
          {menu.categories.slice(0, 6).map((c) => (
            <a
              key={c.slug}
              className={path === '/category/' + c.slug ? 'active' : ''}
              href={'/category/' + c.slug}
            >
              {tr(c.name)}
            </a>
          ))}
        </nav>
        <a href="/deals" className="hot">
          <Flame size={17} fill="#ff772f" stroke="#ff772f" />
          {tr("Today's deals")}
        </a>
      </div>
    </header>
  )
}
function Hero({ items }) {
  const { locale } = useLanguage()
  const bn = locale === 'bn-BD'
  const [slide,setSlide] = useState(0)
  const slides = bn ? [['স্মার্ট কেনাকাটা','আরও সাশ্রয়'],['সেরা অফার','সেরা দাম'],['দাম তুলনা করুন','সঠিক পণ্য বাছুন'],['নতুন পণ্য','নতুন সাশ্রয়']] : [['Shop Smarter','Save More'],['Best Deals','Better Prices'],['Compare Prices','Choose Wisely'],['Discover More','Spend Less']]
  const unique = [...new Map(items.filter(p=>p.image).map(p=>[p.slug,p])).values()]
  const preferred = ['apple-iphone-13-pro','apple-macbook-pro-14','apple-airpods','apple-watch-series-4'].map(slug=>unique.find(p=>p.slug===slug)).filter(Boolean)
  const pool = [...new Map([...preferred,...unique].map(p=>[p.slug,p])).values()]
  const picks = Array.from({length:Math.min(4,pool.length)},(_,i)=>pool[(i+slide)%pool.length])
  return <section className="hero home-hero">
    <div className="copy"><div className="home-kicker">✓ {bn?'সেরা অফার। সেরা দোকান।':'Best Deals. Best Stores.'}</div><h1>{slides[slide][0]}<br/><span>{slides[slide][1]}</span></h1><p>{bn?'বিভিন্ন দোকানের দাম তুলনা করে সেরা অফার পান!':'Compare prices from multiple stores and get the best deal!'}</p><a className="btn" href="/products">{bn?'কেনাকাটা করুন':'Shop Now'} <ArrowRight size={18}/></a></div>
    <div className="home-hero-art" aria-label={bn?'নির্বাচিত পণ্য':'Featured products'}>{picks.map((p,i)=><a key={p.slug} className={'home-art-item art-'+i} href={link(p)}><img src={p.image} alt={p.name}/></a>)}<Tag className="home-hero-tag" size={54}/></div>
    <div className="home-dots">{slides.map((_,i)=><button key={i} type="button" aria-label={'Slide '+(i+1)} aria-pressed={slide===i} onClick={()=>setSlide(i)}/>)}</div>
  </section>
}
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
function Home({ menu, deals, list, state, homeStores, coupons = [] }) {
  const { tr, locale } = useLanguage()
  const bn = locale === 'bn-BD'
  const [brand,setBrand] = useState('')
  const [sort,setSort] = useState('popular')
  const items = [...new Map([...deals.items,...list.items].map(p=>[p.sku,p])).values()]
  const brands = (menu.brands || []).filter(b=>typeof b==='string' && items.some(p=>p.brand===b || p.name.toLowerCase().startsWith(b.toLowerCase())))
  const visible = items.filter(p=>!brand || p.brand===brand || p.name.toLowerCase().startsWith(brand.toLowerCase()))
  if(sort!=='popular') visible.sort((a,b)=>sort==='low'? (a.price_minor??Infinity)-(b.price_minor??Infinity):(b.price_minor??-1)-(a.price_minor??-1))
  const c = coupons[0]
  return <>
    <Hero items={items}/>
    {c && <section className="home-coupon-strip"><div className="home-coupon-heading"><Tag size={34}/><div><h2>{tr('Store coupons')}</h2><small>{bn?'দোকানের বিশেষ কুপন':'Grab exclusive coupons from top stores'}</small></div></div><div className="home-coupon-info"><span className="home-coupon-code">{c.code}</span><div><strong>{c.code} · {c.store}</strong><div>{c.terms}</div><small>{tr('Expires')} {c.ends_at} UTC</small></div></div><a className="outline" href="/deals">{bn?'কুপন দেখুন':'View Coupon'} <ArrowRight size={15}/></a><a className="home-all-coupons" href="/deals">{bn?'সব কুপন':'See all coupons'} <ArrowRight size={15}/></a></section>}
    {items.length>0 && <section className="home-products"><div className="home-products-heading"><div className="store-heading-copy"><Flame size={36} fill="#ff972e" stroke="#ff972e"/><div><h2>{tr("Today's deals")}</h2><p>{bn?'সেরা দামে সেরা পণ্য':'Top products with amazing prices'}</p></div></div><div className="listing-filters"><select aria-label={tr('Brand')} value={brand} onChange={e=>setBrand(e.target.value)}><option value="">{tr('All brands')}</option>{brands.map(b=><option key={b}>{b}</option>)}</select><select aria-label={tr('Sort products')} value={sort} onChange={e=>setSort(e.target.value)}><option value="popular">{tr('Featured first')}</option><option value="low">{tr('Total, low to high')}</option><option value="high">{tr('Total, high to low')}</option></select></div></div><Grid state={state} items={visible}/></section>}
    {(homeStores ?? menu.stores).length > 0 && <><div className="store-section-heading"><div className="store-heading-copy"><Store size={32}/><div><h2>{tr("Top Stores")}</h2><p>{tr("Explore stores and compare prices")}</p></div></div><a href="/stores">{tr("View all stores")} <ArrowRight size={16}/></a></div><Stores homepage menu={{...menu,stores:homeStores ?? menu.stores.slice(0,10)}} /></>}
    <StorePromo />
  </>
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
function StorePromo() {
  const { tr } = useLanguage()
  return <section className="store-promo">
    <div className="store-promo-gift" aria-hidden="true"><Gift size={64} strokeWidth={1.5}/></div>
    <div className="store-promo-copy"><h2>{tr("Save More with CostBD")}</h2><p>{tr("Compare. Choose. Save.")}</p></div>
    <a className="store-promo-cta" href="/products">{tr("Start Shopping")} <ArrowRight size={16}/></a>
    <div className="store-promo-features">{[[Scale,"Compare prices"],[PackageSearch,"Browse products"],[Tag,"Current offers"],[ShoppingBag,"Stores"]].map(([Icon,label])=><span key={label}><Icon size={25}/>{tr(label)}</span>)}</div>
  </section>
}
function History({ points }) {
  const { tr, digits, locale } = useLanguage()

  if (points.length < 2) return <p>{tr("More observations are needed for a price history.")}</p>
  const prices = points.map((x) => Number(x.price_minor)),
    max = Math.max(...prices)
  return (
    <>
      <p>{tr("Lowest item price by date across currently available offers. Delivery excluded.")}</p>
      <div className="chart">
        {points.map(({ day, price_minor: p }) => (
          <div className="hist" key={day}>
            <b>{digits(tr(money(p)))}</b>
            <span style={{ height: Math.max(2, (92 * Number(p)) / max) + 'px' }}></span>
            <small>
              {new Date(day + 'T00:00:00Z').toLocaleDateString(locale, {
                day: 'numeric',
                month: 'short',
                timeZone: 'UTC',
              })}
            </small>
          </div>
        ))}
      </div>
    </>
  )
}
function Detail({ detail, menu, state }) {
  const { tr, digits, locale } = useLanguage()

  const { product: p, variants, selected, offers, history, specs } = detail
  const [itemSort, setSort] = useState(false),
    [chosen, setChosen] = useState(null)
  const ref = useRef()
  const [galleryImage,setGalleryImage]=useState(null)
  const gallery=Array.from(new Set([p.image,...(p.gallery||[])].filter(Boolean)))
  const rows = itemSort ? [...offers].sort((a, b) => a.price_minor - b.price_minor) : offers
  const best = offers[0]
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
            {p.description || specs?.Feature} · {tr(specs?.Condition || "")}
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
                {activeOffer.purchase_type !== 'external' ? <button className="btn" onClick={()=>window.dispatchEvent(new CustomEvent('costbd-add',{detail:{...activeOffer,name:p.name}}))}>{tr("Add to cart")}</button> : Number(activeOffer.has_destination) ? <a className="btn" href={'/go/'+activeOffer.offer_id} target="_blank" rel="sponsored nofollow noopener">{tr("Visit store")} <ArrowUpRight size={16}/></a> : <button className="outline" onClick={()=>{setChosen(activeOffer);ref.current.showModal()}}>{tr("Demo offer")}</button>}
                <a className="outline" href="#offers">{tr("Compare prices")}</a>
              </div>
            </>
          ) : (
            <p>{tr("No fresh in-stock offers for this configuration.")}</p>
          )}
        </div>
      </section>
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
              ) : !Number(o.has_destination) ? (
                <button
                  className="outline"
                  onClick={() => {
                    setChosen(o)
                    ref.current.showModal()
                  }}
                >
                  {tr("Demo offer")} <ArrowUpRight size={16} />
                </button>
              ) : (
                <a className="btn" href={'/go/' + o.offer_id} target="_blank" rel="sponsored nofollow noopener">
                  {tr("Buy on")} {o.store} <ArrowUpRight size={16} />
                </a>
              )}
            </div>
          ))}
        </div>
        {best?.previous_minor && (
          <p className="note">
            {tr("Previous price")} {digits(tr(money(best.previous_minor)))} ·{' '}
            {menu.demo
              ? tr("Illustrative discount")
              : tr("Lowest price observed at this store in the 30 days before the drop")}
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
      <History points={history} />
      <dialog ref={ref}>
        <button className="heart" aria-label={tr("Close offer")} onClick={() => ref.current.close()}>
          <X size={18} />
        </button>
        {chosen && (
          <>
            <span className="eyebrow">{tr("Demo offer ·")} {chosen.store}</span>
            <h2>{p.name}</h2>
            <p>{selected.label}</p>
            <div className="amount">{digits(tr(money(chosen.price_minor)))}</div>
            <p>
              {tr("Delivery")} {chosen.delivery_minor === 0 ? tr("is free") : digits(tr(money(chosen.delivery_minor)))} {tr("· Total")}{' '}
              {digits(tr(money(chosen.total_minor)))}
            </p>
            <p>{tr("This example uses a fictional store. Purchasing is disabled.")}</p>
            <button className="btn" onClick={() => ref.current.close()}>
              {tr("Back to comparisons")}
            </button>
          </>
        )}
      </dialog>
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
function Listing({ path, list, params, heading, menu, state, coupons }) {
  const { tr, digits } = useLanguage()

  const url = (page) => {
    const query = new URLSearchParams({...params, page})
    if (page === 1) query.delete('page')
    return path + (query.size ? '?' + query : '')
  }
  return (
    <>
      <div className="crumb">
        <a href="/">{tr("Home")}</a> / {heading}
      </div>
      {path === '/deals' && <DealsIntro coupons={coupons} />}
      <div className="row">
        <h1>{heading}</h1>
        {list && (
          <div className="listing-filters">
          <select aria-label={tr('Brand')} value={params.brand || ''} onChange={event=>{
            const query=new URLSearchParams(params)
            query.delete('page')
            if (event.target.value) query.set('brand',event.target.value)
            else query.delete('brand')
            location.assign(path+(query.size?'?'+query:''))
          }}>
            <option value="">{tr('All brands')}</option>
            {(menu.brands || []).map(brand=><option key={brand} value={brand}>{brand}</option>)}
          </select>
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

  const [account, setAccount] = useState(null)
  const [saveError, setSaveError] = useState('')
  const saving = useRef(false)
  const [saved, set] = useState([]),
    [ready, mark] = useState(false),
    [warn, warning] = useState(false)
  const key = 'costbd.' + (props.menu.demo ? 'demo' : 'live') + '.saved'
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
    toggle: (sku) =>
      persist(saved.includes(sku) ? saved.filter((i) => i !== sku) : [sku, ...saved].slice(0, 50)),
    clearUnavailable: (items) => persist(items.map((p) => p.sku)),
  }
  return (
    <>
      <Header {...props} saved={saved} account={account} />
      <main className={props.shop && !props.detail ? "wrap store-page-wrap" : props.path === "/deals" ? "wrap deals-page" : props.path === "/" ? "wrap home-reference" : "wrap"}>
        {saveError && <p role="alert">{tr(saveError)}</p>}
        {warn && <p role="alert">{tr("This browser cannot save your list permanently.")}</p>}
        {props.path !== '/deals' && props.path !== '/' && !props.shop && props.coupons?.length > 0 && <section><h2>{tr("Store coupons")}</h2>{props.coupons.map(c=><article key={c.store+c.code} style={{padding:16,border:"1px solid #ddd",marginBottom:10,borderRadius:8}}><strong>{c.code} · {c.store}</strong><p>{c.terms}</p><small>{tr("Expires")} {c.ends_at} {tr("UTC · Confirm eligibility with the store.")}</small></article>)}</section>}
        {props.detail ? (
          <Detail key={props.detail.selected.sku} {...props} state={state} />
        ) : props.shop ? (
          <StorePage {...props} state={state} Card={Card} Save={Save} />
        ) : props.path === '/' ? (
          <Home {...props} state={state} />
        ) : (
          <Listing {...props} heading={pageHeading(props, lang)} state={state} />
        )}
      </main>
      <footer>
        <div className="wrap">
          <Brand />
          <a href="/products">{tr("All products")}</a>
          <a href="/deals">{tr("Deals")}</a>
          <a href="/stores">{tr("Stores")}</a>
          <a href="/saved" aria-label={tr("Saved")}>{tr("Saved")}</a>
          <a href="/customer">{tr("Customer panel")}</a>
          <a href="/vendor">{tr("Vendor panel")}</a>
          <a href="/admin">{tr("Admin panel")}</a>
          <span>{tr("Bangladesh · BDT")}</span>
        </div>
      </footer>
    </>
  )
}
