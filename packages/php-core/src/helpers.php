<?php

/**
 * Global Helper Functions for siCare System
 */

if (!function_exists('app')) {
    /**
     * Resolve a service from the DI Container.
     *
     * @param string|null $abstract
     * @return mixed|\App\Config\Container
     */
    function app($abstract = null) {
        if ($abstract === null) {
            return \App\Config\Container::getInstance();
        }
        return \App\Config\Container::getInstance()->get($abstract);
    }
}

if (!function_exists('e')) {
    /**
     * Escape HTML entities to prevent XSS attacks.
     *
     * @param string|null $value
     * @return string
     */
    function e($value) {
        return htmlspecialchars($value ?? '', ENT_QUOTES, 'UTF-8');
    }
}

if (!function_exists('csrf_token')) {
    /**
     * Retrieve or generate CSRF token in session.
     *
     * @return string
     */
    function csrf_token() {
        if (session_status() === PHP_SESSION_NONE && !headers_sent() && PHP_SAPI !== 'cli') {
            session_start();
        }
        if (empty($_SESSION['csrf_token'])) {
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        }
        return $_SESSION['csrf_token'];
    }
}

if (!function_exists('csrfField')) {
    /**
     * Generate HTML hidden input field for CSRF token (camelCase).
     *
     * @return string
     */
    function csrfField() {
        return '<input type="hidden" name="csrf_token" value="' . htmlspecialchars(csrf_token(), ENT_QUOTES, 'UTF-8') . '">';
    }
}

if (!function_exists('csrf_field')) {
    /**
     * Generate HTML hidden input field for CSRF token (snake_case).
     *
     * @return string
     */
    function csrf_field() {
        return csrfField();
    }
}

if (!function_exists('db_query')) {
    /**
     * Helper to execute SQL queries using prepared statements dynamically.
     * Prevents raw string interpolation in database operations.
     *
     * @param string $sql
     * @param array $params
     * @return PDOStatement
     */
    function db_query($sql, $params = []) {
        $db = \App\Config\Database::getInstance()->getConnection();
        if (empty($params)) {
            return $db->query($sql);
        }
        $stmt = $db->prepare($sql);
        $stmt->execute($params);
        return $stmt;
    }
}

if (!function_exists('validate_password_strength')) {
    /**
     * Validate password strength based on configured global settings.
     *
     * @param string $password
     * @param string &$errorMsg
     * @return bool
     */
    function validate_password_strength($password, &$errorMsg) {
        $db = \App\Config\Database::getInstance()->getConnection();
        
        // Fetch security settings
        $stmt = $db->query("SELECT `key`, `value` FROM global_settings WHERE `key` IN ('min_password_length', 'require_uppercase', 'require_number', 'require_special_char')");
        $rules = [];
        while ($row = $stmt->fetch(\PDO::FETCH_ASSOC)) {
            $rules[$row['key']] = $row['value'];
        }

        $minLen = (int)($rules['min_password_length'] ?? 8);
        $reqUpper = ($rules['require_uppercase'] ?? 'false') === 'true';
        $reqNum = ($rules['require_number'] ?? 'false') === 'true';
        $reqSpecial = ($rules['require_special_char'] ?? 'false') === 'true';

        if (strlen($password) < $minLen) {
            $errorMsg = "Kata sandi minimal harus {$minLen} karakter.";
            return false;
        }

        if ($reqUpper && !preg_match('/[A-Z]/', $password)) {
            $errorMsg = "Kata sandi wajib mengandung setidaknya satu huruf kapital.";
            return false;
        }

        if ($reqNum && !preg_match('/[0-9]/', $password)) {
            $errorMsg = "Kata sandi wajib mengandung setidaknya satu angka.";
            return false;
        }

        if ($reqSpecial && !preg_match('/[^a-zA-Z0-9]/', $password)) {
            $errorMsg = "Kata sandi wajib mengandung setidaknya satu karakter spesial.";
            return false;
        }

        return true;
    }
}

