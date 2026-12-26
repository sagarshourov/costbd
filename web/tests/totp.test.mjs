import test from 'node:test'
import assert from 'node:assert/strict'
import { authenticatorUri } from '../src/totp.js'

test('CostBD enrollment identifies the account and uses the Laravel TOTP settings', () => {
  const secret = 'A'.repeat(32)
  const uri = new URL(authenticatorUri('test+shop@example.org', secret))
  assert.equal(uri.protocol, 'otpauth:')
  assert.equal(uri.host, 'totp')
  assert.equal(uri.pathname, '/CostBD:test%2Bshop%40example.org')
  assert.deepEqual(Object.fromEntries(uri.searchParams), {
    secret, issuer:'CostBD', algorithm:'SHA1', digits:'6', period:'30'
  })
})
