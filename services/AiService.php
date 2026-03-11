<?php
/**
 * services/AiService.php
 * Gemini REST API for text + Stability AI for images.
 */

// ─── HTTP helpers ─────────────────────────────────────────

function curl_post_json(string $url, array $payload, int $timeout = 30): array {
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST           => true,
        CURLOPT_TIMEOUT        => $timeout,
        CURLOPT_HTTPHEADER     => ['Content-Type: application/json'],
        CURLOPT_POSTFIELDS     => json_encode($payload),
        CURLOPT_SSL_VERIFYPEER => true,
    ]);
    $body  = curl_exec($ch);
    $status = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $error  = curl_error($ch);
    curl_close($ch);

    if ($error) throw new RuntimeException("cURL error: $error");
    return ['status' => $status, 'body' => $body];
}

// ─── Prompt builder ───────────────────────────────────────

function build_carousel_prompt(string $prompt, int $slides_count, string $template, string $tone, string $language): string {
    return "Create a social media carousel with the following details:\n"
         . "- Topic: {$prompt}\n"
         . "- Number of slides: {$slides_count}\n"
         . "- Template type: {$template}\n"
         . "- Tone: {$tone}\n"
         . "- Language: {$language}\n\n"
         . "Generate exactly {$slides_count} slides. For each slide provide:\n"
         . "1. A compelling headline (max 10 words)\n"
         . "2. Body text (max 30 words)\n"
         . "3. An image generation prompt (descriptive, visual, professional)\n\n"
         . "Also generate:\n"
         . "- A carousel title (max 60 chars)\n"
         . "- An Instagram caption (engaging, with call-to-action, max 300 chars)\n"
         . "- 10-15 relevant hashtags\n\n"
         . "Return ONLY valid JSON in this exact format:\n"
         . "{\n"
         . '  "title": "...",' . "\n"
         . '  "caption": "...",' . "\n"
         . '  "hashtags": ["#tag1", "#tag2"],' . "\n"
         . '  "slides": [' . "\n"
         . '    {' . "\n"
         . '      "slide_number": 1,' . "\n"
         . '      "headline": "...",' . "\n"
         . '      "body_text": "...",' . "\n"
         . '      "image_prompt": "..."' . "\n"
         . '    }' . "\n"
         . '  ]' . "\n"
         . '}';
}

// ─── Gemini ───────────────────────────────────────────────

function _generate_with_gemini(string $prompt, int $slides_count, string $template, string $tone, string $language): array {
    $api_key = env('GEMINI_API_KEY', '');
    $model   = env('GEMINI_MODEL', 'gemini-2.5-flash');
    $url     = "https://generativelanguage.googleapis.com/v1beta/models/{$model}:generateContent?key=" . urlencode($api_key);

    $system_prompt = "You are a professional social media content strategist. "
                   . "Generate engaging carousel content with clear structure. "
                   . "Always respond in valid JSON format as specified.";

    $payload = [
        'system_instruction' => ['parts' => [['text' => $system_prompt]]],
        'contents'           => [['parts' => [['text' => build_carousel_prompt($prompt, $slides_count, $template, $tone, $language)]]]],
        'generationConfig'   => [
            'temperature'      => 0.7,
            'responseMimeType' => 'application/json',
        ],
    ];

    $response = curl_post_json($url, $payload, 60);

    if ($response['status'] !== 200) {
        throw new RuntimeException("Gemini error {$response['status']}: " . substr($response['body'], 0, 300));
    }

    $data = json_decode($response['body'], true);
    if (!$data || !isset($data['candidates'][0]['content']['parts'][0]['text'])) {
        throw new RuntimeException("Unexpected Gemini response structure");
    }

    $text   = $data['candidates'][0]['content']['parts'][0]['text'];
    $result = json_decode($text, true);

    if (!$result || !isset($result['slides'])) {
        throw new RuntimeException("Gemini returned invalid JSON: " . substr($text, 0, 200));
    }

    return $result;
}

// ─── Main text generation (provider: gemini | pollinations | mock) ────

function generate_carousel_content(string $prompt, int $slides_count, string $template, string $tone, string $language): array {
    $text_provider = env('TEXT_PROVIDER', 'gemini');

    if ($text_provider === 'pollinations') {
        try {
            return _generate_with_pollinations_text($prompt, $slides_count, $template, $tone, $language);
        } catch (Exception $e) {
            error_log('[AiService] Pollinations text failed: ' . $e->getMessage());
        }
    }

    $gemini_key = env('GEMINI_API_KEY', '');
    if ($text_provider === 'gemini' && $gemini_key) {
        try {
            return _generate_with_gemini($prompt, $slides_count, $template, $tone, $language);
        } catch (Exception $e) {
            error_log('[AiService] Gemini failed: ' . $e->getMessage());
        }
    }

    return _mock_carousel($prompt, $slides_count);
}

// ─── Gemini image generation (nano-banana-pro-preview) ───

