import React, {createContext, useContext, useState} from 'react'
import {translate, digitsFor, metadata} from '../i18n.mjs'

const Language = createContext(null)
export function useLanguage() { return useContext(Language) }

export function LanguageProvider({page, children}) {
  const [lang, setLang] = useState(page.lang || 'en')
  function change(next) {
    document.cookie = 'costbd_lang='+next+'; Max-Age=31536000; Path=/; SameSite=Lax'+(location.protocol==='https:'?'; Secure':'')
    document.documentElement.lang = next+'-BD'
    document.title = page.role ? translate(next,page.role[0].toUpperCase()+page.role.slice(1)+' panel')+' | CostBD' : metadata(page,next).title
    setLang(next)
  }
  return <Language.Provider value={{lang,change,locale:lang==='bn'?'bn-BD':'en-GB',
    tr:key=>translate(lang,key),digits:value=>digitsFor(lang,value)}}>{children}</Language.Provider>
}

export function LanguageButton() {
  const {lang,change} = useLanguage()
  const next = lang==='bn'?'en':'bn'
  return <button type="button" className="language-choice" lang={next+'-BD'} onClick={()=>change(next)}>
    {next==='bn'?'বাংলা':'English'}
  </button>
}
