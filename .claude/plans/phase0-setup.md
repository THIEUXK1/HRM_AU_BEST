> ⚠️ **Tài liệu sử liệu — mô tả bản PHP đã gỡ ngày 2026-08-18.** Giữ lại vì phần *quyết định*
> (cấu trúc bảng, chỉ mục, quy ước cấu hình, cách job đồng bộ chạy) vẫn còn hiệu lực; riêng
> tên file và cách chạy thì đã thay bằng bản Node — xem [`rules/js-architecture.md`](../rules/js-architecture.md).

# Phase 0 — Khung dự án & CSDL

**Trạng thái: ✅ Đã hoàn tất.** File này ghi lại *những gì thực sự đã dựng* để phiên sau
không phải đọc lại toàn bộ code, và để dựng lại được trên máy mới.

## 0.1 Khung dự án

| Hạng mục | Kết quả | File |
|---|---|---|
| Cấu hình tập trung | Mảng `$config` với 3 nhóm: `db`, `app`, `vn_ltd_ids`. Ghi đè cục bộ bằng `config/config.local.php` (đã gitignore) qua `array_replace_recursive` | `config/config.php` |
| Khởi tạo | Nạp config + hạ tầng + helper; định nghĩa `BASE_PATH`, `APP_PATH`, `VIEW_PATH` | `bootstrap.php` |
| Kết nối CSDL | `db()` — PDO singleton, DSN `sqlsrv`, `Encrypt=1;TrustServerCertificate=1`, `ERRMODE_EXCEPTION`, `FETCH_ASSOC` | `app/Support/Database.php` |
| Helper dùng chung | `view()` · `renderToString()` · `e()` escape HTML · `qs()` dựng query string · `d()` định dạng `dd/mm/yyyy` · `detailRow()` · `currentPage()` · `sortLink()` | `app/Helpers/functions.php` |
| Layout | Sidebar + topbar + content; menu 3 mục tự đánh dấu active theo `basename($_SERVER['SCRIPT_NAME'])` | `app/Views/layouts/header.php`, `footer.php` |
| CSS / JS | Không preprocessor, không build step | `public/assets/style.css`, `public/assets/employees.js` |
| Encoding | `mb_internal_encoding('UTF-8')` + `<meta charset="utf-8">` + `htmlspecialchars(..., 'UTF-8')` — bắt buộc vì dữ liệu có dấu tiếng Việt | `bootstrap.php`, `app/Views/layouts/header.php` |
| Git | `.gitignore`: `config/config.local.php`, `config.local.php`, `*.log`, `.DS_Store` | `.gitignore` |

## 0.2 CSDL

**Server:** `10.0.60.33` · **Database:** `HRM_AU2` · **Loại:** Microsoft SQL Server

### Bảng `dbo.hrms_employees`

Bản sao dữ liệu nhân sự từ HRMS. Các cột ứng dụng đang dùng (đọc từ truy vấn thực tế
trong `app/Repositories/EmployeeRepository.php`):

| Nhóm | Cột |
|---|---|
| Định danh | `employee_code` (khoá tra cứu), `card_no` |
| Tên | `full_name`, `full_name_en` |
| Cá nhân | `gender`, `hire_date`, `termination_date` |
| Pháp nhân | `ltd_id`, `ltd_name`, `ltd_name_en` |
| Tổ chức | `dept_code`, `dept_name`, `job_name`, `job_grade_code` |
| Sản xuất | `factory`, `workshop`, `workline`, `shift_code` |
| Trạng thái | `is_active` (**1 = đang làm, 0 = đã nghỉ — đây là xoá mềm**) |
| Vết đồng bộ | `first_synced_at`, `last_synced_at` |

### Bảng `dbo.hrms_employee_sync_logs`

| Cột | Ý nghĩa |
|---|---|
| `id` | Khoá chính, tăng dần — dùng làm thứ tự thời gian (`ORDER BY id DESC`) |
| `started_at`, `finished_at` | Mốc thời gian chạy job |
| `source_rows` | Số bản ghi đọc được từ HRMS |
| `rows_inserted`, `rows_updated`, `rows_deactivated` | Kết quả đối soát của lần chạy |
| `status` | `SUCCESS` / `FAILED` / trạng thái khác (đang chạy) |
| `error_message` | Nội dung lỗi nếu `FAILED` |

## 0.3 Job đồng bộ

| Thuộc tính | Giá trị |
|---|---|
| Tên job | `Sync_Employees_HRMS_to_HRM_AU2` |
| Lịch chạy | **06:00 hằng ngày** |
| Chiều dữ liệu | HRMS → `HRM_AU2` (một chiều) |
| Cơ chế xoá | **Không `DELETE`.** Nhân viên biến mất khỏi nguồn được đặt `is_active = 0` (`rows_deactivated`) |
| Chủ sở hữu | Nằm ngoài repo này — job SQL Agent trên máy chủ CSDL |

> ⚠️ **Mã nguồn của job không nằm trong repo.** Muốn sửa logic đồng bộ phải làm trên SQL Server,
> không phải trong thư mục này. Ứng dụng web chỉ **đọc** kết quả.

## 0.4 Dựng lại trên máy mới

1. Cài Laragon (hoặc PHP 8 + web server bất kỳ), bật extension **`pdo_sqlsrv`**
   (không có extension này thì `db()` ném exception ngay ở request đầu tiên).
2. Copy thư mục dự án vào `C:\laragon\www\HRM_AU`.
3. Tạo `config/config.local.php` trả về mảng ghi đè phần `db` —
   **`config/config.php` để trống credential, không sửa trực tiếp**:
   ```php
   <?php return ['db' => ['username' => '...', 'password' => '...']];
   ```
4. Chạy web server. **Document root phải là `public/`**, không phải gốc dự án.

   | Cách | Lệnh / thao tác |
   |---|---|
   | **PHP dev server** (cách đang dùng hằng ngày) | `php -S 127.0.0.1:8765 -t c:/laragon/www/HRM_AU/public` → mở `http://127.0.0.1:8765/` |
   | Apache của Laragon | Bật Apache rồi **Laragon → Reload**. Laragon tự thấy `public/` và sinh vhost `auto.HRM_AU.test.conf` trỏ vào `.../HRM_AU/public` (giống dự án `HRM` bên cạnh) → mở `http://hrm_au.test/` |

5. Nếu 4 thẻ số liệu ở trang chủ hiện số → kết nối OK.

> ⚠️ Quên `/public` ở `-t` sẽ ra lỗi 404 cho mọi trang — entry point không còn ở gốc dự án.

## 0.5 Nợ còn lại từ Phase 0

- Credential đã được đưa ra khỏi `config/config.php` (chuyển sang `config/config.local.php`),
  **nhưng mật khẩu `sa` cũ vẫn nằm trong lịch sử git** — xem blocker **B1** ở
  [00-context-memory.md](00-context-memory.md).
- Chưa có tài liệu schema đầy đủ (kiểu dữ liệu, index, ràng buộc) — danh sách cột ở trên là
  **suy ra từ truy vấn**, chưa đối chiếu với `INFORMATION_SCHEMA`.
