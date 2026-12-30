
  function speedTestPanel() {
    return {
      running: false,
      result: JSON.parse(document.querySelector('[data-speed]').dataset.speed),
      message: '',
      async run() {
        if (this.running) return
        this.running = true
        const { url, token, pending, success, error } = this.$el.closest('[data-speed]').dataset
        this.message = pending
        const finishWait = window.pxBeginWait?.()
        try {
          const response = await fetch(url, {
            method: 'POST',
            body: new URLSearchParams({ _csrf_token: token }),
            headers: { Accept: 'application/json' }
          })
          if (!response.ok) throw new Error()
          const { result } = await response.json()
          if (!result) throw new Error()
          this.result = result
          this.message = success
        } catch {
          this.message = error
        } finally {
          this.running = false
          finishWait?.()
        }
      },
    };
  }
