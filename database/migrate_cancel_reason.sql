-- Thêm cột lý do hủy đơn cho CSDL ĐANG CHẠY (chạy 1 lần; chạy lại cũng an toàn).
-- phpMyAdmin: chọn database noithat_php -> tab SQL -> dán -> Go.
-- Cài mới bằng noithat.sql thì KHÔNG cần chạy file này.
SET @col := (SELECT COUNT(*) FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'orders' AND COLUMN_NAME = 'cancel_reason');
SET @sql := IF(@col = 0,
               'ALTER TABLE orders ADD COLUMN cancel_reason VARCHAR(500) NULL AFTER notes',
               'SELECT ''Cột cancel_reason đã tồn tại, không cần thêm.'' AS thong_bao');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;
