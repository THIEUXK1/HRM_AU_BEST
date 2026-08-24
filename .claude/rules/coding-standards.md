# Tiêu chuẩn code — HRM_AU

> Định dạng cố ý ngắn để tiết kiệm token. Mẫu tham chiếu: `app/Repositories/AttendanceRepository.php`,
> `app/Helpers/functions.php`.

## 1. PHP — bắt buộc

| # | Quy tắc |
|---|---|
| 1 | `declare(strict_types=1);` ngay sau `<?php` ở **mọi** file PHP |
| 2 | Hàm thuần trong namespace toàn cục, nạp bằng `require` — **không composer, không autoload PSR-4**, để giữ "tải về là chạy" |
| 3 | Thụt lề **4 dấu cách**, không tab |
| 4 | Khai báo kiểu tham số và kiểu trả về cho mọi hàm export (`function listEmployees(array $f, int $page): array`) |
| 5 | Chuỗi: `'nháy đơn'` mặc định; `"nháy kép"` chỉ khi cần nội suy `{$var}` hoặc chuỗi nhiều dòng (câu SQL) |
| 6 | Dấu `{` của `function` xuống dòng riêng; của `if` / `foreach` nằm cùng dòng |
| 7 | So sánh nghiêm ngặt `===` / `!==`; ép kiểu tường minh `(int)`, `(string)` khi đọc `$_GET` |
| 8 | Dấu phẩy cuối (`trailing comma`) trong mảng nhiều dòng |
| 9 | File chỉ chứa hàm thì **không** đóng thẻ `?>` ở cuối — tránh khoảng trắng thừa làm hỏng `setcookie()`/header |

> **`public/assets/*.js`**: JS chạy trên trình duyệt, viết theo style riêng — IIFE + `var`.
> Giữ nguyên để đồng nhất với `list-view.js`.

## 2. Naming

| Đối tượng | Quy ước | Ví dụ |
|---|---|---|
| Hàm | `camelCase`, động từ | `listEmployees`, `resolveEmployeesListing` |
| Biến | `camelCase` | `perPage`, `ppEffective` |
| Hằng | `UPPER_SNAKE` | `SORTABLE`, `LOG_SORTABLE`, `ATT_DAILY_AGG` |
| File repository / service / support | `PascalCase.php` | `EmployeeRepository.php`, `ShiftTimesheetService.php` |
| Entry point | `kebab-case.php`, endpoint JSON thêm hậu tố `_data` | `daily-grid.php`, `employees_data.php` |
| File view | `snake_case.php`, đặt trong thư mục theo domain | `employees/panel.php`, `layouts/header.php` |
| Cột DB / khoá mảng truyền vào view | `snake_case` (giữ nguyên tên cột) | `employee_code`, `is_active`, `week_limit_hours` |
| Tham số URL | ngắn, `snake_case` | `q`, `ltd`, `dept`, `pp`, `scope` |
| CSS class | `kebab-case`, trạng thái dùng tiền tố `is-` | `.table-wrap`, `.is-active` |
| Placeholder SQL | `:tênCột`, không lặp tên trong một câu | `:ltd`, `:q`, `:from` |

## 2b. Phân bổ file — tra nhanh

Chi tiết đầy đủ ở [`architecture-workflow.md`](architecture-workflow.md) mục 1b.

| Loại nội dung | Thuộc về |
|---|---|
| SQL | `app/Repositories/<Domain>Repository.php` |
| Logic nghiệp vụ / gom state | `app/Services/<Tên>Service.php` |
| Đọc `$_GET`/`$_POST`, gọi view | `public/<tên>.php` |
| HTML trang & fragment | `app/Views/<domain>/` |
| HTML layout dùng chung | `app/Views/layouts/` |
| Hàm tiện ích cho view | `app/Helpers/functions.php` |
| Hạ tầng (kết nối DB…) | `app/Support/Database.php` |
| CSS / JS trình duyệt | `public/assets/` |
| Cấu hình | `config/config.php` · `config/config.local.json` |

**Một file = một trách nhiệm.** Không SQL trong entry point, không dựng HTML trong repository,
không đọc `$_GET` trong view, không nhúng biến server vào JS, không tạo file ngoài các vị trí trên.

## 3. Design pattern của repo

| Pattern | Áp dụng |
|---|---|
| **Hàm thuần, không class** | Mặc định. Chỉ `app/Support/Database.php` đóng gói state kết nối |
| **Kết nối lười** | `db()` mở PDO lần đầu được gọi trong request rồi giữ lại — mỗi request một kết nối |
| **Query builder thủ công** | `buildWhere($f)` trả `[$where, $params]` — mọi hàm list/count dùng chung |
| **State resolver** | `resolveEmployeesListing(...)` trả mảng; entry point truyền thẳng mảng đó cho view |
| **View renderer** | `view($name, $data)` in ra, `renderToString($name, $data)` trả chuỗi cho endpoint AJAX — cùng một file view |
| **Fragment view** | File trong `app/Views/` chỉ đọc dữ liệu được truyền vào, có comment liệt kê biến cần có |
| **State qua data-attribute** | View in `data-*`, JS tĩnh đọc bằng `dataset` — không nhúng biến server vào JS |
| **Whitelist thay vì escape** | Phần SQL không tham số hoá được (tên cột, hướng sort) → tra bảng `SORTABLE` |

