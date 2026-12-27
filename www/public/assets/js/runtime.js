(() => {
  const form = document.getElementById('pd-form')
  const save = document.querySelector('[data-runtime-save]')
  if (!form || !save) return
  const state = () => new URLSearchParams(new FormData(form)).toString()
  const initial = state()
  const update = () => { save.disabled = state() === initial }
  form.addEventListener('input', update)
  form.addEventListener('change', update)
  form.addEventListener('reset', () => requestAnimationFrame(update))
  form.addEventListener('submit', () => { save.disabled = true })
  window.addEventListener('pageshow', update)
})()

;(() => {
  const form = document.querySelector('[data-modules]')
  const search = form?.querySelector('[type=search]')
  if (!search) return
  const submit = form.querySelector('[type=submit]')
  const boxes = Array.from(form.querySelectorAll('[type=checkbox]'))
  const update = () => {
    const term = search.value.trim().toLowerCase()
    let matches = 0
    let changed = false
    for (const box of boxes) {
      const visible = box.value.toLowerCase().includes(term)
      box.closest('label').style.display = visible ? '' : 'none'
      if (visible) matches++
      if (!box.disabled && box.checked !== box.defaultChecked) changed = true
    }
    for (const group of form.querySelectorAll('fieldset')) {
      group.hidden = !Array.from(group.querySelectorAll('label')).some(label => !label.style.display)
    }
    form.querySelector('[role=status]').hidden = matches > 0
    if (submit) submit.disabled = !changed
  }
  form.addEventListener('input', update)
  form.addEventListener('reset', () => requestAnimationFrame(update))
  form.addEventListener('formdata', event => {
    for (const box of boxes) {
      if (!box.disabled && box.checked !== box.defaultChecked) {
        event.formData.set('changes[' + box.value + ']', box.checked ? 'on' : 'off')
      }
    }
  })
  window.addEventListener('pageshow', update)
  update()
})()
