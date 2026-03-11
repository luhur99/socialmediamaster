<?php
/**
 * setup/scheduler.php — Scheduled posts worker
 *
 * Checks scheduled_posts table and publishes carousels that are due.
 * Run via cron every minute:
 *   * * * * * C:\xampp\php\php.exe D:\vibecoding\socialmediamaster\setup\scheduler.php
 *
 * Or run manually:
 *   C:\xampp\php\php.exe setup/scheduler.php
 */

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../helpers.php';
require_once __DIR__ . '/../services/AuditLog.php';
require_once __DIR__ . '/../services/InstagramService.php';

$db = get_db();

// Pick up to 5 scheduled posts that are due
$stmt = $db->prepare(
    "SELECT sp.*, c.title, c.caption, c.hashtags
     FROM scheduled_posts sp
     JOIN carousels c ON c.id = sp.carousel_id
     WHERE sp.status = 'scheduled'
       AND sp.scheduled_at <= NOW()
     ORDER BY sp.scheduled_at ASC
     LIMIT 5"
);
$stmt->execute();
$due_posts = $stmt->fetchAll();

if (empty($due_posts)) {
    echo "[" . date('Y-m-d H:i:s') . "] No scheduled posts due.\n";
    exit(0);
}

foreach ($due_posts as $post) {
    echo "[" . date('Y-m-d H:i:s') . "] Processing scheduled_post {$post['id']} (carousel: {$post['carousel_id']})...\n";

    // Lock the row immediately to avoid race conditions
    $db->prepare("UPDATE scheduled_posts SET status = 'processing' WHERE id = ? AND status = 'scheduled'")
       ->execute([$post['id']]);

    if ($db->rowCount() === 0) {
        echo "  → Skipped (already processing by another worker)\n";
        continue;
    }

    // Fetch slides
    $slide_stmt = $db->prepare('SELECT * FROM slides WHERE carousel_id = ? ORDER BY slide_number ASC');
    $slide_stmt->execute([$post['carousel_id']]);
    $slides = $slide_stmt->fetchAll();

    if (empty($slides)) {
        $db->prepare("UPDATE scheduled_posts SET status = 'failed', error_message = 'No slides found' WHERE id = ?")
           ->execute([$post['id']]);
        echo "  → Failed: no slides\n";
        continue;
    }

    $platforms   = json_decode($post['platforms'] ?? '["instagram"]', true);
    $caption     = $post['caption_override'] ?? $post['caption'] ?? '';
    $hashtags    = json_decode($post['hashtags'] ?? '[]', true);
    $hashtags_str = implode(' ', (array)$hashtags);

    $all_ok = true;

    if (in_array('instagram', $platforms)) {
        try {
            $ig = instagram_publish($slides, $caption, $hashtags_str);

            $db->prepare(
                'UPDATE carousels SET post_id_instagram = ?, post_url = ?, status = "published", updated_at = NOW() WHERE id = ?'
            )->execute([$ig['post_id'], $ig['post_url'], $post['carousel_id']]);

            $db->prepare(
                "UPDATE scheduled_posts SET status = 'published', posted_at = NOW() WHERE id = ?"
            )->execute([$post['id']]);

            echo "  → Instagram OK: {$ig['post_url']}\n";
        } catch (Exception $e) {
            $all_ok = false;
            $err = $e->getMessage();
            error_log("[Scheduler] Instagram error for post {$post['id']}: $err");

            $db->prepare(
                "UPDATE scheduled_posts SET status = 'failed', error_message = ? WHERE id = ?"
            )->execute([$err, $post['id']]);

            echo "  → Instagram FAILED: $err\n";
        }
    }
}

echo "[" . date('Y-m-d H:i:s') . "] Done. Processed " . count($due_posts) . " post(s).\n";
