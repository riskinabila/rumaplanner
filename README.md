# Ruma Planner — Wedding Organizer Platform
**Proyek tugas kuliah** — mitra: Ruma Planner (Wedding Organizer Padang Sidimpuan)

---

## 🚀 Cara Menjalankan

**Syarat:** PHP 8.0+ dengan ekstensi `pdo_sqlite` dan `fileinfo`.

### Opsi A: PHP Built-in (tanpa XAMPP)
```bash
cd rumaplanner
php -S localhost:8080 router.php
```
Buka: http://localhost:8080

### Opsi B: XAMPP
1. Copy folder `rumaplanner` ke `htdocs/`
2. Buka: http://localhost/rumaplanner

> **Database otomatis dibuat** (SQLite) di `database/ruma_planner.db` saat pertama kali dibuka.
> Aplikasi **tidak memakai MySQL**; file `database.sql` (jika ada) hanya sisa lama dan tidak dipakai.
> Database lama otomatis di-upgrade (kolom pembatalan baru + penyeragaman status) saat halaman pertama dibuka.

---

## 🔐 Akun & Keamanan

**Pertama kali dijalankan dari komputer sendiri (localhost)** → mode demo dengan akun contoh:

| Role     | Username | Password    |
|----------|----------|-------------|
| Admin    | admin    | admin123    |
| Operator | operator | operator123 |
| Pemilik  | pemilik  | pemilik123  |
| Client   | budi     | client123   |

**Pertama kali dijalankan di server publik** → TIDAK ada akun/data contoh. Password admin, operator, dan pemilik dibuat acak
dan ditulis ke `database/INITIAL_CREDENTIALS.txt` (file ini tidak bisa diakses dari browser). Login, ganti password lewat menu
**Ganti Password**, lalu hapus file tersebut.

Sebelum online:
- Ganti semua password bawaan (dashboard menampilkan peringatan selama masih memakai password bawaan).
- Pastikan folder `database/` tidak bisa diakses dari browser (sudah diblokir oleh `router.php` dan `.htaccess`).
  Lebih aman lagi: pindahkan DB ke luar folder web dan set environment variable `RUMA_DB_PATH=/path/ruma_planner.db`.
- Paksa mode demo dengan `RUMA_DEMO=1` atau matikan dengan `RUMA_DEMO=0`.
- Login dibatasi: 5 kali gagal per akun → terkunci 15 menit (atur di `includes/config.php`).

---

## 🔄 Alur Pemesanan (Konsultasi → Harga → DP → Lunas)

Ruma Planner tidak memakai paket berharga tetap. Sesuai postingan *Wedding Package* di Instagram, client memilih
**jenis acara** dan **layanan** yang dibutuhkan, lalu harga disepakati lewat konsultasi gratis.

| Status | Artinya | Siapa yang memindahkan |
|---|---|---|
| `Konsultasi` | Client mengirim permintaan; harga belum ada | Client (form konsultasi) |
| `Pending` | Harga sudah disepakati, menunggu DP | Admin lewat **Tetapkan Harga** di Detail Booking |
| `Confirmed` | DP terverifikasi | Operator/admin, **hanya jika bukti DP sudah diupload** |
| `Completed` | Pelunasan terverifikasi | Operator/admin, **hanya jika bukti pelunasan sudah diupload** |
| `Cancelled` | Dibatalkan | Client, staf, atau sistem (otomatis) |

Aturan yang dijalankan sistem:

- Tanggal acara paling cepat `MIN_HARI_PEMESANAN` hari (bawaan 14) dari hari pengajuan.
- Satu tanggal hanya bisa diisi `MAX_ACARA_PER_HARI` acara yang sudah deal harga (bawaan 1). Permintaan konsultasi belum mengunci tanggal.
- Setelah harga ditetapkan, client punya `BATAS_DP_HARI` hari (bawaan 3) untuk upload bukti DP. Lewat batas → **dibatalkan otomatis**.
  Pesanan Konsultasi/Pending yang tanggal acaranya sudah lewat juga dibatalkan otomatis.
