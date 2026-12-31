<?php
// =====================================================
// KONFIGURASI GLOBAL - Ruma Planner
// =====================================================

if (!defined('BASE_URL')) {
    // Deteksi otomatis BASE_URL
    $protocol = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    $host = $_SERVER['HTTP_HOST'] ?? 'localhost:8080';
    
    // Cari path folder project ini
    $docRoot = rtrim(str_replace('\\','/', $_SERVER['DOCUMENT_ROOT'] ?? ''), '/');
    $scriptPath = str_replace('\\','/', __DIR__);
    // __DIR__ = .../ruma_planner_final/includes  -> go up 1 = project root
    $projectRoot = dirname($scriptPath);
    
    if ($docRoot && strpos($projectRoot, $docRoot) === 0) {
        $baseDir = substr($projectRoot, strlen($docRoot));
    } else {
        // fallback: derive from SCRIPT_NAME
        $script = str_replace('\\','/', $_SERVER['SCRIPT_NAME'] ?? '/index.php');
        // Remove filename, keep dirs up to project root
        // If called from includes/ subfolder, go up accordingly
        $parts = explode('/', trim($script, '/'));
        // find index.php or similar at root level  
        // just use the top-level folder of the script
        if (count($parts) >= 2) {
            $baseDir = '/' . $parts[0];
        } else {
            $baseDir = '';
        }
    }
    
    define('BASE_URL', $protocol . '://' . $host . $baseDir . '/');
}

define('SITE_NAME',    'Ruma Planner');
define('SITE_TAGLINE', 'From Dream, to a Moment');
define('OWNER',        'Riski Nang Bayu');

define('UPLOAD_PAKET',    __DIR__ . '/../assets/uploads/paket/');
define('UPLOAD_VENDOR',   __DIR__ . '/../assets/uploads/vendor/');
define('UPLOAD_BAYAR',    __DIR__ . '/../assets/uploads/pembayaran/');
define('UPLOAD_URL_PAKET', BASE_URL . 'assets/uploads/paket/');
define('UPLOAD_URL_VENDOR', BASE_URL . 'assets/uploads/vendor/');
define('UPLOAD_URL_BAYAR', BASE_URL . 'assets/uploads/pembayaran/');

// Nomor WhatsApp admin Ruma Planner (format internasional tanpa +/spasi). Sesuaikan jika berubah.
define('WA_ADMIN', '6282276720649');

// Kebijakan DP & pembatalan (sesuaikan dengan kebijakan usaha Anda)
define('DP_PERCENT', 0.3);
// Setelah DP dikonfirmasi, apakah client boleh mengajukan pembatalan? (false = tidak boleh, DP hangus)
// Ubah ke true jika kebijakan usaha mengizinkan; tingkat refund diatur di CANCEL_REFUND_TIERS.
define('ALLOW_CANCEL_AFTER_DP', false);
// Pengembalian DP jika client membatalkan SETELAH DP dikonfirmasi (hanya berlaku jika opsi di atas true).
// Format: [minimal sisa hari menuju hari acara, % DP yang dikembalikan] — urut dari terbesar.
define('CANCEL_REFUND_TIERS', [[90, 50], [0, 0]]);
// Alur konsultasi & pembayaran
// Batas hari untuk membayar DP setelah admin menetapkan harga. Lewat batas & belum upload bukti => dibatalkan otomatis.
define('BATAS_DP_HARI', 3);
// Minimal jarak hari antara hari ini dan tanggal acara saat client mengajukan konsultasi.
define('MIN_HARI_PEMESANAN', 14);
// Maksimal acara yang sudah deal harga (Pending/Confirmed/Completed) dalam satu tanggal.
// Ubah sesuai kemampuan tim (misal 2 jika tim bisa menangani dua acara di hari yang sama).
define('MAX_ACARA_PER_HARI', 1);
// Pengingat pelunasan muncul di dashboard admin sejak H-N sebelum acara.
define('PELUNASAN_H_MINUS', 7);
// Pembatasan percobaan login
define('LOGIN_MAX_ATTEMPTS', 5);
define('LOGIN_LOCK_MINUTES', 15);

define('ALLOWED_IMG',   ['image/jpeg','image/png','image/jpg','image/webp']);
define('MAX_FILE_SIZE', 5 * 1024 * 1024);

define('PHONE',     '+62 822-7672-0649');
define('EMAIL_SITE','info@rumaplanner.com');
define('ADDRESS',   'Padangsidimpuan, Sumatera Utara');
define('INSTAGRAM', '@rumaplanner');
