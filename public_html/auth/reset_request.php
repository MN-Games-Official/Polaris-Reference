  <?php
  require_once __DIR__ . '/../includes/db.php';
  require_once __DIR__ . '/../includes/auth.php';

  $msg = null;
  if ($_SERVER['REQUEST_METHOD'] === 'POST') {
      $email = filter_var(trim($_POST['email'] ?? ''), FILTER_VALIDATE_EMAIL);
      if (!$email) $msg = 'Provide a valid email.';
      else {
          $user = find_user_by_email($pdo, $email);
          if ($user) {
              $token = create_password_reset($pdo, (int)$user['id']);
              $link = sprintf('%s/auth/reset_password.php?token=%s', (isset($_SERVER['HTTPS']) ? 'https' : 'http').'://'.$_SERVER['HTTP_HOST'], $token);
              // In prod: send email via transactional provider. For demo, we print the link.
              $msg = "Password reset link generated. (Demo) Use: $link";
          } else {
              // Avoid leaking existence
              $msg = 'If that email exists we sent a reset link.';
          }
      }
  }
  ?>

  <div class="w-full max-w-md">
    <div class="auth-card auth-hero" data-entrance>
      <div class="vfx-blob" aria-hidden="true"></div>
      <h1 class="text-2xl font-bold mb-2">Reset password</h1>
      <p class="text-sm text-blue-300 mb-4">Enter your account email and we'll send a secure reset link.</p>

    <?php if ($msg): ?>
      <div class="mb-4 p-3 bg-green-900/40 rounded text-green-200"><?=$msg?></div>
    <?php endif; ?>

    <form method="post" class="space-y-4">
      <div class="field">
        <input name="email" type="email" class="mt-6 block w-full rounded-md p-3 bg-transparent border border-white/6 text-blue-100" placeholder=" " aria-label="Email">
        <label class="floating-label">Email</label>
      </div>
      <button class="px-6 py-3 bg-gradient-to-r from-cyan-400 to-violet-400 rounded-full">Send reset link</button>
    </form>
  </div>
  
```

```html name=public_html/auth/reset_password.php
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8" />
  <meta name="viewport" content="width=device-width,initial-scale=1" />
  <title>Choose a new password — PolarisONE</title>
  <script src="https://cdn.tailwindcss.com"></script>
  <style>body{background:linear-gradient(180deg,#071428,#0b1220);color:#e6eef8}</style>
</head>
<body class="min-h-screen flex items-center justify-center p-6">
  <?php
  require_once __DIR__ . '/../includes/db.php';
  require_once __DIR__ . '/../includes/auth.php';

  $token = $_GET['token'] ?? ($_POST['token'] ?? null);
  $message = null;
  $errors = [];

  if (!$token) {
      echo '<div class="p-6 text-red-300">Missing token.</div>'; exit;
  }

  $userId = validate_password_reset($pdo, $token);
  if (!$userId) {
      echo '<div class="p-6 text-red-300">Invalid or expired token.</div>'; exit;
  }

  if ($_SERVER['REQUEST_METHOD'] === 'POST') {
      $pw = $_POST['password'] ?? '';
      $pw2 = $_POST['password_confirm'] ?? '';
      if (strlen($pw) < 8) $errors[] = 'Password too short.';
      if ($pw !== $pw2) $errors[] = 'Passwords do not match.';
      if (empty($errors)) {
          $hash = password_hash($pw, PASSWORD_ARGON2ID);
          $stmt = $pdo->prepare("UPDATE users SET password_hash = :h WHERE id = :id");
          $stmt->execute([':h' => $hash, ':id' => $userId]);
          mark_reset_used($pdo, $token);
          $message = 'Password updated. You can now sign in.';
      }
  }
  ?>

  <div class="w-full max-w-md bg-transparent p-6">
    <h1 class="text-2xl font-bold mb-2">Choose a new password</h1>
    <?php if ($message): ?>
      <div class="mb-4 p-3 bg-green-900/40 rounded text-green-200"><?=$message?></div>
      <a href="/auth/login.php" class="text-blue-300">Sign in</a>
    <?php else: ?>
      <?php if ($errors): ?>
        <div class="mb-4 p-3 bg-red-900/40 rounded text-red-300"><?=htmlspecialchars(implode(', ', $errors))?></div>
      <?php endif; ?>

      <form method="post" class="space-y-4">
        <input type="hidden" name="token" value="<?=htmlspecialchars($token)?>">
        <div>
          <label class="text-sm">New password</label>
          <input name="password" type="password" class="mt-1 block w-full rounded-md p-3 bg-transparent border border-white/6 text-blue-100">
        </div>
        <div>
          <label class="text-sm">Confirm password</label>
          <input name="password_confirm" type="password" class="mt-1 block w-full rounded-md p-3 bg-transparent border border-white/6 text-blue-100">
        </div>
        <button class="px-6 py-3 bg-gradient-to-r from-cyan-400 to-violet-400 rounded-full">Save password</button>
      </form>
    <?php endif; ?>
  </div>
</body>
</html>