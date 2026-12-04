<?php
if (PHP_SAPI !== 'cli') {
    exit;
}
require __DIR__ . '/../app/bootstrap.php';

$local = __DIR__ . '/../config/local.php';
$config = require is_file($local) ? $local : __DIR__ . '/../config/example.php';
$directory = dirname($config['database']);
if (!is_dir($directory)) {
    mkdir($directory, 0777, true);
}

db()->beginTransaction();
db()->exec(file_get_contents(__DIR__ . '/schema.sql'));
if (in_array('--demo', $argv, true)) {
    $accounts = [
        ['測試管理員', 'admin@example.test', 'admin'],
        ['測試老師', 'teacher@example.test', 'teacher'],
        ['第二位老師', 'teacher2@example.test', 'teacher'],
        ['測試借用者', 'borrower@example.test', 'borrower'],
    ];
    $hash = password_hash('DemoSpace2026!', PASSWORD_DEFAULT);
    foreach ($accounts as [$name, $email, $role]) {
        query("INSERT INTO users (name, email, role, password_hash, status)
            VALUES (?, ?, ?, ?, 'approved') ON CONFLICT(email) DO NOTHING", [$name, $email, $role, $hash]);
    }
    foreach ([['M101', '一樓一般教室', 45], ['M201', '二樓電腦教室', 36], ['M301', '三樓研討室', 24]] as $room) {
        query('INSERT INTO classrooms (code, name, capacity) VALUES (?, ?, ?) ON CONFLICT(code) DO NOTHING', $room);
    }
}
db()->commit();
echo "Database initialized.\n";
