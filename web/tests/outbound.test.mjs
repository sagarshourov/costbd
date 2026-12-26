import test from 'node:test'
import assert from 'node:assert/strict'
import {storeLink} from '../src/outbound.mjs'
test('only the selected offer ID enters the public store link',()=>{
 const o={offer_id:3984,purchase_type:'external',url:'https://shop.example/private',affiliate:1}
 assert.deepEqual(storeLink(o),{href:'/go/3984',target:'_blank',rel:'sponsored nofollow noopener'})
 assert.deepEqual(storeLink({...o,affiliate:'0',offer_id:3985}),{href:'/go/3985',target:'_blank',rel:'nofollow noopener'})
 for(const offer_id of [0,null,'3984?url=other','../bad'])assert.deepEqual(storeLink({...o,offer_id}),{})
 for(const purchase_type of ['direct','vendor'])assert.deepEqual(storeLink({...o,purchase_type}),{})
})
