/* =====================================================================
   ROLLBACK cho 2026-08-14_create_app_sql_login.sql
   Go login rieng cua ung dung. CHI chay khi da tra config/config.local.php
   ve credential cu -- neu khong, ung dung se khong ket noi duoc.
   ===================================================================== */

USE HRMS;
GO
IF EXISTS (SELECT 1 FROM sys.database_principals WHERE name = N'hrm_au_app')
    DROP USER hrm_au_app;
GO

USE HRM_AU2;
GO
IF EXISTS (SELECT 1 FROM sys.database_principals WHERE name = N'hrm_au_app')
    DROP USER hrm_au_app;
GO

IF EXISTS (SELECT 1 FROM sys.server_principals WHERE name = N'hrm_au_app')
    DROP LOGIN hrm_au_app;
GO

/* Doi soat: ky vong 0 dong. */
SELECT name FROM sys.server_principals WHERE name = N'hrm_au_app';
GO
