<?php
$sub = $_GET['sub'] ?? 'laporan';
if (isset($_POST['save_penanganan']) || isset($_GET['edit_penanganan']) || isset($_GET['del_penanganan'])) $sub = 'penanganan';
if (!in_array($sub, ['laporan', 'penanganan'], true)) $sub = 'laporan';

// === CRUD LAPORAN KERUSAKAN ===
if (isset($_POST['save_laporan'])) {
    $is_edit = $_POST['mode_laporan'] === 'edit';
    $id_kamar = trim($_POST['id_kamar']);
    $kode_barang = trim($_POST['kode_barang'] ?? '');
    $kode_barang_param = $kode_barang === '' ? null : $kode_barang;
    $tanggal_lapor = $_POST['tanggal_lapor'];
    $deskripsi = trim($_POST['deskripsi_kerusakan']);
    $status_perbaikan = $_POST['status_perbaikan'] ?? 'Pending';

    if ($id_kamar !== '' && $tanggal_lapor !== '' && $deskripsi !== '') {
        if ($is_edit) {
            $no_laporan = trim($_POST['no_laporan']);
            $res = pg_query_params(
                $conn,
                "UPDATE laporan_kerusakan SET kode_barang=$1, tanggal_lapor=$2, deskripsi_kerusakan=$3, status_perbaikan=$4 WHERE id_kamar=$5 AND no_laporan=$6",
                [$kode_barang_param, $tanggal_lapor, $deskripsi, $status_perbaikan, $id_kamar, $no_laporan]
            );
            $res ? set_flash("Laporan $no_laporan berhasil diperbarui.") : set_flash("Gagal memperbarui laporan: " . friendly_db_error($conn), 'err');
        } else {
            // Trigger otomatis generate no_laporan & ubah kondisi_barang jadi 'Rusak' jika kode_barang diisi
            $res = pg_query_params(
                $conn,
                "INSERT INTO laporan_kerusakan (id_kamar, kode_barang, tanggal_lapor, deskripsi_kerusakan, status_perbaikan) VALUES ($1,$2,$3,$4,'Pending') RETURNING no_laporan",
                [$id_kamar, $kode_barang_param, $tanggal_lapor, $deskripsi]
            );
            if ($res) {
                $row_lp = pg_fetch_assoc($res);
                set_flash("Laporan {$row_lp['no_laporan']} berhasil ditambahkan.");
            } else {
                set_flash("Gagal menambahkan laporan: " . friendly_db_error($conn), 'err');
            }
        }
    } else {
        set_flash("Semua kolom wajib laporan kerusakan harus diisi.", 'err');
    }
}

if (isset($_GET['del_lap_kamar'], $_GET['del_lap_no'])) {
    $id_km = $_GET['del_lap_kamar'];
    $no_lp = $_GET['del_lap_no'];
    $cek_pn = pg_fetch_assoc(pg_query_params($conn, "SELECT COUNT(*) AS cnt FROM penanganan_kerusakan WHERE id_kamar = $1 AND no_laporan = $2", [$id_km, $no_lp]));
    if ((int)$cek_pn['cnt'] > 0) {
        set_flash("Laporan $no_lp tidak bisa dihapus karena sudah memiliki riwayat penanganan.", 'err');
    } else {
        $res = pg_query_params($conn, "DELETE FROM laporan_kerusakan WHERE id_kamar = $1 AND no_laporan = $2", [$id_km, $no_lp]);
        $res ? set_flash("Laporan kerusakan berhasil dihapus.") : set_flash("Gagal menghapus laporan: " . friendly_db_error($conn), 'err');
    }
}

