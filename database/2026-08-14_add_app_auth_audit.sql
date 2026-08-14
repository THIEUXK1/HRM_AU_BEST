/* =====================================================================
   1. MUC DICH
      Chan truy cap an danh vao du lieu nhan su. Tao 2 bang RIENG CUA APP:
        - dbo.app_users        : tai khoan dang nhap cong tra cuu
        - dbo.app_access_logs  : nhat ky "ai xem du lieu cua ai"
      Tien to app_ de tach bach voi cac bang hrms_* do job sync so huu.
      Job Sync_Employees_HRMS_to_HRM_AU2 KHONG dong toi 2 bang nay.

   2. ANH HUONG
      - Chi CREATE TABLE / CREATE INDEX moi. Khong ALTER, khong DROP, khong
        dong toi bang hrms_* hay bang cu nao.
      - 0 dong du lieu hien co bi thay doi. Khong khoa bang nghiep vu.
      - Ghi 1 dong seed vao app_users (tai khoan admin dau tien).
      - Sau khi chay, app chuyen tu CHI DOC sang co ghi -- nhung chi ghi vao
        2 bang app_* nay.

   3. TIEN DIEU KIEN
   ===================================================================== */
USE HRM_AU2;
GO

/* sqlcmd mac dinh QUOTED_IDENTIFIER OFF -> tao filtered index (muc 4.2) se loi 1934.
   Bat tuong minh de chay bang sqlcmd hay SSMS deu cho ket qua giong nhau. */
SET QUOTED_IDENTIFIER ON;
SET ANSI_NULLS ON;
GO

SELECT ton_tai_app_users       = OBJECT_ID('dbo.app_users'),
       ton_tai_app_access_logs = OBJECT_ID('dbo.app_access_logs');
GO

/* =====================================================================
   4. THAY DOI  (DDL -- idempotent, chay lai nhieu lan khong hong)
   ===================================================================== */

/* ---- 4.1 Tai khoan dang nhap --------------------------------------- */
IF OBJECT_ID('dbo.app_users') IS NULL
BEGIN
    CREATE TABLE dbo.app_users (
        id              int IDENTITY(1,1) NOT NULL,
        username        nvarchar(64)  NOT NULL,
        password_hash   nvarchar(255) NOT NULL,   -- password_hash() cua PHP, thuat toan bcrypt
        full_name       nvarchar(128) NULL,
        role            nvarchar(16)  NOT NULL CONSTRAINT DF_app_users_role     DEFAULT ('viewer'),
        is_active       bit           NOT NULL CONSTRAINT DF_app_users_active   DEFAULT (1),
        /* Khoa tam sau nhieu lan sai mat khau -- chan do mat khau tu dong */
        failed_attempts int           NOT NULL CONSTRAINT DF_app_users_failed   DEFAULT (0),
        locked_until    datetime2(0)  NULL,
        last_login_at   datetime2(0)  NULL,
        created_at      datetime2(0)  NOT NULL CONSTRAINT DF_app_users_created  DEFAULT (SYSDATETIME()),
        CONSTRAINT PK_app_users        PRIMARY KEY CLUSTERED (id),
        CONSTRAINT UQ_app_users_uname  UNIQUE (username),
        CONSTRAINT CK_app_users_role   CHECK (role IN ('admin', 'viewer'))
    );
END
GO

/* ---- 4.2 Nhat ky truy cap ------------------------------------------ */
/* Bang nay la APPEND-ONLY, giong hrms_employee_sync_logs: chi INSERT va SELECT.
   Khong bao gio UPDATE/DELETE -- no la bang chung ai da xem du lieu nhan su. */
IF OBJECT_ID('dbo.app_access_logs') IS NULL
BEGIN
    CREATE TABLE dbo.app_access_logs (
        id           bigint IDENTITY(1,1) NOT NULL,
        occurred_at  datetime2(0)  NOT NULL CONSTRAINT DF_app_logs_at DEFAULT (SYSDATETIME()),
        /* Luu ca user_id lan username: log phai doc duoc ngay ca khi tai khoan
           bi doi ten hoac vo hieu hoa sau nay. */
        user_id      int           NULL,
        username     nvarchar(64)  NULL,
        action       nvarchar(24)  NOT NULL,   -- view | login | logout | login_failed | password_change
        page         nvarchar(64)  NULL,       -- ten script, vd. employees / employee / timesheet_data
        query_string nvarchar(512) NULL,       -- bo loc dang xem (da cat bot neu qua dai)
        target_code  nvarchar(32)  NULL,       -- ma nhan vien bi xem chi tiet, neu co
        row_count    int           NULL,       -- so dong du lieu nhan su tra ve cho request nay
        ip           nvarchar(45)  NULL,       -- du cho IPv6
        user_agent   nvarchar(256) NULL,
        CONSTRAINT PK_app_access_logs PRIMARY KEY CLUSTERED (id)
    );
END
GO

/* Index phuc vu 3 cau hoi hay gap khi dieu tra:
   "hom qua ai vao?", "user X da xem gi?", "ho so nhan vien Y bi ai mo?" */
IF NOT EXISTS (SELECT 1 FROM sys.indexes WHERE name = 'IX_app_logs_at' AND object_id = OBJECT_ID('dbo.app_access_logs'))
    CREATE INDEX IX_app_logs_at     ON dbo.app_access_logs (occurred_at DESC);
GO
IF NOT EXISTS (SELECT 1 FROM sys.indexes WHERE name = 'IX_app_logs_user' AND object_id = OBJECT_ID('dbo.app_access_logs'))
    CREATE INDEX IX_app_logs_user   ON dbo.app_access_logs (username, occurred_at DESC);
GO
IF NOT EXISTS (SELECT 1 FROM sys.indexes WHERE name = 'IX_app_logs_target' AND object_id = OBJECT_ID('dbo.app_access_logs'))
    CREATE INDEX IX_app_logs_target ON dbo.app_access_logs (target_code) WHERE target_code IS NOT NULL;
GO

/* ---- 4.3 Tai khoan admin dau tien ----------------------------------- */
/* Mat khau tam:  HrmAu@2026-doi-ngay
   DOI NGAY sau lan dang nhap dau tien tai trang "Tai khoan" (account.php).
   Hash duoi day sinh bang: php -r "echo password_hash('HrmAu@2026-doi-ngay', PASSWORD_DEFAULT);" */
BEGIN TRAN;

IF NOT EXISTS (SELECT 1 FROM dbo.app_users WHERE username = N'admin')
    INSERT INTO dbo.app_users (username, password_hash, full_name, role)
    VALUES (N'admin',
            N'$2y$10$OyAiNa8kcQf0PVuhwyRX0OIAVWyksYYoyLtRpTYAMLNS957mUCGb.',
            N'Quan tri he thong',
            N'admin');

SELECT so_tai_khoan = COUNT(*) FROM dbo.app_users;
-- COMMIT;    -- bo comment sau khi thay so_tai_khoan = 1
-- ROLLBACK;  -- neu so lieu sai
GO

/* =====================================================================
   5. DOI SOAT -- chay sau khi COMMIT
   ===================================================================== */
SELECT bang = 'app_users',       so_dong = COUNT(*) FROM dbo.app_users
UNION ALL
SELECT bang = 'app_access_logs', so_dong = COUNT(*) FROM dbo.app_access_logs;

/* Ky vong: app_users = 1 (admin), app_access_logs = 0.
   Sau khi dang nhap lan dau, chay lai cau duoi -- phai thay dong action='login'. */
SELECT TOP 10 occurred_at, username, action, page, ip
FROM dbo.app_access_logs
ORDER BY id DESC;
GO
