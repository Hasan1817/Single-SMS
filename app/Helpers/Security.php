<?php
declare(strict_types=1);

class Security
{
    public static function encrypt(string $plaintext): string
    {
        $ivLength = openssl_cipher_iv_length('AES-256-CBC');
        $iv = random_bytes($ivLength);
        $ciphertext = openssl_encrypt($plaintext, 'AES-256-CBC', APP_ENC_KEY, OPENSSL_RAW_DATA, $iv);
        return base64_encode($iv . $ciphertext);
    }

    public static function decrypt(string $encoded): string
    {
        $data = base64_decode($encoded, true);
        if ($data === false) return '';
        $ivLength = openssl_cipher_iv_length('AES-256-CBC');
        $iv = substr($data, 0, $ivLength);
        $ciphertext = substr($data, $ivLength);
        $plain = openssl_decrypt($ciphertext, 'AES-256-CBC', APP_ENC_KEY, OPENSSL_RAW_DATA, $iv);
        return $plain === false ? '' : $plain;
    }

    public static function e(?string $value): string
    {
        return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    public static function csrfToken(): string
    {
        if (empty($_SESSION['_csrf_token'])) {
            $_SESSION['_csrf_token'] = bin2hex(random_bytes(32));
        }
        return $_SESSION['_csrf_token'];
    }

    public static function verifyCsrf(?string $token): bool
    {
        return !empty($token) && !empty($_SESSION['_csrf_token']) && hash_equals($_SESSION['_csrf_token'], $token);
    }

    public static function generateLoginKey(): string
    {
        return 'SM-' . strtoupper(bin2hex(random_bytes(12)));
    }

    /**
     * Deterministic fingerprint of a login key for indexed lookup.
     * The bcrypt login_key_hash remains the authority; this only narrows
     * the candidate row so login does not need to scan every user.
     */
    public static function loginKeyFingerprint(string $plainKey): string
    {
        return hash('sha256', trim($plainKey));
    }

    public static function renderSourceProtection(): string
    {
        return <<<'HTML'
<script>
(function(){
    document.addEventListener('contextmenu', e => e.preventDefault());
    document.addEventListener('keydown', function(e) {
        if (
            e.key === 'F12' ||
            (e.ctrlKey && e.shiftKey && ['I','J','C'].includes(e.key.toUpperCase())) ||
            (e.ctrlKey && ['U','S'].includes(e.key.toUpperCase()))
        ) {
            e.preventDefault();
            return false;
        }
    });
})();
</script>
HTML;
    }
}