$edit_laporan = null;
if (isset($_GET['edit_lap_kamar'], $_GET['edit_lap_no'])) {
    $r = pg_query_params(
        $conn,
        "SELECT lk.*, k.no_kamar FROM laporan_kerusakan lk JOIN kamar k ON k.id_kamar = lk.id_kamar WHERE lk.id_kamar = $1 AND lk.no_laporan = $2",
        [$_GET['edit_lap_kamar'], $_GET['edit_lap_no']]
    );
    $edit_laporan = pg_fetch_assoc($r) ?: null;
}

// === CRUD PENANGANAN KERUSAKAN ===
if (isset($_POST['save_penanganan'])) {
    $is_edit = $_POST['mode_penanganan'] === 'edit';
    $laporan_key = trim($_POST['laporan_key']);
    $parts = explode('|', $laporan_key);
    $id_kamar = $parts[0] ?? '';
    $no_laporan = $parts[1] ?? '';
    $id_tukang = trim($_POST['id_tukang']);
    $id_staf = trim($_POST['id_staf']);
    $tanggal_perbaikan = $_POST['tanggal_perbaikan'];
    $biaya_perbaikan = $_POST['biaya_perbaikan'];
    $sumber_dana = $_POST['sumber_dana'];
    $status_hasil = $_POST['status_hasil'] ?? 'Selesai';

    if ($id_kamar !== '' && $no_laporan !== '' && $id_tukang !== '' && $id_staf !== '' && $tanggal_perbaikan !== '' && is_numeric($biaya_perbaikan) && $biaya_perbaikan >= 0) {
        $id_penanganan = $is_edit ? trim($_POST['id_penanganan']) : '';
        $cek_dup = pg_fetch_assoc(pg_query_params(
            $conn,
            "SELECT COUNT(*) AS cnt FROM penanganan_kerusakan WHERE id_kamar = $1 AND no_laporan = $2 AND id_penanganan <> $3",
            [$id_kamar, $no_laporan, $id_penanganan]
        ));

        if ((int)$cek_dup['cnt'] > 0) {
            set_flash("Laporan $no_laporan sudah memiliki data penanganan.", 'err');
        } else {
            if ($is_edit) {
                $res = pg_query_params(
                    $conn,
                    "UPDATE penanganan_kerusakan SET id_kamar=$1, no_laporan=$2, id_tukang=$3, id_staf=$4, tanggal_perbaikan=$5, biaya_perbaikan=$6, sumber_dana=$7, status_hasil=$8 WHERE id_penanganan=$9",
                    [$id_kamar, $no_laporan, $id_tukang, $id_staf, $tanggal_perbaikan, $biaya_perbaikan, $sumber_dana, $status_hasil, $id_penanganan]
                );
                $res ? set_flash("Penanganan $id_penanganan berhasil diperbarui.") : set_flash("Gagal memperbarui penanganan: " . friendly_db_error($conn), 'err');
            } else {
                // Trigger trg_sinkron_penanganan otomatis menyinkronkan laporan_kerusakan & inventaris_kamar
                $res = pg_query_params(
                    $conn,
                    "INSERT INTO penanganan_kerusakan (id_kamar, no_laporan, id_tukang, id_staf, tanggal_perbaikan, biaya_perbaikan, sumber_dana, status_hasil) VALUES ($1,$2,$3,$4,$5,$6,$7,$8) RETURNING id_penanganan",
                    [$id_kamar, $no_laporan, $id_tukang, $id_staf, $tanggal_perbaikan, $biaya_perbaikan, $sumber_dana, $status_hasil]
                );
                if ($res) {
                    $row_pn = pg_fetch_assoc($res);
                    set_flash("Penanganan {$row_pn['id_penanganan']} berhasil disimpan dan status laporan + inventaris tersinkron.");
                } else {
                    set_flash("Gagal menyimpan penanganan: " . friendly_db_error($conn), 'err');
                }
            }
        }
    } else {
        set_flash("Input penanganan tidak valid. Pastikan biaya >= 0.", 'err');
    }
}

