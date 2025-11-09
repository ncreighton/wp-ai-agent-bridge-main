# WordPress AI Agent Bridge

A powerful WordPress plugin that provides a secure bridge between WordPress and AI agents, enabling intelligent automation, content management, and site administration through AI-powered workflows.

## Overview

WordPress AI Agent Bridge creates a robust, secure API layer that allows AI agents to interact with WordPress sites in a controlled and safe manner. This enables powerful automation capabilities, intelligent content creation, site management, and more through AI-driven processes.

## Features

### Core Capabilities

- **Secure Authentication**: OAuth 2.0 and API key-based authentication for AI agents
- **Granular Permissions**: Fine-grained control over what AI agents can access and modify
- **REST API Integration**: Extended WordPress REST API with AI-specific endpoints
- **Content Management**: AI-powered content creation, editing, and optimization
- **Media Handling**: Intelligent media library management and image processing
- **User Management**: Automated user operations with security controls
- **Plugin & Theme Management**: Safe AI-assisted plugin and theme operations
- **Database Operations**: Controlled database queries and modifications
- **Analytics Integration**: Site analytics and performance data access
- **Webhook Support**: Real-time event notifications to AI agents

### Security Features

- Rate limiting and request throttling
- Request logging and audit trails
- IP whitelisting and blacklisting
- Encrypted communication channels
- Sandbox mode for testing AI operations
- Rollback capabilities for AI-made changes
- Permission scoping per agent
- Activity monitoring and alerts

### AI Agent Capabilities

- **Content Generation**: Create posts, pages, and custom post types
- **SEO Optimization**: Automated SEO analysis and improvements
- **Site Monitoring**: Performance tracking and health checks
- **Automated Backups**: Intelligent backup scheduling and management
- **Comment Moderation**: AI-powered spam detection and moderation
- **Translation Services**: Multi-language content management
- **A/B Testing**: Automated content variation testing
- **Analytics Reporting**: Automated report generation and insights

## Installation

### Requirements

- WordPress 5.8 or higher
- PHP 7.4 or higher
- MySQL 5.7 or higher / MariaDB 10.3 or higher
- SSL certificate (recommended for production)

### Manual Installation

1. Download the latest release from the [releases page](../../releases)
2. Upload the plugin files to `/wp-content/plugins/wp-ai-agent-bridge/`
3. Activate the plugin through the 'Plugins' menu in WordPress
4. Navigate to Settings > AI Agent Bridge to configure

### Via WordPress Admin

1. Go to Plugins > Add New
2. Search for "AI Agent Bridge"
3. Click "Install Now" and then "Activate"
4. Navigate to Settings > AI Agent Bridge to configure

### Via Composer

```bash
composer require ncreighton/wp-ai-agent-bridge
```

## Quick Start

### 1. Generate API Credentials

```php
// Navigate to Settings > AI Agent Bridge > API Keys
// Click "Generate New API Key"
// Save the generated key securely
```

### 2. Configure Permissions

```php
// Set permissions for your AI agent
// Available scopes:
// - read:posts
// - write:posts
// - read:users
// - write:users
// - read:media
// - write:media
// - read:settings
// - write:settings
```

### 3. Make Your First API Call

```bash
curl -X GET https://yoursite.com/wp-json/ai-bridge/v1/posts \
  -H "Authorization: Bearer YOUR_API_KEY" \
  -H "Content-Type: application/json"
```

## Configuration

### Basic Settings

```php
// wp-config.php additions

// Enable AI Agent Bridge
define('AI_BRIDGE_ENABLED', true);

// Set API version
define('AI_BRIDGE_API_VERSION', 'v1');

// Enable debug mode (development only)
define('AI_BRIDGE_DEBUG', false);

// Set rate limit (requests per minute)
define('AI_BRIDGE_RATE_LIMIT', 60);

// Enable request logging
define('AI_BRIDGE_LOGGING', true);
```

### Advanced Configuration

```php
// Custom configuration via filter hooks

add_filter('ai_bridge_allowed_capabilities', function($capabilities) {
    $capabilities[] = 'custom_capability';
    return $capabilities;
});

add_filter('ai_bridge_rate_limit', function($limit, $agent_id) {
    // Custom rate limiting per agent
    return $agent_id === 'trusted_agent' ? 120 : 60;
}, 10, 2);
```

## API Documentation

### Endpoints

#### Posts

```
GET    /wp-json/ai-bridge/v1/posts           - List posts
POST   /wp-json/ai-bridge/v1/posts           - Create post
GET    /wp-json/ai-bridge/v1/posts/{id}      - Get post
PUT    /wp-json/ai-bridge/v1/posts/{id}      - Update post
DELETE /wp-json/ai-bridge/v1/posts/{id}      - Delete post
```

#### Media

```
GET    /wp-json/ai-bridge/v1/media           - List media
POST   /wp-json/ai-bridge/v1/media           - Upload media
GET    /wp-json/ai-bridge/v1/media/{id}      - Get media
DELETE /wp-json/ai-bridge/v1/media/{id}      - Delete media
```

#### Analytics

```
GET    /wp-json/ai-bridge/v1/analytics/overview    - Site overview
GET    /wp-json/ai-bridge/v1/analytics/performance - Performance metrics
GET    /wp-json/ai-bridge/v1/analytics/content     - Content analytics
```

