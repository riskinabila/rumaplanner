<?php
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/koneksi.php';
require_once __DIR__ . '/../includes/session.php';
requireAdmin();

// Kelola Layanan (isi "Wedding Package") dan Jenis Acara yang bisa dipilih client saat konsultasi.
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    requireCsrf();
    $act = $_POST['act'] ?? '';
    $id  = (int)($_POST['id'] ?? 0);

    if ($act === 'layanan_save') {
        $nama    = textCut(sanitize($pdo, $_POST['nama'] ?? ''), 60);
        $icon    = preg_match('/^bi-[a-z0-9-]{1,40}$/', $_POST['icon'] ?? '') ? $_POST['icon'] : 'bi-check2-circle';
        $rincian = textCut(trim(strip_tags(str_replace("\r", '', (string) ($_POST['rincian'] ?? '')))), 2000);
        $urutan  = (int)($_POST['urutan'] ?? 0);
        if ($nama === '') {
            setFlash('error', 'Nama layanan wajib diisi.');
        } elseif ($id) {
            $pdo->prepare("UPDATE layanan SET nama=?, icon=?, rincian=?, urutan=? WHERE id=?")->execute([$nama, $icon, $rincian, $urutan, $id]);
            setFlash('success', 'Layanan ' . $nama . ' diperbarui.');
        } else {
            $pdo->prepare("INSERT INTO layanan (nama, icon, rincian, urutan) VALUES (?,?,?,?)")->execute([$nama, $icon, $rincian, $urutan]);
            setFlash('success', 'Layanan ' . $nama . ' ditambahkan.');
        }
    } elseif ($act === 'layanan_toggle' && $id) {
        $pdo->prepare("UPDATE layanan SET is_active = 1 - is_active WHERE id=?")->execute([$id]);
        setFlash('success', 'Status layanan diperbarui.');
    } elseif ($act === 'layanan_delete' && $id) {
        $pdo->prepare("DELETE FROM layanan WHERE id=?")->execute([$id]);
        setFlash('success', 'Layanan dihapus. Pesanan lama tetap menyimpan nama layanan yang dipilih.');
    } elseif ($act === 'jenis_save') {
        $nama    = textCut(sanitize($pdo, $_POST['nama'] ?? ''), 60);
        $desk    = textCut(sanitize($pdo, $_POST['deskripsi'] ?? ''), 300);
        $pasang  = !empty($_POST['pakai_pasangan']) ? 1 : 0;
        if ($nama === '') {
            setFlash('error', 'Nama jenis acara wajib diisi.');
        } elseif ($id) {
            $pdo->prepare("UPDATE paket SET nama_paket=?, kategori=?, deskripsi=?, pakai_pasangan=? WHERE id=?")->execute([$nama, $nama, $desk, $pasang, $id]);
            setFlash('success', 'Jenis acara ' . $nama . ' diperbarui.');
        } else {
            $pdo->prepare("INSERT INTO paket (nama_paket, kategori, harga, deskripsi, fasilitas, max_tamu, is_active, pakai_pasangan) VALUES (?,?,0,?,'',10000,1,?)")
                ->execute([$nama, $nama, $desk, $pasang]);
            setFlash('success', 'Jenis acara ' . $nama . ' ditambahkan.');
        }
    } elseif ($act === 'jenis_toggle' && $id) {
        $pdo->prepare("UPDATE paket SET is_active = 1 - is_active WHERE id=?")->execute([$id]);
        setFlash('success', 'Status jenis acara diperbarui.');
    }
    header('Location: ' . BASE_URL . 'admin/paket.php'); exit();
}

