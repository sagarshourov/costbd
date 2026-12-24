import { useModulePages } from './Paging'
import { useLanguage } from './Language'
import React, { useEffect, useState } from 'react'
import { portal } from './portal-api'
import { Banknote, Smartphone, ShieldCheck, Save } from 'lucide-react'
import { Grid, Badge } from './AdminUI'
export default function Payments({ session }) {
  const pages = useModulePages('payments')
  const { tr, digits } = useLanguage()
  const [busy, wait] = useState(false)
  const saved = React.useRef({})
  const [m, set] = useState(null),
    [rows, rowsSet] = useState([]),
    [msg, message] = useState('')
  const load = () =>
    Promise.all([portal('payment-methods'), portal(pages.url)])
      .then(([a, b]) => {
        saved.current = a
        set(a)
        pages.update(b.pages)
        rowsSet(b.payments)
      })
      .catch((e) => message(e.message))
  useEffect(() => {
    load()
  }, [pages.url])
  async function save(e) {
    e.preventDefault()
    wait(true)
    message('')
    try {
      await portal(
        'payment-methods',
        Object.fromEntries(
          ['cod', 'bkash', 'nagad', 'bkash_number', 'nagad_number'].map((k) => [
            k,
            k.endsWith('_number') ? (m[k.split('_')[0]] ? m[k] : saved.current[k]) || null : !!m[k],
          ]),
        ),
        session.csrf,
      )
      message(tr('Saved'))
      await load()
    } catch (e) {
      message(e.message)
    } finally {
      wait(false)
    }
  }
  async function review(id, status) {
    if (
      !window.confirm(
        tr('Confirm') +
          ' ' +
          tr(status) +
          tr('? Verify the actual provider transaction and amount before approving.'),
      )
    )
      return
    wait(true)
    message('')
    try {
      await portal('payment-review', { id, status }, session.csrf)
      await load()
    } catch (e) {
      message(e.message)
    } finally {
      wait(false)
    }
  }
  return (
    <section className="au">
      <div className="au-card">
        <div className="au-head">
          <h2>{tr('Payment methods')}</h2>
          <button className="au-main" form="methods" disabled={!m || busy}>
            <Save />
            {tr('Save methods')}
          </button>
        </div>
        <p role="status">{msg ? tr(msg) : !m && tr('Loading…')}</p>
        {m && (
          <form className="au-methods" id="methods" onSubmit={save}>
            {['cod', 'bkash', 'nagad'].map((k) => (
              <div className={'au-method ' + k} key={k}>
                <label className="au-switch">
                  <span className="au-icon">{k === 'cod' ? <Banknote /> : <Smartphone />}</span>
                  {k === 'cod' ? tr('Cash on delivery') : k === 'bkash' ? 'bKash' : 'Nagad'}
                  <input
                    type="checkbox"
                    role="switch"
                    disabled={busy}
                    checked={!!m[k]}
                    onChange={(e) => set({ ...m, [k]: e.target.checked })}
                  />
                </label>
                {k !== 'cod' && !!m[k] ? (
                  <label>
                    {tr('Merchant mobile number')}
                    <input
                      required
                      type="tel"
                      pattern="01[0-9]{9}"
                      placeholder="01XXXXXXXXX"
                      value={m[k + '_number'] || ''}
                      onChange={(e) => set({ ...m, [k + '_number']: e.target.value })}
                    />
                  </label>
                ) : (
                  <p>{tr(!m[k] ? 'Disabled' : 'Collect payment at delivery.')}</p>
                )}
              </div>
            ))}
          </form>
        )}
      </div>
      <div className="au-card">
        <div className="au-head">
          <h2>
            <span className="au-icon">
              <ShieldCheck />
            </span>
            {tr('Manual payment review')}
          </h2>
        </div>
        <p className="au-note">
          {tr('Verify the reference and exact amount independently in the merchant account before approval.')}
        </p>
        {m && (
          <Grid
            labels={['Payment', 'Method', 'Payment reference', 'Amount', 'Status', 'Actions']}
            align={[3, 5]}
            empty="No manual payments yet."
            pager={pages.bar('payments')}
            rows={rows.map((p) => [
              p.id,
              '#' + p.id,
              p.method,
              p.reference,
              '৳' + digits((p.amount_minor / 100).toFixed(2)),
              <Badge value={p.status} />,
              p.status === 'pending' ? (
                <div className="au-actions">
                  <button disabled={busy} onClick={() => review(p.id, 'verified')}>
                    {tr('Verify')}
                  </button>
                  <button disabled={busy} onClick={() => review(p.id, 'rejected')}>
                    {tr('Reject')}
                  </button>
                </div>
              ) : (
                '—'
              ),
            ])}
          />
        )}
      </div>
    </section>
  )
}
