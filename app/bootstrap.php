<?php
/** จุดเริ่มต้นแอป — โหลด config + autoloader + เชื่อมต่อฐานข้อมูล */
declare(strict_types=1);

define('BASE_PATH', dirname(__DIR__));
define('CONFIG_FILE', BASE_PATH . '/config/config.php');

// ยังไม่ได้ติดตั้ง → ส่งไป installer
if (!is_file(CONFIG_FILE)) {
    if (PHP_SAPI !== 'cli') {
        header('Location: install.php');
    }
    exit;
}

$config = require CONFIG_FILE;

date_default_timezone_set($config['app']['timezone'] ?? 'Asia/Bangkok');

// autoloader แบบง่าย (PSR-4: App\ => app/)
spl_autoload_register(function (string $class): void {
    $prefix = 'App\\';
    if (str_starts_with($class, $prefix)) {
        $rel  = str_replace('\\', '/', substr($class, strlen($prefix)));
        $file = BASE_PATH . '/app/' . $rel . '.php';
        if (is_file($file)) {
            require $file;
        }
    }
});

require BASE_PATH . '/app/Support/helpers.php';

$pdo = App\Core\Database::connect($config['db']);

return [$config, $pdo];
