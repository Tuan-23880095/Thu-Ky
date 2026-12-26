-- Tóm tắt thư bằng Gemini, chỉ khi người dùng bật trong Cài đặt. gemini_lan đếm số lần thử hỏng để không gửi mãi một thư.
ALTER TABLE thu
  ADD COLUMN IF NOT EXISTS tom_tat VARCHAR(1500) NOT NULL DEFAULT '',
  ADD COLUMN IF NOT EXISTS gemini_luc DATETIME NULL,
  ADD COLUMN IF NOT EXISTS gemini_lan TINYINT UNSIGNED NOT NULL DEFAULT 0;
