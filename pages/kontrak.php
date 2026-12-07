<?php
$sub = $_GET['sub'] ?? 'kontrak';
if (isset($_POST['save_bayar']) || isset($_GET['edit_bayar_kontrak']) || isset($_GET['del_bayar_kontrak'])) $sub = 'pembayaran';
if (!in_array($sub, ['kontrak', 'pembayaran'], true)) $sub = 'kontrak';

// === CRUD KONTRAK SEWA ===
if (isset($_POST['save_kontrak'])) {
    $is_edit = $_POST['mode_kontrak'] === 'edit';
    $id_penghuni = trim($_POST['id_penghuni']);
    $id_kamar = trim($_POST['id_kamar']);
    $tanggal_mulai = $_POST['tanggal_mulai'];
    $durasi_bulan = (int)$_POST['durasi_bulan'];
    $status_kontrak = $_POST['status_kontrak'] ?? 'Aktif';

    if ($id_penghuni !== '' && $id_kamar !== '' && $tanggal_mulai !== '' && $durasi_bulan > 0) {
        $ok_valid = true;
        $id_kontrak = $is_edit ? trim($_POST['id_kontrak']) : '';

        if ($status_kontrak === 'Aktif') {
            $cek_pg = pg_fetch_assoc(pg_query_params(
                $conn,
                "SELECT COUNT(*) AS cnt FROM kontrak_sewa WHERE id_penghuni = $1 AND status_kontrak = 'Aktif' AND id_kontrak <> $2",
                [$id_penghuni, $id_kontrak]
            ));
            $cek_km = pg_fetch_assoc(pg_query_params(
                $conn,
                "SELECT COUNT(*) AS cnt FROM kontrak_sewa WHERE id_kamar = $1 AND status_kontrak = 'Aktif' AND id_kontrak <> $2",
                [$id_kamar, $id_kontrak]
            ));
            if ((int)$cek_pg['cnt'] > 0) {
                set_flash("Penghuni tersebut sudah memiliki kontrak aktif di kamar lain.", 'err');
                $ok_valid = false;
            } elseif ((int)$cek_km['cnt'] > 0) {
                set_flash("Kamar tersebut sudah terisi oleh kontrak aktif lain.", 'err');
                $ok_valid = false;
            }
        }

        if ($ok_valid) {
            if ($is_edit) {
                $old = pg_fetch_assoc(pg_query_params($conn, "SELECT id_kamar FROM kontrak_sewa WHERE id_kontrak = $1", [$id_kontrak]));
                pg_query($conn, "BEGIN");
                // Set tanggal_selesai = NULL agar trigger menghitung ulang berdasarkan tanggal_mulai + durasi_bulan
                $res = pg_query_params(
                    $conn,
                    "UPDATE kontrak_sewa SET id_penghuni=$1, id_kamar=$2, tanggal_mulai=$3, durasi_bulan=$4, tanggal_selesai=NULL, status_kontrak=$5 WHERE id_kontrak=$6",
                    [$id_penghuni, $id_kamar, $tanggal_mulai, $durasi_bulan, $status_kontrak, $id_kontrak]
                );
                if ($res) {
                    if ($old && $old['id_kamar'] !== $id_kamar) {
                        sync_kamar_status($conn, $old['id_kamar']);
                    }
                    pg_query($conn, "COMMIT");
                    set_flash("Kontrak $id_kontrak berhasil diperbarui (harga & tanggal selesai dihitung otomatis).");
                } else {
                    $err = friendly_db_error($conn);
                    pg_query($conn, "ROLLBACK");
                    set_flash("Gagal memperbarui kontrak: " . $err, 'err');
                }
            } else {
                $res = pg_query_params(
                    $conn,
                    "INSERT INTO kontrak_sewa (id_penghuni, id_kamar, tanggal_mulai, durasi_bulan, status_kontrak) VALUES ($1,$2,$3,$4,$5) RETURNING id_kontrak",
                    [$id_penghuni, $id_kamar, $tanggal_mulai, $durasi_bulan, $status_kontrak]
                );
                if ($res) {
                    $row_new = pg_fetch_assoc($res);
                    set_flash("Kontrak {$row_new['id_kontrak']} berhasil dibuat dan status kamar otomatis terisi.");
                } else {
                    set_flash("Gagal menambahkan kontrak: " . friendly_db_error($conn), 'err');
                }
            }
        }
    } else {
        set_flash("Input kontrak tidak valid. Pastikan durasi sewa > 0 bulan.", 'err');
    }
}

