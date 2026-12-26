import FooterSettings from './FooterSettings'
import {Share2} from 'lucide-react'
import {categoryTree,validParents} from './category-tree'
import CsvManager from './CsvManager'
import HomepageManager from './HomepageManager'
import Paging, {usePage} from './Paging'
import {useLanguage, LanguageButton} from './Language'
import VendorMatching from './VendorMatching'
import StoreLogo from './StoreLogo'
import VendorStorePage from './VendorStorePage'
import Security from './Security'
import Publisher from './Publisher'
import Affiliate from './Affiliate'
import Finance from './Finance'
import Shipping from './Shipping'
import Payments from './Payments'
import Promotions from './Promotions'
import { Orders } from './Orders'
import React, { useState, useEffect, useRef, useMemo } from 'react'
import {
  LayoutDashboard,
  Users,
  Store,
  Package,
  Heart,
  ArrowUpRight,
  Tags,
  UserRound,
  LogOut,
  Plus,
  Pencil,
  Search,
  Check,
  ShieldCheck,
  Menu,
  X,
  ArrowLeft,
  ChevronRight,
  Bell,
  Eye,
  EyeOff,
  History,
  Tag,
  MousePointerClick,
  ShoppingBag,
  Layers3,
  ArrowRight,
} from 'lucide-react'
import { portal } from './portal-api'
import './portal.css'

const labels = { admin: 'Admin', vendor: 'Vendor', customer: 'Customer' }
const roles = { admin: ShieldCheck, vendor: Store, customer: UserRound }
const fmt = (n) =>
  n == null ? 'Unknown' : '৳' + (n / 100).toLocaleString('en-IN', { maximumFractionDigits: 2 })
const minor = (v) => (v === '' ? null : Math.round(Number(v) * 100))
const date = (t, locale) =>
  new Date(t.replace(' ', 'T') + 'Z').toLocaleString(locale, {
    day: 'numeric',
    month: 'short',
    hour: '2-digit',
    minute: '2-digit',
    timeZone: 'Asia/Dhaka',
  })
const number = (n) => (n == null ? '' : n / 100)
import {productLink as url} from '../product-link.mjs'
function Logo() {
  

  return (
    <a href="/" className="brand">
      <img src="/favicon.svg" width="29" height="29" alt="" />
      Cost<span>BD</span>
    </a>
  )
}
function Field({ name, label, type = 'text', value, children, ...props }) {
  const { tr } = useLanguage()

  return (
    <label className="field">
      <span>{tr(label)}</span>
      {children || <input name={name} type={type} defaultValue={value ?? ''} required {...props} />}
    </label>
  )
}
function Pass({ name = 'password', label = 'Password', newPass = false, optional = false }) {
  const { tr } = useLanguage()

  const [show, set] = useState(false)
  return (
    <Field label={label}>
      <span className="pass">
        <input
          name={name}
          required={!optional}
          minLength={newPass ? 12 : 1}
          maxLength={72}
          type={show ? 'text' : 'password'}
          autoComplete={newPass ? 'new-password' : 'current-password'}
        />
        <button
          type="button"
          aria-label={show ? tr("Hide password") : tr("Show password")}
          onClick={() => set(!show)}
        >
          {show ? <EyeOff /> : <Eye />}
        </button>
      </span>
    </Field>
  )
}
const values = (e) => {
  e.preventDefault()
  return Object.fromEntries(new FormData(e.currentTarget))
}
function Access({ role, session, perform, error, busy }) {
  const { tr, locale } = useLanguage()

  const [join, set] = useState(false)
  const verifying = session.verification_required === true
  const Icon = verifying ? ShieldCheck : roles[role]
  return (
    <div className="entry">
      <section>
        <Logo />
        <LanguageButton />
        <div className="entry-body">
          <span className="iconbox">
            <Icon />
          </span>
          <h1>
            {verifying ? tr("Two-factor authentication") : join
              ? role === 'vendor'
                ? tr("Apply as a vendor")
                : tr("Create your account")
              : tr(labels[role]) + (locale==='bn-BD'?' হিসেবে ':' ') + tr('sign in')}
          </h1>
          <p>
            {verifying
              ? tr("Enter the six-digit code from your authenticator app or use your recovery code.")
              : join ? tr("Choose a password of at least 12 characters.")
              : tr({
                  admin: 'Manage the catalogue, stores and user access.',
                  vendor: 'Manage your store, prices and availability.',
                  customer: 'Follow prices and manage your saved products.',
                }[role])}
          </p>
          {role==='customer' && session.google_enabled && !verifying && <>
            <button type="button" className="google-access" disabled={busy} onClick={()=>perform('google-start',{})}>
              <svg width="20" height="20" viewBox="0 0 24 24" aria-hidden="true">
                <path fill="#4285F4" d="M22.56 12.25c0-.78-.07-1.53-.2-2.25H12v4.26h5.92a5.06 5.06 0 0 1-2.2 3.32v2.77h3.56c2.08-1.92 3.28-4.74 3.28-8.1Z"/>
                <path fill="#34A853" d="M12 23c2.97 0 5.46-.98 7.28-2.65l-3.56-2.77c-.99.66-2.25 1.05-3.72 1.05-2.86 0-5.29-1.93-6.16-4.53H2.16v2.84A11 11 0 0 0 12 23Z"/>
                <path fill="#FBBC05" d="M5.84 14.1a6.6 6.6 0 0 1 0-4.2V7.06H2.16a11 11 0 0 0 0 9.88Z"/>
                <path fill="#EA4335" d="M12 5.37c1.62 0 3.07.56 4.21 1.65l3.15-3.15A10.55 10.55 0 0 0 12 1a11 11 0 0 0-9.84 6.06L5.84 9.9C6.71 7.3 9.14 5.37 12 5.37Z"/>
              </svg>
              {locale==='bn-BD'?'Google দিয়ে চালিয়ে যান':'Continue with Google'}
            </button>
            <div className="google-divider">{locale==='bn-BD'?'অথবা ইমেইল ব্যবহার করুন':'or use email'}</div>
          </>}
          <form key={verifying ? 'verify' : join ? 'register' : 'login'} onSubmit={(e) => {
            const data = values(e)
            if (verifying) perform('login-verify', { code: data.code.trim() })
            else perform(join ? 'register' : 'login', { ...data, role })
          }}>
            {verifying ? (
              <Field name="code" label={tr("Authenticator or recovery code")} autoComplete="one-time-code"
                autoCapitalize="none" spellCheck={false} maxLength={32} autoFocus />
            ) : <>
              {join && <Field label={tr("Full name")} name="name" maxLength={80} />}
              {join && role === 'vendor' && (
                <>
                  <Field label={tr("Store name")} name="store" />
                  <Field label={tr("Store domain")} name="host" placeholder="shop.example" />
                </>
              )}
              <Field
                label={tr("Email address")}
                type="email"
                autoComplete="email"
                name="email"
              />
              <Pass newPass={join} />
              {join && <Pass name="password_confirmation" label={tr("Confirm password")} newPass />}
            </>}
            {error && (
              <div className="bad" role="alert">
                {tr(error)}
              </div>
            )}
            <button className="primary" disabled={busy}>
              {busy ? tr("Please wait…") : verifying ? tr("Verify") : join ? tr("Submit registration") : tr("Sign in")}
              <ArrowRight />
            </button>
          </form>
          {verifying ? (
            <button className="textbtn" disabled={busy} onClick={() => perform('logout', {})}>
              {tr("Back to sign in")}
            </button>
          ) : role !== 'admin' && (
            <button className="textbtn" disabled={busy} onClick={() => set(!join)}>
              {join ? tr("Back to sign in") : role === 'customer' ? tr("Create an account") : tr("Register a new store")}
            </button>
          )}
        </div>
        <div className="cost-policy-links"><a href="/privacy-policy">Privacy Policy</a><a href="/terms-of-service">Terms of Service</a></div>
        <a className="back" href="/">
          <ArrowLeft />
          {tr("Back to shopping")}
        </a>
      </section>
      <aside>
        <div>
          <h2>{tr("Choose your panel")}</h2>
          {['vendor', 'customer'].map((r) => {
            const I = roles[r]
            return (
              <a key={r} className={role === r ? 'selected' : ''} href={'/' + r}>
                <I />
                <span>{tr(labels[r])} {tr("panel")}</span>
                <ChevronRight />
              </a>
            )
          })}
        </div>
      </aside>
    </div>
  )
}
const nav = {
  publisher: ['Affiliate publisher', Tag], publishers: ['Publishers', Users], finance: ['Finance', Tag], affiliate: ['Affiliate', Tag],
  overview: ['Overview', LayoutDashboard], csv: ['Import & Export', LayoutDashboard], homepage: ['Homepage management', LayoutDashboard], footer: ['Footer settings', Share2],
  products: ['Products', Package], matches: ['Product matching', Search],
  categories: ['Categories', Layers3],
  offers: ['Offers', Tags],
  stores: ['Stores', Store],
  brands: ['Brands', Tags],
  orders: ['Orders', ShoppingBag], shipping: ['Couriers', Tag], payments: ['Payments', Tag], deals: ['Deals', Tag], coupons: ['Coupons', Tags], alerts: ['Price alerts', Bell], notifications: ['Notifications', Bell],
  vendors: ['Vendors', Users],
  users: ['Users', Users],
  events: ['Activity log', History],
  items: ['Saved products', Heart],
  targets: ['Price targets', Bell],
  security: ['Security', ShieldCheck],
  'store-page': ['Store Page Management', Store],
  profile: ['Profile', UserRound],
}
const menus = {
  admin: ['overview', 'csv', 'homepage', 'footer', 'orders', 'products', 'offers', 'matches', 'categories', 'brands', 'deals', 'coupons', 'payments', 'finance', 'affiliate', 'publishers', 'shipping', 'stores', 'vendors', 'users', 'events', 'security', 'profile'],
  vendor: ['overview', 'csv', 'store-page', 'orders', 'products', 'matches', 'finance', 'security', 'profile'],
  customer: ['overview', 'orders', 'items', 'targets', 'alerts', 'notifications', 'publisher', 'security', 'profile'],
}
const status = (o) => o.offer_status || (
  !o.enabled
    ? 'In review'
    : !o.active
      ? 'Store paused'
      : !o.published
        ? 'Hidden'
        : !o.in_stock
          ? 'Out of stock'
          : !o.fresh
            ? 'Expired'
            : 'Live')
