/* SMS MONSTER — shared UI helpers (drawer, sidebar, toast, copy). */
(function () {
  'use strict';

  function toggleDrawer() {
    var d = document.getElementById('userDrawer');
    var b = document.getElementById('drawerBg');
    if (d) d.classList.toggle('open');
    if (b) b.classList.toggle('open');
    document.body.style.overflow = (d && d.classList.contains('open')) ? 'hidden' : '';
  }

  function closeDrawer() {
    var d = document.getElementById('userDrawer');
    var b = document.getElementById('drawerBg');
    if (d) d.classList.remove('open');
    if (b) b.classList.remove('open');
    document.body.style.overflow = '';
  }

  function toggleSidebar(id) {
    var s = document.getElementById(id);
    var b = document.getElementById('sidebarBg');
    if (s) s.classList.toggle('open');
    if (b) b.classList.toggle('open', !!(s && s.classList.contains('open')));
    document.body.style.overflow = (s && s.classList.contains('open')) ? 'hidden' : '';
  }

  function closeSidebar() {
    document.querySelectorAll('.sidebar.open').forEach(function (s) { s.classList.remove('open'); });
    var b = document.getElementById('sidebarBg');
    if (b) b.classList.remove('open');
    document.body.style.overflow = '';
  }

  var toastTimer = null;
  function showToast(txt) {
    var t = document.getElementById('toastMsg');
    if (!t) return;
    t.textContent = txt;
    t.classList.add('show');
    clearTimeout(toastTimer);
    toastTimer = setTimeout(function () { t.classList.remove('show'); }, 2000);
  }

  function copyText(val, label) {
    function done() { showToast((label || 'Text') + ' copied'); }
    if (navigator.clipboard && navigator.clipboard.writeText) {
      navigator.clipboard.writeText(String(val)).then(done).catch(function () { fallbackCopy(val, done); });
    } else {
      fallbackCopy(val, done);
    }
  }

  function fallbackCopy(val, done) {
    var ta = document.createElement('textarea');
    ta.value = String(val);
    ta.setAttribute('readonly', '');
    ta.style.position = 'fixed';
    ta.style.opacity = '0';
    document.body.appendChild(ta);
    ta.select();
    try { document.execCommand('copy'); done(); } catch (e) { /* clipboard unavailable */ }
    document.body.removeChild(ta);
  }

  /* Background theme: 'light' = white (default), 'dark' = navy.
     Clicking the dashboard theme button flips it instantly, stores a
     1-year cookie, and saves the choice to the logged-in account. */
  function toggleTheme() {
    var html = document.documentElement;
    var next = html.getAttribute('data-bs-theme') === 'dark' ? 'light' : 'dark';
    html.setAttribute('data-bs-theme', next);
    document.querySelectorAll('.theme-label').forEach(function (el) {
      el.textContent = next === 'dark' ? 'Dark' : 'White';
    });
    var base = window.APP_BASE_PATH || '';
    document.cookie = 'sms_theme=' + next + '; path=' + (base === '' ? '/' : base + '/') + '; max-age=31536000; SameSite=Lax';
    var meta = document.querySelector('meta[name="csrf-token"]');
    if (meta) {
      var fd = new FormData();
      fd.append('_csrf', meta.getAttribute('content'));
      fd.append('theme', next);
      fetch(base + '/api/theme', { method: 'POST', body: fd }).catch(function () { /* cookie still applies */ });
    }
  }

  document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape') { closeDrawer(); closeSidebar(); }
  });

  window.toggleTheme = toggleTheme;
  window.toggleDrawer = toggleDrawer;
  window.closeDrawer = closeDrawer;
  window.toggleSidebar = toggleSidebar;
  window.closeSidebar = closeSidebar;
  window.showToast = showToast;
  window.copyText = copyText;
})();

/* Professional searchable dropdown for EVERY select in the system:
   click the dropdown button -> small search box inside -> option list.
   The original select stays hidden for form submission. */
(function () {
  'use strict';
  function enhance(select) {
    if (select.dataset.searchableDone) return;
    select.dataset.searchableDone = '1';
    var box = document.createElement('div');
    box.className = 'search-select';
    var btn = document.createElement('button');
    btn.type = 'button';
    btn.className = 'search-select-btn';
    btn.innerHTML = '<span></span>';
    var panel = document.createElement('div');
    panel.className = 'search-select-panel';
    panel.innerHTML = '<input type="search" class="search-select-search" placeholder="Search..." autocomplete="off"><div class="search-select-list"></div>';
    select.parentNode.insertBefore(box, select);
    box.appendChild(btn);
    box.appendChild(panel);
    box.appendChild(select);
    select.style.display = 'none';
    var search = panel.querySelector('.search-select-search');
    var list = panel.querySelector('.search-select-list');
    function label() {
      var opt = select.options[select.selectedIndex];
      btn.querySelector('span').textContent = opt ? opt.textContent : 'Select';
      btn.disabled = select.disabled;
    }
    function render() {
      var q = search.value.trim().toLowerCase();
      var html = '';
      var shown = 0;
      Array.prototype.forEach.call(select.options, function (opt) {
        if (opt.hidden || opt.disabled && opt.value !== '') return;
        if (q !== '' && opt.textContent.toLowerCase().indexOf(q) === -1) return;
        // Default: only first 5 visible, the rest stay hidden until searched.
        if (q === '' && shown >= 5) return;
        shown++;
        html += '<button type="button" class="search-select-item' + (opt.selected ? ' selected' : '') + '" data-value="' + opt.value.replace(/"/g, '&quot;') + '">' + opt.textContent.replace(/</g, '&lt;') + '</button>';
      });
      list.innerHTML = html || '<div class="search-select-empty">Nothing found</div>';
      list.querySelectorAll('.search-select-item').forEach(function (el) {
        el.addEventListener('click', function () {
          select.value = el.getAttribute('data-value');
          box.classList.remove('open');
          label();
          select.dispatchEvent(new Event('change', { bubbles: true }));
        });
      });
    }
    btn.addEventListener('click', function () {
      document.querySelectorAll('.search-select.open').forEach(function (b) { if (b !== box) b.classList.remove('open'); });
      box.classList.toggle('open');
      if (box.classList.contains('open')) { search.value = ''; render(); search.focus(); }
    });
    search.addEventListener('input', render);
    document.addEventListener('click', function (e) { if (!box.contains(e.target)) box.classList.remove('open'); });
    select.addEventListener('change', label);
    new MutationObserver(label).observe(select, { childList: true, attributes: true });
    label();
  }
  function enhanceAll() { document.querySelectorAll('select').forEach(enhance); }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', enhanceAll);
  else enhanceAll();
  new MutationObserver(enhanceAll).observe(document.body, { childList: true, subtree: true });
})();
