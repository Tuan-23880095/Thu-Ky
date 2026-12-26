-- Thư trường: tập lệnh trong tài khoản thư gửi sang. Nội dung giữ dạng Markdown, không có tệp đính kèm.
CREATE TABLE IF NOT EXISTS thu (
  ma VARCHAR(40) CHARACTER SET ascii COLLATE ascii_bin NOT NULL PRIMARY KEY,
  luong VARCHAR(40) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  luc DATETIME NOT NULL,
  nguoi_gui VARCHAR(300) NOT NULL,
  nguoi_nhan VARCHAR(500) NOT NULL,
  tieu_de VARCHAR(500) NOT NULL,
  noi_dung MEDIUMTEXT NOT NULL,
  dinh_kem VARCHAR(1000) NOT NULL DEFAULT '',
  nhom ENUM('han','lich','can_lam','tin','da_gui','quang_cao') NOT NULL,
  KEY luc (luc)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