## 4. Bảo mật — không thương lượng

| # | Quy tắc |
|---|---|
| 1 | **Mọi** giá trị vào SQL đi qua placeholder `:tên` (`$stmt->execute($params)`). Không nối chuỗi giá trị vào câu lệnh |
| 2 | Nội suy vào SQL **chỉ** cho: tên cột lấy từ whitelist, `ASC`/`DESC` đã kiểm, và số đã ép `(int)` |
| 3 | Mọi giá trị in ra HTML đi qua `e()`; hàm tự sinh HTML (`sortLink`, `monthStepper`) trả chuỗi và được gọi qua `<?= ?>` |
| 4 | Giá trị vào URL đi qua `urlencode()` / `http_build_query()` |
| 5 | **pdo_sqlsrv không cho tái dùng placeholder** — mỗi mã một tên riêng (`:c0`, `:c1`, …) |
| 6 | Không hardcode credential vào file đã commit. Dùng `config/config.local.json` |
| 7 | Thông báo lỗi cho người dùng: không lộ stack trace / chuỗi kết nối |

## 5. Xử lý lỗi & dữ liệu rỗng

- Truy vấn DB bọc trong `try/catch`, hiện `alert-error`, **không để trắng trang**.
- Lỗi không lường trước: bắt ở entry point, in trang lỗi tử tế — không để PHP đổ warning ra giữa HTML.
- Giá trị rỗng hiển thị là `—`, không phải chuỗi rỗng hay `null`.
- Bảng không có dòng nào → hiện ô `empty` với câu giải thích, không để bảng trống.
- Ép kiểu khi in số: hàm `num()` trong `app/Helpers/functions.php`.

## 6. Frontend

| # | Quy tắc |
|---|---|
| 1 | JS thuần, **không thư viện**, không build step |
| 2 | Bọc script trong IIFE `(function () { ... })();` — không rò biến ra global |
| 3 | Dùng `var` để đồng nhất với code hiện có trong `public/assets/list-view.js` |
| 4 | **Event delegation trên `document`** — không gắn listener trực tiếp vào phần tử sẽ bị thay `innerHTML` |
| 5 | Debounce mọi input text (~500ms) và `resize` (~400ms) |
| 6 | CSS tập trung ở `public/assets/style.css`; inline `style` chỉ cho giá trị tính động (vd. `colgroup` width) |

## 7. Comment

- Viết **tiếng Việt**, giải thích **tại sao**, không mô tả lại code làm gì.
- Docblock ngắn 1 dòng cho mỗi hàm export: `/** Trang hiện tại, tối thiểu 1. */`
- **Bắt buộc comment** ở chỗ có ràng buộc kỹ thuật không hiển nhiên — ví dụ đang có:
  cấm tái dùng placeholder của pdo_sqlsrv, giới hạn 2100 tham số của SQL Server, cấm lặp cột trong
  `ORDER BY`, bẫy cộng tháng trên ngày 31, lý do đợi 2 lần `requestAnimationFrame`.
- Giữ **đúng mật độ comment** như code xung quanh — không thêm dày hơn, không bỏ trống hơn.

## 8. Terminal output — tiết kiệm token

Khi chạy lệnh terminal (build, lint, test, script), **luôn thu gọn output**. Output tràn màn hình
làm cạn dung lượng token của phiên làm việc.

| Nguyên tắc | Cách làm |
|---|---|
| Ưu tiên flag im lặng | `--quiet`, `-q`, `--no-progress` |
| Chỉ lấy dòng cần | Lọc `FAILED` / `ERROR` / `WARN` thay vì in toàn bộ |
| Giới hạn số dòng | Cắt đầu/cuối, không đổ nguyên log |
| Chỉ mở rộng khi thất bại | Chạy gọn trước; **có lỗi mới** chạy lại verbose đúng phần lỗi |
| Không `cat` file dài | Dùng công cụ đọc file có phân trang, đọc đúng đoạn cần |

Ví dụ áp dụng cho stack hiện tại:

```bash
php -l app/Repositories/AttendanceRepository.php   # lint cú pháp 1 file
php -S 127.0.0.1:8081 -t public                   # chạy bản dev
git status --short                            # thay cho git status
git log --oneline -10                         # thay cho git log
git diff --stat                               # xem quy mô trước, rồi mới diff từng file
```

Nếu sau này thêm test runner: dùng `--quiet` / reporter tối giản làm mặc định,
chỉ bật verbose cho test đang fail.
