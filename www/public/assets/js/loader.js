(() => {
  const dialog = document.getElementById('px-loader')
  const title = dialog.querySelector('h2')
  const note = dialog.querySelector('p')
  const pending = new Set()
  let delay, reminder, endNavigation

  function reset() {
    clearTimeout(delay)
    clearTimeout(reminder)
    pending.clear()
    if (dialog.open) dialog.close()
  }

  function begin(kind = 'action') {
    const token = Symbol()
    if (!pending.size) {
      delay = setTimeout(() => {
        title.textContent = dialog.dataset[kind]
        note.textContent = dialog.dataset.wait
        dialog.showModal()
        reminder = setTimeout(() => { note.textContent = dialog.dataset.long }, 12000)
      }, 900)
    }
    pending.add(token)
    return () => {
      if (pending.delete(token) && !pending.size) reset()
    }
  }

  dialog.addEventListener('cancel', event => event.preventDefault())
  dialog.addEventListener('keydown', event => event.stopPropagation())
  window.addEventListener('pagehide', reset)
  window.addEventListener('pageshow', event => { if (event.persisted) reset() })
  window.pxBeginWait = begin

  function navigate(url, kind) {
    endNavigation?.()
    endNavigation = undefined
    if (url.origin !== location.origin || url.searchParams.get('format') === 'archive' || /\/(download|export)(\/|$)/i.test(url.pathname)) return
    endNavigation = begin(kind)
    return endNavigation
  }

  if (window.navigation) {
    navigation.addEventListener('navigate', event => {
      if (event.hashChange || event.destination.sameDocument || event.downloadRequest != null) return
      const finish = navigate(new URL(event.destination.url), event.formData ? 'action' : 'page')
      if (finish) event.signal.addEventListener('abort', finish, {once:true})
    })
    navigation.addEventListener('navigateerror', () => endNavigation?.())
    navigation.addEventListener('navigatesuccess', () => endNavigation?.())
    return
  }

  // Older browsers lack navigation events. Wait for validation and confirmation.
  document.addEventListener('submit', event => {
    const form = event.target
    if (form.method === 'dialog' || (form.target && form.target !== '_self')) return
    queueMicrotask(() => {
      if (!event.defaultPrevented) navigate(new URL(form.action), form.method === 'post' ? 'action' : 'page')
    })
  })
  document.addEventListener('click', event => {
    if (event.button || event.ctrlKey || event.shiftKey || event.metaKey || event.altKey) return
    const link = event.target.closest('a[href]')
    if (!link || link.hasAttribute('download') || (link.target && link.target !== '_self')) return
    const url = new URL(link.href, location.href)
    if (url.pathname === location.pathname && url.search === location.search && url.href.includes('#')) return
    queueMicrotask(() => { if (!event.defaultPrevented) navigate(url, 'page') })
  })
})()