#### Site Operations

```
GET    /wp-json/ai-bridge/v1/site/health     - Site health check
GET    /wp-json/ai-bridge/v1/site/info       - Site information
POST   /wp-json/ai-bridge/v1/site/backup     - Create backup
```

### Example Requests

#### Create a Post

```bash
curl -X POST https://yoursite.com/wp-json/ai-bridge/v1/posts \
  -H "Authorization: Bearer YOUR_API_KEY" \
  -H "Content-Type: application/json" \
  -d '{
    "title": "AI-Generated Post",
    "content": "This content was created by an AI agent",
    "status": "draft",
    "categories": [1, 2],
    "tags": ["ai", "automation"]
  }'
```

#### Get Analytics

```bash
curl -X GET https://yoursite.com/wp-json/ai-bridge/v1/analytics/overview \
  -H "Authorization: Bearer YOUR_API_KEY" \
  -H "Content-Type: application/json"
```

## Usage Examples

### Python Integration

```python
import requests

class WordPressAIBridge:
    def __init__(self, site_url, api_key):
        self.site_url = site_url
        self.headers = {
            'Authorization': f'Bearer {api_key}',
            'Content-Type': 'application/json'
        }

    def create_post(self, title, content, status='draft'):
        endpoint = f'{self.site_url}/wp-json/ai-bridge/v1/posts'
        data = {
            'title': title,
            'content': content,
            'status': status
        }
        response = requests.post(endpoint, json=data, headers=self.headers)
        return response.json()

# Usage
bridge = WordPressAIBridge('https://yoursite.com', 'your_api_key')
result = bridge.create_post('My Post', 'Post content here')
```

### Node.js Integration

```javascript
const axios = require('axios');

class WordPressAIBridge {
  constructor(siteUrl, apiKey) {
    this.siteUrl = siteUrl;
    this.headers = {
      'Authorization': `Bearer ${apiKey}`,
      'Content-Type': 'application/json'
    };
  }

  async createPost(title, content, status = 'draft') {
    const endpoint = `${this.siteUrl}/wp-json/ai-bridge/v1/posts`;
    const data = { title, content, status };
    const response = await axios.post(endpoint, data, { headers: this.headers });
    return response.data;
  }
}

// Usage
const bridge = new WordPressAIBridge('https://yoursite.com', 'your_api_key');
const result = await bridge.createPost('My Post', 'Post content here');
```

## Security Best Practices

1. **Always use HTTPS** in production environments
2. **Rotate API keys regularly** (recommended: every 90 days)
3. **Use minimum required permissions** for each AI agent
4. **Enable rate limiting** to prevent abuse
5. **Monitor API logs** for suspicious activity
6. **Use IP whitelisting** when possible
7. **Enable 2FA** for admin accounts
8. **Keep WordPress and plugins updated**
9. **Test in sandbox mode** before production deployment
10. **Regular security audits** of AI agent permissions

## Troubleshooting

### Common Issues

**Issue**: API returns 401 Unauthorized
```
Solution: Check that your API key is valid and properly formatted in the Authorization header
```

**Issue**: Rate limit exceeded
```
Solution: Reduce request frequency or increase rate limit in settings
```

**Issue**: Permission denied errors
```
Solution: Verify that the API key has the required scopes for the operation
```

### Debug Mode

Enable debug mode to get detailed error messages:

```php
define('AI_BRIDGE_DEBUG', true);
define('WP_DEBUG', true);
define('WP_DEBUG_LOG', true);
```

Check logs at: `wp-content/debug.log`

## Roadmap

- [ ] Multi-agent collaboration support
- [ ] Advanced workflow automation
- [ ] GraphQL API support
- [ ] Real-time WebSocket connections
- [ ] Built-in AI model integration
- [ ] Enhanced analytics dashboard
- [ ] Multi-site network support
- [ ] Custom endpoint builder UI
- [ ] Version control for AI changes
- [ ] Integration marketplace

## Contributing

We welcome contributions! Please see [CONTRIBUTING.md](CONTRIBUTING.md) for details on:

- Code of Conduct
- Development setup
- Coding standards
- Pull request process
- Testing requirements

## Support

- **Documentation**: [Full documentation](https://github.com/ncreighton/wp-ai-agent-bridge/wiki)
- **Issues**: [GitHub Issues](https://github.com/ncreighton/wp-ai-agent-bridge/issues)
- **Discussions**: [GitHub Discussions](https://github.com/ncreighton/wp-ai-agent-bridge/discussions)
- **Security**: Report security vulnerabilities to security@example.com

## License

This project is licensed under the MIT License - see the [LICENSE](LICENSE) file for details.

## Credits

Created and maintained by [ncreighton](https://github.com/ncreighton)

### Contributors

Thank you to all our contributors! See [CONTRIBUTORS.md](CONTRIBUTORS.md) for a full list.

## Acknowledgments

- WordPress Core Team for the robust REST API
- The open-source community for inspiration and support
- All contributors who help improve this project

---

**Note**: This plugin is under active development. Always test in a staging environment before deploying to production.

**Version**: 1.0.0
**Requires WordPress**: 5.8+
**Requires PHP**: 7.4+
**Last Updated**: 2025-11-09
