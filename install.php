<?php
/**
 * RVC POS — ตัวติดตั้ง (Installer)
 * - รันซ้ำได้ (re-installable)
 * - ตรวจสอบเวอร์ชัน PHP + extension ที่จำเป็น
 * - ตรวจสอบ/สร้างโฟลเดอร์อัพโหลด (รูปสินค้า, โลโก้, สลิป ฯลฯ) และสิทธิ์เขียน
 * - สร้างฐานข้อมูล + ตาราง + ข้อมูลเริ่มต้น + บัญชีผู้ดูแล
 */
declare(strict_types=1);
error_reporting(E_ALL);
ini_set('display_errors', '1');
session_start();

const BASE_PATH   = __DIR__;
const CONFIG_FILE = __DIR__ . '/config/config.php';
const MIN_PHP     = '8.0.0';
const MIN_MARIADB = 10;   // major version ขั้นต่ำ

// ---------------------------------------------------------------------
// นิยามสิ่งที่ต้องตรวจสอบ
// ---------------------------------------------------------------------
$requiredExt = ['pdo_mysql', 'mbstring', 'json', 'gd', 'openssl', 'fileinfo', 'curl'];

$uploadDirs = [
    'uploads'          => 'ไฟล์อัพโหลดหลัก',
    'uploads/products' => 'รูปสินค้า (Grid mode)',
    'uploads/logos'    => 'โลโก้ร้าน / ใบเสร็จ',
    'uploads/slips'    => 'สลิปโอน / Thai QR',
    'uploads/tmp'      => 'ไฟล์ชั่วคราว',
    'storage'          => 'พื้นที่จัดเก็บระบบ',
    'storage/logs'     => 'บันทึก log',
    'storage/cache'    => 'แคช',
    'config'           => 'ไฟล์ตั้งค่า',
];

// ---------------------------------------------------------------------
// ฟังก์ชันตรวจสอบ
// ---------------------------------------------------------------------
function checkPhp(): array {
    $ok = version_compare(PHP_VERSION, MIN_PHP, '>=');
    return ['ok' => $ok, 'label' => 'PHP ' . MIN_PHP . '+', 'got' => PHP_VERSION];
}
function checkExt(string $ext): array {
    return ['ok' => extension_loaded($ext), 'label' => $ext, 'got' => extension_loaded($ext) ? 'โหลดแล้ว' : 'ไม่พบ'];
}
function ensureDir(string $rel): array {
    $path = BASE_PATH . '/' . $rel;
    if (!is_dir($path)) {
        @mkdir($path, 0775, true);
    }
    $exists   = is_dir($path);
    $writable = $exists && is_writable($path);
    return ['ok' => $exists && $writable, 'exists' => $exists, 'writable' => $writable, 'path' => $rel];
}
function allChecksPass(array $requiredExt, array $uploadDirs): bool {
    if (!checkPhp()['ok']) return false;
    foreach ($requiredExt as $e) if (!checkExt($e)['ok']) return false;
    foreach (array_keys($uploadDirs) as $d) if (!ensureDir($d)['ok']) return false;
    return true;
}

