package handler

import (
	"net/http"
	"net/url"
	"strings"

	"hrm_au/internal/repository"
)

// authed là handler chạy sau khi đã xác thực.
//
// Trả về số dòng dữ liệu nhân sự và mã nhân viên đã xem để middleware ghi vào nhật ký —
// thay cho register_shutdown_function + biến toàn cục của bản PHP: ở đây dòng dữ liệu đi
// theo giá trị trả về, không thể quên đặt mà middleware vẫn ghi log rỗng.
type authed func(w http.ResponseWriter, r *http.Request, user *repository.User) (rowCount *int, targetCode string)

// requireAuth chặn truy cập ẩn danh rồi ghi một dòng nhật ký cho request.
func (a *App) requireAuth(next authed) http.HandlerFunc {
	return func(w http.ResponseWriter, r *http.Request) {
		user := a.Auth.CurrentUser(w, r)
		if user == nil {
			a.redirectToLogin(w, r)
			return
		}

		rows, target := next(w, r, user)
		a.Auth.Log(r, &user.ID, "view", user.Username, target, rows)
	}
}

// requireAuthJSON là bản dành cho endpoint AJAX: trả 401 JSON để JS tự điều hướng,
// thay vì chuyển hướng làm JSON hỏng.
func (a *App) requireAuthJSON(next authed) http.HandlerFunc {
	return func(w http.ResponseWriter, r *http.Request) {
		user := a.Auth.CurrentUser(w, r)
		if user == nil {
			w.Header().Set("Content-Type", "application/json; charset=utf-8")
			w.WriteHeader(http.StatusUnauthorized)
			w.Write([]byte(`{"auth":"required","login":"/login"}`))
			return
		}

		rows, target := next(w, r, user)
		a.Auth.Log(r, &user.ID, "view", user.Username, target, rows)
	}
}

// requireAdmin chỉ cho vai trò admin. Bọc bên trong requireAuth.
func (a *App) requireAdmin(next authed) authed {
	return func(w http.ResponseWriter, r *http.Request, user *repository.User) (*int, string) {
		if !user.IsAdmin() {
			data := a.baseData(r, user, "Không có quyền", "")
			data["Message"] = "Trang này chỉ dành cho quản trị viên."
			a.View.RenderPage(w, http.StatusForbidden, "errors/message", data)
			return nil, ""
		}
		return next(w, r, user)
	}
}

// requireAdminJSON là bản dành cho endpoint AJAX của trang chỉ quản trị viên xem được.
func (a *App) requireAdminJSON(next authed) authed {
	return func(w http.ResponseWriter, r *http.Request, user *repository.User) (*int, string) {
		if !user.IsAdmin() {
			w.Header().Set("Content-Type", "application/json; charset=utf-8")
			w.WriteHeader(http.StatusForbidden)
			w.Write([]byte(`{"error":"Không có quyền"}`))
			return nil, ""
		}
		return next(w, r, user)
	}
}

func (a *App) redirectToLogin(w http.ResponseWriter, r *http.Request) {
	next := strings.TrimPrefix(r.URL.RequestURI(), "/")
	target := "/login"
	if next != "" {
		target += "?next=" + url.QueryEscape(next)
	}
	http.Redirect(w, r, target, http.StatusFound)
}

// safeNextURL lọc tham số "next" về một đường dẫn nội bộ an toàn.
// Chặn open redirect: bỏ mọi giá trị có scheme (http://…) hoặc bắt đầu bằng "//".
func safeNextURL(next string) string {
	next = strings.TrimLeft(next, "/")
	if next == "" || strings.Contains(next, "://") {
		return ""
	}
	return "/" + next
}
