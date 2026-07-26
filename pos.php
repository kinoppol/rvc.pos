<?php
declare(strict_types=1);
if (!is_file(__DIR__ . '/config/config.php')) { header('Location: install.php'); exit; }
[$config, $pdo] = require __DIR__ . '/app/bootstrap.php';

use App\Core\Auth;
Auth::require();
$user = Auth::user();
$branchId = (int)($user['branch_id'] ?? 0);

// ------- API: checkout -------
if (($_GET['action'] ?? '') === 'checkout') {
    header('Content-Type: application/json; charset=utf-8');
    try {
        $payload = json_decode(file_get_contents('php://input'), true, 512, JSON_THROW_ON_ERROR);
        if (!hash_equals($_SESSION['csrf'] ?? '', (string)($payload['csrf'] ?? ''))) {
            throw new RuntimeException('เซสชันหมดอายุ');
        }
        $items   = $payload['items'] ?? [];
        $method  = preg_replace('/[^A-Z]/', '', strtoupper($payload['method'] ?? 'CASH'));
        $tendered = (float)($payload['tendered'] ?? 0);
        if (!$items) throw new RuntimeException('ตะกร้าว่าง');

        // ข้อมูลสาขา / VAT
        $br = $pdo->prepare('SELECT vat_rate,vat_inclusive FROM branches WHERE id=?');
        $br->execute([$branchId]); $branch = $br->fetch() ?: ['vat_rate'=>7,'vat_inclusive'=>1];

        $pdo->beginTransaction();
        $subtotal = 0.0; $lines = [];
        $lineNo = 0;
        foreach ($items as $it) {
            $pid = (int)($it['id'] ?? 0);
            $qty = max(0.001, (float)($it['qty'] ?? 1));
            $ps = $pdo->prepare('SELECT id,name_th,price,track_stock FROM products WHERE id=? AND is_active=1');
            $ps->execute([$pid]); $prod = $ps->fetch();
            if (!$prod) throw new RuntimeException("ไม่พบสินค้า #{$pid}");
            $lineTotal = round($prod['price'] * $qty, 2);
            $subtotal += $lineTotal;
            $lines[] = ['no'=>++$lineNo,'pid'=>$pid,'name'=>$prod['name_th'],'qty'=>$qty,
                        'price'=>(float)$prod['price'],'total'=>$lineTotal,'track'=>(int)$prod['track_stock']];
        }
        $grand = round($subtotal, 2);
        $rate  = (float)$branch['vat_rate'];
        $vat   = $branch['vat_inclusive']
            ? round($grand * $rate / (100 + $rate), 2)
            : round($grand * $rate / 100, 2);
        if (!$branch['vat_inclusive']) $grand = round($grand + $vat, 2);
        $change = $method === 'CASH' ? max(0, round($tendered - $grand, 2)) : 0.0;

        $saleUuid = uuidv4();
        $receipt  = 'R' . date('ymd') . '-' . str_pad((string)((int)$pdo->query("SELECT COUNT(*)+1 FROM sales WHERE DATE(occurred_at)=CURDATE()")->fetchColumn()), 4, '0', STR_PAD_LEFT);

        $pdo->prepare('INSERT INTO sales (sale_uuid,receipt_no,branch_id,user_id,subtotal,discount_total,vat_amount,grand_total,status,sync_status,occurred_at)
            VALUES (?,?,?,?,?,?,?,?,"PAID","SYNCED",NOW(3))')
            ->execute([$saleUuid,$receipt,$branchId,$user['id'],$subtotal,0,$vat,$grand]);

        $insItem = $pdo->prepare('INSERT INTO sale_items (sale_uuid,line_no,product_id,name_snapshot,qty,unit_price,discount,line_total) VALUES (?,?,?,?,?,?,0,?)');
        $insLedger = $pdo->prepare('INSERT INTO stock_ledger (uuid,branch_id,product_id,qty_delta,reason,ref_type,ref_uuid,terminal_id,occurred_at,recorded_at)
            VALUES (?,?,?,?,"SALE","SALE",?,NULL,NOW(3),NOW(3))');
        $upBal = $pdo->prepare('INSERT INTO stock_balance (branch_id,product_id,qty_on_hand,row_version) VALUES (?,?,?,1)
            ON DUPLICATE KEY UPDATE qty_on_hand=qty_on_hand+VALUES(qty_on_hand),row_version=row_version+1');
        foreach ($lines as $l) {
            $insItem->execute([$saleUuid,$l['no'],$l['pid'],$l['name'],$l['qty'],$l['price'],$l['total']]);
            if ($l['track']) {
                $insLedger->execute([uuidv4(),$branchId,$l['pid'],-$l['qty'],$saleUuid]);
                $upBal->execute([$branchId,$l['pid'],-$l['qty']]);
            }
        }
        $pdo->prepare('INSERT INTO sale_payments (sale_uuid,method_code,amount,change_amount) VALUES (?,?,?,?)')
            ->execute([$saleUuid,$method,$grand,$change]);

        $pdo->commit();
        echo json_encode(['ok'=>true,'receipt'=>$receipt,'grand'=>$grand,'vat'=>$vat,'change'=>$change]);
    } catch (Throwable $ex) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        http_response_code(400);
        echo json_encode(['ok'=>false,'error'=>$ex->getMessage()]);
    }
    exit;
}

// ------- หน้า POS -------
$products = $pdo->query('SELECT p.id,p.sku,p.name_th,p.price,p.image_url,c.name_th AS cat
    FROM products p LEFT JOIN categories c ON c.id=p.category_id
    WHERE p.is_active=1 ORDER BY p.name_th LIMIT 500')->fetchAll();
$methods = $pdo->query('SELECT code,label_th FROM payment_methods WHERE is_enabled=1 ORDER BY sort_order')->fetchAll();
$token = csrf_token();
?>
<!DOCTYPE html>
<html lang="th">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>ขายสินค้า · <?= e($config['app']['name']) ?></title>
<style>
  :root{--bg:#f5ead8;--text:#201e1d;--accent:#c67139;--accent2:#7a8a5e;--n100:#f9f4ed;--n200:#eee7db;--n300:#dcd3c4;--n600:#82796a;--n700:#645c50;--red:#b2452d}
  *{box-sizing:border-box}
  body{margin:0;background:var(--bg);color:var(--text);font-family:"Noto Sans Thai",system-ui,sans-serif;height:100vh;display:flex;flex-direction:column}
  .top{background:var(--n100);border-bottom:1px solid var(--n300);padding:12px 20px;display:flex;align-items:center;justify-content:space-between;gap:12px}
  .top .brand{font-weight:700}
  .top a{color:var(--accent);text-decoration:none;font-size:14px}
  .main{flex:1;display:grid;grid-template-columns:1fr 400px;overflow:hidden}
  .left{padding:16px 20px;overflow:auto}
  .toolbar{display:flex;gap:10px;margin-bottom:14px}
  .toolbar input{flex:1;padding:11px 14px;border:1px solid var(--n300);border-radius:10px;font-size:15px;font-family:inherit}
  .toggle{display:flex;border:1px solid var(--n300);border-radius:10px;overflow:hidden}
  .toggle button{border:0;background:var(--n100);padding:0 16px;cursor:pointer;font-family:inherit;font-weight:600;color:var(--n700)}
  .toggle button.on{background:var(--accent);color:#fff}
  .grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(140px,1fr));gap:12px}
  .prod{background:var(--n100);border:1px solid var(--n300);border-radius:12px;padding:12px;cursor:pointer;text-align:left;font-family:inherit}
  .prod:hover{border-color:var(--accent)}
  .prod img{width:100%;height:80px;object-fit:cover;border-radius:8px;margin-bottom:8px}
  .prod .ph{width:100%;height:80px;border-radius:8px;margin-bottom:8px;background:var(--n200);display:flex;align-items:center;justify-content:center;color:var(--n600);font-size:12px}
  .prod .nm{font-size:14px;font-weight:600;line-height:1.3}
  .prod .pr{color:var(--accent);font-weight:700;margin-top:4px}
  /* list mode */
  body.list .grid{display:block}
  body.list .prod{display:flex;align-items:center;gap:12px;margin-bottom:8px;padding:10px 14px}
  body.list .prod img,body.list .prod .ph{width:44px;height:44px;margin:0}
  body.list .prod .pr{margin:0 0 0 auto}
  .cart{background:var(--n100);border-left:1px solid var(--n300);display:flex;flex-direction:column}
  .cart h2{margin:0;padding:16px 20px;border-bottom:1px solid var(--n300);font-size:17px}
  .items{flex:1;overflow:auto;padding:8px 12px}
  .ci{display:flex;align-items:center;gap:8px;padding:8px;border-bottom:1px solid var(--n200)}
  .ci .nm{flex:1;font-size:14px}
  .ci .qty{display:flex;align-items:center;gap:6px}
  .ci .qty button{width:26px;height:26px;border:1px solid var(--n300);background:#fff;border-radius:6px;cursor:pointer;font-size:15px}
  .ci .lt{width:74px;text-align:right;font-weight:600}
  .ci .rm{color:var(--red);cursor:pointer;border:0;background:none;font-size:16px}
  .sum{padding:16px 20px;border-top:1px solid var(--n300)}
  .sum .r{display:flex;justify-content:space-between;font-size:14px;margin-bottom:6px;color:var(--n700)}
  .sum .grand{font-size:24px;font-weight:800;color:var(--text)}
  .pay{padding:0 20px 20px;display:grid;grid-template-columns:1fr 1fr;gap:8px}
  .pay button{padding:12px;border:1px solid var(--n300);background:#fff;border-radius:10px;cursor:pointer;font-family:inherit;font-weight:600}
  .pay button:hover{border-color:var(--accent)}
  .empty{color:var(--n600);text-align:center;padding:40px 20px}
  dialog{border:0;border-radius:16px;padding:0;max-width:340px;width:90%}
  dialog .in{padding:24px;text-align:center}
  dialog h3{margin:0 0 8px}
  dialog input{width:100%;padding:12px;font-size:18px;text-align:center;border:1px solid var(--n300);border-radius:10px;margin:12px 0}
  .btn{background:var(--accent);color:#fff;border:0;border-radius:10px;padding:12px 20px;font-weight:700;cursor:pointer;font-family:inherit;font-size:15px;width:100%}
  .ok-box{color:#41521f}
</style>
</head>
<body class="grid-mode">
<div class="top">
  <div class="brand">🧾 ขายสินค้า · <?= e($user['branch_name']) ?></div>
  <div><span style="color:var(--n700);font-size:14px;margin-right:16px"><?= e($user['full_name']) ?></span><a href="dashboard.php">← แดชบอร์ด</a></div>
</div>
<div class="main">
  <div class="left">
    <div class="toolbar">
      <input id="search" placeholder="ค้นหาสินค้า / สแกนบาร์โค้ด SKU" autofocus>
      <div class="toggle">
        <button id="mGrid" class="on" onclick="setMode('grid')">Grid</button>
        <button id="mList" onclick="setMode('list')">List</button>
      </div>
    </div>
    <div class="grid" id="plist"></div>
  </div>
  <div class="cart">
    <h2>ตะกร้า</h2>
    <div class="items" id="cart"><div class="empty">ยังไม่มีสินค้าในตะกร้า</div></div>
    <div class="sum">
      <div class="r"><span>ยอดรวมย่อย</span><span id="sub">฿0.00</span></div>
      <div class="r"><span>VAT</span><span id="vat">฿0.00</span></div>
      <div class="r grand"><span>รวมทั้งสิ้น</span><span id="grand">฿0.00</span></div>
    </div>
    <div class="pay" id="pay">
      <?php foreach ($methods as $m): ?>
        <button onclick="checkout('<?= e($m['code']) ?>')"><?= e($m['label_th']) ?></button>
      <?php endforeach; ?>
    </div>
  </div>
</div>

<dialog id="cashDlg"><div class="in">
  <h3>รับเงินสด</h3>
  <div class="muted">ยอดที่ต้องชำระ <strong id="cashDue"></strong></div>
  <input id="cashIn" type="number" inputmode="decimal" placeholder="จำนวนเงินที่รับ">
  <div id="cashChange" style="margin-bottom:12px;font-weight:600"></div>
  <button class="btn" onclick="confirmCash()">ยืนยันชำระ</button>
</div></dialog>

<dialog id="doneDlg"><div class="in ok-box">
  <h3>✔ ชำระเงินสำเร็จ</h3>
  <div id="doneInfo" style="margin:12px 0"></div>
  <button class="btn" onclick="location.reload()">ขายรายการใหม่</button>
</div></dialog>

<script>
const PRODUCTS = <?= json_encode($products, JSON_UNESCAPED_UNICODE) ?>;
const CSRF = <?= json_encode($token) ?>;
const VAT_RATE = <?= (float)($pdo->query("SELECT vat_rate FROM branches WHERE id=".$branchId)->fetchColumn() ?: 7) ?>;
const VAT_INCL = <?= (int)($pdo->query("SELECT vat_inclusive FROM branches WHERE id=".$branchId)->fetchColumn() ?: 1) ?>;
let cart = [];

function renderProducts(filter='') {
  const f = filter.trim().toLowerCase();
  const list = PRODUCTS.filter(p => !f || p.name_th.toLowerCase().includes(f) || (p.sku||'').toLowerCase().includes(f));
  document.getElementById('plist').innerHTML = list.map(p => `
    <button class="prod" onclick="add(${p.id})">
      ${p.image_url ? `<img src="${p.image_url}">` : `<div class="ph">${escapeHtml(p.name_th).slice(0,2)}</div>`}
      <div class="nm">${escapeHtml(p.name_th)}</div>
      <div class="pr">฿${(+p.price).toFixed(2)}</div>
    </button>`).join('') || '<div class="empty">ไม่พบสินค้า</div>';
}
function escapeHtml(s){return (s||'').replace(/[&<>"]/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;'}[c]));}
function add(id){
  const p = PRODUCTS.find(x=>x.id===id); if(!p) return;
  const c = cart.find(x=>x.id===id);
  if(c) c.qty++; else cart.push({id:p.id,name:p.name_th,price:+p.price,qty:1});
  renderCart();
}
function chg(id,d){ const c=cart.find(x=>x.id===id); if(!c)return; c.qty+=d; if(c.qty<=0) cart=cart.filter(x=>x.id!==id); renderCart(); }
function rm(id){ cart=cart.filter(x=>x.id!==id); renderCart(); }
function renderCart(){
  const box=document.getElementById('cart');
  if(!cart.length){ box.innerHTML='<div class="empty">ยังไม่มีสินค้าในตะกร้า</div>'; }
  else box.innerHTML = cart.map(c=>`
    <div class="ci">
      <div class="nm">${escapeHtml(c.name)}<br><span style="color:var(--n600);font-size:12px">฿${c.price.toFixed(2)}</span></div>
      <div class="qty"><button onclick="chg(${c.id},-1)">−</button><span>${c.qty}</span><button onclick="chg(${c.id},1)">+</button></div>
      <div class="lt">฿${(c.price*c.qty).toFixed(2)}</div>
      <button class="rm" onclick="rm(${c.id})">✕</button>
    </div>`).join('');
  const sub = cart.reduce((s,c)=>s+c.price*c.qty,0);
  let vat, grand;
  if(VAT_INCL){ grand=sub; vat=sub*VAT_RATE/(100+VAT_RATE); }
  else { vat=sub*VAT_RATE/100; grand=sub+vat; }
  document.getElementById('sub').textContent='฿'+sub.toFixed(2);
  document.getElementById('vat').textContent='฿'+vat.toFixed(2);
  document.getElementById('grand').textContent='฿'+grand.toFixed(2);
  window._grand=grand;
}
function setMode(m){
  document.body.className = m==='list'?'list':'grid-mode';
  document.getElementById('mGrid').classList.toggle('on',m==='grid');
  document.getElementById('mList').classList.toggle('on',m==='list');
}
function checkout(method){
  if(!cart.length){ alert('ตะกร้าว่าง'); return; }
  if(method==='CASH'){
    document.getElementById('cashDue').textContent='฿'+window._grand.toFixed(2);
    document.getElementById('cashIn').value='';
    document.getElementById('cashChange').textContent='';
    document.getElementById('cashDlg').showModal();
    document.getElementById('cashIn').focus();
  } else { send(method,0); }
}
document.getElementById('cashIn').addEventListener('input',e=>{
  const ch=(+e.target.value||0)-window._grand;
  document.getElementById('cashChange').textContent = ch>=0 ? 'เงินทอน ฿'+ch.toFixed(2) : 'ยังขาด ฿'+(-ch).toFixed(2);
});
function confirmCash(){
  const t=+document.getElementById('cashIn').value||0;
  if(t<window._grand){ alert('เงินไม่พอ'); return; }
  document.getElementById('cashDlg').close(); send('CASH',t);
}
async function send(method,tendered){
  try{
    const res=await fetch('pos.php?action=checkout',{method:'POST',headers:{'Content-Type':'application/json'},
      body:JSON.stringify({items:cart.map(c=>({id:c.id,qty:c.qty})),method,tendered,csrf:CSRF})});
    const d=await res.json();
    if(!d.ok) throw new Error(d.error||'ผิดพลาด');
    document.getElementById('doneInfo').innerHTML=
      `เลขที่ ${d.receipt}<br>ยอดรวม ฿${d.grand.toFixed(2)}` + (d.change>0?`<br>เงินทอน ฿${d.change.toFixed(2)}`:'');
    document.getElementById('doneDlg').showModal();
  }catch(err){ alert('ชำระเงินไม่สำเร็จ: '+err.message); }
}
// บาร์โค้ด: Enter = เพิ่มสินค้าที่ตรง SKU
document.getElementById('search').addEventListener('input',e=>renderProducts(e.target.value));
document.getElementById('search').addEventListener('keydown',e=>{
  if(e.key==='Enter'){ const v=e.target.value.trim().toLowerCase();
    const p=PRODUCTS.find(x=>(x.sku||'').toLowerCase()===v); if(p){ add(p.id); e.target.value=''; renderProducts(''); } }
});
renderProducts();
</script>
</body>
</html>
