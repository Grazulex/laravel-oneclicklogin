<?php

declare(strict_types=1);

namespace Grazulex\OneClickLogin\Listeners;

use Grazulex\OneClickLogin\Events\MagicLinkUsed;
use Grazulex\OneClickLogin\Models\MagicLink;
use Grazulex\OneClickLogin\Notifications\NewDeviceLogin;
use Grazulex\OneClickLogin\Support\EmailAddress;
use Illuminate\Contracts\Cache\Repository;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Notification as NotificationFacade;
use InvalidArgumentException;
use ReflectionClass;
use Throwable;

/**
 * Notifies the owner of a magic link when it is consumed from an IP address
 * or a user agent that was never seen for their email address.
 *
 * The listener is registered by the package and does nothing unless
 * `new_device_alert.enabled` is true. IP addresses and user agents already
 * seen are remembered (hashed) in the cache, per email address.
 */
class NotifyNewDeviceLogin
{
    /**
     * Attributes of the client that can be compared.
     *
     * @var array<int, string>
     */
    public const ATTRIBUTES = ['ip', 'user_agent'];

    /**
     * Maximum number of values remembered per attribute and per email address.
     */
    public const MAX_REMEMBERED = 20;

    public function handle(MagicLinkUsed $event): void
    {
        if (! filter_var(config('oneclicklogin.new_device_alert.enabled', false), FILTER_VALIDATE_BOOLEAN)) {
            return;
        }

        // An alert must never break the login that triggered it
        try {
            $unknown = $this->rememberClient($event->magicLink->email, [
                'ip' => $event->ipAddress,
                'user_agent' => $event->userAgent,
            ]);

            if ($unknown !== []) {
                $this->notify($event, $unknown);
            }
        } catch (Throwable $exception) {
            report($exception);
        }
    }

    /**
     * Record the client of a login and return the attributes ('ip',
     * 'user_agent') that were not known for the email address.
     *
     * An attribute without any history is not reported, unless
     * `new_device_alert.alert_on_first_login` is enabled.
     *
     * @param  array<string, string|null>  $client
     * @return array<int, string>
     */
    protected function rememberClient(string $email, array $client): array
    {
        $checked = $this->checkedAttributes();
        $alertOnFirstLogin = filter_var(config('oneclicklogin.new_device_alert.alert_on_first_login', false), FILTER_VALIDATE_BOOLEAN);
        $rememberDays = (int) config('oneclicklogin.new_device_alert.remember_days', 90);
        $now = now();
        $oldest = $rememberDays > 0 ? $now->copy()->subDays($rememberDays)->getTimestamp() : null;

        $cache = $this->cache();
        $key = $this->cacheKey($email);
        $stored = $cache->get($key);
        $stored = is_array($stored) ? $stored : [];

        $known = [];
        $unknown = [];
        $changed = false;

        foreach (self::ATTRIBUTES as $attribute) {
            $seen = $this->freshEntries($stored[$attribute] ?? null, $oldest);
            $value = $client[$attribute] ?? null;

            if (in_array($attribute, $checked, true) && ! in_array($value, [null, ''], true)) {
                $hash = hash('sha256', $attribute.'|'.$value);

                if (! isset($seen[$hash]) && ($seen !== [] || $alertOnFirstLogin)) {
                    $unknown[] = $attribute;
                }

                $seen[$hash] = $now->getTimestamp();
                $changed = true;

                // Keep the most recently seen values only
                asort($seen);
                $seen = array_slice($seen, -self::MAX_REMEMBERED, null, true);
            }

            $known[$attribute] = $seen;
        }

        if ($changed) {
            if ($rememberDays > 0) {
                $cache->put($key, $known, $now->copy()->addDays($rememberDays));
            } else {
                $cache->forever($key, $known);
            }
        }

        return $unknown;
    }

    /**
     * Keep the remembered values (hash => last seen timestamp) that are not
     * older than the given timestamp.
     *
     * @return array<int|string, int>
     */
    protected function freshEntries(mixed $entries, ?int $oldest): array
    {
        if (! is_array($entries)) {
            return [];
        }

        $fresh = [];

        foreach ($entries as $hash => $seenAt) {
            if (! is_int($seenAt)) {
                continue;
            }

            if ($oldest !== null && $seenAt < $oldest) {
                continue;
            }

            $fresh[$hash] = $seenAt;
        }

        return $fresh;
    }

    /**
     * Send the alert to the user owning the email address, or to the email
     * address itself when no notifiable user is found.
     *
     * @param  array<int, string>  $unknown
     */
    protected function notify(MagicLinkUsed $event, array $unknown): void
    {
        $link = $event->magicLink;

        $notification = (new ReflectionClass($this->notificationClass()))
            ->newInstance($link, $event->ipAddress, $event->userAgent, $unknown);

        $user = $this->resolveUser($link);

        if ($user instanceof Model) {
            NotificationFacade::send($user, $notification);

            return;
        }

        NotificationFacade::route('mail', $link->email)->notify($notification);
    }

    /**
     * Find the user of the link, when the user model can be notified.
     */
    protected function resolveUser(MagicLink $link): ?Model
    {
        $model = config('oneclicklogin.user_model');

        if (! is_string($model) || ! class_exists($model) || ! is_subclass_of($model, Model::class)) {
            return null;
        }

        if (! method_exists($model, 'routeNotificationFor')) {
            return null;
        }

        $field = config('oneclicklogin.email_field', 'email');
        $field = is_string($field) && $field !== '' ? $field : 'email';

        return $model::query()
            ->where($field, $link->email)
            ->get()
            ->first(fn (Model $user): bool => EmailAddress::matches($user->getAttribute($field), $link->email));
    }

    /**
     * Resolve the notification class of the alert.
     *
     * @return class-string<Notification>
     */
    protected function notificationClass(): string
    {
        $configured = config('oneclicklogin.new_device_alert.notification');

        if (! is_string($configured) || $configured === '' || ! class_exists($configured)) {
            return NewDeviceLogin::class;
        }

        if (! is_subclass_of($configured, Notification::class)) {
            throw new InvalidArgumentException("Notification class [{$configured}] of the new device alert must extend ".Notification::class.'.');
        }

        return $configured;
    }

    /**
     * Attributes compared with the history (`new_device_alert.check`).
     *
     * @return array<int, string>
     */
    protected function checkedAttributes(): array
    {
        $checked = config('oneclicklogin.new_device_alert.check', self::ATTRIBUTES);

        if (is_string($checked)) {
            $checked = explode(',', $checked);
        }

        if (! is_array($checked)) {
            return self::ATTRIBUTES;
        }

        $checked = array_map(
            fn (mixed $attribute): string => is_string($attribute) ? mb_strtolower(mb_trim($attribute)) : '',
            $checked
        );

        return array_values(array_intersect(self::ATTRIBUTES, $checked));
    }

    protected function cache(): Repository
    {
        $store = config('oneclicklogin.new_device_alert.cache_store');

        return Cache::store(is_string($store) && $store !== '' ? $store : null);
    }

    protected function cacheKey(string $email): string
    {
        return 'oneclicklogin:known-devices:'.hash('sha256', mb_strtolower(mb_trim($email)));
    }
}
