-- Quyển sổ nhật ký: mỗi ngày một trang, do người dùng hoặc cố vấn trên máy nhà viết.
CREATE TABLE IF NOT EXISTS nhat_ky (
  ngay DATE NOT NULL PRIMARY KEY,
  noi_dung TEXT NOT NULL,
  nguoi_viet ENUM('toi','ba_sau','antigravity') NOT NULL DEFAULT 'toi',
  da_sua TINYINT(1) NOT NULL DEFAULT 0,
  nhap TEXT NULL,
  nhap_cua ENUM('ba_sau','antigravity') NULL,
  nhap_luc DATETIME NULL,
  cap_nhat DATETIME NOT NULL,
  phien_ban INT UNSIGNED NOT NULL DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
ALTER TABLE co_van_hoi MODIFY vai ENUM('giam_sat','xep_loai','tong_ket','co_van','nhat_ky') NOT NULL;