$layanan = $pdo->query("SELECT * FROM layanan ORDER BY urutan, id")->fetchAll();
// Jenis acara = baris paket berharga 0. Paket lama berharga (dari versi sebelumnya) tidak ditampilkan.
$jenis = $pdo->query("SELECT p.*, (SELECT COUNT(*) FROM booking b WHERE b.id_paket=p.id) AS jml FROM paket p WHERE p.harga=0 ORDER BY p.id")->fetchAll();
$h = fn($s) => htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Layanan &amp; Jenis Acara — <?= SITE_NAME ?></title>
    <link rel="shortcut icon" href="<?= BASE_URL ?>assets/images/icon.jpg">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.0/font/bootstrap-icons.css">
    <link rel="stylesheet" href="<?= BASE_URL ?>assets/css/style.css">
</head>
<body>
<?php include 'sidebar.php'; ?>
<div class="admin-main">
    <div class="admin-topbar">
        <div class="d-flex align-items-center gap-3">
            <button class="btn btn-sm d-lg-none" id="sidebarToggle" style="background:var(--maroon-pale);color:var(--maroon);"><i class="bi bi-list fs-5"></i></button>
            <div style="font-family:var(--font-display);font-size:1.3rem;color:var(--maroon);font-weight:600;">Layanan &amp; Jenis Acara</div>
        </div>
    </div>

    <div class="admin-content">
        <?php showFlash(); ?>
        <p class="text-muted small">Harga tidak lagi ditentukan per paket. Client memilih jenis acara dan layanan saat konsultasi, lalu admin menetapkan harga di <strong>Detail Booking</strong>.</p>

        <!-- JENIS ACARA -->
        <div class="admin-table-card mb-4">
            <div class="table-header"><div class="table-title"><i class="bi bi-calendar-event me-2"></i>Jenis Acara</div></div>
            <div class="p-4">
                <div class="table-responsive">
                <table class="table table-sm align-middle">
                    <thead><tr><th>Nama</th><th>Deskripsi</th><th>Isi nama</th><th>Pesanan</th><th>Status</th><th></th></tr></thead>
                    <tbody>
                    <?php foreach ($jenis as $j): ?>
                    <?php $fid = 'jenis' . (int)$j['id']; ?>
                    <tr>
                        <td><input name="nama" form="<?= $fid ?>" class="form-control form-control-sm" maxlength="60" value="<?= $h($j['nama_paket']) ?>"></td>
                        <td><input name="deskripsi" form="<?= $fid ?>" class="form-control form-control-sm" maxlength="300" value="<?= $h($j['deskripsi']) ?>"></td>
                        <td class="small text-nowrap"><label><input type="checkbox" form="<?= $fid ?>" name="pakai_pasangan" value="1" <?= $j['pakai_pasangan'] ? 'checked' : '' ?> class="me-1">2 mempelai</label></td>
                        <td class="small"><?= (int)$j['jml'] ?></td>
                        <td><?= $j['is_active'] ? '<span class="badge bg-success">Dibuka</span>' : '<span class="badge bg-secondary">Ditutup</span>' ?></td>
                        <td class="text-nowrap">
                            <form method="POST" id="<?= $fid ?>" class="d-inline">
                                <?= csrfField() ?><input type="hidden" name="act" value="jenis_save"><input type="hidden" name="id" value="<?= (int)$j['id'] ?>">
                                <button class="btn btn-sm btn-maroon" title="Simpan"><i class="bi bi-check-lg"></i></button>
                            </form>
                            <form method="POST" class="d-inline">
                                <?= csrfField() ?><input type="hidden" name="act" value="jenis_toggle"><input type="hidden" name="id" value="<?= (int)$j['id'] ?>">
                                <button class="btn btn-sm btn-outline-secondary" title="<?= $j['is_active'] ? 'Tutup' : 'Buka' ?>"><i class="bi <?= $j['is_active'] ? 'bi-eye-slash' : 'bi-eye' ?>"></i></button>
                            </form>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
                </div>
                <form method="POST" class="row g-2 align-items-center p-3 rounded" style="background:var(--maroon-pale);">
                    <?= csrfField() ?><input type="hidden" name="act" value="jenis_save">
                    <div class="col-md-3"><input name="nama" class="form-control form-control-sm" maxlength="60" placeholder="Jenis acara baru, misal Aqiqah" required></div>
                    <div class="col-md-5"><input name="deskripsi" class="form-control form-control-sm" maxlength="300" placeholder="Deskripsi singkat"></div>
                    <div class="col-md-2 small"><label><input type="checkbox" name="pakai_pasangan" value="1" class="me-1">2 mempelai</label></div>
                    <div class="col-md-2"><button class="btn btn-sm btn-maroon w-100"><i class="bi bi-plus me-1"></i>Tambah</button></div>
                </form>
                <div class="form-text">"2 mempelai" menampilkan isian nama mempelai pria &amp; wanita di form konsultasi. Jenis acara tidak bisa dihapus agar riwayat pesanan tetap utuh, cukup ditutup.</div>
            </div>
        </div>

        <!-- LAYANAN -->
        <div class="admin-table-card">
            <div class="table-header"><div class="table-title"><i class="bi bi-gift me-2"></i>Layanan (Wedding Package)</div></div>
            <div class="p-4">
                <div class="row g-3">
                    <?php foreach ($layanan as $l): ?>
                    <div class="col-lg-6">
                        <form method="POST" class="border rounded p-3 h-100 <?= $l['is_active'] ? '' : 'opacity-50' ?>">
                            <?= csrfField() ?><input type="hidden" name="act" value="layanan_save"><input type="hidden" name="id" value="<?= (int)$l['id'] ?>">
                            <div class="row g-2 mb-2">
                                <div class="col-6"><input name="nama" class="form-control form-control-sm fw-semibold" maxlength="60" value="<?= $h($l['nama']) ?>" required></div>
                                <div class="col-4"><input name="icon" class="form-control form-control-sm" maxlength="43" value="<?= $h($l['icon']) ?>" title="Nama ikon Bootstrap Icons, misal bi-camera"></div>
                                <div class="col-2"><input name="urutan" type="number" class="form-control form-control-sm" value="<?= (int)$l['urutan'] ?>" title="Urutan"></div>
                            </div>
                            <textarea name="rincian" class="form-control form-control-sm mb-2" rows="4" placeholder="Satu rincian per baris"><?= $h($l['rincian']) ?></textarea>
                            <div class="d-flex gap-2">
                                <button class="btn btn-sm btn-maroon"><i class="bi bi-check-lg me-1"></i>Simpan</button>
                                <button class="btn btn-sm btn-outline-secondary" formnovalidate name="act" value="layanan_toggle"><?= $l['is_active'] ? 'Sembunyikan' : 'Tampilkan' ?></button>
                                <button class="btn btn-sm btn-outline-danger ms-auto" formnovalidate name="act" value="layanan_delete" onclick="return confirm('Hapus layanan ini?')"><i class="bi bi-trash"></i></button>
                            </div>
                        </form>
                    </div>
                    <?php endforeach; ?>
                    <div class="col-lg-6">
                        <form method="POST" class="rounded p-3 h-100" style="background:var(--maroon-pale);">
                            <?= csrfField() ?><input type="hidden" name="act" value="layanan_save">
                            <div class="fw-semibold small mb-2" style="color:var(--maroon);">Tambah Layanan</div>
                            <div class="row g-2 mb-2">
                                <div class="col-6"><input name="nama" class="form-control form-control-sm" maxlength="60" placeholder="Nama layanan" required></div>
                                <div class="col-4"><input name="icon" class="form-control form-control-sm" maxlength="43" placeholder="bi-star"></div>
                                <div class="col-2"><input name="urutan" type="number" class="form-control form-control-sm" value="<?= count($layanan) + 1 ?>"></div>
                            </div>
                            <textarea name="rincian" class="form-control form-control-sm mb-2" rows="4" placeholder="Satu rincian per baris"></textarea>
                            <button class="btn btn-sm btn-maroon"><i class="bi bi-plus me-1"></i>Tambah</button>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script src="<?= BASE_URL ?>assets/js/main.js"></script>
</body>
</html>
