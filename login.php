<?php
declare(strict_types=1);

require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/config/app.php';
require_once __DIR__ . '/helpers/auth.php';

if (is_logged_in()) {
    redirect('index.php');
}

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $username = trim($_POST['username'] ?? '');
    $password = (string)($_POST['password'] ?? '');

    if ($username === '' || $password === '') {
        $error = 'Username dan kata sandi wajib diisi.';
    } else {
        $pdo = get_pdo();
        if (attempt_login($pdo, $username, $password)) {
            set_flash('success', 'Selamat Datang!', 'Anda berhasil masuk ke sistem FutsalMate STMM.');
            redirect('index.php');
        } else {
            $error = 'Username atau kata sandi tidak valid, atau akun sedang dinonaktifkan.';
        }
    }
}

$pageTitle = 'Masuk Sistem';
include __DIR__ . '/includes/head.php';
?>
<div class="min-h-screen flex items-center justify-center p-space-lg bg-surface relative overflow-hidden">
  <div class="absolute -top-24 -right-24 w-96 h-96 bg-primary-fixed/30 rounded-full blur-3xl pointer-events-none"></div>
  <div class="absolute -bottom-24 -left-24 w-96 h-96 bg-secondary-container/40 rounded-full blur-3xl pointer-events-none"></div>

  <div class="w-full max-w-md flex flex-col gap-space-lg relative z-10">
    <?php include __DIR__ . '/includes/flash.php'; ?>

    <div class="bg-surface-container-lowest rounded-xl p-space-xl shadow-md border border-surface-variant/60 flex flex-col gap-space-lg">
      <div class="flex items-center gap-space-md">
        <div class="w-12 h-12 rounded-xl bg-primary flex items-center justify-center text-on-primary shadow-sm">
          <span class="material-symbols-outlined text-[28px]">sports_soccer</span>
        </div>
        <div>
          <div class="flex items-center gap-space-xs">
            <h1 class="font-headline-lg text-headline-lg text-on-surface font-extrabold">FutsalMate</h1>
            <span class="font-label-caps text-label-caps bg-primary-fixed text-on-primary-fixed-variant px-2 py-0.5 rounded">STMM</span>
          </div>
          <p class="font-body-md text-xs text-on-surface-variant">UKM Futsal MMTC Yogyakarta • Dashboard Operasional</p>
        </div>
      </div>

      <?php if ($error !== ''): ?>
        <div class="rounded-lg bg-error-container/70 text-on-error-container px-space-md py-space-sm text-xs font-medium flex items-center gap-space-xs">
          <span class="material-symbols-outlined text-[18px]">error</span>
          <span><?= e($error) ?></span>
        </div>
      <?php endif; ?>

      <form method="post" action="login.php" class="flex flex-col gap-space-md">
        <?= csrf_field() ?>
        <div class="flex flex-col gap-1.5">
          <label for="username" class="font-label-caps text-label-caps text-on-surface-variant uppercase">Username</label>
          <div class="relative">
            <span class="material-symbols-outlined text-outline absolute left-3 top-3 text-[20px]">person</span>
            <input id="username" name="username" type="text" required autofocus
                   value="<?= e($_POST['username'] ?? '') ?>"
                   placeholder="Masukkan username (misal: admin)"
                   class="w-full h-12 pl-10 pr-4 bg-surface-container-low rounded-lg border border-outline-variant/40 text-on-surface text-sm focus:outline-none focus:bg-surface-container-lowest focus:ring-2 focus:ring-primary-container" />
          </div>
        </div>

        <div class="flex flex-col gap-1.5">
          <label for="password" class="font-label-caps text-label-caps text-on-surface-variant uppercase">Kata Sandi</label>
          <div class="relative">
            <span class="material-symbols-outlined text-outline absolute left-3 top-3 text-[20px]">lock</span>
            <input id="password" name="password" type="password" required
                   placeholder="Masukkan kata sandi"
                   class="w-full h-12 pl-10 pr-4 bg-surface-container-low rounded-lg border border-outline-variant/40 text-on-surface text-sm focus:outline-none focus:bg-surface-container-lowest focus:ring-2 focus:ring-primary-container" />
          </div>
        </div>

        <button type="submit" class="h-12 w-full bg-primary hover:bg-primary-container text-on-primary font-headline-sm rounded-lg flex items-center justify-center gap-space-xs shadow-sm transition-colors mt-1">
          <span class="material-symbols-outlined text-[20px]">login</span>
          <span>Masuk Dashboard</span>
        </button>
      </form>

      <div class="bg-surface-container-low rounded-lg p-space-md flex flex-col gap-1.5 text-xs">
        <span class="font-label-caps text-label-caps text-on-surface-variant uppercase">Akun Pengujian Default (Seeder)</span>
        <div class="grid grid-cols-1 gap-1 font-metric-mono text-[11px] text-on-surface">
          <div><strong class="text-primary">Admin Pengurus:</strong> <code>admin</code> / <code>admin123</code></div>
          <div><strong class="text-primary">Pelatih Kepala:</strong> <code>pelatih</code> / <code>pelatih123</code></div>
          <div><strong class="text-secondary">Anggota Inti:</strong> <code>rafi</code> atau <code>alif</code> / <code>anggota123</code></div>
        </div>
      </div>
    </div>
  </div>
</div>
<script src="assets/js/app.js"></script>
</body>
</html>
