import React, { useState, useRef, useEffect } from 'react'
import { Store, Upload, Trash2 } from 'lucide-react'
import { useLanguage } from './Language'
import './store-logo.css'

export default function StoreLogo({ logo, admin = false, brand = false }) {
  const title = brand ? 'Brand logo' : 'Store logo'
  const { tr } = useLanguage()
  const input = useRef(null)
  const [preview, setPreview] = useState('')
  const [remove, setRemove] = useState(false)
  const [url, setUrl] = useState('')
  const [error, setError] = useState('')
  const [failed, broken] = useState(false)
  const source = preview || (!remove && (url.startsWith('https://') ? url : logo))
  useEffect(
    () => () => {
      if (preview) URL.revokeObjectURL(preview)
    },
    [preview],
  )
  useEffect(() => broken(false), [source])
  function reset() {
    input.current.value = ''
    setPreview('')
    setUrl('')
    setError('')
    setRemove(false)
  }
  function choose(e) {
    const file = e.target.files[0]
    if (!file) return
    setError('')
    setPreview('')
    if (!['image/png', 'image/webp', 'image/jpeg'].includes(file.type) || !file.size || file.size > 2097152) {
      e.target.value = ''
      setError('Choose a JPG, PNG or WebP up to 2 MB.')
      return
    }
    setRemove(false)
    setUrl('')
    setPreview(URL.createObjectURL(file))
  }
  return (
    <div className="store-brand">
      <strong>{tr(title)}</strong>
      <div className="store-upload">
        <span className="store-preview">
          {source && !failed ? (
            <img
              src={source}
              alt={tr(title)}
              referrerPolicy="no-referrer"
              onError={() => broken(true)}
            />
          ) : (
            <Store />
          )}
        </span>
        <div>
          <input
            hidden
            ref={input}
            type="file"
            name={preview ? 'logo_file' : undefined}
            accept="image/png,image/jpeg,image/webp"
            onChange={choose}
          />
          <div className="store-buttons">
            <button type="button" onClick={() => input.current.click()}>
              <Upload />
              {tr(source ? 'Replace logo' : 'Upload logo')}
            </button>
            {preview || remove || url ? (
              <button type="button" onClick={reset}>
                {tr('Undo')}
              </button>
            ) : (
              logo && (
                <button className="remove-brand" type="button" onClick={() => setRemove(true)}>
                  <Trash2 />
                  {tr('Remove')}
                </button>
              )
            )}
          </div>
          <small>
            {remove
              ? tr('Logo will be removed when you save.')
              : preview
                ? input.current?.files[0]?.name
                : tr('JPG, PNG or WebP · 2 MB max · 4096 × 4096 px max')}
          </small>
        </div>
      </div>
      {remove && <input type="hidden" name="remove_logo" value="1" />}
      {(error || failed) && <small role="alert">{error ? tr(error) : tr('Logo preview unavailable.')}</small>}
      {admin && !preview && !remove && (
        <details>
          <summary>{tr('Use an HTTPS image URL')}</summary>
          <input
            type="url"
            name={url ? 'logo' : undefined}
            aria-label={tr(brand ? 'Brand logo URL' : 'Store logo URL')}
            value={url}
            maxLength={2000}
            pattern="https://.+"
            placeholder={logo?.startsWith('https://') ? logo : 'https://example.com/logo.png'}
            onChange={(e) => setUrl(e.target.value)}
          />
        </details>
      )}
    </div>
  )
}
