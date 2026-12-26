import test from 'node:test'
import assert from 'node:assert/strict'
import {categoryTree,validParents} from '../src/category-tree.js'

const rows=[
  {id:3,parent_id:2,name:'Blender'},
  {id:1,parent_id:null,name:'Home'},
  {id:2,parent_id:1,name:'Kitchen'},
  {id:4,parent_id:null,name:'Appliances'}
]
test('categories retain sibling order, paths and nested links regardless of parent position',()=>{
  const {roots,flat}=categoryTree(rows)
  assert.deepEqual(roots.map(n=>n.id),[1,4])
  assert.equal(roots[0].children[0].children[0].id,3)
  assert.equal(flat[2].path,'Home › Kitchen › Blender')
  assert.equal(rows[0].path,undefined)
})
test('parent options prevent cycles and moves beyond three levels',()=>{
  const ids=id=>validParents(rows,id).map(n=>n.id)
  assert.deepEqual(ids(),[1,2,4])
  assert.deepEqual(ids(1),[])
  assert.deepEqual(ids(2),[1,4])
  assert.deepEqual(ids(3),[1,2,4])
})
