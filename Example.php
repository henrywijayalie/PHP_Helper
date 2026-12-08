<?php

declare(strict_types=1);

require_once __DIR__ . '/QueryHelper.php';

$db = new PDO('sqlite::memory:', options: [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$db->exec('PRAGMA foreign_keys = ON');
db_execute($db, 'CREATE TABLE roles (id INTEGER PRIMARY KEY, name TEXT NOT NULL)');
db_execute($db, 'CREATE TABLE users (
    id INTEGER PRIMARY KEY,
    name TEXT NOT NULL,
    role_id INTEGER REFERENCES roles(id),
    status TEXT NOT NULL DEFAULT \'ACTIVE\',
    disabled_at TEXT
)');
db_execute($db, 'CREATE TABLE archive (id INTEGER PRIMARY KEY, full_name TEXT NOT NULL)');

db_insert($db, 'roles', ['id' => 1, 'name' => 'ADMIN']);
$userId = db_transaction($db, static function (PDO $db): string {
    db_insert($db, 'users', ['name' => 'Henry', 'role_id' => 1]);
    return db_last_insert_id($db);
});
db_insert_batch($db, 'users', [
    ['name' => 'Kevin', 'role_id' => 1],
    ['role_id' => 1, 'name' => 'Nadia'],
]);

$columns = [['u.id', 'id'], 'u.name', ['r.name', 'role_name']];
$where = ['AND', [
    ['u.status' => 'ACTIVE'],
    ['OR', [['u.name', 'LIKE', 'H%'], ['u.name', 'IN', ['Kevin', 'Nadia']]]],
    ['u.disabled_at', 'IS NULL'],
]];
$listed = db_select($db, ['users', 'u'], $where, [
    'columns' => $columns,
    'joins' => [['INNER', ['roles', 'r'], ['u.role_id', '=', new DbColumn('r.id')]]],
    'orderBy' => ['u.name', 'u.id'],
]);
$roleStats = db_select($db, 'users', [], [
    'columns' => ['role_id', [new DbRaw('COUNT(*)'), 'user_count']],
    'groupBy' => ['role_id'],
    'having' => [new DbRaw('COUNT(*)'), '>=', 2],
]);
$first = db_select_one($db, 'users', ['id' => (int) $userId]);
$found = null;
$nullable = db_scalar($db, 'SELECT disabled_at FROM users WHERE id = ?', [(int) $userId], $found);
$exists = db_exists($db, 'users', ['id' => (int) $userId], [
    'tableWhitelist' => ['users'],
    'columnWhitelist' => ['id'],
]);
$total = db_count($db, 'users');
$page = db_paginate($db, 'users', [], 1, 2, ['orderBy' => [['name', 'ASC'], 'id']]);

$stmt = db_query($db, 'SELECT name FROM users WHERE id = :id', ['id' => (int) $userId]);
$custom = $stmt->fetchAll(PDO::FETCH_ASSOC);
$stmt->closeCursor();
$streamed = iterator_count(db_stream($db, 'SELECT id FROM users ORDER BY id'));
$archived = db_bulkCopy($db, 'archive', $listed, ['columnMapping' => ['id' => 'id', 'full_name' => 'name']]);
$updated = db_update($db, 'users', ['status' => 'INACTIVE'], ['name' => 'Nadia']);
$deleted = db_delete($db, 'users', ['status' => 'INACTIVE']);

echo json_encode([
    'userId' => $userId,
    'first' => $first,
    'nullable' => $nullable,
    'scalarFound' => $found,
    'exists' => $exists,
    'totalBeforeDelete' => $total,
    'joined' => $listed,
    'roleStats' => $roleStats,
    'page' => $page,
    'custom' => $custom,
    'streamed' => $streamed,
    'archived' => $archived['rowsCommitted'],
    'updated' => $updated,
    'deleted' => $deleted,
], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR), PHP_EOL;
