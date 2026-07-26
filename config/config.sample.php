<?php
/**
 * ไฟล์ตั้งค่าตัวอย่าง — install.php จะสร้าง config/config.php จากค่าที่กรอก
 * ห้าม commit config.php จริงลง git (มีข้อมูล credential)
 */
return [
    'app' => [
        'name'     => 'RVC POS',
        'env'      => 'production',   // production | development
        'base_url' => '',            // เช่น http://localhost/rvc.pos
        'timezone' => 'Asia/Bangkok',
        'key'      => '',            // HMAC/secret key (สุ่มตอนติดตั้ง)
    ],
    'db' => [
        'host'    => '127.0.0.1',
        'port'    => 3306,
        'name'    => 'rvc_pos',
        'user'    => 'root',
        'pass'    => '',
        'charset' => 'utf8mb4',
    ],
    'paths' => [
        'uploads' => __DIR__ . '/../uploads',
        'storage' => __DIR__ . '/../storage',
    ],
    'installed_at' => null,
];
