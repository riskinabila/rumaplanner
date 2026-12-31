<?php
require_once 'includes/config.php';
require_once 'includes/koneksi.php';
require_once 'includes/session.php';

if (isLoggedIn()) { header('Location: ' . roleHomeUrl()); exit(); }

// Halaman ini TIDAK mengubah apa pun di database. Ia hanya menyiapkan pesan WhatsApp ke admin,
// lalu admin yang mereset password lewat menu Data Client / Kelola Staff setelah memastikan
// orang yang menghubungi memang pemilik akun.
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Lupa Password — <?= SITE_NAME ?></title>
    <link rel="shortcut icon" href="<?= BASE_URL ?>assets/images/icon.jpg">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.0/font/bootstrap-icons.css">
    <link rel="stylesheet" href="<?= BASE_URL ?>assets/css/style.css">
</head>
<body>
<div class="auth-page">
    <div class="auth-card text-center">
        <a href="<?= BASE_URL ?>index.php">
            <img src="<?= BASE_URL ?>assets/images/logo.jpg" alt="Ruma Planner" class="auth-logo">
        </a>
        <h2 class="auth-title">Lupa Password?</h2>
        <p style="color:#888;font-size:0.9rem;margin-bottom:24px;">
            Tenang, akun dan riwayat pesanan Anda tetap aman. Admin akan membuatkan password sementara untuk Anda.
        </p>

        <form id="formLupa" class="text-start" novalidate>
            <div class="mb-3">
                <label class="form-label">Username atau Email</label>
                <input type="text" id="ident" class="form-control" maxlength="100" placeholder="Username atau email akun Anda" required>
            </div>
            <div class="mb-4">
                <label class="form-label">Nama Lengkap</label>
                <input type="text" id="nama" class="form-control" maxlength="100" placeholder="Sesuai yang didaftarkan" required>
                <div class="form-text">Admin akan mencocokkan data ini sebelum mereset password.</div>
            </div>
            <div id="lupaError" class="alert alert-danger d-none" style="font-size:0.85rem;">Isi username/email dan nama lengkap terlebih dahulu.</div>
            <div class="d-grid">
                <button type="submit" class="btn btn-success" style="padding:12px;">
                    <i class="bi bi-whatsapp me-2"></i>Minta Reset via WhatsApp
                </button>
            </div>
        </form>

        <div class="text-start mt-4 p-3 rounded" style="background:var(--maroon-pale);font-size:0.82rem;color:#555;">
            <div class="fw-semibold mb-1" style="color:var(--maroon);">Langkah selanjutnya</div>
            1. Kirim pesan WhatsApp yang sudah disiapkan ke admin.<br>
            2. Admin mengirimkan <strong>password sementara</strong> ke nomor WhatsApp Anda.<br>
            3. Login dengan password sementara, lalu buat password baru.
        </div>

        <div class="mt-4 pt-3" style="border-top:1px solid #f0eeec;">
            <a href="<?= BASE_URL ?>login.php" style="font-size:0.88rem;color:var(--maroon);font-weight:600;text-decoration:none;">
                <i class="bi bi-arrow-left me-1"></i>Kembali ke halaman masuk
            </a>
        </div>
    </div>
</div>
<script>
document.getElementById('formLupa').addEventListener('submit', function (e) {
    e.preventDefault();
    const ident = document.getElementById('ident').value.trim();
    const nama  = document.getElementById('nama').value.trim();
    const err   = document.getElementById('lupaError');
    if (!ident || !nama) { err.classList.remove('d-none'); return; }
    err.classList.add('d-none');
    const pesan = 'Halo Admin <?= SITE_NAME ?>, saya lupa password akun saya.\n\n'
                + 'Username/Email: ' + ident + '\n'
                + 'Nama: ' + nama + '\n\n'
                + 'Mohon dibantu reset password. Terima kasih.';
    window.open('https://wa.me/<?= WA_ADMIN ?>?text=' + encodeURIComponent(pesan), '_blank', 'noopener');
});
</script>
</body>
</html>
