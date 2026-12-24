// One public navigation snapshot per web process. Never cache request-specific data.
export function menuCache(load, ttl = 20000, now = Date.now) {
  let entry
  return {
    read() {
      if (entry && now() < entry.until) return entry.promise
      const current = {until: now() + ttl}
      current.promise = Promise.resolve().then(load).catch(error => {
        if (entry === current) entry = undefined
        throw error
      })
      entry = current
      return current.promise
    },
    clear() { entry = undefined },
  }
}
