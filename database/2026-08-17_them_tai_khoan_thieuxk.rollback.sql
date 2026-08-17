-- Hoàn tác 2026-08-17_them_tai_khoan_thieuxk.sql: xoá tài khoản 'thieuxk'.
--
-- Xoá cứng ở đây là ĐÚNG: quy tắc "nghỉ việc = is_active = 0" áp dụng cho hồ sơ nhân sự
-- trong hrms_employees, không phải tài khoản đăng nhập của app. Nếu chỉ muốn khoá tạm
-- thì dùng lệnh UPDATE ở cuối file thay vì DELETE.
--
-- Nhật ký trong dbo.app_access_logs KHÔNG bị xoá theo — bảng đó là append-only,
-- các dòng cũ vẫn giữ username 'thieuxk' làm bằng chứng vận hành.

SELECT COUNT(*) AS truoc_khi_chay FROM dbo.app_users WHERE username = 'thieuxk';

BEGIN TRAN;

    DELETE FROM dbo.app_users WHERE username = 'thieuxk';

SELECT COUNT(*) AS sau_khi_chay FROM dbo.app_users WHERE username = 'thieuxk';
-- COMMIT;
-- ROLLBACK;

-- Phương án nhẹ hơn: khoá tài khoản thay vì xoá.
-- UPDATE dbo.app_users SET is_active = 0 WHERE username = 'thieuxk';
