<?php

declare(strict_types=1);

use Grazulex\OneClickLogin\Events\MagicLinkUsed;
use Grazulex\OneClickLogin\Facades\OneClickLogin;
use Grazulex\OneClickLogin\Models\MagicLink;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;

uses(RefreshDatabase::class);

it('lets only one of two concurrent consumptions of a link succeed', function (): void {
    $link = OneClickLogin::for('user@example.com')->generate();

    // Both requests validate the link before either of them consumes it
    $first = OneClickLogin::consume($link->token);
    $second = OneClickLogin::consume($link->token);

    expect($first->consume('198.51.100.1', 'Device-A'))->toBeInstanceOf(MagicLink::class)
        ->and($second->consume('203.0.113.66', 'Device-B'))->toBeNull();

    $stored = MagicLink::find($link->id);
    expect($stored->isUsed())->toBeTrue()
        ->and($stored->ip_address)->toBe('198.51.100.1')
        ->and($stored->user_agent)->toBe('Device-A');
});

it('fires MagicLinkUsed once when a link is consumed concurrently', function (): void {
    Event::fake([MagicLinkUsed::class]);
    $link = OneClickLogin::for('user@example.com')->generate();

    $first = OneClickLogin::consume($link->token);
    $second = OneClickLogin::consume($link->token);
    $first->consume();
    $second->consume();

    Event::assertDispatchedTimes(MagicLinkUsed::class, 1);
});

it('does not consume a link that expired after it was validated', function (): void {
    $link = OneClickLogin::for('user@example.com')->expiresInMinutes(5)->generate();
    $consumer = OneClickLogin::consume($link->token);

    $this->travel(6)->minutes();

    expect($consumer->consume())->toBeNull()
        ->and(MagicLink::find($link->id)->isUsed())->toBeFalse();
});

it('rejects the verification that loses the race for a link', function (): void {
    createTestUser('user@example.com');
    $link = OneClickLogin::for('user@example.com')->generate();

    // Another request consumes the link right after this one has validated it
    MagicLink::retrieved(function (MagicLink $retrieved): void {
        DB::table('magic_links')->where('id', $retrieved->id)->update(['used_at' => now()]);
    });

    $this->get("/magic-link/verify/{$link->token}")
        ->assertRedirect('/login?invalid=1')
        ->assertSessionHasErrors(['magic_link']);

    $this->assertGuest();
});

it('answers a lost race with a 400 JSON error', function (): void {
    createTestUser('user@example.com');
    $link = OneClickLogin::for('user@example.com')->generate();

    MagicLink::retrieved(function (MagicLink $retrieved): void {
        DB::table('magic_links')->where('id', $retrieved->id)->update(['used_at' => now()]);
    });

    $this->getJson("/magic-link/verify/{$link->token}")
        ->assertStatus(400)
        ->assertJson(['success' => false, 'message' => 'This magic link has already been used']);

    $this->assertGuest();
});

it('keeps the model in sync after claiming it', function (): void {
    $link = OneClickLogin::for('user@example.com')->generate();

    expect($link->claim('198.51.100.1', 'Device-A'))->toBeTrue()
        ->and($link->isUsed())->toBeTrue()
        ->and($link->isDirty())->toBeFalse()
        ->and($link->claim())->toBeFalse();
});

it('does not claim a link that is not saved', function (): void {
    expect((new MagicLink(['email' => 'user@example.com', 'expires_at' => now()->addHour()]))->claim())->toBeFalse();
});
