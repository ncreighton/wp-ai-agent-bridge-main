# Hooks and filters

Every extension point the plugin exposes, grouped by what you would use it for.

## Lifecycle

| Hook | Type | Signature |
|---|---|---|
| `wpaiab_loaded` | action | `( WPAIAB\Plugin $plugin )` — fires after wiring. Register providers and controllers here. |
| `wpaiab_activated` | action | `()` |
| `wpaiab_deactivated` | action | `()` |
| `wpaiab_components` | filter | `( array $components )` — swap or remove subsystems before they register. |

## Providers

| Hook | Type | Signature |
|---|---|---|
| `wpaiab_providers` | filter | `( Provider[] $providers )` — add your own backend. |
| `wpaiab_provider_configured` | filter | `( bool $configured, string $provider )` |
| `wpaiab_openai_base_url` | filter | `( string $url )` — point OpenAI calls at Azure or a proxy. |
| `wpaiab_local_base_url` | filter | `( string $url )` |
| `wpaiab_http_request_args` | filter | `( array $args, string $url, string $provider )` — last stop before `wp_remote_post`. |

### Registering a provider

```php
add_filter( 'wpaiab_providers', function ( $providers ) {
    require_once __DIR__ . '/class-my-gateway.php';
    $providers['my-gateway'] = new My_Gateway();
    return $providers;
} );
```

Implement `WPAIAB\Providers\Provider`, or extend
`WPAIAB\Providers\Base_Provider` to inherit the HTTP handling, retry logic and
error normalisation.

## Requests

| Hook | Type | Signature |
|---|---|---|
| `wpaiab_settings` | filter | `( array $settings )` — runs after decryption. Ideal for env-var credentials. |
| `wpaiab_request_args` | filter | `( array $args )` — resolved provider, model, tokens, temperature, system, route. |
| `wpaiab_pre_request_messages` | filter | `( array $messages, array $args )` |
| `wpaiab_pre_chat` | filter | `( null $pre, array $messages, array $args )` — return an array to short-circuit the provider. |
| `wpaiab_chat_result` | filter | `( array\|WP_Error $result, array $messages, array $args )` |
| `wpaiab_request_completed` | action | `( array $result, array $entry )` |
| `wpaiab_request_failed` | action | `( WP_Error $error, array $entry )` |
| `wpaiab_max_input_chars` | filter | `( int $limit )` — default 40 000. |

### Caching completions

```php
add_filter( 'wpaiab_pre_chat', function ( $pre, $messages, $args ) {
    $cached = get_transient( 'mycache_' . md5( wp_json_encode( array( $messages, $args ) ) ) );

    return false === $cached ? $pre : $cached;
}, 10, 3 );
```

## Prompts

| Hook | Type | Signature |
|---|---|---|
| `wpaiab_content_tasks` | filter | `( array $tasks )` — add or remove generation tasks. |
| `wpaiab_analysis_tasks` | filter | `( array $analyses )` |
| `wpaiab_system_prompt` | filter | `( string $system, string $task, string $type, array $context )` |
| `wpaiab_translation_languages` | filter | `( string[] $languages )` |

### Adding a task

```php
add_filter( 'wpaiab_content_tasks', function ( $tasks ) {
    $tasks['product_blurb'] = array(
        'label'  => 'Product blurb',
        'system' => 'You write 40-word product blurbs in a warm, plain voice. '
                  . 'No superlatives, no exclamation marks. Return the blurb only.',
    );

    return $tasks;
} );
```

It immediately appears in the editor sidebar, the CLI, and `POST /content`.

## Access control

| Hook | Type | Signature |
|---|---|---|
| `wpaiab_user_can_use` | filter | `( bool $allowed, string $context, string $capability )` |
| `wpaiab_user_can_manage` | filter | `( bool $allowed )` |
| `wpaiab_allow_public_chat` | filter | `( bool $allowed )` |
| `wpaiab_rate_limit` | filter | `( int $limit, int $user_id )` — per-role limits. |
| `wpaiab_bypass_rate_limit` | filter | `( bool $bypass, string $route )` |
| `wpaiab_client_ip` | filter | `( string $ip )` — map to a trusted forwarded header behind a proxy. |

```php
// Give editors triple the default allowance.
add_filter( 'wpaiab_rate_limit', function ( $limit, $user_id ) {
    return user_can( $user_id, 'edit_others_posts' ) ? $limit * 3 : $limit;
}, 10, 2 );
```

## REST

| Hook | Type | Signature |
|---|---|---|
| `wpaiab_rest_controllers` | filter | `( Base_Controller[] $controllers )` |
| `wpaiab_rest_routes_registered` | action | `( string $namespace )` |

## Content and features

| Hook | Type | Signature |
|---|---|---|
| `wpaiab_content_generated` | action | `( string $result, string $task, int $post_id )` |
| `wpaiab_generated_alt_text` | filter | `( string $alt, int $attachment_id )` |
| `wpaiab_meta_description` | filter | `( string $description, int $post_id )` |
| `wpaiab_defer_to_seo_plugin` | filter | `( bool $defer )` |
| `wpaiab_comment_moderation_decision` | filter | `( int\|string $approved, array $scores, array $commentdata )` |

## Embeddings

| Hook | Type | Signature |
|---|---|---|
| `wpaiab_indexable_post_types` | filter | `( string[] $post_types )` — default `['post','page']`. |
| `wpaiab_similarity_search` | filter | `( null $results, string $query, array $args )` — return an array to use an external vector store. |
| `wpaiab_post_indexed` | action | `( int $post_id, int $chunks )` |
| `wpaiab_index_failed` | action | `( WP_Error $error, int $post_id )` |

The built-in search loads every stored vector and compares them in PHP. That is
fine to a few thousand chunks. Past that, use `wpaiab_similarity_search` to hand
the query to a real vector database.

## Logging and privacy

| Hook | Type | Signature |
|---|---|---|
| `wpaiab_log_entry` | filter | `( array $row )` — return `[]` to skip the write. |
| `wpaiab_pii_patterns` | filter | `( array $patterns )` — map of regex ⇒ replacement. |
| `wpaiab_sanitize_settings` | filter | `( array $clean, array $input )` |
