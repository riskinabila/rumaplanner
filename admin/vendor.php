<?php
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/koneksi.php';
require_once __DIR__ . '/../includes/session.php';
requireAdmin();

// ── Utilitas ───────────────────────────────────────
function cleanHandle($s) {
    $s = trim((string) $s);
    $s = preg_replace('#^https?://(www\.)?instagram\.com/#i', '', $s);
    $s = preg_replace('/[?\/].*$/', '', $s);
    $s = trim($s, "@ \t\n\r");
    return preg_match('/^[A-Za-z0-9._]{1,30}$/', $s) ? $s : '';
}
function makeSlug($s) {
    $s = trim(preg_replace('/[^a-z0-9]+/', '-', strtolower($s)), '-');
    return $s !== '' ? $s : 'mitra';
}

// ── Aksi (POST + CSRF) ─────────────────────────────
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    requireCsrf();
    $act = $_POST['act'] ?? '';
    $vid = (int) ($_POST['id'] ?? 0);

    if ($act === 'toggle' && $vid) {
        $pdo->prepare("UPDATE vendor SET is_active = CASE WHEN is_active=1 THEN 0 ELSE 1 END WHERE id=?")->execute([$vid]);
        setFlash('success', 'Status tampil diperbarui.');
    } elseif ($act === 'activate_all' || $act === 'deactivate_all') {
        $pdo->exec("UPDATE vendor SET is_active=" . ($act === 'activate_all' ? 1 : 0));
        setFlash('success', $act === 'activate_all' ? 'Semua mitra ditampilkan di website.' : 'Semua mitra disembunyikan dari website.');
    } elseif ($act === 'delete' && $vid) {
        $f = $pdo->prepare("SELECT foto_utama FROM vendor WHERE id=?");
        $f->execute([$vid]);
        $foto = (string) $f->fetchColumn();
        try {
            $pdo->beginTransaction();
            foreach (['vendor_wishlist', 'vendor_review', 'vendor_booking'] as $t) {
                $pdo->prepare("DELETE FROM $t WHERE id_vendor=?")->execute([$vid]);
            }
            $pdo->prepare("DELETE FROM vendor WHERE id=?")->execute([$vid]);
            $pdo->commit();
            if ($foto !== '' && file_exists(UPLOAD_VENDOR . basename($foto))) @unlink(UPLOAD_VENDOR . basename($foto));
            setFlash('success', 'Mitra dihapus.');
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            setFlash('error', 'Gagal menghapus mitra.');
        }
    } elseif ($act === 'save') {
        $eid      = (int) ($_POST['edit_id'] ?? 0);
        $nama     = textCut(sanitize($pdo, $_POST['nama'] ?? ''), 80);
        $idKat    = (int) ($_POST['id_kategori'] ?? 0);
        $igRaw    = trim($_POST['instagram'] ?? '');
        $ig       = cleanHandle($igRaw);
        $lokasi   = textCut(sanitize($pdo, $_POST['lokasi'] ?? ''), 80);
        $deskripsi = textCut(sanitize($pdo, $_POST['deskripsi'] ?? ''), 200);
        $wa       = preg_replace('/[^0-9]/', '', $_POST['no_wa'] ?? '');
        if ($wa !== '' && $wa[0] === '0') $wa = '62' . substr($wa, 1);
        $aktif    = isset($_POST['is_active']) ? 1 : 0;

        $kk = $pdo->prepare("SELECT COUNT(*) FROM vendor_kategori WHERE id=?");
        $kk->execute([$idKat]);

        if ($nama === '') {
            setFlash('error', 'Nama mitra wajib diisi.');
        } elseif (!(int) $kk->fetchColumn()) {
            setFlash('error', 'Pilih kategori yang valid.');
        } elseif ($igRaw !== '' && $ig === '') {
            setFlash('error', 'Akun Instagram tidak valid. Isi dengan username saja, contoh: duaempat.id');
        } else {
            // slug unik
            $base = makeSlug($nama); $slug = $base; $n = 2;
            $cs = $pdo->prepare("SELECT COUNT(*) FROM vendor WHERE slug=? AND id<>?");
            while (true) {
                $cs->execute([$slug, $eid]);
                if (!(int) $cs->fetchColumn()) break;
                $slug = $base . '-' . $n++;
            }
            // foto lama dari database, bukan dari form
            $foto = '';
            if ($eid) {
                $of = $pdo->prepare("SELECT foto_utama FROM vendor WHERE id=?");
                $of->execute([$eid]);
                $foto = (string) $of->fetchColumn();
            }
            $okFoto = true;
            if (isset($_FILES['foto']) && $_FILES['foto']['error'] === UPLOAD_ERR_OK) {
                $up = uploadImage($_FILES['foto'], UPLOAD_VENDOR, 'mitra');
                if ($up['success']) {
                    if ($foto !== '' && file_exists(UPLOAD_VENDOR . basename($foto))) @unlink(UPLOAD_VENDOR . basename($foto));
                    $foto = $up['filename'];
                } else {
                    $okFoto = false;
                    setFlash('error', 'Foto gagal diupload: ' . $up['message']);
                }
            }
            if ($okFoto) {
                if ($eid) {
                    $pdo->prepare("UPDATE vendor SET id_kategori=?, nama=?, slug=?, deskripsi=?, instagram=?, lokasi=?, no_wa=?, foto_utama=?, is_active=? WHERE id=?")
                        ->execute([$idKat, $nama, $slug, $deskripsi, $ig, $lokasi, $wa, $foto, $aktif, $eid]);
                    setFlash('success', 'Mitra diperbarui.');
                } else {
                    $pdo->prepare("INSERT INTO vendor (id_kategori,nama,slug,deskripsi,harga_mulai,rating,total_review,total_booking,instagram,lokasi,no_wa,foto_utama,is_active)
                                   VALUES (?,?,?,?,0,0,0,0,?,?,?,?,?)")
                        ->execute([$idKat, $nama, $slug, $deskripsi, $ig, $lokasi, $wa, $foto, $aktif]);
                    setFlash('success', 'Mitra ditambahkan.');
                }
            }
        }
    }
    header('Location: vendor.php' . (!empty($_POST['back_kat']) ? '?kategori=' . urlencode($_POST['back_kat']) : ''));
    exit();
}

