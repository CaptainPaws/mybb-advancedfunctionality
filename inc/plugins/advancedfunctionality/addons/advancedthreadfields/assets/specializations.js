(() => {
    const root = document.querySelector('[data-af-spec]');
    const form = root?.closest('form');
    if (!form || root.dataset.specBound) return;
    root.dataset.specBound = '1';

    const labels = JSON.parse(root.dataset.locale);
    const roles = JSON.parse(root.dataset.roles);
    const input = root.querySelector('input[type="hidden"]');
    const status = root.querySelector('[data-af-spec-status]');
    const options = root.querySelector('[data-af-spec-options]');
    const preview = root.querySelector('[data-af-spec-preview]');
    const wrapper = root.closest('.af-atf-form-field, tr') || root;
    const token = form.elements.namedItem('my_post_key');
    const controls = id => [...form.querySelectorAll('[name="af_tf[' + id + ']"]')];
    let selected = JSON.parse(input.value);
    let comparison = '';
    let replacement = '';
    let request;
    let timer;
    let revision = 0;
    let lastData;
    let wizard = false;
    let step = 0;

    const element = (tag, content) => {
        const el = document.createElement(tag);
        if (content != null) el.textContent = content;
        return el;
    };
    const button = (label, action) => {
        const el = element('button', label);
        el.type = 'button';
        el.className = 'button';
        el.addEventListener('click', action);
        return el;
    };

    const toolbar = element('div');
    toolbar.className = 'af-spec-toolbar';
    form.insertBefore(toolbar, form.firstChild);
    const toggle = button(labels.wizard, () => {
        wizard = !wizard;
        toggle.textContent = wizard ? labels.ordinary : labels.wizard;
        toggle.setAttribute('aria-pressed', String(wizard));
        renderSteps();
    });
    toggle.setAttribute('aria-pressed', 'false');
    toolbar.append(toggle);
    const indicator = element('span');
    indicator.setAttribute('aria-live', 'polite');
    toolbar.append(indicator);
    const back = button(labels.previous, () => { step -= 1; renderSteps(true); });
    const next = button(labels.next, () => {
        const invalid = pagesForWizard()[step]?.nodes.flatMap(node => [...node.querySelectorAll('input,select,textarea')])
            .find(field => field.willValidate && !field.validity.valid);
        if (invalid) {
            invalid.reportValidity();
            return;
        }
        step += 1;
        renderSteps(true);
    });
    const draftHint = element('small', labels.draft);
    toolbar.append(back, next, draftHint);

    const review = element('section');
    review.className = 'af-spec-review';
    review.hidden = true;
    // Legacy table layouts need valid siblings of their field row.
    if (wrapper.tagName === 'TR') {
        const row = element('tr');
        const cell = element('td');
        cell.colSpan = 2;
        cell.append(review);
        row.append(cell);
        wrapper.after(row);
    } else {
        wrapper.parentElement.append(review);
    }
    const units = [...form.querySelectorAll('.af-atf-form-field, tr')].filter(node =>
        !node.querySelector('.af-atf-form-field, tr') && (node === wrapper || node.querySelector('[name^="af_tf["]')));
    const grouped = [
        {label: labels.fields, nodes: []}, {label: labels.race, nodes: []},
        {label: labels.class, nodes: []}, {label: labels.title, nodes: [wrapper]},
        {label: labels.fields, nodes: []}, {label: labels.review, nodes: [review]},
    ];
    const wrapperOrder = units.indexOf(wrapper);
    units.forEach((unit, index) => {
        if (unit === wrapper) return;
        const role = Object.keys(roles).find(id => controls(id).some(field => unit.contains(field)));
        const destination = role ? (roles[role] === 'race' ? 1 : 2) : (index < wrapperOrder ? 0 : 4);
        grouped[destination].nodes.push(unit);
    });

    function pagesForWizard() {
        return grouped.filter((page, index) => page.nodes.length && (index !== 3 || !lastData || lastData.limit || selected.length));
    }

    function renderSteps(focus = false) {
        grouped.forEach(page => page.nodes.forEach(node => node.classList.toggle('af-spec-step-hidden', wizard)));
        review.hidden = !wizard;
        wrapper.classList.toggle('af-spec-inactive', !!lastData && !lastData.limit && !selected.length);
        const pages = pagesForWizard();
        step = Math.max(0, Math.min(step, pages.length - 1));
        if (wizard) {
            pages[step]?.nodes.forEach(node => node.classList.remove('af-spec-step-hidden'));
            if (focus) toggle.focus();
        }
        indicator.textContent = wizard ? labels.step.replace('{current}', step + 1)
            .replace('{total}', pages.length).replace('{name}', pages[step]?.label || '') : '';
        back.hidden = next.hidden = draftHint.hidden = !wizard;
        back.disabled = step === 0;
        next.disabled = step === pages.length - 1;
    }

    form.addEventListener('submit', event => {
        if (!wizard || event.submitter?.name === 'savedraft' || step === pagesForWizard().length - 1) return;
        event.preventDefault();
        next.click();
    });

    form.addEventListener('invalid', event => {
        if (!wizard) return;
        const index = pagesForWizard().findIndex(page => page.nodes.some(node => node.contains(event.target)));
        if (index >= 0) { step = index; renderSteps(); }
    }, true);

    function renderPreview(result, target, title) {
        if (!result) return;
        target.append(element('h4', title));
        if (result.partial) target.append(element('p', labels.partial));
        if (result.stats.length) {
            const list = element('dl');
            result.stats.forEach(stat => list.append(element('dt', stat.label), element('dd', stat.before + ' → ' + stat.after)));
            target.append(list);
        }
        renderGrants(result, target);
    }

    function renderGrants(result, target) {
        [
            [labels.competencies, result.competencies.map(item => item.title + ' · ' + item.rank)],
            [labels.abilities, result.abilities], [labels.talents, result.talents],
        ].forEach(([heading, rows]) => {
            if (!rows.length) return;
            const list = element('ul');
            rows.forEach(row => list.append(element('li', row)));
            target.append(element('strong', heading), list);
        });
    }

    function render(data) {
        lastData = data;
        const current = new Map(data.items.map(item => [item.id, item]));
        status.textContent = data.error || (data.limit ? labels.count.replace('{count}', selected.length)
            .replace('{limit}', data.limit) : labels.no_options);
        options.replaceChildren();
        const cards = [...data.items, ...selected.filter(id => !current.has(id)).map(id => ({
            id, title: labels.stale_choice, reason: labels.stale_choice,
        }))];
        cards.forEach(item => {
            const checked = selected.includes(item.id);
            const card = element('div');
            card.className = 'af-spec-card';
            const caption = element('label');
            const checkbox = element('input');
            checkbox.type = 'checkbox';
            checkbox.checked = checked;
            checkbox.disabled = !checked && (!!item.reason || selected.length >= data.limit);
            checkbox.addEventListener('change', () => {
                if (checkbox.checked && selected.length >= data.limit) {
                    checkbox.checked = false;
                    return;
                }
                selected = checkbox.checked ? [...selected,item.id] : selected.filter(id => id !== item.id);
                input.value = JSON.stringify(selected);
                comparison = replacement = '';
                refresh();
            });
            caption.append(checkbox);
            if (item.icon_url && /^(https?:\/\/|\/(?!\/))/i.test(item.icon_url)) {
                const icon = element('img');
                icon.src = item.icon_url;
                icon.alt = '';
                icon.loading = 'lazy';
                caption.append(icon);
            } else if (item.icon_class) {
                const icon = element('i');
                icon.className = item.icon_class;
                icon.setAttribute('aria-hidden', 'true');
                caption.append(icon);
            }
            caption.append(element('strong', item.title));
            card.append(caption);
            if (item.description) card.append(element('p', item.description));
            if (item.grants) renderGrants(item.grants, card);
            if (item.reason) card.append(element('small', item.reason));
            if (!checked) card.append(button(labels.compare, () => {
                comparison = item.id;
                replacement = '';
                refresh();
            }));
            options.append(card);
        });
        preview.replaceChildren();
        review.replaceChildren(element('h3', labels.review));
        renderPreview(data.preview, preview, labels.preview);
        renderPreview(data.preview, review, labels.preview);
        if (data.error) review.append(element('p', data.error));
        if (data.comparison) {
            const section = element('div');
            if (selected.length && (data.comparison.error || replacement)) {
                const label = element('label', labels.replace);
                const select = element('select');
                const keep = element('option', '—');
                keep.value = '';
                select.append(keep);
                selected.forEach(id => {
                    const option = element('option', current.get(id)?.title || labels.stale_choice);
                    option.value = id;
                    select.append(option);
                });
                select.value = replacement;
                select.addEventListener('change', () => { replacement = select.value; refresh(); });
                label.append(select);
                section.append(label);
            }
            if (data.comparison.error) section.append(element('p', data.comparison.error));
            renderPreview(data.comparison.preview, section, data.comparison.title);
            preview.append(section);
        }
        renderSteps();
    }

    function refresh() {
        clearTimeout(timer);
        request?.abort();
        const version = ++revision;
        status.textContent = labels.loading;
        preview.replaceChildren();
        review.replaceChildren(element('p', labels.loading));
        timer = setTimeout(async () => {
            request = new AbortController();
            const body = new URLSearchParams({
                fid: root.dataset.fid, tid: root.dataset.tid, field: root.dataset.field,
                my_post_key: token?.value || '', compare: comparison, replace: replacement,
                [input.name]: input.value,
            });
            Object.keys(roles).forEach(id => {
                const field = controls(id).find(control => !control.disabled && (control.type !== 'radio' || control.checked));
                if (field) body.set(field.name, field.value);
            });
            try {
                const response = await fetch(root.dataset.endpoint, { method:'POST', body, credentials:'same-origin', signal:request.signal });
                const data = await response.json();
                if (version !== revision) return;
                if (!response.ok) {
                    status.textContent = data.error || labels.network;
                    status.append(' ', button(labels.retry, refresh));
                    return;
                }
                render(data);
            } catch (error) {
                if (version !== revision || error.name === 'AbortError') return;
                status.textContent = labels.network;
                status.append(' ', button(labels.retry, refresh));
            }
        }, 220);
    }

    form.addEventListener('change', event => {
        const match = /^af_tf\[(\d+)\]$/.exec(event.target.name || '');
        if (match && roles[match[1]]) {
            comparison = replacement = '';
            refresh();
        }
    });
    renderSteps();
    refresh();
})();
