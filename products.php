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

// บันทึก (เพิ่ม/แก้ไข)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['do'] ?? '') === 'save') {
    if (!csrf_check()) { $errors[] = 'เซสชันหมดอายุ'; }
    $id       = (int)($_POST['id'] ?? 0);
    $sku      = trim($_POST['sku'] ?? '');
    $nameTh   = trim($_POST['name_th'] ?? '');
    $price    = (float)($_POST['price'] ?? 0);
    $cost     = (float)($_POST['cost'] ?? 0);
    $catId    = (int)($_POST['category_id'] ?? 0) ?: null;
    $unit     = trim($_POST['unit'] ?? 'ชิ้น');
    $vatType  = in_array($_POST['vat_type'] ?? '', ['INCLUDE','EXCLUDE','EXEMPT'], true) ? $_POST['vat_type'] : 'INCLUDE';
    $track    = isset($_POST['track_stock']) ? 1 : 0;
    $active   = isset($_POST['is_active']) ? 1 : 0;
    $barcode  = trim($_POST['barcode'] ?? '');

    if ($sku === '') $errors[] = 'กรุณากรอก SKU';
    if ($nameTh === '') $errors[] = 'กรุณากรอกชื่อสินค้า';

    $imageUrl = null;
    if (!$errors) {
        try { $imageUrl = upload_image($_FILES['image'] ?? [], 'products'); }
        catch (Throwable $ex) { $errors[] = $ex->getMessage(); }
    }

    if (!$errors) {
        try {
            $pdo->beginTransaction();
            if ($id > 0) {
                $sql = 'UPDATE products SET sku=?,name_th=?,price=?,cost=?,category_id=?,unit=?,vat_type=?,
                        track_stock=?,is_active=?,row_version=row_version+1,updated_at=NOW(3)';
                $params = [$sku,$nameTh,$price,$cost,$catId,$unit,$vatType,$track,$active];
                if ($imageUrl) { $sql .= ',image_url=?'; $params[] = $imageUrl; }
                $sql .= ' WHERE id=?'; $params[] = $id;
                $pdo->prepare($sql)->execute($params);
            } else {
                $pdo->prepare('INSERT INTO products (uuid,sku,name_th,price,cost,category_id,unit,vat_type,track_stock,is_active,image_url,row_version)
                    VALUES (?,?,?,?,?,?,?,?,?,?,?,1)')
                    ->execute([uuidv4(),$sku,$nameTh,$price,$cost,$catId,$unit,$vatType,$track,$active,$imageUrl]);
                $id = (int)$pdo->lastInsertId();
            }
            if ($barcode !== '') {
                $pdo->prepare('INSERT INTO product_barcodes (barcode,product_id,pack_qty) VALUES (?,?,1)
                    ON DUPLICATE KEY UPDATE product_id=VALUES(product_id)')->execute([$barcode,$id]);
            }
            $pdo->commit();
            flash('บันทึกสินค้าเรียบร้อย');
            redirect('products.php');
        } catch (Throwable $ex) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            $errors[] = str_contains($ex->getMessage(), 'uq_product_sku') ? 'SKU นี้มีอยู่แล้ว' : $ex->getMessage();
        }
    }
    $action = 'form';
}

// ลบ (soft)
if ($action === 'delete' && $editId > 0) {
    $pdo->prepare('UPDATE products SET is_active=0 WHERE id=?')->execute([$editId]);
    flash('ปิดการใช้งานสินค้าแล้ว');
    redirect('products.php');
}

$categories = $pdo->query('SELECT id,name_th FROM categories WHERE is_active=1 ORDER BY sort_order')->fetchAll();

layout_head('สินค้า', $config, $user, 'products');

