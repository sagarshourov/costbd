import {prepareDates} from './csv-dates.js'
import React,{useEffect,useMemo,useState} from 'react'
import {portal} from './portal-api'
import {prepareProductNames, parseCsv, checkOffers, catalogValues, mappedRows, references, reportCsv} from './csv'
import CatalogMapping from './CatalogMapping'
import './csv.css'

export default function CsvManager({session}){
  const [sections,setSections]=useState({}), [section,setSection]=useState('')
  const [shortened,setShortened]=useState(0)
  const [rows,setRows]=useState([]), [results,setResults]=useState([])
  const [busy,setBusy]=useState(false), [message,setMessage]=useState('')
  const [validated,setValidated]=useState(false), [review,setReview]=useState(null)
  const catalog = section==='catalog'
  const [order,setOrder]=useState('auto')
  const [fallback,setFallback]=useState('')
  const dates=useMemo(()=>catalog?prepareDates(rows,order,fallback):null,[catalog,rows,order,fallback])
  const ready = !catalog || (review && references.every(type=>review[type].matches.every(m=>m.id)))
  useEffect(()=>{
    portal('csv-sections').then(d=>{
      setSections(d.sections)
      setSection(Object.keys(d.sections)[0]||'')
    }).catch(e=>setMessage(e.message))
  },[])

  function invalidate(){
    setResults([])
    setValidated(false)
    setMessage('')
  }
  function reset(k){
    setSection(k)
    setOrder("auto")
    setFallback("")
    setRows([])
    setShortened(0)
    setReview(null)
    invalidate()
  }
  async function load(file){
    reset(section)
    if(!file)return
    setBusy(true)
    try{
      if(file.size>20*1024*1024)throw Error('Maximum CSV size is 20 MB')
      const [first,...data]=parseCsv(await file.text())
      const header=first?.map(h=>h.trim().toLowerCase())
      if(!header || new Set(header).size!==header.length || header.some(h=>!sections[section].fields.includes(h)))
        throw Error('Use the template for this section.')
      if(!data.length || data.some(r=>r.length!==header.length))throw Error('Empty CSV or inconsistent column count.')
      const raw=data.map(row=>Object.fromEntries(header.map((h,i)=>[h,row[i].trim()])))
      const {rows:records,shortened:count}=prepareProductNames(section,raw)
      if(catalog){
        const missing=sections.catalog.fields.filter(h=>h!=='updated_at' && !header.includes(h))
        if(missing.length)throw Error('Missing columns: '+missing.join(', '))
        const values=catalogValues(records)
        setReview(await portal('csv-match',values,session.csrf))
      }
      setShortened(count)
      setRows(records)
    }catch(e){setMessage(e.message)}finally{setBusy(false)}
  }
  function change(type,matches){
    invalidate()
    setReview({...review,[type]:{...review[type],matches}})
  }
  async function create(type,value,fields){
    if(!window.confirm(`Save this ${type} immediately? It will remain even if you cancel the file import.`))return
    invalidate()
    setBusy(true)
    try{
      const {id}=await portal(type,fields,session.csrf)
      const group=review[type]
      const parent=group.options.find(o=>o.id===Number(fields.parent_id))
      const option={...fields,id,label:(parent?parent.label+' > ':'')+fields.name,active:fields.active??true}
      setReview({...review,[type]:{options:[...group.options,option],matches:group.matches.map(m=>m.value===value?{...m,id}:m)}})
    }catch(e){setMessage(e.message)}finally{setBusy(false)}
  }
  async function run(preview){
    setBusy(true)
    invalidate()
    const out=[]
    try{
      if(dates?.missing.length)throw Error('Choose a date order or enter the actual observation time for unresolved rows.')
      const input=catalog?mappedRows(dates.records,review):rows
      if(catalog) checkOffers(input)
      let setup=''
      const encoder=new TextEncoder()
      for(let i=0;i<input.length;){
        let end=Math.min(i+25,input.length)
        while(end>i+1 && encoder.encode(JSON.stringify(input.slice(i,end))).length>210000)end--
        const d=await portal('csv-import',{section,preview,rows:input.slice(i,end)},session.csrf)
        if(!Array.isArray(d.results) || d.results.length!==end-i)throw Error('Incomplete response from the import server.')
        if(d.import_ready===false)setup=d.setup_message||'Finish database setup and validate again.'
        out.push(...d.results.map(r=>({...r,row:r.row+i+2})))
        setResults([...out])
        i=end
      }
      const failed=out.filter(r=>!r.ok).length
      const same=out.filter(r=>r.action==='unchanged').length
      setValidated(preview && !failed && !setup)
      setMessage(`${preview?'Validation':'Import'} finished. ${out.length-failed} successful, ${failed} failed.`+(same?` ${same} unchanged.`:'')+(setup?' '+setup:''))
    }catch(e){
      const detail=e.status>=500?'Server error (HTTP '+e.status+'). Check the Laravel log and CSV migration status.':e.message
      setMessage(detail+' Completed '+out.length+' of '+rows.length+' rows. Next CSV line '+(out.length+2)+'.')
    }finally{setBusy(false)}
  }
  function download(data,filename){
    const u=URL.createObjectURL(new Blob([reportCsv(data)],{type:'text/csv'}))
    const a=document.createElement('a')
    a.href=u
    a.download=filename
    a.click()
    setTimeout(()=>URL.revokeObjectURL(u),1000)
  }
  const url='/panel-api/csv-download?section='+encodeURIComponent(section)
  const errors=results.filter(r=>!r.ok)
  const warnings=new Map()
  for(const result of results)for(const warning of result.warnings||[])warnings.set(warning,(warnings.get(warning)||0)+1)
  const columns=rows.length ? (catalog?['name','category','brand','store','price','availability','updated_at']:Object.keys(rows[0])) : []
  return <section className="home-editor csv-center">
    <h2>CSV Import &amp; Export Center</h2>
    <div className="csv-controls">
      <label>Section<select disabled={busy} value={section} onChange={e=>reset(e.target.value)}>
        {Object.keys(sections).map(k=><option key={k} value={k}>{k==='catalog'?'Catalog · products and store offers':k}</option>)}
      </select></label>
      {sections[section]?.import && <label>CSV file<input key={section} type="file" accept=".csv,text/csv" disabled={busy}
        onChange={e=>load(e.target.files[0])}/></label>}
    </div>
    {section && <div className="csv-actions">
      {!catalog && <a className="light" href={url}>Export CSV</a>}
      <a className="light" href={url+'&template=1'}>Download template</a>
      {rows.length>0 && <strong>{rows.length.toLocaleString('en')} rows loaded</strong>}
    </div>}
    {catalog ? <p>Upload costbd-catalog.csv directly. Prices are in BDT. Each model becomes a draft with a separate offer per store. Existing listings keep their details. Prices use the CSV timestamp in UTC.</p> :
      <p>Use the section template. Prices use minor units (100 = BDT 1). Leave IDs blank to create records or supply an ID to update.</p>}
    {catalog && rows.length>0 && <fieldset>
      <legend>Price timestamps</legend>
      <div className="csv-controls">
        <label>Date order for year-last dates
          <select disabled={busy} value={order} onChange={e=>{invalidate();setOrder(e.target.value)}}>
            <option value="auto">Automatic</option>
            <option value="dmy">Day / Month / Year</option>
            <option value="mdy">Month / Day / Year</option>
          </select>
        </label>
        <label>Fallback for unresolved rows only (UTC)
          <input disabled={busy} type="datetime-local" step="1" value={fallback} onChange={e=>{invalidate();setFallback(e.target.value)}}/>
        </label>
      </div>
      <p>Times without a zone use UTC. Dates without a time use midnight. {dates.converted} timestamps converted.</p>
      {dates.missing.length>0 && <p role="alert">{dates.missing.length} missing, invalid or ambiguous dates. Check rows {dates.missing.slice(0,6).join(', ')}{dates.missing.length>6?'…':''}. Choose the date order, correct your CSV or enter the actual observation time above.</p>}
      {dates.replaced>0 && <p role="status">The fallback time will apply to {dates.replaced} rows. Confirm the time is accurate before importing.</p>}
    </fieldset>}
    {shortened>0 && <p role="status">{shortened} product {shortened===1?'name was':'names were'} shortened to 100 characters ending in <code>..</code> for this import. Your CSV file is unchanged.</p>}
    {review && <CatalogMapping review={review} rows={rows} change={change} create={create} busy={busy}/>}
    {rows.length>0 && <div className="csv-preview">
      <table><thead><tr>{columns.map(k=><th key={k}>{k}</th>)}</tr></thead>
      <tbody>{(dates?.records||rows).slice(0,5).map((r,i)=><tr key={i}>{columns.map(k=><td key={k}>{r[k]}</td>)}</tr>)}</tbody></table>
    </div>}
    {busy && <progress max={rows.length||1} value={results.length}/>}
    <p role="status">{busy ? (rows.length?`Processing ${results.length} / ${rows.length}`:'Reading CSV…'):message}</p>
    {!!warnings.size && <div className="csv-warnings"><strong>Review before publishing</strong>
      {[...warnings].map(([text,count])=><p key={text}>{count} rows · {text}</p>)}
    </div>}
    {sections[section]?.import ? <div className="csv-actions">
      <button className="light" disabled={busy || !rows.length || !ready || !!dates?.missing.length} onClick={()=>run(true)}>Validate all rows</button>
      <button className="primary" disabled={busy || !validated} onClick={()=>{
        if(window.confirm(`Apply ${rows.length} validated CSV records?`))run(false)
      }}>Import records</button>
      {!busy && results.length>0 && <button className="light" onClick={()=>download(results,'import-report.csv')}>Download report</button>}
    </div> : section && <p>This section is export-only.</p>}
    {!!errors.length && <div>
      <button className="light" onClick={()=>download(errors,'import-errors.csv')}>Download error report</button>
      <ul>{errors.slice(0,20).map(r=><li key={r.row}>Row {r.row}: {r.message}</li>)}</ul>
    </div>}
  </section>
}
