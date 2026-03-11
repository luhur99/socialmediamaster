<?php
/**
 * api/generate.php — POST /api/carousels/generate
 * Requires scope: carousel:generate
 */

require_once __DIR__ . '/../services/AiService.php';
require_once __DIR__ . '/../services/BudgetGuard.php';
require_once __DIR__ . '/../services/AuditLog.php';

// Image generation can take up to 3 minutes per slide
set_time_limit(300);

$api_key = authenticate_api_key(['carousel:generate']);
$body    = get_json_body();

// Validate input
$prompt = trim($body['prompt'] ?? '');
if (!$prompt) abort(400, 'prompt is required', 'invalid_input');
if (mb_strlen($prompt) > 2000) abort(400, 'prompt must be 2000 characters or fewer', 'invalid_input');

$slides_count = max(2, min(8, (int)($body['slides_count'] ?? 5)));
$template     = $body['template']  ?? 'tips';
$tone         = $body['tone']      ?? 'professional';
$language     = $body['language']  ?? 'Indonesian';
$brand_id     = $body['brand_id']  ?? null;
$platforms    = $body['platforms'] ?? ['instagram'];
$gen_hashtags = (bool)($body['generate_hashtags'] ?? true);

// Whitelist template & tone to prevent unexpected values
$allowed_templates = ['tips', 'story', 'product', 'educational', 'promotional'];
$allowed_tones     = ['professional', 'casual', 'friendly', 'inspirational', 'humorous'];
if (!in_array($template, $allowed_templates)) $template = 'tips';
if (!in_array($tone, $allowed_tones))         $tone = 'professional';

$cost_per_image = (float)env('COST_PER_IMAGE_USD', 0.04);
$estimated_cost = $slides_count * $cost_per_image;

// Budget check (atomic — also records cost to prevent race conditions)
check_and_record_budget($api_key, $estimated_cost);

$start = microtime(true);

// Generate text content via Gemini
$result = generate_carousel_content($prompt, $slides_count, $template, $tone, $language);

// Generate images per slide
$slides_out = [];
foreach ($result['slides'] as $slide) {
    try {
        $slide['image_url'] = generate_image($slide['image_prompt'] ?? $prompt);
    } catch (Exception $e) {
        error_log("[generate] Image failed slide {$slide['slide_number']}: " . $e->getMessage());
        $slide['image_url'] = "https://placehold.co/1024x1024/6366F1/white?text=Slide+" . $slide['slide_number'];
    }
    $slides_out[] = $slide;
}

// Persist to DB
$db           = get_db();
$carousel_id  = uuid4();

$db->prepare(
    'INSERT INTO carousels
     (id, workspace_id, created_by, brand_id, title, prompt, template, tone, language,
      slides_count, status, caption, hashtags, platforms, generation_cost_usd, created_at, updated_at)
     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW(), NOW())'
)->execute([
    $carousel_id,
    $api_key['workspace_id'],
    $api_key['id'],
    $brand_id,
    $result['title'],
    $prompt,
    $template,
    $tone,
    $language,
    $slides_count,
    'pending_approval',
    $result['caption'],
    json_encode($result['hashtags'] ?? []),
    json_encode($platforms),
    $estimated_cost,
]);

foreach ($slides_out as $slide) {
    $db->prepare(
        'INSERT INTO slides (id, carousel_id, slide_number, headline, body_text, image_prompt, image_url, created_at)
         VALUES (?, ?, ?, ?, ?, ?, ?, NOW())'
    )->execute([
        uuid4(),
        $carousel_id,
        $slide['slide_number'],
        $slide['headline']    ?? '',
        $slide['body_text']   ?? '',
        $slide['image_prompt'] ?? '',
        $slide['image_url']   ?? '',
    ]);
}

// Audit
write_audit($api_key, 'carousel.generate', 'success', $carousel_id, 'carousel', [
    'prompt' => mb_substr($prompt, 0, 100),
    'slides' => $slides_count,
    'cost'   => $estimated_cost,
]);

$gen_time_ms = (int)((microtime(true) - $start) * 1000);

json_response([
    'carousel_id'             => $carousel_id,
    'status'                  => 'pending_approval',
    'title'                   => $result['title'],
    'caption'                 => $result['caption'],
    'hashtags'                => $result['hashtags'] ?? [],
    'slides'                  => $slides_out,
    'estimated_cost_usd'      => $estimated_cost,
    'generation_time_ms'      => $gen_time_ms,
    'human_approval_required' => true,
]);
