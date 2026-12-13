# Changelog

All notable changes to this project are documented here.

The format follows [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/).

## [1.0.0] — 2026-12-13

Initial release.

### Added

**Plugin foundation**
- Main plugin file with WordPress headers, activation and deactivation hooks.
- `uninstall.php` that removes options, tables, post meta and transients, with
  a "keep data" opt-out.
- Namespaced autoloader following WordPress file-naming conventions.
- Admin menu with a settings screen and an activity log screen.

**AI integration layer**
- Provider interface plus a base class handling HTTP, single retry on 429/5xx,
  and error normalisation.
- Anthropic (Claude), OpenAI, and OpenAI-compatible local providers.
- Vision support for Anthropic and OpenAI.
- Provider registry with a `wpaiab_providers` filter for custom backends.
- Automatic fallback provider on transport or upstream failure.
- Request logging with duration and token accounting.

**REST API** — namespace `ai-bridge/v1`
- `POST /chat`, with optional post context.
- `POST /content` and `GET /content/tasks` — thirteen generation tasks.
- `POST /analyze` and `GET /analyze/types` — six structured analyses returning
  parsed JSON.
- `POST /embeddings`, `POST /embeddings/search`, `POST /embeddings/index`.
- `GET /status` and `POST /status/test`.

**WordPress features**
- Block editor sidebar and classic-editor meta box for the content assistant.
- SEO helper storing a meta description and focus keywords, deferring to Yoast,
  Rank Math, SEOPress and AIOSEO.
- Image alt text generation from the media library, with a bulk CLI command.
- Translation into sixteen configurable languages.
- Comment moderation scoring toxicity and spam, with hold, spam or reject
  actions and a score column on the comments screen.
- Semantic search with background indexing of published posts.
- Front-end chat widget, floating or inline.

**Security and privacy**
- AES-256-CBC encryption of API keys at rest, authenticated with HMAC-SHA256.
- Optional `WPAIAB_ENCRYPTION_KEY` constant to decouple credentials from
  WordPress salts.
- Capability checks on every route; public chat disabled by default.
- Sliding-window rate limiting per user and per hashed IP, plus an optional
  daily token quota.
- PII redaction in logs, log anonymisation, and configurable retention with a
  daily pruning job.
- GDPR personal-data exporter and eraser, and suggested privacy-policy text.

**Developer features**
- 41 documented hooks and filters.
- Three shortcodes: `[ai_bridge_summary]`, `[ai_bridge_chat]`,
  `[ai_bridge_search]`.
- Three dynamic blocks under an **AI** category.
- Browser SDK at `window.wpAIBridge`.
- WP-CLI commands: `status`, `test`, `chat`, `generate`, `analyze`, `index`,
  `search`, `alt-text`, `logs`.
- Procedural API: `wpaiab_chat()`, `wpaiab_complete()`, `wpaiab_embed()`,
  `wpaiab_is_configured()`, `wpaiab_can_use()`, `wpaiab_get_setting()`.

**Documentation**
- Installation, configuration, REST API, hooks, examples and troubleshooting
  guides under `docs/`.

[1.0.0]: https://github.com/ncreighton/wp-ai-agent-bridge-main/releases/tag/v1.0.0
