# Quy trình làm việc & kiến trúc

> **2026-08-20 — bản PHP đã được khôi phục và đang chạy song song với bản Node.**
> Bản PHP khôi phục từ commit `6ac59a4` rồi port toàn bộ phần bản Node đi thêm; số liệu bảng công
> đã đối chiếu khớp 100% trên 6 kỳ (xem mục 6 của [`php-architecture.md`](php-architecture.md)).
> Bản Node giữ lại để đối chiếu, sẽ gỡ sau khi bản PHP chạy ổn.
>
> - Kiến trúc bản PHP: [`php-architecture.md`](php-architecture.md) — **đọc trước khi viết code PHP**.
> - Kiến trúc bản Node: [`js-architecture.md`](js-architecture.md).
> - **Sửa nghiệp vụ phải sửa CẢ HAI BẢN** cho tới khi bản Node được gỡ; nếu không, lần đối chiếu
>   sau sẽ lệch mà không rõ bên nào đúng.
>
> File này giữ phần **quy trình**: git flow, các bước cho mỗi thay đổi, và khi nào gọi subagent.
> Bản Go đã bị gỡ ngày 2026-08-18 (commit `6ac59a4` là commit cuối còn đủ ba bản).

## 1. Phân lớp — tóm tắt

| Lớp | Vị trí | Được phép làm | TUYỆT ĐỐI KHÔNG |
|---|---|---|---|
| **Khởi tạo** | `server.js` | Nạp config, mở DB, dựng router, middleware | Logic nghiệp vụ · in HTML |
| **Entry / Controller** | `src/routes/` | Đọc query/form, gọi service, trả view | Viết SQL · dựng HTML bằng tay |
| **Service** | `src/services/` | Chuẩn hoá tham số, điều phối repository, trả object state | In HTML |
| **Repository** | `src/repositories/` | **Toàn bộ SQL** | In HTML · đọc `req` |
| **View** | `src/templates/**.njk` | In HTML từ dữ liệu có sẵn | Gọi DB · sửa state |
| **Helper view** | `src/viewHelpers.js` | Filter/global dùng chung cho Nunjucks | Logic nghiệp vụ · SQL |
| **Hạ tầng** | `src/db.js` | Kết nối SQL Server | Truy vấn nghiệp vụ |
| **Cấu hình** | `src/config.js` | Hằng số cấu hình | Bất kỳ logic nào |
| **Asset** | `public/assets/` | CSS, JS, ảnh tĩnh | Nhúng biến từ server |
| **Migration** | `database/` | Script SQL thay đổi schema | — |

**Luồng phụ thuộc một chiều:** `server` → `routes` → `services` → `repositories` → `db`.
View chỉ đọc dữ liệu. **Không lớp nào được gọi ngược lên lớp trên.**

Chi tiết cây thư mục, danh sách phụ thuộc và các cạm bẫy kỹ thuật: [`js-architecture.md`](js-architecture.md).

## 1b. Quy tắc phân bổ file — BẮT BUỘC

### 1b.1 Không trộn lẫn trách nhiệm trong một file

| Cấm | Thay bằng |
|---|---|
| Viết câu SQL trong route hoặc template | Thêm hàm vào `src/repositories/<domain>.js` |
| Dựng chuỗi HTML trong repository hoặc service | Trả dữ liệu về, để template in |
| Đọc `req.query` / `req.cookies` trong repository hoặc template | Đọc ở route, truyền xuống qua tham số / object state |
| Nhồi logic lọc, tính toán nghiệp vụ vào template | Đưa lên `src/services/<tên>.js` |
| Định nghĩa hàm tiện ích ngay trong route hoặc template | Đưa vào `src/viewHelpers.js` |
| Viết `<style>` hoặc `<script>` logic dài trong template | CSS → `public/assets/style.css`; JS → `public/assets/<tên>.js` |
| Nhúng biến server vào giữa JavaScript | Truyền qua `data-*` attribute, JS đọc bằng `dataset` |

### 1b.2 Tạo file mới ở đâu

Trả lời câu hỏi "file này làm gì?" rồi tra bảng — **không tạo file tự do ngoài cấu trúc này**:

