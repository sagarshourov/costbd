import { useModulePages } from './Paging'
import { useLanguage } from './Language'
import React, { useState, useEffect } from 'react'
import { portal } from './portal-api'
import { Truck, Plus, Pencil } from 'lucide-react'
import { Grid, Sheet, Badge } from './AdminUI'
export default function Shipping({ session }) {
  const pages = useModulePages('couriers')
  const { tr } = useLanguage()
  const [rows, set] = useState(null),
    [edit, select] = useState(null),
    [busy, setBusy] = useState(false),
    [msg, message] = useState('')
  const load = () =>
    portal(pages.url)
      .then((x) => {
        pages.update(x.pages)
        set(x.couriers)
      })
      .catch((e) => message(e.message))
  useEffect(() => {
    load()
  }, [pages.url])
  async function save(e) {
    e.preventDefault()
    setBusy(true)
    message('')
    try {
      await portal('couriers', edit, session.csrf)
      select(null)
      message(tr('Saved'))
      await load()
    } catch (e) {
      message(e.message)
    } finally {
      setBusy(false)
    }
  }
  return (
    <section className="au">
      <div className="au-card">
        <div className="au-head">
          <h2>
            <span className="au-icon">
              <Truck />
            </span>
            {tr('Courier management')}
          </h2>
          <button
            className="au-main"
            onClick={() => {
              message('')
              select({ name: '', active: true })
            }}
          >
            <Plus />
            {tr('New courier')}
          </button>
        </div>
        {!edit && msg && <p role="status">{tr(msg)}</p>}
        {!rows && !msg && <p>{tr('Loading…')}</p>}
        {rows && (
          <Grid
            labels={['Courier name', 'Status', 'Actions']}
            align={[2]}
            pager={pages.bar('couriers')}
            empty="No couriers yet."
            rows={rows.map((c) => [
              c.id,
              <strong>{c.name}</strong>,
              <Badge value={Number(c.active) ? 'Active' : 'Inactive'} />,
              <button
                onClick={() => {
                  message('')
                  select({ id: c.id, name: c.name, active: !!Number(c.active) })
                }}
              >
                <Pencil />
                {tr('Edit')}
              </button>,
            ])}
          />
        )}
      </div>
      {edit && (
        <Sheet title={edit.id ? 'Edit courier' : 'New courier'} close={() => select(null)} busy={busy}>
          <form onSubmit={save}>
            <label>
              {tr('Courier name')}
              <input
                required
                maxLength="120"
                placeholder={tr('Courier name')}
                value={edit.name}
                onChange={(e) => select({ ...edit, name: e.target.value })}
              />
            </label>
            <label className="check">
              <input
                type="checkbox"
                checked={!!edit.active}
                onChange={(e) => select({ ...edit, active: e.target.checked })}
              />{' '}
              {tr('Active')}
            </label>

            {msg && <p role="alert">{tr(msg)}</p>}
            <div className="au-end">
              <button type="button" disabled={busy} onClick={() => select(null)}>
                {tr('Cancel')}
              </button>
              <button className="au-main" disabled={busy}>
                {tr('Save courier')}
              </button>
            </div>
          </form>
        </Sheet>
      )}
    </section>
  )
}
