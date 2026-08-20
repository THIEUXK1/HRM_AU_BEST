# Kiến trúc PHP — HRM_AU

> Bản PHP được khôi phục ngày **2026-08-20** từ commit `6ac59a4` (bản cuối trước khi bị gỡ),
> rồi port toàn bộ phần bản Node đã đi thêm trong hai ngày 18–20/08.
>
> Các quy tắc **phân lớp**, **git flow**, **quy trình mỗi thay đổi** ở
> [`architecture-workflow.md`](architecture-workflow.md) áp dụng nguyên vẹn.

## 1. Phân lớp

| Lớp | Vị trí | Tương ứng bên bản Node |
|---|---|---|
| Khởi tạo | `bootstrap.php` | `server.js` |
| Entry / Controller | `public/*.php` | `src/routes/` |
| Service | `app/Services/` | `src/services/` |
| Repository | `app/Repositories/` | `src/repositories/` |
| View | `app/Views/**/*.php` | `src/templates/**.njk` |
| Helper view | `app/Helpers/functions.php` | `src/viewHelpers.js` |
| Hạ tầng DB | `app/Support/Database.php` | `src/db.js` |
| Cấu hình | `config/config.php` | `src/config.js` |
| Asset | `public/assets/` | **dùng chung** với bản Node |

**Luồng phụ thuộc một chiều:** `entry` → `services` → `repositories` → `Database`.

## 2. Chạy

Web root là `public/`. Laragon trỏ vhost vào đó, hoặc chạy nhanh bằng server có sẵn của PHP:

```bash
php -S 127.0.0.1:8081 -t public     # cổng khác 8080 để chạy song song bản Node
php -l <file>                       # lint cú pháp một file
```

Yêu cầu: PHP 8.1+ với **`sqlsrv`** hoặc **`pdo_sqlsrv`** (máy dev đang dùng PHP 8.3.30, có cả hai).
Không dùng composer — **không có phụ thuộc ngoài nào**, đúng tinh thần "tải về là chạy".

## 3. Cấu hình dùng chung

`config/config.php` chứa **giá trị mặc định**, rồi ghi đè bằng `config/config.local.json` —
**chính là file mà bản Node đang dùng**. Một nguồn credential duy nhất cho cả hai bản, khỏi phải
sửa hai chỗ mỗi lần đổi mật khẩu. Khoá `app.port` và `auth.secret_key` là của riêng bản Node, bản
PHP bỏ qua chứ không báo lỗi "khoá lạ".

## 4. Quy ước bắt buộc

Giống hệt bản Node (xem [`js-architecture.md`](js-architecture.md) mục 4), riêng phần PHP:

| # | Quy tắc |
|---|---|
| 1 | Mọi giá trị vào SQL đi qua placeholder `:tên`. Nội suy chỉ cho tên bảng/cột lấy từ whitelist và số đã ép `(int)` |
| 2 | **pdo_sqlsrv không cho tái dùng placeholder** — mỗi mã một tên riêng (`:c0`, `:c1`, …), xem `listShiftAssignments()` |
| 3 | Tối đa **2000 mã** mỗi câu có `IN (...)`: SQL Server chỉ nhận 2100 tham số |
| 4 | View KHÔNG tự escape thủ công ngoài `e()`; hàm nào sinh HTML thì trả chuỗi HTML và được gọi qua `<?= ?>` (xem `monthStepper`, `sortLink`) |
| 5 | Trang danh sách: entry point chỉ in **vỏ panel rỗng**, dữ liệu do `*_data.php` trả JSON — chỉ một đường sinh HTML |
| 6 | `setcookie()` phải chạy **trước** mọi output, nên service đọc/ghi cookie trước khi view in |

## 5. Cạm bẫy kỹ thuật