| File này làm gì? | Đặt ở | Đặt tên |
|---|---|---|
| Định tuyến một nhóm trang | `src/routes/` | `camelCase.js` |
| Chứa SQL của một nhóm nghiệp vụ | `src/repositories/` | `camelCase.js` |
| Gom state / điều phối cho một trang | `src/services/` | `camelCase.js` |
| Là view chính của một trang | `src/templates/<domain>/` | `index.njk`, `show.njk` |
| Là fragment dùng lại giữa trang và AJAX | `src/templates/<domain>/` | `panel.njk`, `<tên-khối>.njk` |
| Là layout / macro dùng chung mọi trang | `src/templates/layouts/` | `base.njk`, `macros.njk` |
| Là hàm tiện ích cho template | `src/viewHelpers.js` | — (thêm hàm, không tạo file mới) |
| Là hạ tầng kỹ thuật (kết nối, log, cache) | `src/` | `camelCase.js` |
| Là CSS / JS / ảnh cho trình duyệt | `public/assets/` | `kebab-case.css`, `kebab-case.js` |
| Là cấu hình | `src/config.js` (mặc định) · `config/config.local.json` (credential) | — |
| Là script SQL thay đổi schema | `database/` | `YYYY-MM-DD_<mô-tả>.sql` |
| Là tài liệu kế hoạch / quy tắc | `.claude/plans/` hoặc `.claude/rules/` | `kebab-case.md` |

**Nếu không có ô nào khớp** → dừng lại, hỏi `system-architect` trước khi tạo. Việc phát sinh
một thư mục hay loại file mới là **quyết định kiến trúc**, không phải tiện tay.

### 1b.3 Khi một file phình to

Khi thêm domain mới, **tạo repository riêng** — `src/repositories/department.js` — chứ không
nhồi tiếp vào file cũ. Tách file cũ đang có thì xem mục "Vùng xám" ở
[`project-scope.md`](project-scope.md).

## 2. Quy tắc bất di bất dịch

### 2.1 Tầng view chạy 100% JS

- **Trang chủ không render dữ liệu.** Route trang chỉ trả vỏ panel rỗng (`index.njk`), không gọi
  service. Dữ liệu do JS nạp qua endpoint `/data` ngay khi trang mở → chỉ có MỘT đường sinh HTML.
- Mọi tương tác (lọc, tìm kiếm, sắp xếp, phân trang, đổi số dòng/trang) đi qua `fetch()`.
  **Không full page reload.** Server đóng vai trò API trả JSON chứa HTML fragment.
- **Event delegation trên `document`** — listener phải sống sót khi `innerHTML` bị thay.
- **Không đụng vào `history`/URL.** Thanh địa chỉ luôn sạch (`/timesheet`); trạng thái lọc giữ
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
src/services/<tên>.js              → hàm resolve...() trả object state
src/templates/<domain>/panel.njk   → fragment HTML, chỉ đọc dữ liệu được truyền vào
src/templates/<domain>/index.njk   → vỏ #<domain>-panel rỗng + data-endpoint / data-page
src/routes/<tên>.js                → route trang (chỉ vỏ) + route `/data` render panel qua app.locals.render
public/assets/<tên>.js             → điều khiển AJAX, đọc cấu hình từ dataset
```

Trang danh sách mới nên dùng lại `public/assets/list-view.js` (điều khiển AJAX dùng chung, cấu hình
qua `data-list-view` / `data-endpoint` / `data-page`) thay vì viết file JS riêng.

Xem mẫu đang chạy: `src/services/employees.js` / `src/templates/employees/{index,panel}.njk` /
`src/routes/employees.js` / `public/assets/list-view.js`.

### 2.4 Không mở rộng stack

**Không thêm** npm package hay build step, trừ khi được duyệt tường minh. Dự án hiện có
**6 phụ thuộc trực tiếp** (xem [`js-architecture.md`](js-architecture.md) mục 3) và không có
bước build — `npm install && npm start` là chạy.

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
2. **Không commit** `config/config.local.json`, file `*.log`, `node_modules/`, hay bất kỳ credential nào.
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
