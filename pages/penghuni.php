<?php
$sub = $_GET['sub'] ?? 'semua';
if (isset($_POST['save_penghuni']) || isset($_GET['edit_penghuni']) || isset($_GET['del_penghuni'])) $sub = 'semua';
if (!in_array($sub, ['semua', 'mahasiswa', 'pekerja'], true)) $sub = 'semua';

// === CRUD PENGHUNI (UNIFIED FORM: DATA PENGHUNI + JENIS + KONTRAK AWAL) ===
if (isset($_POST['save_penghuni'])) {
    $is_edit = $_POST['mode_penghuni'] === 'edit';
    $nama_lengkap = trim($_POST['nama_lengkap']);
    $no_hp = trim($_POST['no_hp']);
    $alamat_ktp = trim($_POST['alamat_ktp']);
    $no_ktp = trim($_POST['no_ktp']);
    $nama_wali = trim($_POST['nama_wali']);
    $no_hp_wali = trim($_POST['no_hp_wali']);
    $jenis = $_POST['jenis_penghuni'] ?? '';

    $nim = trim($_POST['nim'] ?? '');
    $nama_kampus = trim($_POST['nama_kampus'] ?? '');
    $nama_perusahaan = trim($_POST['nama_perusahaan'] ?? '');
    $jabatan = trim($_POST['jabatan'] ?? '');

    $subtype_valid = ($jenis === 'Mahasiswa' && $nim !== '' && $nama_kampus !== '')
        || ($jenis === 'Pekerja' && $nama_perusahaan !== '' && $jabatan !== '');

    if ($nama_lengkap !== '' && $no_hp !== '' && $alamat_ktp !== '' && $no_ktp !== '' && $nama_wali !== '' && $no_hp_wali !== '' && $subtype_valid) {
        if ($is_edit) {
            $id_penghuni = trim($_POST['id_penghuni']);
            pg_query($conn, "BEGIN");
            $r1 = pg_query_params(
                $conn,
                "UPDATE penghuni SET nama_lengkap=$1, no_hp=$2, alamat_ktp=$3, no_ktp=$4, nama_wali=$5, no_hp_wali=$6 WHERE id_penghuni=$7",
                [$nama_lengkap, $no_hp, $alamat_ktp, $no_ktp, $nama_wali, $no_hp_wali, $id_penghuni]
            );
            $r2 = false;
            if ($r1) {
                if ($jenis === 'Mahasiswa') {
                    pg_query_params($conn, "DELETE FROM penghuni_pekerja WHERE id_penghuni = $1", [$id_penghuni]);
                    $r2 = pg_query_params(
                        $conn,
                        "INSERT INTO penghuni_mahasiswa (id_penghuni, nim, nama_kampus) VALUES ($1,$2,$3)
                         ON CONFLICT (id_penghuni) DO UPDATE SET nim = EXCLUDED.nim, nama_kampus = EXCLUDED.nama_kampus",
                        [$id_penghuni, $nim, $nama_kampus]
                    );
                } else {
                    pg_query_params($conn, "DELETE FROM penghuni_mahasiswa WHERE id_penghuni = $1", [$id_penghuni]);
                    $r2 = pg_query_params(
                        $conn,
                        "INSERT INTO penghuni_pekerja (id_penghuni, nama_perusahaan, jabatan) VALUES ($1,$2,$3)
                         ON CONFLICT (id_penghuni) DO UPDATE SET nama_perusahaan = EXCLUDED.nama_perusahaan, jabatan = EXCLUDED.jabatan",
                        [$id_penghuni, $nama_perusahaan, $jabatan]
                    );
                }
            }

            if ($r1 && $r2) {
                pg_query($conn, "COMMIT");
                set_flash("Data penghuni $nama_lengkap berhasil diperbarui.");
            } else {
                $err = friendly_db_error($conn);
                pg_query($conn, "ROLLBACK");
                set_flash("Gagal memperbarui penghuni: " . $err, 'err');
            }
        } else {
            $id_kamar = trim($_POST['id_kamar'] ?? '');
            $tanggal_mulai = $_POST['tanggal_mulai'] ?? '';
            $durasi_bulan = (int)($_POST['durasi_bulan'] ?? 0);

            if ($id_kamar === '' || $tanggal_mulai === '' || $durasi_bulan <= 0) {
                set_flash("Bagian kontrak sewa wajib memilih kamar tersedia, tanggal mulai, dan durasi (> 0 bulan).", 'err');
            } else {
                $cek_kamar = pg_fetch_assoc(pg_query_params($conn, "SELECT status_kamar FROM kamar WHERE id_kamar = $1", [$id_kamar]));
                $cek_aktif = pg_fetch_assoc(pg_query_params($conn, "SELECT COUNT(*) AS cnt FROM kontrak_sewa WHERE id_kamar = $1 AND status_kontrak = 'Aktif'", [$id_kamar]));

                if (!$cek_kamar || $cek_kamar['status_kamar'] !== 'Tersedia' || (int)$cek_aktif['cnt'] > 0) {
                    set_flash("Kamar yang dipilih sedang tidak tersedia.", 'err');
                } else {
                    pg_query($conn, "BEGIN");
                    $r1 = pg_query_params(
                        $conn,
                        "INSERT INTO penghuni (nama_lengkap, no_hp, alamat_ktp, no_ktp, nama_wali, no_hp_wali) VALUES ($1,$2,$3,$4,$5,$6) RETURNING id_penghuni",
                        [$nama_lengkap, $no_hp, $alamat_ktp, $no_ktp, $nama_wali, $no_hp_wali]
                    );
                    $new_pg = $r1 ? pg_fetch_assoc($r1) : null;

                    $r2 = false;
                    if ($new_pg) {
                        if ($jenis === 'Mahasiswa') {
                            $r2 = pg_query_params(
                                $conn,
                                "INSERT INTO penghuni_mahasiswa (id_penghuni, nim, nama_kampus) VALUES ($1,$2,$3)",
                                [$new_pg['id_penghuni'], $nim, $nama_kampus]
                            );
                        } else {
                            $r2 = pg_query_params(
                                $conn,
                                "INSERT INTO penghuni_pekerja (id_penghuni, nama_perusahaan, jabatan) VALUES ($1,$2,$3)",
                                [$new_pg['id_penghuni'], $nama_perusahaan, $jabatan]
                            );
                        }
                    }

                    $r3 = ($new_pg && $r2) ? pg_query_params(
                        $conn,
                        "INSERT INTO kontrak_sewa (id_penghuni, id_kamar, tanggal_mulai, durasi_bulan, status_kontrak) VALUES ($1,$2,$3,$4,'Aktif') RETURNING id_kontrak",
                        [$new_pg['id_penghuni'], $id_kamar, $tanggal_mulai, $durasi_bulan]
                    ) : false;

                    if ($r1 && $r2 && $r3) {
                        pg_query($conn, "COMMIT");
                        set_flash("Penghuni $nama_lengkap ($jenis) berhasil ditambahkan dan langsung menempati kamar.");
                    } else {
                        $err = friendly_db_error($conn);
                        pg_query($conn, "ROLLBACK");
                        set_flash("Gagal menambahkan penghuni: " . $err, 'err');
                    }
                }
            }
        }
    } else {
        set_flash("Semua kolom data penghuni dan detail jenis penghuni wajib diisi.", 'err');
    }
}

