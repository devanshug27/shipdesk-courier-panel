(function () {
  // mobile sidebar
  var mb = document.querySelector('.menu-btn'), sb = document.querySelector('.sidebar');
  if (mb && sb) mb.addEventListener('click', function () { sb.classList.toggle('open'); });

  // confirm dialogs: <form data-confirm="Pakka?">
  document.addEventListener('submit', function (e) {
    var msg = e.target.getAttribute('data-confirm');
    if (msg && !window.confirm(msg)) e.preventDefault();
  });

  // dynamic rows (boxes / items): <div data-rows="boxes" data-template="#tpl-box">
  function nextIndex(c) { var n = parseInt(c.getAttribute('data-next') || '0', 10); c.setAttribute('data-next', n + 1); return n; }
  document.querySelectorAll('[data-rows]').forEach(function (c) {
    var tpl = document.querySelector(c.getAttribute('data-template'));
    function add() {
      var html = tpl.innerHTML.replace(/__I__/g, nextIndex(c));
      var d = document.createElement('div'); d.innerHTML = html.trim();
      var row = d.firstElementChild; c.appendChild(row); recalc();
    }
    c._addRow = add;
    var btn = document.querySelector('[data-add="' + c.getAttribute('data-rows') + '"]');
    if (btn) btn.addEventListener('click', add);
    c.addEventListener('click', function (e) {
      if (e.target.matches('[data-remove]') && c.children.length > 1) { e.target.closest('[data-row]').remove(); recalc(); }
    });
    var pre = null;
    try { pre = JSON.parse(c.getAttribute('data-prefill') || 'null'); } catch (e) { pre = null; }
    if (pre && pre.length) {
      pre.forEach(function (rec) {
        add();
        var row = c.lastElementChild;
        Object.keys(rec).forEach(function (k) {
          var inp = row.querySelector('[name$="[' + k + ']"]');
          if (inp && rec[k] !== null && rec[k] !== undefined) inp.value = rec[k];
        });
      });
      recalc();
    } else { add(); }
  });

  // order form: B2B/B2C + payment toggles + live weight summary
  function show(sel, on) { document.querySelectorAll(sel).forEach(function (el) { el.style.display = on ? '' : 'none'; }); }
  var form = document.getElementById('order-form');
  function recalc() {
    if (!form) return;
    var pay = form.querySelector('[name=payment_mode]').value;
    show('.only-cod', pay === 'cod');
    var dead = 0, vol = 0, div = 5000, nb = 0;
    form.querySelectorAll('[data-row="box"]').forEach(function (r) {
      var q = +r.querySelector('[name$="[qty]"]').value || 1, w = +r.querySelector('[name$="[weight]"]').value || 0,
        l = +r.querySelector('[name$="[length]"]').value || 0, b = +r.querySelector('[name$="[width]"]').value || 0, h = +r.querySelector('[name$="[height]"]').value || 0;
      dead += q * w; vol += q * l * b * h / div; nb += q;
    });
    var out = document.getElementById('wt-summary');
    if (out) out.textContent = 'Boxes: ' + nb + '  |  Dead: ' + dead.toFixed(2) + ' kg  |  Volumetric (approx): ' + vol.toFixed(2) + ' kg  |  Chargeable: ' + Math.max(dead, vol).toFixed(2) + ' kg';
    var sub = 0; form.querySelectorAll('[data-row="item"]').forEach(function (r) {
      sub += (+r.querySelector('[name$="[qty]"]').value || 0) * (+r.querySelector('[name$="[price]"]').value || 0);
    });
    var inv = form.querySelector('[name=invoice_value]'), cod = form.querySelector('[name=cod_amount]');
    if (inv && !inv.dataset.touched) inv.value = sub ? sub.toFixed(2) : '';
    if (cod && pay === 'cod' && !cod.dataset.touched) cod.value = inv && inv.value ? inv.value : '';
  }
  if (form) {
    form.addEventListener('input', function (e) {
      if (e.target.name === 'invoice_value' || e.target.name === 'cod_amount') e.target.dataset.touched = '1';
      recalc();
    });
    form.addEventListener('change', recalc);
    recalc();
  }

  // pincode -> state hint (first 2 digits), fills only if empty
  var pin = document.querySelector('[data-pin]'), st = document.querySelector('[data-state]');
  var map = { '11': 'Delhi', '12': 'Haryana', '13': 'Haryana', '14': 'Punjab', '15': 'Punjab', '16': 'Punjab', '17': 'Himachal Pradesh', '18': 'Jammu and Kashmir', '19': 'Jammu and Kashmir', '30': 'Rajasthan', '31': 'Rajasthan', '32': 'Rajasthan', '33': 'Rajasthan', '34': 'Rajasthan', '36': 'Gujarat', '37': 'Gujarat', '38': 'Gujarat', '39': 'Gujarat', '40': 'Maharashtra', '41': 'Maharashtra', '42': 'Maharashtra', '43': 'Maharashtra', '44': 'Maharashtra', '45': 'Madhya Pradesh', '46': 'Madhya Pradesh', '47': 'Madhya Pradesh', '48': 'Madhya Pradesh', '49': 'Chhattisgarh', '50': 'Telangana', '56': 'Karnataka', '57': 'Karnataka', '58': 'Karnataka', '59': 'Karnataka', '60': 'Tamil Nadu', '61': 'Tamil Nadu', '62': 'Tamil Nadu', '63': 'Tamil Nadu', '64': 'Tamil Nadu', '67': 'Kerala', '68': 'Kerala', '69': 'Kerala', '70': 'West Bengal', '71': 'West Bengal', '72': 'West Bengal', '73': 'West Bengal', '74': 'West Bengal', '75': 'Odisha', '76': 'Odisha', '77': 'Odisha', '78': 'Assam', '80': 'Bihar', '81': 'Jharkhand', '82': 'Jharkhand', '83': 'Jharkhand', '84': 'Bihar', '85': 'Bihar' };
  if (pin && st) {
    pin.addEventListener('input', function () {
      var s = map[pin.value.slice(0, 2)];
      if (pin.value.length >= 2 && s && !st.dataset.touched) {
        for (var i = 0; i < st.options.length; i++) if (st.options[i].value === s) { st.selectedIndex = i; break; }
      }
    });
    st.addEventListener('change', function () { st.dataset.touched = '1'; });
  }

  // select-all checkbox in tables
  document.querySelectorAll('[data-check-all]').forEach(function (m) {
    m.addEventListener('change', function () {
      document.querySelectorAll(m.getAttribute('data-check-all')).forEach(function (c) { c.checked = m.checked; });
    });
  });
  var man = document.getElementById('manifest-btn');
  if (man) man.addEventListener('click', function (e) {
    var ids = Array.prototype.map.call(document.querySelectorAll('.row-check:checked'), function (c) { return c.value; });
    if (!ids.length) { e.preventDefault(); alert('Please select shipments first.'); return; }
    man.href = man.getAttribute('data-base') + '?ids=' + ids.join(',');
  });

  // credentials lock: <button id="cred-unlock"> enables the data-cred inputs and tells the server
  (function () {
    var b = document.getElementById('cred-unlock');
    if (!b) return;
    b.addEventListener('click', function () {
      if (!window.confirm(b.getAttribute('data-confirm-msg') || 'Pakka?')) return;
      document.querySelectorAll('[data-cred]').forEach(function (i) { i.disabled = false; });
      document.getElementById('creds_unlocked').value = '1';
      var bd = document.getElementById('cred-badge'); if (bd) { bd.textContent = '🔓 Unlocked'; bd.className = 'badge warn'; }
      b.remove();
    });
  })();

  // Zoho Inventory auto-fill: typing an invoice / SO / DC / CN number in "Order no" fills consignee + products
  (function () {
    var f = document.getElementById('order-form');
    var no = f && f.querySelector('[name=order_no]');
    if (!no || !no.getAttribute('data-zoho-url')) return;
    var st = document.getElementById('zoho-status'), last = '';
    function say(t, cls) { if (st) { st.textContent = t; st.style.color = cls === 'bad' ? '#b42318' : (cls === 'ok' ? '#067647' : ''); } }
    function setVal(name, v) { var el = f.querySelector('[name="' + name + '"]'); if (el && v !== undefined && v !== null && v !== '') { el.value = v; } }
    function setState(v) {
      var el = f.querySelector('[name=state]'); if (!el || !v) return;
      for (var i = 0; i < el.options.length; i++) { if (el.options[i].text.toLowerCase() === String(v).toLowerCase()) { el.selectedIndex = i; return; } }
    }
    function fill(d) {
      setVal('consignee_name', d.consignee_name); setVal('consignee_company', d.company); setVal('phone', d.phone); setVal('email', d.email);
      setVal('address', d.address); setVal('pincode', d.pincode); setVal('city', d.city); setState(d.state);
      var rows = f.querySelector('[data-rows="items"]');
      if (rows && rows._addRow && d.items && d.items.length) {
        rows.innerHTML = '';
        d.items.forEach(function (it) {
          rows._addRow();
          var row = rows.lastElementChild;
          ['name', 'sku', 'hsn', 'qty', 'price'].forEach(function (k) { var i = row.querySelector('[name$="[' + k + ']"]'); if (i && it[k] !== undefined) i.value = it[k]; });
        });
      }
      var inv = f.querySelector('[name=invoice_value]'); if (inv && d.invoice_value) { inv.value = d.invoice_value; inv.dataset.touched = '1'; }
      f.dispatchEvent(new Event('input', { bubbles: true }));
    }
    function lookup() {
      var v = no.value.trim();
      if (!v || v === last) return;
      last = v; say('Looking up in Zoho Inventory…', '');
      fetch(no.getAttribute('data-zoho-url') + '?no=' + encodeURIComponent(v), { credentials: 'same-origin' })
        .then(function (r) { return r.json(); })
        .then(function (j) {
          if (!j.ok) { say(j.error || 'Not found.', 'bad'); return; }
          fill(j.data);
          say('Filled from Zoho ' + j.data.source + ' ' + j.data.number + (j.data.exists ? ' — note: an order with this number already exists in ShipDesk.' : '. Please check the details, then add box weight and dimensions.'), j.data.exists ? 'bad' : 'ok');
        })
        .catch(function () { say('Could not reach the server.', 'bad'); });
    }
    no.addEventListener('change', lookup);
    no.addEventListener('keydown', function (e) { if (e.key === 'Enter') { e.preventDefault(); last = ''; lookup(); } });
  })();
})();
