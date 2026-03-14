// Enhanced dashboard UI script for PolarisONE
// Handles API key modal, toast, creation, reveal, rotate, revoke, Roblox key management

(() => {
  // Utilities and modal/toast handles
  const $ = sel => document.querySelector(sel);
  const $$ = sel => Array.from(document.querySelectorAll(sel));

  function toast(msg, tone = 'info', ms = 4000) {
    const container = $('#toast-container');
    if (!container) return;
    const t = document.createElement('div');
    t.className = `toast bg-gray-800 text-white rounded p-3 shadow text-base toast-${tone}`;
    t.textContent = msg;
    container.appendChild(t);
    setTimeout(() => t.remove(), ms);
  }

  // Re-usable modal (API Key/other flows)
  const modalRoot = $('#modal-root');
  const modal = $('#modal');
  const modalTitle = $('#modal-title');
  const modalBody = $('#modal-body');
  const modalKeyContent = $('#modal-key-content');
  const modalActions = $('#modal-actions');
  const modalClose = $('#modal-close');
  const modalBack = $('#modal-back');

  function openModal({title, bodyHtml, actions=[], keyHtml='', closeOnDone}) {
    modalTitle.textContent = title || 'API Key';
    modalBody.innerHTML = bodyHtml || '';
    modalKeyContent.innerHTML = keyHtml || '';
    // Remove all action buttons
    modalActions.innerHTML = '';
    actions.forEach(act => {
      const btn = document.createElement('button');
      btn.type = 'button';
      btn.innerHTML = act.html || act.text;
      if (typeof act.onClick === 'function') btn.onclick = act.onClick;
      if (act.id) btn.id = act.id;
      btn.className = act.class || "px-4 py-2 rounded-full bg-gradient-to-r from-cyan-300 to-indigo-500 text-gray-900 font-semibold";
      modalActions.appendChild(btn);
    });
    modalRoot.classList.remove('hidden');
    modal.classList.remove('hidden');
    modalClose.onclick = closeModal;
    modalBack.onclick = closeModal;
  }
  function closeModal() {
    modalRoot.classList.add('hidden');
    modal.classList.add('hidden');
    modalKeyContent.innerHTML = '';
    modalActions.innerHTML = '';
  }

  // API helper
  async function api(payload) {
    const res = await fetch('/auth/api.php', {
      method: 'POST',
      headers: {
        'Content-Type':'application/json',
        'X-CSRF-Token': typeof CSRF_TOKEN !== 'undefined' ? CSRF_TOKEN : ''
      },
      body: JSON.stringify(payload)
    });
    return res.json();
  }

  // Generate key
  $('#generate-key')?.addEventListener('click', () => {
    openModal({
      title: 'Generate API Key',
      bodyHtml: `
        <div>
          <label class="block text-sm text-gray-300 mb-2">Give this key a name</label>
          <input id="new-key-name" class="w-full px-3 py-3 text-gray-100 rounded bg-gray-800 border border-gray-700 mb-3" maxlength="60" placeholder="e.g. CI automation, analytics bot...">
        </div>
        <div class="text-xs text-gray-400 mt-2">
          Your new API key will be shown <span class="text-cyan-300 font-semibold">once only</span>! Store it securely.
        </div>
      `,
      actions: [
        {
          text: 'Cancel',
          class: 'px-4 py-2 rounded-full bg-gray-700 text-gray-100 font-semibold',
          onClick: closeModal
        },
        {
          text: 'Generate',
          class: 'px-4 py-2 rounded-full bg-gradient-to-r from-cyan-400 to-indigo-500 text-gray-900 font-semibold',
          onClick: async function() {
            const name = $('#new-key-name').value.trim();
            if (!name || name.length < 2) {
              toast('Please provide a name for your API key','error');
              return;
            }
            this.disabled = true;
            const res = await api({ action:'generate_key', name });
            if (res.ok) {
              openModal({
                title: 'New API Key',
                bodyHtml: `<div class="mb-3 text-cyan-200 text-center">Copy this key now. You will not see it again after closing.<br></div>`,
                keyHtml: `<div class="key-badge" id="reveal-key">${res.plain_key}</div>`,
                actions: [
                  {
                    text: 'Copy',
                    class: 'px-5 py-2 rounded-full bg-gradient-to-r from-cyan-400 to-indigo-500 text-gray-900 font-semibold',
                    onClick: () => {
                      navigator.clipboard.writeText(res.plain_key).then(() => toast("Copied!"));
                    }
                  },
                  {
                    text: 'Done',
                    class: 'px-4 py-2 rounded-full bg-gray-700 text-gray-100 font-semibold',
                    onClick: () => { closeModal(); location.reload(); }
                  }
                ]
              });
            } else {
              toast(res.error || 'Failed to generate key','error');
            }
            this.disabled = false;
          }
        }
      ]
    });
  });

  // API Key Row Actions - delegated event for Reveal/Rotate/Revoke
  document.addEventListener('click', async (e) => {
    const revealBtn = e.target.closest('.reveal-key');
    const rotateBtn = e.target.closest('.rotate-key');
    const revokeBtn = e.target.closest('.revoke-key');

    // Reveal
    if (revealBtn) {
      const id = revealBtn.dataset.id;
      openModal({
        title: 'Reveal API Key',
        bodyHtml: `<div class="text-cyan-200 text-center mb-3">The API key is shown below. Copy and store it securely.</div>`,
        keyHtml: `<div class="key-badge" id="reveal-key" style="cursor:pointer;user-select:all;">••••••••••••••</div>`,
        actions: [
          {
            text: 'Show Key',
            class: 'px-5 py-2 rounded-full bg-gradient-to-r from-cyan-400 to-indigo-500 text-gray-900 font-semibold',
            onClick: async function() {
              this.disabled = true;
              const res = await api({ action:'reveal_key_once', id });
              if (res.ok) {
                $('#reveal-key').textContent = res.plain_key;
                $('#reveal-key').onclick = () => navigator.clipboard.writeText(res.plain_key).then(()=>toast('Copied!'));
                this.textContent = 'Copy';
                this.onclick = () => navigator.clipboard.writeText(res.plain_key).then(()=>toast('Copied!'));
              } else {
                toast(res.error || 'Failed to reveal','error');
                closeModal();
              }
              this.disabled = false;
            }
          },
          {
            text: 'Close',
            class: 'px-4 py-2 rounded-full bg-gray-700 text-gray-100 font-semibold',
            onClick: closeModal
          }
        ]
      });
      return;
    }

    // Rotate
    if (rotateBtn) {
      const id = rotateBtn.dataset.id;
      openModal({
        title: 'Rotate API Key',
        bodyHtml: `<div class="text-orange-100 mb-2">Rotating will invalidate the current key. Continue?</div>`,
        actions: [
          {
            text: 'Cancel',
            class: 'px-4 py-2 rounded-full bg-gray-700 text-gray-100 font-semibold',
            onClick: closeModal
          },
          {
            text: 'Rotate',
            class: 'px-4 py-2 rounded-full bg-gradient-to-r from-cyan-400 to-indigo-500 text-gray-900 font-semibold',
            onClick: async function() {
              this.disabled = true;
              const res = await api({ action:'rotate_key', id });
              if (res.ok) {
                openModal({
                  title: 'New API Key',
                  bodyHtml: `<div class="mb-3 text-cyan-200 text-center">Rotated! Copy this new key now. You will not see it again after closing.<br></div>`,
                  keyHtml: `<div class="key-badge" id="reveal-key">${res.plain_key}</div>`,
                  actions: [
                    {
                      text: 'Copy',
                      class: 'px-5 py-2 rounded-full bg-gradient-to-r from-cyan-400 to-indigo-500 text-gray-900 font-semibold',
                      onClick: () => {
                        navigator.clipboard.writeText(res.plain_key).then(() => toast("Copied!"));
                      }
                    },
                    {
                      text: 'Done',
                      class: 'px-4 py-2 rounded-full bg-gray-700 text-gray-100 font-semibold',
                      onClick: () => { closeModal(); location.reload(); }
                    }
                  ]
                });
              } else {
                toast(res.error || 'Rotation failed','error');
                closeModal();
              }
              this.disabled = false;
            }
          }
        ]
      });
      return;
    }

    // Revoke
    if (revokeBtn) {
      const id = revokeBtn.dataset.id;
      openModal({
        title: 'Revoke API Key',
        bodyHtml: `<div class="text-orange-100 mb-2">Revoking will immediately invalidate this key. This cannot be undone.</div>`,
        actions: [
          {
            text: 'Cancel',
            class: 'px-4 py-2 rounded-full bg-gray-700 text-gray-100 font-semibold',
            onClick: closeModal
          },
          {
            text: 'Revoke',
            class: 'px-4 py-2 rounded-full bg-red-600 text-white font-bold',
            onClick: async function() {
              this.disabled = true;
              const res = await api({ action:'revoke_key', id });
              if (res.ok) {
                toast('Key revoked.');
                closeModal();
                setTimeout(()=>location.reload(),500);
              } else toast(res.error || 'Error revoking','error');
              this.disabled = false;
            }
          }
        ]
      });
      return;
    }
  });

  // Roblox key actions
  $('#add-roblox')?.addEventListener('click', () => {
    openModal({
      title: 'Add Roblox API Key',
      bodyHtml: `<label class="block text-sm text-gray-300 mb-2">Roblox Key</label>
      <input id="roblox-key-input" class="w-full px-3 py-2 text-gray-100 rounded bg-gray-800 border border-gray-700" placeholder="rbx_...">`,
      actions: [
        {
          text: 'Cancel',
          class: 'px-4 py-2 rounded-full bg-gray-700 text-gray-100 font-semibold',
          onClick: closeModal
        },
        {
          text: 'Save',
          class: 'px-4 py-2 rounded-full bg-gradient-to-r from-cyan-400 to-indigo-500 text-gray-900 font-semibold',
          onClick: async function() {
            const key = $('#roblox-key-input').value.trim();
            if (!key) { toast('Enter a Roblox key','error'); return; }
            this.disabled = true;
            const res = await api({ action:'save_roblox', key });
            if (res.ok) { toast('Roblox key saved.'); closeModal(); setTimeout(()=>location.reload(),600);}
            else toast(res.error || 'Failed', 'error');
            this.disabled = false;
          }
        }
      ]
    });
  });

  $('#delete-roblox')?.addEventListener('click', () => {
    openModal({
      title: 'Delete Roblox Key',
      bodyHtml: 'Are you sure you want to delete your stored Roblox API key?<br>This cannot be undone.',
      actions: [
        {
          text: 'Cancel',
          class: 'px-4 py-2 rounded-full bg-gray-700 text-gray-100 font-semibold',
          onClick: closeModal
        },
        {
          text: 'Delete',
          class: 'px-4 py-2 rounded-full bg-red-600 text-white font-bold',
          onClick: async function() {
            this.disabled = true;
            const res = await api({ action:'delete_roblox' });
            if (res.ok) { toast('Roblox key deleted.'); closeModal(); setTimeout(()=>location.reload(),600);}
            else toast(res.error || 'Failed to delete', 'error');
            this.disabled = false;
          }
        }
      ]
    });
  });

  $('#reveal-roblox')?.addEventListener('click', () => {
    toast('Roblox key reveal is disabled for security. Use replace if you need a new key.', 'info');
  });

  // Close modal on backdrop/Esc
  modalBack.onclick = closeModal;
  document.addEventListener('keydown', (e) => { if (e.key === 'Escape') closeModal(); });

})();