if (isset($_GET['del_kontrak'])) {
    $id_del = $_GET['del_kontrak'];
    $old = pg_fetch_assoc(pg_query_params($conn, "SELECT id_kamar FROM kontrak_sewa WHERE id_kontrak = $1", [$id_del]));
    pg_query($conn, "BEGIN");
    $res = pg_query_params($conn, "DELETE FROM kontrak_sewa WHERE id_kontrak = $1", [$id_del]);
    if ($res) {
        if ($old) sync_kamar_status($conn, $old['id_kamar']);
        pg_query($conn, "COMMIT");
        set_flash("Kontrak $id_del berhasil dihapus dan status kamar disinkronkan.");
    } else {
        $err = friendly_db_error($conn);
        pg_query($conn, "ROLLBACK");
        set_flash("Gagal menghapus kontrak: " . $err, 'err');
    }
}

$edit_kontrak = null;
if (isset($_GET['edit_kontrak'])) {
    $r = pg_query_params($conn, "SELECT * FROM kontrak_sewa WHERE id_kontrak = $1", [$_GET['edit_kontrak']]);
    $edit_kontrak = pg_fetch_assoc($r) ?: null;
}

// === CRUD PEMBAYARAN SEWA ===
if (isset($_POST['save_bayar'])) {
    $is_edit = $_POST['mode_bayar'] === 'edit';
    $id_kontrak = trim($_POST['id_kontrak']);
    $tanggal_bayar = $_POST['tanggal_bayar'];
    $jumlah_bayar = $_POST['jumlah_bayar'];
    $metode_bayar = $_POST['metode_bayar'];
    $catatan_excel = trim($_POST['catatan_excel']);
    $catatan_param = $catatan_excel === '' ? null : $catatan_excel;

    if ($id_kontrak !== '' && $tanggal_bayar !== '' && is_numeric($jumlah_bayar) && $jumlah_bayar > 0) {
        if ($is_edit) {
            $no_cicilan = (int)$_POST['no_cicilan'];
            $res = pg_query_params(
                $conn,
                "UPDATE pembayaran_sewa SET tanggal_bayar=$1, jumlah_bayar=$2, metode_bayar=$3, catatan_excel=$4 WHERE id_kontrak=$5 AND no_cicilan=$6",
                [$tanggal_bayar, $jumlah_bayar, $metode_bayar, $catatan_param, $id_kontrak, $no_cicilan]
            );
            $res ? set_flash("Pembayaran cicilan #$no_cicilan ($id_kontrak) berhasil diperbarui.") : set_flash("Gagal memperbarui pembayaran: " . friendly_db_error($conn), 'err');
        } else {
            // Trigger otomatis mengisi no_cicilan dan status_bayar ('Lunas' / 'Mencicil')
            $res = pg_query_params(
                $conn,
                "INSERT INTO pembayaran_sewa (id_kontrak, tanggal_bayar, jumlah_bayar, metode_bayar, catatan_excel) VALUES ($1,$2,$3,$4,$5) RETURNING no_cicilan, status_bayar",
                [$id_kontrak, $tanggal_bayar, $jumlah_bayar, $metode_bayar, $catatan_param]
            );
            if ($res) {
                $row_b = pg_fetch_assoc($res);
                set_flash("Pembayaran cicilan #{$row_b['no_cicilan']} ($id_kontrak) tercatat dengan status {$row_b['status_bayar']}.");
            } else {
                set_flash("Gagal menambahkan pembayaran: " . friendly_db_error($conn), 'err');
            }
        }
    } else {
        set_flash("Input pembayaran tidak valid. Pastikan nominal > 0.", 'err');
    }
}

