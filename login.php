<?php
session_start();
require_once __DIR__ . '/db.php';

if (isset($_SESSION['user'])) {
    header('Location: index.php');
    exit;
}

$error = '';
$username_val = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username_val = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';

    if ($username_val === '' || $password === '') {
        $error = 'Username dan password wajib diisi.';
    } else {
        $res = pg_query_params(
            $conn,
            "SELECT id_user, username, password_hash, nama_tampilan, role, id_staf, id_penghuni, status_akun
             FROM public.users
             WHERE username = $1
             LIMIT 1",
            [$username_val]
        );
        $user = $res ? pg_fetch_assoc($res) : null;

        if (!$user || !password_verify($password, $user['password_hash'])) {
            $error = 'Username atau password salah.';
        } elseif ($user['status_akun'] !== 'Aktif') {
            $error = 'Akun Anda sedang nonaktif. Hubungi pengelola.';
        } else {
            pg_query_params($conn, "UPDATE public.users SET last_login = NOW() WHERE id_user = $1", [$user['id_user']]);
            $_SESSION['user'] = [
                'id_user'       => $user['id_user'],
                'username'      => $user['username'],
                'nama_tampilan' => $user['nama_tampilan'],
                'role'          => $user['role'],
                'id_staf'       => $user['id_staf'],
                'id_penghuni'   => $user['id_penghuni'],
            ];
            header('Location: index.php');
            exit;
        }
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Masuk — MyStay Cabang Dramaga</title>
    <link rel="icon" href="asset/logo.jpeg" type="image/jpeg">
    <link rel="stylesheet" href="style.css?v=<?= filemtime(__DIR__ . '/style.css') ?>">
</head>
<body class="login-body">
<div class="login-bg" aria-hidden="true">
    <div class="login-bg-collage">
        <div class="login-bg-tile" style="background-image: url('asset/fotomystay1.jpg');"></div>
        <div class="login-bg-tile" style="background-image: url('asset/fotomystay2.jpg');"></div>
        <div class="login-bg-tile" style="background-image: url('asset/fotomystay3.jpg');"></div>
        <div class="login-bg-tile" style="background-image: url('asset/fotomystay4.jpg');"></div>
        <div class="login-bg-tile" style="background-image: url('asset/fotomystay5.jpg');"></div>
        <div class="login-bg-tile" style="background-image: url('asset/fotomystay6.jpg');"></div>
    </div>
    <div class="login-bg-overlay"></div>
</div>

<div class="login-wrap">
    <div class="login-card">
        <div class="login-brand">
            <img src="asset/logo.jpeg" alt="MyStay Logo" class="login-logo">
            <div class="login-branch-badge">Cabang Dramaga</div>
        </div>

        <?php if ($error !== ''): ?>
            <div class="alert alert-err" style="margin-bottom: 16px;"><?= h($error) ?></div>
        <?php endif; ?>

        <form method="POST" action="login.php">
            <div class="form-group" style="margin-bottom: 14px;">
                <label for="username">Username</label>
                <input type="text" id="username" name="username" required autofocus value="<?= h($username_val) ?>" placeholder="Masukkan username">
            </div>
            <div class="form-group" style="margin-bottom: 20px;">
                <label for="password">Password</label>
                <input type="password" id="password" name="password" required placeholder="Masukkan password">
            </div>
            <button type="submit" class="btn btn-primary" style="width: 100%; padding: 11px;">Masuk</button>
        </form>
    </div>
</div>
</body>
</html>
