<?php
session_start();
error_reporting(E_ALL);
ini_set('display_errors', 1);

if (!isset($_SESSION['user'])) {
    header('Location: login.php');
    exit;
}

require_once __DIR__ . '/db.php';

$current_user = $_SESSION['user'];
$is_penghuni = ($current_user['role'] === 'Penghuni');

if ($is_penghuni) {
    $tabs = [
        'portal'     => ['label' => 'Kamar & Tagihan', 'title' => 'Portal Penghuni', 'subtitle' => 'Informasi kamar, kontrak sewa, dan status tagihan Anda'],
        'pembayaran' => ['label' => 'Riwayat Pembayaran', 'title' => 'Riwayat Pembayaran Sewa', 'subtitle' => 'Catatan cicilan dan status pelunasan sewa Anda'],
        'lapor'      => ['label' => 'Lapor Kerusakan', 'title' => 'Laporan Kerusakan Kamar', 'subtitle' => 'Laporkan kerusakan di kamar Anda dan pantau proses perbaikannya'],
    ];
    $default_tab = 'portal';
} else {
    $tabs = [
        'dashboard' => ['label' => 'Dashboard', 'title' => 'Ringkasan Operasional', 'subtitle' => 'Pantau ketersediaan kamar, penghuni, kontrak, dan perbaikan di MyStay Cabang Dramaga'],
        'kamar'     => ['label' => 'Kamar & Inventaris', 'title' => 'Data Kamar & Inventaris', 'subtitle' => 'Kelola unit kamar dan kelengkapan barang di setiap kamar'],
        'penghuni'  => ['label' => 'Penghuni', 'title' => 'Data Penghuni Kos', 'subtitle' => 'Kelola data diri penghuni, kontak wali, serta profil mahasiswa atau pekerja'],
        'kontrak'   => ['label' => 'Kontrak & Pembayaran', 'title' => 'Kontrak Sewa & Pembayaran', 'subtitle' => 'Kelola masa sewa kamar dan riwayat cicilan pembayaran penghuni'],
        'kerusakan' => ['label' => 'Kerusakan & Perbaikan', 'title' => 'Laporan & Perbaikan Kerusakan', 'subtitle' => 'Catat laporan kerusakan kamar dan tindak lanjut perbaikannya'],
        'staf'      => ['label' => 'Staf & Tukang', 'title' => 'Staf Operasional & Tukang', 'subtitle' => 'Kelola data staf pengelola, staf pengganti, dan mitra tukang'],
    ];
    $default_tab = 'dashboard';
}

$tab = $_GET['tab'] ?? $default_tab;
if (!array_key_exists($tab, $tabs)) {
    $tab = $default_tab;
}

$pesan = '';
$pesan_type = 'ok';

function set_flash($msg, $type = 'ok') {
    global $pesan, $pesan_type;
    $pesan = $msg;
    $pesan_type = $type;
}

function icon($name, $size = 17) {
    $icons = [
        'dashboard' => '<rect x="3" y="3" width="7" height="7" rx="1.5"/><rect x="14" y="3" width="7" height="7" rx="1.5"/><rect x="3" y="14" width="7" height="7" rx="1.5"/><rect x="14" y="14" width="7" height="7" rx="1.5"/>',
        'kamar'     => '<path d="M3 9.5L12 3l9 6.5V20a1 1 0 0 1-1 1h-5v-6H9v6H4a1 1 0 0 1-1-1V9.5z"/>',
        'penghuni'  => '<path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/>',
        'kontrak'   => '<path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="8" y1="13" x2="16" y2="13"/><line x1="8" y1="17" x2="13" y2="17"/>',
        'kerusakan' => '<path d="M14.7 6.3a1 1 0 0 0 0 1.4l1.6 1.6a1 1 0 0 0 1.4 0l3.77-3.77a6 6 0 0 1-7.94 7.94l-6.91 6.91a2.12 2.12 0 0 1-3-3l6.91-6.91a6 6 0 0 1 7.94-7.94l-3.76 3.76z"/>',
        'staf'      => '<path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><polyline points="16 11 18 13 22 9"/>',
        'portal'    => '<path d="M3 9.5L12 3l9 6.5V20a1 1 0 0 1-1 1h-5v-6H9v6H4a1 1 0 0 1-1-1V9.5z"/>',
        'pembayaran'=> '<rect x="2" y="5" width="20" height="14" rx="2"/><line x1="2" y1="10" x2="22" y2="10"/>',
        'lapor'     => '<path d="M14.7 6.3a1 1 0 0 0 0 1.4l1.6 1.6a1 1 0 0 0 1.4 0l3.77-3.77a6 6 0 0 1-7.94 7.94l-6.91 6.91a2.12 2.12 0 0 1-3-3l6.91-6.91a6 6 0 0 1 7.94-7.94l-3.76 3.76z"/>',
    ];
    $body = $icons[$name] ?? '';
    return '<svg width="' . (int)$size . '" height="' . (int)$size . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $body . '</svg>';
}

function badge_class($status) {
    $map = [
        'Tersedia'        => 'badge-green',
        'Aktif'           => 'badge-green',
        'Lunas'           => 'badge-green',
        'Baik'            => 'badge-green',
        'Selesai'         => 'badge-blue',
        'Terisi'          => 'badge-blue',
        'Mencicil'        => 'badge-amber',
        'Dalam Perbaikan' => 'badge-amber',
        'Pending'         => 'badge-red',
        'Maintenance'     => 'badge-red',
        'Tunggakan'       => 'badge-red',
        'Rusak'           => 'badge-red',
    ];
    return $map[$status] ?? 'badge-gray';
}

