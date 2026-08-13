/* =====================================================================
   Dong bo USERID cua ZKTime vao HRM_AU2.dbo.hrms_employees
     - Them cot zk_userid
     - Tao sp_SyncZkUserIdFromZKTime (chay doc lap, khong sua SP dong bo HRMS)
     - Gan them buoc 2 vao job Sync_Employees_HRMS_to_HRM_AU2 (06:00 hang ngay)

   Duong noi: hrms_employees.employee_code = ZKTime.dbo.USERINFO.SSN -> USERID
   Luu y: khong dung card_no <-> Badgenumber (chi khop 1/4655 nhan vien).
   ===================================================================== */

USE HRM_AU2;
GO

/* ---- 1. Them cot ---------------------------------------------------- */
IF COL_LENGTH('dbo.hrms_employees', 'zk_userid') IS NULL
    ALTER TABLE dbo.hrms_employees ADD zk_userid int NULL;
GO

/* ---- 2. Stored procedure dong bo ------------------------------------ */
CREATE OR ALTER PROCEDURE dbo.sp_SyncZkUserIdFromZKTime
    @Debug bit = 0
AS
BEGIN
    SET NOCOUNT ON;
    SET XACT_ABORT ON;

    /* Mot ma NV co the co nhieu ban ghi trong ZKTime (dang ky lai the/van tay).
       Lay USERID lon nhat = lan dang ky moi nhat, de ket qua on dinh giua cac lan chay. */
    IF OBJECT_ID('tempdb..#zk') IS NOT NULL DROP TABLE #zk;

    SELECT ssn       = LTRIM(RTRIM(u.SSN)) COLLATE DATABASE_DEFAULT,
           zk_userid = MAX(u.USERID)
    INTO #zk
    FROM ZKTime.dbo.USERINFO AS u
    WHERE u.SSN IS NOT NULL
      AND LTRIM(RTRIM(u.SSN)) <> ''
    GROUP BY LTRIM(RTRIM(u.SSN));

    DECLARE @linked int, @cleared int;

    UPDATE e
       SET e.zk_userid = z.zk_userid
    FROM dbo.hrms_employees AS e
    JOIN #zk AS z ON z.ssn = e.employee_code
    WHERE ISNULL(e.zk_userid, -1) <> z.zk_userid;
    SET @linked = @@ROWCOUNT;

    /* Khong con trong ZKTime -> go lien ket, tranh giu ID cu da chet */
    UPDATE e
       SET e.zk_userid = NULL
    FROM dbo.hrms_employees AS e
    WHERE e.zk_userid IS NOT NULL
      AND NOT EXISTS (SELECT 1 FROM #zk AS z WHERE z.ssn = e.employee_code);
    SET @cleared = @@ROWCOUNT;

    IF @Debug = 1
        SELECT rows_linked = @linked, rows_cleared = @cleared;

    DROP TABLE #zk;
END
GO

/* ---- 3. Gan vao job hang ngay --------------------------------------- */
/* Buoc 1 dang la "Quit with success" -> doi thanh "Go to next step" */
EXEC msdb.dbo.sp_update_jobstep
     @job_name          = N'Sync_Employees_HRMS_to_HRM_AU2',
     @step_id           = 1,
     @on_success_action = 3;

IF NOT EXISTS (
    SELECT 1 FROM msdb.dbo.sysjobsteps s
    JOIN msdb.dbo.sysjobs j ON j.job_id = s.job_id
    WHERE j.name = N'Sync_Employees_HRMS_to_HRM_AU2'
      AND s.step_name = N'Chay sp_SyncZkUserIdFromZKTime'
)
    EXEC msdb.dbo.sp_add_jobstep
         @job_name          = N'Sync_Employees_HRMS_to_HRM_AU2',
         @step_name         = N'Chay sp_SyncZkUserIdFromZKTime',
         @subsystem         = N'TSQL',
         @database_name     = N'HRM_AU2',
         @command           = N'EXEC dbo.sp_SyncZkUserIdFromZKTime;',
         @on_success_action = 1,   -- Quit with success
         @on_fail_action    = 2;   -- Quit with failure
GO
