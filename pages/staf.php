<?php
$sub = $_GET['sub'] ?? 'staf';
if (isset($_POST['save_tukang']) || isset($_GET['edit_tukang']) || isset($_GET['del_tukang'])) $sub = 'tukang';
if (!in_array($sub, ['staf', 'tukang'], true)) $sub = 'staf';

// === CRUD STAF OPERASIONAL ===
if (isset($_POST['save_staf'])) {
    $is_edit = $_POST['mode_staf'] === 'edit';
    $id_staf_pengganti = trim($_POST['id_staf_pengganti']);
    $pengganti_param = $id_staf_pengganti === '' ? null : $id_staf_pengganti;
    $nama_staf = trim($_POST['nama_staf']);
    $peran_staf = trim($_POST['peran_staf']);
    $no_hp = trim($_POST['no_hp']);
    $no_hp_param = $no_hp === '' ? null : $no_hp;

    if ($nama_staf !== '' && $peran_staf !== '') {
        if ($is_edit) {
            $id_staf = trim($_POST['id_staf']);
            $res = pg_query_params(
                $conn,
                "UPDATE staf_operasional SET id_staf_pengganti=$1, nama_staf=$2, peran_staf=$3, no_hp=$4 WHERE id_staf=$5",
                [$pengganti_param, $nama_staf, $peran_staf, $no_hp_param, $id_staf]
            );
            $res ? set_flash("Staf $id_staf berhasil diperbarui.") : set_flash("Gagal memperbarui staf: " . friendly_db_error($conn), 'err');
        } else {
            $res = pg_query_params(
                $conn,
                "INSERT INTO staf_operasional (id_staf_pengganti, nama_staf, peran_staf, no_hp) VALUES ($1,$2,$3,$4) RETURNING id_staf",
                [$pengganti_param, $nama_staf, $peran_staf, $no_hp_param]
            );
            if ($res) {
                $row_s = pg_fetch_assoc($res);
                set_flash("Staf {$row_s['id_staf']} berhasil ditambahkan.");
            } else {
                set_flash("Gagal menambahkan staf: " . friendly_db_error($conn), 'err');
            }
        }
    } else {
        set_flash("Nama dan peran staf wajib diisi.", 'err');
    }
}

if (isset($_GET['del_staf'])) {
    $res = pg_query_params($conn, "DELETE FROM staf_operasional WHERE id_staf = $1", [$_GET['del_staf']]);
    $res ? set_flash("Staf " . $_GET['del_staf'] . " berhasil dihapus.") : set_flash("Gagal menghapus staf: " . pg_last_error($conn), 'err');
}

$edit_staf = null;
if (isset($_GET['edit_staf'])) {
    $r = pg_query_params($conn, "SELECT * FROM staf_operasional WHERE id_staf = $1", [$_GET['edit_staf']]);
    $edit_staf = pg_fetch_assoc($r) ?: null;
}

// === CRUD TUKANG ===
if (isset($_POST['save_tukang'])) {
    $is_edit = $_POST['mode_tukang'] === 'edit';
    $nama_tukang = trim($_POST['nama_tukang']);
    $tipe_tukang = trim($_POST['tipe_tukang']);
    $no_hp_tukang = trim($_POST['no_hp_tukang']);

    if ($nama_tukang !== '' && $tipe_tukang !== '' && $no_hp_tukang !== '') {
        if ($is_edit) {
            $id_tukang = trim($_POST['id_tukang']);
            $res = pg_query_params(
                $conn,
                "UPDATE tukang SET nama_tukang=$1, tipe_tukang=$2, no_hp_tukang=$3 WHERE id_tukang=$4",
                [$nama_tukang, $tipe_tukang, $no_hp_tukang, $id_tukang]
            );
            $res ? set_flash("Tukang $id_tukang berhasil diperbarui.") : set_flash("Gagal memperbarui tukang: " . friendly_db_error($conn), 'err');
        } else {
            $res = pg_query_params(
                $conn,
                "INSERT INTO tukang (nama_tukang, tipe_tukang, no_hp_tukang) VALUES ($1,$2,$3) RETURNING id_tukang",
                [$nama_tukang, $tipe_tukang, $no_hp_tukang]
            );
            if ($res) {
                $row_t = pg_fetch_assoc($res);
                set_flash("Tukang {$row_t['id_tukang']} berhasil ditambahkan.");
            } else {
                set_flash("Gagal menambahkan tukang: " . friendly_db_error($conn), 'err');
            }
        }
    } else {
        set_flash("Semua kolom data tukang wajib diisi.", 'err');
    }
}

if (isset($_GET['del_tukang'])) {
    $res = pg_query_params($conn, "DELETE FROM tukang WHERE id_tukang = $1", [$_GET['del_tukang']]);
    $res ? set_flash("Tukang " . $_GET['del_tukang'] . " berhasil dihapus.") : set_flash("Gagal menghapus tukang: " . pg_last_error($conn), 'err');
}

