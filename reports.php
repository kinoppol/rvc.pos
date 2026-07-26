<?php
declare(strict_types=1);
if (!is_file(__DIR__ . '/config/config.php')) { header('Location: install.php'); exit; }
[$config, $pdo] = require __DIR__ . '/app/bootstrap.php';
require __DIR__ . '/app/Support/layout.php';

use App\Core\Auth;
Auth::require();
$user = Auth::user();

$from = $_GET['from'] ?? date('Y-m-d');
$to   = $_GET['to']   ?? date('Y-m-d');
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $from)) $from = date('Y-m-d');
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $to))   $to   = date('Y-m-d');

$sum = $pdo->prepare("SELECT COUNT(*) c, COALESCE(SUM(grand_total),0) t, COALESCE(SUM(vat_amount),0) v
    FROM sales WHERE status='PAID' AND DATE(occurred_at) BETWEEN ? AND ?");
$sum->execute([$from,$to]); $s = $sum->fetch();

$byMethod = $pdo->prepare("SELECT sp.method_code, COUNT(*) c, SUM(sp.amount) amt
    FROM sale_payments sp JOIN sales s ON s.sale_uuid=sp.sale_uuid
    WHERE s.status='PAID' AND DATE(s.occurred_at) BETWEEN ? AND ? GROUP BY sp.method_code");
$byMethod->execute([$from,$to]); $methods = $byMethod->fetchAll();

$top = $pdo->prepare("SELECT si.name_snapshot, SUM(si.qty) q, SUM(si.line_total) t
    FROM sale_items si JOIN sales s ON s.sale_uuid=si.sale_uuid
    WHERE s.status='PAID' AND DATE(s.occurred_at) BETWEEN ? AND ? GROUP BY si.name_snapshot ORDER BY q DESC LIMIT 10");
$top->execute([$from,$to]); $topItems = $top->fetchAll();

$list = $pdo->prepare("SELECT s.receipt_no,s.occurred_at,s.grand_total,u.full_name
    FROM sales s LEFT JOIN users u ON u.id=s.user_id
    WHERE s.status='PAID' AND DATE(s.occurred_at) BETWEEN ? AND ? ORDER BY s.occurred_at DESC LIMIT 300");
$list->execute([$from,$to]); $bills = $list->fetchAll();

layout_head('รายงาน', $config, $user, 'reports');
?>
<div class="bar">
  <h1 style="margin:0">รายงานยอดขาย</h1>
  <form method="get" style="display:flex;gap:8px;align-items:flex-end">
    <div><label style="margin:0">จาก</label><input type="date" name="from" value="<?= e($from) ?>"></div>
    <div><label style="margin:0">ถึง</label><input type="date" name="to" value="<?= e($to) ?>"></div>
    <button class="btn">ดูรายงาน</button>
  </form>
</div>

<div class="row" style="margin-bottom:22px">
  <div class="card"><div class="muted" style="font-size:12px">จำนวนบิล</div><div style="font-size:26px;font-weight:700"><?= number_format($s['c']) ?></div></div>
  <div class="card"><div class="muted" style="font-size:12px">ยอดขายรวม</div><div style="font-size:26px;font-weight:700"><?= money((float)$s['t']) ?></div></div>
  <div class="card"><div class="muted" style="font-size:12px">VAT รวม</div><div style="font-size:26px;font-weight:700"><?= money((float)$s['v']) ?></div></div>
</div>

<div class="row">
  <div class="card">
    <h3 style="margin:0 0 12px">แยกตามวิธีชำระ</h3>
    <?php if(!$methods): ?><p class="muted">—</p><?php else: ?>
    <table class="tbl"><tr><th>วิธี</th><th style="text-align:right">บิล</th><th style="text-align:right">ยอด</th></tr>
      <?php foreach($methods as $m): ?><tr><td><?= e($m['method_code']) ?></td><td style="text-align:right"><?= number_format($m['c']) ?></td><td style="text-align:right"><?= money((float)$m['amt']) ?></td></tr><?php endforeach; ?>
    </table><?php endif; ?>
  </div>
  <div class="card">
    <h3 style="margin:0 0 12px">สินค้าขายดี</h3>
    <?php if(!$topItems): ?><p class="muted">—</p><?php else: ?>
    <table class="tbl"><tr><th>สินค้า</th><th style="text-align:right">จำนวน</th><th style="text-align:right">ยอด</th></tr>
      <?php foreach($topItems as $t): ?><tr><td><?= e($t['name_snapshot']) ?></td><td style="text-align:right"><?= number_format((float)$t['q'],0) ?></td><td style="text-align:right"><?= money((float)$t['t']) ?></td></tr><?php endforeach; ?>
    </table><?php endif; ?>
  </div>
</div>

<div class="card">
  <h3 style="margin:0 0 12px">รายการบิล</h3>
  <?php if(!$bills): ?><p class="muted">ไม่มีรายการในช่วงที่เลือก</p><?php else: ?>
  <table class="tbl"><tr><th>เลขที่</th><th>เวลา</th><th>พนักงาน</th><th style="text-align:right">ยอดรวม</th></tr>
    <?php foreach($bills as $b): ?><tr><td><?= e($b['receipt_no']) ?></td><td class="muted"><?= e($b['occurred_at']) ?></td><td><?= e((string)$b['full_name']) ?></td><td style="text-align:right"><?= money((float)$b['grand_total']) ?></td></tr><?php endforeach; ?>
  </table><?php endif; ?>
</div>
<?php layout_foot();
