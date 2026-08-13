# Phase 1 — Tính năng cốt lõi

**Trạng thái: ✅ Xong phần chính.** 4 trang đã chạy. Phần còn lại liệt kê ở mục 6.

## 1. Dashboard — `index.php`

| Thành phần | Nguồn dữ liệu |
|---|---|
| 4 thẻ số liệu: NV Việt Nam đang làm · Số phòng ban VN · Toàn tập đoàn · Đã nghỉ việc | `dashboardStats()` — 2 truy vấn tổng hợp |
| Bảng "Nhân sự theo pháp nhân Việt Nam" | `listCompanies(true)` — `GROUP BY ltd_id`, sắp theo số lượng giảm dần |
| Khối "Lần đồng bộ gần nhất" | `listSyncLogs(1)[0]` |

Toàn trang bọc trong `try/catch` — mất kết nối DB thì hiện `alert-error`, không trắng trang.

## 2. Danh sách nhân viên — `employees.php` + `employees_data.php`

Đây là trang phức tạp nhất. **Kiến trúc dùng chung giữa render đầy đủ và AJAX:**

```
employees.php        → view('employees/index')     ─┐
                                                    ├─ cùng gọi → resolveEmployeesListing($_GET)
employees_data.php   → renderToString(...) + JSON  ─┘            [app/Services/EmployeesQueryService.php]
                                                                             ↓
                                        cùng render → app/Views/employees/panel.php  (fragment HTML)

app/Views/employees/index.php  in trạng thái ban đầu ra data-is-manual / data-per-page
assets/employees.js            đọc dataset, điều khiển toàn bộ AJAX (file JS tĩnh, không nhúng PHP)
```

### 2.1 Bộ lọc

| Tham số | Ý nghĩa | Mặc định |
|---|---|---|
| `q` | Tìm theo `employee_code` / `full_name` / `full_name_en` (LIKE `%…%`) | rỗng |
| `ltd` | Lọc 1 pháp nhân | tất cả trong phạm vi |
| `dept` | Lọc 1 phòng ban (dropdown đổ theo phạm vi đang chọn) | tất cả |
| `status` | `active` / `inactive` / `all` | `active` |
| `scope` | `vn` (chỉ 3 pháp nhân VN) / `all` (toàn tập đoàn) | `vn` |
| `sort` + `dir` | Cột sắp xếp — **chỉ nhận cột có trong whitelist `SORTABLE`** | `employee_code asc` |
| `page` | Trang hiện tại | 1 |
| `pp` | Số dòng/trang: `''` = tự động, số, hoặc `all` | tự động |

### 2.2 Hành vi bắt buộc (đã chốt, không được làm mất khi sửa)

- **Không full page reload.** Mọi thao tác đi qua `fetch('employees_data.php?…')`.
- **Event delegation trên `document`** — listener phải sống sót qua các lần thay `innerHTML`.
- **URL luôn đồng bộ** bằng `history.pushState`; `popstate` xử lý nút Back/Forward.
- **Fallback:** `fetch` lỗi → `location.href` điều hướng thật, không để kẹt trang.
- **Dropdown: `change` là lọc ngay.** Ô `#q`: debounce **500ms**.
- **Auto-fit số dòng/trang:** JS đo chiều cao thật của `.table-wrap` và 1 hàng, tính số dòng vừa khít,
  ghi cookie `pp`, nạp lại. Đo sau **2 lần `requestAnimationFrame`** (đợi layout ổn định),
  giới hạn `fitTries = 4` để không lặp vô hạn.
- **Link "Chi tiết" (`employee.php?…`) không bị chặn** — điều hướng bình thường.

### 2.3 Bảng

`table-layout: fixed` + `colgroup` chia tỉ lệ 8 cột; nội dung dài cắt bằng `…` kèm `title`.
Chỉ khối bảng cuộn nội bộ — filter và pager luôn nằm trong khung nhìn.

## 3. Chi tiết nhân viên — `employee.php`

Tra theo `?code=`, gọi `findEmployee()` (`SELECT *`). View `employees/show.php` in 19 trường
qua helper `detailRow()`. Không tìm thấy → hiện thông báo, không lỗi 500.

## 4. Log đồng bộ — `sync-logs.php`

50 lần chạy gần nhất qua `listSyncLogs(50)`. Badge màu theo `status`:
`SUCCESS` → xanh, `FAILED` → đỏ, còn lại → trung tính.

## 5. Kiểm thử tay (chưa có test tự động)

Chạy checklist này sau **mọi** thay đổi chạm vào trang danh sách:

- [ ] Gõ vào ô tìm kiếm → chờ ~0.5s, bảng đổi, **con trỏ không mất focus**
- [ ] Đổi dropdown Công ty → lọc ngay, dropdown Phòng ban đổi theo phạm vi mới
- [ ] Bấm tiêu đề cột → sắp xếp, bấm lại → đảo chiều, mũi tên ▲▼ đúng
- [ ] Chuyển trang → URL đổi, không nháy màn hình
- [ ] Bấm **Back** trình duyệt → quay đúng bộ lọc trước đó
- [ ] Copy URL sang tab mới → ra đúng kết quả đang xem
- [ ] Chọn "Tất cả" ở dropdown Hiển thị → bảng cuộn nội bộ, pager vẫn thấy
- [ ] Chọn lại "Vừa màn hình (tự động)" → số dòng tự co lại
- [ ] Đổi kích thước cửa sổ → sau ~0.4s số dòng tự tính lại
- [ ] Nhân viên có tên chứa dấu tiếng Việt hiển thị đúng, không thành `?`
- [ ] Tắt mạng rồi thao tác → trang điều hướng thật, không đứng im

## 6. Còn thiếu trong Phase 1

| Việc | Ghi chú |
|---|---|
| Trang chi tiết chưa dùng AJAX | Đang là trang riêng, tải lại toàn bộ. Cân nhắc chuyển sang modal/panel để đồng bộ với quy ước view 100% JS |
| Chưa có trạng thái "đang tải" | Khi mạng chậm, bảng đứng im không có phản hồi thị giác |
| Tìm kiếm dùng `LIKE '%…%'` | Không dùng được index → chậm dần khi bảng lớn. Cân nhắc full-text index nếu tra cứu chậm |
| Chưa xử lý phân trang khi `total` rất lớn ở chế độ "Tất cả" | `perPage = $total` nạp toàn bộ vào bộ nhớ |
