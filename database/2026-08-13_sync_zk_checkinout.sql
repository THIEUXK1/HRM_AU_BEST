/* =====================================================================
   Dong bo du lieu cham cong ZKTime -> HRM_AU2
     - zk_checkinout        : tung luot quet the (nguyen ban)
     - zk_attendance_daily  : tong hop moi nguoi / moi ngay (vao dau - ra cuoi)
     - sp_SyncZkCheckInOut  : dong bo tang dan theo moc thoi gian
     - zk_sync_logs         : nhat ky moi lan chay

   Khoa noi: zk_checkinout.zk_userid = hrms_employees.zk_userid
   -> KHONG luu employee_code trong 2 bang nay de tranh du lieu cu khi
      lien ket ZKTime thay doi; luon JOIN sang hrms_employees khi truy van.

   Nguon: ZKTime.dbo.CHECKINOUT, PK (USERID, CHECKTIME) duy nhat -> MERGE idempotent.
   Loc rac: chi nhan CHECKTIME tu 2024-01-01 den het ngay mai
            (bang nguon co ~2.162 dong loi: nam 2000, 2085, 2117...).
   ===================================================================== */

USE HRM_AU2;
GO

/* ---- 1. Bang du lieu quet the tho ----------------------------------- */
IF OBJECT_ID('dbo.zk_checkinout') IS NULL
BEGIN
    CREATE TABLE dbo.zk_checkinout (
        zk_userid   int          NOT NULL,
        check_time  datetime     NOT NULL,
        check_type  varchar(10)  NULL,
        sensor_id   varchar(20)  NULL,
        device_sn   varchar(50)  NULL,
        verify_code int          NULL,
        work_date   AS CAST(check_time AS date) PERSISTED,
        synced_at   datetime2(0) NOT NULL CONSTRAINT DF_zk_checkinout_synced DEFAULT SYSDATETIME(),
        CONSTRAINT PK_zk_checkinout PRIMARY KEY CLUSTERED (zk_userid, check_time)
    );

    /* Phuc vu truy van theo khoang ngay cho toan cong ty */
    CREATE NONCLUSTERED INDEX IX_zk_checkinout_workdate
        ON dbo.zk_checkinout (work_date) INCLUDE (zk_userid, check_time);
END
GO

/* ---- 2. Bang tong hop theo ngay ------------------------------------- */
IF OBJECT_ID('dbo.zk_attendance_daily') IS NULL
BEGIN
    CREATE TABLE dbo.zk_attendance_daily (
        zk_userid    int          NOT NULL,
        work_date    date         NOT NULL,
        first_in     datetime     NULL,
        last_out     datetime     NULL,
        punch_count  int          NOT NULL,
        work_minutes int          NULL,
        updated_at   datetime2(0) NOT NULL CONSTRAINT DF_zk_daily_updated DEFAULT SYSDATETIME(),
        CONSTRAINT PK_zk_attendance_daily PRIMARY KEY CLUSTERED (zk_userid, work_date)
    );

    CREATE NONCLUSTERED INDEX IX_zk_daily_workdate
        ON dbo.zk_attendance_daily (work_date) INCLUDE (zk_userid, first_in, last_out);
END
GO

/* ---- 3. Nhat ky dong bo --------------------------------------------- */
IF OBJECT_ID('dbo.zk_sync_logs') IS NULL
BEGIN
    CREATE TABLE dbo.zk_sync_logs (
        id            int IDENTITY(1,1) PRIMARY KEY,
        started_at    datetime2(0) NOT NULL,
        finished_at   datetime2(0) NULL,
        from_date     date         NULL,
        to_date       date         NULL,
        rows_inserted int          NULL,
        rows_daily    int          NULL,
        status        varchar(20)  NOT NULL,
        error_message nvarchar(max) NULL
    );
END
GO

/* ---- 4. Stored procedure dong bo ------------------------------------ */
CREATE OR ALTER PROCEDURE dbo.sp_SyncZkCheckInOut
    @FromDate date = NULL,   -- NULL = tu dong lay tu moc da dong bo, lui 3 ngay
    @ToDate   date = NULL,   -- NULL = het ngay mai
    @Debug    bit  = 0
