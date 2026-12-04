// Ảnh dự phòng khi ảnh sản phẩm lỗi (thay cho onerror inline – bị CSP chặn)
document.addEventListener('error', function (ev) {
  var img = ev.target;
  if (img.tagName === 'IMG' && img.dataset.fallback && img.src.indexOf(img.dataset.fallback) === -1) {
    img.src = img.dataset.fallback;
  }
}, true);

// Tự động chuyển banner; không dùng CSS animation để trạng thái slide và liên kết
// luôn được đồng bộ, kể cả khi trình duyệt chuyển tab hoặc người dùng di chuột vào banner.
document.addEventListener('DOMContentLoaded', function () {
  var slider = document.querySelector('.hero-slides');
  if (!slider) return;

  var slides = Array.prototype.slice.call(slider.querySelectorAll('[data-hero-banner]'));
  if (slides.length < 2) return;

  var reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)');
  var current = 0;
  var timer = null;
  var transitionTimer = null;

  function showSlide(index) {
    var next = (index + slides.length) % slides.length;
    if (next === current) return;

    var previous = current;
    current = next;

    if (transitionTimer !== null) {
      window.clearTimeout(transitionTimer);
      transitionTimer = null;
    }

    var outgoing = slides[previous];
    var incoming = slides[current];

    incoming.classList.remove('is-leaving');
    incoming.classList.add('is-preparing');
    void incoming.offsetWidth;

    outgoing.classList.remove('is-active');
    outgoing.classList.add('is-leaving');

    incoming.classList.remove('is-preparing');
    incoming.classList.add('is-active');

    slides.forEach(function (slide, i) {
      var active = i === current;
      slide.setAttribute('aria-hidden', active ? 'false' : 'true');
      var link = slide.querySelector('.hero-banner-link');
      if (link) link.tabIndex = active ? 0 : -1;
    });

    transitionTimer = window.setTimeout(function () {
      outgoing.classList.remove('is-leaving');
      transitionTimer = null;
    }, 700);
  }

  function stopTimer() {
    if (timer !== null) {
      window.clearInterval(timer);
      timer = null;
    }
  }

  function startTimer() {
    stopTimer();
    if (!document.hidden && !reducedMotion.matches) {
      timer = window.setInterval(function () {
        showSlide(current + 1);
      }, 1500);
    }
  }

  showSlide(0);
  startTimer();

  slider.addEventListener('mouseenter', stopTimer);
  slider.addEventListener('mouseleave', startTimer);
  slider.addEventListener('focusin', stopTimer);
  slider.addEventListener('focusout', function () {
    window.setTimeout(function () {
      if (!slider.contains(document.activeElement)) startTimer();
    }, 0);
  });
  document.addEventListener('visibilitychange', function () {
    if (document.hidden) stopTimer();
    else startTimer();
  });
  if (typeof reducedMotion.addEventListener === 'function') {
    reducedMotion.addEventListener('change', startTimer);
  }
});

