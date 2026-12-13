# WP AI Agent Bridge

A WordPress plugin that puts a provider-agnostic AI layer behind a clean REST
API, a set of editor tools, blocks, shortcodes and WP-CLI commands.

Point it at Claude, OpenAI, or a local model on your own hardware. Everything
else — the endpoints, the editor sidebar, the blocks, the CLI — stays the same.

```
Requires WordPress 6.0+  ·  PHP 7.4+  ·  MIT licensed
```

## What it does

| | |
|---|---|
| **Multi-provider** | Anthropic (Claude), OpenAI, and any OpenAI-compatible local endpoint (Ollama, LM Studio, vLLM, LocalAI). Automatic fallback when the primary provider fails. |
| **REST API** | `chat`, `content`, `analyze`, `embeddings` and `status` routes under `/wp-json/ai-bridge/v1/`. |
| **Editor tools** | Block editor sidebar and classic meta box: summarize, rewrite, expand, shorten, proofread, title ideas, excerpts, translation. |
| **SEO** | Generate and store meta descriptions and focus keywords. Steps aside automatically when Yoast, Rank Math, SEOPress or AIOSEO is active. |
| **Alt text** | One-click accessible alt text for images, using a vision-capable model. Bulk fill from WP-CLI. |
| **Comment moderation** | Scores incoming comments for toxicity and spam; hold, spam or reject. |
| **Semantic search** | Embeds published posts and answers natural-language queries. |
| **Front end** | Floating or inline chat widget, semantic search box, cached AI summaries — as blocks *or* shortcodes. |
| **Developers** | A browser SDK, 41 hooks and filters, WP-CLI commands, and a provider interface for adding your own backend. |

## Install

```bash
cd wp-content/plugins
git clone https://github.com/ncreighton/wp-ai-agent-bridge-main.git wp-ai-agent-bridge
wp plugin activate wp-ai-agent-bridge
```

Then go to **AI Bridge → Settings**, paste an API key, and press
**Test connection**.

Full instructions, including the recommended `wp-config.php` hardening, are in
[docs/installation.md](docs/installation.md).

## Quick start

**PHP**

```php
$tagline = wpaiab_complete( 'Write a tagline for a village bakery.' );

if ( is_wp_error( $tagline ) ) {
    error_log( $tagline->get_error_message() );
}
```

**JavaScript**

```js
const { content } = await wpAIBridge.chat( 'What is this page about?', { context: 42 } );
```

**REST**

```bash
curl -X POST https://example.com/wp-json/ai-bridge/v1/content \
  -H 'Content-Type: application/json' \
  -H "X-WP-Nonce: $NONCE" --cookie "$COOKIES" \
  -d '{"task":"meta_description","post_id":42,"save":true}'
```

**WP-CLI**

```bash
wp ai-bridge status
wp ai-bridge generate meta_description --post=42 --save
wp ai-bridge alt-text --missing
wp ai-bridge index --all
```

## Documentation

- [Installation](docs/installation.md)
- [Configuration reference](docs/configuration.md)
- [REST API reference](docs/api.md)
- [Hooks and filters](docs/hooks.md)
- [Examples and recipes](docs/examples.md)
- [Troubleshooting](docs/troubleshooting.md)

## Security and privacy

- **API keys are encrypted at rest** with AES-256-CBC and an HMAC tag. They are
  never returned by any endpoint and never rendered into a page.
- **Every route enforces a capability.** The default is `edit_posts`; public
  chat is off unless you deliberately turn it on.
- **Rate limiting is on by default** — 30 requests per hour per user, plus an
  optional daily token quota.
- **Logging is conservative.** Prompt and response bodies are *not* stored
  unless you opt in, and personal data is redacted when they are.
- **GDPR exporter and eraser** are registered with WordPress, and the plugin
  suggests privacy-policy text for you.

Text you send through this plugin leaves your server and is processed by the AI
provider you configure. That is the whole point of the plugin, but it is worth
saying plainly: read your provider's data-retention terms before you route
customer data through it.

## Contributing

See [CONTRIBUTING.md](CONTRIBUTING.md). Bug reports and pull requests welcome.

## License

MIT — see [LICENSE](LICENSE).
