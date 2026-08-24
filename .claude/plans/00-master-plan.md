# HRM_AU — Kế hoạch tổng thể

> Nguồn sự thật về **quy tắc** nằm ở [`.claude/rules/`](../rules/). File này chỉ nói về **lộ trình**.

## 1. Bối cảnh

HRM_AU là **cổng tra cứu nhân sự nội bộ** cho dữ liệu được đồng bộ từ hệ thống HRMS
sang CSDL `HRM_AU2` (SQL Server tại `10.0.60.33`).

Điểm cốt lõi định hình toàn bộ kiến trúc:

- **Ứng dụng là bên ĐỌC (read-only consumer).** Dữ liệu nhân sự do job SQL Agent
  `Sync_Employees_HRMS_to_HRM_AU2` ghi vào lúc **06:00 hằng ngày**. Ứng dụng web
  **không sở hữu** và **không ghi** vào dữ liệu nhân sự.
- Phạm vi mặc định là **pháp nhân Việt Nam** (`LTD_ID` ∈ `30`, `32`, `64` — khai báo tại
  `config/config.php` → `vn_ltd_ids`). Vẫn xem được toàn tập đoàn (TQ, HK, Sri Lanka) khi chuyển phạm vi.

## 2. Stack thực tế

| Lớp | Công nghệ | Ghi chú |
|---|---|---|
| Ngôn ngữ | PHP 8.1+ (`declare(strict_types=1)` mọi file) | Bản duy nhất từ 2026-08-23 |
| Máy chủ web | Laragon (Apache) hoặc `php -S`, web root `public/` | Không có Docker/CI |
| Template | PHP thuần (`app/Views/**/*.php`) | Escape thủ công bằng `e()` |
| CSDL | Microsoft SQL Server, DB `HRM_AU2` + `HRMS` | Driver `pdo_sqlsrv` |
| Quản lý gói | **Không có** — không composer, không npm | Xem [`rules/php-architecture.md`](../rules/php-architecture.md) |
| Frontend | HTML + CSS thuần (`public/assets/style.css`) + JS thuần, **không build step** | Không framework JS |
| Kiểm thử | **Chưa có test tự động** | Checklist tay ở [phase1-core-features.md](phase1-core-features.md) mục 5 |

> **Lịch sử:** dự án khởi đầu bằng PHP thuần (Laragon), viết lại sang Go (2026-08-17), rồi sang
> Node.js (2026-08-18), rồi **quay về PHP** (khôi phục 2026-08-20, chốt là bản duy nhất 2026-08-23).
> Commit `6ac59a4` là commit cuối còn đủ cả ba bản; `765ebeb` là commit cuối còn bản Node.

## 3. Cấu trúc mã nguồn hiện tại

Phân lớp theo thư mục (chi tiết & quy tắc: [`rules/php-architecture.md`](../rules/php-architecture.md)):

```
bootstrap.php                khởi động: config → helper → session → kết nối DB (lười)
config/config.php            giá trị mặc định + ghi đè từ config.local.json
config/config.local.json     credential thật — ĐÃ GITIGNORE
database/                    script SQL thay đổi schema
storage/                     session PHP đang mở — ĐÃ GITIGNORE

app/Support/Database.php     kết nối PDO tới HRM_AU2 và HRMS
app/Helpers/functions.php    view() · renderToString() · e() · qs() · sortLink() · monthStepper()
app/Repositories/            Employee · Attendance · Shift · Auth · AccessLog — mọi SQL
app/Services/                Employees · Attendance · ShiftTimesheet · PunchDetail ·
                             AccessLog · Auth — gom state, không in HTML
app/Views/                   layouts (header, footer) + thư mục theo domain
public/*.php                 entry point từng trang + endpoint `*_data.php` trả JSON
public/assets/               style.css · list-view.js · daily-grid.js · punch-modal.js ·
                             layout.js · select-search.js
```

**Bảng dữ liệu:** `dbo.hrms_employees`, `dbo.hrms_employee_sync_logs`, `dbo.zk_checkinout`,
`dbo.zk_attendance_daily`, `dbo.app_users`, `dbo.app_access_logs`; phân ca đọc từ CSDL `HRMS`.

## 4. Lộ trình

| Phase | Nội dung | Trạng thái |
|---|---|---|
| **Phase 0** — Khung dự án & DB | Kết nối SQL Server, layout, job đồng bộ, bảng log | ✅ Xong — [phase0-setup.md](phase0-setup.md) *(mô tả bản PHP, giữ làm sử liệu)* |
| **Phase 1** — Tính năng cốt lõi | Dashboard, danh sách nhân viên (AJAX), chi tiết, log sync | ✅ Xong — [phase1-core-features.md](phase1-core-features.md) |
| **Phase 1b** — Chấm công & bảng công | Chấm công, bảng công tháng, bảng công theo ngày, trần giờ tuần | ✅ Xong |
| **Phase 2** — Xác thực & phân quyền | ✅ Xong 2026-08-14: bảng `app_users`, đăng nhập, vai trò admin, nhật ký truy cập |
| **Phase 3** — Xuất dữ liệu & báo cáo | **Chưa bắt đầu.** Xuất Excel/CSV danh sách theo bộ lọc; báo cáo biến động nhân sự theo tháng. |
| **Phase 4** — Vận hành | **Chưa bắt đầu.** Cảnh báo khi job sync FAILED hoặc quá hạn không chạy; trang health-check. |

## 5. Ràng buộc đã chốt (không đổi nếu chưa bàn lại)

1. **Không thêm composer package, không thêm build step.** Giữ được "copy thư mục là chạy".
2. **Ứng dụng không ghi vào bảng dữ liệu nhân sự.** Mọi thay đổi dữ liệu là việc của job đồng bộ.
3. **Tầng view chạy 100% JS qua AJAX** — không full page reload. Xem
   [`rules/architecture-workflow.md`](../rules/architecture-workflow.md).

## 6. Rủi ro đang mở

| Rủi ro | Mức | Ghi chú |
|---|---|---|
| Mật khẩu `sa` cũ vẫn nằm trong lịch sử git | **Cao** | Blocker B1 — xem [00-context-memory.md](00-context-memory.md). Ứng dụng đã thôi dùng `sa`, nhưng mật khẩu cần được đổi |
| Không còn bản thứ hai để đối chiếu chéo | Trung bình | Trước đây sai số nghiệp vụ được phát hiện bằng cách so PHP ↔ Go ↔ Node. Nay chỉ còn kiểm thử tay |
| Không có test tự động | Trung bình | Mọi thay đổi phải test tay theo checklist trong `phase1` |
| Phiên đăng nhập là session PHP trên đĩa (`/storage/`) | Thấp | Xoá thư mục là mọi người phải đăng nhập lại |
| Không có môi trường staging | Trung bình | Dev trỏ thẳng vào DB thật |
