import React, { useEffect, useState } from 'react'
import { Search, Plus, ClipboardList, ChevronLeft, ChevronRight, Send, X, PackageSearch } from 'lucide-react'
import { useLanguage } from './Language'
import { portal } from './portal-api'
import { Badge, Sheet, Grid, Sections } from './AdminUI'
import './vendor-matching.css'

function useMatches(params, refresh, delay = 0) {
  const path = params ? 'vendor-matches?' + new URLSearchParams(params) : ''
  const [result, set] = useState(null),
    [attempt, retry] = useState(0)
  useEffect(() => {
    if (!path) {
      set(null)
      return
    }
    const controller = new AbortController()
    const timer = setTimeout(async () => {
      try {
        const data = await portal(path, null, null, controller.signal)
        if (!controller.signal.aborted) set({ path, refresh, data })
      } catch (e) {
        if (!controller.signal.aborted) set({ path, refresh, error: e.message })
      }
    }, delay)
    return () => {
      clearTimeout(timer)
      controller.abort()
    }
  }, [path, refresh, attempt, delay])
  const current = result?.path === path && result?.refresh === refresh ? result : null
  return {
    ...current,
    loading: !!path && !current,
    retry: () => {
      set(null)
      retry((n) => n + 1)
    },
  }
}

export default function VendorMatching({ d, edit, busy, session }) {
  const { tr, digits, locale } = useLanguage()
  const [query, search] = useState(''),
    [index, move] = useState(1)
  const [filters, filter] = useState({ tab: 'all', page: 1, per_page: 25 })
  const [open, show] = useState(false),
    [saving, save] = useState(false),
    [error, fail] = useState('')
  const [refresh, refreshList] = useState(0),
    [notice, notify] = useState(false)
  const term = query.trim(),
    active = !!Number(d.stores[0]?.active)
  const matches = useMatches(term.length >= 2 ? { q: term, page: index } : null, 0, 260)
  const history = useMatches(filters, refresh)
  const data = history.data,
    counts = data?.counts || {}
  const count = Object.values(counts).reduce((n, c) => n + Number(c), 0)
  const start = ((data?.page || 1) - 1) * filters.per_page
  const offers = new Set(d.offers.map((o) => Number(o.variant_id)))
  const request = () => {
    fail('')
    notify(false)
    show(true)
  }
  const setQuery = (value) => {
    search(value)
    move(1)
    notify(false)
  }
  function offer(v) {
    if (!v) return tr('Unavailable')
    if (offers.has(Number(v.id))) return <span className="vm-listed">{tr('Already listed')}</span>
    return (
      <button
        disabled={!active || busy}
        onClick={() => edit('offer', { product_slug: v.slug, suggested_variant_id: v.id, matchedVariant: v })}
      >
        <Plus />
        {tr('Add store offer')}
      </button>
    )
  }
  async function submit(e) {
    e.preventDefault()
    const values = Object.fromEntries(new FormData(e.currentTarget))
    save(true)
    fail('')
    try {
      await portal('match-request', values, session.csrf)
      setQuery('')
      show(false)
      notify(true)
      filter({ ...filters, tab: 'all', page: 1 })
      refreshList((n) => n + 1)
    } catch (e) {
      fail(e.message)
    } finally {
      save(false)
    }
  }
  const feedback = (state) =>
    state.loading ? (
      <p role="status">{tr('Loading…')}</p>
    ) : state.error ? (
      <p role="alert">
        {tr(state.error)} <button onClick={state.retry}>{tr('Retry')}</button>
      </p>
    ) : null
  const pager = data && (
    <div className="vm-page">
      <span>
        {digits(start + 1)}–{digits(start + data.requests.length)} {tr('of')} {digits(data.total)}
      </span>
      <label>
        {tr('Rows per page')}
        <select
          value={filters.per_page}
          onChange={(e) => filter({ ...filters, per_page: Number(e.target.value), page: 1 })}
        >
          {[25, 50, 100].map((n) => (
            <option key={n} value={n}>
              {digits(n)}
            </option>
          ))}
        </select>
      </label>
      <button disabled={data.page === 1} onClick={() => filter({ ...filters, page: data.page - 1 })}>
        <ChevronLeft />
        {tr('Previous')}
      </button>
      <button
        disabled={start + filters.per_page >= data.total}
        onClick={() => filter({ ...filters, page: data.page + 1 })}
      >
        {tr('Next')}
        <ChevronRight />
      </button>
    </div>
  )
  return (
    <section className="au vm">
      <div className="au-card vm-search">
        <div className="vm-top">
          <div>
            <h2>{tr('Find an existing product')}</h2>
            <p>{tr('Choose the exact variant to add your store’s price.')}</p>
          </div>
          <button className="au-main" disabled={!active || busy} onClick={request}>
            <Plus />
            {tr('Request review')}
          </button>
        </div>
        <div className="vm-input">
          <Search />
          <input
            type="search"
            aria-label={tr('Search catalog')}
            placeholder={tr('Search by model, brand or SKU')}
            maxLength={100}
            value={query}
            onChange={(e) => setQuery(e.target.value)}
          />
          {query && (
            <button aria-label={tr('Clear search')} onClick={() => setQuery('')}>
              <X />
            </button>
          )}
        </div>
        {!term && (
          <div className="vm-help">
            {tr('Can’t find the exact variant? Request a review from the catalog team.')}
          </div>
        )}
        {term.length === 1 && <p>{tr('Enter at least two characters.')}</p>}
        {feedback(matches)}
        {matches.data && (
          <div className="vm-results">
            {matches.data.variants.length === 0 && (
              <div className="au-empty">
                <PackageSearch />
                <strong>{tr('No matching variants')}</strong>
                <span>{tr('Try another model or request a review.')}</span>
              </div>
            )}
            {matches.data.variants.map((v) => (
              <div key={v.id} className="vm-result">
                <img alt="" src={v.image} loading="lazy" />
                <div>
                  <strong>{v.name}</strong>
                  <p>{v.label}</p>
                  <small>{v.sku}</small>
                </div>
                {offer(v)}
              </div>
            ))}
            {(index > 1 || matches.data.more) && (
              <div className="vm-page">
                <button disabled={index === 1} onClick={() => move(index - 1)}>
                  <ChevronLeft />
                  {tr('Previous')}
                </button>
                <span>{digits(index)}</span>
                <button disabled={!matches.data.more} onClick={() => move(index + 1)}>
                  {tr('Next')}
                  <ChevronRight />
                </button>
              </div>
            )}
          </div>
        )}
      </div>
      {notice && <p role="status">{tr('Match request submitted')}</p>}
      <div className="au-card vm-history">
        <div className="vm-title">
          <span className="au-icon">
            <ClipboardList />
          </span>
          <h2>{tr('My match requests')}</h2>
        </div>
        <Sections
          active={filters.tab}
          change={(tab) => filter({ ...filters, tab, page: 1 })}
          items={[
            ['all', 'All', count],
            ['pending', 'Pending', counts.pending || 0],
            ['approved', 'Approved', counts.approved || 0],
            ['rejected', 'Rejected', counts.rejected || 0],
          ].map(([id, label, n]) => [id, label, data ? n : null])}
        />
        {feedback(history)}
        {data &&
          (data.requests.length ? (
            <Grid
              labels={['Product model', 'Exact variant', 'Submitted', 'Status', 'Review note', 'Actions']}
              align={[5]}
              pager={pager}
              rows={data.requests.map((r) => [
                r.id,
                <>
                  <strong>{r.name}</strong>
                  <small>{r.brand}</small>
                </>,
                r.label,
                new Date(r.created_at.replace(' ', 'T') + 'Z').toLocaleDateString(locale, {
                  dateStyle: 'medium',
                  timeZone: 'Asia/Dhaka',
                }),
                <Badge value={r.status} />,
                r.note || '—',
                r.status === 'approved' ? offer(r.variant) : '—',
              ])}
            />
          ) : (
            <div className="au-empty">
              <ClipboardList />
              <strong>{tr(count ? 'No requests with this status' : 'No requests yet')}</strong>
              <span>
                {tr(
                  count
                    ? 'Select another status to see your requests.'
                    : 'Your requests and the admin’s decisions will appear here.',
                )}
              </span>
            </div>
          ))}
      </div>
      {open && (
        <Sheet title="Request product review" close={() => show(false)} busy={saving}>
          <form onSubmit={submit}>
            <p>{tr('Enter the model and exact configuration so the admin can identify your product.')}</p>
            <label>
              {tr('Product model')}
              <input name="name" required maxLength={100} defaultValue={term} placeholder="iPhone 13" />
            </label>
            <label>
              {tr('Brand')}
              <input name="brand" required maxLength={70} placeholder="Apple" />
            </label>
            <label>
              {tr('Exact variant')}
              <input name="label" required maxLength={120} placeholder="128 GB / Midnight" />
            </label>
            {error && <p role="alert">{tr(error)}</p>}
            <div className="au-end">
              <button type="button" disabled={saving} onClick={() => show(false)}>
                {tr('Cancel')}
              </button>
              <button disabled={saving} className="au-main">
                <Send />
                {tr('Submit request')}
              </button>
            </div>
          </form>
        </Sheet>
      )}
    </section>
  )
}
