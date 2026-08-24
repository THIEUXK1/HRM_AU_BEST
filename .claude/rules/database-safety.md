# An toàn dữ liệu & quy trình Migration

> **Bối cảnh quyết định mọi thứ dưới đây:** dự án **không có ORM, không có công cụ migration**
> (không Laravel/Doctrine/Flyway). Mọi thay đổi schema là **SQL thủ công chạy tay** trên
> SQL Server. Vì vậy quy trình phải chặt hơn bình thường — không có lưới an toàn tự động.

## 1. Sự thật nền tảng

| Điều | Chi tiết |
|---|---|
| CSDL | Microsoft SQL Server — `10.0.60.33` / `HRM_AU2` |
| **Đây là CSDL THẬT** | **Không có staging.** Máy dev trỏ thẳng vào server production. Mọi lệnh ghi đều là ghi thật |
| Chủ sở hữu dữ liệu nhân sự | Job SQL Agent `Sync_Employees_HRMS_to_HRM_AU2`, chạy 06:00 hằng ngày |
| Vai trò của ứng dụng web | **Chỉ đọc.** Không có `INSERT`/`UPDATE`/`DELETE` nào trong codebase — kiểm chứng được bằng cách grep `app/Repositories/` |

## 2. Quy tắc tuyệt đối

| # | Quy tắc |
|---|---|
| 1 | **Không bao giờ tự ý chạy DDL/DML.** `ALTER`, `DROP`, `UPDATE`, `DELETE`, `TRUNCATE`, `MERGE` — đều phải được người dùng xác nhận tường minh trước |
| 2 | Trước khi xin xác nhận, phải nêu: **lệnh chính xác**, **bảng/số dòng bị ảnh hưởng**, **có rollback không** |
| 3 | **Không `DELETE` bản ghi nhân viên.** Nghỉ việc = `is_active = 0`. Xoá cứng làm mất lịch sử nhân sự |
| 4 | **Không sửa tay dữ liệu trong `dbo.hrms_employees`.** Sai dữ liệu → sửa ở HRMS rồi chạy lại job. Sửa tay sẽ bị lần sync sau ghi đè, tạo cảm giác "lỗi ma" |
| 5 | **Không `UPDATE`/`DELETE` trên `dbo.hrms_employee_sync_logs`.** Bảng này là **append-only** — nó là bằng chứng vận hành |
| 6 | Đọc thì tự do: `SELECT`, `EXPLAIN`, `sp_help`, đọc `INFORMATION_SCHEMA` — không cần xin phép |
| 7 | Không chắc môi trường là gì → **coi như production** |

## 3. Ứng dụng web: chỉ đọc

Nếu một yêu cầu buộc ứng dụng phải **ghi** vào CSDL (vd. thêm ghi chú, đánh dấu…):

1. **Không ghi vào bảng `hrms_*`.** Đó là dữ liệu do job sở hữu, sẽ bị ghi đè.
2. Tạo **bảng riêng của ứng dụng** (đề xuất tiền tố `app_`), liên kết bằng `employee_code`.
3. Hỏi `system-architect` trước — đây là thay đổi ranh giới kiến trúc, không phải việc thêm 1 câu SQL.

## 4. Quy trình Migration thủ công

Chưa có thư mục migration. Khi cần thay đổi schema, tạo `database/` và theo quy trình sau.

### 4.1 Đặt tên file

```
database/YYYY-MM-DD_<mô-tả-ngắn>.sql
database/YYYY-MM-DD_<mô-tả-ngắn>.rollback.sql
```

Ví dụ: `20260814_0930_add_index_dept_code.sql` + `.rollback.sql` đi kèm.

### 4.2 Mỗi migration phải có đủ 5 phần

```sql
-- 1. MỤC ĐÍCH: vì sao cần thay đổi này
-- 2. ẢNH HƯỞNG: bảng nào, ước tính bao nhiêu dòng, có khoá bảng không
-- 3. TIỀN ĐIỀU KIỆN: kiểm tra trước khi chạy
SELECT COUNT(*) AS truoc_khi_chay FROM dbo.<bảng>;

-- 4. THAY ĐỔI (bọc trong transaction nếu là DML)
BEGIN TRAN;
    -- ... lệnh ở đây ...
-- Kiểm tra kết quả TRƯỚC khi COMMIT
SELECT COUNT(*) AS sau_khi_chay FROM dbo.<bảng>;
-- COMMIT;   -- bỏ comment sau khi đã xem số liệu và thấy đúng
-- ROLLBACK; -- nếu số liệu sai

-- 5. ĐỐI SOÁT: truy vấn chứng minh kết quả đúng kỳ vọng
```

### 4.3 Yêu cầu bắt buộc với mọi migration

