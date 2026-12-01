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

  document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape') { closeDrawer(); closeSidebar(); }
  });

  window.toggleDrawer = toggleDrawer;
  window.closeDrawer = closeDrawer;
  window.toggleSidebar = toggleSidebar;
  window.closeSidebar = closeSidebar;
  window.showToast = showToast;
  window.copyText = copyText;
})();
