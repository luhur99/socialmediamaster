# Pollinations API — Complete Reference for AI Agents

> Source: https://enter.pollinations.ai/api/docs  
> Version: v0.3.0 (OAS 3.1.0)  
> Last updated: March 2026

---

## 1. Overview

Pollinations is a multi-modal AI generation API. It generates **text, images, video, and audio** from a single base URL. The text API is **fully OpenAI-compatible** — any OpenAI SDK works by changing the base URL.

**Base URL:** `https://gen.pollinations.ai`  
**API Key Portal:** https://enter.pollinations.ai/  
**Media Storage Base URL:** `https://media.pollinations.ai`

### Endpoint Summary

| Type | Method | Endpoint | Returns |
|------|--------|----------|---------|
| Text (OpenAI-compat) | POST | `/v1/chat/completions` | JSON |
| Text (Simple) | GET | `/text/{prompt}` | plain text |
| Image | GET | `/image/{prompt}` | JPEG / PNG |
| Video | GET | `/video/{prompt}` | MP4 |
| Audio / TTS | GET | `/audio/{text}` | MP3 |
| Audio / TTS (OpenAI-compat) | POST | `/v1/audio/speech` | MP3 |
| Transcription | POST | `/v1/audio/transcriptions` | JSON |
| List Text Models | GET | `/v1/models` or `/text/models` | JSON |
| List Image/Video Models | GET | `/image/models` | JSON |
| List Audio Models | GET | `/audio/models` | JSON |

---

## 2. Authentication

All **generation** endpoints require an API key. **Model listing** endpoints (`/v1/models`, `/image/models`, etc.) are public and require no auth.

### Key Types

| Prefix | Type | Use case | Rate limit |
|--------|------|----------|------------|
| `sk_` | Secret | Server-side only | None (full access) |
| `pk_` | Publishable | Client/frontend (beta) | 1 pollen per IP per hour |

> ⚠️ Never expose `sk_` keys in client-side code or public repositories.

### Authentication Methods

```http
# Option 1 — Authorization Header (recommended)
Authorization: Bearer YOUR_API_KEY

# Option 2 — Query parameter
GET https://gen.pollinations.ai/image/a+cat?key=YOUR_API_KEY
```

### PHP Example (cURL)
```php
curl_setopt($ch, CURLOPT_HTTPHEADER, [
    'Authorization: Bearer ' . $api_key,
    'Content-Type: application/json',
]);
```

---

## 3. Image Generation

### Endpoint
```
GET https://gen.pollinations.ai/image/{prompt}
```

### Path Parameter
| Param | Type | Required | Description |
|-------|------|----------|-------------|
| `prompt` | string (URL-encoded) | ✅ | Text description of image to generate. Max ~500 chars recommended. |

### Query Parameters

| Param | Type | Default | Description |
|-------|------|---------|-------------|
| `model` | string | `zimage` | Image model to use (see model list below) |
| `width` | integer | — | Width in pixels |
| `height` | integer | — | Height in pixels |
| `seed` | integer (-1 to 2147483647) | random | `-1` = random. Supported by: `flux`, `zimage`, `seedream`, `klein`, `seedance` |
| `enhance` | boolean | false | AI improves your prompt before generation |
| `negative_prompt` | string | — | What to avoid. Only `flux` and `zimage` support this |
| `safe` | boolean | false | Enable safety content filters |
| `quality` | enum | — | `low` / `medium` / `high` / `hd`. Only for `gptimage` and `gptimage-large` |
| `image` | string (URL) | — | Reference image URL for editing/style. Multiple: separate with `\|` or `,`. See notes below |
| `transparent` | boolean | false | Transparent background. Only `gptimage` and `gptimage-large` |
| `key` | string | — | API key (alternative to Authorization header) |

#### `image` parameter — model support
- **Editing / style reference:** `kontext`, `gptimage`, `seedream`, `klein`, `nanobanana`
- **Video starting frame:** first URL = start frame, second URL = end frame (interpolation, `veo` only)

### Available Image Models

