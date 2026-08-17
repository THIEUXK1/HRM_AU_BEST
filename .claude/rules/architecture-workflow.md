# Quy trình làm việc & kiến trúc

> ⚠️ **Dự án đang chuyển từ PHP sang Go.** Viết code Go thì đọc
> [`go-architecture.md`](go-architecture.md) trước — file đó thay thế phần mô tả thư mục và
> mẫu entry point dưới đây. Các mục **Git Flow**, **Quy trình cho mỗi thay đổi** và
> **Khi nào dùng subagent nào** vẫn áp dụng cho cả hai bản.

## 1. Kiến trúc tổng thể (bản PHP — đang được thay thế)

Ứng dụng là **PHP thuần, kiểu "page-based"** — mỗi file `.php` trong `public/` là một
trang/endpoint. Không MVC framework, không router, không container. Nhưng **vẫn phân lớp
nghiêm ngặt** bằng quy ước thư mục — vai trò các lớp tương đương MVC:

| Lớp (vai trò MVC) | Vị trí trong repo | Được phép làm | TUYỆT ĐỐI KHÔNG |
|---|---|---|---|
| **Entry / Controller** | `public/*.php` | Nhận `$_GET`/`$_POST`, gọi lớp dưới, gọi `view()` | Viết SQL · in HTML |
| **Service** | `app/Services/*Service.php` | Chuẩn hoá tham số, điều phối repository, trả mảng state | `echo` · in HTML |
| **Repository / Model** | `app/Repositories/*Repository.php` | **Toàn bộ SQL** | `echo` bất cứ thứ gì · đọc `$_GET` |
| **View / Component** | `app/Views/**` | In HTML từ biến có sẵn trong scope | Gọi DB · sửa state · đọc `$_GET` |
| **Helper / Utils** | `app/Helpers/functions.php` | Hàm tiện ích dùng chung (`e`, `qs`, `d`, `view`…) | Logic nghiệp vụ · SQL của domain |
| **Hạ tầng** | `app/Support/Database.php` | Kết nối PDO | Truy vấn nghiệp vụ |
| **Cấu hình** | `config/config.php` | Hằng số cấu hình | Bất kỳ logic nào |
| **Khởi tạo** | `bootstrap.php` | Nạp config + hạ tầng + helper, định nghĩa hằng đường dẫn | Logic nghiệp vụ · in HTML |
| **Asset** | `public/assets/` | CSS, JS, ảnh tĩnh | Nhúng biến PHP |
| **Migration** | `database/` | Script SQL thay đổi schema | — |

**Luồng phụ thuộc một chiều:** Entry → Service → Repository → `db()`.
View chỉ đọc biến. **Không lớp nào được gọi ngược lên lớp trên.**

### Cây thư mục thực tế

**Chỉ `public/` lộ ra web.** Toàn bộ code, cấu hình và migration nằm ngoài document root —
người ngoài không gọi thẳng vào được, kể cả khi PHP ngừng thực thi.

```
public/                     ← DOCUMENT ROOT (Laragon tự trỏ vào đây)
 ├─ index.php               ┐
 ├─ employees.php           │
 ├─ employees_data.php      │
 ├─ employee.php            ├─ Entry point (controller mỏng, ~15 dòng mỗi file)
 ├─ sync-logs.php           │
 ├─ attendance.php          │
 ├─ attendance_data.php     │
 ├─ timesheet.php           │
 ├─ timesheet_data.php      ┘
 └─ assets/                 style.css · list-view.js · employees.js

bootstrap.php               nạp config + Support + Helpers; định nghĩa BASE_PATH/APP_PATH/VIEW_PATH
config/config.php           cấu hình; credential thật ở config/config.local.php (đã gitignore)
database/                   script SQL thay đổi schema
app/
 ├─ Repositories/           EmployeeRepository.php · AttendanceRepository.php   — mọi SQL
 ├─ Services/               EmployeesQueryService.php · AttendanceQueryService.php
 ├─ Views/
 │   ├─ layouts/            header.php · footer.php
 │   ├─ dashboard/          index.php
 │   ├─ employees/          index.php · panel.php · show.php
 │   ├─ attendance/         index.php · panel.php
 │   ├─ timesheet/          index.php · panel.php
 │   └─ sync/               index.php
 ├─ Helpers/functions.php   view() renderToString() e() qs() d() detailRow() sortLink() currentPage()
 └─ Support/Database.php    db()
```

Entry point nạp khung bằng `require dirname(__DIR__) . '/bootstrap.php';` — **luôn dùng
`dirname(__DIR__)`**, vì entry nằm sâu hơn gốc dự án một cấp.

### Hợp đồng của tầng View

- Entry **không** `require` trực tiếp file view. Luôn dùng `view('thư-mục/tên', $data)` —
  biến chỉ sống trong phạm vi hàm, không rò ra scope của entry.
