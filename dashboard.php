<?php
declare(strict_types=1);
if (!is_file(__DIR__ . '/config/config.php')) { header('Location: install.php'); exit; }
[$config, $pdo] = require __DIR__ . '/app/bootstrap.php';
require __DIR__ . '/app/Support/layout.php';

use App\Core\Auth;
Auth::require();
$user = Auth::user();

$stats = [
    'revenue'  => (float)$pdo->query("SELECT COALESCE(SUM(grand_total),0) FROM sales WHERE DATE(occurred_at)=CURDATE() AND status='PAID'")->fetchColumn(),
    'sales'    => (int)$pdo->query("SELECT COUNT(*) FROM sales WHERE DATE(occurred_at)=CURDATE() AND status='PAID'")->fetchColumn(),
    'products' => (int)$pdo->query('SELECT COUNT(*) FROM products WHERE is_active=1')->fetchColumn(),
    'members'  => (int)$pdo->query('SELECT COUNT(*) FROM members WHERE is_active=1')->fetchColumn(),
];
$recent = $pdo->query("SELECT receipt_no, grand_total, occurred_at FROM sales WHERE status='PAID' ORDER BY occurred_at DESC LIMIT 8")->fetchAll();

layout_head('แดชบอร์ด', $config, $user, 'dashboard');
?>
<h1>แดชบอร์ด · <?= date('d/m/Y') ?></h1>
<div class="row" style="margin-bottom:24px">
  <div class="card"><div class="muted" style="font-size:12px">ยอดขายวันนี้</div><div style="font-size:28px;font-weight:700"><?= money($stats['revenue']) ?></div></div>
  <div class="card"><div class="muted" style="font-size:12px">บิลวันนี้</div><div style="font-size:28px;font-weight:700"><?= number_format($stats['sales']) ?></div></div>
  <div class="card"><div class="muted" style="font-size:12px">สินค้า</div><div style="font-size:28px;font-weight:700"><?= number_format($stats['products']) ?></div></div>
  <div class="card"><div class="muted" style="font-size:12px">สมาชิก</div><div style="font-size:28px;font-weight:700"><?= number_format($stats['members']) ?></div></div>
</div>

<div class="bar"><a class="btn" href="pos.php">+ เปิดหน้าขาย (POS)</a></div>

<div class="card">
  <h3 style="margin:0 0 12px">บิลล่าสุด</h3>
  <?php if (!$recent): ?><p class="muted">ยังไม่มีรายการขาย</p><?php else: ?>
  <table class="tbl">
    <tr><th>เลขที่ใบเสร็จ</th><th>เวลา</th><th style="text-align:right">ยอดรวม</th></tr>
    <?php foreach ($recent as $r): ?>
    <tr><td><?= e($r['receipt_no']) ?></td><td class="muted"><?= e($r['occurred_at']) ?></td><td style="text-align:right"><?= money((float)$r['grand_total']) ?></td></tr>
    <?php endforeach; ?>
  </table>
  <?php endif; ?>
</div>
<?php layout_foot();