// Lưu sản phẩm yêu thích trên trình duyệt hiện tại
var favoriteStorageKey = 'casa_favorite_products';
function getFavoriteProducts() {
  try {
    var favoriteIds = JSON.parse(window.localStorage.getItem(favoriteStorageKey) || '[]');
    return Array.isArray(favoriteIds) ? favoriteIds.map(String) : [];
  } catch (error) {
    return [];
  }
}
function updateFavoriteButtons() {
  var favoriteIds = getFavoriteProducts();
  document.querySelectorAll('[data-favorite-toggle]').forEach(function (button) {
    var isFavorite = favoriteIds.indexOf(button.dataset.favoriteToggle) !== -1;
    var productName = button.closest('.card').querySelector('.card-body h3').textContent.trim();
    button.classList.toggle('is-favorite', isFavorite);
    button.setAttribute('aria-pressed', isFavorite ? 'true' : 'false');
    button.setAttribute('aria-label', (isFavorite ? 'Bỏ ' : 'Thêm ') + productName + ' ' + (isFavorite ? 'khỏi' : 'vào') + ' yêu thích');
    button.title = isFavorite ? 'Bỏ khỏi yêu thích' : 'Thêm vào yêu thích';
  });
}
document.addEventListener('DOMContentLoaded', function () {
  updateFavoriteButtons();
  var favoritesPage = document.querySelector('[data-favorites-page]');
  if (!favoritesPage) return;
  var favoriteIds = getFavoriteProducts();
  var cards = favoritesPage.querySelectorAll('.card[data-product-id]');
  var visibleCount = 0;
  cards.forEach(function (card) {
    var isFavorite = favoriteIds.indexOf(card.dataset.productId) !== -1;
    card.hidden = !isFavorite;
    if (isFavorite) visibleCount++;
  });
  var emptyMessage = favoritesPage.querySelector('[data-favorites-empty]');
  if (emptyMessage) emptyMessage.hidden = visibleCount > 0;
});
document.addEventListener('click', function (ev) {
  var button = ev.target.closest ? ev.target.closest('[data-favorite-toggle]') : null;
  if (!button) return;
  ev.preventDefault();
  var productId = button.dataset.favoriteToggle;
  var favoriteIds = getFavoriteProducts();
  var index = favoriteIds.indexOf(productId);
  if (index === -1) favoriteIds.push(productId);
  else favoriteIds.splice(index, 1);
  try {
    window.localStorage.setItem(favoriteStorageKey, JSON.stringify(favoriteIds));
  } catch (error) {
    window.alert('Không thể lưu sản phẩm yêu thích trên trình duyệt này.');
    return;
  }
  updateFavoriteButtons();
  var card = button.closest('.card');
  if (card && document.querySelector('[data-favorites-page]') && index !== -1) {
    card.hidden = true;
    var remaining = document.querySelectorAll('[data-favorites-page] .card:not([hidden])').length;
    var emptyMessage = document.querySelector('[data-favorites-empty]');
    if (emptyMessage) emptyMessage.hidden = remaining > 0;
  }
});

// Hỏi xác nhận trước các thao tác xóa: <form data-confirm="...">
document.addEventListener('submit', function (ev) {
  var msg = ev.target.dataset ? ev.target.dataset.confirm : null;
  if (msg && !window.confirm(msg)) ev.preventDefault();
});

// Hỏi xác nhận khi lưu form có ô tick xóa: <form data-confirm-checked="tên_input|Câu hỏi">
document.addEventListener('submit', function (ev) {
  var rule = ev.target.getAttribute ? ev.target.getAttribute('data-confirm-checked') : null;
  if (!rule) return;
  var i = rule.indexOf('|');
  var boxes = ev.target.querySelectorAll('input[type="checkbox"]');
  var any = false;
  for (var k = 0; k < boxes.length; k++) { if (boxes[k].name === rule.slice(0, i) && boxes[k].checked) any = true; }
  if (any && !window.confirm(rule.slice(i + 1))) ev.preventDefault();
});

// Tự gửi form khi đổi danh mục / số lượng: <select data-autosubmit>
// Có thể thêm data-confirm-change="giaTri|Câu hỏi" để hỏi xác nhận khi chọn giá trị đó.
document.addEventListener('change', function (ev) {
  var el = ev.target;
  if (!el.hasAttribute || !el.hasAttribute('data-autosubmit')) return;
  // Chọn "Đã hủy": chuyển sang trang nhập lý do hủy thay vì gửi form ngay
  var cancelUrl = el.getAttribute('data-cancel-url');
  if (cancelUrl && el.value === 'cancelled') {
    el.value = el.getAttribute('data-original') || el.options[0].value;
    window.location.href = cancelUrl;
    return;
  }
  var rule = el.getAttribute('data-confirm-change');
  var covered = false;   // giá trị này đã có câu hỏi riêng trong data-confirm-change
  if (rule) {
    var i = rule.indexOf('|');
    if (el.value === rule.slice(0, i)) {
      covered = true;
      if (!window.confirm(rule.slice(i + 1))) {
        el.value = el.getAttribute('data-original') || el.options[0].value;
        return;
      }
    }
  }
  // Câu hỏi chung cho mọi lần đổi: data-confirm-any="... {status} ..."
  var any = el.getAttribute('data-confirm-any');
  if (any && !covered && !window.confirm(any.replace('{status}', el.options[el.selectedIndex].text))) {
    el.value = el.getAttribute('data-original') || el.options[0].value;
    return;
  }
  el.form.submit();
});
// Ghi nhớ giá trị ban đầu của ô chọn để khôi phục khi người dùng bấm Hủy
document.addEventListener('DOMContentLoaded', function () {
  document.querySelectorAll('select[data-confirm-change], select[data-confirm-any], select[data-cancel-url]').forEach(function (s) { s.setAttribute('data-original', s.value); });
});