// ── Data ───────────────────────────────────────────
$kategoris  = $pdo->query("SELECT * FROM vendor_kategori ORDER BY urutan")->fetchAll();
$filter_kat = trim($_GET['kategori'] ?? '');
$sql = "SELECT v.*, vk.nama AS nama_kategori, vk.slug AS kategori_slug FROM vendor v JOIN vendor_kategori vk ON v.id_kategori=vk.id";
$params = [];
if ($filter_kat !== '') { $sql .= " WHERE vk.slug=?"; $params[] = $filter_kat; }
$sql .= " ORDER BY vk.urutan, v.nama";
$st = $pdo->prepare($sql);
$st->execute($params);
$vendors = $st->fetchAll();

$total  = (int) $pdo->query("SELECT COUNT(*) FROM vendor")->fetchColumn();
$aktif  = (int) $pdo->query("SELECT COUNT(*) FROM vendor WHERE is_active=1")->fetchColumn();
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Mitra Vendor — Admin <?= SITE_NAME ?></title>
<link rel="shortcut icon" href="<?= BASE_URL ?>assets/images/icon.jpg">
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css">
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.0/font/bootstrap-icons.css">
<link rel="stylesheet" href="<?= BASE_URL ?>assets/css/style.css">
</head>
<body style="background:var(--off-white);">
<?php include 'sidebar.php'; ?>
<div style="margin-left:260px;padding:24px 32px;">
<div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2">
  <div>
    <h3 style="font-family:var(--font-display);color:var(--maroon);">Mitra Vendor</h3>
    <p class="text-muted mb-0">Daftar vendor yang bekerja sama. Hanya yang berstatus <strong>Tampil</strong> yang terlihat di website.</p>
  </div>
  <div class="d-flex gap-2 flex-wrap">
    <a href="<?= BASE_URL ?>vendor.php" target="_blank" class="btn btn-outline-secondary"><i class="bi bi-eye me-1"></i>Lihat di Website</a>
    <button class="btn btn-maroon" data-bs-toggle="modal" data-bs-target="#modalMitra" onclick="isiForm(null)"><i class="bi bi-plus-circle me-1"></i>Tambah Mitra</button>
  </div>
</div>

<?php showFlash(); ?>

