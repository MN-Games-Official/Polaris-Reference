<?php
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);
require_once __DIR__ . '/config.php';
if (session_status() !== PHP_SESSION_ACTIVE) session_start();
$csrf = bin2hex(random_bytes(16));
$_SESSION[CSRF_SESSION_KEY] = $csrf;
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8" />
  <title>Sign in — <?=htmlspecialchars(APP_NAME)?></title>
  <meta name="viewport" content="width=device-width,initial-scale=1" />
  <script src="https://cdn.tailwindcss.com"></script>
  <style>
    body { background: linear-gradient(180deg,#071428,#0b1220); color: #e6eef8 }
    .floating-label { position: absolute; left: 14px; top: 12px; pointer-events: none; transition: transform .12s ease, font-size .12s ease; }
    .field { position: relative }
    .field input:focus + .floating-label, .field input:not(:placeholder-shown) + .floating-label { transform: translateY(-22px); font-size:12px }
    .auth-card { background: rgba(15,23,42,.5); border-radius: 12px; padding: 24px }
  </style>
</head>
<body class="min-h-screen flex items-center justify-center p-6">
  <main class="w-full max-w-4xl grid lg:grid-cols-12 gap-8">
    <div class="hidden lg:flex lg:col-span-5 glass rounded-2xl p-10 flex-col justify-between">
      <div>
        <div class="flex items-center gap-3">
          <div class="w-12 h-12 bg-gradient-to-tr from-cyan-400 to-indigo-500 rounded-full flex items-center justify-center text-gray-900 text-xl font-extrabold">PN</div>
          <div>
            <div class="brand text-2xl font-bold"><?=htmlspecialchars(APP_NAME)?></div>
            <div class="text-gray-300 text-sm">Intelligent management for Roblox communities</div>
          </div>
        </div>

        <h2 class="text-3xl text-white font-semibold mt-8">Welcome back</h2>
        <p class="text-gray-300 mt-2">Sign in to manage your application centers, ranks, and AI tools.</p>
      </div>

      <div class="text-sm text-gray-400">
        <div>New? <a href="signup.php" class="text-cyan-300 underline">Create an account</a></div>
      </div>
    </div>

    <div class="col-span-12 lg:col-span-7">
      <div class="auth-card auth-hero mx-auto max-w-xl" data-entrance>
      <div class="text-center">
        <h1 class="text-3xl font-semibold">Sign in to your account</h1>
        <p class="text-gray-400 mt-2">Access your dashboard, manage apps, and control promotions.</p>
      </div>

        <form action="/auth/auth-login.php" method="post" class="mt-6 space-y-4">
        <input type="hidden" name="csrf" value="<?=htmlspecialchars($csrf)?>">
        <div class="field">
          <input required name="identifier" id="identifier" type="text" class="mt-6 w-full px-4 py-3 rounded-lg bg-gray-800 border border-gray-700 text-white" placeholder=" " aria-label="Email or username">
          <label class="floating-label">Email or username</label>
        </div>

        <div class="field">
          <div class="relative">
            <input required name="password" id="password" type="password" class="mt-6 w-full px-4 py-3 pr-28 rounded-lg bg-gray-800 border border-gray-700 text-white" placeholder=" " aria-label="Password">
            <label class="floating-label">Password</label>
            <button type="button" id="pw-toggle" class="absolute right-2 top-2/4 -translate-y-2/4 px-3 py-1 text-xs rounded bg-gray-700 text-gray-200">Show</button>
          </div>
        </div>

        <div class="flex items-center justify-between">
          <label class="flex items-center gap-2 text-sm text-gray-300">
            <input type="checkbox" name="remember" class="h-4 w-4 rounded bg-gray-700" />
            Remember me
          </label>
          <a href="/auth/password_reset_request.php" class="text-sm text-cyan-300 underline">Forgot password?</a>
        </div>

        <div>
          <button type="submit" class="w-full px-4 py-3 rounded-full bg-gradient-to-r from-cyan-400 to-indigo-500 text-gray-900 font-semibold">Sign in</button>
        </div>

        <div class="text-center text-sm text-gray-400">
          <span>Don't have an account? </span><a href="/signup.php" class="text-cyan-300 underline">Create one</a>
        </div>
        </form>
        <!-- Security tips panel -->
        <div class="mt-6 bg-gray-900/30 p-4 rounded text-sm text-gray-300">
          <div class="font-semibold text-center">Security tips</div>
          <ul class="mt-2 list-disc list-inside text-xs text-gray-400">
            <li>Use a unique, strong password — passphrases are recommended.</li>
            <li>Enable two-factor auth in account settings after signing in.</li>
            <li>Use distinct admin accounts for staff and reviewers.</li>
          </ul>
        </div>
      </div>
    </div>
  </main>

  <script>
    // Toggle password visibility
    document.getElementById('pw-toggle')?.addEventListener('click', function(){
      const pw = document.getElementById('password');
      if (!pw) return;
      if (pw.type === 'password') { pw.type = 'text'; this.textContent = 'Hide'; }
      else { pw.type = 'password'; this.textContent = 'Show'; }
    });
  </script>
</body>
</html>


