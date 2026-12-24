import React, { useState, useEffect } from 'react'
import { Package, Search, ChevronRight, ChevronLeft, Truck, MapPin, Clock3 } from 'lucide-react'
import { useLanguage } from './Language'
import { portal } from './portal-api'
import { Badge, Sheet, Grid } from './AdminUI'
import './orders.css'

const money = (n) =>
  '৳' + (n / 100).toLocaleString('en-BD', { minimumFractionDigits: 2, maximumFractionDigits: 2 })
const transitions = {
  pending: ['confirmed', 'cancelled'],
  confirmed: ['processing', 'shipped', 'cancelled'],
  processing: ['shipped', 'cancelled'],
  shipped: ['delivered'],
}
const verbs = {
  confirmed: 'Confirm order',
  processing: 'Start processing',
  shipped: 'Mark shipped',
  delivered: 'Mark delivered',
  cancelled: 'Cancel order',
}
const method = (m) => ({ cod: 'COD', bkash: 'bKash', nagad: 'Nagad' })[m] || m
export function Orders({ session }) {
  const { tr, digits, locale } = useLanguage()
  const [params, setParams] = useState({ page: 1, per_page: 25, q: '', order_status: 'all' })
  const [data, setData] = useState(null),
    [selected, select] = useState(null)
  const [loading, wait] = useState(true),
    [error, fail] = useState(''),
    [busy, lock] = useState(false)
  const [couriers, setCouriers] = useState([]),
    [shipping, setShipping] = useState({}),
    [courierError, setCourierError] = useState('')
  const staff = session.user.role !== 'customer'
  const o = data?.orders.find((row) => row.id === selected)
  const canChange = staff && o && (o.payment_method === 'cod' || o.payment_status === 'verified')
  const canShip = !!canChange && ['confirmed', 'processing'].includes(o.status)
  const options = canChange
    ? (transitions[o.status] || []).filter((s) => s !== 'cancelled' || o.payment_method === 'cod')
    : []
  const cash = (n) => digits(money(n))
  const date = (v, time = false) =>
    v
      ? new Date(v.replace(' ', 'T') + (/Z$|[+-]\d\d:\d\d$/.test(v) ? '' : 'Z')).toLocaleString(locale, {
          dateStyle: 'medium',
          ...(time ? { timeStyle: 'short' } : {}),
          timeZone: 'Asia/Dhaka',
        })
      : '—'
  const update = (diff) => setParams((old) => ({ ...old, page: 1, ...diff }))
  const reload = () => update({ page: data?.page || 1 })
  useEffect(() => {
    const controller = new AbortController()
    const { signal } = controller
    wait(true)
    fail('')
    const timer = setTimeout(
      async () => {
        try {
          const result = await portal('orders?' + new URLSearchParams(params), null, null, signal)
          if (!signal.aborted) {
            setData(result)
            select((current) => (result.orders.some((row) => row.id === current) ? current : null))
          }
        } catch (e) {
          if (!signal.aborted) {
            select(null)
            setData(null)
            fail(e.message)
          }
        } finally {
          if (!signal.aborted) wait(false)
        }
      },
      params.q ? 220 : 0,
    )
    return () => {
      controller.abort()
      clearTimeout(timer)
    }
  }, [params])
  useEffect(() => {
    if (!canShip) return
    const controller = new AbortController()
    setCourierError('')
    portal('couriers', null, null, controller.signal)
      .then((r) => setCouriers(r.couriers.filter((c) => Number(c.active))))
      .catch((e) => {
        if (!controller.signal.aborted) setCourierError(e.message)
      })
    return () => controller.abort()
  }, [canShip, selected])
  async function change(status) {
    if (status === 'cancelled' && !window.confirm(tr('Cancel this order?'))) return
    lock(true)
    fail('')
    try {
      await portal(
        'order-status',
        { id: o.id, status, ...(status === 'shipped' ? shipping : {}) },
        session.csrf,
      )
      reload()
    } catch (e) {
      fail(e.message)
    } finally {
      lock(false)
    }
  }
  const page = data?.page || 1,
    size = params.per_page,
    start = (page - 1) * size
  const filtered = !!params.q || params.order_status !== 'all'
  const disabled = busy || loading
  const pager = data && (
    <div className="ord-pager">
      <span>
        {digits(start + 1)}–{digits(start + data.orders.length)} {tr('of')}{' '}
        {digits(data.total.toLocaleString())}
      </span>
      <label>
        {tr('Rows per page')}
        <select
          value={size}
          disabled={disabled}
          onChange={(e) => update({ per_page: Number(e.target.value) })}
        >
          {[25, 50, 100].map((n) => (
            <option key={n} value={n}>
              {digits(n)}
            </option>
          ))}
        </select>
      </label>
      <button disabled={disabled || page === 1} onClick={() => update({ page: page - 1 })}>
        <ChevronLeft />
        {tr('Previous')}
      </button>
      <button disabled={disabled || page * size >= data.total} onClick={() => update({ page: page + 1 })}>
        {tr('Next')}
        <ChevronRight />
      </button>
    </div>
  )
  return (
    <section className="au ord">
      <div className="au-card" aria-busy={loading}>
        <div className="au-head">
          <label className="ord-search">
            <Search />
            <input
              type="search"
              aria-label={tr('Search orders')}
              maxLength={120}
              value={params.q}
              placeholder={tr('Search orders, customers or tracking')}
              onChange={(e) => update({ q: e.target.value })}
            />
          </label>
          <select
            aria-label={tr('Order status')}
            value={params.order_status}
            onChange={(e) => update({ order_status: e.target.value })}
          >
            {['all', 'pending', 'confirmed', 'processing', 'shipped', 'delivered', 'cancelled'].map((k) => (
              <option key={k} value={k}>
                {tr(k === 'all' ? 'All statuses' : k)}
              </option>
            ))}
          </select>
          {filtered && (
            <button onClick={() => update({ q: '', order_status: 'all' })}>{tr('Clear filters')}</button>
          )}
          <span className="ord-count" aria-live="polite">
            {loading
              ? tr('Loading…')
              : data && digits(data.total.toLocaleString()) + ' ' + tr(data.total === 1 ? 'Order' : 'Orders')}
          </span>
        </div>
        {!o && error && (
          <p role="alert">
            {tr(error)} <button onClick={reload}>{tr('Retry')}</button>
          </p>
        )}
        {data && (
          <Grid
            labels={['Order', 'Product', 'Customer', 'Total', 'Payment', 'Order status', 'Actions']}
            align={[3, 6]}
            pager={pager}
            empty={filtered ? 'No matching orders' : 'No orders yet.'}
            rows={data.orders.map((row) => [
              row.id,
              <>
                <strong>#{digits(row.id)}</strong>
                <small>{date(row.created_at)}</small>
              </>,
              <div className="ord-product">
                <span className="au-icon">
                  <Package />
                </span>
                <div>
                  <strong>{row.product_name}</strong>
                  <small>
                    {tr('Quantity')} × {digits(row.quantity)}
                  </small>
                </div>
              </div>,
              <>
                {row.recipient}
                <small>{digits(row.phone)}</small>
              </>,
              <strong>{cash(row.total_minor)}</strong>,
              <>
                {method(row.payment_method)}
                <small className={'ord-pay ord-' + row.payment_status}>{tr(row.payment_status)}</small>
              </>,
              <>
                <Badge value={row.status} />
                {row.return_request && (
                  <small>
                    {tr('Return')} · {tr(row.return_request.status)}
                  </small>
                )}
              </>,
              <button
                disabled={disabled}
                aria-label={tr('View order') + ' #' + row.id}
                onClick={() => {
                  select(row.id)
                  setShipping({})
                  fail('')
                }}
              >
                {tr('View')}
                <ChevronRight />
              </button>,
            ])}
          />
        )}
        {data && !data.total && !filtered && !staff && (
          <a className="ord-shop" href="/products">
            {tr('Browse products')}
          </a>
        )}
      </div>
      {o && (
        <Sheet
          title="Order details"
          close={() => {
            select(null)
            fail('')
          }}
          busy={disabled}
        >
          <div className="ord-detail">
            <div className="ord-summary">
              <strong>
                #{digits(o.id)} · {o.product_name} × {digits(o.quantity)}
              </strong>
              <Badge value={o.status} />
            </div>
            <p>{date(o.created_at, true)}</p>
            <dl>
              <div>
                <dt>{tr('Total')}</dt>
                <dd>{cash(o.total_minor)}</dd>
              </div>
              <div>
                <dt>{tr('Payment')}</dt>
                <dd>
                  {method(o.payment_method)} · {tr(o.payment_status)}
                </dd>
              </div>
              {staff && (
                <div>
                  <dt>{tr('Marketplace fee:')}</dt>
                  <dd>{cash(o.commission_minor)}</dd>
                </div>
              )}
            </dl>
            <h3>
              <MapPin />
              {tr('Delivery details')}
            </h3>
            <p>
              {o.recipient} · {digits(o.phone)}
              <br />
              {o.address}
            </p>
            {o.courier_name && (
              <>
                <h3>
                  <Truck />
                  {o.courier_name}
                </h3>
                <p>
                  {tr('Tracking number')} · {o.tracking_number}
                </p>
              </>
            )}
            {!!o.timeline?.length && (
              <>
                <h3>
                  <Clock3 />
                  {tr('Order history')}
                </h3>
                <ol>
                  {o.timeline.map((t, i) => (
                    <li key={i}>
                      <span>{tr(t.status)}</span>
                      <time>{date(t.created_at, true)}</time>
                    </li>
                  ))}
                </ol>
              </>
            )}
            {canShip && (
              <>
                <h3>
                  <Truck />
                  {tr('Shipping details')}
                </h3>
                {courierError && <p role="alert">{tr(courierError)}</p>}
                <div className="ord-shipping">
                  <label>
                    {tr('Courier')}
                    <select
                      value={shipping.courier_id || ''}
                      onChange={(e) => setShipping({ ...shipping, courier_id: Number(e.target.value) })}
                    >
                      <option value="">{tr('Select courier')}</option>
                      {couriers.map((c) => (
                        <option key={c.id} value={c.id}>
                          {c.name}
                        </option>
                      ))}
                    </select>
                  </label>
                  <label>
                    {tr('Tracking number')}
                    <input
                      maxLength={120}
                      value={shipping.tracking_number || ''}
                      onChange={(e) => setShipping({ ...shipping, tracking_number: e.target.value })}
                    />
                  </label>
                </div>
              </>
            )}
            {staff && !canChange && transitions[o.status] && (
              <p>{tr('Payment verification is required before updating this order.')}</p>
            )}
            {error && <p role="alert">{tr(error)}</p>}
            {!!options.length && (
              <div className="au-actions">
                {options.map((s, i) => (
                  <button
                    key={s}
                    disabled={
                      disabled ||
                      (s === 'shipped' && (!shipping.courier_id || !shipping.tracking_number?.trim()))
                    }
                    className={s === 'cancelled' ? 'ord-cancel' : i === 0 ? 'au-main' : ''}
                    onClick={() => change(s)}
                  >
                    {tr(verbs[s])}
                  </button>
                ))}
              </div>
            )}
            <ReturnActions
              key={o.id}
              session={session}
              order={o}
              reload={reload}
              lock={lock}
              loading={loading}
            />
          </div>
        </Sheet>
      )}
    </section>
  )
}
function ReturnActions({ order: o, session, reload, lock, loading }) {
  const { tr, digits } = useLanguage()

  const [reason, R] = useState(''),
    [amount, A] = useState(''),
    [reference, F] = useState(''),
    [restock, S] = useState(false),
    [error, E] = useState(''),
    [busy, B] = useState(false)
  const x = o.return_request,
    role = session.user.role
  async function act(action) {
    B(true)
    lock(true)
    E('')
    try {
      await portal(
        'returns',
        {
          id: o.id,
          action,
          reason,
          refund_minor: amount ? Math.round(Number(amount) * 100) : null,
          refund_reference: reference,
          restock,
        },
        session.csrf,
      )
      await reload()
    } catch (e) {
      E(e.message)
    } finally {
      B(false)
      lock(false)
    }
  }
  if (o.status !== 'delivered' || (!x && role !== 'customer')) return null
  return (
    <div className="ord-return">
      <h3>{tr('Returns and refunds')}</h3>
      {error && <p role="alert">{tr(error)}</p>}
      {x && (
        <>
          <p>
            {tr(x.status)} · {x.reason}
          </p>
          {x.refund_minor > 0 && (
            <p>
              {tr('Refund:')} {digits(tr(money(x.refund_minor)))}
            </p>
          )}
          {x.refund_reference && (
            <p>
              {tr('Refund reference:')} {x.refund_reference}
            </p>
          )}
        </>
      )}
      {!x && role === 'customer' && (
        <>
          <textarea
            placeholder={tr('Reason for returning all items')}
            value={reason}
            onChange={(e) => R(e.target.value)}
          />
          <button disabled={loading || busy || !reason.trim()} onClick={() => act('request')}>
            {tr('Request return')}
          </button>
        </>
      )}
      {x?.status === 'requested' && role !== 'customer' && (
        <>
          <button disabled={loading || busy} onClick={() => act('accept')}>
            {tr('Accept return')}
          </button>
          <button disabled={loading || busy} onClick={() => act('reject')}>
            {tr('Reject return')}
          </button>
        </>
      )}
      {x?.status === 'accepted' && role === 'admin' && (
        <>
          <input
            type="number"
            min="0.01"
            step="0.01"
            max={o.total_minor / 100}
            placeholder={tr('Refund amount (BDT)')}
            value={amount}
            onChange={(e) => A(e.target.value)}
          />
          <button disabled={loading || busy || !amount} onClick={() => act('approve')}>
            {tr('Approve refund')}
          </button>
        </>
      )}
      {x?.status === 'approved' && role === 'admin' && (
        <>
          <input
            placeholder={tr('Actual refund transaction reference')}
            value={reference}
            onChange={(e) => F(e.target.value)}
          />
          <label>
            <input type="checkbox" checked={restock} onChange={(e) => S(e.target.checked)} />{' '}
            {tr('All items received and resellable — restore stock')}
          </label>
          <button disabled={loading || busy || !reference.trim()} onClick={() => act('complete')}>
            {tr('Record completed refund')}
          </button>
        </>
      )}
    </div>
  )
}
