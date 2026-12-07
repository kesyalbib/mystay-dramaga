<?php
$sub = $_GET['sub'] ?? 'kamar';
if (isset($_POST['save_tarif']) || isset($_GET['edit_tarif_lantai'])) $sub = 'tarif';
if (isset($_POST['save_barang']) || isset($_GET['edit_barang']) || isset($_GET['del_barang'])) $sub = 'barang';
if (isset($_POST['save_inv']) || isset($_GET['edit_inv_kamar']) || isset($_GET['del_inv_kamar'])) $sub = 'inventaris';
if (!in_array($sub, ['kamar', 'inventaris', 'barang', 'tarif'], true)) $sub = 'kamar';

// === UPDATE TARIF KAMAR ===
if (isset($_POST['save_tarif'])) {
    $lantai = (int)$_POST['lantai'];
    $tipe_kamar = $_POST['tipe_kamar'];
    $harga = $_POST['harga_sewa_bulanan'];

    if (in_array($lantai, [1, 2], true) && in_array($tipe_kamar, ['AC', 'Non-AC'], true) && is_numeric($harga) && $harga > 0) {
        $res = pg_query_params(
            $conn,
            "UPDATE tarif_kamar SET harga_sewa_bulanan = $1 WHERE lantai = $2 AND tipe_kamar = $3",
            [$harga, $lantai, $tipe_kamar]
        );
        $res ? set_flash("Tarif Lantai $lantai ($tipe_kamar) berhasil diperbarui.") : set_flash("Gagal memperbarui tarif: " . friendly_db_error($conn), 'err');
    } else {
        set_flash("Nominal tarif tidak valid.", 'err');
    }
}

$edit_tarif = null;
if (isset($_GET['edit_tarif_lantai'], $_GET['edit_tarif_tipe'])) {
    $r = pg_query_params(
        $conn,
        "SELECT * FROM tarif_kamar WHERE lantai = $1 AND tipe_kamar = $2",
        [(int)$_GET['edit_tarif_lantai'], $_GET['edit_tarif_tipe']]
    );
    $edit_tarif = pg_fetch_assoc($r) ?: null;
}

// === CRUD KAMAR ===
if (isset($_POST['save_kamar'])) {
    $is_edit = $_POST['mode_kamar'] === 'edit';
    $no_kamar = trim($_POST['no_kamar']);
    $lantai = (int)$_POST['lantai'];
    $tipe_kamar = $_POST['tipe_kamar'];
    $status_kamar = $_POST['status_kamar'];

    if ($no_kamar !== '' && in_array($lantai, [1, 2], true) && in_array($tipe_kamar, ['AC', 'Non-AC'], true)) {
        if ($is_edit) {
            $id_kamar = trim($_POST['id_kamar']);
            $cek_aktif = pg_fetch_assoc(pg_query_params(
                $conn,
                "SELECT COUNT(*) AS cnt FROM kontrak_sewa WHERE id_kamar = $1 AND status_kontrak = 'Aktif'",
                [$id_kamar]
            ));
            if ((int)$cek_aktif['cnt'] > 0 && $status_kamar !== 'Terisi') {
                set_flash("Kamar $no_kamar memiliki kontrak aktif, status harus tetap 'Terisi' sebelum kontrak diselesaikan.", 'err');
            } elseif ((int)$cek_aktif['cnt'] === 0 && $status_kamar === 'Terisi') {
                set_flash("Kamar $no_kamar tidak memiliki kontrak aktif, sehingga tidak bisa diset 'Terisi'.", 'err');
            } else {
                $res = pg_query_params(
                    $conn,
                    "UPDATE kamar SET no_kamar=$1, lantai=$2, tipe_kamar=$3, status_kamar=$4 WHERE id_kamar=$5",
                    [$no_kamar, $lantai, $tipe_kamar, $status_kamar, $id_kamar]
                );
                $res ? set_flash("Kamar $no_kamar berhasil diperbarui.") : set_flash("Gagal memperbarui kamar: " . friendly_db_error($conn), 'err');
            }
        } else {
            if ($status_kamar === 'Terisi') {
                set_flash("Kamar baru tanpa kontrak aktif tidak bisa langsung berstatus 'Terisi'.", 'err');
            } else {
                $res = pg_query_params(
                    $conn,
                    "INSERT INTO kamar (no_kamar, lantai, tipe_kamar, status_kamar) VALUES ($1, $2, $3, $4)",
                    [$no_kamar, $lantai, $tipe_kamar, $status_kamar]
                );
                $res ? set_flash("Kamar $no_kamar berhasil ditambahkan.") : set_flash("Gagal menambahkan kamar: " . friendly_db_error($conn), 'err');
            }
        }
    } else {
        set_flash("Input kamar tidak valid.", 'err');
    }
}

