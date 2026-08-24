# Quy trình làm việc & kiến trúc

> **2026-08-23 — bản Node.js đã được gỡ. PHP là bản duy nhất.**
> Bản PHP khôi phục ngày 2026-08-20 từ commit `6ac59a4`, port toàn bộ phần bản Node đi thêm, đối
> chiếu khớp 100% trên 6 kỳ (xem mục 6 của [`php-architecture.md`](php-architecture.md)) rồi bản
> Node bị gỡ. Cần tra code Node cũ thì xem lịch sử git — commit `765ebeb` là commit cuối còn nó.
> Bản Go đã gỡ trước đó ngày 2026-08-18.
>
> - Kiến trúc chi tiết: [`php-architecture.md`](php-architecture.md) — **đọc trước khi viết code**.
> - File này giữ phần **quy trình**: git flow, các bước cho mỗi thay đổi, và khi nào gọi subagent.

## 1. Phân lớp — tóm tắt

| Lớp | Vị trí | Được phép làm | TUYỆT ĐỐI KHÔNG |
|---|---|---|---|
| **Khởi tạo** | `bootstrap.php` | Nạp config, mở DB, nạp helper, dựng phiên | Logic nghiệp vụ · in HTML |
| **Entry / Controller** | `public/*.php` | Đọc `$_GET`/`$_POST`, gọi service, gọi view | Viết SQL · dựng HTML bằng tay |
| **Service** | `app/Services/` | Chuẩn hoá tham số, điều phối repository, trả mảng state | In HTML |
| **Repository** | `app/Repositories/` | **Toàn bộ SQL** | In HTML · đọc `$_GET` |
| **View** | `app/Views/**/*.php` | In HTML từ dữ liệu có sẵn | Gọi DB · sửa state |
| **Helper view** | `app/Helpers/functions.php` | Hàm tiện ích dùng chung cho view | Logic nghiệp vụ · SQL |
| **Hạ tầng** | `app/Support/Database.php` | Kết nối SQL Server | Truy vấn nghiệp vụ |
| **Cấu hình** | `config/config.php` | Hằng số cấu hình | Bất kỳ logic nào |
| **Asset** | `public/assets/` | CSS, JS, ảnh tĩnh | Nhúng biến từ server |
| **Migration** | `database/` | Script SQL thay đổi schema | — |

**Luồng phụ thuộc một chiều:** `entry` → `services` → `repositories` → `Database`.
View chỉ đọc dữ liệu. **Không lớp nào được gọi ngược lên lớp trên.**

Chi tiết cây thư mục, cách chạy và các cạm bẫy kỹ thuật: [`php-architecture.md`](php-architecture.md).

## 1b. Quy tắc phân bổ file — BẮT BUỘC

### 1b.1 Không trộn lẫn trách nhiệm trong một file

| Cấm | Thay bằng |
|---|---|
| Viết câu SQL trong entry point hoặc view | Thêm hàm vào `app/Repositories/<Domain>Repository.php` |
| Dựng chuỗi HTML trong repository hoặc service | Trả dữ liệu về, để view in |
| Đọc `$_GET` / `$_COOKIE` trong repository hoặc view | Đọc ở entry point, truyền xuống qua tham số / mảng state |
| Nhồi logic lọc, tính toán nghiệp vụ vào view | Đưa lên `app/Services/<Tên>Service.php` |
| Định nghĩa hàm tiện ích ngay trong entry point hoặc view | Đưa vào `app/Helpers/functions.php` |
| Viết `<style>` hoặc `<script>` logic dài trong template | CSS → `public/assets/style.css`; JS → `public/assets/<tên>.js` |
| Nhúng biến server vào giữa JavaScript | Truyền qua `data-*` attribute, JS đọc bằng `dataset` |

### 1b.2 Tạo file mới ở đâu

Trả lời câu hỏi "file này làm gì?" rồi tra bảng — **không tạo file tự do ngoài cấu trúc này**:

