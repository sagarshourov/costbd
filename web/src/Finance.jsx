import { useModulePages } from './Paging'
import { useLanguage } from './Language'
import React, { useEffect, useState } from 'react'
import { portal } from './portal-api'
import { Percent, Store, Save } from 'lucide-react'
import { Sections, Grid, Badge } from './AdminUI'
const money = (n) =>
  '৳' + (Number(n) / 100).toLocaleString('en-BD', { minimumFractionDigits: 2, maximumFractionDigits: 2 })
export default function Finance({ session }) {
  const [tab, change] = useState('wallets')
  const pages = useModulePages('finance')
  const { tr, digits } = useLanguage()

  const [data, setData] = useState(null),
    [rate, setRate] = useState(''),
    [message, setMessage] = useState(''),
    [busy, setBusy] = useState(false)
  const [amount, setAmount] = useState(''),
    [requestKey, setRequestKey] = useState(() => crypto.randomUUID())
  const admin = session.user.role === 'admin'
  async function load() {
    try {
      const d = await portal(pages.url)
      setData(d)
      setRate(String(d.basis_points / 100))
    } catch (e) {
      setMessage(e.message)
    }
  }
  useEffect(() => {
    load()
  }, [pages.url])
  async function save(e) {
    e.preventDefault()
    setBusy(true)
    try {
      await portal('finance', { basis_points: Math.round(Number(rate) * 100) }, session.csrf)
      await load()
      setMessage(tr('Commission saved for new orders.'))
    } catch (e) {
      setMessage(e.message)
    } finally {
      setBusy(false)
    }
  }
  async function withdraw(e) {
    e.preventDefault()
    setBusy(true)
    try {
      await portal(
        'finance/withdraw',
        { amount_minor: Math.round(Number(amount) * 100), request_key: requestKey },
        session.csrf,
      )
      setAmount('')
      setRequestKey(crypto.randomUUID())
      await load()
      setMessage(tr('Withdrawal requested. No funds have been transferred.'))
    } catch (e) {
      setMessage(e.message)
    } finally {
      setBusy(false)
    }
  }
  async function review(w, action) {
    const note = window.prompt(tr('Reason or reconciliation evidence'))
    if (!note?.trim()) return
    const payment_reference =
      action === 'paid' ? window.prompt(tr('Confirmed external payment reference')) : null
    if (action === 'paid' && !payment_reference?.trim()) return
    setBusy(true)
    try {
      await portal('finance/review', { id: w.id, action, note, payment_reference }, session.csrf)
      await load()
      setMessage(tr('Withdrawal updated.'))
    } catch (e) {
      setMessage(e.message)
    } finally {
      setBusy(false)
    }
  }

  const cash = (n) => digits(money(n))
  return (
    <section className="au">
      <p role="status">{message ? tr(message) : !data && tr('Loading…')}</p>
      {data && (
        <>
          {admin && (
            <form className="au-card au-rate" onSubmit={save}>
              <h2>
                <span className="au-icon">
                  <Percent />
                </span>
                {tr('Platform commission (%)')}
              </h2>
              <input
                aria-label={tr('Platform commission (%)')}
                type="number"
                required
                min="0"
                max="100"
                step="0.01"
                value={rate}
                onChange={(e) => setRate(e.target.value)}
              />
              <button className="au-main" disabled={busy}>
                <Save />
                {tr('Save commission')}
              </button>
            </form>
          )}
          <div className="au-card">
            <Sections
              active={tab}
              change={change}
              items={[
                ['wallets', 'Vendor wallets', data.pages?.wallets?.total],
                ['withdrawals', 'Withdrawal statements'],
                ['ledger', 'Financial ledger'],
                ...(admin ? [['events', 'Withdrawal audit history']] : []),
              ]}
            />
            {tab === 'wallets' && (
              <>
                <p className="au-note">
                  {tr(
                    'Pending balances estimate undelivered orders. Recorded balances include completed sales and refunds. Withdrawal requests reserve funds during review.',
                  )}
                </p>
                <Grid
                  labels={['Store', 'Recorded balance', 'Pending', 'Reserved or paid', 'Available']}
                  align={[1, 2, 3, 4]}
                  empty="No wallets yet."
                  pager={pages.bar(tab, data.pages)}
                  rows={data.wallets.map((w) => [
                    w.store_id,
                    <strong className="au-store">
                      <span className="au-icon">
                        <Store />
                      </span>
                      {w.name}
                    </strong>,
                    cash(w.balance_minor),
                    cash(w.pending_minor),
                    cash(w.held_minor),
                    <strong className="au-green">{cash(Math.max(0, w.balance_minor - w.held_minor))}</strong>,
                  ])}
                />
                {!admin && (
                  <form className="au-rate" onSubmit={withdraw}>
                    <label>
                      {tr('Withdrawal amount (BDT)')}
                      <input
                        type="number"
                        min="0.01"
                        step="0.01"
                        required
                        value={amount}
                        onChange={(e) => setAmount(e.target.value)}
                      />
                    </label>
                    <button className="au-main" disabled={busy}>
                      {tr('Request withdrawal')}
                    </button>
                  </form>
                )}
              </>
            )}
            {tab === 'withdrawals' && (
              <Grid
                labels={[
                  'Date',
                  'Store',
                  'Amount',
                  'Status',
                  'Payment reference',
                  ...(admin ? ['Actions'] : []),
                ]}
                align={[2, 5]}
                empty="No withdrawal requests yet."
                pager={pages.bar(tab, data.pages)}
                rows={data.withdrawals.map((w) => [
                  w.id,
                  w.created_at,
                  w.store_name,
                  cash(w.amount_minor),
                  <Badge value={w.status} />,
                  w.payment_reference || '—',
                  ...(admin
                    ? [
                        <div className="au-actions">
                          {w.status === 'requested' && (
                            <button disabled={busy} onClick={() => review(w, 'approve')}>
                              {tr('Approve')}
                            </button>
                          )}
                          {['requested', 'approved'].includes(w.status) && (
                            <button disabled={busy} onClick={() => review(w, 'reject')}>
                              {tr('Reject')}
                            </button>
                          )}
                          {w.status === 'approved' && (
                            <button disabled={busy} onClick={() => review(w, 'paid')}>
                              {tr('Record external payment')}
                            </button>
                          )}
                        </div>,
                      ]
                    : []),
                ])}
              />
            )}
            {tab === 'events' && admin && (
              <Grid
                labels={['Withdrawal', 'Actor', 'Transition', 'Reason', 'Date']}
                empty="No withdrawal activity yet."
                pager={pages.bar(tab, data.pages)}
                rows={data.events.map((e) => [
                  e.id,
                  '#' + e.withdrawal_id,
                  '#' + e.actor_id,
                  e.from_status + ' → ' + e.to_status,
                  e.note,
                  e.created_at,
                ])}
              />
            )}
            {tab === 'ledger' && (
              <Grid
                labels={['Date', 'Store', 'Order', 'Type', 'Amount']}
                align={[4]}
                empty="No completed financial transactions yet."
                pager={pages.bar(tab, data.pages)}
                rows={data.ledger.map((l) => [
                  l.id,
                  l.created_at,
                  l.store_name,
                  '#' + l.order_id,
                  l.kind.replaceAll('_', ' '),
                  cash(l.amount_minor),
                ])}
              />
            )}
          </div>
        </>
      )}
    </section>
  )
}
