# Bộ nhớ bối cảnh — HRM_AU

> **Cách dùng:** cập nhật file này ở **cuối mỗi phiên làm việc**. Đây là nơi đọc đầu tiên khi
> bắt đầu phiên mới để biết đang dở việc gì. Giữ ngắn — việc đã xong lâu thì gộp thành 1 dòng.

**Cập nhật lần cuối:** 2026-08-18

---

## 1. Đang làm gì

| Mục | Nội dung |
|---|---|
| **Phase hiện tại** | **Đã chốt Node.js là bản duy nhất** — xem [`rules/js-architecture.md`](../rules/js-architecture.md) |
| **Task đang mở** | Không có. Bản PHP và Go đã gỡ khỏi repo ngày 2026-08-18; tài liệu `.claude/rules/` đã viết lại theo Node |
| **Việc tiếp theo đề xuất** | Dùng bản Node vài ngày để bắt lỗi vận hành. Sau đó quay lại các blocker còn mở (B1 đổi mật khẩu `sa`, B5 UI quản trị tài khoản, B8 thiếu định nghĩa 6 mã ca) |
| **Lưu ý khi sửa bảng công** | Ba chỗ dễ hỏng nhất khi đụng vào: `calendarSource()` (đếm dòng, có nguồn dự phòng), `normalizeDaytype()` (2025 ghi `V1`, 2026 ghi `1`), và mốc chặn `punchDateRange()` |

## 1b. Chỉ còn một bản

Trước 2026-08-18 repo có ba bản song song (PHP / Go / Node). Nay chỉ còn **Node.js** —
`npm start`, cổng 8080. Bản PHP và Go đã bị gỡ; tra lại code cũ thì xem lịch sử git,
commit `6ac59a4` là commit cuối còn đủ cả ba.

Thư mục `public/assets/` **giữ nguyên vị trí** (bản Go từng định chuyển sang `web/static/` vì
nó nhúng asset vào binary; Node phục vụ thẳng qua `express.static` nên không cần chuyển).

## 2. Trạng thái repo

- Nhánh: `feat/chuyen-sang-js` — **chưa merge vào `main`**
- Cây thư mục còn lại: `server.js`, `src/`, `public/assets/`, `config/config.local.json`, `database/`, `.claude/`
- Đã gỡ: `bootstrap.php`, `app/`, `public/*.php`, `config/config.php`, `config/config.local.php`,
  `main.go`, `go.mod`, `go.sum`, `internal/`, `templates/`, `hrm_au.exe`, `rules/go-architecture.md`
- Credential nay chỉ còn một chỗ: `config/config.local.json` (gitignore, và đã thêm vào `.claudeignore`)
- Tài khoản `thieuxk` (vai trò admin) đã tạo 2026-08-17, migration ở `database/2026-08-17_them_tai_khoan_thieuxk.sql`

## 3. Blockers