- Selama client belum upload bukti DP, admin masih bisa **mengubah harga** (batas DP dihitung ulang).
- Operator/admin bisa **menolak bukti bayar** yang salah (dengan alasan). Bukti dihapus dan client diminta upload ulang.
- Dashboard admin menampilkan permintaan konsultasi baru dan **pelunasan yang perlu ditagih** sejak H-`PELUNASAN_H_MINUS` (bawaan 7).
- Persentase DP diambil dari `DP_PERCENT` di `includes/config.php` di semua halaman.

Jenis acara (Wedding, Engagement, Birthday, Acara Lainnya) dan isi layanan diatur di menu admin **Layanan & Acara**.
Paket bertingkat versi lama (Intimate/Silver/Gold/Royal) dinonaktifkan otomatis; pesanan lama yang memakainya tetap utuh.

## ❌ Pembatalan & DP

| Status saat batal | Siapa yang bisa | Hasil |
|---|---|---|
| Konsultasi / Pending (DP belum dikonfirmasi) | Client langsung dari **Pesanan Saya**, operator, admin | Langsung Cancelled |
| Confirmed (DP sudah masuk) | **Client tidak bisa.** Hanya admin untuk keadaan khusus | DP tidak dikembalikan (admin boleh mengisi nominal refund manual) |
| Completed | — | Tidak bisa dibatalkan |

Kebijakan ini tampil di form konsultasi dan di jendela pembatalan client. Jika owner ingin mengizinkan pembatalan setelah DP,
ubah `ALLOW_CANCEL_AFTER_DP` menjadi `true` di `includes/config.php`; client lalu bisa **mengajukan** pembatalan, admin memutuskan,
dan refund mengikuti `CANCEL_REFUND_TIERS` (bawaan: ≥ 90 hari sebelum acara dikembalikan 50% DP, selebihnya hangus).
Bukti pelunasan yang diupload tetapi belum diverifikasi selalu dikembalikan penuh bila pesanan dibatalkan admin.
Admin menandai **Refund Sudah Ditransfer** setelah transfer dilakukan.

> Angka kebijakan di atas hanyalah contoh bawaan. Sesuaikan dengan kebijakan usaha Anda dan tuliskan juga di kontrak/syarat pemesanan.

---

## ✅ Fitur Baru (Upgrade)

### Mitra Vendor (`/vendor.php`)
Etalase vendor yang biasa bekerja sama dengan Ruma Planner (data dari postingan Instagram @rumaplanner, 40 akun, 10 kategori).
- Hanya **daftar mitra**: nama, kategori, keterangan singkat, link Instagram. Tidak ada rating, ulasan, wishlist, atau booking vendor,
  karena pada model WO, vendor dipilihkan dan dikoordinasikan oleh tim WO.
- Admin mengelola di `/admin/vendor.php`: tambah, ubah, tampil/sembunyikan, hapus, upload foto (opsional).
- Semua mitra awal dibuat **Tersembunyi**. Tampilkan satu per satu (atau **Tampilkan Semua**) setelah vendor setuju namanya dicantumkan.
  Nama usaha di data awal masih berupa username Instagram — rapikan lewat tombol ubah.

## 📁 Struktur Folder
```
rumaplanner/
├── index.php            ← Beranda (+ ringkasan Mitra Vendor)
├── paket.php (halaman Layanan), kontak.php, lupa-password.php, login.php, register.php, ganti-password.php
├── vendor.php           ← Mitra Vendor (daftar publik)
├── router.php           ← Router php -S (+ blokir file sensitif)
├── admin/               ← dashboard, booking(+harga, pembatalan/refund), layanan & jenis acara, client, kontak, users, vendor (mitra)
├── operator/            ← booking, konfirmasi pembayaran
├── pemilik/             ← dashboard, laporan, booking
├── client/              ← form-booking, riwayat, pembayaran, batalkan (pembatalan pesanan)
├── includes/
│   ├── config.php       ← konstanta, kebijakan DP/pembatalan, WA_ADMIN
│   ├── koneksi.php      ← SQLite, migrasi otomatis, seed
│   ├── booking-helpers.php ← status booking, refund, throttle login
│   └── session.php      ← sesi, role, CSRF
└── database/            ← ruma_planner.db (dibuat otomatis, diblokir dari web)
```