function _generate_with_gemini_image(string $image_prompt): string {
    $api_key = env('GEMINI_API_KEY', '');
    if (!$api_key) throw new RuntimeException('No Gemini API key');

    $model = env('GEMINI_IMAGE_MODEL', 'nano-banana-pro-preview');
    $url   = "https://generativelanguage.googleapis.com/v1beta/models/{$model}:generateContent?key=" . urlencode($api_key);

    $payload = [
        'contents'         => [['parts' => [['text' => $image_prompt]]]],
        'generationConfig' => ['responseModalities' => ['IMAGE', 'TEXT']],
    ];

    $response = curl_post_json($url, $payload, 60);

    if ($response['status'] !== 200) {
        throw new RuntimeException("Gemini image error {$response['status']}: " . substr($response['body'], 0, 300));
    }

    $data  = json_decode($response['body'], true);
    $parts = $data['candidates'][0]['content']['parts'] ?? [];
    $b64   = null;
    foreach ($parts as $part) {
        if (isset($part['inlineData']['data'])) {
            $b64 = $part['inlineData']['data'];
            break;
        }
    }

    if (!$b64) {
        throw new RuntimeException("Gemini image returned no image data: " . substr($response['body'], 0, 300));
    }

    return base64_decode($b64); // raw JPEG bytes
}

// ─── Stability AI image generation ────────────────────────

function _generate_with_stability(string $image_prompt): string {
    $api_key = env('STABILITY_API_KEY', '');
    if (!$api_key) throw new RuntimeException('No Stability API key');

    $ch = curl_init('https://api.stability.ai/v2beta/stable-image/generate/core');
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST           => true,
        CURLOPT_TIMEOUT        => 90,
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_HTTPHEADER     => [
            'Authorization: Bearer ' . $api_key,
            'Accept: image/*',
        ],
        CURLOPT_POSTFIELDS => [
            'prompt'        => $image_prompt,
            'aspect_ratio'  => '1:1',
            'output_format' => 'png',
        ],
    ]);

    $body   = curl_exec($ch);
    $status = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $error  = curl_error($ch);
    curl_close($ch);

    if ($error) throw new RuntimeException("cURL image error: $error");
    if ($status !== 200) {
        throw new RuntimeException("Stability AI error $status: " . substr($body, 0, 200));
    }

    return $body; // raw PNG bytes
}

// ─── Pollinations AI (gen.pollinations.ai) ──────────────
// Docs: https://enter.pollinations.ai/api/docs
// Base URL: https://gen.pollinations.ai
// Auth: Authorization: Bearer sk_... or ?key=sk_...

function _pollinations_url(string $image_prompt): string {
    $api_key = env('POLLINATIONS_API_KEY', '');
    $model   = env('POLLINATIONS_IMAGE_MODEL', 'flux');
    $encoded = rawurlencode(mb_substr($image_prompt, 0, 500));
    $seed    = mt_rand(1, 999999);
    $url     = "https://gen.pollinations.ai/image/{$encoded}?width=1024&height=1024&seed={$seed}&model={$model}&enhance=false";
    if ($api_key) {
        $url .= '&key=' . urlencode($api_key);
    }
    return $url;
}

function _generate_with_pollinations(string $image_prompt): string {
    $api_key = env('POLLINATIONS_API_KEY', '');
    $model   = env('POLLINATIONS_IMAGE_MODEL', 'flux');
    $encoded = rawurlencode(mb_substr($image_prompt, 0, 500));
    $seed    = mt_rand(1, 999999);
    $url     = "https://gen.pollinations.ai/image/{$encoded}?width=1024&height=1024&seed={$seed}&model={$model}&enhance=false";

    $headers = ['Accept: image/jpeg, image/png, */*'];
    if ($api_key) {
        $headers[] = 'Authorization: Bearer ' . $api_key;
    }

    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_TIMEOUT        => 120,
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_HTTPHEADER     => $headers,
    ]);
    $body   = curl_exec($ch);
    $status = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $error  = curl_error($ch);
    curl_close($ch);

    if ($error) throw new RuntimeException("Pollinations cURL error: $error");
    if ($status === 401) throw new RuntimeException('Pollinations: API key missing or invalid (401)');
    if ($status === 402) throw new RuntimeException('Pollinations: insufficient pollen balance (402)');
    if ($status !== 200 || strlen($body) < 1000) {
        throw new RuntimeException("Pollinations error $status: " . substr($body, 0, 200));
    }

    return $body; // raw image bytes (JPEG or PNG)
}

// ─── Pollinations text generation (OpenAI-compatible) ────

