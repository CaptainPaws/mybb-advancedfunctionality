(() => {
    const specRoot = document.querySelector('[data-af-spec]');
    const cmpRoot = document.querySelector('[data-af-cmp]');
    const root = specRoot || cmpRoot;
    const form = root?.closest('form');
    if (!form || root.dataset.specBound) return;
    root.dataset.specBound = '1';

    const labels = JSON.parse(root.dataset.locale);
    const roles = JSON.parse(root.dataset.roles);
    const input = specRoot?.querySelector('input[type="hidden"]');
    const cmpInput = cmpRoot?.querySelector('input[type="hidden"]');
    const cmpLabels = cmpRoot ? JSON.parse(cmpRoot.dataset.locale).cmp : null;
    const cmpStatus = cmpRoot?.querySelector('[data-af-cmp-status]');
    const status = specRoot?.querySelector('[data-af-spec-status]') || cmpStatus;
    const options = specRoot?.querySelector('[data-af-spec-options]');
    const preview = root.querySelector('[data-af-spec-preview]');
    const fieldWrapper = node => node?.closest('.af-atf-form-field, tr') || node;
    const wrapper = fieldWrapper(root);
    const cmpWrapper = fieldWrapper(cmpRoot);
    const specWrapper = fieldWrapper(specRoot);
    const token = form.elements.namedItem('my_post_key');
    const legacySheet = root.dataset.legacySheet;
    const workflow = labels.workflow;
    const correction = root.dataset.correction === '1';
    let saving = false;
    const controls = id => [...form.querySelectorAll('[name="af_tf[' + id + ']"]')];
    let selected = input ? JSON.parse(input.value) : [];
    let competencies = cmpInput ? JSON.parse(cmpInput.value) : [];
    let restoreCompetencyFocus;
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
    if (!legacySheet) form.insertBefore(toolbar, form.firstChild);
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
    } else if (!legacySheet) {
        wrapper.parentElement.append(review);
    }
    const units = [...form.querySelectorAll('.af-atf-form-field, tr')].filter(node =>
        !node.querySelector('.af-atf-form-field, tr') && (node === wrapper || node.querySelector('[name^="af_tf["]')));
    const grouped = [
        {label: labels.fields, nodes: []}, {label: labels.race, nodes: []},
        {label: labels.class, nodes: []},
        {label: cmpLabels?.title, nodes: cmpWrapper ? [cmpWrapper] : []},
        {label: labels.title, nodes: specWrapper ? [specWrapper] : []},
        {label: labels.fields, nodes: []}, {label: labels.review, nodes: [review]},
    ];
    const wrapperOrder = units.indexOf(wrapper);
    units.forEach((unit, index) => {
        if (unit === cmpWrapper || unit === specWrapper) return;
        const role = Object.keys(roles).find(id => controls(id).some(field => unit.contains(field)));
        const destination = role ? (roles[role] === 'race' ? 1 : 2) : (index < wrapperOrder ? 0 : 5);
        grouped[destination].nodes.push(unit);
    });

    function pagesForWizard() {
        return grouped.filter((page, index) => page.nodes.length && (index !== 4 || !lastData || lastData.limit || selected.length));
    }

    function renderSteps(focus = false) {
        grouped.forEach(page => page.nodes.forEach(node => node.classList.toggle('af-spec-step-hidden', wizard)));
        review.hidden = !wizard;
        specWrapper?.classList.toggle('af-spec-inactive', !!lastData && !lastData.limit && !selected.length);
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
        if (legacySheet) {
            event.preventDefault();
            return;
        }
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
            [labels.competencies, result.competencies.map(item => [item.title, item.rank, ...(item.sources || [])].join(' · '))],
            [labels.abilities, result.abilities], [labels.talents, result.talents],
        ].forEach(([heading, rows]) => {
            if (!rows.length) return;
            const list = element('ul');
            rows.forEach(row => list.append(element('li', row)));
            target.append(element('strong', heading), list);
        });
    }

    const cmpOptions = cmpRoot?.querySelector('[data-af-cmp-options]');
    const cmpCards = element('div');
    const filter = element('input');
    filter.type = 'search';
    const searchLabel = element('label', cmpLabels?.search);
    searchLabel.append(filter);
    const filterCards = () => {
        const query = filter.value.trim().toLocaleLowerCase();
        cmpCards.querySelectorAll('[data-search]').forEach(card => {
            card.hidden = !card.dataset.search.toLocaleLowerCase().includes(query);
        });
    };
    filter.addEventListener('input', filterCards);
    cmpOptions?.append(searchLabel, cmpCards);

    function renderCompetencies(data) {
        if (!cmpRoot) return;
        cmpCards.replaceChildren();
        searchLabel.hidden = !data?.items.length;
        if (!data) {
            cmpStatus.textContent = cmpLabels.no_options;
            return;
        }
        const known = new Map(data.items.map(item => [item.id, item]));
        const counts = {general: 0, class: 0};
        const selectedKeys = new Set();
        competencies.forEach(id => {
            const item = known.get(id);
            if (!item) return;
            counts[item.group] += 1;
            selectedKeys.add(item.competency);
        });
        searchLabel.hidden = !known.size;
        cmpStatus.textContent = data.error || ['general', 'class'].filter(group => data.limits[group])
            .map(group => cmpLabels[group] + ' · ' + labels.count.replace('{count}', counts[group])
                .replace('{limit}', data.limits[group])).join(' · ') || cmpLabels.no_options;

        let lastCategory;
        let group;
        [...data.items, ...competencies.filter(id => !known.has(id)).map(id => ({
            id, title: labels.stale_choice, category: '', reason: labels.stale_choice
        }))].forEach(item => {
            if (item.category !== lastCategory) {
                lastCategory = item.category;
                group = element('section');
                if (lastCategory) group.append(element('h4', lastCategory));
                cmpCards.append(group);
            }
            const checked = competencies.includes(item.id);
            const card = element('div');
            card.className = 'af-spec-card';
            if (!checked) card.dataset.search = [item.category, item.title, item.description].join(' ');
            const caption = element('label');
            const checkbox = element('input');
            checkbox.type = 'checkbox';
            checkbox.checked = checked;
            if (restoreCompetencyFocus === item.id) checkbox.dataset.restoreFocus = '1';
            const reason = item.reason || (selectedKeys.has(item.competency) ? cmpLabels.known
                : counts[item.group] >= data.limits[item.group] ? cmpLabels.limit : '');
            checkbox.disabled = !checked && !!reason;
            checkbox.addEventListener('change', () => {
                competencies = checkbox.checked ? [...competencies, item.id] : competencies.filter(id => id !== item.id);
                cmpInput.value = JSON.stringify(competencies);
                restoreCompetencyFocus = item.id;
                comparison = replacement = '';
                refresh();
            });
            caption.append(checkbox, element('strong', [item.title, item.rank, cmpLabels[item.group]].filter(Boolean).join(' · ')));
            card.append(caption);
            if (item.description) card.append(element('p', item.description));
            if ((checked && item.reason) || (!checked && reason)) card.append(element('small', checked ? item.reason : reason));
            group.append(card);
        });
        if (data.grants.length) {
            const list = element('ul');
            data.grants.forEach(item => list.append(element('li', item.title + ' · ' + item.rank)));
            cmpCards.prepend(element('h4', cmpLabels.grant), list);
        }
        if (data.previous?.length) {
            const list = element('ul');
            data.previous.forEach(item => list.append(element('li', item.title + ' · ' + item.rank)));
            cmpCards.prepend(element('h4', cmpLabels.previous), list);
        }
        filterCards();
        if (restoreCompetencyFocus && (cmpRoot.contains(document.activeElement) || document.activeElement === document.body)) {
            const restore = cmpCards.querySelector('[data-restore-focus]:not(:disabled)');
            if (restore) restore.focus();
            else if (!searchLabel.hidden) filter.focus();
        }
        restoreCompetencyFocus = undefined;
    }

    function renderConfirmation(confirmation) {
        if (!workflow) return;
        if (!confirmation) {
            if (!lastData?.starting?.error && !lastData?.error) preview.append(element('p', workflow.selection_required));
            return;
        }
        const panel = element('section');
        panel.className = 'af-spec-card';
        Object.keys(confirmation.remaining).forEach(group => {
            const remaining = confirmation.remaining[group];
            const used = confirmation.used[group];
            if (used + remaining > 0) panel.append(element('p', cmpLabels[group] + ' · '
                + labels.count.replace('{count}', used).replace('{limit}', used + remaining)
                + ' · ' + workflow.remaining.replace('{count}', remaining)));
        });
        if (!correction && Object.values(confirmation.remaining).some(count => count > 0)) {
            panel.append(element('p', workflow.quota_loss));
        }
        let reason;
        if (correction) {
            reason = element('textarea');
            reason.maxLength = 500;
            reason.rows = 3;
            const label = element('label', workflow.reason);
            label.append(reason);
            panel.append(label);
        }
        const acknowledge = element('input');
        acknowledge.type = 'checkbox';
        const consent = element('label');
        consent.append(acknowledge, correction ? workflow.acknowledge_correction : workflow.acknowledge);
        const commit = button(confirmation.mode === 'manual' ? workflow.send
            : correction ? workflow.correct : workflow.confirm, async () => {
            if (saving || !acknowledge.checked || (reason && !reason.value.trim())) return;
            saving = true;
            form.querySelectorAll('input:not([type="hidden"]),textarea,button').forEach(control => {
                if (!control.disabled) {
                    control.disabled = true;
                    control.dataset.cwfDisabled = '1';
                }
            });
            status.textContent = workflow.sending;
            try {
                const body = new URLSearchParams({
                    tid: root.dataset.tid, my_post_key: token?.value || '', starting: cmpInput.value,
                    workflow_action: correction ? 'correct' : 'submit', revision: confirmation.revision,
                    acknowledgement: '1', permit: confirmation.permit, reason: reason?.value || '',
                });
                const response = await fetch(root.dataset.write, {method:'POST', body, credentials:'same-origin'});
                const result = await response.json();
                if (!response.ok) {
                    status.textContent = result.error || labels.network;
                    status.append(' ', button(labels.retry, refresh));
                    return;
                }
                status.textContent = result.message;
                location.reload();
            } catch {
                status.textContent = labels.network;
                status.append(' ', button(labels.retry, refresh));
            } finally {
                saving = false;
                for (const control of form.querySelectorAll('[data-cwf-disabled]')) {
                    delete control.dataset.cwfDisabled;
                    control.disabled = false;
                }
            }
        });
        const update = () => { commit.disabled = !acknowledge.checked || !!reason && !reason.value.trim(); };
        acknowledge.addEventListener('change', update);
        reason?.addEventListener('input', update);
        update();
        panel.append(consent, commit);
        preview.append(panel);
    }

    function render(data) {
        lastData = data;
        const current = new Map(data.items.map(item => [item.id, item]));
        status.textContent = data.error || (data.limit ? labels.count.replace('{count}', selected.length)
            .replace('{limit}', data.limit) : labels.no_options);
        renderCompetencies(data.starting);
        options?.replaceChildren();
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
            options?.append(card);
        });
        preview.replaceChildren();
        review.replaceChildren(element('h3', labels.review));
        renderPreview(data.preview, preview, labels.preview);
        renderPreview(data.preview, review, labels.preview);
        renderConfirmation(data.confirmation);
        if (data.error || data.starting?.error) review.append(element('p', data.error || data.starting.error));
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
        if (saving) return;
        clearTimeout(timer);
        request?.abort();
        const version = ++revision;
        status.textContent = labels.loading;
        if (cmpStatus) cmpStatus.textContent = labels.loading;
        preview.replaceChildren();
        review.replaceChildren(element('p', labels.loading));
        timer = setTimeout(async () => {
            request = new AbortController();
            const body = new URLSearchParams({
                fid: root.dataset.fid, tid: root.dataset.tid, field: root.dataset.field,
                my_post_key: token?.value || '', compare: comparison, replace: replacement,
            });
            if (input) body.set(input.name, input.value);
            if (cmpInput) body.set(cmpInput.name, cmpInput.value);
            if (legacySheet) body.set('legacy_sheet', legacySheet);
            if (correction) body.set('correction', '1');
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
    const disclosure = legacySheet ? root.closest('details') : null;
    if (disclosure && !disclosure.open) {
        const loadOnOpen = () => {
            if (!disclosure.open) return;
            disclosure.removeEventListener('toggle', loadOnOpen);
            refresh();
        };
        disclosure.addEventListener('toggle', loadOnOpen);
    } else {
        refresh();
    }
})();
