import {productMeta} from '../seo.mjs'
import {popularBrands} from '../home-rails.mjs'
import {languageFromCookie} from '../i18n.mjs'
const fail = status => { throw Object.assign(new Error('Catalogue request failed'), {status}) }
async function get(path, params={}) {
 const res=await fetch('/api/v1'+path+'?'+new URLSearchParams(params), {headers:{Accept:'application/json'},signal:AbortSignal.timeout(15000)});
 if(!res.ok) fail(res.status); return res.json();
}
export async function loadPage(location, cookie='') {
 const path=location.pathname.replace(/\/$/,'') || '/';
 const lang=languageFromCookie(cookie);
 const role=path.match(/^\/(admin|vendor|customer)(?:\/login)?$/)?.[1];
 if(role) return {role,lang};
 if(['/privacy-policy','/terms-of-service'].includes(path))return (await import('../policy.mjs')).policyProps(path,lang)
 const brandSlug=path.match(/^\/brand\/([a-z0-9-]+)$/)?.[1]
 const match=path.match(/^\/(category|store|product)\/([a-z0-9-]+)$/);
 if(!brandSlug && !match && !['/brands','/','/products','/deals','/stores','/saved'].includes(path)) fail(404);
 const category=match?.[1]==='category'?match[2]:undefined, store=match?.[1]==='store'?match[2]:undefined, slug=match?.[1]==='product'?match[2]:undefined;
 const params=Object.fromEntries([...new URLSearchParams(location.search)].filter(([k,v])=>['page','sort','q','sku','brand',...(store?['category','min_price','max_price','deals']:[])].includes(k)&&v));
 const [menu,home]=await Promise.all([get('/menu'),path==='/'?get('/home'):null]);
    const props = {
      lang,
      path,
      canonical: path,
      menu,
      params,
      title: 'Compare prices & find deals in Bangladesh | CostBD',
      description:
        'Compare store prices, check delivery fees and follow price changes on phones, laptops, audio and more in Bangladesh.',
    }
    if(path==='/brands'){
      props.directory=await get('/brands')
      props.title='All brands | CostBD'
      props.heading='All brands'
    } else if (slug) {
      const initial=globalThis.document?.getElementById('initial-product')
      const supplied=initial?JSON.parse(initial.textContent):null
      props.detail = supplied?.product?.slug===slug && (!params.sku || supplied.selected.sku===params.sku) ? supplied : await get('/products/' + encodeURIComponent(slug), params.sku ? { sku: params.sku } : {})
      const { product, selected, variants } = props.detail
      Object.assign(props,productMeta(props.detail))
      props.canonical='/product/'+encodeURIComponent(product.slug)
      if (selected.sku !== variants[0].sku) props.canonical += '?sku=' + encodeURIComponent(selected.sku)
    } else if (path === '/') {
      Object.assign(props,home)
      if(!home.layout){
        const [coupons,brands]=await Promise.all([get('/coupons').catch(()=>[]),get('/brands').catch(()=>[])])
        Object.assign(props,{coupons,topBrands:popularBrands(brands)})
      }
    } else {
      const cat = menu.categories.find((c) => c.slug === category),
        shop = menu.stores.find((s) => s.slug === store)
      if ((category && !cat) || (store && !shop)) fail(404)
      if(brandSlug){props.brandPage=await get('/brands/'+brandSlug);delete params.brand}
      if (shop) props.shop = {...shop,...await get('/stores/'+encodeURIComponent(shop.slug)+'/page')}
      props.heading =
        props.brandPage?.name || cat?.name ||
        shop?.name ||
        { '/stores': 'All stores', '/deals': 'Today’s deals', '/saved': 'Saved products' }[path] ||
        (params.q ? 'Results for “' + params.q + '”' : 'All products')
      props.title = props.heading + ' | CostBD Bangladesh'
      props.description =
        'Explore ' +
        props.heading +
        ' on CostBD. Compare current prices, stock and delivery charges from stores across Bangladesh.'
      props.noindex = !!(params.q || params.brand || params.sku || params.sort || params.category || params.min_price || params.max_price || params.deals || path === '/saved')
      if (!['/stores', '/saved'].includes(path)) {
        props.list = await get('/products', {
          ...params, ...(brandSlug?{brand:props.brandPage.name}:{}),
          ...(category ? { category } : {}),
          ...(store ? { store } : {}),
          ...(path === '/deals' ? { deals: 1 } : {}),
        })
        if (!props.list.total && path !== '/deals') props.noindex = true
        if (props.list.page > props.list.pages) fail(404)
        if (props.list.page > 1) {
          props.canonical += '?page=' + props.list.page
          props.title += ' · Page ' + props.list.page
        }
      }
    }
    if (store) props.coupons = await get('/coupons', {store})
    if (path === '/deals') {
      props.coupons = await get('/coupons')
      if (!props.coupons.length && !props.list.total) props.noindex = true
    }

 return props;
}
