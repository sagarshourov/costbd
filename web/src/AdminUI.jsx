import React, { useRef, useEffect } from 'react'
import { X, Inbox } from 'lucide-react'
import { useLanguage } from './Language'
import './admin-ui.css'

export function Sheet({ title, close, busy, children }) {
  const ref = useRef(null)
  const { tr } = useLanguage()
  useEffect(() => {
    const d = ref.current
    d.showModal()
    return () => d.close()
  }, [])
  return (
    <dialog
      className="au-sheet"
      ref={ref}
      aria-label={tr(title)}
      onCancel={(e) => {
        e.preventDefault()
        if (!busy) close()
      }}
    >
      <div className="au-head">
        <h2>{tr(title)}</h2>
        <button type="button" disabled={busy} onClick={close} aria-label={tr('Close')}>
          <X />
        </button>
      </div>
      {children}
    </dialog>
  )
}
export function Sections({ items, active, change }) {
  const { tr, digits } = useLanguage()
  return (
    <div className="au-tabs">
      {items.map(([key, label, total]) => (
        <button key={key} aria-pressed={active === key} onClick={() => change(key)}>
          {tr(label)}
          {total != null && <small>{digits(total.toLocaleString())}</small>}
        </button>
      ))}
    </div>
  )
}
export function Badge({ value }) {
  const { tr } = useLanguage()
  return <span className={'au-badge au-state-' + value.toLowerCase()}>{tr(value)}</span>
}
export function Grid({ labels, rows, empty, align = [], pager }) {
  const { tr } = useLanguage()
  if (!rows.length)
    return (
      <div className="au-empty">
        <Inbox />
        {tr(empty)}
      </div>
    )
  return (
    <>
      <table>
        <thead>
          <tr>
            {labels.map((l, i) => (
              <th key={l} className={align.includes(i) ? 'au-right' : ''}>
                {tr(l)}
              </th>
            ))}
          </tr>
        </thead>
        <tbody>
          {rows.map(([id, ...cells]) => (
            <tr key={id}>
              {cells.map((v, i) => (
                <td
                  key={labels[i]}
                  data-label={tr(labels[i])}
                  className={align.includes(i) ? 'au-right' : ''}
                >
                  <div>{v}</div>
                </td>
              ))}
            </tr>
          ))}
        </tbody>
      </table>
      {pager}
    </>
  )
}
export function Metric({ icon: Icon, label, value }) {
  const { tr } = useLanguage()
  return (
    <div className="au-metric">
      <span className="au-icon">
        <Icon />
      </span>
      <div>
        {tr(label)}
        <strong>{value}</strong>
      </div>
    </div>
  )
}