// Nút +/- số lượng ở trang chi tiết sản phẩm: <div data-stepper> ... <button data-step="1">
document.addEventListener('click', function (ev) {
  var btn = ev.target.closest ? ev.target.closest('[data-step]') : null;
  if (!btn) return;
  var input = btn.parentNode.querySelector('input[type=number]');
  if (!input) return;
  var min = parseInt(input.min || '1', 10), max = parseInt(input.max || '99', 10);
  var v = (parseInt(input.value, 10) || min) + parseInt(btn.dataset.step, 10);
  input.value = Math.max(min, Math.min(max, v));
});

// Nút hiện/ẩn mật khẩu: <div data-pw-field><input type="password"><button data-pw-toggle hidden>
document.addEventListener('DOMContentLoaded', function () {
  document.querySelectorAll('[data-pw-toggle]').forEach(function (b) { b.hidden = false; });
});
document.addEventListener('click', function (ev) {
  var btn = ev.target.closest ? ev.target.closest('[data-pw-toggle]') : null;
  if (!btn) return;
  var wrap = btn.closest('[data-pw-field]');
  var input = wrap && wrap.querySelector('input');
  if (!input) return;
  var show = input.type === 'password';
  input.type = show ? 'text' : 'password';
  wrap.classList.toggle('is-visible', show);
  btn.setAttribute('aria-pressed', show ? 'true' : 'false');
  var label = show ? 'Ẩn mật khẩu' : 'Hiện mật khẩu';
  btn.setAttribute('aria-label', label);
  btn.title = label;
});

// Tự chèn khoảng trắng mỗi 4 số khi nhập số thẻ: <input data-card-format>
document.addEventListener('input', function (ev) {
  var el = ev.target;
  if (!el.hasAttribute || !el.hasAttribute('data-card-format')) return;
  el.value = el.value.replace(/\D/g, '').slice(0, 19).replace(/(.{4})/g, '$1 ').trim();
});

// Thông báo: tự ẩn sau 6 giây hoặc khi bấm nút đóng
function hideToast(t) {
  t.classList.add('is-hiding');
  setTimeout(function () { if (t.parentNode) t.parentNode.removeChild(t); }, 300);
}
document.addEventListener('DOMContentLoaded', function () {
  document.querySelectorAll('.toast').forEach(function (t) { setTimeout(function () { hideToast(t); }, 6000); });
});
document.addEventListener('click', function (ev) {
  var b = ev.target.closest ? ev.target.closest('[data-toast-close]') : null;
  if (b) hideToast(b.closest('.toast'));
});

// Ô textarea tự giãn chiều cao theo nội dung
function autosizeTextarea(t) {
  if (!t.offsetParent) return;   // đang ẩn (vd. trong <details> chưa mở): chờ khi hiện ra
  t.style.height = 'auto';
  var border = t.offsetHeight - t.clientHeight;
  t.style.height = (t.scrollHeight + border) + 'px';
}
function autosizeAll() { document.querySelectorAll('textarea').forEach(autosizeTextarea); }
document.addEventListener('DOMContentLoaded', autosizeAll);
window.addEventListener('load', autosizeAll);
window.addEventListener('resize', autosizeAll);
document.addEventListener('input', function (ev) {
  if (ev.target.tagName === 'TEXTAREA') autosizeTextarea(ev.target);
});
document.addEventListener('toggle', autosizeAll, true);

