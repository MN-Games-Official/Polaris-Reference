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
    body {
      --plyr-blue: #00d4ff;
      --plyr-dark: #0a101e;
    }
    html, body { background-color: #090e1a !important; }

    .fancy-gradient {
      background: linear-gradient(135deg, #101528 55%, #191e37 95%);
    }
    .dashboard-side {
      min-height: 90vh;
      background: linear-gradient(180deg, rgba(0,212,255,0.04), rgba(91,108,255,0.02) 55%, transparent 100%);
      box-shadow: 0 3px 40px 0 #03213511;
      border-right: 1px solid rgba(255,255,255,0.05);
    }
    .dashboard-nav-link.active, .dashboard-nav-link:hover {
      background: linear-gradient(90deg,rgba(0,212,255,0.13),rgba(91,108,255,0.06));
      color: #00d4ff;
      font-weight: 600;
    }
    .card-section {
      background: linear-gradient(120deg, #141a2b 60%, #1b2034 100%);
      border: 1px solid #20253a;
      border-radius: 16px;
      box-shadow: 0 2px 30px 0 #03213511;
      margin-bottom: 2.5rem;
    }
    .section-header {
      font-family: "Playfair Display", serif;
      font-size: 1.85rem;
      font-weight: 700;
      color: #00d4ff;
    }
    .stat-card { background: #0d121f; padding: 2rem; border-radius: 16px; }
    .stat-header { font-size: 1rem; font-weight: 600; color: #9acafa; margin-bottom: .3rem;}
    .stat-value { font-size: 2.4rem; color: #fff; font-weight: 900; }
    .stat-sub { color:#8fb1e2; font-size:.89rem; }
    .table-sm th, .table-sm td { font-size: .92rem; }
    .apicard-actions button { transition: background .15s, color .15s; }
    .apicard-actions button:hover { background: #101e34; color: #00d4ff; }
    .apicard-row.selected { box-shadow: 0 0 0 2px #00d4ff; border-radius: .7rem; }
    .timeline-dot { width:1.25rem; height:1.25rem; border-radius:999px;
      background: linear-gradient(180deg, #00d4ff 60%, #5b6cff 100%);
      align-items:center; justify-content:center; color:#0a101e; display: flex; font-weight: bold; font-size: 1.1rem;
      box-shadow:0 1px 6px rgba(0,212,255,0.25);
    }
    .timeline { border-left:2.5px solid #1e2640; margin-left:1.1rem; padding-left:1.85rem; }
    .timeline .timeline-item { margin-bottom:2.4rem; position:relative; }
    .timeline .timeline-dot { position:absolute; left:-2.35rem; }
    .glass { background: linear-gradient(120deg,rgba(255,255,255,0.03),rgba(0,212,255,0.01)); border: 1px solid rgba(255,255,255,0.045); box-shadow: 0 4px 28px 0 #03213522; }
    .section-divider { border: 0; border-top: 1px solid #222c47; margin: 2.2rem 0; }
    /* API Key Table enhancements */
    .api-key-table th,
    .api-key-table td {
      vertical-align: middle !important;
    }
    .api-key-legend span {
      display: flex;
      align-items: center;
      gap: 0.45em;
      margin-right: 1.2em;
    }
    /* Custom modal improvements */
    .key-modal-box {
      background: linear-gradient(120deg,#172444,#20274d 88%);
      border: 1.5px solid #014b66;
      border-radius: 1.25rem;
      box-shadow: 0 12px 55px 0 rgba(16,196,232,0.08),0 2px 16px 0 #253d46ad;
      min-width:325px; max-width:99vw;
      padding:2.2em 2.3em 1.6em 2.3em;
      color:#daf6ff;
    }
    .key-badge {
      font-family: ui-monospace,monospace;
      background: #001d32;
      color: #daf6ff;
      border-radius: 0.5rem;
      padding: 1.1rem 0.8rem;
      font-size: 1.19rem;
      letter-spacing: .62px;
      word-break: break-all;
      margin: 1.3em auto 1em auto;
      text-align:center;
      max-width: 100%;
      border: 1px solid #008fff70;
      box-shadow: 0 1px 20px #00e1ff23;
      user-select: all;
      transition: box-shadow .13s, background .13s;
    }
    .key-modal-actions {
      display: flex; justify-content: center; gap: 1rem; margin-top:1.3em;
    }
    .key-modal-actions button {
      padding: 0.7em 1.6em;
      border-radius: 999px;
      background: linear-gradient(90deg, #00d4ff 60%, #5b6cff 100%);
      color: #191e31;
      font-weight: 700;
      font-size: .98em;
      border: none;
      outline: none;
      transition: box-shadow .11s;
    }
    .key-modal-actions button:hover {
      box-shadow: 0 4px 16px #00e1ff24;
      color: #10182c;
    }
    @media (max-width: 900px) {
      .sidecol { display:none; }
      .maincol { grid-column: span 12 / span 12; }
    }
    ::-webkit-scrollbar { width: 8px; background: #181f30 }
    ::-webkit-scrollbar-thumb { background: #222c47; border-radius: 4px; }
  </style>
</head>
<body class="fancy-gradient min-h-screen font-inter text-gray-100">
  <nav class="w-full px-2 py-4 flex items-center justify-between shadow-sm sticky top-0 z-40" style="background: rgba(12,18,35,0.87); backdrop-filter: blur(11px);">
    <div class="flex items-center gap-4">
      <svg class="w-8 h-8 text-cyan-400" fill="none" viewBox="0 0 32 32"><circle cx="16" cy="16" r="14" stroke="currentColor" stroke-width="2"/><circle cx="16" cy="16" r="6" fill="#00d4ff"/><line x1="16" y1="2" x2="16" y2="8" stroke="#00d4ff" stroke-width="1.5"/><line x1="16" y1="24" x2="16" y2="30" stroke="#00d4ff" stroke-width="1.5"/><line x1="2" y1="16" x2="8" y2="16" stroke="#00d4ff" stroke-width="1.5"/><line x1="24" y1="16" x2="30" y2="16" stroke="#00d4ff" stroke-width="1.5"/></svg>
      <span class="section-header text-2xl">PolarisONE Dashboard</span>
    </div>
    <div class="flex gap-3">
      <a href="/builder.html" class="px-5 py-2 font-medium rounded-lg bg-gradient-to-r from-cyan-400 to-indigo-500 text-gray-900 shadow">Open Builder</a>
      <a href="/auth/logout.php" class="px-5 py-2 font-medium rounded-lg bg-gray-800 hover:bg-gray-700">Sign out</a>
    </div>
  </nav>

  <div class="container mx-auto px-4 py-8">
    <div class="grid grid-cols-12 gap-8">
      <!-- Sidebar -->
      <aside class="sidecol col-span-3 dashboard-side p-7 flex flex-col rounded-3xl shadow-xl">
        <div class="flex flex-col items-center text-center mb-10">
          <div class="w-18 h-18 rounded-full mb-2 text-3xl font-bold flex items-center justify-center glass" style="width:4.75rem;height:4.75rem;font-size:2rem;">
            <?= strtoupper(substr($user['username'],0,2)) ?>
          </div>
          <div class="font-bold text-lg"><?=htmlspecialchars($user['username'])?></div>
          <div class="text-xs text-gray-400"><?=htmlspecialchars($user['email'])?></div>
          <div class="mt-2 flex items-center gap-2 justify-center">
            <span class="<?= $user['is_verified'] ? 'text-green-400' : 'text-orange-300' ?> text-xs">
              <?= $user['is_verified'] ? 'Verified' : 'Not verified' ?>
            </span>
            <span class="bg-gray-700 text-xs px-2 py-1 rounded"><?='User #'.$user['id']?></span>
          </div>
        </div>
        <div class="flex-1">
          <nav>
            <a href="#" class="dashboard-nav-link block px-4 py-3 rounded mb-2 active" data-tab="dashboard"><span>🏠</span> Overview</a>
            <a href="#" class="dashboard-nav-link block px-4 py-3 rounded mb-2" data-tab="apps"><span>📝</span> Application Centers</a>
            <a href="#" class="dashboard-nav-link block px-4 py-3 rounded mb-2" data-tab="ranking"><span>🏅</span> Ranking Centers</a>
            <a href="#" class="dashboard-nav-link block px-4 py-3 rounded mb-2" data-tab="training"><span>🤖</span> AI Training</a>
            <a href="#" class="dashboard-nav-link block px-4 py-3 rounded mb-2" data-tab="support"><span>💬</span> Customer Support</a>
            <a class="block px-4 py-3 rounded mb-2 text-gray-600 cursor-not-allowed" title="Coming soon!"><span>📊</span> Analytics</a>
            <a class="block px-4 py-3 rounded mb-2 text-gray-600 cursor-not-allowed" title="Coming soon!"><span>🛡️</span> AI Moderation</a>
          </nav>
        </div>
        <div class="mt-12 text-xs text-center text-gray-500">
          Member since <?=date('M Y', strtotime($user['created_at']))?>
        </div>
      </aside>
      <!-- Main -->
      <main class="maincol col-span-9">
        <div id="tab-dashboard" class="tab-section">
          <section class="mb-8">
            <div class="grid grid-cols-1 md:grid-cols-3 gap-6">
              <div class="stat-card">
                <div class="stat-header">My Application Centers</div>
                <div class="stat-value">4</div>
                <div class="stat-sub">Total created</div>
              </div>
              <div class="stat-card">
                <div class="stat-header">Submissions Processed</div>
                <div class="stat-value">43</div>
                <div class="stat-sub">This month</div>
              </div>
              <div class="stat-card">
                <div class="stat-header">API Usage</div>
                <div class="stat-value">824</div>
                <div class="stat-sub">Requests</div>
              </div>
            </div>
          </section>

          <section class="mb-10">
            <div class="section-header mb-3">Activity Timeline</div>
            <div class="timeline">
              <div class="timeline-item flex items-start">
                <div class="timeline-dot"><span>📝</span></div>
                <div>
                  <div class="font-semibold text-white">Created "Staff Application"</div>
                  <div class="text-xs text-gray-400">Nov 30, 2025 • 11:36 AM</div>
                </div>
              </div>
              <div class="timeline-item flex items-start">
                <div class="timeline-dot">🪪</div>
                <div>
                  <div class="font-semibold text-white">Logged in</div>
                  <div class="text-xs text-gray-400">Nov 29, 2025 • 11:02 PM</div>
                </div>
              </div>
              <div class="timeline-item flex items-start">
                <div class="timeline-dot">🔐</div>
                <div>
                  <div class="font-semibold text-white">API Key generated</div>
                  <div class="text-xs text-gray-400">Nov 29, 2025 • 8:54 PM</div>
                </div>
              </div>
            </div>
          </section>
        </div>
        <div id="tab-apps" class="tab-section hidden">
          <section class="mb-10">
            <div class="section-header mb-3">Application Centers</div>
            <div class="flex items-center gap-3 mb-5">
              <a href="/builder.html" class="px-4 py-2 font-medium rounded-lg bg-gradient-to-r from-cyan-400 to-indigo-500 text-gray-900 shadow">Create New</a>
              <button class="px-4 py-2 rounded-lg bg-gray-700 text-gray-200">Import from JSON</button>
            </div>
            <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-5">
              <div class="bg-gray-900 p-6 rounded-xl shadow flex flex-col justify-between">
                <div>
                  <h4 class="font-bold text-lg text-white">Staff Application</h4>
                  <div class="text-xs text-gray-400 mt-1">Open • 17 submissions • Last edited 2 days ago</div>
                </div>
                <div class="mt-4 flex gap-2">
                  <a href="#" class="px-3 py-2 rounded bg-cyan-600 text-gray-900">Manage</a>
                  <a href="#" class="px-3 py-2 rounded bg-gray-700 text-gray-200">Preview</a>
                </div>
              </div>
              <div class="bg-gray-900 p-6 rounded-xl shadow flex flex-col justify-between">
                <div>
                  <h4 class="font-bold text-lg text-white">Moderator App</h4>
                  <div class="text-xs text-gray-400 mt-1">Closed • 14 submissions • Last edited 1 week ago</div>
                </div>
                <div class="mt-4 flex gap-2">
                  <a href="#" class="px-3 py-2 rounded bg-cyan-600 text-gray-900">Manage</a>
                  <a href="#" class="px-3 py-2 rounded bg-gray-700 text-gray-200">Preview</a>
                </div>
              </div>
            </div>
          </section>
        </div>

        <div id="tab-ranking" class="tab-section hidden">
          <section class="mb-10">
            <div class="section-header mb-3">Ranking Centers</div>
            <div class="bg-gray-900 p-7 rounded-xl">
              <div class="flex flex-col md:flex-row items-center gap-4 justify-between mb-4">
                <div>
                  <div class="font-bold text-xl text-white">Promotion Pathways</div>
                  <div class="text-xs text-gray-400 mt-1">Automate ranking across your Roblox group using custom paths and conditions.</div>
                </div>
                <button class="bg-gradient-to-r from-cyan-400 to-indigo-500 px-5 py-2 rounded-lg text-gray-900">Configure</button>
              </div>
              <div class="h-1 w-full bg-gradient-to-r from-cyan-500 to-indigo-400 rounded mb-4"></div>
              <ul class="list-outside list-disc ml-8 text-gray-300 space-y-2">
                <li>Automated promotion for top performers</li>
                <li>Custom rules & triggers (playtime, quiz, activity)</li>
                <li>Manual override with audit log</li>
              </ul>
            </div>
          </section>
        </div>
        <div id="tab-training" class="tab-section hidden">
          <section class="mb-10">
            <div class="section-header mb-3">AI Training</div>
            <div class="bg-gray-900 rounded-xl p-8">
              <h4 class="font-bold mb-2 text-white">Training Modules</h4>
              <p class="text-gray-400 mb-4">No custom modules yet. Start by importing a dataset or generating one using Polaris AI.</p>
              <button class="px-4 py-2 rounded bg-cyan-500 text-gray-900 font-medium">Import Dataset</button>
            </div>
          </section>
        </div>
        <div id="tab-support" class="tab-section hidden">
          <section class="mb-10">
            <div class="section-header mb-4">Customer Support</div>
            <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
              <div class="bg-gray-900 p-6 rounded-xl shadow">
                <h4 class="font-bold mb-1">Open Tickets</h4>
                <p class="text-sm text-gray-400">No open tickets 🎉</p>
              </div>
              <div class="bg-gray-900 p-6 rounded-xl shadow">
                <h4 class="font-bold mb-1">FAQs</h4>
                <ul class="mt-2 list-disc ml-6 text-gray-400 text-sm">
                  <li>How do I reset my API key?</li>
                  <li>Can I invite staff members?</li>
                </ul>
              </div>
            </div>
          </section>
        </div>
        <!-- API keys section -->
        <section class="card-section px-8 py-7">
          <div class="flex items-center flex-wrap gap-3 justify-between mb-8">
            <div>
              <h3 class="text-2xl font-bold text-cyan-400 mb-1">API Keys & Integrations</h3>
              <div class="text-gray-400 text-base">
                <span class="block mb-1">Manage access for scripts, bots, and automation securely.</span>
                <span class="block text-xs text-cyan-300">Generate, name, rotate, revoke. See usage, copy, and key status instantly.</span>
              </div>
            </div>
            <button id="generate-key" class="px-5 py-2 rounded-full bg-gradient-to-tr from-cyan-400 to-indigo-500 text-gray-900 hover:scale-105 transition font-semibold shadow">+ Generate API Key</button>
          </div>
          <div class="rounded-2xl overflow-x-auto border border-[#19334d] shadow-lg bg-[#131a2a] mb-4">
            <table class="min-w-full api-key-table">
              <thead class="text-left text-gray-300 bg-[#172030]">
                <tr>
                  <th class="px-6 py-4 w-1/5 font-semibold uppercase tracking-wide text-xs">Key Name</th>
                  <th class="px-6 py-4 w-1/5 font-semibold uppercase tracking-wide text-xs">Created</th>
                  <th class="px-6 py-4 w-1/7 font-semibold uppercase tracking-wide text-xs">Status</th>
                  <th class="px-6 py-4 w-1/6 font-semibold uppercase tracking-wide text-xs">Last Used</th>
                  <th class="px-6 py-4 w-1/5 font-semibold uppercase tracking-wide text-xs text-center">Actions</th>
                </tr>
              </thead>
              <tbody id="keys-grid" class="divide-y divide-[#232b43]">
                <?php if (empty($api_keys)): ?>
                <tr>
                  <td colspan="5" class="py-10 text-center text-gray-500">No API keys yet.<br><span class="text-cyan-400">Create your first key!</span></td>
                </tr>
                <?php else: foreach ($api_keys as $k): ?>
                <tr class="apicard-row hover:bg-[#1c2538] transition" data-id="<?=htmlspecialchars($k['id'])?>">
                  <td class="pl-6 pr-2 py-5 align-middle">
                    <div class="flex items-center gap-3">
                      <div class="rounded bg-cyan-900/20 w-8 h-8 text-cyan-200 font-bold text-xs grid place-items-center"><?=htmlspecialchars(strtoupper(substr($k['name'],0,2)))?></div>
                      <span class="font-medium text-base text-white"><?=htmlspecialchars($k['name'])?></span>
                    </div>
                  </td>
                  <td class="px-6 py-5 align-middle"><?=htmlspecialchars(date('Y-m-d', strtotime($k['created_at'])))?></td>
                  <td class="px-6 py-5 align-middle">
                      <?php if ($k['revoked']): ?>
                        <span class="inline-block px-2 py-1 rounded bg-red-700/60 text-red-300 font-bold text-xs">Revoked</span>
                      <?php else: ?>
                        <span class="inline-block px-2 py-1 rounded bg-green-600/30 text-green-300 font-bold text-xs">Active</span>
                      <?php endif; ?>
                  </td>
                  <td class="px-6 py-5 align-middle">
                    <?php if ($k['last_used_at']): ?>
                      <span class="text-cyan-200"><?=htmlspecialchars(date('Y-m-d', strtotime($k['last_used_at'])))?></span>
                    <?php else: ?>
                      <span class="text-gray-500">Never</span>
                    <?php endif; ?>
                  </td>
                  <td class="px-6 py-5 align-middle text-center">
                    <?php if (!$k['revoked']): ?>
                      <div class="apicard-actions flex items-center gap-2 justify-center">
                        <button class="reveal-key px-3 py-2 bg-cyan-900/50 hover:bg-cyan-800 text-cyan-200 rounded-lg font-semibold text-xs" data-id="<?=htmlspecialchars($k['id'])?>">Reveal</button>
                        <button class="rotate-key px-3 py-2 bg-indigo-900/50 hover:bg-indigo-800 text-indigo-200 rounded-lg font-semibold text-xs" data-id="<?=htmlspecialchars($k['id'])?>">Rotate</button>
                        <button class="revoke-key px-3 py-2 bg-red-900/50 hover:bg-red-800 text-red-200 rounded-lg font-semibold text-xs" data-id="<?=htmlspecialchars($k['id'])?>">Revoke</button>
                      </div>
                    <?php else: ?>
                      <span class="text-gray-500 text-xs">Revoked</span>
                    <?php endif; ?>
                  </td>
                </tr>
                <?php endforeach; endif; ?>
              </tbody>
            </table>
          </div>

          <div class="api-key-legend flex flex-wrap items-center gap-3 pt-4 text-xs text-gray-400">
            <span><span class="rounded-full w-[11px] h-[11px] bg-green-400 inline-block"></span>Active</span>
            <span><span class="rounded-full w-[11px] h-[11px] bg-red-500 inline-block"></span>Revoked</span>
            <span>Max API keys: <b class="text-cyan-300">10</b></span>
            <span>Length: 256 chars</span>
          </div>
        </section>
        <!-- Roblox API Key section -->
        <section class="card-section px-8 py-7">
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
        </section>
      </main>
    </div>
  </div>
  <!-- ----------- MODAL (KEY REVEAL/GENERATE) ----------- -->
  <div id="modal-root" class="fixed inset-0 hidden items-center justify-center z-50">
    <div id="modal-back" class="absolute inset-0 bg-black/70"></div>
    <div id="modal" class="relative key-modal-box z-10 hidden flex flex-col items-center">
      <div class="flex items-center justify-between w-full mb-1">
        <h4 id="modal-title" class="text-lg font-semibold">API Key</h4>
        <button id="modal-close" class="text-gray-400 hover:text-white" style="font-size:1.55em;">✕</button>
      </div>
      <div id="modal-body" class="w-full my-3 text-base text-cyan-100"></div>
      <div id="modal-key-content"></div>
      <div class="key-modal-actions" id="modal-actions"></div>
    </div>
  </div>
  <div id="toast-container" class="fixed right-6 bottom-6 flex flex-col gap-3 z-60"></div>
<script>
const CSRF_TOKEN = <?= json_encode($csrf_token) ?>;
</script>
<script src="/auth/js/dashboard.js"></script>
<script>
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