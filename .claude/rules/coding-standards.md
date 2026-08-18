# Tiêu chuẩn code — HRM_AU

> Định dạng cố ý ngắn để tiết kiệm token. Mẫu tham chiếu: `src/repositories/attendance.js`,
> `src/viewHelpers.js`.

## 1. JavaScript (Node) — bắt buộc

| # | Quy tắc |
|---|---|
| 1 | `'use strict';` ở dòng đầu **mọi** file trong `src/` và `server.js` |
| 2 | CommonJS (`require` / `module.exports`) — **không** ESM, để khỏi phải đổi `type: module` và kéo theo build step |
| 3 | Thụt lề **4 dấu cách**, không tab |
| 4 | `const` mặc định; `let` khi thật sự gán lại. **Không dùng `var`** trong `src/` |
| 5 | Chuỗi: `'nháy đơn'` mặc định; backtick chỉ khi cần nội suy `${var}` hoặc chuỗi nhiều dòng (câu SQL) |
| 6 | Dấu `{` nằm cùng dòng với `function` / `if` / `for` |
| 7 | Mọi hàm chạm DB là `async` — **quên `await` sẽ đẩy `Promise` vào template và in ra `[object Promise]`** |
| 8 | Dấu phẩy cuối (`trailing comma`) trong object/array nhiều dòng |

> **Ngoại lệ cho `public/assets/*.js`**: đó là JS chạy trên trình duyệt, viết theo style cũ —
> IIFE + `var`. Giữ nguyên để đồng nhất với `list-view.js`, đừng trộn style Node vào đó.

## 2. Naming

| Đối tượng | Quy ước | Ví dụ |
|---|---|---|
| Hàm | `camelCase`, động từ | `listEmployees`, `resolveEmployeesListing` |
| Biến | `camelCase` | `perPage`, `ppEffective` |
| Hằng module | `UPPER_SNAKE` | `SORTABLE`, `CACHE_TTL_MS` |
| File trong `src/` | `camelCase.js` | `shiftTimesheet.js`, `viewHelpers.js` |
| File template | `snake_case.njk`, đặt trong thư mục theo domain | `employees/panel.njk`, `layouts/base.njk` |
| Cột DB / khoá dữ liệu truyền vào template | `snake_case` (giữ nguyên tên cột) | `employee_code`, `is_active`, `week_limit_hours` |
| Tham số URL | ngắn, `snake_case` | `q`, `ltd`, `dept`, `pp`, `scope` |
| CSS class | `kebab-case`, trạng thái dùng tiền tố `is-` | `.table-wrap`, `.is-active` |
| Tham số SQL | `@tênCột`, không lặp tên trong một câu | `@ltd`, `@q`, `@from` |

## 2b. Phân bổ file — tra nhanh

Chi tiết đầy đủ ở [`architecture-workflow.md`](architecture-workflow.md) mục 1b.

| Loại nội dung | Thuộc về |
|---|---|
| SQL | `src/repositories/<domain>.js` |
| Logic nghiệp vụ / gom state | `src/services/<tên>.js` |
| Định tuyến, đọc query/form | `src/routes/<tên>.js` |
| HTML trang & fragment | `src/templates/<domain>/` |
| HTML layout & macro dùng chung | `src/templates/layouts/` |
| Filter/global cho template | `src/viewHelpers.js` |
| Hạ tầng (kết nối DB…) | `src/db.js` |
| CSS / JS trình duyệt | `public/assets/` |
| Cấu hình | `src/config.js` · `config/config.local.json` |

**Một file = một trách nhiệm.** Không SQL trong route, không dựng HTML trong repository,
không đọc `req` trong template, không nhúng biến server vào JS, không tạo file ngoài các vị trí trên.

## 3. Design pattern của repo

| Pattern | Áp dụng |
|---|---|
| **Hàm thuần, không class** | Mặc định. Chỉ dùng class khi có state thật cần đóng gói |
| **Pool dùng chung** | `src/db.js` giữ hai pool (HRM_AU2 và HRMS), mở một lần lúc khởi động |
| **Query builder thủ công** | `buildWhere(f)` trả `{ where, params }` — mọi hàm list/count dùng chung |
| **State resolver** | `resolveEmployeesListing(...)` trả object; route truyền thẳng object đó cho template |
| **View renderer** | `app.locals.render(name, data)` — fragment AJAX render đúng template mà trang chính `include` |
| **Fragment template** | File trong `src/templates/` chỉ đọc dữ liệu được truyền vào, có comment liệt kê biến cần có |
| **State qua data-attribute** | Template in `data-*`, JS tĩnh đọc bằng `dataset` — không nhúng biến server vào JS |
| **Whitelist thay vì escape** | Phần SQL không tham số hoá được (tên cột, hướng sort) → tra bảng `SORTABLE` |

## 4. Bảo mật — không thương lượng

| # | Quy tắc |
|---|---|
| 1 | **Mọi** giá trị vào SQL đi qua tham số `@tên` (`request.input(...)`). Không nối chuỗi giá trị vào câu lệnh |
| 2 | Nội suy vào SQL **chỉ** cho: tên cột lấy từ whitelist, `ASC`/`DESC` đã kiểm, và số đã `Number()` |
| 3 | Nunjucks tự escape — **không** tự escape thủ công, và chỉ trả `SafeString` cho HTML do chính code sinh ra (xem `sortLink`) |
| 4 | Giá trị vào URL đi qua `encodeURIComponent()` |
| 5 | Nhiều tham số cùng giá trị vẫn nên tách tên rõ ràng cho dễ đọc; `namedIn()` lo phần danh sách `IN (...)` |
| 6 | Không hardcode credential vào file đã commit. Dùng `config/config.local.json` |
| 7 | Thông báo lỗi cho người dùng: không lộ stack trace / chuỗi kết nối |

## 5. Xử lý lỗi & dữ liệu rỗng

- Truy vấn DB bọc trong `try/catch`, hiện `alert-error`, **không để trắng trang**.
- Route dùng `next(err)` cho lỗi không lường trước; error handler ở `server.js` in trang lỗi tử tế.
- Giá trị rỗng hiển thị là `—`, không phải chuỗi rỗng hay `null`.
- Bảng không có dòng nào → hiện ô `empty` với câu giải thích, không để bảng trống.
- Ép kiểu khi in số: filter `num` trong `viewHelpers.js`.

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
  `useUTC = false` của driver mssql, giới hạn 2100 tham số của SQL Server, cấm lặp cột trong
  `ORDER BY`, lý do đợi 2 lần `requestAnimationFrame`.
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
node --check src/repositories/attendance.js   # lint cú pháp 1 file
npm start --silent                            # bớt log của npm
git status --short                            # thay cho git status
git log --oneline -10                         # thay cho git log
git diff --stat                               # xem quy mô trước, rồi mới diff từng file
```

Nếu sau này thêm test runner: dùng `--quiet` / reporter tối giản làm mặc định,
chỉ bật verbose cho test đang fail.