if (isset($_GET['del_kamar'])) {
    $id_del = $_GET['del_kamar'];
    $cek_ks = pg_fetch_assoc(pg_query_params($conn, "SELECT COUNT(*) AS cnt FROM kontrak_sewa WHERE id_kamar = $1", [$id_del]));
    if ((int)$cek_ks['cnt'] > 0) {
        set_flash("Kamar tidak bisa dihapus karena masih tercatat pada kontrak sewa.", 'err');
    } else {
        $res = pg_query_params($conn, "DELETE FROM kamar WHERE id_kamar = $1", [$id_del]);
        $res ? set_flash("Kamar berhasil dihapus.") : set_flash("Gagal menghapus kamar: " . friendly_db_error($conn), 'err');
    }
}

$edit_kamar = null;
if (isset($_GET['edit_kamar'])) {
    $r = pg_query_params($conn, "SELECT * FROM kamar WHERE id_kamar = $1", [$_GET['edit_kamar']]);
    $edit_kamar = pg_fetch_assoc($r) ?: null;
}

// === CRUD MASTER BARANG ===
if (isset($_POST['save_barang'])) {
    $is_edit = $_POST['mode_barang'] === 'edit';
    $nama_barang = trim($_POST['nama_barang']);

    if ($nama_barang !== '') {
        if ($is_edit) {
            $kode_barang = trim($_POST['kode_barang']);
            $res = pg_query_params($conn, "UPDATE master_barang SET nama_barang = $1 WHERE kode_barang = $2", [$nama_barang, $kode_barang]);
            $res ? set_flash("Barang $nama_barang berhasil diperbarui.") : set_flash("Gagal memperbarui barang: " . friendly_db_error($conn), 'err');
        } else {
            $res = pg_query_params($conn, "INSERT INTO master_barang (nama_barang) VALUES ($1)", [$nama_barang]);
            $res ? set_flash("Master barang '$nama_barang' berhasil ditambahkan.") : set_flash("Gagal menambahkan barang: " . friendly_db_error($conn), 'err');
        }
    } else {
        set_flash("Nama barang wajib diisi.", 'err');
    }
}

if (isset($_GET['del_barang'])) {
    $res = pg_query_params($conn, "DELETE FROM master_barang WHERE kode_barang = $1", [$_GET['del_barang']]);
    $res ? set_flash("Master barang berhasil dihapus.") : set_flash("Gagal menghapus barang: " . friendly_db_error($conn), 'err');
}

$edit_barang = null;
if (isset($_GET['edit_barang'])) {
    $r = pg_query_params($conn, "SELECT * FROM master_barang WHERE kode_barang = $1", [$_GET['edit_barang']]);
    $edit_barang = pg_fetch_assoc($r) ?: null;
}

// === CRUD INVENTARIS KAMAR ===
if (isset($_POST['save_inv'])) {
    $is_edit = $_POST['mode_inv'] === 'edit';
    $id_kamar = trim($_POST['id_kamar']);
    $kode_barang = trim($_POST['kode_barang']);
    $kondisi_barang = $_POST['kondisi_barang'];

    if ($id_kamar !== '' && $kode_barang !== '') {
        if ($is_edit) {
            $res = pg_query_params(
                $conn,
                "UPDATE inventaris_kamar SET kondisi_barang = $1 WHERE id_kamar = $2 AND kode_barang = $3",
                [$kondisi_barang, $id_kamar, $kode_barang]
            );
            $res ? set_flash("Kondisi inventaris berhasil diperbarui.") : set_flash("Gagal memperbarui inventaris: " . friendly_db_error($conn), 'err');
        } else {
            $res = pg_query_params(
                $conn,
                "INSERT INTO inventaris_kamar (id_kamar, kode_barang, kondisi_barang) VALUES ($1, $2, $3)",
                [$id_kamar, $kode_barang, $kondisi_barang]
            );
            $res ? set_flash("Inventaris berhasil ditambahkan ke kamar.") : set_flash("Gagal menambahkan inventaris: " . friendly_db_error($conn), 'err');
        }
    } else {
        set_flash("Pilih kamar dan barang terlebih dahulu.", 'err');
    }
}

