# Contributing to WordPress AI Agent Bridge

Thank you for your interest in contributing to WordPress AI Agent Bridge! This document provides guidelines and instructions for contributing to the project.

## Table of Contents

- [Code of Conduct](#code-of-conduct)
- [Getting Started](#getting-started)
- [Development Setup](#development-setup)
- [How to Contribute](#how-to-contribute)
- [Coding Standards](#coding-standards)
- [Testing](#testing)
- [Pull Request Process](#pull-request-process)
- [Reporting Bugs](#reporting-bugs)
- [Suggesting Enhancements](#suggesting-enhancements)

## Code of Conduct

This project adheres to a Code of Conduct that all contributors are expected to follow. Please read [CODE_OF_CONDUCT.md](CODE_OF_CONDUCT.md) before contributing.

## Getting Started

### Prerequisites

- Git
- PHP 7.4 or higher
- Composer
- WordPress development environment (Local, XAMPP, Docker, etc.)
- Node.js and npm (for build tools)
- MySQL/MariaDB

### Fork and Clone

1. Fork the repository on GitHub
2. Clone your fork locally:
   ```bash
   git clone https://github.com/YOUR-USERNAME/wp-ai-agent-bridge.git
   cd wp-ai-agent-bridge
   ```
3. Add the upstream repository:
   ```bash
   git remote add upstream https://github.com/ncreighton/wp-ai-agent-bridge.git
   ```

## Development Setup

### 1. Install Dependencies

```bash
# Install PHP dependencies
composer install

# Install Node.js dependencies
npm install
```

### 2. Configure WordPress

1. Set up a local WordPress installation
2. Symlink or copy the plugin to `wp-content/plugins/wp-ai-agent-bridge`
3. Activate the plugin in WordPress admin

### 3. Set Up Development Environment

```bash
# Copy environment config
cp .env.example .env

# Edit .env with your local settings
```

### 4. Run Development Tools

```bash
# Watch for changes and compile assets
npm run watch

# Run PHP linter
composer run lint

# Run code sniffer
composer run phpcs
```

## How to Contribute

### Types of Contributions

We welcome various types of contributions:

- **Bug fixes**: Fix reported issues
- **New features**: Add new functionality
- **Documentation**: Improve docs, add examples
- **Tests**: Add or improve test coverage
- **Code quality**: Refactoring, optimization
- **Translations**: Localization improvements

### Contribution Workflow

1. **Check existing issues/PRs**: Ensure your contribution isn't duplicate
2. **Create an issue**: For major changes, discuss first
3. **Create a branch**: Use descriptive branch names
   ```bash
   git checkout -b feature/your-feature-name
   # or
   git checkout -b fix/bug-description
   ```
4. **Make your changes**: Follow coding standards
5. **Test your changes**: Ensure all tests pass
6. **Commit your changes**: Use clear commit messages
7. **Push to your fork**:
   ```bash
   git push origin feature/your-feature-name
   ```
8. **Create a Pull Request**: Describe your changes

## Coding Standards

### PHP Standards

We follow [WordPress Coding Standards](https://developer.wordpress.org/coding-standards/wordpress-coding-standards/php/) with some additions:

```php
// Use strict types
declare(strict_types=1);

// Proper namespacing
namespace WP_AI_Bridge\API;

// Type hints
function create_post(string $title, array $meta): int {
    // Implementation
}

// DocBlocks for all functions
/**
 * Creates a new post via AI agent request.
 *
 * @param string $title Post title.
 * @param array  $meta  Post metadata.
 * @return int Post ID on success.
 * @throws \Exception If post creation fails.
 */
```

### JavaScript Standards

```javascript
// Use ES6+ features
// Use const/let, not var
// Use arrow functions where appropriate
// Add JSDoc comments

/**
 * Initializes the AI Bridge client.
 * @param {string} apiUrl - The API endpoint URL.
 * @param {string} apiKey - The API authentication key.
 * @returns {Object} Configured client instance.
 */
const initClient = (apiUrl, apiKey) => {
  // Implementation
};
```

### CSS/SCSS Standards

```scss
// Use BEM methodology
.ai-bridge {
  &__header {
    // Styles
  }

  &__button {
    &--primary {
      // Styles
    }
  }
}
```

### Naming Conventions

- **Files**: `kebab-case.php`
- **Classes**: `PascalCase`
- **Functions**: `snake_case`
- **Variables**: `snake_case`
- **Constants**: `SCREAMING_SNAKE_CASE`
- **Hooks**: `ai_bridge_hook_name`

## Testing

### Running Tests

```bash
# Run all PHP tests
composer test

# Run specific test file
composer test -- tests/test-api.php

# Run with coverage
composer test-coverage

# Run JavaScript tests
npm test

# Run integration tests
npm run test:integration
```

### Writing Tests

#### PHP Unit Tests

```php
namespace WP_AI_Bridge\Tests;

use WP_UnitTestCase;

class Test_API extends WP_UnitTestCase {

    public function test_create_post() {
        $result = create_post('Test Post', []);
        $this->assertIsInt($result);
        $this->assertGreaterThan(0, $result);
    }
}
```

#### JavaScript Tests

```javascript
describe('AI Bridge Client', () => {
  test('should initialize correctly', () => {
    const client = new AIBridgeClient('https://example.com', 'key');
    expect(client.apiUrl).toBe('https://example.com');
  });
});
```

### Test Coverage

- Aim for at least 80% code coverage
- All new features must include tests
- Bug fixes should include regression tests

## Pull Request Process

### Before Submitting

1. **Update your branch** with latest upstream changes:
   ```bash
   git fetch upstream
   git rebase upstream/main
   ```

2. **Run all tests**: Ensure everything passes
   ```bash
   composer test
   npm test
   ```

3. **Run linters**: Fix any issues
   ```bash
   composer run lint
   npm run lint
   ```

4. **Update documentation**: If needed

### PR Title Format

Use conventional commits format:

```
feat: Add GraphQL endpoint support
fix: Resolve rate limiting issue with concurrent requests
docs: Update API documentation with new endpoints
test: Add integration tests for media uploads
refactor: Optimize database query performance
```

### PR Description Template

```markdown
## Description
Brief description of changes

## Type of Change
- [ ] Bug fix (non-breaking change fixing an issue)
- [ ] New feature (non-breaking change adding functionality)
- [ ] Breaking change (fix or feature causing existing functionality to change)
- [ ] Documentation update

## How Has This Been Tested?
Describe the tests you ran

## Checklist
- [ ] My code follows the project's coding standards
- [ ] I have performed a self-review of my code
- [ ] I have commented my code, particularly in hard-to-understand areas
- [ ] I have updated the documentation accordingly
- [ ] My changes generate no new warnings
- [ ] I have added tests that prove my fix/feature works
- [ ] New and existing unit tests pass locally
- [ ] Any dependent changes have been merged and published
```

### Review Process

1. **Automated checks**: Must pass CI/CD pipeline
2. **Code review**: At least one maintainer approval required
3. **Testing**: Reviewers may test functionality
4. **Discussion**: Address feedback and questions
5. **Merge**: Once approved, maintainer will merge

## Reporting Bugs

### Before Reporting

1. Check [existing issues](https://github.com/ncreighton/wp-ai-agent-bridge/issues)
2. Test with latest version
3. Disable other plugins to isolate issue
4. Check error logs

### Bug Report Template

```markdown
**Describe the bug**
A clear and concise description of the bug.

**To Reproduce**
Steps to reproduce the behavior:
1. Go to '...'
2. Click on '...'
3. See error

**Expected behavior**
What you expected to happen.

**Screenshots**
If applicable, add screenshots.

**Environment:**
- WordPress Version: [e.g. 6.4]
- PHP Version: [e.g. 8.1]
- Plugin Version: [e.g. 1.0.0]
- Browser: [e.g. Chrome 120]

**Additional context**
Any other context about the problem.

**Error logs**
```
Paste relevant error logs here
```
```

## Suggesting Enhancements

### Enhancement Request Template

```markdown
**Is your feature request related to a problem?**
A clear description of the problem.

**Describe the solution you'd like**
A clear description of what you want to happen.

**Describe alternatives you've considered**
Alternative solutions or features you've considered.

**Additional context**
Any other context, mockups, or examples.

**Would you be willing to implement this?**
Yes/No - Would you like to work on this feature?
```

## Development Resources

### Useful Links

- [WordPress Plugin Handbook](https://developer.wordpress.org/plugins/)
- [WordPress REST API Handbook](https://developer.wordpress.org/rest-api/)
- [WordPress Coding Standards](https://developer.wordpress.org/coding-standards/)
- [PHPUnit Documentation](https://phpunit.de/documentation.html)

### Community

- [GitHub Discussions](https://github.com/ncreighton/wp-ai-agent-bridge/discussions)
- [Slack Channel](#) (if applicable)
- [Discord Server](#) (if applicable)

## License

By contributing, you agree that your contributions will be licensed under the MIT License.

## Questions?

Don't hesitate to ask questions in:
- [GitHub Discussions](https://github.com/ncreighton/wp-ai-agent-bridge/discussions)
- [GitHub Issues](https://github.com/ncreighton/wp-ai-agent-bridge/issues)

Thank you for contributing to WordPress AI Agent Bridge!
