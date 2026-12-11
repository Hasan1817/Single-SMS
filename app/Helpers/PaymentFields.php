<?php
declare(strict_types=1);

/**
 * Payment method field definitions and validation.
 *
 * Each payment method has a type (mobile_wallet / crypto / bank / other)
 * and may carry custom fields defined by the Super Admin as JSON in
 * payment_methods.fields: [{"key","label","type":"text|select",
 * "options":[...],"required":1}, ...]. When no custom fields are set,
 * sensible defaults per type apply (e.g. Mobile Wallet = operator select
 * + mobile number; Crypto = network select + wallet address).
 *
 * Submitted values are stored as JSON in payment_details columns, with a
 * human-readable summary ("Operator: bKash | Mobile Number: 01...") kept
 * in account_details so existing screens and invoices keep working.
 */
class PaymentFields
{
    public static function defaultsForType(string $type): array
    {
        switch ($type) {
            case 'mobile_wallet':
                return [
                    ['key' => 'operator', 'label' => 'Operator', 'type' => 'select',
                     'options' => ['bKash', 'Nagad', 'Rocket', 'Upay', 'Other'], 'required' => 1],
                    ['key' => 'mobile_number', 'label' => 'Mobile Number', 'type' => 'text',
                     'options' => [], 'required' => 1],
                ];
            case 'crypto':
                return [
                    ['key' => 'network', 'label' => 'Coin / Network', 'type' => 'select',
                     'options' => ['USDT TRC20', 'USDT ERC20', 'BTC', 'ETH', 'BNB (BEP20)', 'Binance ID', 'Other'], 'required' => 1],
                    ['key' => 'wallet_address', 'label' => 'Wallet Address / ID', 'type' => 'text',
                     'options' => [], 'required' => 1],
                ];
            case 'bank':
                return [
                    ['key' => 'bank_name', 'label' => 'Bank Name', 'type' => 'text', 'options' => [], 'required' => 1],
                    ['key' => 'account_name', 'label' => 'Account Name', 'type' => 'text', 'options' => [], 'required' => 1],
                    ['key' => 'account_number', 'label' => 'Account Number', 'type' => 'text', 'options' => [], 'required' => 1],
                    ['key' => 'branch', 'label' => 'Branch (optional)', 'type' => 'text', 'options' => [], 'required' => 0],
                ];
            default:
                return [
                    ['key' => 'account_details', 'label' => 'Account Details', 'type' => 'text', 'options' => [], 'required' => 1],
                ];
        }
    }

    /** Effective field list for a payment_methods row. */
    public static function forMethod(array $method): array
    {
        $custom = null;
        if (!empty($method['fields'])) {
            $decoded = json_decode((string)$method['fields'], true);
            if (is_array($decoded) && $decoded) {
                $custom = $decoded;
            }
        }
        if ($custom !== null) {
            return self::normalize($custom);
        }
        return self::defaultsForType((string)($method['method_type'] ?? 'other'));
    }

    /** Clean a raw field-definition list (from DB JSON or admin form). */
    public static function normalize(array $fields): array
    {
        $out = [];
        $usedKeys = [];
        foreach ($fields as $f) {
            if (!is_array($f)) { continue; }
            $label = trim((string)($f['label'] ?? ''));
            if ($label === '') { continue; }
            $key = preg_replace('/[^a-z0-9_]/', '', strtolower(trim((string)($f['key'] ?? ''))));
            if ($key === '') {
                $key = preg_replace('/[^a-z0-9_]/', '_', strtolower($label));
                $key = trim(preg_replace('/_+/', '_', $key), '_');
            }
            if ($key === '' || isset($usedKeys[$key])) { continue; }
            $usedKeys[$key] = true;
            $type = (($f['type'] ?? 'text') === 'select') ? 'select' : 'text';
            $options = [];
            if ($type === 'select') {
                $raw = $f['options'] ?? [];
                if (is_string($raw)) {
                    $raw = array_map('trim', explode(',', $raw));
                }
                foreach ((array)$raw as $opt) {
                    $opt = trim((string)$opt);
                    if ($opt !== '') { $options[] = $opt; }
                }
                if (!$options) { $type = 'text'; }
            }
            $out[] = [
                'key' => $key,
                'label' => $label,
                'type' => $type,
                'options' => $options,
                'required' => !empty($f['required']) ? 1 : 0,
            ];
        }
        return $out;
    }

