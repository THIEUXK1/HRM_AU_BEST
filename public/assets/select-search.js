/**
 * Thêm ô tìm kiếm cho mọi <select> trong form lọc.
 *
 * Không thay DOM của panel: list-view.js ghi đè innerHTML sau mỗi lần lọc nên mọi phần tử
 * chèn sẵn vào panel sẽ mất. Thay vào đó chặn thao tác mở dropdown (delegation trên document)
 * rồi dựng popup riêng gắn vào <body> — nhờ vậy không cần khởi tạo lại sau mỗi lần nạp.
 *
 * <select> gốc vẫn là nguồn sự thật: chọn xong thì gán selectedIndex và bắn 'change' để
 * list-view.js lọc như với dropdown thường, FormData cũng vẫn đọc đúng giá trị.
 */
(function () {
    var MIN_OPTIONS_FOR_SEARCH = 8;   // Ít lựa chọn thì ô tìm kiếm chỉ tổ vướng.

    var pop = null;      // Popup dùng lại cho mọi select, chỉ dựng một lần.
    var input = null;
    var list = null;
    var current = null;  // <select> đang mở
    var items = [];      // [{ index, label, key }] của select đang mở
    var active = -1;     // Vị trí đang được tô sáng trong danh sách đã lọc

    /** Bỏ dấu tiếng Việt + hạ chữ thường để gõ "ke toan" vẫn ra "Kế toán". */
    function key(text) {
        return String(text)
            .normalize('NFD')
            .replace(/[̀-ͯ]/g, '')   // bỏ dấu
            .replace(/đ/g, 'd').replace(/Đ/g, 'D')
            .toLowerCase();
    }

    function build() {
        pop = document.createElement('div');
        pop.className = 'ss-pop';
        pop.innerHTML = '<input type="text" class="ss-input" placeholder="Tìm..." autocomplete="off">'
                      + '<ul class="ss-list"></ul>';
        document.body.appendChild(pop);
        input = pop.querySelector('.ss-input');
        list  = pop.querySelector('.ss-list');

        input.addEventListener('input', function () { render(); });
        input.addEventListener('keydown', onKeydown);

        // mousedown thay cho click: click xảy ra sau blur của input, lúc đó popup đã đóng.
        list.addEventListener('mousedown', function (e) {
            var li = e.target.closest('li[data-index]');
            if (!li) { return; }
            e.preventDefault();
            choose(Number(li.dataset.index));
        });
    }

    function open(select) {
        if (!pop) { build(); }
        current = select;

        items = Array.prototype.map.call(select.options, function (o, i) {
            return { index: i, label: o.textContent.trim(), key: key(o.textContent) };
        });

        pop.classList.toggle('is-plain', items.length < MIN_OPTIONS_FOR_SEARCH);
        input.value = '';
        render();
        place();
        pop.classList.add('is-open');
        if (items.length >= MIN_OPTIONS_FOR_SEARCH) { input.focus(); }
    }

    function close() {
        if (!pop || !pop.classList.contains('is-open')) { return; }
        pop.classList.remove('is-open');
        var select = current;
        current = null;
        // Trả focus về select để bấm Tab đi tiếp đúng thứ tự, nhưng chỉ khi nó còn trong DOM.
        if (select && document.contains(select)) { select.focus(); }
    }

    /** Vẽ lại danh sách theo từ khoá; mặc định tô sáng mục đang được chọn. */
    function render() {
        var q = key(input.value.trim());
        var shown = q ? items.filter(function (it) { return it.key.indexOf(q) >= 0; }) : items;

        if (!shown.length) {
            list.innerHTML = '<li class="ss-empty">Không có mục nào khớp</li>';
            active = -1;
            return;
        }

        active = 0;
        shown.forEach(function (it, i) {
            if (it.index === current.selectedIndex) { active = i; }
        });

        list.innerHTML = shown.map(function (it, i) {
            var cls = 'ss-item'
                    + (it.index === current.selectedIndex ? ' is-selected' : '')
                    + (i === active ? ' is-active' : '');
            return '<li class="' + cls + '" data-index="' + it.index + '">' + escapeHtml(it.label) + '</li>';
        }).join('');

        scrollToActive();
    }

    function escapeHtml(s) {
        return s.replace(/[&<>"]/g, function (c) {
            return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c];
        });
    }

    function moveActive(step) {
        var nodes = list.querySelectorAll('li[data-index]');
        if (!nodes.length) { return; }
        active = (active + step + nodes.length) % nodes.length;
        Array.prototype.forEach.call(nodes, function (li, i) {
            li.classList.toggle('is-active', i === active);
        });
        scrollToActive();
    }

    function scrollToActive() {
        var li = list.querySelector('li.is-active');
        if (li && li.scrollIntoView) { li.scrollIntoView({ block: 'nearest' }); }
    }

    function choose(index) {
        var select = current;
        if (!select || index === select.selectedIndex) { close(); return; }
        select.selectedIndex = index;
        close();
        // bubbles: true để listener 'change' delegation của list-view.js nhận được.
        select.dispatchEvent(new Event('change', { bubbles: true }));
    }

    /** Đặt popup ngay dưới select; không đủ chỗ thì lật lên trên. */
    function place() {
        var r = current.getBoundingClientRect();
        var width = Math.max(r.width, 200);
        pop.style.width = width + 'px';
        pop.style.left  = Math.min(r.left, window.innerWidth - width - 8) + 'px';

        // Đo chiều cao thật: popup phải hiện (dù trong suốt) mới có kích thước.
        pop.style.visibility = 'hidden';
        pop.style.top = '0px';
        pop.classList.add('is-open');
        var h = pop.offsetHeight;
        pop.classList.remove('is-open');
        pop.style.visibility = '';

        var below = window.innerHeight - r.bottom;
        pop.style.top = (below >= h + 8 || r.top < h + 8 ? r.bottom + 4 : r.top - h - 4) + 'px';
    }

    function onKeydown(e) {
        if (e.key === 'ArrowDown')      { e.preventDefault(); moveActive(1); }
        else if (e.key === 'ArrowUp')   { e.preventDefault(); moveActive(-1); }
        else if (e.key === 'Enter')     {
            e.preventDefault();
            var li = list.querySelector('li.is-active');
            if (li) { choose(Number(li.dataset.index)); }
        }
        else if (e.key === 'Escape')    { e.preventDefault(); close(); }
        else if (e.key === 'Tab')       { close(); }
    }

    function targetSelect(el) {
        var s = el.closest ? el.closest('select') : null;
        return (s && s.closest('form.filters') && !s.disabled) ? s : null;
    }

    // Chặn dropdown gốc của trình duyệt, mở popup của mình thay thế.
    document.addEventListener('mousedown', function (e) {
        if (pop && pop.contains(e.target)) { return; }
        var select = targetSelect(e.target);
        if (!select) { close(); return; }
        e.preventDefault();
        if (current === select) { close(); return; }
        open(select);
    });

    // Bàn phím: Enter / mũi tên / Space trên select cũng mở popup.
    document.addEventListener('keydown', function (e) {
        if (pop && pop.contains(e.target)) { return; }
        var select = targetSelect(e.target);
        if (!select) { return; }
        if (e.key === 'Enter' || e.key === 'ArrowDown' || e.key === 'ArrowUp' || e.key === ' ') {
            e.preventDefault();
            open(select);
        }
    });

    // Cuộn / đổi kích thước làm toạ độ đã tính sai chỗ — đóng cho gọn thay vì tính lại.
    window.addEventListener('resize', close);
    window.addEventListener('scroll', close, true);
})();
