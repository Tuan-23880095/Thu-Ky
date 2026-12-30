-- Hồ sơ đánh giá hằng năm: mỗi kỳ một bộ tiêu chí sửa được, việc xếp vào tiêu chí do người dùng chọn.
CREATE TABLE IF NOT EXISTS danh_gia (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  ten VARCHAR(200) NOT NULL,
  tu_ngay DATE NOT NULL,
  den_ngay DATE NOT NULL,
  tao_luc DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS danh_gia_tieu_chi (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  danh_gia_id INT UNSIGNED NOT NULL,
  thu_tu SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  ma VARCHAR(20) NOT NULL DEFAULT '',
  ten VARCHAR(500) NOT NULL,
  huong_dan TEXT NOT NULL,
  muc_diem VARCHAR(200) NOT NULL DEFAULT '',
  tu_khoa VARCHAR(1000) NOT NULL DEFAULT '',
  du_lieu VARCHAR(200) NOT NULL DEFAULT '',
  noi_dung TEXT NOT NULL,
  phien_ban INT UNSIGNED NOT NULL DEFAULT 1,
  KEY danh_gia_id (danh_gia_id, thu_tu),
  CONSTRAINT danh_gia_tieu_chi_ky FOREIGN KEY (danh_gia_id) REFERENCES danh_gia (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
-- khoa: "muc:12" (Thu Ký) hoặc "viec:abc" (Hộp việc). tieu_chi_id rỗng: người dùng đã chọn không đưa vào hồ sơ.
CREATE TABLE IF NOT EXISTS danh_gia_viec (
  danh_gia_id INT UNSIGNED NOT NULL,
  khoa VARCHAR(80) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  tieu_chi_id INT UNSIGNED NULL,
  PRIMARY KEY (danh_gia_id, khoa),
  CONSTRAINT danh_gia_viec_ky FOREIGN KEY (danh_gia_id) REFERENCES danh_gia (id) ON DELETE CASCADE,
  CONSTRAINT danh_gia_viec_tieu_chi FOREIGN KEY (tieu_chi_id) REFERENCES danh_gia_tieu_chi (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
