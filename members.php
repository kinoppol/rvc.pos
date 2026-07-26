<?php
declare(strict_types=1);
if (!is_file(__DIR__ . '/config/config.php')) { header('Location: install.php'); exit; }
[$config, $pdo] = require __DIR__ . '/app/bootstrap.php';
require __DIR__ . '/app/Support/layout.php';

use App\Core\Auth;
Auth::require();
$user = Auth::user();

$errors = [];
$action = $_GET['action'] ?? 'list';
$editId = (int)($_GET['id'] ?? 0);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['do'] ?? '') === 'save') {
    if (!csrf_check()) $errors[] = 'เซสชันหมดอายุ';
    $id    = (int)($_POST['id'] ?? 0);
    $name  = trim($_POST['name'] ?? '');
    $code  = trim($_POST['code'] ?? '') ?: null;
    $phone = trim($_POST['phone'] ?? '') ?: null;
    $tier  = in_array($_POST['tier'] ?? '', ['SILVER','GOLD','PLATINUM'], true) ? $_POST['tier'] : 'SILVER';
    $credit = (float)($_POST['credit_limit'] ?? 0);
    if ($name === '') $errors[] = 'กรุณากรอกชื่อสมาชิก';
    if (!$errors) {
        try {
            if ($id > 0) {
                $pdo->prepare('UPDATE members SET name=?,code=?,phone=?,tier=?,credit_limit=?,row_version=row_version+1 WHERE id=?')
                    ->execute([$name,$code,$phone,$tier,$credit,$id]);
            } else {
                $pdo->prepare('INSERT INTO members (uuid,name,code,phone,tier,credit_limit,row_version) VALUES (?,?,?,?,?,?,1)')
                    ->execute([uuidv4(),$name,$code,$phone,$tier,$credit]);
            }
            flash('บันทึกสมาชิกเรียบร้อย');
            redirect('members.php');
        } catch (Throwable $ex) {
            $errors[] = str_contains($ex->getMessage(),'uq_member') ? 'รหัส/เบอร์โทรซ้ำกับสมาชิกอื่น' : $ex->getMessage();
        }
    }
    $action = 'form';
}

layout_head('สมาชิก', $config, $user, 'members');

if ($action === 'form' || $action === 'edit') {
    $m = ['id'=>0,'name'=>'','code'=>'','phone'=>'','tier'=>'SILVER','credit_limit'=>0];
    if ($editId > 0 && $action === 'edit') { $s=$pdo->prepare('SELECT * FROM members WHERE id=?'); $s->execute([$editId]); $m=$s->fetch()?:$m; }
    elseif ($_SERVER['REQUEST_METHOD']==='POST') $m=array_merge($m,$_POST);
    ?>
    <div class="bar"><h1 style="margin:0"><?= $m['id']?'แก้ไขสมาชิก':'เพิ่มสมาชิก' ?></h1><a class="btn ghost" href="members.php">← กลับ</a></div>
    <?php if ($errors): ?><div class="err"><?= e(implode(' · ',$errors)) ?></div><?php endif; ?>
    <form class="card" method="post">
      <?= csrf_field() ?><input type="hidden" name="do" value="save"><input type="hidden" name="id" value="<?= (int)$m['id'] ?>">
      <label>ชื่อ *</label><input type="text" name="name" value="<?= e($m['name']) ?>" required>
      <div class="row">
        <div><label>รหัสสมาชิก/บัตร</label><input type="text" name="code" value="<?= e((string)$m['code']) ?>"></div>
        <div><label>เบอร์โทร</label><input type="tel" name="phone" value="<?= e((string)$m['phone']) ?>"></div>
      </div>
      <div class="row">
        <div><label>ระดับ</label><select name="tier"><?php foreach(['SILVER','GOLD','PLATINUM'] as $t): ?><option <?= $m['tier']===$t?'selected':'' ?>><?= $t ?></option><?php endforeach; ?></select></div>
        <div><label>วงเงินเชื่อ</label><input type="number" step="0.01" name="credit_limit" value="<?= e((string)$m['credit_limit']) ?>"></div>
      </div>
      <div style="margin-top:18px"><button class="btn">บันทึก</button></div>
    </form>
    <?php layout_foot(); return;
}

$q = trim($_GET['q'] ?? '');
$where='WHERE is_active=1'; $params=[];
if ($q!==''){ $where.=' AND (name LIKE ? OR code LIKE ? OR phone LIKE ?)'; $params=["%$q%","%$q%","%$q%"]; }
$st=$pdo->prepare("SELECT * FROM members $where ORDER BY id DESC LIMIT 200"); $st->execute($params);
$members=$st->fetchAll();
?>
<div class="bar"><h1 style="margin:0">สมาชิก</h1>
  <div style="display:flex;gap:10px">
    <form method="get"><input type="text" name="q" value="<?= e($q) ?>" placeholder="ค้นหา ชื่อ/รหัส/เบอร์" style="width:220px"></form>
    <a class="btn" href="members.php?action=form">+ เพิ่มสมาชิก</a>
  </div>
</div>
<div class="card">
  <?php if(!$members): ?><p class="muted">ยังไม่มีสมาชิก</p><?php else: ?>
  <table class="tbl">
    <tr><th>รหัส</th><th>ชื่อ</th><th>เบอร์</th><th>ระดับ</th><th style="text-align:right">แต้ม</th><th style="text-align:right">เงินเชื่อ</th><th></th></tr>
    <?php foreach($members as $m): ?>
    <tr><td><?= e((string)$m['code']) ?></td><td><?= e($m['name']) ?></td><td class="muted"><?= e((string)$m['phone']) ?></td>
      <td><span class="pill"><?= e($m['tier']) ?></span></td><td style="text-align:right"><?= number_format($m['points_balance']) ?></td>
      <td style="text-align:right"><?= money((float)$m['credit_used']) ?> / <?= money((float)$m['credit_limit']) ?></td>
      <td style="text-align:right"><a class="btn ghost sm" href="members.php?action=edit&id=<?= $m['id'] ?>">แก้ไข</a></td></tr>
    <?php endforeach; ?>
  </table>
  <?php endif; ?>
</div>
<?php layout_foot();
