<?php
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/../mailer.php';
session_start();

$pdo = get_pdo();
$uid = isset($_GET['uid']) ? (int)$_GET['uid'] : 0;
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $uid = (int)($_POST['uid'] ?? 0);
    $code_entered = trim($_POST['code_raw'] ?? '');
    if (!$uid || !$code_entered) { $error = 'Invalid request.'; }
    else {
        $stmt = $pdo->prepare("SELECT id, verify_code_hash, verify_code_expires, username FROM users WHERE id = :id LIMIT 1");
        $stmt->execute([':id' => $uid]);
        $u = $stmt->fetch();
        if (!$u) $error = 'Account not found.';
        else {
            if (strtotime($u['verify_code_expires']) < time()) $error = 'Code expired, request a new verification email.';
            else if (!password_verify($code_entered, $u['verify_code_hash'])) $error = 'Invalid code.';
            else {
                $upd = $pdo->prepare("UPDATE users SET is_verified = 1, verify_code_hash = NULL, verify_code_expires = NULL WHERE id = :id");
                $upd->execute([':id' => $uid]);
                $_SESSION['user_id'] = $uid;
                session_regenerate_id(true);
                header('Location: /auth/dashboard.php');
                exit;
            }
        }
    }
}
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8" />
  <title>Verify — <?=htmlspecialchars(APP_NAME)?></title>
  <meta name="viewport" content="width=device-width,initial-scale=1" />
  <script src="https://cdn.tailwindcss.com"></script>
  <style>
    .code-input { width:3.8rem; height:4.5rem; text-align:center; font-size:1.5rem; border-radius:10px; }
  </style>
</head>
<body class="min-h-screen bg-gradient-to-b from-gray-900 to-gray-800 flex items-center justify-center p-6">
  <div class="w-full max-w-3xl grid md:grid-cols-2 gap-6">
    <div class="bg-gray-800 rounded-2xl p-8 shadow-xl">
      <div class="text-center">
        <h1 class="text-2xl font-semibold">Verify your account</h1>
        <p class="text-gray-300 mt-1">Enter the 6-character code we emailed to you (Example: <span class="font-mono">CatTop</span>).</p>
      </div>

      <?php if (!empty($error)): ?>
        <div class="mt-4 text-red-400 p-3 bg-red-950/10 rounded"><?=htmlspecialchars($error)?></div>
      <?php endif; ?>

      <form id="verify-form" method="post" class="mt-6" aria-labelledby="verify-heading">
        <input type="hidden" name="uid" value="<?=htmlspecialchars($uid)?>">
        <div class="flex items-center justify-center gap-3" role="group" aria-label="Verification code">
          <input name="c0" maxlength="1" inputmode="text" aria-label="code digit 1" class="code-input bg-gray-900 border border-gray-700 text-white" required>
          <input name="c1" maxlength="1" inputmode="text" aria-label="code digit 2" class="code-input bg-gray-900 border border-gray-700 text-white" required>
          <input name="c2" maxlength="1" inputmode="text" aria-label="code digit 3" class="code-input bg-gray-900 border border-gray-700 text-white" required>
          <input name="c3" maxlength="1" inputmode="text" aria-label="code digit 4" class="code-input bg-gray-900 border border-gray-700 text-white" required>
          <input name="c4" maxlength="1" inputmode="text" aria-label="code digit 5" class="code-input bg-gray-900 border border-gray-700 text-white" required>
          <input name="c5" maxlength="1" inputmode="text" aria-label="code digit 6" class="code-input bg-gray-900 border border-gray-700 text-white" required>
        </div>

        <input type="hidden" name="code_raw" id="code_raw">
        <div class="mt-6 flex items-center gap-3 justify-center">
          <button type="submit" class="px-4 py-2 rounded-full bg-gradient-to-r from-cyan-400 to-indigo-500 text-gray-900 font-semibold">Verify account</button>
          <button id="resend" type="button" class="text-sm text-cyan-300 underline">Resend code</button>
          <div id="resend-status" class="text-sm text-gray-400 ml-4" aria-live="polite"></div>
        </div>
      </form>
    </div>

    <aside class="bg-gray-900/20 rounded-2xl p-6">
      <h3 class="text-lg font-semibold">What to expect</h3>
      <ul class="mt-3 text-sm text-gray-300 list-disc list-inside space-y-2">
        <li>You should receive an email with a 6-character alphanumeric code within a few minutes.</li>
        <li>Codes expire after one hour for security.</li>
        <li>If you still don't receive it, check spam or allowlist our sending address.</li>
      </ul>

      <div class="mt-4">
        <h4 class="font-semibold">Need help?</h4>
        <p class="text-sm text-gray-300 mt-2">If the code isn't working or you can't access your email, contact <a href="/helpdesk/" class="text-cyan-300 underline">support</a> and include the account email or username.</p>
      </div>

      <div class="mt-4 text-sm text-gray-400">
        <strong>Security note:</strong>
        <div>Never share verification codes. We will never ask for your password via email.</div>
      </div>
    </aside>

<script>
(function(){
  const inputs = Array.from(document.querySelectorAll('input[name^="c"]'));
  inputs.forEach((el,i) => {
    el.addEventListener('input', function(){
      this.value = this.value.toUpperCase().replace(/[^A-Z0-9]/g,'').slice(0,1);
      if (this.value && i < inputs.length-1) inputs[i+1].focus();
    });
    el.addEventListener('keydown', function(e){
      if (e.key === 'Backspace' && !this.value && i > 0) inputs[i-1].focus();
    });
    el.addEventListener('paste', function(e){
      e.preventDefault();
      const paste = (e.clipboardData || window.clipboardData).getData('text').replace(/\s+/g,'').slice(0,6).toUpperCase();
      if (!paste) return;
      for (let k=0;k<inputs.length;k++) inputs[k].value = paste[k] || '';
    });
  });

  document.getElementById('verify-form').addEventListener('submit', function(e){
    const code = inputs.map(x => x.value || '').join('');
    document.getElementById('code_raw').value = code;
  });

  // Resend with cooldown and friendly UI
  const resendBtn = document.getElementById('resend');
  const status = document.getElementById('resend-status');
  let cooldown = 0;
  resendBtn?.addEventListener('click', async () => {
    if (cooldown > 0) return;
    resendBtn.disabled = true;
    status.textContent = 'Sending...';
    try {
      const res = await fetch('/auth/resend_verify.php?uid=<?=urlencode($uid)?>', { method: 'POST' });
      const j = await res.json();
      status.textContent = j.message || 'Sent';
      cooldown = 60;
      resendBtn.textContent = `Resend (${cooldown}s)`;
      const t = setInterval(()=>{
        cooldown--;
        resendBtn.textContent = cooldown ? `Resend (${cooldown}s)` : 'Resend code';
        if (cooldown <= 0) { clearInterval(t); resendBtn.disabled = false; status.textContent = ''; }
      },1000);
    } catch(e){
      status.textContent = 'Error sending';
      resendBtn.disabled = false;
    }
  });
})();
</script>
</body>
</html>