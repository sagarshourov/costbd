import React,{useEffect,useState} from 'react'
import {ExternalLink,X} from 'lucide-react'
import {portal} from './portal-api'
import {SocialLinks} from './SocialLinks'
const networks={facebook:'Facebook',youtube:'YouTube',instagram:'Instagram',tiktok:'TikTok'}
export default function FooterSettings({session}){
 const [links,set]=useState(null),[busy,wait]=useState(false),[message,notify]=useState('')
 useEffect(()=>{
  const c=new AbortController()
  portal('footer-settings',null,null,c.signal).then(r=>set(r.links)).catch(e=>{if(!c.signal.aborted)notify(e.message)})
  return ()=>c.abort()
 },[])
 async function save(e){
  e.preventDefault()
  wait(true)
  notify('')
  try{
   const r=await portal('footer-settings',links,session.csrf)
   set(r.links)
   notify('Footer links saved.')
  }catch(e){notify(e.message)}finally{wait(false)}
 }
 function update(key,value){set({...links,[key]:value});notify('Unsaved changes')}
 if(!links)return <p role="status">{message||'Loading footer settings…'}</p>
 return <form className="block footer-settings" onSubmit={save}>
   <h2>Social media links</h2>
   <p>Paste your HTTPS profile URLs. Clear a field and save to hide that icon.</p>
   <div className="foot-preview"><strong>Footer preview</strong>
     {Object.values(links).some(x=>x?.startsWith('https://'))?<SocialLinks links={links}/>:<span>No social links displayed</span>}
   </div>
   {Object.entries(networks).map(([key,name])=><div key={key}>
     <label htmlFor={'social-'+key}>{name}</label>
     <div className="foot-input">
       <input id={'social-'+key} disabled={busy} type="url" pattern="https://.+" maxLength={2048} value={links[key]||''}
        placeholder={'https://www.'+key+'.com/'+(['youtube','tiktok'].includes(key)?'@':'')+'yourprofile'}
        onChange={e=>update(key,e.target.value.trim())}/>
       {links[key]?.startsWith('https://')&&<a href={links[key]} target="_blank" rel="noopener noreferrer" aria-label={'Open '+name}><ExternalLink size={17}/></a>}
       <button type="button" aria-label={'Clear '+name} disabled={busy||!links[key]} onClick={()=>update(key,'')}><X size={18}/></button>
     </div>
   </div>)}
   <div className="foot-input"><button className="primary" disabled={busy}>{busy?'Saving…':'Save footer'}</button><span role="status">{message}</span></div>
 </form>
}