- Cần HTML dưới dạng chuỗi (endpoint JSON) → `renderToString('thư-mục/tên', $data)`.
- **Không nhúng biến PHP vào JavaScript.** Truyền qua `data-*` attribute rồi để file JS tĩnh
  trong `public/assets/` đọc bằng `dataset` — xem `app/Views/employees/index.php` ↔ `public/assets/employees.js`.
- Nạp JS riêng cho trang: `view('layouts/footer', ['scripts' => ['tên.js']])`.

## 1b. Quy tắc phân bổ file — BẮT BUỘC

### 1b.1 Không trộn lẫn trách nhiệm trong một file

| Cấm | Thay bằng |
|---|---|
| Viết câu SQL trong entry point hoặc view | Thêm hàm vào `app/Repositories/<Domain>Repository.php` |
| `echo`/`print` HTML trong repository hoặc service | Trả dữ liệu về, để view in |
| Đọc `$_GET`/`$_COOKIE` trong repository hoặc view | Đọc ở entry, truyền xuống qua tham số / mảng state |
| Nhồi logic lọc, tính toán nghiệp vụ vào view | Đưa lên `app/Services/<Tên>Service.php` |
| Định nghĩa hàm tiện ích ngay trong entry hoặc view | Đưa vào `app/Helpers/functions.php` |
| Viết `<style>` hoặc `<script>` logic dài trong view | CSS → `public/assets/style.css`; JS → `public/assets/<tên>.js` |
| Nhúng `<?= $bienPhp ?>` vào giữa JavaScript | Truyền qua `data-*` attribute, JS đọc bằng `dataset` |

### 1b.2 Tạo file mới ở đâu

Trả lời câu hỏi "file này làm gì?" rồi tra bảng — **không tạo file tự do ngoài cấu trúc này**:

| File này làm gì? | Đặt ở | Đặt tên |
|---|---|---|
| Là một trang người dùng mở bằng URL | `public/` | `kebab-case.php` |
| Là endpoint API trả JSON cho AJAX | `public/` | `<tên-trang>_data.php` |
| Chứa SQL của một nhóm nghiệp vụ | `app/Repositories/` | `<Domain>Repository.php` |
| Gom state / điều phối cho một trang | `app/Services/` | `<Tên>Service.php` |
| Là view chính của một trang | `app/Views/<domain>/` | `index.php`, `show.php` |
| Là fragment dùng lại giữa trang và AJAX | `app/Views/<domain>/` | `panel.php`, `<tên-khối>.php` |
| Là mảnh layout dùng chung mọi trang | `app/Views/layouts/` | `header.php`, `footer.php`… |
| Là hàm tiện ích dùng chung toàn app | `app/Helpers/functions.php` | — (thêm hàm, không tạo file mới) |
| Là hạ tầng kỹ thuật (kết nối, log, cache) | `app/Support/` | `<Tên>.php` (PascalCase) |
| Là CSS / JS / ảnh | `public/assets/` | `kebab-case.css`, `kebab-case.js` |
| Là cấu hình | `config/` | `config.php` |
| Là script SQL thay đổi schema | `database/` | `YYYY-MM-DD_<mô-tả>.sql` |
| Là tài liệu kế hoạch / quy tắc | `.claude/plans/` hoặc `.claude/rules/` | `kebab-case.md` |

**Nếu không có ô nào khớp** → dừng lại, hỏi `system-architect` trước khi tạo. Việc phát sinh
một thư mục hay loại file mới là **quyết định kiến trúc**, không phải tiện tay.

### 1b.3 Khi một file phình to

`app/Repositories/EmployeeRepository.php` hiện gom mọi truy vấn. Khi thêm domain mới
(vd. phòng ban, chấm công), **tạo repository riêng** — `DepartmentRepository.php` — chứ không
nhồi tiếp vào file cũ. Tách file cũ đang có thì xem mục "Vùng xám" ở
[`project-scope.md`](project-scope.md).

### 1b.4 Mẫu một entry point

Entry point là **controller mỏng**: nhận input, gọi service/repository, giao cho view. Không hơn.

```php
<?php
declare(strict_types=1);

/** Entry point: <mô tả trang>. */

require dirname(__DIR__) . '/bootstrap.php';
require APP_PATH . '/Repositories/XxxRepository.php';

try {
    $data  = xxxQuery();
    $error = null;
} catch (Throwable $ex) {
    $error = $ex->getMessage();
    $data  = [];
}

view('layouts/header', ['pageTitle' => '…']);
view('<domain>/index', compact('data', 'error'));
view('layouts/footer');
```

## 2. Quy tắc bất di bất dịch

### 2.1 Tầng view chạy 100% JS

- Mọi tương tác (lọc, tìm kiếm, sắp xếp, phân trang, đổi số dòng/trang) đi qua `fetch()`.
  **Không full page reload.** Server đóng vai trò API trả JSON chứa HTML fragment.
- **Event delegation trên `document`** — listener phải sống sót khi `innerHTML` bị thay.
- **`history.pushState` sau mỗi lần nạp**, có xử lý `popstate` → Back/Forward đúng, URL copy/share được.
- **Luôn có fallback:** `fetch` lỗi → `location.href` điều hướng thật.
- Link sang trang khác (vd. trang chi tiết) **không chặn** — để điều hướng bình thường.

