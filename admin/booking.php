<?php
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/koneksi.php';
require_once __DIR__ . '/../includes/session.php';
requireAdmin();

// Filter by status / pengajuan batal
$statuses = BOOKING_STATUSES;
$filter_status = in_array($_GET['status'] ?? '', $statuses, true) ? $_GET['status'] : '';
$filter_batal  = ($_GET['batal'] ?? '') === '1';

$where  = [];
$params = [];
if ($filter_status) { $where[] = 'b.status=?'; $params[] = $filter_status; }
if ($filter_batal)  { $where[] = "b.cancel_requested=1 AND b.status='Confirmed'"; }
$sql = "SELECT b.*, u.nama as nama_client, u.no_hp, p.nama_paket FROM booking b
        JOIN users u ON b.id_user=u.id JOIN paket p ON b.id_paket=p.id"
     . ($where ? ' WHERE ' . implode(' AND ', $where) : '')
     . " ORDER BY b.created_at DESC";
$stmtBook = $pdo->prepare($sql);
$stmtBook->execute($params);
$bookings = $stmtBook->fetchAll();
$jumlahBatal = (int) $pdo->query("SELECT COUNT(*) FROM booking WHERE cancel_requested=1 AND status='Confirmed'")->fetchColumn();
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Kelola Booking — <?= SITE_NAME ?></title>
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
            <div style="font-family:var(--font-display);font-size:1.3rem;color:var(--maroon);font-weight:600;">Data Booking</div>
        </div>
    </div>

    <div class="admin-content">
        <?php showFlash(); ?>

        <!-- Filter -->
        <div class="mb-4 d-flex gap-2 flex-wrap">
            <a href="booking.php" class="btn btn-sm <?= (!$filter_status && !$filter_batal) ? 'btn-maroon' : 'btn-outline-secondary' ?>">Semua</a>
            <?php foreach ($statuses as $s): ?>
            <a href="booking.php?status=<?= urlencode($s) ?>" class="btn btn-sm <?= $filter_status === $s ? 'btn-maroon' : 'btn-outline-secondary' ?>"><?= htmlspecialchars($s) ?></a>
            <?php endforeach; ?>
            <a href="booking.php?batal=1" class="btn btn-sm <?= $filter_batal ? 'btn-danger' : 'btn-outline-danger' ?>">
                Pengajuan Batal<?= $jumlahBatal ? ' (' . $jumlahBatal . ')' : '' ?>
            </a>
        </div>

        <div class="admin-table-card">
            <div class="table-header">
                <div class="table-title">Daftar Booking (<?= count($bookings) ?>)</div>
            </div>
            <div class="table-responsive">
                <table class="table">
                    <thead>
                        <tr>
                            <th>Kode</th>
                            <th>Client</th>
                            <th>Nama Acara</th>
                            <th>Jenis Acara</th>
                            <th>Tgl Acara</th>
                            <th>Total</th>
                            <th>Bukti DP</th>
                            <th>Status</th>
                            <th>Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php if (empty($bookings)): ?>
                    <tr><td colspan="9" class="text-center text-muted py-4">Tidak ada data</td></tr>
                    <?php else: ?>
                    <?php foreach ($bookings as $b): ?>
                    <tr>
                        <td><strong style="color:var(--maroon);font-size:0.78rem;"><?= htmlspecialchars($b['kode_booking']) ?></strong></td>
                        <td>
                            <div style="font-size:0.88rem;"><?= htmlspecialchars($b['nama_client']) ?></div>
                            <div style="font-size:0.75rem;color:#999;"><?= htmlspecialchars($b['no_hp']) ?></div>
                        </td>
                        <td style="font-size:0.83rem;"><?= htmlspecialchars(namaAcara($b)) ?></td>
                        <td><span class="badge" style="background:var(--maroon-pale);color:var(--maroon);font-size:0.75rem;"><?= htmlspecialchars($b['nama_paket']) ?></span></td>
                        <td style="font-size:0.83rem;"><?= date('d M Y', strtotime($b['tanggal_acara'])) ?></td>
                        <td style="font-size:0.83rem;font-weight:600;color:var(--maroon);"><?= (float)$b['total_harga'] > 0 ? formatRupiah($b['total_harga']) : '<span class="text-muted fw-normal">Belum ada harga</span>' ?></td>
                        <td>
                            <?php if ($b['bukti_pembayaran']): ?>
                                <a href="<?= UPLOAD_URL_BAYAR . htmlspecialchars($b['bukti_pembayaran']) ?>" target="_blank" 
                                   class="btn btn-sm btn-outline-success">
                                    <i class="bi bi-image me-1"></i>Lihat
                                </a>
                            <?php else: ?>
                                <span class="badge bg-secondary">Belum</span>
                            <?php endif; ?>
                        </td>
                        <td><?= statusBadge($b['status']) ?>
                            <?php if (!empty($b['cancel_requested']) && $b['status'] === 'Confirmed'): ?>
                            <span class="badge bg-danger">Pengajuan Batal</span>
                            <?php elseif ($b['status'] === 'Cancelled' && (float) $b['refund_amount'] > 0 && empty($b['refund_done'])): ?>
                            <span class="badge bg-warning text-dark">Refund belum</span>
                            <?php endif; ?></td>
                        <td>
                            <a href="booking-detail.php?id=<?= $b['id'] ?>" class="btn btn-sm btn-maroon">
                                <i class="bi bi-eye me-1"></i>Detail
                            </a>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                    <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script src="<?= BASE_URL ?>assets/js/main.js"></script>
</body>
</html>
