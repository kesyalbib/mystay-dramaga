<?php
$kamar_stats = pg_fetch_assoc(pg_query($conn, "
    SELECT
        COUNT(*) AS total,
        COUNT(*) FILTER (WHERE status_kamar = 'Tersedia') AS tersedia,
        COUNT(*) FILTER (WHERE status_kamar = 'Terisi') AS terisi,
        COUNT(*) FILTER (WHERE status_kamar = 'Maintenance') AS maintenance
    FROM kamar
"));

$penghuni_stats = pg_fetch_assoc(pg_query($conn, "
    SELECT
        (SELECT COUNT(*) FROM penghuni) AS total,
        (SELECT COUNT(*) FROM penghuni_mahasiswa) AS mahasiswa,
        (SELECT COUNT(*) FROM penghuni_pekerja) AS pekerja
"));

$keuangan_stats = pg_fetch_assoc(pg_query($conn, "
    SELECT
        (SELECT COUNT(*) FROM kontrak_sewa WHERE status_kontrak = 'Aktif') AS kontrak_aktif,
        (SELECT COALESCE(SUM(jumlah_bayar), 0) FROM pembayaran_sewa) AS total_bayar,
        (SELECT COALESCE(SUM(biaya_perbaikan), 0) FROM penanganan_kerusakan) AS total_perbaikan,
        (SELECT COUNT(DISTINCT id_kamar) FROM laporan_kerusakan WHERE status_perbaikan <> 'Selesai') AS kamar_perbaikan
"));
$kamar_aman = max(0, (int)$kamar_stats['total'] - (int)$keuangan_stats['kamar_perbaikan']);

$res_kamar_tersedia = pg_query($conn, "
    SELECT id_kamar, no_kamar, lantai, tipe_kamar, harga_sewa_bulanan, status_kamar
    FROM v_kamar_lengkap
    WHERE status_kamar = 'Tersedia'
    ORDER BY no_kamar
");

$res_kerusakan = pg_query($conn, "
    SELECT lk.id_kamar, k.no_kamar, lk.no_laporan, lk.tanggal_lapor, lk.deskripsi_kerusakan, lk.status_perbaikan
    FROM laporan_kerusakan lk
    JOIN kamar k ON k.id_kamar = lk.id_kamar
    WHERE lk.status_perbaikan <> 'Selesai'
    ORDER BY lk.tanggal_lapor DESC
");

$res_kontrak = pg_query($conn, "
    SELECT ks.id_kontrak, p.nama_lengkap, k.no_kamar, ks.tanggal_mulai, ks.tanggal_selesai, ks.total_harga_sewa, ks.status_kontrak
    FROM kontrak_sewa ks
    JOIN penghuni p ON p.id_penghuni = ks.id_penghuni
    JOIN kamar k ON k.id_kamar = ks.id_kamar
    WHERE ks.status_kontrak = 'Aktif'
    ORDER BY ks.tanggal_selesai ASC
    LIMIT 8
");
?>

<div class="kpi-grid">
    <div class="kpi-card">
        <div class="kpi-top">
            <div class="kpi-label">Total Kamar</div>
            <span class="kpi-icon kpi-icon-blue"><?= icon('kamar', 18) ?></span>
        </div>
        <div class="kpi-value"><?= h($kamar_stats['total']) ?></div>
        <div class="kpi-sub">
            <?= h($kamar_stats['tersedia']) ?> Tersedia &middot;
            <?= h($kamar_stats['terisi']) ?> Terisi &middot;
            <?= h($kamar_stats['maintenance']) ?> Maintenance
        </div>
    </div>
    <div class="kpi-card">
        <div class="kpi-top">
            <div class="kpi-label">Total Penghuni</div>
            <span class="kpi-icon kpi-icon-navy"><?= icon('penghuni', 18) ?></span>
        </div>
        <div class="kpi-value"><?= h($penghuni_stats['total']) ?></div>
        <div class="kpi-sub">
            <?= h($penghuni_stats['mahasiswa']) ?> Mahasiswa &middot;
            <?= h($penghuni_stats['pekerja']) ?> Pekerja
        </div>
    </div>
    <div class="kpi-card">
        <div class="kpi-top">
            <div class="kpi-label">Kontrak Aktif</div>
            <span class="kpi-icon kpi-icon-green"><?= icon('kontrak', 18) ?></span>
        </div>
        <div class="kpi-value"><?= h($keuangan_stats['kontrak_aktif']) ?></div>
        <div class="kpi-sub">Total Pemasukan: <?= h(format_rupiah($keuangan_stats['total_bayar'])) ?></div>
    </div>
    <div class="kpi-card">
        <div class="kpi-top">
            <div class="kpi-label">Kamar Diperbaiki</div>
            <span class="kpi-icon kpi-icon-amber"><?= icon('kerusakan', 18) ?></span>
        </div>
        <div class="kpi-value"><?= h($keuangan_stats['kamar_perbaikan']) ?> / <?= h($kamar_stats['total']) ?></div>
        <div class="kpi-sub">
            <?= h($kamar_aman) ?> kamar aman &middot; Biaya: <?= h(format_rupiah($keuangan_stats['total_perbaikan'])) ?>
        </div>
    </div>
</div>

<div class="grid-2">
    <div class="card">
        <div class="card-header">
            <h3 class="card-title">Kamar Tersedia</h3>
            <a href="?tab=kamar&sub=kamar" class="btn btn-sm btn-secondary">Kelola Kamar</a>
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
                    </tr>
                </thead>
                <tbody>
                    <?php if (pg_num_rows($res_kamar_tersedia) === 0): ?>
                        <tr><td colspan="6" class="empty-state">Tidak ada kamar tersedia saat ini.</td></tr>
                    <?php else: $no = 1; while ($r = pg_fetch_assoc($res_kamar_tersedia)): ?>
                        <tr>
                            <td><?= $no++ ?></td>
                            <td><strong><?= h($r['no_kamar']) ?></strong></td>
                            <td>Lantai <?= h($r['lantai']) ?></td>
                            <td><?= h($r['tipe_kamar']) ?></td>
                            <td><?= h(format_rupiah($r['harga_sewa_bulanan'])) ?></td>
                            <td><span class="badge <?= badge_class($r['status_kamar']) ?>"><?= h($r['status_kamar']) ?></span></td>
                        </tr>
                    <?php endwhile; endif; ?>
                </tbody>
            </table>
        </div>
    </div>
    <div class="card">
        <div class="card-header">
            <h3 class="card-title">Laporan Kerusakan Perlu Ditangani</h3>
            <a href="?tab=kerusakan&sub=laporan" class="btn btn-sm btn-secondary">Kelola Laporan</a>
        </div>
        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th>No</th>
                        <th>Kamar</th>
                        <th>Deskripsi</th>
                        <th>Status</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (pg_num_rows($res_kerusakan) === 0): ?>
                        <tr><td colspan="4" class="empty-state">Semua laporan kerusakan sudah selesai.</td></tr>
                    <?php else: $no = 1; while ($r = pg_fetch_assoc($res_kerusakan)): ?>
                        <tr>
                            <td><?= $no++ ?></td>
                            <td><strong><?= h($r['no_kamar']) ?></strong></td>
                            <td><?= h($r['deskripsi_kerusakan']) ?></td>
                            <td><span class="badge <?= badge_class($r['status_perbaikan']) ?>"><?= h($r['status_perbaikan']) ?></span></td>
                        </tr>
                    <?php endwhile; endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<div class="card">
    <div class="card-header">
        <h3 class="card-title">Kontrak Aktif (Segera Berakhir)</h3>
            <a href="?tab=kontrak&sub=kontrak" class="btn btn-sm btn-secondary">Kelola Kontrak</a>
        </div>
        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th>No</th>
                        <th>Penghuni</th>
                        <th>No Kamar</th>
                        <th>Mulai</th>
                        <th>Selesai</th>
                        <th>Total Sewa</th>
                        <th>Status</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (pg_num_rows($res_kontrak) === 0): ?>
                        <tr><td colspan="7" class="empty-state">Belum ada kontrak aktif.</td></tr>
                    <?php else: $no = 1; while ($r = pg_fetch_assoc($res_kontrak)): ?>
                        <tr>
                            <td><?= $no++ ?></td>
                            <td><strong><?= h($r['nama_lengkap']) ?></strong></td>
                            <td><?= h($r['no_kamar']) ?></td>
                            <td><?= h($r['tanggal_mulai']) ?></td>
                            <td><?= h($r['tanggal_selesai']) ?></td>
                            <td><?= h(format_rupiah($r['total_harga_sewa'])) ?></td>
                            <td><span class="badge <?= badge_class($r['status_kontrak']) ?>"><?= h($r['status_kontrak']) ?></span></td>
                        </tr>
                    <?php endwhile; endif; ?>
                </tbody>
            </table>
        </div>
    </div>
