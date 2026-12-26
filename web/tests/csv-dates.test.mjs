import {csvDate,prepareDates} from '../src/csv-dates.js'
import test from 'node:test'
import assert from 'node:assert/strict'
test('catalog timestamps normalize to UTC seconds',()=>{
 for(const input of ['2026-12-27 08:05:00','2026/12/27 8:05','27/12/2026 08:05 AM','12/27/2026 8:05','2026-12-27T14:05:00.999+06:00','২৭/১২/২০২৬ ৮:০৫','2026-12-27T08:05Z'])assert.equal(csvDate(input),'2026-12-27 08:05:00',input)
 assert.equal(csvDate('2026-12-27'),'2026-12-27 00:00:00')
 assert.equal(csvDate('2026-12-27T00:05+0600'),'2026-12-26 18:05:00')
 assert.equal(csvDate('45292.5'),'2024-01-01 12:00:00')
 assert.equal(csvDate('1704067200000'),'2024-01-01 00:00:00')
 assert.equal(csvDate('1704067200'),'2024-01-01 00:00:00')
})
test('ambiguous and invalid dates require a choice',()=>{
 for(const value of ['','02/03/2026','2026-02-29','2026-12-31 24:30','2026-11-31','bad','2026-01-01 12:30+15:00']) assert.equal(csvDate(value),null)
 assert.equal(csvDate('02/03/2026','dmy'),'2026-03-02 00:00:00')
 assert.equal(csvDate('02/03/2026','mdy'),'2026-02-03 00:00:00')
})
test('805 rows retain the same values between preview and import and preserve original data',()=>{
 const input=Array.from({length:805},()=>({updated_at:'2026-12-26 13:05'}))
 input[226]={}
 assert.deepEqual(prepareDates(input,'auto','').missing,[228])
 const data=prepareDates(input,'auto','2026-12-25T18:22')
 assert.equal(data.replaced,1)
 assert.equal(data.converted,804)
 assert.equal(data.records[226].updated_at,'2026-12-25 18:22:00')
 assert.equal(data.records[0].updated_at,'2026-12-26 13:05:00')
 assert.deepEqual(data,prepareDates(input,'auto','2026-12-25T18:22'))
 assert.deepEqual(input[226],{})
})
