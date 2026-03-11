<?php
/**
 * config.php — loads .env and provides env() helper
 */
function env(string $key, $default = null) {
    static $loaded = false;
    if (!$loaded) {
        $envFile = __DIR__ . '/.env';
        if (file_exists($envFile)) {
            foreach (file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
                $line = trim($line);
                if ($line === '' || str_starts_with($line, '#')) continue;
                [$k, $v] = array_pad(explode('=', $line, 2), 2, '');
                $_ENV[trim($k)] = trim($v, " \t\n\r\0\x0B\"'");
            }
        }
        $loaded = true;
    }
    return $_ENV[$key] ?? $default;
}

// Secure session cookie defaults — must be set before session_start()
ini_set('session.cookie_httponly', '1');
ini_set('session.cookie_samesite', 'Lax');
