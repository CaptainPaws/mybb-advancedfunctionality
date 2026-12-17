'use strict';

for (const copy of document.querySelectorAll('[data-afn-diagnostic-copy]')) {
  const button = copy.querySelector('button');
  const text = copy.querySelector('textarea');
  const status = copy.querySelector('[role=status]');
  button.hidden = false;
  text.hidden = !copy.hasAttribute('data-keep-visible');
  button.addEventListener('click', async () => {
    try {
      await navigator.clipboard.writeText(text.value);
      status.textContent = copy.dataset.copied;
    } catch {
      text.hidden = false;
      text.focus();
      text.select();
      status.textContent = copy.dataset.select;
    }
  });
}
