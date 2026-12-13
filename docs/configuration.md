# Configuration reference

Everything lives in one option, `wpaiab_settings`, and is edited at
**AI Bridge → Settings**. API keys are stored encrypted; every other value is
plain.

Read a value in code with `wpaiab_get_setting( 'key' )`.

## AI providers

| Setting | Default | Notes |
|---|---|---|
| `default_provider` | `anthropic` | Used when a request does not name one. |
| `fallback_provider` | *(none)* | Retried **only** on transport or upstream failure — never on a bad key or a validation error. |
| `anthropic_api_key` | — | Encrypted. |
| `anthropic_model` | `claude-sonnet-5` | Opus 5 / Sonnet 5 / Haiku 4.5. |
| `openai_api_key` | — | Encrypted. |
| `openai_model` | `gpt-4o-mini` | |
| `openai_embedding_model` | `text-embedding-3-small` | |
| `local_base_url` | `http://localhost:11434/v1` | Any OpenAI-compatible endpoint. |
| `local_api_key` | — | Encrypted. Usually blank for a local server. |
| `local_model` | `llama3.1` | |

### Choosing a model

Sonnet 5 is the right default for editorial work. Drop to Haiku 4.5 for
high-volume, low-stakes jobs like comment scoring or bulk alt text, where the
per-call cost matters more than nuance. Reach for Opus 5 when the output is
going in front of readers with little editing.

### Vision

Alt text needs a provider that can read images. Anthropic and OpenAI can; the
local provider is treated as text-only, because a self-hosted Llama or Mistral
build usually is. If you run a local vision model, say so with a tiny plugin:

```php
add_filter( 'wpaiab_providers', function ( $providers ) {
    $providers['local'] = new class extends WPAIAB\Providers\Local_Provider {
        public function supports_vision() {
            return true;
        }
    };

    return $providers;
} );
```

## Generation defaults

| Setting | Default | Notes |
|---|---|---|
| `system_prompt` | *(empty)* | Prepended to **every** request. Describe your site, audience and house style here. |
| `max_tokens` | `1024` | Per-request cap on the response. |
| `temperature` | `0.7` | Analyses override this to `0` for reliable JSON. |
| `request_timeout` | `60` | Seconds. Raise it for long documents on a slow local model. |

## Access and rate limits

| Setting | Default | Notes |
|---|---|---|
| `required_capability` | `edit_posts` | Capability needed for any AI feature. Set to `manage_options` to restrict to admins. |
| `allow_public_chat` | `false` | **Read the warning below.** |
| `public_chat_capability` | *(empty)* | Optional capability gate for the chat route specifically. |
| `rate_limit_enabled` | `true` | Sliding window, per user; per hashed IP for anonymous callers. |
| `rate_limit_requests` | `30` | Administrators get 10× this. |
| `rate_limit_window` | `3600` | Seconds. |
| `daily_token_quota` | `0` | Rolling 24 hours, per user. `0` disables it. |

> **On public chat.** Turning `allow_public_chat` on lets logged-out visitors
> spend your API budget. Keep rate limiting enabled, set a conservative
> `rate_limit_requests`, prefer a cheap model, and watch the activity log for
> the first few days. The `daily_token_quota` cannot help you here — it is
> counted per user, and anonymous callers have no user ID.

## Features

| Setting | Default | Notes |
|---|---|---|
| `enable_content_assistant` | `true` | Block editor sidebar and classic meta box. |
| `enable_seo` | `true` | Meta description and keyword fields. Defers to Yoast/Rank Math/SEOPress/AIOSEO for the `<meta>` tag. |
| `enable_alt_text` | `true` | Needs a vision-capable provider. |
| `enable_translation` | `true` | Adds the `translate` task. |
| `enable_embeddings` | `false` | Indexes published posts in the background on save. Needs an embeddings-capable provider. |
| `enable_chat_widget` | `false` | Floating front-end launcher. |
| `chat_widget_greeting` | *(empty)* | First assistant message. |
| `enable_comment_moderation` | `false` | **Two API calls per incoming comment.** |
| `comment_moderation_action` | `flag` | `flag` (hold for review), `spam`, or `reject`. |
| `comment_toxicity_threshold` | `0.7` | Acts at or above this score. Lower is stricter. |

Start comment moderation on `flag` and watch the **AI score** column on the
comments screen for a week before you switch to `spam` or `reject`. If the
provider is unreachable, moderation fails open — comments go through
untouched rather than being blocked.

## Logging and privacy

| Setting | Default | Notes |
|---|---|---|
| `logging_enabled` | `true` | Writes a row per request: provider, model, route, tokens, duration, outcome. |
| `log_request_bodies` | `false` | Stores the prompt and response text. Off by default for a reason. |
| `log_retention_days` | `30` | A daily cron prunes older rows. `0` keeps everything. |
| `anonymize_logs` | `true` | Records `user_id = 0`. **Disables per-user token quotas.** |
| `strip_pii` | `true` | Redacts e-mails, phone numbers, card-shaped digits, IPs and token-shaped strings from logged bodies. |
| `keep_data_on_uninstall` | `false` | Leaves settings, logs and the index in place when the plugin is deleted. |

`strip_pii` is a regex safety net, not a compliance guarantee. On a site
handling regulated data, leave `log_request_bodies` off entirely.

## Constants

Set these in `wp-config.php`.

| Constant | Purpose |
|---|---|
| `WPAIAB_ENCRYPTION_KEY` | Pins the key-encryption key so rotating WordPress salts does not invalidate stored credentials. Strongly recommended — see [installation](installation.md). |
