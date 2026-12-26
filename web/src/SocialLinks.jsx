import React from 'react'
import {Instagram} from 'lucide-react'
const marks={
 facebook:<svg viewBox="0 0 24 24"><path fill="white" d="M14 23V13h3.4l.6-4H14V6.7c0-1.4.5-2.1 2.3-2.1H18V1.2C17 1 16 1 15 1c-3.3 0-5.4 2-5.4 5.5V9H6v4h3.6v10z"/></svg>,
 youtube:<svg viewBox="0 0 24 24"><rect x="1" y="5" width="22" height="14" rx="4" fill="white"/><path fill="#ef301a" d="M10 8.5V16l6-4z"/></svg>,
 instagram:<Instagram color="white" strokeWidth={2.2}/>,
 tiktok:<svg viewBox="0 0 24 24"><path fill="white" d="M13 2h3.6c.3 3 2 4.8 5 5.1v3.6c-2.1 0-3.6-.7-5-1.7v7.2A6.4 6.4 0 1 1 10 9.8v3.7a2.8 2.8 0 1 0 3 2.8Z"/></svg>
}
export function SocialLinks({links}){
 return <div className="cb-social">{Object.entries(marks).map(([key,icon])=>links?.[key]?.startsWith('https://')?
   <a key={key} href={links[key]} aria-label={key} className={key} target="_blank" rel="noopener noreferrer">{icon}</a>:null)}</div>
}