// Chọn nhiều ảnh ở form sản phẩm (admin): xem trước, bỏ từng ảnh, chọn thêm nhiều lần
document.addEventListener('DOMContentLoaded', function () {
  var box = document.querySelector('[data-upload]');
  if (!box) return;
  var input = box.querySelector('input[type="file"]');
  var note = box.querySelector('[data-upload-note]');
  var preview = document.querySelector('[data-upload-preview]');
  var existing = document.querySelector('[data-existing]');
  var maxFiles = parseInt(box.getAttribute('data-max'), 10) || 8;
  var maxBytes = parseInt(box.getAttribute('data-max-bytes'), 10) || 5242880;
  var files = [];

  function keptCount() {
    return existing ? existing.querySelectorAll('input[name="delete_images[]"]:not(:checked)').length : 0;
  }
  function syncInput() {   // ghi lại danh sách đã chọn vào ô tệp để gửi lên máy chủ
    try {
      var dt = new DataTransfer();
      files.forEach(function (f) { dt.items.add(f); });
      input.files = dt.files;
    } catch (e) { /* trình duyệt cũ: giữ nguyên lần chọn gần nhất */ }
  }
  function sizeText(b) {
    return b >= 1048576 ? (b / 1048576).toFixed(1) + ' MB' : Math.max(1, Math.round(b / 1024)) + ' KB';
  }

  function render() {
    preview.textContent = '';
    var firstIsPrimary = keptCount() === 0;   // chưa còn ảnh cũ nào: ảnh mới đầu tiên là ảnh đại diện
    files.forEach(function (file, idx) {
      var item = document.createElement('div');
      item.className = 'wn-img-item' + (firstIsPrimary && idx === 0 ? ' is-primary' : '');

      var img = document.createElement('img');
      img.alt = file.name;
      var reader = new FileReader();
      reader.onload = function (e) { img.src = e.target.result; };
      reader.readAsDataURL(file);

      var rm = document.createElement('button');
      rm.type = 'button';
      rm.className = 'wn-img-remove';
      rm.setAttribute('aria-label', 'Bỏ ảnh ' + file.name);
      rm.textContent = '\u00d7';
      rm.addEventListener('click', function () { files.splice(idx, 1); syncInput(); render(); });

      var name = document.createElement('span');
      name.className = 'wn-img-name' + (file.size > maxBytes ? ' is-bad' : '');
      name.textContent = file.name + ' (' + sizeText(file.size) + ')';
      name.title = name.textContent;

      item.appendChild(img);
      item.appendChild(rm);
      item.appendChild(name);
      if (firstIsPrimary && idx === 0) {
        var badge = document.createElement('span');
        badge.className = 'wn-img-badge';
        badge.textContent = 'Ảnh đại diện';
        item.appendChild(badge);
      }
      preview.appendChild(item);
    });
    var total = keptCount() + files.length;
    note.textContent = files.length
      ? 'Đã chọn ' + files.length + ' ảnh mới (tổng ' + total + '/' + maxFiles + ' ảnh)'
      : 'Chưa chọn ảnh mới';
    note.classList.toggle('is-bad', total > maxFiles);
  }

  input.addEventListener('change', function () {
    Array.prototype.forEach.call(input.files, function (f) {
      var dup = files.some(function (x) { return x.name === f.name && x.size === f.size && x.lastModified === f.lastModified; });
      if (!dup) files.push(f);
    });
    syncInput();
    render();
  });

  if (existing) {
    existing.addEventListener('change', function (ev) {
      var t = ev.target;
      if (t.name === 'delete_images[]') t.closest('.wn-img-item').classList.toggle('is-removed', t.checked);
      if (t.name === 'primary') {
        existing.querySelectorAll('.wn-img-item').forEach(function (it) {
          it.classList.toggle('is-primary', !!it.querySelector('input[name="primary"]:checked'));
        });
      }
      render();
    });
  }
  render();
});

// Thư viện ảnh ở trang chi tiết sản phẩm: bấm ảnh nhỏ để đổi ảnh lớn
document.addEventListener('click', function (ev) {
  var t = ev.target.closest ? ev.target.closest('[data-gallery-thumb]') : null;
  if (!t) return;
  var g = t.closest('[data-gallery]');
  var main = g && g.querySelector('[data-gallery-main]');
  if (!main) return;
  main.src = t.getAttribute('data-gallery-thumb');
  g.querySelectorAll('[data-gallery-thumb]').forEach(function (b) { b.classList.toggle('is-active', b === t); });
});

