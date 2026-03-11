<?php
/**
 * api/status.php — GET /api/carousels/{id}
 * $carousel_id set by router.php
 * Requires scope: carousel:read
 */

$api_key = authenticate_api_key(['carousel:read']);

$db   = get_db();
$stmt = $db->prepare('SELECT * FROM carousels WHERE id = ? AND workspace_id = ?');
$stmt->execute([$carousel_id, $api_key['workspace_id']]);
$carousel = $stmt->fetch();

if (!$carousel) abort(404, 'Carousel not found', 'not_found');

// Slides
$stmt = $db->prepare('SELECT * FROM slides WHERE carousel_id = ? ORDER BY slide_number');
$stmt->execute([$carousel_id]);
$slides = $stmt->fetchAll();

// Latest schedule
$stmt = $db->prepare(
    'SELECT * FROM scheduled_posts WHERE carousel_id = ? ORDER BY created_at DESC LIMIT 1'
);
$stmt->execute([$carousel_id]);
$schedule = $stmt->fetch() ?: null;

json_response([
    'carousel_id'             => $carousel['id'],
    'title'                   => $carousel['title'],
    'status'                  => $carousel['status'],
    'created_at'              => $carousel['created_at'],
    'slides_count'            => (int)$carousel['slides_count'],
    'caption'                 => $carousel['caption'],
    'hashtags'                => json_decode($carousel['hashtags'] ?? '[]', true),
    'slides'                  => $slides,
    'schedule'                => $schedule ? [
        'scheduled_at' => $schedule['scheduled_at'],
        'platforms'    => json_decode($schedule['platforms'] ?? '[]', true),
        'status'       => $schedule['status'],
    ] : null,
    'cost' => [
        'generation_usd' => (float)$carousel['generation_cost_usd'],
        'total_usd'      => (float)$carousel['generation_cost_usd'],
    ],
    'human_approval_required' => true,
]);
