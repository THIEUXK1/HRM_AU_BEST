package handler

import (
	"net/http"
	"strings"

	"hrm_au/internal/repository"
	"hrm_au/internal/view"
)

// Login là trang DUY NHẤT không đi qua requireAuth.
func (a *App) Login(w http.ResponseWriter, r *http.Request) {
	next := safeNextURL(r.FormValue("next"))
	if next == "" {
		next = "/"
	}

	// Đã đăng nhập rồi thì không cần thấy form nữa.
	if a.Auth.CurrentUser(w, r) != nil {
		http.Redirect(w, r, next, http.StatusFound)
		return
	}

	username := strings.TrimSpace(r.FormValue("username"))
	errMsg := ""

	if r.Method == http.MethodPost {
		if !a.Auth.Sessions().ValidCSRF(r, r.FormValue("csrf")) {
			errMsg = "Phiên làm việc đã hết hạn. Vui lòng thử lại."
		} else {
			user, err := a.Auth.Login(w, r, username, r.FormValue("password"))
			if err == nil && user != nil {
				http.Redirect(w, r, next, http.StatusFound)
				return
			}
			errMsg = err.Error()
		}
	}

	// Trang đăng nhập không dùng layout chung: sidebar/menu sẽ để lộ cấu trúc hệ thống
	// cho người chưa xác thực.
	a.View.RenderPage(w, http.StatusOK, "auth/login", view.Data{
		"Layout":   view.Layout{AppName: a.Cfg.App.Name, PageTitle: "Đăng nhập"},
		"Error":    errMsg,
		"Username": username,
		"Next":     strings.TrimPrefix(next, "/"),
		"CSRF":     a.Auth.Sessions().EnsureCSRF(w, r),
	})
}

// Logout kết thúc phiên rồi về trang đăng nhập.
func (a *App) Logout(w http.ResponseWriter, r *http.Request) {
	a.Auth.Logout(w, r)
	http.Redirect(w, r, "/login", http.StatusFound)
}

// Account cho người dùng xem thông tin và đổi mật khẩu của chính mình.
func (a *App) Account(w http.ResponseWriter, r *http.Request, user *repository.User) (*int, string) {
	errMsg, notice := "", ""

	if r.Method == http.MethodPost {
		current := r.FormValue("current")
		next := r.FormValue("new")
		confirm := r.FormValue("confirm")

		switch {
		case !a.Auth.Sessions().ValidCSRF(r, r.FormValue("csrf")):
			errMsg = "Phiên làm việc đã hết hạn. Vui lòng thử lại."
		case next != confirm:
			errMsg = "Hai lần nhập mật khẩu mới không khớp."
		default:
			if err := a.Auth.ChangePassword(user.ID, current, next); err != nil {
				errMsg = err.Error()
			} else {
				a.Auth.Log(r, &user.ID, "password_change", user.Username, "", nil)
				notice = "Đã đổi mật khẩu."
			}
		}
	}

	data := a.baseData(r, user, "Tài khoản", "")
	data["Error"] = errMsg
	data["Notice"] = notice
	data["CSRF"] = a.Auth.Sessions().EnsureCSRF(w, r)

	a.View.RenderPage(w, http.StatusOK, "auth/account", data)

	// Trang này không đọc dữ liệu nhân sự -> không có số dòng để ghi nhật ký.
	return nil, ""
}