### 2.2 Layout danh sách

- Bảng gọn trong **1 màn hình**, không cuộn ngang: `table-layout: fixed` + `colgroup`,
  nội dung dài cắt `…` kèm `title`.
- **Filter và pager luôn trong khung nhìn.** Vượt chỗ thì chỉ khối bảng cuộn nội bộ.
- Số dòng/trang mặc định **tự co theo chiều cao màn hình**; đo sau **2 lần `requestAnimationFrame`**.
- **Dropdown: chọn là lọc ngay** (không cần bấm nút). Ô text: debounce **~500ms**.

### 2.3 Tách fragment để dùng chung

Khi làm trang danh sách mới, tách 4 mảnh — **đừng viết lặp giữa trang chính và endpoint AJAX**:

```
app/Services/<Tên>Service.php     → hàm resolve...() trả mảng state (compact)
app/Views/<domain>/panel.php      → fragment HTML, chỉ đọc biến trong scope
app/Views/<domain>/index.php      → vỏ #<domain>-panel + data-* trạng thái ban đầu
public/<tên>_data.php             → renderToString('<domain>/panel', $data) + json_encode
public/assets/<tên>.js            → điều khiển AJAX, đọc trạng thái từ dataset
```

Trang danh sách mới nên dùng lại `public/assets/list-view.js` (điều khiển AJAX dùng chung, cấu hình
qua `data-list-view` / `data-endpoint` / `data-page`) thay vì viết file JS riêng.

Xem mẫu đang chạy: `EmployeesQueryService.php` / `Views/employees/{index,panel}.php` /
`employees_data.php` / `public/assets/employees.js`.

### 2.4 Không mở rộng stack

**Không thêm** framework, composer package, npm package, hay build step, trừ khi được duyệt tường minh.
Dự án phải giữ tính chất "copy thư mục vào Laragon là chạy".

## 3. Git Flow

Repo hiện chỉ có 1 commit trên `main`. Từ nay áp dụng **trunk-based, nhánh ngắn hạn**:

```
main ──●───────●───────●──        (luôn chạy được, không commit thẳng)
        \     / \     /
         feat/  fix/
```

### 3.1 Đặt tên nhánh

| Tiền tố | Dùng cho | Ví dụ |
|---|---|---|
| `feat/` | Tính năng mới | `feat/export-excel` |
| `fix/` | Sửa lỗi | `fix/pager-off-by-one` |
| `refactor/` | Đổi cấu trúc, không đổi hành vi | `refactor/split-repository` |
| `docs/` | Chỉ tài liệu | `docs/adr-auth` |
| `db/` | Thay đổi schema/migration | `db/add-index-dept-code` |

### 3.2 Commit message

```
<loại>: <mô tả ngắn, tiếng Việt, thể mệnh lệnh>

<lý do — nếu không hiển nhiên>
```

Loại: `feat` · `fix` · `refactor` · `docs` · `db` · `chore`.
Ví dụ: `fix: sửa lệch 1 dòng khi auto-fit số dòng/trang`.

### 3.3 Luật

1. **Không commit thẳng vào `main`.** Tạo nhánh, merge sau khi tự review.
2. **Không commit** `config.local.php`, file `*.log`, hay bất kỳ credential nào.
3. **Không commit** khi checklist kiểm thử tay ở
   [`plans/phase1-core-features.md`](../plans/phase1-core-features.md) mục 5 chưa chạy
   (với thay đổi chạm vào trang danh sách).
4. Một commit = một ý. Không trộn refactor với sửa lỗi.
5. Thay đổi chạm CSDL → phải theo [`database-safety.md`](database-safety.md) trước khi merge.

## 4. Quy trình cho mỗi thay đổi

1. **Đọc trước khi viết** — `.claude/plans/00-context-memory.md` để biết trạng thái hiện tại.
2. **Đổi kiến trúc / thêm phụ thuộc bên ngoài?** → hỏi subagent `system-architect` trước.
3. **Chạm CSDL?** → hỏi subagent `database-auditor` trước khi chạy bất cứ lệnh ghi nào.
4. Viết code theo [`coding-standards.md`](coding-standards.md).
5. Chạy checklist kiểm thử tay.
6. Tự review, hoặc gọi subagent `code-reviewer`.
7. Commit + merge.
8. **Cập nhật `plans/00-context-memory.md`** — trạng thái, blocker mới, quyết định mới.

## 5. Khi nào dùng subagent nào

| Tình huống | Agent |
|---|---|
| Thêm module/trang mới, đổi ranh giới lớp, thêm dependency | `system-architect` |
| Sửa schema, viết migration, nghi ngờ sai lệch dữ liệu, trước khi chạy lệnh ghi | `database-auditor` |
| Review trước khi merge, rà bảo mật/hiệu năng | `code-reviewer` |
