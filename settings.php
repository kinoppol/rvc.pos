<?php
declare(strict_types=1);
if (!is_file(__DIR__ . '/config/config.php')) { header('Location: install.php'); exit; }
[$config, $pdo] = require __DIR__ . '/app/bootstrap.php';
require __DIR__ . '/app/Support/layout.php';

use App\Core\Auth;
Auth::require();
$user = Auth::user();
if (!in_array($user['role'], ['OWNER','MANAGER'], true)) {
    layout_head('ตั้งค่า', $config, $user, 'settings');
    echo '<div class="err">เฉพาะผู้จัดการ/เจ้าของเท่านั้นที่เข้าถึงได้</div>';
    layout_foot(); return;
}
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && csrf_check()) {
    $do = $_POST['do'] ?? '';
    try {
        if ($do === 'branch') {
            $pdo->prepare('UPDATE branches SET name=?,vat_rate=?,vat_inclusive=?,address=?,phone=?,tax_id=? WHERE id=?')
                ->execute([trim($_POST['name']??''),(float)($_POST['vat_rate']??7),isset($_POST['vat_inclusive'])?1:0,
                    trim($_POST['address']??''),trim($_POST['phone']??''),trim($_POST['tax_id']??''),(int)$user['branch_id']]);
            flash('บันทึกข้อมูลสาขาแล้ว');
        } elseif ($do === 'method') {
            $pdo->prepare('UPDATE payment_methods SET is_enabled=? WHERE code=?')
                ->execute([isset($_POST['enabled'])?1:0, $_POST['code']??'']);
            flash('อัปเดตวิธีชำระเงินแล้ว');
        } elseif ($do === 'category') {
            $pdo->prepare('INSERT INTO categories (name_th,sort_order) VALUES (?,100)')->execute([trim($_POST['name']??'')]);
            flash('เพิ่มหมวดหมู่แล้ว');
        } elseif ($do === 'user') {
            $u=trim($_POST['username']??''); $p=(string)($_POST['password']??''); $n=trim($_POST['full_name']??'');
            $r=in_array($_POST['role']??'',['OWNER','MANAGER','CASHIER','STAFF'],true)?$_POST['role']:'CASHIER';
            if ($u==='' || strlen($p)<6 || $n==='') throw new RuntimeException('กรอกข้อมูลผู้ใช้ให้ครบ (รหัสผ่าน ≥6 ตัว)');
            $pdo->prepare('INSERT INTO users (uuid,branch_id,username,password_hash,full_name,role) VALUES (?,?,?,?,?,?)')
                ->execute([uuidv4(),$user['branch_id'],$u,password_hash($p,PASSWORD_DEFAULT),$n,$r]);
            flash('เพิ่มผู้ใช้แล้ว');
        }
        redirect('settings.php');
    } catch (Throwable $ex) {
        $errors[] = str_contains($ex->getMessage(),'uq_user_name') ? 'ชื่อผู้ใช้นี้มีอยู่แล้ว' : $ex->getMessage();
    }
}

$br = $pdo->prepare('SELECT * FROM branches WHERE id=?'); $br->execute([(int)$user['branch_id']]); $branch=$br->fetch();
$methods = $pdo->query('SELECT * FROM payment_methods ORDER BY sort_order')->fetchAll();
$cats = $pdo->query('SELECT * FROM categories WHERE is_active=1 ORDER BY sort_order')->fetchAll();
$users = $pdo->query('SELECT id,username,full_name,role,is_active FROM users ORDER BY id')->fetchAll();

layout_head('ตั้งค่า', $config, $user, 'settings');
?>
<h1>ตั้งค่า</h1>
<?php if ($errors): ?><div class="err"><?= e(implode(' · ',$errors)) ?></div><?php endif; ?>

