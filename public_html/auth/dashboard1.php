<?php
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/crypto.php';
session_start();
if (empty($_SESSION['user_id'])) {
    header('Location: /auth/login.php');
    exit;
}
$pdo = get_pdo();
$stmt = $pdo->prepare("SELECT id, email, username, is_verified, created_at FROM users WHERE id = :id LIMIT 1");
$stmt->execute([':id'=>$_SESSION['user_id']]);
$user = $stmt->fetch();
if (!$user) { header('Location: /auth/login.php'); exit; }

if (empty($_SESSION[CSRF_SESSION_KEY])) $_SESSION[CSRF_SESSION_KEY] = bin2hex(random_bytes(24));
$csrf_token = $_SESSION[CSRF_SESSION_KEY];

$keys = $pdo->prepare("SELECT id, name, created_at, revoked, last_used_at FROM api_keys WHERE user_id = :uid ORDER BY created_at DESC");
$keys->execute([':uid'=>$user['id']]);
$api_keys = $keys->fetchAll();

$rstmt = $pdo->prepare("SELECT roblox_api_encrypted FROM users WHERE id = :id");
$rstmt->execute([':id'=>$user['id']]);
$r = $rstmt->fetch();
$has_roblox = !empty($r['roblox_api_encrypted']);
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <title>Dashboard — <?=htmlspecialchars($user['username'])?> — PolarisONE</title>
  <meta name="viewport" content="width=device-width,initial-scale=1" />
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;600&family=Playfair+Display:wght@600&display=swap" rel="stylesheet">
  <script src="https://cdn.tailwindcss.com"></script>
  <style>
    :root{
      --bg-1:#090e1a;
      --panel:#0f1724;
      --muted:#94a3b8;
      --accent-start:#00d4ff;
      --accent-end:#5b6cff;
      --card-border: rgba(255,255,255,0.04);
    }
    html,body{background:linear-gradient(180deg,var(--bg-1),#07122a);color:#e6eef8;font-family:Inter,system-ui,Arial,sans-serif}
    .container-wide{max-width:1200px;margin:0 auto;padding:28px}
    .panel{background:linear-gradient(180deg,var(--panel),#071428);border:1px solid var(--card-border);border-radius:12px;padding:18px}
    .kbd { font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, "Roboto Mono", monospace; font-size:0.86rem; }
    /* API grid layout */
    .api-grid { display:grid; grid-template-columns: 1fr 420px; gap:18px; align-items:start; }
    .api-list { background:linear-gradient(180deg, rgba(255,255,255,0.01), rgba(255,255,255,0.015)); border:1px solid var(--card-border); border-radius:10px; padding:12px; }
    .api-item { display:flex; align-items:center; justify-content:space-between; gap:12px; padding:10px; border-radius:8px; transition: background .12s, transform .08s; }
    .api-item:hover{ background: rgba(255,255,255,0.02); transform:translateY(-2px); }
    .api-item.revoked{ opacity: .55; text-decoration:line-through; }
    .api-meta { display:flex; flex-direction:column; gap:2px; }
    .api-actions { display:flex; gap:8px; align-items:center; }
    .btn { padding:8px 12px; border-radius:8px; cursor:pointer; border:1px solid transparent; font-weight:600; background:transparent }
    .btn-primary { background: linear-gradient(90deg,var(--accent-start),var(--accent-end)); color:#071428; box-shadow:0 10px 30px rgba(11,17,30,0.5); }
    .btn-ghost { background:transparent; border:1px solid var(--card-border); color:var(--muted); }
    .btn-danger { background:linear-gradient(90deg,#ff6b6b,#ff4b4b); color:white }
    .searchbar { display:flex; gap:8px; align-items:center }
    .input { background:#0b1220; border:1px solid var(--card-border); padding:10px 12px; border-radius:10px; color:var(--muted); width:100%; }
    .detail-panel { border-radius:10px; padding:14px; border:1px solid var(--card-border); background:linear-gradient(180deg, rgba(255,255,255,0.01), rgba(255,255,255,0.015)); min-height:260px; }
    .detail-field { background:#071428; border:1px dashed rgba(255,255,255,0.02); padding:10px; border-radius:8px; color:var(--muted); }
    .inline-muted{ color:var(--muted); font-size:0.9rem }
    .pill { padding:6px 10px; border-radius:999px; background:rgba(255,255,255,0.02); border:1px solid rgba(255,255,255,0.02); font-weight:600 }
    .flex-col-gap { display:flex; flex-direction:column; gap:8px; }
    .scroll-y { max-height:420px; overflow:auto; padding-right:6px; }
    @media (max-width:1000px){
      .api-grid{grid-template-columns:1fr}
      .detail-panel{order:2}
    }
  </style>
</head>
<body>
  <div class="container-wide">
    <div style="display:flex;align-items:center;justify-content:space-between;gap:12px;margin-bottom:18px">
      <div>
        <h1 style="margin:0;font-family:'Playfair Display',serif;font-size:1.6rem;color:var(--accent-start)">PolarisONE</h1>
        <div class="inline-muted">Welcome back, <strong><?=htmlspecialchars($user['username'])?></strong></div>
      </div>
      <div style="display:flex;gap:8px;align-items:center">
        <a href="/builder.html" class="btn btn-ghost">Open Builder</a>
        <a href="/auth/logout.php" class="btn btn-ghost">Sign out</a>
      </div>
    </div>

    <!-- API Keys area -->
    <div class="panel">
      <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:12px">
        <div>
          <h2 style="margin:0">API Keys & Integrations</h2>
          <div class="inline-muted" style="margin-top:6px">Create, rotate, revoke and manage keys. Raw keys are shown once on creation/rotation. They are stored encrypted.</div>
        </div>
        <div style="display:flex;gap:10px;align-items:center">
          <div class="searchbar" style="min-width:340px">
            <input id="api-search" class="input" placeholder="Search keys by name or id..." />
            <select id="api-filter" class="input" style="width:140px;">
              <option value="all">All</option>
              <option value="active">Active</option>
              <option value="revoked">Revoked</option>
            </select>
          </div>
          <button id="create-key-btn" class="btn btn-primary">+ New API Key</button>
        </div>
      </div>

      <div class="api-grid">
        <!-- List -->
        <div class="api-list scroll-y" id="api-list">
          <?php if (empty($api_keys)): ?>
            <div class="inline-muted">No API keys yet. Create one with the "+ New API Key" button.</div>
          <?php else: ?>
            <?php foreach($api_keys as $k): ?>
              <div class="api-item <?php if($k['revoked']) echo 'revoked'; ?>" data-id="<?=htmlspecialchars($k['id'])?>" data-name="<?=htmlspecialchars($k['name'])?>" data-created="<?=htmlspecialchars($k['created_at'])?>" data-lastused="<?=htmlspecialchars($k['last_used_at'])?>" data-revoked="<?=($k['revoked']?1:0)?>">
                <div class="api-meta">
                  <div style="display:flex;align-items:center;gap:10px">
                    <div class="pill kbd"><?=htmlspecialchars(substr($k['name'],0,18))?></div>
                    <div><strong><?=htmlspecialchars($k['name'])?></strong></div>
                  </div>
                  <div class="inline-muted">Created <?=htmlspecialchars($k['created_at'])?> • <?= $k['last_used_at'] ? 'Last used '.$k['last_used_at'] : 'Never used' ?></div>
                </div>

                <div class="api-actions">
                  <?php if (!$k['revoked']): ?>
                    <button class="btn btn-ghost reveal-key" data-id="<?=htmlspecialchars($k['id'])?>">Reveal</button>
                    <button class="btn btn-ghost rotate-key" data-id="<?=htmlspecialchars($k['id'])?>">Rotate</button>
                    <button class="btn btn-danger revoke-key" data-id="<?=htmlspecialchars($k['id'])?>">Revoke</button>
                  <?php else: ?>
                    <div class="inline-muted">Revoked</div>
                  <?php endif; ?>
                </div>
              </div>
            <?php endforeach; ?>
          <?php endif; ?>
        </div>

        <!-- Detail panel -->
        <aside class="detail-panel" id="api-detail" aria-live="polite">
          <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:10px">
            <div>
              <h3 id="detail-title" style="margin:0">Key details</h3>
              <div class="inline-muted" id="detail-sub">Select a key from the list to see details</div>
            </div>
            <div id="detail-badges" style="display:flex;gap:8px;align-items:center"></div>
          </div>

          <div id="detail-body" class="flex-col-gap">
            <div>
              <label class="inline-muted">Name</label>
              <div id="detail-name" class="detail-field">—</div>
            </div>

            <div>
              <label class="inline-muted">Created</label>
              <div id="detail-created" class="detail-field">—</div>
            </div>

            <div>
              <label class="inline-muted">Last used</label>
              <div id="detail-lastused" class="detail-field">—</div>
            </div>

            <div>
              <label class="inline-muted">Raw key (visible only once)</label>
              <div id="detail-raw" class="detail-field kbd">Click "Reveal" or "Rotate" to show a raw key here.</div>
            </div>

            <div style="display:flex;gap:8px;justify-content:flex-end;margin-top:6px">
              <button id="detail-reveal" class="btn btn-ghost" disabled>Reveal</button>
              <button id="detail-rotate" class="btn btn-ghost" disabled>Rotate</button>
              <button id="detail-revoke" class="btn btn-danger" disabled>Revoke</button>
            </div>

            <hr class="section-divider">

            <div>
              <h4 style="margin:0 0 6px 0">Quick actions</h4>
              <div style="display:flex;gap:8px">
                <button id="copy-last" class="btn btn-ghost" disabled>Copy last key</button>
                <button id="download-keys" class="btn btn-ghost">Export (encrypted)</button>
                <button id="new-key-inline" class="btn btn-primary">Create new key</button>
              </div>
            </div>
          </div>
        </aside>
      </div>
    </div>
  </div>

  <!-- Roblox API Key section (unchanged) -->
  <div class="container-wide" style="margin-top:18px">
    <div class="panel">
      <div class="flex items-center justify-between">
        <div>
          <h3 class="text-lg font-semibold text-white">Roblox API Key</h3>
          <p class="text-gray-400 text-sm mb-2">Store or rotate your Roblox API key securely (encrypted at rest).</p>
        </div>
        <div>
          <?php if ($has_roblox): ?>
            <button id="reveal-roblox" class="px-3 py-2 rounded bg-gray-700">Reveal (once)</button>
            <button id="delete-roblox" class="px-3 py-2 rounded bg-red-600 text-white">Delete</button>
          <?php else: ?>
            <button id="add-roblox" class="px-3 py-2 rounded bg-cyan-400 text-gray-900">Add Key</button>
          <?php endif; ?>
        </div>
      </div>
    </div>
  </div>

  <!-- Modal root -->
  <div id="modal-root" class="fixed inset-0 hidden items-center justify-center z-50">
    <div id="modal-back" class="absolute inset-0 bg-black/60"></div>
    <div id="modal" class="relative panel rounded-xl p-6 w-full max-w-2xl z-10 hidden">
      <div class="flex items-center justify-between">
        <h4 id="modal-title" class="text-lg font-semibold">Modal</h4>
        <button id="modal-close" class="text-gray-400">✕</button>
      </div>
      <div id="modal-body" class="mt-4 text-sm text-gray-300"></div>
      <div class="mt-4 flex justify-end gap-3">
        <button id="modal-cancel" class="px-4 py-2 rounded bg-gray-700">Cancel</button>
        <button id="modal-primary" class="px-4 py-2 rounded bg-cyan-400 text-gray-900">OK</button>
      </div>
    </div>
  </div>

  <div id="toast-container" class="fixed right-6 bottom-6 flex flex-col gap-3 z-60"></div>

<script>
const CSRF_TOKEN = <?= json_encode($csrf_token) ?>;
</script>
<script src="/auth/js/dashboard1.js"></script>
<script>
  // Responsive & nav tab logic
  document.querySelectorAll('.dashboard-nav-link').forEach(link=>{
    link.addEventListener('click', function(e){
      e.preventDefault();
      document.querySelectorAll('.dashboard-nav-link').forEach(x=>x.classList.remove('active'));
      this.classList.add('active');
      const tabname = this.dataset.tab;
      document.querySelectorAll('.tab-section').forEach(x=>x.classList.add('hidden'));
      document.getElementById('tab-'+tabname).classList.remove('hidden');
      window.scrollTo({ top: 0, behavior: "smooth" });
    });
  });
</script>
</body>
</html>