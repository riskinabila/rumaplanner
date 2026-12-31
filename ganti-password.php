<?php
require_once 'includes/config.php';
require_once 'includes/koneksi.php';
require_once 'includes/session.php';
requireLogin();

$error  = '';
$back   = roleHomeUrl();
$forced = !empty($_SESSION['must_change_pw']);

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    requireCsrf();
    $old = $_POST['password_lama'] ?? '';
    $new = $_POST['password_baru'] ?? '';
    $cfm = $_POST['konfirmasi'] ?? '';

    $st = $pdo->prepare("SELECT password FROM users WHERE id=?");
    $st->execute([$_SESSION['user_id']]);
    $hash = $st->fetchColumn();

    if (!$hash || !password_verify($old, $hash)) {
        $error = 'Password lama tidak sesuai.';
    } elseif (strlen($new) < 8) {
        $error = 'Password baru minimal 8 karakter.';
    } elseif ($new !== $cfm) {
        $error = 'Konfirmasi password tidak cocok.';
    } elseif (in_array($new, ['admin123', 'pemilik123', 'client123'], true) || $new === $old) {
        $error = 'Gunakan password baru yang berbeda dan tidak mudah ditebak.';
    } else {
        $pdo->prepare("UPDATE users SET password=?, must_change_pw=0 WHERE id=?")
            ->execute([password_hash($new, PASSWORD_DEFAULT), $_SESSION['user_id']]);
        unset($_SESSION['must_change_pw']);
        session_regenerate_id(true);
        setFlash('success', 'Password berhasil diganti.');
        header('Location: ' . $back);
        exit();
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Ganti Password — <?= SITE_NAME ?></title>
    <link rel="shortcut icon" href="<?= BASE_URL ?>assets/images/icon.jpg">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.0/font/bootstrap-icons.css">
    <link rel="stylesheet" href="<?= BASE_URL ?>assets/css/style.css">
</head>
<body>
<div class="auth-page">
    <div class="auth-card text-center">
        <a href="<?= htmlspecialchars($back) ?>">
            <img src="<?= BASE_URL ?>assets/images/logo.jpg" alt="Ruma Planner" class="auth-logo">
        </a>
        <h2 class="auth-title"><?= $forced ? 'Buat Password Baru' : 'Ganti Password' ?></h2>
        <?php if ($forced): ?>
        <p style="color:#888;font-size:0.9rem;margin-bottom:16px;">Halo, <?= htmlspecialchars($_SESSION['nama'] ?? '') ?>. Password Anda baru saja direset oleh admin.</p>
        <div class="alert alert-warning text-start" style="font-size:0.85rem;">
            <i class="bi bi-info-circle me-1"></i>Isi <strong>Password Lama</strong> dengan password sementara yang Anda terima dari admin,
            lalu buat password baru. Anda belum bisa membuka halaman lain sebelum langkah ini selesai.
        </div>
        <?php else: ?>
        <p style="color:#888;font-size:0.9rem;margin-bottom:24px;">Halo, <?= htmlspecialchars($_SESSION['nama'] ?? '') ?>. Gunakan password yang kuat dan unik.</p>
        <?php endif; ?>

        <?php if (!$error) showFlash(); ?>
        <?php if ($error): ?>
        <div class="alert alert-danger"><i class="bi bi-exclamation-circle me-2"></i><?= htmlspecialchars($error) ?></div>
        <?php endif; ?>

        <form method="POST" class="text-start" novalidate>
            <?= csrfField() ?>
            <div class="mb-3">
                <label class="form-label"><?= $forced ? 'Password Sementara' : 'Password Lama' ?></label>
                <input type="password" name="password_lama" class="form-control" required autocomplete="current-password">
            </div>
            <div class="mb-3">
                <label class="form-label">Password Baru</label>
                <input type="password" name="password_baru" class="form-control" required minlength="8" autocomplete="new-password">
                <div class="form-text">Minimal 8 karakter.</div>
            </div>
            <div class="mb-4">
                <label class="form-label">Konfirmasi Password Baru</label>
                <input type="password" name="konfirmasi" class="form-control" required minlength="8" autocomplete="new-password">
            </div>
            <div class="d-grid gap-2">
                <button type="submit" class="btn btn-maroon" style="padding:12px;"><i class="bi bi-key me-2"></i>Simpan Password</button>
                <?php if ($forced): ?>
                <a href="<?= BASE_URL ?>logout.php" class="btn btn-outline-secondary">Keluar</a>
                <?php else: ?>
                <a href="<?= htmlspecialchars($back) ?>" class="btn btn-outline-secondary">Batal</a>
                <?php endif; ?>
            </div>
        </form>
    </div>
</div>
</body>
</html>
