const profileSettings = JSON.parse(document.body.dataset.preferences || '{}')
let writes = Promise.resolve()
function saveSettings(values) {
  if (!document.body.dataset.save) return
  writes = writes.then(async () => {
    const response = await fetch(document.body.dataset.save, {
      method:'POST', headers:{'Content-Type':'application/json'},
      body:JSON.stringify({...values, _csrf_token:document.body.dataset.csrf})
    })
    if (!response.ok || response.redirected || !(await response.json()).saved) throw Error()
    return true
  }).catch(() => {
    window.pxNotice(pxT('Tercihler kaydedilemedi. Oturumunuzu ve bağlantınızı kontrol edin.'))
    return false
  })
  return writes
}

document.addEventListener('alpine:init', () => {
  Alpine.data('databaseTarget', () => ({
    init() { this.$nextTick(() => this.selectTarget()) },
    selectTarget() {
      const option = this.$refs.target.selectedOptions[0]
      if (!option) return
      this.$root.action = option.dataset.url
      this.$refs.csrf.value = option.dataset.token
    }
  }))
  Alpine.data('certificateTabs', () => ({
    current: 'certs',
    init() { this.sync() },
    sync() {
      const pane = location.hash.slice(1)
      this.current = ['le','custom','settings'].includes(pane) ? pane : 'certs'
    },
    get tab() { return this.current },
    set tab(value) {
      this.current = value
      location.hash = value
    }
  }))
  Alpine.data('nginxEditor', () => ({
    status: pxT('Değişiklik yok'),
    applyPreset() {
      const preset = [...this.$refs.presets.children].find(el => el.dataset.template === this.$refs.preset.value)
      if (!preset) return
      this.$refs.editor.value = preset.textContent
      this.status = pxT('Kaydedilmemiş değişiklikler')
    },
    validate() {
      const value = this.$refs.editor.value
      const valid = value.includes(this.$refs.editor.form.dataset.site) && value.split('{').length === value.split('}').length
      this.status = valid ? pxT('Alan adı ve blok yapısı geçerli') : pxT('Alan adı veya blok yapısı geçersiz')
      return valid
    }
  }))

  Alpine.data('dnsRecords', () => ({
    editing: false, endpoint: '', token: '', record: {},
    get supportsProxy() { return ['A','AAAA','CNAME'].includes(this.record.type) },
    init() {
      this.$watch('record.proxied', value => { if (value === '1') this.record.ttl = 1 })
    },
    normalizeType(type) {
      if (!['A','AAAA','CNAME'].includes(type)) this.record.proxied = '0'
    },
    openRecord(button) {
      const dialog = this.$refs.entry
      this.editing = !!button.dataset.editRecord
      const form = dialog.querySelector('form')
      this.endpoint = this.editing ? button.dataset.action : form.dataset.create
      this.token = this.editing ? button.dataset.token : form.dataset.token
      this.record = this.editing ? JSON.parse(button.dataset.editRecord) :
        {type:'A', name:'@', content:'', proxied:'0', ttl:300, priority:10}
      this.$nextTick(() => dialog.showModal())
    },
    async copyRecord(button) {
      try { await navigator.clipboard.writeText(button.dataset.value) }
      catch { pxNotice(pxT('Kayıt değeri kopyalanamadı.')) }
    }
  }))
  Alpine.data('recordList', () => ({
    query: '', filter: 'all', filterOpen: false,
    init() {
      this.$watch('query', () => this.refresh())
      this.$watch('filter', () => this.refresh())
      this.$nextTick(() => this.refresh())
    },
    refresh() {
      const query = this.query.toLocaleLowerCase('tr-TR')
      let visible = 0
      for (const row of this.$el.querySelectorAll('[data-record]')) {
        const state = row.dataset.read === '1' ? 'read' : 'unread'
        const match = (this.filter === 'all' || state === this.filter)
          && row.textContent.toLocaleLowerCase('tr-TR').includes(query)
        row.hidden = !match
        row.classList.toggle('!hidden', !match)
        if (match) visible++
      }
      this.$el.querySelector('[data-record-empty]').hidden = visible > 0
    }
  }))
  Alpine.directive('trap', (el,{expression},{effect,evaluateLater,cleanup})=>{
    const evaluate = evaluateLater(expression)
    let previous, locked = false, overflow
    const controls = () => [...el.querySelectorAll('button,input,select,textarea,a[href],[tabindex]')].filter(x=>x.tabIndex>=0 && !x.disabled && x.getClientRects().length)
    function tab(e) {
      if (!locked || e.key !== 'Tab') return
      const items = controls()
      if (!items.length) return e.preventDefault()
      const next = e.shiftKey ? items.at(-1) : items[0]
      if (!el.contains(e.target) || e.target === (e.shiftKey ? items[0] : items.at(-1))) {
        e.preventDefault()
        next.focus()
      }
    }
    function lock(active) {
      if (!!active === locked) return
      locked = !!active
      if (locked) {
        previous = document.activeElement
        overflow = document.body.style.overflow
        document.body.style.overflow = 'hidden'
        document.addEventListener('keydown',tab)
        Alpine.nextTick(()=>{if (locked) controls()[0]?.focus()})
      } else {
        document.removeEventListener('keydown',tab)
        document.body.style.overflow = overflow
        previous?.focus()
      }
    }
    effect(()=>evaluate(lock))
    cleanup(()=>lock(false))
  })
  const root = document.documentElement
  const nav = document.querySelector('#navigation')
  const search = document.querySelector('#theme-search')
  const defaults = {dark:false, systemTheme:false, compact:false, density:'normal', sidebar:'navy', header:'auto', avatar:'initials', font:'0', scale:'100'}
  const key = 'panelix.preferences.' + (document.body.dataset.identity || 'guest')
  const plain = text => text.trim().toLocaleLowerCase('tr').replaceAll('ı', 'i').normalize('NFD').replace(/\p{M}/gu, '')
  let pending
  async function filter(input) {
    pending?.abort()
    const request = pending = new AbortController()
    const q = input.value.trim()
    const list = search.querySelector('nav')
    const empty = list.querySelector('[data-empty]')
    for (const el of list.querySelectorAll('[data-result]')) el.remove()
    for (const el of list.querySelectorAll('a')) el.hidden = !plain(el.textContent).includes(plain(q))
    empty.textContent = pxT('Eşleşen sayfa bulunamadı.')
    empty.hidden = !!list.querySelector('a:not([hidden])')
    if (!q || !search.dataset.url) return
    try {
      const response = await fetch(search.dataset.url + '?q=' + encodeURIComponent(q), {signal: request.signal})
      if (!response.ok || response.redirected) throw Error()
      const rows = await response.json()
      if (request !== pending) return
      for (const row of rows) {
        const link = list.querySelector('a').cloneNode(true)
        link.href = row.url
        link.hidden = false
        link.dataset.result = ''
        link.querySelector('span').textContent = row.label
        empty.before(link)
        empty.hidden = true
      }
    } catch {
      if (request === pending) {
        empty.hidden = false
        empty.textContent = pxT('Arama sonuçları alınamadı.')
      }
    }
  }
  function openSearch() {
    if (!search || document.querySelector('dialog[open]')) return
    const input = search.querySelector('input')
    input.value = ''
    filter(input)
    search.showModal()
    input.focus()
  }
  Alpine.data('notice', () => ({
    visible:true, dismiss(){ this.visible = false },
    init(){ if (!this.$el.querySelector('[role=alert]')) setTimeout(()=>this.dismiss(),5000) }
  }))
  Alpine.data('dropdown', () => ({open:false, toggle(){ this.open = !this.open }, close(){ this.open = false }}))
  Alpine.data('profile', () => ({
    expanded:false, toggle(){ this.expanded = !this.expanded }, close(){ this.expanded = false },
    dismiss(){ if (this.expanded) {this.close(); this.$refs.avatar.focus()} }
  }))
  Alpine.data('workspace', () => ({
    preferences:{...defaults}, mobileMenu:false, profileStatus:pxT('Tercihler hesabınıza kaydedilir.'),
    resetPreferences(){ this.preferences = {...defaults} },
    setTheme(mode){
      this.preferences.systemTheme = mode === 'system'
      this.preferences.dark = this.preferences.systemTheme ? matchMedia('(prefers-color-scheme: dark)').matches : mode === 'dark'
    },
    init(){
      try { Object.assign(this.preferences, JSON.parse(localStorage.getItem(key))) } catch {}
      for (const key of Object.keys(defaults)) {
        if (key in profileSettings) this.preferences[key] = profileSettings[key]
      }
      const scheme = matchMedia('(prefers-color-scheme: dark)')
      if (this.preferences.systemTheme) this.preferences.dark = scheme.matches
      scheme.addEventListener('change', event => {
        if (this.preferences.systemTheme) this.preferences.dark = event.matches
      })
      this.$watch('preferences', async p => {
        this.profileStatus = 'Kaydediliyor…'
        this.profileStatus = await saveSettings({...p}) ? pxT('Tercihler kaydedildi.') : pxT('Tercihler kaydedilemedi.')
      })
      Alpine.effect(() => {
        const p = this.preferences
        root.classList.toggle('dark',p.dark)
        nav?.classList.toggle('compact',p.compact)
        root.dataset.density = p.density
        root.dataset.sidebar = p.sidebar
        root.dataset.bar = p.header
        root.style.fontSize = (16 + Number(p.font)) + 'px'
        const main = document.querySelector('main')
        if (main) main.style.zoom = Number(p.scale)/100
        try { localStorage.setItem(key,JSON.stringify(p)) } catch {}
      })
      Alpine.effect(() => {
        document.body.classList.toggle('menu-open', this.mobileMenu)
        document.querySelector('header [aria-controls=navigation]')?.setAttribute('aria-expanded',this.mobileMenu)
        if (this.mobileMenu) nav?.querySelector('a')?.focus()
      })
      const remember = document.querySelector('#remember')
      if (remember) {
        const email = document.querySelector('#email')
        try {
          remember.checked = !!localStorage.getItem('rememberEmail')
          email.value ||= localStorage.getItem('rememberEmail') || ''
          remember.form.addEventListener('submit', () => remember.checked ? localStorage.setItem('rememberEmail', email.value) : localStorage.removeItem('rememberEmail'))
        } catch {}
      }
      if (new URLSearchParams(location.search).has('new')) document.querySelector('#new-account')?.showModal()
    },
    events:{
      '@open-drawer.window'(){ document.querySelector('#new-account')?.showModal() },
      '@click'(e){
        const el = e.target.closest('a,button')
        if (!el) return
        if (el.matches('[data-theme-toggle]')) this.setTheme(this.preferences.dark ? 'light' : 'dark')
        else if (el.matches('[data-next]')) location.assign(el.dataset.next)
        else if (el.matches('header [aria-controls=navigation],a[href="#navigation"]')) {e.preventDefault(); this.mobileMenu = true}
        else if (el.matches('.nav-mask')) this.mobileMenu = false
        else if (el.matches('#navigation > button:last-child')) {
          if (innerWidth <= 1024) this.mobileMenu = false
          else this.preferences.compact = !this.preferences.compact
        } else if (el.matches('[data-search-open],header [aria-label="Ara"],header [aria-label="Search"]')) {this.mobileMenu=false;openSearch()}
        else if (el.matches('[data-dialog]')) {this.mobileMenu=false;document.getElementById(el.dataset.dialog)?.showModal()}
        else if (el.matches('dialog [aria-label="Kapat"],dialog [aria-label="Close"],[data-close]')) el.closest('dialog').close()
        else if (el.matches('#backup,#return')) {
          for (const child of document.querySelector('#access').children) child.hidden = (child.id === 'recovery-form') !== (el.id === 'backup')
          document.querySelector('#access :not([hidden]) input')?.focus()
        } else if (el.matches('#access button[type=button]')) {
          const field = el.parentElement.querySelector('input')
          if (field) field.type = field.type === 'password' ? 'text' : 'password'
        }
      },
      '@input'(e){
        if (e.target.matches('#theme-search input')) filter(e.target)
        if (e.target.matches('.otp-input') && e.target.value) e.target.nextElementSibling?.focus()
      },
      '@paste'(e){
        if (!e.target.matches('.otp-input')) return
        const code = e.clipboardData.getData('text').trim()
        if (/^\d{6}$/.test(code)) {
          e.preventDefault()
          document.querySelectorAll('.otp-input').forEach((el,i)=>el.value=code[i])
        }
      },
      '@keydown.window'(e){
        if (e.key === 'Escape') this.mobileMenu=false
        if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase()==='k' && search) {e.preventDefault();openSearch()}
        if (e.target.matches('.otp-input') && !e.target.value && e.key==='Backspace') e.target.previousElementSibling?.focus()
        if (!search?.open) return
        if (e.key === 'Escape' && !e.isComposing) {
          e.preventDefault()
          pending?.abort()
          search.close()
          return
        }
        const links = [...search.querySelectorAll('nav a:not([hidden])')]
        const i = links.indexOf(e.target)
        if (e.key === 'Enter' && e.target.matches('input')) {e.preventDefault();links[0]?.click()}
        if (['ArrowUp','ArrowDown'].includes(e.key)) {
          e.preventDefault()
          const next = e.key === 'ArrowDown' ? i+1 : i<0 ? links.length-1 : i-1
          ;(links[next] || search.querySelector('input')).focus()
        }
      }
    }
  }))
})
function panelFeedback(message, question = false) {
  const dialog = document.getElementById('panel-feedback')
  if (!dialog || dialog.open) return Promise.resolve(false)
  const title = dialog.querySelector('h2')
  const accept = dialog.querySelector('[value=accept]')
  title.textContent = question ? title.dataset.question : title.dataset.notice
  dialog.querySelector('p').textContent = message
  dialog.querySelector('[value=cancel]').hidden = !question
  accept.textContent = question ? accept.dataset.accept : accept.dataset.ok
  return new Promise(resolve => {
    dialog.returnValue = ''
    dialog.addEventListener('close', () => resolve(dialog.returnValue === 'accept'), {once:true})
    dialog.showModal()
  })
}

