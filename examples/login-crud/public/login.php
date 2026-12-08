<?php
declare(strict_types=1);
require_once __DIR__ . '/_bootstrap.php';

if (!startWeb()) { redirect('/login.php'); }
if (SessionHelper::isAuthenticated()) { redirect('/index.php'); }

$error = '';
$username = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $username = strtolower(trim(post('username')));
    $password = post('password');
    // Generic failure for invalid account, disabled account or incorrect password.
    if (preg_match('/\A[a-z0-9_.-]{3,50}\z/', $username) && strlen($password) <= 72
        && !str_contains($password, "\0")) {
        $user = db_select_one(db(), 'users', ['username'=>$username], [
            'columns'=>['id','password_hash','active','auth_version'],
        ]);
        // Same password-verification operation even for unknown usernames.
        $hash = $user['password_hash'] ?? '$2y$12$LQv3c1yqBWVHxkd0LHAkCOY1u0D8xBQXbfWo0dThEO/bXlMeZ/pEu';
        $verified = password_verify($password, $hash);
        if ($user !== null && $verified && (int)$user['active'] === 1) {
            SessionHelper::regenerate();
            SessionHelper::clear();
            SessionHelper::set('user_id', (int)$user['id']);
            SessionHelper::set('auth_version', (int)$user['auth_version']);
            SessionHelper::set('app_license', checkLicenseAtLogin());
            SessionHelper::close();
            redirect('/index.php');
        }
    }
    $error = 'Username atau password salah.';
} elseif ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    failRequest(405, 'Method not allowed.');
}
pageStart('Login');
if ($error !== '') { echo '<p class="error">' . h($error) . '</p>'; }
?>
<form class="panel login" method="post" action="<?= h(appUrl('/login.php')) ?>">
    <input type="hidden" name="csrf" value="<?= h(csrf()) ?>">
    <label>Username <input name="username" value="<?= h($username) ?>" maxlength="50" autocomplete="username" required></label>
    <label>Password <input name="password" type="password" autocomplete="current-password" required></label>
    <button>Masuk</button>
</form>
<?php pageEnd(); ?>
