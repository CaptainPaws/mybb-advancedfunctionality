(function () {
    'use strict';

    const config = JSON.parse(document.getElementById('pss-config').textContent);

    function pluginId(row) {
        for (const anchor of row.querySelectorAll('a[href]')) {
            const url = new URL(anchor.href, document.baseURI);
            const id = url.searchParams.get('plugin');
            if (url.origin === location.origin && id && url.searchParams.get('module') === 'config-plugins') {
                return id;
            }
        }
        return '';
    }

    function shortcut(link) {
        const anchor = document.createElement('a');
        anchor.href = link.url;
        anchor.textContent = link.label;
        return anchor;
    }

    function settingsCell(cell, links) {
        if (!links.length) {
            cell.textContent = '—';
        } else if (links.length === 1) {
            cell.append(shortcut(links[0]));
        } else {
            const details = document.createElement('details');
            const summary = document.createElement('summary');
            summary.textContent = config.groups.replace('{1}', links.length);
            const list = document.createElement('ul');
            for (const link of links) {
                list.appendChild(document.createElement('li')).append(shortcut(link));
            }
            details.append(summary, list);
            cell.append(details);
        }
    }

    let first = null;
    for (const table of document.querySelectorAll('table.general')) {
        const head = table.tHead && table.tHead.rows[table.tHead.rows.length - 1];
        if (!head || !table.tBodies.length) continue;
        const rows = Array.from(table.tBodies).flatMap(body => Array.from(body.rows));
        const ids = rows.map(pluginId);
        const heading = table.previousElementSibling;
        const native = heading && head.cells.length === 2 && head.cells[1].colSpan === 2
            && config.tables.find(list => list.title === heading.textContent.trim());
        if (!ids.some(Boolean) && !native) continue;
        first ||= table;
        const title = document.createElement('th');
        title.scope = 'col';
        title.textContent = config.settings;
        head.append(title);
        rows.forEach((row, index) => {
            if (row.cells.length === 1 && row.cells[0].colSpan >= 3) {
                row.cells[0].colSpan += 1;
            } else {
                const id = ids[index] || (native && native.ids.length === rows.length ? native.ids[index] : '');
                settingsCell(row.insertCell(), Object.prototype.hasOwnProperty.call(config.links, id) ? config.links[id] : []);
            }
        });
    }

    if (first && config.routeEditor) {
        const paragraph = document.createElement('p');
        paragraph.append(shortcut({ url: config.routeEditor, label: config.routeLabel }));
        first.closest('.border_wrapper')?.before(paragraph);
    }
})();
