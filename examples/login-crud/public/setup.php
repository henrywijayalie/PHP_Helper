<?php
declare(strict_types=1);
require_once __DIR__ . '/_bootstrap.php';

$setupToken = config()->get('SETUP_TOKEN', '');
if (strlen($setupToken) < 24) {
    failRequest(404, 'Not found.');
}
if (!installationOpen(db())) {
    failRequest(404, 'Not found.');
}
if (!startWeb()) {
    redirect('/setup.php');
}

$errors = [];
$username = 'admin';
$fullName = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    if (!hash_equals($setupToken, post('setup_token'))) {
        failRequest(403, 'Invalid setup credentials.');
    }
    $username = strtolower(trim(post('username')));
    $fullName = trim(post('full_name'));
    $password = post('password');
    $errors = validateUser($username, $fullName, 'ADMIN', '1', $password, true);
    if ($password !== post('password_confirmation')) {
        $errors[] = 'Konfirmasi password tidak cocok.';
    }
    if ($errors === []) {
        try {
            createFirstAdmin($username, $fullName, $password);
        } catch (DomainException $e) {
            failRequest(409, 'Installation is closed.');
        }
        SessionHelper::destroy();
        redirect('/login.php');
    }
} elseif ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    failRequest(405, 'Method not allowed.');
}
pageStart('Setup — Administrator');
echo '<p>Instalasi awal. Masukkan token dari file .env, lalu buat akun administrator.</p>';
foreach ($errors as $error) {
    echo '<p class="error">' . h($error) . '</p>';
}
?>
<form class="panel login" method="post" action="<?= h(appUrl('/setup.php')) ?>">
    <input type="hidden" name="csrf" value="<?= h(csrf()) ?>">
    <label>Setup token <input name="setup_token" type="password" autocomplete="off" required></label>
    <label>Username <input name="username" value="<?= h($username) ?>" maxlength="50" autocomplete="username" required></label>
    <label>Nama lengkap <input name="full_name" value="<?= h($fullName) ?>" maxlength="100" required></label>
    <label>Password <input name="password" type="password" autocomplete="new-password" required></label>
    <label>Konfirmasi password <input name="password_confirmation" type="password" autocomplete="new-password" required></label>
    <p>Gunakan password 12–72 byte.</p>
    <button>Buat administrator</button>
</form>
<?php pageEnd(); ?>
