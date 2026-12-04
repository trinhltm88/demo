// Ô chọn địa chỉ: Tỉnh/Thành phố -> Quận/Huyện -> Phường/Xã (dữ liệu js/vn-address.json)
(function () {
  var script = document.currentScript;
  var src = script && script.getAttribute('data-src');
  var sp = document.getElementById('ap'), sd = document.getElementById('ad'), sw = document.getElementById('aw');
  if (!src || !sp || !sd || !sw) return;

  function fill(sel, items, placeholder, selected) {
    sel.innerHTML = '';
    var o = document.createElement('option');
    o.value = ''; o.textContent = placeholder;
    sel.appendChild(o);
    items.forEach(function (it) {
      var op = document.createElement('option');
      op.value = it[0]; op.textContent = it[1];
      if (selected && String(it[0]) === String(selected)) op.selected = true;
      sel.appendChild(op);
    });
    sel.disabled = items.length === 0;
  }
  function find(list, id) {
    for (var i = 0; i < list.length; i++) if (String(list[i][0]) === String(id)) return list[i];
    return null;
  }

  fetch(src, { credentials: 'same-origin' }).then(function (r) { return r.json(); }).then(function (data) {
    function onProvince(selD, selW) {
      var p = find(data, sp.value);
      fill(sd, p ? p[2] : [], '-- Chọn Quận / Huyện --', selD);
      onDistrict(selW);
    }
    function onDistrict(selW) {
      var p = find(data, sp.value), d = p ? find(p[2], sd.value) : null;
      fill(sw, d ? d[2] : [], '-- Chọn Phường / Xã --', selW);
    }
    fill(sp, data, '-- Chọn Tỉnh / Thành phố --', sp.getAttribute('data-selected'));
    onProvince(sd.getAttribute('data-selected'), sw.getAttribute('data-selected'));
    sp.addEventListener('change', function () { onProvince('', ''); });
    sd.addEventListener('change', function () { onDistrict(''); });
  }).catch(function () {
    sp.options[0].textContent = 'Không tải được danh sách địa chỉ, vui lòng tải lại trang';
  });
})();