ob_start();
if ($is_penghuni) {
    include __DIR__ . '/pages/portal.php';
} else {
    include __DIR__ . '/pages/' . $tab . '.php';
}
$page_content = ob_get_clean();
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>MyStay Dramaga — <?= h($tabs[$tab]['title']) ?></title>
    <link rel="icon" href="asset/logo.jpeg" type="image/jpeg">
    <link rel="stylesheet" href="style.css?v=<?= filemtime(__DIR__ . '/style.css') ?>">
</head>
<body>
<div class="layout">
    <aside class="sidebar">
        <div class="brand">
            <div class="brand-logo-wrap">
                <img src="asset/logo.jpeg" alt="MyStay Logo" class="brand-logo">
            </div>
            <span class="brand-branch">Cabang Dramaga</span>
        </div>
        <nav class="nav-menu">
            <?php foreach ($tabs as $key => $info): ?>
                <a href="?tab=<?= h($key) ?>" class="nav-link <?= $tab === $key ? 'active' : '' ?>">
                    <span class="nav-icon"><?= icon($key, 17) ?></span>
                    <span><?= h($info['label']) ?></span>
                </a>
            <?php endforeach; ?>
        </nav>
        <div class="sidebar-user">
            <?php $display_name = trim(preg_replace('/\s*\([^)]*\)$/', '', $current_user['nama_tampilan'])); ?>
            <div class="sidebar-user-card">
                <span class="sidebar-avatar"><?= h(strtoupper(substr($display_name, 0, 1))) ?></span>
                <div class="sidebar-user-name" title="<?= h($display_name) ?>"><?= h($display_name) ?></div>
            </div>
            <a href="logout.php" class="btn-logout"
               data-confirm="Apakah Anda yakin ingin keluar?"
               data-confirm-title="Konfirmasi Keluar"
               data-confirm-sub="Anda perlu login kembali untuk mengakses sistem."
               data-confirm-btn="Ya, Keluar">
                <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><polyline points="16 17 21 12 16 7"/><line x1="21" y1="12" x2="9" y2="12"/></svg>
                <span>Keluar</span>
            </a>
        </div>
    </aside>

    <main class="main-content">
        <div class="page-header">
            <div>
                <h2><?= h($tabs[$tab]['title']) ?></h2>
                <div class="page-subtitle"><?= h($tabs[$tab]['subtitle']) ?></div>
            </div>
        </div>

        <?= $page_content ?>
    </main>
</div>

<?php if ($pesan !== ''): ?>
    <div class="popup-toast <?= $pesan_type === 'err' ? 'popup-err' : '' ?>" id="popupToast" role="alert">
        <span class="popup-icon"><?= $pesan_type === 'err' ? '!' : '✓' ?></span>
        <div class="popup-body">
            <div class="popup-title"><?= $pesan_type === 'err' ? 'Gagal / Perhatian' : 'Berhasil' ?></div>
            <div class="popup-msg"><?= h($pesan) ?></div>
        </div>
        <button type="button" class="popup-close" onclick="closePopup()" aria-label="Tutup">&times;</button>
    </div>
<?php endif; ?>

<div id="modal-confirm" class="modal-backdrop" onclick="if (event.target === this) closeModal('modal-confirm')">
    <div class="modal-dialog confirm-dialog">
        <div class="modal-header">
            <h3 class="modal-title" id="confirmTitle">Konfirmasi Hapus</h3>
            <button type="button" class="modal-close" onclick="closeModal('modal-confirm')">&times;</button>
        </div>
        <div class="modal-body">
            <div class="confirm-content">
                <span class="confirm-icon">!</span>
                <div class="confirm-text" id="confirmMsg">Apakah Anda yakin ingin menghapus data ini?</div>
                <div class="confirm-sub" id="confirmSub">Tindakan ini tidak dapat dibatalkan.</div>
            </div>
            <div class="confirm-actions">
                <button type="button" class="btn btn-secondary" onclick="closeModal('modal-confirm')">Batal</button>
                <a href="#" id="confirmProceedBtn" class="btn btn-confirm-danger">Ya, Hapus</a>
            </div>
        </div>
    </div>
</div>

<script>
function openModal(id) {
    var el = document.getElementById(id);
    if (el) el.classList.add('open');
}
function closeModal(id, redirectUrl) {
    if (redirectUrl) {
        window.location.href = redirectUrl;
        return;
    }
    var el = document.getElementById(id);
    if (el) el.classList.remove('open');
}
function closePopup() {
    var t = document.getElementById('popupToast');
    if (t) t.remove();
}
document.addEventListener('click', function (e) {
    var target = e.target.closest('[data-confirm]');
    if (!target) return;
    e.preventDefault();
    document.getElementById('confirmTitle').textContent = target.getAttribute('data-confirm-title') || 'Konfirmasi Hapus';
    document.getElementById('confirmMsg').textContent = target.getAttribute('data-confirm');
    document.getElementById('confirmSub').textContent = target.getAttribute('data-confirm-sub') || 'Tindakan ini tidak dapat dibatalkan.';
    var proceedBtn = document.getElementById('confirmProceedBtn');
    proceedBtn.textContent = target.getAttribute('data-confirm-btn') || 'Ya, Hapus';
    proceedBtn.setAttribute('href', target.getAttribute('href'));
    openModal('modal-confirm');
});
document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape') {
        document.querySelectorAll('.modal-backdrop.open').forEach(function (m) {
            var cancelUrl = m.getAttribute('data-cancel-url');
            if (cancelUrl) {
                window.location.href = cancelUrl;
            } else {
                m.classList.remove('open');
            }
        });
    }
});
(function () {
    var t = document.getElementById('popupToast');
    if (t) {
        setTimeout(function () { if (t.parentNode) t.remove(); }, 4500);
    }
})();
</script>
</body>
</html>
