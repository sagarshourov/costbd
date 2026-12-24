import {useModulePages} from './Paging'
import { useLanguage } from './Language'
import React, { useEffect, useState } from 'react'
import { portal } from './portal-api'
export default function Publisher({ session, admin = false }) {
  const pages=useModulePages('publishers')
  const { tr, digits } = useLanguage()

  const [data, setData] = useState(null),
    [message, setMessage] = useState(''),
    [busy, setBusy] = useState(false),
    [offer, setOffer] = useState('')
  async function load() {
    try {
      setData(await portal(admin ? pages.url : 'publisher'))
    } catch (e) {
      setMessage(e.message)
    }
  }
  useEffect(() => {
    load()
  }, [admin,pages.url])
  async function act(path, body) {
    setBusy(true)
    try {
      await portal(path, body, session.csrf)
      await load()
      setMessage(tr('Saved.'))
    } catch (e) {
      setMessage(e.message)
    } finally {
      setBusy(false)
    }
  }
  return (
    <section className="block module">
      <h2>{admin ? tr('Publisher applications') : tr('Affiliate publisher')}</h2>
      <p role="status">{message ? tr(message) : !data && tr('Loading…')}</p>
      {data &&
        (admin ? (
          <>
            {!data.accounts.length && <p className="blank">{tr('No publisher applications yet.')}</p>}
            {pages.bar('accounts',data.pages)}
          {data.accounts.map((a) => (
              <article key={a.id}>
                <p>
                  {a.name} · {a.email} · {tr(a.state)}
                </p>
                {['approved', 'rejected', 'suspended']
                  .filter((s) => s !== a.state)
                  .map((state) => (
                    <button
                      key={state}
                      disabled={busy}
                      onClick={() => act('publisher-review', { id: a.id, state })}
                    >
                      {tr(state)}
                    </button>
                  ))}
              </article>
            ))}
          </>
        ) : (
          <>
            <p>
              {tr('Status:')} {tr(data.account?.state) || tr('Not registered')}
            </p>
            {!data.account && (
              <button disabled={busy} onClick={() => act('publisher-apply', {})}>
                {tr('Apply to become a publisher')}
              </button>
            )}
            {data.account?.state === 'approved' && (
              <form
                onSubmit={(e) => {
                  e.preventDefault()
                  act('publisher-link', { offer_id: Number(offer) })
                }}
              >
                <label>
                  {tr('Affiliate offer ID')}{' '}
                  <input type="number" min="1" required value={offer} onChange={(e) => setOffer(e.target.value)} />
                </label>
                <button disabled={busy}>{tr('Generate link')}</button>
              </form>
            )}
            <h3>{tr('Tracking links')}</h3>
            {!data.links.length && <p className="blank">{tr('No tracking links yet.')}</p>}
            {data.links.map((l) => (
              <p key={l.id}>
                {tr('Offer #')}
                {l.offer_id}{' '}
                <input
                  readOnly
                  value={window.location.origin + '/api/v1/publisher-go/' + l.code}
                  onFocus={(e) => e.target.select()}
                />
              </p>
            ))}
            <p>
              {tr('Recorded clicks:')} {data.clicks}
            </p>
            <h3>{tr('Attributed conversions')}</h3>
            {!data.conversions.length && <p className="blank">{tr('No conversions yet.')}</p>}
            {data.conversions.map((c) => (
              <p key={c.id}>
                #{c.id} · {tr(c.state)} · ৳{digits((c.order_minor / 100).toFixed(2))} {tr('· Commission ৳')}
                {digits((Number(c.publisher_minor || 0) / 100).toFixed(2))}
              </p>
            ))}
            <p>
              {tr('Net approved earnings: ৳')}
              {digits((Number(data.approved_minor || 0) / 100).toFixed(2))}
              {tr('. Withdrawals are not enabled yet.')}
            </p>
          </>
        ))}
    </section>
  )
}
