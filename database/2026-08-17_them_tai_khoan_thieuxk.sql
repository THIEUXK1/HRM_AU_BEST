-- 1. MỤC ĐÍCH: thêm tài khoản quản trị 'thieuxk' theo yêu cầu chủ dự án.
--    Mật khẩu do chủ dự án chỉ định. Hash bcrypt sinh sẵn bằng x/crypto/bcrypt (cost 10),
--    nhãn '$2a$' — hàm comparePassword() của bản Go đọc được cả '$2a$' lẫn '$2y$' của PHP.
--
--    CẢNH BÁO: mật khẩu này ngắn hơn mức tối thiểu 10 ký tự mà trang /account bắt buộc,
--    nên tài khoản KHÔNG tự đổi lại về mật khẩu cũ được. Nên đổi sau lần đăng nhập đầu.
--
-- 2. ẢNH HƯỞNG: dbo.app_users — thêm đúng 1 dòng. Không khoá bảng, không đụng dữ liệu hrms_*.
--
-- 3. TIỀN ĐIỀU KIỆN
SELECT COUNT(*) AS truoc_khi_chay FROM dbo.app_users;
SELECT COUNT(*) AS da_co_thieuxk FROM dbo.app_users WHERE username = 'thieuxk';

-- 4. THAY ĐỔI
BEGIN TRAN;

    -- Idempotent: chạy lại lần hai không tạo trùng, cũng không ghi đè mật khẩu đang dùng.
    IF NOT EXISTS (SELECT 1 FROM dbo.app_users WHERE username = 'thieuxk')
    BEGIN
        INSERT INTO dbo.app_users (username, password_hash, full_name, role, is_active)
        VALUES ('thieuxk',
                '$2a$10$6Vu2YnFqwua3rdpBI.PKo.LnbF4.j4hHdcEzZ3yvezz/5GmF8KvJi',
                N'thieuxk',   -- chưa biết họ tên thật; sửa lại trong CSDL khi có
                'admin',
                1);
    END

-- Kiểm tra kết quả TRƯỚC khi COMMIT.
-- Tự quyết định thay vì bắt bỏ comment tay: điều kiện đúng/sai ở đây rõ ràng và duy nhất —
-- phải có đúng 1 dòng 'thieuxk'. Nhiều hơn hoặc ít hơn đều là bất thường, không có vùng xám
-- nào để người chạy phải cân nhắc.
DECLARE @sau_khi_chay int = (SELECT COUNT(*) FROM dbo.app_users WHERE username = 'thieuxk');
SELECT @sau_khi_chay AS so_dong_thieuxk, (SELECT COUNT(*) FROM dbo.app_users) AS tong_tai_khoan;

IF @sau_khi_chay = 1
BEGIN
    COMMIT;
    PRINT 'COMMIT: tai khoan thieuxk da san sang.';
END
ELSE
BEGIN
    ROLLBACK;
    PRINT 'ROLLBACK: so dong bat thuong, khong ghi gi.';
END

-- 5. ĐỐI SOÁT: tài khoản mới phải là admin, đang hoạt động, chưa từng đăng nhập.
SELECT id, username, full_name, role, is_active, failed_attempts, locked_until, last_login_at
FROM dbo.app_users WHERE username = 'thieuxk';