function _generate_with_pollinations_text(string $prompt, int $slides_count, string $template, string $tone, string $language): array {
    $api_key = env('POLLINATIONS_API_KEY', '');
    if (!$api_key) throw new RuntimeException('No Pollinations API key');

    $model = env('POLLINATIONS_TEXT_MODEL', 'openai');
    $url   = 'https://gen.pollinations.ai/v1/chat/completions';

    $payload = [
        'model'    => $model,
        'messages' => [
            [
                'role'    => 'system',
                'content' => 'You are a professional social media content strategist. Generate engaging carousel content with clear structure. Always respond in valid JSON format as specified.',
            ],
            [
                'role'    => 'user',
                'content' => build_carousel_prompt($prompt, $slides_count, $template, $tone, $language),
            ],
        ],
        'response_format' => ['type' => 'json_object'],
    ];

    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST           => true,
        CURLOPT_TIMEOUT        => 60,
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_HTTPHEADER     => [
            'Content-Type: application/json',
            'Authorization: Bearer ' . $api_key,
        ],
        CURLOPT_POSTFIELDS => json_encode($payload),
    ]);
    $body   = curl_exec($ch);
    $status = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $error  = curl_error($ch);
    curl_close($ch);

    if ($error) throw new RuntimeException("Pollinations text cURL error: $error");
    if ($status === 401) throw new RuntimeException('Pollinations text: invalid API key (401)');
    if ($status === 402) throw new RuntimeException('Pollinations text: insufficient pollen balance (402)');
    if ($status !== 200) {
        throw new RuntimeException("Pollinations text error {$status}: " . substr($body, 0, 300));
    }

    $data = json_decode($body, true);
    $text = $data['choices'][0]['message']['content'] ?? null;
    if (!$text) throw new RuntimeException('Pollinations text: empty response');

    $result = json_decode($text, true);
    if (!$result || !isset($result['slides'])) {
        throw new RuntimeException('Pollinations text: invalid JSON: ' . substr($text, 0, 200));
    }

    return $result;
}

// ─── Main image generator ────────────────────────────────────────────
// IMAGE_PROVIDER env options:
//   gemini            — Gemini image generation (default)
//   stability         — Stability AI (paid, high quality)
//   pollinations_url  — return Pollinations CDN URL directly, no download (fast)
//   pollinations      — download from gen.pollinations.ai and serve locally

function generate_image(string $image_prompt): string {
    $provider    = env('IMAGE_PROVIDER', 'gemini');
    $uploads_dir = __DIR__ . '/../uploads';
    if (!is_dir($uploads_dir)) mkdir($uploads_dir, 0755, true);

    // Pollinations URL mode: return direct CDN URL, zero wait time (no download)
    if ($provider === 'pollinations_url') {
        return _pollinations_url($image_prompt);
    }

    $image_bytes = null;
    $ext         = 'jpg';

    // Gemini Imagen (default)
    if ($provider === 'gemini') {
        try {
            $image_bytes = _generate_with_gemini_image($image_prompt);
        } catch (Exception $e) {
            error_log("[AiService] Gemini Imagen failed: " . $e->getMessage());
        }
    }

    // Stability AI
    if ($image_bytes === null && $provider === 'stability') {
        try {
            $image_bytes = _generate_with_stability($image_prompt);
            $ext         = 'png';
        } catch (Exception $e) {
            error_log("[AiService] Stability AI failed: " . $e->getMessage());
        }
    }

    // Pollinations AI download fallback
    if ($image_bytes === null && $provider === 'pollinations') {
        try {
            $image_bytes = _generate_with_pollinations($image_prompt);
            $ext         = 'png';
        } catch (Exception $e) {
            error_log("[AiService] Pollinations failed: " . $e->getMessage());
        }
    }

    if ($image_bytes === null) {
        return 'https://placehold.co/1024x1024/6366F1/white?text=Image+Unavailable';
    }

    $filename = bin2hex(random_bytes(16)) . '.' . $ext;
    file_put_contents($uploads_dir . '/' . $filename, $image_bytes);

    return rtrim(env('APP_URL', 'http://localhost:8001'), '/') . '/uploads/' . $filename;
}

// ─── Mock fallback ────────────────────────────────────────

function _mock_carousel(string $prompt, int $slides_count): array {
    $slides = [];
    for ($i = 1; $i <= $slides_count; $i++) {
        $slides[] = [
            'slide_number' => $i,
            'headline'     => "Tip #{$i}: " . mb_substr($prompt, 0, 30),
            'body_text'    => "Konten slide {$i} untuk: " . mb_substr($prompt, 0, 60) . ". [MOCK DATA]",
            'image_prompt' => "Professional illustration for slide {$i} about " . mb_substr($prompt, 0, 30),
            'image_url'    => "https://placehold.co/1024x1024/6366F1/white?text=Slide+{$i}",
        ];
    }
    return [
        'title'    => '[MOCK] ' . mb_substr($prompt, 0, 50),
        'caption'  => mb_substr($prompt, 0, 100) . ' #productivity #tips',
        'hashtags' => ['#tips', '#productivity', '#socialmedia', '#content', '#mock'],
        'slides'   => $slides,
    ];
}
