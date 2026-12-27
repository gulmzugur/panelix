const fs = require('node:fs')
const lock = require('./package-lock.json')
const notices = []
for (const [dir, info] of Object.entries(lock.packages)) {
  if (!dir || dir.includes('esbuild')) continue
  const file = fs.readdirSync(dir).find(name => name.startsWith('LICENSE'))
  if (!file) throw new Error('Missing license in ' + dir)
  notices.push(dir.slice('node_modules/'.length) + ' ' + info.version + '\n' + fs.readFileSync(dir + '/' + file, 'utf8'))
}
fs.writeFileSync('../public/assets/js/editor.LICENSE.txt', notices.join('\n\n'))
