<?php
require_once __DIR__ . '/db.php';
session_start();

$pdo = get_pdo();
$error = ''; $success = '';
if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $token = $_GET['token'] ?? '';
    $uid = (int)($_GET['uid'] ?? 0);
    if (!$token || !$uid) { $error = 'Invalid reset link.'; }
} else {
    $token = $_POST['token'] ?? '';
    $uid = (int)($_POST['uid'] ?? 0);
    $pw = $_POST['password'] ?? '';
    if (!$token || !$uid || strlen($pw) < 8) { $error = 'Invalid input.'; }
    else {
        $stmt = $pdo->prepare("SELECT id, token_hash, expires_at FROM password_resets WHERE user_id = :uid ORDER BY created_at DESC LIMIT 10");
        $stmt->execute([':uid' => $uid]);
        $rows = $stmt->fetchAll();
        $valid = false;
        foreach ($rows as $r) {
            if (strtotime($r['expires_at']) < time()) continue;
            if (password_verify($token, $r['token_hash'])) { $valid = true; break; }
        }
        if (!$valid) $error = 'Invalid or expired token.';
        else {
            $algo = defined('PASSWORD_ARGON2ID') ? PASSWORD_ARGON2ID : PASSWORD_DEFAULT;
            $hash = password_hash($pw, $algo);
            $pdo->prepare("UPDATE users SET password_hash = :h WHERE id = :id")->execute([':h'=>$hash,':id'=>$uid]);
            $pdo->prepare("DELETE FROM password_resets WHERE user_id = :uid")->execute([':uid'=>$uid]);
            $success = 'Password updated. You may now sign in.';
        }
    }
}
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8" />
  <title>Set new password — <?=htmlspecialchars(APP_NAME)?></title>
  <meta name="viewport" content="width=device-width,initial-scale=1" />
  <script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="min-h-screen bg-gradient-to-b from-gray-900 to-gray-800 flex items-center justify-center p-6">
  <div class="w-full max-w-md bg-gray-800 rounded-2xl p-8 shadow-xl">
    <h1 class="text-2xl font-semibold">Set a new password</h1>
    <p class="text-gray-300 mt-1">Choose a strong password for your account.</p>

    <?php if ($error): ?>
      <div class="mt-4 text-red-400"><?=htmlspecialchars($error)?></div>
    <?php endif; ?>

    <?php if ($success): ?>
      <div class="mt-6 text-green-400"><?=htmlspecialchars($success)?></div>
      <div class="mt-4"><a href="/login.php" class="text-cyan-300 underline">Sign in</a></div>
    <?php else: ?>
      <form class="mt-6" method="post">
        <input type="hidden" name="token" value="<?=htmlspecialchars($token ?? '')?>">
        <input type="hidden" name="uid" value="<?=htmlspecialchars($uid ?? '')?>">
        <label class="text-sm text-gray-300">New password</label>
        <input name="password" type="password" minlength="8" required class="mt-1 w-full px-4 py-3 rounded-lg bg-gray-900 border border-gray-700 text-white" placeholder="At least 8 characters">
        <div class="mt-6 flex items-center justify-between">
          <a href="/login.php" class="text-sm text-gray-400">Back to sign in</a>
          <button type="submit" class="px-4 py-2 rounded-full bg-gradient-to-r from-cyan-400 to-indigo-500 text-gray-900 font-semibold">Set password</button>
        </div>
      </form>
    <?php endif; ?>
  </div>
</body>
</html>