<?php
// =====================================================
// KONEKSI DATABASE - Ruma Planner (PDO + SQLite)
// Tidak perlu XAMPP / MySQL — berjalan langsung!
// =====================================================

// Lokasi DB bisa dipindah ke LUAR folder web dengan environment variable RUMA_DB_PATH
define('DB_PATH', getenv('RUMA_DB_PATH') ?: (__DIR__ . '/../database/ruma_planner.db'));

if (!is_dir(dirname(DB_PATH))) {
    mkdir(dirname(DB_PATH), 0775, true);
}

require_once __DIR__ . '/booking-helpers.php';

try {
    $pdo = new PDO('sqlite:' . DB_PATH);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    $pdo->exec('PRAGMA journal_mode=WAL');
    $pdo->exec('PRAGMA foreign_keys=ON');
} catch (PDOException $e) {
    die('<div style="font-family:sans-serif;padding:20px;background:#fff0f0;border-left:4px solid #691B1B;margin:20px;">
        <h3>Koneksi Database Gagal</h3><p>' . htmlspecialchars($e->getMessage()) . '</p></div>');
}

initDatabase($pdo);

function initDatabase($pdo) {
    $pdo->exec("CREATE TABLE IF NOT EXISTS users (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        nama TEXT NOT NULL,
        username TEXT NOT NULL UNIQUE,
        email TEXT NOT NULL UNIQUE,
        password TEXT NOT NULL,
        no_hp TEXT,
        role TEXT NOT NULL DEFAULT 'client',
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP
    )");

    // Migrasi role lama: akun Operator digabung menjadi Admin agar akun lama tetap dapat login.
    $pdo->exec("UPDATE users SET role='admin' WHERE role='operator'");

    $pdo->exec("CREATE TABLE IF NOT EXISTS paket (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        nama_paket TEXT NOT NULL,
        kategori TEXT NOT NULL,
        harga REAL NOT NULL,
        deskripsi TEXT,
        fasilitas TEXT,
        foto TEXT,
        max_tamu INTEGER DEFAULT 100,
        is_active INTEGER DEFAULT 1,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP
    )");

    $pdo->exec("CREATE TABLE IF NOT EXISTS booking (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        kode_booking TEXT NOT NULL UNIQUE,
        id_user INTEGER NOT NULL,
        id_paket INTEGER NOT NULL,
        nama_mempelai_pria TEXT NOT NULL,
        nama_mempelai_wanita TEXT NOT NULL,
        tanggal_acara DATE NOT NULL,
        lokasi TEXT NOT NULL,
        jumlah_tamu INTEGER NOT NULL,
        catatan TEXT,
        total_harga REAL NOT NULL,
        dp_amount REAL DEFAULT 0,
        bukti_pembayaran TEXT,
        status TEXT DEFAULT 'Pending',
        catatan_admin TEXT,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        updated_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (id_user) REFERENCES users(id) ON DELETE CASCADE,
        FOREIGN KEY (id_paket) REFERENCES paket(id) ON DELETE CASCADE
    )");

    // Add pelunasan columns if not exist (upgrade safe)
    try { $pdo->exec("ALTER TABLE booking ADD COLUMN bukti_pelunasan TEXT"); } catch(Exception $e) {}
    try { $pdo->exec("ALTER TABLE booking ADD COLUMN pelunasan_amount REAL DEFAULT 0"); } catch(Exception $e) {}
    try { $pdo->exec("ALTER TABLE booking ADD COLUMN status_pelunasan TEXT DEFAULT 'Belum'"); } catch(Exception $e) {}

    // Kolom pembatalan & refund (upgrade-safe)
    $bookingCols = array_column($pdo->query("PRAGMA table_info(booking)")->fetchAll(), 'name');
    $cancelCols = [
        'cancel_requested'    => 'INTEGER DEFAULT 0',   // client mengajukan batal (DP sudah dikonfirmasi)
        'cancel_reason'       => 'TEXT',
        'cancel_requested_at' => 'DATETIME',
        'cancelled_at'        => 'DATETIME',
        'cancelled_by'        => 'TEXT',                // client | admin
        'refund_amount'       => 'REAL DEFAULT 0',
        'refund_done'         => 'INTEGER DEFAULT 0',   // 1 = refund sudah ditransfer / tidak ada refund
    ];
    foreach ($cancelCols as $col => $def) {
        if (!in_array($col, $bookingCols, true)) $pdo->exec("ALTER TABLE booking ADD COLUMN $col $def");
    }

    $pdo->exec("CREATE TABLE IF NOT EXISTS kontak (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        nama TEXT NOT NULL,
        email TEXT,
        no_hp TEXT NOT NULL,
        pesan TEXT NOT NULL,
        is_read INTEGER DEFAULT 0,
        tanggal DATETIME DEFAULT CURRENT_TIMESTAMP
    )");

    // ── VENDOR SYSTEM ──────────────────────────────────────────
    $pdo->exec("CREATE TABLE IF NOT EXISTS vendor_kategori (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        nama TEXT NOT NULL,
        slug TEXT NOT NULL UNIQUE,
        icon TEXT DEFAULT 'bi-person-badge',
        urutan INTEGER DEFAULT 0
    )");

    $pdo->exec("CREATE TABLE IF NOT EXISTS vendor (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        id_kategori INTEGER NOT NULL,
        nama TEXT NOT NULL,
        slug TEXT NOT NULL UNIQUE,
        deskripsi TEXT,
        harga_mulai REAL DEFAULT 0,
        harga_satuan TEXT DEFAULT 'per acara',
        foto_utama TEXT,
        gallery TEXT,
        rating REAL DEFAULT 5.0,
        total_review INTEGER DEFAULT 0,
        total_booking INTEGER DEFAULT 0,
        no_wa TEXT,
        instagram TEXT,
        lokasi TEXT,
        badge TEXT DEFAULT '',
        is_active INTEGER DEFAULT 1,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (id_kategori) REFERENCES vendor_kategori(id)
    )");

    $pdo->exec("CREATE TABLE IF NOT EXISTS vendor_booking (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        id_booking INTEGER,
        id_vendor INTEGER NOT NULL,
        id_user INTEGER NOT NULL,
        tanggal DATE NOT NULL,
        status TEXT DEFAULT 'pending',
        catatan TEXT,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (id_vendor) REFERENCES vendor(id),
        FOREIGN KEY (id_user) REFERENCES users(id)
    )");

    $pdo->exec("CREATE TABLE IF NOT EXISTS vendor_review (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        id_vendor INTEGER NOT NULL,
        id_user INTEGER NOT NULL,
        rating INTEGER DEFAULT 5,
        komentar TEXT,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (id_vendor) REFERENCES vendor(id),
        FOREIGN KEY (id_user) REFERENCES users(id)
    )");

    $pdo->exec("CREATE TABLE IF NOT EXISTS vendor_wishlist (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        id_vendor INTEGER NOT NULL,
        id_user INTEGER NOT NULL,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        UNIQUE(id_vendor, id_user),
        FOREIGN KEY (id_vendor) REFERENCES vendor(id),
        FOREIGN KEY (id_user) REFERENCES users(id)
    )");

    $pdo->exec("CREATE TABLE IF NOT EXISTS login_attempts (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        ident TEXT NOT NULL,
        ip TEXT NOT NULL,
        created_at INTEGER NOT NULL
    )");
    $pdo->exec("CREATE TABLE IF NOT EXISTS app_meta (k TEXT PRIMARY KEY, v TEXT)");

    // ── Reset password oleh admin: user wajib ganti password saat login berikutnya ──
    $userCols = array_column($pdo->query("PRAGMA table_info(users)")->fetchAll(), 'name');
    if (!in_array('must_change_pw', $userCols, true)) {
        $pdo->exec("ALTER TABLE users ADD COLUMN must_change_pw INTEGER DEFAULT 0");
    }

    // ── Vendor yang ditugaskan WO ke tiap acara (mitra atau vendor luar dari client) ──
    $pdo->exec("CREATE TABLE IF NOT EXISTS booking_vendor (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        id_booking INTEGER NOT NULL,
        id_kategori INTEGER NOT NULL,
        id_vendor INTEGER,                      -- NULL = vendor luar (bukan mitra)
        nama_vendor TEXT NOT NULL,              -- salinan nama, tetap ada walau mitra dihapus
        kontak TEXT,
        status TEXT NOT NULL DEFAULT 'Dihubungi', -- Dihubungi | Deal | Batal
        catatan TEXT,
        created_by TEXT,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        updated_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (id_booking) REFERENCES booking(id) ON DELETE CASCADE,
        FOREIGN KEY (id_vendor) REFERENCES vendor(id) ON DELETE SET NULL
    )");

    foreach ([
        "CREATE INDEX IF NOT EXISTS idx_login_ident ON login_attempts(ident, created_at)",
        "CREATE INDEX IF NOT EXISTS idx_login_ip ON login_attempts(ip, created_at)",
        "CREATE INDEX IF NOT EXISTS idx_booking_paket_tgl ON booking(id_paket, tanggal_acara)",
        "CREATE INDEX IF NOT EXISTS idx_booking_tgl_status ON booking(tanggal_acara, status)",
        "CREATE INDEX IF NOT EXISTS idx_vb_vendor_tgl ON vendor_booking(id_vendor, tanggal, status)",
        "CREATE INDEX IF NOT EXISTS idx_bv_booking ON booking_vendor(id_booking)",
        "CREATE INDEX IF NOT EXISTS idx_bv_vendor ON booking_vendor(id_vendor, status)",
        "CREATE UNIQUE INDEX IF NOT EXISTS uq_review_user_vendor ON vendor_review(id_vendor, id_user)",
    ] as $sql) {
        try { $pdo->exec($sql); } catch (Exception $e) { /* data lama bentrok: abaikan, kode tetap mengecek */ }
    }

    seedDefaultData($pdo);
    seedVendorData($pdo);
    migrateLegacyData($pdo);
    migrateKonsultasi($pdo);
    expireBookings($pdo);
}

// ── Alur konsultasi: jenis acara + layanan (sesuai Wedding Package di IG @rumaplanner) ──
function migrateKonsultasi($pdo) {
    $cols = array_column($pdo->query("PRAGMA table_info(booking)")->fetchAll(), 'name');
    foreach (['layanan' => 'TEXT', 'budget' => 'REAL', 'harga_set_at' => 'DATETIME', 'batas_dp' => 'DATE'] as $c => $t) {
        if (!in_array($c, $cols, true)) $pdo->exec("ALTER TABLE booking ADD COLUMN $c $t");
    }
    $pcols = array_column($pdo->query("PRAGMA table_info(paket)")->fetchAll(), 'name');
    if (!in_array('pakai_pasangan', $pcols, true)) {
        $pdo->exec("ALTER TABLE paket ADD COLUMN pakai_pasangan INTEGER DEFAULT 1");
    }

    $pdo->exec("CREATE TABLE IF NOT EXISTS layanan (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        nama TEXT NOT NULL,
        icon TEXT,
        rincian TEXT,           -- satu item per baris
        urutan INTEGER DEFAULT 0,
        is_active INTEGER DEFAULT 1
    )");
    if ((int) $pdo->query("SELECT COUNT(*) FROM layanan")->fetchColumn() === 0) {
        $data = [
            ['Decoration', 'bi-flower1', "Pelaminan\nFull decoration\nMeja VIP\nKursi\nMeja prasmanan\nMeja jajanan\nWelcome standing photo booth\nMeja penerima tamu\nBlower"],
            ['Venue', 'bi-building', "Sewa gedung H-1 & full the day"],
            ['Documentation', 'bi-camera', "Photographer\nCo photographer\nAlbum jumbo photos\nPhotos 16 inch\nPhotos edited\nAll photos on Google Drive\nVideographer\nDocumentation video result on USB flash drive\nCinematic video"],
            ['Wardrobe & MUA', 'bi-stars', "Baju adat\nBaju resepsi\nMakeup full day service\nHijab do\nSoftlens"],
            ['Wedding Organizer', 'bi-people', "Profesional team leader\nCrew\nAsisten bride\nWedding concept & rundown\nMC\nKoordinasi vendor\nMeeting keluarga"],
            ['Photobooth', 'bi-camera-reels', "Spin 360\nSelfie box machine"],
            ['Henna Art', 'bi-brush', "Full henna\nGlitter/diamond\nKuku palsu"],
            ['Entertainment', 'bi-music-note-beamed', "Wedding band\nKibot\nWedding dance"],
            ['Catering', 'bi-cup-hot', "All menu (bisa request)\nSet alat hidang"],
        ];
        $st = $pdo->prepare("INSERT INTO layanan (nama, icon, rincian, urutan) VALUES (?,?,?,?)");
        foreach ($data as $i => $d) $st->execute([$d[0], $d[1], $d[2], $i + 1]);
    }

    $q = $pdo->prepare("SELECT v FROM app_meta WHERE k=?");
    $q->execute(['jenis_acara_v1']);
    if (!$q->fetchColumn()) {
        // Paket bertingkat lama dinonaktifkan (riwayat booking lama tetap utuh), diganti jenis acara.
        $pdo->exec("UPDATE paket SET is_active=0");
        $jenis = [
            ['Wedding', 'Pernikahan', 'Pernikahan lengkap dari konsep, persiapan, sampai hari H.', 'paket_3.jpg', 1],
            ['Engagement', 'Lamaran', 'Acara lamaran dan pertunangan bersama keluarga.', 'paket_2.jpg', 1],
            ['Birthday', 'Ulang Tahun', 'Perayaan ulang tahun, anak maupun dewasa.', 'paket_1.jpg', 0],
            ['Acara Lainnya', 'Lainnya', 'Syukuran, perayaan kantor, dan acara spesial lainnya.', 'paket_4.jpg', 0],
        ];
        $st = $pdo->prepare("INSERT INTO paket (nama_paket, kategori, harga, deskripsi, fasilitas, foto, max_tamu, is_active, pakai_pasangan)
                             VALUES (?,?,0,?,'',?,10000,1,?)");
        foreach ($jenis as $j) $st->execute($j);
        // Pesanan Pending lama belum punya batas DP: beri waktu mulai hari ini.
        $pdo->prepare("UPDATE booking SET batas_dp=? WHERE status='Pending' AND batas_dp IS NULL")
            ->execute([date('Y-m-d', strtotime('+' . BATAS_DP_HARI . ' days'))]);
        $pdo->prepare("INSERT OR REPLACE INTO app_meta (k, v) VALUES (?, '1')")->execute(['jenis_acara_v1']);
    }
}

// ── Mode demo & password acak ──────────────────────
// Mode demo (akun & data contoh dengan password bawaan) HANYA aktif bila:
//  - environment variable RUMA_DEMO=1, atau
//  - pertama kali dijalankan dari komputer yang sama (localhost / CLI).
function isDemoMode() {
    $env = getenv('RUMA_DEMO');
    if ($env !== false && $env !== '') return $env === '1';
    if (PHP_SAPI === 'cli') return true;
    return in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1'], true);
}
function randomPassword() {
    return bin2hex(random_bytes(6)); // 12 karakter
}

// ── Migrasi data lama (jalan sekali) ───────────────
function migrateLegacyData($pdo) {
    $done = function ($k) use ($pdo) {
        $q = $pdo->prepare("SELECT v FROM app_meta WHERE k=?");
        $q->execute([$k]);
        return (bool) $q->fetchColumn();
    };
    $mark = function ($k) use ($pdo) {
        $pdo->prepare("INSERT OR REPLACE INTO app_meta (k, v) VALUES (?, '1')")->execute([$k]);
    };

    // Samakan nama status ke Pending / Confirmed / Completed / Cancelled
    if (!$done('status_v2')) {
        $pdo->exec("UPDATE booking SET status='Confirmed' WHERE status='Diproses'");
        $pdo->exec("UPDATE booking SET status='Completed', status_pelunasan='Verified' WHERE status='Lunas'");
        $pdo->exec("UPDATE booking SET status='Completed' WHERE status='Selesai'");
        $pdo->exec("UPDATE booking SET status='Cancelled', cancelled_by=COALESCE(cancelled_by,'admin'),
                    cancelled_at=COALESCE(cancelled_at, updated_at), refund_done=1 WHERE status='Dibatalkan'");
        $mark('status_v2');
    }

    // Data lama tersimpan dalam bentuk HTML-encoded (&amp; dst). Kembalikan ke teks asli,
    // karena escape sekarang dilakukan saat menampilkan.
    if (!$done('entities_v2')) {
        $targets = [
            'booking'        => ['nama_mempelai_pria', 'nama_mempelai_wanita', 'lokasi', 'catatan', 'catatan_admin'],
            'paket'          => ['nama_paket', 'kategori', 'deskripsi', 'fasilitas'],
            'vendor_booking' => ['catatan'],
            'vendor_review'  => ['komentar'],
            'kontak'         => ['nama', 'pesan'],
        ];
        foreach ($targets as $table => $cols) {
            foreach ($cols as $col) {
                $rows = $pdo->query("SELECT id, $col AS v FROM $table WHERE $col LIKE '%&%;%'")->fetchAll();
                $upd  = $pdo->prepare("UPDATE $table SET $col=? WHERE id=?");
                foreach ($rows as $r) {
                    $decoded = html_entity_decode((string) $r['v'], ENT_QUOTES | ENT_HTML5, 'UTF-8');
                    if ($decoded !== $r['v']) $upd->execute([$decoded, $r['id']]);
                }
            }
        }
        $mark('entities_v2');
    }
}

function seedDefaultData($pdo) {
    $cek = $pdo->query("SELECT COUNT(*) FROM users")->fetchColumn();
    if ($cek == 0) {
        $demo = isDemoMode();
        $pw = $demo
            ? ['admin' => 'admin123', 'pemilik' => 'pemilik123', 'client' => 'client123']
            : ['admin' => randomPassword(), 'pemilik' => randomPassword()];

        $stmt = $pdo->prepare("INSERT INTO users (nama, username, email, password, role) VALUES (?,?,?,?,?)");
        $stmt->execute(['Administrator', 'admin', 'admin@rumaplanner.com', password_hash($pw['admin'], PASSWORD_DEFAULT), 'admin']);
        $stmt->execute(['Pemilik Ruma Planner', 'pemilik', 'pemilik@rumaplanner.com', password_hash($pw['pemilik'], PASSWORD_DEFAULT), 'pemilik']);

        if ($demo) {
            $stmt2 = $pdo->prepare("INSERT INTO users (nama, username, email, password, no_hp, role) VALUES (?,?,?,?,?,?)");
            $stmt2->execute(['Budi Santoso', 'budi', 'budi@email.com', password_hash($pw['client'], PASSWORD_DEFAULT), '081234567890', 'client']);
        } else {
            // Server publik: password acak ditulis SEKALI ke file (ikut diblokir dari akses web).
            $file = dirname(DB_PATH) . '/INITIAL_CREDENTIALS.txt';
            $txt  = "RUMA PLANNER — AKUN AWAL (dibuat otomatis)\n"
                  . "Segera login, ganti password lewat menu 'Ganti Password', lalu HAPUS file ini.\n\n"
                  . "admin    : " . $pw['admin'] . "\n"
                  . "pemilik  : " . $pw['pemilik'] . "\n";
            @file_put_contents($file, $txt);
            @chmod($file, 0600);
        }
    }

    $cekPaket = $pdo->query("SELECT COUNT(*) FROM paket")->fetchColumn();
    if ($cekPaket == 0) {
        $pakets = [
            ['Intimate Wedding','Intimate',15000000,'Paket pernikahan intimate untuk momen sakral bersama orang-orang terkasih.','Dekorasi Minimalis Premium|Dokumentasi Foto & Video|MC Profesional|Catering 50 Pax|Bunga Segar|Sound System|Koordinator Hari H','paket_1.jpg',50],
            ['Silver Wedding','Reguler',35000000,'Paket pernikahan reguler dengan dekorasi elegan dan layanan lengkap.','Dekorasi Elegan|Foto & Video Cinematic|MC Profesional|Catering 150 Pax|Bunga Segar|Pelaminan|Sound System|Lighting|Koordinator|Undangan Digital','paket_2.jpg',150],
            ['Gold Wedding','Premium',65000000,'Paket premium dengan sentuhan mewah dan tim profesional berpengalaman.','Dekorasi Mewah Premium|Foto & Video Full Package|MC & Entertainer|Catering 300 Pax|Bunga Import|Pelaminan Custom|Sound System Premium|Lighting Show|Wedding Organizer Full|Undangan Fisik & Digital|Souvenir','paket_3.jpg',300],
            ['Royal Wedding','Exclusive',120000000,'Pengalaman pernikahan eksklusif layaknya keluarga kerajaan.','Dekorasi Royal Exclusive|Foto & Video International Style|MC Celebrity|Catering 500 Pax Premium|Bunga Import Rare|Pelaminan Grand Custom|Sound System Concert Grade|Lighting & Pyrotechnic|Full Wedding Organizer|Undangan Eksklusif|Souvenir Premium|Honeymoon Package|Bridal Package|Live Music','paket_4.jpg',500],
        ];
        $stmt = $pdo->prepare("INSERT INTO paket (nama_paket,kategori,harga,deskripsi,fasilitas,foto,max_tamu) VALUES (?,?,?,?,?,?,?)");
        foreach ($pakets as $p) $stmt->execute($p);
    }
}

// Helper functions
function sanitize($pdo, $data) {
    // Simpan teks apa adanya (tanpa tag HTML). Escape dilakukan SAAT MENAMPILKAN
    // dengan htmlspecialchars(), supaya tidak ter-encode dua kali (&amp;amp;).
    return trim(strip_tags((string) $data));
}
function formatRupiah($angka) {
    return 'Rp ' . number_format($angka, 0, ',', '.');
}
function generateKodeBooking() {
    return 'RP-' . strtoupper(date('Ymd')) . '-' . strtoupper(substr(uniqid(), -5));
}
function statusBadge($status) {
    $badges = ['Konsultasi'=>'info','Pending'=>'warning','Confirmed'=>'primary','Completed'=>'success','Cancelled'=>'danger',
               // nama lama (jaga-jaga untuk data sebelum migrasi)
               'Diproses'=>'primary','Lunas'=>'success','Selesai'=>'success','Dibatalkan'=>'danger'];
    $class = $badges[$status] ?? 'secondary';
    return '<span class="badge bg-' . $class . '">' . htmlspecialchars($status) . '</span>';
}
function uploadImage($file, $dir, $prefix = 'img') {
    if (!isset($file) || $file['error'] !== UPLOAD_ERR_OK) return ['success'=>false,'message'=>'File tidak valid'];
    if ($file['size'] > 5*1024*1024) return ['success'=>false,'message'=>'Ukuran file terlalu besar (max 5MB)'];
    $finfo = finfo_open(FILEINFO_MIME_TYPE);
    $mime = finfo_file($finfo, $file['tmp_name']);
    finfo_close($finfo);
    $extMap = ['image/jpeg'=>'jpg','image/png'=>'png','image/webp'=>'webp','image/jpg'=>'jpg'];
    if (!isset($extMap[$mime])) return ['success'=>false,'message'=>'Tipe file tidak didukung'];
    if (!is_dir($dir)) mkdir($dir, 0775, true);
    $filename = $prefix.'_'.date('YmdHis').'_'.bin2hex(random_bytes(4)).'.'.$extMap[$mime];
    $target = rtrim($dir,'/\\').DIRECTORY_SEPARATOR.$filename;
    if (move_uploaded_file($file['tmp_name'], $target)) return ['success'=>true,'filename'=>$filename];
    return ['success'=>false,'message'=>'Gagal menyimpan file'];
}

function seedVendorData($pdo) {
    seedMitraVendor($pdo);

    // Data contoh (user, booking, pesan) hanya untuk mode demo/lokal dan hanya sekali
    if (!isDemoMode()) return;
    $sudah = $pdo->query("SELECT COUNT(*) FROM booking WHERE kode_booking LIKE 'RP-2026%'")->fetchColumn();
    if ($sudah > 0) return;

    // ── SEED: Dummy Users Tambahan ────────────────────────────────────────────
    $dummyUsers = [
        ['Aulia Rahmawati','aulia','aulia@email.com','081234111111'],
        ['Dimas Pratama','dimas','dimas@email.com','081234222222'],
        ['Siti Nurhaliza','siti','siti@email.com','081234333333'],
    ];
    $stmtU = $pdo->prepare("INSERT OR IGNORE INTO users (nama,username,email,password,no_hp,role) VALUES (?,?,?,?,?,'client')");
    $pass = password_hash('client123', PASSWORD_DEFAULT);
    foreach ($dummyUsers as $u) $stmtU->execute([$u[0],$u[1],$u[2],$pass,$u[3]]);

    // ── SEED: Dummy Bookings ──────────────────────────────────────────────────
    $clientId  = $pdo->query("SELECT id FROM users WHERE username='budi' LIMIT 1")->fetchColumn();
    $auliaId   = $pdo->query("SELECT id FROM users WHERE username='aulia' LIMIT 1")->fetchColumn();
    $dimasId   = $pdo->query("SELECT id FROM users WHERE username='dimas' LIMIT 1")->fetchColumn();
    $sitiId    = $pdo->query("SELECT id FROM users WHERE username='siti' LIMIT 1")->fetchColumn();

    $paketIds  = $pdo->query("SELECT id FROM paket ORDER BY id")->fetchAll(PDO::FETCH_COLUMN);
    if (count($paketIds) >= 4) {
        $dummyBookings = [
            // kode, id_user, id_paket, pria, wanita, tgl, lokasi, tamu, catatan, total, dp, bukti, status, catatan_admin
            ['RP-20260610-AA001',$auliaId,$paketIds[3],'Ahmad Fauzi','Aulia Rahmawati','2026-09-15','Grand Ballroom Mahkota, Padangsidimpuan',350,'Mohon dekorasi tema gold dan putih.',120000000,36000000,'bukti_dp_demo1.jpg','Completed','Telah selesai dilaksanakan. Terima kasih.'],
            ['RP-20260615-BB002',$dimasId,$paketIds[2],'Dimas Pratama','Rizka Amelia','2026-10-20','Griya Pernikahan Indah, Padangsidimpuan',250,'Tema pernikahan adat Batak.',65000000,19500000,'bukti_dp_demo2.jpg','Completed','Pembayaran lunas. Persiapan berjalan baik.'],
            ['RP-20260618-CC003',$sitiId,$paketIds[1],'Reza Mahendra','Siti Nurhaliza','2026-11-05','Taman Sari Garden, Padangsidimpuan',130,'Outdoor wedding, mohon siapkan tenda cadangan.',35000000,10500000,'bukti_dp_demo3.jpg','Confirmed','Bukti DP diterima. Tim sedang mempersiapkan.'],
            ['RP-20260620-DD004',$clientId,$paketIds[0],'Budi Santoso','Rini Wulandari','2026-12-12','Rumah pribadi, Jl. Merdeka No. 10',45,'Intimate wedding keluarga inti saja.',15000000,4500000,'','Pending',''],
            ['RP-20260622-EE005',$auliaId,$paketIds[1],'Fajar Nugroho','Dewi Lestari','2026-08-30','Hotel Grand Angkasa, Padangsidimpuan',100,'',35000000,10500000,'bukti_dp_demo4.jpg','Cancelled','Dibatalkan atas permintaan client.'],
        ];
        $stmtBk = $pdo->prepare("INSERT OR IGNORE INTO booking (kode_booking,id_user,id_paket,nama_mempelai_pria,nama_mempelai_wanita,tanggal_acara,lokasi,jumlah_tamu,catatan,total_harga,dp_amount,bukti_pembayaran,status,catatan_admin) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?)");
        foreach ($dummyBookings as $bk) $stmtBk->execute($bk);
        $pdo->exec("UPDATE booking SET status_pelunasan='Verified' WHERE kode_booking IN ('RP-20260610-AA001','RP-20260615-BB002')");
        $pdo->exec("UPDATE booking SET cancelled_by='client', cancelled_at=created_at, refund_done=1,
                    cancel_reason='Dibatalkan atas permintaan client.' WHERE kode_booking='RP-20260622-EE005'");
    }

    // ── SEED: Dummy Kontak ────────────────────────────────────────────────────
    $kontaks = [
        ['Hana Safitri','hana@email.com','081288881111','Saya ingin bertanya mengenai paket Gold Wedding untuk 250 tamu. Apakah bisa custom dekorasi tema vintage?',1],
        ['Irfan Maulana','irfan@email.com','081277772222','Kami berencana menikah Desember 2026. Apakah Royal Wedding masih tersedia? Berapa DP minimalnya?',1],
        ['Yesi Pratiwi','yesi@email.com','081266663333','Boleh minta info lengkap paket Intimate Wedding? Kami ingin acara yang simpel tapi berkesan.',0],
        ['Bagas Kurniawan','bagas@email.com','081255554444','Apakah paket Gold Wedding bisa untuk 2 hari (akad + resepsi)?',0],
    ];
    $stmtK = $pdo->prepare("INSERT OR IGNORE INTO kontak (nama,email,no_hp,pesan,is_read) VALUES (?,?,?,?,?)");
    foreach ($kontaks as $k) $stmtK->execute($k);
}

// ── Etalase mitra vendor (data dari postingan Instagram @rumaplanner) ─────────
// Semua mitra dibuat NONAKTIF: admin mengaktifkan setelah vendor setuju dicantumkan.
function seedMitraVendor($pdo) {
    $q = $pdo->prepare("SELECT v FROM app_meta WHERE k='mitra_vendor_v1'");
    $q->execute();
    if ($q->fetchColumn()) return;

    $kategori = [
        ['Foto & Video',            'foto',      'bi-camera',             1],
        ['Wedding Content Creator', 'wcc',       'bi-camera-reels',       2],
        ['MUA',                     'mua',       'bi-brush',              3],
        ['Henna',                   'henna',     'bi-flower2',            4],
        ['MC',                      'mc',        'bi-mic',                5],
        ['Dekorasi & Pelaminan',    'dekorasi',  'bi-flower1',            6],
        ['Busana & Aksesori',       'busana',    'bi-handbag',            7],
        ['Musik & Hiburan',         'musik',     'bi-music-note-beamed',  8],
        ['Catering & Kue',          'catering',  'bi-cup-hot',            9],
        ['Pendukung Lainnya',       'lainnya',   'bi-stars',             10],
    ];
    // [akun Instagram, keterangan singkat]
    $mitra = [
        'foto'     => [['iso.moto_',''], ['duaempat.id',''], ['ionimagine','']],
        'wcc'      => [['oyoleyes','Wedding content creator'], ['wccpadangsidimpuan','Komunitas / akun WCC']],
        'mua'      => [['monamakeupofficial','Make up & bulang'], ['famakeup_artist',''], ['dijahmakeupart','']],
        'henna'    => [['azzamhennaart',''], ['erpinahennaart',''], ['desywinda69nasution','']],
        'mc'       => [['zo_mckita',''], ['dewiyantitanjung',''], ['edwarloebis',''], ['mamad_vj',''], ['arasiregarrr','']],
        'dekorasi' => [['dijahdecoration',''], ['wilmapelaminan2010',''], ['hasibuan_pelaminan_mompangjae','']],
        'busana'   => [['senjabynrdn','Busana'], ['sunnychic_bride','Busana'], ['ivory.studiortw','Busana'],
                       ['thegaunbymayaofficial','Busana'], ['davina_galery','Headpiece']],
        'musik'    => [['caramels_musicmanagement','Music management'], ['brasistmusic_official','Musik'],
                       ['afterbreathid','Wedding band'], ['kraka.ofcl','Wedding band'],
                       ['sidimpuanidolgroup','Dancer'], ['threebi','Dancer'], ['ajram.entertainment','Dancer']],
        'catering' => [['panangaran','Catering'], ['nuriahharahap','Catering'], ['muticookiee','Wedding cake']],
        'lainnya'  => [['sidimpuanlightingpro','Lighting'], ['clickbooth_id','Photobooth'],
                       ['hanif_blower_sidimpuan','Blower'], ['gift.andalan','Seserahan'],
                       ['rumahbungadora','Bunga melati'], ['tabbusikopi','Coffee']],
    ];

    try {
        $pdo->beginTransaction();
        // Buang vendor contoh lama (rating, ulasan, dan booking buatan)
        foreach (['vendor_wishlist', 'vendor_review', 'vendor_booking', 'vendor', 'vendor_kategori'] as $t) {
            $pdo->exec("DELETE FROM $t");
        }
        $stK = $pdo->prepare("INSERT INTO vendor_kategori (nama,slug,icon,urutan) VALUES (?,?,?,?)");
        $ids = [];
        foreach ($kategori as $k) { $stK->execute($k); $ids[$k[1]] = (int) $pdo->lastInsertId(); }

        $stV = $pdo->prepare("INSERT INTO vendor (id_kategori,nama,slug,deskripsi,harga_mulai,rating,total_review,total_booking,instagram,lokasi,is_active)
                              VALUES (?,?,?,?,0,0,0,0,?,'',0)");
        foreach ($mitra as $kslug => $list) {
            foreach ($list as $m) {
                $slug = trim(preg_replace('/[^a-z0-9]+/', '-', strtolower($m[0])), '-');
                $stV->execute([$ids[$kslug], $m[0], $slug, $m[1], $m[0]]);
            }
        }
        $pdo->prepare("INSERT OR REPLACE INTO app_meta (k, v) VALUES ('mitra_vendor_v1', '1')")->execute();
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
    }
}
