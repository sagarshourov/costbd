import test from 'node:test'
import assert from 'node:assert/strict'
import {parseCsv,catalogValues,mappedRows,storeHosts,checkOffers,reportCsv} from '../src/csv.js'

test('quoted fields, BOM, Unicode, JSON and multi-line specifications survive CSV parsing',()=>{
  assert.deepEqual(parseCsv('\uFEFFname,category,variant\r\n"মডেল\nA","Kitchen > Cook, Mix","{""sku"":""abc""}"\r\n'),
    [['name','category','variant'],['মডেল\nA','Kitchen > Cook, Mix','{"sku":"abc"}']])
  assert.throws(()=>parseCsv('"unterminated'))
})
test('one mapping per distinct value, even across several stores',()=>{
  const row={brand:'Walton',category:'Kitchen > Blender',store:'A',model:'Mix',variant:'{"sku":"mix"}',external_id:'abc'}
  const rows=[row,{...row,store:'B',external_id:'def'}]
  assert.deepEqual(catalogValues(rows),{brand:['Walton'],category:['Kitchen > Blender'],store:['A','B']})
  const mapped=mappedRows(rows,{brand:{matches:[{value:row.brand,id:71}]},category:{matches:[{value:row.category,id:43}]},
    store:{matches:[{value:'A',id:1},{value:'B',id:2}]}})
  assert.deepEqual(mapped.map(r=>[r.category_id,r.brand_id,r.store_id]),[[43,71,1],[43,71,2]])
  checkOffers(mapped)
  assert.throws(()=>checkOffers([mapped[0],{...mapped[1],store_id:1}]),/Rows 2 and 3/)
  assert.throws(()=>checkOffers([mapped[0],{...mapped[1],category_id:2}]),/one category/)
})
test('shared redirect hosts are never suggested as store domains',()=>{
  const hosts=storeHosts([{store:'A',url:'https://shared.example/go/1'},{store:'B',url:'https://shared.example/go/2'},
    {store:'C',url:'https://store.example/item'}])
  assert.equal(hosts.get('A'),'')
  assert.equal(hosts.get('C'),'store.example')
  assert.match(reportCsv([{row:2,message:'=test'}]),/"'=test"/)
})

import {prepareProductNames} from '../src/csv.js'
test('only product names longer than 100 code points get two trailing dots',()=>{
  const name='ক'.repeat(97)+'📱XYZ'
  const exact='📱'.repeat(100)
  const original=[{name:'Mixer'}, {name:exact}, {name,model:'A',variant:'{"sku":"A"}'}]
  for(const section of ['catalog','products']){
    const {rows,shortened}=prepareProductNames(section,original)
    assert.equal(shortened,1)
    assert.equal(rows[0].name,'Mixer')
    assert.equal(rows[1].name,exact)
    assert.deepEqual(rows[2],{...original[2],name:'ক'.repeat(97)+'📱..'})
    assert.equal(Array.from(rows[2].name).length,100)
    assert.equal(original[2].name,name)
    assert.equal(prepareProductNames(section,rows).shortened,0)
  }
  assert.deepEqual(prepareProductNames('stores',original),{rows:original,shortened:0})
})
