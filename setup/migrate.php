<?php
/**
 * setup/migrate.php
 * Creates all DB tables and seeds default data.
 * Run: http://localhost:8001/setup/migrate.php?token=setup123
 */

header('Content-Type: text/plain; charset=utf-8');

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../helpers.php';

// Security: setup is disabled by default; set SETUP_ENABLED=true in .env to allow it
if (env('SETUP_ENABLED', 'false') !== 'true') {
    http_response_code(403);
    echo "403 Forbidden\n\nSet SETUP_ENABLED=true in .env to enable the setup endpoint.\n";
    exit;
}

$token = $_GET['token'] ?? '';
if (empty(env('SETUP_TOKEN', '')) || $token !== env('SETUP_TOKEN', '')) {
    http_response_code(403);
    echo "403 Forbidden\n";
    exit;
}

$db = get_db();
echo "NanoContent Pro — Database Setup\n";
echo str_repeat('=', 55) . "\n\n";

// ─── Table definitions ───────────────────────────────────
$tables = [

'users' => "CREATE TABLE IF NOT EXISTS users (
    id            VARCHAR(36)     PRIMARY KEY,
    email         VARCHAR(255)    UNIQUE NOT NULL,
    username      VARCHAR(100)    UNIQUE NOT NULL,
    full_name     VARCHAR(200),
    password_hash VARCHAR(255)    NOT NULL,
    role          ENUM('owner','admin','editor') DEFAULT 'owner',
    is_active     TINYINT(1)      DEFAULT 1,
    created_at    DATETIME        DEFAULT CURRENT_TIMESTAMP,
    updated_at    DATETIME        DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",

'openclaw_api_keys' => "CREATE TABLE IF NOT EXISTS openclaw_api_keys (
    id               VARCHAR(36)    PRIMARY KEY,
    workspace_id     VARCHAR(36)    NOT NULL,
    name             VARCHAR(200)   NOT NULL,
    key_hash         VARCHAR(255)   NOT NULL,
    scopes           JSON           NOT NULL,
    daily_budget_usd DECIMAL(10,4)  DEFAULT 10.0000,
    is_active        TINYINT(1)     DEFAULT 1,
    last_used_at     DATETIME       NULL,
    created_at       DATETIME       DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_key_hash  (key_hash),
    INDEX idx_workspace (workspace_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",

'carousels' => "CREATE TABLE IF NOT EXISTS carousels (
    id                  VARCHAR(36)    PRIMARY KEY,
    workspace_id        VARCHAR(36)    NOT NULL,
    created_by          VARCHAR(36),
    brand_id            VARCHAR(36)    NULL,
    title               VARCHAR(255),
    prompt              TEXT,
    template            VARCHAR(50)    DEFAULT 'tips',
    tone                VARCHAR(50)    DEFAULT 'professional',
    language            VARCHAR(50)    DEFAULT 'Indonesian',
    slides_count        INT            DEFAULT 5,
    status              ENUM('pending_approval','approved','rejected','scheduled','published')
                        DEFAULT 'pending_approval',
    caption             TEXT,
    hashtags            JSON,
    platforms           JSON,
    generation_cost_usd DECIMAL(10,4)  DEFAULT 0,
    approved_at         DATETIME       NULL,
    approved_by         VARCHAR(36)    NULL,
    rejection_reason    TEXT           NULL,
    created_at          DATETIME       DEFAULT CURRENT_TIMESTAMP,
    updated_at          DATETIME       DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_workspace_status (workspace_id, status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",

'slides' => "CREATE TABLE IF NOT EXISTS slides (
    id           VARCHAR(36)  PRIMARY KEY,
    carousel_id  VARCHAR(36)  NOT NULL,
    slide_number INT          NOT NULL,
    headline     VARCHAR(255),
    body_text    TEXT,
    image_prompt TEXT,
    image_url    TEXT,
    created_at   DATETIME     DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_carousel (carousel_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",

'openclaw_audit_logs' => "CREATE TABLE IF NOT EXISTS openclaw_audit_logs (
    id              VARCHAR(36)    PRIMARY KEY,
    workspace_id    VARCHAR(36)    NOT NULL,
    api_key_id      VARCHAR(36)    NOT NULL,
    session_id      VARCHAR(255)   NULL,
    action          VARCHAR(100)   NOT NULL,
    resource_id     VARCHAR(255)   NULL,
    resource_type   VARCHAR(50)    NULL,
    payload_summary JSON,
    result          ENUM('success','error','blocked') DEFAULT 'success',
    error_detail    TEXT           NULL,
    ip_address      VARCHAR(45)    NULL,
    created_at      DATETIME       DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_workspace (workspace_id),
    INDEX idx_action    (action)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",

'openclaw_budget_usage' => "CREATE TABLE IF NOT EXISTS openclaw_budget_usage (
    id           VARCHAR(36)   PRIMARY KEY,
    workspace_id VARCHAR(36)   NOT NULL,
    api_key_id   VARCHAR(36)   NOT NULL,
    date_wib     VARCHAR(10)   NOT NULL,
    used_usd     DECIMAL(10,4) DEFAULT 0,
    request_count INT          DEFAULT 0,
    UNIQUE KEY uniq_daily (workspace_id, api_key_id, date_wib),
    INDEX idx_ws_date (workspace_id, date_wib)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",

'scheduled_posts' => "CREATE TABLE IF NOT EXISTS scheduled_posts (
    id               VARCHAR(36)  PRIMARY KEY,
    carousel_id      VARCHAR(36)  NOT NULL,
    workspace_id     VARCHAR(36)  NOT NULL,
    scheduled_at     DATETIME     NOT NULL,
    platforms        JSON,
    caption_override TEXT         NULL,
    status           ENUM('scheduled','posted','failed','cancelled') DEFAULT 'scheduled',
    posted_at        DATETIME     NULL,
    error_detail     TEXT         NULL,
    created_at       DATETIME     DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_carousel  (carousel_id),
    INDEX idx_scheduled (scheduled_at, status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",

];

// ─── Create tables ───────────────────────────────────────
foreach ($tables as $name => $sql) {
    try {
        $db->exec($sql);
        echo "[OK]    Table: {$name}\n";
    } catch (Exception $e) {
        echo "[ERROR] Table {$name}: " . $e->getMessage() . "\n";
    }
}

echo "\n";

// ─── Seed: Admin user ────────────────────────────────────
$stmt = $db->prepare('SELECT id FROM users WHERE username = ?');
$stmt->execute(['admin']);
if (!$stmt->fetch()) {
    $admin_id = uuid4();
    $hash     = password_hash('admin', PASSWORD_BCRYPT);
    $db->prepare(
        'INSERT INTO users (id, email, username, full_name, hashed_password, role, is_active, is_verified)
         VALUES (?, ?, ?, ?, ?, ?, 1, 1)'
    )->execute([$admin_id, 'admin@nanocontent.local', 'admin', 'Administrator', $hash, 'owner']);
    echo "[OK]    Admin user created: username=admin  password=admin\n";
    echo "        >> GANTI PASSWORD setelah pertama login!\n";
} else {
    echo "[SKIP]  Admin user already exists\n";
}

// ─── Seed: Default workspace + OpenClaw API key ──────────
$workspace_id = '00000000-0000-0000-0000-000000000001';

$stmt = $db->prepare(
    'SELECT id FROM openclaw_api_keys WHERE workspace_id = ? AND name = ?'
);
$stmt->execute([$workspace_id, 'Default OpenClaw Key']);
if (!$stmt->fetch()) {
    $raw_key  = 'nc_oc_' . bin2hex(random_bytes(20));   // 40-char random hex
    $key_hash = hash_hmac('sha256', $raw_key, env('APP_KEY', 'nanocontent-secret'));
    $key_id   = uuid4();
    $scopes   = json_encode([
        'carousel:generate',
        'carousel:read',
        'carousel:approve',
        'carousel:schedule',
        'carousel:regenerate',
        'analytics:read',
        'brand:read',
        'template:read',
    ]);

    $db->prepare(
        'INSERT INTO openclaw_api_keys
         (id, workspace_id, name, key_hash, scopes, daily_budget_usd, is_active)
         VALUES (?, ?, ?, ?, ?, ?, 1)'
    )->execute([$key_id, $workspace_id, 'Default OpenClaw Key', $key_hash, $scopes, 10.00]);

    echo "\n";
    echo str_repeat('*', 60) . "\n";
    echo " OPENCLAW API KEY (SALIN SEKARANG — hanya ditampilkan 1x)\n";
    echo str_repeat('*', 60) . "\n";
    echo "\n  {$raw_key}\n\n";
    echo " Gunakan di OpenClaw:\n";
    echo "   Authorization: Bearer {$raw_key}\n\n";
    echo str_repeat('*', 60) . "\n";
} else {
    echo "[SKIP]  OpenClaw API key already exists\n";
    echo "        Untuk reset key: hapus baris di tabel openclaw_api_keys lalu jalankan ulang.\n";
}

echo "\n";
echo str_repeat('=', 55) . "\n";
echo " Setup selesai!\n";
echo " Dashboard : http://localhost:8001/dashboard\n";
echo " API base  : http://localhost:8001/api/\n";
echo str_repeat('=', 55) . "\n";
