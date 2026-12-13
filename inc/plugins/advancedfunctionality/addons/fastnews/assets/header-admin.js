'use strict';

const headerForm = document.querySelector('[data-af-fastnews-panel-form]');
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
}
