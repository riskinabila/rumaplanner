<?php
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/koneksi.php';
require_once __DIR__ . '/../includes/session.php';
requireClient();

$user_id = $_SESSION['user_id'];
$stmt = $pdo->prepare("SELECT b.*, p.nama_paket, p.kategori FROM booking b JOIN paket p ON b.id_paket=p.id WHERE b.id_user=? ORDER BY b.created_at DESC");
$stmt->execute([$user_id]);
$bookings = $stmt->fetchAll();
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Pesanan Saya — <?= SITE_NAME ?></title>
    <link rel="shortcut icon" href="<?= BASE_URL ?>assets/images/icon.jpg">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.0/font/bootstrap-icons.css">
    <link rel="stylesheet" href="<?= BASE_URL ?>assets/css/style.css">
</head>
<body>
<?php include '../includes/navbar.php'; ?>

<div class="page-header" style="padding-top:100px;">
    <div class="container">
        <h1>Pesanan Saya</h1>
        <p style="color:rgba(255,255,255,0.75);">Halo, <?= htmlspecialchars($_SESSION['nama']) ?>! Berikut riwayat pemesanan Anda.</p>
    </div>
</div>

<section class="section-padding">
    <div class="container">
        <?php showFlash(); ?>

        <?php if (empty($bookings)): ?>
        <div class="text-center py-5">
            <i class="bi bi-calendar-x" style="font-size:4rem;color:#ddd;"></i>
            <h4 class="mt-3" style="color:#aaa;">Belum ada pesanan</h4>
            <p style="color:#bbb;">Yuk, mulai rencanakan pernikahan impian Anda!</p>
            <a href="<?= BASE_URL ?>client/form-booking.php" class="btn btn-maroon mt-2">Ajukan Konsultasi Gratis</a>
        </div>
        <?php else: ?>
        <div class="row g-4">
            <?php foreach ($bookings as $b): ?>
            <div class="col-12">
                <div class="form-card" style="padding:0;overflow:hidden;">
                    <div class="row g-0">
                        <!-- Left color bar -->
                        <div class="col-auto" style="width:6px;background:var(--maroon);"></div>
                        <div class="col p-4">
                            <div class="row align-items-start g-3">
                                <div class="col-md-7">
                                    <div class="d-flex align-items-center gap-3 mb-2">
                                        <span style="font-family:var(--font-display);font-size:1.2rem;color:var(--maroon);font-weight:600;">
                                            <?= htmlspecialchars(namaAcara($b)) ?>
                                        </span>
                                        <?= statusBadge($b['status']) ?>
                                        <?php if (!empty($b['cancel_requested']) && $b['status'] === 'Confirmed'): ?>
                                        <span class="badge bg-warning text-dark"><i class="bi bi-hourglass-split me-1"></i>Pengajuan Batal</span>
                                        <?php endif; ?>
                                    </div>
                                    <div class="d-flex flex-wrap gap-3 mb-2">
                                        <span style="font-size:0.83rem;color:#777;">
                                            <i class="bi bi-tag me-1 text-maroon"></i><?= htmlspecialchars($b['nama_paket']) ?>
                                        </span>
                                        <span style="font-size:0.83rem;color:#777;">
                                            <i class="bi bi-calendar3 me-1 text-maroon"></i><?= date('d F Y', strtotime($b['tanggal_acara'])) ?>
                                        </span>
                                        <span style="font-size:0.83rem;color:#777;">
                                            <i class="bi bi-people me-1 text-maroon"></i><?= $b['jumlah_tamu'] ?> tamu
                                        </span>
                                    </div>
                                    <div style="font-size:0.83rem;color:#888;">
                                        <i class="bi bi-geo-alt me-1"></i><?= htmlspecialchars(substr($b['lokasi'], 0, 70)) ?>...
                                    </div>
                                    <div style="font-size:0.78rem;color:#aaa;margin-top:8px;">
                                        Kode: <strong style="color:var(--maroon);"><?= htmlspecialchars($b['kode_booking']) ?></strong>
                                        · Dipesan <?= date('d M Y', strtotime($b['created_at'])) ?>
                                    </div>
                                    <?php if ($b['status'] === 'Cancelled'): ?>
                                    <div class="mt-3 p-3 rounded" style="background:#fdf0f0;border:1px solid #f1c6c6;font-size:0.82rem;color:#7a2a2a;">
                                        <div class="fw-semibold mb-1"><i class="bi bi-x-circle me-1"></i>Pesanan dibatalkan<?= !empty($b['cancelled_at']) ? ' pada ' . date('d M Y', strtotime($b['cancelled_at'])) : '' ?></div>
                                        <?php if (!empty($b['cancel_reason'])): ?><div>Alasan: <?= htmlspecialchars($b['cancel_reason']) ?></div><?php endif; ?>
                                        <?php if ((float)($b['refund_amount'] ?? 0) > 0): ?>
                                        <div class="mt-1">Pengembalian dana: <strong><?= formatRupiah($b['refund_amount']) ?></strong>
                                            — <?= !empty($b['refund_done']) ? '<span class="text-success fw-semibold">sudah ditransfer</span>' : '<span class="fw-semibold">sedang diproses admin</span>' ?></div>
                                        <?php elseif (!empty($b['dp_amount']) && !empty($b['bukti_pembayaran'])): ?>
                                        <div class="mt-1">DP tidak dikembalikan sesuai kebijakan pembatalan.</div>
                                        <?php endif; ?>
                                    </div>
                                    <?php elseif (!empty($b['cancel_requested'])): ?>
                                    <div class="mt-3 p-3 rounded" style="background:#fff8e1;border:1px solid #ffe082;font-size:0.82rem;color:#7a5a00;">
                                        <i class="bi bi-hourglass-split me-1"></i>Pengajuan pembatalan Anda menunggu keputusan admin.
                                        <?php if (!empty($b['cancel_reason'])): ?><div class="mt-1">Alasan Anda: <?= htmlspecialchars($b['cancel_reason']) ?></div><?php endif; ?>
                                    </div>
                                    <?php elseif ($b['status'] === 'Konsultasi'): ?>
                                    <div class="mt-3 p-3 rounded" style="background:#e8f4fd;border:1px solid #b6dcf5;font-size:0.82rem;color:#0b4f7a;">
                                        <i class="bi bi-chat-dots me-1"></i>Permintaan konsultasi diterima. Tim kami akan menghubungi Anda via WhatsApp untuk membahas kebutuhan dan harga.
                                        <?php if ($lay = layananDipilih($b)): ?><div class="mt-1">Layanan: <?= htmlspecialchars(implode(', ', $lay)) ?></div><?php endif; ?>
                                    </div>
                                    <?php elseif ($b['status'] === 'Pending'): ?>
                                    <div class="mt-3 p-3 rounded" style="background:#fff8e1;border:1px solid #ffe082;font-size:0.82rem;color:#7a5a00;">
                                        <?php if (empty($b['bukti_pembayaran'])): ?>
                                        <i class="bi bi-clock me-1"></i>Harga sudah disepakati. Bayar DP <strong><?= formatRupiah($b['dp_amount']) ?></strong>
                                        <?php if (!empty($b['batas_dp'])): ?>paling lambat <strong><?= date('d M Y', strtotime($b['batas_dp'])) ?></strong>, lewat dari itu pesanan dibatalkan otomatis.<?php endif; ?>
                                        <?php else: ?>
                                        <i class="bi bi-hourglass-split me-1"></i>Bukti DP sedang diverifikasi oleh tim kami.
                                        <?php endif; ?>
                                        <?php if (!empty($b['catatan_admin'])): ?><div class="mt-1">Pesan admin: <?= htmlspecialchars($b['catatan_admin']) ?></div><?php endif; ?>
                                    </div>
                                    <?php endif; ?>
                                </div>
                                <div class="col-md-3 text-md-center">
                                    <div style="font-size:0.75rem;color:#aaa;margin-bottom:4px;">Total Harga</div>
                                    <?php if ($b['status'] === 'Konsultasi'): ?>
                                    <div style="font-size:0.9rem;color:#888;font-weight:600;">Menunggu penawaran</div>
                                    <?php elseif ($b['status'] === 'Cancelled' && (float) $b['total_harga'] <= 0): ?>
                                    <div style="font-size:0.9rem;color:#aaa;">-</div>
                                    <?php else: ?>
                                    <div style="font-family:var(--font-display);font-size:1.3rem;color:var(--maroon);font-weight:700;"><?= formatRupiah($b['total_harga']) ?></div>
                                    <div style="font-size:0.78rem;color:#888;">DP: <?= formatRupiah($b['dp_amount']) ?></div>
                                    <?php endif; ?>
                                    <?php if (in_array($b['status'], ['Konsultasi'], true) || ($b['status'] === 'Cancelled' && empty($b['bukti_pembayaran']))): ?>
                                    <?php elseif ($b['bukti_pembayaran']): ?>
                                        <div class="mt-1"><span class="badge bg-success" style="font-size:0.72rem;"><i class="bi bi-check2 me-1"></i>Bukti Terupload</span></div>
                                    <?php else: ?>
                                        <div class="mt-1"><span class="badge bg-warning text-dark" style="font-size:0.72rem;"><i class="bi bi-exclamation me-1"></i>Belum Upload</span></div>
                                    <?php endif; ?>
                                </div>
                                <div class="col-md-2 d-flex flex-column gap-2">
                                    <?php if ($b['status'] === 'Konsultasi'): ?>
                                    <a href="https://wa.me/<?= WA_ADMIN ?>?text=<?= rawurlencode('Halo Ruma Planner, saya ingin melanjutkan konsultasi ' . $b['kode_booking'] . '.') ?>" target="_blank" rel="noopener" class="btn btn-success btn-sm">
                                        <i class="bi bi-whatsapp me-1"></i>Chat Admin
                                    </a>
                                    <?php elseif ($b['status'] === 'Cancelled' && (float) $b['total_harga'] <= 0): ?>
                                    <?php else: ?>
                                    <a href="pembayaran.php?id=<?= $b['id'] ?>" class="btn btn-maroon btn-sm">
                                        <?php if (in_array($b['status'], ['Completed', 'Cancelled'], true)): ?>
                                        <i class="bi bi-receipt me-1"></i>Lihat Pembayaran
                                        <?php elseif ($b['status']==='Confirmed'): ?>
                                        <i class="bi bi-credit-card me-1"></i>Bayar Pelunasan
                                        <?php else: ?>
                                        <i class="bi bi-upload me-1"></i>Upload Pembayaran
                                        <?php endif; ?>
                                    </a>
                                    <?php endif; ?>
                                    <?php
                                    $bisaBatal = daysUntilEvent($b['tanggal_acara']) >= 0;
                                    $calc = calcRefund($b);
                                    ?>
                                    <?php if ($bisaBatal && in_array($b['status'], ['Konsultasi', 'Pending'], true)): ?>
                                    <button class="btn btn-outline-danger btn-sm" data-bs-toggle="modal" data-bs-target="#modalBatal<?= $b['id'] ?>">
                                        <i class="bi bi-x-circle me-1"></i>Batalkan Pesanan
                                    </button>
                                    <?php elseif ($bisaBatal && $b['status'] === 'Confirmed' && empty($b['cancel_requested']) && ALLOW_CANCEL_AFTER_DP): ?>
                                    <button class="btn btn-outline-danger btn-sm" data-bs-toggle="modal" data-bs-target="#modalBatal<?= $b['id'] ?>">
                                        <i class="bi bi-x-circle me-1"></i>Ajukan Pembatalan
                                    </button>
                                    <?php elseif ($b['status'] === 'Confirmed' && !empty($b['cancel_requested'])): ?>
                                    <form method="POST" action="<?= BASE_URL ?>client/batalkan.php" onsubmit="return confirm('Tarik pengajuan pembatalan?');">
                                        <?= csrfField() ?>
                                        <input type="hidden" name="id" value="<?= (int)$b['id'] ?>">
                                        <input type="hidden" name="mode" value="withdraw">
                                        <button type="submit" class="btn btn-outline-secondary btn-sm w-100"><i class="bi bi-arrow-counterclockwise me-1"></i>Tarik Pengajuan</button>
                                    </form>
                                    <?php elseif ($b['status'] === 'Confirmed' && !ALLOW_CANCEL_AFTER_DP): ?>
                                    <div class="text-muted" style="font-size:0.75rem;"><i class="bi bi-lock me-1"></i>DP sudah dikonfirmasi, pesanan tidak dapat dibatalkan.</div>
                                    <?php endif; ?>

                                    <?php if ($bisaBatal && (in_array($b['status'], ['Konsultasi', 'Pending'], true) || ($b['status'] === 'Confirmed' && ALLOW_CANCEL_AFTER_DP)) && empty($b['cancel_requested'])): ?>
                                    <!-- Modal Pembatalan -->
                                    <div class="modal fade" id="modalBatal<?= $b['id'] ?>" tabindex="-1">
                                        <div class="modal-dialog modal-dialog-centered">
                                            <form method="POST" action="<?= BASE_URL ?>client/batalkan.php" class="modal-content">
                                                <?= csrfField() ?>
                                                <input type="hidden" name="id" value="<?= (int)$b['id'] ?>">
                                                <input type="hidden" name="mode" value="cancel">
                                                <div class="modal-header" style="background:var(--maroon);color:white;">
                                                    <h5 class="modal-title"><i class="bi bi-x-circle me-2"></i><?= $b['status'] !== 'Confirmed' ? 'Batalkan Pesanan' : 'Ajukan Pembatalan' ?></h5>
                                                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                                                </div>
                                                <div class="modal-body" style="font-size:0.9rem;">
                                                    <p class="mb-2"><strong><?= htmlspecialchars($b['kode_booking']) ?></strong> — <?= htmlspecialchars(namaAcara($b)) ?></p>
                                                    <?php if ($b['status'] !== 'Confirmed'): ?>
                                                    <p>Pesanan akan dibatalkan langsung dan tanggal acara dilepas kembali.</p>
                                                    <?php if ($calc['manual_check']): ?>
                                                    <div class="alert alert-warning py-2">Anda sudah mengupload bukti DP yang belum diverifikasi. Jika dana sudah Anda transfer, admin akan mengecek dan menghubungi Anda untuk pengembalian.</div>
                                                    <?php endif; ?>
                                                    <?php else: ?>
                                                    <div class="p-3 rounded mb-3" style="background:#fff8e1;border:1px solid #ffe082;">
                                                        <div class="fw-semibold mb-1">Kebijakan pembatalan</div>
                                                        <ul class="mb-2 ps-3">
                                                            <?php foreach (cancelPolicyLines() as $line): ?><li><?= htmlspecialchars($line) ?></li><?php endforeach; ?>
                                                        </ul>
                                                        <div>Sisa <strong><?= $calc['days'] ?> hari</strong> menuju acara. Perkiraan pengembalian: <strong><?= formatRupiah($calc['amount']) ?></strong>
                                                            (<?= $calc['percent'] ?>% dari DP<?= $calc['refund_pelunasan'] > 0 ? ' + pelunasan yang belum diverifikasi' : '' ?>).
                                                            Keputusan akhir ada di admin.</div>
                                                    </div>
                                                    <?php endif; ?>
                                                    <label class="form-label">Alasan pembatalan<?= $b['status'] === 'Confirmed' ? ' <span class="text-danger">*</span>' : ' (opsional)' ?></label>
                                                    <textarea name="alasan" class="form-control" rows="3" maxlength="500"
                                                              <?= $b['status'] === 'Confirmed' ? 'required minlength="10"' : '' ?>
                                                              placeholder="Ceritakan singkat alasan pembatalan..."></textarea>
                                                </div>
                                                <div class="modal-footer">
                                                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Kembali</button>
                                                    <button type="submit" class="btn btn-danger"><?= $b['status'] !== 'Confirmed' ? 'Ya, Batalkan' : 'Kirim Pengajuan' ?></button>
                                                </div>
                                            </form>
                                        </div>
                                    </div>
                                    <?php endif; ?>

                                    <?php if ($b['catatan_admin']): ?>
                                    <button class="btn btn-outline-maroon btn-sm" data-bs-toggle="modal" data-bs-target="#modalCatatan<?= $b['id'] ?>">
                                        <i class="bi bi-chat-text me-1"></i>Catatan Admin
                                    </button>
                                    <!-- Modal Catatan Admin -->
                                    <div class="modal fade" id="modalCatatan<?= $b['id'] ?>" tabindex="-1">
                                        <div class="modal-dialog modal-dialog-centered">
                                            <div class="modal-content">
                                                <div class="modal-header" style="background:var(--maroon);color:white;">
                                                    <h5 class="modal-title"><i class="bi bi-chat-text me-2"></i>Catatan dari Admin</h5>
                                                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                                                </div>
                                                <div class="modal-body">
                                                    <p><?= nl2br(htmlspecialchars($b['catatan_admin'])) ?></p>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>

        <div class="text-center mt-5">
            <a href="<?= BASE_URL ?>client/form-booking.php" class="btn btn-outline-maroon">
                <i class="bi bi-plus-circle me-2"></i>Ajukan Konsultasi Baru
            </a>
        </div>
    </div>
</section>


<?php include '../includes/footer.php'; ?>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script src="<?= BASE_URL ?>assets/js/main.js"></script>
</body>
</html>
