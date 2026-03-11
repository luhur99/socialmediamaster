<?php
/**
 * dashboard/carousel.php — Carousel detail + approve/reject
 * $carousel_id set by router.php
 */

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../helpers.php';
require_once __DIR__ . '/layout.php';

require_login();

$workspace_id = $_SESSION['workspace_id'] ?? '00000000-0000-0000-0000-000000000001';
$db   = get_db();
$stmt = $db->prepare('SELECT * FROM carousels WHERE id = ? AND workspace_id = ?');
$stmt->execute([$carousel_id, $workspace_id]);
$carousel = $stmt->fetch();

if (!$carousel) {
    $_SESSION['flash'] = ['type' => 'danger', 'message' => 'Carousel tidak ditemukan.'];
    header('Location: /dashboard');
    exit;
}

// Handle approve / reject
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action   = $_POST['action']   ?? '';
    $feedback = trim($_POST['feedback'] ?? '');

    if ($action === 'approve') {
        $db->prepare(
            'UPDATE carousels SET status = ?, approved_at = NOW(), approved_by = ?, updated_at = NOW() WHERE id = ? AND workspace_id = ?'
        )->execute(['approved', $_SESSION['user_id'], $carousel['id'], $workspace_id]);
        $_SESSION['flash'] = ['type' => 'success', 'message' => 'Carousel approved!'];
    } elseif ($action === 'reject' && $feedback) {
        $db->prepare(
            'UPDATE carousels SET status = ?, rejection_reason = ?, updated_at = NOW() WHERE id = ? AND workspace_id = ?'
        )->execute(['rejected', $feedback, $carousel['id'], $workspace_id]);
        $_SESSION['flash'] = ['type' => 'danger', 'message' => 'Carousel rejected.'];
    }

    header("Location: /dashboard/carousel/{$carousel['id']}");
    exit;
}

// Load slides
$stmt = $db->prepare('SELECT * FROM slides WHERE carousel_id = ? ORDER BY slide_number');
$stmt->execute([$carousel['id']]);
$slides = $stmt->fetchAll();

// Badge color helper
$badge = match($carousel['status']) {
    'pending_approval' => 'warning',
    'approved'         => 'success',
    'rejected'         => 'danger',
    'scheduled'        => 'info',
    'published'        => 'primary',
    default            => 'secondary',
};

layout_start('Carousel Detail');
show_flash();
?>

<div class="d-flex justify-content-between align-items-center mb-3">
    <h4 class="mb-0 fw-bold"><?= htmlspecialchars($carousel['title'] ?? '-') ?></h4>
    <a href="/dashboard" class="btn btn-sm btn-outline-secondary">&larr; Kembali</a>
</div>

<div class="row g-4">
    <!-- Left: Slides -->
    <div class="col-lg-8">
        <div class="card shadow-sm mb-3">
            <div class="card-body">
                <div class="mb-2">
                    <strong>Status:</strong>
                    <span class="badge text-bg-<?= $badge ?> ms-1"><?= $carousel['status'] ?></span>
                </div>
                <div class="mb-2">
                    <strong>Prompt:</strong>
                    <span class="text-muted"><?= htmlspecialchars($carousel['prompt'] ?? '') ?></span>
                </div>
                <div class="mb-2">
                    <strong>Caption:</strong>
                    <span class="text-muted"><?= htmlspecialchars($carousel['caption'] ?? '') ?></span>
                </div>
                <div>
                    <strong>Hashtags:</strong>
                    <span class="text-primary">
                        <?= htmlspecialchars(implode(' ', json_decode($carousel['hashtags'] ?? '[]', true))) ?>
                    </span>
                </div>
            </div>
        </div>

        <div class="row g-3">
            <?php foreach ($slides as $slide): ?>
            <div class="col-sm-6">
                <div class="card h-100 shadow-sm">
                    <?php if (!empty($slide['image_url'])): ?>
                    <img src="<?= htmlspecialchars($slide['image_url']) ?>"
                         class="card-img-top"
                         style="height: 200px; object-fit: cover; border-radius: 12px 12px 0 0;"
                         onerror="this.src='https://placehold.co/400x400/6366F1/white?text=Slide+<?= $slide['slide_number'] ?>'">
                    <?php endif; ?>
                    <div class="card-body">
                        <div class="text-primary small fw-bold mb-1">Slide <?= $slide['slide_number'] ?></div>
                        <div class="fw-semibold mb-1"><?= htmlspecialchars($slide['headline'] ?? '') ?></div>
                        <div class="text-muted small"><?= htmlspecialchars($slide['body_text'] ?? '') ?></div>
                    </div>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
    </div>

    <!-- Right: Actions + Info -->
    <div class="col-lg-4">
        <?php if ($carousel['status'] === 'pending_approval'): ?>
        <div class="card shadow-sm mb-3">
            <div class="card-header fw-semibold">Approve / Reject</div>
            <div class="card-body">
                <form method="post" class="mb-2"
                      onsubmit="return confirm('Approve carousel ini?')">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="approve">
                    <button class="btn btn-success w-100">
                        &#10003; Approve
                    </button>
                </form>
                <form method="post">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="reject">
                    <div class="mb-2">
                        <label class="form-label small fw-semibold">Alasan Rejection</label>
                        <textarea name="feedback" class="form-control form-control-sm" rows="2"
                                  required placeholder="Tulis alasan..."></textarea>
                    </div>
                    <button class="btn btn-outline-danger w-100">Reject</button>
                </form>
            </div>
        </div>
        <?php endif; ?>

        <?php if (!empty($carousel['rejection_reason'])): ?>
        <div class="alert alert-danger small">
            <strong>Rejection reason:</strong><br>
            <?= htmlspecialchars($carousel['rejection_reason']) ?>
        </div>
        <?php endif; ?>

        <div class="card shadow-sm">
            <div class="card-header fw-semibold">Info</div>
            <div class="card-body small">
                <div class="row g-2">
                    <div class="col-5 text-muted">Template</div>
                    <div class="col-7"><?= htmlspecialchars($carousel['template'] ?? '-') ?></div>

                    <div class="col-5 text-muted">Tone</div>
                    <div class="col-7"><?= htmlspecialchars($carousel['tone'] ?? '-') ?></div>

                    <div class="col-5 text-muted">Language</div>
                    <div class="col-7"><?= htmlspecialchars($carousel['language'] ?? '-') ?></div>

                    <div class="col-5 text-muted">Slides</div>
                    <div class="col-7"><?= (int)$carousel['slides_count'] ?></div>

                    <div class="col-5 text-muted">Cost</div>
                    <div class="col-7">$<?= number_format((float)$carousel['generation_cost_usd'], 4) ?></div>

                    <div class="col-5 text-muted">Created</div>
                    <div class="col-7"><?= date('d M Y H:i', strtotime($carousel['created_at'])) ?></div>

                    <?php if ($carousel['approved_at']): ?>
                    <div class="col-5 text-muted">Approved</div>
                    <div class="col-7"><?= date('d M Y H:i', strtotime($carousel['approved_at'])) ?></div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
</div>

<?php layout_end(); ?>