$edit_tukang = null;
if (isset($_GET['edit_tukang'])) {
    $r = pg_query_params($conn, "SELECT * FROM tukang WHERE id_tukang = $1", [$_GET['edit_tukang']]);
    $edit_tukang = pg_fetch_assoc($r) ?: null;
}

$list_staf = pg_fetch_all(pg_query($conn, "
    SELECT s.*, sp.nama_staf AS nama_pengganti
    FROM staf_operasional s
    LEFT JOIN staf_operasional sp ON sp.id_staf = s.id_staf_pengganti
    ORDER BY s.id_staf
")) ?: [];

$list_tukang = pg_fetch_all(pg_query($conn, "SELECT * FROM tukang ORDER BY id_tukang")) ?: [];
?>

<div class="sub-tabs">
    <a href="?tab=staf&sub=staf" class="sub-tab-link <?= $sub === 'staf' ? 'active' : '' ?>">
        Staf Operasional <span class="sub-tab-count"><?= count($list_staf) ?></span>
    </a>
    <a href="?tab=staf&sub=tukang" class="sub-tab-link <?= $sub === 'tukang' ? 'active' : '' ?>">
        Mitra Tukang <span class="sub-tab-count"><?= count($list_tukang) ?></span>
    </a>
</div>

<?php if ($sub === 'staf'): ?>
<div class="card">
    <div class="card-header">
        <h3 class="card-title">Daftar Staf Operasional (<?= count($list_staf) ?>)</h3>
        <button type="button" class="btn btn-add" onclick="openModal('modal-staf')">+ Tambah Staf</button>
    </div>
    <div class="table-wrap">
        <table>
            <thead>
                <tr>
                    <th>No</th>
                    <th>Nama Staf</th>
                    <th>Peran</th>
                    <th>No HP</th>
                    <th>Staf Pengganti</th>
                    <th>Aksi</th>
                </tr>
            </thead>
            <tbody>
                <?php if (!$list_staf): ?>
                    <tr><td colspan="6" class="empty-state">Belum ada data staf.</td></tr>
                <?php else: foreach ($list_staf as $i => $r): ?>
                    <tr>
                        <td><?= $i + 1 ?></td>
                        <td><strong><?= h($r['nama_staf']) ?></strong></td>
                        <td><?= h($r['peran_staf']) ?></td>
                        <td><?= h($r['no_hp'] ?? '-') ?></td>
                        <td><?= h($r['nama_pengganti'] ?? '-') ?></td>
                        <td class="actions-cell">
                            <a href="?tab=staf&sub=staf&edit_staf=<?= urlencode($r['id_staf']) ?>" class="btn btn-sm btn-edit">Edit</a>
                            <a href="?tab=staf&sub=staf&del_staf=<?= urlencode($r['id_staf']) ?>" class="btn btn-sm btn-danger" data-confirm="Hapus staf <?= h($r['nama_staf']) ?>?">Hapus</a>
                        </td>
                    </tr>
                <?php endforeach; endif; ?>
            </tbody>
        </table>
    </div>
</div>

<div id="modal-staf" class="modal-backdrop <?= $edit_staf ? 'open' : '' ?>" <?= $edit_staf ? 'data-cancel-url="?tab=staf&sub=staf"' : '' ?> onclick="if (event.target === this) closeModal('modal-staf', <?= $edit_staf ? '\'?tab=staf&sub=staf\'' : 'null' ?>)">
    <div class="modal-dialog">
        <div class="modal-header">
            <h3 class="modal-title"><?= $edit_staf ? 'Edit Staf (' . h($edit_staf['nama_staf']) . ')' : 'Tambah Staf Operasional' ?></h3>
            <button type="button" class="modal-close" onclick="closeModal('modal-staf', <?= $edit_staf ? '\'?tab=staf&sub=staf\'' : 'null' ?>)">&times;</button>
        </div>
        <div class="modal-body">
            <form method="POST" action="?tab=staf&sub=staf">
                <input type="hidden" name="mode_staf" value="<?= $edit_staf ? 'edit' : 'add' ?>">
                <?php if ($edit_staf): ?>
                    <input type="hidden" name="id_staf" value="<?= h($edit_staf['id_staf']) ?>">
                <?php endif; ?>
                <div class="form-grid">
                    <div class="form-group">
                        <label>Nama Staf</label>
                        <input type="text" name="nama_staf" maxlength="100" required value="<?= h($edit_staf['nama_staf'] ?? '') ?>">
                    </div>
                    <div class="form-group">
                        <label>Peran Staf</label>
                        <input type="text" name="peran_staf" maxlength="50" required value="<?= h($edit_staf['peran_staf'] ?? '') ?>" placeholder="Contoh: Pengelola / Keamanan">
                    </div>
                    <div class="form-group">
                        <label>No HP</label>
                        <input type="text" name="no_hp" maxlength="15" value="<?= h($edit_staf['no_hp'] ?? '') ?>" placeholder="Opsional">
                    </div>
                    <div class="form-group">
                        <label>Staf Pengganti</label>
                        <select name="id_staf_pengganti">
                            <option value="">-- Tidak Ada --</option>
                            <?php foreach ($list_staf as $s): ?>
                                <?php if ($edit_staf && $edit_staf['id_staf'] === $s['id_staf']) continue; ?>
                                <option value="<?= h($s['id_staf']) ?>" <?= ($edit_staf['id_staf_pengganti'] ?? '') === $s['id_staf'] ? 'selected' : '' ?>>
                                    <?= h($s['nama_staf']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
                <div class="form-actions">
                    <button type="submit" name="save_staf" class="btn btn-primary"><?= $edit_staf ? 'Simpan Perubahan' : 'Tambah Staf' ?></button>
                    <button type="button" class="btn btn-secondary" onclick="closeModal('modal-staf', <?= $edit_staf ? '\'?tab=staf&sub=staf\'' : 'null' ?>)">Batal</button>
                </div>
            </form>
        </div>
    </div>
</div>

<?php elseif ($sub === 'tukang'): ?>
<div class="card">
    <div class="card-header">
        <h3 class="card-title">Daftar Tukang (<?= count($list_tukang) ?>)</h3>
        <button type="button" class="btn btn-add" onclick="openModal('modal-tukang')">+ Tambah Tukang</button>
    </div>
    <div class="table-wrap">
        <table>
            <thead>
                <tr>
                    <th>No</th>
                    <th>Nama Tukang</th>
                    <th>Bidang Keahlian</th>
                    <th>No HP</th>
                    <th>Aksi</th>
                </tr>
            </thead>
            <tbody>
                <?php if (!$list_tukang): ?>
                    <tr><td colspan="5" class="empty-state">Belum ada data tukang.</td></tr>
                <?php else: foreach ($list_tukang as $i => $r): ?>
                    <tr>
                        <td><?= $i + 1 ?></td>
                        <td><strong><?= h($r['nama_tukang']) ?></strong></td>
                        <td><span class="badge badge-gray"><?= h($r['tipe_tukang']) ?></span></td>
                        <td><?= h($r['no_hp_tukang']) ?></td>
                        <td class="actions-cell">
                            <a href="?tab=staf&sub=tukang&edit_tukang=<?= urlencode($r['id_tukang']) ?>" class="btn btn-sm btn-edit">Edit</a>
                            <a href="?tab=staf&sub=tukang&del_tukang=<?= urlencode($r['id_tukang']) ?>" class="btn btn-sm btn-danger" data-confirm="Hapus tukang <?= h($r['nama_tukang']) ?>?">Hapus</a>
                        </td>
                    </tr>
                <?php endforeach; endif; ?>
            </tbody>
        </table>
    </div>
</div>

<div id="modal-tukang" class="modal-backdrop <?= $edit_tukang ? 'open' : '' ?>" <?= $edit_tukang ? 'data-cancel-url="?tab=staf&sub=tukang"' : '' ?> onclick="if (event.target === this) closeModal('modal-tukang', <?= $edit_tukang ? '\'?tab=staf&sub=tukang\'' : 'null' ?>)">
    <div class="modal-dialog modal-dialog-sm">
        <div class="modal-header">
            <h3 class="modal-title"><?= $edit_tukang ? 'Edit Tukang (' . h($edit_tukang['nama_tukang']) . ')' : 'Tambah Data Tukang' ?></h3>
            <button type="button" class="modal-close" onclick="closeModal('modal-tukang', <?= $edit_tukang ? '\'?tab=staf&sub=tukang\'' : 'null' ?>)">&times;</button>
        </div>
        <div class="modal-body">
            <form method="POST" action="?tab=staf&sub=tukang">
                <input type="hidden" name="mode_tukang" value="<?= $edit_tukang ? 'edit' : 'add' ?>">
                <?php if ($edit_tukang): ?>
                    <input type="hidden" name="id_tukang" value="<?= h($edit_tukang['id_tukang']) ?>">
                <?php endif; ?>
                <div class="form-grid" style="grid-template-columns: 1fr;">
                    <div class="form-group">
                        <label>Nama Tukang</label>
                        <input type="text" name="nama_tukang" maxlength="100" required value="<?= h($edit_tukang['nama_tukang'] ?? '') ?>">
                    </div>
                    <div class="form-group">
                        <label>Bidang Keahlian</label>
                        <input type="text" name="tipe_tukang" maxlength="50" required value="<?= h($edit_tukang['tipe_tukang'] ?? '') ?>" placeholder="Contoh: Listrik / AC / Plumbing">
                    </div>
                    <div class="form-group">
                        <label>No HP Tukang</label>
                        <input type="text" name="no_hp_tukang" maxlength="15" required value="<?= h($edit_tukang['no_hp_tukang'] ?? '') ?>">
                    </div>
                </div>
                <div class="form-actions">
                    <button type="submit" name="save_tukang" class="btn btn-primary"><?= $edit_tukang ? 'Simpan Perubahan' : 'Tambah Tukang' ?></button>
                    <button type="button" class="btn btn-secondary" onclick="closeModal('modal-tukang', <?= $edit_tukang ? '\'?tab=staf&sub=tukang\'' : 'null' ?>)">Batal</button>
                </div>
            </form>
        </div>
    </div>
</div>
<?php endif; ?>
