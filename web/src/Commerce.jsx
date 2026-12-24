import './modules.css'
import { ShoppingCart, X } from 'lucide-react'
import { useLanguage } from './Language'
import React, { useState, useEffect, useRef } from 'react'
import { portal } from './portal-api'
const money = (n) =>
  '৳' + (n / 100).toLocaleString('en-BD', { minimumFractionDigits: 2, maximumFractionDigits: 2 })
export function Cart({ account, demo }) {
  const { tr, digits } = useLanguage()

  const key = 'costbd.cart.' + (demo ? 'demo' : 'live')
  const [items, set] = useState([]),
    [open, show] = useState(false),
    [msg, message] = useState(''),
    [busy, loading] = useState(false)
  const request = useRef(null)
  const [contact, setContact] = useState({recipient:'', phone:'', address:''})
  const customer = account?.user?.role === 'customer' ? account.user : null
  useEffect(() => {
    setContact({recipient:customer?.name ?? '', phone:customer?.phone ?? '', address:customer?.business_address ?? ''})
    request.current = null
  }, [customer?.id, customer?.name, customer?.phone, customer?.business_address])
  function editContact(e) {
    const {name, value} = e.target
    setContact(previous => ({...previous, [name]:value}))
    request.current = null
  }
  const root = useRef(null),
    trigger = useRef(null),
    panel = useRef(null)
  function dismiss() {
    show(false)
    trigger.current?.focus({ preventScroll: true })
  }
  useEffect(() => {
    if (!open) return
    document.querySelectorAll('header details[open]').forEach((menu) => (menu.open = false))
    panel.current.scrollTop = 0
    panel.current.focus({ preventScroll: true })
    const outside = (e) => {
      if (!root.current?.contains(e.target)) show(false)
    }
    const escape = (e) => {
      if (e.key === 'Escape') dismiss()
    }
    document.addEventListener('pointerdown', outside)
    document.addEventListener('focusin', outside)
    document.addEventListener('keydown', escape)
    return () => {
      document.removeEventListener('pointerdown', outside)
      document.removeEventListener('focusin', outside)
      document.removeEventListener('keydown', escape)
    }
  }, [open])
  const [methods, setMethods] = useState(null),
    [method, setMethod] = useState('cod')
  useEffect(() => {
    if (account?.user?.role === 'customer')
      portal('payment-methods')
        .then((m) => {
          setMethods(m)
          setMethod(['cod', 'bkash', 'nagad'].find((k) => m[k]) || '')
        })
        .catch((e) => message(e.message))
  }, [account?.user?.id])
  useEffect(() => {
    const read = () => {
      try {
        set(JSON.parse(localStorage.getItem(key) || '[]'))
      } catch {
        set([])
      }
    }
    const add = (e) => {
      let a = []
      try {
        a = JSON.parse(localStorage.getItem(key) || '[]')
      } catch {}
      const o = e.detail
      const old = a.find((x) => x.offer_id === o.offer_id)
      if (old)
        Object.assign(old, { ...o, available: o.quantity, quantity: Math.min(o.quantity, 100, old.quantity + 1) })
      else a.push({ ...o, available: o.quantity, quantity: 1 })
      localStorage.setItem(key, JSON.stringify(a))
      request.current = null
      read()
      show(true)
      window.scrollTo(0, 0)
      message('')
    }
    read()
    window.addEventListener('costbd-add', add)
    return () => window.removeEventListener('costbd-add', add)
  }, [key])
  function update(a) {
    set(a)
    localStorage.setItem(key, JSON.stringify(a))
    request.current = null
  }
  async function checkout(e) {
    e.preventDefault()
    loading(true)
    message('')
    try {
      request.current ||= crypto.randomUUID()
      const v = Object.fromEntries(new FormData(e.currentTarget))
      const result = await portal(
        'checkout',
        {
          ...v,
          request_key: request.current,
          items: items.map(({ offer_id, quantity, price_minor, delivery_minor }) => ({
            offer_id,
            quantity,
            price_minor,
            delivery_minor,
          })),
        },
        account.csrf,
      )
      update([])
      message(
        tr('Order confirmed for processing:') +
          ' ' +
          result.orders.join(', ') +
          (method === 'cod' ? ' ' + tr('· Cash on delivery.') : ' ' + tr('· Awaiting payment verification.')),
      )
    } catch (e) {
      message(e.message)
    } finally {
      loading(false)
    }
  }
  const count = items.reduce((n, x) => n + x.quantity, 0)
  const subtotal = items.reduce((n, x) => n + x.price_minor * x.quantity, 0)
  const delivery = items.reduce((n, x) => n + x.delivery_minor, 0)
  return (
    <div className="basket" ref={root}>
      <button
        className="cart-toggle"
        ref={trigger}
        aria-expanded={open}
        aria-controls="cart-popover"
        aria-haspopup="dialog"
        aria-label={tr('Cart (') + digits(count) + ')'}
        onClick={() => show(!open)}
      >
        <ShoppingCart size={21} aria-hidden="true" />
        <span>{tr('Cart')}</span>
        <b>{digits(count)}</b>
      </button>
      <div
        className="commerce-box"
        hidden={!open}
        id="cart-popover"
        role="dialog"
        aria-labelledby="cart-title"
        ref={panel}
        tabIndex={-1}
      >
        <div className="cart-head">
          <h2 id="cart-title">{tr('Shopping cart')}</h2>
          <a href="/customer#orders">{tr('My orders')}</a>
          <button className="cart-close" aria-label={tr('Close')} onClick={dismiss}>
            <X size={18} />
          </button>
        </div>
        {items.length > 0 ? (
          <div className="checkout-grid">
            <div>
              {items.map((x) => (
                <div key={x.offer_id} className="commerce-line">
                  <div>
                    <strong>{x.name}</strong>
                    <small>
                      {x.store} · {digits(money(x.price_minor))}
                    </small>
                  </div>
                  <div className="line-actions">
                    <input
                      aria-label={tr('Quantity')}
                      type="number"
                      min="1"
                      max={Math.min(x.available, 100)}
                      value={x.quantity}
                      disabled={busy}
                      onChange={(e) =>
                        update(
                          items.map((y) =>
                            y.offer_id === x.offer_id
                              ? {
                                  ...y,
                                  quantity: Math.max(
                                    1,
                                    Math.min(x.available, 100, Math.floor(Number(e.target.value))),
                                  ),
                                }
                              : y,
                          ),
                        )
                      }
                    />
                    <strong>{digits(money(x.price_minor * x.quantity))}</strong>
                    <button disabled={busy} onClick={() => update(items.filter((y) => y.offer_id !== x.offer_id))}>
                      {tr('Remove')}
                    </button>
                  </div>
                </div>
              ))}
              <div className="bill">
                <div className="split">
                  {tr('Subtotal')}
                  <span>{digits(money(subtotal))}</span>
                </div>
                <div className="split">
                  {tr('Delivery')}
                  <span>{digits(money(delivery))}</span>
                </div>
                <strong className="split">
                  {tr('Estimated total:')}
                  <span>{digits(money(subtotal + delivery))}</span>
                </strong>
                <small>{tr('(final prices verified at checkout)')}</small>
              </div>
            </div>
            {account?.user?.role === 'customer' ? (
              <form onSubmit={checkout} className="commerce-form">
                <h3>{tr('Checkout')}</h3>
                <label>
                  {tr('Full name')}
                  <input name="recipient" value={contact.recipient} onChange={editContact} autoComplete="name" required maxLength="120" />
                </label>
                <label>
                  {tr('Phone')}
                  <input name="phone" value={contact.phone} onChange={editContact} type="tel" autoComplete="tel" required maxLength="40" />
                </label>
                <label>
                  {tr('Delivery address')}
                  <textarea name="address" value={contact.address} onChange={editContact} rows="2" autoComplete="street-address" required maxLength="1000" />
                </label>
                <label>
                  {tr('Payment method')}
                  <select
                    name="payment_method"
                    value={method}
                    onChange={(e) => {
                      setMethod(e.target.value)
                      request.current = null
                    }}
                  >
                    {['cod', 'bkash', 'nagad']
                      .filter((k) => methods?.[k])
                      .map((k) => (
                        <option key={k} value={k}>
                          {k === 'cod' ? tr('Cash on delivery') : k === 'bkash' ? 'bKash' : 'Nagad'}
                        </option>
                      ))}
                  </select>
                </label>
                {!method && <p>{tr('No payment methods available.')}</p>}
                {method && method !== 'cod' && (
                  <>
                    <p>
                      {tr('Send the exact final amount to')} {methods?.[method + '_number']}
                      {tr(
                        '. Payment will be reviewed by an administrator. Confirm the amount with support before sending if the estimate differs.',
                      )}
                    </p>
                    <label>
                      {tr('Transaction reference')}
                      <input name="payment_reference" required maxLength="80" pattern="[A-Za-z0-9]+" />
                    </label>
                  </>
                )}
                <button className="btn" disabled={busy || !methods || !method}>
                  {busy ? tr('Submitting…') : tr('Place order')}
                </button>
              </form>
            ) : (
              <a href="/customer">{tr('Sign in as a customer to checkout')}</a>
            )}
          </div>
        ) : (
          !msg && <p>{tr('Your cart is empty.')}</p>
        )}
        {msg && <p role="status">{tr(msg)}</p>}
      </div>
    </div>
  )
}