if ($action === 'form' || $action === 'edit') {
    $p = ['id'=>0,'sku'=>'','name_th'=>'','price'=>'','cost'=>'','category_id'=>'','unit'=>'ชิ้น','vat_type'=>'INCLUDE','track_stock'=>1,'is_active'=>1,'image_url'=>null];
    if ($editId > 0 && $action === 'edit') {
        $st = $pdo->prepare('SELECT * FROM products WHERE id=?'); $st->execute([$editId]);
        $p = $st->fetch() ?: $p;
    } elseif ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $p = array_merge($p, $_POST);
    }
    ?>
    <div class="bar"><h1 style="margin:0"><?= $p['id'] ? 'แก้ไขสินค้า' : 'เพิ่มสินค้า' ?></h1><a class="btn ghost" href="products.php">← กลับ</a></div>
    <?php if ($errors): ?><div class="err"><?= e(implode(' · ', $errors)) ?></div><?php endif; ?>
    <form class="card" method="post" enctype="multipart/form-data">
      <?= csrf_field() ?><input type="hidden" name="do" value="save"><input type="hidden" name="id" value="<?= (int)$p['id'] ?>">
      <div class="row">
        <div><label>SKU *</label><input type="text" name="sku" value="<?= e($p['sku']) ?>" required></div>
        <div><label>บาร์โค้ด</label><input type="text" name="barcode" value=""></div>
      </div>
      <label>ชื่อสินค้า *</label><input type="text" name="name_th" value="<?= e($p['name_th']) ?>" required>
      <div class="row">
        <div><label>ราคาขาย</label><input type="number" step="0.01" name="price" value="<?= e((string)$p['price']) ?>"></div>
        <div><label>ต้นทุน</label><input type="number" step="0.01" name="cost" value="<?= e((string)$p['cost']) ?>"></div>
        <div><label>หน่วย</label><input type="text" name="unit" value="<?= e($p['unit']) ?>"></div>
      </div>
      <div class="row">
        <div><label>หมวดหมู่</label><select name="category_id"><option value="">— ไม่ระบุ —</option>
          <?php foreach ($categories as $c): ?><option value="<?= $c['id'] ?>" <?= (int)$p['category_id']===(int)$c['id']?'selected':'' ?>><?= e($c['name_th']) ?></option><?php endforeach; ?>
        </select></div>
        <div><label>ภาษี</label><select name="vat_type">
          <?php foreach (['INCLUDE'=>'รวม VAT','EXCLUDE'=>'แยก VAT','EXEMPT'=>'ยกเว้น'] as $k=>$v): ?>
          <option value="<?= $k ?>" <?= $p['vat_type']===$k?'selected':'' ?>><?= $v ?></option><?php endforeach; ?>
        </select></div>
      </div>
      <label>รูปสินค้า (สำหรับโหมด Grid)</label><input type="file" name="image" accept="image/*">
      <?php if (!empty($p['image_url'])): ?><div style="margin-top:8px"><img src="<?= e($p['image_url']) ?>" style="height:70px;border-radius:8px"></div><?php endif; ?>
      <div style="margin-top:14px">
        <label style="display:inline-flex;gap:8px;align-items:center;font-weight:400"><input type="checkbox" name="track_stock" <?= $p['track_stock']?'checked':'' ?>> ตัดสต็อก</label>
        <label style="display:inline-flex;gap:8px;align-items:center;font-weight:400;margin-left:20px"><input type="checkbox" name="is_active" <?= $p['is_active']?'checked':'' ?>> เปิดใช้งาน</label>
      </div>
      <div style="margin-top:20px"><button class="btn" type="submit">บันทึก</button></div>
    </form>
    <?php
    layout_foot();
    return;
}

// รายการ
$q = trim($_GET['q'] ?? '');
$where = 'WHERE 1=1'; $params = [];
if ($q !== '') { $where .= ' AND (p.name_th LIKE ? OR p.sku LIKE ?)'; $params[] = "%$q%"; $params[] = "%$q%"; }
$st = $pdo->prepare("SELECT p.*, c.name_th AS cat FROM products p LEFT JOIN categories c ON c.id=p.category_id $where ORDER BY p.id DESC LIMIT 200");
$st->execute($params);
$products = $st->fetchAll();
?>
<div class="bar">
  <h1 style="margin:0">สินค้า</h1>
  <div style="display:flex;gap:10px">
    <form method="get"><input type="text" name="q" value="<?= e($q) ?>" placeholder="ค้นหา ชื่อ/SKU" style="width:220px"></form>
    <a class="btn" href="products.php?action=form">+ เพิ่มสินค้า</a>
  </div>
</div>
<div class="card">
  <?php if (!$products): ?><p class="muted">ยังไม่มีสินค้า — กด “เพิ่มสินค้า” เพื่อเริ่มต้น</p><?php else: ?>
  <table class="tbl">
    <tr><th>รูป</th><th>SKU</th><th>ชื่อ</th><th>หมวด</th><th style="text-align:right">ราคา</th><th>สถานะ</th><th></th></tr>
    <?php foreach ($products as $p): ?>
    <tr>
      <td><?php if ($p['image_url']): ?><img src="<?= e($p['image_url']) ?>" style="height:36px;width:36px;object-fit:cover;border-radius:6px"><?php else: ?><span class="muted">—</span><?php endif; ?></td>
      <td><?= e($p['sku']) ?></td>
      <td><?= e($p['name_th']) ?></td>
      <td class="muted"><?= e($p['cat'] ?? '—') ?></td>
      <td style="text-align:right"><?= money((float)$p['price']) ?></td>
      <td><span class="pill <?= $p['is_active']?'on':'off' ?>"><?= $p['is_active']?'ใช้งาน':'ปิด' ?></span></td>
      <td style="text-align:right;white-space:nowrap">
        <a class="btn ghost sm" href="products.php?action=edit&id=<?= $p['id'] ?>">แก้ไข</a>
        <a class="btn ghost sm" href="products.php?action=delete&id=<?= $p['id'] ?>" onclick="return confirm('ปิดการใช้งานสินค้านี้?')">ลบ</a>
      </td>
    </tr>
    <?php endforeach; ?>
  </table>
  <?php endif; ?>
</div>
<?php layout_foot();
