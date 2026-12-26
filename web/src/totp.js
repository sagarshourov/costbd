// Keep these parameters in sync with App\Services\Authenticator.
export function authenticatorUri(email, secret) {
  const issuer = 'CostBD'
  const label = encodeURIComponent(email)
  const params = new URLSearchParams({ secret, issuer, algorithm: 'SHA1', digits: '6', period: '30' })
  return `otpauth://totp/${issuer}:${label}?${params}`
}
