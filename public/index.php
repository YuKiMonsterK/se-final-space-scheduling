<?php
require __DIR__ . '/../app/bootstrap.php';

session_set_cookie_params(['httponly' => true, 'samesite' => 'Lax', 'path' => '/']);
session_start();
$_SESSION['csrf'] ??= bin2hex(random_bytes(32));
$isPost = $_SERVER['REQUEST_METHOD'] === 'POST';
if ($isPost && (!is_string($_POST['csrf'] ?? null) || !hash_equals($_SESSION['csrf'], $_POST['csrf']))) {
    abort_request(403, '表單已失效，請重新整理。');
}

$page = $_GET['page'] ?? 'home';
$routes = [
    'home' => 'app/home.php',
    'login' => 'app/accounts.php',
    'register' => 'app/accounts.php',
    'logout' => 'app/accounts.php',
    'accounts' => 'app/accounts.php',
    'spaces' => 'modules/spaces/index.php',
    'borrow' => 'modules/borrow/index.php',
    'schedule' => 'modules/schedule/index.php',
];
if (!is_string($page) || !isset($routes[$page])) {
    abort_request(404, '找不到頁面。');
}

$title = '管院空間與排課';
ob_start();
require __DIR__ . '/../' . $routes[$page];
$content = ob_get_clean();
$user = current_user();
require __DIR__ . '/../app/layout.php';