AS
BEGIN
    SET NOCOUNT ON;
    SET XACT_ABORT ON;

    DECLARE @minValid date = '2024-01-01';   -- truoc moc nay ZKTime da chuyen sang bang luu tru
    DECLARE @logId int, @inserted int = 0, @daily int = 0;

    /* Moc tang dan: lui 3 ngay de bat cac may cham cong dong bo tre */
    IF @FromDate IS NULL
    BEGIN
        DECLARE @watermark datetime = (SELECT MAX(check_time) FROM dbo.zk_checkinout);
        SET @FromDate = CASE WHEN @watermark IS NULL
                             THEN @minValid
                             ELSE CAST(DATEADD(day, -3, @watermark) AS date) END;
    END

    IF @FromDate < @minValid SET @FromDate = @minValid;
    IF @ToDate IS NULL SET @ToDate = CAST(DATEADD(day, 1, GETDATE()) AS date);

    INSERT INTO dbo.zk_sync_logs (started_at, from_date, to_date, status)
    VALUES (SYSDATETIME(), @FromDate, @ToDate, 'RUNNING');
    SET @logId = SCOPE_IDENTITY();

    BEGIN TRY
        DECLARE @from datetime = CAST(@FromDate AS datetime);
        DECLARE @to   datetime = DATEADD(day, 1, CAST(@ToDate AS datetime));

        /* --- 4a. Chep luot quet the moi (chi them, khong sua ban ghi cu) --- */
        INSERT INTO dbo.zk_checkinout (zk_userid, check_time, check_type, sensor_id, device_sn, verify_code)
        SELECT ci.USERID, ci.CHECKTIME, ci.CHECKTYPE, ci.SENSORID, ci.sn, ci.VERIFYCODE
        FROM ZKTime.dbo.CHECKINOUT AS ci
        WHERE ci.CHECKTIME >= @from
          AND ci.CHECKTIME <  @to
          AND NOT EXISTS (
                SELECT 1 FROM dbo.zk_checkinout AS z
                WHERE z.zk_userid = ci.USERID AND z.check_time = ci.CHECKTIME
              );
        SET @inserted = @@ROWCOUNT;

        /* --- 4b. Dung lai tong hop ngay cho dung khoang vua dong bo -------
           CHECKTYPE cua thiet bi khong dang tin (99,7% ban ghi deu la 'I'),
           nen gio vao/ra duoc suy ra: quet dau tien = vao, quet cuoi = ra. */
        DECLARE @dFrom date = @FromDate, @dTo date = @ToDate;

        ;WITH agg AS (
            SELECT zk_userid,
                   work_date,
                   first_in    = MIN(check_time),
                   last_out    = MAX(check_time),
                   punch_count = COUNT(*)
            FROM dbo.zk_checkinout
            WHERE work_date >= @dFrom AND work_date <= @dTo
            GROUP BY zk_userid, work_date
        )
        MERGE dbo.zk_attendance_daily AS tgt
        USING agg AS src
              ON tgt.zk_userid = src.zk_userid AND tgt.work_date = src.work_date
        WHEN MATCHED AND (tgt.first_in <> src.first_in
                       OR tgt.last_out <> src.last_out
                       OR tgt.punch_count <> src.punch_count)
        THEN UPDATE SET
                tgt.first_in     = src.first_in,
                tgt.last_out     = src.last_out,
                tgt.punch_count  = src.punch_count,
                /* Chi 1 luot quet trong ngay -> khong du de tinh gio lam */
                tgt.work_minutes = CASE WHEN src.punch_count > 1
                                        THEN DATEDIFF(minute, src.first_in, src.last_out) END,
                tgt.updated_at   = SYSDATETIME()
        WHEN NOT MATCHED BY TARGET
        THEN INSERT (zk_userid, work_date, first_in, last_out, punch_count, work_minutes)
             VALUES (src.zk_userid, src.work_date, src.first_in, src.last_out, src.punch_count,
                     CASE WHEN src.punch_count > 1
                          THEN DATEDIFF(minute, src.first_in, src.last_out) END);
        SET @daily = @@ROWCOUNT;

        UPDATE dbo.zk_sync_logs
           SET finished_at   = SYSDATETIME(),
               rows_inserted = @inserted,
               rows_daily    = @daily,
               status        = 'SUCCESS'
        WHERE id = @logId;

        IF @Debug = 1
            SELECT from_date = @FromDate, to_date = @ToDate,
                   rows_inserted = @inserted, rows_daily = @daily;
    END TRY
    BEGIN CATCH
        UPDATE dbo.zk_sync_logs
           SET finished_at   = SYSDATETIME(),
               status        = 'FAILED',
               error_message = ERROR_MESSAGE()
        WHERE id = @logId;

        THROW;
    END CATCH
END
GO

/* ---- 5. Gan vao job hang ngay (buoc 3) ------------------------------ */
EXEC msdb.dbo.sp_update_jobstep
     @job_name          = N'Sync_Employees_HRMS_to_HRM_AU2',
     @step_id           = 2,
     @on_success_action = 3;   -- Go to next step

IF NOT EXISTS (
    SELECT 1 FROM msdb.dbo.sysjobsteps s
    JOIN msdb.dbo.sysjobs j ON j.job_id = s.job_id
    WHERE j.name = N'Sync_Employees_HRMS_to_HRM_AU2'
      AND s.step_name = N'Chay sp_SyncZkCheckInOut'
)
    EXEC msdb.dbo.sp_add_jobstep
         @job_name          = N'Sync_Employees_HRMS_to_HRM_AU2',
         @step_name         = N'Chay sp_SyncZkCheckInOut',
         @subsystem         = N'TSQL',
         @database_name     = N'HRM_AU2',
         @command           = N'EXEC dbo.sp_SyncZkCheckInOut;',
         @on_success_action = 1,   -- Quit with success
         @on_fail_action    = 2;   -- Quit with failure
GO
