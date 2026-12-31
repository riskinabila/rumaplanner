<?php
require_once 'includes/config.php';
require_once 'includes/koneksi.php';
require_once 'includes/session.php';

$kat_slug = trim($_GET['kategori'] ?? '');
$q        = trim($_GET['q'] ?? '');

// Kategori yang punya mitra aktif
$kategoris = $pdo->query("
    SELECT vk.*, COUNT(v.id) AS jumlah
    FROM vendor_kategori vk JOIN vendor v ON v.id_kategori=vk.id AND v.is_active=1
    GROUP BY vk.id ORDER BY vk.urutan
")->fetchAll();

$where  = "WHERE v.is_active=1";
$params = [];
if ($kat_slug !== '') { $where .= " AND vk.slug=?"; $params[] = $kat_slug; }
if ($q !== '') {
    $where .= " AND (v.nama LIKE ? OR v.deskripsi LIKE ? OR v.instagram LIKE ?)";
    array_push($params, "%$q%", "%$q%", "%$q%");
}
$stmt = $pdo->prepare("
    SELECT v.*, vk.nama AS nama_kategori, vk.icon AS kategori_icon
    FROM vendor v JOIN vendor_kategori vk ON v.id_kategori=vk.id
    $where ORDER BY vk.urutan, v.nama
");
$stmt->execute($params);
$vendors = $stmt->fetchAll();

$grup = [];
foreach ($vendors as $v) $grup[$v['nama_kategori']][] = $v;
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Mitra Vendor — <?= SITE_NAME ?></title>
    <link rel="shortcut icon" href="<?= BASE_URL ?>assets/images/icon.jpg">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.0/font/bootstrap-icons.css">
    <link rel="stylesheet" href="<?= BASE_URL ?>assets/css/style.css">
    <style>
    .mitra-card { background:#fff; border-radius:var(--radius-lg); box-shadow:var(--shadow-sm); border:1px solid rgba(105,27,27,0.07); height:100%; overflow:hidden; display:flex; flex-direction:column; }
    .mitra-thumb { height:120px; background:linear-gradient(135deg,var(--maroon-dark),var(--maroon)); display:flex; align-items:center; justify-content:center; }
    .mitra-thumb img { width:100%; height:100%; object-fit:cover; }
    .mitra-thumb i { font-size:2.6rem; color:rgba(255,255,255,0.3); }
    .mitra-body { padding:16px 18px 18px; display:flex; flex-direction:column; gap:6px; flex:1; }
    .mitra-pill { display:inline-block; padding:7px 16px; border-radius:50px; font-size:0.82rem; text-decoration:none; border:1px solid rgba(105,27,27,0.25); color:var(--maroon); background:#fff; }
    .mitra-pill.active, .mitra-pill:hover { background:var(--maroon); color:#fff; }
    </style>
</head>
<body>
<?php include 'includes/navbar.php'; ?>

<div class="page-header" style="padding-top:100px;">
    <div class="container">
        <nav aria-label="breadcrumb" class="mb-3">
            <ol class="breadcrumb">
                <li class="breadcrumb-item"><a href="<?= BASE_URL ?>index.php">Beranda</a></li>
                <li class="breadcrumb-item active">Mitra Vendor</li>
            </ol>
        </nav>
        <h1>Mitra Vendor</h1>
        <p style="color:rgba(255,255,255,0.75);">Vendor yang biasa bekerja sama dengan Ruma Planner. Tim kami yang memilihkan dan mengoordinasikan vendor sesuai kebutuhan acara Anda.</p>
    </div>
</div>

<section class="section-padding">
    <div class="container">
        <form method="GET" class="row g-2 mb-4 align-items-center">
            <?php if ($kat_slug !== ''): ?><input type="hidden" name="kategori" value="<?= htmlspecialchars($kat_slug) ?>"><?php endif; ?>
            <div class="col-md-6">
                <input type="text" name="q" class="form-control" placeholder="Cari nama mitra atau akun Instagram..." value="<?= htmlspecialchars($q) ?>">
            </div>
            <div class="col-auto"><button class="btn btn-maroon"><i class="bi bi-search me-1"></i>Cari</button></div>
        </form>

        <?php if ($kategoris): ?>
        <div class="d-flex flex-wrap gap-2 mb-5">
            <a href="vendor.php" class="mitra-pill <?= $kat_slug === '' ? 'active' : '' ?>">Semua</a>
            <?php foreach ($kategoris as $k): ?>
            <a href="vendor.php?kategori=<?= urlencode($k['slug']) ?>" class="mitra-pill <?= $kat_slug === $k['slug'] ? 'active' : '' ?>">
                <i class="bi <?= htmlspecialchars($k['icon']) ?> me-1"></i><?= htmlspecialchars($k['nama']) ?> (<?= (int) $k['jumlah'] ?>)
            </a>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>

        <?php if (!$grup): ?>
        <div class="text-center py-5 text-muted">
            <i class="bi bi-people" style="font-size:3rem;opacity:.3;"></i>
            <p class="mt-3">Daftar mitra vendor akan segera tersedia.</p>
            <a href="<?= BASE_URL ?>kontak.php" class="btn btn-maroon">Hubungi Kami</a>
        </div>
        <?php endif; ?>

        <?php foreach ($grup as $namaKat => $list): ?>
        <h4 class="mb-3 mt-4" style="font-family:var(--font-display);color:var(--maroon);">
            <i class="bi <?= htmlspecialchars($list[0]['kategori_icon']) ?> me-2"></i><?= htmlspecialchars($namaKat) ?>
        </h4>
        <div class="row g-3">
            <?php foreach ($list as $v): ?>
            <div class="col-6 col-md-4 col-lg-3">
                <div class="mitra-card">
                    <div class="mitra-thumb">
                        <?php if (!empty($v['foto_utama']) && file_exists(UPLOAD_VENDOR . basename($v['foto_utama']))): ?>
                        <img src="<?= UPLOAD_URL_VENDOR . rawurlencode(basename($v['foto_utama'])) ?>" alt="<?= htmlspecialchars($v['nama']) ?>" loading="lazy">
                        <?php else: ?>
                        <i class="bi <?= htmlspecialchars($v['kategori_icon']) ?>"></i>
                        <?php endif; ?>
                    </div>
                    <div class="mitra-body">
                        <div class="fw-semibold" style="color:var(--text-dark);word-break:break-word;"><?= htmlspecialchars($v['nama']) ?></div>
                        <?php if (!empty($v['deskripsi'])): ?>
                        <div class="small text-muted"><?= htmlspecialchars($v['deskripsi']) ?></div>
                        <?php endif; ?>
                        <?php if (!empty($v['lokasi'])): ?>
                        <div class="small text-muted"><i class="bi bi-geo-alt me-1"></i><?= htmlspecialchars($v['lokasi']) ?></div>
                        <?php endif; ?>
                        <div class="mt-auto pt-2">
                            <?php if (!empty($v['instagram'])): ?>
                            <a href="https://www.instagram.com/<?= rawurlencode($v['instagram']) ?>/" target="_blank" rel="noopener noreferrer" class="btn btn-outline-maroon btn-sm w-100">
                                <i class="bi bi-instagram me-1"></i>@<?= htmlspecialchars($v['instagram']) ?>
                            </a>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
        <?php endforeach; ?>

        <div class="p-4 mt-5 rounded-xl text-center" style="background:var(--maroon-pale);">
            <div class="fw-semibold mb-1" style="color:var(--maroon);">Ingin vendor tertentu di acara Anda?</div>
            <div class="small text-muted mb-3">Sampaikan saat konsultasi. Kami bantu koordinasikan dengan vendor yang sesuai.</div>
            <a href="https://wa.me/<?= WA_ADMIN ?>?text=<?= urlencode('Halo Ruma Planner, saya ingin konsultasi layanan dan vendor untuk acara saya.') ?>" target="_blank" rel="noopener" class="btn btn-maroon">
                <i class="bi bi-whatsapp me-1"></i>Konsultasi via WhatsApp
            </a>
        </div>
    </div>
</section>

<?php include 'includes/footer.php'; ?>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script src="<?= BASE_URL ?>assets/js/main.js"></script>
</body>
</html>
