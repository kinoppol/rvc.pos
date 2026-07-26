<?php
/** จุดเข้าเว็บแอป — ถ้ายังไม่ติดตั้งให้ไป installer */
declare(strict_types=1);

if (!is_file(__DIR__ . '/config/config.php')) {
    header('Location: install.php');
    exit;
}

[$config, $pdo] = require __DIR__ . '/app/bootstrap.php';

// สถานะระบบเบื้องต้น
$branch = $pdo->query('SELECT name FROM branches ORDER BY id LIMIT 1')->fetchColumn();
$productCount = (int)$pdo->query('SELECT COUNT(*) FROM products')->fetchColumn();
?>
<!DOCTYPE html>
<html lang="th">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= htmlspecialchars($config['app']['name']) ?></title>
<style>
  body{margin:0;background:#f5ead8;color:#201e1d;font-family:"Noto Sans Thai",system-ui,sans-serif}
  .wrap{max-width:720px;margin:0 auto;padding:60px 24px}
  h1{font-size:34px;margin:0 0 8px}
  .card{background:#f9f4ed;border:1px solid #dcd3c4;border-radius:16px;padding:24px;margin-top:24px}
  .muted{color:#645c50}
</style>
</head>
<body>
<div class="wrap">
  <h1><?= htmlspecialchars($config['app']['name']) ?></h1>
  <p class="muted">ระบบพร้อมใช้งาน · สาขา: <?= htmlspecialchars((string)$branch) ?></p>
  <div class="card">
    <p>เชื่อมต่อฐานข้อมูลสำเร็จ ✔</p>
    <p class="muted">จำนวนสินค้าในระบบ: <?= $productCount ?> รายการ</p>
    <p class="muted">ติดตั้งเมื่อ: <?= htmlspecialchars($config['installed_at'] ?? '-') ?></p>
  </div>
</div>
</body>
</html>
