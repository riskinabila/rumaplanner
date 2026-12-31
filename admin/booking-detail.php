<?php
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/koneksi.php';
require_once __DIR__ . '/../includes/session.php';
require_once __DIR__ . '/../includes/vendor-acara.php';
requireAdmin();

$id = (int)($_GET['id'] ?? 0);
if (!$id) { header('Location: booking.php'); exit(); }

$stmt = $pdo->prepare("SELECT b.*, u.nama as nama_client, u.email, u.no_hp, p.nama_paket, p.kategori, p.harga FROM booking b JOIN users u ON b.id_user=u.id JOIN paket p ON b.id_paket=p.id WHERE b.id=?");
$stmt->execute([$id]);
$b = $stmt->fetch();
if (!$b) { header('Location: booking.php'); exit(); }

// ── Aksi vendor acara (tambah / ubah status / hapus) ──
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && str_starts_with((string)($_POST['act'] ?? ''), 'vendor_')) {
    requireCsrf();
    handleVendorAcaraPost($pdo, $id, getRole());
    header('Location: '.BASE_URL.'admin/booking-detail.php?id='.$id.'#vendor-acara');
    exit();
}

// ── Aksi admin: ubah status, setujui/tolak pembatalan, tandai refund ──
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    requireCsrf();
    $act     = $_POST['act'] ?? 'status';
    $catatan = textCut(sanitize($pdo, $_POST['catatan_admin'] ?? ''), 1000);
    $ftype   = 'success';
    $fmsg    = '';
    $calcNow = calcRefund($b);

    if ($act === 'set_harga') {
        $err = tetapkanHarga($pdo, $b, parseRupiah($_POST['total_harga'] ?? ''), $catatan);
        if ($err) { $ftype = 'error'; $fmsg = $err; }
        else { $fmsg = 'Harga ditetapkan. Client punya waktu ' . BATAS_DP_HARI . ' hari untuk membayar DP. Kabari client lewat WhatsApp.'; }
    } elseif ($act === 'tolak_bukti') {
        $err = tolakBuktiBayar($pdo, $id, (string) ($_POST['jenis'] ?? ''), $catatan);
        if ($err) { $ftype = 'error'; $fmsg = $err; }
        else { $fmsg = 'Bukti ditolak. Client diminta mengupload ulang.'; }
    } elseif ($act === 'approve_cancel') {
        if (!in_array($b['status'], ['Konsultasi', 'Pending', 'Confirmed'], true)) {
            $ftype = 'error'; $fmsg = 'Pesanan dengan status ini tidak bisa dibatalkan.';
        } else {
            $refund = min(parseRupiah($_POST['refund_amount'] ?? 0), (float) $b['total_harga']);
            $note   = $catatan !== '' ? $catatan : 'Pembatalan disetujui.';
            $note  .= $refund > 0
                ? ' Pengembalian dana ' . formatRupiah($refund) . ' akan ditransfer ke client.'
                : ' Tidak ada pengembalian dana sesuai kebijakan pembatalan.';
            if (cancelBooking($pdo, $id, 'admin', '', $refund, $note)) {
                $fmsg = 'Pembatalan disetujui. Pesanan berstatus Cancelled' . ($refund > 0 ? ', jangan lupa transfer refund ' . formatRupiah($refund) . '.' : '.');
            } else { $ftype = 'error'; $fmsg = 'Gagal membatalkan pesanan.'; }
        }
    } elseif ($act === 'reject_cancel') {
        $note = $catatan !== '' ? $catatan : 'Pengajuan pembatalan ditolak. Pesanan tetap berjalan.';
        $u = $pdo->prepare("UPDATE booking SET cancel_requested=0, catatan_admin=?, updated_at=CURRENT_TIMESTAMP
                            WHERE id=? AND status='Confirmed' AND cancel_requested=1");
        $u->execute([$note, $id]);
        if ($u->rowCount()) { $fmsg = 'Pengajuan pembatalan ditolak.'; }
        else { $ftype = 'error'; $fmsg = 'Tidak ada pengajuan yang bisa ditolak.'; }
    } elseif ($act === 'refund_done') {
        $u = $pdo->prepare("UPDATE booking SET refund_done=1, updated_at=CURRENT_TIMESTAMP
                            WHERE id=? AND status='Cancelled' AND refund_amount>0");
        $u->execute([$id]);
        if ($u->rowCount()) { $fmsg = 'Refund ditandai sudah ditransfer.'; }
        else { $ftype = 'error'; $fmsg = 'Tidak ada refund yang perlu ditandai.'; }
    } else {
        $new = $_POST['status'] ?? '';
        if (!in_array($new, BOOKING_STATUSES, true)) {
            $ftype = 'error'; $fmsg = 'Status tidak valid.';
        } elseif (!canTransition($b['status'], $new)) {
            $ftype = 'error'; $fmsg = 'Status ' . $b['status'] . ' tidak dapat diubah menjadi ' . $new . '.';
        } elseif ($blk = statusChangeBlocker($b, $new)) {
            $ftype = 'error'; $fmsg = $blk;
        } elseif ($new === 'Completed' && !empty($b['cancel_requested'])) {
            $ftype = 'error'; $fmsg = 'Ada pengajuan pembatalan dari client. Setujui atau tolak dulu sebelum menyelesaikan pesanan.';
        } elseif ($new === 'Cancelled' && $b['status'] !== 'Cancelled') {
            $note = ($catatan !== '' ? $catatan . ' ' : '') . 'Dibatalkan oleh admin.'
                  . ($calcNow['amount'] > 0 ? ' Pengembalian dana ' . formatRupiah($calcNow['amount']) . ' akan ditransfer.' : '');
            if (cancelBooking($pdo, $id, 'admin', '', $calcNow['amount'], $note)) {
                $fmsg = 'Pesanan dibatalkan.' . ($calcNow['amount'] > 0 ? ' Refund otomatis: ' . formatRupiah($calcNow['amount']) . '.' : '');
            } else { $ftype = 'error'; $fmsg = 'Gagal membatalkan pesanan.'; }
        } else {
            $u = $pdo->prepare("UPDATE booking SET status=?, catatan_admin=?,
                                status_pelunasan = CASE WHEN ?='Completed' THEN 'Verified' ELSE status_pelunasan END,
                                updated_at=CURRENT_TIMESTAMP WHERE id=?");
            $u->execute([$new, $catatan, $new, $id]);
            $fmsg = 'Status booking berhasil diperbarui.';
        }
    }
    setFlash($ftype, $fmsg);
    header('Location: booking-detail.php?id=' . $id); exit();
}

// Opsi status yang boleh dipilih dari status sekarang
$statuses = array_merge([$b['status']], array_filter(bookingTransitions()[$b['status']] ?? [], fn($s) => statusChangeBlocker($b, $s) === null));
$calc = calcRefund($b);
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Detail Booking — <?= SITE_NAME ?></title>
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
            <button class="btn btn-sm d-lg-none" id="sidebarToggle" style="background:var(--maroon-pale);color:var(--maroon);">
                <i class="bi bi-list fs-5"></i>
            </button>
            <div>
                <a href="booking.php" style="color:var(--maroon);text-decoration:none;font-size:0.82rem;">
                    <i class="bi bi-arrow-left me-1"></i>Kembali
                </a>
                <div style="font-family:var(--font-display);font-size:1.3rem;color:var(--maroon);font-weight:600;">
                    Detail Booking
                </div>
            </div>
        </div>
        <?= statusBadge($b['status']) ?>
    </div>

    <div class="admin-content">
        <?php showFlash(); ?>

        <div class="row g-4">
            <!-- Left: Booking Info -->
            <div class="col-lg-8">
                <!-- Header Card -->
                <div class="p-4 rounded-xl mb-4" style="background:linear-gradient(135deg,var(--maroon-dark),var(--maroon));color:white;">
                    <div class="row align-items-center">
                        <div class="col">
                            <div style="font-size:0.75rem;opacity:0.7;text-transform:uppercase;">Kode Booking</div>
                            <div style="font-size:1.4rem;font-weight:700;letter-spacing:2px;"><?= htmlspecialchars($b['kode_booking']) ?></div>
                            <div style="font-size:0.85rem;opacity:0.75;margin-top:4px;">
                                Dipesan pada <?= date('d F Y H:i', strtotime($b['created_at'])) ?>
                            </div>
                        </div>
                        <div class="col-auto"><?= statusBadge($b['status']) ?></div>
                    </div>
                </div>

                <div class="admin-table-card mb-4">
                    <div class="table-header"><div class="table-title">Data Acara</div></div>
                    <div class="p-4">
                        <div class="row g-3">
                            <div class="col-md-8">
                                <div style="font-size:0.75rem;color:#999;text-transform:uppercase;letter-spacing:0.5px;"><?= $b['nama_mempelai_wanita'] !== '' ? 'Mempelai' : 'Nama Acara' ?></div>
                                <div style="font-weight:600;"><?= htmlspecialchars(namaAcara($b)) ?></div>
                            </div>
                            <div class="col-md-4">
                                <div style="font-size:0.75rem;color:#999;text-transform:uppercase;letter-spacing:0.5px;">Jenis Acara</div>
                                <div style="font-weight:600;"><?= htmlspecialchars($b['nama_paket']) ?></div>
                            </div>
                            <div class="col-md-4">
                                <div style="font-size:0.75rem;color:#999;text-transform:uppercase;letter-spacing:0.5px;">Tanggal Acara</div>
                                <div style="font-weight:600;color:var(--maroon);"><?= date('d F Y', strtotime($b['tanggal_acara'])) ?></div>
                            </div>
                            <div class="col-md-4">
                                <div style="font-size:0.75rem;color:#999;text-transform:uppercase;letter-spacing:0.5px;">Jumlah Tamu</div>
                                <div style="font-weight:600;"><?= $b['jumlah_tamu'] ?> orang</div>
                            </div>
                            <div class="col-md-4">
                                <div style="font-size:0.75rem;color:#999;text-transform:uppercase;letter-spacing:0.5px;">Perkiraan Budget</div>
                                <div style="font-weight:600;"><?= !empty($b['budget']) ? formatRupiah($b['budget']) : '<span class="text-muted">-</span>' ?></div>
                            </div>
                            <?php if ($lay = layananDipilih($b)): ?>
                            <div class="col-12">
                                <div style="font-size:0.75rem;color:#999;text-transform:uppercase;letter-spacing:0.5px;">Layanan yang Diminta</div>
                                <div class="d-flex flex-wrap gap-1 mt-1">
                                    <?php foreach ($lay as $l): ?><span class="badge" style="background:var(--maroon-pale);color:var(--maroon);font-weight:500;"><?= htmlspecialchars($l) ?></span><?php endforeach; ?>
                                </div>
                            </div>
                            <?php endif; ?>
                            <div class="col-12">
                                <div style="font-size:0.75rem;color:#999;text-transform:uppercase;letter-spacing:0.5px;">Lokasi Acara</div>
                                <div style="font-weight:500;"><?= nl2br(htmlspecialchars($b['lokasi'])) ?></div>
                            </div>
                            <?php if ($b['catatan']): ?>
                            <div class="col-12">
                                <div style="font-size:0.75rem;color:#999;text-transform:uppercase;letter-spacing:0.5px;">Catatan dari Client</div>
                                <div style="color:#666;"><?= nl2br(htmlspecialchars($b['catatan'])) ?></div>
                            </div>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>

                <?php if ($b['status'] === 'Konsultasi' || ($b['status'] === 'Pending' && empty($b['bukti_pembayaran']))):
                    $lain = acaraDiTanggal($pdo, $b['tanggal_acara'], (int) $b['id']);
                    $waClient = waNumber($b['no_hp'] ?? '');
                ?>
                <div class="admin-table-card mb-4" style="border:2px solid var(--gold);">
                    <div class="table-header"><div class="table-title"><i class="bi bi-cash-coin me-2"></i><?= $b['status'] === 'Konsultasi' ? 'Tetapkan Harga Hasil Konsultasi' : 'Ubah Harga' ?></div></div>
                    <div class="p-4">
                        <?php if ($b['status'] === 'Konsultasi'): ?>
                        <p class="small text-muted mb-3">Hubungi client untuk membahas kebutuhan acara, lalu masukkan total harga yang disepakati.
                            Client akan diminta membayar DP <?= dpLabel() ?> dalam <?= BATAS_DP_HARI ?> hari.</p>
                        <?php else: ?>
                        <p class="small text-muted mb-3">Client belum mengupload bukti DP, jadi harga masih bisa diubah. Batas bayar DP saat ini:
                            <strong><?= $b['batas_dp'] ? date('d/m/Y', strtotime($b['batas_dp'])) : '-' ?></strong> (dihitung ulang jika harga diubah).</p>
                        <?php endif; ?>
                        <?php if ($lain > 0): ?>
                        <div class="alert alert-<?= $lain >= MAX_ACARA_PER_HARI ? 'danger' : 'warning' ?> py-2 small">
                            <i class="bi bi-exclamation-triangle me-1"></i>Sudah ada <?= $lain ?> acara lain yang deal di tanggal ini (maksimal <?= MAX_ACARA_PER_HARI ?>).
                        </div>
                        <?php endif; ?>
                        <form method="POST" class="row g-2 align-items-end">
                            <?= csrfField() ?><input type="hidden" name="act" value="set_harga">
                            <div class="col-md-5">
                                <label class="form-label small">Total harga disepakati</label>
                                <div class="input-group input-group-sm"><span class="input-group-text">Rp</span>
                                    <input type="text" name="total_harga" class="form-control" inputmode="numeric" required
                                           value="<?= (float) $b['total_harga'] > 0 ? number_format($b['total_harga'], 0, ',', '.') : '' ?>" placeholder="contoh: 45.000.000"></div>
                            </div>
                            <div class="col-md-7">
                                <label class="form-label small">Pesan untuk client (opsional)</label>
                                <input type="text" name="catatan_admin" class="form-control form-control-sm" maxlength="1000" placeholder="Rincian kesepakatan, misal: dekorasi tema gold, catering 300 pax">
                            </div>
                            <div class="col-12 d-flex gap-2 mt-3">
                                <button class="btn btn-maroon btn-sm" onclick="return confirm('Tetapkan harga ini? Client akan diminta membayar DP.')"><i class="bi bi-check-circle me-1"></i>Simpan Harga</button>
                                <?php if ($waClient): ?>
                                <a class="btn btn-success btn-sm" target="_blank" rel="noopener"
                                   href="https://wa.me/<?= $waClient ?>?text=<?= rawurlencode('Halo ' . $b['nama_client'] . ', terima kasih sudah mengajukan konsultasi ' . $b['kode_booking'] . ' di ' . SITE_NAME . '. Kami ingin membahas kebutuhan acara Anda.') ?>">
                                    <i class="bi bi-whatsapp me-1"></i>Chat Client</a>
                                <?php endif; ?>
                            </div>
                        </form>
                    </div>
                </div>
                <?php endif; ?>

                <!-- Payment -->
                <div class="admin-table-card">
                    <div class="table-header"><div class="table-title">Pembayaran & Bukti</div></div>
                    <div class="p-4">
                        <div class="row g-3 mb-4">
                            <div class="col-md-4 text-center p-3 rounded-xl" style="background:var(--maroon-pale);">
                                <div style="font-size:0.75rem;color:#888;">Total Harga</div>
                                <div style="font-family:var(--font-display);font-size:1.3rem;color:var(--maroon);font-weight:700;"><?= formatRupiah($b['total_harga']) ?></div>
                            </div>
                            <div class="col-md-4 text-center p-3 rounded-xl" style="background:#fdf6e8;">
                                <div style="font-size:0.75rem;color:#888;">DP (<?= dpLabel() ?>)</div>
                                <div style="font-family:var(--font-display);font-size:1.3rem;color:var(--gold);font-weight:700;"><?= formatRupiah($b['dp_amount']) ?></div>
                            </div>
                            <div class="col-md-4 text-center p-3 rounded-xl" style="background:#e8f5ee;">
                                <div style="font-size:0.75rem;color:#888;">Sisa Bayar</div>
                                <div style="font-family:var(--font-display);font-size:1.3rem;color:#198754;font-weight:700;"><?= formatRupiah($b['total_harga'] - $b['dp_amount']) ?></div>
                            </div>
                        </div>
                        <div class="row g-3">
                          <!-- Bukti DP -->
                          <div class="col-md-6">
                            <div style="font-size:0.82rem;font-weight:600;color:var(--maroon);margin-bottom:8px;"><i class="bi bi-1-circle me-1"></i>Bukti DP (<?= dpLabel() ?>)</div>
                            <?php if ($b['bukti_pembayaran']): ?>
                              <img src="<?= UPLOAD_URL_BAYAR . htmlspecialchars($b['bukti_pembayaran']) ?>" class="img-thumbnail w-100" style="max-height:200px;object-fit:cover;">
                              <form method="POST" class="mt-2">
                                <?= csrfField() ?>
                                <input type="hidden" name="status" value="Confirmed">
                                <input type="hidden" name="catatan_admin" value="DP dikonfirmasi oleh admin.">
                                <?php if ($b['status'] === 'Pending'): ?>
                                <button type="submit" class="btn btn-success btn-sm w-100"><i class="bi bi-check-circle me-1"></i>Konfirmasi DP</button>
                                <?php elseif ($b['status'] === 'Cancelled'): ?>
                                <span class="badge bg-secondary w-100 py-2"><i class="bi bi-x-circle me-1"></i>Pesanan Dibatalkan</span>
                                <?php else: ?>
                                <span class="badge bg-success w-100 py-2"><i class="bi bi-check-circle me-1"></i>DP Dikonfirmasi</span>
                                <?php endif; ?>
                              </form>
                              <?php if ($b['status'] === 'Pending'): ?>
                              <form method="POST" class="mt-2 d-flex gap-1" onsubmit="return confirm('Tolak bukti ini? Client akan diminta upload ulang.')">
                                <?= csrfField() ?><input type="hidden" name="act" value="tolak_bukti"><input type="hidden" name="jenis" value="dp">
                                <input type="text" name="catatan_admin" class="form-control form-control-sm" maxlength="200" placeholder="Alasan, misal nominal kurang" required>
                                <button class="btn btn-outline-danger btn-sm text-nowrap"><i class="bi bi-x-circle me-1"></i>Tolak</button>
                              </form>
                              <?php endif; ?>
                            <?php else: ?>
                              <div class="text-center py-4" style="background:#fff3cd;border-radius:10px;"><i class="bi bi-clock" style="font-size:2rem;color:#f57c00;"></i><p class="mt-2 mb-0" style="font-size:0.8rem;color:#856404;">Belum upload bukti DP</p></div>
                            <?php endif; ?>
                          </div>
                          <!-- Bukti Pelunasan -->
                          <div class="col-md-6">
                            <div style="font-size:0.82rem;font-weight:600;color:var(--maroon);margin-bottom:8px;"><i class="bi bi-2-circle me-1"></i>Bukti Pelunasan (<?= lunasLabel() ?>)</div>
                            <?php if (!empty($b['bukti_pelunasan'])): ?>
                              <img src="<?= UPLOAD_URL_BAYAR . htmlspecialchars($b['bukti_pelunasan']) ?>" class="img-thumbnail w-100" style="max-height:200px;object-fit:cover;">
                              <form method="POST" class="mt-2">
                                <?= csrfField() ?>
                                <input type="hidden" name="status" value="Completed">
                                <input type="hidden" name="catatan_admin" value="Pelunasan dikonfirmasi. Pembayaran lunas.">
                                <?php if ($b['status'] === 'Confirmed' && empty($b['cancel_requested'])): ?>
                                <button type="submit" class="btn btn-success btn-sm w-100"><i class="bi bi-check-circle me-1"></i>Konfirmasi Lunas</button>
                                <?php elseif ($b['status'] === 'Confirmed'): ?>
                                <span class="badge bg-warning text-dark w-100 py-2">Ditahan: ada pengajuan batal</span>
                                <?php elseif ($b['status'] === 'Cancelled'): ?>
                                <span class="badge bg-secondary w-100 py-2"><i class="bi bi-x-circle me-1"></i>Pesanan Dibatalkan</span>
                                <?php else: ?>
                                <span class="badge bg-success w-100 py-2"><i class="bi bi-check-circle me-1"></i>LUNAS</span>
                                <?php endif; ?>
                              </form>
                              <?php if ($b['status'] === 'Confirmed'): ?>
                              <form method="POST" class="mt-2 d-flex gap-1" onsubmit="return confirm('Tolak bukti ini? Client akan diminta upload ulang.')">
                                <?= csrfField() ?><input type="hidden" name="act" value="tolak_bukti"><input type="hidden" name="jenis" value="pelunasan">
                                <input type="text" name="catatan_admin" class="form-control form-control-sm" maxlength="200" placeholder="Alasan, misal nominal kurang" required>
                                <button class="btn btn-outline-danger btn-sm text-nowrap"><i class="bi bi-x-circle me-1"></i>Tolak</button>
                              </form>
                              <?php endif; ?>
                            <?php else: ?>
                              <div class="text-center py-4" style="background:var(--maroon-pale);border-radius:10px;"><i class="bi bi-lock" style="font-size:2rem;color:#ccc;"></i><p class="mt-2 mb-0" style="font-size:0.8rem;color:#aaa;">Belum upload bukti pelunasan</p></div>
                            <?php endif; ?>
                          </div>
                        </div>
                    </div>
                </div>
                <div id="vendor-acara"><?php renderVendorAcara($pdo, $b); ?></div>
            </div>

            <!-- Right: Client Info + Update Status -->
            <div class="col-lg-4">
                <!-- Client Info -->
                <div class="admin-table-card mb-4">
                    <div class="table-header"><div class="table-title">Info Client</div></div>
                    <div class="p-4">
                        <div class="text-center mb-3">
                            <div class="mx-auto d-flex align-items-center justify-content-center rounded-circle mb-2"
                                 style="width:56px;height:56px;background:var(--maroon);color:white;font-family:var(--font-display);font-size:1.5rem;font-weight:700;">
                                <?= htmlspecialchars(strtoupper(substr($b['nama_client'], 0, 1))) ?>
                            </div>
                            <div style="font-weight:600;"><?= htmlspecialchars($b['nama_client']) ?></div>
                        </div>
                        <div class="d-flex gap-2 mb-2 align-items-center">
                            <i class="bi bi-telephone" style="color:var(--maroon);"></i>
                            <span style="font-size:0.88rem;"><?= htmlspecialchars($b['no_hp']) ?></span>
                        </div>
                        <div class="d-flex gap-2 align-items-center">
                            <i class="bi bi-envelope" style="color:var(--maroon);"></i>
                            <span style="font-size:0.88rem;"><?= htmlspecialchars($b['email']) ?></span>
                        </div>
                    </div>
                </div>

                <!-- Pembatalan & Refund -->
                <?php if ($b['status'] === 'Cancelled'): ?>
                <div class="admin-table-card mb-4">
                    <div class="table-header"><div class="table-title">Pembatalan &amp; Refund</div></div>
                    <div class="p-4" style="font-size:0.88rem;">
                        <div>Dibatalkan oleh: <strong><?= htmlspecialchars($b['cancelled_by'] ?: '-') ?></strong></div>
                        <?php if (!empty($b['cancelled_at'])): ?><div>Tanggal: <?= date('d M Y H:i', strtotime($b['cancelled_at'])) ?></div><?php endif; ?>
                        <?php if (!empty($b['cancel_reason'])): ?><div class="mt-1">Alasan: <?= nl2br(htmlspecialchars($b['cancel_reason'])) ?></div><?php endif; ?>
                        <hr>
                        <?php if ((float) $b['refund_amount'] > 0): ?>
                        <div>Refund: <strong style="color:var(--maroon);"><?= formatRupiah($b['refund_amount']) ?></strong></div>
                        <?php if (!empty($b['refund_done'])): ?>
                        <span class="badge bg-success mt-2"><i class="bi bi-check-circle me-1"></i>Sudah ditransfer</span>
                        <?php else: ?>
                        <span class="badge bg-warning text-dark mt-2">Belum ditransfer</span>
                        <form method="POST" class="mt-3" onsubmit="return confirm('Tandai refund sudah ditransfer ke client?');">
                            <?= csrfField() ?><input type="hidden" name="act" value="refund_done">
                            <button type="submit" class="btn btn-sm btn-success w-100"><i class="bi bi-cash-coin me-1"></i>Tandai Refund Sudah Ditransfer</button>
                        </form>
                        <?php endif; ?>
                        <?php else: ?>
                        <div class="text-muted">Tidak ada pengembalian dana.</div>
                        <?php endif; ?>
                    </div>
                </div>
                <?php elseif (!empty($b['cancel_requested']) && $b['status'] === 'Confirmed'): ?>
                <div class="admin-table-card mb-4" style="border:2px solid #dc3545;">
                    <div class="table-header"><div class="table-title" style="color:#dc3545;"><i class="bi bi-exclamation-octagon me-1"></i>Pengajuan Pembatalan</div></div>
                    <div class="p-4" style="font-size:0.88rem;">
                        <div>Diajukan: <?= !empty($b['cancel_requested_at']) ? date('d M Y H:i', strtotime($b['cancel_requested_at'])) : '-' ?></div>
                        <div class="mt-1">Alasan client:<br><em><?= nl2br(htmlspecialchars($b['cancel_reason'] ?? '-')) ?></em></div>
                        <hr>
                        <div>Sisa waktu ke acara: <strong><?= $calc['days'] ?> hari</strong></div>
                        <div>Kebijakan: <?= $calc['percent'] ?>% dari DP <?= formatRupiah($calc['dp']) ?> = <?= formatRupiah($calc['refund_dp']) ?></div>
                        <?php if ($calc['refund_pelunasan'] > 0): ?>
                        <div>Pelunasan belum diverifikasi (dikembalikan penuh): <?= formatRupiah($calc['refund_pelunasan']) ?></div>
                        <?php endif; ?>
                        <div class="mt-1">Saran refund: <strong style="color:var(--maroon);"><?= formatRupiah($calc['amount']) ?></strong></div>
                        <form method="POST" class="mt-3">
                            <?= csrfField() ?><input type="hidden" name="act" value="approve_cancel">
                            <label class="form-label mb-1">Nominal refund (Rp)</label>
                            <input type="text" name="refund_amount" inputmode="numeric" class="form-control mb-2" value="<?= (int) $calc['amount'] ?>">
                            <label class="form-label mb-1">Catatan untuk client</label>
                            <textarea name="catatan_admin" class="form-control mb-2" rows="2" placeholder="Opsional"></textarea>
                            <button type="submit" class="btn btn-danger w-100 mb-2" onclick="return confirm('Setujui pembatalan? Pesanan akan berstatus Cancelled dan tanggal dilepas.');">
                                <i class="bi bi-x-circle me-1"></i>Setujui Pembatalan
                            </button>
                        </form>
                        <form method="POST">
                            <?= csrfField() ?><input type="hidden" name="act" value="reject_cancel">
                            <input type="hidden" name="catatan_admin" value="">
                            <button type="submit" class="btn btn-outline-secondary w-100" onclick="return confirm('Tolak pengajuan dan lanjutkan pesanan?');">
                                <i class="bi bi-arrow-counterclockwise me-1"></i>Tolak Pengajuan
                            </button>
                        </form>
                    </div>
                </div>
                <?php elseif (in_array($b['status'], ['Pending', 'Confirmed'], true)): ?>
                <div class="p-3 rounded-xl mb-4" style="background:#fff8e1;border:1px solid #ffe082;font-size:0.82rem;color:#7a5a00;">
                    <i class="bi bi-info-circle me-1"></i>Jika dibatalkan sekarang (sisa <?= $calc['days'] ?> hari):
                    refund <strong><?= formatRupiah($calc['amount']) ?></strong>.
                    <?php if ($calc['manual_check']): ?><br>Client sudah upload bukti DP yang belum diverifikasi — cek mutasi rekening dulu.<?php endif; ?>
                    <br>Memilih <em>Cancelled</em> di bawah memakai refund otomatis ini.
                </div>
                <?php endif; ?>

                <!-- Update Status -->
                <div class="admin-table-card">
                    <div class="table-header"><div class="table-title">Update Status</div></div>
                    <div class="p-4">
                        <form method="POST">
                            <?= csrfField() ?>
                            <div class="mb-3">
                                <label class="form-label">Status Pesanan</label>
                                <select name="status" class="form-select" required>
                                    <?php foreach ($statuses as $s): ?>
                                    <option value="<?= htmlspecialchars($s) ?>" <?= $b['status'] === $s ? 'selected' : '' ?>><?= htmlspecialchars($s) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="mb-3">
                                <label class="form-label">Catatan untuk Client</label>
                                <textarea name="catatan_admin" class="form-control" rows="4" 
                                          placeholder="Catatan verifikasi, instruksi, dll..."><?= htmlspecialchars($b['catatan_admin']) ?></textarea>
                            </div>
                            <div class="d-grid">
                                <button type="submit" class="btn btn-maroon">
                                    <i class="bi bi-check2-circle me-2"></i>Simpan Perubahan
                                </button>
                            </div>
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