window.pxNotice = message => panelFeedback(message)
const approved = new WeakSet()
document.addEventListener('submit', e => {
  const form = e.target
  if (e.defaultPrevented || form.method !== 'post') return
  const message = e.submitter?.dataset.confirm || form.dataset.confirm
  if (form.dataset.busy) return e.preventDefault()
  if (message && !approved.has(form)) {
    e.preventDefault()
    const submitter = e.submitter
    panelFeedback(message, true).then(ok => {
      if (!ok || !form.isConnected || (submitter && submitter.form !== form)) return
      approved.add(form)
      try { form.requestSubmit(submitter || undefined) }
      finally { approved.delete(form) }
    })
    return
  }
  form.dataset.busy = '1'
  e.submitter?.setAttribute('aria-busy', 'true')
  queueMicrotask(() => {
    if (e.defaultPrevented) {
      delete form.dataset.busy
      e.submitter?.removeAttribute('aria-busy')
    } else if (form.dataset.progress) {
      const state = form.closest('[data-status]')?.querySelector('[data-service-state]')
      for (const element of [state, e.submitter]) {
        if (!element) continue
        element.dataset.previousText = element.textContent
        element.textContent = form.dataset.progress
        element.setAttribute('role', 'status')
      }
    }
  })
})
window.addEventListener('pageshow', () => {
  document.querySelectorAll('[data-previous-text]').forEach(element => {
    element.textContent = element.dataset.previousText
    delete element.dataset.previousText
    element.removeAttribute('role')
  })
  document.querySelectorAll('form[data-busy]').forEach(form => delete form.dataset.busy)
  document.querySelectorAll('button[aria-busy=true]').forEach(button => button.removeAttribute('aria-busy'))
  const active = document.querySelector('#navigation [aria-current=page]')
  if (active) active.scrollIntoView({block:'nearest'})
})
window.pxDelete = target => panelFeedback(target + pxT(' silinsin mi?'), true)
const labels = JSON.parse(document.documentElement.dataset.labels || '{}')
window.pxT = text => Object.hasOwn(labels, text) ? labels[text] : text
window.pxConfirm = options => panelFeedback([options.title, options.text].filter(Boolean).join('\n'), true)
window.pxCopy = text => navigator.clipboard.writeText(text)
document.addEventListener('DOMContentLoaded', () => {
  for (const bar of document.querySelectorAll('[data-percent]')) {
    const value = Number(bar.dataset.percent)
    if (Number.isFinite(value)) bar.style.width = Math.min(100, Math.max(0, value)) + '%'
  }
  for (const desk of document.querySelectorAll('[data-desk]')) {
    const key = 'panelix.pinned.' + document.body.dataset.identity + desk.dataset.desk
    const dialog = desk.querySelector('dialog')
    const tiles = Array.from(desk.querySelectorAll('.tool-tile'))
    const form = dialog.querySelector('form')
    let pins = []
    try {
      const saved = JSON.parse(localStorage.getItem(key))
      if (Array.isArray(saved)) pins = saved
    } catch {}
    pins = profileSettings.pins?.[desk.dataset.desk] || pins
    function arrange() {
      const ordered = [...tiles.filter(t => pins.includes(t.dataset.key)), ...tiles.filter(t => !pins.includes(t.dataset.key))]
      ordered.forEach((tile, i) => {
        tile.hidden = i >= 8
        tile.dataset.tone = i % 4
        tile.parentNode.append(tile)
      })
    }
    arrange()
    desk.querySelector('header button').onclick = () => {
      for (const input of form.querySelectorAll('input')) input.checked = pins.includes(input.value)
      form.querySelector('[role=alert]').hidden = true
      dialog.showModal()
    }
    form.querySelector('[type=button]').onclick = () => dialog.close()
    form.onsubmit = event => {
      const checked = new FormData(form).getAll('pins')
      if (checked.length > 8) {
        event.preventDefault()
        form.querySelector('[role=alert]').hidden = false
        return
      }
      pins = checked
      saveSettings({pins, scope:desk.dataset.desk})
      try { localStorage.setItem(key, JSON.stringify(pins)) } catch {}
      arrange()
    }
  }
})

