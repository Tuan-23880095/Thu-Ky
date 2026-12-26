-- Giai đoạn 1: đăng nhập, ghi chép, lịch.
CREATE TABLE IF NOT EXISTS nguoi_dung (
  id TINYINT UNSIGNED NOT NULL PRIMARY KEY,
  ten VARCHAR(60) NOT NULL,
  mat_khau_bam VARCHAR(255) NOT NULL DEFAULT '',
  so_lan_sai TINYINT UNSIGNED NOT NULL DEFAULT 0,
  khoa_den DATETIME NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS phien (
  ma_bam CHAR(64) CHARACTER SET ascii NOT NULL PRIMARY KEY,
  tao_luc DATETIME NOT NULL,
  hoat_dong_cuoi DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS lien_ket_mat_khau (
  ma_bam CHAR(64) CHARACTER SET ascii NOT NULL PRIMARY KEY,
  het_han DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS loai (
  ma VARCHAR(30) CHARACTER SET ascii NOT NULL PRIMARY KEY,
  ten VARCHAR(60) NOT NULL,
  dang ENUM('moc','han','khoang','ghi_chu') NOT NULL,
  mau CHAR(7) CHARACTER SET ascii NOT NULL,
  thu_tu SMALLINT NOT NULL DEFAULT 0,
  an TINYINT(1) NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Câu gốc, giữ nguyên như lúc gõ. "ngay" là ngày của nhật ký, có thể là ngày ghi bù.
CREATE TABLE IF NOT EXISTS ghi_chep (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  ngay DATE NOT NULL,
  luc DATETIME NOT NULL,
  noi_dung TEXT NOT NULL,
  khoa_gui CHAR(36) CHARACTER SET ascii NULL,
  UNIQUE KEY khoa_gui (khoa_gui),
  KEY ngay (ngay)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Bản tách ra từ câu gốc. Dự án cũng là một mục, thuộc loại có dạng "khoang".
CREATE TABLE IF NOT EXISTS muc (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  ghi_chep_id INT UNSIGNED NOT NULL,
  loai VARCHAR(30) CHARACTER SET ascii NOT NULL,
  tieu_de VARCHAR(300) NOT NULL,
  bat_dau DATETIME NULL,
  ket_thuc DATETIME NULL,
  han DATETIME NULL,
  ca_ngay TINYINT(1) NOT NULL DEFAULT 1,
  trang_thai ENUM('mo','xong','huy') NOT NULL DEFAULT 'mo',
  quan_trong TINYINT(1) NOT NULL DEFAULT 0,
  du_an_id INT UNSIGNED NULL,
  rieng_tu TINYINT(1) NOT NULL DEFAULT 0,
  can_xem_lai TINYINT(1) NOT NULL DEFAULT 0,
  ly_do VARCHAR(200) NOT NULL DEFAULT '',
  xong_luc DATETIME NULL,
  xoa_luc DATETIME NULL,
  phien_ban INT UNSIGNED NOT NULL DEFAULT 1,
  KEY bat_dau (bat_dau),
  KEY han (han),
  KEY du_an_id (du_an_id),
  KEY xoa_luc (xoa_luc),
  CONSTRAINT muc_ghi_chep FOREIGN KEY (ghi_chep_id) REFERENCES ghi_chep (id) ON DELETE CASCADE,
  CONSTRAINT muc_loai FOREIGN KEY (loai) REFERENCES loai (ma),
  CONSTRAINT muc_du_an FOREIGN KEY (du_an_id) REFERENCES muc (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS nhan (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  ten VARCHAR(60) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL,
  UNIQUE KEY ten (ten)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS muc_nhan (
  muc_id INT UNSIGNED NOT NULL,
  nhan_id INT UNSIGNED NOT NULL,
  PRIMARY KEY (muc_id, nhan_id),
  CONSTRAINT muc_nhan_muc FOREIGN KEY (muc_id) REFERENCES muc (id) ON DELETE CASCADE,
  CONSTRAINT muc_nhan_nhan FOREIGN KEY (nhan_id) REFERENCES nhan (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Bản trước và sau mỗi lần sửa, để hoàn tác.
CREATE TABLE IF NOT EXISTS muc_lich_su (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  muc_id INT UNSIGNED NOT NULL,
  truoc MEDIUMTEXT NOT NULL,
  sau MEDIUMTEXT NOT NULL,
  nguon VARCHAR(40) NOT NULL DEFAULT 'nguoi_dung',
  luc DATETIME NOT NULL,
  KEY muc_id (muc_id),
  CONSTRAINT muc_lich_su_muc FOREIGN KEY (muc_id) REFERENCES muc (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO nguoi_dung (id, ten) VALUES (1, 'Chủ nhật ký');
INSERT IGNORE INTO loai (ma, ten, dang, mau, thu_tu) VALUES
  ('su_kien',    'Sự kiện',    'moc',     '#1F4E79', 10),
  ('hop',        'Họp',        'moc',     '#2F6DB0', 20),
  ('thoi_han',   'Thời hạn',   'han',     '#B23A1E', 30),
  ('du_an',      'Dự án',      'khoang',  '#0F6B55', 40),
  ('da_lam',     'Đã làm',     'ghi_chu', '#4A5B66', 50),
  ('y_tuong',    'Ý tưởng',    'ghi_chu', '#8A6410', 60),
  ('quyet_dinh', 'Quyết định', 'ghi_chu', '#5B4A8A', 70);
