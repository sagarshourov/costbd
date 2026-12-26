import test from 'node:test'
import assert from 'node:assert/strict'
import {popularBrands,priceRail} from '../home-rails.mjs'
const product={sku:'a',slug:'phone',price_minor:'950',original_minor:'1000'}
test('active drops win over list savings and duplicate products',()=>{
 const deal={...product,previous_minor:'1100'}
 assert.deepEqual(priceRail([deal,deal], [product]),{rows:[deal],listed:false})
})
test('store savings are labelled separately and increases excluded',()=>{
 assert.equal(priceRail([], [product]).listed,true)
 assert.deepEqual(priceRail([], [{...product,price_minor:1200}]),{rows:[],listed:false})
})
test('brands are ranked by live product count and capped at eight',()=>{
 const brands=Array.from({length:12},(_,i)=>({slug:'b'+i,name:'Brand '+i,product_count:String(i)}))
 assert.deepEqual(popularBrands(brands).map(b=>b.slug),['b11','b10','b9','b8','b7','b6','b5','b4'])
 assert.deepEqual(popularBrands([brands[0]]),[])
})
