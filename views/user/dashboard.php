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
    <label>Search Country / Operator</label>
    <input type="search" id="selectSearch" placeholder="Type to filter country and operator lists..." autocomplete="off">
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
    <label>Operator</label>
    <select id="operatorSelect" disabled>
      <option value="">Select Operator</option>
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
  <div id="myNumbersList">
    <p style="color:var(--muted);font-size:13px;">Loading your numbers...</p>
  </div>
</div>

<script>
const CSRF = <?= json_encode($csrf) ?>;
const countryEl = document.getElementById('countrySelect');
const operatorEl = document.getElementById('operatorSelect');
const getBtn = document.getElementById('getBtn');
const getStatus = document.getElementById('getStatus');
const listEl = document.getElementById('myNumbersList');

countryEl.addEventListener('change', async () => {
  const cid = countryEl.value;
  operatorEl.innerHTML = '<option value="">Loading...</option>';
  operatorEl.disabled = true;
  if (!cid) { operatorEl.innerHTML = '<option value="">Select Operator</option>'; return; }

  const res = await fetch('<?= app_url('/api/operators') ?>?country_id=' + encodeURIComponent(cid));
  const data = await res.json();
  operatorEl.innerHTML = '<option value="">Select Operator</option>';
  (data.operators || []).forEach(op => {
    const opt = document.createElement('option');
    opt.value = op.id;
    opt.textContent = op.name;
    operatorEl.appendChild(opt);
  });
  operatorEl.disabled = false;
});

getBtn.addEventListener('click', async () => {
  const cid = countryEl.value;
  const oid = operatorEl.value;
  const fmt = document.querySelector('input[name="num_format"]:checked').value;
  if (!cid || !oid) {
    getStatus.innerHTML = '<span style="color:#f87171;">Please select both Country and Operator.</span>';
    return;
  }

  getBtn.disabled = true;
  getBtn.textContent = 'Getting Number...';
  getStatus.textContent = '';

  const fd = new FormData();
  fd.append('_csrf', CSRF);
  fd.append('country_id', cid);
  fd.append('operator_id', oid);
  fd.append('format', fmt);

  try {
    const res = await fetch('<?= app_url('/api/get-number') ?>', { method: 'POST', body: fd });
    const data = await res.json();
    if (data.ok) {
      getStatus.innerHTML = '<span style="color:#34d399;">Number Allocated: ' + data.display + '</span>';
      loadMyNumbers();
    } else {
      getStatus.innerHTML = '<span style="color:#f87171;">' + (data.message || 'No Available Number') + '</span>';
    }
  } catch (e) {
    getStatus.innerHTML = '<span style="color:#f87171;">Network error.</span>';
  } finally {
    getBtn.disabled = false;
    getBtn.textContent = 'GET';
  }
});

async function loadMyNumbers() {
  try {
    const res = await fetch('<?= app_url('/api/my-numbers') ?>');
    const data = await res.json();
    const items = data.numbers || [];
    if (items.length === 0) {
      listEl.innerHTML = '<p style="color:var(--muted);font-size:13px;">No numbers allocated yet. Select Country & Operator above and click GET.</p>';
      return;
    }
    listEl.innerHTML = items.map(n => `
      <div class="num-card">
        <div class="num-top">
          <div>
            <div class="phone-txt" onclick="copyText('${n.display_number}', 'Number')">${n.display_number}</div>
            <div class="meta-txt">${n.country_name} / ${n.operator_name}</div>
          </div>
          <div style="text-align:right;">
            <span class="exp-badge">${n.reservation_label}</span>
            <div class="meta-txt" style="margin-top:4px;">${n.last_time || 'Waiting SMS'}</div>
          </div>
        </div>
        <div class="otp-box">
          <div>
            <div class="meta-txt">OTP ${n.sender_id ? '(' + n.sender_id + ')' : ''}</div>
            <div class="otp-val">${n.latest_otp || '------'}</div>
          </div>
          <div style="display:flex;gap:8px;">
            <button class="btn-sm" onclick="copyText('${n.display_number}', 'Number')">Copy Num</button>
            ${n.latest_otp ? `<button class="btn-sm" onclick="copyText('${n.latest_otp}', 'OTP')">Copy OTP</button>` : ''}
          </div>
        </div>
      </div>
    `).join('');
  } catch (e) {}
}

document.getElementById('selectSearch').addEventListener('input', function () {
  const q = this.value.toLowerCase();
  [countryEl, operatorEl].forEach(sel => {
    Array.from(sel.options).forEach(o => { o.hidden = q !== '' && o.value !== '' && !o.textContent.toLowerCase().includes(q); });
  });
});
let knownOtps = {};
async function loadMyNumbersTracked() {
  const before = JSON.stringify(knownOtps);
  await loadMyNumbers();
  document.querySelectorAll('.num-card').forEach(card => {
    const phone = card.querySelector('.phone-txt')?.textContent || '';
    const otp = card.querySelector('.otp-val')?.textContent || '';
    if (knownOtps[phone] && knownOtps[phone] !== otp && otp !== '------') {
      card.style.borderColor = '#10b981';
      const badge = document.createElement('span');
      badge.className = 'exp-badge'; badge.textContent = 'NEW SMS';
      card.querySelector('.num-top')?.appendChild(badge);
    }
    knownOtps[phone] = otp;
  });
}
loadMyNumbersTracked();
let pollTimer = setInterval(loadMyNumbersTracked, 5000);
try {
  const es = new EventSource('<?= app_url('/api/stream') ?>');
  es.addEventListener('sms', () => loadMyNumbersTracked());
  es.onerror = () => { es.close(); };
} catch (e) {}
</script>
<?php renderUserFooter(); ?>