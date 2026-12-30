-- Nhãn Trường / Cá nhân do người dùng tự chọn. Việc không có dòng nào ở đây thì nhãn được tính theo luật mỗi lần đọc.
-- khoa: "muc:12" (Thu Ký) hoặc "viec:abc" (Hộp việc), giống bảng danh_gia_viec.
CREATE TABLE IF NOT EXISTS thuoc (
  khoa VARCHAR(80) CHARACTER SET ascii COLLATE ascii_bin NOT NULL PRIMARY KEY,
  thuoc ENUM('truong', 'ca_nhan') NOT NULL,
  luc DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
