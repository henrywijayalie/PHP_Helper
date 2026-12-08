<?php
declare(strict_types=1);
require_once __DIR__ . '/_bootstrap.php';
startWeb();
$actor = currentUser();
$actorId = (int)$actor['id'];
$method = $_SERVER['REQUEST_METHOD'];
// Logout is the only authenticated action permitted without a valid license.
if ($method === 'POST' && post('action') === 'logout') {
    verifyCsrf();
    SessionHelper::destroy();
    redirect('/login.php');
}
requireAppLicense();
$error = [];
if ($method === 'POST') {
    verifyCsrf();
    $action = post('action');
    requireAdmin($actor);
    if (!in_array($action, ['create','update','delete'], true)) {
        failRequest(400, 'Unknown action.');
    }
    $id = $action === 'create' ? null : idValue(post('id'));
    $username = strtolower(trim(post('username')));
    $fullName = trim(post('full_name'));
    $role = post('role');
    $active = post('active');
    $password = post('password');
    if ($action === 'delete' && post('confirm') !== '1') {
        $error[] = 'Konfirmasi penghapusan diperlukan.';
    }
    if ($action !== 'delete') {
        $error = validateUser($username, $fullName, $role, $active, $password, $action === 'create');
    }
    if ($id === $actorId && ($action === 'delete' || $role !== 'ADMIN' || $active !== '1')) {
        $error[] = 'Admin tidak boleh menghapus, menonaktifkan atau menurunkan role akun sendiri.';
    }
    if ($error === []) {
        try {
            db_transaction(db(), static function (PDO $pdo) use ($actor, $actorId, $action, $id, $username, $fullName, $role, $active, $password): void {
                // Recheck the actor under a row lock before privileged writes.
                $stmt = db_query($pdo, 'SELECT role, active, auth_version FROM users WHERE id = ? FOR UPDATE', [$actorId]);
                try { $locked = $stmt->fetch(PDO::FETCH_ASSOC); } finally { $stmt->closeCursor(); }
                if (!$locked || $locked['role'] !== 'ADMIN' || (int)$locked['active'] !== 1
                    || (int)$locked['auth_version'] !== (int)$actor['auth_version']) {
                    throw new DomainException('Admin privileges changed. Sign in again.');
                }
                if ($action === 'create') {
                    db_insert($pdo, 'users', [
                        'username'=>$username, 'full_name'=>$fullName, 'role'=>$role,
                        'active'=>(int)$active, 'password_hash'=>password_hash($password, PASSWORD_DEFAULT),
                    ]);
                    return;
                }
                $stmt = db_query($pdo, 'SELECT id, role, active FROM users WHERE id = ? FOR UPDATE', [$id]);
                try { $target = $stmt->fetch(PDO::FETCH_ASSOC); } finally { $stmt->closeCursor(); }
                if (!$target) { throw new DomainException('User tidak ditemukan.'); }
                if ($action === 'delete') {
                    db_delete($pdo, 'users', ['id'=>$id]);
                    return;
                }
                $data = ['username'=>$username, 'full_name'=>$fullName, 'role'=>$role, 'active'=>(int)$active];
                if ($password !== '') { $data['password_hash'] = password_hash($password, PASSWORD_DEFAULT); }
                db_update($pdo, 'users', $data, ['id'=>$id]);
                if ($password !== '' || $role !== $target['role'] || (int)$active !== (int)$target['active']) {
                    db_execute($pdo, 'UPDATE users SET auth_version = auth_version + 1 WHERE id = ?', [$id], ['warningPolicy'=>'ERROR']);
                }
            });
            SessionHelper::set('flash', 'Perubahan berhasil disimpan.');
            SessionHelper::close();
            redirect('/index.php?menu=users');
        } catch (DomainException $e) {
            $error[] = $e->getMessage();
        } catch (DbQueryException $e) {
            // Avoid displaying SQL or raw DB diagnostics.
            if ($e->sqlState === '23000') { $error[] = 'Username sudah digunakan atau constraint database menolak perubahan.'; }
            else { throw $e; }
        }
    }
    $menu = 'users';
} elseif ($method === 'GET') {
    $menu = $_GET['menu'] ?? 'dashboard';
} else {
    failRequest(405, 'Method not allowed.');
}

