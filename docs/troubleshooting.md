# Troubleshooting

Start here: **AI Bridge → Activity log**. Every request is recorded with the
provider, model, feature, duration and — when it failed — the upstream error
message. Filter to **Failed** and read the most recent row before anything
else.

```bash
wp ai-bridge logs --status=error --limit=20
```

---

## "The AI provider rejected the API key"

The key is wrong, expired, revoked, or has no credit.

1. **AI Bridge → Settings → Test connection.**
2. Re-paste the key. Watch for a trailing space or newline — pasting from a
   terminal often adds one.
3. Check your provider dashboard for billing status and spend limits.

### It worked yesterday and stopped today

If you rotated your WordPress salts, every stored key became unreadable —
the plugin decrypts with a key derived from `SECURE_AUTH_SALT` unless
`WPAIAB_ENCRYPTION_KEY` is defined. Re-enter the keys, then pin the constant
so it cannot happen again. See [installation](installation.md).

Migrating a database between environments has the same effect if the salts
differ between them.

---

## "OpenSSL is not available on this server"

The PHP `openssl` extension is missing, so keys would be stored in plaintext.
Install it (`sudo apt install php-openssl`, or enable it in your host's control
panel) and restart PHP-FPM. Do not save credentials until you have.

---

## Requests time out

| Symptom | Fix |
|---|---|
| Long documents fail, short ones work | Raise **Request timeout**, or lower **Max response tokens**. |
| A local model is slow | Local inference on CPU can take minutes. Raise the timeout to 300 and use a smaller model. |
| Everything times out | Your host may block outbound HTTPS. Test with `wp eval 'var_dump( wp_remote_get( "https://api.anthropic.com" ) );'`. |

The plugin retries once on a 429 or 5xx, waiting up to three seconds. It does
not retry indefinitely — a hung request would hold a PHP worker open.

---

## "Rate limit exceeded"

That is *this plugin's* limiter, not the provider's. Raise
**Requests per window**, or widen the window, in **Access and rate limits**.

To exempt a specific integration:

```php
add_filter( 'wpaiab_bypass_rate_limit', function ( $bypass, $route ) {
    return 'my-integration' === $route ? true : $bypass;
}, 10, 2 );
```

If the message mentions a *quota* rather than a rate limit, it is
`daily_token_quota`. Note that quotas need `anonymize_logs` **off** — without a
user ID on the log rows there is nothing to count against.

---

## "The model did not return valid JSON"

Analyses ask for a strict JSON object. Smaller and local models sometimes wrap
it in prose or a code fence — the parser strips fences and hunts for the first
object, but it cannot always recover.

- Use a stronger model for `/analyze` specifically:

  ```php
  add_filter( 'wpaiab_request_args', function ( $args ) {
      if ( isset( $args['route'] ) && 0 === strpos( $args['route'], 'rest:analyze' ) ) {
          $args['provider'] = 'anthropic';
          $args['model']    = 'claude-sonnet-5';
      }
      return $args;
  } );
  ```

- Or raise `max_tokens` — a truncated response is invalid JSON by definition.

---

## Alt text says "cannot read images"

Alt text needs a vision-capable provider. Anthropic and OpenAI qualify; the
local provider is treated as text-only. Either switch the default provider, or
pass one explicitly. If you do run a local vision model, there is a snippet for
declaring that in [configuration](configuration.md#vision).

Other causes:

- **"Image is too large"** — the plugin sends the `large` intermediate size and
  refuses anything over 4 MB. Regenerate thumbnails with
  `wp media regenerate`.
- **"Only JPEG, PNG, GIF and WebP"** — SVGs and PDFs are not supported.
- **"File could not be found on disk"** — common with offloaded media (S3 and
  similar). The plugin reads from the local filesystem.

---

## Semantic search returns nothing

1. Is **Embeddings and semantic search** enabled?
2. Has the index been built? `wp ai-bridge status` shows the chunk count.
3. Build it: `wp ai-bridge index --all`.

Indexing on save happens via a scheduled event 30 seconds later. On a site with
no traffic, WP-Cron never fires — use a real cron job, or run the CLI command.

Only **published** posts of the indexable post types are indexed. Add more:

```php
add_filter( 'wpaiab_indexable_post_types', function ( $types ) {
    $types[] = 'product';
    return $types;
} );
```

If a query returns matches but they are poor, check that indexing used the same
embedding model as the query — changing `openai_embedding_model` after indexing
invalidates the whole index, because vectors from different models are not
comparable. Re-run `wp ai-bridge index --all`. Raising `min_score` cuts noise.

---

## The editor sidebar does not appear

- The **Editor content assistant** feature must be enabled.
- The user needs the configured capability (default `edit_posts`).
- Check the browser console. A JavaScript error from another plugin will stop
  the sidebar registering.
- In the classic editor you get a meta box in the sidebar instead — that is
  expected, not a bug.

---

## Comments are not being moderated

- **AI comment moderation** must be enabled — it is off by default.
- Moderation **fails open**: if the provider errors, the comment passes
  through unscored rather than being blocked. Check the activity log for
  `moderation` rows with an error status.
- Comments already marked as spam by Akismet are left alone.
- The **AI score** column on the comments screen shows what was recorded.

---

## The front-end chat says "You do not have permission"

By design. Anonymous chat is off unless **Allow public chat** is enabled.
Before you turn it on, read the warning in
[configuration](configuration.md#access-and-rate-limits) — it lets logged-out
visitors spend your API budget.

---

## Nothing is being logged

- **Log AI requests** must be enabled.
- Prompt and response bodies are only stored when **Log prompt and response
  bodies** is on — deliberately off by default.
- The `wpaiab_log_entry` filter can drop rows; check for a custom
  implementation returning `[]`.

---

## Still stuck

Collect this before opening an issue:

```bash
wp ai-bridge status
wp ai-bridge logs --status=error --limit=10
wp plugin list --status=active
wp core version && php -v
```

Redact any API keys before you post. Issues:
<https://github.com/ncreighton/wp-ai-agent-bridge-main/issues>
