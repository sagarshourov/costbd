import test from 'node:test'
import assert from 'node:assert/strict'
import {productLink} from '../product-link.mjs'
test('default variant links use the product slug, other variants retain selection',()=>{
 const item={slug:'moto-edge-70-pro',sku:'EDGE70PRO',is_default:1}
 assert.equal(productLink(item),'/product/moto-edge-70-pro')
 assert.equal(productLink({...item,is_default:0,sku:'Blue 256'}),'/product/moto-edge-70-pro?sku=Blue%20256')
})
