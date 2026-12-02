<?php

declare(strict_types=1);

use Grazulex\OneClickLogin\Facades\OneClickLogin;
use Grazulex\OneClickLogin\Models\MagicLink;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('counts the case variants of an address against the same hourly limit', function (): void {
    config(['oneclicklogin.rate_limit.issue_per_email_per_hour' => 3]);

    OneClickLogin::for('victim@example.com')->generate();
    OneClickLogin::for('Victim@example.com')->generate();
    OneClickLogin::for(' VICTIM@EXAMPLE.COM ')->generate();

    expect(fn () => OneClickLogin::for('vIctim@Example.com')->generate())->toThrow(Exception::class, 'Rate limit exceeded')
        ->and(MagicLink::count())->toBe(3);
});

it('keeps a separate limit for other addresses', function (): void {
    config(['oneclicklogin.rate_limit.issue_per_email_per_hour' => 1]);

    OneClickLogin::for('first@example.com')->generate();
    OneClickLogin::for('second@example.com')->generate();

    expect(MagicLink::count())->toBe(2);
});
