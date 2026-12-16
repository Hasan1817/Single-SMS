<?php
declare(strict_types=1);
require_once __DIR__ . '/layout.php';

$pdo = Database::getConnection();
$countries = $pdo->query("SELECT id, name, calling_code FROM countries WHERE status = 'active' ORDER BY name ASC")->fetchAll();
// All ranges are loaded with the page, so selecting a country shows its
// CLI Ranges instantly with no server round-trip.
$allRanges = [];
try {
    $allRanges = $pdo->query("
        SELECT r.id, r.country_id, r.name,
          (SELECT COUNT(*) FROM numbers n
           WHERE n.country_id = r.country_id
             AND ((n.status = 'available' AND n.last_used_at IS NULL)
                  OR (n.status IN ('available','used','allocated') AND n.last_used_at <= datetime('now', '-6 hours')))
             AND (n.cli_range_id = r.id OR (n.cli_range_id IS NULL AND REPLACE(REPLACE(n.phone_number, '+', ''), ' ', '') LIKE r.prefix || '%'))) AS available_count
        FROM cli_ranges r
        WHERE r.status = 'active'
        ORDER BY r.name ASC
    ")->fetchAll();
} catch (Throwable $e) {
}
$csrf = Security::csrfToken();

renderUserHeader('Dashboard', 'dashboard');
?>

<div class="card">
  <div class="get-grid">
    <div>
      <label>Country</label>
      <div class="search-select" id="countryBox">
        <button type="button" class="search-select-btn" id="countryBtn"><span>Select Country</span></button>
        <div class="search-select-panel">
          <input type="search" class="search-select-search" placeholder="Search country..." autocomplete="off">
          <div class="search-select-list"></div>
        </div>
      </div>
    </div>
    <div>
      <label>CLI Range</label>
      <div class="search-select" id="rangeBox">
        <button type="button" class="search-select-btn" id="rangeBtn"><span>Select CLI Range</span></button>
        <div class="search-select-panel">
          <input type="search" class="search-select-search" placeholder="Search CLI Range..." autocomplete="off">
          <div class="search-select-list"></div>
        </div>
      </div>
    </div>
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
      <thead><tr><th>Number</th><th>OTP</th><th>Country / Range</th></tr></thead>
      <tbody id="myNumbersBody">
        <tr><td colspan="3" style="color:var(--muted);font-size:13px;">Loading your numbers...</td></tr>
      </tbody>
    </table>
  </div>
  <div id="myNumbersPager" style="display:flex;gap:6px;align-items:center;justify-content:center;margin-top:14px;flex-wrap:wrap;"></div>
  <div id="myNumbersInfo" style="text-align:center;color:var(--muted);font-size:13px;margin-top:8px;"></div>
</div>

<script>
const CSRF = <?= json_encode($csrf) ?>;
const COUNTRIES = <?= json_encode(array_map(static fn($c) => ['id' => (int)$c['id'], 'label' => $c['name'] . ' (' . $c['calling_code'] . ')'], $countries)) ?>;
const RANGES = <?= json_encode(array_map(static fn($r) => ['id' => (int)$r['id'], 'country_id' => (int)$r['country_id'], 'label' => $r['name'] . ' (' . (int)$r['available_count'] . ' available)'], $allRanges)) ?>;
const getBtn = document.getElementById('getBtn');
const getStatus = document.getElementById('getStatus');
const bodyEl = document.getElementById('myNumbersBody');
const pagerEl = document.getElementById('myNumbersPager');
const infoEl = document.getElementById('myNumbersInfo');
const COPY_ICON = '<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="9" y="9" width="13" height="13" rx="2"/><path d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1"/></svg>';

let currentPage = 1;
let totalRecords = 0;
const PER_PAGE = 20;
let knownOtps = {};
let selectedCountry = '';
let selectedRange = '';

function esc(s) {
  return String(s ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
}

/* Searchable dropdown: tap to open, type to search, tap to select. */
function makeSearchSelect(boxId, placeholder, onSelect) {
  const box = document.getElementById(boxId);
  const btn = box.querySelector('.search-select-btn');
  const panel = box.querySelector('.search-select-panel');
  const search = box.querySelector('.search-select-search');
  const list = box.querySelector('.search-select-list');
  let items = [];
  let value = '';

  function render() {
    const q = search.value.trim().toLowerCase();
    const shown = (q === '' ? items.slice(0, 5) : items.filter(it => it.label.toLowerCase().includes(q)));
    list.innerHTML = shown.length
      ? shown.map(it => '<button type="button" class="search-select-item' + (String(it.id) === String(value) ? ' selected' : '') + '" data-id="' + it.id + '">' + esc(it.label) + '</button>').join('')
      : '<div class="search-select-empty">Nothing found</div>';
    list.querySelectorAll('.search-select-item').forEach(el => {
      el.addEventListener('click', () => {
        value = el.getAttribute('data-id');
        btn.querySelector('span').textContent = el.textContent;
        box.classList.remove('open');
        onSelect(value);
      });
    });
  }
  btn.addEventListener('click', () => {
    document.querySelectorAll('.search-select.open').forEach(b => { if (b !== box) b.classList.remove('open'); });
    box.classList.toggle('open');
    if (box.classList.contains('open')) { search.value = ''; render(); search.focus(); }
  });
  search.addEventListener('input', render);
  document.addEventListener('click', e => { if (!box.contains(e.target)) box.classList.remove('open'); });
  return {
    setItems(next) { items = next; value = ''; btn.querySelector('span').textContent = placeholder; render(); },
    get value() { return value; }
  };
}

const rangeSelect = makeSearchSelect('rangeBox', 'Select CLI Range', v => { selectedRange = v; });
const countrySelect = makeSearchSelect('countryBox', 'Select Country', v => {
  selectedCountry = v;
  selectedRange = '';
  // Instant: ranges were loaded with the page, no waiting for the server.
  rangeSelect.setItems(RANGES.filter(r => String(r.country_id) === String(v)));
});
countrySelect.setItems(COUNTRIES);
rangeSelect.setItems([]);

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

getBtn.addEventListener('click', async () => {
  const fmt = document.querySelector('input[name="num_format"]:checked').value;
  if (!selectedCountry || !selectedRange) {
    getStatus.innerHTML = '<span style="color:#f87171;">Please select both Country and CLI Range.</span>';
    return;
  }
  getBtn.disabled = true;
  getBtn.textContent = 'Getting Number...';
  getStatus.textContent = '';
  const fd = new FormData();
  fd.append('_csrf', CSRF);
  fd.append('range_id', selectedRange);
  fd.append('format', fmt);
  try {
    const res = await fetch('<?= app_url('/api/get-number') ?>', { method: 'POST', body: fd });
    const data = await res.json();
    if (data.ok) {
      copyText(data.display, 'Number'); // auto-copy, no second tap needed
      getStatus.innerHTML = '<span style="color:#34d399;">Number Allocated & Copied: ' + esc(data.display) + '</span>';
      currentPage = 1; // newest number always on top
      loadMyNumbers();
    } else {
      getStatus.innerHTML = '<span style="color:#f87171;">' + esc(data.message || 'No Available Number') + '</span>';
    }
  } catch (e) {
    getStatus.innerHTML = '<span style="color:#f87171;">Network error.</span>';
  }
  getBtn.disabled = false;
  getBtn.textContent = 'GET';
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
      bodyEl.innerHTML = '<tr><td colspan="3" style="color:var(--muted);font-size:13px;">No numbers allocated yet. Select Country & CLI Range above and click GET.</td></tr>';
    } else {
      bodyEl.innerHTML = items.map(n => {
        const isNew = knownOtps[n.display_number] && knownOtps[n.display_number] !== (n.latest_otp || '') && n.latest_otp;
        knownOtps[n.display_number] = n.latest_otp || '';
        return '<tr' + (isNew ? ' style="background:rgba(16,185,129,.08);"' : '') + '>' +
          '<td><strong>' + esc(n.display_number) + '</strong> <button type="button" class="copy-btn" title="Copy number" onclick="copyText(\'' + esc(n.display_number) + '\', \'Number\')">' + COPY_ICON + '</button></td>' +
          '<td>' + (n.latest_otp
            ? '<strong style="color:#10b981;font-size:16px;">' + esc(n.latest_otp) + '</strong> <button type="button" class="copy-btn" title="Copy OTP" onclick="copyText(\'' + esc(n.latest_otp) + '\', \'OTP\')">' + COPY_ICON + '</button>' + (isNew ? ' <span class="exp-badge">NEW SMS</span>' : '')
            : '<span style="color:var(--muted);">------</span>') + '</td>' +
          '<td>' + esc(n.country_name) + '<br><small style="color:var(--cyan);">' + esc(n.range_name || n.operator_name || '') + '</small></td>' +
        '</tr>';
      }).join('');
    }

    const from = totalRecords === 0 ? 0 : (currentPage - 1) * PER_PAGE + 1;
    const to = Math.min(totalRecords, currentPage * PER_PAGE);
    infoEl.textContent = 'Showing ' + from + ' to ' + to + ' of ' + totalRecords + ' records.';
    renderPager();
  } catch (e) {}
}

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
