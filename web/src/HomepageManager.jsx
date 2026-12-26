import React,{useEffect,useState} from 'react'
import {portal} from './portal-api'
import {Store,Package,ArrowUp,ArrowDown,X} from 'lucide-react'
import './homepage.css'
export function HomeLogo({item,store=true}) {
 const [failed,setFailed]=useState(false)
 useEffect(()=>setFailed(false),[item.logo])
 return item.logo&&!failed?<img className="home-logo" src={item.logo} alt="" loading="lazy" onError={()=>setFailed(true)}/>:store?<Store size={22}/>:<Package size={22}/>
}
const sections=[
 ['hero','Main banner',3,'Show all three banner designs, starting with Smarter Shopping.'],
 ['benefits','Shopping benefits',5,'Show service highlights in their default order.'],
 ['list','Just Updated Prices',100,'Most recently checked products with live offers.'],
 ['comparisons','Compare Prices',100,'Products with the most stores selling the same variant. At least two stores are required.'],
 ['promo','Side banner',3,'Start with Top Tech Deals beside the comparison list.'],
 ['deals','Today’s Price Drops',100,'Active price drops first. Automatic mode can also show labelled store discounts.'],
 ['categories','Shop by Category',100,'Parent categories first, then subcategories by sort order. All categories are eligible.'],
 ['brands','Popular Brands',100,'Active brands with the most products available.'],
 ['coupons','Store coupons',100,'Current coupons from active stores, expiring soonest first.'],
 ['stores','Top Stores',100,'Active stores in registration order.']
]
function label(item){
 return [item.parent||item.store,item.name].filter(Boolean).join(' › ')
}
function Section({id,title,max,hint,value,change}){
 const [q,setQ]=useState(''),[results,setResults]=useState([]),[error,setError]=useState(''),[loading,setLoading]=useState(false)
 const manual=value.mode==='manual'
 useEffect(()=>{
   setResults([]);setError('');setLoading(false)
   if(!manual)return
   const c=new AbortController()
   setLoading(true)
   const timer=setTimeout(()=>portal('homepage-search?section='+id+'&q='+encodeURIComponent(q.trim()),null,null,c.signal)
    .then(r=>{if(!c.signal.aborted)setResults(r.items)})
    .catch(e=>{if(!c.signal.aborted)setError(e.message)})
    .finally(()=>{if(!c.signal.aborted)setLoading(false)}),250)
   return ()=>{clearTimeout(timer);c.abort()}
 },[q,id,manual])
 const move=(i,d)=>{
   const items=[...value.items]
   ;[items[i],items[i+d]]=[items[i+d],items[i]]
   change({...value,items})
 }
 return <section className="home-editor">
  <h3>{title}</h3>
  <div className="home-controls">
   <label>Display mode<select value={value.mode} onChange={e=>change({...value,mode:e.target.value})}>
    <option value="auto">Automatic</option><option value="manual">Manual selection</option></select></label>
   <label>Limit (0–{max})<input type="number" required min={0} max={max} step={1} value={value.limit}
    onChange={e=>change({...value,limit:e.target.value===''?'':Number(e.target.value)})}/></label>
  </div>
  <p>{value.limit===0?'Hidden on the homepage.':manual?'The first '+value.limit+' available selections appear in the order below.':hint}</p>
  {manual&&<>
   <strong>Selected · {value.items.length} / {max}</strong>
   <div className="home-picks">{value.items.map((item,i)=><div className="home-selected" key={item.id}>
    <span>{i+1}. {label(item)}</span>
    <button type="button" aria-label="Move up" disabled={!i} onClick={()=>move(i,-1)}><ArrowUp size={16}/></button>
    <button type="button" aria-label="Move down" disabled={i===value.items.length-1} onClick={()=>move(i,1)}><ArrowDown size={16}/></button>
    <button type="button" aria-label="Remove" onClick={()=>change({...value,items:value.items.filter((_,j)=>i!==j)})}><X size={16}/></button>
   </div>)}</div>
   <input aria-label={'Search '+title} placeholder="Find by name" maxLength={100} value={q} onChange={e=>setQ(e.target.value)}/>
   {loading?<p>Searching…</p>:error?<p role="alert">{error}</p>:!results.length?<p>No eligible matches.</p>:null}
   <div className="home-results">{results.map(item=>{
    const picked=value.items.some(x=>Number(x.id)===Number(item.id))
    return <button type="button" key={item.id} disabled={value.items.length>=max||picked}
      onClick={()=>change({...value,items:[...value.items,item]})}>
      {item.logo&&<HomeLogo item={item} store={id==='stores'}/>}<span>{label(item)} {max>5&&<small>#{item.id}</small>}</span>{picked?'Added':'+ Add'}
    </button>
   })}</div>
  </>}
 </section>
}
export default function HomepageManager({session}) {
 const [data,setData]=useState(null),[message,setMessage]=useState(''),[busy,setBusy]=useState(false)
 useEffect(()=>{const c=new AbortController();portal('homepage',null,null,c.signal).then(v=>{if(!v.categories||!v.hero)throw Error('Install the updated Laravel homepage files first.');setData(v)}).catch(e=>{if(!c.signal.aborted)setMessage(e.message)});return()=>c.abort()},[])
 async function save(){setBusy(true);setMessage('');try{const payload=Object.fromEntries(sections.map(([id])=>[id,{mode:data[id].mode,limit:data[id].limit,ids:data[id].items.map(x=>Number(x.id))}]));setData(await portal('homepage',payload,session.csrf));setMessage('Homepage settings saved.')}catch(e){setMessage(e.message)}finally{setBusy(false)}}
 return <div className="homepage-manager">
  <h2>Homepage management</h2><p>Choose items for each section. Set its limit to 0 to hide it. Switching to automatic keeps your manual picks.</p>
  {data?<form onSubmit={e=>{e.preventDefault();save()}}>
    <fieldset disabled={busy} className="home-editor-grid">{sections.map(([id,title,max,hint])=>
     <Section key={id} {...{id,title,max,hint}} value={data[id]} change={value=>{
      setMessage('Unsaved changes')
      setData(old=>({...old,[id]:value}))
     }}/>)}</fieldset>
    <div className="home-save"><button className="primary" disabled={busy}>{busy?'Saving…':'Save homepage'}</button>
    <a href="/" target="_blank" rel="noreferrer">View homepage</a><span role="status">{message}</span></div>
  </form>:<p role="status">{message||'Loading…'}</p>}
 </div>
}
