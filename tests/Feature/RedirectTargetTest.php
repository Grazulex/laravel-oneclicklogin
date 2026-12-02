<?php

declare(strict_types=1);

use Grazulex\OneClickLogin\Facades\OneClickLogin;
use Grazulex\OneClickLogin\Support\RedirectTarget;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    config(['app.url' => 'http://localhost', 'oneclicklogin.default_redirect_url' => '/dashboard']);
});

it('does not redirect to another host after login', function (string $target): void {
    createTestUser('user@example.com');
    $link = OneClickLogin::for('user@example.com')->redirectTo($target)->generate();

    $this->get("/magic-link/verify/{$link->token}")->assertRedirect('/dashboard');
    $this->assertAuthenticated();
})->with([
    'absolute URL' => 'https://evil.example/phish',
    'protocol-relative URL' => '//evil.example/phish',
    'backslash' => '/\\evil.example/phish',
    'javascript scheme' => 'javascript:alert(1)',
    'look-alike subdomain' => 'https://localhost.evil.example/',
]);

it('returns the safe redirect URL in JSON responses', function (): void {
    createTestUser('user@example.com');
    $link = OneClickLogin::for('user@example.com')->redirectTo('https://evil.example/phish')->generate();

    $this->getJson("/magic-link/verify/{$link->token}")
        ->assertOk()
        ->assertJson(['success' => true, 'redirect_url' => '/dashboard']);
});

it('stores the safe redirect URL for the registration of unknown users', function (): void {
    config(['oneclicklogin.allow_unknown_users' => true]);
    $link = OneClickLogin::for('new@example.com')->redirectTo('https://evil.example/phish')->generate();

    $this->get("/magic-link/verify/{$link->token}")->assertRedirect('/register');

    expect(session('magic_link_redirect'))->toBe('/dashboard');
});

it('keeps redirecting to paths and to the application host', function (string $target): void {
    createTestUser('user@example.com');
    $link = OneClickLogin::for('user@example.com')->redirectTo($target)->generate();

    $this->get("/magic-link/verify/{$link->token}")->assertRedirect($target);
})->with([
    'path' => '/profile?tab=security',
    'application URL' => 'http://localhost/profile',
]);

it('redirects to hosts listed in security.allowed_redirect_hosts', function (): void {
    config(['oneclicklogin.security.allowed_redirect_hosts' => ['app.example.com', '*.tenant.example']]);
    createTestUser('user@example.com');

    $exact = OneClickLogin::for('user@example.com')->redirectTo('https://app.example.com/home')->generate();
    $this->get("/magic-link/verify/{$exact->token}")->assertRedirect('https://app.example.com/home');

    auth()->logout();

    $wildcard = OneClickLogin::for('user@example.com')->redirectTo('https://acme.tenant.example/home')->generate();
    $this->get("/magic-link/verify/{$wildcard->token}")->assertRedirect('https://acme.tenant.example/home');
});

it('falls back to "/" when the default redirect URL is not allowed either', function (): void {
    config(['oneclicklogin.default_redirect_url' => 'https://evil.example']);

    expect(RedirectTarget::resolve('https://evil.example/phish'))->toBe('/');
});

it('decides which redirect URLs are allowed', function (string $url, bool $allowed): void {
    config(['oneclicklogin.security.allowed_redirect_hosts' => 'partner.example, *.tenant.example']);

    expect(RedirectTarget::isAllowed($url))->toBe($allowed);
})->with([
    ['/dashboard', true],
    ['dashboard', true],
    ['http://localhost/dashboard', true],
    ['https://LOCALHOST/dashboard', true],
    ['https://partner.example/x', true],
    ['https://a.tenant.example/x', true],
    ['https://tenant.example/x', false],
    ['https://eviltenant.example/x', false],
    ['https://partner.example.evil.example/x', false],
    ['//evil.example', false],
    ['///evil.example', false],
    ['/\\evil.example', false],
    [' //evil.example', false],
    ["/\t/evil.example", false],
    ['https:evil.example', false],
    ['ftp://localhost/file', false],
    ['javascript:alert(1)', false],
    ['data:text/html,x', false],
    ['', false],
]);