if (isset($_GET['del_inv_kamar'], $_GET['del_inv_kode'])) {
    $res = pg_query_params(
        $conn,
        "DELETE FROM inventaris_kamar WHERE id_kamar = $1 AND kode_barang = $2",
        [$_GET['del_inv_kamar'], $_GET['del_inv_kode']]
    );
    $res ? set_flash("Inventaris berhasil dihapus.") : set_flash("Gagal menghapus inventaris: " . friendly_db_error($conn), 'err');
}

$edit_inv = null;
if (isset($_GET['edit_inv_kamar'], $_GET['edit_inv_kode'])) {
    $r = pg_query_params(
        $conn,
        "SELECT ik.*, k.no_kamar, mb.nama_barang
         FROM inventaris_kamar ik
         JOIN kamar k ON k.id_kamar = ik.id_kamar
         JOIN master_barang mb ON mb.kode_barang = ik.kode_barang
         WHERE ik.id_kamar = $1 AND ik.kode_barang = $2",
        [$_GET['edit_inv_kamar'], $_GET['edit_inv_kode']]
    );
    $edit_inv = pg_fetch_assoc($r) ?: null;
}

$list_tarif = pg_fetch_all(pg_query($conn, "SELECT * FROM tarif_kamar ORDER BY lantai, tipe_kamar")) ?: [];

