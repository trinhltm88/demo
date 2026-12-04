// Trang thanh toán: tính lại phí vận chuyển khi khách đổi Tỉnh / Quận hoặc hình thức nhận hàng.
(function () {
  var script = document.currentScript;
  var endpoint = script && script.getAttribute('data-endpoint');
  var sp = document.getElementById('ap'), sd = document.getElementById('ad');
  var box = document.getElementById('addr-box');
  if (!endpoint || !sp || !sd) return;
  var fee = document.getElementById('ship-fee'), note = document.getElementById('ship-note');
  var total = document.getElementById('ship-total'), dep = document.getElementById('ship-deposit'), bal = document.getElementById('ship-balance');
  var noteDefault = note ? note.innerHTML : '';
  var radios = document.querySelectorAll('input[name="delivery_method"]');
  var timer = null, seq = 0;

  function method() {
    for (var i = 0; i < radios.length; i++) if (radios[i].checked) return radios[i].value;
    return 'ship';
  }
  function toggleAddr() {
    var pick = method() === 'pickup';
    if (box) {
      box.hidden = pick;
      Array.prototype.forEach.call(box.querySelectorAll('select, input'), function (el) {
        if (pick) { el.setAttribute('data-was-required', el.required ? '1' : ''); el.required = false; }
        else if (el.getAttribute('data-was-required') === '1') { el.required = true; }
      });
    }
  }
  function refresh() {
    var my = ++seq;
    var url = endpoint + '?method=' + encodeURIComponent(method()) + '&province=' + encodeURIComponent(sp.value) + '&district=' + encodeURIComponent(sd.value);
    fetch(url, { credentials: 'same-origin', headers: { 'Accept': 'application/json' } })
      .then(function (r) { return r.ok ? r.json() : null; })
      .then(function (d) {
        if (!d || my !== seq) return;
        if (fee) fee.textContent = d.fee_text;
        if (note) note.innerHTML = d.note ? '<small></small>' : noteDefault;
        if (note && d.note) note.firstChild.textContent = d.note;
        if (total) total.textContent = d.total_text;
        if (dep) dep.textContent = d.deposit_text;
        if (bal) bal.textContent = d.balance_text;
      }).catch(function () {});
  }
  function later() { clearTimeout(timer); timer = setTimeout(refresh, 150); }

  Array.prototype.forEach.call(radios, function (r) { r.addEventListener('change', function () { toggleAddr(); later(); }); });
  sp.addEventListener('change', later);
  sd.addEventListener('change', later);
  toggleAddr();
  // address.js nạp danh sách bất đồng bộ: đợi xong mới tính lần đầu (khi form đã có sẵn giá trị sau lỗi)
  setTimeout(refresh, 600);
})();
