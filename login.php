<?php

declare(strict_types=1);

require __DIR__ . '/config.php';
$activeUser = current_user();
if ($activeUser) {
    header('Location: ' . app_url($activeUser['role'] === 'admin' ? 'admin/index.php' : 'index.php'));
    exit;
}

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $loginInput = trim((string) ($_POST['username'] ?? ''));
    $password = (string) ($_POST['password'] ?? '');

    if ($loginInput === '' || $password === '') {
        $error = 'Masukkan username atau email serta kata sandi.';
    } else {
        $account = find_user_for_login($loginInput);

        if ($account && password_verify($password, $account['password'])) {
            session_regenerate_id(true);
            $_SESSION['user_id'] = (int) $account['id'];
            header('Location: ' . app_url($account['role'] === 'admin' ? 'admin/index.php' : 'index.php'));
            exit;
        }
        $error = 'Username / email atau kata sandi salah.';
    }
}

$pageTitle = 'Masuk';
?>
<!doctype html>
<html lang="id">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=5.0">
    <meta name="theme-color" content="#e5e5e5">
    <title>Masuk | Sanggar Kresno</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=DM+Serif+Display&family=Manrope:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="<?= e(asset_url('assets/style.css')) ?>">
</head>

<body class="auth-body">
    <div class="auth-screen-container">
        <div class="auth-card-clean">
            <div class="auth-card-header">
                <a class="brand auth-brand" href="<?= e(app_url('index.php')) ?>">
                    <img class="brand-logo" src="<?= e(asset_url('assets/Logo (1).png')) ?>" alt="Logo Sanggar Kresno">
                    <span class="brand-text">
                        Sanggar <strong>Kresno</strong>
                        <small>Aneka Kue Rumahan &bull; PRE-ORDER</small>
                    </span>
                </a>
            </div>

            <div class="auth-card-intro">
                <h1 class="auth-card-title">Selamat datang</h1>
                <p>Masuk untuk melanjutkan pesanan Anda.</p>
            </div>

            <?php if ($error): ?>
                <div class="notice notice-error"><?= e($error) ?></div>
            <?php endif; ?>

            <form class="auth-clean-form" method="post" action="<?= e(app_url('login.php')) ?>">
                <?= csrf_field() ?>
                
                <div class="form-group-clean">
                    <label for="username">Username atau email</label>
                    <input id="username" type="text" name="username" placeholder="Masukkan username atau email" required autocomplete="username" value="<?= e($_POST['username'] ?? '') ?>">
                </div>

                <div class="form-group-clean">
                    <label for="password">Password</label>
                    <div class="password-field">
                        <input id="password" type="password" name="password" placeholder="Masukkan password" required autocomplete="current-password">
                        <button class="password-toggle" type="button" data-password-toggle="password" aria-label="Tampilkan kata sandi" aria-pressed="false"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M2 12s3.5-6 10-6 10 6 10 6-3.5 6-10 6S2 12 2 12z"></path><circle cx="12" cy="12" r="3"></circle></svg></button>
                    </div>
                </div>

                <button class="button button-solid-black button-full" type="submit">Masuk</button>
                <a class="button button-outline-dark button-full" href="<?= e(app_url('register.php')) ?>">Daftar</a>
            </form>

            <div class="auth-card-footer">
                <a href="<?= e(app_url('index.php')) ?>" class="text-link-subtle">&larr; Kembali ke beranda toko</a>
            </div>
        </div>
    </div>
    <script>
        document.querySelectorAll('[data-password-toggle]').forEach(function(button) {
            button.addEventListener('click', function() {
                const input = document.getElementById(button.dataset.passwordToggle);
                const visible = input.type === 'text';
                input.type = visible ? 'password' : 'text';
                button.innerHTML = visible
                    ? '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M2 12s3.5-6 10-6 10 6 10 6-3.5 6-10 6S2 12 2 12z"></path><circle cx="12" cy="12" r="3"></circle></svg>'
                    : '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M3 3l18 18"></path><path d="M10.6 10.6A3 3 0 0 0 13.4 13.4"></path><path d="M9.9 5.1A10.8 10.8 0 0 1 12 5c6.5 0 10 7 10 7a18.4 18.4 0 0 1-3.2 4.2"></path><path d="M6.1 6.1C3.6 7.8 2 12 2 12a18.7 18.7 0 0 0 6.2 6.4A11 11 0 0 0 12 19c1.2 0 2.3-.2 3.3-.5"></path></svg>';
                button.setAttribute('aria-pressed', visible ? 'false' : 'true');
                button.setAttribute('aria-label', visible ? 'Tampilkan kata sandi' : 'Sembunyikan kata sandi');
            });
        });
    </script>
</body>
</html>
