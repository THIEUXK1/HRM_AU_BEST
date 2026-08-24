# Phạm vi dự án — HRM_AU

## 1. Định nghĩa một câu

> HRM_AU là **cổng tra cứu nhân sự nội bộ, chỉ đọc**, hiển thị dữ liệu được job SQL Agent
> đồng bộ hằng ngày từ HRMS sang CSDL `HRM_AU2`.

Nói cách khác: **đây là bên đọc, không phải hệ thống HRM.** Mọi việc tạo/sửa/xoá nhân sự
diễn ra ở HRMS. Nhầm lẫn điểm này là nguồn gốc của hầu hết các đề xuất sai phạm vi.

## 2. Trong phạm vi (IN SCOPE)

| Nhóm | Cụ thể | Trạng thái |
|---|---|---|
| Tra cứu | Danh sách nhân viên có lọc / tìm / sắp xếp / phân trang | ✅ |
| Tra cứu | Trang chi tiết một nhân viên | ✅ |
| Tổng quan | Dashboard số liệu theo pháp nhân, phòng ban, trạng thái | ✅ |
| Vận hành | Xem log các lần chạy job đồng bộ | ✅ |
| Phạm vi dữ liệu | Mặc định pháp nhân Việt Nam (`30`, `32`, `64`); chuyển được sang toàn tập đoàn | ✅ |
| Bảo mật | Xác thực & phân quyền người dùng | ⬜ Phase 2 |
| Xuất dữ liệu | Xuất Excel/CSV theo bộ lọc đang xem | ⬜ Phase 3 |
| Báo cáo | Biến động nhân sự theo tháng (vào/ra) | ⬜ Phase 3 |
| Vận hành | Cảnh báo khi job sync FAILED hoặc quá hạn không chạy | ⬜ Phase 4 |

## 3. Ngoài phạm vi (OUT OF SCOPE)

Những thứ dưới đây **không thuộc dự án này**. Nếu được yêu cầu, hãy nêu rõ điều đó trước khi làm.

| Hạng mục | Vì sao ngoài phạm vi |
|---|---|
| Tạo / sửa / xoá hồ sơ nhân viên | HRMS sở hữu dữ liệu. Ghi ở đây sẽ bị lần sync 06:00 hôm sau ghi đè |
| Chấm công, tính lương, nghỉ phép, KPI, tuyển dụng | Là nghiệp vụ của HRMS hoặc hệ thống khác |
| Sửa logic job `Sync_Employees_HRMS_to_HRM_AU2` | Job nằm trên SQL Server, mã nguồn không thuộc repo này |
| App di động, API công khai cho bên thứ ba | Chưa có nhu cầu; sẽ mở ra bề mặt bảo mật lớn khi chưa có xác thực |
| Đa ngôn ngữ giao diện | Giao diện tiếng Việt. Dữ liệu **đã có sẵn** cột `*_en` — đó là dữ liệu, không phải i18n |

## 4. Do's — Nên làm

- ✅ **Đọc `.claude/plans/00-context-memory.md` trước** khi bắt đầu phiên làm việc.
- ✅ Giữ ứng dụng ở trạng thái **chỉ đọc** với dữ liệu nhân sự.
- ✅ Tái dùng hàm sẵn có: `buildWhere()`, `orderBy()`, `namedIn()`, `sortLink()`, các filter `d`/`dash`/`num`
  — trước khi viết mới, kiểm tra `app/Helpers/functions.php` và `app/Repositories/*Repository.php`.
- ✅ Trang danh sách mới → tách theo mẫu `employees`: service / views(index+panel) / `*_data.php` / `public/assets/*.js`.
- ✅ Mọi tương tác view chạy qua AJAX, không full page reload.
- ✅ Escape mọi giá trị in ra HTML bằng `e()`; chỉ hàm tự sinh HTML mới trả chuỗi thô.
- ✅ Bọc truy vấn trong `try/catch`, hiện thông báo lỗi tử tế.
- ✅ Comment bằng tiếng Việt, giải thích **tại sao**.
- ✅ Chạy checklist kiểm thử tay trước khi commit.
- ✅ Cập nhật Decision Log khi có quyết định mới.

