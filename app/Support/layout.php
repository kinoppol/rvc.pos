<?php
/** เลย์เอาต์ร่วม (header/nav + footer) สำหรับหน้าหลังบ้าน */
declare(strict_types=1);

function layout_head(string $title, array $config, array $user, string $active = ''): void {
    $nav = [
        'dashboard' => ['แดชบอร์ด', 'dashboard.php'],
        'pos'       => ['ขายสินค้า', 'pos.php'],
        'products'  => ['สินค้า', 'products.php'],
        'members'   => ['สมาชิก', 'members.php'],
        'reports'   => ['รายงาน', 'reports.php'],
        'settings'  => ['ตั้งค่า', 'settings.php'],
    ];
    ?><!DOCTYPE html>
<html lang="th">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($title) ?> · <?= e($config['app']['name']) ?></title>
<style>
  :root{--bg:#f5ead8;--surface:#ebddc5;--text:#201e1d;--accent:#c67139;--accent2:#7a8a5e;
    --n100:#f9f4ed;--n200:#eee7db;--n300:#dcd3c4;--n400:#c0b6a5;--n600:#82796a;--n700:#645c50;
    --green:#7a8a5e;--red:#b2452d}
  *{box-sizing:border-box}
  body{margin:0;background:var(--bg);color:var(--text);font-family:"Noto Sans Thai",system-ui,sans-serif;-webkit-font-smoothing:antialiased}
  a{color:var(--accent)}
  header.top{background:var(--n100);border-bottom:1px solid var(--n300);padding:0 24px;
    display:flex;align-items:center;justify-content:space-between;gap:16px;flex-wrap:wrap}
  .brand{font-size:19px;font-weight:700;padding:16px 0}
  .dot{width:8px;height:8px;border-radius:50%;background:var(--accent);display:inline-block;margin-right:8px}
  nav{display:flex;gap:2px;flex-wrap:wrap}
  nav a{padding:18px 14px;font-size:14px;font-weight:600;color:var(--n700);text-decoration:none;border-bottom:3px solid transparent}
  nav a.active{color:var(--text);border-bottom-color:var(--accent)}
  nav a:hover{color:var(--text)}
  .who{font-size:13px;color:var(--n700)}
  .who a{margin-left:12px;text-decoration:none}
  .wrap{max-width:1180px;margin:0 auto;padding:28px 24px 80px}
  h1{font-size:25px;margin:0 0 18px}
  .flash{background:#e6efd8;border:1px solid #b9cf96;color:#41521f;border-radius:10px;padding:12px 16px;margin-bottom:18px;font-size:14px}
  .err{background:#f6ddd5;border:1px solid #e0a696;color:#7a2b16;border-radius:10px;padding:12px 16px;margin-bottom:18px;font-size:14px}
  .card{background:var(--n100);border:1px solid var(--n300);border-radius:16px;padding:22px;margin-bottom:20px}
  table.tbl{width:100%;border-collapse:collapse;font-size:14px}
  table.tbl th{text-align:left;padding:10px 12px;border-bottom:2px solid var(--n300);font-size:12px;
    letter-spacing:.04em;text-transform:uppercase;color:var(--n600)}
  table.tbl td{padding:11px 12px;border-bottom:1px solid var(--n200)}
  table.tbl tr:hover td{background:var(--n200)}
  label{display:block;font-size:13px;font-weight:600;margin:12px 0 5px}
  input[type=text],input[type=password],input[type=number],input[type=tel],select,textarea{
    width:100%;padding:10px 12px;border:1px solid var(--n300);border-radius:10px;font-size:14px;font-family:inherit;background:#fff}
  .btn{background:var(--accent);color:#fff;border:0;border-radius:10px;padding:11px 20px;font-size:14px;
    font-weight:600;cursor:pointer;font-family:inherit;text-decoration:none;display:inline-block}
  .btn:hover{background:#b2622d}
  .btn.ghost{background:transparent;color:var(--accent);border:1px solid var(--n300)}
  .btn.ghost:hover{border-color:var(--accent);background:var(--n100)}
  .btn.sm{padding:7px 13px;font-size:13px}
  .btn.danger{background:var(--red)}
  .row{display:flex;gap:16px;flex-wrap:wrap}
  .row>*{flex:1;min-width:180px}
  .pill{font-size:12px;font-weight:600;padding:3px 10px;border-radius:999px;background:var(--n200);color:var(--n700)}
  .pill.on{background:#e6efd8;color:#4f6135}
  .pill.off{background:#f6ddd5;color:#8c2f19}
  .muted{color:var(--n600)}
  .bar{display:flex;justify-content:space-between;align-items:center;gap:12px;margin-bottom:18px;flex-wrap:wrap}
</style>
</head>
<body>
<header class="top">
  <div class="brand"><span class="dot"></span><?= e($config['app']['name']) ?></div>
  <nav>
    <?php foreach ($nav as $k => [$label, $href]): ?>
      <a href="<?= $href ?>" class="<?= $active === $k ? 'active' : '' ?>"><?= e($label) ?></a>
    <?php endforeach; ?>
  </nav>
  <div class="who"><?= e($user['full_name']) ?> · <?= e($user['branch_name']) ?><a href="logout.php">ออกจากระบบ</a></div>
</header>
<div class="wrap">
<?php if ($f = flash()): ?><div class="flash"><?= e($f) ?></div><?php endif; ?>
<?php }

function layout_foot(): void { ?>
</div>
</body>
</html>
<?php }