| # | Blocker | Ảnh hưởng | Cần ai quyết |
|---|---|---|---|
| B1 | Mật khẩu `sa` **vẫn nằm trong lịch sử git** (commit `a9aed19`). Ứng dụng đã thôi dùng `sa` (xem B4), nhưng mật khẩu cũ vẫn hợp lệ và vẫn nằm trong lịch sử — xoá file không xoá được lịch sử | Ai đọc được repo là có toàn quyền SQL Server | Chủ dự án — **đổi mật khẩu `sa`**. Đây là việc duy nhất còn lại của B1; kiểm job `Sync_Employees_HRMS_to_HRM_AU2` và các app khác có đang dùng `sa` không trước khi đổi |
| B2 | ~~Chưa có cơ chế xác thực người dùng~~ — **đã xong 2026-08-14**: bảng `app_users` + session PHP, mọi entry point gọi `requireAuth()` | — | Đã quyết: bảng user riêng, không AD/LDAP |
| B4 | ~~SQL login riêng~~ — **đã xong 2026-08-14**: app chạy bằng `hrm_au_app` (`sysadmin = 0`), đã kiểm chứng không ghi được vào `hrms_*`/`zk_*`, không mở được CSDL khác | — | Mật khẩu nằm ở `config/config.local.json` (đã gitignore) |
| B5 | Chỉ có 1 tài khoản `admin` với mật khẩu tạm trong migration; chưa có UI tạo tài khoản cho người khác | Chưa giao được cho nhiều người dùng | Chủ dự án — quyết cần trang quản trị tài khoản hay tạo tay bằng SQL |
| B3 | Không có DB staging | Mọi thao tác dev chạy trên `10.0.60.33/HRM_AU2` thật | Chủ dự án / IT hạ tầng |
| B6 | **Phân ca 05–12/2025 là số liệu rỗng ruột**: số ca khác nhau trong `KQ_CALENDAR_2025` tụt từ 17–20 (T1–T4) xuống **2** (T9–T12), số dòng ca đêm về **0** từ T7. *(Phần 2026 đã được giải quyết — xem Decision Log 2026-08-17.)* | Bảng công 05–12/2025 **trông như có ca nhưng số liệu sai** với người làm ca đêm/ca V — nguy hiểm hơn kỳ trống vì không có cảnh báo nào | Chủ dự án đã chốt **không sửa quá khứ**. Nếu sau này cần, phải đồng bộ lại 05–12/2025 từ nguồn thật |
| B7 | ~~Ngày lễ~~ — **đã có cho 2026**: `KQ_CALENDAR_2026` đánh dấu ngày lễ bằng `DEF_WORK_DAYTYPE = 4` (25.119 dòng), app coi là ngày nghỉ nên không đếm vắng. Riêng `DEF_KQ_HOLIDAY_SETUP` vẫn dừng ở 2025-04-07 | Còn tồn với các kỳ đọc từ `KQ_CALENDAR_Backup` (bảng đó không có cột loại ngày) | Không cần quyết thêm, trừ khi phải dùng bảng dự phòng |
| B8 | 6 mã ca trong lịch 2026 **không có trong danh mục `DEF_KQ_BAN_M`**: `8Ha`, `CTV1`, `CTX1`, `ONL`, `H2B`, `X4B` (~4,7% số dòng) | Không biết giờ vào/ra nên không tính được giờ chuẩn; ô hiện "không có trong danh mục HRMS" | Chủ dự án — bổ sung định nghĩa giờ cho 6 ca này trong HRMS |

## 4. Nhật ký quyết định (Decision Log)

Ghi theo thứ tự mới nhất trước. Mỗi dòng: **quyết định — lý do — hệ quả**.

