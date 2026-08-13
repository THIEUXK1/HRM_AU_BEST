# Tiêu chuẩn code — HRM_AU

> Định dạng cố ý ngắn để tiết kiệm token. Mẫu tham chiếu: `app/Repositories/EmployeeRepository.php`, `app/Helpers/functions.php`.

## 1. PHP — bắt buộc

| # | Quy tắc |
|---|---|
| 1 | `declare(strict_types=1);` ở dòng đầu **mọi** file PHP |
| 2 | Khai báo kiểu đầy đủ cho tham số và giá trị trả về: `function d(?string $date): string` |
| 3 | Thụt lề **4 dấu cách**, không tab |
| 4 | Dấu `{` của hàm xuống dòng riêng; của `if`/`foreach` nằm cùng dòng |
| 5 | File chỉ chứa PHP → **không** có `?>` đóng ở cuối |
| 6 | Chuỗi: `'nháy đơn'` mặc định; `"nháy kép"` chỉ khi cần nội suy `{$var}` |
| 7 | Toán tử căn thẳng cột khi khai báo mảng/biến liên tiếp (xem `$config`, `$filters`) |

## 2. Naming

| Đối tượng | Quy ước | Ví dụ |
|---|---|---|
| Hàm | `camelCase`, động từ | `listEmployees`, `resolveEmployeesListing` |
| Biến | `camelCase` | `$perPage`, `$ppEffective` |
| Hằng | `UPPER_SNAKE` | `SORTABLE` |
| File trang | `kebab-case.php` | `sync-logs.php` |
| File `app/Repositories`, `app/Services`, `app/Support` | `PascalCase.php` | `EmployeeRepository.php`, `EmployeesQueryService.php`, `Database.php` |
| File `app/Views` | `snake_case.php`, đặt trong thư mục theo domain | `employees/panel.php`, `layouts/header.php` |
| Cột DB / khoá mảng dữ liệu | `snake_case` (giữ nguyên tên cột) | `employee_code`, `is_active` |
| Tham số URL | ngắn, `snake_case` | `q`, `ltd`, `dept`, `pp`, `scope` |
| CSS class | `kebab-case`, trạng thái dùng tiền tố `is-` | `.table-wrap`, `.is-active` |
| Named placeholder | `:tênCột`, đánh số khi lặp | `:ltd`, `:q1`, `:q2` |

## 2b. Phân bổ file — tra nhanh

Chi tiết đầy đủ ở [`architecture-workflow.md`](architecture-workflow.md) mục 1b.

| Loại nội dung | Thuộc về |
|---|---|
| SQL | `app/Repositories/<Domain>Repository.php` |
| Logic nghiệp vụ / gom state | `app/Services/<Tên>Service.php` |
| HTML trang & fragment | `app/Views/<domain>/` |
| HTML layout dùng chung | `app/Views/layouts/` |
| Hàm tiện ích dùng chung | `app/Helpers/functions.php` |
| Hạ tầng (kết nối DB…) | `app/Support/` |
| CSS / JS | `public/assets/` |
| Cấu hình | `config/config.php` |
| Trang & endpoint (controller mỏng) | `public/` |

**Một file = một trách nhiệm.** Không SQL trong entry, không `echo` trong repository,
không đọc `$_GET` trong view, không nhúng biến PHP vào JS, không tạo file ngoài các vị trí trên.

## 3. Design pattern của repo

