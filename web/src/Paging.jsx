import React, {useEffect, useState} from 'react'
import {portal} from './portal-api'

export function usePage(tab, refresh, enabled=true, status="All", initialQuery="") {
  const [page,go]=useState(1), [size,resize]=useState(25), [query,change]=useState(initialQuery)
  const [data,set]=useState(null), [error,fail]=useState(''), [loading,wait]=useState(true)
  const [attempt,retry]=useState(0)
  const typing=React.useRef(false)
  useEffect(()=>{
    if(!enabled) return
    const controller=new AbortController()
    const {signal}=controller
    wait(true)
    fail('')
    async function load(){
      const params=new URLSearchParams({page,per_page:size})
      if(tab==="offers") params.set("status",status)
      if(query.trim()) params.set('q',query.trim())
      if(tab!=='products') params.set('tab',tab)
      const path=tab==='products'?'admin-products':'admin-records'
      try{
        const result=await portal(path+'?'+params,undefined,undefined,signal)
        if(signal.aborted) return
        if(!result.meta || result.meta.size!==size ||
            (tab==='products' && (!Array.isArray(result.products)||result.products.length>size))){
          throw Error('Unexpected page size. Check the API and web builds.')
        }
        set(result)
      }catch(e){
        if(!signal.aborted) fail(e.message)
      }finally{
        if(!signal.aborted) wait(false)
      }
    }
    // Only text entry is debounced. Page buttons always request fresh results.
    const timer=typing.current?setTimeout(load,250):null
    if(!timer) load()
    typing.current=false
    return ()=>{controller.abort();clearTimeout(timer)}
  },[tab,refresh,enabled,page,size,query,attempt,status])
  return {tab,data,loading:enabled&&loading,error,query,retry:()=>retry(n=>n+1),
    search:value=>{typing.current=true;change(value);go(1)},
    go,resize:value=>{resize(value);go(1)}}
}

export default function Paging({state,position='bottom'}) {
  const {tab,data,go,resize,loading,error,retry}=state
  const retryButton=error&&<button type="button" className="light" onClick={retry}>Retry</button>
  if(!data) return <p role="status">{error||'Loading…'} {retryButton}</p>
  const {page,pages,total,size}=data.meta
  const start=total?(page-1)*size+1:0
  const end=Math.min(page*size,total)
  const label=tab==='products'?'products':tab==='offers'?(total===1?'offer':'offers'):'records'
  return <div className="pagebar">
    <label>Rows per page <select aria-label="Rows per page" disabled={loading} value={size} onChange={e=>resize(Number(e.target.value))}>
      {(tab==='products'?[25,50,100]:[10,25,50,100]).map(n=><option key={n}>{n}</option>)}
    </select></label>
    <span role="status">{error||(loading?'Loading…': 'Showing '+start+'–'+end+' of '+total.toLocaleString()+' '+label)} {retryButton}</span>
    <nav aria-label={label+' pages '+position}>
      <button className="light" disabled={loading||page===1} onClick={()=>go(1)}>First</button>
      <button className="light" disabled={loading||page===1} onClick={()=>go(page-1)}>Previous</button>
      <span>{page} / {pages}</span>
      <button className="light" disabled={loading||page===pages} onClick={()=>go(page+1)}>Next</button>
      <button className="light" disabled={loading||page===pages} onClick={()=>go(pages)}>Last</button>
    </nav>
  </div>
}

export function useModulePages(endpoint){
  const [pages,set]=useState(endpoint==='couriers'?{couriers_page:1}:{})
  const [saved,update]=useState({})
  function bar(key,metadata=saved){
    const info=metadata?.[key]
    if(!info||info.last<2)return null
    const {last,page,total}=info
    const go=n=>set(old=>({...old,[key+'_page']:n}))
    return <div className="pagebar">
      <button type="button" className="light" disabled={page===1} onClick={()=>go(page-1)}>Previous</button>
      <span>{page} / {last} · {total.toLocaleString()} records</span>
      <button type="button" className="light" disabled={page===last} onClick={()=>go(page+1)}>Next</button>
    </div>
  }
  return {url:endpoint+'?'+new URLSearchParams(pages),bar,update}
}