document.addEventListener('alpine:init', () => {
  Alpine.data('siteSetup', () => ({
    step: 0, host: '', ownerName: '', error: '', kind: 'php', token: '',
    folder: '', upstream: '', mail: false, backup: false, runtime: '', target: '',
    weekly: false,
    init() { this.defaults(this.$el.querySelector('select[name=owner] option:checked')) },
    defaults(owner) {
      if (!owner) return
      const preferred = this.$root.dataset.initialType || new URLSearchParams(location.search).get('type')
      this.kind = ['php','nodejs','python','go','static','reverse-proxy'].includes(preferred) ? preferred : (owner.dataset.kind || 'php')
      this.folder = ''
      this.weekly = owner.dataset.backup === 'weekly'
      this.backup = this.$root.dataset.admin === '1' && owner.dataset.backup !== 'off'
    },
    advance(event) {
      if (this.step === 2) return
      event.preventDefault()
      this.error = ''
      const form = event.currentTarget
      const owner = form.elements.owner.selectedOptions[0]
      this.host = this.host.toLowerCase()
      if (!/^(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,63}$/.test(this.host)) {
        this.error = pxT('Geçerli bir alan adı girin.')
        return
      }
      if (owner.dataset.disabled === '1') {
        this.error = pxT('Hesap askıda veya domain kotası dolu.')
        return
      }
      if (this.step === 1) {
        if (this.kind === 'reverse-proxy' && !/^https?:\/\//.test(this.upstream)) {
          this.error = pxT('HTTP veya HTTPS adresi girin.')
          return
        }
        const version = form.querySelector('select[name$=Version]:enabled')
        this.ownerName = owner.textContent
        this.token = owner.dataset.token
        this.runtime = this.$refs.kind.selectedOptions[0].textContent + (version ? ' ' + version.value : '')
        const port = form.querySelector('input[name=port]:enabled')
        this.target = this.kind === 'reverse-proxy' ? this.upstream : 'htdocs/' + this.folder + (port ? ' · Port ' + port.value : '')
        form.action = owner.dataset.url + '/' + (this.kind === 'reverse-proxy' ? 'proxy' : this.kind)
      }
      this.step++
      this.$nextTick(() => form.querySelectorAll('fieldset')[this.step].querySelector('select,input')?.focus())
    }
  }))
})

