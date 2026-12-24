import React, { useEffect, useRef, useState } from 'react'
import { ChevronLeft, ChevronRight, Pencil, Plus, Power, Search, Ticket, X } from 'lucide-react'
import { portal } from './portal-api'
import { useLanguage } from './Language'
import './coupons.css'

const states = { all:'All statuses', active:'Active', scheduled:'Scheduled', expired:'Expired', disabled:'Disabled' }
const instant = v => new Date(v.replace(' ', 'T') + 'Z')
const local = v => v ? instant(v).toLocaleString('sv-SE').replace(' ','T') : ''
const utc = v => new Date(v).toISOString().slice(0,19).replace('T',' ')
function status(c) {
  if (!Number(c.active)) return 'disabled'
  if (instant(c.ends_at) <= Date.now()) return 'expired'
  return instant(c.starts_at) > Date.now() ? 'scheduled' : 'active'
}

function Editor({ item, stores, close, save, busy, error }) {
  const { tr } = useLanguage()
  const ref = useRef(null)
  useEffect(() => {
    const dialog = ref.current
    dialog.showModal()
    return () => dialog.close()
  }, [])
  function submit(e) {
    e.preventDefault()
    const f = Object.fromEntries(new FormData(e.currentTarget))
    save({id:item.id, code:f.code.trim(), terms:f.terms.trim(), store_id:Number(f.store_id),
      starts_at:utc(f.starts), ends_at:utc(f.ends), active:f.active==='yes'})
  }
  return <dialog ref={ref} className="cp-dialog" aria-labelledby="cp-title" onCancel={e=>{e.preventDefault();close()}}>
    <form onSubmit={submit}>
      <header><h2 id="cp-title">{tr(item.id?'Edit coupon':'New coupon')}</h2>
        <button type="button" disabled={busy} aria-label={tr('Close')} onClick={close}><X size={18}/></button></header>
      <label>{tr('Store')}<select required name="store_id" defaultValue={item.store_id??''}>
        <option value="" disabled>{tr('Select a store')}</option>
        {stores.map(s=><option key={s.id} value={s.id}>{s.name}</option>)}</select></label>
      <div className="cp-pair">
        <label>{tr('Coupon code')}<input required name="code" maxLength={80} defaultValue={item.code} placeholder="SAVE10"/></label>
        <label>{tr('Status')}<select name="active" defaultValue={Number(item.active)===0?'no':'yes'}>
          <option value="yes">{tr('Enabled')}</option><option value="no">{tr('Disabled')}</option></select></label>
      </div>
      <label>{tr('Eligibility and discount terms')}<textarea required rows={3} name="terms" maxLength={500} defaultValue={item.terms}/></label>
      <div className="cp-pair">{['starts','ends'].map((k,i)=><label key={k}>{tr(i?'Ends (local time)':'Starts (local time)')}
        <input required type="datetime-local" step="1" name={k} defaultValue={local(item[k+'_at'])}/></label>)}</div>
      {error && <div role="alert">{tr(error)}</div>}
      <footer><button type="button" disabled={busy} onClick={close}>{tr('Cancel')}</button>
        <button className="cp-main" disabled={busy}>{tr('Save coupon')}</button></footer>
    </form>
  </dialog>
}

