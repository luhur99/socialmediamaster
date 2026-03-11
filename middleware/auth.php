<?php
/**
 * middleware/auth.php
 * API key authentication for OpenClaw endpoints.
 * Key stored as HMAC-SHA256(raw_key, APP_KEY) in DB.
 */

function authenticate_api_key(array $required_scopes = []): array {
    $auth_header = $_SERVER['HTTP_AUTHORIZATION'] ?? '';

    if (!str_starts_with($auth_header, 'Bearer ')) {
        abort(401, 'Missing Authorization header. Use: Authorization: Bearer <api_key>', 'unauthorized');
    }

    $raw_key = substr($auth_header, 7);
    $app_key = env('APP_KEY', '');
    if (empty($app_key)) {
        abort(500, 'APP_KEY is not configured in .env', 'server_error');
    }
    $key_hash = hash_hmac('sha256', $raw_key, $app_key);

    $db   = get_db();
    $stmt = $db->prepare('SELECT * FROM openclaw_api_keys WHERE key_hash = ? AND is_active = 1');
    $stmt->execute([$key_hash]);
    $api_key = $stmt->fetch();

    if (!$api_key) {
        abort(401, 'Invalid or inactive API key', 'unauthorized');
    }

    // Update last used timestamp
    $db->prepare('UPDATE openclaw_api_keys SET last_used_at = NOW() WHERE id = ?')
       ->execute([$api_key['id']]);

    // Scope check
    $key_scopes = json_decode($api_key['scopes'], true) ?? [];
    foreach ($required_scopes as $scope) {
        if (!in_array($scope, $key_scopes)) {
            abort(403, "API key does not have required scope: '{$scope}'", 'forbidden');
        }
    }

    return $api_key;
}
