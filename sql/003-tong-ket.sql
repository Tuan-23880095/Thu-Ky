-- Giai đoạn 2: tổng kết ngày và tuần.
CREATE TABLE IF NOT EXISTS tong_ket (
  ky ENUM('ngay','tuan') NOT NULL,
  tu_ngay DATE NOT NULL,
  den_ngay DATE NOT NULL,
  noi_dung TEXT NOT NULL,
  cap_nhat DATETIME NOT NULL,
  phien_ban INT UNSIGNED NOT NULL DEFAULT 1,
  PRIMARY KEY (ky, tu_ngay)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
