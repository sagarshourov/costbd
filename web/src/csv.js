// RFC 4180 quoted fields, escaped quotes, multiline cells and UTF-8 BOM.
export function parseCsv(text){
 const rows=[];let row=[],cell='',quoted=false,closed=false; text=text.replace(/^\uFEFF/,'');
 for(let i=0;i<text.length;i++){const c=text[i];if(quoted){if(c==='"'){if(text[i+1]==='"'){cell+='"';i++}else{quoted=false;closed=true}}else cell+=c;continue}
 if(c===','||c==='\n'||c==='\r'){row.push(cell);cell='';closed=false;if(c!==','){if(c==='\r'&&text[i+1]==='\n')i++;if(row.some(x=>x!==''))rows.push(row);row=[]}continue}
 if(closed)throw Error('Unexpected character after quoted field');if(c==='"'){if(cell)throw Error('Unexpected quote');quoted=true}else cell+=c}
 if(quoted)throw Error('Unclosed quoted field');if(cell||row.length){row.push(cell);rows.push(row)}return rows;
}

export const references = ['category','brand','store']

export function catalogValues(rows) {
  return Object.fromEntries(references.map(key => {
    const values = new Set()
    rows.forEach((row, i) => {
      if (!row[key]) throw Error(`Row ${i+2} needs a ${key}.`)
      values.add(row[key])
    })
    return [key, [...values]]
  }))
}

export function mappedRows(rows, review) {
  const ids = references.map(key => [key, new Map(review[key].matches.map(m => [m.value, m.id]))])
  return rows.map(row => {
    const mapped = {...row}
    for (const [key, map] of ids) mapped[key+'_id'] = map.get(row[key])
    return mapped
  })
}

// A domain shared by several sellers may be a redirect service.
export function storeHosts(rows) {
  const domains = new Map(), sellers = new Map()
  for (const {store, url} of rows) {
    try {
      const host = new URL(url).hostname
      if (!domains.has(store)) domains.set(store, new Set())
      domains.get(store).add(host)
      if (!sellers.has(host)) sellers.set(host, new Set())
      sellers.get(host).add(store)
    } catch { /* The API reports invalid URLs with their row numbers. */ }
  }
  return new Map([...domains].map(([store, hosts]) => {
    const [host] = hosts
    return [store, hosts.size === 1 && sellers.get(host).size === 1 ? host : '']
  }))
}

export function reportCsv(results) {
  const quote = value => {
    const text = String(value ?? '')
    return '"' + (/^\s*[=+@-]/.test(text) ? "'" : '') + text.replaceAll('"','""') + '"'
  }
  const fields = ['row','action','category_id','brand_id','store_id','price_minor','message']
  return '\uFEFF' + fields.join(',') + '\r\n' + results.map(row => fields.map(key =>
    quote(key === 'message' ? row.message || row.warnings?.join(' ') : row[key])).join(',')).join('\r\n')
}

// Detect contradictory mappings across request boundaries before the first write.
export function checkOffers(rows) {
  const models = new Map(), offers = new Map(), identities = new Map()
  const normalize = text => String(text).trim().replace(/\s+/gu,' ').toLowerCase()
  const check = (map,key,value,i,reason) => {
    const old = map.get(key)
    if(old && old.value !== value)throw Error(`Rows ${old.row} and ${i+2} conflict. ${reason}`)
    if(!old)map.set(key,{value,row:i+2})
  }
  rows.forEach((r,i)=>{
    let variant
    try { variant = JSON.parse(r.variant) } catch { return } // Report malformed cells in server validation.
    if(!variant?.sku)return
    const model=JSON.stringify([r.brand_id,normalize(r.model)])
    const listing=JSON.stringify([model,normalize(variant.sku),r.store_id])
    check(models,model,r.category_id,i,'Choose one category for this model.')
    check(offers,listing,r.external_id,i,'Use one offer ID for each store and variant.')
    check(identities,JSON.stringify([r.store_id,r.external_id]),listing,i,'An external ID identifies more than one variant at this store.')
  })
}

// Count Unicode code points to match Laravel's string length check.
export function prepareProductNames(section, records) {
  let shortened = 0
  if (section !== 'catalog' && section !== 'products') return {rows:records, shortened}
  const rows = records.map(row => {
    if (!row.name || row.name.length <= 100) return row
    const chars = Array.from(row.name)
    if (chars.length <= 100) return row
    shortened++
    return {...row, name:chars.slice(0,98).join('') + '..'}
  })
  return {rows, shortened}
}
