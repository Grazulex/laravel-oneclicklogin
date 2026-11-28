<?php

declare(strict_types=1);

use Grazulex\OneClickLogin\Events\MagicLinkUsed;
use Grazulex\OneClickLogin\Facades\OneClickLogin;
use Grazulex\OneClickLogin\Listeners\NotifyNewDeviceLogin;
use Grazulex\OneClickLogin\Models\MagicLink;
use Grazulex\OneClickLogin\Notifications\NewDeviceLogin;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    Notification::fake();
    config(['oneclicklogin.new_device_alert.enabled' => true]);
});

function consumeLinkFrom(?string $ipAddress, ?string $userAgent, string $email = 'jane@example.com'): ?MagicLink
{
    $link = OneClickLogin::for($email)->skipRateLimit()->generate();

    return OneClickLogin::consume($link->token)->consume($ipAddress, $userAgent);
}

it('is disabled by default', function (): void {
    expect((require __DIR__.'/../../config/oneclicklogin.php')['new_device_alert']['enabled'])->toBeFalse();

    config(['oneclicklogin.new_device_alert.enabled' => false]);

    consumeLinkFrom('203.0.113.1', 'Device-A');
    consumeLinkFrom('203.0.113.2', 'Device-B');

    Notification::assertNothingSent();
});

it('registers the listener on the MagicLinkUsed event', function (): void {
    Event::fake();

    Event::assertListening(MagicLinkUsed::class, NotifyNewDeviceLogin::class);
});

it('does not alert on the first login of an email address', function (): void {
    consumeLinkFrom('203.0.113.1', 'Device-A');

    Notification::assertNothingSent();
});

it('does not alert when the IP address and the user agent are known', function (): void {
    consumeLinkFrom('203.0.113.1', 'Device-A');
    consumeLinkFrom('203.0.113.1', 'Device-A');

    Notification::assertNothingSent();
});

it('alerts when the link is consumed from an unknown IP address', function (): void {
    consumeLinkFrom('203.0.113.1', 'Device-A');
    $link = consumeLinkFrom('203.0.113.2', 'Device-A');

    Notification::assertSentOnDemand(
        NewDeviceLogin::class,
        fn (NewDeviceLogin $notification, array $channels, AnonymousNotifiable $notifiable): bool => $notifiable->routes['mail'] === 'jane@example.com'
            && $channels === ['mail']
            && $notification->link->is($link)
            && $notification->ipAddress === '203.0.113.2'
            && $notification->userAgent === 'Device-A'
            && $notification->unknown === ['ip']
    );
    Notification::assertSentOnDemandTimes(NewDeviceLogin::class, 1);
});

it('alerts when the link is consumed from an unknown user agent', function (): void {
    consumeLinkFrom('203.0.113.1', 'Device-A');
    consumeLinkFrom('203.0.113.1', 'Device-B');

    Notification::assertSentOnDemand(
        NewDeviceLogin::class,
        fn (NewDeviceLogin $notification): bool => $notification->unknown === ['user_agent']
    );
});

it('reports both the IP address and the user agent when both are unknown', function (): void {
    consumeLinkFrom('203.0.113.1', 'Device-A');
    consumeLinkFrom('203.0.113.2', 'Device-B');

    Notification::assertSentOnDemand(
        NewDeviceLogin::class,
        fn (NewDeviceLogin $notification): bool => $notification->unknown === ['ip', 'user_agent']
    );
});

it('alerts only once for a new device', function (): void {
    consumeLinkFrom('203.0.113.1', 'Device-A');
    consumeLinkFrom('203.0.113.2', 'Device-B');
    consumeLinkFrom('203.0.113.2', 'Device-B');
    consumeLinkFrom('203.0.113.1', 'Device-A');
    consumeLinkFrom('203.0.113.1', 'Device-B');

    Notification::assertSentOnDemandTimes(NewDeviceLogin::class, 1);
});

it('keeps a separate history per email address', function (): void {
    consumeLinkFrom('203.0.113.1', 'Device-A', 'jane@example.com');
    consumeLinkFrom('203.0.113.2', 'Device-B', 'john@example.com');

    Notification::assertNothingSent();

    consumeLinkFrom('203.0.113.2', 'Device-B', 'jane@example.com');

    Notification::assertSentOnDemand(
        NewDeviceLogin::class,
        fn (NewDeviceLogin $notification, array $channels, AnonymousNotifiable $notifiable): bool => $notifiable->routes['mail'] === 'jane@example.com'
    );
    Notification::assertSentOnDemandTimes(NewDeviceLogin::class, 1);
});