if (!function_exists('resolveProfilePicture')) {
    /**
     * Menentukan URL gambar profil pengguna dengan cascade:
     * 1. Google profile picture (jika ada/diberikan)
     * 2. Gravatar custom profile picture (jika diset untuk email tersebut)
     * 3. Fallback MD5 Gravatar biasa (Mystery Person)
     *
     * @param string $email
     * @param string|null $googlePic
     * @return string
     */
    function resolveProfilePicture($email, $googlePic = null) {
        if (!empty($googlePic)) {
            return $googlePic;
        }
        
        $h = md5(strtolower(trim($email)));
        $gravatarUrl = "https://www.gravatar.com/avatar/{$h}?d=404";
        
        // Lakukan HEAD request cepat ke Gravatar
        $ch = curl_init($gravatarUrl);
        curl_setopt($ch, CURLOPT_NOBODY, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, 2);
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 2);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_exec($ch);
        $statusCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        
        if ($statusCode === 200) {
            return "https://www.gravatar.com/avatar/{$h}";
        }
        
        // Kembalikan null jika tidak ada kustom Gravatar maupun Google profile
        return null;
    }
}

if (!function_exists('validate_and_format_phone')) {
    /**
     * Validate and format phone number.
     * Rules:
     * - Must be pure digits (no spaces, no other characters).
     * - Length must be 10 to 14 digits.
     * - If starts with '08', automatically converts to '628'.
     * - If starts with '628', remains '628'.
     * 
     * @param string $phone
     * @param string &$errorMsg
     * @return string|bool Formatted phone number on success, false on failure.
     */
    function validate_and_format_phone($phone, &$errorMsg) {
        // Enforce pure digits (no spaces, no characters)
        // Note: we check the original raw string without trim to ensure no leading/trailing spaces
        if (!preg_match('/^[0-9]+$/', $phone)) {
            $errorMsg = "Nomor telepon harus berupa angka murni tanpa spasi atau karakter lain.";
            return false;
        }

        $length = strlen($phone);
        if ($length < 10 || $length > 14) {
            $errorMsg = "Nomor telepon harus terdiri dari minimal 10 digit dan maksimal 14 digit.";
            return false;
        }

        if (str_starts_with($phone, '08')) {
            return '628' . substr($phone, 2);
        }

        return $phone;
    }
}

