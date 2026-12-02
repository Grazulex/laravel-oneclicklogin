<?php

declare(strict_types=1);

use Grazulex\OneClickLogin\Facades\OneClickLogin;
use Grazulex\OneClickLogin\Support\EmailAddress;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Schema;

uses(RefreshDatabase::class);

/**
 * Recreate the users table with an accent- and case-insensitive email column,
 * the way MySQL / MariaDB default collations compare strings.
 */
function useAccentInsensitiveEmailColumn(): void
{
    $fold = function (string $value): string {
        $decomposed = Normalizer::normalize(mb_strtolower($value), Normalizer::FORM_D);

        return (string) preg_replace('/\p{Mn}+/u', '', is_string($decomposed) ? $decomposed : $value);
    };
    $compare = fn (string $a, string $b): int => strcmp($fold($a), $fold($b));

    $pdo = DB::connection()->getPdo();

    if (class_exists(Pdo\Sqlite::class) && $pdo instanceof Pdo\Sqlite) {
        $pdo->createCollation('ACCENT_CI', $compare);
    } else {
        $pdo->sqliteCreateCollation('ACCENT_CI', $compare);
    }

    Schema::dropIfExists('users');
    Schema::create('users', function (Blueprint $table): void {
        $table->id();
        $table->string('name');
        $table->string('email')->collation('ACCENT_CI')->unique();
        $table->timestamp('email_verified_at')->nullable();
        $table->string('password');
        $table->rememberToken();
        $table->timestamps();
    });
}

it('does not log in a user whose email only matches the link address through the database collation', function (): void {
    useAccentInsensitiveEmailColumn();
    createTestUser('victim@example.com');

    // The database considers the two addresses equal...
    expect(TestUser::where('email', 'victim@exämple.com')->exists())->toBeTrue();

    // ...but the link was mailed to another domain (xn--exmple-cua.com)
    $link = OneClickLogin::for('victim@exämple.com')->generate();

    $this->get("/magic-link/verify/{$link->token}")
        ->assertRedirect('/login?invalid=1')
        ->assertSessionHasErrors(['magic_link']);

    $this->assertGuest();
});

it('still logs in a user whose email differs from the link address by letter case only', function (): void {
    useAccentInsensitiveEmailColumn();
    $user = createTestUser('Jane.Doe@Example.com');

    $link = OneClickLogin::for('jane.doe@example.com')->generate();

    $this->get("/magic-link/verify/{$link->token}")->assertRedirect('/dashboard');

    $this->assertAuthenticatedAs($user);
});

it('does not send the new device alert to a user matched through the database collation', function (): void {
    useAccentInsensitiveEmailColumn();
    Notification::fake();
    config([
        'oneclicklogin.new_device_alert.enabled' => true,
        'oneclicklogin.new_device_alert.alert_on_first_login' => true,
        'oneclicklogin.user_model' => NotifiableEmailMatchUser::class,
    ]);
    NotifiableEmailMatchUser::create(['name' => 'Victim', 'email' => 'victim@example.com', 'password' => 'x']);

    $link = OneClickLogin::for('victim@exämple.com')->skipRateLimit()->generate();
    OneClickLogin::consume($link->token)->consume('203.0.113.1', 'Device-A');

    Notification::assertNotSentTo(NotifiableEmailMatchUser::first(), Grazulex\OneClickLogin\Notifications\NewDeviceLogin::class);
    Notification::assertSentTo(new AnonymousNotifiable(), Grazulex\OneClickLogin\Notifications\NewDeviceLogin::class);
});

it('compares email addresses case-insensitively and nothing else', function (mixed $stored, string $email, bool $expected): void {
    expect(EmailAddress::matches($stored, $email))->toBe($expected);
})->with([
    'same address' => ['user@example.com', 'user@example.com', true],
    'letter case' => ['User@Example.COM', 'user@example.com', true],
    'accented domain' => ['user@example.com', 'user@exämple.com', false],
    'accented local part' => ['user@example.com', 'üser@example.com', false],
    'dotless i' => ['admin@example.com', 'admın@example.com', false],
    'trailing space' => ['user@example.com', 'user@example.com ', false],
    'not a string' => [null, 'user@example.com', false],
    'empty' => ['', '', false],
]);

if (! class_exists('NotifiableEmailMatchUser')) {
    class NotifiableEmailMatchUser extends Illuminate\Foundation\Auth\User
    {
        use Notifiable;

        protected $table = 'users';

        protected $fillable = ['email', 'name', 'password'];
    }
}
