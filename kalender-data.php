<?php
// Data ketersediaan tanggal (JSON) untuk kalender "Cek Ketersediaan".
// Hanya mengirim status per tanggal, tanpa data client.
require_once 'includes/config.php';
require_once 'includes/koneksi.php';

header('Content-Type: application/json; charset=utf-8');

$bulan = $_GET['bulan'] ?? date('Y-m');
if (!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $bulan)) {
    http_response_code(400);
    echo json_encode(['error' => 'Format bulan tidak valid']);
    exit();
}

$awal  = $bulan . '-01';
$akhir = date('Y-m-t', strtotime($awal));

// Tanggal yang sudah deal (Pending/Confirmed/Completed) dihitung ke kapasitas.
$st = $pdo->prepare("SELECT tanggal_acara, COUNT(*) FROM booking
                     WHERE tanggal_acara BETWEEN ? AND ? AND status IN ('Pending','Confirmed','Completed')
                     GROUP BY tanggal_acara");
$st->execute([$awal, $akhir]);
$deal = $st->fetchAll(PDO::FETCH_KEY_PAIR);

// Tanggal yang baru ada permintaan konsultasi (belum deal harga).
$st = $pdo->prepare("SELECT DISTINCT tanggal_acara FROM booking
                     WHERE tanggal_acara BETWEEN ? AND ? AND status='Konsultasi'");
$st->execute([$awal, $akhir]);
$konsultasi = array_flip($st->fetchAll(PDO::FETCH_COLUMN));

$hasil = [];
for ($t = strtotime($awal); $t <= strtotime($akhir); $t = strtotime('+1 day', $t)) {
    $d = date('Y-m-d', $t);
    if ((int) ($deal[$d] ?? 0) >= MAX_ACARA_PER_HARI) $hasil[$d] = 'full';
    elseif (isset($konsultasi[$d]))                    $hasil[$d] = 'pending';
}

echo json_encode([
    'bulan'   => $bulan,
    'minDate' => date('Y-m-d', strtotime('+' . MIN_HARI_PEMESANAN . ' days')),
    'status'  => $hasil,
]);