export default function Coupons({session}) {
  const {tr, digits, locale} = useLanguage()
  const [params,setParams] = useState({page:1,per_page:25,q:'',coupon_status:'all'})
  const [data,setData] = useState(null)
  const [edit,setEdit] = useState(null)
  const [error,setError] = useState('')
  const [busy,setBusy] = useState(false)
  const [loading,setLoading] = useState(true)
  function update(changes) { setParams(old=>({...old,page:1,...changes})) }
  useEffect(()=>{
    const abort = new AbortController()
    setLoading(true)
    setError('')
    const timer = setTimeout(async()=>{
      try {
        const result = await portal('promotions?'+new URLSearchParams({tab:'coupons',...params}),null,null,abort.signal)
        if (!abort.signal.aborted) setData(result)
      } catch(e) {
        if (!abort.signal.aborted) {setData(null);setError(e.message)}
      } finally {
        if (!abort.signal.aborted) setLoading(false)
      }
    }, params.q?250:0)
    return ()=>{clearTimeout(timer);abort.abort()}
  },[params])
  async function save(body) {
    setBusy(true)
    setError('')
    try {
      await portal('coupon',body,session.csrf)
      setEdit(null)
      update(body.id?{page:data.page}:{q:'',coupon_status:'all'})
    } catch(e) {setError(e.message)}
    finally {setBusy(false)}
  }
  const stores = new Map(data?.stores.map(s=>[s.id,s.name]))
  const date = v => instant(v).toLocaleDateString(locale,{day:'numeric',month:'short',year:'numeric'})
  const start = data ? (data.page-1)*params.per_page : 0
  const filtered = params.q || params.coupon_status!=='all'
  const locked = busy || loading
  return <section className="cp" aria-label={tr('Coupons')}>
    <header>
      <label className="cp-search"><Search size={17}/><input type="search" maxLength={120} value={params.q} disabled={busy}
        placeholder={tr('Search code, store or terms')} aria-label={tr('Search coupons')} onChange={e=>update({q:e.target.value})}/></label>
      <select aria-label={tr('Status')} disabled={busy} value={params.coupon_status} onChange={e=>update({coupon_status:e.target.value})}>
        {Object.entries(states).map(([key,label])=><option key={key} value={key}>{tr(label)}</option>)}</select>
      <button className="cp-main" disabled={locked||!data} onClick={()=>{setError('');setEdit({})}}><Plus size={17}/>{tr('New coupon')}</button>
    </header>
    {!edit && error && <div role="alert">{tr(error)} <button onClick={()=>update({page:params.page})}>{tr('Retry')}</button></div>}
    {loading && <div role="status" className="cp-wait">{tr('Loading…')}</div>}
    {data && <>
      {data.total>0 ? <table aria-busy={loading}>
        <thead><tr>{['Coupon code','Store','Terms','Validity','Status','Actions'].map(k=><th key={k}>{tr(k)}</th>)}</tr></thead>
        <tbody>{data.coupons.map(c=>{
          const state=status(c)
          return <tr key={c.id}>
            <td><strong><span><Ticket size={19}/></span>{c.code}</strong></td>
            <td data-label={tr('Store')}>{stores.get(c.store_id)}</td>
            <td data-label={tr('Terms')}>{c.terms}</td>
            <td data-label={tr('Validity')}><div>{date(c.starts_at)}<br/>{tr('Until')} {date(c.ends_at)}</div></td>
            <td><span className={'cp-badge '+state}>{tr(states[state])}</span></td>
            <td><div className="cp-actions">
              <button disabled={locked} onClick={()=>{setError('');setEdit(c)}}><Pencil size={14}/>{tr('Edit')}</button>
              <button disabled={locked} onClick={()=>save({...c,active:!Number(c.active)})}><Power size={14}/>{tr(Number(c.active)?'Disable':'Enable')}</button>
            </div></td>
          </tr>
        })}</tbody>
      </table> : !loading && <div className="cp-empty"><Ticket size={30}/>{tr(filtered?'No matching coupons':'No coupons yet')}
        {filtered && <button onClick={()=>update({q:'',coupon_status:'all'})}>{tr('Clear filters')}</button>}</div>}
      {data.total>0 && <footer>
        <span>{digits(start+1)}–{digits(start+data.coupons.length)} {tr('of')} {digits(data.total)}</span>
        <label>{tr('Rows per page')}<select disabled={locked} value={params.per_page} onChange={e=>update({per_page:Number(e.target.value)})}>
          {[25,50,100].map(n=><option key={n} value={n}>{digits(n)}</option>)}</select></label>
        <button disabled={locked||data.page<=1} onClick={()=>update({page:data.page-1})}><ChevronLeft size={15}/>{tr('Previous')}</button>
        <button disabled={locked||start+params.per_page>=data.total} onClick={()=>update({page:data.page+1})}>{tr('Next')}<ChevronRight size={15}/></button>
      </footer>}
    </>}
    {edit && <Editor item={edit} stores={data.stores} close={()=>{if(!busy){setEdit(null);setError('')}}} {...{save,busy,error}}/>}
  </section>
}