it('ignores the case of the email address', function (): void {
    consumeLinkFrom('203.0.113.1', 'Device-A', 'jane@example.com');
    consumeLinkFrom('203.0.113.2', 'Device-A', 'Jane@Example.com');

    Notification::assertSentOnDemandTimes(NewDeviceLogin::class, 1);
});

it('can alert on the first login', function (): void {
    config(['oneclicklogin.new_device_alert.alert_on_first_login' => true]);

    consumeLinkFrom('203.0.113.1', 'Device-A');

    Notification::assertSentOnDemand(
        NewDeviceLogin::class,
        fn (NewDeviceLogin $notification): bool => $notification->unknown === ['ip', 'user_agent']
    );

    consumeLinkFrom('203.0.113.1', 'Device-A');

    Notification::assertSentOnDemandTimes(NewDeviceLogin::class, 1);
});

it('can compare the IP address only', function (): void {
    config(['oneclicklogin.new_device_alert.check' => ['ip']]);

    consumeLinkFrom('203.0.113.1', 'Device-A');
    consumeLinkFrom('203.0.113.1', 'Device-B');

    Notification::assertNothingSent();

    consumeLinkFrom('203.0.113.2', 'Device-B');

    Notification::assertSentOnDemand(
        NewDeviceLogin::class,
        fn (NewDeviceLogin $notification): bool => $notification->unknown === ['ip']
    );
});

it('can compare the user agent only', function (): void {
    config(['oneclicklogin.new_device_alert.check' => 'user_agent']);

    consumeLinkFrom('203.0.113.1', 'Device-A');
    consumeLinkFrom('203.0.113.2', 'Device-A');

    Notification::assertNothingSent();

    consumeLinkFrom('203.0.113.2', 'Device-B');

    Notification::assertSentOnDemandTimes(NewDeviceLogin::class, 1);
});

it('ignores a missing IP address or user agent', function (): void {
    consumeLinkFrom('203.0.113.1', 'Device-A');
    consumeLinkFrom(null, null);
    consumeLinkFrom('203.0.113.1', null);
    consumeLinkFrom(null, 'Device-A');

    Notification::assertNothingSent();
});

it('forgets a device after the configured number of days', function (): void {
    config(['oneclicklogin.new_device_alert.remember_days' => 90]);

    consumeLinkFrom('203.0.113.1', 'Device-A');

    $this->travel(60)->days();
    consumeLinkFrom('203.0.113.2', 'Device-B');

    Notification::assertSentOnDemandTimes(NewDeviceLogin::class, 1);

    // Device-A was last seen 100 days ago, Device-B 40 days ago
    $this->travel(40)->days();
    consumeLinkFrom('203.0.113.2', 'Device-B');

    Notification::assertSentOnDemandTimes(NewDeviceLogin::class, 1);

    consumeLinkFrom('203.0.113.1', 'Device-A');

    Notification::assertSentOnDemandTimes(NewDeviceLogin::class, 2);
});

it('remembers devices forever when remember_days is 0', function (): void {
    config(['oneclicklogin.new_device_alert.remember_days' => 0]);

    consumeLinkFrom('203.0.113.1', 'Device-A');

    $this->travel(2)->years();
    consumeLinkFrom('203.0.113.1', 'Device-A');

    Notification::assertNothingSent();

    consumeLinkFrom('203.0.113.2', 'Device-A');

    Notification::assertSentOnDemandTimes(NewDeviceLogin::class, 1);
});

it('notifies the user when the user model is notifiable', function (): void {
    config(['oneclicklogin.user_model' => NewDeviceTestUser::class]);

    $user = NewDeviceTestUser::create([
        'email' => 'jane@example.com',
        'name' => 'Jane',
        'password' => bcrypt('password'),
    ]);

    consumeLinkFrom('203.0.113.1', 'Device-A');
    consumeLinkFrom('203.0.113.2', 'Device-A');

    Notification::assertSentTo(
        $user,
        NewDeviceLogin::class,
        fn (NewDeviceLogin $notification): bool => $notification->ipAddress === '203.0.113.2'
    );
    Notification::assertSentOnDemandTimes(NewDeviceLogin::class, 0);
});

it('emails the link address when the user model is not notifiable or the user is unknown', function (): void {
    config(['oneclicklogin.user_model' => NewDeviceTestUser::class]);

    consumeLinkFrom('203.0.113.1', 'Device-A');
    consumeLinkFrom('203.0.113.2', 'Device-A');

    Notification::assertSentOnDemandTimes(NewDeviceLogin::class, 1);

    config(['oneclicklogin.user_model' => 'TestUser']);
    createTestUser('john@example.com');

    consumeLinkFrom('203.0.113.1', 'Device-A', 'john@example.com');
    consumeLinkFrom('203.0.113.2', 'Device-A', 'john@example.com');

    Notification::assertSentOnDemand(
        NewDeviceLogin::class,
        fn (NewDeviceLogin $notification, array $channels, AnonymousNotifiable $notifiable): bool => $notifiable->routes['mail'] === 'john@example.com'
    );
});

