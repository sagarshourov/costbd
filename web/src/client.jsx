import {LanguageProvider} from './Language'
import React from 'react'
import { hydrateRoot, createRoot } from 'react-dom/client'
import App from './App'
import './styles.css'

const props = JSON.parse(document.getElementById('data').textContent)
const root = document.getElementById('app')
if (props.role) {
  import('./Portal').then(({ default: Portal }) => createRoot(root).render(<LanguageProvider page={props}><Portal role={props.role} /></LanguageProvider>))
} else hydrateRoot(root, <LanguageProvider page={props}><App {...props} /></LanguageProvider>)
