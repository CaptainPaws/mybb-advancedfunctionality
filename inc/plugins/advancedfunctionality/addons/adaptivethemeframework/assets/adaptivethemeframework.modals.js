(function () {
  'use strict';
  if (window.AFModalHost) return;
  var providerRoots = [
    '#af_aas_modal', '#af_aam_modal', '#af-wanted-modal-host', '#af-kb-modal-host',
    '#af-character-sheet-modal-host', '[data-afcs-modal]', '[data-af-apui-modal]',
    '[data-af-shop-modal]', '[data-af-balance-modal]', '.af-wanted-modal-backdrop',
    '.af-atf-kb-modal-backdrop', '.af-kb-chip-modal', '.af-kb-insert',
    '[data-af-kb-status-modal]', '.af-inv-support-modal'
  ];
  var providerSelector = providerRoots.join(',');
  var shellSelector = '.atf-modal-dialog, #af_aas_modal > .af-aas-dialog, #af_aam_modal > .af-aam-dialog, #af-am-user-drawer';
  var personalSelector = '[data-af-apui-modal], [data-afcs-modal], #af-character-sheet-modal-host';
  var mounted = Object.create(null);

  function host() { return document.getElementById('atf-global-modal-host'); }

  function decorateShell(shell) {
    if (!document.body.classList.contains('atf-active') || shell.closest(personalSelector)) return;
    var role = shell.id === 'af-am-user-drawer' ? 'drawer' : 'modal';
    var template = document.getElementById('atf-' + role + '-frame-template');
    if (!template || !template.content.firstElementChild
        || shell.querySelector(':scope > .atf-frame, :scope > [data-atf-frame-role]')) return;
    shell.prepend(template.content.cloneNode(true));
    shell.classList.add('atf-modal-framed');
  }

  function decorateWithin(node) {
    if (node.matches(shellSelector)) decorateShell(node);
    Array.prototype.forEach.call(node.querySelectorAll(shellSelector), decorateShell);
    var dialogs = '[role="dialog"][aria-modal="true"]';
    function markSurface(dialog) {
      if (dialog.closest(personalSelector) || (!dialog.matches(shellSelector) && !dialog.closest(providerSelector))) return;
      if (!dialog.matches(shellSelector)) dialog.classList.add('atf-provider-dialog');
      var contract = host()?.dataset.atfDialogContract;
      if (contract && !dialog.dataset.atfComponent) {
        dialog.dataset.atfComponent = contract;
        dialog.dataset.atfSharedComponent = 'atf.studio.panel';
        dialog.dataset.atfSize = 'default';
        dialog.dataset.atfState = 'default';
      }
    }
    if (node.matches(dialogs)) markSurface(node);
    node.querySelectorAll(dialogs).forEach(markSurface);
  }

  function mount(root) {
    var target = host();
    if (!target || !root || root.nodeType !== 1) return root;
    if (root.matches('#af_aas_modal, #af_aam_modal')) root.classList.remove('modal');
    var identity = providerRoots.find(function (selector) { return root.matches(selector); });
    if (identity) {
      var previous = mounted[identity];
      if (previous && previous !== root && previous.isConnected) {
        root.remove();
        return previous;
      }
      mounted[identity] = root;
    }
    if (root.parentNode !== target) target.appendChild(root);
    decorateWithin(root);
    window.ATF?.components?.refresh(root,'modal');
    return root;
  }

  // Providers retain content, actions and lifecycle ownership.
  window.AFModalHost = { get: host, mount: mount,
    isProvider: function (node) { return node.matches(providerSelector); } };

  function mountCandidate(node) {
    if (!node || node.nodeType !== 1) return;
    var target = host();
    // Ignore observer records caused by our own move into the canonical host.
    if (!target || node === target || node.matches('.atf-frame, [data-atf-frame-role]')) return;
    if (node.parentNode !== target) {
      if (node.matches(providerSelector)) mount(node);
      Array.prototype.forEach.call(node.querySelectorAll(providerSelector), mount);
    }
    decorateWithin(node);
  }

  function canonicalize() {
    Array.prototype.forEach.call(document.querySelectorAll(providerSelector), mount);
    decorateWithin(document.body);
  }

  function ready() {
    canonicalize();
    if (window.MutationObserver && host()) {
      new MutationObserver(function (records) {
        records.forEach(function (record) {
          Array.prototype.forEach.call(record.addedNodes || [], mountCandidate);
        });
      }).observe(document.body, { childList: true, subtree: true });
    }
  }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', ready);
  else ready();
}());
