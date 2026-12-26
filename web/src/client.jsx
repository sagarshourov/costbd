import {LanguageProvider} from './Language'
import React from 'react'
import {hydrateRoot, createRoot} from 'react-dom/client'
import App from './App'
import {languageFromCookie,metadata} from '../i18n.mjs'
import {head} from '../seo.mjs'
import './styles.css'
import './shop.css'
import './storefront-type.css'
import './footer.css'
import './store-prices.css'

const root=document.getElementById('app')
const data=document.getElementById('data')
async function boot(){
  if(/^\/(account|user)\/?$/.test(location.pathname)){location.replace('/customer');return}
  try{
    const lang=languageFromCookie(document.cookie)
    document.documentElement.lang=lang+'-BD'
    const props=data?JSON.parse(data.textContent):await (await import('./load-page.js')).loadPage(location,document.cookie)
    if(props.role){
      document.title=props.role+' panel | CostBD'
      if(!data){const tag=document.createElement('meta');tag.name='robots';tag.content='noindex,nofollow';document.head.append(tag)}
      const {default:Portal}=await import('./Portal')
      createRoot(root).render(<LanguageProvider page={props}><Portal role={props.role}/></LanguageProvider>)
      return
    }
    const app=<LanguageProvider page={props}><App {...props}/></LanguageProvider>
    if(data && (!props.legal || lang===props.lang)) hydrateRoot(root,app)
    else {
      props.lang=lang
      const template=document.createElement('template')
      template.innerHTML=head(metadata(props,lang),location.origin)
      document.head.querySelectorAll('title,meta[name=description],link[rel=canonical],meta[property^="og:"],meta[property^="product:"],meta[name^="twitter:"],meta[name=robots],script[type="application/ld+json"],link[rel=prev],link[rel=next]').forEach(n=>n.remove())
      document.head.append(template.content)
      createRoot(root).render(app)
    }
  }catch(e){
    createRoot(root).render(<main className="cost-boot"><div><img width="54" src="/skin/icon0.webp" alt="CostBD"/><h1>{e.status===404?'Page not found':'CostBD couldn’t load this page'}</h1><p>Please check your connection and try again.</p><button className="btn" onClick={()=>location.reload()}>Retry</button> <a href="/">Home</a></div></main>)
  }
}
boot()
