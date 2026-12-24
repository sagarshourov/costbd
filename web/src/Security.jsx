import { useLanguage } from './Language'
import React, { useState } from 'react'
import { portal } from './portal-api'

export default function Security({ session, setSession, onComplete }) {
  const { tr } = useLanguage()

  const [key, setKey] = useState('')
  const [backup, setBackup] = useState('')
  const [busy, setBusy] = useState(false)
  const [message, setMessage] = useState('')
  async function submit(event) {
    event.preventDefault()
    const form = event.currentTarget
    const action = event.nativeEvent.submitter?.value || (key ? 'enable' : 'start')
    if (action === 'disable' && !window.confirm(tr('Turn off two-factor authentication for this account?'))) return
    setBusy(true)
    try {
      const result = await portal('security', { ...Object.fromEntries(new FormData(form)), action }, session.csrf)
      if (result.key) {
        setKey(result.key)
        setMessage(tr('Setup expires in 10 minutes.'))
      } else {
        const { recovery, ...updated } = result
        setSession?.(updated)
        setBackup(recovery || '')
        setKey('')
        form.reset()
        setMessage(tr('Security settings updated. Other sessions will need to sign in again.'))
      }
    } catch (e) {
      setMessage(e.message)
    } finally {
      setBusy(false)
    }
  }
  return (
    <section className="block module">
      <h2>{tr('Two-factor authentication')}</h2>
      <p>
        {session.mfa ? tr('Enabled') : tr('Off')} · {session.user.email}
      </p>
      <p role="status">{tr(message)}</p>
      {backup ? (
        <div>
          <h3>{tr('Save this one-time recovery code')}</h3>
          <p>
            {tr(
              'Store it privately. You will need it if you lose your phone. It disappears when you leave this page.',
            )}
          </p>
          <code style={{ overflowWrap: 'anywhere' }}>{backup}</code>
          <p>
            <button
              className="primary"
              onClick={() => {
                setBackup('')
                onComplete?.()
              }}
            >
              {tr('I saved my code')}
            </button>
          </p>
        </div>
      ) : (
        <form className="commerce-form" onSubmit={submit}>
          {!session.mfa && !key && <p>{tr('Use a time-based authenticator app to add a second sign-in step.')}</p>}
          {key && (
            <div>
              <p>{tr('In your app, add CostBD using this private setup key. Select time-based codes.')}</p>
              <code style={{ overflowWrap: 'anywhere' }}>{key}</code>
            </div>
          )}
          {session.mfa && !session.has_recovery && (
            <p>
              {tr(
                'Your recovery code has been used. Replace it with an authenticator code, or turn off verification within 10 minutes of recovery sign-in and set up your new phone.',
              )}
            </p>
          )}
          <label>
            {tr('Current password')}
            <input name="current_password" required type="password" autoComplete="current-password" />
          </label>
          {(key || session.mfa) && (
            <label>
              {key ? tr('Six-digit authenticator code') : tr('Fresh authenticator or recovery code')}
              <input
                name="code"
                autoComplete="one-time-code"
                maxLength={32}
                required={!!key || session.has_recovery}
              />
            </label>
          )}
          {!session.mfa ? (
            <button className="primary" disabled={busy} value={key ? 'enable' : 'start'}>
              {key ? tr('Verify and enable') : tr('Start setup')}
            </button>
          ) : (
            <>
              <button disabled={busy} className="primary" value="replace">
                {tr('Replace recovery code')}
              </button>
              <button disabled={busy} className="light" value="disable">
                {tr('Turn off verification')}
              </button>
            </>
          )}
          {key && (
            <button
              type="button"
              onClick={() => {
                setKey('')
                setMessage('')
              }}
            >
              {tr('Cancel setup')}
            </button>
          )}
        </form>
      )}
    </section>
  )
}