| Ngày | Quyết định | Lý do | Hệ quả |
|---|---|---|---|
| 2026-08-18 | **Gỡ hẳn bản PHP và bản Go, giữ Node.js làm bản duy nhất** | Chủ dự án chốt đi theo JS. Giữ ba bản nghĩa là mỗi thay đổi nghiệp vụ phải làm ba lần — chi phí đó không đổi lại được gì | Repo còn `server.js` + `src/` + `public/assets/`. Đã kiểm: bản Node đủ 10 trang, mọi route trả 302 về `/login`, asset phục vụ đúng. `.claude/rules/go-architecture.md` xoá; `architecture-workflow.md` và `coding-standards.md` viết lại theo Node; `js-architecture.md` thành tài liệu kiến trúc chính. **Mất khả năng đối chiếu chéo giữa các bản** — từ nay sai số nghiệp vụ chỉ phát hiện được bằng kiểm thử tay |
| 2026-08-18 | **Port thêm bản Node.js** (Express + Nunjucks + mssql) song song bản Go | Chủ dự án yêu cầu đổi sang JS sau khi bản Go đã xong | Ba bản cùng tồn tại, Node và Go cùng cổng 8080. Phụ thuộc nhảy từ 2 gói (Go) lên **~128 gói** kể cả gián tiếp. Cần chốt giữ một bản, nếu không mỗi thay đổi nghiệp vụ phải làm ba lần |
| 2026-08-18 | Bản Node **bắt buộc** đặt `options.useUTC = false` cho driver mssql | tedious mặc định coi cột `datetime` là UTC → giờ quẹt lệch 7 tiếng so với khung ca dựng theo giờ địa phương | Quên là gần như mọi ngày thành "đi trễ", giờ công tụt gần về 0 mà bảng vẫn trông hợp lý. Lỗi này đã thực sự xảy ra và chỉ lộ ra khi đối chiếu số với bản Go |
| 2026-08-17 | **Bảng công CẮT THẬT giờ hiển thị để mỗi tuần ≤ `max_week_hours` (66h)**, không chỉ tô màu cảnh báo như trước. Thứ tự: thứ bảy trước (tăng ca rồi giờ công), sau đó tăng ca các ngày khác, cắt từ ngày muộn nhất ngược lên. **Không bao giờ cắt giờ công chuẩn T2–T6** | Yêu cầu vận hành: số hiện ra phải là số đã tuân trần | **Số trên bảng công không còn là giờ làm thực tế** — ai đối chiếu với lương phải biết điều này. Cột "Cần cắt" đổi tên thành "Đã cắt" và mang số THỰC SỰ cắt được; cột "Tuần vượt" đo TRƯỚC khi cắt nên vẫn lộ ra tuần nào bị can thiệp. Ô bị cắt sạch hiện `0` kèm chú thích, không để trống |
| 2026-08-17 | **Chỉ hiển thị kỳ từ 2026-01 trở đi** — `config app.period_min` (PHP) / `App.PeriodMin` (Go). Chặn ở service, không chỉ đặt `min=` trên ô chọn | Dữ liệu trước 2026 không đủ tin: 2017–2023 có phân ca nhưng **không có lượt quẹt nào** (`zk_attendance_daily` bắt đầu 2024-01-01); 05–12/2025 phân ca bị fill mặc định; 2024 chỉ còn **17%** số người có ca là hiện được (danh sách lấy từ ảnh chụp nhân sự hôm nay) | Áp cho cả 3 trang có ô chọn kỳ: chấm công, bảng công tháng, bảng công theo ngày. `?month=2023-05` gõ tay bị kéo lên `2026-01`. Muốn mở lại quá khứ thì đặt rỗng/`null` — nhưng phải chấp nhận các vấn đề trên |
| 2026-08-17 | **Phân ca 2026 đã có.** Nguồn: `KQ_CALENDAR_2026` (678k dòng, 2026-01-01 → 08-31, có cột loại ngày, khớp 100% danh sách app); `KQ_CALENDAR_Backup` là **nguồn dự phòng** khi bảng theo năm rỗng — chủ dự án xác nhận bảng `_Backup` là chính thức dù tên gọi vậy | Bảng theo năm hơn hẳn: có ngày lễ, đủ 23 ngày đầu tháng 1, tháng 6 không bị suy biến (`_Backup` tháng 6 chỉ còn 2 loại ca) | `shiftCalendarTable()` bị thay bằng `shiftCalendarSource()` — **phải đếm dòng, không được chỉ kiểm tên bảng** (`KQ_CALENDAR_2026`/`_2027` từng tồn tại mà rỗng). Bảng dự phòng thiếu `DEF_WORK_DAYTYPE` → suy theo thứ, mất dấu ngày lễ |
| 2026-08-17 | Chuẩn hoá `DEF_WORK_DAYTYPE` qua `shiftNormalizeDaytype()` trước khi so với `SHIFT_WORKDAY` | Hai bảng ghi khác định dạng cùng một thứ: 2025 ghi `V1`/`V4`, 2026 ghi `1`/`4`. So thẳng chuỗi thì **mọi ngày 2026 thành ngày nghỉ** — giờ chuẩn về 0, toàn bộ giờ làm dồn sang tăng ca, sai mà nhìn vẫn hợp lý | Thêm bảng nguồn mới → kiểm định dạng cột này trước. Đừng so trực tiếp `daytype === 'V1'` ở bất cứ đâu khác |
| 2026-08-17 | Không dựng ô công cho ngày **sau `punchDateRange()[1]`** (ngày cuối có quẹt thẻ) | Lịch phân ca xếp trọn tháng, máy chấm công chỉ có tới hôm nay → 14 ngày cuối 08/2026 bị đếm là vắng. Ô vắng giảm 4.153 → 1.303 sau khi chặn | Tháng đang chạy chỉ hiện tới ngày có dữ liệu. `days_scheduled` của tháng dở dang vì vậy chỉ tính phần đã trôi qua — đúng ý, nhưng đừng so thẳng với tháng trọn |
| 2026-08-17 | **Viết lại toàn bộ ứng dụng bằng Go**, giữ nguyên mô hình fragment + AJAX hiện có | Chủ dự án chốt đổi ngôn ngữ. Giữ mô hình fragment thì `list-view.js`, `style.css` và toàn bộ cách `data-*` không phải sửa — dịch 1-1 từng lớp, ít rủi ro nhất | Ràng buộc "không thêm phụ thuộc" nới ra **đúng 2 gói**: `go-mssqldb` (stdlib không có driver SQL Server) và `x/crypto/bcrypt` (đọc hash `$2y$` do PHP sinh). Đổi lại "copy là chạy" mạnh hơn: một file `.exe` đã nhúng template + asset, không cần Laragon |
| 2026-08-17 | **Phiên đăng nhập giữ trong bộ nhớ tiến trình**, không dùng bảng session hay Redis | Vài chục người dùng trong LAN; thêm hạ tầng chỉ để giữ phiên là quá đắt | **Khởi động lại `hrm_au.exe` là mọi người phải đăng nhập lại.** Nếu sau này chạy nhiều tiến trình / có load balancer thì phải đổi cách lưu phiên |
| 2026-08-17 | Bản Go dùng **một tham số `@q` cho cả 3 vế `LIKE`**, không tách `q1/q2/q3` như bản PHP | Ràng buộc tách placeholder là của `pdo_sqlsrv`; `go-mssqldb` gửi qua `sp_executesql` nên tái dùng thoải mái | Đừng chép máy móc quy tắc `:q1/:q2/:q3` sang code Go. Ràng buộc cũ **vẫn đúng** cho phần PHP còn lại |
| 2026-08-17 | Nhật ký truy cập ghi từ **giá trị handler trả về** (`rowCount`, `targetCode`), bỏ `register_shutdown_function` + biến toàn cục | Go không có shutdown hook tương đương; trả về tường minh thì không thể quên đặt mà middleware vẫn ghi log rỗng | Handler nào cũng phải trả `(*int, string)`; trang không đọc dữ liệu nhân sự trả `nil, ""` |
| 2026-08-14 | **Kỳ mặc định của bảng công = `config['app']['shift_trusted_through']` = `2025-04`**, không phải kỳ mới nhất có dòng phân ca | Đây là web thử nghiệm, kỳ mặc định phải là kỳ test được. Từ 05/2025 phân ca chỉ là fill mặc định; **từ 07/2025 số dòng ca đêm = 0** nên kỳ 2025-12 không chạy qua logic ca qua đêm lần nào | Không sửa số liệu quá khứ (chủ dự án chốt: không cần). Khi có phân ca thật trở lại, sửa hằng này hoặc đặt `null` để quay về hành vi cũ |
| 2026-08-14 | **Không sinh lịch phân ca 2026 phía app.** Chủ dự án sẽ đồng bộ `KQ_CALENDAR_2026` sang HRMS sau. App chỉ cần chịu được kỳ trống và tự nhận ra khi có dữ liệu | Sinh lịch giả (suy ca từ 2025 + ngày lễ tự nhập) là dữ liệu bịa, sai với ~1.500 người làm ca đêm/ca V; đồng bộ đúng nguồn thì không cần | Không thêm bảng `app_shift_*`, không đụng schema. Khi HRMS có dữ liệu, `shiftMonthRange()`/`hasShiftData()` tự phát hiện — không phải sửa code. Ngày lễ 2026 vẫn **chưa xử lý** (xem blocker B6) |
| 2026-08-14 | Ô chọn kỳ ở `timesheet` / `daily-grid` giới hạn theo **khoảng có quẹt thẻ** (`punchMonthRange()`), không theo khoảng có phân ca | `max` cũ lấy từ `shiftRange[1]` = `2025-12` nên **không mở được bất kỳ tháng nào của 2026**, dù `zk_attendance_daily` đã có dữ liệu tới 2026-08 | Kỳ chưa có ca vẫn xem được thời gian có mặt, kèm cảnh báo động nêu kỳ mới nhất còn phân ca |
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

