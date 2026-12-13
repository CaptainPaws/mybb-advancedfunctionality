'use strict';

const headerForm = document.querySelector('.atf-acp-header');
if (headerForm) {
  headerForm.querySelectorAll('[data-atf-delete]').forEach(button => {
    const checkbox = button.nextElementSibling.querySelector('input[type="checkbox"]');
    button.hidden = false;
    button.nextElementSibling.hidden = true;
    function update() {
      button.textContent = checkbox.checked ? 'Отменить удаление' : 'Удалить';
      button.setAttribute('aria-pressed', String(checkbox.checked));
      button.closest('.atf-acp-link').classList.toggle('atf-acp-link--removed', checkbox.checked);
    }
    button.addEventListener('click', () => { checkbox.checked = !checkbox.checked; update(); });
    update();
  });
  headerForm.addEventListener('click', event => {
    const control = event.target.closest('[data-atf-move]');
    if (!control) return;
    const row = control.closest('.atf-acp-link');
    const savedRows = Array.from(headerForm.querySelectorAll('.atf-acp-link:has([data-atf-move])'));
    const index = savedRows.indexOf(row);
    const other = savedRows[index + Number(control.dataset.atfMove)];
    if (!other) return;
    if (control.dataset.atfMove === '-1') other.before(row);
    else other.after(row);
    headerForm.querySelectorAll('.atf-acp-link input[name$="[order]"]').forEach((order, position) => {
      order.value = String((position + 1) * 10);
    });
    control.focus();
  });

  const save = headerForm.querySelector('[data-fastnews-header-save]');
  const status = headerForm.querySelector('[data-fastnews-header-status]');
  const progress = headerForm.querySelector('[data-atf-drop] progress');
  const fileStatus = headerForm.querySelector('[data-atf-file-status]');
  headerForm.addEventListener('submit', async event => {
    if (event.defaultPrevented) return;
    if (save.disabled) {
      event.preventDefault();
      return;
    }
    if (event.submitter?.value === 'preview') return;
    event.preventDefault();

    const data = new FormData(headerForm);
    data.set('af_fastnews_header_async', '1');
    save.disabled = true;
    status.hidden = false;
    status.textContent = 'Сохранение черновика…';
    try {
      const response = await fetch(headerForm.action, {method:'POST', body:data});
      const result = new DOMParser().parseFromString(await response.text(), 'text/html');
      if (response.ok && result.querySelector('[data-fastnews-header-saved]')) {
        window.location.assign(headerForm.action.split('#')[0]);
        return;
      }
      const errors = Array.from(result.querySelectorAll('[data-fastnews-header-error]'), item => item.textContent);
      status.textContent = errors.join(' ') || (response.status === 413
        ? 'Сервер отклонил размер запроса. Выберите файл меньшего размера.'
        : 'Сохранение не подтверждено. Проверьте сеанс ACP и повторите попытку.');
    } catch {
      status.textContent = 'Связь с сервером прервана. Сохранение не подтверждено.';
    }
    save.disabled = false;
    if (progress && !progress.hidden) {
      progress.hidden = true;
      fileStatus.textContent = 'Выбранный файл остался в форме.';
    }
  });

}
