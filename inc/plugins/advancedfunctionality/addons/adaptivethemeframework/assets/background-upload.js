'use strict';

function afAtfBindBackgroundUpload(form, onChange) {
  const drop = form.querySelector('[data-atf-drop]');
  if (!drop) return;
  const messages = JSON.parse(drop.dataset.atfUploadMessages || '{}');
  const file = drop.querySelector('input[type="file"]');
  if (!file || file.disabled) return;
  const clear = drop.querySelector('[data-atf-cancel-file]');
  const status = drop.querySelector('[data-atf-file-status]');
  const progress = drop.querySelector('progress');
  const limit = Number(drop.dataset.atfUploadLimit);
  let localImage = '';
  let pendingImage = '';
  function clearLocalImage() {
    if (pendingImage) URL.revokeObjectURL(pendingImage);
    if (localImage) URL.revokeObjectURL(localImage);
    pendingImage = '';
    localImage = '';
  }

  function rejectFile(message) {
    clearLocalImage();
    file.value = '';
    clear.hidden = true;
    status.textContent = message;
    onChange(localImage);
  }

  function selectFile() {
    clearLocalImage();
    const selected = file.files[0];
    if (!selected) {
      rejectFile('');
      return;
    }
    if (selected.size > limit) {
      rejectFile(messages.limit || '');
      return;
    }
    if (selected.type && !file.accept.split(',').includes(selected.type)) {
      rejectFile(messages.format || '');
      return;
    }

    clear.hidden = false;
    status.textContent = messages.prepare || '';
    const url = URL.createObjectURL(selected);
    pendingImage = url;
    const image = new Image();
    image.onload = () => {
      if (pendingImage !== url) return;
      const {naturalWidth:width, naturalHeight:height} = image;
      if (Math.max(width, height) > 4096 || width * height > 12000000) {
        rejectFile(messages.dimensions || '');
        return;
      }
      pendingImage = '';
      localImage = url;
      status.textContent = selected.name + ' · ' + width + ' × ' + height + ' px · ' + (selected.size / 1024).toFixed(1) + ' ' + (messages.kb || '');
      onChange(localImage);
    };
    image.onerror = () => {
      if (pendingImage === url) rejectFile(messages.read || '');
    };
    image.src = url;
  }

  file.addEventListener('change', selectFile);
  clear.addEventListener('click', () => rejectFile(messages.cancelled || ''));
  drop.addEventListener('dragover', event => {
    event.preventDefault();
    drop.classList.add('atf-acp-bg-drop--active');
  });
  drop.addEventListener('dragleave', event => {
    if (!drop.contains(event.relatedTarget)) drop.classList.remove('atf-acp-bg-drop--active');
  });
  drop.addEventListener('drop', event => {
    event.preventDefault();
    drop.classList.remove('atf-acp-bg-drop--active');
    const files = event.dataTransfer.files;
    if (files.length !== 1) {
      rejectFile(messages.one || '');
      return;
    }
    try {
      file.files = files;
    } catch {
      rejectFile(messages.no_drop || '');
      return;
    }
    selectFile();
  });
  form.addEventListener('submit', event => {
    if (pendingImage) {
      event.preventDefault();
      status.textContent = messages.wait || '';
    } else if (file.files.length) {
      progress.hidden = false;
      status.textContent = messages.processing || '';
    }
  });
  window.addEventListener('pageshow', () => { progress.hidden = true; });
}
