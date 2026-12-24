import {test} from 'node:test'
import assert from 'node:assert/strict'
import {menuCache} from '../menu-cache.mjs'

test('concurrent menu loads share one call, then expire or invalidate', async ()=>{
  let now=0, calls=0
  const cache=menuCache(async()=>++calls,20,()=>now)
  assert.deepEqual(await Promise.all([cache.read(),cache.read()]),[1,1])
  now=19
  assert.equal(await cache.read(),1)
  now=20
  assert.equal(await cache.read(),2)
  cache.clear()
  assert.equal(await cache.read(),3)
})
test('failed menu requests are never retained', async ()=>{
  let calls=0
  const cache=menuCache(async()=>{if(!calls++) throw Error('offline'); return 'ok'})
  await assert.rejects(cache.read())
  assert.equal(await cache.read(),'ok')
})
