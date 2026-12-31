(() => {
    const normalize = value => value.toLocaleLowerCase('tr').normalize('NFD').replace(/\p{M}/gu, '').replaceAll('ı', 'i');
    document.querySelectorAll('.ais [data-filter]').forEach(input => {
        const section = input.closest('section');
        const rows = [...section.querySelectorAll(input.dataset.filter)];
        const values = rows.map(row => normalize(row.textContent));
        input.oninput = () => {
            const term = normalize(input.value.trim());
            rows.forEach((row, i) => { row.hidden = !values[i].includes(term); });
            section.querySelector('[data-no-match]').hidden = rows.some(row => !row.hidden);
        };
    });
    const form = document.querySelector('#ai-connect');
    if (!form) return;
    const fields = form.elements;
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
        document.querySelector('#ai-models').replaceChildren(...models.filter(Boolean).map(id => new Option(id, id)));
        document.querySelectorAll('[data-guide]').forEach(guide => {
            guide.hidden = guide.dataset.guide !== fields.kind.value;
        });
    };
    const initial = fields.model.value;
    fields.kind.onchange();
    if (initial) fields.model.value = initial;
})();