$list_kamar = pg_fetch_all(pg_query($conn, "
    SELECT v.*, p.nama_lengkap AS penghuni_aktif
    FROM v_kamar_lengkap v
    LEFT JOIN kontrak_sewa ks ON ks.id_kamar = v.id_kamar AND ks.status_kontrak = 'Aktif'
    LEFT JOIN penghuni p ON p.id_penghuni = ks.id_penghuni
    ORDER BY v.no_kamar
")) ?: [];

$list_barang = pg_fetch_all(pg_query($conn, "SELECT * FROM master_barang ORDER BY kode_barang")) ?: [];

$list_inv = pg_fetch_all(pg_query($conn, "
    SELECT ik.*, k.no_kamar, mb.nama_barang
    FROM inventaris_kamar ik
    JOIN kamar k ON k.id_kamar = ik.id_kamar
    JOIN master_barang mb ON mb.kode_barang = ik.kode_barang
    ORDER BY k.no_kamar, ik.kode_barang
")) ?: [];
?>

<div class="sub-tabs">
    <a href="?tab=kamar&sub=kamar" class="sub-tab-link <?= $sub === 'kamar' ? 'active' : '' ?>">
        Data Kamar <span class="sub-tab-count"><?= count($list_kamar) ?></span>
    </a>
    <a href="?tab=kamar&sub=inventaris" class="sub-tab-link <?= $sub === 'inventaris' ? 'active' : '' ?>">
        Inventaris Kamar <span class="sub-tab-count"><?= count($list_inv) ?></span>
    </a>
    <a href="?tab=kamar&sub=barang" class="sub-tab-link <?= $sub === 'barang' ? 'active' : '' ?>">
        Master Barang <span class="sub-tab-count"><?= count($list_barang) ?></span>
    </a>
    <a href="?tab=kamar&sub=tarif" class="sub-tab-link <?= $sub === 'tarif' ? 'active' : '' ?>">
        Tarif Kamar <span class="sub-tab-count"><?= count($list_tarif) ?></span>
    </a>
</div>

<?php if ($sub === 'kamar'): ?>
    <div class="card">
        <div class="card-header">
            <h3 class="card-title">Daftar Kamar (<?= count($list_kamar) ?>)</h3>
            <button type="button" class="btn btn-add" onclick="openModal('modal-kamar')">+ Tambah Kamar</button>
        </div>
        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th>No</th>
                        <th>No Kamar</th>
                        <th>Lantai</th>
                        <th>Tipe</th>
                        <th>Harga / Bulan</th>
                        <th>Status</th>
                        <th>Penghuni Aktif</th>
                        <th>Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (!$list_kamar): ?>
                        <tr><td colspan="8" class="empty-state">Belum ada data kamar.</td></tr>
                    <?php else: foreach ($list_kamar as $i => $r): ?>
                        <tr>
                            <td><?= $i + 1 ?></td>
                            <td><strong><?= h($r['no_kamar']) ?></strong></td>
                            <td>Lantai <?= h($r['lantai']) ?></td>
                            <td><?= h($r['tipe_kamar']) ?></td>
                            <td><?= h(format_rupiah($r['harga_sewa_bulanan'])) ?></td>
                            <td><span class="badge <?= badge_class($r['status_kamar']) ?>"><?= h($r['status_kamar']) ?></span></td>
                            <td>
                                <?php if ($r['penghuni_aktif']): ?>
                                    <strong><?= h($r['penghuni_aktif']) ?></strong>
                                <?php else: ?>
                                    <small>-</small>
                                <?php endif; ?>
                            </td>
                            <td class="actions-cell">
                                <a href="?tab=kamar&sub=kamar&edit_kamar=<?= urlencode($r['id_kamar']) ?>" class="btn btn-sm btn-edit">Edit</a>
                                <a href="?tab=kamar&sub=kamar&del_kamar=<?= urlencode($r['id_kamar']) ?>" class="btn btn-sm btn-danger" data-confirm="Hapus kamar <?= h($r['no_kamar']) ?>?">Hapus</a>
                            </td>
                        </tr>
                    <?php endforeach; endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <div id="modal-kamar" class="modal-backdrop <?= $edit_kamar ? 'open' : '' ?>" <?= $edit_kamar ? 'data-cancel-url="?tab=kamar&sub=kamar"' : '' ?> onclick="if (event.target === this) closeModal('modal-kamar', <?= $edit_kamar ? '\'?tab=kamar&sub=kamar\'' : 'null' ?>)">
        <div class="modal-dialog">
            <div class="modal-header">
                <h3 class="modal-title"><?= $edit_kamar ? 'Edit Data Kamar (' . h($edit_kamar['no_kamar']) . ')' : 'Tambah Kamar Baru' ?></h3>
                <button type="button" class="modal-close" onclick="closeModal('modal-kamar', <?= $edit_kamar ? '\'?tab=kamar&sub=kamar\'' : 'null' ?>)">&times;</button>
            </div>
            <div class="modal-body">
                <form method="POST" action="?tab=kamar&sub=kamar">
                    <input type="hidden" name="mode_kamar" value="<?= $edit_kamar ? 'edit' : 'add' ?>">
                    <?php if ($edit_kamar): ?>
                        <input type="hidden" name="id_kamar" value="<?= h($edit_kamar['id_kamar']) ?>">
                    <?php endif; ?>
                    <div class="form-grid">
                        <div class="form-group">
                            <label>No Kamar</label>
                            <input type="text" name="no_kamar" maxlength="10" required value="<?= h($edit_kamar['no_kamar'] ?? '') ?>" placeholder="Contoh: 109">
                        </div>
                        <div class="form-group">
                            <label>Lantai</label>
                            <select name="lantai" required>
                                <option value="1" <?= ($edit_kamar['lantai'] ?? '') == 1 ? 'selected' : '' ?>>Lantai 1</option>
                                <option value="2" <?= ($edit_kamar['lantai'] ?? '') == 2 ? 'selected' : '' ?>>Lantai 2</option>
                            </select>
                        </div>
                        <div class="form-group">
                            <label>Tipe Kamar</label>
                            <select name="tipe_kamar" required>
                                <option value="AC" <?= ($edit_kamar['tipe_kamar'] ?? '') === 'AC' ? 'selected' : '' ?>>AC</option>
                                <option value="Non-AC" <?= ($edit_kamar['tipe_kamar'] ?? '') === 'Non-AC' ? 'selected' : '' ?>>Non-AC</option>
                            </select>
                        </div>
                        <div class="form-group">
                            <label>Status Kamar</label>
                            <select name="status_kamar" required>
                                <?php
                                $status_opts = $edit_kamar ? ['Tersedia', 'Terisi', 'Maintenance'] : ['Tersedia', 'Maintenance'];
                                foreach ($status_opts as $st):
                                ?>
                                    <option value="<?= h($st) ?>" <?= ($edit_kamar['status_kamar'] ?? 'Tersedia') === $st ? 'selected' : '' ?>><?= h($st) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                    <div class="form-actions">
                        <button type="submit" name="save_kamar" class="btn btn-primary"><?= $edit_kamar ? 'Simpan Perubahan' : 'Tambah Kamar' ?></button>
                        <button type="button" class="btn btn-secondary" onclick="closeModal('modal-kamar', <?= $edit_kamar ? '\'?tab=kamar&sub=kamar\'' : 'null' ?>)">Batal</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

<?php elseif ($sub === 'inventaris'): ?>
    <div class="card">
        <div class="card-header">
            <h3 class="card-title">Daftar Inventaris Kamar (<?= count($list_inv) ?>)</h3>
            <button type="button" class="btn btn-add" onclick="openModal('modal-inv')">+ Tambah Inventaris</button>
        </div>
        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th>No</th>
                        <th>No Kamar</th>
                        <th>Nama Barang</th>
                        <th>Kondisi</th>
                        <th>Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (!$list_inv): ?>
                        <tr><td colspan="5" class="empty-state">Belum ada data inventaris.</td></tr>
                    <?php else: foreach ($list_inv as $i => $r): ?>
                        <tr>
                            <td><?= $i + 1 ?></td>
                            <td><strong><?= h($r['no_kamar']) ?></strong></td>
                            <td><?= h($r['nama_barang']) ?></td>
                            <td><span class="badge <?= badge_class($r['kondisi_barang']) ?>"><?= h($r['kondisi_barang']) ?></span></td>
                            <td class="actions-cell">
                                <a href="?tab=kamar&sub=inventaris&edit_inv_kamar=<?= urlencode($r['id_kamar']) ?>&edit_inv_kode=<?= urlencode($r['kode_barang']) ?>" class="btn btn-sm btn-edit">Edit</a>
                                <a href="?tab=kamar&sub=inventaris&del_inv_kamar=<?= urlencode($r['id_kamar']) ?>&del_inv_kode=<?= urlencode($r['kode_barang']) ?>" class="btn btn-sm btn-danger" data-confirm="Hapus inventaris <?= h($r['nama_barang']) ?> dari kamar <?= h($r['no_kamar']) ?>?">Hapus</a>
                            </td>
                        </tr>
                    <?php endforeach; endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <div id="modal-inv" class="modal-backdrop <?= $edit_inv ? 'open' : '' ?>" <?= $edit_inv ? 'data-cancel-url="?tab=kamar&sub=inventaris"' : '' ?> onclick="if (event.target === this) closeModal('modal-inv', <?= $edit_inv ? '\'?tab=kamar&sub=inventaris\'' : 'null' ?>)">
        <div class="modal-dialog modal-dialog-sm">
            <div class="modal-header">
                <h3 class="modal-title"><?= $edit_inv ? 'Edit Kondisi Inventaris' : 'Tambah Inventaris Kamar' ?></h3>
                <button type="button" class="modal-close" onclick="closeModal('modal-inv', <?= $edit_inv ? '\'?tab=kamar&sub=inventaris\'' : 'null' ?>)">&times;</button>
            </div>
            <div class="modal-body">
                <form method="POST" action="?tab=kamar&sub=inventaris">
                    <input type="hidden" name="mode_inv" value="<?= $edit_inv ? 'edit' : 'add' ?>">
                    <div class="form-grid" style="grid-template-columns: 1fr;">
                        <div class="form-group">
                            <label>Kamar</label>
                            <?php if ($edit_inv): ?>
                                <input type="hidden" name="id_kamar" value="<?= h($edit_inv['id_kamar']) ?>">
                                <input type="text" value="Kamar <?= h($edit_inv['no_kamar']) ?>" readonly>
                            <?php else: ?>
                                <select name="id_kamar" required>
                                    <option value="">-- Pilih Kamar --</option>
                                    <?php foreach ($list_kamar as $km): ?>
                                        <option value="<?= h($km['id_kamar']) ?>"><?= h($km['no_kamar']) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            <?php endif; ?>
                        </div>
                        <div class="form-group">
                            <label>Barang</label>
                            <?php if ($edit_inv): ?>
                                <input type="hidden" name="kode_barang" value="<?= h($edit_inv['kode_barang']) ?>">
                                <input type="text" value="<?= h($edit_inv['nama_barang']) ?>" readonly>
                            <?php else: ?>
                                <select name="kode_barang" required>
                                    <option value="">-- Pilih Barang --</option>
                                    <?php foreach ($list_barang as $b): ?>
                                        <option value="<?= h($b['kode_barang']) ?>"><?= h($b['nama_barang']) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            <?php endif; ?>
                        </div>
                        <div class="form-group">
                            <label>Kondisi Barang</label>
                            <select name="kondisi_barang" required>
                                <option value="Baik" <?= ($edit_inv['kondisi_barang'] ?? 'Baik') === 'Baik' ? 'selected' : '' ?>>Baik</option>
                                <option value="Rusak" <?= ($edit_inv['kondisi_barang'] ?? '') === 'Rusak' ? 'selected' : '' ?>>Rusak</option>
                            </select>
                        </div>
                    </div>
                    <div class="form-actions">
                        <button type="submit" name="save_inv" class="btn btn-primary"><?= $edit_inv ? 'Simpan Perubahan' : 'Tambah Inventaris' ?></button>
                        <button type="button" class="btn btn-secondary" onclick="closeModal('modal-inv', <?= $edit_inv ? '\'?tab=kamar&sub=inventaris\'' : 'null' ?>)">Batal</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

<?php elseif ($sub === 'barang'): ?>
    <div class="card">
        <div class="card-header">
            <h3 class="card-title">Daftar Master Barang (<?= count($list_barang) ?>)</h3>
            <button type="button" class="btn btn-add" onclick="openModal('modal-barang')">+ Tambah Barang</button>
        </div>
        <div class="table-wrap">
            <table>
                <thead><tr><th>No</th><th>Nama Barang</th><th>Aksi</th></tr></thead>
                <tbody>
                    <?php if (!$list_barang): ?>
                        <tr><td colspan="3" class="empty-state">Belum ada master barang.</td></tr>
                    <?php else: foreach ($list_barang as $i => $b): ?>
                        <tr>
                            <td><?= $i + 1 ?></td>
                            <td><strong><?= h($b['nama_barang']) ?></strong></td>
                            <td class="actions-cell">
                                <a href="?tab=kamar&sub=barang&edit_barang=<?= urlencode($b['kode_barang']) ?>" class="btn btn-sm btn-edit">Edit</a>
                                <a href="?tab=kamar&sub=barang&del_barang=<?= urlencode($b['kode_barang']) ?>" class="btn btn-sm btn-danger" data-confirm="Hapus barang <?= h($b['nama_barang']) ?>?">Hapus</a>
                            </td>
                        </tr>
                    <?php endforeach; endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <div id="modal-barang" class="modal-backdrop <?= $edit_barang ? 'open' : '' ?>" <?= $edit_barang ? 'data-cancel-url="?tab=kamar&sub=barang"' : '' ?> onclick="if (event.target === this) closeModal('modal-barang', <?= $edit_barang ? '\'?tab=kamar&sub=barang\'' : 'null' ?>)">
        <div class="modal-dialog modal-dialog-sm">
            <div class="modal-header">
                <h3 class="modal-title"><?= $edit_barang ? 'Edit Master Barang' : 'Tambah Master Barang' ?></h3>
                <button type="button" class="modal-close" onclick="closeModal('modal-barang', <?= $edit_barang ? '\'?tab=kamar&sub=barang\'' : 'null' ?>)">&times;</button>
            </div>
            <div class="modal-body">
                <form method="POST" action="?tab=kamar&sub=barang">
                    <input type="hidden" name="mode_barang" value="<?= $edit_barang ? 'edit' : 'add' ?>">
                    <?php if ($edit_barang): ?>
                        <input type="hidden" name="kode_barang" value="<?= h($edit_barang['kode_barang']) ?>">
                    <?php endif; ?>
                    <div class="form-grid" style="grid-template-columns: 1fr;">
                        <div class="form-group">
                            <label>Nama Barang</label>
                            <input type="text" name="nama_barang" maxlength="100" required value="<?= h($edit_barang['nama_barang'] ?? '') ?>" placeholder="Contoh: Kipas Angin">
                        </div>
                    </div>
                    <div class="form-actions">
                        <button type="submit" name="save_barang" class="btn btn-primary"><?= $edit_barang ? 'Simpan Perubahan' : 'Tambah Barang' ?></button>
                        <button type="button" class="btn btn-secondary" onclick="closeModal('modal-barang', <?= $edit_barang ? '\'?tab=kamar&sub=barang\'' : 'null' ?>)">Batal</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

<?php elseif ($sub === 'tarif'): ?>
    <div class="card">
        <div class="card-header">
            <h3 class="card-title">Daftar Tarif Sewa Kamar</h3>
        </div>
        <div class="table-wrap">
            <table>
                <thead><tr><th>No</th><th>Lantai</th><th>Tipe</th><th>Tarif / Bulan</th><th>Aksi</th></tr></thead>
                <tbody>
                    <?php foreach ($list_tarif as $i => $t): ?>
                        <tr>
                            <td><?= $i + 1 ?></td>
                            <td>Lantai <?= h($t['lantai']) ?></td>
                            <td><?= h($t['tipe_kamar']) ?></td>
                            <td><strong><?= h(format_rupiah($t['harga_sewa_bulanan'])) ?></strong></td>
                            <td class="actions-cell">
                                <a href="?tab=kamar&sub=tarif&edit_tarif_lantai=<?= urlencode($t['lantai']) ?>&edit_tarif_tipe=<?= urlencode($t['tipe_kamar']) ?>" class="btn btn-sm btn-edit">Ubah Tarif</a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>

    <?php if ($edit_tarif): ?>
        <div id="modal-tarif" class="modal-backdrop open" data-cancel-url="?tab=kamar&sub=tarif" onclick="if (event.target === this) closeModal('modal-tarif', '?tab=kamar&sub=tarif')">
            <div class="modal-dialog modal-dialog-sm">
                <div class="modal-header">
                    <h3 class="modal-title">Ubah Tarif Sewa Kamar</h3>
                    <button type="button" class="modal-close" onclick="closeModal('modal-tarif', '?tab=kamar&sub=tarif')">&times;</button>
                </div>
                <div class="modal-body">
                    <form method="POST" action="?tab=kamar&sub=tarif">
                        <input type="hidden" name="lantai" value="<?= h($edit_tarif['lantai']) ?>">
                        <input type="hidden" name="tipe_kamar" value="<?= h($edit_tarif['tipe_kamar']) ?>">
                        <div class="form-grid" style="grid-template-columns: 1fr;">
                            <div class="form-group">
                                <label>Kategori</label>
                                <input type="text" value="Lantai <?= h($edit_tarif['lantai']) ?> - <?= h($edit_tarif['tipe_kamar']) ?>" readonly>
                            </div>
                            <div class="form-group">
                                <label>Harga Sewa Bulanan (Rp)</label>
                                <input type="number" name="harga_sewa_bulanan" min="1" step="any" required value="<?= h((float)$edit_tarif['harga_sewa_bulanan']) ?>">
                            </div>
                        </div>
                        <div class="form-actions">
                            <button type="submit" name="save_tarif" class="btn btn-primary">Simpan Tarif</button>
                            <button type="button" class="btn btn-secondary" onclick="closeModal('modal-tarif', '?tab=kamar&sub=tarif')">Batal</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    <?php endif; ?>
<?php endif; ?>
