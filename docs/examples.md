# Examples and recipes

## PHP

### One-shot completion

```php
$tagline = wpaiab_complete( 'Write a tagline for a village bakery.' );

if ( is_wp_error( $tagline ) ) {
    error_log( 'AI request failed: ' . $tagline->get_error_message() );
} else {
    echo esc_html( $tagline );
}
```

Every function in this plugin returns `WP_Error` on failure. Check it — a
provider outage should never take a page down with it.

### Multi-turn conversation

```php
$reply = wpaiab_chat(
    array(
        array( 'role' => 'user',      'content' => 'What is a sourdough starter?' ),
        array( 'role' => 'assistant', 'content' => 'A live culture of flour and water…' ),
        array( 'role' => 'user',      'content' => 'How often should I feed it?' ),
    ),
    array(
        'system'     => 'You are a patient baking teacher. Keep answers under 80 words.',
        'max_tokens' => 300,
    )
);

echo esc_html( $reply['content'] );
```

### Pick a specific provider and model

```php
$summary = wpaiab_complete( $text, array(
    'provider'    => 'anthropic',
    'model'       => 'claude-haiku-4-5-20251001',
    'temperature' => 0.2,
    'route'       => 'nightly-digest', // shows up in the activity log
) );
```

### Guard before you call

```php
if ( ! wpaiab_is_configured() ) {
    return;
}

if ( ! wpaiab_can_use( 'my-feature' ) ) {
    return;
}
```

### Semantic search in a template

```php
$results = WPAIAB\Embeddings_Store::search( get_search_query(), array( 'limit' => 8 ) );

if ( ! is_wp_error( $results ) ) {
    foreach ( $results as $result ) {
        printf(
            '<li><a href="%s">%s</a> <small>%s</small></li>',
            esc_url( $result['url'] ),
            esc_html( $result['title'] ),
            esc_html( number_format( $result['score'], 2 ) )
        );
    }
}
```

## JavaScript

The SDK is loaded automatically wherever the chat widget, search block or
summary block appears. To load it anywhere else:

```php
wp_enqueue_script( 'wpaiab-sdk' );
```

### Chat

```js
try {
    const { content, usage } = await wpAIBridge.chat( 'Summarise this page', {
        context: 42,
    } );

    console.log( content, usage.output_tokens );
} catch ( error ) {
    if ( error.code === 'wpaiab_rate_limited' ) {
        // Back off and retry later.
    }
}
```

### Generation and analysis

```js
const { result } = await wpAIBridge.content( 'titles', { post_id: 42 } );
const { result: sentiment } = await wpAIBridge.analyze( 'sentiment', { text: comment } );

if ( sentiment.score > 0.8 && sentiment.label === 'negative' ) {
    // Route to a human.
}
```

### Search

```js
const { results } = await wpAIBridge.search( 'how do I reset my password', { limit: 5 } );
```

## Shortcodes

```
[ai_bridge_summary heading="In short"]
[ai_bridge_summary post_id="42" task="outline"]
[ai_bridge_chat greeting="Ask me about this guide."]
[ai_bridge_search placeholder="What are you looking for?" limit="8"]
```

`[ai_bridge_summary]` generates once and caches the result until the post is
edited, so it does not cost an API call per pageview.

## Blocks

Three blocks under the **AI** category: **AI Summary**, **AI Chat**, and
**AI Search**. They render the same markup as the shortcodes above and are
configured from the block sidebar.

## WP-CLI

```bash
# What is configured?
wp ai-bridge status
wp ai-bridge test --provider=openai

# Ad-hoc prompt
wp ai-bridge chat "Three blog post ideas about winter cycling"

# Content tasks
wp ai-bridge generate summarize --post=42
wp ai-bridge generate meta_description --post=42 --save
wp ai-bridge generate translate --post=42 --language=Spanish

# Analysis
wp ai-bridge analyze seo --post=42
wp ai-bridge analyze toxicity --text="some comment"

# Alt text
wp ai-bridge alt-text --missing --dry-run
wp ai-bridge alt-text --missing

# Embeddings
wp ai-bridge index --all
wp ai-bridge index --all --post-type=post,page,product
wp ai-bridge search "refund policy"

# Logs
wp ai-bridge logs --status=error --limit=50
wp ai-bridge logs --prune
```

### Backfill meta descriptions for a whole site

```bash
wp post list --post_type=post --format=ids | \
  xargs -n1 -I{} wp ai-bridge generate meta_description --post={} --save
```

CLI calls bypass the rate limiter by design, but they do **not** bypass your
provider's limits. For a large site, add `sleep 1` between calls.

## Recipes

### A nightly digest e-mail

```php
add_action( 'my_nightly_digest', function () {
    $posts = get_posts( array( 'numberposts' => 5 ) );
    $text  = '';

    foreach ( $posts as $post ) {
        $text .= $post->post_title . "\n" . wp_strip_all_tags( $post->post_content ) . "\n\n";
    }

    $digest = wpaiab_complete( $text, array(
        'system'          => 'Write a five-bullet digest of these posts for an email newsletter.',
        'route'           => 'nightly-digest',
        'skip_rate_limit' => true, // cron has no user to throttle
    ) );

    if ( ! is_wp_error( $digest ) ) {
        wp_mail( get_option( 'admin_email' ), 'This week on the blog', $digest );
    }
} );
```

### Route negative contact-form messages to a human

```php
add_action( 'wpcf7_mail_sent', function ( $form ) {
    $message = $form->get_posted_data()['your-message'] ?? '';

    $result = WPAIAB\REST\Analyze_Controller::run( 'sentiment', $message, array(
        'route'           => 'contact-triage',
        'skip_rate_limit' => true,
    ) );

    if ( ! is_wp_error( $result ) && 'negative' === $result['label'] && $result['score'] > 0.7 ) {
        wp_mail( 'support@example.com', 'Urgent enquiry', $message );
    }
} );
```

### Use a cheaper model for comment moderation

```php
add_filter( 'wpaiab_request_args', function ( $args ) {
    if ( isset( $args['route'] ) && 'moderation' === $args['route'] ) {
        $args['model'] = 'claude-haiku-4-5-20251001';
    }

    return $args;
} );
```