// Phiếu nhập hàng: thêm/xóa dòng sản phẩm, lọc danh sách sản phẩm theo danh mục
document.addEventListener('DOMContentLoaded', function () {
  var wrap = document.querySelector('[data-receipt-lines]');
  if (!wrap) return;
  var addBtn = document.querySelector('[data-line-add]');
  var first = wrap.querySelector('[data-receipt-row]');
  if (!first) return;

  // Lưu toàn bộ lựa chọn sản phẩm từ dòng đầu để dựng lại khi lọc theo danh mục
  var master = [];
  Array.prototype.forEach.call(first.querySelector('[data-role="product"]').options, function (o) {
    if (o.value !== '') master.push({ value: o.value, text: o.textContent, cat: o.getAttribute('data-cat') || '', price: o.getAttribute('data-last-price') || '' });
  });

  // Dòng mẫu trống để nhân bản
  var template = first.cloneNode(true);
  Array.prototype.forEach.call(template.querySelectorAll('option'), function (o) { o.removeAttribute('selected'); });
  template.querySelector('input[name="quantity[]"]').removeAttribute('value');
  template.querySelector('input[name="unit_price[]"]').removeAttribute('value');
  template.querySelector('[data-line-total]').textContent = '0 ₫';
  template.querySelector('[data-role="cat"]').selectedIndex = 0;
  template.querySelector('[data-role="product"]').selectedIndex = 0;

  function applyFilter(row) {
    var cat = row.querySelector('[data-role="cat"]').value;
    var sel = row.querySelector('[data-role="product"]');
    var current = sel.value;
    sel.textContent = '';
    var ph = document.createElement('option');
    ph.value = '';
    ph.textContent = 'Chọn sản phẩm';
    sel.appendChild(ph);
    master.forEach(function (m) {
      if (cat && m.cat !== cat) return;
      var o = document.createElement('option');
      o.value = m.value;
      o.setAttribute('data-cat', m.cat);
      if (m.price) o.setAttribute('data-last-price', m.price);
      o.textContent = m.text;
      if (m.value === current) o.selected = true;
      sel.appendChild(o);
    });
    if (!sel.value) sel.selectedIndex = 0;
  }

  function clearRow(row) {
    row.querySelector('[data-role="cat"]').selectedIndex = 0;
    applyFilter(row);
    row.querySelector('[data-role="product"]').selectedIndex = 0;
    row.querySelector('input[name="quantity[]"]').value = '';
    row.querySelector('input[name="unit_price[]"]').value = '';
    recalc();
  }

  // Thành tiền từng dòng (số lượng × giá nhập) và thành tiền cả phiếu; server luôn tính lại khi lưu
  function money(n) { return n.toLocaleString('vi-VN') + ' ₫'; }
  function recalc() {
    var total = 0;
    Array.prototype.forEach.call(wrap.querySelectorAll('[data-receipt-row]'), function (row) {
      var q = parseInt(row.querySelector('input[name="quantity[]"]').value, 10);
      var p = parseInt(row.querySelector('input[name="unit_price[]"]').value, 10);
      var t = (q > 0 && p > 0) ? q * p : 0;
      row.querySelector('[data-line-total]').textContent = money(t);
      total += t;
    });
    var out = document.querySelector('[data-receipt-total]');
    if (out) out.textContent = money(total);
  }
  wrap.addEventListener('input', recalc);

  // Hiển thị lại sau khi lỗi: áp bộ lọc theo danh mục đã chọn sẵn
  Array.prototype.forEach.call(wrap.querySelectorAll('[data-receipt-row]'), applyFilter);

  // Gợi ý giá nhập: chọn sản phẩm thì điền sẵn giá của lần nhập gần nhất (vẫn sửa được).
  // Chỉ điền khi ô giá đang trống hoặc đang là giá do gợi ý trước đó; không ghi đè giá người dùng đã tự gõ.
  function suggestPrice(row) {
    var sel = row.querySelector('[data-role="product"]');
    var priceIn = row.querySelector('input[name="unit_price[]"]');
    var opt = sel.options[sel.selectedIndex];
    var last = opt ? opt.getAttribute('data-last-price') : '';
    if (last) {
      priceIn.placeholder = 'Lần nhập gần nhất: ' + parseInt(last, 10).toLocaleString('vi-VN');
      if (priceIn.value === '' || priceIn.value === row.getAttribute('data-auto-price')) {
        priceIn.value = last;
        row.setAttribute('data-auto-price', last);
      }
    } else {
      priceIn.placeholder = 'Giá nhập';
      if (priceIn.value !== '' && priceIn.value === row.getAttribute('data-auto-price')) priceIn.value = '';
      row.removeAttribute('data-auto-price');
    }
    recalc();
  }

  wrap.addEventListener('change', function (ev) {
    var role = ev.target.getAttribute('data-role');
    if (role === 'cat') applyFilter(ev.target.closest('[data-receipt-row]'));
    else if (role === 'product') suggestPrice(ev.target.closest('[data-receipt-row]'));
  });

  wrap.addEventListener('click', function (ev) {
    var btn = ev.target.closest ? ev.target.closest('[data-line-remove]') : null;
    if (!btn) return;
    var row = btn.closest('[data-receipt-row]');
    if (wrap.querySelectorAll('[data-receipt-row]').length > 1) row.parentNode.removeChild(row);
    else clearRow(row);   // còn đúng 1 dòng: chỉ làm trống
    recalc();
  });
  recalc();

  if (addBtn) {
    addBtn.addEventListener('click', function () {
      var row = template.cloneNode(true);
      wrap.appendChild(row);
      row.querySelector('[data-role="cat"]').focus();
    });
  }
});

