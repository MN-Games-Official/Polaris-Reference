<?php
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/../mailer.php';
session_start();

$sent = false; $error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = filter_var($_POST['email'] ?? '', FILTER_VALIDATE_EMAIL);
    if (!$email) $error = 'Provide a valid email address.';
    else {
        $pdo = get_pdo();
        $stmt = $pdo->prepare("SELECT id, username FROM users WHERE email = :email LIMIT 1");
        $stmt->execute([':email' => $email]);
        $u = $stmt->fetch();
        if ($u) {
            $token_raw = bin2hex(random_bytes(32));
            $token_hash = password_hash($token_raw, PASSWORD_DEFAULT);
            $expires = date('Y-m-d H:i:s', time() + RESET_TOKEN_EXPIRY);
            $pdo->prepare("INSERT INTO password_resets (user_id, token_hash, expires_at) VALUES (:uid, :th, :e)")
                ->execute([':uid'=>$u['id'], ':th'=>$token_hash, ':e'=>$expires]);
            $link = (isset($_SERVER['REQUEST_SCHEME']) ? $_SERVER['REQUEST_SCHEME'] : 'https') . '://' . ($_SERVER['HTTP_HOST'] ?? '') . "/auth/password_reset.php?token=" . urlencode($token_raw) . "&uid=" . urlencode($u['id']);
            $body = "<p>Hello " . htmlspecialchars($u['username']) . ",</p><p>Reset your password: <a href=\"{$link}\">Reset password</a></p>";
            send_mail($email, $u['username'], APP_NAME . " — Password reset", $body);
        }
        $sent = true; // always show generic success
    }
}
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8" />
  <title>Reset password — <?=htmlspecialchars(APP_NAME)?></title>
  <meta name="viewport" content="width=device-width,initial-scale=1" />
  <script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="min-h-screen bg-gradient-to-b from-gray-900 to-gray-800 flex items-center justify-center p-6">
  <div class="w-full max-w-md bg-gray-800 rounded-2xl p-8 shadow-xl">
    <h1 class="text-2xl font-semibold">Reset your password</h1>
    <p class="text-gray-300 mt-1">Enter your email and we'll send a secure reset link.</p>

    <?php if ($error): ?>
      <div class="mt-4 text-red-400"><?=htmlspecialchars($error)?></div>
    <?php endif; ?>

    <?php if ($sent): ?>
        <div class="mt-6 text-green-400">If an account exists for that email, a reset link has been sent.</div>
        <div class="mt-4 text-sm text-gray-400">Check your inbox (and spam). The link is valid for one hour and can be used only once.</div>
        <div class="mt-4 text-sm text-gray-400">If you don't receive the email, wait a few minutes then try again.</div>
    <?php else: ?>
      <form class="mt-6" method="post">
        <label class="text-sm text-gray-300">Email</label>
        <input name="email" type="email" required class="mt-1 w-full px-4 py-3 rounded-lg bg-gray-900 border border-gray-700 text-white" placeholder="you@domain.com">
        <div class="mt-6 flex items-center justify-between">
          <a href="/auth/login.php" class="text-sm text-gray-400">Back to sign in</a>
          <button type="submit" class="px-4 py-2 rounded-full bg-gradient-to-r from-cyan-400 to-indigo-500 text-gray-900 font-semibold">Send reset link</button>
        </div>
      </form>
    <?php endif; ?>
    </div>
  
    <div class="mt-6 grid grid-cols-1 md:grid-cols-2 gap-4">
      <div class="bg-gray-900/20 p-4 rounded">
        <h4 class="font-semibold">What happens next</h4>
        <ul class="text-sm text-gray-300 mt-2 list-disc list-inside">
          <li>We send a one-time link that expires in one hour.</li>
          <li>Clicking the link lets you pick a new password immediately.</li>
          <li>If you didn't request this, ignore the email — no changes will be made.</li>
        </ul>
      </div>
      <div class="bg-gray-900/20 p-4 rounded">
        <h4 class="font-semibold">Security tips</h4>
        <div class="text-sm text-gray-300 mt-2">Do not share reset links. If you suspect your account was compromised, contact support and consider enabling two-factor authentication.</div>
      </div>
    </div>
  
    <!-- Extra guidance -->
    <section class="w-full max-w-md mx-auto mt-6 px-4">
      <div class="bg-gray-900/30 p-4 rounded text-sm text-gray-300">
        <h4 class="font-semibold">Security & next steps</h4>
        <p class="mt-2">Password reset links expire after one hour. If you don't see the email, check spam or allowlist our sending address. Do not share reset links.</p>
        <div class="mt-2">
          <strong>Can't access your email?</strong>
          <div class="text-gray-400 text-xs">Contact support and provide account details so we can help verify ownership.</div>
        </div>
      </div>
    </section>
  </div>
</body>
</html>

<!-- Extra guidance -->
<section class="w-full max-w-md mx-auto mt-6 px-4">
  <div class="bg-gray-900/30 p-4 rounded text-sm text-gray-300">
    <h4 class="font-semibold">Security & next steps</h4>
    <p class="mt-2">Password reset links expire after one hour. If you don't see the email, check spam or allowlist our sending address. Do not share reset links.</p>
    <div class="mt-2">
      <strong>Can't access your email?</strong>
      <div class="text-gray-400 text-xs">Contact support and provide account details so we can help verify ownership.</div>
    </div>
  </div>
</section>