| Pattern | Áp dụng |
|---|---|
| **Hàm thuần, không class** | Mặc định. Chỉ dùng class khi có state thật cần đóng gói |
| **Singleton qua `static`** | `db()` — một PDO cho cả request |
| **Query builder thủ công** | `buildWhere(array $f): [string $where, array $params]` — mọi hàm list/count dùng chung |
| **State resolver** | `resolveEmployeesListing($_GET)` trả `compact(...)`; entry truyền thẳng mảng đó cho `view()` |
| **View renderer** | `view($name, $data)` / `renderToString($name, $data)` — biến chỉ sống trong phạm vi hàm |
| **Fragment template** | File trong `app/Views/` chỉ đọc biến trong scope, có docblock liệt kê biến cần có |
| **State qua data-attribute** | PHP in `data-*`, JS tĩnh đọc bằng `dataset` — không nhúng PHP vào JS |
| **Whitelist thay vì escape** | Phần SQL không tham số hoá được (tên cột, hướng sort) → tra bảng `SORTABLE` |

## 4. Bảo mật — không thương lượng

| # | Quy tắc |
|---|---|
| 1 | **Mọi** giá trị vào SQL đi qua prepared statement. Không nối chuỗi giá trị vào câu lệnh |
| 2 | Nội suy vào SQL **chỉ** cho: tên cột lấy từ whitelist, `ASC`/`DESC` đã kiểm, và số đã `(int)` |
| 3 | **Mọi** dữ liệu in ra HTML đi qua `e()`. Không có ngoại lệ, kể cả dữ liệu "chắc chắn sạch" |
| 4 | Giá trị vào URL đi qua `urlencode()`; vào thuộc tính HTML đi qua `e()` |
| 5 | `pdo_sqlsrv` **không cho tái dùng** một named placeholder → tách `:q1`, `:q2`, `:q3` |
| 6 | Không hardcode credential vào file đã commit. Dùng `config/config.local.php` |
| 7 | Thông báo lỗi cho người dùng: không lộ stack trace / chuỗi kết nối |

## 5. Xử lý lỗi & dữ liệu rỗng

- Truy vấn DB bọc trong `try/catch (Throwable)`, hiện `alert-error`, **không để trắng trang**.
- Giá trị rỗng hiển thị là `—`, không phải chuỗi rỗng hay `null`.
- Bảng không có dòng nào → hiện `<td class="empty">` với câu giải thích, không để bảng trống.
- Ép kiểu khi in số: `number_format((int) $x)`.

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
- Docblock ngắn 1 dòng cho mỗi hàm public: `/** Trang hiện tại, tối thiểu 1. */`
- **Bắt buộc comment** ở chỗ có ràng buộc kỹ thuật không hiển nhiên — ví dụ đang có:
  giới hạn placeholder của `pdo_sqlsrv`, cấm lặp cột trong `ORDER BY` của SQL Server,
  lý do đợi 2 lần `requestAnimationFrame`.
- Giữ **đúng mật độ comment** như code xung quanh — không thêm dày hơn, không bỏ trống hơn.

## 8. Terminal output — tiết kiệm token

Khi chạy lệnh terminal (build, lint, test, script), **luôn thu gọn output**. Output tràn màn hình
làm cạn dung lượng token của phiên làm việc.

| Nguyên tắc | Cách làm |
|---|---|
| Ưu tiên flag im lặng | `--silent`, `--quiet`, `-q`, `--no-progress`, `--reporter=dot` |
| Chỉ lấy dòng cần | Lọc `FAILED` / `ERROR` / `WARN` thay vì in toàn bộ |
| Giới hạn số dòng | Cắt đầu/cuối, không đổ nguyên log |
| Chỉ mở rộng khi thất bại | Chạy gọn trước; **có lỗi mới** chạy lại verbose đúng phần lỗi |
| Không `cat` file dài | Dùng công cụ đọc file có phân trang, đọc đúng đoạn cần |

Ví dụ áp dụng cho stack hiện tại:

```bash
php -l app/Repositories/EmployeeRepository.php            # lint 1 file, output 1 dòng
git status --short                           # thay cho git status
git log --oneline -10                        # thay cho git log
git diff --stat                              # xem quy mô trước, rồi mới diff từng file
```

Nếu sau này thêm test runner: dùng `--quiet` / reporter tối giản làm mặc định,
chỉ bật verbose cho test đang fail.