// ---------------------------------------------------------------------
// ประมวลผลการติดตั้ง (POST)
// ---------------------------------------------------------------------
$errors = [];
$done   = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'install') {
    $db = [
        'host'    => trim($_POST['db_host'] ?? '127.0.0.1'),
        'port'    => (int)($_POST['db_port'] ?? 3306),
        'name'    => trim($_POST['db_name'] ?? 'rvc_pos'),
        'user'    => trim($_POST['db_user'] ?? 'root'),
        'pass'    => (string)($_POST['db_pass'] ?? ''),
        'charset' => 'utf8mb4',
    ];
    $adminUser = trim($_POST['admin_user'] ?? 'admin');
    $adminPass = (string)($_POST['admin_pass'] ?? '');
    $adminName = trim($_POST['admin_name'] ?? 'ผู้ดูแลระบบ');
    $branchCode = trim($_POST['branch_code'] ?? 'HQ');
    $branchName = trim($_POST['branch_name'] ?? 'สาขาหลัก');
    $dropExisting = !empty($_POST['drop_existing']);

    // ตรวจ input
    if ($db['name'] === '' || !preg_match('/^[A-Za-z0-9_]+$/', $db['name'])) {
        $errors[] = 'ชื่อฐานข้อมูลไม่ถูกต้อง (ใช้ได้เฉพาะ A-Z a-z 0-9 _)';
    }
    if ($adminUser === '' || strlen($adminPass) < 6) {
        $errors[] = 'บัญชีผู้ดูแลต้องมีชื่อผู้ใช้ และรหัสผ่านอย่างน้อย 6 ตัวอักษร';
    }
    if (!allChecksPass($requiredExt, $uploadDirs)) {
        $errors[] = 'ยังผ่านการตรวจสอบระบบไม่ครบ กรุณาแก้ไขรายการที่เป็นสีแดงก่อน';
    }

    if (!$errors) {
        try {
            // 1) เชื่อมต่อเซิร์ฟเวอร์ + ตรวจ MariaDB version
            $dsn = sprintf('mysql:host=%s;port=%d;charset=utf8mb4', $db['host'], $db['port']);
            $srv = new PDO($dsn, $db['user'], $db['pass'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
            $ver = (string)$srv->query('SELECT VERSION()')->fetchColumn();
            $isMaria = stripos($ver, 'mariadb') !== false;
            preg_match('/(\d+)\.(\d+)/', $ver, $m);
            $major = (int)($m[1] ?? 0);
            if (!$isMaria) {
                // ยอมรับ MySQL 8+ ด้วย แต่เตือนว่าออกแบบสำหรับ MariaDB
                if ($major < 8) $errors[] = "ต้องการ MariaDB {$major}0+ (ตรวจพบ: {$ver})";
            } elseif ($major < MIN_MARIADB) {
                $errors[] = 'ต้องการ MariaDB ' . MIN_MARIADB . '+ (ตรวจพบ: ' . $ver . ')';
            }

            if (!$errors) {
                // 2) สร้างฐานข้อมูล
                $srv->exec("CREATE DATABASE IF NOT EXISTS `{$db['name']}`
                            CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
                $srv->exec("USE `{$db['name']}`");

                // 3) reinstall: ลบตารางเดิมถ้าเลือกไว้
                if ($dropExisting) {
                    $srv->exec('SET FOREIGN_KEY_CHECKS=0');
                    $tables = $srv->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);
                    foreach ($tables as $t) {
                        $srv->exec("DROP TABLE IF EXISTS `{$t}`");
                    }
                    $srv->exec('SET FOREIGN_KEY_CHECKS=1');
                }

                // 4) รัน schema + seed
                runSqlFile($srv, BASE_PATH . '/database/schema.sql');
                runSqlFile($srv, BASE_PATH . '/database/seed.sql');

                // 5) สร้างสาขา + ผู้ดูแล (idempotent)
                $stmt = $srv->prepare('INSERT INTO branches (code, name) VALUES (?, ?)
                    ON DUPLICATE KEY UPDATE name = VALUES(name)');
                $stmt->execute([$branchCode, $branchName]);
                $branchId = (int)$srv->query("SELECT id FROM branches WHERE code = " . $srv->quote($branchCode))->fetchColumn();

                $uuid = bin2hex(random_bytes(16));
                $uuid = sprintf('%s-%s-%s-%s-%s', substr($uuid,0,8), substr($uuid,8,4), substr($uuid,12,4), substr($uuid,16,4), substr($uuid,20,12));
                $hash = password_hash($adminPass, PASSWORD_DEFAULT);
                $stmt = $srv->prepare('INSERT INTO users (uuid, branch_id, username, password_hash, full_name, role)
                    VALUES (?, ?, ?, ?, ?, "OWNER")
                    ON DUPLICATE KEY UPDATE password_hash = VALUES(password_hash), full_name = VALUES(full_name), branch_id = VALUES(branch_id)');
                $stmt->execute([$uuid, $branchId, $adminUser, $hash, $adminName]);

                // 6) เขียน config.php
                $appKey = bin2hex(random_bytes(24));
                $baseUrl = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off' ? 'https' : 'http')
                    . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost')
                    . rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '')), '/');
                writeConfig($db, $appKey, $baseUrl);

                $done = true;
                $_SESSION['install_summary'] = [
                    'db' => $ver, 'branch' => $branchName, 'admin' => $adminUser, 'base_url' => $baseUrl,
                ];
            }
        } catch (Throwable $e) {
            $errors[] = 'ผิดพลาด: ' . $e->getMessage();
        }
    }
}

/** รันไฟล์ SQL หลายคำสั่ง */
function runSqlFile(PDO $pdo, string $file): void {
    if (!is_file($file)) throw new RuntimeException("ไม่พบไฟล์ SQL: {$file}");
    $sql = file_get_contents($file);
    // ตัด comment แบบทั้งบรรทัด (-- ...) ออกก่อน เพื่อไม่ให้บดบังคำสั่งถัดไป
    $lines = preg_split('/\r\n|\r|\n/', $sql);
    $clean = [];
    foreach ($lines as $ln) {
        if (preg_match('/^\s*--/', $ln)) continue;
        $clean[] = $ln;
    }
    $sql = implode("\n", $clean);
    // แยกคำสั่งด้วย ; (schema ไม่มี stored proc จึงปลอดภัย)
    foreach (array_filter(array_map('trim', explode(';', $sql))) as $stmt) {
        if ($stmt === '') continue;
        $pdo->exec($stmt);
    }
}

/** เขียนไฟล์ config.php */
function writeConfig(array $db, string $key, string $baseUrl): void {
    $tpl = require BASE_PATH . '/config/config.sample.php';
    $tpl['db'] = $db;
    $tpl['app']['key']      = $key;
    $tpl['app']['base_url'] = $baseUrl;
    $tpl['installed_at']    = date('c');
    $export = var_export($tpl, true);
    $php = "<?php\n/* สร้างโดย install.php — " . date('c') . " */\nreturn " . $export . ";\n";
    if (file_put_contents(CONFIG_FILE, $php) === false) {
        throw new RuntimeException('เขียนไฟล์ config/config.php ไม่ได้ — ตรวจสอบสิทธิ์โฟลเดอร์ config/');
    }
}

$alreadyInstalled = is_file(CONFIG_FILE);
$existingCfg = $alreadyInstalled ? (require CONFIG_FILE) : null;
?>
<!DOCTYPE html>
<html lang="th">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>ติดตั้ง · RVC POS</title>
<style>
  :root{
    --bg:#f5ead8; --surface:#ebddc5; --text:#201e1d; --accent:#c67139;
    --n100:#f9f4ed; --n200:#eee7db; --n300:#dcd3c4; --n600:#82796a; --n700:#645c50;
    --green:#7a8a5e; --red:#b2452d;
  }
  *{box-sizing:border-box}
  body{margin:0;background:var(--bg);color:var(--text);
    font-family:"Noto Sans Thai",system-ui,sans-serif;-webkit-font-smoothing:antialiased}
  .wrap{max-width:860px;margin:0 auto;padding:40px 24px 80px}
  .badge{display:inline-flex;gap:8px;align-items:center;font-size:12px;letter-spacing:.08em;
    text-transform:uppercase;color:var(--n600);font-family:ui-monospace,monospace}
  .dot{width:8px;height:8px;border-radius:50%;background:var(--accent)}
  h1{font-size:34px;margin:14px 0 6px;letter-spacing:-.02em}
  .sub{color:var(--n700);margin:0 0 28px;font-size:15px}
  .card{background:var(--n100);border:1px solid var(--n300);border-radius:16px;padding:24px;margin:0 0 20px}
  .card h2{font-size:18px;margin:0 0 14px}
  table.checks{width:100%;border-collapse:collapse;font-size:14px}
  table.checks td{padding:8px 6px;border-bottom:1px solid var(--n200)}
  .pill{font-size:12px;font-weight:600;padding:3px 10px;border-radius:999px}
  .pass{background:#e6efd8;color:#4f6135}
  .fail{background:#f6ddd5;color:#8c2f19}
  .muted{color:var(--n600);font-size:13px}
  label{display:block;font-size:13px;font-weight:600;margin:14px 0 5px}
  input[type=text],input[type=password],input[type=number]{width:100%;padding:10px 12px;
    border:1px solid var(--n300);border-radius:10px;background:#fff;font-size:14px;font-family:inherit}
  .grid2{display:grid;grid-template-columns:1fr 1fr;gap:0 18px}
  .btn{background:var(--accent);color:#fff;border:0;border-radius:12px;padding:13px 26px;
    font-size:15px;font-weight:600;cursor:pointer;font-family:inherit;margin-top:20px}
  .btn:hover{background:#b2622d}
  .btn:disabled{opacity:.5;cursor:not-allowed}
  .note{border-radius:10px;padding:12px 16px;font-size:14px;margin:0 0 18px}
  .note.warn{background:#fbeed7;border:1px solid #e6c98a}
  .note.err{background:#f6ddd5;border:1px solid #e0a696;color:#7a2b16}
  .note.ok{background:#e6efd8;border:1px solid #b9cf96;color:#41521f}
  .check-inline{display:flex;align-items:center;gap:8px;margin-top:16px;font-size:14px}
  code{background:var(--n200);padding:1px 6px;border-radius:5px;font-size:13px}
</style>
</head>
<body>
<div class="wrap">
  <div class="badge"><span class="dot"></span><span>RVC POS · Installer · v1.0</span></div>
  <h1>ติดตั้งระบบ POS</h1>
  <p class="sub">PHP 8+ · MariaDB 10+ · ตัวติดตั้งนี้รันซ้ำเพื่อติดตั้งใหม่ได้</p>

<?php if ($done): $s = $_SESSION['install_summary']; ?>
  <div class="note ok">
    <strong>✔ ติดตั้งสำเร็จ!</strong> ระบบพร้อมใช้งานแล้ว
  </div>
  <div class="card">
    <h2>สรุปการติดตั้ง</h2>
    <table class="checks">
      <tr><td>ฐานข้อมูล</td><td><?= htmlspecialchars($s['db']) ?></td></tr>
      <tr><td>สาขา</td><td><?= htmlspecialchars($s['branch']) ?></td></tr>
      <tr><td>ผู้ดูแลระบบ</td><td><?= htmlspecialchars($s['admin']) ?></td></tr>
      <tr><td>URL ระบบ</td><td><a href="<?= htmlspecialchars($s['base_url']) ?>/"><?= htmlspecialchars($s['base_url']) ?></a></td></tr>
    </table>
    <p class="note warn" style="margin-top:18px">เพื่อความปลอดภัย ควรลบหรือเปลี่ยนชื่อไฟล์ <code>install.php</code> หลังติดตั้งเสร็จ</p>
    <a class="btn" href="index.php">เข้าสู่ระบบ →</a>
  </div>
<?php else: ?>

  <?php if ($alreadyInstalled): ?>
    <div class="note warn">
      ⚠ ตรวจพบการติดตั้งเดิม (<code>config/config.php</code> · ติดตั้งเมื่อ <?= htmlspecialchars($existingCfg['installed_at'] ?? '-') ?>)
      — การติดตั้งซ้ำจะเขียนทับไฟล์ตั้งค่า ถ้าต้องการล้างข้อมูลเดิมด้วยให้ติ๊ก “ลบตารางเดิม”
    </div>
  <?php endif; ?>

  <?php if ($errors): ?>
    <div class="note err"><strong>ไม่สามารถติดตั้งได้:</strong><ul style="margin:8px 0 0"><?php foreach ($errors as $e): ?><li><?= htmlspecialchars($e) ?></li><?php endforeach; ?></ul></div>
  <?php endif; ?>

  <!-- ตรวจสอบระบบ -->
  <div class="card">
    <h2>1 · ตรวจสอบความพร้อมของระบบ</h2>
    <table class="checks">
      <?php $php = checkPhp(); ?>
      <tr>
        <td><?= $php['label'] ?></td>
        <td class="muted"><?= htmlspecialchars($php['got']) ?></td>
        <td style="text-align:right"><span class="pill <?= $php['ok']?'pass':'fail' ?>"><?= $php['ok']?'ผ่าน':'ไม่ผ่าน' ?></span></td>
      </tr>
      <?php foreach ($requiredExt as $ext): $c = checkExt($ext); ?>
      <tr>
        <td>ext · <?= $c['label'] ?></td>
        <td class="muted"><?= htmlspecialchars($c['got']) ?></td>
        <td style="text-align:right"><span class="pill <?= $c['ok']?'pass':'fail' ?>"><?= $c['ok']?'ผ่าน':'ไม่ผ่าน' ?></span></td>
      </tr>
      <?php endforeach; ?>
    </table>
  </div>

  <!-- โฟลเดอร์อัพโหลด -->
  <div class="card">
    <h2>2 · โฟลเดอร์จัดเก็บไฟล์อัพโหลด</h2>
    <table class="checks">
      <?php foreach ($uploadDirs as $dir => $desc): $d = ensureDir($dir); ?>
      <tr>
        <td><code><?= htmlspecialchars($dir) ?>/</code><div class="muted"><?= htmlspecialchars($desc) ?></div></td>
        <td class="muted"><?= $d['exists']?'มีอยู่':'ไม่พบ' ?> · <?= $d['writable']?'เขียนได้':'เขียนไม่ได้' ?></td>
        <td style="text-align:right"><span class="pill <?= $d['ok']?'pass':'fail' ?>"><?= $d['ok']?'พร้อม':'ไม่พร้อม' ?></span></td>
      </tr>
      <?php endforeach; ?>
    </table>
    <p class="muted" style="margin-top:12px">ตัวติดตั้งพยายามสร้างโฟลเดอร์ให้อัตโนมัติ หากยังเป็นสีแดงให้ตั้งสิทธิ์เขียน (write permission) ด้วยตนเอง</p>
  </div>

  <?php $canInstall = allChecksPass($requiredExt, $uploadDirs); ?>

  <!-- ฟอร์มติดตั้ง -->
  <form method="post" class="card">
    <input type="hidden" name="action" value="install">
    <h2>3 · ตั้งค่าฐานข้อมูลและผู้ดูแล</h2>

    <div class="grid2">
      <div><label>Host</label><input type="text" name="db_host" value="127.0.0.1"></div>
      <div><label>Port</label><input type="number" name="db_port" value="3306"></div>
    </div>
    <div class="grid2">
      <div><label>ชื่อฐานข้อมูล</label><input type="text" name="db_name" value="rvc_pos"></div>
      <div><label>ผู้ใช้ฐานข้อมูล</label><input type="text" name="db_user" value="root"></div>
    </div>
    <label>รหัสผ่านฐานข้อมูล</label><input type="password" name="db_pass" value="">

    <div class="grid2">
      <div><label>รหัสสาขา</label><input type="text" name="branch_code" value="HQ"></div>
      <div><label>ชื่อสาขา</label><input type="text" name="branch_name" value="สาขาหลัก"></div>
    </div>

    <div class="grid2">
      <div><label>ผู้ดูแล — ชื่อผู้ใช้</label><input type="text" name="admin_user" value="admin"></div>
      <div><label>ผู้ดูแล — รหัสผ่าน (≥6 ตัว)</label><input type="password" name="admin_pass" value=""></div>
    </div>
    <label>ผู้ดูแล — ชื่อ-นามสกุล</label><input type="text" name="admin_name" value="ผู้ดูแลระบบ">

    <?php if ($alreadyInstalled): ?>
    <label class="check-inline"><input type="checkbox" name="drop_existing" value="1"> ลบตารางเดิมทั้งหมดก่อนติดตั้ง (ล้างข้อมูล — ใช้เมื่อต้องการเริ่มใหม่)</label>
    <?php endif; ?>

    <button class="btn" type="submit" <?= $canInstall?'':'disabled' ?>>
      <?= $alreadyInstalled ? 'ติดตั้งซ้ำ' : 'เริ่มติดตั้ง' ?> →
    </button>
    <?php if (!$canInstall): ?><p class="muted" style="margin-top:10px">แก้ไขรายการที่ไม่ผ่านด้านบนก่อนจึงจะติดตั้งได้</p><?php endif; ?>
  </form>

<?php endif; ?>
</div>
</body>
</html>
