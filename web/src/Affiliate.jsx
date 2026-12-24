import { useModulePages } from './Paging'
import { useLanguage } from './Language'
import React, { useEffect, useState } from 'react'
import { portal } from './portal-api'
import { MousePointerClick, Coins, Plus } from 'lucide-react'
import { Sheet, Sections, Metric, Grid, Badge } from './AdminUI'
const money = (n) => '৳' + (Number(n) / 100).toFixed(2)
export default function Affiliate({ session }) {
  const [tab, change] = useState('clicks'),
    [open, show] = useState(false)
  const pages = useModulePages('affiliate')
  const { tr, digits } = useLanguage()

  const [data, setData] = useState(null),
    [message, setMessage] = useState(''),
    [busy, setBusy] = useState(false),
    [form, setForm] = useState({ click_token: '', external_ref: '', order_minor: '', commission_minor: '' })
  async function load() {
    try {
      setData(await portal(pages.url))
    } catch (e) {
      setMessage(e.message)
    }
  }
  useEffect(() => {
    load()
  }, [pages.url])
  async function action(path, body) {
    setBusy(true)
    try {
      await portal(path, body, session.csrf)
      await load()
      setMessage(tr('Saved.'))
      return true
    } catch (e) {
      setMessage(e.message)
      return false
    } finally {
      setBusy(false)
    }
  }

  const report = (token = '') => {
    setMessage('')
    setForm({ ...form, click_token: token || form.click_token })
    show(true)
  }
  return (
    <section className="au">
      {!open && <p role="status">{message ? tr(message) : !data && tr('Loading…')}</p>}
      {data && (
        <>
          <div className="au-metrics">
            <Metric
              icon={MousePointerClick}
              label="Affiliate clicks"
              value={digits(data.click_count.toLocaleString())}
            />
            <Metric icon={Coins} label="Net approved commission" value={digits(money(data.revenue_minor))} />
          </div>
          <div className="au-card">
            <div className="au-head">
              <h2>{tr('Affiliate reconciliation')}</h2>
              <button className="au-main" disabled={busy} onClick={() => report()}>
                <Plus />
                {tr('Report conversion')}
              </button>
            </div>
            <p className="au-note">
              {tr(
                'Use verified partner statements for manual reports. Approval records revenue due. Payouts are handled separately.',
              )}
            </p>
            <Sections
              active={tab}
              change={change}
              items={[
                ['clicks', 'Recent affiliate clicks'],
                ['conversions', 'Conversions'],
                ['postings', 'Posting history'],
              ]}
            />
            {tab === 'clicks' && (
              <Grid
                labels={['Store', 'Date', 'Click token', 'Actions']}
                align={[3]}
                empty="No affiliate clicks yet."
                pager={pages.bar(tab, data.pages)}
                rows={data.clicks.map((c) => [
                  c.event_id,
                  c.name,
                  c.occurred_at,
                  <code>{c.event_id}</code>,
                  <button disabled={busy} onClick={() => report(c.event_id)}>
                    {tr('Use token')}
                  </button>,
                ])}
              />
            )}
            {tab === 'conversions' && (
              <Grid
                labels={[
                  'Store',
                  'Partner conversion reference',
                  'Commission',
                  'Publisher share',
                  'Status',
                  'Actions',
                ]}
                align={[2, 3, 5]}
                empty="No conversions yet."
                pager={pages.bar(tab, data.pages)}
                rows={data.conversions.map((c) => [
                  c.id,
                  c.name,
                  c.external_ref,
                  digits(money(c.commission_minor)),
                  digits(money(c.publisher_minor || 0)),
                  <Badge value={c.state} />,
                  <div className="au-actions">
                    {(c.state === 'pending'
                      ? ['approved', 'rejected']
                      : c.state === 'approved'
                        ? ['reversed']
                        : []
                    ).map((state) => (
                      <button
                        key={state}
                        disabled={busy}
                        onClick={() => action('affiliate-review', { id: c.id, state })}
                      >
                        {tr({ approved: 'Approve', rejected: 'Reject', reversed: 'Reverse' }[state])}
                      </button>
                    ))}
                  </div>,
                ])}
              />
            )}
            {tab === 'postings' && (
              <Grid
                labels={['Conversion', 'Type', 'Amount', 'Date']}
                align={[2]}
                empty="No postings yet."
                pager={pages.bar(tab, data.pages)}
                rows={data.postings.map((p) => [
                  p.id,
                  '#' + p.conversion_id,
                  p.kind,
                  digits(money(p.revenue_minor)),
                  p.created_at,
                ])}
              />
            )}
          </div>
          {open && (
            <Sheet title="Report conversion" close={() => show(false)} busy={busy}>
              {message && <p role="alert">{tr(message)}</p>}
              <form
                className="au-report"
                onSubmit={async (e) => {
                  e.preventDefault()
                  if (
                    await action('affiliate-report', {
                      ...form,
                      order_minor: Number(form.order_minor),
                      commission_minor: Number(form.commission_minor),
                    })
                  ) {
                    setForm({ click_token: '', external_ref: '', order_minor: '', commission_minor: '' })
                    show(false)
                    change('conversions')
                  }
                }}
              >
                {Object.entries(form).map(([k, v]) => (
                  <label key={k}>
                    {tr(
                      {
                        click_token: 'Click token',
                        external_ref: 'Partner conversion reference',
                        order_minor: 'Order amount (paisa)',
                        commission_minor: 'Commission (paisa)',
                      }[k],
                    )}
                    <input
                      required
                      type={k.endsWith('minor') ? 'number' : 'text'}
                      min={k.endsWith('minor') ? 1 : undefined}
                      step="1"
                      value={v}
                      onChange={(e) => setForm({ ...form, [k]: e.target.value })}
                    />
                  </label>
                ))}

                <div className="au-end">
                  <button type="button" disabled={busy} onClick={() => show(false)}>
                    {tr('Cancel')}
                  </button>
                  <button className="au-main" disabled={busy}>
                    {tr('Report conversion')}
                  </button>
                </div>
              </form>
            </Sheet>
          )}
        </>
      )}
    </section>
  )
}
