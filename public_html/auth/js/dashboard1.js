// Enhanced API key GUI interactions and alignment for dashboard.php
// - Uses /auth/api.php endpoints (generate_key, reveal_key_once, rotate_key, revoke_key, save_roblox, delete_roblox)
// - Requires CSRF_TOKEN global (set in dashboard.php)
// - Provides in-panel details, modals, copy/download helpers and search/filter

(function () {
  // Helpers
  const $ = s => document.querySelector(s);
  const $$ = s => Array.from(document.querySelectorAll(s));
  const apiUrl = '/auth/api.php';

  function toast(msg, tone = 'info', timeout = 4500) {
    const root = document.getElementById('toast-container');
    const el = document.createElement('div');
    el.style.background = 'linear-gradient(180deg, rgba(6,10,15,0.9), rgba(8,12,22,0.9))';
    el.style.color = '#e6eef8';
    el.style.padding = '10px 14px';
    el.style.borderRadius = '10px';
    el.style.boxShadow = '0 10px 30px rgba(2,6,23,0.6)';
    el.style.border = '1px solid rgba(255,255,255,0.02)';
    el.textContent = msg;
    root.appendChild(el);
    setTimeout(()=>el.remove(), timeout);
  }

  async function post(payload) {
    try {
      const res = await fetch(apiUrl, {
        method: 'POST',
        headers: {
          'Content-Type': 'application/json',
          'X-CSRF-Token': CSRF_TOKEN
        },
        body: JSON.stringify(payload)
      });
      return await res.json();
    } catch (e) {
      return { ok:false, error: 'Network error' };
    }
  }

  // Modal helpers
  const modalRoot = $('#modal-root');
  const modalEl = $('#modal');
  const modalBody = $('#modal-body');
  const modalTitle = $('#modal-title');
  const modalPrimary = $('#modal-primary');
  const modalCancel = $('#modal-cancel');
  const modalClose = $('#modal-close');

  function openModal(title, innerHtml, primaryText = 'OK', primaryCb = null, showCancel = true) {
    modalTitle.textContent = title;
    modalBody.innerHTML = innerHtml;
    modalPrimary.textContent = primaryText;
    modalPrimary.onclick = async () => {
      if (primaryCb) {
        modalPrimary.disabled = true;
        try { await primaryCb(); } catch (e) { console.error(e); }
        modalPrimary.disabled = false;
      }
    };
    modalCancel.style.display = showCancel ? 'inline-block' : 'none';
    modalRoot.classList.remove('hidden');
    modalEl.classList.remove('hidden');
  }
  function closeModal() { modalRoot.classList.add('hidden'); modalEl.classList.add('hidden'); modalBody.innerHTML = ''; }

  modalClose.addEventListener('click', closeModal);
  modalCancel.addEventListener('click', closeModal);
  document.getElementById('modal-back')?.addEventListener('click', closeModal);

  // State
  let selectedKeyId = null;
  let lastShownRaw = null;

  // Helpers to update detail panel
  function clearDetail() {
    $('#detail-title').textContent = 'Key details';
    $('#detail-sub').textContent = 'Select a key from the list to see details';
    $('#detail-name').textContent = '—';
    $('#detail-created').textContent = '—';
    $('#detail-lastused').textContent = '—';
    $('#detail-raw').textContent = 'Click "Reveal" or "Rotate" to show a raw key here.';
    $('#detail-reveal').disabled = true;
    $('#detail-revoke').disabled = true;
    $('#detail-rotate').disabled = true;
    $('#copy-last').disabled = true;
  }

  function setDetailFromElement(el) {
    selectedKeyId = el.dataset.id;
    const name = el.dataset.name;
    const created = el.dataset.created;
    const lastused = el.dataset.lastused;
    const revoked = el.dataset.revoked === '1';
    $('#detail-title').textContent = `Key: ${name}`;
    $('#detail-sub').textContent = revoked ? 'Status: revoked' : 'Status: active';
    $('#detail-name').textContent = name;
    $('#detail-created').textContent = created;
    $('#detail-lastused').textContent = lastused || 'Never';
    $('#detail-raw').textContent = 'Click Reveal to display raw key here (one-time).';
    $('#detail-reveal').disabled = revoked;
    $('#detail-rotate').disabled = revoked;
    $('#detail-revoke').disabled = revoked;
    $('#copy-last').disabled = !lastShownRaw;
    // Visual selection
    $$('.api-item').forEach(x => x.classList.remove('selected'));
    el.classList.add('selected');
  }

  // Wire list selection
  $$('#api-list .api-item').forEach(item => {
    item.addEventListener('click', e => {
      // Avoid selecting when clicking action buttons
      if (e.target.closest('button')) return;
      setDetailFromElement(item);
    });
  });

  // Search & filter
  $('#api-search')?.addEventListener('input', function () {
    const q = this.value.trim().toLowerCase();
    $$('#api-list .api-item').forEach(it => {
      const name = (it.dataset.name || '').toLowerCase();
      const id = it.dataset.id || '';
      if (!q || name.includes(q) || id.includes(q)) it.style.display = ''; else it.style.display = 'none';
    });
  });
  $('#api-filter')?.addEventListener('change', function(){
    const v = this.value;
    $$('#api-list .api-item').forEach(it=>{
      const revoked = it.dataset.revoked === '1';
      if (v === 'all') it.style.display = '';
      else if (v === 'active') it.style.display = revoked ? 'none' : '';
      else if (v === 'revoked') it.style.display = revoked ? '' : 'none';
    });
  });

  // Create new key (modal flow)
  $('#create-key-btn')?.addEventListener('click', () => {
    openModal('Create API Key', `
      <div style="display:flex;flex-direction:column;gap:8px">
        <label class="inline-muted">Key name</label>
        <input id="new-key-name" class="input" placeholder="My integration, CI runner..." />
        <label class="inline-muted">Optional note</label>
        <input id="new-key-note" class="input" placeholder="Where will you use it?" />
        <div class="inline-muted" style="font-size:12px">This key will be displayed once. Copy and store it securely.</div>
      </div>
    `, 'Create', async () => {
      const name = document.getElementById('new-key-name').value.trim();
      if (!name) { toast('Please provide a name'); return; }
      const res = await post({ action: 'generate_key', name });
      if (!res.ok) { toast(res.error || 'Failed to create key'); return; }
      // show created key
      const key = res.plain_key;
      lastShownRaw = key;
      openModal('API Key created', `<div class="kbd" style="white-space:pre-wrap;word-break:break-all;background:#071428;padding:10px;border-radius:8px;">${key}</div><div style="margin-top:8px" class="inline-muted">This is the only time the raw key is shown.</div>`, 'Done', () => {
        closeModal();
        // append new key row client-side for immediate visibility (best-effort)
        const list = document.getElementById('api-list');
        const tr = document.createElement('div');
        tr.className = 'api-item';
        tr.dataset.id = res.id;
        tr.dataset.name = name;
        tr.dataset.created = new Date().toISOString().slice(0,19).replace('T',' ');
        tr.dataset.lastused = '';
        tr.dataset.revoked = '0';
        tr.innerHTML = `<div class="api-meta"><div style="display:flex;align-items:center;gap:10px"><div class="pill kbd">${name.slice(0,16)}</div><div><strong>${name}</strong></div></div><div class="inline-muted">Created just now • Never used</div></div><div class="api-actions"><button class="btn btn-ghost reveal-key" data-id="${res.id}">Reveal</button><button class="btn btn-ghost rotate-key" data-id="${res.id}">Rotate</button><button class="btn btn-danger revoke-key" data-id="${res.id}">Revoke</button></div>`;
        list.prepend(tr);
        tr.addEventListener('click', ()=>setDetailFromElement(tr));
        toast('API key created. Copy it now if you have not already.');
      }, false);
    });
  });

  // Detail panel actions
  $('#detail-reveal')?.addEventListener('click', async () => {
    if (!selectedKeyId) { toast('Select a key first'); return; }
    const res = await post({ action: 'reveal_key_once', id: selectedKeyId });
    if (!res.ok) { toast(res.error || 'Reveal failed'); return; }
    lastShownRaw = res.plain_key;
    $('#detail-raw').textContent = res.plain_key;
    $('#copy-last').disabled = false;
    toast('Key revealed. Copy or download now.');
  });

  $('#detail-rotate')?.addEventListener('click', async () => {
    if (!selectedKeyId) { toast('Select a key first'); return; }
    openConfirm('Rotate API Key', 'Rotate will replace the existing key and invalidate the old one. Continue?', async () => {
      const res = await post({ action: 'rotate_key', id: selectedKeyId });
      if (!res.ok) { toast(res.error || 'Rotate failed'); return; }
      lastShownRaw = res.plain_key;
      $('#detail-raw').textContent = res.plain_key;
      $('#copy-last').disabled = false;
      const row = document.querySelector(`.api-item[data-id="${selectedKeyId}"]`);
      if (row) row.dataset.created = new Date().toISOString().slice(0,19).replace('T',' ');
      toast('Key rotated. Copy new key now.');
    });
  });

  $('#detail-revoke')?.addEventListener('click', async () => {
    if (!selectedKeyId) { toast('Select a key first'); return; }
    openConfirm('Revoke API Key', 'Revoking will immediately invalidate this key. This cannot be undone. Continue?', async () => {
      const res = await post({ action: 'revoke_key', id: selectedKeyId });
      if (!res.ok) { toast(res.error || 'Revoke failed'); return; }
      const row = document.querySelector(`.api-item[data-id="${selectedKeyId}"]`);
      if (row) {
        row.classList.add('revoked');
        row.dataset.revoked = '1';
        row.querySelectorAll('.btn').forEach(b => b.remove());
      }
      $('#detail-sub').textContent = 'Status: revoked';
      $('#detail-revoke').disabled = true;
      $('#detail-reveal').disabled = true;
      $('#detail-rotate').disabled = true;
      toast('Key revoked.');
    });
  });

  // Copy last shown key
  $('#copy-last')?.addEventListener('click', () => {
    if (!lastShownRaw) { toast('No key to copy'); return; }
    navigator.clipboard.writeText(lastShownRaw).then(()=>toast('Copied to clipboard'));
  });

  // Inline create (secondary)
  $('#new-key-inline')?.addEventListener('click', () => $('#create-key-btn').click());

  // Delegate list buttons (reveal/rotate/revoke)
  document.addEventListener('click', async (e) => {
    const reveal = e.target.closest('.reveal-key');
    const rotate = e.target.closest('.rotate-key');
    const revoke = e.target.closest('.revoke-key');
    if (reveal) {
      const id = reveal.dataset.id;
      const row = document.querySelector(`.api-item[data-id="${id}"]`);
      if (row) setDetailFromElement(row);
      const res = await post({ action: 'reveal_key_once', id });
      if (!res.ok) { toast(res.error || 'Reveal failed'); return; }
      lastShownRaw = res.plain_key;
      $('#detail-raw').textContent = res.plain_key;
      $('#copy-last').disabled = false;
      toast('Key revealed.');
    } else if (rotate) {
      const id = rotate.dataset.id;
      const row = document.querySelector(`.api-item[data-id="${id}"]`);
      if (row) setDetailFromElement(row);
      openConfirm('Rotate API Key', 'Rotate will replace the existing key and invalidate the old one. Continue?', async () => {
        const res = await post({ action: 'rotate_key', id });
        if (!res.ok) { toast(res.error || 'Rotate failed'); return; }
        lastShownRaw = res.plain_key;
        $('#detail-raw').textContent = res.plain_key;
        $('#copy-last').disabled = false;
        const row2 = document.querySelector(`.api-item[data-id="${id}"]`);
        if (row2) row2.dataset.created = new Date().toISOString().slice(0,19).replace('T',' ');
        toast('Key rotated. Copy the new key now.');
      });
    } else if (revoke) {
      const id = revoke.dataset.id;
      const row = document.querySelector(`.api-item[data-id="${id}"]`);
      if (row) setDetailFromElement(row);
      openConfirm('Revoke API Key', 'Revoking will immediately invalidate this key. This cannot be undone. Continue?', async () => {
        const res = await post({ action: 'revoke_key', id });
        if (!res.ok) { toast(res.error || 'Revoke failed'); return; }
        const row2 = document.querySelector(`.api-item[data-id="${id}"]`);
        if (row2) {
          row2.classList.add('revoked');
          row2.dataset.revoked = '1';
          row2.querySelectorAll('.btn').forEach(b => b.remove());
        }
        $('#detail-sub').textContent = 'Status: revoked';
        $('#detail-reveal').disabled = true;
        $('#detail-rotate').disabled = true;
        $('#detail-revoke').disabled = true;
        toast('Key revoked.');
      });
    }
  });

  // Confirm modal helper
  function openConfirm(title, msg, cb) {
    openModal(title, `<div style="padding:6px 0">${msg}</div>`, 'Confirm', async () => { await cb(); closeModal(); }, true);
  }

  // Export encrypted keys (client-side demo)
  $('#download-keys')?.addEventListener('click', () => {
    const rows = $$('#api-list .api-item');
    const data = rows.map(r => ({ id: r.dataset.id, name: r.dataset.name, created: r.dataset.created, revoked: r.dataset.revoked }));
    const blob = new Blob([JSON.stringify({ exported_at: new Date().toISOString(), keys: data }, null, 2)], {type:'application/json'});
    const url = URL.createObjectURL(blob);
    const a = document.createElement('a');
    a.href = url; a.download = 'api_keys_export.json'; document.body.appendChild(a); a.click(); a.remove(); URL.revokeObjectURL(url);
    toast('Export prepared (encrypted values not included in this client-side demo).');
  });

  // Add-roblox/reveal/delete flows
  $('#add-roblox')?.addEventListener('click', () => {
    openModal('Add Roblox API Key', `<div style="display:flex;flex-direction:column;gap:8px"><label class="inline-muted">Roblox Key</label><input id="roblox-key" class="input" placeholder="rbx_..." /></div>`, 'Save', async () => {
      const key = document.getElementById('roblox-key').value.trim();
      if (!key) { toast('Enter a key'); return; }
      const res = await post({ action:'save_roblox', key });
      if (!res.ok) { toast(res.error || 'Save failed'); return; }
      toast('Roblox key saved.'); closeModal(); setTimeout(()=>location.reload(),800);
    });
  });

  $('#delete-roblox')?.addEventListener('click', () => {
    openConfirm('Delete Roblox Key', 'Delete the stored Roblox API key? This cannot be undone.', async () => {
      const res = await post({ action:'delete_roblox' });
      if (!res.ok) { toast(res.error || 'Delete failed'); return; }
      toast('Roblox key deleted.'); setTimeout(()=>location.reload(),800);
    });
  });

  $('#reveal-roblox')?.addEventListener('click', () => {
    toast('Roblox key reveal is disabled for security. Use replace if you need a new key.', 'info', 7000);
  });

  // Close modal on ESC
  document.addEventListener('keydown', (e) => { if (e.key === 'Escape') closeModal(); });

  // Initialize detail panel with first key if present
  const firstItem = document.querySelector('.api-item');
  if (firstItem) {
    setDetailFromElement(firstItem);
  } else {
    clearDetail();
  }
})();