document.addEventListener('alpine:init', () => {
  Alpine.data('siteList', () => ({
    q:'', typ:'', status:'', count:0,
    init() {
      for (const key of ['q','typ','status']) this.$watch(key, () => this.filter())
      this.$nextTick(() => this.filter())
    },
    fold(button) {
      const open = button.getAttribute('aria-expanded') === 'true'
      button.setAttribute('aria-expanded', String(!open))
      button.textContent = open ? '▸' : '▾'
      this.filter()
    },
    filter() {
      const collapsed = new Set()
      let count = 0
      for (const row of this.$refs.table.tBodies[0].rows) {
        const {id, parent, key, type, status} = row.dataset
        if (collapsed.has(parent) || row.querySelector('[aria-expanded=false]')) collapsed.add(id)
        const match = (!this.typ || type === this.typ) && (!this.status || status === this.status) && key.includes(this.q.toLowerCase())
        const visible = match && !collapsed.has(parent)
        row.style.display = visible ? '' : 'none'
        if (visible) count++
      }
      this.count = count
    }
  }))
})

document.addEventListener('click', async event => {
  const row = event.target.closest('button[data-raw]')
  const copy = event.target.closest('[data-copy-log]')
  if (!row && !copy) return
  const dialog = document.getElementById('log-detail')
  if (!dialog) return
  const content = dialog.querySelector('[data-content]')
  const status = dialog.querySelector('[role=status]')
  if (row) {
    status.textContent = ''
    dialog.querySelector('[data-summary]').textContent = Array.from(
      row.querySelectorAll('span:not(.log-message)'), item => item.textContent
    ).join(' · ')
    content.textContent = row.dataset.raw
    dialog.showModal()
    dialog.querySelector('.sheet-content').scrollTop = 0
    return
  }
  try {
    await navigator.clipboard.writeText(content.textContent)
    status.textContent = pxT('Kopyalandı')
  } catch {
    content.focus()
    window.getSelection().selectAllChildren(content)
    status.textContent = pxT('Metin seçildi. Elle kopyalayın.')
  }
})