| # | Yêu cầu |
|---|---|
| 1 | **Idempotent** — chạy 2 lần không hỏng. Dùng `IF NOT EXISTS (SELECT 1 FROM sys.indexes WHERE name = ...)`, `IF COL_LENGTH('dbo.x','y') IS NULL`, v.v. |
| 2 | **Có file rollback** — nếu không rollback được (vd. xoá cột), phải ghi rõ **"KHÔNG THỂ HOÀN TÁC"** ngay đầu file và xin xác nhận riêng |
| 3 | **Có bước đối soát** — số dòng / checksum / bất biến nghiệp vụ trước và sau |
| 4 | **DML bọc trong `BEGIN TRAN`**, chỉ `COMMIT` sau khi đã xem số liệu |
| 5 | **Sao lưu trước** với mọi thay đổi có sửa/xoá dữ liệu: `SELECT * INTO dbo.<bảng>_bak_YYYYMMDD FROM dbo.<bảng>` |
| 6 | **Commit file `.sql` vào git trước khi chạy** — để có vết, kể cả khi chạy thất bại |

### 4.4 Trình tự chạy

1. Viết file migration + rollback.
2. Gọi subagent **`database-auditor`** review.
3. Chạy phần **tiền điều kiện** và ghi lại số liệu.
4. Sao lưu (nếu chạm dữ liệu).
5. Chạy trong transaction → xem số liệu → `COMMIT` hoặc `ROLLBACK`.
6. Chạy phần **đối soát**.
7. Cập nhật [`plans/00-context-memory.md`](../plans/00-context-memory.md) mục Decision Log.

## 5. Viết truy vấn an toàn

| # | Quy tắc |
|---|---|
| 1 | Tham số `@tên` cho **mọi** giá trị. Nội suy chỉ cho tên cột từ whitelist và số đã `Number()` |
| 2 | Cột sắp xếp mới → **phải** thêm vào hằng `SORTABLE` (`app/Repositories/EmployeeRepository.php`) |
| 3 | Đặt tên tham số theo cột (`@q`, `@from`); tối đa 2000 mã mỗi câu `IN (...)` vì SQL Server chỉ nhận 2100 tham số |
| 4 | SQL Server cấm lặp cột trong `ORDER BY` → chỉ thêm cột phụ khi khác cột chính |
| 5 | Phân trang dùng `OFFSET … ROWS FETCH NEXT … ROWS ONLY` (đã ép `Number()`) |
| 6 | Truy vấn mới phải **nêu rõ điều kiện `is_active`** — bỏ sót sẽ lẫn nhân viên đã nghỉ vào số liệu |
| 7 | Không `SELECT *` ở truy vấn danh sách. `findEmployee()` dùng `*` vì trang chi tiết cần toàn bộ cột |
| 8 | Lọc/sắp xếp theo cột mới → kiểm tra có index không trước khi ship |

## 6. Credential — nợ đang mở

**Vấn đề:** `config/config.php` **từng** chứa tài khoản `sa` kèm mật khẩu và đã được commit vào git.
File hiện tại đã sạch (`username`/`password` để rỗng, credential thật nằm ở `config/config.local.json`
đã gitignore), nhưng **mật khẩu vẫn nằm trong lịch sử git**. Đây là tài khoản toàn quyền trên toàn bộ
SQL Server, không chỉ `HRM_AU2`.

**Hướng xử lý (cần chủ dự án quyết — blocker B1):**

1. Tạo SQL login riêng cho ứng dụng, quyền **chỉ `SELECT`** trên 2 bảng `hrms_*`.
2. ~~Chuyển credential sang `config/config.local.json` (đã gitignore).~~ — đã làm.
3. ~~Để `config/config.php` chỉ còn giá trị mặc định vô hại / rỗng.~~ — đã làm.
4. **Đổi mật khẩu `sa`** — việc còn lại và là việc quan trọng nhất. Mật khẩu đã nằm trong lịch sử
   git, xoá file bây giờ **không xoá được lịch sử**.

**Trong lúc chờ:** không push repo này lên bất kỳ remote công khai nào.

## 7. Khi nghi ngờ dữ liệu sai

Đừng sửa dữ liệu. Chẩn đoán theo thứ tự:

1. Mở trang `/sync-logs` — lần chạy gần nhất `SUCCESS` hay `FAILED`? Chạy lúc nào?
2. So `source_rows` với `rows_inserted + rows_updated` — lệch nhiều là dấu hiệu job lỗi giữa chừng.
3. `rows_deactivated` tăng đột biến → nguồn HRMS có thể đã trả thiếu dữ liệu, **không phải**
   nhân viên nghỉ hàng loạt.
4. Sai ở một vài bản ghi → gần như chắc chắn sai từ **HRMS**, sửa ở nguồn.
5. Chỉ khi loại trừ hết các khả năng trên mới bàn tới việc can thiệp CSDL — và khi đó
   quay lại mục 2 và 4.
