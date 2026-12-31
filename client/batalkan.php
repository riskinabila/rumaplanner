<?php
// Pembatalan / pengajuan pembatalan booking oleh client.
//  - Pending   : langsung dibatalkan (DP belum dikonfirmasi)
//  - Confirmed : hanya bisa MENGAJUKAN; admin yang memutuskan & menghitung refund
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/koneksi.php';
require_once __DIR__ . '/../includes/session.php';
requireClient();

$back = BASE_URL . 'client/riwayat.php';
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') { header('Location: ' . $back); exit(); }
requireCsrf();

$id     = (int) ($_POST['id'] ?? 0);
$mode   = $_POST['mode'] ?? '';
$reason = textCut(sanitize($pdo, $_POST['alasan'] ?? ''), 500);

$st = $pdo->prepare("SELECT * FROM booking WHERE id=? AND id_user=?");
$st->execute([$id, $_SESSION['user_id']]);
$b = $st->fetch();

if (!$b) {
    setFlash('error', 'Pesanan tidak ditemukan.');
} elseif ($mode === 'withdraw') {
    // Tarik kembali pengajuan batal
    $u = $pdo->prepare("UPDATE booking SET cancel_requested=0, cancel_reason=NULL, cancel_requested_at=NULL,
                        updated_at=CURRENT_TIMESTAMP WHERE id=? AND status='Confirmed' AND cancel_requested=1");
    $u->execute([$id]);
    setFlash($u->rowCount() ? 'success' : 'error',
             $u->rowCount() ? 'Pengajuan pembatalan ditarik. Pesanan Anda tetap berjalan.' : 'Tidak ada pengajuan yang bisa ditarik.');
} elseif ($mode !== 'cancel') {
    setFlash('error', 'Permintaan tidak valid.');
} elseif (daysUntilEvent($b['tanggal_acara']) < 0) {
    setFlash('error', 'Acara sudah lewat, pesanan tidak dapat dibatalkan.');
} elseif (in_array($b['status'], ['Konsultasi', 'Pending'], true)) {
    $calc = calcRefund($b);
    $note = 'Dibatalkan oleh client.' . ($reason !== '' ? ' Alasan: ' . $reason : '');
    if ($calc['manual_check']) {
        $note .= ' Client sudah mengupload bukti DP yang belum diverifikasi — harap cek mutasi rekening dan proses pengembalian bila dana sudah masuk.';
    }
    if (cancelBooking($pdo, $id, 'client', $reason, 0, $note)) {
        setFlash('success', 'Pesanan berhasil dibatalkan.');
    } else {
        setFlash('error', 'Pesanan tidak dapat dibatalkan.');
    }
} elseif ($b['status'] === 'Confirmed' && !ALLOW_CANCEL_AFTER_DP) {
    setFlash('error', 'DP sudah dikonfirmasi sehingga pesanan tidak dapat dibatalkan. Hubungi admin bila ada keadaan khusus.');
} elseif ($b['status'] === 'Confirmed') {
    if ($b['cancel_requested']) {
        setFlash('warning', 'Pengajuan pembatalan sudah dikirim dan menunggu keputusan admin.');
    } elseif (textLen($reason) < 10) {
        setFlash('error', 'Mohon isi alasan pembatalan (minimal 10 karakter).');
    } else {
        $u = $pdo->prepare("UPDATE booking SET cancel_requested=1, cancel_reason=?, cancel_requested_at=CURRENT_TIMESTAMP,
                            updated_at=CURRENT_TIMESTAMP WHERE id=? AND status='Confirmed'");
        $u->execute([$reason, $id]);
        setFlash('success', 'Pengajuan pembatalan terkirim. Admin akan menghubungi Anda untuk proses selanjutnya.');
    }
} else {
    setFlash('error', 'Pesanan dengan status ini tidak dapat dibatalkan.');
}
header('Location: ' . $back);
exit();
