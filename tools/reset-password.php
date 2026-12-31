<?php
// =====================================================
// RESET PASSWORD DARURAT — hanya dari terminal / CMD
// Dipakai bila ADMIN sendiri lupa password (tidak ada admin lain yang bisa mereset).
//
//   php tools/reset-password.php admin
//
// Password sementara dicetak di layar; saat login, user wajib membuat password baru.
// =====================================================
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit('Not found');
}

$username = trim($argv[1] ?? '');
if ($username === '') {
    fwrite(STDERR, "Pemakaian: php tools/reset-password.php <username>\n");
    exit(1);
}

$_SERVER['HTTP_HOST'] = $_SERVER['HTTP_HOST'] ?? 'localhost:8080';
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/koneksi.php';

$st = $pdo->prepare("SELECT id FROM users WHERE username=? OR email=? LIMIT 1");
$st->execute([$username, $username]);
$id = (int) $st->fetchColumn();
if (!$id) {
    fwrite(STDERR, "User '$username' tidak ditemukan.\n");
    exit(1);
}

$reset = adminResetPassword($pdo, $id, ['admin', 'pemilik', 'client']);
echo "Password '{$reset['user']['username']}' ({$reset['user']['role']}) berhasil direset.\n";
echo "Password sementara: {$reset['password']}\n";
echo "Login, lalu buat password baru.\n";
