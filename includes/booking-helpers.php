<?php
// =====================================================
// HELPER BOOKING - Ruma Planner
// Status booking, kebijakan pembatalan & refund DP,
// status vendor booking, dan pembatasan percobaan login.
// Dimuat otomatis dari includes/koneksi.php
// =====================================================

// Alur: Konsultasi (harga belum ada) -> Pending (harga disepakati, menunggu DP)
//       -> Confirmed (DP terverifikasi) -> Completed (lunas). Cancelled bisa dari tahap yang belum final.
const BOOKING_STATUSES = ['Konsultasi', 'Pending', 'Confirmed', 'Completed', 'Cancelled'];

// ── Status booking ─────────────────────────────────

/** Perpindahan status yang diizinkan. Completed & Cancelled sudah final. */
function bookingTransitions(): array {
    return [
        'Konsultasi' => ['Pending', 'Cancelled'],
        'Pending'   => ['Confirmed', 'Cancelled'],
        'Confirmed' => ['Completed', 'Cancelled'],
        'Completed' => [],
        'Cancelled' => [],
    ];
}

function canTransition(string $from, string $to): bool {
    if ($from === $to) return true; // hanya simpan catatan
    return in_array($to, bookingTransitions()[$from] ?? [], true);
}

/**
 * Syarat tambahan saat staf mengubah status lewat dropdown.
 * Return pesan error, atau null jika boleh.
 */
function statusChangeBlocker(array $b, string $new): ?string {
    if ($new === $b['status']) return null;
    if ($b['status'] === 'Konsultasi' && $new === 'Pending') {
        return 'Gunakan form "Tetapkan Harga" untuk memindahkan pesanan dari Konsultasi ke tahap pembayaran DP.';
    }
    if ($new === 'Confirmed' && empty($b['bukti_pembayaran'])) {
        return 'Client belum mengupload bukti DP. Status Confirmed hanya bisa dipilih setelah ada bukti DP.';
    }
    if ($new === 'Completed' && empty($b['bukti_pelunasan'])) {
        return 'Client belum mengupload bukti pelunasan. Status Completed hanya bisa dipilih setelah ada bukti pelunasan.';
    }
    if ($new === 'Completed' && !empty($b['cancel_requested'])) {
        return 'Ada pengajuan pembatalan dari client. Setujui atau tolak dulu sebelum menyelesaikan pesanan.';
    }
    return null;
}

// ── Tampilan pesanan ───────────────────────────────

/** "Andi & Sari" untuk pernikahan/lamaran, atau nama acara saja untuk acara lain. */
function namaAcara(array $b): string {
    $a = trim((string) ($b['nama_mempelai_pria'] ?? ''));
    $w = trim((string) ($b['nama_mempelai_wanita'] ?? ''));
    return $w !== '' ? $a . ' & ' . $w : $a;
}

/** Daftar layanan yang diminta client (disimpan sebagai JSON). */
function layananDipilih(array $b): array {
    $v = json_decode((string) ($b['layanan'] ?? ''), true);
    return is_array($v) ? array_values(array_filter($v, 'is_string')) : [];
}

/** Label persen DP / pelunasan dari config, misal "30%" dan "70%". */
function dpLabel(): string    { return round(DP_PERCENT * 100) . '%'; }
function lunasLabel(): string { return round((1 - DP_PERCENT) * 100) . '%'; }

/** Nominal pelunasan sebuah booking. */
function nominalPelunasan(array $b): float {
    return (float) (($b['pelunasan_amount'] ?? 0) ?: max(0, (float) $b['total_harga'] - (float) $b['dp_amount']));
}

// ── Konsultasi, harga, kapasitas tanggal ───────────

/** Jumlah acara yang sudah deal harga (Pending/Confirmed/Completed) di satu tanggal. */
function acaraDiTanggal(PDO $pdo, string $tanggal, int $excludeId = 0): int {
    $st = $pdo->prepare("SELECT COUNT(*) FROM booking WHERE tanggal_acara=? AND status IN ('Pending','Confirmed','Completed') AND id<>?");
    $st->execute([$tanggal, $excludeId]);
    return (int) $st->fetchColumn();
}

/**
 * Admin menetapkan harga hasil konsultasi. Konsultasi -> Pending, atau ubah harga selama
 * masih Pending dan client belum upload bukti DP. Batas bayar DP dihitung ulang.
 */