if ($menu === 'dashboard') {
    $today = DateHelper::indonesia(new DateTimeImmutable('now', new DateTimeZone('Asia/Jakarta')), true);
    $total = $activeCount = null;
    if ($actor['role'] === 'ADMIN') {
        $total = NumberHelper::format(db_count(db(), 'users'));
        $activeCount = NumberHelper::format(db_count(db(), 'users', ['active'=>1]));
    }
    pageStart('Dashboard', $actor);
    echo '<div class="panel"><h2>Selamat datang, ' . h($actor['full_name']) . '</h2><p>' . h($today) . '</p><p>Role: ' . h($actor['role']) . '</p></div>';
    if ($actor['role'] === 'ADMIN') {
        echo '<div class="cards"><div class="panel"><p>Total user</p><h2>' . h($total) . '</h2></div><div class="panel"><p>User aktif</p><h2>' . h($activeCount) . '</h2></div></div>';
    }
    pageEnd();
    exit;
}
if ($menu !== 'users') { failRequest(404, 'Not found.'); }
requireAdmin($actor);
$edit = null;
if (isset($_GET['edit']) && $method === 'GET') {
    $edit = db_select_one(db(), 'users', ['id'=>idValue($_GET['edit'])], [
        'columns'=>['id','username','full_name','role','active'],
    ]);
    if ($edit === null) { failRequest(404, 'User not found.'); }
}
if ($method === 'POST' && in_array($action, ['create','update'], true) && $error !== []) {
    $edit = ['id'=>$id,'username'=>$username,'full_name'=>$fullName,'role'=>$role,'active'=>$active];
}
$page = isset($_GET['page']) ? idValue($_GET['page']) : 1;
$rows = db_paginate(db(), 'users', [], $page, 25, [
    'columns'=>['id','username','full_name','role','active','created_at'],
    'orderBy'=>[['id','ASC']],
]);
$flash = SessionHelper::get('flash');
SessionHelper::remove('flash');
pageStart('Master User', $actor);
if (is_string($flash)) { echo '<p class="success">' . h($flash) . '</p>'; }
foreach ($error as $message) { echo '<p class="error">' . h($message) . '</p>'; }
$editing = isset($edit['id']);
?>
<section class="panel">
<h2><?= $editing ? 'Edit User' : 'Tambah User' ?></h2>
<form method="post" action="<?= h(appUrl('/index.php?menu=users')) ?>" class="user-form">
<input type="hidden" name="csrf" value="<?= h(csrf()) ?>">
<input type="hidden" name="action" value="<?= $editing ? 'update' : 'create' ?>">
<?php if ($editing): ?><input type="hidden" name="id" value="<?= h($edit['id']) ?>"><?php endif; ?>
<label>Username <input name="username" maxlength="50" value="<?= h($edit['username'] ?? '') ?>" required></label>
<label>Nama <input name="full_name" maxlength="100" value="<?= h($edit['full_name'] ?? '') ?>" required></label>
<label>Role <select name="role"><option value="USER" <?= ($edit['role'] ?? 'USER') === 'USER' ? 'selected' : '' ?>>USER</option><option value="ADMIN" <?= ($edit['role'] ?? '') === 'ADMIN' ? 'selected' : '' ?>>ADMIN</option></select></label>
<label>Status <select name="active"><option value="1" <?= (int)($edit['active'] ?? 1) === 1 ? 'selected' : '' ?>>Aktif</option><option value="0" <?= (int)($edit['active'] ?? 1) === 0 ? 'selected' : '' ?>>Nonaktif</option></select></label>
<label>Password <?= $editing ? '(kosongkan jika tidak berubah)' : '' ?> <input name="password" type="password" autocomplete="new-password" <?= $editing ? '' : 'required' ?>></label>
<button>Simpan</button>
<?php if ($editing): ?><a href="<?= h(appUrl('/index.php?menu=users')) ?>">Batal</a><?php endif; ?>
</form></section>
<section class="panel table-wrap"><h2>Daftar User</h2>
<table><thead><tr><th>ID</th><th>Username</th><th>Nama</th><th>Role</th><th>Status</th><th>Aksi</th></tr></thead><tbody>
<?php foreach ($rows['data'] as $row): ?>
<tr><td><?= h($row['id']) ?></td><td><?= h($row['username']) ?></td><td><?= h($row['full_name']) ?></td><td><?= h($row['role']) ?></td><td><?= (int)$row['active'] === 1 ? 'Aktif' : 'Nonaktif' ?></td><td class="actions">
<a href="<?= h(appUrl('/index.php?menu=users&edit=' . $row['id'])) ?>">Edit</a>
<?php if ((int)$row['id'] !== $actorId): ?>
<form method="post" action="<?= h(appUrl('/index.php?menu=users')) ?>"><input type="hidden" name="csrf" value="<?= h(csrf()) ?>"><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= h($row['id']) ?>"><label class="confirm"><input type="checkbox" name="confirm" value="1" required> Konfirmasi</label><button class="danger">Hapus</button></form>
<?php endif; ?>
</td></tr>
<?php endforeach; ?>
</tbody></table>
<p>Total: <?= h($rows['totalRecords']) ?> · Halaman <?= h($page) ?></p>
<?php if ($rows['hasPreviousPage']): ?><a href="<?= h(appUrl('/index.php?menu=users&page=' . ($page-1))) ?>">Sebelumnya</a><?php endif; ?>
<?php if ($rows['hasNextPage']): ?><a href="<?= h(appUrl('/index.php?menu=users&page=' . ($page+1))) ?>">Berikutnya</a><?php endif; ?>
</section>
<?php pageEnd(); ?>