| Model | Notes |
|-------|-------|
| `zimage` | Default |
| `flux` | Supports `seed`, `negative_prompt` |
| `flux-2-dev` | — |
| `kontext` | Supports image editing via `image` param |
| `nanobanana` | — |
| `nanobanana-2` | — |
| `nanobanana-pro` | — |
| `seedream` | Supports `seed`, image reference |
| `seedream-pro` | — |
| `seedream5` | — |
| `gptimage` | Supports `quality`, `transparent`, image editing |
| `gptimage-large` | Supports `quality`, `transparent`, image editing |
| `klein` | Supports `seed`, image reference |
| `klein-large` | — |
| `imagen-4` | — |
| `grok-imagine` | — |
| `dirtberry` | — |

> Get live model list (with pricing & capabilities): `GET https://gen.pollinations.ai/image/models`

### Response
- **200:** Raw image bytes (`image/jpeg` or `image/png`)
- **400:** Bad request (invalid params)
- **401:** Missing/invalid API key
- **402:** Insufficient pollen balance
- **403:** Permission denied for this model
- **429:** Rate limited
- **500:** Server error

### Examples

```bash
# Simple browser URL — no code needed
https://gen.pollinations.ai/image/a%20cat%20in%20space?model=flux

# HTML img tag
<img src="https://gen.pollinations.ai/image/a%20cat%20in%20space?model=flux" />

# curl with auth
curl -H "Authorization: Bearer sk_..." \
  "https://gen.pollinations.ai/image/sunset%20over%20mountains?model=flux&width=1080&height=1080&seed=42&enhance=true" \
  -o output.jpg
```

### PHP Download Example
```php
$api_key = 'sk_...';
$prompt  = rawurlencode('a cat in space, digital art');
$seed    = rand(1, 999999);
$url     = "https://gen.pollinations.ai/image/{$prompt}?width=1080&height=1080&model=flux&seed={$seed}&enhance=true";

$ch = curl_init($url);
curl_setopt_array($ch, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_FOLLOWLOCATION => true,
    CURLOPT_TIMEOUT        => 120,
    CURLOPT_SSL_VERIFYPEER => true,
    CURLOPT_HTTPHEADER     => ["Authorization: Bearer {$api_key}"],
]);
$image_bytes = curl_exec($ch);
$status      = curl_getinfo($ch, CURLINFO_HTTP_CODE);
curl_close($ch);

if ($status === 200 && strlen($image_bytes) > 1000) {
    file_put_contents('output.jpg', $image_bytes);
}
```

---

## 4. Video Generation

### Endpoint
```
GET https://gen.pollinations.ai/video/{prompt}
```

### Query Parameters

| Param | Type | Description |
|-------|------|-------------|
| `model` | string | Video model (see list below) |
| `width` / `height` | integer | Mapped to nearest resolution tier (480p/720p/1080p) |
| `duration` | integer (1–10) | Duration in seconds. `veo`: 4/6/8s. `seedance`: 2–10s. `wan`: 2–15s. `ltx-2`: ~10s max |
| `aspectRatio` | string | `16:9` or `9:16`. If not set, derived from width/height |
| `audio` | boolean | Generate audio track. `wan` and `ltx-2` always generate audio. `veo`: set `true` to enable |
| `image` | string (URL) | Reference frame(s). For `veo`: first = start frame, second = end frame |
| `seed` | integer | Reproducible results (where supported) |

### Available Video Models

| Model | Notes |
|-------|-------|
| `veo` | Supports image-to-video, audio toggle, 4/6/8s durations |
| `seedance` | 2–10s duration |
| `seedance-pro` | — |
| `wan` | 2–15s, always generates audio |
| `ltx-2` | Up to ~10s, always generates audio |
| `grok-video` | — |

### Example
```bash
https://gen.pollinations.ai/video/sunset%20timelapse?model=veo&duration=4&aspectRatio=16:9
```

---

## 5. Text Generation

### 5a. OpenAI-Compatible (POST)

```
POST https://gen.pollinations.ai/v1/chat/completions
```

Fully compatible with the OpenAI Chat Completions API. Drop-in replacement — just change `baseURL`.

**Request Body (JSON):**