if (isset($_GET['del_penanganan'])) {
    $id_del = $_GET['del_penanganan'];
    $old = pg_fetch_assoc(pg_query_params($conn, "SELECT id_kamar, no_laporan FROM penanganan_kerusakan WHERE id_penanganan = $1", [$id_del]));
    pg_query($conn, "BEGIN");
    $res = pg_query_params($conn, "DELETE FROM penanganan_kerusakan WHERE id_penanganan = $1", [$id_del]);
    if ($res) {
        if ($old) {
            pg_query_params(
                $conn,
                "UPDATE laporan_kerusakan SET status_perbaikan = 'Pending' WHERE id_kamar = $1 AND no_laporan = $2",
                [$old['id_kamar'], $old['no_laporan']]
            );
        }
        pg_query($conn, "COMMIT");
        set_flash("Penanganan $id_del dihapus dan status laporan dikembalikan ke Pending.");
    } else {
        $err = friendly_db_error($conn);
        pg_query($conn, "ROLLBACK");
        set_flash("Gagal menghapus penanganan: " . $err, 'err');
    }
}

$edit_penanganan = null;
if (isset($_GET['edit_penanganan'])) {
    $r = pg_query_params($conn, "SELECT * FROM penanganan_kerusakan WHERE id_penanganan = $1", [$_GET['edit_penanganan']]);
    $edit_penanganan = pg_fetch_assoc($r) ?: null;
}

