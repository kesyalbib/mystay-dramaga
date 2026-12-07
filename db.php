<?php
$host     = getenv('DB_HOST') ?: 'localhost';
$port     = getenv('DB_PORT') ?: '5432';
$dbname   = getenv('DB_NAME') ?: 'mystay_dramaga';
$user     = getenv('DB_USER') ?: 'postgres';
$password = getenv('DB_PASS') ?: 'password_lokal_kamu';
$sslmode  = getenv('DB_SSLMODE') ?: 'prefer'; // Cloud seperti Neon wajib 'require'

$conn_str = "host=$host port=$port dbname=$dbname user=$user password=$password sslmode=$sslmode";
$conn = pg_connect($conn_str);

if (!$conn) {
    die("Koneksi database gagal: " . pg_last_error());
}

if (!function_exists('h')) {
    function h($value) {
        return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
    }
}

if (!function_exists('format_rupiah')) {
    function format_rupiah($angka) {
        return 'Rp ' . number_format((float)$angka, 0, ',', '.');
    }
}

if (!function_exists('sync_kamar_status')) {
    /**
     * Dipakai saat kontrak dihapus (trigger kontrak hanya berjalan pada INSERT/UPDATE).
     */
    function sync_kamar_status($conn, $id_kamar) {
        $cek_kontrak = pg_fetch_assoc(pg_query_params(
            $conn,
            "SELECT COUNT(*) AS cnt FROM kontrak_sewa WHERE id_kamar = $1 AND status_kontrak = 'Aktif'",
            [$id_kamar]
        ));
        if ((int)$cek_kontrak['cnt'] > 0) {
            pg_query_params($conn, "UPDATE kamar SET status_kamar = 'Terisi' WHERE id_kamar = $1", [$id_kamar]);
            return;
        }
        pg_query_params($conn, "UPDATE kamar SET status_kamar = 'Tersedia' WHERE id_kamar = $1 AND status_kamar = 'Terisi'", [$id_kamar]);
    }
}

if (!function_exists('friendly_db_error')) {
    function friendly_db_error($conn) {
        $err = pg_last_error($conn);
        if (strpos($err, 'duplicate key') !== false) {
            return 'Data dengan kode/nomor tersebut sudah terdaftar (duplikat).';
        }
        if (strpos($err, 'violates foreign key constraint') !== false) {
            return 'Data tidak dapat diubah/dihapus karena masih terhubung dengan data lain.';
        }
        return $err;
    }
}
?>
