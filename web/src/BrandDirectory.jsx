import React, { useState } from 'react'
import { ArrowUp, ChevronRight, Search, Tag, X } from 'lucide-react'
import { useLanguage } from './Language'
import './brands.css'

const alphabet = [...'ABCDEFGHIJKLMNOPQRSTUVWXYZ', '#']
const letter = name => /^[A-Z]/i.test(name) ? name[0].toUpperCase() : '#'
const sectionId = key => 'brands-' + (key === '#' ? 'other' : key)
const normalize = name => name.toLowerCase().replace(/[\s.\-&/]+/g, '')

export function BrandMark({ item }) {
  const [failed, setFailed] = useState(null)
  return <span className="bd-mark" aria-hidden="true">
    {item.logo && failed !== item.logo
      ? <img src={item.logo} alt="" width="112" height="54" loading="lazy" referrerPolicy="no-referrer"
          onError={() => setFailed(item.logo)} />
      : <span>{item.name}</span>}
  </span>
}

export default function BrandDirectory({ items }) {
  const { lang, digits, tr } = useLanguage()
  const bn = lang === 'bn'
  const [search, setSearch] = useState('')
  const term = normalize(search)
  const groups = new Map()
  let count = 0
  for (const item of items) {
    if (term && !normalize(item.name).includes(term)) continue
    const initial = letter(item.name)
    if (!groups.has(initial)) groups.set(initial, [])
    groups.get(initial).push(item)
    count++
  }
  const letters = alphabet.filter(key => key !== '#' || groups.has(key))
  return <div className="bd-directory">
    <section className="bd-banner">
      <div>
        <strong><Tag size={16}/>{bn ? 'ব্র্যান্ড' : 'Brands'}</strong>
        <h2>{bn ? 'পছন্দের ব্র্যান্ড খুঁজুন' : 'Find your favorite brand'}</h2>
        <p>{bn ? 'ব্র্যান্ড অনুযায়ী পণ্যের মডেল ও দাম দেখুন।' : 'Explore products and compare prices by brand.'}</p>
      </div>
      <img src="/skin/brands.webp" alt="" width="1080" height="720" fetchPriority="high" />
    </section>
    <nav className="bd-crumb" aria-label="Breadcrumb">
      <a href="/">{tr('Home')}</a><ChevronRight size={14}/>{tr('All brands')}
    </nav>
    <div className="bd-heading" id="brand-index">
      <div>
        <h1>{tr('All brands')}</h1>
        <p role="status">{bn ? digits(count)+'টি ব্র্যান্ড' : digits(count)+(count===1?' brand':' brands')}{!search && ' · A–Z'}</p>
      </div>
      <label className="bd-search">
        <Search size={18}/>
        <input type="search" value={search} onChange={e=>setSearch(e.target.value)} maxLength={80}
          aria-label={bn?'ব্র্যান্ড খুঁজুন':'Search brands'} placeholder={bn?'ব্র্যান্ড খুঁজুন':'Search brands'}/>
        {search && <button onClick={()=>setSearch('')} aria-label={bn?'মুছুন':'Clear search'}><X size={16}/></button>}
      </label>
    </div>
    <nav className="bd-letters" aria-label={bn?'বর্ণ অনুযায়ী ব্র্যান্ড':'Brands by letter'}>
      {letters.map(key => groups.has(key)
        ? <a href={'#'+sectionId(key)} key={key}>{key}</a>
        : <span key={key} aria-disabled="true">{key}</span>)}
    </nav>
    {!count && <p className="bd-empty">{!items.length
      ? bn?'এখনও কোনো ব্র্যান্ড যোগ করা হয়নি।':'No brands are available yet.'
      : bn?'কোনো ব্র্যান্ড পাওয়া যায়নি। অন্য নামে খুঁজুন।':'No matching brands. Try another name.'}</p>}
    {letters.map(key=>groups.has(key) && (
      <section key={key} className="bd-section" id={sectionId(key)} aria-label={key}>
        <div className="bd-letter">
          <h2>{key}</h2><a href="#brand-index" aria-label={bn?'উপরে যান':'Back to brand index'}><ArrowUp size={16}/></a>
        </div>
        <div className="bd-grid">
          {groups.get(key).map(item=>(
            <a className="bd-card" key={item.slug} href={'/brand/'+encodeURIComponent(item.slug)}>
              <BrandMark item={item}/>
              <strong>{item.name}</strong>
              <small>{digits(item.product_count)}{bn?'টি পণ্য':Number(item.product_count)===1?' product':' products'}</small>
            </a>
          ))}
        </div>
      </section>
    ))}
  </div>
}
