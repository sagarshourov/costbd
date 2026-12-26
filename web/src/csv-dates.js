// Never use locale-dependent Date.parse for merchant data.
function utcText(ms) {
  if (!Number.isFinite(ms) || ms <= Date.UTC(2000,0,1) || ms >= Date.UTC(10000,0,1)) return null
  return new Date(ms).toISOString().slice(0,19).replace('T',' ')
}

export function csvDate(value,order='auto') {
  const text=String(value??'').trim().replace(/[০-৯]/g,d=>String(d.charCodeAt(0)-0x9e6))
  if (/^\d{10}$/.test(text)) return utcText(Number(text)*1000)
  if (/^\d{13}$/.test(text)) return utcText(Number(text))
  // Excel 1900 date system
  if (/^\d{5}(?:\.\d+)?$/.test(text)) return utcText(Math.round((Number(text)-25569)*86400)*1000)
  const match=text.match(/^(\d{4}|\d{1,2})[-/.](\d{1,2})[-/.](\d{4}|\d{1,2})(?:[T\s,]+(\d{1,2}):(\d{1,2})(?::(\d{1,2})(?:\.\d+)?)?\s*(AM|PM)?)?\s*(Z|UTC|[+-]\d{2}:?\d{2})?$/i)
  if(!match)return null
  const [,a,b,c,h='0',m='0',s='0',period,zone]=match
  let year,month,day,hour=Number(h)
  if(a.length===4 && c.length<=2) [year,month,day]=[+a,+b,+c]
  else if(c.length===4 && a.length<=2) {
    if(order==='auto' && +a<=12 && +b<=12 && +a!==+b)return null
    const dayFirst=order==='dmy'||(order==='auto'&&+a>12)
    ;[year,month,day]=[+c,dayFirst?+b:+a,dayFirst?+a:+b]
  } else return null
  if(period){
    if(hour<1||hour>12)return null
    hour=hour%12+(period.toUpperCase()==='PM'?12:0)
  }
  if(hour>23 || +m>59 || +s>59 || month<1 || month>12 || day<1)return null
  const ms=Date.UTC(year,month-1,day,hour,+m,+s)
  if(new Date(ms).getUTCDate()!==day)return null
  let offset=0
  if(zone && /^[+-]/.test(zone)){
    const zh=Number(zone.slice(1,3)),zm=Number(zone.slice(-2))
    if(zh>14 || zm>59 || (zh===14 && zm))return null
    offset=(zone[0]==='-'?-1:1)*(zh*60+zm)
  }
  return utcText(ms-offset*60000)
}

export function prepareDates(rows,order,fallback) {
  const replacement=csvDate(fallback)
  let converted=0,replaced=0
  const missing=[]
  const records=rows.map((row,i)=>{
    const date=csvDate(row.updated_at,order)
    if(!date){
      if(!replacement){missing.push(i+2);return row}
      replaced++
    } else if(date!==row.updated_at) converted++
    return {...row,updated_at:date||replacement}
  })
  return {records,converted,replaced,missing}
}
