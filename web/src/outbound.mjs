// Public URLs are derived only from the offer ID, never from merchant input.
export function storeLink(offer) {
  const id=String(offer.offer_id)
  if (offer.purchase_type!=='external' || !/^[1-9][0-9]{0,17}$/.test(id)) return {}
  return {href:'/go/'+id, target:'_blank', rel:Number(offer.affiliate)
    ? 'sponsored nofollow noopener' : 'nofollow noopener'}
}
