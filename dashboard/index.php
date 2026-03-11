<?php
/**
 * dashboard/index.php — Carousel list dashboard
 */

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../helpers.php';
require_once __DIR__ . '/layout.php';

require_login();

$db           = get_db();
$workspace_id = $_SESSION['workspace_id'] ?? '00000000-0000-0000-0000-000000000001';

// Filter
$allowed_statuses = ['pending_approval', 'approved', 'rejected', 'scheduled', 'published'];
$filter           = $_GET['status'] ?? '';
if (!in_array($filter, $allowed_statuses)) $filter = '';

// Stats
$stats_stmt = $db->prepare(
    'SELECT status, COUNT(*) as cnt FROM carousels WHERE workspace_id = ? GROUP BY status'
);
$stats_stmt->execute([$workspace_id]);
$stats = [];
foreach ($stats_stmt->fetchAll() as $row) {
    $stats[$row['status']] = (int)$row['cnt'];
}

// Carousels
if ($filter) {
    $stmt = $db->prepare(
        'SELECT * FROM carousels WHERE workspace_id = ? AND status = ?
         ORDER BY created_at DESC LIMIT 100'
    );
    $stmt->execute([$workspace_id, $filter]);
} else {
    $stmt = $db->prepare(
        'SELECT * FROM carousels WHERE workspace_id = ?
         ORDER BY created_at DESC LIMIT 100'
    );
    $stmt->execute([$workspace_id]);
}
$carousels = $stmt->fetchAll();

layout_start('Dashboard');
show_flash();
?>

<!-- Stats -->
<div class="row g-3 mb-4">
    <?php
    $stat_cards = [
        ['pending_approval', 'warning',   'Pending Approval'],
        ['approved',         'success',   'Approved'],
        ['rejected',         'danger',    'Rejected'],
        ['scheduled',        'info',      'Scheduled'],
    ];
    foreach ($stat_cards as [$key, $color, $label]):
    ?>
    <div class="col-6 col-md-3">
        <div class="card shadow-sm h-100">
            <div class="card-body text-center">
                <div class="fs-1 fw-bold text-<?= $color ?>"><?= $stats[$key] ?? 0 ?></div>
                <div class="text-muted small"><?= $label ?></div>
            </div>
        </div>
    </div>
    <?php endforeach; ?>
</div>

<!-- Filter tabs + Table -->
<div class="card shadow-sm">
    <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2 py-3">
        <h5 class="mb-0">Carousels</h5>
        <div class="d-flex gap-1 flex-wrap">
            <a href="/dashboard" class="btn btn-sm <?= !$filter ? 'btn-secondary' : 'btn-outline-secondary' ?>">Semua</a>
            <a href="/dashboard?status=pending_approval" class="btn btn-sm <?= $filter === 'pending_approval' ? 'btn-warning' : 'btn-outline-warning' ?>">Pending</a>
            <a href="/dashboard?status=approved" class="btn btn-sm <?= $filter === 'approved' ? 'btn-success' : 'btn-outline-success' ?>">Approved</a>
            <a href="/dashboard?status=rejected" class="btn btn-sm <?= $filter === 'rejected' ? 'btn-danger' : 'btn-outline-danger' ?>">Rejected</a>
            <a href="/dashboard?status=scheduled" class="btn btn-sm <?= $filter === 'scheduled' ? 'btn-info' : 'btn-outline-info' ?>">Scheduled</a>
        </div>
    </div>
    <div class="table-responsive">
        <table class="table table-hover mb-0">
            <thead class="table-light">
                <tr>
                    <th>Title</th>
                    <th>Status</th>
                    <th>Slides</th>
                    <th>Cost (USD)</th>
                    <th>Created</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($carousels as $c):
                    $badge = match($c['status']) {
                        'pending_approval' => 'warning',
                        'approved'         => 'success',
                        'rejected'         => 'danger',
                        'scheduled'        => 'info',
                        'published'        => 'primary',
                        default            => 'secondary',
                    };
                ?>
                <tr>
                    <td class="fw-semibold"><?= htmlspecialchars($c['title'] ?? '-') ?></td>
                    <td><span class="badge text-bg-<?= $badge ?>"><?= htmlspecialchars($c['status']) ?></span></td>
                    <td><?= (int)$c['slides_count'] ?></td>
                    <td>$<?= number_format((float)$c['generation_cost_usd'], 3) ?></td>
                    <td class="text-muted small"><?= date('d M Y H:i', strtotime($c['created_at'])) ?></td>
                    <td>
                        <a href="/dashboard/carousel/<?= htmlspecialchars($c['id']) ?>"
                           class="btn btn-sm btn-outline-primary">Detail</a>
                    </td>
                </tr>
                <?php endforeach; ?>
                <?php if (empty($carousels)): ?>
                <tr>
                    <td colspan="6" class="text-center text-muted py-5">
                        Belum ada carousel. Generate pertama via OpenClaw API.
                    </td>
                </tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- API info card -->
<div class="card shadow-sm mt-4">
    <div class="card-body">
        <h6 class="fw-bold">OpenClaw API Endpoints</h6>
        <div class="row g-2 small text-muted font-monospace">
            <div class="col-md-6"><span class="badge bg-success me-1">POST</span> /api/carousels/generate</div>
            <div class="col-md-6"><span class="badge bg-primary me-1">GET</span> /api/carousels?status=pending_approval</div>
            <div class="col-md-6"><span class="badge bg-primary me-1">GET</span> /api/carousels/{id}</div>
            <div class="col-md-6"><span class="badge bg-success me-1">POST</span> /api/carousels/{id}/approve</div>
            <div class="col-md-6"><span class="badge bg-success me-1">POST</span> /api/carousels/{id}/schedule</div>
            <div class="col-md-6"><span class="badge bg-primary me-1">GET</span> /api/analytics</div>
        </div>
        <p class="small text-muted mt-2 mb-0">Header: <code>Authorization: Bearer &lt;api_key&gt;</code></p>
    </div>
</div>

<?php layout_end(); ?>
