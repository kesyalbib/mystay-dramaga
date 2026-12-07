<?php
$id_penghuni = $current_user['id_penghuni'];

// Ambil kontrak aktif penghuni (beserta detail kamar)
$kontrak_saya = pg_fetch_assoc(pg_query_params($conn, "
    SELECT ks.*, v.no_kamar, v.lantai, v.tipe_kamar, v.harga_sewa_bulanan,
           COALESCE((SELECT SUM(ps.jumlah_bayar) FROM pembayaran_sewa ps WHERE ps.id_kontrak = ks.id_kontrak), 0) AS total_dibayar
    FROM kontrak_sewa ks
    JOIN v_kamar_lengkap v ON v.id_kamar = ks.id_kamar
    WHERE ks.id_penghuni = $1
    ORDER BY (ks.status_kontrak = 'Aktif') DESC, ks.tanggal_mulai DESC
    LIMIT 1
", [$id_penghuni]));

$id_kamar_saya = $kontrak_saya['id_kamar'] ?? '';

// Submit laporan kerusakan oleh penghuni
if ($tab === 'lapor' && isset($_POST['save_lapor_saya']) && $id_kamar_saya !== '') {
    $kode_barang = trim($_POST['kode_barang'] ?? '');
    $kode_param = $kode_barang === '' ? null : $kode_barang;
    $deskripsi = trim($_POST['deskripsi_kerusakan'] ?? '');

    if ($deskripsi !== '') {
        $res = pg_query_params(
            $conn,
            "INSERT INTO laporan_kerusakan (id_kamar, kode_barang, tanggal_lapor, deskripsi_kerusakan, status_perbaikan)
             VALUES ($1, $2, CURRENT_DATE, $3, 'Pending') RETURNING no_laporan",
            [$id_kamar_saya, $kode_param, $deskripsi]
        );
        if ($res) {
            set_flash("Laporan kerusakan berhasil dikirim. Pengelola akan segera menindaklanjuti.");
        } else {
            set_flash("Gagal mengirim laporan: " . friendly_db_error($conn), 'err');
        }
    } else {
        set_flash("Deskripsi kerusakan wajib diisi.", 'err');
    }
}

if ($tab === 'portal'):
    $total_tagihan = (float)($kontrak_saya['total_harga_sewa'] ?? 0);
    $total_dibayar = (float)($kontrak_saya['total_dibayar'] ?? 0);
    $sisa_tagihan = max(0, $total_tagihan - $total_dibayar);

    $inv_saya = $id_kamar_saya !== '' ? (pg_fetch_all(pg_query_params($conn, "
        SELECT ik.kondisi_barang, mb.nama_barang
        FROM inventaris_kamar ik
        JOIN master_barang mb ON mb.kode_barang = ik.kode_barang
        WHERE ik.id_kamar = $1
        ORDER BY mb.nama_barang
    ", [$id_kamar_saya])) ?: []) : [];
?>
    <div class="kpi-grid">
        <div class="kpi-card">
            <div class="kpi-top">
                <div class="kpi-label">Kamar Anda</div>
                <span class="kpi-icon kpi-icon-blue"><?= icon('kamar', 18) ?></span>
            </div>
            <div class="kpi-value"><?= $kontrak_saya ? 'Kamar ' . h($kontrak_saya['no_kamar']) : '-' ?></div>
            <div class="kpi-sub">
                <?= $kontrak_saya ? 'Lantai ' . h($kontrak_saya['lantai']) . ' &middot; ' . h($kontrak_saya['tipe_kamar']) : 'Belum ada kontrak aktif' ?>
            </div>
        </div>
        <div class="kpi-card">
            <div class="kpi-top">
                <div class="kpi-label">Masa Sewa</div>
                <span class="kpi-icon kpi-icon-navy"><?= icon('kontrak', 18) ?></span>
            </div>
            <div class="kpi-value"><?= $kontrak_saya ? h($kontrak_saya['durasi_bulan']) . ' Bulan' : '-' ?></div>
            <div class="kpi-sub">
                <?= $kontrak_saya ? h($kontrak_saya['tanggal_mulai']) . ' s/d ' . h($kontrak_saya['tanggal_selesai']) : '-' ?>
            </div>
        </div>
        <div class="kpi-card">
            <div class="kpi-top">
                <div class="kpi-label">Sudah Dibayar</div>
                <span class="kpi-icon kpi-icon-green"><?= icon('pembayaran', 18) ?></span>
            </div>
            <div class="kpi-value"><?= h(format_rupiah($total_dibayar)) ?></div>
            <div class="kpi-sub">Total Sewa: <?= h(format_rupiah($total_tagihan)) ?></div>
        </div>
        <div class="kpi-card">
            <div class="kpi-top">
                <div class="kpi-label">Sisa Tagihan</div>
                <span class="kpi-icon kpi-icon-amber"><?= icon('pembayaran', 18) ?></span>
            </div>
            <div class="kpi-value"><?= h(format_rupiah($sisa_tagihan)) ?></div>
            <div class="kpi-sub"><?= $sisa_tagihan <= 0 ? 'Status: Lunas' : 'Belum Lunas' ?></div>
        </div>
    </div>

    <div class="card">
        <div class="card-header">
            <h3 class="card-title">Inventaris Kamar Anda</h3>
        </div>
        <div class="table-wrap">
            <table>
                <thead><tr><th>No</th><th>Nama Barang</th><th>Kondisi</th></tr></thead>
                <tbody>
                    <?php if (!$inv_saya): ?>
                        <tr><td colspan="3" class="empty-state">Tidak ada data inventaris tercatat.</td></tr>
                    <?php else: foreach ($inv_saya as $i => $r): ?>
                        <tr>
                            <td><?= $i + 1 ?></td>
                            <td><strong><?= h($r['nama_barang']) ?></strong></td>
                            <td><span class="badge <?= badge_class($r['kondisi_barang']) ?>"><?= h($r['kondisi_barang']) ?></span></td>
                        </tr>
                    <?php endforeach; endif; ?>
                </tbody>
            </table>
        </div>
    </div>

<?php elseif ($tab === 'pembayaran'):
    $bayar_saya = pg_fetch_all(pg_query_params($conn, "
        SELECT ps.*, k.no_kamar
        FROM pembayaran_sewa ps
        JOIN kontrak_sewa ks ON ks.id_kontrak = ps.id_kontrak
        JOIN kamar k ON k.id_kamar = ks.id_kamar
        WHERE ks.id_penghuni = $1
        ORDER BY ps.tanggal_bayar DESC, ps.no_cicilan DESC
    ", [$id_penghuni])) ?: [];
?>
    <div class="card">
        <div class="card-header">
            <h3 class="card-title">Riwayat Pembayaran Anda (<?= count($bayar_saya) ?>)</h3>
        </div>
        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th>No</th>
                        <th>Kamar</th>
                        <th>Cicilan Ke-</th>
                        <th>Tanggal Bayar</th>
                        <th>Nominal</th>
                        <th>Metode</th>
                        <th>Status</th>
                        <th>Keterangan</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (!$bayar_saya): ?>
                        <tr><td colspan="8" class="empty-state">Belum ada riwayat pembayaran.</td></tr>
                    <?php else: foreach ($bayar_saya as $i => $r): ?>
                        <tr>
                            <td><?= $i + 1 ?></td>
                            <td><strong><?= h($r['no_kamar']) ?></strong></td>
                            <td>#<?= h($r['no_cicilan']) ?></td>
                            <td><?= h($r['tanggal_bayar']) ?></td>
                            <td><?= h(format_rupiah($r['jumlah_bayar'])) ?></td>
                            <td><?= h($r['metode_bayar']) ?></td>
                            <td><span class="badge <?= badge_class($r['status_bayar']) ?>"><?= h($r['status_bayar']) ?></span></td>
                            <td><?= h($r['catatan_excel'] ?? '-') ?></td>
                        </tr>
                    <?php endforeach; endif; ?>
                </tbody>
            </table>
        </div>
    </div>

<?php elseif ($tab === 'lapor'):
    $laporan_saya = $id_kamar_saya !== '' ? (pg_fetch_all(pg_query_params($conn, "
        SELECT lk.*, mb.nama_barang
        FROM laporan_kerusakan lk
        LEFT JOIN master_barang mb ON mb.kode_barang = lk.kode_barang
        WHERE lk.id_kamar = $1
        ORDER BY lk.tanggal_lapor DESC, lk.no_laporan DESC
    ", [$id_kamar_saya])) ?: []) : [];

    $opt_barang_kamar = $id_kamar_saya !== '' ? (pg_fetch_all(pg_query_params($conn, "
        SELECT mb.kode_barang, mb.nama_barang
        FROM inventaris_kamar ik
        JOIN master_barang mb ON mb.kode_barang = ik.kode_barang
        WHERE ik.id_kamar = $1
        ORDER BY mb.nama_barang
    ", [$id_kamar_saya])) ?: []) : [];
?>
    <div class="card">
        <div class="card-header">
            <h3 class="card-title">Laporan Kerusakan Kamar <?= $kontrak_saya ? h($kontrak_saya['no_kamar']) : '' ?> (<?= count($laporan_saya) ?>)</h3>
            <?php if ($id_kamar_saya !== ''): ?>
                <button type="button" class="btn btn-add" onclick="openModal('modal-lapor-saya')">+ Lapor Kerusakan</button>
            <?php endif; ?>
        </div>
        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th>No</th>
                        <th>Barang</th>
                        <th>Tanggal Lapor</th>
                        <th>Deskripsi Kerusakan</th>
                        <th>Status</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (!$laporan_saya): ?>
                        <tr><td colspan="5" class="empty-state">Belum ada laporan kerusakan di kamar Anda.</td></tr>
                    <?php else: foreach ($laporan_saya as $i => $r): ?>
                        <tr>
                            <td><?= $i + 1 ?></td>
                            <td><?= $r['nama_barang'] ? h($r['nama_barang']) : '<small>Umum</small>' ?></td>
                            <td><?= h($r['tanggal_lapor']) ?></td>
                            <td><?= h($r['deskripsi_kerusakan']) ?></td>
                            <td><span class="badge <?= badge_class($r['status_perbaikan']) ?>"><?= h($r['status_perbaikan']) ?></span></td>
                        </tr>
                    <?php endforeach; endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <?php if ($id_kamar_saya !== ''): ?>
        <div id="modal-lapor-saya" class="modal-backdrop" onclick="if (event.target === this) closeModal('modal-lapor-saya')">
            <div class="modal-dialog modal-dialog-sm">
                <div class="modal-header">
                    <h3 class="modal-title">Lapor Kerusakan Kamar <?= h($kontrak_saya['no_kamar']) ?></h3>
                    <button type="button" class="modal-close" onclick="closeModal('modal-lapor-saya')">&times;</button>
                </div>
                <div class="modal-body">
                    <form method="POST" action="?tab=lapor">
                        <div class="form-grid" style="grid-template-columns: 1fr;">
                            <div class="form-group">
                                <label>Barang yang Rusak (Opsional)</label>
                                <select name="kode_barang">
                                    <option value="">-- Kerusakan Umum (Keran, Lampu, Plafon, dll) --</option>
                                    <?php foreach ($opt_barang_kamar as $b): ?>
                                        <option value="<?= h($b['kode_barang']) ?>"><?= h($b['nama_barang']) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="form-group">
                                <label>Deskripsi Kerusakan</label>
                                <textarea name="deskripsi_kerusakan" maxlength="200" rows="3" required placeholder="Jelaskan keluhan kerusakan secara singkat..."></textarea>
                            </div>
                        </div>
                        <div class="form-actions">
                            <button type="submit" name="save_lapor_saya" class="btn btn-primary">Kirim Laporan</button>
                            <button type="button" class="btn btn-secondary" onclick="closeModal('modal-lapor-saya')">Batal</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    <?php endif; ?>
<?php endif; ?>