| Field | Type | Required | Description |
|-------|------|----------|-------------|
| `messages` | array | ✅ | Array of `{role, content}` objects |
| `model` | string | — | Text model ID (default: `openai`) |
| `stream` | boolean | — | Stream via SSE |
| `temperature` | number (0–2) | — | Randomness |
| `max_tokens` | integer | — | Max output tokens |
| `response_format` | object | — | `{"type": "json_object"}` for structured JSON |
| `tools` / `functions` | array | — | Function calling (model-dependent) |

**Response (200):**
```json
{
  "id": "chatcmpl-abc123",
  "object": "chat.completion",
  "created": 1700000000,
  "model": "openai",
  "choices": [{
    "index": 0,
    "message": { "role": "assistant", "content": "Hello!" },
    "finish_reason": "stop"
  }],
  "usage": { "prompt_tokens": 10, "completion_tokens": 12, "total_tokens": 22 }
}
```

**OpenAI SDK usage (Node.js):**
```javascript
import OpenAI from 'openai';
const client = new OpenAI({
  apiKey: 'sk_...',
  baseURL: 'https://gen.pollinations.ai',
});
const res = await client.chat.completions.create({
  model: 'openai',
  messages: [{ role: 'user', content: 'Hello!' }],
});
```

**PHP cURL:**
```php
$payload = [
    'model'    => 'openai',
    'messages' => [
        ['role' => 'system', 'content' => 'You are a helpful assistant.'],
        ['role' => 'user',   'content' => $user_prompt],
    ],
    'response_format' => ['type' => 'json_object'],
];
// POST to https://gen.pollinations.ai/v1/chat/completions
// with Authorization: Bearer sk_...
```

### 5b. Simple Text (GET)

```
GET https://gen.pollinations.ai/text/{prompt}
```

Returns plain text. Simpler alternative for quick prototyping.

| Param | Type | Description |
|-------|------|-------------|
| `model` | string | Text model ID |
| `seed` | integer | Reproducible output |
| `system` | string | System prompt |
| `json` | boolean | Return valid JSON |
| `temperature` | number (0–2) | Randomness |
| `stream` | boolean | SSE streaming |

### Available Text Models (partial)

| Model | Notes |
|-------|-------|
| `openai` | GPT-based, general purpose |
| `openai-fast` | Faster variant |
| `openai-large` | Larger/more capable variant |
| `mistral` | Mistral AI |
| `qwen-coder` | Code-focused |
| `gemini` | Google Gemini |
| `deepseek` | DeepSeek |
| `claude-hybridspace` | Anthropic Claude variant |

> Full list: `GET https://gen.pollinations.ai/text/models`

---

## 6. Audio Generation

### 6a. Simple TTS / Music (GET)

```
GET https://gen.pollinations.ai/audio/{text}
```

Returns MP3. Works for both TTS and music generation.

| Param | Description |
|-------|-------------|
| `voice` | Voice name (see list below) |
| `model` | Audio model ID |

**Available Voices:**
`alloy`, `echo`, `fable`, `onyx`, `nova`, `shimmer`, `ash`, `ballad`, `coral`, `sage`, `verse`, `rachel`, `domi`, `bella`, `elli`, `charlotte`, `dorothy`, `sarah`, `emily`, `lily`, `matilda`, `adam`, `antoni`, `arnold`, `josh`, `sam`, `daniel`, `charlie`, `james`, `fin`, `callum`, `liam`, `george`, `brian`, `bill`

```bash
curl "https://gen.pollinations.ai/audio/Hello%20world?voice=nova" \
  -H "Authorization: Bearer sk_..." -o speech.mp3
```

### 6b. OpenAI-Compatible TTS (POST)

```
POST https://gen.pollinations.ai/v1/audio/speech
```

Drop-in for OpenAI's TTS API.

### 6c. Transcription (POST)

```
POST https://gen.pollinations.ai/v1/audio/transcriptions
```

Speech-to-text. Returns JSON.

---

## 7. Account & Balance

All require authentication (`sk_` key with appropriate permissions).

| Endpoint | Description |
|----------|-------------|
| `GET /account/profile` | Name, email, tier, creation date |
| `GET /account/balance` | Current pollen balance |
| `GET /account/usage` | Per-request history with costs |
| `GET /account/usage/daily` | Daily aggregated usage |
| `GET /account/key` | API key validity, type, permissions |

---

## 8. Media Storage

**Base URL:** `https://media.pollinations.ai`

