<?php
/**
 * api/approve.php — POST /api/carousels/{id}/approve
 * $carousel_id set by router.php
 * Requires scope: carousel:approve
 */

require_once __DIR__ . '/../services/AuditLog.php';

$api_key = authenticate_api_key(['carousel:approve']);
$body    = get_json_body();

$action   = $body['action']   ?? '';
$feedback = $body['feedback'] ?? null;

$valid_actions = ['approve', 'reject', 'request_revision'];
if (!in_array($action, $valid_actions)) {
    abort(400, 'action must be: approve, reject, or request_revision', 'invalid_input');
}

if (in_array($action, ['reject', 'request_revision']) && empty($feedback)) {
    abort(400, 'feedback is required when action is reject or request_revision', 'invalid_input');
}

$db   = get_db();
$stmt = $db->prepare('SELECT * FROM carousels WHERE id = ? AND workspace_id = ?');
$stmt->execute([$carousel_id, $api_key['workspace_id']]);
$carousel = $stmt->fetch();

if (!$carousel) abort(404, 'Carousel not found', 'not_found');

$status_map = [
    'approve'          => 'approved',
    'reject'           => 'rejected',
    'request_revision' => 'pending_approval',
];
$new_status = $status_map[$action];

if ($action === 'approve') {
    $db->prepare(
        'UPDATE carousels SET status = ?, approved_at = NOW(), approved_by = ?, updated_at = NOW() WHERE id = ?'
    )->execute([$new_status, $api_key['id'], $carousel_id]);
} elseif ($action === 'reject') {
    $db->prepare(
        'UPDATE carousels SET status = ?, rejection_reason = ?, updated_at = NOW() WHERE id = ?'
    )->execute([$new_status, $feedback, $carousel_id]);
} else {
    $db->prepare(
        'UPDATE carousels SET status = ?, updated_at = NOW() WHERE id = ?'
    )->execute([$new_status, $carousel_id]);
}

$audit_id = write_audit($api_key, "carousel.{$action}", 'success', $carousel_id, 'carousel', [
    'action'   => $action,
    'feedback' => $feedback,
]);

json_response([
    'carousel_id'    => $carousel_id,
    'new_status'     => $new_status,
    'audit_entry_id' => $audit_id,
    'timestamp'      => date('c'),
    'message'        => "Carousel {$action}d successfully.",
]);
