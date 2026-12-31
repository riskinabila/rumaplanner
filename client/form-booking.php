<?php
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/koneksi.php';
require_once __DIR__ . '/../includes/session.php';
requireClient();

$jenisList = $pdo->query("SELECT * FROM paket WHERE is_active=1 ORDER BY id")->fetchAll();
$layananList = $pdo->query("SELECT * FROM layanan WHERE is_active=1 ORDER BY urutan, id")->fetchAll();
if (!$jenisList) { setFlash('error', 'Belum ada jenis acara yang dibuka. Silakan hubungi admin.'); header('Location: ' . BASE_URL . 'paket.php'); exit(); }
$jenisById = array_column($jenisList, null, 'id');
$layananNama = array_column($layananList, 'nama');

$jenis_id = (int)($_POST['id_paket'] ?? $_GET['jenis'] ?? $jenisList[0]['id']);
if (!isset($jenisById[$jenis_id])) $jenis_id = (int) $jenisList[0]['id'];
// Form baru: semua layanan tercentang. Saat dikirim: hanya yang dicentang (bisa kosong -> ditolak).
$pilihLayanan = ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST'
    ? array_map('strval', (array) ($_POST['layanan'] ?? []))
    : $layananNama;
$minTanggal = date('Y-m-d', strtotime('+' . MIN_HARI_PEMESANAN . ' days'));

$error = '';

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    requireCsrf();
    $jenis     = $jenisById[$jenis_id];
    $berdua    = !empty($jenis['pakai_pasangan']);
    $nama1     = textCut(sanitize($pdo, $_POST['nama_mempelai_pria'] ?? ''), 100);
    $nama2     = $berdua ? textCut(sanitize($pdo, $_POST['nama_mempelai_wanita'] ?? ''), 100) : '';
    $tgl_acara = sanitize($pdo, $_POST['tanggal_acara'] ?? '');
    $lokasi    = textCut(sanitize($pdo, $_POST['lokasi'] ?? ''), 500);
    $jml_tamu  = (int)($_POST['jumlah_tamu'] ?? 0);
    $budget    = parseRupiah($_POST['budget'] ?? '');
    $catatan   = textCut(sanitize($pdo, $_POST['catatan'] ?? ''), 2000);
    $layanan   = array_values(array_intersect($layananNama, array_map('strval', $pilihLayanan)));
    $dtAcara   = DateTime::createFromFormat('Y-m-d', $tgl_acara);

    if ($nama1 === '' || ($berdua && $nama2 === '') || $tgl_acara === '' || $lokasi === '' || $jml_tamu < 1) {
        $error = 'Semua field bertanda * wajib diisi.';
    } elseif (!$dtAcara || $dtAcara->format('Y-m-d') !== $tgl_acara) {
        $error = 'Format tanggal acara tidak valid.';
    } elseif ($tgl_acara < $minTanggal) {
        $error = 'Tanggal acara paling cepat ' . date('d/m/Y', strtotime($minTanggal)) . ' (' . MIN_HARI_PEMESANAN . ' hari dari sekarang) agar persiapan maksimal. Untuk acara mendadak, hubungi kami via WhatsApp.';
    } elseif ($jml_tamu > 10000) {
        $error = 'Jumlah tamu tidak valid.';
    } elseif (!$layanan) {
        $error = 'Pilih minimal satu layanan yang dibutuhkan.';
    } elseif (acaraDiTanggal($pdo, $tgl_acara) >= MAX_ACARA_PER_HARI) {
        $error = 'Maaf, jadwal kami pada tanggal tersebut sudah penuh. Silakan pilih tanggal lain atau hubungi kami via WhatsApp.';
    } else {
        $kode = generateKodeBooking();
        $stmt = $pdo->prepare("INSERT INTO booking (kode_booking,id_user,id_paket,nama_mempelai_pria,nama_mempelai_wanita,tanggal_acara,lokasi,jumlah_tamu,catatan,layanan,budget,total_harga,dp_amount,status)
                               VALUES (?,?,?,?,?,?,?,?,?,?,?,0,0,'Konsultasi')");
        if ($stmt->execute([$kode, $_SESSION['user_id'], $jenis_id, $nama1, $nama2, $tgl_acara, $lokasi, $jml_tamu, $catatan,
                            json_encode($layanan, JSON_UNESCAPED_UNICODE), $budget > 0 ? $budget : null])) {
            setFlash('success', 'Permintaan konsultasi ' . $kode . ' terkirim! Tim kami akan menghubungi Anda via WhatsApp untuk membahas kebutuhan dan harga.');
            header('Location: ' . BASE_URL . 'client/riwayat.php');
            exit();
        }
        $error = 'Gagal mengirim permintaan. Silakan coba lagi.';
    }
}
$h = fn($s) => htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Konsultasi — <?= SITE_NAME ?></title>
    <link rel="shortcut icon" href="<?= BASE_URL ?>assets/images/icon.jpg">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.0/font/bootstrap-icons.css">
    <link rel="stylesheet" href="<?= BASE_URL ?>assets/css/style.css">
