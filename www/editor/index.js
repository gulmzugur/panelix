import {basicSetup} from 'codemirror'
import {EditorView} from '@codemirror/view'
import {EditorState} from '@codemirror/state'
import {StreamLanguage} from '@codemirror/language'
import {oneDark} from '@codemirror/theme-one-dark'
import {php} from '@codemirror/lang-php'
import {javascript} from '@codemirror/lang-javascript'
import {html} from '@codemirror/lang-html'
import {css} from '@codemirror/lang-css'
import {json} from '@codemirror/lang-json'
import {python} from '@codemirror/lang-python'
import {xml} from '@codemirror/lang-xml'
import {yaml} from '@codemirror/lang-yaml'
import {markdown} from '@codemirror/lang-markdown'
import {sql} from '@codemirror/lang-sql'
import {shell} from '@codemirror/legacy-modes/mode/shell'
import {nginx} from '@codemirror/legacy-modes/mode/nginx'
import {go} from '@codemirror/legacy-modes/mode/go'

const modes = new Map()
function register(keys, label, language) {
  for (const key of keys.split(' ')) modes.set(key, {label, language})
}
register('php phtml', 'PHP', php)
register('js mjs cjs jsx ts tsx', 'JavaScript', ext => javascript({
  typescript: ext.startsWith('t'), jsx: ext.endsWith('x')
}))
register('html htm twig', 'HTML', html)
register('css', 'CSS', css)
register('json', 'JSON', json)
register('py', 'Python', python)
register('xml svg', 'XML', xml)
register('yaml yml', 'YAML', yaml)
register('md markdown', 'Markdown', markdown)
register('sql', 'SQL', sql)
register('sh bash env', 'Shell', () => StreamLanguage.define(shell))
register('nginx', 'Nginx', () => StreamLanguage.define(nginx))
register('go', 'Go', () => StreamLanguage.define(go))

window.panelixEditor = (parent, file, label) => {
  const name = file.path.split('/').pop().toLowerCase()
  const ext = name === 'nginx.conf' ? 'nginx' : name.split('.').pop()
  const mode = modes.get(ext)
  if (!mode) return
  file.language = ['ts', 'tsx'].includes(ext) ? 'TypeScript' : mode.label
  const view = new EditorView({
    parent, doc: file.content,
    extensions: [
      basicSetup, oneDark, ext.match(/^(js|mjs|cjs|jsx|ts|tsx)$/) ? mode.language(ext) : mode.language(),
      EditorState.lineSeparator.of(file.content.includes('\r\n') ? '\r\n' : '\n'),
      EditorView.contentAttributes.of({'aria-label': label}),
      EditorView.theme({'&': {height: '60vh'}, '.cm-scroller': {overflow: 'auto'}}),
      EditorView.updateListener.of(update => {
        if (update.docChanged) file.content = update.state.sliceDoc()
      })
    ]
  })
  view.focus()
  return view
}
