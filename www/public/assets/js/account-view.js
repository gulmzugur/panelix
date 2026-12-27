document.addEventListener('DOMContentLoaded', () => {
  const picker = document.getElementById('account-task')
  if (!picker) return

  const tasks = new Set(picker.dataset.tasks.split(' '))
  function select() {
    const task = location.hash.slice(1)
    if (!tasks.has(task)) return

    for (const link of picker.querySelectorAll('a[data-site]')) {
      link.href = link.dataset[task]
    }
    if (!picker.open) picker.showModal()
    history.replaceState(history.state, '', location.pathname + location.search)
  }

  window.addEventListener('hashchange', select)
  select()
})
