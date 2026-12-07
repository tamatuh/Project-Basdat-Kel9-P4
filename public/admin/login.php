<?php
require_once __DIR__ . '/_auth.php';

if (!empty($_SESSION['bm_admin_authenticated'])) {
    header('Location: /admin/');
    exit;
}

$errorMessage = '';
$hash = trim(env_value('ADMIN_PASSWORD_HASH'));
$next = (string) ($_GET['next'] ?? $_POST['next'] ?? '/admin/');
if (!str_starts_with($next, '/admin/') || str_starts_with($next, '//') || str_starts_with($next, '/admin/login.php')) {
    $next = '/admin/';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        bm_auth_check_csrf();
        if ($hash === '') {
            throw new RuntimeException('Password Admin belum diatur. Isi ADMIN_PASSWORD_HASH pada file .env terlebih dahulu.');
        }
        $password = (string) ($_POST['password'] ?? '');
        if (!password_verify($password, $hash)) {
            throw new RuntimeException('Password Admin salah.');
        }
        session_regenerate_id(true);
        $_SESSION['bm_admin_authenticated'] = true;
        $_SESSION['bm_admin_login_at'] = time();
        header('Location: ' . $next);
        exit;
    } catch (Throwable $exception) {
        $errorMessage = $exception->getMessage();
    }
}

page_start('Login Admin', 'admin');
?>
<main class="auth-page">
  <section class="auth-card">
    <a class="brand" href="/">BARBER<span>HOUSE</span></a>
    <p class="eyebrow">AREA TERBATAS</p>
    <h1>Login Admin</h1>
    <p>Masukkan password Admin untuk mengakses pengelolaan barbershop.</p>
    <?php if ($errorMessage !== ''): ?><div class="bm-alert bm-error"><?=e($errorMessage)?></div><?php endif; ?>
    <form method="post" class="bm-form">
      <?=bm_auth_hidden()?>
      <input type="hidden" name="next" value="<?=e($next)?>">
      <label>Password Admin<input type="password" name="password" required autocomplete="current-password" autofocus></label>
      <button class="button button-dark" type="submit">Masuk ke Admin</button>
    </form>
    <a class="text-action" href="/">Kembali ke beranda</a>
  </section>
</main>
<?php page_end(); ?>
