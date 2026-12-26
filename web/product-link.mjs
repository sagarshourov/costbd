export function productLink(product) {
  const path='/product/'+encodeURIComponent(product.slug)
  return Number(product.is_default)===1 || !product.sku ? path : path+'?sku='+encodeURIComponent(product.sku)
}