const reached = (p) => p.target_minor != null && p.total != null && p.total <= p.target_minor
function Badge({ children }) {
  const { tr } = useLanguage()

  return (
    <span
      className={
        'badge ' +
        (['Live', 'Active', 'Published', 'Reached'].includes(children)
          ? 'good'
          : ['In review', 'Review', 'Waiting'].includes(children)
            ? 'amber'
            : '')
      }
    >
      {tr(children)}
    </span>
  )
}
function Product({ p }) {
  

  return (
    <div className="productcell">
      <img src={p.image} alt="" />
      <div>
        <strong>{p.name}</strong>
        <small>{p.label || p.brand || p.slug}</small>
      </div>
    </div>
  )
}
function Overview({ role, d, go, edit }) {
  const { tr, digits } = useLanguage()

  const admin = role === 'admin',
    customer = role === 'customer'
  const pending = d.offers?.filter((o) => !o.enabled) || []
  const counts = customer
    ? [
        ['Saved products', d.items.length, Heart, 'items'],
        ['Price targets', d.items.filter((i) => i.target_minor).length, Bell, 'targets'],
        ['Targets reached', d.items.filter(reached).length, Check, 'targets'],
      ]
    : admin
      ? [
          ['Products', d.counts.products, Package, 'products'],
          ['Active stores', d.counts.stores, Store, 'stores'],
          ['Live store prices', d.counts.live, Tags, 'offers'],
          ['Users', d.counts.users, Users, 'users'],
        ]
      : [
          ['Live offers', d.offers.filter((o) => status(o) === 'Live').length, Tags, 'offers'],
          ['In review', pending.length, History, 'offers'],
          ['Store visits', d.offers.reduce((n, o) => n + Number(o.clicks), 0), MousePointerClick, 'offers'],
        ]
  return (
    <>
      <div className="metrics">
        {counts.map(([title, n, I, key]) => (
          <button key={title} onClick={() => go(key,admin && key==="offers"?"Live":"All")}>
            <span className="iconbox">
              <I />
            </span>
            <span>
              {tr(title)}
              <b>{digits(n)}</b>
            </span>
          </button>
        ))}
      </div>
      {customer ? (
        <section className="block">
          <div className="block-title">
            <h2>{tr("Watching now")}</h2>
            <a className="textbtn" href="/products">
              {tr("Browse products")} <ArrowUpRight />
            </a>
          </div>
          <Watchlist items={d.items} edit={edit} />
        </section>
      ) : (
        <div className="overview-grid">
          <section className="block">
            <div className="block-title">
              <h2>{admin ? tr('Recent store prices') : tr('Recent offers')}</h2>
              <button className="textbtn" onClick={() => go('offers')}>
                {tr("View all")} <ChevronRight />
              </button>
            </div>
            {d.offers
              .slice()
              .sort((a, b) => b.observed_at.localeCompare(a.observed_at))
              .slice(0, 6)
              .map((o) => (
                <button
                  className="offerline"
                  key={o.id}
                  disabled={!o.active && !admin}
                  onClick={() => { if (admin) go('offers','All','#'+o.id); else { const product=d.products.find(p=>p.slug===o.slug); if(product && !product.published && product.store_id===d.stores[0]?.id) edit('product',product); else edit('offer',o) } }}
                >
                  <Product p={o} />
                  <span className="sellername">{o.store}</span>
                  <strong>{digits(tr(fmt(o.price_minor)))}</strong>
                  <Badge>{status(o)}</Badge>
                </button>
              ))}
            {!d.offers.length && <Empty />}
          </section>
          <div>
            <section className="block">
              <div className="block-title">
                <h2>{admin ? tr("Store activity") : tr("Offer status")}</h2>
              </div>
              {admin
                ? d.stores.slice(0, 6).map((s) => {
                    const n = s.live
                    return (
                      <button className="storeline" key={s.id} onClick={() => go('stores')}>
                        <span className="avatar">{s.name[0]}</span>
                        <span>
                          {s.name}
                          <small>{s.active ? digits(n)+' '+tr('live offers') : tr("Review store")}</small>
                        </span>
                        <ChevronRight />
                      </button>
                    )
                  })
                : ['Live', 'In review', 'Out of stock', 'Expired', 'Hidden', 'Store paused'].map((t) => (
                    <button key={t} className="storeline" onClick={() => go('offers')}>
                      <span>{tr(t)}</span>
                      <b>{d.offers.filter((o) => status(o) === t).length}</b>
                    </button>
                  ))}
            </section>
            {admin && (
              <button className="queue" onClick={() => go("offers","In review")}>
                <ShieldCheck />
                <span>
                  {tr("Store price review")}<b>{digits(d.counts.pending)} {tr("pending")}</b>
                </span>
                <ArrowRight />
              </button>
            )}
          </div>
        </div>
      )}
    </>
  )
}
function Empty() {
  const { tr } = useLanguage()

  return <p className="blank">{tr("No items to show.")}</p>
}
function Watchlist({ items, edit, perform }) {
  const { tr, digits, locale } = useLanguage()

  return items.length ? (
    <div className="watched">
      {items.map((p) => (
        <div key={p.id}>
          <a href={url(p)}>
            <Product p={p} />
          </a>
          <small>{tr("Lowest known total")}</small>
          <h2>{p.total == null ? tr("Unavailable") : digits(tr(fmt(p.total)))}</h2>
          {p.target_minor ? (
            <p>
              {tr("Target")} {digits(tr(fmt(p.target_minor)))} <Badge>{reached(p) ? 'Reached' : 'Waiting'}</Badge>
            </p>
          ) : (
            <p>{tr("No price target")}</p>
          )}
          <div className="actions">
            <button className="light" onClick={() => edit('target', p)}>
              <Bell />
              {p.target_minor ? tr("Edit target") : tr("Set target")}
            </button>
            {perform && (
              <button
                className="textbtn"
                onClick={() => perform('watch', { sku: p.sku, remove: true }, tr("Product removed"))}
              >
                {tr("Remove")}
              </button>
            )}
          </div>
        </div>
      ))}
    </div>
  ) : (
    <div className="blank">
      {locale==='bn-BD'?'দাম অনুসরণ করতে ':tr("Save a product from the")+' '}
      <a className="textbtn" href="/products">
        {tr("catalogue")}
      </a>{' '}
      {locale==='bn-BD'?'থেকে একটি পণ্য সংরক্ষণ করুন।':tr("to start tracking it.")}
    </div>
  )
}
function Records({ offerView, tab, d, role, perform, edit, busy }) {
  const { tr, digits, locale } = useLanguage()

  const [q, set] = useState(''),
    [filter, choose] = useState(tab==='offers'?offerView.filter:'All')
  const [selected, setSelected] = useState([])
  useEffect(()=>setSelected([]),[d])
  const reviewing=tab==='offers' && role==='admin'
  const paging=usePage(tab,d,role==='admin',filter,reviewing?offerView.query:'')
  useEffect(()=>{if(reviewing)setSelected([])},[paging.data,reviewing])
  const top=useRef(null)
  useEffect(()=>{
    if(tab==='products'&&top.current?.getBoundingClientRect().top < -100)
      top.current.scrollIntoView({block:'start'})
  },[paging.data?.meta.page,paging.data?.meta.size])
  if(role==='admin'&&!paging.data) return <Paging state={paging}/>
  if(role==='admin') d=paging.data
  const rows = role==='admin'?d[tab]:(tab === 'targets' ? d.items.filter((i) => i.target_minor) : d[tab]).filter(
    (r) =>
      Object.values(r).some((v) => typeof v === 'string' && v.toLowerCase().includes(q.toLowerCase())) &&
      (filter === 'All' || status(r) === filter),
  )
  const admin = role === 'admin'
  const bulk = admin && tab === 'products'
  const picked = bulk ? selected : []
  const togglePick = id => setSelected(old=>old.some(p=>p.id===id)?old.filter(p=>p.id!==id):old.length<1000?[...old,rows.find(p=>p.id===id)]:old)
  const differentHost=r=>r.url && r.store_host && linkHost(r.url)!==r.store_host.toLowerCase()
  const moderateOffers=(list,active)=>{
    const offers=list.filter(r=>!!r.enabled!==active).map(({id,price_minor,url,variant_id,store_id})=>({id,price_minor,url,variant_id,store_id}))
    if(!offers.length)return
    const mismatches=active?list.filter(r=>!r.enabled && differentHost(r)).length:0
    const warning=mismatches?mismatches+' link(s) use a different domain from the store. Confirm you checked the destinations. ':'' 
    if((list.length>1 || mismatches) && !window.confirm(warning+(active?'Approve ':'Pause ')+offers.length+' offer(s)?'))return
    perform('moderate',{type:'offers',offers,active},active?'Approved. Only eligible offers appear on the storefront.':'Paused. These offers are now in review.')
  }
  const toggle = (r, on, yes, no) => (
    <button
      disabled={busy}
      className="light"
      onClick={() => perform('moderate', { type: tab, id: r.id, active: !on }, tr("Status updated"))}
    >
      {tr(on ? yes : no)}
    </button>
  )
  const change = (key, r) => (
    <button className="light" disabled={busy} onClick={() => edit(key, r)}>
      <Pencil />
      {tr("Edit")}
    </button>
  )
  const columns = {
    products: ['Product', 'Store', 'Variants', 'Status', 'Actions'],
    categories: ['Category','Parent category','Order','Products','URL','Actions'],
    offers: ['Product', admin ? tr("Store") : tr("Visits"), 'Price', 'Delivery', 'Status', 'Actions'],
    stores: ['Store', 'Domain', 'Listings', 'Status', 'Actions'],
    brands: ['Brand','Products','Status','Actions'],
    vendors: ['Name','Email','Store','Status','Actions'],
    users: ['Name', 'Email', 'Role', 'Status', 'Actions'],
    events: ['Time (Dhaka)', 'User', 'Action', 'Record ID'],
  }
  function cells(r) {
    switch (tab) {
      case 'products':
        return [
          <Product p={r} />,
          admin ? (r.store_names || tr('Not assigned')) : [...new Set(d.offers.filter(o=>o.slug===r.slug).map(o=>o.store))].join(', ') || tr("Not assigned"),
          r.variant_count ?? d.variants.filter((v) => v.slug === r.slug).length,
          <Badge>{r.published ? 'Published' : 'Pending review'}</Badge>,
          <div className="actions">
            {(admin || (!r.published && r.store_id===d.stores[0]?.id)) ? change('product', r) : d.offers.filter(o=>o.slug===r.slug).map(o=><button key={o.id} className="light" onClick={()=>edit('offer',o)}>Edit price: {o.label}</button>)}
            {admin && <><button className="light" disabled={busy || !r.published} onClick={()=>edit('product',r)}>{tr("Add store offer")}</button>
            <button className="light" disabled={busy} onClick={()=>edit('merge',r)}>{tr("Merge product")}</button>
            {!r.published&&<button className="light" disabled={busy} onClick={()=>perform('auto-merge-product',{source_id:r.id},'Product merged')}>Auto merge</button>}{toggle(r, r.published, tr("Hide"), tr("Publish"))}</>}{!admin&&<button className="light" disabled={busy} onClick={()=>{if(window.confirm('Disable all your prices for this product?'))perform('archive-vendor-product',{id:r.id},'Product prices disabled')}}>Remove listing</button>}
          </div>,
        ]
      case 'categories':
        return [
          <Product p={{...r,name:tr(r.name)}} />,
          r.parent_name ? tr(r.parent_name) : tr('Top level'),
          r.sort_order, r.product_count,
          <a className="textbtn" href={'/category/' + r.slug}>{r.slug}</a>,
          <div className="actions">{change('category',r)}
          {r.depth<3 && <button type="button" disabled={busy} className="light" onClick={()=>edit('category',{parent_id:r.id})}>+ {tr('Add child')}</button>}</div>,
        ]
      case 'offers':
        return [
          <Product p={r} />,
          admin ? <div><strong>{r.store}</strong><br/>{r.url && /^https:\/\//i.test(r.url)?<a className="textbtn" href={r.url} target="_blank" rel="noopener noreferrer" title={r.url}>{linkHost(r.url)||'View link'} ↗</a>:<small>{r.purchase_type==='external'?'Missing URL':r.purchase_type}</small>}{differentHost(r)&&<div style={{color:'#924500',fontSize:12}}>Different domain · Store uses {r.store_host}</div>}</div> : r.clicks,
          digits(tr(fmt(r.price_minor))),
          r.delivery_minor === 0 ? tr("Free") : digits(tr(fmt(r.delivery_minor))),
          <Badge>{status(r)}</Badge>,
          <div className="actions">
            {(admin || r.active) && change('offer', r)}
             {admin && <button className={r.enabled?'light':'primary'} disabled={busy||paging.loading||!!paging.error} onClick={()=>moderateOffers([r],!r.enabled)}>{tr(r.enabled?'Pause':'Approve')}</button>}
          </div>,
        ]
      case 'brands':
        return [<span className="store-list-name admin-brand">{r.logo&&<img src={r.logo} alt="" loading="lazy" referrerPolicy="no-referrer" onError={e=>e.currentTarget.hidden=true}/>}{r.active?<a href={'/brand/'+r.slug}>{r.name}</a>:r.name}</span>,r.product_count,<Badge>{r.active?'Active':'Archived'}</Badge>,<div className="actions">{change('brand',r)}<button className="light" disabled={busy} onClick={()=>perform('brand',{id:r.id,name:r.name,active:!r.active},tr("Brand status updated"))}>{r.active?tr("Archive"):tr("Restore")}</button></div>]
      case 'vendors':
        return [r.name,r.email,d.stores.find(s=>s.id===r.store_id)?.name,<Badge>{r.active?'Active':'Suspended'}</Badge>,<div className="actions">{change('vendor',r)}<button className="light" disabled={busy} onClick={()=>perform('moderate',{type:'users',id:r.id,active:!r.active},tr("Vendor status updated"))}>{r.active?tr("Suspend"):tr("Restore")}</button></div>]
      case 'stores':
        return [
          <span className="store-list-name">{r.logo&&<img src={r.logo} alt="" loading="lazy" referrerPolicy="no-referrer" onError={e=>e.currentTarget.hidden=true}/>}{r.name}</span>,
          r.host,
          r.listing_count,
          <Badge>{r.active ? 'Active' : 'Review'}</Badge>,
          <div className="actions">{change('store',r)}{toggle(r, r.active, tr("Pause"), tr("Approve"))}</div>,
        ]
      case 'users':
        return [
          r.name,
          r.email,
          tr(r.role),
          <Badge>{r.active ? 'Active' : 'Suspended'}</Badge>,
          r.role === 'admin' ? tr("Protected") : toggle(r, r.active, tr("Suspend"), tr("Restore")),
        ]
      case 'events':
        return [date(r.created_at, locale), r.name, r.action, r.record_id]
    }
  }
  return (
    <div className="block" ref={top} style={{scrollMarginTop:80}}>
      <div className="block-title">
        <div className="find">
          <Search />
          <input
            type="search"
            placeholder={locale==='bn-BD'?tr(nav[tab][0])+' খুঁজুন':'Search '+nav[tab][0].toLowerCase()}
            aria-label={tr("Filter records")}
            value={admin?paging.query:q} maxLength={120}
            onChange={(e) => admin?paging.search(e.target.value):set(e.target.value)}
          />
        </div>
        {tab === 'offers' && (
          <select aria-label={tr("Offer status")} value={filter} onChange={e => {choose(e.target.value);paging.go(1)}}>
            {['All', 'In review', 'Live', 'Out of stock', 'Expired', 'Hidden', 'Store paused','Scheduled','Needs edit'].map((s) => (
              <option key={s} value={s}>{tr(s)}</option>
            ))}
          </select>
        )}
        {reviewing && <div className="actions">
          <button className="light" disabled={busy||paging.loading||!rows.length} onClick={()=>setSelected(selected.length===rows.length?[]:rows)}>{selected.length && selected.length===rows.length?'Clear selection':'Select all on page'}</button>
          {[true,false].map(active=><button key={String(active)} className={active?'primary':'light'} disabled={busy||paging.loading||!!paging.error||!selected.some(r=>!!r.enabled!==active)} onClick={()=>moderateOffers(selected,active)}>{active?'Approve selected':'Pause selected'} ({selected.filter(r=>!!r.enabled!==active).length})</button>)}
        </div>}
        {bulk && <div className="actions"><button className="light" disabled={busy || paging.loading || !rows.length || new Set([...picked.map(p=>p.id),...rows.map(p=>p.id)]).size>1000} onClick={()=>setSelected(old=>[...new Map([...old,...rows].map(p=>[p.id,p])).values()])}>Select all on page</button><button className="primary" disabled={busy || !picked.length} onClick={()=>perform('bulk-products',{action:'publish',product_ids:picked.map(p=>p.id),confirmed:true},'Selected products published')}>Publish selected ({picked.length})</button><button className="light" style={{color:'#b91c1c'}} disabled={busy || !picked.length} onClick={()=>{if(window.confirm(`Permanently delete ${picked.length} selected products and their related catalog records? This cannot be undone.`))perform('bulk-products',{action:'delete',product_ids:picked.map(p=>p.id),confirmed:true},'Selected products deleted')}}>Delete selected ({picked.length})</button><button className="primary" disabled={busy || picked.length<2 || picked.length>50 || !picked.some(p=>p.published)} onClick={()=>edit('bulk-merge',{products:picked})}>Merge ({picked.length})</button><button className="light" disabled={!picked.length || busy} onClick={()=>setSelected([])}>Clear selection</button></div>}
        {bulk?<small>{digits(rows.length)} products on this page</small>:<small>{digits(admin?d.meta.total:rows.length)} {tr((admin?d.meta.total:rows.length)===1?"result":"results")}</small>}
      </div>
      {tab==='categories' && !paging.query && d.meta.total===0 && <div className="tree-setup"><h3>{tr('Organize your categories')}</h3>
        <p>{tr('Create your own categories or start with a retail category tree. No products or prices will be added.')}</p>
        <button type="button" className="primary" disabled={busy} onClick={()=>perform('category',{install_tree:true},tr('Categories created'))}>{tr('Create starter categories')}</button></div>}
      {bulk&&<Paging state={paging} position="top"/>}
      {role === 'customer' ? (
        <Watchlist items={rows} edit={edit} perform={perform} />
      ) : rows.length ? (
        <div className="scroll">
          <table>
            <thead>
              <tr>
                {(bulk||reviewing) && <th scope="col">Select</th>}
                {columns[tab].map((c) => (
                  <th key={c}>{tr(c)}</th>
                ))}
              </tr>
            </thead>
            <tbody>
              {rows.map((r) => (
                <tr key={r.id}>
                  {(bulk||reviewing) && <td><input type="checkbox" aria-label={`Select ${r.name} ${r.store||""}`} checked={selected.some(p=>p.id===r.id)} disabled={busy || paging.loading || (!selected.some(p=>p.id===r.id)&&picked.length>=1000)} onChange={()=>togglePick(r.id)}/></td>}
                  {cells(r).map((c, i) => (
                    <td key={i}>{c}</td>
                  ))}
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      ) : (
        <Empty />
      )}
      {admin&&<Paging state={paging}/>}
    </div>
  )
}
function linkHost(value) {
  try {
    const raw = value.trim()
    const host = new URL(raw).hostname
    const authority = raw.match(/^https:\/\/([^/?#]+)/)?.[1]
    if (
      !host.includes('.') ||
      host.endsWith('.') ||
      /[\\\s]/.test(raw) ||
      authority?.toLowerCase() !== host ||
      /\.\d+$/.test(host) ||
      !host.split('.').every((part) => /^[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?$/.test(part))
    )
      return null
    return host
  } catch {
    return null
  }
}
function Editor({ modal, close, d, role, perform, busy, error, edit }) {
  const { tr } = useLanguage()

  const { kind, r } = modal
  d=modal.details||d
  const ref = useRef()
  useEffect(() => {
    if (kind !== "product") ref.current.showModal()
  }, [])
  const [store, pick] = useState(r.store_id || d.stores?.[0]?.id)
  const [image, select] = useState(r.image==='/favicon.svg'?'':r.image || '')
  const [brand, setBrand] = useState(r.brand || '')
  const [matchSearch,setMatchSearch]=useState('')
  const [photo, setPhoto] = useState(null)
  const [photos,setPhotos]=useState([]), [photoPreviews,setPhotoPreviews]=useState([])
  const [gallery,setGallery]=useState(()=>Array.from(new Set([r.image,...(Array.isArray(r.gallery)?r.gallery:JSON.parse(r.gallery||'[]')||[])].filter(Boolean))))
  const [primary,setPrimary]=useState(r.image||'new:0')
  const [publishStatus,setPublishStatus]=useState(r.id?(!r.published?'draft':r.publish_at?'scheduled':'published'):'published')
  useEffect(()=>{const urls=photos.map(f=>URL.createObjectURL(f));setPhotoPreviews(urls);return()=>urls.forEach(u=>URL.revokeObjectURL(u))},[photos])
  const productVariants=(d.variants||[]).filter(v=>v.slug===r.slug)
  const [storeRows,setStoreRows]=useState(()=>r.id?(d.offers||[]).filter(o=>o.slug===r.slug&&productVariants.some(v=>v.id===o.variant_id)).map(o=>({id:o.id,variant_id:o.variant_id,store_id:String(o.store_id),price:number(o.price_minor),original:number(o.original_minor),delivery:number(o.delivery_minor),stock:!!o.in_stock,type:o.purchase_type||'external',quantity:o.quantity||0,url:o.url||'',affiliate:!!o.affiliate,approved_affiliate_host:o.approved_affiliate_host||'',enabled:!!o.enabled})):[])
  const [removed,setRemoved]=useState([])
  const [description,setDescription]=useState(r.description||'')
  const [productName,setProductName]=useState(r.name||'')
  const [suggestions,setSuggestions]=useState([]), [searchStatus,setSearchStatus]=useState('')
  const [photoError,setPhotoError]=useState('')
  const [mergeQuery,setMergeQuery]=useState(r.matchQuery||''), [mergeResults,setMergeResults]=useState([]), [mergeStatus,setMergeStatus]=useState(''), [mergeTarget,setMergeTarget]=useState('')
  useEffect(()=>{
    if(kind!=='merge')return
    setMergeResults([]);setMergeTarget('');setMergeStatus('')
    if(mergeQuery.trim().length<2)return
    const controller=new AbortController();setMergeStatus('Searching…')
    const timer=setTimeout(async()=>{try{
      const response=await fetch('/panel-api/product-search?q='+encodeURIComponent(mergeQuery.trim())+'&merge_source='+encodeURIComponent(r.id),{signal:controller.signal,credentials:'same-origin',headers:{Accept:'application/json'}})
      if(!response.ok)throw Error('Search failed')
      const data=await response.json();if(!controller.signal.aborted){setMergeResults(data.products);setMergeStatus(data.products.length?'Select the correct master product.':'No matching published products. Try another name or SKU.')}
    }catch(e){if(!controller.signal.aborted)setMergeStatus('Search failed. Please try again.')}},300)
    return()=>{clearTimeout(timer);controller.abort()}
  },[kind,r.id,mergeQuery])

  useEffect(()=>{
    if(role!=='admin'||kind!=='product'||r.id||productName.trim().length<2){setSuggestions([]);setSearchStatus('');return}
    const controller=new AbortController();setSuggestions([]);setSearchStatus('Searching…')
    const timer=setTimeout(async()=>{try{
      const response=await fetch('/panel-api/product-search?q='+encodeURIComponent(productName.trim()),{signal:controller.signal,credentials:'same-origin',headers:{Accept:'application/json'}})
      if(!response.ok){const error=Error('Search failed');error.status=response.status;throw error}const data=await response.json();if(!controller.signal.aborted){setSuggestions(data.products);setSearchStatus(data.products.length?'Select an existing product to edit its details and offers.':'No matching products found.')}
    }catch(e){if(!controller.signal.aborted)setSearchStatus(({401:'Session expired. Please sign in again.',403:'Search access denied. Check administrator permissions.',429:'Too many searches. Please wait a minute.'})[e.status]||'Search unavailable. Please retry.')}},300)
    return()=>{clearTimeout(timer);controller.abort()}
  },[kind,r.id,productName,role])
  function addPhotos(files){
    const incoming=Array.from(files), valid=incoming.filter(f=>['image/jpeg','image/png','image/webp'].includes(f.type)&&f.size<=5*1024*1024&&f.size>0)
    const available=Math.max(0,8-gallery.length-photos.length)
    setPhotoError(valid.length!==incoming.length?'Some files were rejected: use JPG, PNG or WebP up to 5 MB.':valid.length>available?'Maximum eight images. Extra files were skipped.':'')
    if(valid.length&&available){setPhotos(p=>[...p,...valid.slice(0,available)]);if(!gallery.length&&!photos.length)setPrimary('new:0')}
  }

  const Wrapper=kind==='product'?'section':'dialog' 
  const changeRow=(i,key,value)=>setStoreRows(rows=>rows.map((row,j)=>j===i?{...row,[key]:value}:row))
  const [preview, setPreview] = useState('')
  useEffect(() => {
    if (!photo) { setPreview(''); return }
    const url = URL.createObjectURL(photo)
    setPreview(url)
    return () => URL.revokeObjectURL(url)
  }, [photo])
  const images = [
    ...new Set([
      image,
      ...(d.products || []).map((p) => p.image),
      ...(d.categories || []).map((c) => c.image),
    ]),
  ]
  const selectedStore = d.stores?.find((s) => s.id === Number(store)) || {name:r.store,host:r.store_host}
  const [purchaseType,setPurchaseType]=useState(r.purchase_type || 'external')
  const internal=purchaseType !== 'external'
  const [link, setLink] = useState(r.url || '')
  const [affiliate, setAffiliate] = useState(!!r.affiliate)
  const host = linkHost(link)
  const admin = role === 'admin'
  const locked = !admin && !!r.affiliate
  const urlError = kind !== 'offer' || internal ? '' : !link.trim()
    ? tr("A product URL is required for live offers.")
    : !host ? tr("Use a full HTTPS URL without credentials or a port.") : ''
  const invalidLink = kind === 'offer' && !!urlError
  const variants = (r.matchedVariant?[r.matchedVariant]:d.variants)?.filter(v=>!matchSearch || (v.name+' '+v.brand+' '+v.label+' '+v.sku).toLowerCase().includes(matchSearch.toLowerCase())).filter(v=>!r.product_slug || v.slug===r.product_slug).filter((v) =>
    r.id
      ? v.id === r.variant_id
      : !d.offers.some((o) => o.variant_id === v.id && o.store_id === Number(store)),
  )
  function submit(e) {
    const v = values(e)
    if (invalidLink) return
    if (kind === 'target')
      return perform('watch', { sku: r.sku, target_minor: minor(v.target) }, tr("Target updated"))
    if (kind === 'bulk-merge') return perform('bulk-merge-products',{product_ids:r.products.map(p=>p.id),target_id:Number(v.target_id),confirmed:true},'Products merged')
    if (kind === 'merge') return perform('merge-product',{source_id:r.id,target_id:Number(v.target_id)},tr("Changes saved"))
    if (kind === 'offer')
      return perform(
        'offer',
        {
          id: r.id,
          store_id: store,
          variant_id: r.variant_id || v.variant_id,
          price_minor: minor(v.price), original_minor:minor(v.original||''),
          delivery_minor: minor(v.delivery),
          in_stock: internal ? Number(v.quantity)>0 : !!v.stock,
          purchase_type:purchaseType, quantity:internal?Number(v.quantity):0,
          ...(locked ? {} : { url: internal?null:link.trim() }),
          ...(admin ? { affiliate: !internal && affiliate, approved_affiliate_host: null } : {}),
        },
        tr("Offer saved"),
      )
    if (kind === 'product') {
      const form = new FormData(e.currentTarget)
      if (r.id) form.set('id', r.id)
      form.set('brand', brand === '__new' ? v.new_brand : brand)
      form.delete('new_brand')
      form.delete('photo'); form.delete('photos'); photos.forEach(f=>form.append('photos[]',f)); form.set('keep_gallery',JSON.stringify(gallery)); form.set('primary_image',primary)
      form.set('confirm_distinct',v.confirm_distinct?'1':'0')
      form.set('removed_offers',JSON.stringify(removed)); form.set('store_offers',JSON.stringify(storeRows.map(row=>({...row,store_id:Number(row.store_id),price_minor:minor(row.price),original_minor:minor(row.original||''),delivery_minor:minor(row.delivery),quantity:Number(row.quantity),in_stock:row.stock,affiliate:row.type==='external'&&row.affiliate,url:row.type==='external'?row.url:null,purchase_type:row.type}))))
      return perform(kind, form, tr("Changes saved"))
    }
    if (kind==='store' || kind==='brand') {
      const form=new FormData(e.currentTarget)
      if(r.id) form.set('id',r.id)
      return perform(kind,form,tr('Changes saved'))
    }
    if (kind==='vendor') return perform(kind,{...v,id:r.id,active:v.active==='1',...(r.id?{store_id:r.store_id}:{})},tr("Changes saved"))
    return perform(kind, { id: r.id, ...v }, tr("Changes saved"))
  }
  return (
    <Wrapper ref={ref} onCancel={close} className={"modal "+(kind==='product'?'product-editor':'')}>
      <div className="block-title">
        <h2>{kind === 'bulk-merge' ? 'Merge selected products' : kind === 'product' ? (r.id?'Edit product':'Add product') : kind === 'target' ? tr("Price target") : (r.id ? tr("Edit") + " " : tr("New") + " ") + tr(kind)}</h2>
        <button type="button" aria-label={tr("Close")} onClick={close}>
          <X />
        </button>
      </div>
      <form onSubmit={submit}>
        {kind === 'bulk-merge' && <><p>Choose the master product to keep. All other selected products will be merged into it.</p><ul>{r.products.map(p=><li key={p.id}>{p.name} — {p.brand} (#{p.id})</li>)}</ul><Field label="Master product"><select name="target_id" required defaultValue=""><option value="">Choose published master</option>{r.products.filter(p=>p.published).map(p=><option key={p.id} value={p.id}>{p.name} (#{p.id})</option>)}</select></Field><p>Store prices and variants are preserved. Conflicts cancel the entire merge.</p><label><input type="checkbox" required/> I confirm all selected products are the same model.</label></>}
        {kind === 'merge' && <><p>{r.name} — {tr("Merge product")}</p><Field label="Search master products"><input value={mergeQuery} onChange={e=>{setMergeQuery(e.target.value);setMergeTarget('');setMergeResults([])}} placeholder="Search name, brand or SKU" autoComplete="off"/></Field><p aria-live="polite">{mergeStatus||"Search the entire published catalog (at least 2 characters)."}</p><Field label={tr("Choose master product")}><select name="target_id" required value={mergeTarget} onChange={e=>setMergeTarget(e.target.value)}><option value="">{tr("Choose master product")}</option>{mergeResults.map(p=><option key={p.id} value={p.id}>{p.name} — {p.brand} (#{p.id})</option>)}</select></Field><p>The master product retains its brand and category. Verify the model and variant specifications before merging.</p><p>{tr("Only identical configurations are combined. Conflicting store offers are rejected.")}</p><label><input type="checkbox" required/> {tr("I confirm these products are the same model.")}</label></>}
        {['brand','store','vendor'].includes(kind) && <>
          <Field name="name" label={tr("Name")} value={r.name} maxLength={70}/>
          {kind==='store' && <Field name="host" label={tr("Domain (without https://)")} value={r.host}/>}
          {['brand','store'].includes(kind) && <StoreLogo logo={r.logo} admin brand={kind==='brand'}/>}
          {kind==='vendor' && <>
            <Field name="email" label={tr("Email")} type="email" value={r.email}/>
            <Field label={tr("Store")}><select name="store_id" defaultValue={r.store_id||''} required disabled={!!r.id}><option value="">{tr("Select store")}</option>{d.stores.filter(s=>s.id===r.store_id||!d.vendors.some(v=>v.store_id===s.id)).map(s=><option key={s.id} value={s.id}>{s.name}</option>)}</select></Field>
            <Field name="password" label={r.id?tr("New password (optional)"):tr("Password")} type="password" minLength={12} required={!r.id}/>
            <Field name="phone" label={tr("Phone")} value={r.phone} required={false}/>
            <Field name="business_address" label={tr("Business address")} value={r.business_address} required={false}/>
          </>}
          <Field label={tr("Status")}><select name="active" defaultValue={r.id?(r.active?'1':'0'):'1'}><option value="1">{tr("Active")}</option><option value="0">{tr("Inactive")}</option></select></Field>
        </>}

        {kind === 'target' && (
          <>
            <Product p={r} />
            <Field
              label={tr("Target total (৳)")}
              name="target"
              type="number"
              min=".01"
              step=".01"
              value={number(r.target_minor)}
              required={false}
            />
            <small>
              {tr("Check this panel to see when the total reaches your target. Leave blank to clear it.")}
            </small>
          </>
        )}
        {kind === 'offer' && (
          <>
            {r.id && <><Product p={r} /><strong>{r.store}</strong></>}
            {role === 'admin' && !r.id && (
              <Field label={tr("Store")}>
                <select
                  value={store}
                  onChange={(e) => {
                    pick(Number(e.target.value))
                  }}
                  required
                >
                  {d.stores.map((s) => (
                    <option key={s.id} value={s.id}>
                      {s.name}
                    </option>
                  ))}
                </select>
              </Field>
            )}
            {!r.id && (
              <Field label={tr("Product and variant")}>
                {!r.matchedVariant&&<input aria-label="Search catalogue" placeholder="Search model, brand or storage" value={matchSearch} onChange={e=>setMatchSearch(e.target.value)}/>}<select key={store} name="variant_id" required defaultValue={r.suggested_variant_id || ''}>
                  <option value="">{tr("Choose a variant")}</option>
                  {variants.map((v) => (
                    <option value={v.id} key={v.id}>
                      {v.name} · {v.label}
                    </option>
                  ))}
                </select>
              </Field>
            )}
            {!r.id && !variants.length && <small>{tr("No additional variants available for this store.")}</small>}
            <div className="pair">
              <Field
                type="number"
                name="price"
                min=".01"
                step=".01"
                label={tr("Item price (৳)")}
                value={number(r.price_minor)}
              />
              <Field
                type="number"
                name="delivery"
                label={tr("Delivery (৳)")}
                min="0"
                step=".01"
                placeholder={tr("Unknown")}
                required={false}
                value={number(r.delivery_minor)}
              />
            </div>
            <Field name="original" label="Original price (BDT, optional)" type="number" min="0.01" step="0.01" value={number(r.original_minor)} required={false}/><Field label={tr("Purchase type")}><select value={purchaseType} disabled={locked || (!admin && !!r.id)} onChange={e=>setPurchaseType(e.target.value)}><option value="external">{tr("External / affiliate")}</option>{admin&&<option value="direct">{tr("Direct purchase")}</option>}<option value="vendor">{tr("Vendor marketplace")}</option></select></Field>
            {internal ? <Field type="number" name="quantity" label={tr("Inventory quantity")} min="0" max="1000000" value={r.quantity || 0}/> : <div className="link-settings">
              <Field label={tr("Product URL")}>
                <input
                  type="url"
                  name="url"
                  placeholder={'https://' + (selectedStore?.host || 'shop.example') + '/…'}
                  required
                  value={link}
                  maxLength={2000}
                  disabled={locked}
                  aria-describedby="url-hint"
                  aria-invalid={!!urlError}
                  onChange={(e) => {
                    setLink(e.target.value)
                  }}
                />
              </Field>
              <small id="url-hint">
                {selectedStore?.name} · <strong>{selectedStore?.host}</strong>
              </small>
              <div className="offer-flags">
                <label className="tick">
                  <input type="checkbox" name="stock" defaultChecked={r.id ? !!r.in_stock : true} /> {tr("In stock")}
                </label>
                {admin && (
                  <label className="tick">
                    <input
                      type="checkbox"
                      name="affiliate"
                      checked={affiliate}
                      onChange={(e) => {
                        setAffiliate(e.target.checked)
                      }}
                    />{' '}
                    {tr("Affiliate link")}
                  </label>
                )}
              </div>
              {urlError && (
                <div className="bad" role="alert">
                  {urlError}
                </div>
              )}
              {!admin && (
                <small>
                  {locked
                    ? tr("An administrator manages this affiliate link.")
                    : tr("New listings and changed URLs need approval.")}
                </small>
              )}
            </div>}
          </>
        )}
        {['product', 'category'].includes(kind) && (
          <>
            <div className={kind==='product'?'product-basic':''}><div>{kind==='product'&&<h3><Package/> Product Basic Details</h3>}{kind==='product'?<div className="product-search"><Field label="Product Name"><input name="name" required maxLength={100} autoComplete="off" value={productName} onChange={e=>setProductName(e.target.value)}/></Field>{!r.id&&searchStatus&&<div className="product-suggestions" role="status"><small>{searchStatus}</small>{suggestions.map(p=><button type="button" key={p.id} onClick={()=>edit('product',p)}>{p.image&&<img src={p.image} alt=""/>}<span><strong>{p.name}</strong><small>{p.brand} · {p.slug}</small></span><span>Use product →</span></button>)}</div>}</div>:<Field name="name" label={tr("Name")} value={r.name}/>}
            {kind==='category' && <>
              <Field label={tr("Parent category")}><select name="parent_id" defaultValue={r.parent_id??''}>
                <option value="">{tr("Top level")}</option>
                {validParents(d.categories,r.id).map(c=><option key={c.id} value={c.id}>{c.path}</option>)}
              </select></Field>
              <Field type="number" name="sort_order" label={tr("Display order")} min="0" max="65535" value={r.sort_order??100}/>
              <small>{tr('Lower numbers appear first. Leave the image blank for an automatic icon.')}</small>
            </>}
            {kind === 'product' && (
              <>
                <div className="pair">
                  <Field label={tr("Brand")}>
                    <select name="brand" required value={brand} onChange={(e) => setBrand(e.target.value)}>
                      <option value="">{tr("Select brand")}</option>
                      {(d.brands || []).filter(b=>b.active||b.name===r.brand).map(b=><option key={b.id} value={b.name}>{b.name}{!b.active?' (archived)':''}</option>)}
                    </select>
                  </Field>
                  <Field label={tr("Category")}>
                    <select name="category_id" required defaultValue={r.category_id}>
                      {categoryTree(d.categories).flat.map((c) => (
                        <option key={c.id} value={c.id}>
                          {c.path}
                        </option>
                      ))}
                    </select>
                  </Field>
                </div>
                <small>{tr("Manage available brands in Admin → Brands.")}</small>{admin&&!r.id && <label><input type="checkbox" name="confirm_distinct"/> Confirm this is a distinct model if a duplicate warning appears.</label>}
                <Field label={tr("Product description")}>
                  <textarea name="description" required maxLength={500} value={description} onChange={e=>setDescription(e.target.value)} /><small className="char-count">{description.length}/500</small>
                </Field>
                <Field name="feature" label={tr("Key feature")} required={false} /><Field name="slug" label="Product slug" value={r.slug} disabled={!!r.id} required={false} pattern="[a-z0-9]+(-[a-z0-9]+)*" maxLength={120}/>
              </>
            )}
            </div>{kind === 'product' ? <div className="product-images"><h3>Product Images</h3><div className="gallery-layout"><div className="main-photo">{(primary.startsWith("new")?photoPreviews[Number(primary.split(":")[1]||0)]:primary)||gallery[0]||photoPreviews[0]?<img src={(primary.startsWith("new")?photoPreviews[Number(primary.split(":")[1]||0)]:primary)||gallery[0]||photoPreviews[0]} alt="Primary product"/>:<Package/>}</div>
              <div className="gallery-editor">{gallery.map(url=><div key={url}><img src={url} alt="Product image"/><label><input type="radio" checked={primary===url} onChange={()=>setPrimary(url)}/> Primary</label><button type="button" className="light" onClick={()=>{setGallery(g=>g.filter(x=>x!==url));if(primary===url)setPrimary(gallery.find(x=>x!==url)||'new:0')}}>Remove</button></div>)}{photoPreviews.map((url,i)=><div key={url}><img src={url} alt="New image"/><label><input type="radio" checked={primary===`new:${i}`} onChange={()=>setPrimary(`new:${i}`)}/> Primary</label><button type="button" className="light" onClick={()=>{setPhotos(p=>p.filter((_,j)=>j!==i));setPrimary(gallery[0]||"new:0")}}>Remove</button></div>)}</div>
              </div><label className="upload-zone" onDragOver={e=>e.preventDefault()} onDrop={e=>{e.preventDefault();addPhotos(e.dataTransfer.files)}}><Plus/> Upload Images<input type="file" multiple accept="image/jpeg,image/png,image/webp" onChange={e=>{addPhotos(e.target.files);e.target.value=''}}/>
              <small>PNG, JPG, WebP · Up to 8 images, 5 MB each. Drag and drop or click to browse.</small></label>{photoError&&<p className="bad" role="alert">{photoError}</p>}
            </div> : <Field label={tr("Category image (optional)")}>
              <div className="picpick">
                <img src={image || "/favicon.svg"} alt="" />
                <input
                  name="image"
                  value={image}
                  onChange={(e) => select(e.target.value)}
                  list="images"
                  placeholder="/images/category.webp"
                />
                <datalist id="images">
                  {images.filter(i=>i?.startsWith('/images/')).map((i) => (
                    <option value={i} key={i} />
                  ))}
                </datalist>
              </div>
            </Field>}</div>
            {kind==='product' && <section className="store-editor"><h3><Store/> Store Prices</h3><p>{admin?"Add prices from multiple stores to help users compare.":"Your store is fixed. Add prices for each variant. Products require administrator review."} Removed prices are disabled, not deleted.</p><datalist id="product-variant-options">{Array.from(new Set([...productVariants.map(v=>v.label),...storeRows.map(row=>row.variant_label).filter(Boolean)])).map(label=><option key={label} value={label}/>)}</datalist><div className="store-scroll"><table><thead><tr>{['Variant','Store','Price (BDT)','Original price','Delivery','Availability','Purchase type','Store link / affiliate','Savings / status','Action'].map(x=><th key={x}>{x}</th>)}</tr></thead><tbody>{storeRows.map((row,i)=><tr key={row.id||`new-${i}`}><td><input aria-label="Variant" list="product-variant-options" maxLength={120} required placeholder="Select or type" value={row.variant_label??productVariants.find(v=>String(v.id)===String(row.variant_id))?.label??''} onChange={e=>changeRow(i,"variant_label",e.target.value)}/></td><td>{d.stores.find(x=>String(x.id)===row.store_id)?.logo&&<img className="store-logo" src={d.stores.find(x=>String(x.id)===row.store_id).logo} alt=""/>}<select aria-label="Store" required disabled={!admin||!!row.id} value={row.store_id} onChange={e=>changeRow(i,'store_id',e.target.value)}><option value="">Select store</option>{d.stores.filter(x=>x.active||String(x.id)===row.store_id).map(x=><option key={x.id} value={x.id}>{x.name}</option>)}</select></td><td><input aria-label="Price" type="number" min="0.01" step="0.01" required value={row.price} onChange={e=>changeRow(i,'price',e.target.value)}/></td><td><input aria-label="Original price" type="number" min={row.price||"0.01"} step="0.01" value={row.original||''} onChange={e=>changeRow(i,'original',e.target.value)}/></td><td><input aria-label="Delivery" type="number" min="0" step="0.01" required={row.type!=='external'} value={row.delivery} onChange={e=>changeRow(i,'delivery',e.target.value)}/></td><td>{row.type==='external'?<select aria-label="Availability" value={String(row.stock)} onChange={e=>changeRow(i,'stock',e.target.value==='true')}><option value="true">In stock</option><option value="false">Out of stock</option></select>:<input aria-label="Quantity" type="number" min="0" required value={row.quantity} onChange={e=>changeRow(i,'quantity',e.target.value)}/>}</td><td><select aria-label="Purchase type" value={row.type} onChange={e=>changeRow(i,'type',e.target.value)}><option value="external">External</option>{admin&&<option value="direct">Direct</option>}<option value="vendor">Vendor</option></select></td><td>{row.type==='external'&&<><input aria-label="Store URL" type="url" pattern="https://.+" required value={row.url} onChange={e=>changeRow(i,'url',e.target.value)}/><label hidden={!admin}><input type="checkbox" checked={row.affiliate} onChange={e=>changeRow(i,'affiliate',e.target.checked)}/> Affiliate</label></>}</td><td><span className="saving-pill">{Number(row.original)>Number(row.price)&&Number(row.price)>0?`Save ৳${(Number(row.original)-Number(row.price)).toFixed(2)}`:"—"}</span>{admin&&row.id&&<label><input type="checkbox" checked={row.enabled} onChange={e=>changeRow(i,"enabled",e.target.checked)}/> Enabled</label>}</td><td><button type="button" className="remove-offer" onClick={()=>{if(row.id)setRemoved(v=>[...v,row.id]);setStoreRows(rows=>rows.filter((_,j)=>j!==i))}}>Remove</button></td></tr>)}</tbody></table></div><button type="button" className="light" onClick={()=>setStoreRows(rows=>[...rows,{variant_label:productVariants[0]?.label||'',store_id:admin?'':String(d.stores[0]?.id||''),price:'',delivery:'',stock:true,type:'external',quantity:0,url:'',affiliate:false,approved_affiliate_host:''}])}>{admin?'+ Add another store':'+ Add variant price'}</button></section>}
            {kind==='product' && <div className="product-bottom"><section className="store-editor"><h3>Additional Settings</h3><div className="pair"><Field name="seo_tags" label="Tags (comma separated)" value={r.seo_tags} required={false} maxLength={500}/><Field name="meta_title" label="Meta title" value={r.meta_title} required={false} maxLength={70}/><Field name="meta_description" label="Meta description" value={r.meta_description} required={false} maxLength={160}/></div></section><section className="store-editor"><h3>Publish Options</h3><div><Field label="Publishing status"><select name="publish_status" disabled={!admin} value={admin?publishStatus:"draft"} onChange={e=>setPublishStatus(e.target.value)}><option value="draft">Draft</option><option value="published">Published</option><option value="scheduled">Scheduled</option></select></Field>{admin&&publishStatus==='scheduled'&&<Field name="publish_at" label="Publish date and time (Dhaka)" type="datetime-local" value={r.publish_at?new Date(new Date(r.publish_at.replace(' ','T').replace(/Z$/,'')+'Z').getTime()+21600000).toISOString().slice(0,16):''}/>}</div><button className="primary" disabled={busy}>{busy?"Saving…":!admin?"Submit for review":publishStatus==="draft"?"Save Draft":publishStatus==="scheduled"?"Schedule Product":r.id?"Update Product":"Publish Product"}</button></section></div>}

          </>
        )}
        {error && (
          <div className="bad" role="alert">
            {tr(error)}
          </div>
        )}
        {kind!=="product"&&<button className="primary" disabled={busy || invalidLink}>
          {busy ? tr("Saving…") : tr("Save changes")}
        </button>}
      </form>
    </Wrapper>
  )
}
function DuplicateSuggestions({d,edit,busy}) {
  const paging=usePage('matches',d)
  if(!paging.data) return <Paging state={paging}/>
  const {query,search:setQuery,data}=paging
  const rows=data.products.map(source=>({source,target:source.master_id?{id:source.master_id,name:source.master_name,brand:source.master_brand}:null}))
  return <div className="matching-dashboard">
    <div className="matching-metrics">{[["Suggested matches",Number(data.stats.suggested),Search],["Pending products",Number(data.stats.pending),Package],["Pending requests",data.pendingRequests,Layers3]].map(([label,count,Icon])=><div className="matching-card matching-metric" key={label}><span className="iconbox"><Icon/></span><div><small>{label}</small><strong>{count.toLocaleString()}</strong></div></div>)}</div>
    <section className="matching-card">
      <header className="matching-header"><div><h2>Automatic match suggestions</h2><p>Review potential duplicates and unpublished products before merging.</p></div><span className="matching-tag">Manual approval</span></header>
      <div className="matching-toolbar"><div className="find"><Search/><input aria-label="Search matching products" placeholder="Search products…" maxLength={120} value={query} onChange={e=>{setQuery(e.target.value)}}/></div><small>{data.meta.total.toLocaleString()} results</small></div>
      <div className="matching-table-wrap"><table className="matching-table"><thead><tr><th>Submitted product</th><th>Suggested master</th><th>Status</th><th>Actions</th></tr></thead><tbody>{rows.map(({source,target})=><tr key={source.id}><td><strong>{source.name}</strong><small>{source.brand} · #{source.id}</small></td><td>{target?<><strong>{target.name}</strong><small>{target.brand} · #{target.id}</small></>:<small>No exact name match</small>}</td><td><span className={'matching-tag '+(!target?'matching-wait':'')}>{target?'Name match':'Needs review'}</span></td><td><div className="matching-actions"><button className="primary" disabled={busy} onClick={()=>edit('merge',{...source,matchQuery:target?.name||source.name})}>Review &amp; merge</button><button className="light" disabled={busy} onClick={()=>edit('product',source)}>Review product</button></div></td></tr>)}</tbody></table></div>
      {!rows.length&&<div className="matching-empty"><span className="iconbox"><Search/></span><h3>{query?'No matching results':'No products to review'}</h3><p>{query?'Try a different product name or brand.':'No duplicate name suggestions or unpublished products were found in the loaded catalog.'}</p>{query&&<button className="light" onClick={()=>{setQuery('')}}>Clear search</button>}</div>}
      <Paging state={paging}/>
    </section>
  </div>
}
function VariantLookup({item}){
  const [query,search]=useState(item.name),[options,set]=useState([]),[error,fail]=useState('')
  useEffect(()=>{
    let active=true
    set([]);fail('')
    if(query.trim().length<2)return
    const timer=setTimeout(()=>portal('product-search?tab=variants&q='+encodeURIComponent(query.trim()))
      .then(result=>{if(active)set(result.variants)}).catch(e=>{if(active)fail(e.message)}),300)
    return ()=>{active=false;clearTimeout(timer)}
  },[query])
  return <><Field label="Search by product name or SKU"><input maxLength={100} value={query} onChange={e=>search(e.target.value)}/></Field>
    <Field label="Select verified model and configuration"><select name="variant_id" required defaultValue=""><option value="">Choose master variant</option>
    {options.map(v=><option key={v.id} value={v.id}>{v.name} · {v.label} · {v.sku}</option>)}</select></Field>{error&&<p>{error}</p>}</>
}

function MatchQueue({d,role,perform,edit,busy,session}) {
  const requests=usePage('requests',d,role==='admin')
  if(role==='vendor') return <VendorMatching {...{d,edit,busy,session}}/>
  const list=requests.data?.match_requests||[]
  return <section className="matching-dashboard">
    {role==='admin' && <DuplicateSuggestions {...{d,edit,busy}}/>}
    <section className="matching-card"><header className="matching-header"><div><h2>Vendor match requests</h2><p>Review matching requests submitted by stores.</p></div><span className="matching-tag">{requests.data?.meta.total??list.length} requests</span></header>{!requests.loading&&!list.length && <div className="matching-empty"><span className="iconbox"><Layers3/></span><h3>No requests yet</h3><p>New vendor matching requests will appear here.</p></div>}
    {list.map(r=><div key={r.id} className="matching-request"><strong>{r.name} · {r.brand} · {r.label}</strong><p>{r.status} {r.note}</p>
      {role==='admin' && r.status==='pending' && <form onSubmit={e=>{e.preventDefault();const f=new FormData(e.currentTarget);perform('review-match',{id:r.id,status:'approved',variant_id:Number(f.get('variant_id')),note:f.get('note')},'Match approved')}}><VariantLookup item={r}/><Field name="note" label="Review note" required={false}/><button className="primary" disabled={busy}>Approve match</button> <button type="button" className="light" disabled={busy} onClick={()=>perform('review-match',{id:r.id,status:'rejected'},'Match rejected')}>Reject</button></form>}
    </div>)}
  {role==='admin'&&<Paging state={requests}/>}</section></section>
}

function Dashboard({ setSession, session, d, perform, busy, error, message, modal, edit, close }) {
  const { tr } = useLanguage()

  const { user } = session,
    role = user.role
  const pages = menus[role]
  const [tab, show] = useState(() => typeof window !== 'undefined' && window.location.hash === '#orders' ? 'orders' : 'overview'),
    [open, expand] = useState(false)
  const [offerView,setOfferView]=useState({filter:'All',query:''})
  function go(t,filter='All',query='') {
    if (t === 'offers' && role!=='admin') t='products'
    if(t==='offers')setOfferView({filter,query})
    if (t === "orders" || location.hash === "#orders") history.replaceState(history.state, "", location.pathname + location.search + (t === "orders" ? "#orders" : ""))
    show(t)
    expand(false)
    close()
    window.scrollTo(0, 0)
  }
  const pending = role === 'vendor' && !d.stores[0]?.active
  const add =
    { products: 'product', categories: 'category', brands:'brand', vendors:'vendor', stores:'store' }[tab] ||
    (tab === 'overview' && role === 'vendor' ? 'product' : null)
  return (
    <div className="workspace">
      <aside className={'rail ' + (open ? 'open' : '')}>
        <div className="rail-head">
          <Logo />
          <button className="mobile" aria-label={tr("Close menu")} onClick={() => expand(false)}>
            <X />
          </button>
        </div>
        <small className="roletitle">{tr(labels[role])} {tr("panel")}</small>
        {pages.map((k) => {
          const [name, I] = nav[k]
          return (
            <button className={k === tab ? 'here' : ''} key={k} onClick={() => go(k)}>
              <I />
              {tr(name)}
            </button>
          )
        })}

        <div className="rail-end">
          <a href="/">
            <ShoppingBag />
            {tr("Storefront")} <ArrowUpRight />
          </a>
          <button onClick={() => perform('logout', {})}>
            <LogOut />
            {tr("Sign out")}
          </button>
        </div>
      </aside>
      {open && <button aria-label={tr("Dismiss navigation")} className="shade" onClick={() => expand(false)} />}
      <section className="desk">
        <div className="deskbar">
          <button className="mobile" aria-label={tr("Open navigation")} onClick={() => expand(true)}>
            <Menu />
          </button>
          <span>{tr(labels[role])} {tr("panel")}</span>
          <LanguageButton />
          <button onClick={() => go('profile')} className="identity" aria-label={user.name} title={user.name}>
            <span className="avatar">{user.name.charAt(0)}</span>
            <span className="identity-name">{user.name}</span>
          </button>
        </div>
        <div className="canvas">
          {modal?.kind=== "product" ? <Editor key={modal.r.id||"new"} {...{modal,close,d,role,perform,busy,error,edit}}/> : <>
          <div className="heading">
            <h1>
              {tab === 'overview'
                ? { admin: tr('Storefront overview'), vendor: d.stores?.[0]?.name, customer: tr('My shopping') }[role]
                : tab==='orders'?tr("Orders"):tr(nav[tab][0])}
            </h1>
            {tab==='offers' && <button className="light" onClick={()=>go('products')}>Manage products</button>}
            {add && !pending && (
              <button className="primary" onClick={() => edit(add)}>
                <Plus />
                {tr("New")} {tr(add)}
              </button>
            )}
            {tab === 'overview' && role === 'admin' && (
              <button className="primary" onClick={() => edit('product')}>
                <Plus />
                {tr("New product")}
              </button>
            )}
            {role === 'customer' && tab !== 'profile' && (
              <a className="primary" href="/products">
                {tr("Shop")} <ArrowUpRight />
              </a>
            )}
          </div>
          {tab==='offers' && <p>In review includes pending, paused and previously removed prices. Check the store link before approving. Add prices from Products → Edit → Store Prices.</p>}
          {pending && (
            <p className="waiting">
              {tr("Store approval required. You can manage prices once an administrator activates your store.")}
            </p>
          )}
          {error && !modal && (
            <div className="bad" role="alert">
              {tr(error)}
            </div>
          )}
          {message && (
            <div className="ok" role="status">
              {tr(message)}
            </div>
          )}
          {tab==='footer' && role==='admin' ? <FooterSettings session={session}/> : tab==='csv' ? <CsvManager session={session}/> : tab==='store-page' && role==='vendor' ? <VendorStorePage session={session}/> : tab==='homepage' && role==='admin' ? <HomepageManager session={session}/> : tab==='matches' ? <MatchQueue {...{d,role,perform,edit,busy,session}}/> : tab==='security' ? <Security session={session} setSession={setSession}/> : tab==='publishers' && role==='admin' ? <Publisher session={session} admin/> : tab==='publisher' && role==='customer' ? <Publisher session={session}/> : tab==='affiliate' && role==='admin' ? <Affiliate session={session}/> : tab==='finance' ? <Finance session={session}/> : tab==='shipping' && role==='admin' ? <Shipping session={session}/> : tab==='payments' && role==='admin' ? <Payments session={session}/> : ['deals','coupons','alerts','notifications'].includes(tab) ? <Promotions key={tab} session={session} tab={tab}/> : tab === 'orders' ? <Orders session={session}/> : tab === 'overview' ? (
            <Overview role={role} d={d} go={go} edit={edit} />
          ) : tab === 'profile' && role==='vendor' ? (
            <form className="block profile vendor-details" key={d.stores[0]?.logo||'no-logo'}
              onSubmit={e=>{e.preventDefault();perform('profile',new FormData(e.currentTarget),tr('Profile updated'))}}>
              <h3>{tr('Store details')}</h3>
              <StoreLogo logo={d.stores[0]?.logo}/>
              <div className="vendor-fields">
                <Field name="store_name" label="Store name" value={d.stores[0]?.name} maxLength={70}/>
                <Field label="Domain" value={d.stores[0]?.host} disabled/>
              </div>
              <small>{tr("Contact admin to change store ownership or domain.")}</small>
              <h3>{tr('Contact details')}</h3>
              <div className="vendor-fields">
                <Field name="name" label="Display name" value={user.name} maxLength={80}/>
                <Field label="Email" value={user.email} disabled/>
                <Field name="phone" label="Phone" type="tel" maxLength={40} value={user.phone} required={false}/>
                <Field name="business_address" label="Business address" maxLength={500} value={user.business_address} required={false}/>
              </div>
              <details className="password-fields">
                <summary>{tr('Change password')}</summary>
                <small>{tr('Leave blank to keep your current password.')}</small>
                <Pass name="current_password" label={tr("Current password")} optional />
                <Pass label={tr("New password (12+ characters)")} optional newPass />
                <Pass name="password_confirmation" label={tr("Confirm new password")} optional newPass />
              </details>
              <button className="primary" disabled={busy}>{tr('Save profile')}</button>
            </form>
          ) : tab === 'profile' ? (<>
            {role==='customer' && session.google_enabled && (session.google_linked
              ? <p className="block">Google connected · {user.email}</p>
              : <form className="block profile" onSubmit={e=>perform('google-start',{current_password:values(e).current_password})}>
                <h3>Connect Google</h3><p>Use the Google account for {user.email}.</p>
                <Pass name="current_password" label={tr('Current password')}/>
                <button className="light" disabled={busy}>Connect Google</button>
              </form>)}
            <form
              className="block profile"
              onSubmit={(e) => perform('profile', values(e), tr("Profile updated"))}
            >
              <Field name="name" label={tr(role === 'customer' ? "Full name" : "Display name")} value={user.name} maxLength={80} />
              {role === 'customer' && <>
                <Field name="phone" label="Phone" type="tel" value={user.phone} maxLength={40} autoComplete="tel" required={false} />
                <Field label="Delivery address"><textarea name="business_address" defaultValue={user.business_address ?? ''} maxLength={500} rows={3} autoComplete="street-address" /></Field>
              </>}
              <Field label={tr("Email")} name="email" value={user.email} disabled />
              {session.google_only ? <p>Optional: Set your first password within 10 minutes of signing in with Google to enable password login and two-factor setup.</p> : <>
              <h3>{tr("Change password")}</h3>
              <small>{tr("Leave blank to keep your current password.")}</small>
              <Pass name="current_password" label={tr("Current password")} optional /></>}
              <Pass label={tr("New password (12+ characters)")} optional newPass />
              <Pass name="password_confirmation" label={tr("Confirm new password")} optional newPass />
              <button className="primary" disabled={busy}>
                {tr("Save profile")}
              </button>
            </form></>
          ) : (
            <Records key={tab==='offers'?tab+offerView.filter+offerView.query:tab} offerView={offerView} {...{ tab, d, role, perform, edit, busy }} />
          )}
        </>}
        </div>
      </section>
      {modal && modal.kind!=="product" && <Editor {...{ modal, close, d, role, perform, busy, error }} />}
    </div>
  )
}
export default function Portal({ role }) {
  const { tr } = useLanguage()

  const [session, set] = useState(null),
    [d, update] = useState(null),
    [busy, wait] = useState(false),
    [error, fail] = useState(''),
    [message, notify] = useState(''),
    [modal, setModal] = useState(null)
  function close() {
    setModal(null)
    fail('')
    notify('')
  }
  async function perform(method, body, message) {
    if (busy) return
    wait(true)
    fail('')
    notify('')
    try {
      let result = await portal(method, body, session?.csrf)
      if (method==='google-start') {
        location.assign(result.url)
        return
      }
      if (method==='session' && body===undefined && role==='customer' && googleReturn.current) {
        const params=googleReturn.current
        googleReturn.current=null
        try {
          if(params.has('error')) throw Error('Google sign-in cancelled.')
          const linking=!!result.user
          result=await portal('google-finish',{code:params.get('code'),state:params.get('state')},result.csrf)
          if(linking) message='Google connected successfully.'
        } catch(e) {
          fail(e.message)
        }
      }
      const s = result.csrf ? result : session
      set(s)
      if (s.user?.role === role && !s.requires_mfa) update(await portal(role==='admin'?'admin-summary':'dashboard'))
      else update(null)
      setModal(null)
      notify(message || '')
    } catch (e) {
      if ([401, 419].includes(e.status)) return location.reload()
      if (method === 'login-verify' && e.status === 409) {
        set({user: null, csrf: session.csrf})
      }
      fail(e.message)
    } finally {
      wait(false)
    }
  }
  const googleReturn=useRef(null)
  useEffect(() => {
    const params=new URLSearchParams(location.search)
    if(role==='customer' && params.has('state') && (params.has('code') || params.has('error'))) {
      googleReturn.current=params
      history.replaceState(null,'',location.pathname)
    }
    perform('session')
    const restore = (e) => {
      if (e.persisted) location.reload()
    }
    window.addEventListener('pageshow', restore)
    return () => window.removeEventListener('pageshow', restore)
  }, [])
  const shared = { session, role, busy, error, perform }
  if (session?.requires_mfa) return <main className="portal" style={{maxWidth:660,margin:'auto',padding:24}}>
    <LanguageButton />
    <p>{tr('Set up two-factor authentication to continue.')}</p>
    <Security session={session} onComplete={()=>location.reload()} />
    <button className="light" disabled={busy} onClick={()=>perform('logout',{})}>{tr('Sign out')}</button>
    <p role="alert">{tr(error)}</p>
  </main>
  return (
    <div className="portal">
      {!session || (session.user?.role === role && !d) ? (
        !error ? <div className="pending cost-boot" role="status"><div><div className="cost-word"><img src="/skin/icon0.webp" width="52" height="52" alt=""/><span>Cost<b>BD</b></span></div><div className="cost-track"/>{tr("Opening your panel…")}<a className="cost-retry" href="">Reload page</a></div></div> : <div className="pending">
          {tr(error) || tr("Opening your panel…")}
          {error && <button onClick={() => location.reload()}>{tr("Retry")}</button>}
        </div>
      ) : !session.user ? (
        <Access {...shared} />
      ) : session.user.role !== role ? (
        <div className="pending">
          <Logo />
          <h2>{tr("Signed in as")} {session.user.name}</h2>
          <a href={'/' + session.user.role} className="primary">
            {tr("Open")} {tr(session.user.role)} {tr("panel")}
          </a>
          <button className="light" onClick={() => perform('logout', {})}>
            {tr("Sign out to switch accounts")}
          </button>
        </div>
      ) : (
        <Dashboard setSession={set}
          {...shared}
          d={d}
          message={message}
          modal={modal}
          close={close}
          edit={async(kind, r = {}) => {
            close()
            if(role==='admin'&&['product','vendor','category'].includes(kind)){
              wait(true)
              try{
                const details=await portal('admin-records?tab=editor'+(kind==='product'&&r.id?'&id='+r.id:''))
                setModal({kind,r:details.record||r,details})
              }catch(e){fail(e.message)}finally{wait(false)}
            }else setModal({kind,r})
          }}
        />
      )}
    </div>
  )
}
