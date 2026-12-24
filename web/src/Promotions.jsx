import { useLanguage } from './Language'
import Coupons from './Coupons'
import React, { useEffect, useState } from 'react'
import { portal } from './portal-api'
const money = (n) => '৳' + (n / 100).toLocaleString('en-BD')
const utc = (v) => (v ? new Date(v).toISOString().slice(0, 19).replace('T', ' ') : null)
const local = (v) =>
  v ? new Date(v.replace(' ', 'T') + 'Z').toLocaleString('sv-SE').replace(' ', 'T').slice(0, 16) : ''
export default function Promotions(props) {
  return props.tab === 'coupons' ? <Coupons session={props.session} /> : <OtherPromotions {...props} />
}
function OtherPromotions({ session, tab }) {
  const { tr, digits, locale } = useLanguage()

  const [data, setData] = useState(null),
    [error, setError] = useState(''),
    [busy, setBusy] = useState(false),
    [edit, setEdit] = useState(null)
  const [query, search] = useState(''),
    [page, changePage] = useState(0)
  const storeName = (d) => data.stores.find((s) => s.id === d.store_id)?.name
  const matches = data?.deals||[]
  const timestamp = (value) =>
    new Date(value.replace(' ', 'T') + (/Z$|[+-]\d\d:\d\d$/.test(value) ? '' : 'Z')).toLocaleString(locale, {
      dateStyle: 'medium',
      timeStyle: 'short',
      timeZone: 'Asia/Dhaka',
    })
  const customer = session.user.role === 'customer'
  const endpoint = customer ? 'alerts' : 'promotions?'+new URLSearchParams({tab,page:page+1,q:query})
  useEffect(() => {
    let active=true
    setEdit(null)
    const timer=setTimeout(()=>portal(endpoint)
      .then(result=>{if(active){setData(result);setError('')}})
      .catch(e=>{if(active)setError(e.message)}),query?250:0)
    return ()=>{active=false;clearTimeout(timer)}
  }, [endpoint])
  async function save(method, body) {
    setBusy(true)
    setError('')
    try {
      const result=await portal(method, body, session.csrf)
      setData(customer?result:await portal(endpoint))
      setEdit(null)
    } catch (e) {
      setError(e.message)
    } finally {
      setBusy(false)
    }
  }
  if (!data) return <p>{error || tr('Loading…')}</p>
  const field = (name, label, type = 'text', value = '', props = {}) => (
    <label className="field">
      <span>{label}</span>
      <input name={name} type={type} defaultValue={value} required {...props} />
    </label>
  )
  return (
    <section className="block module">
      {error && <p className="bad">{tr(error)}</p>}
      {customer ? (
        <>
          {tab === 'notifications'
            ? data.notifications.map((n) => (
                <article key={n.id} className="split">
                  <div>
                    <strong>{n.name}</strong> {tr('reached')}{' '}
                    <strong className="amount">{digits(money(n.total_minor))}</strong>
                    <small>
                      {timestamp(n.created_at)} · {tr('Dhaka')}
                    </small>
                  </div>
                  {n.is_read ? (
                    <span className="badge">{tr('Read')}</span>
                  ) : (
                    <button disabled={busy} onClick={() => save('alert', { id: n.id, action: 'read' })}>
                      {tr('Mark read')}
                    </button>
                  )}
                </article>
              ))
            : data.alerts.map((a) => (
                <p key={a.id}>
                  {a.name} · {digits(tr(money(a.target_minor)))} · {a.alert_paused ? tr('Paused') : tr('Active')}{' '}
                  <button
                    disabled={busy}
                    onClick={() => save('alert', { id: a.id, action: a.alert_paused ? 'resume' : 'pause' })}
                  >
                    {a.alert_paused ? tr('Resume') : tr('Pause')}
                  </button>{' '}
                  <button disabled={busy} onClick={() => save('alert', { id: a.id, action: 'delete' })}>
                    {tr('Remove alert')}
                  </button>
                </p>
              ))}
          <p>
            {!(tab === 'notifications' ? data.notifications : data.alerts).length &&
              tr('No records yet. Set a target from Saved products.')}
          </p>
        </>
      ) : (
        <>
          {edit && (
            <form
              className="deal-editor"
              key={edit.id}
              onSubmit={(e) => {
                e.preventDefault()
                const f = Object.fromEntries(new FormData(e.currentTarget))
                save('deal', {
                  id: edit.id,
                  reference_minor: Math.round(Number(f.reference) * 100),
                  deal_ends_at: utc(f.ends),
                  deal_evidence: f.evidence,
                })
              }}
            >
              <div className="split">
                <strong>
                  {edit.name} · {storeName(edit)} · {digits(money(edit.price_minor))}
                </strong>
                <button type="button" onClick={() => setEdit(null)}>
                  {tr('Cancel')}
                </button>
              </div>
              {field(
                'reference',
                tr('Reference price (BDT)'),
                'number',
                edit.reference_minor ? edit.reference_minor / 100 : '',
                { min: 0.01, step: 0.01 },
              )}
              {field('ends', tr('Ends (local time)'), 'datetime-local', local(edit.deal_ends_at))}
              {field('evidence', tr('Reference price evidence'), 'text', edit.deal_evidence || '')}
              <button className="primary" disabled={busy}>
                {tr('Save deal')}
              </button>
            </form>
          )}
          <input
            type="search"
            aria-label={tr('Search products or stores…')}
            placeholder={tr('Search products or stores…')}
            maxLength={120} value={query}
            onChange={(e) => {
              search(e.target.value)
              changePage(0)
            }}
          />
          {!matches.length && <p className="blank">{tr('No matching offers.')}</p>}
          {matches.map((d) => (
            <article className="split" key={d.id}>
              <div>
                <strong>{d.name}</strong>
                <small>
                  {d.label} · {storeName(d)} · {digits(money(d.price_minor))}{' '}
                  {d.deal_ends_at && ' · ' + timestamp(d.deal_ends_at) + ' ' + tr('Dhaka')}
                </small>
              </div>
              <div>
                <button
                  disabled={busy}
                  onClick={() => {
                    setEdit(d)
                    window.scrollTo(0, 0)
                  }}
                >
                  {tr('Edit deal')}
                </button>{' '}
                {d.deal_ends_at && (
                  <button disabled={busy} onClick={() => save('deal', { id: d.id, remove: true })}>
                    {tr('Remove deal')}
                  </button>
                )}
              </div>
            </article>
          ))}
          {data.total > 10 && (
            <div className="split">
              <button
                disabled={!page}
                onClick={() => {
                  changePage(page - 1)
                  window.scrollTo(0, 0)
                }}
              >
                {tr('Previous')}
              </button>
              {digits(page + 1)} / {digits(Math.ceil(data.total / 10))}
              <button
                disabled={(page + 1) * 10 >= data.total}
                onClick={() => {
                  changePage(page + 1)
                  window.scrollTo(0, 0)
                }}
              >
                {tr('Next')}
              </button>
            </div>
          )}
        </>
      )}
    </section>
  )
}
