<?php
/** ฟังก์ชันช่วยเหลือทั่วไป */
declare(strict_types=1);

function e(?string $s): string { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }

function money(float $n): string { return '฿' . number_format($n, 2); }

function uuidv4(): string {
    $d = random_bytes(16);
    $d[6] = chr((ord($d[6]) & 0x0f) | 0x40);
    $d[8] = chr((ord($d[8]) & 0x3f) | 0x80);
    return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($d), 4));
}

function csrf_token(): string {
    App\Core\Auth::start();
    return $_SESSION['csrf'] ??= bin2hex(random_bytes(16));
}
function csrf_field(): string {
    return '<input type="hidden" name="csrf" value="' . e(csrf_token()) . '">';
}
function csrf_check(): bool {
    App\Core\Auth::start();
    return hash_equals($_SESSION['csrf'] ?? '', $_POST['csrf'] ?? '');
}

function redirect(string $to): never { header("Location: {$to}"); exit; }

function flash(?string $msg = null): ?string {
    App\Core\Auth::start();
    if ($msg !== null) { $_SESSION['flash'] = $msg; return null; }
    $m = $_SESSION['flash'] ?? null; unset($_SESSION['flash']); return $m;
}

/**
 * อัพโหลดรูปภาพอย่างปลอดภัย -> คืน path สัมพัทธ์ (uploads/...) หรือ null
 */
function upload_image(array $file, string $subdir): ?string {
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) return null;
    if ($file['size'] > 5 * 1024 * 1024) throw new RuntimeException('ไฟล์ใหญ่เกิน 5MB');
    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime  = $finfo->file($file['tmp_name']);
    $ext   = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'image/gif' => 'gif'][$mime] ?? null;
    if ($ext === null) throw new RuntimeException('รองรับเฉพาะ JPG, PNG, WEBP, GIF');
    $dir  = BASE_PATH . '/uploads/' . $subdir;
    if (!is_dir($dir)) @mkdir($dir, 0775, true);
    $name = date('Ymd_His') . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
    if (!move_uploaded_file($file['tmp_name'], $dir . '/' . $name)) {
        throw new RuntimeException('บันทึกไฟล์ไม่สำเร็จ');
    }
    return 'uploads/' . $subdir . '/' . $name;
}