## 5. Don'ts — Không làm

- ❌ **Không** thêm composer package, thư viện JS hay build step. Giữ "tải về là chạy".
- ❌ **Không** viết `INSERT`/`UPDATE`/`DELETE` vào bảng `hrms_*`.
- ❌ **Không** chạy DDL/DML khi chưa được xác nhận tường minh — xem [`database-safety.md`](database-safety.md).
- ❌ **Không** nối chuỗi giá trị người dùng vào câu SQL.
- ❌ **Không** in thẳng giá trị từ DB hay `$_GET` ra HTML mà bỏ qua `e()`.
- ❌ **Không** dùng `location.reload()` hay form GET submit thường ở trang danh sách.
- ❌ **Không** trộn UI và business logic trong cùng một file — SQL ở `app/Repositories/`,
  state ở `app/Services/`, HTML ở `app/Views/`, tiện ích view ở `app/Helpers/functions.php`.
- ❌ **Không** nhúng biến server vào JavaScript — truyền qua `data-*`, JS đọc bằng `dataset`.
- ❌ **Không** tạo file tự do ngoài cấu trúc chuẩn. Tra bảng "Tạo file mới ở đâu" ở
  [`architecture-workflow.md`](architecture-workflow.md) mục 1b.2; không khớp ô nào thì hỏi trước.
- ❌ **Không** thêm cột sắp xếp mà quên khai báo vào hằng `SORTABLE`.
- ❌ **Không** commit credential, `config/config.local.json`, `/storage/`, hay file `*.log`.
- ❌ **Không** hardcode danh sách pháp nhân VN trong code — luôn đọc từ `$cfg['vn_ltd_ids']`.
- ❌ **Không** để bảng cuộn ngang hay pager rơi khỏi khung nhìn.
- ❌ **Không** đổ nguyên output lệnh terminal dài — xem [`coding-standards.md`](coding-standards.md) mục 8.

## 6. Vùng xám — phải hỏi trước

Những việc này **có thể** đúng phạm vi nhưng đổi ranh giới kiến trúc. Hỏi `system-architect`
và người dùng trước, đừng tự quyết:

| Tình huống | Vì sao cần hỏi |
|---|---|
| Ứng dụng cần **ghi** dữ liệu (ghi chú, đánh dấu, cấu hình) | Cần bảng riêng tiền tố `app_`, đổi ứng dụng từ read-only sang read-write |
| Thêm bảng mới hoặc index vào `HRM_AU2` | Chạm CSDL production, không có staging |
| Thêm cache / hàng đợi / dịch vụ nền | Phá vỡ ràng buộc "không thêm phụ thuộc" |
| Tách file `app/Repositories/EmployeeRepository.php` khi nó phình to | Đổi ranh giới lớp; cần thống nhất quy ước trước |
| Chuyển trang chi tiết sang modal AJAX | Đổi mô hình điều hướng, ảnh hưởng URL chia sẻ được |

## 7. Người dùng & môi trường

| | |
|---|---|
| Người dùng | Nhân sự nội bộ trong mạng công ty. Không truy cập từ Internet |
| Trình duyệt | Desktop hiện đại. Không cam kết hỗ trợ IE hay tối ưu mobile |
| Ngôn ngữ giao diện | **Tiếng Việt** — mọi nhãn, thông báo lỗi, comment code |
| Quy mô dữ liệu | Cỡ vài nghìn tới vài chục nghìn nhân viên; phân trang là bắt buộc |
| Môi trường | Máy dev trỏ thẳng vào SQL Server production. Chạy bằng Laragon (web root `public/`) hoặc `php -S 127.0.0.1:8081 -t public` |
| Ngôn ngữ | **PHP 8.1+ với `pdo_sqlsrv`, không phụ thuộc ngoài** — xem [`php-architecture.md`](php-architecture.md). Bản Go gỡ 2026-08-18, bản Node.js gỡ 2026-08-23 |
