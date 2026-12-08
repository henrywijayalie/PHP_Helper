<?php

declare(strict_types=1);

// This standalone audit application is served only by HttpAudit.py on loopback.
if (PHP_SAPI !== 'cli-server' || ($_SERVER['REMOTE_ADDR'] ?? '') !== '127.0.0.1') {
    http_response_code(404);
    return;
}
foreach (['QueryHelper.php','SessionHelper/SessionHelper.php','EnvHelper/EnvHelper.php', 'Utilities/ValidationHelper.php'] as $file) {
    require_once dirname(__DIR__) . '/' . $file;
}
$env = EnvHelper::load(dirname($_SERVER['DOCUMENT_ROOT']) . '/fixture.env');
$database = $env->required('DB_NAME');
if (preg_match('/\Aaudit_crud_[0-9a-f]{16}\z/', $database) !== 1) {
    throw new RuntimeException('Use a disposable MySQL fixture.');
}
$pdo = new PDO('mysql:host=127.0.0.1;port=' . $env->getInt('DB_PORT') . ";dbname=$database;charset=utf8mb4",
    $env->required('DB_USER'), $env->required('DB_PASSWORD'), [PDO::ATTR_EMULATE_PREPARES=>false]);
SessionHelper::start(secure:false, name:'ISSUE1CRUD', cookiePath:$env->required('COOKIE_PATH'));

function auditReply(int $status, array $data): never
{
    http_response_code($status);
    header('Content-Type: application/json');
    echo json_encode($data, JSON_THROW_ON_ERROR);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    if (!SessionHelper::has('csrf')) {
        SessionHelper::set('csrf', bin2hex(random_bytes(32)));
    }
    auditReply(200, ['csrf'=>SessionHelper::get('csrf'), 'signedIn'=>SessionHelper::isAuthenticated()]);
}
$params = json_decode(file_get_contents('php://input'), true, flags:JSON_THROW_ON_ERROR);
if (!is_string($params['csrf'] ?? null) || !hash_equals((string)SessionHelper::get('csrf'), $params['csrf'])) {
    auditReply(403, ['error'=>'csrf']);
}
$action = $params['action'] ?? '';
if ($action === 'login') {
    $row = db_select_one($pdo, 'users', ['username'=>$params['username']]);
    if ($row === null || !password_verify($params['password'], $row['password_hash'])) {
        auditReply(401, ['error'=>'credentials']);
    }
    SessionHelper::regenerate();
    SessionHelper::set('user_id', (int)$row['id']);
    auditReply(200, ['role'=>$row['role']]);
}
SessionHelper::requireLoginApi();
if ($action === 'logout') {
    SessionHelper::destroy();
    auditReply(200, ['signedIn'=>false]);
}
$actor = db_select_one($pdo, 'users', ['id'=>SessionHelper::get('user_id')]);
if ($actor === null || $actor['role'] !== 'ADMIN' || (int)$actor['active'] !== 1) {
    auditReply(403, ['error'=>'role']);
}
if (!ValidationHelper::length($params['username'] ?? null, 1, 50)) {
    auditReply(400, ['error'=>'username']);
}
try {
    $rows = db_transaction($pdo, static function (PDO $pdo) use ($action, $params): int {
        $where = ['username'=>$params['username']];
        return match ($action) {
            'create' => db_insert($pdo, 'users', $where + ['full_name'=>'Audit fixture', 'role'=>'USER',
                'password_hash'=>password_hash($params['password'], PASSWORD_DEFAULT)]),
            'update' => db_update($pdo, 'users', ['full_name'=>'Renamed fixture'], $where),
            'delete' => db_delete($pdo, 'users', $where),
            'rollback' => (static function () use ($pdo, $where): never {
                db_update($pdo, 'users', ['full_name'=>'Should roll back'], $where);
                throw new DomainException('fixture rollback');
            })(),
            'read' => db_count($pdo, 'users', $where + ['full_name'=>'Renamed fixture']),
            default => throw new DomainException('Unknown fixture action'),
        };
    });
} catch (DomainException|DbQueryException) {
    auditReply(409, ['error'=>'fixture transaction']);
}
auditReply(200, ['rows'=>$rows]);