<div class="alert alert-info" style="font-size:0.88rem;">
  <i class="bi bi-info-circle me-1"></i>Mitra dari daftar awal dibuat <strong>tersembunyi</strong>. Tampilkan setelah vendor setuju namanya dicantumkan.
  Foto hanya diupload bila vendor mengizinkan. Rapikan juga namanya (sekarang masih berupa akun Instagram).
</div>

<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
  <div class="d-flex flex-wrap gap-2">
    <a href="vendor.php" class="btn btn-sm <?= $filter_kat === '' ? 'btn-maroon' : 'btn-outline-secondary' ?>">Semua (<?= $total ?>)</a>
    <?php foreach ($kategoris as $k): ?>
    <a href="vendor.php?kategori=<?= urlencode($k['slug']) ?>" class="btn btn-sm <?= $filter_kat === $k['slug'] ? 'btn-maroon' : 'btn-outline-secondary' ?>"><?= htmlspecialchars($k['nama']) ?></a>
    <?php endforeach; ?>
  </div>
  <div class="d-flex gap-2">
    <span class="align-self-center small text-muted"><?= $aktif ?> dari <?= $total ?> tampil</span>
    <form method="POST" onsubmit="return confirm('Tampilkan SEMUA mitra di website?');">
      <?= csrfField() ?><input type="hidden" name="act" value="activate_all">
      <button class="btn btn-sm btn-outline-success">Tampilkan Semua</button>
    </form>
    <form method="POST" onsubmit="return confirm('Sembunyikan semua mitra dari website?');">
      <?= csrfField() ?><input type="hidden" name="act" value="deactivate_all">
      <button class="btn btn-sm btn-outline-secondary">Sembunyikan Semua</button>
    </form>
  </div>
</div>

<div class="admin-table-card">
<div class="table-responsive">
<table class="table align-middle mb-0">
  <thead style="background:var(--maroon-pale);"><tr><th>Nama</th><th>Kategori</th><th>Instagram</th><th>Status</th><th class="text-end">Aksi</th></tr></thead>
  <tbody>
  <?php foreach ($vendors as $v): ?>
  <tr>
    <td>
      <div class="fw-semibold"><?= htmlspecialchars($v['nama']) ?></div>
      <?php if (!empty($v['deskripsi'])): ?><div class="small text-muted"><?= htmlspecialchars($v['deskripsi']) ?></div><?php endif; ?>
    </td>
    <td><?= htmlspecialchars($v['nama_kategori']) ?></td>
    <td>
      <?php if (!empty($v['instagram'])): ?>
      <a href="https://www.instagram.com/<?= rawurlencode($v['instagram']) ?>/" target="_blank" rel="noopener noreferrer">@<?= htmlspecialchars($v['instagram']) ?></a>
      <?php else: ?>-<?php endif; ?>
    </td>
    <td><?= $v['is_active'] ? '<span class="badge bg-success">Tampil</span>' : '<span class="badge bg-secondary">Tersembunyi</span>' ?></td>
    <td class="text-end">
      <div class="d-flex gap-1 justify-content-end">
        <form method="POST" class="d-inline">
          <?= csrfField() ?><input type="hidden" name="act" value="toggle"><input type="hidden" name="id" value="<?= (int) $v['id'] ?>">
          <input type="hidden" name="back_kat" value="<?= htmlspecialchars($filter_kat) ?>">
          <button class="btn btn-sm btn-outline-warning" title="Tampil / sembunyikan"><i class="bi bi-toggle-<?= $v['is_active'] ? 'on' : 'off' ?>"></i></button>
        </form>
        <button class="btn btn-sm btn-outline-primary" title="Ubah" data-bs-toggle="modal" data-bs-target="#modalMitra"
                data-vendor="<?= htmlspecialchars(json_encode([
                    'id' => (int) $v['id'], 'nama' => $v['nama'], 'id_kategori' => (int) $v['id_kategori'],
                    'instagram' => $v['instagram'], 'lokasi' => $v['lokasi'], 'deskripsi' => $v['deskripsi'],
                    'no_wa' => $v['no_wa'], 'is_active' => (int) $v['is_active'],
                ], JSON_UNESCAPED_UNICODE), ENT_QUOTES) ?>"
                onclick="isiForm(JSON.parse(this.dataset.vendor))"><i class="bi bi-pencil"></i></button>
        <form method="POST" class="d-inline">
          <?= csrfField() ?><input type="hidden" name="act" value="delete"><input type="hidden" name="id" value="<?= (int) $v['id'] ?>">
          <input type="hidden" name="back_kat" value="<?= htmlspecialchars($filter_kat) ?>">
          <button class="btn btn-sm btn-outline-danger confirm-delete" title="Hapus"><i class="bi bi-trash"></i></button>
        </form>
      </div>
    </td>
  </tr>
  <?php endforeach; ?>
  <?php if (!$vendors): ?><tr><td colspan="5" class="text-center text-muted py-4">Belum ada mitra.</td></tr><?php endif; ?>
  </tbody>
