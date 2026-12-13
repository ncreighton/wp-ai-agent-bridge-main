# REST API reference

All routes live under:

```
/wp-json/ai-bridge/v1/
```

## Authentication

Requests are authenticated the standard WordPress way. From the browser, send
the REST nonce:

```js
fetch( '/wp-json/ai-bridge/v1/chat', {
    method: 'POST',
    credentials: 'same-origin',
    headers: {
        'Content-Type': 'application/json',
        'X-WP-Nonce': wpApiSettings.nonce,
    },
    body: JSON.stringify( { message: 'Hello' } ),
} );
```

From outside the browser, use [Application
Passwords](https://make.wordpress.org/core/2020/11/05/application-passwords-integration-guide/):

```bash
curl -u 'editor:xxxx xxxx xxxx xxxx xxxx xxxx' \
  -X POST https://example.com/wp-json/ai-bridge/v1/chat \
  -H 'Content-Type: application/json' \
  -d '{"message":"Hello"}'
```

Every route except `/chat` requires the capability set in **Required
capability** (default `edit_posts`). `/chat` additionally honours the **Allow
public chat** setting. `/status/test` requires `manage_options`.

## Common response headers

| Header | Meaning |
|---|---|
| `X-WPAIAB-RateLimit-Remaining` | Requests left in the current window. Absent when rate limiting is off. |

## Errors

Errors use the standard WordPress REST error envelope:

```json
{
  "code": "wpaiab_rate_limited",
  "message": "Rate limit exceeded: 30 requests per 3600 seconds.",
  "data": { "status": 429, "retry_after": 812 }
}
```

| Code | Status | Meaning |
|---|---|---|
| `wpaiab_forbidden` | 401 / 403 | Caller lacks the required capability. |
| `wpaiab_rate_limited` | 429 | Per-user request limit hit. `data.retry_after` is in seconds. |
| `wpaiab_quota_exceeded` | 429 | Daily token quota hit. |
| `wpaiab_not_configured` | 400 | No API key saved for the chosen provider. |
| `wpaiab_unknown_provider` | 400 | Provider slug not registered. |
| `wpaiab_unsupported` | 400 / 501 | Provider cannot do what was asked (e.g. embeddings). |
| `wpaiab_provider_error` | 502 | Upstream returned a non-2xx. `data.code` holds the upstream status. |
| `wpaiab_http_error` | 502 | Network failure reaching the provider. |
| `wpaiab_unparsable_analysis` | 502 | Model did not return valid JSON for an analysis. |

---

## `POST /chat`

Conversational completion.

**Body**

| Field | Type | Notes |
|---|---|---|
| `message` | string | A single user turn. Use this *or* `messages`. |
| `messages` | array | `[{ "role": "user"\|"assistant", "content": "…" }]`. |
| `system` | string | System prompt for this request. |
| `context` | integer | Post ID whose content is prepended as context. Drafts require read permission. |
| `provider` | string | `anthropic`, `openai`, `local`, or a registered slug. |
| `model` | string | Model override. |
| `max_tokens` | integer | 1–32000. |
| `temperature` | number | 0–2. |

**Response**

```json
{
  "content": "…",
  "model": "claude-sonnet-5",
  "provider": "anthropic",
  "usage": { "input_tokens": 412, "output_tokens": 96 }
}
```

---

## `POST /content`

Runs a named generation task over some text.

**Body**

| Field | Type | Notes |
|---|---|---|
| `task` | string | **Required.** See `GET /content/tasks`. |
| `text` | string | Source text. Required unless `post_id` is given. |
| `post_id` | integer | Read the source from this post. Requires `edit_post`. |
| `language` | string | **Required for `translate`.** e.g. `"French"`. |
| `instructions` | string | Extra author instructions. |
| `save` | boolean | Persist the result. Only valid for `excerpt`, `meta_description`, `keywords`. |
| `provider`, `model`, `max_tokens`, `temperature` | | As above. |

**Tasks:** `summarize`, `outline`, `rewrite`, `expand`, `shorten`, `proofread`,
`titles`, `excerpt`, `meta_description`, `keywords`, `translate`, `alt_text`,
`tone`.

**Response**

```json
{ "task": "meta_description", "result": "…", "post_id": 42, "saved": true }
```

### `GET /content/tasks`

```json
{ "tasks": [ { "slug": "summarize", "label": "Summarize" } ] }
```

Reflects the site's feature toggles — disabled features drop out of the list.

---

## `POST /analyze`

Structured analysis. The result is always parsed JSON, never prose.

**Body**

| Field | Type | Notes |
|---|---|---|
| `analysis` | string | **Required.** `sentiment`, `toxicity`, `spam`, `readability`, `seo`, `entities`. |
| `text` | string | Text to analyse. Required unless `post_id` is given. |
| `post_id` | integer | Analyse this post. |

**Response**

```json
{
  "analysis": "sentiment",
  "post_id": 0,
  "result": { "label": "positive", "score": 0.91, "rationale": "…" }
}
```

Result shapes by analysis:

| Analysis | Shape |
|---|---|
| `sentiment` | `{ label, score, rationale }` |
| `toxicity` | `{ score, categories[], rationale }` |
| `spam` | `{ score, is_spam, rationale }` |
| `readability` | `{ grade_level, score, issues[], suggestions[] }` |
| `seo` | `{ score, strengths[], issues[], suggestions[], keywords[] }` |
| `entities` | `{ people[], organizations[], places[], products[], other[] }` |

### `GET /analyze/types`

Lists the available analyses.

---

## `POST /embeddings`

**Body**

| Field | Type | Notes |
|---|---|---|
| `input` | string or array | **Required.** |
| `provider`, `model` | string | Optional. Defaults to a provider that supports embeddings. |

**Response**

```json
{ "model": "text-embedding-3-small", "dimensions": 1536, "vectors": [ [ 0.01 ] ] }
```

### `POST /embeddings/search`

| Field | Type | Notes |
|---|---|---|
| `query` | string | **Required.** |
| `limit` | integer | 1–50. Default 5. |
| `min_score` | number | −1 to 1. Default 0. |

```json
{
  "results": [
    { "post_id": 42, "title": "…", "url": "https://…", "excerpt": "…", "score": 0.83 }
  ]
}
```

Results the caller cannot read are filtered out before the response is sent.

### `POST /embeddings/index`

Indexes one post. Requires `edit_post` on the target.

```json
{ "post_id": 42, "chunks": 7 }
```

---

## `GET /status`

Configuration and health. Never returns credentials.

```json
{
  "version": "1.0.0",
  "default_provider": "anthropic",
  "fallback_provider": "openai",
  "providers": {
    "anthropic": {
      "label": "Anthropic (Claude)",
      "configured": true,
      "default_model": "claude-sonnet-5",
      "capabilities": [ "chat" ]
    }
  },
  "encryption": true,
  "rate_limit": { "enabled": true, "limit": 30, "window": 3600, "remaining": 28 },
  "features": { "seo": true },
  "indexed_chunks": 148
}
```

### `POST /status/test`

Administrators only. Sends a two-token prompt to verify credentials end to end.

```json
{ "ok": true, "reply": "ok", "duration_ms": 640 }
```
