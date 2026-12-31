<?php
// =====================================================
// VENDOR ACARA — vendor yang ditugaskan WO ke tiap booking
// Dipakai di admin/booking-detail.php, (panel Admin)
// dan client/pembayaran.php (lihat saja, hanya yang sudah Deal).
// =====================================================

const VA_STATUSES = ['Dihubungi', 'Deal', 'Batal'];

function va_h($s): string { return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8'); }

/** Vendor boleh diubah hanya selama pesanan masih berjalan. */
function vendorAcaraEditable(array $b): bool {
    return in_array($b['status'], ['Pending', 'Confirmed'], true);
}

function vendorAcaraList(PDO $pdo, int $bookingId, bool $onlyDeal = false): array {
    $sql = "SELECT bv.*, COALESCE(v.nama, bv.nama_vendor) AS nama_tampil, v.instagram, v.no_wa,
                   k.nama AS kategori_nama, k.icon AS kategori_icon, k.urutan
            FROM booking_vendor bv
            LEFT JOIN vendor v ON v.id = bv.id_vendor
            LEFT JOIN vendor_kategori k ON k.id = bv.id_kategori
            WHERE bv.id_booking = ?" . ($onlyDeal ? " AND bv.status = 'Deal'" : "") . "
            ORDER BY k.urutan, bv.id";
    $st = $pdo->prepare($sql);
    $st->execute([$bookingId]);
    return $st->fetchAll();
}

/** Kode booking lain (belum batal) yang memakai vendor mitra yang sama di tanggal yang sama. */
function vendorAcaraConflicts(PDO $pdo, int $vendorId, string $tanggal, int $excludeBookingId): array {
    $st = $pdo->prepare("SELECT DISTINCT b.kode_booking
        FROM booking_vendor bv JOIN booking b ON b.id = bv.id_booking
        WHERE bv.id_vendor = ? AND bv.status <> 'Batal'
          AND b.status <> 'Cancelled' AND b.tanggal_acara = ? AND b.id <> ?");
    $st->execute([$vendorId, $tanggal, $excludeBookingId]);
    return $st->fetchAll(PDO::FETCH_COLUMN);
}

/**
 * Proses form vendor (act = vendor_add | vendor_status | vendor_delete).
 * Panggil SETELAH requireCsrf(). Mengisi flash, tidak redirect.
 */
function handleVendorAcaraPost(PDO $pdo, int $bookingId, string $by): void {
    $st = $pdo->prepare("SELECT id, status, tanggal_acara FROM booking WHERE id=?");
    $st->execute([$bookingId]);
    $b = $st->fetch();
    if (!$b) { setFlash('error', 'Booking tidak ditemukan.'); return; }
    if (!vendorAcaraEditable($b)) {
        setFlash('error', 'Vendor tidak bisa diubah karena pesanan sudah ' . $b['status'] . '.');
        return;
    }

    $act     = $_POST['act'] ?? '';
    $catatan = textCut(trim((string) ($_POST['vendor_catatan'] ?? '')), 300);

    if ($act === 'vendor_add') {
        $sumber = ($_POST['sumber'] ?? 'mitra') === 'luar' ? 'luar' : 'mitra';
        $status = in_array($_POST['vendor_status'] ?? '', VA_STATUSES, true) ? $_POST['vendor_status'] : 'Dihubungi';
        $force  = !empty($_POST['abaikan_bentrok']);

        if ($sumber === 'mitra') {
            $vs = $pdo->prepare("SELECT id, id_kategori, nama FROM vendor WHERE id=?");
            $vs->execute([(int) ($_POST['id_vendor'] ?? 0)]);
            $v = $vs->fetch();
            if (!$v) { setFlash('error', 'Pilih vendor mitra terlebih dahulu.'); return; }

            $dup = $pdo->prepare("SELECT COUNT(*) FROM booking_vendor WHERE id_booking=? AND id_vendor=? AND status <> 'Batal'");
            $dup->execute([$bookingId, $v['id']]);
            if ((int) $dup->fetchColumn() > 0) { setFlash('error', $v['nama'] . ' sudah ada di daftar vendor acara ini.'); return; }

            if ($status !== 'Batal' && !$force) {
                $bentrok = vendorAcaraConflicts($pdo, (int) $v['id'], $b['tanggal_acara'], $bookingId);
                if ($bentrok) {
                    setFlash('error', $v['nama'] . ' sudah terjadwal di acara lain pada tanggal yang sama (' . implode(', ', $bentrok)
                        . '). Kalau vendor ini memang sanggup (misalnya punya beberapa tim), centang "Tetap tambahkan" lalu simpan lagi.');
                    return;
                }
            }
            $idKategori = (int) $v['id_kategori'];
            $idVendor   = (int) $v['id'];
            $nama       = $v['nama'];
            $kontak     = null;
        } else {
            $ks = $pdo->prepare("SELECT id FROM vendor_kategori WHERE id=?");
            $ks->execute([(int) ($_POST['id_kategori'] ?? 0)]);
            $idKategori = (int) $ks->fetchColumn();
            $nama   = textCut(trim((string) ($_POST['nama_vendor'] ?? '')), 100);
            $kontak = textCut(trim((string) ($_POST['kontak'] ?? '')), 60);
            if (!$idKategori) { setFlash('error', 'Pilih kategori vendor.'); return; }
            if ($nama === '')  { setFlash('error', 'Isi nama vendor luar.'); return; }
            $idVendor = null;
        }

        $pdo->prepare("INSERT INTO booking_vendor (id_booking,id_kategori,id_vendor,nama_vendor,kontak,status,catatan,created_by)
                       VALUES (?,?,?,?,?,?,?,?)")
            ->execute([$bookingId, $idKategori, $idVendor, $nama, $kontak ?: null, $status, $catatan ?: null, $by]);
        setFlash('success', 'Vendor ' . $nama . ' ditambahkan ke acara ini.');
        return;
    }

    $rowId = (int) ($_POST['bv_id'] ?? 0);
    $rs = $pdo->prepare("SELECT * FROM booking_vendor WHERE id=? AND id_booking=?");
    $rs->execute([$rowId, $bookingId]);
    $row = $rs->fetch();
    if (!$row) { setFlash('error', 'Data vendor tidak ditemukan.'); return; }

    if ($act === 'vendor_status') {
        $status = $_POST['vendor_status'] ?? '';
        if (!in_array($status, VA_STATUSES, true)) { setFlash('error', 'Status vendor tidak valid.'); return; }
        $pdo->prepare("UPDATE booking_vendor SET status=?, updated_at=CURRENT_TIMESTAMP WHERE id=?")
            ->execute([$status, $rowId]);
        $msg = 'Status ' . $row['nama_vendor'] . ' diubah menjadi ' . $status . '.';
        if ($status !== 'Batal' && $row['id_vendor']) {
            $bentrok = vendorAcaraConflicts($pdo, (int) $row['id_vendor'], $b['tanggal_acara'], $bookingId);
            if ($bentrok) $msg .= ' Perhatian: vendor ini juga terjadwal di ' . implode(', ', $bentrok) . ' pada tanggal yang sama.';
        }
        setFlash('success', $msg);
    } elseif ($act === 'vendor_delete') {
        $pdo->prepare("DELETE FROM booking_vendor WHERE id=?")->execute([$rowId]);
        setFlash('success', 'Vendor ' . $row['nama_vendor'] . ' dihapus dari acara ini.');
    }
}

function vendorStatusBadge(string $s): string {
    $c = ['Dihubungi' => 'bg-warning text-dark', 'Deal' => 'bg-success', 'Batal' => 'bg-secondary'][$s] ?? 'bg-light text-dark';
    return '<span class="badge ' . $c . '">' . va_h($s) . '</span>';
}

/** Kartu "Vendor Acara" untuk Admin. */
function renderVendorAcara(PDO $pdo, array $b): void {
    $list     = vendorAcaraList($pdo, (int) $b['id']);
    $editable = vendorAcaraEditable($b);
    $deal     = count(array_filter($list, fn($r) => $r['status'] === 'Deal'));
    $kategori = $pdo->query("SELECT id, nama FROM vendor_kategori ORDER BY urutan")->fetchAll();
    $mitra    = $pdo->query("SELECT v.id, v.nama, v.id_kategori FROM vendor v ORDER BY v.nama")->fetchAll();
    ?>
    <div class="admin-table-card mt-4">
        <div class="table-header d-flex justify-content-between align-items-center">
            <div class="table-title"><i class="bi bi-people me-2"></i>Vendor Acara</div>
            <span class="small text-muted"><?= $deal ?> deal dari <?= count($list) ?> vendor</span>
        </div>
        <div class="p-4">
            <?php if (!$list): ?>
            <p class="text-muted small mb-3">Belum ada vendor untuk acara ini.<?= $editable ? ' Tambahkan vendor yang akan menangani acara di bawah.' : '' ?></p>
            <?php else: ?>
            <div class="table-responsive mb-3">
                <table class="table table-sm align-middle mb-0">
                    <thead><tr><th>Kategori</th><th>Vendor</th><th>Status</th><th>Catatan</th><?php if ($editable): ?><th></th><?php endif; ?></tr></thead>
                    <tbody>
                    <?php foreach ($list as $r):
                        $bentrok = ($r['id_vendor'] && $r['status'] !== 'Batal')
                            ? vendorAcaraConflicts($pdo, (int) $r['id_vendor'], $b['tanggal_acara'], (int) $b['id']) : [];
                    ?>
                    <tr>
                        <td class="small text-nowrap"><i class="bi <?= va_h($r['kategori_icon'] ?: 'bi-person-badge') ?> me-1"></i><?= va_h($r['kategori_nama'] ?? '-') ?></td>
                        <td>
                            <div class="fw-semibold"><?= va_h($r['nama_tampil']) ?></div>
                            <div class="small text-muted">
                                <?php if ($r['id_vendor']): ?>
                                    <span class="badge" style="background:var(--maroon-pale);color:var(--maroon);">Mitra</span>
                                    <?php if ($r['instagram']): ?><a href="https://instagram.com/<?= va_h($r['instagram']) ?>" target="_blank" rel="noopener" class="ms-1">@<?= va_h($r['instagram']) ?></a><?php endif; ?>
                                <?php else: ?>
                                    <span class="badge bg-light text-dark border">Vendor luar</span>
                                    <?php if ($r['kontak']): ?><span class="ms-1"><?= va_h($r['kontak']) ?></span><?php endif; ?>
                                <?php endif; ?>
                            </div>
                            <?php if ($bentrok): ?>
                            <div class="small text-danger"><i class="bi bi-exclamation-triangle me-1"></i>Juga terjadwal di <?= va_h(implode(', ', $bentrok)) ?> (tanggal sama)</div>
                            <?php endif; ?>
                        </td>
                        <td>
                            <?php if ($editable): ?>
                            <form method="POST" class="m-0">
                                <?= csrfField() ?>
                                <input type="hidden" name="act" value="vendor_status">
                                <input type="hidden" name="bv_id" value="<?= (int) $r['id'] ?>">
                                <select name="vendor_status" class="form-select form-select-sm" style="min-width:115px;" onchange="this.form.submit()">
                                    <?php foreach (VA_STATUSES as $s): ?>
                                    <option value="<?= $s ?>" <?= $r['status'] === $s ? 'selected' : '' ?>><?= $s ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </form>
                            <?php else: ?>
                            <?= vendorStatusBadge($r['status']) ?>
                            <?php endif; ?>
                        </td>
                        <td class="small" style="max-width:220px;"><?= nl2br(va_h($r['catatan'] ?? '')) ?></td>
                        <?php if ($editable): ?>
                        <td>
                            <form method="POST" class="m-0" onsubmit="return confirm('Hapus vendor ini dari acara?')">
                                <?= csrfField() ?>
                                <input type="hidden" name="act" value="vendor_delete">
                                <input type="hidden" name="bv_id" value="<?= (int) $r['id'] ?>">
                                <button type="submit" class="btn btn-sm btn-outline-danger" title="Hapus"><i class="bi bi-trash"></i></button>
                            </form>
                        </td>
                        <?php endif; ?>
                    </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?php endif; ?>

            <?php if ($editable): ?>
            <form method="POST" class="p-3 rounded" style="background:var(--maroon-pale);" id="formVendorAcara">
                <?= csrfField() ?>
                <input type="hidden" name="act" value="vendor_add">
                <div class="fw-semibold small mb-2" style="color:var(--maroon);"><i class="bi bi-plus-circle me-1"></i>Tambah Vendor</div>
                <div class="d-flex gap-3 mb-2 small">
                    <label><input type="radio" name="sumber" value="mitra" checked class="me-1">Mitra Ruma Planner</label>
                    <label><input type="radio" name="sumber" value="luar" class="me-1">Vendor luar (dari client)</label>
                </div>
                <div class="row g-2">
                    <div class="col-md-4">
                        <select name="id_kategori" class="form-select form-select-sm" id="vaKategori">
                            <option value="">— Kategori —</option>
                            <?php foreach ($kategori as $k): ?>
                            <option value="<?= (int) $k['id'] ?>"><?= va_h($k['nama']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-8 va-mitra">
                        <select name="id_vendor" class="form-select form-select-sm" id="vaVendor">
                            <option value="">— Pilih vendor mitra —</option>
                            <?php foreach ($mitra as $m): ?>
                            <option value="<?= (int) $m['id'] ?>" data-kategori="<?= (int) $m['id_kategori'] ?>"><?= va_h($m['nama']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-4 va-luar d-none">
                        <input type="text" name="nama_vendor" class="form-control form-control-sm" maxlength="100" placeholder="Nama vendor">
                    </div>
                    <div class="col-md-4 va-luar d-none">
                        <input type="text" name="kontak" class="form-control form-control-sm" maxlength="60" placeholder="No. HP / Instagram (opsional)">
                    </div>
                    <div class="col-md-4">
                        <select name="vendor_status" class="form-select form-select-sm">
                            <?php foreach (VA_STATUSES as $s): ?><option value="<?= $s ?>"><?= $s ?></option><?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-8">
                        <input type="text" name="vendor_catatan" class="form-control form-control-sm" maxlength="300" placeholder="Catatan (harga deal, jam datang, dll.)">
                    </div>
                </div>
                <div class="d-flex justify-content-between align-items-center mt-2">
                    <label class="small text-muted va-mitra"><input type="checkbox" name="abaikan_bentrok" value="1" class="me-1">Tetap tambahkan walau jadwal vendor bentrok</label>
                    <button type="submit" class="btn btn-sm btn-maroon ms-auto"><i class="bi bi-plus me-1"></i>Tambah</button>
                </div>
            </form>
            <script>
            (function () {
                const f = document.getElementById('formVendorAcara');
                const kat = document.getElementById('vaKategori');
                const ven = document.getElementById('vaVendor');
                function sumber() { return f.querySelector('input[name=sumber]:checked').value; }
                function toggle() {
                    const luar = sumber() === 'luar';
                    f.querySelectorAll('.va-luar').forEach(el => el.classList.toggle('d-none', !luar));
                    f.querySelectorAll('.va-mitra').forEach(el => el.classList.toggle('d-none', luar));
                }
                function filterVendor() {
                    const k = kat.value;
                    [...ven.options].forEach(o => { if (o.value) o.hidden = !!k && o.dataset.kategori !== k; });
                    if (ven.selectedOptions[0] && ven.selectedOptions[0].hidden) ven.value = '';
                }
                f.querySelectorAll('input[name=sumber]').forEach(r => r.addEventListener('change', toggle));
                kat.addEventListener('change', filterVendor);
                toggle();
            })();
            </script>
            <?php else: ?>
            <p class="small text-muted mb-0"><i class="bi bi-lock me-1"></i>Pesanan sudah <?= va_h($b['status']) ?>, daftar vendor tidak bisa diubah lagi.</p>
            <?php endif; ?>
        </div>
    </div>
    <?php
}

/** Daftar vendor (yang sudah Deal) untuk ditampilkan ke client. */
function renderVendorAcaraClient(PDO $pdo, array $b): void {
    $list = vendorAcaraList($pdo, (int) $b['id'], true);
    if (!$list || $b['status'] === 'Cancelled') return;
    ?>
    <div class="pay-section mt-4 mb-0">
        <h6 style="font-family:var(--font-display);color:var(--maroon);margin-bottom:14px;">
            <i class="bi bi-people me-2"></i>Tim Vendor Acara Anda
        </h6>
        <?php foreach ($list as $r): ?>
        <div class="d-flex align-items-center gap-2 mb-2">
            <i class="bi <?= va_h($r['kategori_icon'] ?: 'bi-person-badge') ?>" style="color:var(--maroon);"></i>
            <div>
                <div style="font-size:0.72rem;color:#aaa;"><?= va_h($r['kategori_nama'] ?? '') ?></div>
                <div style="font-size:0.88rem;font-weight:600;"><?= va_h($r['nama_tampil']) ?></div>
            </div>
        </div>
        <?php endforeach; ?>
        <p style="font-size:0.78rem;color:#aaa;margin-top:8px;margin-bottom:0;">
            <i class="bi bi-info-circle me-1"></i>Semua vendor dikoordinasikan oleh tim <?= SITE_NAME ?>.
        </p>
    </div>
    <?php
}