document.addEventListener('alpine:init', () => {
  Alpine.data('systemLogs', () => ({
    live: sessionStorage.getItem('panelix.live') !== '0', timer: null,
    init() {
      this.$watch('live', value => sessionStorage.setItem('panelix.live', value ? '1' : '0'))
      this.timer = setInterval(() => {
        if (this.live && !document.hidden && !this.$refs.detail.open && !document.activeElement.closest('form, [data-raw], .system-log') && !window.getSelection()?.toString()) {
          location.reload()
        }
      }, 10000)
    },
    destroy() { clearInterval(this.timer) },
  }))
  Alpine.data('domainLogs', () => ({
    live:true, count:0, timer:null, pending:null,
    init() {
      this.count = Number(this.$el.dataset.count)
      this.timer = setInterval(()=>this.refresh(),10000)
    },
    destroy() { clearInterval(this.timer); this.pending?.abort() },
    async copy() {
      try {
        const url = new URL(location.href)
        url.searchParams.set('export','1')
        const response = await fetch(url)
        if (!response.ok || !response.headers.get('Content-Disposition')) throw Error()
        await navigator.clipboard.writeText(await response.text())
      } catch { pxNotice(pxT('Kayıtlar kopyalanamadı.')) }
    },
    async refresh() {
      if (!this.live || this.pending || document.hidden || this.$refs.detail.open) return
      this.pending = new AbortController()
      try {
        const response = await fetch(location.href,{signal:this.pending.signal})
        if (!response.ok || response.redirected) throw Error()
        const doc = new DOMParser().parseFromString(await response.text(),'text/html')
        const rows = doc.querySelector('[data-log-rows]')
        if (!rows) throw Error()
        if (!this.live || document.hidden || this.$refs.detail.open || this.$refs.list.contains(document.activeElement)) return
        this.$refs.list.querySelector('[data-log-rows]').replaceWith(rows)
        this.count = rows.childElementCount
        this.$root.querySelector('footer').replaceWith(doc.querySelector('[x-data="domainLogs"] footer'))
      } catch { this.live = false }
      finally { this.pending = null }
    }
  }))
})
document.addEventListener('change', event => {
  const el = event.target
  if (el.matches('[data-submit-change]')) el.form.requestSubmit()
  if (el.matches('[data-plan-scope]')) document.getElementById('px-plan-domain-wrap').hidden = el.value !== 'domain'
})
document.addEventListener('click', event => {
  const el = event.target.closest('[data-copy],[data-fullscreen]')
  if (!el) return
  if (el.hasAttribute('data-copy')) navigator.clipboard.writeText(el.dataset.copy).catch(()=>pxNotice(pxT('Kopyalanamadı.')))
  if (el.hasAttribute('data-fullscreen')) document.documentElement.requestFullscreen?.()
})