// Giữ nguyên vị trí cuộn trang: sau khi gửi form (thêm giỏ hàng, đổi trạng thái, lưu...) mà trang
// tải lại về cùng đường dẫn thì cuộn lại đúng chỗ cũ, thay vì nhảy lên đầu trang.
(function () {
  var KEY = 'wn-scroll-keep';
  function save() {
    try {
      sessionStorage.setItem(KEY, JSON.stringify({ p: location.pathname, y: window.pageYOffset || document.documentElement.scrollTop || 0, t: Date.now() }));
    } catch (e) {}
  }
  document.addEventListener('submit', function (ev) {
    var f = ev.target;
    if (!f || f.tagName !== 'FORM') return;
    if (ev.defaultPrevented) return;
    save();
  }, true);
  var kept = null;
  try { kept = JSON.parse(sessionStorage.getItem(KEY) || 'null'); sessionStorage.removeItem(KEY); } catch (e) { kept = null; }
  if (kept && (kept.p !== location.pathname || Date.now() - kept.t > 15000 || !(kept.y > 0) || location.hash)) kept = null;
  function restore() { if (kept) window.scrollTo(0, kept.y); }
  if ('scrollRestoration' in history) { try { history.scrollRestoration = 'manual'; } catch (e) {} }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', restore); else restore();
  window.addEventListener('load', restore);   // chạy lại khi ảnh tải xong để chiều cao trang đủ
})();

// Thanh tab quản trị (cuộn ngang): giữ nguyên vị trí cuộn khi chuyển tab, tab đang chọn luôn nằm trong vùng nhìn thấy.
(function () {
  var KEY = 'wn-tabs-scroll';
  function init() {
    var bar = document.querySelector('.wn-tabs');
    if (!bar) return;
    var left = null;
    try { left = sessionStorage.getItem(KEY); } catch (e) {}
    if (left !== null && left !== '') bar.scrollLeft = parseInt(left, 10) || 0;
    var act = bar.querySelector('a.active');
    if (act) {
      var a0 = act.offsetLeft, a1 = a0 + act.offsetWidth;
      if (a0 < bar.scrollLeft || a1 > bar.scrollLeft + bar.clientWidth) {
        bar.scrollLeft = Math.max(0, a0 - (bar.clientWidth - act.offsetWidth) / 2);
      }
    }
    bar.addEventListener('click', function (ev) {
      if (ev.target.closest && ev.target.closest('a')) {
        try { sessionStorage.setItem(KEY, String(bar.scrollLeft)); } catch (e) {}
      }
    });
    bar.addEventListener('scroll', function () {
      try { sessionStorage.setItem(KEY, String(bar.scrollLeft)); } catch (e) {}
    });
  }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init); else init();
  window.addEventListener('load', init);
})();