if (isset($_GET['del_penghuni'])) {
    $id_del = $_GET['del_penghuni'];
    $cek_ks = pg_fetch_assoc(pg_query_params($conn, "SELECT COUNT(*) AS cnt FROM kontrak_sewa WHERE id_penghuni = $1", [$id_del]));
    if ((int)$cek_ks['cnt'] > 0) {
        set_flash("Penghuni masih memiliki kontrak sewa. Hapus/selesaikan kontrak terkait terlebih dahulu.", 'err');
    } else {
        $res = pg_query_params($conn, "DELETE FROM penghuni WHERE id_penghuni = $1", [$id_del]);
        $res ? set_flash("Data penghuni berhasil dihapus.") : set_flash("Gagal menghapus penghuni: " . friendly_db_error($conn), 'err');
    }
}

$edit_penghuni = null;
if (isset($_GET['edit_penghuni'])) {
    $r = pg_query_params($conn, "
        SELECT p.*,
               pm.nim, pm.nama_kampus,
               pp.nama_perusahaan, pp.jabatan,
               CASE WHEN pm.id_penghuni IS NOT NULL THEN 'Mahasiswa'
                    WHEN pp.id_penghuni IS NOT NULL THEN 'Pekerja'
                    ELSE '' END AS jenis_penghuni
        FROM penghuni p
        LEFT JOIN penghuni_mahasiswa pm ON pm.id_penghuni = p.id_penghuni
        LEFT JOIN penghuni_pekerja pp ON pp.id_penghuni = p.id_penghuni
        WHERE p.id_penghuni = $1
    ", [$_GET['edit_penghuni']]);
    $edit_penghuni = pg_fetch_assoc($r) ?: null;
}

$opt_kamar_tersedia = pg_fetch_all(pg_query($conn, "
    SELECT v.id_kamar, v.no_kamar, v.tipe_kamar, v.harga_sewa_bulanan
    FROM v_kamar_lengkap v
    WHERE v.status_kamar = 'Tersedia'
      AND NOT EXISTS (SELECT 1 FROM kontrak_sewa ks WHERE ks.id_kamar = v.id_kamar AND ks.status_kontrak = 'Aktif')
    ORDER BY v.no_kamar
")) ?: [];

$list_penghuni = pg_fetch_all(pg_query($conn, "
    SELECT p.*,
        k.no_kamar,
        pm.nim, pm.nama_kampus,
        pp.nama_perusahaan, pp.jabatan,
        CASE WHEN pm.id_penghuni IS NOT NULL THEN 'Mahasiswa'
             WHEN pp.id_penghuni IS NOT NULL THEN 'Pekerja'
             ELSE 'Belum Diisi' END AS kategori
    FROM penghuni p
    LEFT JOIN penghuni_mahasiswa pm ON pm.id_penghuni = p.id_penghuni
    LEFT JOIN penghuni_pekerja pp ON pp.id_penghuni = p.id_penghuni
    LEFT JOIN kontrak_sewa ks ON ks.id_penghuni = p.id_penghuni AND ks.status_kontrak = 'Aktif'
    LEFT JOIN kamar k ON k.id_kamar = ks.id_kamar
    ORDER BY p.id_penghuni
")) ?: [];

$list_mhs = pg_fetch_all(pg_query($conn, "
    SELECT pm.*, p.nama_lengkap
    FROM penghuni_mahasiswa pm
    JOIN penghuni p ON p.id_penghuni = pm.id_penghuni
    ORDER BY pm.id_penghuni
")) ?: [];

$list_pkj = pg_fetch_all(pg_query($conn, "
    SELECT pp.*, p.nama_lengkap
    FROM penghuni_pekerja pp
    JOIN penghuni p ON p.id_penghuni = pp.id_penghuni
    ORDER BY pp.id_penghuni
")) ?: [];

$cur_jenis = $edit_penghuni['jenis_penghuni'] ?? '';
?>

<div class="sub-tabs">
    <a href="?tab=penghuni&sub=semua" class="sub-tab-link <?= $sub === 'semua' ? 'active' : '' ?>">
        Semua Penghuni <span class="sub-tab-count"><?= count($list_penghuni) ?></span>
    </a>
    <a href="?tab=penghuni&sub=mahasiswa" class="sub-tab-link <?= $sub === 'mahasiswa' ? 'active' : '' ?>">
        Mahasiswa <span class="sub-tab-count"><?= count($list_mhs) ?></span>
    </a>
    <a href="?tab=penghuni&sub=pekerja" class="sub-tab-link <?= $sub === 'pekerja' ? 'active' : '' ?>">
        Pekerja <span class="sub-tab-count"><?= count($list_pkj) ?></span>
    </a>
</div>

<?php if ($sub === 'semua'): ?>
<div class="card">
    <div class="card-header">
        <h3 class="card-title">Daftar Penghuni (<?= count($list_penghuni) ?>)</h3>
        <button type="button" class="btn btn-add" onclick="openModal('modal-penghuni')">+ Tambah Penghuni</button>
    </div>
    <div class="table-wrap">
        <table>
            <thead>
                <tr>
                    <th>No</th>
                    <th>Nama Lengkap</th>
                    <th>Kamar Aktif</th>
                    <th>Kategori &amp; Detail</th>
                    <th>No HP</th>
                    <th>Wali (No HP)</th>
                    <th>Aksi</th>
                </tr>
            </thead>
            <tbody>
                <?php if (!$list_penghuni): ?>
                    <tr><td colspan="7" class="empty-state">Belum ada data penghuni.</td></tr>
                <?php else: foreach ($list_penghuni as $i => $r): ?>
                    <tr>
                        <td><?= $i + 1 ?></td>
                        <td><strong><?= h($r['nama_lengkap']) ?></strong><br><small><?= h($r['alamat_ktp']) ?></small></td>
                        <td>
                            <?php if ($r['no_kamar']): ?>
                                <span class="badge badge-green">Kamar <?= h($r['no_kamar']) ?></span>
                            <?php else: ?>
                                <span class="badge badge-red">Belum Ada Kamar</span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <span class="badge badge-blue"><?= h($r['kategori']) ?></span>
                            <?php if ($r['kategori'] === 'Mahasiswa'): ?>
                                <br><small><?= h($r['nama_kampus']) ?> (<?= h($r['nim']) ?>)</small>
                            <?php elseif ($r['kategori'] === 'Pekerja'): ?>
                                <br><small><?= h($r['nama_perusahaan']) ?> &middot; <?= h($r['jabatan']) ?></small>
                            <?php endif; ?>
                        </td>
                        <td><?= h($r['no_hp']) ?><br><small>KTP: <?= h($r['no_ktp']) ?></small></td>
                        <td><?= h($r['nama_wali']) ?><br><small><?= h($r['no_hp_wali']) ?></small></td>
                        <td class="actions-cell">
                            <a href="?tab=penghuni&sub=semua&edit_penghuni=<?= urlencode($r['id_penghuni']) ?>" class="btn btn-sm btn-edit">Edit</a>
                            <a href="?tab=penghuni&sub=semua&del_penghuni=<?= urlencode($r['id_penghuni']) ?>" class="btn btn-sm btn-danger" data-confirm="Hapus penghuni <?= h($r['nama_lengkap']) ?>?">Hapus</a>
                        </td>
                    </tr>
                <?php endforeach; endif; ?>
            </tbody>
        </table>
    </div>
</div>

<div id="modal-penghuni" class="modal-backdrop <?= $edit_penghuni ? 'open' : '' ?>" <?= $edit_penghuni ? 'data-cancel-url="?tab=penghuni&sub=semua"' : '' ?> onclick="if (event.target === this) closeModal('modal-penghuni', <?= $edit_penghuni ? '\'?tab=penghuni&sub=semua\'' : 'null' ?>)">
    <div class="modal-dialog">
        <div class="modal-header">
            <h3 class="modal-title"><?= $edit_penghuni ? 'Edit Penghuni (' . h($edit_penghuni['nama_lengkap']) . ')' : 'Tambah Penghuni Kos' ?></h3>
            <button type="button" class="modal-close" onclick="closeModal('modal-penghuni', <?= $edit_penghuni ? '\'?tab=penghuni&sub=semua\'' : 'null' ?>)">&times;</button>
        </div>
        <div class="modal-body">
            <?php if (!$edit_penghuni && !$opt_kamar_tersedia): ?>
                <div class="alert alert-err" style="margin-bottom: 12px;">
                    Tidak ada kamar berstatus <strong>Tersedia</strong> saat ini. Penghuni baru hanya dapat ditambahkan jika ada kamar kosong.
                </div>
            <?php endif; ?>

            <form method="POST" action="?tab=penghuni&sub=semua">
                <input type="hidden" name="mode_penghuni" value="<?= $edit_penghuni ? 'edit' : 'add' ?>">
                <?php if ($edit_penghuni): ?>
                    <input type="hidden" name="id_penghuni" value="<?= h($edit_penghuni['id_penghuni']) ?>">
                <?php endif; ?>

                <div class="form-grid">
                    <div class="form-group">
                        <label>Nama Lengkap</label>
                        <input type="text" name="nama_lengkap" maxlength="100" required value="<?= h($edit_penghuni['nama_lengkap'] ?? '') ?>">
                    </div>
                    <div class="form-group">
                        <label>No HP</label>
                        <input type="text" name="no_hp" maxlength="15" required value="<?= h($edit_penghuni['no_hp'] ?? '') ?>">
                    </div>
                    <div class="form-group">
                        <label>No KTP</label>
                        <input type="text" name="no_ktp" maxlength="20" required value="<?= h($edit_penghuni['no_ktp'] ?? '') ?>">
                    </div>
                    <div class="form-group form-group-full">
                        <label>Alamat KTP</label>
                        <textarea name="alamat_ktp" maxlength="200" rows="2" required><?= h($edit_penghuni['alamat_ktp'] ?? '') ?></textarea>
                    </div>
                    <div class="form-group">
                        <label>Nama Wali</label>
                        <input type="text" name="nama_wali" maxlength="100" required value="<?= h($edit_penghuni['nama_wali'] ?? '') ?>">
                    </div>
                    <div class="form-group">
                        <label>No HP Wali</label>
                        <input type="text" name="no_hp_wali" maxlength="15" required value="<?= h($edit_penghuni['no_hp_wali'] ?? '') ?>">
                    </div>
                    <div class="form-group">
                        <label>Jenis Penghuni</label>
                        <select name="jenis_penghuni" id="jenis_penghuni" required>
                            <option value="">-- Pilih Jenis Penghuni --</option>
                            <option value="Mahasiswa" <?= $cur_jenis === 'Mahasiswa' ? 'selected' : '' ?>>Mahasiswa</option>
                            <option value="Pekerja" <?= $cur_jenis === 'Pekerja' ? 'selected' : '' ?>>Pekerja</option>
                        </select>
                    </div>
                    <div class="form-group field-mhs" style="display: <?= $cur_jenis === 'Mahasiswa' ? 'flex' : 'none' ?>;">
                        <label>NIM</label>
                        <input type="text" name="nim" id="input_nim" maxlength="15" value="<?= h($edit_penghuni['nim'] ?? '') ?>" placeholder="Contoh: M0403251001">
                    </div>
                    <div class="form-group field-mhs" style="display: <?= $cur_jenis === 'Mahasiswa' ? 'flex' : 'none' ?>;">
                        <label>Nama Kampus</label>
                        <input type="text" name="nama_kampus" id="input_kampus" maxlength="100" value="<?= h($edit_penghuni['nama_kampus'] ?? '') ?>" placeholder="Contoh: IPB University">
                    </div>
                    <div class="form-group field-pkj" style="display: <?= $cur_jenis === 'Pekerja' ? 'flex' : 'none' ?>;">
                        <label>Nama Perusahaan</label>
                        <input type="text" name="nama_perusahaan" id="input_perusahaan" maxlength="100" value="<?= h($edit_penghuni['nama_perusahaan'] ?? '') ?>" placeholder="Contoh: PT ...">
                    </div>
                    <div class="form-group field-pkj" style="display: <?= $cur_jenis === 'Pekerja' ? 'flex' : 'none' ?>;">
                        <label>Jabatan</label>
                        <input type="text" name="jabatan" id="input_jabatan" maxlength="100" value="<?= h($edit_penghuni['jabatan'] ?? '') ?>" placeholder="Contoh: Staf Administrasi">
                    </div>
                    <?php if (!$edit_penghuni): ?>
                        <div class="form-group">
                            <label>Pilih Kamar Tersedia</label>
                            <select name="id_kamar" required>
                                <option value="">-- Pilih Kamar --</option>
                                <?php foreach ($opt_kamar_tersedia as $km): ?>
                                    <option value="<?= h($km['id_kamar']) ?>">
                                        <?= h($km['no_kamar']) ?> (<?= h($km['tipe_kamar']) ?> - <?= h(format_rupiah($km['harga_sewa_bulanan'])) ?>/bln)
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="form-group">
                            <label>Tanggal Mulai Sewa</label>
                            <input type="date" name="tanggal_mulai" required value="<?= date('Y-m-d') ?>">
                        </div>
                        <div class="form-group">
                            <label>Durasi Sewa (Bulan)</label>
                            <input type="number" name="durasi_bulan" min="1" required value="6">
                        </div>
                    <?php endif; ?>
                </div>

                <div class="form-actions">
                    <button type="submit" name="save_penghuni" class="btn btn-primary" <?= (!$edit_penghuni && !$opt_kamar_tersedia) ? 'disabled' : '' ?>>
                        <?= $edit_penghuni ? 'Simpan Perubahan' : 'Simpan Penghuni & Kontrak' ?>
                    </button>
                    <button type="button" class="btn btn-secondary" onclick="closeModal('modal-penghuni', <?= $edit_penghuni ? '\'?tab=penghuni&sub=semua\'' : 'null' ?>)">Batal</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
(function () {
    var sel = document.getElementById('jenis_penghuni');
    var mhsFields = document.querySelectorAll('.field-mhs');
    var pkjFields = document.querySelectorAll('.field-pkj');
    var inputNim = document.getElementById('input_nim');
    var inputKampus = document.getElementById('input_kampus');
    var inputPerusahaan = document.getElementById('input_perusahaan');
    var inputJabatan = document.getElementById('input_jabatan');

    function syncJenis() {
        var val = sel.value;
        mhsFields.forEach(function (el) { el.style.display = val === 'Mahasiswa' ? 'flex' : 'none'; });
        pkjFields.forEach(function (el) { el.style.display = val === 'Pekerja' ? 'flex' : 'none'; });
        inputNim.required = (val === 'Mahasiswa');
        inputKampus.required = (val === 'Mahasiswa');
        inputPerusahaan.required = (val === 'Pekerja');
        inputJabatan.required = (val === 'Pekerja');
    }

    sel.addEventListener('change', syncJenis);
    syncJenis();
})();
</script>

<?php elseif ($sub === 'mahasiswa'): ?>
    <div class="card">
        <div class="card-header">
            <h3 class="card-title">Daftar Mahasiswa (<?= count($list_mhs) ?>)</h3>
        </div>
        <div class="table-wrap">
            <table>
                <thead><tr><th>No</th><th>Nama</th><th>NIM</th><th>Kampus</th></tr></thead>
                <tbody>
                    <?php if (!$list_mhs): ?>
                        <tr><td colspan="4" class="empty-state">Belum ada data mahasiswa.</td></tr>
                    <?php else: foreach ($list_mhs as $i => $r): ?>
                        <tr>
                            <td><?= $i + 1 ?></td>
                            <td><strong><?= h($r['nama_lengkap']) ?></strong></td>
                            <td><?= h($r['nim']) ?></td>
                            <td><?= h($r['nama_kampus']) ?></td>
                        </tr>
                    <?php endforeach; endif; ?>
                </tbody>
            </table>
        </div>
    </div>

<?php elseif ($sub === 'pekerja'): ?>
    <div class="card">
        <div class="card-header">
            <h3 class="card-title">Daftar Pekerja (<?= count($list_pkj) ?>)</h3>
        </div>
        <div class="table-wrap">
            <table>
                <thead><tr><th>No</th><th>Nama</th><th>Perusahaan</th><th>Jabatan</th></tr></thead>
                <tbody>
                    <?php if (!$list_pkj): ?>
                        <tr><td colspan="4" class="empty-state">Belum ada data pekerja.</td></tr>
                    <?php else: foreach ($list_pkj as $i => $r): ?>
                        <tr>
                            <td><?= $i + 1 ?></td>
                            <td><strong><?= h($r['nama_lengkap']) ?></strong></td>
                            <td><?= h($r['nama_perusahaan']) ?></td>
                            <td><?= h($r['jabatan']) ?></td>
                        </tr>
                    <?php endforeach; endif; ?>
                </tbody>
            </table>
        </div>
    </div>
<?php endif; ?>
