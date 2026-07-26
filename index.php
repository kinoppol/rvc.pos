<?php
/** จุดเข้าเว็บแอป — ส่งต่อไปตามสถานะ */
declare(strict_types=1);

if (!is_file(__DIR__ . '/config/config.php')) {
    header('Location: install.php');
    exit;
}
require __DIR__ . '/app/bootstrap.php';
header('Location: ' . (App\Core\Auth::check() ? 'dashboard.php' : 'login.php'));
exit;