document.addEventListener('click', async event => {
  const button = event.target.closest('[data-copy-token]')
  if (!button || button.disabled) return
  const status = button.nextElementSibling
  button.disabled = true
  status.textContent = '…'
  try {
    if (!navigator.clipboard) throw new Error()
    const response = await fetch(button.dataset.copyToken, {
      method: 'POST',
      mode: 'same-origin',
      cache: 'no-store',
      headers: { Accept: 'application/json' },
      body: new URLSearchParams({ _csrf_token: button.dataset.csrf })
    })
    if (!response.ok) throw new Error()
    const { token } = await response.json()
    if (!token) throw new Error()
    await navigator.clipboard.writeText(token)
    status.textContent = button.dataset.success
  } catch {
    status.textContent = button.dataset.error
  } finally {
    button.disabled = false
  }
})

document.addEventListener('click', event => {
  const button = event.target.closest('[data-download-codes]')
  if (!button) return
  const codes = Array.from(document.querySelectorAll('#recovery-codes code'), code => code.textContent)
  const url = URL.createObjectURL(new Blob([codes.join('\r\n') + '\r\n'], {type: 'text/plain;charset=utf-8'}))
  const link = document.createElement('a')
  link.download = 'panelix-mfa.txt'
  link.href = url
  link.click()
  setTimeout(() => URL.revokeObjectURL(url), 1000)
})

