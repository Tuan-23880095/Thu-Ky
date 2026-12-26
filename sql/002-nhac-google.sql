-- Nhắc việc qua Google Calendar: khoá cho chương trình bên ngoài và các cài đặt.
CREATE TABLE IF NOT EXISTS khoa_ngoai (
  ten VARCHAR(30) CHARACTER SET ascii NOT NULL PRIMARY KEY,
  ma_bam CHAR(64) CHARACTER SET ascii NOT NULL,
  tao_luc DATETIME NOT NULL,
  lan_cuoi DATETIME NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS cai_dat (
  khoa VARCHAR(40) CHARACTER SET ascii NOT NULL PRIMARY KEY,
  gia_tri TEXT NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
