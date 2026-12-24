export async function portal(method, body, csrf, signal) {
  const multipart = body instanceof FormData
  const r = await fetch('/panel-api/' + method, {
    method: body ? 'POST' : 'GET',
    credentials: 'same-origin',
    cache: 'no-store',
    signal,
    headers: {
      Accept: 'application/json',
      ...(body ? { ...(multipart ? {} : { 'Content-Type': 'application/json' }), 'X-CSRF-TOKEN': csrf } : {}),
    },
    body: body ? (multipart ? body : JSON.stringify(body)) : undefined,
  })
  const data = await r.json().catch(() => ({}))
  if (!r.ok) {
    const error = new Error(
      {
        419: 'Session expired. Reload the page and sign in again.',
        429: 'Too many attempts. Wait one minute before trying again.',
        401: 'Please sign in again.',
        503: 'The service is temporarily unavailable.',
      }[r.status] ||
        Object.values(data.errors || {})[0]?.[0] ||
        (r.status < 500 ? data.message : null) ||
        'We could not complete that request.',
    )
    error.status = r.status
    throw error
  }
  return data
}
