<?php
/**
 * services/InstagramService.php
 * Publish carousels to Instagram via Meta Graph API v21.0
 *
 * Requirements:
 *   - Instagram Business or Creator account linked to a Facebook Page
 *   - Meta App with instagram_basic + instagram_content_publish permissions
 *   - Long-lived access token (valid ~60 days, refresh before expiry)
 *
 * .env keys needed:
 *   INSTAGRAM_ACCESS_TOKEN   — long-lived user access token
 *   INSTAGRAM_ACCOUNT_ID     — numeric Instagram Business Account ID
 *   APP_URL                  — public URL (images must be publicly reachable)
 */

define('IG_GRAPH_BASE', 'https://graph.facebook.com/v21.0');

// ─── Low-level HTTP helper ────────────────────────────────

function _ig_request(string $method, string $endpoint, array $params = [], int $timeout = 30): array {
    $url = IG_GRAPH_BASE . $endpoint;

    $ch = curl_init();
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => $timeout,
        CURLOPT_SSL_VERIFYPEER => true,
    ]);

    if ($method === 'POST') {
        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($params));
    } else {
        curl_setopt($ch, CURLOPT_URL, $url . '?' . http_build_query($params));
    }

    $body   = curl_exec($ch);
    $status = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $error  = curl_error($ch);
    curl_close($ch);

    if ($error) {
        throw new RuntimeException("Instagram cURL error: $error");
    }

    $data = json_decode($body, true);
    if (json_last_error() !== JSON_ERROR_NONE) {
        throw new RuntimeException("Instagram API returned invalid JSON (HTTP $status): " . substr($body, 0, 200));
    }
    if (isset($data['error'])) {
        $msg = $data['error']['message'] ?? 'Unknown error';
        $code = $data['error']['code'] ?? 0;
        throw new RuntimeException("Instagram API error $code: $msg");
    }

    return $data;
}

// ─── Step 1 — Create media container for a single image ──

function _ig_create_image_container(string $account_id, string $token, string $image_url, bool $is_carousel_item): string {
    $params = [
        'image_url'         => $image_url,
        'is_carousel_item'  => $is_carousel_item ? 'true' : 'false',
        'access_token'      => $token,
    ];

    $result = _ig_request('POST', "/{$account_id}/media", $params, 60);

    if (empty($result['id'])) {
        throw new RuntimeException("Instagram did not return container ID. Response: " . json_encode($result));
    }

    return $result['id'];
}

// ─── Step 2 — Wait for container to be ready ─────────────

function _ig_wait_for_container(string $container_id, string $token, int $max_tries = 10): void {
    for ($i = 0; $i < $max_tries; $i++) {
        $result = _ig_request('GET', "/{$container_id}", [
            'fields'       => 'status_code,status',
            'access_token' => $token,
        ]);

        $status = $result['status_code'] ?? '';

        if ($status === 'FINISHED') return;
        if ($status === 'ERROR' || $status === 'EXPIRED' || $status === 'PUBLISHED') {
            throw new RuntimeException("Instagram container $container_id in unexpected state: $status");
        }

        // IN_PROGRESS or PUBLISHED_PENDING — wait and retry
        sleep(3);
    }

    throw new RuntimeException("Instagram container {$container_id} did not finish processing after {$max_tries} attempts");
}

// ─── Step 3a — Create carousel container ─────────────────

function _ig_create_carousel_container(string $account_id, string $token, array $item_ids, string $caption): string {
    $params = [
        'media_type'   => 'CAROUSEL',
        'children'     => implode(',', $item_ids),
        'caption'      => $caption,
        'access_token' => $token,
    ];

    $result = _ig_request('POST', "/{$account_id}/media", $params, 60);

    if (empty($result['id'])) {
        throw new RuntimeException("Instagram did not return carousel container ID.");
    }

    return $result['id'];
}

// ─── Step 3b — Create single-image container ─────────────