</head>
<body>
<?php include '../includes/navbar.php'; ?>

<div class="page-header" style="padding-top:100px;">
    <div class="container">
        <h1>Konsultasi Gratis</h1>
        <p style="color:rgba(255,255,255,0.75);">Ceritakan acara impian Anda, tim kami akan menghubungi untuk membahas detail dan harga</p>
    </div>
</div>

<section class="section-padding">
    <div class="container">
        <div class="row justify-content-center">
            <div class="col-lg-8">
                <?php if ($error): ?>
                <div class="alert alert-danger mb-4"><i class="bi bi-exclamation-circle me-2"></i><?= $h($error) ?></div>
                <?php endif; ?>

                <div class="p-4 rounded-xl mb-4" style="background:linear-gradient(135deg,var(--maroon-dark),var(--maroon));color:white;">
                    <div style="font-size:0.78rem;opacity:0.75;text-transform:uppercase;letter-spacing:0.5px;">Cara Kerja</div>
                    <div class="row g-3 mt-1" style="font-size:0.86rem;">
                        <div class="col-md-4"><strong style="color:var(--gold);">1. Isi form</strong><br>Jenis acara, tanggal, dan layanan yang dibutuhkan.</div>
                        <div class="col-md-4"><strong style="color:var(--gold);">2. Konsultasi</strong><br>Kami hubungi via WhatsApp, lalu harga disepakati bersama.</div>
                        <div class="col-md-4"><strong style="color:var(--gold);">3. Bayar DP <?= dpLabel() ?></strong><br>Dalam <?= BATAS_DP_HARI ?> hari setelah harga ditetapkan, lewat website ini.</div>
                    </div>
                </div>

                <div class="form-card">
                    <form method="POST" novalidate id="formKonsultasi">
                        <?= csrfField() ?>
                        <h5 style="font-family:var(--font-display);color:var(--maroon);margin-bottom:16px;">Jenis Acara</h5>
                        <div class="row g-2 mb-4">
                            <?php foreach ($jenisList as $j): ?>
                            <div class="col-6 col-md-3">
                                <input type="radio" class="btn-check" name="id_paket" id="jenis<?= (int)$j['id'] ?>" value="<?= (int)$j['id'] ?>"
                                       data-pasangan="<?= (int)$j['pakai_pasangan'] ?>" <?= (int)$j['id'] === $jenis_id ? 'checked' : '' ?>>
                                <label class="btn btn-outline-maroon w-100" for="jenis<?= (int)$j['id'] ?>"><?= $h($j['nama_paket']) ?></label>
                            </div>
                            <?php endforeach; ?>
                        </div>

                        <h5 style="font-family:var(--font-display);color:var(--maroon);margin-bottom:16px;">Data Acara</h5>
                        <div class="row g-3 mb-4">
                            <div class="col-md-6">
                                <label class="form-label" id="labelNama1">Nama Mempelai Pria <span class="text-danger">*</span></label>
                                <input type="text" name="nama_mempelai_pria" class="form-control" maxlength="100" id="nama1"
                                       value="<?= $h($_POST['nama_mempelai_pria'] ?? '') ?>" required>
                            </div>
                            <div class="col-md-6" id="boxNama2">
                                <label class="form-label">Nama Mempelai Wanita <span class="text-danger">*</span></label>
                                <input type="text" name="nama_mempelai_wanita" class="form-control" maxlength="100"
                                       value="<?= $h($_POST['nama_mempelai_wanita'] ?? '') ?>">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">Tanggal Acara <span class="text-danger">*</span></label>
                                <input type="date" name="tanggal_acara" id="tanggalAcara" class="form-control" min="<?= $minTanggal ?>"
                                       value="<?= $h($_POST['tanggal_acara'] ?? '') ?>" required>
                                <div class="form-text">Paling cepat <?= MIN_HARI_PEMESANAN ?> hari dari sekarang.</div>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">Perkiraan Jumlah Tamu <span class="text-danger">*</span></label>
                                <input type="number" name="jumlah_tamu" class="form-control" min="1" max="10000"
                                       value="<?= $h($_POST['jumlah_tamu'] ?? '') ?>" required>
                            </div>
                            <div class="col-12">
                                <label class="form-label"><i class="bi bi-calendar3 me-1 text-maroon"></i>Cek Ketersediaan Tanggal</label>
                                <div class="kal" data-url="<?= BASE_URL ?>kalender-data.php" data-target="#tanggalAcara"></div>
                                <div class="form-text">Klik tanggal hijau atau kuning untuk mengisi Tanggal Acara. Kuning = sudah ada yang konsultasi, tapi masih bisa diajukan.</div>
                            </div>
                            <div class="col-12">
                                <label class="form-label">Lokasi Acara <span class="text-danger">*</span></label>
                                <textarea name="lokasi" class="form-control" rows="2" maxlength="500"
                                          placeholder="Nama gedung / alamat, atau tulis &quot;belum ada&quot; jika butuh bantuan venue" required><?= $h($_POST['lokasi'] ?? '') ?></textarea>
                            </div>
                        </div>

                        <h5 style="font-family:var(--font-display);color:var(--maroon);margin-bottom:6px;">Layanan yang Dibutuhkan</h5>
                        <p class="text-muted small mb-3">Semua layanan sudah dicentang. Hapus centang yang tidak Anda butuhkan.</p>
                        <div class="row g-2 mb-4">
                            <?php foreach ($layananList as $l): ?>
                            <div class="col-md-6">
                                <label class="d-flex gap-2 p-2 rounded border h-100" style="cursor:pointer;">
                                    <input type="checkbox" class="form-check-input mt-1" name="layanan[]" value="<?= $h($l['nama']) ?>"
                                           <?= in_array($l['nama'], $pilihLayanan, true) ? 'checked' : '' ?>>
                                    <span>
                                        <span class="fw-semibold"><i class="bi <?= $h($l['icon'] ?: 'bi-check2-circle') ?> me-1" style="color:var(--maroon);"></i><?= $h($l['nama']) ?></span>
                                        <span class="d-block text-muted" style="font-size:0.78rem;"><?= $h(implode(', ', array_filter(array_map('trim', explode("\n", (string) $l['rincian']))))) ?></span>
                                    </span>
                                </label>
                            </div>
                            <?php endforeach; ?>
                        </div>

                        <div class="row g-3 mb-4">
                            <div class="col-md-6">
                                <label class="form-label">Perkiraan Budget <span class="text-muted small">(opsional)</span></label>
                                <div class="input-group">
                                    <span class="input-group-text">Rp</span>
                                    <input type="text" name="budget" class="form-control" inputmode="numeric" placeholder="contoh: 50.000.000"
                                           value="<?= $h($_POST['budget'] ?? '') ?>">
                                </div>
                                <div class="form-text">Membantu kami menyusun penawaran yang sesuai.</div>
                            </div>
                            <div class="col-12">
                                <label class="form-label">Catatan</label>
                                <textarea name="catatan" class="form-control" rows="3" maxlength="2000"
                                          placeholder="Tema, adat, permintaan khusus, atau vendor sendiri yang ingin dipakai (misal katering keluarga) beserta kontaknya..."><?= $h($_POST['catatan'] ?? '') ?></textarea>
                            </div>
                        </div>

                        <div class="p-3 rounded mb-4" style="background:#fff8e1;border:1px solid #ffe082;font-size:0.84rem;color:#6b5200;">
                            <div class="fw-semibold mb-1"><i class="bi bi-info-circle me-1"></i>Kebijakan Pembayaran &amp; Pembatalan</div>
                            <ul class="mb-0 ps-3">
                                <li>Konsultasi gratis dan tidak mengikat. Anda bisa membatalkan permintaan kapan saja sebelum membayar DP.</li>
                                <li>Setelah harga disepakati, DP <?= dpLabel() ?> dibayar paling lambat <?= BATAS_DP_HARI ?> hari. Lewat dari itu, pesanan dibatalkan otomatis.</li>
                                <li>Pelunasan <?= lunasLabel() ?> dibayar paling lambat H-<?= PELUNASAN_H_MINUS ?> sebelum acara.</li>
                                <?php foreach (cancelPolicyLines() as $line): ?><li><?= $h($line) ?></li><?php endforeach; ?>
                            </ul>
                        </div>

                        <div class="d-flex gap-3">
                            <a href="<?= BASE_URL ?>paket.php" class="btn btn-outline-maroon"><i class="bi bi-arrow-left me-2"></i>Kembali</a>
                            <button type="submit" class="btn btn-maroon flex-grow-1"><i class="bi bi-send me-2"></i>Kirim Permintaan Konsultasi</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>
</section>
<script src="<?= BASE_URL ?>assets/js/kalender.js"></script>
<script>
(function () {
    const label = document.getElementById('labelNama1');
    const box2  = document.getElementById('boxNama2');
    const nama1 = document.getElementById('nama1');
    function update() {
        const r = document.querySelector('input[name=id_paket]:checked');
        const berdua = r && r.dataset.pasangan === '1';
        box2.classList.toggle('d-none', !berdua);
        label.innerHTML = (berdua ? 'Nama Mempelai Pria' : 'Nama Acara / Yang Dirayakan') + ' <span class="text-danger">*</span>';
        nama1.placeholder = berdua ? 'Nama lengkap mempelai pria' : 'Contoh: Ulang Tahun ke-5 Aisyah';
    }
    document.querySelectorAll('input[name=id_paket]').forEach(r => r.addEventListener('change', update));
    update();
})();
</script>

<?php include '../includes/footer.php'; ?>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script src="<?= BASE_URL ?>assets/js/main.js"></script>
</body>
</html>