    /**
     * Validate submitted pf[...] values against the method's fields.
     * Returns ['ok'=>bool, 'values'=>assoc, 'summary'=>string, 'error'=>string].
     */
    public static function collect(array $method, array $post): array
    {
        $fields = self::forMethod($method);
        $pf = (isset($post['pf']) && is_array($post['pf'])) ? $post['pf'] : [];

        // Legacy fallback: single free-text account_details field.
        if (!$pf && isset($post['account_details'])) {
            $val = trim((string)$post['account_details']);
            if ($val === '') {
                return ['ok' => false, 'values' => [], 'summary' => '', 'error' => 'Please enter your payment account details.'];
            }
            return ['ok' => true, 'values' => ['account_details' => $val], 'summary' => $val, 'error' => ''];
        }

        $values = [];
        foreach ($fields as $f) {
            $val = trim((string)($pf[$f['key']] ?? ''));
            if ($f['type'] === 'select' && $val !== '' && !in_array($val, $f['options'], true)) {
                return ['ok' => false, 'values' => [], 'summary' => '', 'error' => "Invalid value for {$f['label']}."];
            }
            if ($f['required'] && $val === '') {
                return ['ok' => false, 'values' => [], 'summary' => '', 'error' => "{$f['label']} is required."];
            }
            if ($val !== '') {
                $values[$f['key']] = $val;
            }
        }
        if (!$values) {
            return ['ok' => false, 'values' => [], 'summary' => '', 'error' => 'Please enter your payment account details.'];
        }
        return ['ok' => true, 'values' => $values, 'summary' => self::summary($method, $values), 'error' => ''];
    }

    /** Human-readable "Label: value | Label: value" summary. */
    public static function summary(array $method, array $values): string
    {
        $parts = [];
        foreach (self::forMethod($method) as $f) {
            if (isset($values[$f['key']]) && $values[$f['key']] !== '') {
                $parts[] = $f['label'] . ': ' . $values[$f['key']];
            }
        }
        if (!$parts) {
            foreach ($values as $v) { $parts[] = (string)$v; }
        }
        return implode(' | ', $parts);
    }

    /** Summary from a stored payment_details JSON string ('' if none). */
    public static function summaryFromJson(array $method, ?string $json): string
    {
        if ($json === null || trim($json) === '') { return ''; }
        $values = json_decode($json, true);
        if (!is_array($values) || !$values) { return ''; }
        return self::summary($method, $values);
    }

    /** JSON map method_id => fields, for embedding in pages. */
    public static function fieldsMapJson(array $methods): string
    {
        $map = [];
        foreach ($methods as $m) {
            $map[(int)$m['id']] = self::forMethod($m);
        }
        return json_encode($map, JSON_UNESCAPED_UNICODE);
    }

    /** Shared JS that renders pf[...] inputs for the selected method. */
    public static function renderJs(string $selectId, string $containerId): string
    {
        return <<<JS
<script>
(function () {
  var sel = document.getElementById('{$selectId}');
  var box = document.getElementById('{$containerId}');
  if (!sel || !box) return;
  function esc(s) { var d = document.createElement('div'); d.textContent = s; return d.innerHTML; }
  function render(values) {
    values = values || {};
    var fields = (window.METHOD_FIELDS || {})[sel.value] || [];
    if (!fields.length) {
      box.innerHTML = '<div style="margin-bottom:10px;"><label>Account Details *</label><input name="account_details" required></div>';
      return;
    }
    box.innerHTML = fields.map(function (f) {
      var req = f.required ? ' required' : '';
      var cur = values[f.key] || '';
      if (f.type === 'select') {
        var opts = '<option value="">Select ' + esc(f.label) + '</option>' + (f.options || []).map(function (o) {
          return '<option value="' + esc(o) + '"' + (o === cur ? ' selected' : '') + '>' + esc(o) + '</option>';
        }).join('');
        return '<div style="margin-bottom:10px;"><label>' + esc(f.label) + (f.required ? ' *' : '') + '</label><select name="pf[' + f.key + ']"' + req + '>' + opts + '</select></div>';
      }
      return '<div style="margin-bottom:10px;"><label>' + esc(f.label) + (f.required ? ' *' : '') + '</label><input name="pf[' + f.key + ']" value="' + esc(cur) + '"' + req + '></div>';
    }).join('');
  }
  sel.addEventListener('change', function () { render(); });
  render(window.PF_VALUES || {});
})();
</script>
JS;
    }
}

/** Simple key/value system settings (system_settings table). */
class SystemSettings
{
    public static function get(string $key, string $default = ''): string
    {
        try {
            $st = Database::getConnection()->prepare("SELECT setting_value FROM system_settings WHERE setting_key = ? LIMIT 1");
            $st->execute([$key]);
            $v = $st->fetchColumn();
            return $v === false ? $default : (string)$v;
        } catch (Throwable $e) {
            return $default;
        }
    }

    public static function set(string $key, string $value): void
    {
        try {
            Database::getConnection()
                ->prepare("INSERT INTO system_settings (setting_key, setting_value) VALUES (?, ?) ON CONFLICT(setting_key) DO UPDATE SET setting_value = excluded.setting_value")
                ->execute([$key, $value]);
        } catch (Throwable $e) {
            // Older database without the table: setting simply does not persist.
        }
    }
}
