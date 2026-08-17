// Package session giữ phiên đăng nhập trong bộ nhớ tiến trình.
//
// Thay cho session file của PHP. Đánh đổi có chủ ý: khởi động lại tiến trình thì mọi người
// phải đăng nhập lại. Chấp nhận được vì app chạy một tiến trình duy nhất trong LAN, và bù lại
// không phải thêm phụ thuộc (Redis, bảng session) chỉ để giữ vài chục phiên.
package session

import (
	"crypto/rand"
	"encoding/hex"
	"net/http"
	"sync"
	"time"
)

// Session là một phiên đang mở.
type Session struct {
	ID     string
	UserID int64
	CSRF   string
	Seen   time.Time
}

// Store quản lý toàn bộ phiên. An toàn khi gọi từ nhiều goroutine.
type Store struct {
	mu         sync.Mutex
	sessions   map[string]*Session
	cookieName string
	idleLimit  time.Duration
	secure     bool
}

// NewStore tạo store với tên cookie riêng để không đụng phiên của ứng dụng khác chạy cùng máy.
func NewStore(cookieName string, idleMinutes int) *Store {
	return &Store{
		sessions:   map[string]*Session{},
		cookieName: cookieName,
		idleLimit:  time.Duration(idleMinutes) * time.Minute,
	}
}

// Get trả về phiên gắn với request, hoặc nil nếu chưa có / đã hết hạn.
func (s *Store) Get(r *http.Request) *Session {
	c, err := r.Cookie(s.cookieName)
	if err != nil || c.Value == "" {
		return nil
	}

	s.mu.Lock()
	defer s.mu.Unlock()

	sess, ok := s.sessions[c.Value]
	if !ok {
		return nil
	}

	// Hết hạn do không thao tác — đóng phiên thay vì để mở vô thời hạn trên máy dùng chung.
	if time.Since(sess.Seen) > s.idleLimit {
		delete(s.sessions, sess.ID)
		return nil
	}

	sess.Seen = time.Now()
	return sess
}

// Start tạo phiên mới và gắn cookie. Luôn cấp ID mới khi đổi quyền — chống session fixation.
func (s *Store) Start(w http.ResponseWriter, r *http.Request, userID int64) *Session {
	s.Destroy(w, r)

	sess := &Session{
		ID:     randomToken(),
		UserID: userID,
		CSRF:   randomToken(),
		Seen:   time.Now(),
	}

	s.mu.Lock()
	s.sessions[sess.ID] = sess
	s.mu.Unlock()

	s.setCookie(w, r, sess.ID, 0)
	return sess
}

// Destroy xoá phiên hiện tại và cookie của nó.
func (s *Store) Destroy(w http.ResponseWriter, r *http.Request) {
	if c, err := r.Cookie(s.cookieName); err == nil && c.Value != "" {
		s.mu.Lock()
		delete(s.sessions, c.Value)
		s.mu.Unlock()
	}
	s.setCookie(w, r, "", -1)
}

// EnsureCSRF trả về token chống CSRF của phiên; phiên chưa có thì cấp phiên tạm chỉ để giữ token.
// Dùng cho form đăng nhập — lúc đó người dùng chưa có phiên thật.
func (s *Store) EnsureCSRF(w http.ResponseWriter, r *http.Request) string {
	if sess := s.Get(r); sess != nil {
		return sess.CSRF
	}

	sess := &Session{ID: randomToken(), CSRF: randomToken(), Seen: time.Now()}

	s.mu.Lock()
	s.sessions[sess.ID] = sess
	s.mu.Unlock()

	s.setCookie(w, r, sess.ID, 0)
	return sess.CSRF
}

// ValidCSRF so sánh token gửi lên với token của phiên, theo thời gian hằng số.
func (s *Store) ValidCSRF(r *http.Request, token string) bool {
	sess := s.Get(r)
	if sess == nil || sess.CSRF == "" || token == "" {
		return false
	}
	return constantTimeEqual(sess.CSRF, token)
}

// Cleanup xoá các phiên đã quá hạn. Gọi định kỳ để map không phình mãi.
func (s *Store) Cleanup() {
	s.mu.Lock()
	defer s.mu.Unlock()

	for id, sess := range s.sessions {
		if time.Since(sess.Seen) > s.idleLimit {
			delete(s.sessions, id)
		}
	}
}

func (s *Store) setCookie(w http.ResponseWriter, r *http.Request, value string, maxAge int) {
	http.SetCookie(w, &http.Cookie{
		Name:     s.cookieName,
		Value:    value,
		Path:     "/",
		HttpOnly: true,
		SameSite: http.SameSiteLaxMode,
		// Mạng nội bộ hiện chạy HTTP; tự bật secure khi nào lên HTTPS.
		Secure: r.TLS != nil,
		MaxAge: maxAge,
	})
}

func randomToken() string {
	b := make([]byte, 32)
	// rand.Read của crypto/rand không bao giờ trả lỗi trên các nền tảng được hỗ trợ.
	rand.Read(b)
	return hex.EncodeToString(b)
}

func constantTimeEqual(a, b string) bool {
	if len(a) != len(b) {
		return false
	}
	var diff byte
	for i := 0; i < len(a); i++ {
		diff |= a[i] ^ b[i]
	}
	return diff == 0
}