it('uses the configured notification class', function (): void {
    config(['oneclicklogin.new_device_alert.notification' => NewDeviceTestNotification::class]);

    consumeLinkFrom('203.0.113.1', 'Device-A');
    consumeLinkFrom('203.0.113.2', 'Device-A');

    Notification::assertSentOnDemand(NewDeviceTestNotification::class);
});

it('falls back to the package notification when the configured class does not exist', function (): void {
    config(['oneclicklogin.new_device_alert.notification' => 'App\Notifications\MissingNewDeviceLogin']);

    consumeLinkFrom('203.0.113.1', 'Device-A');
    consumeLinkFrom('203.0.113.2', 'Device-A');

    Notification::assertSentOnDemand(NewDeviceLogin::class);
});

it('never breaks the login when the alert cannot be sent', function (): void {
    config(['oneclicklogin.new_device_alert.notification' => stdClass::class]);

    consumeLinkFrom('203.0.113.1', 'Device-A');
    $link = consumeLinkFrom('203.0.113.2', 'Device-A');

    expect($link)->toBeInstanceOf(MagicLink::class)
        ->and($link->isUsed())->toBeTrue();

    Notification::assertNothingSent();
});

it('does not alert when a link is revoked', function (): void {
    consumeLinkFrom('203.0.113.1', 'Device-A');

    $link = OneClickLogin::for('jane@example.com')->bindToIp('203.0.113.2')->bindToDevice('Device-B')->generate();
    OneClickLogin::revoke($link->token);

    Notification::assertNothingSent();
});

it('alerts when the link is opened through the verification route', function (): void {
    createTestUser('jane@example.com');

    $first = OneClickLogin::for('jane@example.com')->generate();
    $this->withHeaders(['User-Agent' => 'Device-A'])->get($first->url)->assertRedirect('/dashboard');

    Notification::assertNothingSent();

    $second = OneClickLogin::for('jane@example.com')->generate();
    $this->withHeaders(['User-Agent' => 'Device-B'])->get($second->url)->assertRedirect('/dashboard');

    Notification::assertSentOnDemand(
        NewDeviceLogin::class,
        fn (NewDeviceLogin $notification): bool => $notification->userAgent === 'Device-B'
            && $notification->unknown === ['user_agent']
    );
});

it('builds the mail message of the alert', function (): void {
    config(['app.name' => 'Acme']);

    $link = consumeLinkFrom('203.0.113.1', 'Device-A');
    $notification = new NewDeviceLogin($link, '203.0.113.2', 'Mozilla/5.0 (X11; Linux x86_64)', ['ip']);
    $message = $notification->toMail(new AnonymousNotifiable());
    $lines = implode("\n", $message->introLines);

    expect($notification->via(new AnonymousNotifiable()))->toBe(['mail'])
        ->and($message->subject)->toContain('Acme')
        ->and($lines)->toContain('203.0.113.2')
        ->and($lines)->toContain('Mozilla/5.0 (X11; Linux x86_64)')
        ->and($notification->loggedInAt->equalTo($link->used_at))->toBeTrue()
        ->and($notification->toArray(new AnonymousNotifiable()))->toMatchArray([
            'email' => 'jane@example.com',
            'ip_address' => '203.0.113.2',
            'user_agent' => 'Mozilla/5.0 (X11; Linux x86_64)',
            'unknown' => ['ip'],
        ]);
});

it('removes markup from the user agent shown in the mail message', function (): void {
    $link = consumeLinkFrom('203.0.113.1', 'Device-A');
    $userAgent = 'Evil [click here](https://evil.example) <b>now</b> '.str_repeat('a', 500);

    $message = (new NewDeviceLogin($link, null, $userAgent))->toMail(new AnonymousNotifiable());
    $lines = implode("\n", $message->introLines);

    expect($lines)->toContain('Evil click here')
        ->and($lines)->not->toContain('[')
        ->and($lines)->not->toContain('<')
        ->and($lines)->not->toContain('IP address')
        ->and($lines)->not->toContain(str_repeat('a', 201));
});

class NewDeviceTestUser extends TestUser
{
    use Notifiable;
}

class NewDeviceTestNotification extends NewDeviceLogin {}
