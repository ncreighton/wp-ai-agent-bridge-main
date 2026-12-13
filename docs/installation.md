# Installation

## Requirements

| | Minimum | Notes |
|---|---|---|
| WordPress | 6.0 | Block editor sidebar needs 5.9+; 6.0 is the tested floor. |
| PHP | 7.4 | 8.1+ recommended. |
| Extensions | `openssl`, `json` | Without OpenSSL, API keys cannot be encrypted and the plugin will warn you. |
| Outbound HTTPS | required | Unless you only use a local model. |

## Install from Git

```bash
cd wp-content/plugins
git clone https://github.com/ncreighton/wp-ai-agent-bridge-main.git wp-ai-agent-bridge
wp plugin activate wp-ai-agent-bridge
```

## Install from a zip

1. Download the repository as a zip.
2. **Plugins → Add New → Upload Plugin**.
3. Choose the zip, install, activate.

Activation creates two tables — `{prefix}wpaiab_logs` and
`{prefix}wpaiab_embeddings` — and schedules a daily log-pruning job.

## Recommended: pin the encryption key

By default the encryption key is derived from your WordPress salts. That works,
but **rotating your salts will make every stored API key unreadable**. To
decouple the two, add a dedicated key to `wp-config.php`:

```php
define( 'WPAIAB_ENCRYPTION_KEY', 'a-long-random-string-you-generate-once' );
```

Generate one with:

```bash
wp eval 'echo wp_generate_password( 64, true, true );'
```

Add this *before* you save any credentials. If you add it afterwards, re-enter
your API keys once so they are re-encrypted under the new key.

Keep this value out of version control — `wp-config.php` is already in the
project `.gitignore`.

## Configure a provider

1. Go to **AI Bridge → Settings**.
2. Paste a key for at least one provider:
   - **Anthropic** — from <https://console.anthropic.com/>
   - **OpenAI** — from <https://platform.openai.com/api-keys>
   - **Local** — just a base URL, e.g. `http://localhost:11434/v1` for Ollama
3. Pick a **Default provider**, and optionally a **Fallback provider**.
4. Press **Test connection**. You should see `Connection successful` with a
   round-trip time.

Saved keys are shown masked (`sk-a••••••••7f2c`). Leaving a key field blank on
save keeps the existing value; tick **Remove this key** to clear it.

### Supplying keys from the environment instead

If you would rather keep credentials entirely out of the database:

```php
// wp-content/mu-plugins/ai-keys.php
add_filter( 'wpaiab_settings', function ( $settings ) {
    $settings['anthropic_api_key'] = getenv( 'ANTHROPIC_API_KEY' );
    return $settings;
} );
```

The filter runs after decryption, so it overrides whatever is stored.

## Verify the install

```bash
wp ai-bridge status
wp ai-bridge test
```

Or from the browser, as a logged-in editor:

```
GET /wp-json/ai-bridge/v1/status
```

## Uninstalling

Deactivating the plugin only unschedules its cron jobs — nothing is deleted.

**Deleting** the plugin removes its options, both tables, its post meta and its
transients. To keep that data across a reinstall, tick **Keep data on
uninstall** in the privacy section before you delete.
