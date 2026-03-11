<?php
/**
 * router.php — PHP built-in server entry point
 * Run: php -S localhost:8001 router.php
 */

// ─── Bootstrap ───────────────────────────────────────────
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/middleware/auth.php';

$path   = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$method = $_SERVER['REQUEST_METHOD'];

// segments: trim slashes, remove empty parts
$segments = array_values(array_filter(explode('/', trim($path, '/'))));
$first    = $segments[0] ?? '';

// ─── Redirect root ───────────────────────────────────────
if ($path === '/') {
    header('Location: /dashboard');
    exit;
}

// ─── Serve uploaded images ────────────────────────────────
if ($first === 'uploads') {
    $filename = basename($path);
    $file     = __DIR__ . '/uploads/' . $filename;
    if (is_file($file)) {
        $mime = mime_content_type($file) ?: 'image/png';
        header("Content-Type: $mime");
        readfile($file);
        exit;
    }
    http_response_code(404);
    exit;
}

// ─── API Routes (/api/*) ──────────────────────────────────
if ($first === 'api') {
    header('Content-Type: application/json; charset=utf-8');
    $cors_origin = env('CORS_ORIGIN', '');
    if ($cors_origin) {
        header("Access-Control-Allow-Origin: {$cors_origin}");
        header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
        header('Access-Control-Allow-Headers: Authorization, Content-Type');
    }

    if ($method === 'OPTIONS') { http_response_code(204); exit; }

    $entity = $segments[1] ?? '';
    $id     = $segments[2] ?? null;
    $action = $segments[3] ?? null;

    if ($entity === 'carousels') {
        if ($method === 'POST' && $id === 'generate' && !$action) {
            require __DIR__ . '/api/generate.php';

        } elseif ($method === 'GET' && !$id) {
            require __DIR__ . '/api/list.php';

        } elseif ($method === 'GET' && $id && !$action) {
            $carousel_id = $id;
            require __DIR__ . '/api/status.php';

        } elseif ($method === 'POST' && $id && $action === 'approve') {
            $carousel_id = $id;
            require __DIR__ . '/api/approve.php';

        } elseif ($method === 'POST' && $id && $action === 'schedule') {
            $carousel_id = $id;
            require __DIR__ . '/api/schedule.php';

        } elseif ($method === 'POST' && $id && $action === 'publish') {
            $carousel_id = $id;
            require __DIR__ . '/api/publish.php';

        } else {
            abort(404, 'Route not found', 'not_found');
        }

    } elseif ($entity === 'analytics' && $method === 'GET') {
        require __DIR__ . '/api/analytics.php';

    } else {
        abort(404, 'Route not found', 'not_found');
    }
}

// ─── Dashboard Routes (/dashboard/*) ─────────────────────
elseif ($first === 'dashboard') {
    $page = $segments[1] ?? 'index';

    if ($page === 'logout') {
        if ($method !== 'POST') {
            header('Location: /dashboard');
            exit;
        }
        if (session_status() !== PHP_SESSION_ACTIVE) session_start();
        $submitted_csrf = $_POST['_csrf'] ?? '';
        $session_csrf   = $_SESSION['csrf_token'] ?? '';
        if (!$session_csrf || !hash_equals($session_csrf, $submitted_csrf)) {
            header('Location: /dashboard');
            exit;
        }
        session_destroy();
        header('Location: /dashboard/login');
        exit;
    }

    if ($page === 'login') {
        require __DIR__ . '/dashboard/login.php';

    } elseif ($page === 'carousel' && isset($segments[2])) {
        $carousel_id = $segments[2];
        require __DIR__ . '/dashboard/carousel.php';

    } else {
        require __DIR__ . '/dashboard/index.php';
    }
}

// ─── Setup (/setup/*) ─────────────────────────────────────
elseif ($first === 'setup') {
    require __DIR__ . '/setup/migrate.php';
}

// ─── 404 ─────────────────────────────────────────────────
else {
    http_response_code(404);
    echo '404 - Not Found';
}