Content-addressed storage — file is identified by its content hash.

| Method | Endpoint | Description |
|--------|----------|-------------|
| POST | `/upload` | Upload file → receive content-addressed URL |
| GET | `/{hash}` | Retrieve file by hash |
| HEAD | `/{hash}` | Check existence |
| GET | `/{hash}/metadata` | Size, type, dimensions |
| DELETE | `/{hash}` | Delete file |

---

## 9. Error Format

All errors return consistent JSON:

```json
{
  "status": 401,
  "success": false,
  "error": {
    "code": "UNAUTHORIZED",
    "message": "Description of what went wrong"
  }
}
```

| HTTP Code | Meaning |
|-----------|---------|
| 400 | Invalid parameters or malformed request |
| 401 | Missing or invalid API key |
| 402 | Insufficient pollen balance |
| 403 | API key lacks required permission |
| 429 | Rate limited — slow down |
| 500 | Internal server error |

---

## 10. Bring Your Own Pollen (BYOP)

BYOP lets your app's users authenticate with their own Pollinations account so they pay for their own usage. Your infrastructure cost = $0.

### Flow
1. Redirect user to: `https://enter.pollinations.ai/authorize?redirect_url=https://yourapp.com&app_key=pk_yourkey`
2. User logs in and approves
3. User is redirected to: `https://yourapp.com#api_key=sk_tempkey`
4. Read key from URL fragment (never hits server logs)

### Authorize URL Parameters

| Param | Description | Example |
|-------|-------------|---------|
| `redirect_url` | Your app's callback URL | `https://myapp.com` |
| `app_key` | Your publishable key (optional, shows app name on consent screen) | `pk_abc123` |
| `models` | Restrict to specific models | `flux,openai,gptimage` |
| `budget` | Max pollen the temp key can spend | `10` |
| `expiry` | Key lifetime in days (default: 30) | `7` |
| `permissions` | Account access scopes | `profile,balance,usage` |

### JavaScript Example
```javascript
// Step 1: Send user to auth
const params = new URLSearchParams({
  redirect_url: location.href,
  app_key: 'pk_yourkey',
  models: 'flux,openai',
  budget: '5',
  expiry: '7',
});
window.location.href = `https://enter.pollinations.ai/authorize?${params}`;

// Step 2: After redirect, grab key from fragment
const apiKey = new URLSearchParams(location.hash.slice(1)).get('api_key');

// Step 3: Use the user's pollen
const res = await fetch('https://gen.pollinations.ai/v1/chat/completions', {
  method: 'POST',
  headers: {
    'Authorization': `Bearer ${apiKey}`,
    'Content-Type': 'application/json',
  },
  body: JSON.stringify({
    model: 'openai',
    messages: [{ role: 'user', content: 'Hello!' }],
  }),
});
```

---

## 11. Quick Reference for AI Agents

### Generate image → return URL (no download)
```
https://gen.pollinations.ai/image/{URL_ENCODED_PROMPT}?model=flux&width=1080&height=1080&seed={RANDOM}&enhance=true&key={API_KEY}
```

### Generate image → download bytes (PHP)
```php
$url = "https://gen.pollinations.ai/image/" . rawurlencode($prompt)
     . "?width=1080&height=1080&model=flux&seed=" . rand(1,999999) . "&enhance=true";
// GET request with: Authorization: Bearer {sk_key}
// Response: raw JPEG/PNG bytes
```

### Generate text (OpenAI-compatible, PHP)
```php
// POST https://gen.pollinations.ai/v1/chat/completions
// Header: Authorization: Bearer {sk_key}
// Body: {"model":"openai","messages":[...],"response_format":{"type":"json_object"}}
```

### Generate TTS
```
GET https://gen.pollinations.ai/audio/{URL_ENCODED_TEXT}?voice=nova
Header: Authorization: Bearer {sk_key}
→ returns MP3 bytes
```

### Discover models
```
GET https://gen.pollinations.ai/image/models   (no auth needed)
GET https://gen.pollinations.ai/text/models    (no auth needed)
GET https://gen.pollinations.ai/audio/models   (no auth needed)
```

---

*Source: https://enter.pollinations.ai/api/docs — Pollinations API v0.3.0*
