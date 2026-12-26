export function popularBrands(items) {
  return (Array.isArray(items)?items:[]).filter(b=>b?.slug && b.name && Number(b.product_count)>0)
    .sort((a,b)=>Number(b.product_count)-Number(a.product_count)||(a.slug<b.slug?-1:a.slug>b.slug?1:0))
    .slice(0,8)
}

// Respect the configured deal order. List prices are a separate fallback,
// never represented as historical observations.
export function priceRail(deals,updated) {
  const distinct=(rows,key)=>{
    const seen=new Set()
    return rows.filter(p=>{
      if(!p?.sku || !p.slug || !(Number(p.price_minor)>0) || !(Number(p[key])>Number(p.price_minor)) || seen.has(p.slug))return false
      seen.add(p.slug)
      return true
    })
  }
  const active=distinct(deals,'previous_minor')
  if(active.length)return {rows:active,listed:false}
  const rows=distinct([...deals,...updated],'original_minor').map(p=>({...p,previous_minor:null}))
  return {rows,listed:rows.length>0}
}
