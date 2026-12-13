=== WP AI Agent Bridge ===
Contributors: ncreighton
Tags: ai, claude, openai, content, accessibility
Requires at least: 6.0
Tested up to: 6.7
Requires PHP: 7.4
Stable tag: 1.0.0
License: MIT
License URI: https://opensource.org/licenses/MIT

A provider-agnostic bridge between WordPress and AI agents: REST API, editor tools, blocks, shortcodes and WP-CLI commands.

== Description ==

WP AI Agent Bridge puts one clean interface in front of several AI providers.
Point it at Claude, OpenAI, or a local model on your own hardware — the
endpoints, editor tools, blocks and CLI stay the same either way.

**Providers**

* Anthropic (Claude)
* OpenAI
* Any OpenAI-compatible local endpoint — Ollama, LM Studio, vLLM, LocalAI
* Your own, via a documented provider interface
* Automatic fallback when the primary provider fails

**REST API**

Routes under `/wp-json/ai-bridge/v1/`: `chat`, `content`, `analyze`,
`embeddings` and `status`. Every route enforces a WordPress capability.

**Editor tools**

A block editor sidebar and a classic-editor meta box: summarize, outline,
rewrite, expand, shorten, proofread, title ideas, excerpts, meta descriptions,
keywords and translation into sixteen languages.

**Other features**

* Image alt text from a vision-capable model, one at a time or in bulk
* Comment moderation scored for toxicity and spam
* Semantic search over your published posts
* A front-end chat widget, available as a block or a shortcode
* WP-CLI commands for everything above

**Security and privacy**

API keys are encrypted at rest with AES-256-CBC and an HMAC tag. Rate limiting
is on by default. Prompt and response bodies are not logged unless you opt in,
and personal data is redacted when they are. GDPR exporter and eraser callbacks
are registered with WordPress.

Text you send through this plugin is processed by the AI provider you
configure. Read that provider's data-retention terms before routing customer
data through it.

== Installation ==

1. Upload the plugin to `/wp-content/plugins/wp-ai-agent-bridge`, or install it
   through **Plugins → Add New**.
2. Activate it.
3. Go to **AI Bridge → Settings** and add an API key for at least one provider.
4. Press **Test connection**.

Strongly recommended: add a dedicated encryption key to `wp-config.php` so that
rotating your WordPress salts does not invalidate stored credentials.

`define( 'WPAIAB_ENCRYPTION_KEY', 'a-long-random-string-you-generate-once' );`

== Frequently Asked Questions ==

= Do I need an API key? =

Yes, unless you run a local model. Keys come from your provider's console and
are billed by that provider, not by this plugin.

= Does my content leave the site? =

Yes. Text you submit through an AI feature is sent to the provider you
configure. That is what the plugin does. Nothing is sent until you ask for it.

= Can visitors use the chat widget without logging in? =

Only if you enable **Allow public chat**. It is off by default, because it lets
anonymous traffic spend your API budget. Keep rate limiting on if you enable it.

= Will it conflict with my SEO plugin? =

No. The meta description tag is suppressed automatically when Yoast, Rank Math,
SEOPress or All in One SEO is active.

= What happens when I delete the plugin? =

Settings, logs, the embedding index and the plugin's post meta are removed —
unless you tick **Keep data on uninstall** first.

== Changelog ==

= 1.0.0 =
* Initial release.

== Upgrade Notice ==

= 1.0.0 =
Initial release.
