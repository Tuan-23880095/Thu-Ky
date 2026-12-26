-- Điền sẵn lịch từ nơi khác: nhớ mỗi mục đến từ đâu để điền lại không trùng và không ghi đè chỗ đã sửa.
CREATE TABLE IF NOT EXISTS nguon_muc (
  nguon VARCHAR(20) CHARACTER SET ascii NOT NULL,
  ma VARCHAR(100) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  muc_id INT UNSIGNED NULL,
  ban_dau TEXT NOT NULL,
  phien_ban INT UNSIGNED NOT NULL,
  cap_nhat DATETIME NOT NULL,
  PRIMARY KEY (nguon, ma),
  KEY muc_id (muc_id),
  CONSTRAINT nguon_muc_muc FOREIGN KEY (muc_id) REFERENCES muc (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO loai (ma, ten, dang, mau, thu_tu) VALUES ('ke_hoach', 'Kế hoạch tuần', 'moc', '#3F6F86', 45);