/* Thanh chờ xác nhận chuyển khoản: xổ danh sách, hỏi đơn mới định kỳ, báo đơn mới 3 giây */
(function () {
  var box = document.querySelector('[data-bank-alerts]');
  if (!box) return;
  var bar = box.querySelector('.wn-bank-bar');
  var list = box.querySelector('[data-bank-list]');
  var countEl = box.querySelector('[data-bank-count]');
  var toast = box.querySelector('[data-bank-toast]');
  var empty = box.querySelector('.wn-bank-empty');
  var KEY = 'wnBankSeen', timer = null;

  function readSeen() { try { var v = JSON.parse(localStorage.getItem(KEY)); return Array.isArray(v) ? v : null; } catch (e) { return null; } }
  function writeSeen(ids) { try { localStorage.setItem(KEY, JSON.stringify(ids)); } catch (e) {} }

  function showToast(text) {
    toast.textContent = text;
    toast.hidden = false;
    clearTimeout(timer);
    timer = setTimeout(function () { toast.hidden = true; }, 3000);
  }

  function render(orders) {
    Array.prototype.slice.call(list.querySelectorAll('.wn-bank-item')).forEach(function (n) { list.removeChild(n); });
    orders.forEach(function (o) {
      var a = document.createElement('a');
      a.className = 'wn-bank-item';
      a.href = o.url;
      a.setAttribute('data-id', o.id);
      var b = document.createElement('b'); b.textContent = 'Đơn ' + o.code;
      var s = document.createElement('small'); s.textContent = o.name + ' \u00b7 ' + o.time;
      a.appendChild(b); a.appendChild(document.createTextNode(' \u00b7 ' + o.total + (o.note || ''))); a.appendChild(document.createElement('br')); a.appendChild(s);
      list.insertBefore(a, empty);
    });
    empty.hidden = orders.length > 0;
    countEl.textContent = orders.length;
    bar.hidden = orders.length === 0;   // không còn đơn cần xác nhận thì ẩn ô
    if (!orders.length) { list.hidden = true; bar.setAttribute('aria-expanded', 'false'); }
  }

  function apply(orders, announce) {
    var ids = orders.map(function (o) { return o.id; });
    var seen = readSeen();
    if (announce && seen !== null) {
      var fresh = orders.filter(function (o) { return seen.indexOf(o.id) === -1; });
      if (fresh.length === 1) showToast('Đơn mới ' + fresh[0].code + ' chờ xác nhận thanh toán (' + fresh[0].total + ')');
      else if (fresh.length > 1) showToast('Có ' + fresh.length + ' đơn mới chờ xác nhận thanh toán');
    }
    writeSeen(ids);
    render(orders);
  }

  function poll() {
    if (document.hidden) return;
    fetch(box.getAttribute('data-endpoint'), { credentials: 'same-origin', headers: { 'Accept': 'application/json' } })
      .then(function (r) { return r.ok ? r.json() : null; })
      .then(function (d) { if (d && Array.isArray(d.orders)) apply(d.orders, true); })
      .catch(function () {});
  }

  // Lần tải trang: so với danh sách đã thấy lần trước để báo đơn mới
  var initial = Array.prototype.slice.call(list.querySelectorAll('.wn-bank-item')).map(function (n) {
    return { id: parseInt(n.getAttribute('data-id'), 10), code: (n.querySelector('b').textContent || '').replace(/^Đơn /, ''), total: (n.firstChild && n.childNodes[1] ? n.childNodes[1].textContent.replace(/^ · /, '') : '') };
  });
  var seen0 = readSeen();
  if (seen0 !== null) {
    var fresh0 = initial.filter(function (o) { return seen0.indexOf(o.id) === -1; });
    if (fresh0.length === 1) showToast('Đơn mới ' + fresh0[0].code + ' chờ xác nhận thanh toán');
    else if (fresh0.length > 1) showToast('Có ' + fresh0.length + ' đơn mới chờ xác nhận thanh toán');
  }
  writeSeen(initial.map(function (o) { return o.id; }));

  bar.addEventListener('click', function () {
    var open = list.hidden;
    list.hidden = !open;
    bar.setAttribute('aria-expanded', open ? 'true' : 'false');
  });
  document.addEventListener('click', function (ev) {
    if (!box.contains(ev.target)) { list.hidden = true; bar.setAttribute('aria-expanded', 'false'); }
  });
  document.addEventListener('keydown', function (ev) {
    if (ev.key === 'Escape') { list.hidden = true; bar.setAttribute('aria-expanded', 'false'); }
  });
  setInterval(poll, 15000);
})();

