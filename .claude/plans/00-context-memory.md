# Bộ nhớ bối cảnh — HRM_AU

> **Cách dùng:** cập nhật file này ở **cuối mỗi phiên làm việc**. Đây là nơi đọc đầu tiên khi
> bắt đầu phiên mới để biết đang dở việc gì. Giữ ngắn — việc đã xong lâu thì gộp thành 1 dòng.

**Cập nhật lần cuối:** 2026-08-13

---

## 1. Đang làm gì

| Mục | Nội dung |
|---|---|
| **Phase hiện tại** | Phase 1 — tính năng cốt lõi (đã xong phần chính) |
| **Task đang mở** | Không có task code nào đang dở. Vừa hoàn tất: (1) thiết lập `.claude/` (plans + rules + agents); (2) **tái cấu trúc thư mục** sang phân lớp `app/` — xem Decision Log dòng đầu. |
| **Việc tiếp theo đề xuất** | Phase 2 — xác thực & phân quyền (xem lý do ưu tiên ở [00-master-plan.md](00-master-plan.md) mục 4) |

## 2. Trạng thái repo

- Nhánh: `main`
- Commit gần nhất: `a9aed19 — Initial commit: HRM_AU`
- Lịch sử git chỉ có **1 commit**; chưa áp dụng nhánh feature. Từ nay theo
  [`rules/architecture-workflow.md`](../rules/architecture-workflow.md).

## 3. Blockers

| # | Blocker | Ảnh hưởng | Cần ai quyết |
|---|---|---|---|
| B1 | Mật khẩu `sa` **vẫn nằm trong lịch sử git** (commit `a9aed19`). Ứng dụng đã thôi dùng `sa` (xem B4), nhưng mật khẩu cũ vẫn hợp lệ và vẫn nằm trong lịch sử — xoá file không xoá được lịch sử | Ai đọc được repo là có toàn quyền SQL Server | Chủ dự án — **đổi mật khẩu `sa`**. Đây là việc duy nhất còn lại của B1; kiểm job `Sync_Employees_HRMS_to_HRM_AU2` và các app khác có đang dùng `sa` không trước khi đổi |
| B2 | ~~Chưa có cơ chế xác thực người dùng~~ — **đã xong 2026-08-14**: bảng `app_users` + session PHP, mọi entry point gọi `requireAuth()` | — | Đã quyết: bảng user riêng, không AD/LDAP |
| B4 | ~~SQL login riêng~~ — **đã xong 2026-08-14**: app chạy bằng `hrm_au_app` (`sysadmin = 0`), đã kiểm chứng không ghi được vào `hrms_*`/`zk_*`, không mở được CSDL khác | — | Mật khẩu nằm ở `config/config.local.php` (đã gitignore) |
| B5 | Chỉ có 1 tài khoản `admin` với mật khẩu tạm trong migration; chưa có UI tạo tài khoản cho người khác | Chưa giao được cho nhiều người dùng | Chủ dự án — quyết cần trang quản trị tài khoản hay tạo tay bằng SQL |
| B3 | Không có DB staging | Mọi thao tác dev chạy trên `10.0.60.33/HRM_AU2` thật | Chủ dự án / IT hạ tầng |

## 4. Nhật ký quyết định (Decision Log)

Ghi theo thứ tự mới nhất trước. Mỗi dòng: **quyết định — lý do — hệ quả**.