- **Chạy:** `npm install` rồi `npm start` → http://localhost:8080. Đang sửa giao diện thì
  `HRM_DEV=1 npm start` (tắt cache template) hoặc `npm run dev` (tự nạp lại khi sửa code).
- **Trang mới cần đăng nhập** → bọc handler bằng `loginRequired(...)` trong `src/routes/middleware.js`;
  endpoint AJAX dùng `loginRequiredJson(...)` để trả JSON 401; trang chỉ dành cho admin thì
  `adminOnly(...)` / `adminOnlyJson(...)`. Handler trả `{ body, rows, target }` — middleware tự ghi
  nhật ký từ `rows` (số dòng nhân sự) và `target` (mã nhân viên đã xem); trang không đọc dữ liệu
  nhân sự thì `rows: null`.
- Chưa có test tự động → sau mỗi thay đổi ở trang danh sách, chạy tay checklist trong
  [phase1-core-features.md](phase1-core-features.md) mục "Kiểm thử tay".
- `config/config.local.json` **không có trong repo** (đã gitignore). Máy mới phải tạo lại,
  nếu không `src/config.js` chỉ có giá trị mặc định và không kết nối được CSDL.
- Tài khoản đầu tiên: `admin` / `HrmAu@2026-doi-ngay` — **phải đổi** tại `/account`.
