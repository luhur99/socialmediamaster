<?php
/**
 * helpers.php — shared utility functions
 */

function json_response(array $data, int $status = 200): never {
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
    exit;
}

function abort(int $status, string $message, string $error_code = 'error'): never {
    json_response(['error' => $error_code, 'message' => $message], $status);
}

function get_json_body(): array {
    $raw = file_get_contents('php://input');
    $data = json_decode($raw, true);
    return is_array($data) ? $data : [];
}

function uuid4(): string {
    $data = random_bytes(16);
    $data[6] = chr(ord($data[6]) & 0x0f | 0x40);
    $data[8] = chr(ord($data[8]) & 0x3f | 0x80);
    return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($data), 4));
}

function get_client_ip(): string {
    // Never trust the X-Forwarded-For header unless behind a verified reverse proxy;
    // using it directly allows clients to spoof their IP in audit logs.
    return $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1';
}

function require_login(): array {
    if (session_status() !== PHP_SESSION_ACTIVE) session_start();
    if (!isset($_SESSION['user_id'])) {
        header('Location: /dashboard/login');
        exit;
    }
    return $_SESSION;
}

// ─── CSRF Protection ─────────────────────────────────────

function csrf_token(): string {
    if (session_status() !== PHP_SESSION_ACTIVE) session_start();
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function csrf_field(): string {
    return '<input type="hidden" name="_csrf" value="' . htmlspecialchars(csrf_token()) . '">';
}

function verify_csrf(): void {
    if (session_status() !== PHP_SESSION_ACTIVE) session_start();
    $submitted = $_POST['_csrf'] ?? '';
    if (!isset($_SESSION['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $submitted)) {
        http_response_code(403);
        echo '<!DOCTYPE html><html><body><h1>403 Forbidden</h1><p>Invalid security token. Please go back and try again.</p></body></html>';
        exit;
    }
}