| Điểm | Nội dung |
|---|---|
| **Cộng trừ tháng** | Luôn cộng trên **ngày 1** của kỳ: `strtotime('31-01 +1 month')` ra 03/03, nhảy cóc mất một kỳ. Xem `addMonthsToPeriod()`, `shiftMonthsBetween()` |
| Nguồn phân ca theo KỲ | `shiftCalendarSource()` chọn bảng theo từng kỳ `YYYY-MM`, không theo năm — 2025 có nửa năm dùng bảng theo năm, nửa còn lại phải rơi xuống `KQ_CALENDAR_Backup` (`SHIFT_CALENDAR_UNTRUSTED`) |
| Nhãn hash bcrypt | Hash trong DB là `$2y$` — `password_verify()` của PHP đọc thẳng, không phải đổi nhãn như bên `bcryptjs` |
| Phiên đăng nhập | Cookie hạn `auth.remember_days`, **gia hạn lại mỗi request** trong `currentUser()`. `auth.idle_minutes = 0` = không tự đăng xuất |
| Công tắc chuẩn hoá | Đọc từ cookie `norm` trong `isNormalized()` — lựa chọn của cả hệ thống, không của riêng trang. Tắt thì phép cắt vẫn được tính (trên bản sao) để trang "Giờ bị cắt" còn số liệu |
| Sàn kỳ `period_min` | Chặn ở service, **không chỉ** đặt `min=` trên ô chọn tháng — `min` chỉ là gợi ý của trình duyệt |

## 6. Kết quả đối chiếu với bản Node (2026-08-20)

Chạy trực tiếp service của cả hai bản trên **cùng dữ liệu thật**, in cùng cấu trúc JSON rồi so
từng byte — gồm giờ công, tăng ca, đi trễ, vắng, tuần vượt, tuần chưa xử lý được, giờ bị cắt,
số ngày nghỉ bù, và **chi tiết từng ngày bị cắt bao nhiêu phút**:

| Kỳ / trang / công tắc | Kết quả |
|---|---|
| 2026-07 tr.1 (bật & tắt chuẩn hoá) | khớp 100% |
| 2026-08 tr.2 · 2026-02 tr.3 · 2026-01 tr.5 (tắt) | khớp 100% |
| 2025-08 tr.2 · 2025-11 tr.4 · 2025-06 tr.1 | khớp 100% |

Chương trình đối chiếu nằm ở thư mục scratchpad của phiên làm việc, không commit vào repo.

## 7. Route

| Trang | Bản PHP | Bản Node |
|---|---|---|
| Đăng nhập / đăng xuất | `login.php`, `logout.php` | `/login`, `/logout` |
| Tài khoản cá nhân | `account.php` | `/account` |
| Tổng quan | `index.php` | `/` |
| Danh sách nhân viên | `employees.php`, `employees_data.php` | `/employees`, `/employees/data` |
| Chi tiết nhân viên | `employee.php?code=` | `/employee?code=` |
| Chấm công | `attendance.php`, `attendance_data.php` | `/attendance`, `/attendance/data` |
| Bảng công tháng | `timesheet.php`, `timesheet_data.php` | `/timesheet`, `/timesheet/data` |
| Bảng công theo ngày | `daily-grid.php`, `daily-grid_data.php` | `/daily-grid`, `/daily-grid/data` |
| Giờ bị cắt | `cut-hours.php`, `cut-hours_data.php` | `/cut-hours`, `/cut-hours/data` |
| Log đồng bộ | `sync-logs.php` | `/sync-logs` |
| Nhật ký truy cập (chỉ admin) | `access-logs.php`, `access-logs_data.php` | `/access-logs`, `/access-logs/data` |

## 8. Asset dùng chung — điểm phải giữ tương thích

`public/assets/` phục vụ **cả hai bản**. Mọi thay đổi ở đó phải chạy được ở cả hai:

- Đường dẫn khác nhau giữa hai bản thì **đọc từ `data-*`**, đừng hardcode. Ví dụ đang có:
  `data-login-url` (`/login` bên Node, `login.php` bên PHP) — mặc định khi vắng là đường của bản Node.
- `data-endpoint` / `data-page` do template mỗi bản tự khai báo nên không cần xử lý gì thêm.
- Payload JSON của endpoint `*_data.php` phải giữ đúng các khoá `html`, `total`, `page`, `pages`,
  `perPage`, `showAll`, `isManual` — `list-view.js` đọc thẳng các khoá này.
- `dev-reload.js` chỉ dùng cho `node --watch` của bản Node; bản PHP không nạp (mỗi request đã nạp lại code).
