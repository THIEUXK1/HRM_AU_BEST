# Kiến trúc Go — HRM_AU

> **Trạng thái: ĐANG CHUYỂN ĐỔI.** Dự án đang được viết lại từ PHP sang Go. Hai bản chạy song song:
> bản PHP trên Laragon (`public/*.php`) và bản Go (`hrm_au.exe`, cổng 8080). Trang nào đã có bản Go
> thì xem mục 5 dưới đây.
>
> Khi đọc [`architecture-workflow.md`](architecture-workflow.md): các quy tắc về **phân lớp**,
> **git flow**, **quy trình mỗi thay đổi** vẫn còn hiệu lực nguyên vẹn. Riêng bảng thư mục và mẫu
> entry point PHP thì **file này thay thế** cho phần code Go.

## 1. Ánh xạ lớp PHP → Go

| Lớp | Bản PHP | Bản Go | Được phép làm | TUYỆT ĐỐI KHÔNG |
|---|---|---|---|---|
| Khởi tạo | `bootstrap.php` | `main.go` | Nạp config, mở DB, dựng router | Logic nghiệp vụ · in HTML |
| Entry / Controller | `public/*.php` | `internal/handler/` | Đọc query/form, gọi service, gọi view | Viết SQL · in HTML trực tiếp |
| Service | `app/Services/` | `internal/service/` | Chuẩn hoá tham số, điều phối repository, trả struct state | In HTML |
| Repository | `app/Repositories/` | `internal/repository/` | **Toàn bộ SQL** | In HTML · đọc `*http.Request` |
| View | `app/Views/` | `templates/**.gohtml` | In HTML từ dữ liệu có sẵn | Gọi DB · sửa state |
| Helper view | `app/Helpers/functions.php` | `internal/view/view.go` | Hàm template dùng chung | Logic nghiệp vụ · SQL |
| Hạ tầng | `app/Support/Database.php` | `internal/database/` | Kết nối SQL Server | Truy vấn nghiệp vụ |
| Phiên đăng nhập | `session_*()` của PHP | `internal/session/` | Giữ phiên, CSRF | Truy vấn nghiệp vụ |
| Cấu hình | `config/config.php` | `internal/config/` | Hằng số cấu hình | Bất kỳ logic nào |
| Asset | `public/assets/` | `public/assets/` (dùng chung, nhúng vào binary) | CSS, JS, ảnh | Nhúng biến từ server |

**Luồng phụ thuộc một chiều giữ nguyên:** `main` → `handler` → `service` → `repository` → `database`.
`view` không import ngược lên `repository` (vì vậy `view.Layout.User` khai kiểu `any`).

## 2. Cây thư mục

```
main.go                     nạp config + DB + router; nhúng templates/ và public/assets/ vào binary
go.mod / go.sum             hai phụ thuộc duy nhất: go-mssqldb và x/crypto
config/config.local.json    credential thật — ĐÃ GITIGNORE (bản PHP dùng config.local.php)
internal/
 ├─ config/config.go        giá trị mặc định + ghi đè từ config.local.json
 ├─ database/database.go    hai pool: HRM_AU2 và HRMS (khác collation nên phải tách kết nối)
 ├─ repository/             employee.go · auth.go · accesslog.go — mọi SQL
 ├─ service/                employees.go · auth.go — gom state, không in HTML
 ├─ session/session.go      phiên trong bộ nhớ tiến trình + CSRF
 ├─ view/view.go            renderer + hàm template (d, dt, dash, num, sortLink, seq, dict…)
 └─ handler/                handler.go · middleware.go · routes.go · auth.go · employees.go
templates/
 ├─ layouts/                header.gohtml · footer.gohtml · partials.gohtml
 ├─ employees/              index.gohtml · panel.gohtml · show.gohtml
 ├─ auth/                   login.gohtml · account.gohtml
 └─ errors/                 message.gohtml
public/assets/              CSS/JS dùng chung với bản PHP cho tới khi PHP bị gỡ hết
```

## 3. Quy ước bắt buộc

