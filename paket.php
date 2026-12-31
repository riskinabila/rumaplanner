<?php
require_once 'includes/config.php';
require_once 'includes/koneksi.php';
require_once 'includes/session.php';

// Halaman Layanan: satu paket lengkap (sesuai Wedding Package di Instagram), harga via konsultasi.
$layanan = $pdo->query("SELECT * FROM layanan WHERE is_active=1 ORDER BY urutan, id")->fetchAll();
$jenis   = $pdo->query("SELECT * FROM paket WHERE is_active=1 ORDER BY id")->fetchAll();
$h = fn($s) => htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');
$ctaUrl = isLoggedIn() ? BASE_URL . 'client/form-booking.php' : BASE_URL . 'login.php?redirect=' . urlencode(parse_url(BASE_URL, PHP_URL_PATH) . 'client/form-booking.php');
$waUrl  = 'https://wa.me/' . WA_ADMIN . '?text=' . rawurlencode('Halo Ruma Planner, saya ingin konsultasi untuk acara saya.');
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Layanan — <?= SITE_NAME ?></title>
    <link rel="shortcut icon" href="<?= BASE_URL ?>assets/images/icon.jpg">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.0/font/bootstrap-icons.css">
    <link rel="stylesheet" href="<?= BASE_URL ?>assets/css/style.css">
    <style>
        .layanan-card { background:#fff; border-radius:16px; padding:22px; height:100%; box-shadow:0 4px 18px rgba(105,27,27,0.06); border:1px solid #f3e9e9; }
        .layanan-card h5 { font-family:var(--font-display); color:var(--maroon); margin-bottom:12px; }
        .layanan-card ul { padding-left:18px; margin:0; font-size:0.9rem; color:#555; }
        .layanan-card li { margin-bottom:4px; }
        .layanan-icon { width:42px; height:42px; border-radius:12px; display:inline-flex; align-items:center; justify-content:center;
                        background:var(--maroon-pale); color:var(--maroon); font-size:1.2rem; margin-bottom:12px; }
    </style>
</head>
<body>
<?php include 'includes/navbar.php'; ?>

<div class="page-header" style="padding-top:100px;">
    <div class="container">
        <nav aria-label="breadcrumb" class="mb-3">
            <ol class="breadcrumb">
                <li class="breadcrumb-item"><a href="<?= BASE_URL ?>index.php">Beranda</a></li>
                <li class="breadcrumb-item active">Layanan</li>
            </ol>
        </nav>
        <h1>Wedding Package</h1>
        <p style="color:rgba(255,255,255,0.75);margin-top:8px;">Semua yang Anda butuhkan untuk hari istimewa, disesuaikan dengan keinginan dan anggaran Anda</p>
    </div>
</div>

<section class="section-padding">
    <div class="container">
        <?php if ($jenis): ?>
        <div class="text-center mb-5">
            <p class="text-muted mb-2">Kami menangani</p>
            <div class="d-flex flex-wrap justify-content-center gap-2">
                <?php foreach ($jenis as $j): ?>
                <span class="badge rounded-pill" style="background:var(--maroon-pale);color:var(--maroon);font-size:0.9rem;padding:8px 16px;"><?= $h($j['nama_paket']) ?></span>
                <?php endforeach; ?>
            </div>
        </div>
        <?php endif; ?>

        <div class="row g-4">
            <?php foreach ($layanan as $l): ?>
            <div class="col-md-6 col-lg-4">
                <div class="layanan-card">
                    <span class="layanan-icon"><i class="bi <?= $h($l['icon'] ?: 'bi-check2-circle') ?>"></i></span>
                    <h5><?= $h($l['nama']) ?></h5>
                    <ul>
                        <?php foreach (array_filter(array_map('trim', explode("\n", (string) $l['rincian']))) as $item): ?>
                        <li><?= $h($item) ?></li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            </div>
            <?php endforeach; ?>
        </div>

        <div class="mt-5 mx-auto" style="max-width:460px;">
            <h4 style="font-family:var(--font-display);color:var(--maroon);"><i class="bi bi-calendar3 me-2"></i>Cek Ketersediaan</h4>
            <p class="text-muted small">Lihat tanggal yang masih kosong sebelum mengajukan konsultasi.</p>
            <div class="kal" data-url="<?= BASE_URL ?>kalender-data.php"></div>
        </div>

        <div class="text-center mt-5 p-4 p-md-5 rounded-4" style="background:linear-gradient(135deg,var(--maroon-dark),var(--maroon));color:#fff;">
            <h3 style="font-family:var(--font-display);">Harga disesuaikan dengan kebutuhan Anda</h3>
            <p style="opacity:0.85;max-width:620px;margin:10px auto 24px;">
                Pilih hanya layanan yang Anda perlukan. Konsultasi gratis: ceritakan acara impian Anda, lalu kami susun penawaran yang pas dengan anggaran.
            </p>
            <div class="d-flex flex-wrap justify-content-center gap-3">
                <a href="<?= $h($ctaUrl) ?>" class="btn btn-gold"><i class="bi bi-calendar-heart me-2"></i>Ajukan Konsultasi Gratis</a>
                <a href="<?= $h($waUrl) ?>" target="_blank" rel="noopener" class="btn btn-outline-light"><i class="bi bi-whatsapp me-2"></i>Tanya via WhatsApp</a>
            </div>
        </div>
    </div>
</section>

<?php include 'includes/footer.php'; ?>

<a href="<?= $h($waUrl) ?>" target="_blank" rel="noopener" class="wa-float" title="Chat Admin Ruma Planner"><i class="bi bi-whatsapp"></i></a>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script src="<?= BASE_URL ?>assets/js/main.js"></script>
<script src="<?= BASE_URL ?>assets/js/kalender.js"></script>
</body>
</html>
