/* =====================================================================
   1. MUC DICH
      Bo tai khoan 'sa' khoi ung dung web. Tao mot SQL login rieng
      'hrm_au_app' voi quyen TOI THIEU dung du de chay cong tra cuu:
        - HRM_AU2 : SELECT tren 4 bang du lieu + ghi 2 bang app_*
        - HRMS    : SELECT toan schema dbo (bang phan ca def_kq_ban_* sinh
                    theo thang nen khong liet ke cung duoc)
      Ngay ca khi ung dung bi chiem quyen, ke tan cong khong the ALTER/DROP,
      khong doc duoc CSDL khac, khong dung duoc quyen server.

   2. ANH HUONG
      - Cap server: CREATE LOGIN (can quyen sysadmin de chay file nay).
      - Khong doi du lieu nghiep vu, khong khoa bang.
      - PHAI chay 2026-08-14_add_app_auth_audit.sql TRUOC, vi file nay cap
        quyen tren dbo.app_users / dbo.app_access_logs.

   3. TIEN DIEU KIEN
   ===================================================================== */
USE HRM_AU2;
GO

SELECT login_da_ton_tai = (SELECT COUNT(*) FROM sys.server_principals WHERE name = N'hrm_au_app'),
       co_app_users     = OBJECT_ID('dbo.app_users'),
       co_app_logs      = OBJECT_ID('dbo.app_access_logs');
/* Ky vong truoc khi chay: login_da_ton_tai = 0, hai cot con lai khac NULL. */
GO

/* =====================================================================
   4. THAY DOI
   ===================================================================== */

/* ---- 4.1 Tao login -------------------------------------------------- */
/* THAY <<DAT_MAT_KHAU_MANH_O_DAY>> bang mat khau ngau nhien >= 20 ky tu.
   KHONG commit mat khau that vao git -- no chi duoc nam o config/config.local.php.
   Sinh mat khau nhanh:  php -r "echo bin2hex(random_bytes(16));" */
IF NOT EXISTS (SELECT 1 FROM sys.server_principals WHERE name = N'hrm_au_app')
    CREATE LOGIN hrm_au_app
        WITH PASSWORD = '<<DAT_MAT_KHAU_MANH_O_DAY>>',
             DEFAULT_DATABASE = HRM_AU2,
             CHECK_POLICY = ON;
GO

/* ---- 4.2 Quyen trong HRM_AU2 ---------------------------------------- */
USE HRM_AU2;
GO

IF NOT EXISTS (SELECT 1 FROM sys.database_principals WHERE name = N'hrm_au_app')
    CREATE USER hrm_au_app FOR LOGIN hrm_au_app;
GO

/* Du lieu nhan su / cham cong: CHI DOC. App khong bao gio duoc ghi vao day --
   job Sync_Employees_HRMS_to_HRM_AU2 moi la chu so huu. */
GRANT SELECT ON dbo.hrms_employees           TO hrm_au_app;
GRANT SELECT ON dbo.hrms_employee_sync_logs  TO hrm_au_app;
GRANT SELECT ON dbo.zk_attendance_daily      TO hrm_au_app;
GRANT SELECT ON dbo.zk_checkinout            TO hrm_au_app;
GO

/* Bang cua rieng app: duoc ghi. */
GRANT SELECT, INSERT, UPDATE ON dbo.app_users       TO hrm_au_app;
GRANT SELECT, INSERT         ON dbo.app_access_logs TO hrm_au_app;
GO

/* Nhat ky la append-only -> chan xoa/sua o cap CSDL, khong tin vao code ung dung. */
DENY DELETE, UPDATE ON dbo.app_access_logs TO hrm_au_app;
DENY DELETE         ON dbo.app_users       TO hrm_au_app;
GO

/* Chan tuyet doi moi duong ghi vao du lieu nhan su, ke ca khi sau nay lo tay
   GRANT rong hon o cho khac. */
DENY INSERT, UPDATE, DELETE ON dbo.hrms_employees          TO hrm_au_app;
DENY INSERT, UPDATE, DELETE ON dbo.hrms_employee_sync_logs TO hrm_au_app;
DENY INSERT, UPDATE, DELETE ON dbo.zk_attendance_daily     TO hrm_au_app;
DENY INSERT, UPDATE, DELETE ON dbo.zk_checkinout           TO hrm_au_app;
GO

/* ---- 4.3 Quyen trong HRMS (chi doc) --------------------------------- */
/* Bang phan ca la def_kq_ban_d<YYYYMM> / def_kq_ban_m<YYYYMM>, sinh them moi
   thang -- nen cap SELECT tren ca schema thay vi liet ke tung bang. */
USE HRMS;
GO

IF NOT EXISTS (SELECT 1 FROM sys.database_principals WHERE name = N'hrm_au_app')
    CREATE USER hrm_au_app FOR LOGIN hrm_au_app;
GO

GRANT SELECT ON SCHEMA::dbo TO hrm_au_app;
DENY INSERT, UPDATE, DELETE ON SCHEMA::dbo TO hrm_au_app;
GO

/* =====================================================================
   5. DOI SOAT
   ===================================================================== */
USE HRM_AU2;
GO

SELECT csdl = DB_NAME(), quyen = p.permission_name, tren = OBJECT_NAME(p.major_id), trang_thai = p.state_desc
FROM sys.database_permissions p
JOIN sys.database_principals u ON u.principal_id = p.grantee_principal_id
WHERE u.name = N'hrm_au_app'
ORDER BY tren, quyen;
GO

/* Ky vong: khong co dong nao la GRANT INSERT/UPDATE/DELETE tren bang hrms_* hay zk_*.
   Kiem tra login KHONG co quyen server:  ky vong 0 dong. */
SELECT r.name AS server_role
FROM sys.server_role_members m
JOIN sys.server_principals r ON r.principal_id = m.role_principal_id
JOIN sys.server_principals l ON l.principal_id = m.member_principal_id
WHERE l.name = N'hrm_au_app';
GO

/* =====================================================================
   6. SAU KHI CHAY -- 3 viec bat buoc
      a) Sua config/config.local.php:  'username' => 'hrm_au_app',
                                       'password' => '<mat khau vua dat>'
      b) Mo lai ung dung, bam qua CA 6 trang de chac khong thieu quyen.
      c) DOI MAT KHAU 'sa' -- mat khau cu da nam trong lich su git (blocker B1),
         xoa file bay gio khong xoa duoc lich su.
   ===================================================================== */