| File này làm gì? | Đặt ở | Đặt tên |
|---|---|---|
| Là một trang (entry point) | `public/` | `kebab-case.php` |
| Là endpoint JSON của trang danh sách | `public/` | `<tên-trang>_data.php` |
| Chứa SQL của một nhóm nghiệp vụ | `app/Repositories/` | `<Domain>Repository.php` |
| Gom state / điều phối cho một trang | `app/Services/` | `<Tên>QueryService.php` |
| Là view chính của một trang | `app/Views/<domain>/` | `index.php`, `show.php` |
| Là fragment dùng lại giữa trang và AJAX | `app/Views/<domain>/` | `panel.php`, `<tên_khối>.php` |
| Là layout dùng chung mọi trang | `app/Views/layouts/` | `header.php`, `footer.php` |
| Là hàm tiện ích cho view | `app/Helpers/functions.php` | — (thêm hàm, không tạo file mới) |
| Là hạ tầng kỹ thuật (kết nối, log, cache) | `app/Support/` | `PascalCase.php` |
| Là CSS / JS / ảnh cho trình duyệt | `public/assets/` | `kebab-case.css`, `kebab-case.js` |
| Là cấu hình | `config/config.php` (mặc định) · `config/config.local.json` (credential) | — |
| Là script SQL thay đổi schema | `database/` | `YYYY-MM-DD_<mô-tả>.sql` |
| Là tài liệu kế hoạch / quy tắc | `.claude/plans/` hoặc `.claude/rules/` | `kebab-case.md` |

**Nếu không có ô nào khớp** → dừng lại, hỏi `system-architect` trước khi tạo. Việc phát sinh
một thư mục hay loại file mới là **quyết định kiến trúc**, không phải tiện tay.

### 1b.3 Khi một file phình to

Khi thêm domain mới, **tạo repository riêng** — `app/Repositories/DepartmentRepository.php` — chứ không
nhồi tiếp vào file cũ. Tách file cũ đang có thì xem mục "Vùng xám" ở
[`project-scope.md`](project-scope.md).

## 2. Quy tắc bất di bất dịch

### 2.1 Tầng view chạy 100% JS

- **Trang chủ không render dữ liệu.** Entry point chỉ in vỏ panel rỗng (`index.php` của domain),
  không gọi service. Dữ liệu do JS nạp qua `*_data.php` ngay khi trang mở → chỉ MỘT đường sinh HTML.
- Mọi tương tác (lọc, tìm kiếm, sắp xếp, phân trang, đổi số dòng/trang) đi qua `fetch()`.
  **Không full page reload.** Server đóng vai trò API trả JSON chứa HTML fragment.
- **Event delegation trên `document`** — listener phải sống sót khi `innerHTML` bị thay.
- **Không đụng vào `history`/URL.** Thanh địa chỉ luôn sạch (`timesheet.php`); trạng thái lọc giữ
  trong bộ nhớ + `sessionStorage`. Đánh đổi đã chấp nhận (2026-08-20): mất Back-một-bước-lọc và
  mất URL chia sẻ được bộ lọc. Tham số có sẵn trên URL lúc vào trang vẫn được tôn trọng.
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
app/Services/<Tên>QueryService.php  → hàm resolve...() trả mảng state
app/Views/<domain>/panel.php        → fragment HTML, chỉ đọc dữ liệu được truyền vào
app/Views/<domain>/index.php        → vỏ #<domain>-panel rỗng + data-endpoint / data-page
public/<tên>.php                    → trang (chỉ vỏ)
public/<tên>_data.php               → endpoint JSON, render panel qua renderToString()
```

Trang danh sách mới nên dùng lại `public/assets/list-view.js` (điều khiển AJAX dùng chung, cấu hình
qua `data-list-view` / `data-endpoint` / `data-page`) thay vì viết file JS riêng.

Xem mẫu đang chạy: `app/Services/EmployeesQueryService.php` / `app/Views/employees/{index,panel}.php` /
`public/employees.php` + `public/employees_data.php` / `public/assets/list-view.js`.

### 2.4 Không mở rộng stack

**Không thêm** composer package, thư viện JS hay build step, trừ khi được duyệt tường minh. Dự án
**không có phụ thuộc ngoài nào** — tải về, trỏ web root vào `public/` là chạy.

## 3. Git Flow

**Trunk-based, nhánh ngắn hạn:**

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
2. **Không commit** `config/config.local.json`, file `*.log`, `/storage/`, hay bất kỳ credential nào.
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