function _ig_create_single_container(string $account_id, string $token, string $image_url, string $caption): string {
    $params = [
        'image_url'    => $image_url,
        'caption'      => $caption,
        'access_token' => $token,
    ];

    $result = _ig_request('POST', "/{$account_id}/media", $params, 60);

    if (empty($result['id'])) {
        throw new RuntimeException("Instagram did not return single image container ID.");
    }

    return $result['id'];
}

// ─── Step 4 — Publish container ──────────────────────────

function _ig_publish_container(string $account_id, string $token, string $creation_id): string {
    $result = _ig_request('POST', "/{$account_id}/media_publish", [
        'creation_id'  => $creation_id,
        'access_token' => $token,
    ], 60);

    if (empty($result['id'])) {
        throw new RuntimeException("Instagram publish did not return a media ID.");
    }

    return $result['id']; // Published post ID
}

// ─── Main publish function ────────────────────────────────
/**
 * Publishes a carousel (or single image) to Instagram.
 *
 * @param array  $slides       Array of ['image_url' => '...'] (public URLs)
 * @param string $caption      Caption text (max 2200 chars, max 30 hashtags)
 * @param string $hashtags_str Hashtag string to append to caption
 * @return array               ['post_id' => '...', 'post_url' => '...']
 */
function instagram_publish(array $slides, string $caption, string $hashtags_str = ''): array {
    $token      = env('INSTAGRAM_ACCESS_TOKEN', '');
    $account_id = env('INSTAGRAM_ACCOUNT_ID', '');

    if (!$token)      throw new RuntimeException('INSTAGRAM_ACCESS_TOKEN not configured in .env');
    if (!$account_id) throw new RuntimeException('INSTAGRAM_ACCOUNT_ID not configured in .env');

    // Build full caption
    $full_caption = $caption;
    if ($hashtags_str) {
        $full_caption .= "\n\n" . $hashtags_str;
    }
    // Instagram caption limit: 2200 chars
    $full_caption = mb_substr($full_caption, 0, 2200);

    // Filter slides with valid public image URLs
    $valid_slides = array_values(array_filter($slides, function($s) {
        $url = $s['image_url'] ?? '';
        return $url && str_starts_with($url, 'http') && !str_contains($url, 'placehold.co');
    }));

    $slide_count = count($valid_slides);
    if ($slide_count === 0) {
        throw new RuntimeException('No valid public image URLs found. Ensure APP_URL is a public domain and images are accessible from the internet.');
    }

    error_log("[Instagram] Publishing {$slide_count} slide(s) to account {$account_id}");

    if ($slide_count === 1) {
        // Single image post
        $container_id = _ig_create_single_container($account_id, $token, $valid_slides[0]['image_url'], $full_caption);
        _ig_wait_for_container($container_id, $token);
        $post_id = _ig_publish_container($account_id, $token, $container_id);
    } else {
        // Carousel post (2–10 images)
        $item_ids = [];
        foreach ($valid_slides as $slide) {
            $item_id = _ig_create_image_container($account_id, $token, $slide['image_url'], true);
            _ig_wait_for_container($item_id, $token);
            $item_ids[] = $item_id;
            error_log("[Instagram] Created container {$item_id} for " . $slide['image_url']);
        }

        $carousel_id = _ig_create_carousel_container($account_id, $token, $item_ids, $full_caption);
        _ig_wait_for_container($carousel_id, $token);
        $post_id     = _ig_publish_container($account_id, $token, $carousel_id);
    }

    $post_url = "https://www.instagram.com/p/{$post_id}/";
    error_log("[Instagram] Published successfully. Post ID: {$post_id}");

    return [
        'post_id'  => $post_id,
        'post_url' => $post_url,
    ];
}

// ─── Token info helper ───────────────────────────────────

function instagram_token_info(): array {
    $token = env('INSTAGRAM_ACCESS_TOKEN', '');
    if (!$token) throw new RuntimeException('INSTAGRAM_ACCESS_TOKEN not configured');

    return _ig_request('GET', '/me', [
        'fields'       => 'id,name,instagram_business_account',
        'access_token' => $token,
    ]);
}
