<?php
declare(strict_types=1);
require_once __DIR__ . '/layout.php';

$pdo = Database::getConnection();
$countries = $pdo->query("SELECT id, name, calling_code FROM countries WHERE status = 'active' ORDER BY name ASC")->fetchAll();
$csrf = Security::csrfToken();

renderUserHeader('Dashboard', 'dashboard');
?>

<div class="card">
  <div style="margin-bottom:12px;">
    <label>Search Country / CLI Range</label>
    <input type="search" id="selectSearch" placeholder="Type to filter country and CLI Range lists..." autocomplete="off">
  </div>
  <div style="margin-bottom:12px;">
    <label>Country</label>
    <select id="countrySelect">
      <option value="">Select Country</option>
      <?php foreach ($countries as $c): ?>
        <option value="<?= $c['id'] ?>"><?= Security::e($c['name']) ?> (<?= Security::e($c['calling_code']) ?>)</option>
      <?php endforeach; ?>
    </select>
  </div>

  <div style="margin-bottom:6px;">
    <label>CLI Range</label>
    <select id="rangeSelect" disabled>
      <option value="">Select CLI Range</option>
    </select>
  </div>

  <div class="radio-row">
    <label class="radio-opt">
      <input type="radio" name="num_format" value="national" checked> National (+Code)
    </label>
    <label class="radio-opt">
      <input type="radio" name="num_format" value="remove_plus"> Remove Plus
    </label>
  </div>

  <button id="getBtn" class="btn-get">GET</button>
  <div id="getStatus" style="margin-top:10px;font-size:13px;text-align:center;"></div>
</div>

<div class="card">
  <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:12px;">
    <h3 style="font-size:16px;">My Numbers & Live OTP</h3>
    <span class="live-dot">Live Auto-Refresh</span>
  </div>
  <div class="table-wrap">
    <table>
      <thead><tr><th>Number</th><th>OTP</th><th>Country / Range</th><th>Received</th><th>Status</th></tr></thead>
      <tbody id="myNumbersBody">
        <tr><td colspan="5" style="color:var(--muted);font-size:13px;">Loading your numbers...</td></tr>
      </tbody>
    </table>
  </div>
  <div id="myNumbersPager" style="display:flex;gap:6px;align-items:center;justify-content:center;margin-top:14px;flex-wrap:wrap;"></div>
  <div id="myNumbersInfo" style="text-align:center;color:var(--muted);font-size:13px;margin-top:8px;"></div>
</div>

<?php require __DIR__ . '/../partials/live_terminal.php'; ?>

<script>
const CSRF = <?= json_encode($csrf) ?>;
const countryEl = document.getElementById('countrySelect');
const rangeEl = document.getElementById('rangeSelect');
const getBtn = document.getElementById('getBtn');
const getStatus = document.getElementById('getStatus');
const bodyEl = document.getElementById('myNumbersBody');
const pagerEl = document.getElementById('myNumbersPager');
const infoEl = document.getElementById('myNumbersInfo');

let currentPage = 1;
let totalRecords = 0;
const PER_PAGE = 20;
let cooldownTimer = null;
let knownOtps = {};

