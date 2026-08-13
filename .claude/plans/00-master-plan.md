# HRM_AU — Kế hoạch tổng thể

> Nguồn sự thật về **quy tắc** nằm ở [`.claude/rules/`](../rules/). File này chỉ nói về **lộ trình**.
> Dự án hiện **chưa có** `CLAUDE.md`, `docs/`, ADR hay roadmap nào khác — đây là tài liệu kế hoạch đầu tiên.

## 1. Bối cảnh

HRM_AU là **cổng tra cứu nhân sự nội bộ** cho dữ liệu được đồng bộ từ hệ thống HRMS
sang CSDL `HRM_AU2` (SQL Server tại `10.0.60.33`).

Điểm cốt lõi định hình toàn bộ kiến trúc:

- **Ứng dụng là bên ĐỌC (read-only consumer).** Dữ liệu nhân sự do job SQL Agent
  `Sync_Employees_HRMS_to_HRM_AU2` ghi vào lúc **06:00 hằng ngày**. Ứng dụng web
  **không sở hữu** và **không ghi** vào dữ liệu nhân sự.
- Phạm vi mặc định là **pháp nhân Việt Nam** (`LTD_ID` ∈ `30`, `32`, `64` — khai báo tại
  `config.php` → `vn_ltd_ids`). Vẫn xem được toàn tập đoàn (TQ, HK, Sri Lanka) khi chuyển phạm vi.

## 2. Stack thực tế

| Lớp | Công nghệ | Ghi chú |
|---|---|---|
| Ngôn ngữ | PHP 8 (`declare(strict_types=1)` mọi file) | Không framework |
| Quản lý gói | **Không có** — không `composer.json`, không `package.json` | Zero dependency, cố ý |
| CSDL | Microsoft SQL Server, DB `HRM_AU2` | Truy cập qua PDO driver `sqlsrv` |
| Máy chủ web | Laragon (Windows) | Không có Docker/CI |
| Frontend | HTML + CSS thuần (`public/assets/style.css`) + JS thuần, **không build step** | Không framework JS |
| Kiểm thử | **Chưa có** | Xem mục 4 |

## 3. Cấu trúc mã nguồn hiện tại

Phân lớp theo thư mục (chi tiết & quy tắc: [`rules/architecture-workflow.md`](../rules/architecture-workflow.md) mục 1):

**Chỉ `public/` nằm trong document root.** Code, cấu hình, migration đều ở ngoài.

```
public/                                DOCUMENT ROOT — Laragon tự trỏ vào đây
 ├─ index.php                          Entry: dashboard
 ├─ employees.php / employees_data.php Entry: danh sách nhân viên + API JSON
 ├─ employee.php                       Entry: chi tiết 1 nhân viên
 ├─ attendance.php / attendance_data.php   Entry: chấm công + API JSON
 ├─ timesheet.php / timesheet_data.php     Entry: bảng công tháng + API JSON
 ├─ sync-logs.php                      Entry: 50 lần chạy job gần nhất
 └─ assets/                            style.css · list-view.js · employees.js

bootstrap.php                          nạp config + Support + Helpers, định nghĩa hằng đường dẫn
config/config.php                      DB, app, vn_ltd_ids; credential thật ở config/config.local.php
database/                              script SQL thay đổi schema

app/Repositories/                      EmployeeRepository · AttendanceRepository — mọi SQL
app/Services/                          EmployeesQueryService · AttendanceQueryService
app/Views/layouts/                     header.php · footer.php — khung + sidebar
app/Views/dashboard/                   4 thẻ số liệu + bảng pháp nhân VN + lần sync gần nhất
app/Views/employees/                   index.php (vỏ + data-*) · panel.php (fragment) · show.php
app/Views/attendance/ · timesheet/     index.php · panel.php
app/Views/sync/                        bảng log đồng bộ
app/Helpers/functions.php              view() renderToString() e() qs() d() detailRow() sortLink()
app/Support/Database.php               db() — PDO singleton
```

**Bảng dữ liệu:** `dbo.hrms_employees`, `dbo.hrms_employee_sync_logs`.

## 4. Lộ trình

| Phase | Nội dung | Trạng thái |
|---|---|---|
| **Phase 0** — Khung dự án & DB | Kết nối SQL Server, layout, job đồng bộ, bảng log | ✅ Xong — chi tiết: [phase0-setup.md](phase0-setup.md) |
| **Phase 1** — Tính năng cốt lõi | Dashboard, danh sách nhân viên (AJAX), chi tiết, log sync | ✅ Xong phần chính — chi tiết: [phase1-core-features.md](phase1-core-features.md) |
| **Phase 2** — Xác thực & phân quyền | **Chưa bắt đầu.** Hiện ứng dụng **không có đăng nhập**: ai vào được URL là xem được toàn bộ dữ liệu nhân sự. Đây là khoảng trống lớn nhất. |
| **Phase 3** — Xuất dữ liệu & báo cáo | **Chưa bắt đầu.** Xuất Excel/CSV danh sách theo bộ lọc; báo cáo biến động nhân sự theo tháng. |
| **Phase 4** — Vận hành | **Chưa bắt đầu.** Cảnh báo khi job sync FAILED hoặc quá hạn không chạy; trang health-check. |

Thứ tự ưu tiên đề xuất: **Phase 2 trước Phase 3** — dữ liệu nhân sự là dữ liệu cá nhân,
việc mở rộng tính năng xuất file khi chưa có xác thực sẽ làm rủi ro lộ dữ liệu tăng thêm.

## 5. Ràng buộc đã chốt (không đổi nếu chưa bàn lại)

1. **Không thêm framework, không thêm dependency, không thêm build step.** Dự án chạy trực tiếp
   trên Laragon; giữ được "copy thư mục là chạy".
2. **Ứng dụng không ghi vào bảng dữ liệu nhân sự.** Mọi thay đổi dữ liệu là việc của job đồng bộ.
3. **Tầng view chạy 100% JS qua AJAX** — không full page reload. Xem
   [`rules/architecture-workflow.md`](../rules/architecture-workflow.md).

## 6. Rủi ro đang mở

| Rủi ro | Mức | Ghi chú |
|---|---|---|
| Không có xác thực | **Cao** | Toàn bộ dữ liệu nhân sự truy cập tự do trong mạng nội bộ |
| Credential DB (tài khoản `sa`) nằm trong `config.php` **đã commit vào git** | **Cao** | Xem [`rules/database-safety.md`](../rules/database-safety.md) mục "Credential" |
| Không có test tự động | Trung bình | Mọi thay đổi phải test tay theo checklist trong `phase1` |
| Không có môi trường staging | Trung bình | Dev trỏ thẳng vào DB thật |