// Popover üst katmanda açılır. Kaydırılabilir tablo ve kartlar menüyü kesmez.
document.addEventListener('toggle', event => {
  const menu = event.target
  if (!menu.matches?.('[data-action-menu]') || event.newState !== 'open') return
  const trigger = document.querySelector('[popovertarget="' + CSS.escape(menu.id) + '"]')
  if (!trigger) return
  const place = () => {
    const anchor = trigger.getBoundingClientRect()
    const gap = 6
    const below = innerHeight - anchor.bottom - gap - 8
    const top = below >= menu.offsetHeight || below >= anchor.top
      ? anchor.bottom + gap : anchor.top - gap - menu.offsetHeight
    menu.style.top = Math.max(8, Math.min(top, innerHeight - menu.offsetHeight - 8)) + 'px'
    menu.style.left = Math.max(8, Math.min(anchor.right - menu.offsetWidth, innerWidth - menu.offsetWidth - 8)) + 'px'
    menu.style.visibility = 'visible'
  }
  const controller = new AbortController()
  const options = {capture:true, signal:controller.signal}
  window.addEventListener('resize', place, options)
  document.addEventListener('scroll', place, options)
  menu.addEventListener('beforetoggle', () => {
    controller.abort()
    menu.style.visibility = ''
  }, {once:true})
  place()
}, true)
document.addEventListener('click', event => {
  event.target.closest('[data-action-menu]:popover-open')?.hidePopover()
}, true)

// Only locally managed credentials can be generated.
document.querySelectorAll('input[autocomplete="new-password"]:is([name=password],[name=databaseUserPassword])').forEach(field => {
  const group = document.createElement('span')
  group.className = 'px-password'
  const button = document.createElement('button')
  button.type = 'button'
  button.dataset.generatePassword = ''
  button.className = 'btn btn-secondary'
  button.textContent = pxT('Şifre üret')
  const anchor = field.id === 'password' && field.form.elements.repeat ? field.parentElement : field
  anchor.before(group)
  group.append(anchor, button)
  button.addEventListener('click', () => {
    const alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz0123456789-_'
    const value = 'Aa7!' + Array.from(crypto.getRandomValues(new Uint8Array(20)), n => alphabet[n & 63]).join('')
    for (const input of [field, field.form.elements.confirm, field.form.elements.repeat]) {
      if (!(input instanceof HTMLInputElement)) continue
      input.value = value
      input.dispatchEvent(new Event('input', { bubbles:true }))
      input.dispatchEvent(new Event('change', { bubbles:true }))
    }
    field.type = 'text'
    field.focus()
    field.select()
    field.addEventListener('blur', () => { field.type = 'password' }, {once:true})
  })
})
function syncAccountLimit(box) {
  const input = box.form.elements[box.dataset.unlimited]
  input.disabled = box.checked
  input.hidden = box.checked
  if (box.checked) input.setAttribute('aria-label', 'Sınırsız')
  else input.removeAttribute('aria-label')
}
document.addEventListener('change', e => {
  if (e.target.matches('[data-unlimited]')) syncAccountLimit(e.target)
})
document.querySelectorAll('[data-unlimited]').forEach(box => {
  box.checked = !box.form.elements[box.dataset.unlimited].value
  syncAccountLimit(box)
})
