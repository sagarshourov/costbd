import { useLanguage } from './Language'
import React, { useEffect, useState } from 'react'
import { QRCodeSVG } from 'qrcode.react'
import { authenticatorUri } from './totp'
import './security.css'
import { portal } from './portal-api'

function PairAuthenticator({ email, secret }) {
  const { tr } = useLanguage()
  return (
    <div className="totp-pair">
      <QRCodeSVG className="totp-qr" value={authenticatorUri(email, secret)}
        size={244} level="M" marginSize={4} bgColor="#ffffff" fgColor="#000000"
        title={tr('CostBD authenticator setup QR code')} />
      <div className="totp-guide">
        <h3>{tr('Scan with your phone')}</h3>
        <ol>
          <li>{tr('Open your authenticator app.')}</li>
          <li>{tr('Tap +, choose Scan a QR code and scan this image.')}</li>
          <li>{tr('Enter the six-digit CostBD code below.')}</li>
        </ol>
        <details>
          <summary>{tr('Can’t scan? Use the setup key')}</summary>
          <p>{tr('In your app, add CostBD using this private setup key. Select time-based codes.')}</p>
          <code dir="ltr">{secret}</code>
        </details>
      </div>
    </div>
  )
}

export default function Security({ session, setSession, onComplete }) {
  const { tr } = useLanguage()

  const [key, setKey] = useState('')
  const [backup, setBackup] = useState('')
  const [busy, setBusy] = useState(false)
  const [message, setMessage] = useState('')
  useEffect(() => {
    if (!key) return
    const timer = window.setTimeout(() => {
      setKey('')
      setMessage('Setup expired. Start again for a new QR code.')
    }, 10 * 60 * 1000)
    return () => window.clearTimeout(timer)
  }, [key])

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
        setMessage('Setup expires in 10 minutes.')
      } else {
        const { recovery, ...updated } = result
        setSession?.(updated)
        setBackup(recovery || '')
        setKey('')
        form.reset()
        setMessage('Security settings updated. Other sessions will need to sign in again.')
      }
    } catch (e) {
      if (e.message === 'Restart setup.') setKey('')
      setMessage(e.message)
    } finally {
      setBusy(false)
    }
  }
  if(session.google_only) return <section className="block module">Set your first password in Profile to enable two-factor authentication.</section>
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
          {key && <PairAuthenticator email={session.user.email} secret={key} />}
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
                className={key ? 'totp-code' : undefined}
                inputMode={key ? 'numeric' : 'text'}
                pattern={key ? '[0-9]{6}' : undefined}
                maxLength={key ? 6 : 32}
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
              disabled={busy}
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