## ✅ Sebelum Dipakai Sungguhan
- Ganti nomor rekening contoh di `client/pembayaran.php` dan `client/upload-bayar.php` (BCA 1234567890, Mandiri 0987654321 adalah **contoh**).
- Periksa `PHONE`, `WA_ADMIN`, `EMAIL_SITE` di `includes/config.php`.
- Tampilkan mitra vendor hanya setelah ada persetujuan vendor.
- Sesuaikan kebijakan DP/pembatalan (`DP_PERCENT`, `ALLOW_CANCEL_AFTER_DP`, `CANCEL_REFUND_TIERS`).
- Tanyakan ke Ruma Planner lalu sesuaikan `BATAS_DP_HARI`, `MIN_HARI_PEMESANAN`, `MAX_ACARA_PER_HARI`, dan `PELUNASAN_H_MINUS`.
- Periksa isi layanan dan jenis acara di menu admin **Layanan & Acara** agar sama dengan yang ditawarkan saat ini.
- Pakai HTTPS dan backup `database/ruma_planner.db` secara rutin.

---

## Lupa Password

Tidak memakai email; reset dilakukan admin lewat WhatsApp.

1. Di halaman login, klik **Lupa password?** lalu isi username/email dan nama. Tombolnya membuka WhatsApp admin dengan pesan yang sudah terisi. Halaman ini tidak mengubah apa pun di database.
2. Admin mencocokkan data, lalu klik ikon **kunci** di *Data Client* (untuk client) atau *Kelola Staff* (untuk operator/pemilik).
3. Sistem membuat **password sementara** (contoh `Ruma-7K4P-92QX`) yang hanya tampil sekali, lengkap dengan tombol *Kirim lewat WhatsApp*. Password lama langsung tidak berlaku dan kunci login (karena salah password) ikut dibuka.
4. Saat login dengan password sementara, user wajib membuat password baru dan tidak bisa membuka halaman lain sebelum itu.

**Admin sendiri lupa password?** Jalankan dari terminal/CMD di folder proyek:

```
php tools/reset-password.php admin
```

Folder `tools/` diblokir dari browser, jadi alat ini hanya bisa dipakai oleh orang yang punya akses ke komputer/server.

## Vendor Acara

Di **Detail Booking** (admin dan operator) ada kartu *Vendor Acara* untuk mencatat vendor yang menangani tiap acara.

- **Mitra Ruma Planner**: pilih kategori lalu vendor dari daftar mitra (termasuk yang disembunyikan dari website).
- **Vendor luar (dari client)**: misalnya katering keluarga atau MUA langganan client; isi nama dan kontak secara manual. Client bisa menuliskan permintaan ini di kolom catatan saat booking.
- Status vendor: **Dihubungi → Deal**, atau **Batal**. Catatan bisa diisi harga deal, jam datang, dll.
- **Cek bentrok jadwal**: vendor mitra yang sudah dipakai acara lain (belum batal) di tanggal yang sama akan ditolak, kecuali admin/operator mencentang *Tetap tambahkan* (misalnya vendor punya beberapa tim). Bentrok juga ditandai merah di daftar.
- Daftar vendor terkunci setelah pesanan **Completed** atau **Cancelled**.
- Client melihat vendor berstatus **Deal** di halaman pesanannya (*Tim Vendor Acara Anda*), tanpa kontak vendor.

Data disimpan di tabel baru `booking_vendor`; tabel dan kolom baru dibuat otomatis saat aplikasi dijalankan, data lama tidak berubah.
