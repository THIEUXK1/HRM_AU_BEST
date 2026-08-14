/* =====================================================================
   ROLLBACK cho 2026-08-14_add_app_auth_audit.sql

   CANH BAO: xoa dbo.app_access_logs la XOA BANG CHUNG ai da xem du lieu
   nhan su. Sao luu truoc khi chay, tru khi chac chan bang con rong.

   Chay rollback = ung dung tro lai trang thai KHONG CO DANG NHAP.
   Chi lam viec nay khi da go requireAuth() khoi cac entry point trong public/.
   ===================================================================== */
USE HRM_AU2;
GO

/* ---- Sao luu truoc khi xoa ------------------------------------------ */
IF OBJECT_ID('dbo.app_access_logs') IS NOT NULL
   AND OBJECT_ID('dbo.app_access_logs_bak_20260814') IS NULL
    SELECT * INTO dbo.app_access_logs_bak_20260814 FROM dbo.app_access_logs;
GO

IF OBJECT_ID('dbo.app_users') IS NOT NULL
   AND OBJECT_ID('dbo.app_users_bak_20260814') IS NULL
    SELECT * INTO dbo.app_users_bak_20260814 FROM dbo.app_users;
GO

SELECT bang = 'app_access_logs_bak', so_dong = COUNT(*) FROM dbo.app_access_logs_bak_20260814
UNION ALL
SELECT bang = 'app_users_bak',       so_dong = COUNT(*) FROM dbo.app_users_bak_20260814;
GO

/* ---- Xoa bang ------------------------------------------------------- */
IF OBJECT_ID('dbo.app_access_logs') IS NOT NULL DROP TABLE dbo.app_access_logs;
GO
IF OBJECT_ID('dbo.app_users') IS NOT NULL DROP TABLE dbo.app_users;
GO

/* ---- Doi soat ------------------------------------------------------- */
SELECT con_lai_app_users       = OBJECT_ID('dbo.app_users'),
       con_lai_app_access_logs = OBJECT_ID('dbo.app_access_logs');
/* Ky vong: ca hai NULL. Ban sao *_bak_20260814 van con -- xoa tay khi khong can. */
GO
