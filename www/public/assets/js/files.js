
  document.addEventListener('alpine:init', () => Alpine.data('fileManager', function () {
    const media = new Map(Object.entries({
      png:'image/png', jpg:'image/jpeg', jpeg:'image/jpeg', gif:'image/gif',
      webp:'image/webp', avif:'image/avif', bmp:'image/bmp',
      mp3:'audio/mpeg', wav:'audio/wav', ogg:'audio/ogg', m4a:'audio/mp4',
      mp4:'video/mp4', webm:'video/webm', ogv:'video/ogg'
    }))
    let view
    const config = this.$el.dataset
    const actions = JSON.parse(config.actions)
    return {
      path: config.directory, search: '', folder: false,
      editor: { open: false, path: '', content: '', original: '' },
      get editorBytes() { return new TextEncoder().encode(this.editor.content).length },
      perms: { open: false, path: '', permissions: '', user: '', recursive: false },
      base: config.base,
      branches: [], treeError: '',
      nodes(entries, depth) {
        return entries.map(entry => ({...entry, depth, expanded:false, loading:false, empty:false, error:''}))
      },
      async branchEntries(path) {
        if (path === this.path) return this.entries
        const response = await fetch(this.base + '/tree?directory=' + encodeURIComponent(path), {cache:'no-store'})
        if (!response.ok || response.redirected) throw Error()
        const data = await response.json()
        if (!Array.isArray(data.entries) || data.directory !== path) throw Error()
        return data.entries
      },
      async initTree() {
        try {
          this.branches = this.nodes(await this.branchEntries(config.home), 0)
          let ancestor = config.home
          for (const segment of this.path.slice(config.home.length).split('/').filter(Boolean)) {
            ancestor += '/' + segment
            const node = this.branches.find(row => row.path === ancestor)
            if (!node || !node.isDirectory || node.expanded) break
            await this.toggleBranch(node)
          }
        } catch { this.treeError = pxT('Dosya ağacı okunamadı.') }
      },
      async toggleBranch(node) {
        if (node.loading) return
        const first = this.branches.indexOf(node) + 1
        if (!first) return
        if (node.expanded) {
          let end = first
          while (end < this.branches.length && this.branches[end].depth > node.depth) end++
          this.branches.splice(first, end - first)
          node.expanded = node.empty = false
          return
        }
        node.loading = true
        node.error = ''
        try {
          const children = this.nodes(await this.branchEntries(node.path), node.depth+1)
          const index = this.branches.indexOf(node)
          if (index < 0) return
          this.branches = [...this.branches.slice(0,index+1), ...children, ...this.branches.slice(index+1)]
          node.expanded = true
          node.empty = !children.length
        } catch { node.error = pxT('Klasör okunamadı. Yeniden deneyin.') }
        finally { node.loading = false }
      },
      async post(action, body) {
        const {url, token} = actions[action]
        body.set('_csrf_token', token)
        const finishWait = window.pxBeginWait?.()
        try {
          const response = await fetch(url, {method:'POST',body})
          const data = await response.json()
          if (!response.ok || response.redirected || data.success !== true) throw Error(data.error || pxT('İşlem tamamlanamadı.'))
        } catch(error) {
          pxNotice(error.message)
          throw error
        } finally { finishWait?.() }
      },
      load() { location.reload(); },
      sortRows(rows, mode) {
        const list = Array.from(rows.querySelectorAll('.file-row'));
        list.sort((a,b) => mode === 'size' ? b.dataset.size-a.dataset.size :
          (a.dataset.rank-b.dataset.rank)*(mode==='desc'?-1:1));
        rows.append(...list);
      },
      fmtSize(b) {
        if (b == null) return '—';
        if (b < 1024) return b + ' B';
        if (b < 1048576) return (b / 1024).toFixed(1) + ' KB';
        if (b < 1073741824) return (b / 1048576).toFixed(1) + ' MB';
        return (b / 1073741824).toFixed(1) + ' GB';
      },
      destroy() {
        view?.destroy()
        view = null
        if (this.editor.url) URL.revokeObjectURL(this.editor.url)
      },
      async preview(e, type) {
        const limit = 64 * 1024 * 1024
        const error = pxT('Önizleme sınırı 64 MB. Dosyayı indirebilirsiniz.')
        if (e.size > limit) throw Error(error)
        const response = await fetch(config.download + '?path=' + encodeURIComponent(e.path), {cache:'no-store'})
        if (!response.ok || response.redirected || !response.headers.get('Content-Disposition')?.startsWith('attachment')) throw Error(pxT('Dosya açılamadı.'))
        const reader = response.body.getReader()
        const chunks = []
        let size = 0
        while (true) {
          const {done, value} = await reader.read()
          if (done) break
          size += value.length
          if (size > limit) {
            await reader.cancel()
            throw Error(error)
          }
          chunks.push(value)
        }
        const url = URL.createObjectURL(new Blob(chunks, {type}))
        this.editor = {open:true, path:e.path, content:'', original:'', url, size, kind:type.split('/')[0], failed:false}
        window.scrollTo(0, 0)
      },
      async openEditor(e) {
        if (this.busy || this.editor.open) return
        this.busy = true
        try {
          const type = media.get(e.path.split('.').pop().toLowerCase())
          if (type) return await this.preview(e, type)
          const response = await fetch(this.base + '/content?path=' + encodeURIComponent(e.path))
          const data = await response.json()
          if (!response.ok || !data.revision || typeof data.content !== 'string') throw Error(data.error || pxT('Dosya açılamadı.'))
          this.editor = {open:true, path:e.path, content:data.content, original:data.content, revision:data.revision}
          await this.$nextTick()
          window.scrollTo(0, 0)
          if (!this.$refs.text.readOnly) view = window.panelixEditor?.(this.$refs.code, this.editor, this.$refs.text.getAttribute('aria-label'))
        } catch (error) { pxNotice(error.message) }
        finally { this.busy = false }
      },
      async closeEditor() {
        if (this.editor.original === this.editor.content || await pxConfirm({title:pxT('Kaydedilmemiş değişiklikler silinsin mi?')})) {
          this.destroy()
          this.editor.open = false
          this.editor.url = null
        }
      },
      async saveEditor() {
        if (this.busy || this.editor.original === this.editor.content) return
        this.busy = true
        const body = new FormData()
        for (const key of ['path','content','revision']) body.append(key, this.editor[key])
        try {
          await this.post('save', body)
          this.editor.open = false
          this.load()
        } catch { /* Keep the buffer open after a failed request. */ }
        finally { this.busy = false }
      },
      uploading: false, completed: 0, total: 0, currentFile: '', mode: 'all',
      matches(entry) {
        if (this.mode === 'folders' && !entry.isDirectory) return false
        if (this.mode === 'files' && entry.isDirectory) return false
        return entry.name.toLocaleLowerCase('tr').includes(this.search.trim().toLocaleLowerCase('tr'))
      },
      keys(event) {
        if (this.editor.open || document.querySelector('dialog[open]') ||
            event.target.closest('input,textarea,select,[contenteditable]')) return
        if (event.key === '/' && !event.ctrlKey && !event.metaKey) {
          event.preventDefault()
          this.$refs.search.focus()
        } else if (event.key === 'Escape') this.selected = []
        else if ((event.ctrlKey || event.metaKey) && event.key === 'a' && actions.delete) {
          event.preventDefault()
          this.selected = this.visible.map(e => e.path)
        }
      },
      async uploadFile(files) {
        if (this.uploading || !files.length) return
        this.uploading = true
        this.total = files.length
        this.completed = 0
        try {
          for (const file of Array.from(files)) {
            this.currentFile = file.name
          const body = new FormData();
          body.append('directory', this.path);
          body.append('file', file);
          await this.post('upload', body)
          this.completed++
          }
          this.load()
        } catch {
          pxNotice(this.currentFile + ' yüklenemedi. Tamamlanan: ' + this.completed)
        } finally {
          this.uploading = false
          this.$refs.upload.value = ''
        }
      },
      entries: [], selected: [], targets: [], op: '', destination: '', newName: '', busy: false,
      get visible() {
        return this.entries.filter(e => this.matches(e));
      },
      get summary() {
        const items=this.visible, dirs=items.filter(e=>e.isDirectory).length;
        return dirs+pxT(' klasör · ')+(items.length-dirs)+pxT(' dosya');
      },
      get operationTitle() {
        return {copy:pxT('Seçimi kopyala'),move:pxT('Seçimi taşı'),zip:pxT('ZIP arşivi oluştur'),extract:pxT('Arşivi çıkar'),rename:pxT('Yeniden adlandır'),delete:pxT('Silinsin mi?')}[this.op];
      },
      get submitLabel() {
        return {copy:pxT('Kopyala'),move:pxT('Taşı'),zip:pxT('Oluştur'),extract:pxT('Çıkar'),rename:pxT('Kaydet'),delete:pxT('Sil')}[this.op];
      },
      start(op, paths) {
        this.op=op;
        this.targets=[...paths];
        const name=paths[0].split('/').pop();
        this.newName=op==='rename'?name:op==='zip'?'arsiv.zip':op==='extract'?name.slice(0,-4):'';
        this.destination='';
        if (['move','copy'].includes(op) && !Array.from(this.$refs.operation.querySelectorAll('option')).some(o=>o.value && !paths.includes(o.value))) {
          pxNotice(pxT('Önce başka bir hedef klasör oluşturun.'));
          return;
        }
        this.$refs.operation.showModal();
      },
      async runOperation() {
        if (this.busy) return;
        this.busy=true;
        try {
          const name=this.newName.trim();
          if (['zip','rename','extract'].includes(this.op) && (!name || name.includes('/') || name==='.' || name==='..')) return pxNotice(pxT('Geçersiz ad.'));
          if (this.op==='zip' || this.op==='extract') {
            const body=new FormData();
            if(this.op==='zip') {
              this.targets.forEach(path=>body.append('paths[]',path));
              body.append('target',this.path+'/'+name+(name.endsWith('.zip')?'':'.zip'));
            } else {
              body.append('source',this.targets[0]);
              body.append('extractZip',name);
            }
            await this.post('archive',body);
          } else {
            for (const path of this.targets) {
              const entry=this.entries.find(e=>e.path===path);
              const body=new FormData();
              if (this.op==='delete') {
                body.append('path',path);
                body.append('isDirectory',entry.isDirectory?'1':'0');
                await this.post('delete',body);
              } else {
                body.append('source',path);
                body.append('destination',this.op==='rename'?this.path+'/'+name:this.destination+'/'+entry.name);
                await this.post(this.op === 'copy' ? 'copy' : 'rename',body);
              }
            }
          }
          this.load();
        } finally { this.busy=false; }
      },
      openPerms(entry) {
        this.perms = {
          open: true, path: entry.path, directory: entry.isDirectory,
          permissions: entry.permissions, original: entry.permissions,
          user: '', recursive: false
        }
      },
      async savePerms() {
        if (this.busy) return
        const {path, permissions, original, user, directory, recursive} = this.perms
        const body = new FormData()
        body.set('path', path)
        if (permissions !== original || !user) body.set('permissions', permissions)
        if (user) body.set('user', user)
        if (directory && user && recursive) body.set('recursive', '1')
        this.busy = true
        try {
          await this.post('permissions', body)
          this.perms.open = false
          this.load()
        } catch {
          // Keep the form open so the user can correct the values.
        } finally {
          this.busy = false
        }
      },
      extractEntry(e) {
        var self = this;
        var body = new FormData();
        body.append('source', e.path);
        body.append('extract', '1');
        body.append('destination', this.path);
        self.post('archive', body).then(function () {
          if (window.Alpine && Alpine.store('toast')) Alpine.store('toast').push(pxT('Arşiv işlemi tamamlandı'), 'success');
          self.load(self.path);
        });
      },
    };
  }))
