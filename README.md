# Laravel OneClickLogin

<div align="center">
  <img src="https://raw.githubusercontent.com/Grazulex/laravel-oneclicklogin/main/new_logo.png" alt="Laravel OneClickLogin" width="200">
  
  **Passwordless authentication via magic links for Laravel applications - secure, single-use, time-limited URLs for seamless user login.**
  
  *A powerful Laravel package for creating passwordless authentication with comprehensive security features and audit trails.*

[![Latest Version](https://img.shields.io/packagist/v/grazulex/laravel-oneclicklogin.svg?style=flat-square)](https://packagist.org/packages/grazulex/laravel-oneclicklogin) [![Total Downloads](https://img.shields.io/packagist/dt/grazulex/laravel-oneclicklogin.svg?style=flat-square)](https://packagist.org/packages/grazulex/laravel-oneclicklogin) [![License](https://img.shields.io/badge/license-MIT-brightgreen.svg?style=flat-square)](https://github.com/Grazulex/laravel-oneclicklogin/blob/main/LICENSE.md) [![PHP Version](https://img.shields.io/badge/php-8.4%2B-blue.svg?style=flat-square)](https://php.net/) [![Laravel Version](https://img.shields.io/badge/laravel-12.0%2B%20%7C%2013.0%2B-red.svg?style=flat-square)](https://laravel.com/) [![Tests](https://img.shields.io/github/actions/workflow/status/grazulex/laravel-oneclicklogin/tests.yml?branch=main&label=tests&style=flat-square)](https://github.com/grazulex/laravel-oneclicklogin/actions) [![Code Style](https://img.shields.io/badge/code%20style-pint-orange.svg?style=flat-square)](https://github.com/laravel/pint)

</div>

> [!TIP]
> **What Laravel OneClickLogin does for you** — Replace passwords with secure, single-use, time-limited magic links. Users log in with one click from their inbox, and you get a full audit trail of who used which link, when and from where.
>
> **This package is free and maintained on my own time.** If it saves you hours, a small contribution helps me keep it going:
> [💖 GitHub Sponsors](https://github.com/sponsors/Grazulex) · [☕ Buy Me a Coffee](https://buymeacoffee.com/grazulex) · [PayPal](https://paypal.me/strauven)

---

## 🚀 Overview

Laravel OneClickLogin is a comprehensive package for implementing passwordless authentication in your Laravel applications. Perfect for creating secure, time-limited magic links that provide seamless user login without passwords, with complete audit trails and advanced security features.

## ✨ Key Features

- 🔐 **Passwordless Authentication** - Replace or complement password-based login
- ⏰ **Time-Limited Access** - Set expiration dates and usage limits  
- 🔒 **Security-by-Default** - Signed, hashed tokens with short expirations
- 🚫 **Rate Limiting** - Per-email and per-IP rate limiting to prevent abuse
- 🌐 **IP & Device Binding** - Optional IP address and device fingerprint binding
- 🚨 **New Device Alert** - Optional notification when a link is consumed from an unknown IP address or user agent
- 🔏 **Signed URLs** - Laravel signed route integration for additional security
- 🔥 **Single-Use Links** - Magic links that expire after first successful use
- 📊 **Comprehensive Auditing** - Track access patterns, IPs, and timestamps
- 🛡️ **Advanced Security** - Configurable token hashing (sha256, bcrypt, argon2id) and HTTPS enforcement
- 🎭 **MultiPersona Integration** - Include persona/tenant/role context in links
- 📧 **Flexible Delivery** - Support for email, SMS, and custom notification channels
- 📋 **Management API** - Revoke and extend links programmatically
- 🎨 **CLI Commands** - Full Artisan command support
- 📊 **Observability** - Built-in logging and metrics integration
- 🔗 **ShareLink Integration** - Optional delivery layer with analytics and audit trails
- 🧪 **Test-Friendly** - Comprehensive test coverage with easy mocking

## 📦 Installation

Install the package via Composer:

```bash
composer require grazulex/laravel-oneclicklogin
```

Publish and run the migrations:

```bash
php artisan vendor:publish --tag="oneclicklogin-migrations"
php artisan migrate
```

Optionally, publish the configuration file:

```bash
php artisan vendor:publish --tag="oneclicklogin-config"
```

> 💡 **Auto-Discovery**: The service provider will be automatically registered thanks to Laravel's package auto-discovery.

## ⚡ Quick Start

> 📖 **Need more examples?** Check out our [Examples Gallery](https://github.com/Grazulex/laravel-oneclicklogin/wiki/Examples-SPA) for e-commerce, SPA, and multi-tenant scenarios.

### 🚀 Basic Usage

```php
use Grazulex\OneClickLogin\Facades\OneClickLogin;

// Generate a magic link and email it to the user
$link = OneClickLogin::to($user)
    ->via('mail')
    ->expiresInMinutes(15)
    ->redirectTo('/dashboard')
    ->send();

echo $link->url; // https://yourapp.com/magic-link/verify/abc123xyz
```

### 📧 Email Magic Links

```php
// Email the link to any address (no user model needed)
OneClickLogin::for('user@example.com')
    ->expiresInMinutes(30)
    ->redirectTo('/profile')
    ->send(); // 'mail' is the default channel
```

The email is built by the shipped `Grazulex\OneClickLogin\Notifications\MagicLinkMail` notification. Point `notifications.mail` to your own class to customize it.

### 📱 SMS Magic Links

```php
// Send via SMS (requires an SMS notification channel, e.g. laravel/vonage-notification-channel)
OneClickLogin::to($user)
    ->via('sms')
    ->expiresInMinutes(10)
    ->redirectTo('/mobile-dashboard')
    ->send();
```

### 🎭 MultiPersona Integration

```php
// Magic link with persona context
OneClickLogin::to($user)
    ->via('mail')
    ->expiresInMinutes(30)
    ->redirectTo('/admin/dashboard')
    ->withContext([
        'persona' => 'client',
        'tenant'  => 123,
        'role'    => 'admin',
    ])
    ->bindToIp() // Optional IP binding
    ->bindToDevice() // Optional device binding
    ->send();
```

### 🔥 Advanced Security Features

```php
// Secure magic link bound to the requester's IP address and device
$link = OneClickLogin::for($user->email)
    ->expiresInMinutes(15)
    ->bindToIp() // Bind to the current request IP
    ->bindToDevice() // Bind to the current request user agent
    ->redirectTo('/secure-area')
    ->generate();

// generate() creates the link without sending it, for custom delivery
echo $link->url;
```

## 🔧 Requirements

• PHP 8.4+ (8.4, 8.5 and 8.6 are tested; 8.6 requires Laravel 13)
• Laravel 12.0+ | 13.0+

> 📋 **Compatibility Matrix**: See our [Installation Guide](https://github.com/Grazulex/laravel-oneclicklogin/wiki/Installation) for detailed Laravel/PHP compatibility.

## 📚 Complete Documentation

For comprehensive documentation, examples, and advanced usage guides, visit our Wiki:

### 📖 [👉 Laravel OneClickLogin Wiki](https://github.com/Grazulex/laravel-oneclicklogin/wiki)

The wiki includes:

- 🚀 [Installation & Setup](https://github.com/Grazulex/laravel-oneclicklogin/wiki/Installation)
- ⚙️ [Configuration](https://github.com/Grazulex/laravel-oneclicklogin/wiki/Configuration)
- 🎯 [Quick Start Guide](https://github.com/Grazulex/laravel-oneclicklogin/wiki/Quick-Start)
- 🔗 [Link Creation Options](https://github.com/Grazulex/laravel-oneclicklogin/wiki/Link-Creation-Options)
- 📋 [API Reference](https://github.com/Grazulex/laravel-oneclicklogin/wiki/API-Reference)
- ⌨️ [Console Commands](https://github.com/Grazulex/laravel-oneclicklogin/wiki/Console-Commands)
- 💡 [Examples](https://github.com/Grazulex/laravel-oneclicklogin/wiki/Examples-SPA)
- 🔧 [Troubleshooting](https://github.com/Grazulex/laravel-oneclicklogin/wiki/Troubleshooting)
- ❓ [FAQ](https://github.com/Grazulex/laravel-oneclicklogin/wiki/FAQ)

## 🎨 Artisan Commands

Laravel OneClickLogin includes powerful CLI commands for managing your magic links:

```bash
# Generate a magic link and email it
php artisan oneclicklogin:generate user@example.com --ttl=15 --send

# List all magic links
php artisan oneclicklogin:list --active --expired

# Revoke a specific link
php artisan oneclicklogin:revoke abc123xyz

# Clean up expired links
php artisan oneclicklogin:prune --days=7

# Test magic link generation
php artisan oneclicklogin:test user@example.com
```

## 🔧 Configuration

The package comes with sensible defaults, but you can customize everything:

```php
// config/oneclicklogin.php
return [
    'ttl_minutes' => 15,
    'guard' => 'web',
    'signed_route_name' => 'magic-link.verify',
    'ip_binding' => false,
    'device_binding' => false,
    'redirect_on_invalid' => '/login?invalid=1',
    
    'security' => [
        'hash_algorithm' => 'sha256',
        'signed_urls' => false,
        'require_https' => false,
        // Hosts allowed in redirectTo() besides the application host ("*.example.com" for subdomains)
        'allowed_redirect_hosts' => [],
    ],
    
    'rate_limit' => [
        'issue_per_email_per_hour' => 5,
        'consume_per_ip_per_min' => 20,
    ],
    
    'multi_persona' => [
        'enabled' => true,
        'keys' => ['persona', 'tenant', 'role'],
    ],
];
```

## 🔧 Troubleshooting

### Common Issue: API vs CLI Discrepancy

If `OneClickLogin::for()->generate()` fails but CLI commands work, this is typically an **environment setup issue**, not a package bug:

```bash
# Quick fix - ensure clean environment
php artisan migrate:fresh
php artisan cache:clear
php artisan config:clear

# Then test
php artisan tinker
>>> OneClickLogin::for('test@example.com')->generate();
```

**For testing, always use `RefreshDatabase`:**
```php
use Illuminate\Foundation\Testing\RefreshDatabase;

class YourTest extends TestCase {
    use RefreshDatabase; // ← Prevents environment issues
}
```

👉 **Full troubleshooting guide**: [Wiki Troubleshooting](https://github.com/Grazulex/laravel-oneclicklogin/wiki/Troubleshooting)

## 🧪 Testing

```bash
composer test
```

## 🤝 Contributing

Please see the [Contributing Guide](CONTRIBUTING.md) for details.

## 🔒 Security

If you discover any security-related issues, please email [jms@grazulex.be](mailto:jms@grazulex.be) instead of using the issue tracker.

## 📝 Changelog

Please see the [Changelog](https://github.com/Grazulex/laravel-oneclicklogin/wiki/Home) for more information on what has changed recently.

## 💖 Support This Package

Laravel OneClickLogin is free, open source and maintained on my own time. If it saves you hours, here is how you can give back:

- ⭐ **Star the repository** — it helps other developers find it
- 🐦 **Share it** with your team and network
- 💖 **[Sponsor on GitHub](https://github.com/sponsors/Grazulex)**, **[buy me a coffee](https://buymeacoffee.com/grazulex)** or **[donate via PayPal](https://paypal.me/strauven)** — every contribution funds maintenance, new features and Laravel upgrades

## 📄 License

The MIT License (MIT). Please see [License File](https://github.com/Grazulex/laravel-oneclicklogin/blob/main/LICENSE.md) for more information.

## 👥 Credits

• [Jean-Marc Strauven](https://github.com/Grazulex)
• [All Contributors](https://github.com/Grazulex/laravel-oneclicklogin/contributors)

## 💬 Support

• 🐛 [Report Issues](https://github.com/Grazulex/laravel-oneclicklogin/issues)
• 💬 [Discussions](https://github.com/Grazulex/laravel-oneclicklogin/discussions)
• 📖 [Documentation](https://github.com/Grazulex/laravel-oneclicklogin/wiki)

---

**Laravel OneClickLogin** - Passwordless authentication for Laravel applications with comprehensive security features and audit trails.
