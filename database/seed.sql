-- ค่าเริ่มต้นระบบ (ปลอดภัยต่อการรันซ้ำ)
INSERT INTO payment_methods (code, label_th, label_en, requires_online, allow_partial, needs_ref, opens_drawer, sort_order, is_enabled) VALUES
  ('CASH',      'เงินสด',        'Cash',      0, 1, 0, 1, 10, 1),
  ('PROMPTPAY', 'โอน / Thai QR', 'Thai QR',   0, 1, 1, 0, 20, 1),
  ('CARD',      'บัตรเครดิต',    'Card',      1, 0, 1, 0, 30, 1),
  ('CREDIT',    'เงินเชื่อ',     'Credit',    0, 0, 0, 0, 40, 1)
ON DUPLICATE KEY UPDATE label_th = VALUES(label_th), label_en = VALUES(label_en);

INSERT INTO categories (id, name_th, name_en, sort_order) VALUES
  (1, 'ทั่วไป', 'General', 10)
ON DUPLICATE KEY UPDATE name_th = VALUES(name_th);
