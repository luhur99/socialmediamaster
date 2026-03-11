<?php
/**
 * api/publish.php — POST /api/carousels/{id}/publish
 * Immediately publishes an approved carousel to Instagram.
 * $carousel_id set by router.php
 * Requires scope: carousel:publish
 */

require_once __DIR__ . '/../services/AuditLog.php';
require_once __DIR__ . '/../services/InstagramService.php';

$api_key = authenticate_api_key(['carousel:publish']);
$body    = get_json_body();

$platforms = $body['platforms'] ?? ['instagram'];

$db   = get_db();
$stmt = $db->prepare('SELECT * FROM carousels WHERE id = ? AND workspace_id = ?');
$stmt->execute([$carousel_id, $api_key['workspace_id']]);
$carousel = $stmt->fetch();

if (!$carousel) abort(404, 'Carousel not found', 'not_found');

if (!in_array($carousel['status'], ['approved', 'scheduled'])) {
    abort(409,
        "Carousel must be approved or scheduled before publishing. Current status: {$carousel['status']}",
        'invalid_state'
    );
}

// Fetch slides
$stmt = $db->prepare('SELECT * FROM slides WHERE carousel_id = ? ORDER BY slide_number ASC');
$stmt->execute([$carousel_id]);
$slides = $stmt->fetchAll();

if (empty($slides)) {
    abort(404, 'No slides found for this carousel', 'not_found');
}

$caption   = $body['caption'] ?? $carousel['caption'] ?? '';
$hashtags  = json_decode($carousel['hashtags'] ?? '[]', true);
$hashtags_str = implode(' ', (array)$hashtags);

$results   = [];
$errors    = [];

if (in_array('instagram', $platforms)) {
    try {
        $ig = instagram_publish($slides, $caption, $hashtags_str);

        // Save post ID and URL back to carousel
        $db->prepare(
            'UPDATE carousels SET post_id_instagram = ?, post_url = ?, status = ?, updated_at = NOW() WHERE id = ?'
        )->execute([$ig['post_id'], $ig['post_url'], 'published', $carousel_id]);

        // Mark scheduled_post as done if exists
        $db->prepare(
            "UPDATE scheduled_posts SET status = 'published', posted_at = NOW() WHERE carousel_id = ? AND status = 'scheduled'"
        )->execute([$carousel_id]);

        $results['instagram'] = [
            'success'  => true,
            'post_id'  => $ig['post_id'],
            'post_url' => $ig['post_url'],
        ];
    } catch (Exception $e) {
        error_log("[publish.php] Instagram error: " . $e->getMessage());
        $errors['instagram'] = $e->getMessage();
        $results['instagram'] = ['success' => false, 'error' => $e->getMessage()];

        // Mark scheduled_post as failed
        $db->prepare(
            "UPDATE scheduled_posts SET status = 'failed', error_message = ? WHERE carousel_id = ? AND status = 'scheduled'"
        )->execute([$e->getMessage(), $carousel_id]);
    }
}

write_audit($api_key, 'carousel.publish', empty($errors) ? 'success' : 'error', $carousel_id, 'carousel', [
    'platforms' => $platforms,
    'results'   => $results,
]);

$http_code = empty($errors) ? 200 : (count($results) === count($errors) ? 502 : 207);
http_response_code($http_code);

json_response([
    'carousel_id' => $carousel_id,
    'platforms'   => $platforms,
    'results'     => $results,
    'errors'      => $errors,
    'published_at' => date('c'),
]);
