-- Tệp đính kèm thư trường, tải về máy nhà. Nội dung tệp chỉ nằm tạm ở private/thu-ky/tep cho tới khi trạm lấy xong.
CREATE TABLE IF NOT EXISTS tep_thu (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  thu_ma VARCHAR(40) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  phan VARCHAR(40) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  luong VARCHAR(40) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  luc DATETIME NOT NULL,
  nguoi_gui VARCHAR(300) NOT NULL,
  tieu_de VARCHAR(500) NOT NULL,
  ten VARCHAR(300) NOT NULL,
  co INT UNSIGNED NOT NULL,
  trang_thai ENUM('cho','san','xong','loi') NOT NULL DEFAULT 'cho',
  bam CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL DEFAULT '',
  noi VARCHAR(500) NOT NULL DEFAULT '',
  loi VARCHAR(200) NOT NULL DEFAULT '',
  so_lan TINYINT UNSIGNED NOT NULL DEFAULT 0,
  doi_luc DATETIME NOT NULL,
  UNIQUE KEY tep (thu_ma, phan),
  KEY trang_thai (trang_thai, luc)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
-- Tiêu chí đếm thẳng theo lịch (số ca coi thi): sự kiện khớp từ khoá tự vào, xoá trên lịch thì tự ra.
ALTER TABLE danh_gia_tieu_chi ADD COLUMN IF NOT EXISTS theo_lich TINYINT UNSIGNED NOT NULL DEFAULT 0;