/* Thanh "Cần thanh toán phần còn lại" của khách: xổ danh sách, hỏi đơn mới định kỳ, báo đơn mới 3 giây */
(function () {
  var box = document.querySelector('[data-balance-alerts]');
  if (!box) return;
  var bar = box.querySelector('.wn-bank-bar');
  var list = box.querySelector('[data-bank-list]');
  var countEl = box.querySelector('[data-bank-count]');
  var toast = box.querySelector('[data-bank-toast]');
  var KEY = 'wnBalanceSeen', timer = null;

  function readSeen() { try { var v = JSON.parse(localStorage.getItem(KEY)); return Array.isArray(v) ? v : null; } catch (e) { return null; } }
  function writeSeen(ids) { try { localStorage.setItem(KEY, JSON.stringify(ids)); } catch (e) {} }
  function showToast(text) {
    toast.textContent = text; toast.hidden = false;
    clearTimeout(timer);
    timer = setTimeout(function () { toast.hidden = true; }, 3000);
  }
  function announce(fresh) {
    if (fresh.length === 1) showToast('Đơn ' + fresh[0].code + ' đã giao, cần thanh toán phần còn lại (' + fresh[0].total + ')');
    else if (fresh.length > 1) showToast('Có ' + fresh.length + ' đơn cần thanh toán phần còn lại');
  }
  function render(orders) {
    Array.prototype.slice.call(list.querySelectorAll('.wn-bank-item')).forEach(function (n) { list.removeChild(n); });
    orders.forEach(function (o) {
      var a = document.createElement('a');
      a.className = 'wn-bank-item'; a.href = o.url; a.setAttribute('data-id', o.id);
      var b = document.createElement('b'); b.textContent = 'Đơn ' + o.code;
      var s = document.createElement('small'); s.textContent = 'Đã giao · bấm để thanh toán';
      a.appendChild(b); a.appendChild(document.createTextNode(' \u00b7 ' + o.total)); a.appendChild(document.createElement('br')); a.appendChild(s);
      list.appendChild(a);
    });
    countEl.textContent = orders.length;
    bar.hidden = orders.length === 0;
    if (!orders.length) { list.hidden = true; bar.setAttribute('aria-expanded', 'false'); }
  }
  function poll() {
    if (document.hidden) return;
    fetch(box.getAttribute('data-endpoint'), { credentials: 'same-origin', headers: { 'Accept': 'application/json' } })
      .then(function (r) { return r.ok ? r.json() : null; })
      .then(function (d) {
        if (!d || !Array.isArray(d.orders)) return;
        var seen = readSeen();
        if (seen !== null) announce(d.orders.filter(function (o) { return seen.indexOf(o.id) === -1; }));
        writeSeen(d.orders.map(function (o) { return o.id; }));
        render(d.orders);
      }).catch(function () {});
  }

  var initial = Array.prototype.slice.call(list.querySelectorAll('.wn-bank-item')).map(function (n) {
    return { id: parseInt(n.getAttribute('data-id'), 10), code: (n.querySelector('b').textContent || '').replace(/^Đơn /, ''), total: '' };
  });
  var seen0 = readSeen();
  if (seen0 !== null) announce(initial.filter(function (o) { return seen0.indexOf(o.id) === -1; }));
  writeSeen(initial.map(function (o) { return o.id; }));

  bar.addEventListener('click', function () {
    var open = list.hidden; list.hidden = !open; bar.setAttribute('aria-expanded', open ? 'true' : 'false');
  });
  document.addEventListener('click', function (ev) {
    if (!box.contains(ev.target)) { list.hidden = true; bar.setAttribute('aria-expanded', 'false'); }
  });
  document.addEventListener('keydown', function (ev) {
    if (ev.key === 'Escape') { list.hidden = true; bar.setAttribute('aria-expanded', 'false'); }
  });
  setInterval(poll, 15000);
})();