</table>
</div>
</div>
</div>

<!-- Modal tambah / ubah -->
<div class="modal fade" id="modalMitra" tabindex="-1">
  <div class="modal-dialog modal-dialog-centered">
    <form method="POST" enctype="multipart/form-data" class="modal-content">
      <?= csrfField() ?>
      <input type="hidden" name="act" value="save">
      <input type="hidden" name="edit_id" id="f_id" value="0">
      <input type="hidden" name="back_kat" value="<?= htmlspecialchars($filter_kat) ?>">
      <div class="modal-header" style="background:var(--maroon);color:#fff;">
        <h5 class="modal-title" id="f_title">Tambah Mitra</h5>
        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body">
        <div class="mb-3"><label class="form-label">Nama usaha <span class="text-danger">*</span></label>
          <input type="text" name="nama" id="f_nama" class="form-control" required maxlength="80"></div>
        <div class="mb-3"><label class="form-label">Kategori <span class="text-danger">*</span></label>
          <select name="id_kategori" id="f_kat" class="form-select" required>
            <?php foreach ($kategoris as $k): ?><option value="<?= (int) $k['id'] ?>"><?= htmlspecialchars($k['nama']) ?></option><?php endforeach; ?>
          </select></div>
        <div class="mb-3"><label class="form-label">Instagram (username saja)</label>
          <div class="input-group"><span class="input-group-text">@</span>
          <input type="text" name="instagram" id="f_ig" class="form-control" maxlength="60" placeholder="duaempat.id"></div></div>
        <div class="row g-2 mb-3">
          <div class="col-md-6"><label class="form-label">WhatsApp (opsional)</label><input type="text" name="no_wa" id="f_wa" class="form-control" placeholder="0812..."></div>
          <div class="col-md-6"><label class="form-label">Lokasi (opsional)</label><input type="text" name="lokasi" id="f_lokasi" class="form-control" maxlength="80"></div>
        </div>
        <div class="mb-3"><label class="form-label">Keterangan singkat (opsional)</label>
          <input type="text" name="deskripsi" id="f_desk" class="form-control" maxlength="200" placeholder="mis. Wedding band, Dancer, Headpiece"></div>
        <div class="mb-3"><label class="form-label">Foto (opsional)</label>
          <input type="file" name="foto" class="form-control" accept="image/jpeg,image/png,image/webp">
          <div class="form-text">Upload hanya foto milik sendiri atau yang sudah diizinkan vendor. Maks 5 MB.</div></div>
        <div class="form-check"><input class="form-check-input" type="checkbox" name="is_active" id="f_aktif" value="1">
          <label class="form-check-label" for="f_aktif">Tampilkan di website</label></div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Batal</button>
        <button type="submit" class="btn btn-maroon">Simpan</button>
      </div>
    </form>
  </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script src="<?= BASE_URL ?>assets/js/main.js"></script>
<script>
function isiForm(v) {
  document.getElementById('f_title').textContent = v ? 'Ubah Mitra' : 'Tambah Mitra';
  document.getElementById('f_id').value    = v ? v.id : 0;
  document.getElementById('f_nama').value  = v ? v.nama : '';
  document.getElementById('f_ig').value    = v ? (v.instagram || '') : '';
  document.getElementById('f_wa').value    = v ? (v.no_wa || '') : '';
  document.getElementById('f_lokasi').value = v ? (v.lokasi || '') : '';
  document.getElementById('f_desk').value  = v ? (v.deskripsi || '') : '';
  document.getElementById('f_aktif').checked = v ? !!v.is_active : true;
  if (v) document.getElementById('f_kat').value = v.id_kategori;
}
</script>
</body>
</html>
