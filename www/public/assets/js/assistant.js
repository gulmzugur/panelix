(function mount() {
    const lifetime = new AbortController();
    const on = (target, name, callback) => target.addEventListener(name, callback, {signal:lifetime.signal});
    const shell = document.querySelector('.ai-shell');
    if (!shell) return;
    on(shell, 'click', event => {
        const close = event.target.closest('[data-dismiss-alert]');
        if (close) close.closest('.ai-alert').hidden = true;
    });
    const drawer = shell.querySelector('#ai-drawer');
    const fields = drawer.querySelector('.ai-connect').elements;
    const suggestions = [...shell.querySelectorAll('[data-starter]')];
    for (let i = 0; i < 3 && suggestions.length; i++) {
        const choice = suggestions.splice(Math.floor(Math.random() * suggestions.length), 1)[0];
        choice.hidden = false;
        choice.parentElement.append(choice);
    }
    const feed = shell.querySelector('.ai-feed');
    const draft = shell.querySelector('textarea');
    const search = shell.querySelector('#ai-history .ai-search input');
    const library = shell.querySelector('#ai-library');
    const filter = library.querySelector('input');
    const entries = [...library.querySelectorAll('.ai-skill')];
    const normalize = text => text.toLocaleLowerCase('tr').normalize('NFD').replace(/\p{M}/gu, '').replaceAll('ı', 'i');
    const matches = (entry, term) => normalize(entry.textContent).includes(normalize(term));
    const categories = [...library.querySelectorAll('[data-category]')];
    const changeCategory = selected => {
        categories.forEach(button => button.setAttribute('aria-pressed', String(button === selected)));
        filter.oninput();
        library.querySelector('.ai-library-results').scrollTop = 0;
    };
    categories.forEach(button => button.onclick = () => changeCategory(button));
    filter.oninput = () => {
        const category = categories.find(button => button.getAttribute('aria-pressed') === 'true').dataset.category;
        entries.forEach(entry => { entry.hidden = (category && !entry.dataset[category]) || !matches(entry, filter.value.trim()); });
        library.querySelectorAll('[data-group]').forEach(group => {
            group.hidden = !group.querySelector('button:not([hidden])');
        });
        library.querySelector('[data-no-results]').hidden = entries.some(entry => !entry.hidden);
    };
    filter.onkeydown = event => {
        if (event.isComposing) return;
        const first = entries.find(entry => !entry.hidden);
        if (event.key === 'Enter') {
            event.preventDefault();
            first?.click();
        }
        if (event.key === 'ArrowDown') {
            event.preventDefault();
            first?.focus();
        }
    };
    library.querySelector('[data-library-close]').onclick = () => library.close();
    library.onclick = event => {
        if (event.target === library) library.close();
    };
    shell.querySelectorAll('[data-library]').forEach(button => {
        button.onclick = () => {
            if (draft?.readOnly) return;
            filter.value = '';
            changeCategory(categories[0]);
            library.showModal();
            library.querySelector('.ai-library-results').scrollTop = 0;
            filter.focus();
        };
    });
    if (!draft) entries.forEach(entry => {
        entry.onclick = () => {
            library.close();
            drawer.showModal();
        };
    });
    const toggle = shell.querySelector('[aria-controls="ai-history"]');
    const panel = shell.querySelector('aside');
    const history = open => {
        panel.classList.toggle('ai-open', open);
        toggle.setAttribute('aria-expanded', String(open));
        if (open) search.focus();
    };
    toggle.onclick = () => history(!panel.classList.contains('ai-open'));
    on(document, 'pointerdown', event => {
        if (!panel.contains(event.target) && !toggle.contains(event.target)) history(false);
    });
    on(document, 'keydown', event => {
        if (event.key === 'Escape' && panel.classList.contains('ai-open')) {
            history(false);
            toggle.focus();
        }
    });
    search.oninput = () => {
        const normalize = s => s.trim().toLocaleLowerCase(document.documentElement.lang || 'tr');
        const term = normalize(search.value);
        const links = [...panel.querySelectorAll('nav a')];
        links.forEach(link => { link.hidden = !normalize(link.title).includes(term); });
        panel.querySelector('[data-empty]').hidden = !links.length || links.some(link => !link.hidden);
    };
    shell.querySelectorAll('[data-connections]').forEach(button => {
        button.onclick = event => {
            event.stopPropagation();
            if (!drawer.open) drawer.showModal();
        };
    });
    if (shell.dataset.error) drawer.showModal();
    drawer.onclose = () => {
        drawer.querySelectorAll('[type=password]').forEach(field => { field.value = ''; });
    };
    const examples = {
        OpenAI: ['gpt-4.1-mini', 'gpt-5-mini', 'gpt-5.2-codex'],
        'Google AI Studio': ['gemma-4-26b-a4b-it', 'gemma-4-31b-it', 'gemini-3.1-flash-lite', 'gemini-helium'],
    };
    fields.kind.onchange = () => {
        const custom = fields.kind.value === 'Custom API';
        fields.url.parentElement.hidden = !custom;
        fields.url.required = custom;
        fields.url.disabled = !custom;
        fields.key.value = '';
        fields.model.value = fields.kind.selectedOptions[0].dataset.model;
        const models = examples[fields.kind.value] || [fields.model.value];
        drawer.querySelector('#ai-models').replaceChildren(...models.filter(Boolean).map(id => new Option(id, id)));
        drawer.querySelectorAll('[data-guide]').forEach(guide => {
            guide.hidden = guide.dataset.guide !== fields.kind.value;
        });
    };
    fields.kind.onchange();
    if (draft) {
        const {provider, effort} = draft.form.elements;
        const syncEffort = () => {
            const option = provider.selectedOptions[0];
            provider.title = option.textContent;
            effort.hidden = effort.disabled = option.dataset.effort !== 'yes';
        };
        provider.onchange = () => {
            effort.value = '';
            syncEffort();
        };
        syncEffort();
        const resize = () => {
            draft.style.height = 'auto';
            draft.style.height = draft.scrollHeight + 'px';
        };
        const suggest = shell.querySelector('#ai-suggest');
        const note = shell.querySelector('.ai-local-note');
        const target = draft.form.querySelector('[data-local-site]');
        const allSites = target.querySelector('[value="all"]');
        target.onchange = () => {
            draft.value = draft.value.trimStart().split(/\s/)[0] + ' ' + target.value;
            update(false);
            draft.focus();
        };
        const commands = entries.filter(entry => entry.dataset.command);
        const optionsForSlash = commands.map((entry, i) => {
            const row = entry.cloneNode(true);
            row.id = 'ai-slash-' + i;
            row.setAttribute('role', 'option');
            row.tabIndex = -1;
            suggest.append(row);
            return row;
        });
        let visible = [];
        let cursor = -1;
        draft.setAttribute('aria-controls', suggest.id);
        draft.setAttribute('aria-autocomplete', 'list');
        const select = index => {
            cursor = index;
            visible.forEach((row, i) => row.setAttribute('aria-selected', String(i === index)));
            if (visible[index]) {
                draft.setAttribute('aria-activedescendant', visible[index].id);
                visible[index].scrollIntoView({block:'nearest'});
            } else draft.removeAttribute('aria-activedescendant');
        };
        const place = () => {
            const box = draft.getBoundingClientRect();
            const zoom = draft.currentCSSZoom || box.width / draft.offsetWidth || 1;
            suggest.style.left = box.left / zoom + 'px';
            suggest.style.width = Math.min(440, box.width / zoom) + 'px';
            const below = box.top < 145 && innerHeight - box.bottom > box.top;
            const space = below ? innerHeight - box.bottom : box.top;
            suggest.style.maxHeight = Math.max(64, Math.min(314, (space - 18) / zoom)) + 'px';
            suggest.style.top = below ? box.bottom / zoom + 8 + 'px' : 'auto';
            suggest.style.bottom = below ? 'auto' : (innerHeight - box.top) / zoom + 8 + 'px';
        };
        const reposition = () => { if (suggest.matches(':popover-open')) place(); };
        on(window, 'resize', reposition);
        on(draft.closest('section'), 'scroll', reposition);
        suggest.ontoggle = event => { if (event.newState === 'closed') select(-1); };
        const update = (complete = true) => {
            resize();
            const word = draft.value.trimStart().split(/\s/)[0].toLowerCase();
            const active = commands.find(entry => entry.dataset.command === word);
            note.hidden = !active;
            target.hidden = !active;
            draft.form.classList.toggle('is-local', Boolean(active));
            if (active) {
                note.querySelector('span').textContent = note.dataset.hint + ' · ' + active.querySelector('strong').textContent;
                allSites.hidden = allSites.disabled = !['/check', '/deploy', '/supervisor'].includes(word);
                target.value = draft.value.trim().split(/\s+/)[1] || '';
                if (target.selectedIndex < 0) target.selectedIndex = 0;
                if (draft.form.elements.site) draft.form.elements.site.value = '';
            }
            if (!complete || active || !/^\/[a-z]*$/i.test(draft.value)) return suggest.hidePopover();
            visible = optionsForSlash.filter(row => {
                row.hidden = !row.dataset.command.startsWith(word);
                return !row.hidden;
            });
            if (!visible.length) return suggest.hidePopover();
            suggest.showPopover();
            place();
            select(0);
        };
        draft.oninput = () => update();
        update(false);
        draft.onkeydown = event => {
            if (event.isComposing) return;
            if (suggest.matches(':popover-open')) {
                if (event.key === 'Escape') {
                    suggest.hidePopover();
                    return;
                }
                if (['ArrowDown', 'ArrowUp'].includes(event.key)) {
                    event.preventDefault();
                    const next = event.key === 'ArrowDown' ? cursor + 1 : cursor < 0 ? visible.length - 1 : cursor - 1;
                    return select((next + visible.length) % visible.length);
                }
                if (cursor >= 0 && !event.shiftKey && ['Enter','Tab'].includes(event.key)) {
                    event.preventDefault();
                    return visible[cursor].click();
                }
            }
            if (event.key !== 'Enter' || event.shiftKey) return;
            event.preventDefault();
            if (draft.value.trim() && !draft.readOnly) draft.form.requestSubmit();
        };
        shell.querySelectorAll('[data-command],[data-prompt]').forEach(button => {
            button.onclick = () => {
                if (draft.readOnly) return;
                const value = button.dataset.command ? button.dataset.command + ' ' : button.dataset.prompt;
                if (draft.value.trim() && !/^\/[a-z]*\s*$/i.test(draft.value)
                    && !window.confirm(library.dataset.replace)) return;
                library.close();
                draft.value = value;
                update(false);
                draft.focus();
            };
        });
        const send = draft.form.querySelector('[data-wait]');
        const sending = state => {
            draft.readOnly = send.disabled = state;
        };
        const picker = document.createElement('button');
        picker.type = 'button';
        picker.className = 'ai-picker';
        picker.setAttribute('aria-haspopup', 'listbox');
        picker.setAttribute('aria-expanded', 'false');
        const menu = document.createElement('div');
        menu.id = 'ai-model-menu';
        menu.setAttribute('popover', 'auto');
        menu.setAttribute('role', 'listbox');
        menu.setAttribute('aria-label', provider.getAttribute('aria-label'));
        picker.setAttribute('aria-controls', menu.id);
        provider.after(picker, menu);
        const options = [...provider.options].map((option, index) => {
            const button = document.createElement('button');
            button.type = 'button';
            button.setAttribute('role', 'option');
            button.title = option.textContent;
            const title = document.createElement('span');
            title.textContent = option.dataset.model;
            const detail = document.createElement('span');
            detail.textContent = option.dataset.label;
            button.append(title, detail);
            button.onclick = () => {
                provider.selectedIndex = index;
                provider.dispatchEvent(new Event('change'));
                menu.hidePopover();
                picker.focus();
            };
            menu.append(button);
            return button;
        });
        const syncPicker = () => {
            const active = provider.selectedOptions[0];
            picker.textContent = active.dataset.model;
            picker.title = active.textContent;
            picker.setAttribute('aria-label', provider.getAttribute('aria-label') + ' · ' + active.textContent);
            picker.disabled = provider.disabled;
            options.forEach((button, i) => {
                button.setAttribute('aria-selected', String(i === provider.selectedIndex));
                button.tabIndex = i === provider.selectedIndex ? 0 : -1;
            });
        };
        syncPicker();
        provider.hidden = true;
        provider.addEventListener('change', syncPicker);
        const position = () => {
            const r = picker.getBoundingClientRect();
            // Panel preferences zoom main, but client rectangles use viewport coordinates.
            const zoom = picker.currentCSSZoom || r.width / picker.offsetWidth || 1;
            const width = menu.getBoundingClientRect().width;
            menu.style.left = Math.max(8, Math.min(r.left, innerWidth - width - 8)) / zoom + 'px';
            menu.style.bottom = (innerHeight - r.top) / zoom + 6 + 'px';
            menu.style.maxHeight = Math.max(60, Math.min(r.top / zoom - 14, 280)) + 'px';
        };
        picker.onclick = () => {
            menu.showPopover();
            position();
            options[provider.selectedIndex].focus({preventScroll:true});
            options[provider.selectedIndex].scrollIntoView({block:'nearest'});
        };
        picker.onkeydown = event => {
            if (['ArrowDown', 'ArrowUp'].includes(event.key)) {
                event.preventDefault();
                picker.click();
            }
        };
        menu.onkeydown = event => {
            const current = options.indexOf(document.activeElement);
            const next = {ArrowDown:current + 1, ArrowUp:current - 1, Home:0, End:options.length - 1}[event.key];
            if (next !== undefined) {
                event.preventDefault();
                options[(next + options.length) % options.length].focus();
            } else if (event.key === 'Tab') {
                menu.hidePopover();
                picker.focus();
            }
        };
        menu.addEventListener('toggle', () => picker.setAttribute('aria-expanded', String(menu.matches(':popover-open'))));
        on(window, 'resize', () => {
            if (menu.matches(':popover-open')) position();
        });
        shell.querySelectorAll('[data-review]').forEach(button => {
            button.onclick = () => {
                if (draft.readOnly) return;
                if (draft.form.elements.site) draft.form.elements.site.value = '';
                if (draft.value.trim()) return draft.focus();
                draft.form.elements.review.value = button.dataset.review;
                draft.value = button.textContent.trim();
                draft.form.requestSubmit();
            };
        });
        const article = (role, text) => {
            const item = document.createElement('article');
            item.className = 'ai-' + role;
            const content = document.createElement('div');
            content.className = 'ai-text';
            content.textContent = text;
            if (role === 'assistant') {
                const name = document.createElement('b');
                name.textContent = shell.dataset.assistant;
                item.append(name);
            }
            item.append(content);
            feed.append(item);
            return content;
        };
        const error = shell.querySelector('[data-stream-error]');
        draft.form.onsubmit = async event => {
            event.preventDefault();
            if (!draft.value.trim() || draft.readOnly) return;
            if (suggest.matches(':popover-open') && cursor >= 0) {
                visible[cursor].click();
                return;
            }
            const data = new FormData(draft.form);
            if (draft.form.classList.contains('is-local')) data.delete('site');
            picker.disabled = true;
            shell.querySelectorAll('.ai-compose select:not([hidden])').forEach(field => { field.disabled = true; });
            draft.form.elements.review.value = '';
            sending(true);
            error.hidden = true;
            const welcome = feed.querySelector('.ai-welcome');
            if (welcome) welcome.hidden = true;
            const question = article('user', draft.value);
            const output = article('assistant', '');
            output.classList.add('ai-typing');
            output.setAttribute('aria-live', 'off');
            output.dataset.pending = send.dataset.wait;
            feed.scrollTop = feed.scrollHeight;
            draft.value = '';
            update(false);
            let answer = '', shown = '', finished = false;
            const reduced = matchMedia('(prefers-reduced-motion: reduce)').matches;
            const paint = () => {
                if (shown === answer) return;
                const follow = feed.scrollHeight - feed.scrollTop - feed.clientHeight < 80;
                if (!answer.startsWith(shown)) shown = '';
                const rest = answer.slice(shown.length);
                const size = Math.max(1, Math.ceil(rest.length / 54));
                output.removeAttribute('data-pending');
                shown += reduced || document.hidden ? rest : Array.from(rest).slice(0, size).join('');
                output.textContent = shown;
                if (follow) feed.scrollTop = feed.scrollHeight;
            };
            const timer = setInterval(paint, 22);
            let message = shell.dataset.failed;
            try {
                const response = await fetch(location.href, {
                    method:'POST', body:data, headers:{Accept:'application/x-ndjson'}
                });
                if (!response.ok || !response.headers.get('content-type')?.includes('application/x-ndjson')) {
                    if (response.ok && !response.redirected) {
                        const html = new DOMParser().parseFromString(await response.text(), 'text/html');
                        message = html.querySelector('.ai-shell section > [role=alert]:not([hidden]) [data-alert-text]')?.textContent || message;
                    }
                    throw Error();
                }
                const reader = response.body.pipeThrough(new TextDecoderStream()).getReader();
                let buffer = '', id;
                while (true) {
                    const chunk = await reader.read();
                    if (chunk.done) break;
                    buffer += chunk.value;
                    const lines = buffer.split('\n');
                    buffer = lines.pop();
                    for (const line of lines) {
                        if (!line) continue;
                        const entry = JSON.parse(line);
                        if (entry.error) {
                            message = entry.error;
                            throw Error();
                        }
                        if (entry.delta) answer += entry.delta;
                        if (entry.chat) {
                            id = entry.chat;
                            answer = entry.answer;
                        }
                    }
                }
                if (!id) throw Error();
                const url = new URL(shell.dataset.chatUrl, location.origin);
                url.searchParams.set('chat', id);
                window.history.replaceState(null, '', url);
                finished = true;
                const refresh = fetch(url, {cache:'no-store'}).then(async page => {
                    if (!page.ok || page.redirected) return null;
                    return new DOMParser().parseFromString(await page.text(), 'text/html').querySelector('.ai-shell');
                }).catch(() => null);
                while (shown !== answer) await new Promise(resolve => setTimeout(resolve, 32));
                output.classList.remove('ai-typing');
                output.removeAttribute('aria-live');
                const updated = await refresh;
                if (!updated) {
                    error.querySelector('[data-alert-text]').textContent = shell.dataset.failed;
                    error.hidden = false;
                    sending(false);
                    return;
                }
                const follow = feed.scrollHeight - feed.scrollTop - feed.clientHeight < 80;
                const offset = feed.scrollTop;
                lifetime.abort();
                shell.replaceWith(updated);
                mount();
                if (!follow) updated.querySelector('.ai-feed').scrollTop = offset;
                if (innerWidth >= 768) updated.querySelector('textarea')?.focus({preventScroll:true});
            } catch {
                if (finished) {
                    error.querySelector('[data-alert-text]').textContent = message;
                    error.hidden = false;
                    sending(false);
                    return;
                }
                question.parentElement.remove();
                output.parentElement.remove();
                if (welcome) welcome.hidden = false;
                error.querySelector('[data-alert-text]').textContent = message;
                error.hidden = false;
                draft.value = data.get('message');
                update(false);
            } finally {
                clearInterval(timer);
                if (!finished) {
                    picker.disabled = provider.disabled;
                    shell.querySelectorAll('.ai-compose select:not([hidden])').forEach(field => { field.disabled = false; });
                    sending(false);
                }
            }
        };
        on(window, 'pageshow', () => sending(false));
    }
    shell.querySelectorAll('[data-copy]').forEach(button => {
        const label = button.querySelector('span');
        const original = label.textContent;
        button.onclick = async () => {
            try {
                await navigator.clipboard.writeText(button.closest('article').querySelector('.ai-text').textContent);
                label.textContent = button.dataset.done;
            } catch {
                label.textContent = button.dataset.fail;
            }
            setTimeout(() => { label.textContent = original; }, 1800);
        };
    });
    feed.scrollTop = feed.scrollHeight;
})();