if (isset($_GET['del_bayar_kontrak'], $_GET['del_bayar_cicilan'])) {
    $res = pg_query_params(
        $conn,
        "DELETE FROM pembayaran_sewa WHERE id_kontrak = $1 AND no_cicilan = $2",
        [$_GET['del_bayar_kontrak'], (int)$_GET['del_bayar_cicilan']]
    );
    $res ? set_flash("Data pembayaran berhasil dihapus.") : set_flash("Gagal menghapus pembayaran: " . friendly_db_error($conn), 'err');
}

$edit_bayar = null;
if (isset($_GET['edit_bayar_kontrak'], $_GET['edit_bayar_cicilan'])) {
    $r = pg_query_params(
        $conn,
        "SELECT * FROM pembayaran_sewa WHERE id_kontrak = $1 AND no_cicilan = $2",
        [$_GET['edit_bayar_kontrak'], (int)$_GET['edit_bayar_cicilan']]
    );
    $edit_bayar = pg_fetch_assoc($r) ?: null;
}

$cur_pg = $edit_kontrak['id_penghuni'] ?? '';
$cur_km = $edit_kontrak['id_kamar'] ?? '';

$opt_penghuni = pg_fetch_all(pg_query_params($conn, "
    SELECT p.id_penghuni, p.nama_lengkap
    FROM penghuni p
    WHERE p.id_penghuni = $1
       OR NOT EXISTS (SELECT 1 FROM kontrak_sewa ks WHERE ks.id_penghuni = p.id_penghuni AND ks.status_kontrak = 'Aktif')
    ORDER BY p.nama_lengkap
", [$cur_pg])) ?: [];

$opt_kamar = pg_fetch_all(pg_query_params($conn, "
    SELECT v.id_kamar, v.no_kamar, v.tipe_kamar, v.harga_sewa_bulanan, v.status_kamar
    FROM v_kamar_lengkap v
    WHERE v.id_kamar = $1
       OR (v.status_kamar = 'Tersedia' AND NOT EXISTS (SELECT 1 FROM kontrak_sewa ks WHERE ks.id_kamar = v.id_kamar AND ks.status_kontrak = 'Aktif'))
    ORDER BY v.no_kamar
", [$cur_km])) ?: [];

$list_kontrak = pg_fetch_all(pg_query($conn, "
    SELECT ks.*, p.nama_lengkap, k.no_kamar,
           COALESCE(SUM(ps.jumlah_bayar), 0) AS total_dibayar
    FROM kontrak_sewa ks
    JOIN penghuni p ON p.id_penghuni = ks.id_penghuni
    JOIN kamar k ON k.id_kamar = ks.id_kamar
    LEFT JOIN pembayaran_sewa ps ON ps.id_kontrak = ks.id_kontrak
    GROUP BY ks.id_kontrak, p.nama_lengkap, k.no_kamar
    ORDER BY ks.id_kontrak DESC
")) ?: [];

$list_bayar = pg_fetch_all(pg_query($conn, "
    SELECT ps.*, p.nama_lengkap, k.no_kamar
    FROM pembayaran_sewa ps
    JOIN kontrak_sewa ks ON ks.id_kontrak = ps.id_kontrak
    JOIN penghuni p ON p.id_penghuni = ks.id_penghuni
    JOIN kamar k ON k.id_kamar = ks.id_kamar
    ORDER BY ps.tanggal_bayar DESC, ps.id_kontrak, ps.no_cicilan
")) ?: [];
?>

<div class="sub-tabs">
    <a href="?tab=kontrak&sub=kontrak" class="sub-tab-link <?= $sub === 'kontrak' ? 'active' : '' ?>">
        Kontrak Sewa <span class="sub-tab-count"><?= count($list_kontrak) ?></span>
    </a>
    <a href="?tab=kontrak&sub=pembayaran" class="sub-tab-link <?= $sub === 'pembayaran' ? 'active' : '' ?>">
        Pembayaran Sewa <span class="sub-tab-count"><?= count($list_bayar) ?></span>
    </a>
</div>

<?php if ($sub === 'kontrak'): ?>
<div class="card">
    <div class="card-header">
        <h3 class="card-title">Daftar Kontrak Sewa (<?= count($list_kontrak) ?>)</h3>
        <button type="button" class="btn btn-add" onclick="openModal('modal-kontrak')">+ Tambah Kontrak</button>
    </div>
    <div class="table-wrap">
        <table>
            <thead>
                <tr>
                    <th>No</th>
                    <th>Penghuni</th>
                    <th>Kamar</th>
                    <th>Periode</th>
                    <th>Total Harga</th>
                    <th>Dibayar / Sisa</th>
                    <th>Status</th>
                    <th>Aksi</th>
                </tr>
            </thead>
            <tbody>
                <?php if (!$list_kontrak): ?>
                    <tr><td colspan="8" class="empty-state">Belum ada kontrak sewa.</td></tr>
                <?php else: foreach ($list_kontrak as $i => $r):
                    $sisa = max(0, (float)$r['total_harga_sewa'] - (float)$r['total_dibayar']);
                ?>
                    <tr>
                        <td><?= $i + 1 ?></td>
                        <td><strong><?= h($r['nama_lengkap']) ?></strong></td>
                        <td><?= h($r['no_kamar']) ?></td>
                        <td><?= h($r['tanggal_mulai']) ?> s/d <?= h($r['tanggal_selesai']) ?><br><small><?= h($r['durasi_bulan']) ?> Bulan</small></td>
                        <td><?= h(format_rupiah($r['total_harga_sewa'])) ?></td>
                        <td>
                            <?= h(format_rupiah($r['total_dibayar'])) ?>
                            <br><small>Sisa: <?= h(format_rupiah($sisa)) ?></small>
                        </td>
                        <td><span class="badge <?= badge_class($r['status_kontrak']) ?>"><?= h($r['status_kontrak']) ?></span></td>
                        <td class="actions-cell">
                            <a href="?tab=kontrak&sub=kontrak&edit_kontrak=<?= urlencode($r['id_kontrak']) ?>" class="btn btn-sm btn-edit">Edit</a>
                            <a href="?tab=kontrak&sub=kontrak&del_kontrak=<?= urlencode($r['id_kontrak']) ?>" class="btn btn-sm btn-danger" data-confirm="Hapus kontrak sewa <?= h($r['nama_lengkap']) ?>?">Hapus</a>
                        </td>
                    </tr>
                <?php endforeach; endif; ?>
            </tbody>
        </table>
    </div>
</div>

<div id="modal-kontrak" class="modal-backdrop <?= $edit_kontrak ? 'open' : '' ?>" <?= $edit_kontrak ? 'data-cancel-url="?tab=kontrak&sub=kontrak"' : '' ?> onclick="if (event.target === this) closeModal('modal-kontrak', <?= $edit_kontrak ? '\'?tab=kontrak&sub=kontrak\'' : 'null' ?>)">
    <div class="modal-dialog">
        <div class="modal-header">
            <h3 class="modal-title"><?= $edit_kontrak ? 'Edit Kontrak Sewa (' . h($edit_kontrak['id_kontrak']) . ')' : 'Tambah Kontrak Sewa Baru' ?></h3>
            <button type="button" class="modal-close" onclick="closeModal('modal-kontrak', <?= $edit_kontrak ? '\'?tab=kontrak&sub=kontrak\'' : 'null' ?>)">&times;</button>
        </div>
        <div class="modal-body">
            <form method="POST" action="?tab=kontrak&sub=kontrak">
                <input type="hidden" name="mode_kontrak" value="<?= $edit_kontrak ? 'edit' : 'add' ?>">
                <?php if ($edit_kontrak): ?>
                    <input type="hidden" name="id_kontrak" value="<?= h($edit_kontrak['id_kontrak']) ?>">
                <?php endif; ?>
                <div class="form-grid">
                    <div class="form-group">
                        <label>Penghuni</label>
                        <select name="id_penghuni" required>
                            <option value="">-- Pilih Penghuni --</option>
                            <?php foreach ($opt_penghuni as $p): ?>
                                <option value="<?= h($p['id_penghuni']) ?>" <?= ($edit_kontrak['id_penghuni'] ?? '') === $p['id_penghuni'] ? 'selected' : '' ?>>
                                    <?= h($p['nama_lengkap']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <label>Kamar (Tersedia)</label>
                        <select name="id_kamar" required>
                            <option value="">-- Pilih Kamar --</option>
                            <?php foreach ($opt_kamar as $km): ?>
                                <option value="<?= h($km['id_kamar']) ?>" <?= ($edit_kontrak['id_kamar'] ?? '') === $km['id_kamar'] ? 'selected' : '' ?>>
                                    <?= h($km['no_kamar']) ?> (<?= h($km['tipe_kamar']) ?> - <?= h(format_rupiah($km['harga_sewa_bulanan'])) ?>/bln)
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <label>Tanggal Mulai</label>
                        <input type="date" name="tanggal_mulai" required value="<?= h($edit_kontrak['tanggal_mulai'] ?? date('Y-m-d')) ?>">
                    </div>
                    <div class="form-group">
                        <label>Durasi (Bulan)</label>
                        <input type="number" name="durasi_bulan" min="1" required value="<?= h($edit_kontrak['durasi_bulan'] ?? '6') ?>">
                    </div>
                    <?php if ($edit_kontrak): ?>
                        <div class="form-group">
                            <label>Status Kontrak</label>
                            <select name="status_kontrak" required>
                                <option value="Aktif" <?= $edit_kontrak['status_kontrak'] === 'Aktif' ? 'selected' : '' ?>>Aktif</option>
                                <option value="Selesai" <?= $edit_kontrak['status_kontrak'] === 'Selesai' ? 'selected' : '' ?>>Selesai</option>
                            </select>
                        </div>
                    <?php endif; ?>
                </div>
                <div class="form-actions">
                    <button type="submit" name="save_kontrak" class="btn btn-primary"><?= $edit_kontrak ? 'Simpan Perubahan' : 'Tambah Kontrak' ?></button>
                    <button type="button" class="btn btn-secondary" onclick="closeModal('modal-kontrak', <?= $edit_kontrak ? '\'?tab=kontrak&sub=kontrak\'' : 'null' ?>)">Batal</button>
                </div>
            </form>
        </div>
    </div>
</div>

<?php elseif ($sub === 'pembayaran'): ?>
<div class="card">
    <div class="card-header">
        <h3 class="card-title">Riwayat Pembayaran Sewa (<?= count($list_bayar) ?>)</h3>
        <button type="button" class="btn btn-add" onclick="openModal('modal-bayar')">+ Tambah Pembayaran</button>
    </div>
    <div class="table-wrap">
        <table>
            <thead>
                <tr>
                    <th>No</th>
                    <th>Penghuni &amp; Kamar</th>
                    <th>Cicilan Ke-</th>
                    <th>Tanggal Bayar</th>
                    <th>Nominal</th>
                    <th>Metode</th>
                    <th>Status</th>
                    <th>Keterangan</th>
                    <th>Aksi</th>
                </tr>
            </thead>
            <tbody>
                <?php if (!$list_bayar): ?>
                    <tr><td colspan="9" class="empty-state">Belum ada data pembayaran.</td></tr>
                <?php else: foreach ($list_bayar as $i => $r): ?>
                    <tr>
                        <td><?= $i + 1 ?></td>
                        <td><strong><?= h($r['nama_lengkap']) ?></strong> <small>(<?= h($r['no_kamar']) ?>)</small></td>
                        <td>#<?= h($r['no_cicilan']) ?></td>
                        <td><?= h($r['tanggal_bayar']) ?></td>
                        <td><?= h(format_rupiah($r['jumlah_bayar'])) ?></td>
                        <td><?= h($r['metode_bayar']) ?></td>
                        <td><span class="badge <?= badge_class($r['status_bayar']) ?>"><?= h($r['status_bayar']) ?></span></td>
                        <td><?= h($r['catatan_excel'] ?? '-') ?></td>
                        <td class="actions-cell">
                            <a href="?tab=kontrak&sub=pembayaran&edit_bayar_kontrak=<?= urlencode($r['id_kontrak']) ?>&edit_bayar_cicilan=<?= urlencode($r['no_cicilan']) ?>" class="btn btn-sm btn-edit">Edit</a>
                            <a href="?tab=kontrak&sub=pembayaran&del_bayar_kontrak=<?= urlencode($r['id_kontrak']) ?>&del_bayar_cicilan=<?= urlencode($r['no_cicilan']) ?>" class="btn btn-sm btn-danger" data-confirm="Hapus pembayaran cicilan #<?= h($r['no_cicilan']) ?>?">Hapus</a>
                        </td>
                    </tr>
                <?php endforeach; endif; ?>
            </tbody>
        </table>
    </div>
</div>

<div id="modal-bayar" class="modal-backdrop <?= $edit_bayar ? 'open' : '' ?>" <?= $edit_bayar ? 'data-cancel-url="?tab=kontrak&sub=pembayaran"' : '' ?> onclick="if (event.target === this) closeModal('modal-bayar', <?= $edit_bayar ? '\'?tab=kontrak&sub=pembayaran\'' : 'null' ?>)">
    <div class="modal-dialog">
        <div class="modal-header">
            <h3 class="modal-title"><?= $edit_bayar ? 'Edit Pembayaran (' . h($edit_bayar['id_kontrak']) . ' #' . h($edit_bayar['no_cicilan']) . ')' : 'Tambah Pembayaran Sewa' ?></h3>
            <button type="button" class="modal-close" onclick="closeModal('modal-bayar', <?= $edit_bayar ? '\'?tab=kontrak&sub=pembayaran\'' : 'null' ?>)">&times;</button>
        </div>
        <div class="modal-body">
            <form method="POST" action="?tab=kontrak&sub=pembayaran">
                <input type="hidden" name="mode_bayar" value="<?= $edit_bayar ? 'edit' : 'add' ?>">
                <?php if ($edit_bayar): ?>
                    <input type="hidden" name="no_cicilan" value="<?= h($edit_bayar['no_cicilan']) ?>">
                <?php endif; ?>
                <div class="form-grid">
                    <div class="form-group">
                        <label>Kontrak Sewa</label>
                        <?php if ($edit_bayar): ?>
                            <input type="hidden" name="id_kontrak" value="<?= h($edit_bayar['id_kontrak']) ?>">
                            <input type="text" value="<?= h($edit_bayar['id_kontrak']) ?>" readonly>
                        <?php else: ?>
                            <select name="id_kontrak" required>
                                <option value="">-- Pilih Kontrak --</option>
                                <?php foreach ($list_kontrak as $ks): ?>
                                    <option value="<?= h($ks['id_kontrak']) ?>"><?= h($ks['id_kontrak']) ?> - <?= h($ks['nama_lengkap']) ?> (<?= h($ks['no_kamar']) ?>)</option>
                                <?php endforeach; ?>
                            </select>
                        <?php endif; ?>
                    </div>
                    <div class="form-group">
                        <label>Tanggal Bayar</label>
                        <input type="date" name="tanggal_bayar" required value="<?= h($edit_bayar['tanggal_bayar'] ?? date('Y-m-d')) ?>">
                    </div>
                    <div class="form-group">
                        <label>Nominal Bayar (Rp)</label>
                        <input type="number" name="jumlah_bayar" min="1" step="any" required value="<?= isset($edit_bayar['jumlah_bayar']) ? h((float)$edit_bayar['jumlah_bayar']) : '' ?>">
                    </div>
                    <div class="form-group">
                        <label>Metode Bayar</label>
                        <select name="metode_bayar" required>
                            <?php foreach (['Transfer', 'Tunai', 'QRIS'] as $m): ?>
                                <option value="<?= h($m) ?>" <?= ($edit_bayar['metode_bayar'] ?? 'Transfer') === $m ? 'selected' : '' ?>><?= h($m) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group form-group-wide">
                        <label>Keterangan / Catatan</label>
                        <input type="text" name="catatan_excel" maxlength="200" value="<?= h($edit_bayar['catatan_excel'] ?? '') ?>" placeholder="Opsional">
                    </div>
                </div>
                <div class="form-actions">
                    <button type="submit" name="save_bayar" class="btn btn-primary"><?= $edit_bayar ? 'Simpan Perubahan' : 'Tambah Pembayaran' ?></button>
                    <button type="button" class="btn btn-secondary" onclick="closeModal('modal-bayar', <?= $edit_bayar ? '\'?tab=kontrak&sub=pembayaran\'' : 'null' ?>)">Batal</button>
                </div>
            </form>
        </div>
    </div>
</div>
<?php endif; ?>
