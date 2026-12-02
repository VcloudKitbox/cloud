/* Vcloud-Kitbox Books — small, dependency-free helpers */
(function () {
  const $ = (s, el = document) => el.querySelector(s);
  const $$ = (s, el = document) => Array.from(el.querySelectorAll(s));
  const num = v => { const n = parseFloat(String(v).replace(/,/g, '')); return isFinite(n) ? n : 0; };
  const r2 = n => Math.round((n + Number.EPSILON) * 100) / 100;
  const fmt = n => r2(n).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });

  // Renumber name="x[3][y]" indexes so PHP receives a clean array
  function reindex(tbody) {
    $$('tr', tbody).forEach((tr, i) => $$('[name]', tr).forEach(el => { el.name = el.name.replace(/^(\w+)\[\d+\]/, `$1[${i}]`); }));
  }

  document.addEventListener('click', e => {
    const add = e.target.closest('[data-add-row]');
    if (add) {
      const tbody = $(add.dataset.addRow + ' tbody');
      const last = tbody.lastElementChild;
      const row = last.cloneNode(true);
      $$('input, textarea, select', row).forEach(el => {
        if (el.type === 'checkbox') el.checked = el.defaultChecked;
        else if (el.tagName === 'SELECT') el.selectedIndex = Array.from(el.options).findIndex(o => o.defaultSelected) >= 0 ? el.selectedIndex : 0;
        else if (el.dataset.qty !== undefined) el.value = 1;
        else if (el.type !== 'hidden' || el.name.endsWith('[id]')) el.value = '';
      });
      $$('[data-total]', row).forEach(td => td.textContent = '0.00');
      tbody.appendChild(row);
      reindex(tbody);
      const first = $('input:not([type=hidden]), textarea', row); if (first) first.focus();
      document.dispatchEvent(new Event('gb:recalc'));
    }
    const rm = e.target.closest('[data-remove-row]');
    if (rm) {
      const tbody = rm.closest('tbody');
      if (tbody.children.length > 1) { rm.closest('tr').remove(); reindex(tbody); document.dispatchEvent(new Event('gb:recalc')); }
    }
    const all = e.target.closest('[data-check-all]');
    if (all) $$(all.dataset.checkAll).forEach(cb => { if (!cb.disabled) { cb.checked = all.checked; cb.dispatchEvent(new Event('change', { bubbles: true })); } });
    const cp = e.target.closest('[data-copy]');
    if (cp) { navigator.clipboard.writeText(cp.dataset.copy); cp.textContent = 'Copied'; }
  });

  const GB = window.GB = {};

  GB.docForm = function () {
    const form = $('#docform'), lines = $('#lines tbody');
    const products = window.GB_PRODUCTS || {};
    const party = $('#party'), currency = $('#currency'), rate = $('#rate'), date = $('#date');

    function recalc() {
      const inc = $('#taxinc').checked;
      let net = 0; const byRate = {};
      $$('tr', lines).forEach(tr => {
        const q = num($('[data-qty]', tr).value), c = num($('[data-cost]', tr).value), d = num($('[data-disc]', tr).value);
        const tax = $('[data-tax]', tr), tr_ = tax ? num(tax.selectedOptions[0]?.dataset.rate) : 0;
        let lt = r2(q * c * (1 - d / 100));
        $('[data-total]', tr).textContent = fmt(lt);
        if (inc && tr_ > 0) lt = r2(lt / (1 + tr_ / 100));
        net += lt; byRate[tr_] = (byRate[tr_] || 0) + lt;
      });
      const disc = num($('#discount').value), factor = net > 0 ? Math.max(0, net - disc) / net : 1;
      let tax = 0; for (const k in byRate) tax += r2(byRate[k] * factor * num(k) / 100);
      const sub = r2(net - disc), cur = currency.value;
      const set = (k, v) => $(`[data-t="${k}"]`).textContent = fmt(v) + (k === 'total' ? ' ' + cur : '');
      set('net', net); set('disc', disc); set('sub', sub); set('tax', tax); set('total', sub + tax);
    }
    form.addEventListener('input', recalc);
    form.addEventListener('change', recalc);
    document.addEventListener('gb:recalc', recalc);

    // Product picked → fill description, price, tax, account
    lines.addEventListener('change', e => {
      if (e.target.dataset.product === undefined) return;
      const p = products[e.target.value]; if (!p) return;
      const tr = e.target.closest('tr');
      const desc = $('textarea', tr); if (!desc.value) desc.value = p.notes || '';
      const cost = $('[data-cost]', tr);
      if (!cost.value) cost.value = window.GB_PARTY_KIND === 'vendor' ? (p.cost || '') : (p.price || '');
      if (p.tax_rate_id) $('[data-tax]', tr).value = p.tax_rate_id;
      const acc = $('select[name$="[account_id]"]', tr); if (acc && p.expense_account_id) acc.value = p.expense_account_id;
      recalc();
    });

    // Client/vendor picked → currency and due date from their defaults
    party.addEventListener('change', () => {
      const o = party.selectedOptions[0]; if (!o || !o.value) return;
      // keep the chosen currency when this customer/vendor trades in it; otherwise switch to their primary currency
      const list = (o.dataset.currencies || o.dataset.currency || '').split(',').filter(Boolean);
      if (o.dataset.currency && !list.includes(currency.value)) { currency.value = o.dataset.currency; currency.dispatchEvent(new Event('change')); }
      const hint = $('#cur-hint'); if (hint) hint.textContent = list.length > 1 ? 'Trades in ' + list.join(', ') + ' (primary ' + list[0] + ')' : '';
      const due = $('#due');
      if (due && !due.value && date.value && o.dataset.terms) {
        const d = new Date(date.value); d.setDate(d.getDate() + parseInt(o.dataset.terms, 10)); due.value = d.toISOString().slice(0, 10);
      }
    });
    currency.addEventListener('change', () => {
      rate.placeholder = (window.GB_RATES || {})[currency.value] || '';
      rate.disabled = currency.value === 'NGN';
      // pre-tick the bank details meant for this currency on new documents
    });
    rate.disabled = currency.value === 'NGN';
    recalc();
  };

  // Bank import review: running count of selected lines
  GB.review = function () {
    const count = $('#selcount');
    const update = () => { const n = $$('input[name="sel[]"]:checked').length; if (count) count.textContent = n; $$('input[name="sel[]"]').forEach(cb => cb.closest('tr').classList.toggle('rowsel', cb.checked)); };
    document.addEventListener('change', e => { if (e.target.name === 'sel[]') update(); });
    // choosing a category/match ticks the row
    document.addEventListener('change', e => {
      const tr = e.target.closest('tr[data-line]'); if (!tr || e.target.name === 'sel[]') return;
      const cb = $('input[name="sel[]"]', tr); if (cb && !cb.disabled && e.target.value) { cb.checked = true; update(); }
    });
    update();
  };


  // Bank transactions feed: fill pickers, post lines in place, expand a line for Match · Categorise · Transfer
  GB.feed = function (O) {
    const token = () => ($('meta[name="csrf-token"]') || {}).content || ($('input[name="_token"]') || {}).value;
    const fill = (root = document) => $$('select[data-opts]:not([data-filled])', root).forEach(sel => {
      const list = O[sel.dataset.opts] || []; const frag = document.createDocumentFragment();
      for (const [v, t] of list) { const o = new Option(t, v); if (String(v) === String(sel.dataset.val || '')) o.selected = true; frag.appendChild(o); }
      sel.appendChild(frag); sel.dataset.filled = '1';
    });
    const count = () => { const n = $$('input[name="sel[]"]:checked').length; $$('[data-selcount]').forEach(e => e.textContent = n); const bar = $('.bulkbar'); if (bar) bar.hidden = !n;
      $$('input[name="sel[]"]').forEach(cb => cb.closest('tr').classList.toggle('rowsel', cb.checked)); };
    const toast = (msg, bad) => { let t = $('#gb-toast'); if (!t) { t = document.createElement('div'); t.id = 'gb-toast'; document.body.appendChild(t); }
      t.textContent = msg; t.className = bad ? 'bad' : ''; t.style.opacity = 1; clearTimeout(t._h); t._h = setTimeout(() => t.style.opacity = 0, bad ? 6000 : 2600); };
    const url = (k, id) => O[k].replace('__', id);
    const send = (id, body, tr) => {
      tr && tr.classList.add('busy');
      return fetch(url('post', id), { method: 'POST', headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': token() }, body: JSON.stringify(body) })
        .then(r => r.json().then(j => ({ ok: r.ok && j.ok, j }))).then(({ ok, j }) => { tr && tr.classList.remove('busy'); toast(j.message || (ok ? 'Posted.' : 'Could not post.'), !ok); if (ok) done(id); return ok; })
        .catch(() => { tr && tr.classList.remove('busy'); toast('Connection dropped — try again.', true); });
    };
    const done = id => { const tr = $(`tr[data-line="${id}"]`); if (!tr) return; const d = tr.nextElementSibling;
      if (d && d.classList.contains('fd-row')) d.remove(); tr.classList.add('gone'); setTimeout(() => { tr.remove(); count(); }, 250);
      const b = $('.tabs a.on .badge'); if (b) b.textContent = Math.max(0, (parseInt(b.textContent.replace(/,/g, '')) || 1) - 1).toLocaleString(); };
    const rowVals = tr => { const v = {}; $$('[data-f]', tr).forEach(el => { if (el.value) v[el.dataset.f] = el.value; }); return v; };
    const close = tr => { const d = tr.nextElementSibling; if (d && d.classList.contains('fd-row')) { d.remove(); tr.classList.remove('open'); return true; } return false; };
    const open = tr => {
      if (close(tr)) return;
      $$('tr.fd-row').forEach(r => { r.previousElementSibling && r.previousElementSibling.classList.remove('open'); r.remove(); });
      const id = tr.dataset.line, row = document.createElement('tr'); row.className = 'fd-row';
      row.innerHTML = `<td colspan="${tr.children.length}"><div class="fxd muted small">Looking for matches…</div></td>`; tr.after(row); tr.classList.add('open');
      fetch(url('matches', id), { headers: { 'X-Requested-With': 'fetch' } }).then(r => r.text()).then(h => { row.firstElementChild.innerHTML = h; fill(row); });
    };
    document.addEventListener('click', e => {
      const t = e.target;
      if (t.closest('[data-open], [data-open-btn]')) { e.preventDefault(); open(t.closest('tr[data-line]')); return; }
      const fd = t.closest('.fd'); const tr = fd ? fd.closest('tr.fd-row').previousElementSibling : t.closest('tr[data-line]');
      if (t.closest('[data-close]')) { close(tr); return; }
      const seg = t.closest('.seg button'); if (seg) { $$('.seg button', fd).forEach(b => b.classList.toggle('on', b === seg)); $$('[data-pane-body]', fd).forEach(p => p.hidden = p.dataset.paneBody !== seg.dataset.pane); return; }
      if (t.closest('[data-post]')) { const v = rowVals(tr); send(tr.dataset.line, v.category_account_id ? Object.assign({ mode: 'categorise' }, v) : Object.assign({ mode: 'suggested' }, v), tr); return; }
      if (t.closest('[data-go]')) { send(tr.dataset.line, JSON.parse(t.closest('[data-go]').dataset.go), tr); return; }
      if (t.closest('[data-go-match]')) { const r = $('input[type=radio]:checked', fd); if (!r) return toast('Choose what it matches.', true);
        send(tr.dataset.line, { mode: 'match', document_id: r.value, wht_amount: ($(`[data-wht="${r.value}"]`, fd) || {}).value || 0 }, tr); return; }
      if (t.closest('[data-go-cat]')) { const v = rowVals(fd); if (!v.category_account_id && !v.client_id && !v.vendor_id) return toast('Choose a category.', true);
        send(tr.dataset.line, Object.assign({ mode: v.category_account_id ? 'categorise' : 'suggested', rule: $('[data-rule]', fd).checked, rule_text: $('[data-rule-text]', fd).value }, v), tr); return; }
      if (t.closest('[data-go-transfer]')) { send(tr.dataset.line, { mode: 'transfer', to: $('[data-f="to"]', fd).value }, tr); return; }
      if (t.closest('[data-exclude], [data-restore]')) { const k = t.closest('[data-exclude]') ? 'exclude' : 'restore';
        fetch(url(k, tr.dataset.line), { method: 'POST', headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': token() } }).then(r => { if (r.ok) { toast(k === 'exclude' ? 'Excluded.' : 'Back in For review.'); done(tr.dataset.line); } }); return; }
      if (t.matches('input[name="sel[]"], [data-check-all]')) setTimeout(count);
    });
    document.addEventListener('change', e => { if (e.target.name === 'sel[]') count();
      const tr = e.target.closest('tr[data-line]'); if (tr && e.target.dataset.f === 'category_account_id') { const b = $('[data-post]', tr); if (b) b.classList.toggle('p', !!e.target.value); } });
    document.addEventListener('keydown', e => { if (e.target.closest('input, select, textarea') || e.metaKey || e.ctrlKey) return;
      const tr = $('tr.kb-on[data-line]'); if (tr && (e.key === 'p' || e.key === 'P')) { e.preventDefault(); const b = $('[data-post]', tr); if (b) b.click(); } });
    window.addEventListener('hashchange', () => { const m = location.hash.match(/^#line-(\d+)$/); const tr = m && $(`tr[data-line="${m[1]}"]`); if (tr && !tr.classList.contains('open')) open(tr); history.replaceState(null, '', location.pathname + location.search); });
    new MutationObserver(() => fill()).observe(document.body, { childList: true, subtree: true });
    fill(); count();
    document.addEventListener('gb:content', () => { fill(); count(); });   // the list was refreshed by live search
  };

  // Payment form: totals of allocations
  GB.paymentForm = function () {
    const form = $('#payform'); if (!form) return;
    const recalc = () => {
      let alloc = 0; $$('[data-alloc]').forEach(i => alloc += num(i.value) * (i.dataset.credit ? -1 : 1));
      const out = $('#alloc-total'); if (out) out.textContent = fmt(alloc);
      const gross = num($('#amount').value) + ['#wht', '#vatwh', '#ncdf', '#charges'].reduce((s, k) => s + num(($(k) || {}).value || 0), 0);
      const diff = $('#alloc-diff'); if (diff) diff.textContent = fmt(gross - alloc);
    };
    form.addEventListener('input', recalc);
    $$('[data-fill]').forEach(b => b.addEventListener('click', () => { const i = $('#' + b.dataset.fill); i.value = b.dataset.value; auto = false; recalc(); }));
    // spread what was received (plus the deductions) over the open invoices, oldest first, until it runs out;
    // invoices in another currency than the bank are left for you (the rate decides those)
    let auto = false;
    const bankCur = () => { const s = $('#pay-bank'); const o = s && s.selectedOptions && s.selectedOptions[0]; return (o && o.dataset.currency) || ''; };
    const allocate = () => {
      let left = r2(num($('#amount').value) + ['#wht', '#vatwh', '#ncdf', '#charges'].reduce((s, k) => s + num(($(k) || {}).value || 0), 0));
      const cur = bankCur();
      $$('[data-alloc]').forEach(i => {
        if (i.dataset.credit || (cur && i.dataset.currency && i.dataset.currency !== cur)) { i.value = ''; return; }
        const a = r2(Math.min(left, num(i.dataset.balance)));
        i.value = a > 0 ? a : ''; left = r2(left - Math.max(a, 0));
      });
      auto = true; recalc();
    };
    const btn = $('[data-allocate]'); if (btn) btn.addEventListener('click', allocate);
    $$('[data-alloc]').forEach(i => i.addEventListener('input', () => { auto = false; }));
    ['#amount', '#wht', '#vatwh', '#ncdf', '#charges'].forEach(k => { const el = $(k); if (el) el.addEventListener('input', () => { if (auto) allocate(); }); });
    { const s = $('#pay-bank'); if (s) s.addEventListener('change', () => { if (auto) allocate(); }); }
    // a new receipt with an amount and nothing applied yet: allocate it straight away
    if (num(($('#amount') || {}).value) > 0 && !$$('[data-alloc]').some(i => num(i.value) !== 0) && !form.querySelector('[name=_method]')) allocate();
    const whtPct = $('#wht-pct');
    if (whtPct) whtPct.addEventListener('change', () => {
      let base = 0; $$('[data-alloc]').forEach(i => { if (num(i.value) > 0) base += num(i.dataset.subtotal) * num(i.value) / Math.max(num(i.dataset.balance), 0.01); });
      const w = r2(base * num(whtPct.value) / 100); $('#wht').value = w || '';
      net(); recalc();
    });
    // what is being paid, VAT-exclusive and VAT parts
    const parts = () => { let base = 0, vat = 0; $$('[data-alloc]').forEach(i => { const a = num(i.value); if (a > 0) { const share = num(i.dataset.subtotal) / Math.max(num(i.dataset.total), 0.01); base += a * share; vat += a * (1 - share); } }); return { base, vat }; };
    // net received = applied less every deduction (not for statement lines, whose amount is fixed)
    const net = () => { const amt = $('#amount'); if (amt.readOnly) return; const gross = $$('[data-alloc]').reduce((s, i) => s + num(i.value), 0);
      if (gross) amt.value = r2(gross - ['#wht', '#vatwh', '#ncdf', '#charges'].reduce((s, k) => s + num(($(k) || {}).value || 0), 0)); };
    $$('[data-deduct]').forEach(a => a.addEventListener('click', e => {
      e.preventDefault(); const p = parts();
      if (a.dataset.deduct === 'vat') $('#vatwh').value = r2(p.vat) || '';
      else $('#ncdf').value = r2(p.base * num(form.dataset.ncdfRate || 1) / 100) || '';
      net(); recalc();
    }));
    recalc();
  };

  // Exchange-rate fields: show the rate on file for the chosen currency and date (blank field = that rate is used)
  GB.rateFields = function () {
    $$('[data-rate-for]').forEach(input => {
      const label = input.closest('label') || input.parentElement;
      const hint = $('[data-rate-hint]', label);
      const curEl = $(input.dataset.rateFor), dateEl = $(input.dataset.rateDate);
      if (!curEl || !dateEl) return;
      const currency = () => { const o = curEl.selectedOptions && curEl.selectedOptions[0]; return (o && o.dataset.currency) || curEl.value; };
      let seq = 0;
      const refresh = () => {
        const c = currency(), d = dateEl.value, mine = ++seq;
        input.disabled = c === 'NGN';
        if (c === 'NGN') { if (hint) hint.textContent = 'Naira, no conversion.'; return; }
        fetch(`${window.GB_BASE || ''}/rates/lookup?currency=${encodeURIComponent(c)}&date=${encodeURIComponent(d)}`, { headers: { Accept: 'application/json' } })
          .then(r => r.json()).then(j => {
            if (mine !== seq) return;
            if (j.rate) {
              input.placeholder = j.rate;
              if (hint) hint.textContent = `Blank = ₦${Number(j.rate).toLocaleString('en-US', { maximumFractionDigits: 4 })} per ${c} (${j.source}, ${j.date_label}). Type a rate to override.`;
            } else {
              input.placeholder = '';
              if (hint) hint.textContent = `No ${c} rate on file for this date — type the rate.`;
            }
          }).catch(() => {});
      };
      curEl.addEventListener('change', refresh); dateEl.addEventListener('change', refresh); refresh();
    });
  };
  document.addEventListener('DOMContentLoaded', () => GB.rateFields());
})();

/* Keyboard: / search · N new invoice · J/K move through table rows · Enter open · E edit · X tick · ⌘S / Ctrl+S save · Esc close menus */
(function () {
  const typing = el => el && (el.isContentEditable || /^(INPUT|TEXTAREA|SELECT)$/.test(el.tagName));
  let rows = [], at = -1;
  const table = () => document.querySelector('table.t[data-kb]') || Array.from(document.querySelectorAll('.content table.t')).find(t => t.tBodies[0] && t.tBodies[0].querySelector('tr a[href]'));
  function collect() { const t = table(); rows = t ? Array.from(t.querySelectorAll('tbody tr')).filter(r => r.querySelector('a[href]') && !r.hidden) : []; }
  function move(d) {
    collect(); if (!rows.length) return;
    if (rows[at]) rows[at].classList.remove('kb-on');
    at = Math.max(0, Math.min(rows.length - 1, at < 0 ? 0 : at + d));
    rows[at].classList.add('kb-on'); rows[at].scrollIntoView({ block: 'nearest' });
  }
  document.addEventListener('keydown', e => {
    if (e.key === 'Escape') { document.querySelectorAll('details.newmenu[open]').forEach(d => d.removeAttribute('open')); if (typing(e.target)) e.target.blur(); return; }
    if ((e.metaKey || e.ctrlKey) && e.key.toLowerCase() === 's') {
      const f = document.querySelector('form[data-save]') || (e.target.form && e.target.form.method === 'post' ? e.target.form : null);
      if (f) { e.preventDefault(); f.requestSubmit ? f.requestSubmit() : f.submit(); }
      return;
    }
    if (e.metaKey || e.ctrlKey || e.altKey || typing(e.target)) return;
    const k = e.key;
    if (k === '/') { const s = document.getElementById('gsearch'); if (s) { e.preventDefault(); s.focus(); s.select(); } }
    else if (k === 'n' || k === 'N') { const a = document.querySelector('[data-key="n"]'); if (a) { e.preventDefault(); location.href = a.href; } }
    else if (k === 'j') { e.preventDefault(); move(1); }
    else if (k === 'k') { e.preventDefault(); move(-1); }
    else if (rows[at] && k === 'Enter') { const a = rows[at].querySelector('a[href]'); if (a) { e.preventDefault(); location.href = a.href; } }
    else if (rows[at] && (k === 'e' || k === 'E')) { const a = rows[at].querySelector('td.ed a, a[data-edit]'), u = rows[at].dataset.edit || (a && a.href); if (u) { e.preventDefault(); location.href = u; } }
    else if (rows[at] && (k === 'x' || k === 'X')) { const c = rows[at].querySelector('input[type=checkbox]'); if (c) { e.preventDefault(); c.click(); } }
  });
  document.addEventListener('click', e => { document.querySelectorAll('details.newmenu[open]').forEach(d => { if (!d.contains(e.target)) d.removeAttribute('open'); }); });
})();

/* Live filtering: list pages refresh as you type in their search box (forms marked data-live, and every list filter's search field). */
(function () {
  let timer, ctl;
  const formFor = el => el && el.form && el.form.method.toLowerCase() === 'get' && (el.form.hasAttribute('data-live') || el.form.classList.contains('filters')) ? el.form : null;
  function run(form, focusName) {
    const url = new URL(form.action || location.href, location.href);
    url.search = new URLSearchParams(new FormData(form)).toString();
    const cur = new URL(location.href);   // keep the column the list is sorted by
    ['sort_by', 'sort_dir'].forEach(k => { if (cur.searchParams.has(k) && !url.searchParams.has(k)) url.searchParams.set(k, cur.searchParams.get(k)); });
    if (ctl) ctl.abort(); ctl = new AbortController();
    fetch(url, { signal: ctl.signal, headers: { 'X-Requested-With': 'fetch' } }).then(r => r.ok ? r.text() : Promise.reject()).then(html => {
      const doc = new DOMParser().parseFromString(html, 'text/html');
      const next = doc.querySelector('.content'), cur = document.querySelector('.content');
      if (!next || !cur) return;
      const active = document.activeElement, pos = active && active.selectionStart;
      cur.innerHTML = next.innerHTML;
      history.replaceState(null, '', url);
      const again = focusName && cur.querySelector(`form [name="${focusName}"]`);
      if (again && active && active.name === focusName) { again.focus(); try { again.setSelectionRange(pos, pos); } catch (e) {} }
      window.dispatchEvent(new Event('resize'));          // re-fit wide tables
      document.dispatchEvent(new Event('gb:content'));    // pages that fill their own lists (bank feed) refill them
    }).catch(() => {});
  }
  document.addEventListener('input', e => {
    const el = e.target, form = formFor(el);
    if (!form || !(el.type === 'search' || el.name === 'q')) return;
    clearTimeout(timer); timer = setTimeout(() => run(form, el.name), 250);
  });
  document.addEventListener('change', e => {
    const el = e.target, form = formFor(el);
    if (form && form.hasAttribute('data-live') && (el.type === 'checkbox' || el.tagName === 'SELECT')) run(form, null);
  });
})();

/* Rows that open their record: click anywhere on the row (links, buttons and fields inside keep their own click); Ctrl/⌘ or middle click opens a new tab. */
(function () {
  function go(e) {
    const tr = e.target.closest('tr[data-href]');
    if (!tr || e.target.closest('a, button, input, select, textarea, label, summary, [data-no-row]')) return;
    if (window.getSelection && String(window.getSelection()).length) return;   // selecting text, not opening
    if (e.button === 1 || e.metaKey || e.ctrlKey) { window.open(tr.dataset.href, '_blank'); return; }
    if (e.button === 0) location.href = tr.dataset.href;
  }
  document.addEventListener('click', go);
  document.addEventListener('auxclick', e => { if (e.button === 1) go(e); });
})();

/* Dynamic island: live status in the top bar — cycles what needs doing, shows saved-messages as a toast, opens into a panel, refreshes every minute. */
(function () {
  const isl = document.getElementById('island'); if (!isl) return;
  document.documentElement.classList.add('island-js');
  const pill = isl.querySelector('.isl-pill'), msg = isl.querySelector('.isl-msg');
  let lines = [], i = 0, hold = 0, timer;
  function collect() {
    lines = Array.from(isl.querySelectorAll('.isl-items a')).map(a => a.textContent.replace('›', '').trim());
    const last = isl.querySelector('.isl-last'); if (last) lines.push(last.lastElementChild.lastChild.textContent.trim());
    isl.querySelectorAll('.isl-rates .rt').forEach(r => lines.push(r.querySelector('b').textContent + ' ' + r.querySelector('span').textContent + (r.querySelector('em') ? ' ' + r.querySelector('em').textContent : '')));
    lines = lines.filter(Boolean); if (!lines.length) lines = ['All caught up'];
  }
  function esc(t) { return String(t).replace(/[&<>"]/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' })[c]); }
  function money(v) { return '₦' + Number(v).toLocaleString('en-NG', { minimumFractionDigits: 2, maximumFractionDigits: 2 }); }
  function showRates(d) {
    const box = isl.querySelector('.isl-rates'); if (!box || !d.rates) return;
    const first = box.querySelector('a'), href = first ? first.getAttribute('href') : '#';
    box.innerHTML = d.rates.map(r => `<a href="${href}" class="rt" title="${r.book ? esc('Books use ' + money(r.book.rate) + ' (rate of ' + r.book.date + ')') : ''}"><b>${esc(r.cur)}</b><span>${money(r.rate)}</span>${r.change === null ? '' : `<em class="${r.change > 0 ? 'up' : (r.change < 0 ? 'down' : '')}">${r.change > 0 ? '▲' : (r.change < 0 ? '▼' : '•')} ${Math.abs(r.change).toFixed(2)}%</em>`}</a>`).join('');
    const at = isl.querySelector('[data-rates-at]'); if (at) { at.textContent = d.rates_at ? 'Live · ' + d.rates_at : 'Rates on file'; at.classList.toggle('on', !!d.rates_at); }
    const fx = document.querySelector('[data-fx]');
    if (fx) {
      const href = fx.dataset.href;
      fx.innerHTML = d.rates.map(r => `<${href ? `a href="${href}"` : 'div'} class="fxt"><span class="fc">${esc(r.cur)}${r.change === null ? '' : `<em class="fxd ${r.change > 0 ? 'up' : (r.change < 0 ? 'down' : '')}">${r.change > 0 ? '▲' : (r.change < 0 ? '▼' : '•')} ${Math.abs(r.change).toFixed(2)}%</em>`}</span>`
        + `<span class="fv"><small>₦</small>${money(r.rate).slice(1)}</span><span class="fb">${r.book ? 'Books today ' + money(r.book.rate) + ' · ' + esc(r.book.date) : 'No rate on file yet'}</span></${href ? 'a' : 'div'}>`).join('');
      const fat = document.querySelector('[data-fx-at]'); if (fat) { fat.textContent = d.rates_at ? 'Live · ' + d.rates_at : 'Rates on file'; fat.classList.toggle('on', !!d.rates_at); }
    }
  }
  function say(t) { msg.classList.add('swap'); setTimeout(() => { msg.textContent = t; msg.classList.remove('swap'); }, 220); }
  function tick() { if (hold > Date.now() || isl.classList.contains('open') || lines.length < 2) return; i = (i + 1) % lines.length; say(lines[i]); }
  function toast(t) { hold = Date.now() + 5000; isl.classList.add('toast'); say(t); setTimeout(() => { isl.classList.remove('toast'); say(lines[i] || ''); }, 5000); }
  function open(on) { isl.classList.toggle('open', on); pill.setAttribute('aria-expanded', on ? 'true' : 'false'); }
  pill.addEventListener('click', e => { e.stopPropagation(); open(!isl.classList.contains('open')); });
  document.addEventListener('click', e => { if (!isl.contains(e.target)) open(false); });
  document.addEventListener('keydown', e => { if (e.key === 'Escape') open(false); });
  collect(); timer = setInterval(tick, 4200);
  if (isl.dataset.toast) setTimeout(() => toast('✓ ' + isl.dataset.toast), 300);
  // refresh: counts, and a toast when new money has come in
  const src = isl.dataset.src;
  function refresh() {
    if (!src || !window.fetch || document.hidden) return;
    fetch(src, { headers: { Accept: 'application/json' }, credentials: 'same-origin' }).then(r => r.ok ? r.json() : null).then(d => {
      if (!d) return;
      isl.dataset.state = d.state;
      const box = isl.querySelector('.isl-items');
      if (d.items_html !== undefined) box.innerHTML = d.items_html;
      const n = isl.querySelector('.isl-n'); if (n) n.textContent = d.items.length;
      showRates(d);
      if (d.last && String(d.last.id) !== isl.dataset.last) { isl.dataset.last = d.last.id; collect(); toast('Payment received · ' + d.last.text); }
      else collect();
    }).catch(() => {});
  }
  if (isl.dataset.live === '0') setTimeout(refresh, 1200);   // no live rates cached yet: fetch them now, without holding up the page
  setInterval(refresh, 60000);
})();

// Long drop-downs (accounts, clients, vendors…): a search box on top. The real <select> keeps the value, so forms,
// change handlers and the keyboard work as before; touch screens keep the phone's own picker.
(function () {
  if (window.matchMedia && matchMedia('(pointer: coarse)').matches) return;
  const MIN = 12;
  let pop, input, list, sel, items = [], hi = 0;
  const norm = s => s.toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, '');
  function build() {
    pop = document.createElement('div'); pop.className = 'pick'; pop.hidden = true;
    pop.innerHTML = '<input type="search" placeholder="Search…" aria-label="Search the list" autocomplete="off"><ul role="listbox"></ul>';
    document.body.appendChild(pop);
    input = pop.querySelector('input'); list = pop.querySelector('ul');
    input.addEventListener('input', render);
    input.addEventListener('keydown', e => {
      if (e.key === 'ArrowDown' || e.key === 'ArrowUp') { e.preventDefault(); move(e.key === 'ArrowDown' ? 1 : -1); }
      else if (e.key === 'Enter') { e.preventDefault(); const li = list.children[hi]; if (li && li.dataset.v !== undefined) choose(li.dataset.v); }
      else if (e.key === 'Escape') { e.preventDefault(); close(true); }
      else if (e.key === 'Tab') close(false);
    });
    list.addEventListener('mousedown', e => { const li = e.target.closest('li[data-v]'); if (li) { e.preventDefault(); choose(li.dataset.v); } });
    list.addEventListener('mousemove', e => { const li = e.target.closest('li[data-v]'); if (li) mark([...list.children].indexOf(li)); });
    document.addEventListener('mousedown', e => { if (!pop.hidden && !pop.contains(e.target)) close(false); }, true);
    window.addEventListener('resize', () => close(false));
    document.addEventListener('scroll', e => { if (!pop.hidden && !pop.contains(e.target)) place(); }, true);
  }
  function render() {
    const words = norm(input.value.trim()).split(/\s+/).filter(Boolean);
    const shown = items.filter(o => words.every(w => o.k.includes(w)));
    list.innerHTML = '';
    const frag = document.createDocumentFragment();
    let group = null;
    shown.slice(0, 300).forEach(o => {
      if (o.g && o.g !== group) { group = o.g; const g = document.createElement('li'); g.className = 'grp'; g.textContent = o.g; frag.appendChild(g); }
      const li = document.createElement('li'); li.dataset.v = o.v; li.textContent = o.t; li.setAttribute('role', 'option');
      if (o.v === sel.value) li.className = 'cur';
      frag.appendChild(li);
    });
    if (!shown.length) { const li = document.createElement('li'); li.className = 'none'; li.textContent = 'Nothing matches'; frag.appendChild(li); }
    list.appendChild(frag);
    const cur = [...list.children].findIndex(li => li.classList.contains('cur'));
    mark(words.length || cur < 0 ? [...list.children].findIndex(li => li.dataset.v !== undefined) : cur);
  }
  function mark(i) {
    if (i < 0) return;
    [...list.children].forEach((li, j) => li.classList.toggle('hi', j === i)); hi = i;
    const li = list.children[i]; if (li) { const t = li.offsetTop, b = t + li.offsetHeight; if (t < list.scrollTop) list.scrollTop = t; else if (b > list.scrollTop + list.clientHeight) list.scrollTop = b - list.clientHeight; }
  }
  function move(d) { const lis = [...list.children]; let i = hi; do { i += d; } while (lis[i] && lis[i].dataset.v === undefined); if (lis[i]) mark(i); }
  function place() {
    const r = sel.getBoundingClientRect(), w = Math.max(r.width, 300), h = 340;
    const below = innerHeight - r.bottom > h || r.top < h;
    pop.style.left = Math.max(8, Math.min(r.left, innerWidth - w - 8)) + 'px';
    pop.style.top = (below ? r.bottom + 4 : Math.max(8, r.top - h - 4)) + 'px';
    pop.style.width = w + 'px';
  }
  function open(s, typed) {
    if (!pop) build();
    sel = s;
    items = [...s.options].map(o => ({ v: o.value, t: o.text, g: o.parentElement.tagName === 'OPTGROUP' ? o.parentElement.label : null, k: norm(o.text + ' ' + (o.parentElement.label || '')) }));
    input.value = typed || ''; pop.hidden = false; place(); render(); input.focus();
  }
  function close(refocus) { if (!pop || pop.hidden) return; pop.hidden = true; if (refocus && sel) sel.focus(); }
  function choose(v) {
    if (sel.value !== v) { sel.value = v; sel.dispatchEvent(new Event('input', { bubbles: true })); sel.dispatchEvent(new Event('change', { bubbles: true })); }
    close(true);
  }
  const long = s => s.tagName === 'SELECT' && !s.multiple && !s.disabled && s.size <= 1 && !s.dataset.noSearch && s.options.length >= MIN;
  document.addEventListener('mousedown', e => {
    const s = e.target.closest && e.target.closest('select');
    if (!s || e.button !== 0) return;
    if (!long(s)) return;
    e.preventDefault(); s.focus(); open(s);
  });
  document.addEventListener('keydown', e => {
    const s = e.target;
    if (!long(s) || e.ctrlKey || e.metaKey || e.altKey) return;
    if (e.key === 'Enter' || e.key === ' ' || e.key === 'F4' || (e.key === 'ArrowDown' && e.altKey)) { e.preventDefault(); open(s); }
    else if (e.key.length === 1) { e.preventDefault(); open(s, e.key); }
  });
})();

// Refresh button: reload the page where it is (scroll kept by the browser); R does the same when not typing.
(function () {
  const b = document.getElementById('gb-refresh'); if (!b) return;
  const go = () => { b.classList.add('busy'); b.disabled = true; location.reload(); };
  b.addEventListener('click', go);
  document.addEventListener('keydown', e => {
    if (e.key !== 'r' || e.ctrlKey || e.metaKey || e.altKey || e.repeat) return;
    const t = e.target; if (t.isContentEditable || /^(INPUT|TEXTAREA|SELECT)$/.test(t.tagName)) return;
    e.preventDefault(); go();
  });
})();

/* Column sizing for every list table: short columns (numbers, dates, amounts, status, currency, email, phone) take
   only the width they need, and one main column (Name, Description, Narration…) takes the rest and wraps.
   A table can opt out with data-cols="manual", or choose its main column with class="grow" on the header. */
(function () {
    var MAIN = /^(name|description|narration|details|particulars|memo|item|items|party|client|vendor|payee|subject|document|title|account|what)/i;
    function size(t) {
        if (t.dataset.cols === 'manual' || t.dataset.sized || !t.tHead || !t.tBodies.length) return;
        if (t.querySelector('tbody input:not([type=checkbox]):not([type=hidden]):not([type=radio]), tbody select, tbody textarea')) return;   // entry grids keep their own widths
        var head = t.tHead.rows[t.tHead.rows.length - 1]; if (!head) return;
        var ths = Array.prototype.slice.call(head.cells), n = ths.length;
        if (n < 3 || ths.some(function (th) { return th.colSpan > 1; })) return;
        var rows = Array.prototype.slice.call(t.tBodies[0].rows).filter(function (r) { return r.cells.length === n; });
        if (!rows.length) return;
        var longest = ths.map(function (th, i) {
            return rows.reduce(function (m, r) { var x = (r.cells[i].innerText || '').split('\n').reduce(function (a, l) { return Math.max(a, l.trim().length); }, 0); return Math.max(m, x); }, 0);
        });
        var grow = ths.findIndex(function (th) { return th.classList.contains('grow'); });
        if (grow < 0) grow = ths.findIndex(function (th) { return MAIN.test((th.innerText || '').trim()); });
        if (grow < 0) grow = longest.indexOf(Math.max.apply(null, longest));
        ths.forEach(function (th, i) {
            if (i === grow || th.classList.contains('go-col')) return;
            if (longest[i] > 42) return;                        // long free text: left to wrap
            th.classList.add('fit');
            rows.forEach(function (r) { r.cells[i].classList.add('fit'); });
        });
        ths[grow].classList.add('fill');
        t.dataset.sized = '1';
    }
    function all(root) { (root.querySelectorAll ? root : document).querySelectorAll('table.t').forEach(size); }
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', function () { all(document); }); else all(document);
    new MutationObserver(function (ms) { ms.forEach(function (m) { m.addedNodes.forEach(function (nd) { if (nd.nodeType === 1) { if (nd.matches && nd.matches('table.t')) size(nd); else all(nd); } }); }); })
        .observe(document.body, { childList: true, subtree: true });
    window.gbSizeTables = all;
})();

/* File preview: any link with data-preview opens the file (PDF or image) in a viewer over the page.
   Ctrl/⌘-click still opens it in a new tab; Esc or the backdrop closes it. */
(function () {
  let box;
  function close() { if (box) { box.remove(); box = null; document.body.style.overflow = ''; } }
  function open(url, title) {
    close();
    box = document.createElement('div');
    box.className = 'pv';
    box.innerHTML = '<div class="pv-card" role="dialog" aria-modal="true"><div class="pv-head"><b></b><span style="flex:1"></span>'
      + '<a class="btn s" target="_blank" rel="noopener">Open in New Tab</a> <a class="btn s pv-dl">Download</a> <button type="button" class="btn s pv-x" aria-label="Close">✕</button></div>'
      + '<div class="pv-body"><div class="pv-wait">Loading…</div></div></div>';
    box.querySelector('b').textContent = title || 'Preview';
    box.querySelector('a[target]').href = url;
    box.querySelector('.pv-dl').href = url + (url.includes('?') ? '&' : '?') + 'download=1';
    box.addEventListener('click', e => { if (e.target === box || e.target.closest('.pv-x')) close(); });
    document.body.appendChild(box); document.body.style.overflow = 'hidden';
    const body = box.querySelector('.pv-body');
    fetch(url, { method: 'HEAD', credentials: 'same-origin' }).then(r => {
      const type = r.headers.get('Content-Type') || '';
      body.innerHTML = '';
      if (!r.ok) { body.innerHTML = '<div class="pv-wait">The file could not be opened.</div>'; return; }
      if (type.startsWith('image/')) { const img = new Image(); img.src = url; img.alt = title || 'Receipt'; body.appendChild(img); }
      else { const f = document.createElement('iframe'); f.src = url; f.title = title || 'Preview'; body.appendChild(f); }
    }).catch(() => { body.innerHTML = '<div class="pv-wait">The file could not be opened.</div>'; });
  }
  document.addEventListener('click', e => {
    const a = e.target.closest('a[data-preview]');
    if (!a || e.metaKey || e.ctrlKey || e.shiftKey || e.button !== 0) return;
    e.preventDefault(); e.stopPropagation();
    open(a.dataset.preview, a.dataset.previewTitle);
  });
  document.addEventListener('keydown', e => { if (e.key === 'Escape') close(); });
})();

/* The back link at the top of a page returns to the page you came from (a list with its filters, the dashboard, a
   report…), as the browser's Back does. It falls back to its own link when you arrived from elsewhere, opened the page
   in a new tab, or came from this record's own edit or create form (going back there would reopen the form). */
(function () {
  document.addEventListener('click', function (e) {
    const a = e.target.closest('.crumb a');
    if (!a || e.metaKey || e.ctrlKey || e.shiftKey || e.button !== 0) return;
    let ref;
    try { ref = new URL(document.referrer); } catch (_) { return; }
    if (ref.origin !== location.origin || ref.pathname === location.pathname || history.length < 2) return;
    if (/\/(edit|create)$/.test(ref.pathname) || /\/login$/.test(ref.pathname)) return;
    e.preventDefault();
    history.back();
  });
  // name the link after where it goes back to, when that is not the page it points at
  const a = document.querySelector('.crumb a');
  if (!a) return;
  try {
    const ref = new URL(document.referrer), own = new URL(a.href, location.href);
    if (ref.origin === location.origin && ref.pathname !== location.pathname && !/\/(edit|create)$/.test(ref.pathname) && !/\/login$/.test(ref.pathname)
        && (ref.pathname !== own.pathname || ref.search !== own.search)) a.textContent = '‹ Back';
  } catch (_) {}
})();

/* small screens: slide-out menu, and wide tables scroll inside their card instead of widening the page */
(function () {
  const btn = document.getElementById('menu-btn'), scrim = document.getElementById('nav-scrim'), side = document.getElementById('side-nav');
  const set = open => { document.body.classList.toggle('nav-open', open); if (btn) btn.setAttribute('aria-expanded', open ? 'true' : 'false'); };
  if (btn) btn.addEventListener('click', () => set(!document.body.classList.contains('nav-open')));
  if (scrim) scrim.addEventListener('click', () => set(false));
  if (side) side.addEventListener('click', e => { if (e.target.closest('a')) set(false); });
  document.addEventListener('keydown', e => { if (e.key === 'Escape' && document.body.classList.contains('nav-open')) { set(false); if (btn) btn.focus(); } });
  window.matchMedia('(min-width: 901px)').addEventListener('change', e => { if (e.matches) set(false); });

  function fitTables() {
    document.querySelectorAll('table.t').forEach(t => {
      const host = t.parentElement;
      if (!host || host.classList.contains('tw') || !t.offsetParent) return;
      const edge = Math.min(host.getBoundingClientRect().right, document.documentElement.clientWidth);
      if (t.getBoundingClientRect().right <= edge + 1 && t.scrollWidth <= t.clientWidth + 1) return;
      const w = document.createElement('div');
      w.className = 'tw auto';
      host.insertBefore(w, t); w.appendChild(t);
    });
  }
  let tm; const later = () => { clearTimeout(tm); tm = setTimeout(fitTables, 120); };
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', fitTables); else fitTables();
  window.addEventListener('load', fitTables);
  window.addEventListener('resize', later);
  document.addEventListener('toggle', later, true);
  document.addEventListener('click', e => { if (e.target.closest('[role=tab], .tabs a, [data-tab], summary')) later(); });
})();

/* Click a column heading to sort. Lists that run over several pages sort on the server
   (table[data-server-sort] with th[data-sort="key"] → ?sort_by=key&sort_dir=asc|desc);
   every other table sorts its rows in place. Click again to reverse. */
(function () {
  const MON = { jan: 0, feb: 1, mar: 2, apr: 3, may: 4, jun: 5, jul: 6, aug: 7, sep: 8, oct: 9, nov: 10, dec: 11 };
  const CUR = /^(?:NGN|USD|EUR|GBP|₦|\$|€|£)\s*/i;

  function parse(raw) {
    const t = String(raw).replace(/\s+/g, ' ').trim();
    if (!t || /^[—–\-]$/.test(t) || /^none$/i.test(t)) return null;
    let m;
    if ((m = t.match(/^(\d{4})-(\d{2})-(\d{2})/))) return { k: 'd', v: Date.UTC(+m[1], +m[2] - 1, +m[3]) };
    if ((m = t.match(/^(\d{1,2})[ \-]([A-Za-z]{3})[A-Za-z]*,?[ \-](\d{4})/)) && MON[m[2].toLowerCase()] !== undefined) return { k: 'd', v: Date.UTC(+m[3], MON[m[2].toLowerCase()], +m[1]) };
    if ((m = t.match(/^([A-Za-z]{3})[A-Za-z]* (\d{1,2}),? (\d{4})/)) && MON[m[1].toLowerCase()] !== undefined) return { k: 'd', v: Date.UTC(+m[3], MON[m[1].toLowerCase()], +m[2]) };
    if ((m = t.match(/^([A-Za-z]{3})[A-Za-z]* (\d{4})$/)) && MON[m[1].toLowerCase()] !== undefined) return { k: 'd', v: Date.UTC(+m[2], MON[m[1].toLowerCase()], 1) };
    if ((m = t.match(/^(\d{1,2})\/(\d{1,2})\/(\d{4})$/))) return { k: 'd', v: Date.UTC(+m[3], +m[2] - 1, +m[1]) };
    const neg = /^\(.*\)$/.test(t) || /^[\-−–]\s*\S/.test(t) || /^[←→]?\s*-/.test(t);
    const s = t.replace(/^[←→]\s*/, '').replace(/^\(|\)$/g, '').replace(/^[\-−–]\s*/, '').replace(CUR, '').replace(/^[\-−–]\s*/, '');
    if ((m = s.match(/^(\d[\d,]*(?:\.\d+)?)\s*(?:%|[A-Z]{3})?$/))) return { k: 'n', v: (neg ? -1 : 1) * parseFloat(m[1].replace(/,/g, '')) };
    if ((m = s.match(/^(\d[\d,]*\.\d{2})\b/))) return { k: 'n', v: (neg ? -1 : 1) * parseFloat(m[1].replace(/,/g, '')) };   // first of several amounts
    return { k: 't', v: t.toLowerCase() };
  }

  const sortable = th => !th.hasAttribute('data-nosort') && !th.classList.contains('go-col') && th.textContent.trim() !== '' && !th.querySelector('input, button, select');
  const editable = table => Array.from(table.tBodies).some(b => Array.from(b.querySelectorAll('input:not([type=checkbox]):not([type=radio]):not([type=hidden]), select, textarea, [data-remove-row]'))
    .some(el => !el.closest('details, .menu, tr[hidden], dialog')));   // controls tucked in a pop-up menu or hidden edit row don't make it an entry grid
  const section = (tr, width) => tr.cells.length === 1 && (tr.cells[0].colSpan || 1) >= width - 1 && !tr.querySelector('.empty')
    && (tr.cells[0].tagName === 'TH' || tr.cells[0].classList.contains('lbl') || tr.classList.contains('section') || tr.hasAttribute('data-section'));

  function colIndex(th) {   // position allowing for colspans before it
    let i = 0; for (let c = th.parentElement.firstElementChild; c && c !== th; c = c.nextElementSibling) i += c.colSpan || 1; return i;
  }
  function cellAt(tr, idx) {
    let i = 0; for (const c of tr.cells) { if (idx < i + (c.colSpan || 1)) return i === idx ? c : null; i += c.colSpan || 1; } return null;
  }
  function groups(tbody, width) {   // a row plus any detail rows under it (fewer cells, or marked as detail) move together
    const out = [];
    Array.from(tbody.rows).forEach(tr => {
      const span = Array.from(tr.cells).reduce((n, c) => n + (c.colSpan || 1), 0);
      const detail = tr.hasAttribute('data-detail') || tr.classList.contains('detail') || (out.length && tr.cells.length === 1 && span > 1);
      if (detail && out.length) out[out.length - 1].push(tr); else out.push([tr]);
    });
    return out.filter(g => !(g.length === 1 && g[0].cells.length === 1 && (g[0].cells[0].colSpan || 1) >= width - 1 && g[0].querySelector('.empty, td.empty')));
  }

  function sortLocal(table, th) {
    const idx = colIndex(th), dir = th.getAttribute('aria-sort') === 'ascending' ? -1 : 1;
    const width = Array.from(th.parentElement.cells).reduce((n, c) => n + (c.colSpan || 1), 0);
    Array.from(table.tHead.rows[0].cells).forEach(c => c.removeAttribute('aria-sort'));
    th.setAttribute('aria-sort', dir === 1 ? 'ascending' : 'descending');
    Array.from(table.tBodies).forEach(tbody => {
      // headed sections (e.g. Assets / Liabilities) sort within themselves and keep their heading on top
      const rows = Array.from(tbody.rows), parts = [[null, []]];
      rows.forEach(tr => { if (section(tr, width)) parts.push([tr, []]); else parts[parts.length - 1][1].push(tr); });
      parts.forEach(([head, list]) => {
        if (head) tbody.appendChild(head);
        const frag = document.createElement('tbody'); list.forEach(tr => frag.appendChild(tr));
        sortBody(frag);
        Array.from(frag.rows).forEach(tr => tbody.appendChild(tr));
      });
    });
    function sortBody(tbody) {
      const gs = groups(tbody, width); if (gs.length < 2) return;
      const vals = gs.map(g => { const c = cellAt(g[0], idx); return c ? (c.dataset.sort !== undefined ? parse(c.dataset.sort) : parse(c.innerText || c.textContent)) : null; });
      const kinds = vals.filter(Boolean).reduce((a, v) => (a[v.k] = (a[v.k] || 0) + 1, a), {});
      const n = vals.filter(Boolean).length;
      const kind = (kinds.d || 0) >= n * 0.6 ? 'd' : (kinds.n || 0) >= n * 0.6 ? 'n' : 't';
      const key = v => !v ? null : (kind === 't' ? (v.k === 't' ? v.v : String(v.v)) : (v.k === kind ? v.v : null));
      const order = gs.map((g, i) => ({ g, v: key(vals[i]), i }));
      order.sort((a, b) => {
        if (a.v === null && b.v === null) return a.i - b.i;
        if (a.v === null) return 1; if (b.v === null) return -1;
        const r = kind === 't' ? a.v.localeCompare(b.v, undefined, { numeric: true, sensitivity: 'base' }) : a.v - b.v;
        return r ? r * dir : a.i - b.i;
      });
      const empties = Array.from(tbody.rows).filter(tr => !order.some(o => o.g.includes(tr)));
      order.forEach(o => o.g.forEach(tr => tbody.appendChild(tr)));
      empties.forEach(tr => tbody.appendChild(tr));
    }
  }

  function sortServer(th) {
    const u = new URL(location.href), key = th.dataset.sort;
    const dir = u.searchParams.get('sort_by') === key && u.searchParams.get('sort_dir') === 'asc' ? 'desc' : 'asc';
    u.searchParams.set('sort_by', key); u.searchParams.set('sort_dir', dir); u.searchParams.delete('page');
    location.href = u.toString();
  }

  function setup(root) {
    (root || document).querySelectorAll('table.t').forEach(table => {
      if (table.dataset.sortReady || !table.tHead || !table.tHead.rows.length || table.classList.contains('nosort') || table.hasAttribute('data-nosort')) return;
      table.dataset.sortReady = '1';
      const server = table.hasAttribute('data-server-sort');
      if (!server && editable(table)) return;
      const head = table.tHead.rows[table.tHead.rows.length - 1];
      const u = new URL(location.href);
      Array.from(head.cells).forEach(th => {
        if (server ? !th.dataset.sort : !sortable(th)) return;
        th.classList.add('sortable'); th.tabIndex = 0; th.title = th.title || 'Sort by ' + th.textContent.trim().toLowerCase();
        if (server && u.searchParams.get('sort_by') === th.dataset.sort) th.setAttribute('aria-sort', u.searchParams.get('sort_dir') === 'asc' ? 'ascending' : 'descending');
        const go = () => server ? sortServer(th) : sortLocal(table, th);
        th.addEventListener('click', e => { if (e.target.closest('a, input, button, select')) return; go(); });
        th.addEventListener('keydown', e => { if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); go(); } });
      });
    });
  }
  window.GB = window.GB || {}; window.GB.sortTables = setup;
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', () => setup()); else setup();
  if (document.body) new MutationObserver(ms => { if (ms.some(m => Array.from(m.addedNodes).some(n => n.nodeType === 1 && (n.matches?.('table.t') || n.querySelector?.('table.t'))))) setup(); })
    .observe(document.body, { childList: true, subtree: true });
})();

/* Live search.
   1. The search box in the top bar shows matching documents, clients, vendors, payments and expenses as you type
      (arrow keys to move, Enter to open, Esc to close; Enter with nothing picked opens the full results page).
   (A list page's own search box already filters as you type: see "Live filtering" above.) */
(function () {
  const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  const debounce = (fn, ms) => { let t; return (...a) => { clearTimeout(t); t = setTimeout(() => fn(...a), ms); }; };

  // ---- 1. top bar
  const box = document.getElementById('gsearch');
  if (box) {
    const form = box.form;
    form.style.position = 'relative';
    const panel = document.createElement('div');
    panel.className = 'live-results'; panel.id = 'gsearch-results'; panel.setAttribute('role', 'listbox'); panel.hidden = true;
    form.appendChild(panel);
    box.setAttribute('autocomplete', 'off'); box.setAttribute('aria-controls', panel.id); box.setAttribute('aria-expanded', 'false');
    let ctl = null, pick = -1, last = '';
    const links = () => Array.from(panel.querySelectorAll('a.lr-item'));
    const close = () => { panel.hidden = true; box.setAttribute('aria-expanded', 'false'); pick = -1; };
    const mark = i => { const ls = links(); ls.forEach((a, j) => a.classList.toggle('on', j === i)); pick = i; if (ls[i]) ls[i].scrollIntoView({ block: 'nearest' }); };
    const run = debounce(async () => {
      const q = box.value.trim();
      if (q.length < 2) { close(); last = q; return; }
      if (q === last && !panel.hidden) return;
      last = q;
      if (ctl) ctl.abort(); ctl = new AbortController();
      try {
        const r = await fetch(form.action + '?live=1&q=' + encodeURIComponent(q), { headers: { Accept: 'application/json' }, signal: ctl.signal, credentials: 'same-origin' });
        if (!r.ok) return;
        const data = await r.json();
        if (box.value.trim() !== data.q) return;   // typed on since
        panel.innerHTML = data.groups.length
          ? data.groups.map(g => '<div class="lr-group">' + esc(g.label) + '</div>' + g.items.map(i => '<a class="lr-item" role="option" href="' + esc(i.url) + '"><b>' + esc(i.title) + '</b><span>' + esc(i.sub) + '</span></a>').join('')).join('')
            + '<a class="lr-all" href="' + esc(data.all) + '">See all results for “' + esc(data.q) + '” ›</a>'
          : '<div class="lr-none">Nothing matches “' + esc(data.q) + '”.</div>';
        panel.hidden = false; box.setAttribute('aria-expanded', 'true'); pick = -1;
      } catch (e) { if (e.name !== 'AbortError') close(); }
    }, 200);
    box.addEventListener('input', run);
    box.addEventListener('focus', () => { if (box.value.trim().length >= 2 && panel.innerHTML) { panel.hidden = false; box.setAttribute('aria-expanded', 'true'); } });
    box.addEventListener('keydown', e => {
      const ls = links();
      if (e.key === 'ArrowDown' && !panel.hidden) { e.preventDefault(); mark(Math.min(pick + 1, ls.length - 1)); }
      else if (e.key === 'ArrowUp' && !panel.hidden) { e.preventDefault(); mark(Math.max(pick - 1, 0)); }
      else if (e.key === 'Enter' && pick >= 0 && ls[pick]) { e.preventDefault(); location.href = ls[pick].href; }
      else if (e.key === 'Escape') { close(); }
    });
    document.addEventListener('click', e => { if (!form.contains(e.target)) close(); });
  }

})();
