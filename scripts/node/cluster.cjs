const cluster = require('node:cluster')
const path = require('node:path')
const count = Number(process.argv[2])
if (!process.argv[3] || !Number.isInteger(count) || count < 2 || count > 32) process.exit(1)
cluster.setupPrimary({exec: path.resolve(process.argv[3]), args: []})
for (let i = 0; i < count; i++) cluster.fork()
let stopping = false
for (const signal of ['SIGTERM', 'SIGINT']) {
  process.on(signal, () => {
    stopping = true
    cluster.disconnect(() => process.exit(0))
  })
}
cluster.on('exit', () => {
  if (!stopping) process.exit(1)
})