function tetapkanHarga(PDO $pdo, array $b, float $total, string $catatan): ?string {
    $bolehUbah = $b['status'] === 'Konsultasi' || ($b['status'] === 'Pending' && empty($b['bukti_pembayaran']));
    if (!$bolehUbah) return 'Harga hanya bisa ditetapkan saat Konsultasi, atau diubah selama client belum upload bukti DP.';
    if ($total < 100000) return 'Masukkan total harga yang disepakati (minimal Rp 100.000).';
    if ($b['status'] === 'Konsultasi' && acaraDiTanggal($pdo, $b['tanggal_acara'], (int) $b['id']) >= MAX_ACARA_PER_HARI) {
        return 'Tanggal ' . date('d/m/Y', strtotime($b['tanggal_acara'])) . ' sudah penuh (maksimal ' . MAX_ACARA_PER_HARI
             . ' acara per hari). Diskusikan tanggal lain dengan client atau ubah MAX_ACARA_PER_HARI di config.php.';
    }
    $dp    = round($total * DP_PERCENT);
    $batas = date('Y-m-d', strtotime('+' . BATAS_DP_HARI . ' days'));
    $note  = $catatan !== '' ? $catatan
           : 'Harga telah disepakati. Silakan bayar DP ' . formatRupiah($dp) . ' paling lambat ' . date('d/m/Y', strtotime($batas)) . '.';
    $u = $pdo->prepare("UPDATE booking SET status='Pending', total_harga=?, dp_amount=?, pelunasan_amount=?, harga_set_at=CURRENT_TIMESTAMP,
                        batas_dp=?, catatan_admin=?, updated_at=CURRENT_TIMESTAMP
                        WHERE id=? AND (status='Konsultasi' OR (status='Pending' AND (bukti_pembayaran IS NULL OR bukti_pembayaran='')))");
    $u->execute([$total, $dp, $total - $dp, $batas, $note, $b['id']]);
    return $u->rowCount() ? null : 'Harga gagal disimpan, status pesanan sudah berubah.';
}

/**
 * Batalkan otomatis:
 * - Pending yang belum upload bukti DP setelah batas_dp lewat.
 * - Konsultasi/Pending tanpa bukti DP yang tanggal acaranya sudah lewat.
 */
function expireBookings(PDO $pdo): void {
    $today = date('Y-m-d');
    $tanpaBukti = "(bukti_pembayaran IS NULL OR bukti_pembayaran='')";
    $set = "status='Cancelled', cancelled_at=CURRENT_TIMESTAMP, cancelled_by='sistem', refund_amount=0, refund_done=1,
            cancel_requested=0, updated_at=CURRENT_TIMESTAMP";
    $pdo->prepare("UPDATE booking SET $set, cancel_reason='Batas waktu pembayaran DP terlewat',
                   catatan_admin='Dibatalkan otomatis karena DP belum dibayar sampai batas waktu. Hubungi admin jika masih ingin melanjutkan.'
                   WHERE status='Pending' AND $tanpaBukti AND batas_dp IS NOT NULL AND batas_dp < ?")->execute([$today]);
    $pdo->prepare("UPDATE booking SET $set, cancel_reason='Tanggal acara sudah lewat',
                   catatan_admin='Dibatalkan otomatis karena tanggal acara sudah lewat sebelum pembayaran DP.'
                   WHERE status IN ('Konsultasi','Pending') AND $tanpaBukti AND tanggal_acara < ?")->execute([$today]);
}

/** Tolak bukti bayar yang tidak valid: bukti dihapus, client diminta upload ulang. */
function tolakBuktiBayar(PDO $pdo, int $id, string $jenis, string $alasan): ?string {
    $alasan = $alasan !== '' ? $alasan : 'bukti tidak sesuai';
    $st = $pdo->prepare("SELECT * FROM booking WHERE id=?");
    $st->execute([$id]);
    $b = $st->fetch();
    if (!$b) return 'Booking tidak ditemukan.';

    if ($jenis === 'dp') {
        if ($b['status'] !== 'Pending' || empty($b['bukti_pembayaran'])) return 'Tidak ada bukti DP yang menunggu verifikasi.';
        $file  = $b['bukti_pembayaran'];
        $batas = max((string) $b['batas_dp'], date('Y-m-d', strtotime('+2 days')));
        $u = $pdo->prepare("UPDATE booking SET bukti_pembayaran=NULL, batas_dp=?, catatan_admin=?, updated_at=CURRENT_TIMESTAMP
                            WHERE id=? AND status='Pending'");
        $u->execute([$batas, 'Bukti DP ditolak: ' . $alasan . '. Silakan upload ulang bukti yang benar paling lambat '
                     . date('d/m/Y', strtotime($batas)) . '.', $id]);
    } elseif ($jenis === 'pelunasan') {
        if ($b['status'] !== 'Confirmed' || empty($b['bukti_pelunasan'])) return 'Tidak ada bukti pelunasan yang menunggu verifikasi.';
        $file = $b['bukti_pelunasan'];
        $u = $pdo->prepare("UPDATE booking SET bukti_pelunasan=NULL, status_pelunasan='Belum', catatan_admin=?, updated_at=CURRENT_TIMESTAMP
                            WHERE id=? AND status='Confirmed'");
        $u->execute(['Bukti pelunasan ditolak: ' . $alasan . '. Silakan upload ulang bukti yang benar.', $id]);
    } else {
        return 'Jenis pembayaran tidak valid.';
    }
    if (!$u->rowCount()) return 'Bukti gagal ditolak, status pesanan sudah berubah.';
    $path = UPLOAD_BAYAR . basename($file);
    if (is_file($path)) @unlink($path);
    return null;
}

// ── Kebijakan pembatalan ───────────────────────────

/** Sisa hari dari sekarang sampai hari acara (negatif = sudah lewat). */
function daysUntilEvent(string $tanggal, ?int $now = null): int {
    $now   = $now ?? time();
    $evt   = strtotime($tanggal . ' 00:00:00');
    $today = strtotime(date('Y-m-d', $now) . ' 00:00:00');
    if ($evt === false) return -1;
    return (int) floor(($evt - $today) / 86400);
}

/** Persen DP yang dikembalikan menurut sisa hari (lihat CANCEL_REFUND_TIERS di config.php). */
function refundPercentFor(int $days): int {
    foreach (CANCEL_REFUND_TIERS as $tier) {
        if ($days >= $tier[0]) return (int) $tier[1];
    }
    return 0;
}

/** Teks kebijakan untuk ditampilkan ke client. */
function cancelPolicyLines(): array {
    if (!ALLOW_CANCEL_AFTER_DP) {
        return [
            'Pesanan yang DP-nya belum dikonfirmasi dapat dibatalkan sendiri tanpa potongan.',
            'Setelah DP dikonfirmasi, pesanan tidak dapat dibatalkan dan DP tidak dikembalikan.',
        ];
    }
    $lines   = [];
    $prevMin = null;
    foreach (CANCEL_REFUND_TIERS as $tier) {
        $min = (int) $tier[0];
        $pct = (int) $tier[1];
        $hasil = $pct > 0 ? "DP dikembalikan {$pct}%" : 'DP tidak dikembalikan (hangus)';
        if ($prevMin === null) {
            $lines[] = "Dibatalkan {$min} hari atau lebih sebelum acara: {$hasil}.";
        } elseif ($min === 0) {
            $lines[] = "Dibatalkan kurang dari {$prevMin} hari sebelum acara: {$hasil}.";
        } else {
            $lines[] = "Dibatalkan {$min} sampai " . ($prevMin - 1) . " hari sebelum acara: {$hasil}.";
        }
        $prevMin = $min;
    }
    $lines[] = 'Pesanan yang DP-nya belum dikonfirmasi dapat dibatalkan sendiri tanpa potongan.';
    return $lines;
}

/**
 * Hitung refund jika booking dibatalkan sekarang.
 * - Hanya DP yang sudah DIKONFIRMASI (status Confirmed) mengikuti tingkat kebijakan.
 * - Bukti pelunasan yang sudah diupload tapi belum diverifikasi dikembalikan penuh.
 * - Pending + bukti DP sudah diupload => manual_check (admin cek mutasi rekening).
 */
function calcRefund(array $b, ?int $now = null): array {
    $days   = daysUntilEvent($b['tanggal_acara'], $now);
    $dp     = (float) ($b['dp_amount'] ?? 0);
    $status = $b['status'] ?? '';

    $pct = 0;
    $refundDp = 0.0;
    if ($status === 'Confirmed' && ALLOW_CANCEL_AFTER_DP) {
        $pct      = refundPercentFor($days);
        $refundDp = (float) round($dp * $pct / 100);
    }

    $refundLunas = 0.0;
    if (!empty($b['bukti_pelunasan']) && ($b['status_pelunasan'] ?? '') !== 'Verified') {
        $nominal     = (float) (($b['pelunasan_amount'] ?? 0) ?: round(((float) $b['total_harga']) * (1 - DP_PERCENT)));
        $refundLunas = $nominal;
    }

    return [
        'days'             => $days,
        'percent'          => $pct,
        'dp'               => $dp,
        'refund_dp'        => $refundDp,
        'refund_pelunasan' => $refundLunas,
        'amount'           => $refundDp + $refundLunas,
        'manual_check'     => ($status === 'Pending' && !empty($b['bukti_pembayaran'])),
    ];
}

/** Batalkan booking (hanya dari Pending/Confirmed). Return true jika berhasil. */
function cancelBooking(PDO $pdo, int $id, string $by, string $reason, float $refund, string $note = ''): bool {
    $refund = max(0, $refund);
    $st = $pdo->prepare("UPDATE booking SET
            status='Cancelled',
            cancel_requested=0,
            cancel_reason = CASE WHEN ? <> '' THEN ? ELSE cancel_reason END,
            cancelled_at=CURRENT_TIMESTAMP,
            cancelled_by=?,
            refund_amount=?,
            refund_done=?,
            catatan_admin=?,
            updated_at=CURRENT_TIMESTAMP
        WHERE id=? AND status IN ('Konsultasi','Pending','Confirmed')");
    $st->execute([$reason, $reason, $by, $refund, ($refund > 0 ? 0 : 1), $note, $id]);
    return $st->rowCount() > 0;
}

// ── Pembatasan percobaan login ─────────────────────

function clientIp(): string {
    return substr((string) ($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0'), 0, 64);
}

/** True jika username ini (>= LOGIN_MAX_ATTEMPTS) atau IP ini (>= 4x batas) terlalu sering gagal. */
function loginIsLocked(PDO $pdo, string $ident, string $ip): bool {
    $since = time() - LOGIN_LOCK_MINUTES * 60;
    $q = $pdo->prepare("SELECT COUNT(*) FROM login_attempts WHERE created_at >= ? AND ident = ?");
    $q->execute([$since, $ident]);
    if ((int) $q->fetchColumn() >= LOGIN_MAX_ATTEMPTS) return true;
    $q = $pdo->prepare("SELECT COUNT(*) FROM login_attempts WHERE created_at >= ? AND ip = ?");
    $q->execute([$since, $ip]);
    return (int) $q->fetchColumn() >= LOGIN_MAX_ATTEMPTS * 4;
}

function loginRecordFail(PDO $pdo, string $ident, string $ip): void {
    $pdo->prepare("INSERT INTO login_attempts (ident, ip, created_at) VALUES (?,?,?)")->execute([$ident, $ip, time()]);
    $pdo->prepare("DELETE FROM login_attempts WHERE created_at < ?")->execute([time() - 86400]);
}

function loginClearFails(PDO $pdo, string $ident): void {
    $pdo->prepare("DELETE FROM login_attempts WHERE ident = ?")->execute([$ident]);
}

// ── Utilitas kecil ─────────────────────────────────

/** Ambil angka rupiah dari input bebas ("1.500.000", "Rp 1500000") -> float. */
function parseRupiah($val): float {
    return (float) preg_replace('/[^0-9]/', '', (string) $val);
}

function textLen(string $s): int {
    return function_exists('mb_strlen') ? mb_strlen($s) : strlen($s);
}

function textCut(string $s, int $max): string {
    return function_exists('mb_substr') ? mb_substr($s, 0, $max) : substr($s, 0, $max);
}

/** True jika akun masih memakai password bawaan (admin123, dst). */
function usingDefaultPassword(PDO $pdo, int $userId): bool {
    $st = $pdo->prepare("SELECT password FROM users WHERE id=?");
    $st->execute([$userId]);
    $hash = $st->fetchColumn();
    if (!$hash) return false;
    foreach (['admin123', 'pemilik123', 'client123'] as $pw) {
        if (password_verify($pw, $hash)) return true;
    }
    return false;
}

// ── Reset password oleh admin ──────────────────────

/** Password sementara yang mudah dibaca/didiktekan (tanpa huruf/angka yang mirip: 0/O, 1/l/I). */
function generateTempPassword(): string {
    $chars = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';
    $part  = function () use ($chars) {
        $s = '';
        for ($i = 0; $i < 4; $i++) $s .= $chars[random_int(0, strlen($chars) - 1)];
        return $s;
    };
    return 'Ruma-' . $part() . '-' . $part();
}

/** Ubah nomor HP Indonesia (08xx / +62xx / 62xx) ke format wa.me (62xx). Kosong jika tidak valid. */
function waNumber(?string $hp): string {
    $d = preg_replace('/\D+/', '', (string) $hp);
    if ($d === '') return '';
    if (str_starts_with($d, '0')) $d = '62' . substr($d, 1);
    elseif (str_starts_with($d, '8')) $d = '62' . $d;
    return (strlen($d) >= 10 && strlen($d) <= 15) ? $d : '';
}

/**
 * Reset password user (hanya role yang diizinkan) ke password sementara.
 * User wajib mengganti password saat login berikutnya. Kunci login karena salah password ikut dibuka.
 * Return ['user' => row, 'password' => teks password sementara] atau null jika user tidak valid.
 */
function adminResetPassword(PDO $pdo, int $userId, array $allowedRoles): ?array {
    $st = $pdo->prepare("SELECT id, nama, username, email, no_hp, role FROM users WHERE id=?");
    $st->execute([$userId]);
    $u = $st->fetch();
    if (!$u || !in_array($u['role'], $allowedRoles, true)) return null;

    $pw = generateTempPassword();
    $pdo->prepare("UPDATE users SET password=?, must_change_pw=1 WHERE id=?")
        ->execute([password_hash($pw, PASSWORD_DEFAULT), $u['id']]);
    loginClearFails($pdo, strtolower($u['username']));
    loginClearFails($pdo, strtolower($u['email']));
    return ['user' => $u, 'password' => $pw];
}

/** Simpan info password sementara untuk ditampilkan SEKALI ke admin (tidak masuk database). */
function setTempPasswordNotice(array $reset): void {
    $u   = $reset['user'];
    $wa  = waNumber($u['no_hp'] ?? '');
    $msg = "Halo {$u['nama']}, password akun " . SITE_NAME . " Anda sudah direset.\n\n"
         . "Username: {$u['username']}\nPassword sementara: {$reset['password']}\n\n"
         . "Silakan login di " . BASE_URL . "login.php lalu buat password baru. "
         . "Jangan berikan password ini kepada siapa pun.";
    $_SESSION['temp_pw_notice'] = [
        'nama'     => $u['nama'],
        'username' => $u['username'],
        'password' => $reset['password'],
        'wa_url'   => $wa ? 'https://wa.me/' . $wa . '?text=' . rawurlencode($msg) : '',
    ];
}

/** Tampilkan kotak password sementara (sekali saja, lalu dihapus dari sesi). */
function showTempPasswordNotice(): void {
    if (empty($_SESSION['temp_pw_notice'])) return;
    $n = $_SESSION['temp_pw_notice'];
    unset($_SESSION['temp_pw_notice']);
    $h = fn($s) => htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');
    echo '<div class="alert alert-success" role="alert">
        <div class="fw-semibold mb-2"><i class="bi bi-key me-2"></i>Password ' . $h($n['nama']) . ' (@' . $h($n['username']) . ') berhasil direset.</div>
        <div class="mb-2">Password sementara:
            <code id="tempPw" style="font-size:1.05rem;background:#fff;padding:4px 10px;border-radius:6px;">' . $h($n['password']) . '</code>
            <button type="button" class="btn btn-sm btn-outline-secondary ms-1"
                onclick="navigator.clipboard.writeText(document.getElementById(\'tempPw\').textContent);this.textContent=\'Tersalin\'">Salin</button>
        </div>
        <div class="small mb-2">Password ini hanya ditampilkan <strong>sekali</strong>. User akan diminta membuat password baru saat login.</div>'
        . ($n['wa_url']
            ? '<a href="' . $h($n['wa_url']) . '" target="_blank" rel="noopener" class="btn btn-sm btn-success"><i class="bi bi-whatsapp me-1"></i>Kirim lewat WhatsApp</a>'
            : '<div class="small text-muted">Nomor HP tidak tersedia. Sampaikan password secara langsung.</div>')
        . '</div>';
}
