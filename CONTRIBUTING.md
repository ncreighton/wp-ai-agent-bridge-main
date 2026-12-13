# Contributing

Thanks for taking the time. Bug reports, documentation fixes and pull requests
are all welcome.

## Getting set up

The plugin has no build step. Clone it into a WordPress install and activate:

```bash
cd wp-content/plugins
git clone https://github.com/ncreighton/wp-ai-agent-bridge-main.git wp-ai-agent-bridge
wp plugin activate wp-ai-agent-bridge
```

Development dependencies (coding standards) are optional:

```bash
composer install
```

## Coding standards

PHP follows the [WordPress Coding
Standards](https://developer.wordpress.org/coding-standards/wordpress-coding-standards/).

```bash
composer lint      # check
composer lint:fix  # auto-fix what can be fixed
```

Before opening a pull request, at minimum:

```bash
find . -name '*.php' -not -path './vendor/*' -print0 | xargs -0 -n1 php -l
for f in assets/js/*.js; do node --check "$f"; done
```

JavaScript is plain ES5-compatible code against the runtime `wp.*` globals —
there is deliberately no bundler. Keep it that way unless there is a strong
reason not to.

## Conventions

- **Namespaces** map to directories: `WPAIAB\Features\Alt_Text` lives at
  `includes/features/class-alt-text.php`. Interfaces use an `interface-`
  prefix, abstract classes `abstract-`.
- **Prefixes**: `wpaiab_` for functions, hooks, options and meta keys;
  `WPAIAB_` for constants; `.wpaiab-` for CSS classes.
- **Escaping**: escape at output, always. `esc_html()`, `esc_attr()`,
  `esc_url()`, `wp_kses_post()`.
- **Errors**: return `WP_Error`, do not throw. Callers check with
  `is_wp_error()`.
- **New user-facing strings** need the `wp-ai-agent-bridge` text domain.

## Adding a provider

Implement `WPAIAB\Providers\Provider`, or extend
`WPAIAB\Providers\Base_Provider` to inherit HTTP handling, retries and error
normalisation. Register it on the `wpaiab_providers` filter. See
[docs/hooks.md](docs/hooks.md).

A provider that supports embeddings should declare
`protected $capabilities = array( 'chat', 'embeddings' );`. One that accepts
images should override `supports_vision()` and `format_content()`.

## Adding a task

Prompts live in `includes/class-prompts.php`. A new entry in `tasks()` or
`analyses()` appears automatically in the editor sidebar, the REST API and the
CLI. Analysis prompts must specify their exact JSON shape — the parser is
strict for a reason.

## Pull requests

- One logical change per PR.
- Update `CHANGELOG.md` under an `## [Unreleased]` heading.
- Update the docs when you change behaviour. Undocumented behaviour is a bug.
- Describe how you tested it. "Ran it against Claude and a local Ollama model"
  is genuinely useful.

## Reporting security issues

Please do **not** open a public issue for a security vulnerability. Report it
privately through GitHub's [security advisory
form](https://github.com/ncreighton/wp-ai-agent-bridge-main/security/advisories/new).

## License

By contributing, you agree that your contributions are licensed under the
MIT License that covers this project.
