<?php
declare(strict_types=1);
/**
 * Live Terminal — shared by the Admin, Agent and User accounts.
 *
 * Shows the latest 10 SMS received into user accounts across the whole
 * panel, updating in real time (polled every 3 seconds). The number and
 * OTP arrive already masked from the server (last two digits hidden
 * behind **). When no SMS has been received yet, the terminal is empty.
 * Include once per page: require __DIR__ . '/../partials/live_terminal.php';
 */
if (!defined('SMS_LIVE_TERMINAL_INCLUDED')) {
    define('SMS_LIVE_TERMINAL_INCLUDED', true);
?>
<div class="card" style="padding:0;overflow:hidden;">
  <div style="display:flex;justify-content:space-between;align-items:center;padding:14px 18px 10px;">
    <h3 style="font-size:16px;margin:0;">Live Terminal</h3>
    <span class="live-dot">Live</span>
  </div>
  <div class="terminal-scroll" style="background:#0b1220;color:#e2e8f0;padding:10px 18px 14px;font-family:ui-monospace,SFMono-Regular,Menlo,Consolas,monospace;font-size:13px;min-height:120px;">
    <div id="liveTerminalBody" style="min-width:560px;">
      <div style="color:#64748b;padding:18px 0;text-align:center;">No SMS received yet. Live SMS will appear here in real time.</div>
    </div>
  </div>
</div>
<script>
(function () {
  var bodyEl = document.getElementById('liveTerminalBody');
  if (!bodyEl) return;
  var seenIds = {};

  function esc(s) {
    return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
      return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c];
    });
  }
  function timeAgo(ts) {
    if (!ts) return '';
    var sec = Math.floor((Date.now() - new Date(String(ts).replace(' ', 'T') + 'Z').getTime()) / 1000);
    if (isNaN(sec) || sec < 0) return 'just now';
    if (sec < 60) return 'a few seconds ago';
    if (sec < 120) return 'a minute ago';
    if (sec < 3600) return Math.floor(sec / 60) + ' minutes ago';
    if (sec < 86400) return Math.floor(sec / 3600) + ' hours ago';
    return Math.floor(sec / 86400) + ' days ago';
  }
  function render(items) {
    if (!items.length) {
      bodyEl.innerHTML = '<div style="color:#64748b;padding:18px 0;text-align:center;">No SMS received yet. Live SMS will appear here in real time.</div>';
      return;
    }
    bodyEl.innerHTML = items.map(function (it) {
      var isNew = !seenIds[it.id];
      seenIds[it.id] = true;
      var where = [it.country, it.range].filter(Boolean).join(' / ');
      return '<div style="display:flex;gap:12px;align-items:center;flex-wrap:nowrap;white-space:nowrap;padding:7px 8px;border-bottom:1px solid rgba(148,163,184,.14);border-radius:6px;' + (isNew ? 'background:rgba(16,185,129,.12);' : '') + '">'
        + '<span style="color:#22d3ee;font-weight:700;min-width:90px;">' + esc(it.platform) + '</span>'
        + '<span style="color:#f1f5f9;">' + esc(it.number) + '</span>'
        + '<span style="color:#34d399;font-weight:700;letter-spacing:1px;">' + esc(it.otp) + '</span>'
        + '<span style="color:#94a3b8;">' + esc(where) + '</span>'
        + '<span style="color:#64748b;margin-left:auto;">' + esc(timeAgo(it.received_at)) + '</span>'
        + '</div>';
    }).join('');
  }
  function load() {
    fetch('<?= app_url('/api/live-terminal') ?>', { headers: { 'Accept': 'application/json' } })
      .then(function (r) { return r.json(); })
      .then(function (data) { render((data && data.items) || []); })
      .catch(function () {});
  }
  load();
  setInterval(function () { if (!document.hidden) load(); }, 3000);
})();
</script>
<?php } ?>