<div class="card">
  <h3 style="margin:0 0 14px">ข้อมูลสาขา &amp; ภาษี</h3>
  <form method="post"><?= csrf_field() ?><input type="hidden" name="do" value="branch">
    <div class="row">
      <div><label>ชื่อสาขา</label><input type="text" name="name" value="<?= e($branch['name']) ?>"></div>
      <div><label>เลขผู้เสียภาษี</label><input type="text" name="tax_id" value="<?= e((string)$branch['tax_id']) ?>"></div>
    </div>
    <div class="row">
      <div><label>อัตรา VAT (%)</label><input type="number" step="0.01" name="vat_rate" value="<?= e((string)$branch['vat_rate']) ?>"></div>
      <div><label>เบอร์โทร</label><input type="text" name="phone" value="<?= e((string)$branch['phone']) ?>"></div>
    </div>
    <label>ที่อยู่</label><input type="text" name="address" value="<?= e((string)$branch['address']) ?>">
    <label style="display:inline-flex;gap:8px;align-items:center;font-weight:400;margin-top:12px"><input type="checkbox" name="vat_inclusive" <?= $branch['vat_inclusive']?'checked':'' ?>> ราคาสินค้ารวม VAT แล้ว</label>
    <div style="margin-top:16px"><button class="btn">บันทึกสาขา</button></div>
  </form>
</div>

<div class="card">
  <h3 style="margin:0 0 14px">วิธีชำระเงิน</h3>
  <table class="tbl"><tr><th>รหัส</th><th>ชื่อ</th><th>สถานะ</th><th></th></tr>
    <?php foreach($methods as $m): ?>
    <tr><td><?= e($m['code']) ?></td><td><?= e($m['label_th']) ?></td>
      <td><span class="pill <?= $m['is_enabled']?'on':'off' ?>"><?= $m['is_enabled']?'เปิด':'ปิด' ?></span></td>
      <td style="text-align:right"><form method="post" style="display:inline"><?= csrf_field() ?>
        <input type="hidden" name="do" value="method"><input type="hidden" name="code" value="<?= e($m['code']) ?>">
        <?php if(!$m['is_enabled']): ?><input type="hidden" name="enabled" value="1"><?php endif; ?>
        <button class="btn ghost sm"><?= $m['is_enabled']?'ปิด':'เปิด' ?></button></form></td></tr>
    <?php endforeach; ?>
  </table>
</div>

<div class="row">
  <div class="card">
    <h3 style="margin:0 0 14px">หมวดหมู่สินค้า</h3>
    <table class="tbl"><?php foreach($cats as $c): ?><tr><td><?= e($c['name_th']) ?></td></tr><?php endforeach; ?></table>
    <form method="post" style="display:flex;gap:8px;margin-top:12px"><?= csrf_field() ?><input type="hidden" name="do" value="category">
      <input type="text" name="name" placeholder="ชื่อหมวดหมู่ใหม่" required><button class="btn">เพิ่ม</button></form>
  </div>
  <div class="card">
    <h3 style="margin:0 0 14px">ผู้ใช้ระบบ</h3>
    <table class="tbl"><tr><th>ผู้ใช้</th><th>ชื่อ</th><th>บทบาท</th></tr>
      <?php foreach($users as $u): ?><tr><td><?= e($u['username']) ?></td><td><?= e($u['full_name']) ?></td><td><span class="pill"><?= e($u['role']) ?></span></td></tr><?php endforeach; ?>
    </table>
    <form method="post" style="margin-top:14px"><?= csrf_field() ?><input type="hidden" name="do" value="user">
      <div class="row"><div><label>ชื่อผู้ใช้</label><input type="text" name="username" required></div>
        <div><label>รหัสผ่าน</label><input type="password" name="password" required></div></div>
      <div class="row"><div><label>ชื่อ-นามสกุล</label><input type="text" name="full_name" required></div>
        <div><label>บทบาท</label><select name="role"><?php foreach(['CASHIER','STAFF','MANAGER','OWNER'] as $r): ?><option><?= $r ?></option><?php endforeach; ?></select></div></div>
      <div style="margin-top:14px"><button class="btn">เพิ่มผู้ใช้</button></div>
    </form>
  </div>
</div>
<?php layout_foot();
