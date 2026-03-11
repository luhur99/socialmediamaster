<?php
/**
 * api/schedule.php — POST /api/carousels/{id}/schedule
 * $carousel_id set by router.php
 * Requires scope: carousel:schedule
 */

require_once __DIR__ . '/../services/AuditLog.php';

$api_key = authenticate_api_key(['carousel:schedule']);
$body    = get_json_body();

$scheduled_at    = $body['scheduled_at']    ?? null;
$platforms       = $body['platforms']       ?? ['instagram'];
$caption_override = $body['caption_override'] ?? null;
$timezone        = $body['timezone']        ?? 'Asia/Jakarta';

if (!$scheduled_at) {
    abort(400, 'scheduled_at is required (ISO 8601 format)', 'invalid_input');
}

$db   = get_db();
$stmt = $db->prepare('SELECT * FROM carousels WHERE id = ? AND workspace_id = ?');
$stmt->execute([$carousel_id, $api_key['workspace_id']]);
$carousel = $stmt->fetch();

if (!$carousel) abort(404, 'Carousel not found', 'not_found');

if ($carousel['status'] !== 'approved') {
    abort(409,
        "Carousel must be approved before scheduling. Current status: {$carousel['status']}",
        'invalid_state'
    );
}

// Parse datetime
try {
    $dt       = new DateTime($scheduled_at);
    $mysql_dt = $dt->format('Y-m-d H:i:s');
} catch (Exception $e) {
    abort(400, 'Invalid scheduled_at format. Use ISO 8601 (e.g. 2026-03-15T10:00:00+07:00)', 'invalid_input');
}

if ($dt <= new DateTime('now')) {
    abort(400, 'scheduled_at must be a future date/time', 'invalid_input');
}

$schedule_id = uuid4();
$db->prepare(
    'INSERT INTO scheduled_posts (id, carousel_id, workspace_id, scheduled_at, platforms, caption_override, status, created_at)
     VALUES (?, ?, ?, ?, ?, ?, ?, NOW())'
)->execute([
    $schedule_id,
    $carousel_id,
    $api_key['workspace_id'],
    $mysql_dt,
    json_encode($platforms),
    $caption_override,
    'scheduled',
]);

$db->prepare('UPDATE carousels SET status = ?, updated_at = NOW() WHERE id = ?')
   ->execute(['scheduled', $carousel_id]);

write_audit($api_key, 'carousel.schedule', 'success', $carousel_id, 'carousel', [
    'scheduled_at' => $scheduled_at,
    'platforms'    => $platforms,
]);

json_response([
    'schedule_id'    => $schedule_id,
    'carousel_id'    => $carousel_id,
    'scheduled_at'   => $dt->format('c'),
    'platforms'      => $platforms,
    'status'         => 'scheduled',
    'message'        => 'Carousel scheduled for ' . $dt->format('d M Y H:i') . ' on ' . implode(', ', $platforms),
]);
