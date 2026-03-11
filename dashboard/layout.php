<?php
/**
 * dashboard/layout.php — shared HTML wrapper
 */

function layout_start(string $title, bool $require_auth = true): void {
    if (session_status() !== PHP_SESSION_ACTIVE) session_start();
    if ($require_auth && !isset($_SESSION['user_id'])) {
        header('Location: /dashboard/login');
        exit;
    }
    ?><!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= htmlspecialchars($title) ?> — NanoContent Pro</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        body { background: #f5f6fa; }
        .navbar-brand { font-weight: 700; letter-spacing: .5px; }
        .badge { font-size: .75em; }
        .card { border: none; border-radius: 12px; }
        .table td, .table th { vertical-align: middle; }
    </style>
</head>
<body>
<nav class="navbar navbar-dark bg-dark px-4 mb-4 shadow-sm">
    <a class="navbar-brand" href="/dashboard">&#9654; NanoContent Pro</a>
    <div class="d-flex gap-3 align-items-center">
        <?php if (isset($_SESSION['username'])): ?>
            <span class="text-secondary small"><?= htmlspecialchars($_SESSION['username']) ?></span>
            <form action="/dashboard/logout" method="post" class="m-0">
                <?= csrf_field() ?>
                <button class="btn btn-sm btn-outline-danger">Logout</button>
            </form>
        <?php endif; ?>
    </div>
</nav>
<div class="container pb-5">
<?php
}

function layout_end(): void {
    ?>
</div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
<?php
}

function show_flash(): void {
    if (session_status() !== PHP_SESSION_ACTIVE) session_start();
    if (!empty($_SESSION['flash'])) {
        $type = htmlspecialchars($_SESSION['flash']['type'] ?? 'info');
        $msg  = htmlspecialchars($_SESSION['flash']['message'] ?? '');
        echo "<div class=\"alert alert-{$type} alert-dismissible fade show\" role=\"alert\">"
           . "{$msg}"
           . '<button type="button" class="btn-close" data-bs-dismiss="alert"></button>'
           . '</div>';
        unset($_SESSION['flash']);
    }
}
