// The overview uses the same 706 × 200 coordinate system at every breakpoint.
document.addEventListener('DOMContentLoaded', () => {
  const chart = document.getElementById('pd-chart')
  if (!chart) return
  const bytes = JSON.parse(chart.dataset.bytes)
  const hours = JSON.parse(chart.dataset.hours)
  if (!bytes.length || bytes.length !== hours.length || !bytes.every(n => Number.isFinite(n) && n >= 0)) {
    chart.textContent = pxT('Trafik verisi alınamadı.')
    return
  }

  const width = 649.875
  const height = 135.584
  const values = []
  const labels = []
  for (let i = 0; i < bytes.length; i += 2) {
    values.push(bytes[i] + (bytes[i + 1] || 0))
    labels.push(hours[i].replace(/^0(\d):/, '$1:'))
  }
  const peak = Math.max(...values)
  const unit = Math.min(4, Math.floor(Math.log(Math.max(peak, 1)) / Math.log(1024)))
  const scale = 1024 ** unit
  const suffix = ['B', 'KB', 'MB', 'GB', 'TB'][unit]
  const interval = Math.max(1, Math.ceil(peak / scale / 3))
  const dx = width / Math.max(1, values.length - 1)
  const y = v => height * (1 - v / scale / (3 * interval))
  const append = (parent, name, attrs, text) => {
    const node = document.createElementNS('http://www.w3.org/2000/svg', name)
    for (const [key, value] of Object.entries(attrs)) node.setAttribute(key, value)
    if (text !== undefined) node.textContent = text
    chart.querySelector(parent).append(node)
  }

  for (let i = 0; i <= 3; i++) {
    const top = height * i / 3
    append('[data-grid]', 'line', {x1:0, x2:width, y1:top, y2:top})
    append('[data-labels]', 'text', {x:-2, y:top + 11/3, 'text-anchor':'end'}, (3-i)*interval)
  }
  let curve = 'M 0 ' + y(values[0])
  values.forEach((v, i) => {
    const x = i * dx
    append('[data-labels]', 'text', {x, y:height+24, 'text-anchor':'middle'}, labels[i])
    if (i) curve += ' C ' + [x - .65*dx, y(values[i-1]), x - .35*dx, y(v), x, y(v)].join(' ')
  })
  chart.querySelector('[data-curve]').setAttribute('d', curve)
  chart.querySelector('[data-fill]').setAttribute('d', curve + ' L ' + width + ' ' + height + ' L 0 ' + height + ' Z')
  const summary = labels.map((label,i) => label + ' ' + (values[i]/scale).toLocaleString('tr-TR') + ' ' + suffix).join(', ')
  chart.title += pxT(' · 2 saatlik toplamlar (') + suffix + ')\n' + summary
  chart.querySelector('svg').setAttribute('aria-label', chart.title)
})