$ringkasan_perbaikan = pg_fetch_assoc(pg_query($conn, "
    SELECT
        (SELECT COUNT(*) FROM kamar) AS total_kamar,
        (SELECT COUNT(DISTINCT id_kamar) FROM laporan_kerusakan WHERE status_perbaikan <> 'Selesai') AS kamar_perbaikan
"));
$kamar_aman = max(0, (int)$ringkasan_perbaikan['total_kamar'] - (int)$ringkasan_perbaikan['kamar_perbaikan']);

$opt_kamar = pg_fetch_all(pg_query($conn, "SELECT id_kamar, no_kamar FROM kamar ORDER BY no_kamar")) ?: [];
$opt_barang = pg_fetch_all(pg_query($conn, "SELECT kode_barang, nama_barang FROM master_barang ORDER BY kode_barang")) ?: [];
$opt_tukang = pg_fetch_all(pg_query($conn, "SELECT id_tukang, nama_tukang, tipe_tukang FROM tukang ORDER BY nama_tukang")) ?: [];
$opt_staf = pg_fetch_all(pg_query($conn, "SELECT id_staf, nama_staf, peran_staf FROM staf_operasional ORDER BY nama_staf")) ?: [];

$list_laporan = pg_fetch_all(pg_query($conn, "
    SELECT lk.*, k.no_kamar, mb.nama_barang,
           EXISTS (SELECT 1 FROM penanganan_kerusakan pk WHERE pk.id_kamar = lk.id_kamar AND pk.no_laporan = lk.no_laporan) AS sudah_ditangani
    FROM laporan_kerusakan lk
    JOIN kamar k ON k.id_kamar = lk.id_kamar
    LEFT JOIN master_barang mb ON mb.kode_barang = lk.kode_barang
    ORDER BY lk.tanggal_lapor DESC, lk.no_laporan DESC
")) ?: [];

$opt_laporan_penanganan = array_filter($list_laporan, function ($lp) use ($edit_penanganan) {
    if ($edit_penanganan && $edit_penanganan['id_kamar'] === $lp['id_kamar'] && $edit_penanganan['no_laporan'] === $lp['no_laporan']) {
        return true;
    }
    return $lp['sudah_ditangani'] === 'f' && $lp['status_perbaikan'] !== 'Selesai';
});

$list_penanganan = pg_fetch_all(pg_query($conn, "
    SELECT pk.*, k.no_kamar, t.nama_tukang, s.nama_staf
    FROM penanganan_kerusakan pk
    JOIN kamar k ON k.id_kamar = pk.id_kamar
    JOIN tukang t ON t.id_tukang = pk.id_tukang
    JOIN staf_operasional s ON s.id_staf = pk.id_staf
    ORDER BY pk.tanggal_perbaikan DESC
")) ?: [];
?>

<div class="kpi-grid" style="margin-bottom: 18px;">
    <div class="kpi-card">
        <div class="kpi-label">Total Kamar</div>
        <div class="kpi-value"><?= h($ringkasan_perbaikan['total_kamar']) ?></div>
        <div class="kpi-sub">Seluruh unit kamar kos</div>
    </div>
    <div class="kpi-card">
        <div class="kpi-label">Kamar Sedang Diperbaiki / Pending</div>
        <div class="kpi-value"><?= h($ringkasan_perbaikan['kamar_perbaikan']) ?></div>
        <div class="kpi-sub">Laporan dengan status belum selesai</div>
    </div>
    <div class="kpi-card">
        <div class="kpi-label">Kamar Tidak Diperbaiki (Aman)</div>
        <div class="kpi-value"><?= h($kamar_aman) ?></div>
        <div class="kpi-sub"><?= h($ringkasan_perbaikan['total_kamar']) ?> - <?= h($ringkasan_perbaikan['kamar_perbaikan']) ?> = <?= h($kamar_aman) ?> kamar aman</div>
    </div>
</div>

<div class="sub-tabs">
    <a href="?tab=kerusakan&sub=laporan" class="sub-tab-link <?= $sub === 'laporan' ? 'active' : '' ?>">
        Laporan Kerusakan <span class="sub-tab-count"><?= count($list_laporan) ?></span>
    </a>
    <a href="?tab=kerusakan&sub=penanganan" class="sub-tab-link <?= $sub === 'penanganan' ? 'active' : '' ?>">
        Penanganan Kerusakan <span class="sub-tab-count"><?= count($list_penanganan) ?></span>
    </a>
</div>

<?php if ($sub === 'laporan'): ?>
<div class="card">
    <div class="card-header">
        <h3 class="card-title">Daftar Laporan Kerusakan (<?= count($list_laporan) ?>)</h3>
        <button type="button" class="btn btn-add" onclick="openModal('modal-laporan')">+ Tambah Laporan</button>
    </div>
    <div class="table-wrap">
        <table>
            <thead>
                <tr>
                    <th>No</th>
                    <th>Kamar</th>
                    <th>Barang</th>
                    <th>Tanggal Lapor</th>
                    <th>Deskripsi Kerusakan</th>
                    <th>Status</th>
                    <th>Aksi</th>
                </tr>
            </thead>
            <tbody>
                <?php if (!$list_laporan): ?>
                    <tr><td colspan="7" class="empty-state">Belum ada laporan kerusakan.</td></tr>
                <?php else: foreach ($list_laporan as $i => $r): ?>
                    <tr>
                        <td><?= $i + 1 ?></td>
                        <td><strong><?= h($r['no_kamar']) ?></strong></td>
                        <td><?= $r['nama_barang'] ? h($r['nama_barang']) : '<small>Umum</small>' ?></td>
                        <td><?= h($r['tanggal_lapor']) ?></td>
                        <td><?= h($r['deskripsi_kerusakan']) ?></td>
                        <td><span class="badge <?= badge_class($r['status_perbaikan']) ?>"><?= h($r['status_perbaikan']) ?></span></td>
                        <td class="actions-cell">
                            <a href="?tab=kerusakan&sub=laporan&edit_lap_kamar=<?= urlencode($r['id_kamar']) ?>&edit_lap_no=<?= urlencode($r['no_laporan']) ?>" class="btn btn-sm btn-edit">Edit</a>
                            <a href="?tab=kerusakan&sub=laporan&del_lap_kamar=<?= urlencode($r['id_kamar']) ?>&del_lap_no=<?= urlencode($r['no_laporan']) ?>" class="btn btn-sm btn-danger" data-confirm="Hapus laporan kerusakan kamar <?= h($r['no_kamar']) ?>?">Hapus</a>
                        </td>
                    </tr>
                <?php endforeach; endif; ?>
            </tbody>
        </table>
    </div>
</div>

<div id="modal-laporan" class="modal-backdrop <?= $edit_laporan ? 'open' : '' ?>" <?= $edit_laporan ? 'data-cancel-url="?tab=kerusakan&sub=laporan"' : '' ?> onclick="if (event.target === this) closeModal('modal-laporan', <?= $edit_laporan ? '\'?tab=kerusakan&sub=laporan\'' : 'null' ?>)">
    <div class="modal-dialog">
        <div class="modal-header">
            <h3 class="modal-title"><?= $edit_laporan ? 'Edit Laporan Kerusakan (' . h($edit_laporan['no_laporan']) . ')' : 'Tambah Laporan Kerusakan' ?></h3>
            <button type="button" class="modal-close" onclick="closeModal('modal-laporan', <?= $edit_laporan ? '\'?tab=kerusakan&sub=laporan\'' : 'null' ?>)">&times;</button>
        </div>
        <div class="modal-body">
            <form method="POST" action="?tab=kerusakan&sub=laporan">
                <input type="hidden" name="mode_laporan" value="<?= $edit_laporan ? 'edit' : 'add' ?>">
                <?php if ($edit_laporan): ?>
                    <input type="hidden" name="no_laporan" value="<?= h($edit_laporan['no_laporan']) ?>">
                <?php endif; ?>
                <div class="form-grid">
                    <div class="form-group">
                        <label>Kamar</label>
                        <?php if ($edit_laporan): ?>
                            <input type="hidden" name="id_kamar" value="<?= h($edit_laporan['id_kamar']) ?>">
                            <input type="text" value="Kamar <?= h($edit_laporan['no_kamar']) ?>" readonly>
                        <?php else: ?>
                            <select name="id_kamar" required>
                                <option value="">-- Pilih Kamar --</option>
                                <?php foreach ($opt_kamar as $km): ?>
                                    <option value="<?= h($km['id_kamar']) ?>"><?= h($km['no_kamar']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        <?php endif; ?>
                    </div>
                    <div class="form-group">
                        <label>Barang Inventaris (Opsional)</label>
                        <select name="kode_barang">
                            <option value="">-- Kerusakan Umum / Non-Inventaris --</option>
                            <?php foreach ($opt_barang as $b): ?>
                                <option value="<?= h($b['kode_barang']) ?>" <?= ($edit_laporan['kode_barang'] ?? '') === $b['kode_barang'] ? 'selected' : '' ?>>
                                    <?= h($b['nama_barang']) ?> (<?= h($b['kode_barang']) ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <label>Tanggal Lapor</label>
                        <input type="date" name="tanggal_lapor" required value="<?= h($edit_laporan['tanggal_lapor'] ?? date('Y-m-d')) ?>">
                    </div>
                    <?php if ($edit_laporan): ?>
                        <div class="form-group">
                            <label>Status Perbaikan</label>
                            <select name="status_perbaikan" required>
                                <?php foreach (['Pending', 'Dalam Perbaikan', 'Selesai'] as $sp): ?>
                                    <option value="<?= h($sp) ?>" <?= $edit_laporan['status_perbaikan'] === $sp ? 'selected' : '' ?>><?= h($sp) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    <?php endif; ?>
                    <div class="form-group form-group-full">
                        <label>Deskripsi Kerusakan</label>
                        <textarea name="deskripsi_kerusakan" maxlength="200" rows="2" required><?= h($edit_laporan['deskripsi_kerusakan'] ?? '') ?></textarea>
                    </div>
                </div>
                <div class="form-actions">
                    <button type="submit" name="save_laporan" class="btn btn-primary"><?= $edit_laporan ? 'Simpan Perubahan' : 'Tambah Laporan' ?></button>
                    <button type="button" class="btn btn-secondary" onclick="closeModal('modal-laporan', <?= $edit_laporan ? '\'?tab=kerusakan&sub=laporan\'' : 'null' ?>)">Batal</button>
                </div>
            </form>
        </div>
    </div>
</div>

<?php elseif ($sub === 'penanganan'): ?>
<div class="card">
    <div class="card-header">
        <h3 class="card-title">Riwayat Penanganan Kerusakan (<?= count($list_penanganan) ?>)</h3>
        <button type="button" class="btn btn-add" onclick="openModal('modal-penanganan')">+ Tambah Penanganan</button>
    </div>
    <div class="table-wrap">
        <table>
            <thead>
                <tr>
                    <th>No</th>
                    <th>Kamar</th>
                    <th>Tukang</th>
                    <th>Staf</th>
                    <th>Tanggal</th>
                    <th>Biaya</th>
                    <th>Sumber Dana</th>
                    <th>Hasil</th>
                    <th>Aksi</th>
                </tr>
            </thead>
            <tbody>
                <?php if (!$list_penanganan): ?>
                    <tr><td colspan="9" class="empty-state">Belum ada data penanganan kerusakan.</td></tr>
                <?php else: foreach ($list_penanganan as $i => $r): ?>
                    <tr>
                        <td><?= $i + 1 ?></td>
                        <td><strong><?= h($r['no_kamar']) ?></strong></td>
                        <td><?= h($r['nama_tukang']) ?></td>
                        <td><?= h($r['nama_staf']) ?></td>
                        <td><?= h($r['tanggal_perbaikan']) ?></td>
                        <td><?= h(format_rupiah($r['biaya_perbaikan'])) ?></td>
                        <td><?= h($r['sumber_dana']) ?></td>
                        <td><span class="badge <?= badge_class($r['status_hasil']) ?>"><?= h($r['status_hasil']) ?></span></td>
                        <td class="actions-cell">
                            <a href="?tab=kerusakan&sub=penanganan&edit_penanganan=<?= urlencode($r['id_penanganan']) ?>" class="btn btn-sm btn-edit">Edit</a>
                            <a href="?tab=kerusakan&sub=penanganan&del_penanganan=<?= urlencode($r['id_penanganan']) ?>" class="btn btn-sm btn-danger" data-confirm="Hapus penanganan kerusakan kamar <?= h($r['no_kamar']) ?>?">Hapus</a>
                        </td>
                    </tr>
                <?php endforeach; endif; ?>
            </tbody>
        </table>
    </div>
</div>

<div id="modal-penanganan" class="modal-backdrop <?= $edit_penanganan ? 'open' : '' ?>" <?= $edit_penanganan ? 'data-cancel-url="?tab=kerusakan&sub=penanganan"' : '' ?> onclick="if (event.target === this) closeModal('modal-penanganan', <?= $edit_penanganan ? '\'?tab=kerusakan&sub=penanganan\'' : 'null' ?>)">
    <div class="modal-dialog">
        <div class="modal-header">
            <h3 class="modal-title"><?= $edit_penanganan ? 'Edit Penanganan (' . h($edit_penanganan['id_penanganan']) . ')' : 'Tambah Penanganan Kerusakan' ?></h3>
            <button type="button" class="modal-close" onclick="closeModal('modal-penanganan', <?= $edit_penanganan ? '\'?tab=kerusakan&sub=penanganan\'' : 'null' ?>)">&times;</button>
        </div>
        <div class="modal-body">
            <form method="POST" action="?tab=kerusakan&sub=penanganan">
                <input type="hidden" name="mode_penanganan" value="<?= $edit_penanganan ? 'edit' : 'add' ?>">
                <?php if ($edit_penanganan): ?>
                    <input type="hidden" name="id_penanganan" value="<?= h($edit_penanganan['id_penanganan']) ?>">
                <?php endif; ?>
                <div class="form-grid">
                    <div class="form-group">
                        <label>Laporan Kerusakan (Belum Ditangani)</label>
                        <?php $cur_lap = $edit_penanganan ? ($edit_penanganan['id_kamar'] . '|' . $edit_penanganan['no_laporan']) : ''; ?>
                        <select name="laporan_key" required>
                            <option value="">-- Pilih Laporan --</option>
                            <?php foreach ($opt_laporan_penanganan as $lp): $val = $lp['id_kamar'] . '|' . $lp['no_laporan']; ?>
                                <option value="<?= h($val) ?>" <?= $cur_lap === $val ? 'selected' : '' ?>>
                                    Kamar <?= h($lp['no_kamar']) ?> - <?= h($lp['no_laporan']) ?> (<?= h($lp['status_perbaikan']) ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <label>Tukang</label>
                        <select name="id_tukang" required>
                            <option value="">-- Pilih Tukang --</option>
                            <?php foreach ($opt_tukang as $tk): ?>
                                <option value="<?= h($tk['id_tukang']) ?>" <?= ($edit_penanganan['id_tukang'] ?? '') === $tk['id_tukang'] ? 'selected' : '' ?>>
                                    <?= h($tk['nama_tukang']) ?> (<?= h($tk['tipe_tukang']) ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <label>Staf Penanggung Jawab</label>
                        <select name="id_staf" required>
                            <option value="">-- Pilih Staf --</option>
                            <?php foreach ($opt_staf as $st): ?>
                                <option value="<?= h($st['id_staf']) ?>" <?= ($edit_penanganan['id_staf'] ?? '') === $st['id_staf'] ? 'selected' : '' ?>>
                                    <?= h($st['nama_staf']) ?> (<?= h($st['peran_staf']) ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <label>Tanggal Perbaikan</label>
                        <input type="date" name="tanggal_perbaikan" required value="<?= h($edit_penanganan['tanggal_perbaikan'] ?? date('Y-m-d')) ?>">
                    </div>
                    <div class="form-group">
                        <label>Biaya Perbaikan (Rp)</label>
                        <input type="number" name="biaya_perbaikan" min="0" step="any" required value="<?= isset($edit_penanganan['biaya_perbaikan']) ? h((float)$edit_penanganan['biaya_perbaikan']) : '0' ?>">
                    </div>
                    <div class="form-group">
                        <label>Sumber Dana</label>
                        <select name="sumber_dana" required>
                            <?php foreach (['Kas Harian Kos', 'Klaim Kantor Pusat'] as $sd): ?>
                                <option value="<?= h($sd) ?>" <?= ($edit_penanganan['sumber_dana'] ?? 'Kas Harian Kos') === $sd ? 'selected' : '' ?>><?= h($sd) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <label>Hasil Perbaikan</label>
                        <select name="status_hasil" required>
                            <option value="Dalam Perbaikan" <?= ($edit_penanganan['status_hasil'] ?? '') === 'Dalam Perbaikan' ? 'selected' : '' ?>>Dalam Perbaikan</option>
                            <option value="Selesai" <?= ($edit_penanganan['status_hasil'] ?? 'Selesai') === 'Selesai' ? 'selected' : '' ?>>Selesai</option>
                        </select>
                    </div>
                </div>
                <div class="form-actions">
                    <button type="submit" name="save_penanganan" class="btn btn-primary"><?= $edit_penanganan ? 'Simpan Perubahan' : 'Tambah Penanganan' ?></button>
                    <button type="button" class="btn btn-secondary" onclick="closeModal('modal-penanganan', <?= $edit_penanganan ? '\'?tab=kerusakan&sub=penanganan\'' : 'null' ?>)">Batal</button>
                </div>
            </form>
        </div>
    </div>
</div>
<?php endif; ?>
