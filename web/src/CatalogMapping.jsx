import React, {useMemo, useState} from 'react'
import {references, storeHosts} from './csv'

const labels = {category:'Categories', brand:'Brands', store:'Stores'}

function CreateReference({type, match, host, create, options}) {
  const [domain, setDomain] = useState(host || '')
  const [name, setName] = useState(type==='category' ? match.value.split('>').at(-1).trim() : match.value)
  const [parent, setParent] = useState('')
  return <details className="csv-create">
    <summary>Add {type}</summary>
    <label>Name<input value={name} onChange={e=>setName(e.target.value)} maxLength={70}/></label>
    {type==='store' && <label>Store domain<input placeholder="shop.example" value={domain} onChange={e=>setDomain(e.target.value)}/></label>}
    {type==='category' && <label>Parent
      <select value={parent} onChange={e=>setParent(e.target.value)}>
        <option value="">Top level</option>
        {options.filter(o=>o.label.split(' > ').length < 3).map(o=><option key={o.id} value={o.id}>{o.label}</option>)}
      </select>
    </label>}
    <button className="light" disabled={!name.trim() || (type==='store' && !domain.trim())}
      onClick={()=>create(type,match.value,{name, ...(type==='store' ? {host:domain.trim(),active:false} :
        type==='brand' ? {active:true} : {parent_id:parent || null})})}>Save {type} now</button>
  </details>
}

export default function CatalogMapping({review, rows, busy, change, create}) {
  const hosts = useMemo(()=>storeHosts(rows),[rows])
  const [expanded,setExpanded] = useState({})
  const missing = references.reduce((sum,key)=>sum+review[key].matches.filter(m=>!m.id).length,0)
  return <fieldset disabled={busy} className="csv-map">
    <legend>Match database records</legend>
    <p>{missing ? `${missing} names need review. Choose one record per name for the entire file.` :
      'All names matched. Expand a group to check the IDs before validating.'}</p>
    {references.map(type=>{
      const {options, matches} = review[type]
      const pending = matches.filter(m=>!m.id)
      const parents = pending.filter(m=>m.parent)
      const open = expanded[type] ?? !!pending.length
      const display = [...matches].sort((a,b)=>Number(!!a.id)-Number(!!b.id))
      return <div key={type} className="csv-group">
        <button className="csv-toggle" aria-expanded={open} onClick={()=>setExpanded({...expanded,[type]:!open})}>
          <strong>{labels[type]} · {matches.length}</strong>
          <span className={pending.length?'needs-review':''}>{pending.length ? pending.length+' to review' : 'Matched'} {open?'−':'+'}</span>
        </button>
        {open && <div className="csv-group-body">
          {!!parents.length && <button className="light" onClick={()=>change(type,matches.map(m=>m.id || !m.parent ? m : {...m,id:m.parent}))}>
            Use matching parents for {parents.length} missing paths
          </button>}
          {type==='store' && <p>New stores start inactive. Verify each domain. Shared redirect domains are left blank.</p>}
          <div className="csv-list">
            {display.map(m=><div className={'csv-pair'+(m.id?'':' pending')} key={m.value}>
              <span>{m.value}{m.parent && !m.id && <small>Suggested parent #{m.parent}</small>}{m.ambiguous && !m.id && <small>Multiple matches</small>}</span>
              <div>
                <select aria-label={type+' mapping for '+m.value} value={m.id || ''}
                  onChange={e=>change(type,matches.map(x=>x===m ? {...x,id:Number(e.target.value)||null} : x))}>
                  <option value="">Choose {type}</option>
                  {options.map(o=><option key={o.id} value={o.id}>#{o.id} · {o.label}{o.host?' · '+o.host:''}{!o.active?' (inactive)':''}</option>)}
                </select>
                {!m.id && !m.ambiguous && <CreateReference type={type} match={m} host={hosts.get(m.value)} options={options} create={create}/>}
              </div>
            </div>)}
          </div>
        </div>}
      </div>
    })}
  </fieldset>
}