if (!function_exists('verify_csrf_token')) {
    /**
     * Verify CSRF token from POST/header against the active session token using hash_equals.
     */
    function verify_csrf_token(?string $token = null): bool {
        if (session_status() === PHP_SESSION_NONE && !headers_sent() && PHP_SAPI !== 'cli') {
            session_start();
        }
        $provided = $token ?? ($_POST['csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
        $expected = $_SESSION['csrf_token'] ?? '';
        return is_string($provided) && $provided !== '' && is_string($expected) && $expected !== '' && hash_equals($expected, $provided);
    }
}

if (!function_exists('sanitize_redirect_path')) {
    /**
     * Allow only safe same-origin relative redirect paths (rejects //evil.com, /\evil.com, schemes).
     */
    function sanitize_redirect_path(?string $redirect, string $default = '/dashboard'): string {
        $redirect = trim((string)($redirect ?? ''));
        if ($redirect === '' || !preg_match('#^/(?![/\\\\])#', $redirect)) {
            return $default;
        }
        if (preg_match('/[\x00-\x1f\x7f]/', $redirect)) {
            return $default;
        }
        $parsed = parse_url($redirect);
        if ($parsed === false || isset($parsed['scheme']) || isset($parsed['host']) || isset($parsed['user'])) {
            return $default;
        }
        return $redirect;
    }
}

if (!function_exists('is_safe_url')) {
    /**
     * Validate URL scheme (http/https, or optional root-relative '/path') to block javascript:/data: XSS.
     */
    function is_safe_url(?string $url, bool $allowRelative = false): bool {
        $url = trim((string)($url ?? ''));
        if ($url === '' || preg_match('/[\x00-\x1f\x7f]/', $url)) {
            return false;
        }
        if ($allowRelative && preg_match('#^/(?![/\\\\])#', $url)) {
            return true;
        }
        $parsed = parse_url($url);
        if ($parsed === false || empty($parsed['scheme']) || empty($parsed['host'])) {
            return false;
        }
        return in_array(strtolower($parsed['scheme']), ['http', 'https'], true);
    }
}

if (!function_exists('is_public_ip')) {
    /**
     * Check that an IPv4/IPv6 address is globally routable (not private, loopback, or reserved).
     */
    function is_public_ip(string $ip): bool {
        return filter_var(
            $ip,
            FILTER_VALIDATE_IP,
            FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE
        ) !== false;
    }
}

if (!function_exists('validate_external_url_ssrf')) {
    /**
     * Validate an external HTTP(S) URL against SSRF targets (blocks loopback, RFC1918, link-local, metadata).
     */
    function validate_external_url_ssrf(string $url, bool $requireHttps = false): bool {
        if (!is_safe_url($url, false)) {
            return false;
        }
        $parsed = parse_url($url);
        $scheme = strtolower($parsed['scheme'] ?? '');
        if ($requireHttps && $scheme !== 'https') {
            return false;
        }
        $host = trim($parsed['host'] ?? '', '[]');
        if ($host === '' || strtolower($host) === 'localhost' || str_ends_with(strtolower($host), '.local') || str_ends_with(strtolower($host), '.internal')) {
            return false;
        }
        if (filter_var($host, FILTER_VALIDATE_IP)) {
            return is_public_ip($host);
        }
        $resolvedIps = [];
        if (function_exists('dns_get_record')) {
            $records = @dns_get_record($host, DNS_A | DNS_AAAA);
            if (is_array($records)) {
                foreach ($records as $rec) {
                    if (!empty($rec['ip'])) $resolvedIps[] = $rec['ip'];
                    if (!empty($rec['ipv6'])) $resolvedIps[] = $rec['ipv6'];
                }
            }
        }
        if (empty($resolvedIps) && function_exists('gethostbynamel')) {
            $v4 = @gethostbynamel($host);
            if (is_array($v4)) {
                $resolvedIps = $v4;
            }
        }
        if (empty($resolvedIps)) {
            return false;
        }
        foreach ($resolvedIps as $ip) {
            if (!is_public_ip($ip)) {
                return false;
            }
        }
        return true;
    }
}

if (!function_exists('sanitize_csv_cell')) {
    /**
     * Neutralize spreadsheet formula triggers (=, +, -, @, tab, CR) before writing to CSV.
     */
    function sanitize_csv_cell($value): string {
        $str = (string)($value ?? '');
        if ($str !== '' && preg_match('/^[=+\-@\t\r]/', ltrim($str))) {
            return "'" . $str;
        }
        return $str;
    }
}

if (!function_exists('purge_user_sessions')) {
    /**
     * Destroy all (or all non-current) active sessions for a user across MySQL and Redis, and optionally clear remember_token.
     */
    function purge_user_sessions(\PDO $db, string $userId, ?string $exceptSessionId = null, bool $clearRememberToken = true): void {
        try {
            if ($clearRememberToken) {
                $stmtTok = $db->prepare("UPDATE users SET remember_token = NULL WHERE id = :uid");
                $stmtTok->execute(['uid' => $userId]);
            }
            if ($exceptSessionId !== null && $exceptSessionId !== '') {
                $stmtSids = $db->prepare("SELECT id FROM sessions WHERE user_id = :uid AND id != :sid");
                $stmtSids->execute(['uid' => $userId, 'sid' => $exceptSessionId]);
            } else {
                $stmtSids = $db->prepare("SELECT id FROM sessions WHERE user_id = :uid");
                $stmtSids->execute(['uid' => $userId]);
            }
            $sids = $stmtSids->fetchAll(\PDO::FETCH_COLUMN);
            if (!empty($sids)) {
                $handler = new \App\Session\UnifiedSessionHandler();
                foreach ($sids as $sid) {
                    $handler->destroy((string)$sid);
                }
            }
        } catch (\Throwable $e) {
            // Non-fatal cleanup fallback
        }
    }
}

if (!function_exists('sicare_app_path')) {
    /**
     * Resolve the base filesystem path of the primary siCare web application inside the monorepo.
     *
     * @param string $relative Optional relative path appended to the app root.
     * @return string
     */
    function sicare_app_path(string $relative = ''): string {
        $base = defined('SICARE_APP_PATH')
            ? (string)constant('SICARE_APP_PATH')
            : (string)($_ENV['SICARE_APP_PATH'] ?? '');

        if ($base === '') {
            $monorepoApp = dirname(__DIR__, 3) . '/apps/sicare';
            $base = is_dir($monorepoApp) ? $monorepoApp : dirname(__DIR__);
        }

        $base = rtrim(str_replace('\\', '/', $base), '/');
        $cleanRel = ltrim(str_replace('\\', '/', $relative), '/');

        return $cleanRel === '' ? $base : $base . '/' . $cleanRel;
    }
}



