'use strict';

const atfRegistryReportKey = 'af-atf-last-save-report';

function atfRememberRegistryReport(root) {
  const report = root.querySelector('[data-atf-save-report] pre');
  if (!report) return;
  try {
    sessionStorage.setItem(atfRegistryReportKey, report.textContent.slice(0, 10000));
  } catch {
    // The current response can still display the report.
  }
}

atfRememberRegistryReport(document);
const lastRegistryReport = document.querySelector('[data-atf-last-report]');
if (lastRegistryReport) {
  try {
    const report = sessionStorage.getItem(atfRegistryReportKey);
    if (report) {
      lastRegistryReport.querySelector('pre').textContent = report;
      lastRegistryReport.hidden = false;
    }
  } catch {
    // Session storage may be disabled by the browser.
  }
}

document.addEventListener('click', async event => {
  const button = event.target.closest('[data-atf-copy-report]');
  if (!button) return;
  const report = button.closest('details').querySelector('pre');
  try {
    await navigator.clipboard.writeText(report.textContent);
    button.textContent = 'Скопировано';
  } catch {
    const range = document.createRange();
    range.selectNodeContents(report);
    const selection = window.getSelection();
    selection.removeAllRanges();
    selection.addRange(range);
    button.textContent = 'Текст выделен для копирования';
  }
});

function atfShowRegistryReport(form, result) {
  atfRememberRegistryReport(result);
  const report = result.querySelector('[data-atf-save-report]');
  if (!report) return;
  const previous = form.previousElementSibling;
  const safeReport = document.createElement('details');
  safeReport.className = 'af-acp-panel';
  safeReport.open = true;
  safeReport.dataset.atfSaveReport = '';
  const summary = document.createElement('summary');
  summary.textContent = 'Отчёт операции сохранения';
  const text = document.createElement('pre');
  text.textContent = report.querySelector('pre').textContent;
  const copy = document.createElement('button');
  copy.type = 'button';
  copy.dataset.atfCopyReport = '';
  copy.textContent = 'Копировать отчёт';
  safeReport.append(summary, text, copy);
  if (previous?.matches('[data-atf-save-report]')) previous.replaceWith(safeReport);
  else form.before(safeReport);
}

const atfPresetForm = document.querySelector('[data-atf-constructor]');
if (atfPresetForm) {
  const status = atfPresetForm.querySelector('[data-atf-registry-status]');
  const button = atfPresetForm.querySelector('button[type="submit"]');
  atfPresetForm.addEventListener('submit', async event => {
    if (event.defaultPrevented || !atfPresetForm.elements.atf_trace.checked) return;
    event.preventDefault();
    if (button.disabled) return;
    const data = new FormData(atfPresetForm);
    data.set('atf_registry_async', '1');
    button.disabled = true;
    status.hidden = false;
    status.textContent = 'Сохранение пресета…';
    try {
      const response = await fetch(atfPresetForm.action, {method:'POST', body:data});
      const result = new DOMParser().parseFromString(await response.text(), 'text/html');
      atfShowRegistryReport(atfPresetForm, result);
      const saved = result.querySelector('[data-atf-bg-saved]');
      if (response.ok && saved) {
        window.location.assign(saved.dataset.atfBgSaved);
        return;
      }
      status.textContent = result.querySelector('[data-atf-bg-save-error]')?.textContent
        || 'Обработчик не подтвердил сохранение. Проверьте сессию ACP.';
    } catch {
      status.textContent = 'Сервер не подтвердил сохранение. Проверьте библиотеку перед повторной попыткой.';
    }
    button.disabled = false;
  });
}
