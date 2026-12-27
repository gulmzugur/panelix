// Preserve the theme's script order if either pinned CDN request fails.
(() => {
  const base = new URL('../libraries/', document.currentScript.src)
  function local(name, done) {
    const script = document.createElement('script')
    script.src = new URL(name, base).href
    if (done) script.addEventListener('load', done, {once: true})
    document.head.appendChild(script)
  }

  function failed(event) {
    const tag = event.target
    if (!(tag instanceof HTMLScriptElement)) return
    if (tag.src === 'https://cdn.tailwindcss.com/3.4.17' && !window.tailwind) {
      // The unmodified theme config may execute before the fallback script arrives.
      const pending = {}
      window.tailwind = pending
      local('tailwind.js', () => {
        if (pending.config) window.tailwind.config = pending.config
      })
    }
    if (tag.src === 'https://cdn.jsdelivr.net/npm/alpinejs@3.14.9/dist/cdn.min.js') {
      const start = () => { if (!window.Alpine) local('alpinejs.js') }
      if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', start, {once: true})
      } else {
        start()
      }
    }
  }

  document.addEventListener('error', failed, true)
  window.addEventListener('load', () => document.removeEventListener('error', failed, true), {once: true})
})()
