/* AMN SURE — ตัวช่วยฝั่งหน้าเว็บ (ไม่มี inline script เพราะ CSP อนุญาตเฉพาะไฟล์นี้) */
(function () {
  'use strict';

  // ยืนยันก่อนส่งฟอร์มที่มี data-confirm
  document.addEventListener('submit', function (ev) {
    var f = ev.target;
    var msg = f.getAttribute('data-confirm');
    if (msg && !window.confirm(msg)) { ev.preventDefault(); return; }
    // กันกดส่งซ้ำ
    if (f.dataset.submitted === '1') { ev.preventDefault(); return; }
    f.dataset.submitted = '1';
    // ปุ่มที่กด: แสดงว่ากำลังทำงาน (ฟอร์ม GET เช่นตัวกรอง ไม่ต้อง)
    var btn = ev.submitter || f.querySelector('button[type=submit], button:not([type])');
    if (btn && (f.getAttribute('method') || '').toLowerCase() === 'post') btn.classList.add('is-loading');
    window.setTimeout(function () { f.dataset.submitted = '0'; if (btn) btn.classList.remove('is-loading'); }, 4000);
    f.removeAttribute('data-dirty');
  }, true);

  // ยืนยันก่อนกดปุ่มที่มี data-confirm-click (ใช้กับปุ่ม submit บางปุ่มในฟอร์มเดียวกัน)
  document.addEventListener('click', function (ev) {
    var b = ev.target.closest && ev.target.closest('[data-confirm-click]');
    if (b && !window.confirm(b.getAttribute('data-confirm-click'))) { ev.preventDefault(); ev.stopPropagation(); }
  }, true);

  // ปุ่มย้อนกลับ
  document.addEventListener('click', function (ev) {
    var a = ev.target.closest('[data-back]');
    if (a && window.history.length > 1) { ev.preventDefault(); window.history.back(); }
  });

  // จัดรูปแบบช่องเงินเมื่อออกจากช่อง: 1250000 → 1,250,000.00 (data-money="signed" ใส่ติดลบได้)
  function fmtMoney(v, signed) {
    var s = String(v).replace(/[^0-9.\-]/g, '');
    var neg = signed && s.charAt(0) === '-';
    var n = parseFloat(s.replace(/-/g, ''));
    if (isNaN(n)) return '';
    return (neg ? '-' : '') + n.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
  }
  document.addEventListener('blur', function (ev) {
    var el = ev.target;
    if (el.matches && el.matches('input[data-money]') && el.value.trim() !== '') el.value = fmtMoney(el.value, el.getAttribute('data-money') === 'signed');
  }, true);

  // select ที่ค้นหาได้ (data-search) + กรองตัวเลือกตาม select อื่น (data-filter-by="id" เทียบกับ data-parent ของตัวเลือก)
  function setupSelect(sel) {
    var all = Array.prototype.map.call(sel.options, function (o) {
      return { value: o.value, text: o.text, parent: o.getAttribute('data-parent') };
    });
    var box = null;
    var parentSel = sel.getAttribute('data-filter-by') ? document.getElementById(sel.getAttribute('data-filter-by')) : null;
    function rebuild() {
      var q = box ? box.value.toLowerCase() : '';
      var p = parentSel ? parentSel.value : '';
      var current = sel.value;
      sel.innerHTML = '';
      all.forEach(function (o) {
        var okParent = !parentSel || o.value === '' || p === '' || o.parent === p;
        var okText = o.value === '' || q === '' || o.text.toLowerCase().indexOf(q) !== -1 || o.value === current;
        if (okParent && okText) {
          var opt = document.createElement('option');
          opt.value = o.value; opt.text = o.text;
          if (o.parent !== null) opt.setAttribute('data-parent', o.parent);
          if (o.value === current) opt.selected = true;
          sel.appendChild(opt);
        }
      });
    }
    if (sel.hasAttribute('data-search')) {
      box = document.createElement('input');
      box.type = 'search';
      box.className = 'select-search';
      box.placeholder = 'พิมพ์เพื่อค้นหา…';
      box.setAttribute('aria-label', 'ค้นหาในรายการ');
      sel.parentNode.insertBefore(box, sel);
      box.addEventListener('input', rebuild);
    }
    if (parentSel) {
      parentSel.addEventListener('change', function () {
        var keep = all.some(function (o) { return o.value === sel.value && (o.parent === parentSel.value || sel.value === ''); });
        if (!keep) sel.value = '';
        rebuild();
      });
      rebuild();
    }
  }
  document.querySelectorAll('select[data-search], select[data-filter-by]').forEach(setupSelect);

  // ฟอร์มสาขา: เลือกรหัสลูกค้าแล้วเติม "รหัสถัดไป" ให้ (data-next-codes = {รหัสลูกค้า: รหัสสาขาถัดไป})
  document.querySelectorAll('select[data-next-codes]').forEach(function (sel) {
    var codes = {};
    try { codes = JSON.parse(sel.getAttribute('data-next-codes')) || {}; } catch (e) { codes = {}; }
    var target = document.getElementById(sel.getAttribute('data-next-target'));
    var label = document.querySelector('[data-next-label]');
    var suggested = target ? target.value : '';
    sel.addEventListener('change', function () {
      var code = codes[sel.value] || '';
      if (target && (target.value === '' || target.value === suggested)) { target.value = code; suggested = code; }
      if (label) label.textContent = code || 'เลือกรหัสลูกค้าก่อน';
    });
  });

  // ช่องวันที่: แสดงค่าที่เลือกเป็น วว/ดด/ปปปป (ปี ค.ศ.) เสมอ ไม่ว่าเบราว์เซอร์จะตั้งภาษาอะไร
  document.querySelectorAll('input[type=date]').forEach(function (inp) {
    var out = document.createElement('div');
    out.className = 'date-th';
    inp.insertAdjacentElement('afterend', out);
    function show() {
      var m = /^(\d{4})-(\d{2})-(\d{2})$/.exec(inp.value);
      out.textContent = m ? 'วว/ดด/ปปปป: ' + m[3] + '/' + m[2] + '/' + m[1] : '';
    }
    inp.addEventListener('change', show);
    inp.addEventListener('input', show);
    show();
  });

  // เตือนเมื่อออกจากหน้าที่กรอกฟอร์มค้างไว้ (ฟอร์มยาว เช่น ผลตรวจเครื่อง)
  document.querySelectorAll('form[data-warn-unsaved]').forEach(function (f) {
    f.addEventListener('input', function () { f.setAttribute('data-dirty', '1'); });
  });
  window.addEventListener('beforeunload', function (ev) {
    if (document.querySelector('form[data-warn-unsaved][data-dirty]')) { ev.preventDefault(); ev.returnValue = ''; }
  });

  // แสดง/ซ่อนส่วนของฟอร์มตามตัวเลือก: data-show-when="field_id=value"
  function toggleConditional() {
    document.querySelectorAll('[data-show-when]').forEach(function (el) {
      var parts = el.getAttribute('data-show-when').split('=');
      var src = document.getElementById(parts[0]);
      if (!src) return;
      var val = src.type === 'checkbox' ? (src.checked ? '1' : '0') : src.value;
      var show = parts[1].split('|').indexOf(val) !== -1;
      el.hidden = !show;
    });
  }
  document.addEventListener('change', toggleConditional);
  toggleConditional();

  // select ที่ส่งฟอร์มทันทีเมื่อเปลี่ยนค่า
  document.addEventListener('change', function (ev) {
    if (ev.target.matches && ev.target.matches('select[data-autosubmit], input[data-autosubmit]')) ev.target.form.submit();
  });

  // โหลดหน้าใหม่แบบ "ไม่นับเป็นการใช้งาน" (&_live=1) — ไม่ยืดเวลาออกจากระบบเมื่อไม่ใช้งาน · คงตำแหน่งเลื่อนจอไว้
  function passiveReload() {
    try { window.sessionStorage.setItem('live-scroll', String(window.scrollY)); } catch (e) { /* ไม่มี storage ก็ไม่เป็นไร */ }
    var u = new URL(window.location.href);
    u.searchParams.set('_live', '1');
    window.location.replace(u.toString());
  }
  if (/[?&]_live=1/.test(window.location.search)) {
    var clean = new URL(window.location.href);
    clean.searchParams.delete('_live');
    window.history.replaceState(null, '', clean.toString());
    try {
      var y = window.sessionStorage.getItem('live-scroll');
      if (y !== null) { window.sessionStorage.removeItem('live-scroll'); window.scrollTo(0, parseInt(y, 10) || 0); }
    } catch (e) { /* ไม่มี storage */ }
  }

  // รีเฟรชหน้าเอง (data-autorefresh="วินาที") — เว้นตอนแท็บไม่ได้เปิดดูอยู่ หรือกำลังกดยืนยันอะไรค้างไว้
  var auto = document.querySelector('[data-autorefresh]');
  if (auto) {
    var sec = parseInt(auto.getAttribute('data-autorefresh'), 10) || 30;
    window.setInterval(function () {
      if (document.visibilityState === 'visible' && !document.querySelector('form[data-submitted="1"]')) passiveReload();
    }, sec * 1000);
  }

  // ---------------------------------------------------------------- อัปเดตอัตโนมัติ (2.1)
  // ถามเซิร์ฟเวอร์ทุก data-live-every วินาที: แจ้งเตือนใหม่ → เด้งมุมจอ + ตัวเลขกระดิ่ง · ข้อมูลในหน้าเปลี่ยน → โหลดหน้าใหม่เอง
  // ถ้ากำลังพิมพ์ฟอร์มค้างอยู่ จะไม่โหลดทับ แต่ขึ้นแถบให้กดโหลดเอง · หยุดถามตอนแท็บซ่อนอยู่
  (function live() {
    var body = document.body;
    var base = body.getAttribute('data-live-url');
    if (!base || !window.fetch) return;
    var every = Math.max(5, parseInt(body.getAttribute('data-live-every'), 10) || 20) * 1000;
    var last = parseInt(body.getAttribute('data-live-last'), 10) || 0;
    var fp = body.getAttribute('data-live-fp') || '';
    var page = new URLSearchParams(window.location.search).get('r') || 'home';
    var dirty = false, timer = null, banner = null, baseTitle = document.title.replace(/^\(\d+\+?\) /, '');
    var markDirty = function (ev) { var f = ev.target && ev.target.form; if (f && (f.getAttribute('method') || '').toLowerCase() === 'post') dirty = true; };
    document.addEventListener('input', markDirty, true);
    document.addEventListener('change', markDirty, true);
    function busy() {
      var a = document.activeElement;
      if (dirty || document.querySelector('form[data-submitted="1"]')) return true;
      return !!(a && a.form && (a.form.getAttribute('method') || '').toLowerCase() === 'post' && /^(INPUT|TEXTAREA|SELECT)$/.test(a.tagName));
    }
    function setBell(n) {
      var bell = document.querySelector('.bell');
      if (bell) {
        var c = bell.querySelector('.count');
        if (n > 0) {
          if (!c) { c = document.createElement('span'); c.className = 'count'; bell.appendChild(c); }
          c.textContent = n > 99 ? '99+' : String(n);
        } else if (c) { c.parentNode.removeChild(c); }
        bell.setAttribute('aria-label', 'แจ้งเตือน ' + n + ' รายการ');
      }
      // ตัวเลขบนแถบเมนูล่าง (มือถือ)
      var bn = document.querySelector('.bottom-nav a[href*="notifications"]');
      if (bn) {
        var b = bn.querySelector('.count');
        if (n > 0) {
          if (!b) { b = document.createElement('b'); b.className = 'count'; bn.appendChild(b); }
          b.textContent = n > 99 ? '99+' : String(n);
        } else if (b) { b.parentNode.removeChild(b); }
      }
      document.title = (n > 0 ? '(' + (n > 99 ? '99+' : n) + ') ' : '') + baseTitle;
    }
    function openNote(id) {
      var token = document.querySelector('meta[name="csrf-token"]');
      var f = document.createElement('form');
      f.method = 'post';
      f.action = body.getAttribute('data-notif-open');
      [['_csrf', token ? token.getAttribute('content') : ''], ['id', String(id)]].forEach(function (kv) {
        var i = document.createElement('input'); i.type = 'hidden'; i.name = kv[0]; i.value = kv[1]; f.appendChild(i);
      });
      document.body.appendChild(f);
      f.submit();
    }
    function toast(n) {
      var box = document.querySelector('.toasts');
      if (!box) return;
      var t = document.createElement('button');
      t.type = 'button';
      t.className = 'toast';
      var b = document.createElement('b'); b.textContent = n.title; t.appendChild(b);
      if (n.body) { var s = document.createElement('span'); s.textContent = n.body; t.appendChild(s); }
      t.addEventListener('click', function () { openNote(n.id); });
      box.appendChild(t);
      window.setTimeout(function () { t.classList.add('out'); window.setTimeout(function () { if (t.parentNode) t.parentNode.removeChild(t); }, 400); }, 12000);
    }
    function showBanner() {
      if (banner) return;
      banner = document.createElement('button');
      banner.type = 'button';
      banner.className = 'live-banner';
      banner.textContent = 'มีข้อมูลอัปเดต — กดเพื่อโหลดหน้าใหม่';
      banner.addEventListener('click', function () { window.location.reload(); });
      document.body.appendChild(banner);
    }
    function schedule() {
      window.clearTimeout(timer);
      if (document.visibilityState === 'visible') timer = window.setTimeout(poll, every);
    }
    function poll() {
      window.fetch(base + '&page=' + encodeURIComponent(page) + '&since=' + last, { credentials: 'same-origin', cache: 'no-store', headers: { Accept: 'application/json' } })
        .then(function (r) {
          if (r.status === 401) { window.location.reload(); throw new Error('auth'); }
          if (!r.ok) throw new Error('http ' + r.status);
          return r.json();
        })
        .then(function (d) {
          setBell(d.unread || 0);
          var fresh = d.last > last ? (d.notes || []) : [];
          if (d.last > last) last = d.last;
          if (d.fp && fp && d.fp !== fp && !busy()) {
            // โหลดหน้าใหม่ — เก็บแจ้งเตือนไว้แสดงต่อหลังโหลดเสร็จ (ไม่ให้หายไปก่อนเห็น)
            try { window.sessionStorage.setItem('live-toasts', JSON.stringify(fresh)); } catch (e) { /* ไม่มี storage */ }
            passiveReload();
            return;
          }
          fresh.forEach(toast);
          if (d.fp && fp && d.fp !== fp) showBanner();
          if (d.fp) fp = d.fp;
        })
        .catch(function () { /* เน็ตหลุดชั่วคราว — ลองใหม่รอบหน้า */ })
        .then(schedule);
    }
    document.addEventListener('visibilitychange', function () {
      if (document.visibilityState === 'visible') poll(); else window.clearTimeout(timer);
    });
    try {
      var kept = JSON.parse(window.sessionStorage.getItem('live-toasts') || '[]');
      window.sessionStorage.removeItem('live-toasts');
      kept.forEach(toast);
    } catch (e) { /* ไม่มี storage */ }
    schedule();
  })();


  // ---------------------------------------------------------------- Cost sheet: เพิ่มแถว + คำนวณยอดรวมระหว่างพิมพ์ (ตัวเลขจริงคำนวณที่ server ตอนบันทึก)
  function parseNum(v) {
    var s = String(v || '').replace(/[,\s฿]/g, '');
    if (s === '') return null;
    var n = parseFloat(s);
    return isNaN(n) ? null : n;
  }
  function fmt(n) {
    return n === null ? '—' : n.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
  }
  function sumOrNull(arr) {
    var vals = arr.filter(function (x) { return x !== null; });
    return vals.length ? vals.reduce(function (a, b) { return a + b; }, 0) : null;
  }
  var costForm = document.getElementById('costform');
  function costRecalc() {
    if (!costForm) return;
    var out = function (key, val) { var el = costForm.querySelector('[data-out="' + key + '"]'); if (el) el.textContent = fmt(val); };
    var tot = { est: {}, real: {} };
    ['est', 'real'].forEach(function (side) {
      tot[side].buy = sumOrNull(Array.prototype.map.call(costForm.querySelectorAll('[data-sum="buy-' + side + '"]'), function (i) { return parseNum(i.value); }));
      out('buy-' + side, tot[side].buy);
    });
    costForm.querySelectorAll('tbody[data-section]').forEach(function (tb) {
      var sec = tb.getAttribute('data-section');
      var hasQty = tb.getAttribute('data-qty') === '1';
      var est = [], real = [];
      tb.querySelectorAll('tr[data-row]').forEach(function (tr) {
        var name = tr.querySelector('input[name$="[name]"]');
        if (name && name.value.trim() === '') { var c = tr.querySelector('[data-line]'); if (c) c.textContent = ''; return; }
        var unit = parseNum((tr.querySelector('[data-unit]') || {}).value);
        var line = unit;
        if (hasQty && unit !== null) { var q = parseNum((tr.querySelector('input.qty') || {}).value); line = unit * (q === null ? 1 : q); }
        var cell = tr.querySelector('[data-line]');
        if (cell) cell.textContent = line === null ? '' : fmt(line);
        est.push(line);
        real.push(parseNum((tr.querySelector('[data-real]') || {}).value));
      });
      tot.est[sec] = sumOrNull(est);
      tot.real[sec] = sumOrNull(real);
      out(sec + '-est', tot.est[sec]);
      out(sec + '-real', tot.real[sec]);
    });
    var vat = parseFloat(costForm.getAttribute('data-vat')) || 0;
    var marginEst = parseNum((costForm.querySelector('[data-margin="est"]') || {}).value);
    ['est', 'real'].forEach(function (side) {
      ['labor', 'other'].forEach(function (k) {
        var inp = costForm.querySelector('[data-row-' + side + '="' + k + '"]');
        tot[side][k] = inp ? parseNum(inp.value) : null;
      });
      ['buy', 'acc', 'part', 'refurb'].forEach(function (k) { out('sum-' + k + '-' + side, tot[side][k]); });
      var total = sumOrNull(['buy', 'acc', 'part', 'refurb', 'labor', 'other'].map(function (k) { return tot[side][k] === undefined ? null : tot[side][k]; }));
      var margin = parseNum((costForm.querySelector('[data-margin="' + side + '"]') || {}).value);
      if (side === 'real' && margin === null) margin = marginEst;
      var price = total === null ? null : total * (1 + (margin || 0) / 100);
      out('total-' + side, total);
      out('price-' + side, price);
      out('vat-' + side, price === null ? null : price * vat / 100);
      out('pricevat-' + side, price === null ? null : price * (1 + vat / 100));
    });
  }
  if (costForm) costForm.addEventListener('input', costRecalc);
  if (document.querySelector('[data-add-row]')) {
    document.addEventListener('click', function (ev) {
      var b = ev.target.closest && ev.target.closest('[data-add-row]');
      if (!b) return;
      var tb = document.getElementById(b.getAttribute('data-add-row'));
      if (!tb) return;
      var rows = tb.querySelectorAll('tr[data-row]');
      var last = rows[rows.length - 1];
      var clone = last.cloneNode(true);
      var idx = rows.length;
      clone.querySelectorAll('input').forEach(function (inp) {
        inp.name = inp.name.replace(/\]\[\d+\]\[/, '][' + idx + '][');
        if (inp.type === 'hidden' && /\[id\]$/.test(inp.name)) { inp.parentNode.removeChild(inp); return; }
        if (inp.type === 'radio' || inp.type === 'checkbox') inp.checked = false; else inp.value = '';
      });
      var seq = clone.querySelector('.seq');
      if (seq) seq.firstChild.nodeValue = String(idx + 1);
      var line = clone.querySelector('[data-line]');
      if (line) line.textContent = '';
      tb.appendChild(clone);
      var first = clone.querySelector('input[name$="[name]"]');
      if (first) first.focus();
    });
  }

  // 2.12: แผ่นค้นหา (ปุ่มค้นหากลางแถบล่าง) — แตะหมวดหลังพิมพ์ = เปิดรายการพร้อมคำค้น
  var sheet = document.getElementById('search-sheet');
  if (sheet) {
    var sInput = sheet.querySelector('[data-search-input]');
    var openSheet = function () {
      sheet.hidden = false;
      document.documentElement.classList.add('sheet-open');
      setTimeout(function () { if (sInput) sInput.focus(); }, 30);
    };
    var closeSheet = function () { sheet.hidden = true; document.documentElement.classList.remove('sheet-open'); };
    document.addEventListener('click', function (ev) {
      var o = ev.target.closest && ev.target.closest('[data-search-open]');
      if (o && window.matchMedia('(max-width: 900px)').matches) { ev.preventDefault(); openSheet(); return; }
      if (ev.target.closest && ev.target.closest('[data-search-close]')) { ev.preventDefault(); closeSheet(); return; }
      var chip = ev.target.closest && ev.target.closest('[data-search-chip]');
      if (chip && sInput && sInput.value.trim() !== '') {
        ev.preventDefault();
        var u = new URL(chip.href, window.location.href);
        u.searchParams.set('q', sInput.value.trim());
        window.location.href = u.toString();
      }
    });
    document.addEventListener('keydown', function (ev) { if (ev.key === 'Escape' && !sheet.hidden) closeSheet(); });
  }

  // ปุ่มพิมพ์
  document.querySelectorAll('[data-print]').forEach(function (b) {
    b.addEventListener('click', function (ev) { ev.preventDefault(); window.print(); });
  });

  // ---------------------------------------------------------------- 2.5: ใช้งานง่ายขึ้น
  // กดที่แถวในตารางเพื่อเปิดรายการ (ยกเว้นกดลิงก์ / ปุ่ม / ช่องกรอก หรือกำลังลากเลือกข้อความ)
  document.addEventListener('click', function (ev) {
    var tr = ev.target.closest && ev.target.closest('tr[data-href]');
    if (!tr || ev.target.closest('a, button, input, select, textarea, label, form')) return;
    // แตะโดนขอบปุ่มในช่องที่มีปุ่ม (เช่น PDF / ยกเลิก) บนจอสัมผัส — ไม่ต้องเปิดรายการ
    var td = ev.target.closest('td');
    if (td && td.querySelector('a.btn, button, form')) return;
    if (window.getSelection && String(window.getSelection()).length) return;
    if (ev.ctrlKey || ev.metaKey) { window.open(tr.getAttribute('data-href'), '_blank'); return; }
    window.location.href = tr.getAttribute('data-href');
  });
  // ตัวกรองบนมือถือ: พับเก็บไว้ใต้ปุ่ม "ตัวกรอง"
  document.addEventListener('click', function (ev) {
    var b = ev.target.closest && ev.target.closest('[data-filter-toggle]');
    if (!b) return;
    var f = b.closest('form');
    var open = !f.classList.contains('open');
    f.classList.toggle('open', open);
    b.setAttribute('aria-expanded', open ? 'true' : 'false');
  });
  // ข้อความแจ้งผลสำเร็จ: มีปุ่มปิด และหายเองหลัง 7 วินาที (ข้อความผิดพลาดค้างไว้จนกว่าจะปิด)
  document.querySelectorAll('.content > .flash').forEach(function (fl) {
    var x = document.createElement('button');
    x.type = 'button';
    x.className = 'flash-close';
    x.setAttribute('aria-label', 'ปิด');
    x.textContent = '×';
    x.addEventListener('click', function () { if (fl.parentNode) fl.parentNode.removeChild(fl); });
    fl.appendChild(x);
    if (fl.classList.contains('success') || fl.classList.contains('info')) {
      window.setTimeout(function () {
        fl.classList.add('flash-out');
        window.setTimeout(function () { if (fl.parentNode) fl.parentNode.removeChild(fl); }, 450);
      }, 7000);
    }
  });
  // ---------------------------------------------------------------- 2.6: ต้นทุนเครื่องดึงจาก Cost sheet
  // เลือกงาน Inspect → เติมต้นทุน 3 ช่องจาก Cost sheet และล็อกช่องไว้ (server คำนวณซ้ำตอนบันทึก) · Serial ตรงกับเครื่องใน SURE → เลือกรหัสเครื่องให้
  (function () {
    var form = document.querySelector('#cost-link') && document.querySelector('#cost-link').closest('form');
    if (!form) return;
    var names = ['cost', 'refurb', 'other'];
    function lock(on, vals) {
      names.forEach(function (n) {
        var el = form.querySelector('input[name="' + n + '"]');
        if (!el) return;
        if (vals) el.value = fmtMoney(vals[n], false);
        el.readOnly = on;
        el.classList.toggle('ro', on);
      });
    }
    if (form.querySelector('[data-cost-link-fixed]')) { lock(true); return; }
    var sel = form.querySelector('select[data-cost-link]');
    if (!sel) return;
    sel.addEventListener('change', function () {
      var o = sel.options[sel.selectedIndex];
      if (!o || !o.value) { lock(false); return; }
      lock(true, { cost: o.getAttribute('data-cost'), refurb: o.getAttribute('data-refurb'), other: o.getAttribute('data-other') });
      var dev = o.getAttribute('data-dev'), devSel = form.querySelector('select[name="dev"]');
      if (dev && devSel && !devSel.value && Array.prototype.some.call(devSel.options, function (x) { return x.value === dev; })) {
        devSel.value = dev;
        devSel.dispatchEvent(new Event('change', { bubbles: true }));
      }
    });
  })();

  // ---------------------------------------------------------------- 2.6: แจ้งเตือนบนมือถือ / คอม (Web Push)
  // ลงทะเบียน Service Worker ทุกหน้า · เคยอนุญาตแล้ว → ส่งข้อมูลเครื่องให้เซิร์ฟเวอร์อีกครั้ง (กันกรณีเครื่องเปลี่ยนคนใช้ / เซิร์ฟเวอร์ลบไป)
  (function () {
    var body = document.body, key = body.getAttribute('data-push-key');
    var cards = document.querySelectorAll('[data-push-card]');
    var ios = /iPad|iPhone|iPod/.test(navigator.userAgent) || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);
    var standalone = window.matchMedia('(display-mode: standalone)').matches || navigator.standalone === true;
    var hasPush = 'serviceWorker' in navigator && 'PushManager' in window && 'Notification' in window;
    var csrf = (document.querySelector('meta[name="csrf-token"]') || {}).content || '';
    var regP = null;
    if ('serviceWorker' in navigator && body.getAttribute('data-sw')) {
      regP = navigator.serviceWorker.register(body.getAttribute('data-sw'), { scope: './' }).catch(function () { return null; });
    }
    function b64uToBytes(s) {
      var pad = '='.repeat((4 - s.length % 4) % 4), raw = atob((s + pad).replace(/-/g, '+').replace(/_/g, '/'));
      var out = new Uint8Array(raw.length);
      for (var i = 0; i < raw.length; i++) out[i] = raw.charCodeAt(i);
      return out;
    }
    function bytesToB64u(buf) {
      var b = new Uint8Array(buf), s = '';
      for (var i = 0; i < b.length; i++) s += String.fromCharCode(b[i]);
      return btoa(s).replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '');
    }
    function post(url, data) {
      var f = new URLSearchParams(); f.append('_csrf', csrf);
      Object.keys(data || {}).forEach(function (k) { f.append(k, data[k]); });
      return fetch(url, { method: 'POST', body: f, credentials: 'same-origin', headers: { 'Accept': 'application/json' } })
        .then(function (r) { return r.json().catch(function () { return { ok: false, error: 'เซิร์ฟเวอร์ตอบไม่ถูกต้อง (' + r.status + ')' }; }); });
    }
    function sendSub(sub) {
      var j = sub.toJSON();
      return post(body.getAttribute('data-push-sub'), { endpoint: j.endpoint, p256dh: j.keys.p256dh, auth: j.keys.auth }).then(function (res) {
        if (res && res.ok) { try { localStorage.setItem('sure_push_sync', body.getAttribute('data-push-user') + '|' + j.endpoint + '|' + Date.now()); } catch (e) {} }
        return res;
      });
    }
    // ส่งข้อมูลเครื่องซ้ำเฉพาะเมื่อเปลี่ยนคนใช้ / เปลี่ยนเครื่อง หรือเกิน 6 ชั่วโมง (ไม่ส่งทุกหน้า)
    function syncSub(sub) {
      var last = '';
      try { last = localStorage.getItem('sure_push_sync') || ''; } catch (e) {}
      var p = last.split('|'), fresh = p.length === 3 && p[0] === body.getAttribute('data-push-user') && p[1] === sub.endpoint && Date.now() - parseInt(p[2], 10) < 6 * 3600 * 1000;
      return fresh ? Promise.resolve({ ok: true }) : sendSub(sub);
    }
    function getSub() {
      return (regP || Promise.resolve(null)).then(function (reg) { return reg ? reg.pushManager.getSubscription() : null; });
    }
    function ui(state, msg) {
      cards.forEach(function (c) {
        var compact = c.hasAttribute('data-push-compact');
        var dismissed = false;
        try { dismissed = localStorage.getItem('sure_push_dismiss') === '1'; } catch (e) {}
        c.hidden = compact && (state === 'on' || state === 'denied' || state === 'unsupported' || dismissed);
        c.querySelector('[data-push-status]').textContent = msg;
        c.querySelector('[data-push-on]').hidden = state !== 'off';
        c.querySelector('[data-push-off]').hidden = state !== 'on';
        c.querySelector('[data-push-test-btn]').hidden = state !== 'on';
        c.querySelector('[data-push-ios]').hidden = state !== 'ios';
        c.classList.toggle('is-on', state === 'on');
      });
    }
    function refresh() {
      if (!key) return ui('unsupported', 'เซิร์ฟเวอร์ยังไม่พร้อมส่งแจ้งเตือน');
      if (ios && !standalone && !hasPush) return ui('ios', 'บน iPhone / iPad ต้องเพิ่มแอปไว้ที่หน้าจอโฮมก่อน');
      if (!hasPush) return ui('unsupported', 'เบราว์เซอร์นี้ไม่รองรับการแจ้งเตือน — ใช้ Chrome / Safari / Edge รุ่นใหม่');
      if (Notification.permission === 'denied') return ui('denied', 'เครื่องนี้ปิดการแจ้งเตือนของเว็บไว้ — เปิดได้ที่การตั้งค่าของเบราว์เซอร์ / แอป');
      getSub().then(function (sub) {
        if (sub && Notification.permission === 'granted') {
          ui('on', 'เปิดอยู่ — งานใหม่ / งานใกล้ครบกำหนด / อนุมัติ จะเด้งบนเครื่องนี้');
          syncSub(sub).catch(function () {});
        } else {
          ui('off', 'ยังไม่ได้เปิดบนเครื่องนี้');
        }
      });
    }
    if (cards.length) {
      cards.forEach(function (c) {
        c.querySelector('[data-push-on]').addEventListener('click', function () {
          var btn = this;
          btn.disabled = true;
          Notification.requestPermission().then(function (perm) {
            if (perm !== 'granted') { btn.disabled = false; return refresh(); }
            return regP.then(function (reg) {
              return reg.pushManager.subscribe({ userVisibleOnly: true, applicationServerKey: b64uToBytes(key) });
            }).then(sendSub).then(function (res) {
              btn.disabled = false;
              if (!res.ok) ui('off', res.error || 'เปิดไม่สำเร็จ');
              else refresh();
            });
          }).catch(function (e) { btn.disabled = false; ui('off', 'เปิดไม่สำเร็จ: ' + (e && e.message ? e.message : e)); });
        });
        c.querySelector('[data-push-off]').addEventListener('click', function () {
          getSub().then(function (sub) {
            if (!sub) return refresh();
            var ep = sub.endpoint;
            return sub.unsubscribe().then(function () { return post(body.getAttribute('data-push-unsub'), { endpoint: ep }); }).then(refresh);
          });
        });
        c.querySelector('[data-push-test-btn]').addEventListener('click', function () {
          var st = c.querySelector('[data-push-status]');
          st.textContent = 'กำลังส่ง…';
          post(body.getAttribute('data-push-test')).then(function (res) {
            st.textContent = res.ok ? 'ส่งแล้ว ' + res.sent + ' เครื่อง — ควรเด้งภายในไม่กี่วินาที' : 'ส่งไม่สำเร็จ' + (res.errors && res.errors.length ? ': ' + res.errors.join(', ') : (res.error ? ': ' + res.error : ''));
          });
        });
        var d = c.querySelector('[data-push-dismiss]');
        if (d) d.addEventListener('click', function () { try { localStorage.setItem('sure_push_dismiss', '1'); } catch (e) {} c.hidden = true; });
      });
      refresh();
    } else if (key && hasPush && Notification.permission === 'granted') {
      getSub().then(function (sub) { if (sub) syncSub(sub).catch(function () {}); });
    }
    // ตัวเลขบนไอคอนแอป = แจ้งเตือนที่ยังไม่อ่าน
    if ('setAppBadge' in navigator) {
      var cnt = document.querySelector('.bottom-nav .count, .notif-btn .count');
      var n = cnt ? parseInt(cnt.textContent, 10) || 0 : 0;
      (n > 0 ? navigator.setAppBadge(n) : navigator.clearAppBadge()).catch(function () {});
    }
  })();

  // ---------------------------------------------------------------- 2.7.1: ดาวน์โหลดไฟล์บน iPhone / iPad
  // iOS (โดยเฉพาะแอปบนหน้าจอโฮม / เบราว์เซอร์ในแอป LINE) กดลิงก์ดาวน์โหลดแล้วไม่มีอะไรเกิดขึ้น
  // → ดึงไฟล์มาก่อนแล้วเปิดเมนูแชร์ของเครื่อง (บันทึกไปยังไฟล์ / AirDrop / พิมพ์ / ส่ง LINE) · เครื่องที่แชร์ไฟล์ไม่ได้ → เปิดไฟล์ในแท็บใหม่แทน
  (function () {
    var links = document.querySelectorAll('a[data-download]');
    if (!links.length) return;
    var ios = /iPad|iPhone|iPod/.test(navigator.userAgent) || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);
    var standalone = window.matchMedia('(display-mode: standalone)').matches || navigator.standalone === true;
    if (!ios && !standalone) return; // คอม / Android ดาวน์โหลดได้ตามปกติ
    var canShareFiles = false;
    try { canShareFiles = !!(navigator.canShare && typeof File !== 'undefined' && navigator.canShare({ files: [new File(['x'], 'x.pdf', { type: 'application/pdf' })] })); } catch (e) {}
    if (!canShareFiles) {
      links.forEach(function (a) { a.href = a.href.replace(/([?&])dl=1(&|$)/, '$1').replace(/[?&]$/, ''); a.target = '_blank'; a.rel = 'noopener'; });
      return;
    }
    var cache = {};
    function fileName(res) {
      var cd = res.headers.get('Content-Disposition') || '', m = cd.match(/filename\*=UTF-8''([^;]+)/i);
      if (m) { try { return decodeURIComponent(m[1]); } catch (e) {} }
      m = cd.match(/filename="?([^";]+)"?/i);
      return m ? m[1] : 'download';
    }
    function load(a) {
      var url = a.href;
      if (!cache[url]) {
        cache[url] = fetch(url, { credentials: 'same-origin' }).then(function (res) {
          var type = (res.headers.get('Content-Type') || '').split(';')[0].trim();
          if (!res.ok || type === 'text/html') throw new Error('not a file');
          return res.blob().then(function (b) { return new File([b], fileName(res), { type: type || b.type || 'application/octet-stream' }); });
        });
        cache[url].catch(function () { delete cache[url]; });
      }
      return cache[url];
    }
    links.forEach(function (a) {
      a.addEventListener('pointerdown', function () { load(a).catch(function () {}); }, { passive: true }); // เริ่มดึงตั้งแต่นิ้วแตะ
    });
    document.addEventListener('click', function (ev) {
      var a = ev.target.closest && ev.target.closest('a[data-download]');
      if (!a) return;
      ev.preventDefault();
      var label = a.getAttribute('data-label') || a.textContent;
      a.setAttribute('data-label', label);
      a.classList.add('is-loading');
      load(a).then(function (file) {
        a.classList.remove('is-loading');
        return navigator.share({ files: [file] }).then(function () { a.textContent = label; }, function (e) {
          if (e && e.name === 'AbortError') { a.textContent = label; return; } // กดยกเลิกเอง
          // ดึงไฟล์นานจนเครื่องไม่นับว่าเป็นการแตะ → ไฟล์พร้อมแล้ว แตะอีกครั้งเพื่อเปิดเมนูแชร์
          a.textContent = 'ไฟล์พร้อมแล้ว — แตะอีกครั้งเพื่อบันทึก';
        });
      }).catch(function () { a.classList.remove('is-loading'); window.location.href = a.href; });
    });
  })();

  // กด / เพื่อไปที่ช่องค้นหาด้านบน
  document.addEventListener('keydown', function (ev) {
    if (ev.key !== '/' || ev.ctrlKey || ev.metaKey || ev.altKey) return;
    var a = document.activeElement;
    if (a && (/^(INPUT|TEXTAREA|SELECT)$/.test(a.tagName) || a.isContentEditable)) return;
    var s = document.querySelector('.topsearch input[type=search]');
    if (s) { ev.preventDefault(); s.focus(); }
  });
})();
