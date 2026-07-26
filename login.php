<?php
declare(strict_types=1);

if (!is_file(__DIR__ . '/config/config.php')) {
    header('Location: install.php');
    exit;
}
[$config, $pdo] = require __DIR__ . '/app/bootstrap.php';

use App\Core\Auth;

Auth::start();
if (Auth::check()) {
    header('Location: dashboard.php');
    exit;
}

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (($_POST['csrf'] ?? '') !== ($_SESSION['csrf'] ?? '_')) {
        $error = 'เซสชันหมดอายุ กรุณาลองใหม่';
    } elseif (Auth::attempt($pdo, trim($_POST['username'] ?? ''), (string)($_POST['password'] ?? ''))) {
        header('Location: dashboard.php');
        exit;
    } else {
        $error = 'ชื่อผู้ใช้หรือรหัสผ่านไม่ถูกต้อง';
    }
}
$_SESSION['csrf'] = $_SESSION['csrf'] ?? bin2hex(random_bytes(16));
?>
<!DOCTYPE html>
<html lang="th">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>เข้าสู่ระบบ · <?= htmlspecialchars($config['app']['name']) ?></title>
<style>
  :root{--bg:#f5ead8;--text:#201e1d;--accent:#c67139;--n100:#f9f4ed;--n300:#dcd3c4;--n600:#82796a;--n700:#645c50}
  *{box-sizing:border-box}
  body{margin:0;background:var(--bg);color:var(--text);font-family:"Noto Sans Thai",system-ui,sans-serif;
    min-height:100vh;display:flex;align-items:center;justify-content:center;padding:24px}
  .box{width:100%;max-width:400px;background:var(--n100);border:1px solid var(--n300);border-radius:20px;padding:36px}
  .dot{width:8px;height:8px;border-radius:50%;background:var(--accent);display:inline-block;margin-right:8px}
  .brand{font-size:12px;letter-spacing:.08em;text-transform:uppercase;color:var(--n600);font-family:ui-monospace,monospace}
  h1{font-size:26px;margin:10px 0 4px}
  .sub{color:var(--n700);font-size:14px;margin:0 0 24px}
  label{display:block;font-size:13px;font-weight:600;margin:14px 0 5px}
  input{width:100%;padding:11px 13px;border:1px solid var(--n300);border-radius:10px;font-size:14px;font-family:inherit;background:#fff}
  .btn{width:100%;background:var(--accent);color:#fff;border:0;border-radius:12px;padding:13px;font-size:15px;
    font-weight:600;cursor:pointer;font-family:inherit;margin-top:22px}
  .btn:hover{background:#b2622d}
  .err{background:#f6ddd5;border:1px solid #e0a696;color:#7a2b16;border-radius:10px;padding:10px 14px;font-size:14px;margin-bottom:16px}
</style>
</head>
<body>
  <form class="box" method="post">
    <div class="brand"><span class="dot"></span>RVC POS</div>
    <h1>เข้าสู่ระบบ</h1>
    <p class="sub">ระบบขายหน้าร้าน</p>
    <?php if ($error): ?><div class="err"><?= htmlspecialchars($error) ?></div><?php endif; ?>
    <input type="hidden" name="csrf" value="<?= htmlspecialchars($_SESSION['csrf']) ?>">
    <label>ชื่อผู้ใช้</label>
    <input type="text" name="username" autofocus required>
    <label>รหัสผ่าน</label>
    <input type="password" name="password" required>
    <button class="btn" type="submit">เข้าสู่ระบบ →</button>
  </form>
</body>
</html>