| # | Quy tắc |
|---|---|
| 1 | **Không thêm phụ thuộc mới.** Hiện chỉ có `go-mssqldb` (driver, không có sẵn trong stdlib) và `x/crypto/bcrypt` (đọc hash do PHP sinh). Thêm gì khác phải hỏi `system-architect` |
| 2 | **Mọi** giá trị vào SQL đi qua `sql.Named`. Nội suy chỉ cho tên cột lấy từ whitelist (`SortableEmployee`) và số đã ép `int` |
| 3 | Cột sắp xếp mới → **phải** thêm vào map `Sortable*` tương ứng trong `internal/repository/` |
| 4 | Truy vấn mới phải **nêu rõ điều kiện `is_active`** — bỏ sót sẽ lẫn nhân viên đã nghỉ vào số liệu |
| 5 | Không hardcode danh sách pháp nhân VN — luôn nhận qua `cfg.VNLtdIDs` truyền xuống repository |
| 6 | Tên template = đường dẫn file (`employees/panel`), khai bằng `{{define "employees/panel"}}` |
| 7 | `html/template` tự escape — **không** tự gọi hàm escape, và chỉ dùng `template.HTML` cho HTML do chính code sinh ra (xem `sortLink`) |
| 8 | Fragment AJAX render qua `RenderToString`, đúng template mà trang chính nhúng — không viết lặp HTML |
| 9 | Handler trả `(rowCount *int, targetCode string)` để middleware ghi nhật ký. Trang không đọc dữ liệu nhân sự thì trả `nil, ""` |
| 10 | Chạy `gofmt -w .` và `go vet ./...` trước khi commit |

## 4. Khác biệt kỹ thuật so với bản PHP — đừng chép nhầm

| Điểm | PHP | Go |
|---|---|---|
| Placeholder lặp lại | `pdo_sqlsrv` **cấm** tái dùng → phải tách `:q1/:q2/:q3` | `go-mssqldb` cho phép → dùng một `@q` cho cả 3 vế `LIKE` |
| Phiên đăng nhập | file session của PHP, sống qua restart | map trong bộ nhớ tiến trình → **restart là mất phiên**, phải đăng nhập lại |
| Hash mật khẩu | `password_hash()` sinh nhãn `$2y$` | `x/crypto/bcrypt` sinh `$2a$`; `comparePassword()` đổi nhãn trước khi so — cùng thuật toán |
| Ghi nhật ký | `register_shutdown_function` + biến toàn cục | middleware ghi từ giá trị handler trả về |
| URL | `employees.php`, `employees_data.php` | `/employees`, `/employees/data` — JS không phải sửa vì đọc từ `data-endpoint` / `data-page` |
| Asset & template | file trên đĩa | nhúng vào binary; đặt `HRM_DEV=1` để đọc từ đĩa khi sửa giao diện |

## 5. Trạng thái chuyển đổi

| Trang | Route Go | Trạng thái |
|---|---|---|
| Đăng nhập / đăng xuất | `/login`, `/logout` | ✅ đã chuyển |
| Tài khoản cá nhân | `/account` | ✅ đã chuyển |
| Danh sách nhân viên | `/employees`, `/employees/data` | ✅ đã chuyển (trang mẫu) |
| Chi tiết nhân viên | `/employee?code=` | ✅ đã chuyển |
| Tổng quan | `/` | ⬜ còn PHP |
| Chấm công | `/attendance` | ⬜ còn PHP |
| Bảng công tháng | `/timesheet` | ⬜ còn PHP |
| Bảng công theo ngày | `/daily-grid` | ⬜ còn PHP |
| Log đồng bộ | `/sync-logs` | ⬜ còn PHP |
| Nhật ký truy cập | `/access-logs` | ⬜ còn PHP |

Các route chưa chuyển hiện trả trang thông báo, không phải 404.

**Chưa xoá file PHP nào.** Mọi entry PHP còn lại đều `require` `AuthService.php` / `AuthRepository.php`,
và `dashboard/index.php` cùng `accesslogs/panel.php` còn link tới `employees.php` / `employee.php`.
Xoá bây giờ sẽ phá bản PHP đang phục vụ các trang chưa chuyển. Chỉ xoá khi trang cuối cùng
đã có bản Go.

## 6. Lệnh hay dùng

```bash
gofmt -w . && go vet ./...       # bắt buộc trước khi commit
go build -o hrm_au.exe .         # dựng binary
HRM_DEV=1 ./hrm_au.exe           # chạy, đọc template/asset từ đĩa (sửa giao diện khỏi build lại)
./hrm_au.exe                     # chạy bản đóng gói, mở http://localhost:8080
```

Go nằm ở `C:\Program Files\Go\bin` — thêm vào `PATH` trước khi chạy nếu shell chưa thấy `go`.
