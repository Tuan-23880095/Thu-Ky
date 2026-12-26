-- Giai đoạn 3: hỏi cố vấn qua trạm trên máy nhà.
CREATE TABLE IF NOT EXISTS co_van_hoi (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  co_van ENUM('claude','antigravity','ba_sau') NOT NULL,
  vai ENUM('giam_sat','xep_loai','tong_ket','co_van') NOT NULL,
  cau_hoi TEXT NOT NULL,
  tu_ngay DATE NOT NULL,
  den_ngay DATE NOT NULL,
  du_lieu_gui MEDIUMTEXT NOT NULL,
  muc_gui MEDIUMTEXT NOT NULL,
  trang_thai ENUM('cho','dang','xong','loi','huy') NOT NULL DEFAULT 'cho',
  tra_loi MEDIUMTEXT NULL,
  loi VARCHAR(500) NOT NULL DEFAULT '',
  tieu_hao VARCHAR(200) NOT NULL DEFAULT '{}',
  ma_nhan CHAR(32) CHARACTER SET ascii NULL,
  tao_luc DATETIME NOT NULL,
  nhan_luc DATETIME NULL,
  xong_luc DATETIME NULL,
  KEY trang_thai (trang_thai, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS de_xuat (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  hoi_id INT UNSIGNED NOT NULL,
  muc_id INT UNSIGNED NOT NULL,
  phien_ban INT UNSIGNED NOT NULL,
  thay_doi TEXT NOT NULL,
  ly_do VARCHAR(300) NOT NULL DEFAULT '',
  trang_thai ENUM('cho','dong_y','bo') NOT NULL DEFAULT 'cho',
  xu_ly_luc DATETIME NULL,
  KEY hoi_id (hoi_id),
  CONSTRAINT de_xuat_hoi FOREIGN KEY (hoi_id) REFERENCES co_van_hoi (id) ON DELETE CASCADE,
  CONSTRAINT de_xuat_muc FOREIGN KEY (muc_id) REFERENCES muc (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