| Ngày | Quyết định | Lý do | Hệ quả |
|---|---|---|---|
| 2026-08-14 | App kết nối bằng **`hrm_au_app`** thay `sa`; quyền cấp ở **cấp CSDL bằng `DENY`**, không chỉ dựa vào code không viết lệnh ghi | Code có thể sai hoặc bị chèn; `DENY` thì driver từ chối trước khi chạm dữ liệu | Thêm bảng mới cho app → phải `GRANT` tường minh cho `hrm_au_app`, nếu không trang sẽ lỗi quyền. Sửa `database/2026-08-14_create_app_sql_login.sql` và chạy lại (idempotent) |
| 2026-08-14 | Index lọc `IX_app_logs_target` trên `app_access_logs` | Chỉ cần index phần `target_code IS NOT NULL` — đa số dòng nhật ký không có mã nhân viên | **Mọi INSERT/UPDATE/DELETE vào bảng này bắt buộc `QUOTED_IDENTIFIER ON`**. PHP `pdo_sqlsrv` mặc định đã ON; nhưng `sqlcmd` mặc định OFF → chạy tay phải `SET QUOTED_IDENTIFIER ON;` trước |
| 2026-08-14 | **Ứng dụng chuyển từ chỉ-đọc sang có ghi**, giới hạn ở 2 bảng tiền tố `app_` (`app_users`, `app_access_logs`) | Đăng nhập và nhật ký truy cập buộc phải có chỗ ghi; ghi vào bảng `hrms_*` sẽ bị job 06:00 ghi đè | Ranh giới mới: bảng `hrms_*`/`zk_*` vẫn tuyệt đối chỉ đọc. Script `create_app_sql_login.sql` DENY ghi lên chúng ở cấp CSDL, không tin vào code |
| 2026-08-14 | Xác thực bằng **bảng user riêng + session PHP**, không AD/LDAP | Không thêm phụ thuộc (ext ldap, cấu hình domain); giữ "copy là chạy" | Mật khẩu quản lý thủ công; khoá tạm 15 phút sau 5 lần sai; phiên hết hạn sau 60 phút không thao tác (`config['auth']`) |
| 2026-08-14 | `AuthService.php` **tự `require_once` 2 repository của nó**, khác thông lệ entry point tự nạp đủ | Mọi entry point đều cần nó; bắt khai báo 3 dòng ở 14 file thì sót là chuyện sớm muộn — mà sót ở đây nghĩa là một trang không được bảo vệ | Ngoại lệ có chủ ý, chỉ áp dụng cho AuthService |
| 2026-08-14 | Nhật ký ghi ở **shutdown function**, endpoint AJAX cũng ghi | Cần `row_count` — chỉ biết sau khi truy vấn xong. AJAX là đường lấy dữ liệu thật, bỏ qua thì nhật ký vô nghĩa | Mỗi request tốn thêm 1 INSERT. Lỗi ghi log bị nuốt (`try/catch` rỗng) để không làm hỏng trang đang xem — đánh đổi có chủ ý |
| 2026-08-14 | `registerFailedLogin()` **nội suy** `AUTH_MAX_FAILED`/`AUTH_LOCK_MINUTES` sau khi ép `(int)`, không dùng placeholder | `pdo_sqlsrv` gửi tham số dạng nvarchar → `DATEADD` báo lỗi "Argument data type nvarchar is invalid for argument 2" | Ràng buộc kỹ thuật mới: tham số là **số** cho hàm ngày tháng của SQL Server thì phải ép `(int)` rồi nội suy, hoặc `CAST(:p AS int)` |
| 2026-08-13 | **Chuyển toàn bộ entry point + `assets/` vào `public/`**, đặt `public/` làm document root | 9 file `.php` nằm trần ở gốc dự án gây rối mắt; đồng thời `app/`, `config/`, `database/` đang lộ ra web | URL đổi sang `hrm_au.test/…` — Laragon tự sinh vhost khi thấy `public/` (dự án `HRM` bên cạnh đã vậy). Entry point đổi sang `require dirname(__DIR__) . '/bootstrap.php'`. **Cần bấm Laragon → Reload một lần** |
| 2026-08-13 | **Tái cấu trúc sang phân lớp `app/`** (Repositories / Services / Views / Helpers / Support) + `config/` + `bootstrap.php`; xoá `src/` và `includes/` | Code UI và business logic bị trộn lẫn: SQL và view lẫn trong `src/`, hàm `row()` khai báo giữa `employee.php`, khối `<script>` 160 dòng nhúng biến PHP nằm trong `employees.php` | **Giữ nguyên URL** (entry point vẫn ở root, không cần đổi docroot Laragon). Thêm helper `view()`/`renderToString()`. JS tách ra `assets/employees.js`, nhận trạng thái qua `data-*`. Đã lint sạch + smoke test 5 trang với dữ liệu thật |
| 2026-08-13 | Không nhúng biến PHP vào JavaScript | JS nhúng PHP thì không cache được, không tách file được, và trộn hai tầng | Trạng thái đầu vào truyền qua `data-*` attribute, JS đọc bằng `dataset` |
| 2026-08-13 | Tầng view dùng **100% JS qua AJAX**, không full page reload | Reload gây nháy màn hình, mất vị trí cuộn, mất focus khi đang gõ tìm kiếm | Phải tách `employees_query.php` (state) + `employees_panel.php` (fragment) để `employees.php` và `employees_data.php` dùng chung |
| 2026-08-13 | Bảng danh sách **gọn trong 1 màn hình**, pager luôn thấy, dropdown chọn là lọc ngay | Yêu cầu người dùng; tránh phải cuộn để thao tác | `table-layout: fixed` + `colgroup`; JS auto-fit số dòng/trang theo chiều cao thật (đợi 2 lần `requestAnimationFrame`) |
| 2026-08-13 | Số dòng/trang lưu bằng **cookie `pp` + `pp_manual`**, không lưu DB | Không có bảng user/session; cookie là chỗ duy nhất giữ được sở thích | Phải phân biệt giá trị do JS auto-fit ghi với lựa chọn thủ công của người dùng → sinh ra cookie thứ hai `pp_manual` |
| 2026-08-13 | Placeholder tìm kiếm tách thành `:q1/:q2/:q3` thay vì tái dùng `:q` | Driver `pdo_sqlsrv` **không cho** dùng lại một named placeholder nhiều lần trong cùng câu lệnh | Ràng buộc kỹ thuật cố định, áp dụng cho mọi truy vấn mới |
| 2026-08-13 | Sắp xếp qua **whitelist `SORTABLE`** trong `EmployeeRepository.php` | Tên cột không tham số hoá được bằng prepared statement | Muốn cho phép sắp xếp cột mới → **phải** thêm vào `SORTABLE`, không nối chuỗi trực tiếp |
| 2026-08-13 | Xoá nhân viên là **xoá mềm** (`is_active = 0`), không `DELETE` | Cần giữ lịch sử nhân sự đã nghỉ việc | Mọi truy vấn mới phải xử lý rõ ràng điều kiện `is_active` |
| 2026-08-13 | Giữ **PHP thuần, không framework, không composer** | Chạy trực tiếp trên Laragon, "copy thư mục là chạy" | Không có ORM/migration tool → quy trình migration thủ công, xem [`rules/database-safety.md`](../rules/database-safety.md) |

## 5. Ghi chú cho phiên sau

- Chưa có test tự động → sau mỗi thay đổi ở trang danh sách, chạy tay checklist trong
  [phase1-core-features.md](phase1-core-features.md) mục "Kiểm thử tay".
- `config.local.php` **không có trong repo** (đã gitignore). Máy mới cần tạo lại nếu muốn
  ghi đè cấu hình kết nối.
- **Trang mới cần đăng nhập** → entry point phải có `require APP_PATH . '/Services/AuthService.php';`
  rồi `$user = requireAuth();` (endpoint `*_data.php` dùng `requireAuth(true)` để trả JSON 401),
  và truyền `'user' => $user` cho `layouts/header` thì mới hiện chip người dùng + nút đăng xuất.
  Trang trả về nhiều dữ liệu nhân sự thì gọi thêm `auditRows(count($data['rows']))`.
- Tài khoản đầu tiên: `admin` / `HrmAu@2026-doi-ngay` — **phải đổi** tại `account.php`.