function esc(s) {
  return String(s ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
}

function timeAgo(ts) {
  if (!ts) return 'Waiting SMS';
  const sec = Math.floor((Date.now() - new Date(ts.replace(' ', 'T')).getTime()) / 1000);
  if (isNaN(sec) || sec < 0) return 'just now';
  if (sec < 60) return 'a few seconds ago';
  if (sec < 120) return 'a minute ago';
  if (sec < 3600) return Math.floor(sec / 60) + ' minutes ago';
  if (sec < 86400) return Math.floor(sec / 3600) + ' hours ago';
  return Math.floor(sec / 86400) + ' days ago';
}

function startCooldown(seconds) {
  clearInterval(cooldownTimer);
  let left = seconds;
  if (left <= 0) {
    getBtn.disabled = false;
    getBtn.textContent = 'GET';
    return;
  }
  getBtn.disabled = true;
  getBtn.textContent = 'Wait ' + left + 's';
  cooldownTimer = setInterval(() => {
    left--;
    if (left <= 0) {
      clearInterval(cooldownTimer);
      getBtn.disabled = false;
      getBtn.textContent = 'GET';
    } else {
      getBtn.textContent = 'Wait ' + left + 's';
    }
  }, 1000);
}

async function loadRanges() {
  const cid = countryEl.value;
  rangeEl.innerHTML = '<option value="">Loading...</option>';
  rangeEl.disabled = true;
  if (!cid) { rangeEl.innerHTML = '<option value="">Select CLI Range</option>'; return; }

  const res = await fetch('<?= app_url('/api/ranges') ?>?country_id=' + encodeURIComponent(cid));
  const data = await res.json();
  rangeEl.innerHTML = '<option value="">Select CLI Range</option>';
  (data.ranges || []).forEach(rg => {
    const opt = document.createElement('option');
    opt.value = rg.id;
    opt.textContent = rg.name + ' (' + rg.available_count + ' available)';
    rangeEl.appendChild(opt);
  });
  rangeEl.disabled = false;
}
countryEl.addEventListener('change', loadRanges);

getBtn.addEventListener('click', async () => {
  const cid = countryEl.value;
  const rid = rangeEl.value;
  const fmt = document.querySelector('input[name="num_format"]:checked').value;
  if (!cid || !rid) {
    getStatus.innerHTML = '<span style="color:#f87171;">Please select both Country and CLI Range.</span>';
    return;
  }

  getBtn.disabled = true;
  getBtn.textContent = 'Getting Number...';
  getStatus.textContent = '';

  const fd = new FormData();
  fd.append('_csrf', CSRF);
  fd.append('range_id', rid);
  fd.append('format', fmt);

  try {
    const res = await fetch('<?= app_url('/api/get-number') ?>', { method: 'POST', body: fd });
    const data = await res.json();
    if (data.ok) {
      getStatus.innerHTML = '<span style="color:#34d399;">Number Allocated: ' + esc(data.display) + '</span>';
      // One number taken — the next one needs a 20 second wait.
      startCooldown(data.wait_seconds || 20);
      currentPage = 1;
      loadMyNumbers();
      loadRanges();
    } else {
      getStatus.innerHTML = '<span style="color:#f87171;">' + esc(data.message || 'No Available Number') + '</span>';
      if (data.wait_seconds) startCooldown(data.wait_seconds);
      else { getBtn.disabled = false; getBtn.textContent = 'GET'; }
    }
  } catch (e) {
    getStatus.innerHTML = '<span style="color:#f87171;">Network error.</span>';
    getBtn.disabled = false;
    getBtn.textContent = 'GET';
  }
});

function renderPager() {
  const totalPages = Math.max(1, Math.ceil(totalRecords / PER_PAGE));
  let html = '';
  html += '<button class="btn-sm" ' + (currentPage <= 1 ? 'disabled' : '') + ' onclick="gotoPage(' + (currentPage - 1) + ')">&lt;</button>';
  const start = Math.max(1, currentPage - 2);
  const end = Math.min(totalPages, start + 4);
  for (let p = start; p <= end; p++) {
    html += '<button class="btn-sm" ' + (p === currentPage ? 'disabled style="font-weight:700;color:var(--cyan);"' : '') + ' onclick="gotoPage(' + p + ')">' + p + '</button>';
  }
  html += '<button class="btn-sm" ' + (currentPage >= totalPages ? 'disabled' : '') + ' onclick="gotoPage(' + (currentPage + 1) + ')">&gt;</button>';
  html += '<span style="color:var(--muted);font-size:13px;margin-left:6px;">Page ' + currentPage + ' of ' + totalPages + '</span>';
  pagerEl.innerHTML = html;
}

function gotoPage(p) {
  currentPage = p;
  loadMyNumbers();
}

async function loadMyNumbers() {
  try {
    const res = await fetch('<?= app_url('/api/my-numbers') ?>?page=' + currentPage);
    const data = await res.json();
    const items = data.numbers || [];
    totalRecords = data.total || 0;

    if (items.length === 0) {
      bodyEl.innerHTML = '<tr><td colspan="5" style="color:var(--muted);font-size:13px;">No numbers allocated yet. Select Country & CLI Range above and click GET.</td></tr>';
    } else {
      bodyEl.innerHTML = items.map(n => {
        const isNew = knownOtps[n.display_number] && knownOtps[n.display_number] !== (n.latest_otp || '') && n.latest_otp;
        knownOtps[n.display_number] = n.latest_otp || '';
        return '<tr' + (isNew ? ' style="background:rgba(16,185,129,.08);"' : '') + '>' +
          '<td><strong style="cursor:pointer;" onclick="copyText(\'' + esc(n.display_number) + '\', \'Number\')">' + esc(n.display_number) + '</strong></td>' +
          '<td>' + (n.latest_otp
            ? '<strong style="color:#10b981;font-size:16px;">' + esc(n.latest_otp) + '</strong> <button class="btn-sm" onclick="copyText(\'' + esc(n.latest_otp) + '\', \'OTP\')">Copy</button>'
            : '<span style="color:var(--muted);">------</span>') + '</td>' +
          '<td>' + esc(n.country_name) + '<br><small style="color:var(--cyan);">' + esc(n.range_name || n.operator_name || '') + '</small></td>' +
          '<td>' + esc(timeAgo(n.last_time || n.allocated_at)) + '</td>' +
          '<td><span class="exp-badge">' + esc(n.reservation_label) + '</span>' + (isNew ? ' <span class="exp-badge">NEW SMS</span>' : '') + '</td>' +
        '</tr>';
      }).join('');
    }

    const from = totalRecords === 0 ? 0 : (currentPage - 1) * PER_PAGE + 1;
    const to = Math.min(totalRecords, currentPage * PER_PAGE);
    infoEl.textContent = 'Showing ' + from + ' to ' + to + ' of ' + totalRecords + ' records.';
    renderPager();

    // If the server still has a cooldown running (page reload), show it on the button.
    if (data.cooldown_seconds && data.cooldown_seconds > 0 && !getBtn.disabled) {
      startCooldown(data.cooldown_seconds);
    }
  } catch (e) {}
}

document.getElementById('selectSearch').addEventListener('input', function () {
  const q = this.value.toLowerCase();
  [countryEl, rangeEl].forEach(sel => {
    Array.from(sel.options).forEach(o => { o.hidden = q !== '' && o.value !== '' && !o.textContent.toLowerCase().includes(q); });
  });
});

loadMyNumbers();
// Live updates arrive over SSE below; this slower poll is only a fallback
// and pauses while the tab/app is in the background (saves mobile data).
let pollTimer = setInterval(() => { if (!document.hidden) loadMyNumbers(); }, 10000);
document.addEventListener('visibilitychange', () => { if (!document.hidden) loadMyNumbers(); });
try {
  const es = new EventSource('<?= app_url('/api/stream') ?>');
  es.addEventListener('sms', () => loadMyNumbers());
  es.onerror = () => { es.close(); };
} catch (e) {}
</script>
<?php renderUserFooter(); ?>
