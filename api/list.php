<?php
/**
 * api/list.php — GET /api/carousels
 * Requires scope: carousel:read
 * Query params: status, limit, offset
 */

$api_key = authenticate_api_key(['carousel:read']);

$allowed_statuses = ['pending_approval', 'approved', 'rejected', 'scheduled', 'published'];
$status = $_GET['status'] ?? 'pending_approval';
if (!in_array($status, $allowed_statuses)) $status = 'pending_approval';

$limit  = max(1, min(50, (int)($_GET['limit']  ?? 10)));
$offset = max(0, (int)($_GET['offset'] ?? 0));

$db = get_db();

// Total count
$stmt = $db->prepare('SELECT COUNT(*) FROM carousels WHERE workspace_id = ? AND status = ?');
$stmt->execute([$api_key['workspace_id'], $status]);
$total = (int)$stmt->fetchColumn();

// Paginated carousels with thumbnail — single query, no N+1
$stmt = $db->prepare(
    'SELECT c.id, c.title, c.status, c.created_at, c.slides_count,
            (SELECT image_url FROM slides
             WHERE carousel_id = c.id AND slide_number = 1 LIMIT 1) AS thumbnail_url
     FROM carousels c
     WHERE c.workspace_id = ? AND c.status = ?
     ORDER BY c.created_at DESC
     LIMIT ? OFFSET ?'
);
$stmt->execute([$api_key['workspace_id'], $status, $limit, $offset]);
$carousels = $stmt->fetchAll();

$items = [];
foreach ($carousels as $c) {
    $items[] = [
        'carousel_id'   => $c['id'],
        'title'         => $c['title'],
        'status'        => $c['status'],
        'created_at'    => $c['created_at'],
        'slides_count'  => (int)$c['slides_count'],
        'thumbnail_url' => $c['thumbnail_url'] ?: null,
    ];
}

json_response(['total' => $total, 'items' => $items]);
