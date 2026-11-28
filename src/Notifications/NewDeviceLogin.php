<?php

declare(strict_types=1);

namespace Grazulex\OneClickLogin\Notifications;

use Carbon\CarbonInterface;
use Grazulex\OneClickLogin\Models\MagicLink;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Warns the owner of a magic link that it was consumed from an IP address or
 * a user agent never seen before (default `new_device_alert.notification` class).
 */
class NewDeviceLogin extends Notification
{
    public CarbonInterface $loggedInAt;

    /**
     * @param  array<int, string>  $unknown  What was not recognized: 'ip' and/or 'user_agent'
     */
    public function __construct(
        public MagicLink $link,
        public ?string $ipAddress = null,
        public ?string $userAgent = null,
        public array $unknown = []
    ) {
        $this->loggedInAt = $link->used_at ?? now();
    }

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $app = $this->appName();

        $message = (new MailMessage())
            ->subject(__('New login to :app', ['app' => $app]))
            ->line(__('Your login link for :app was just used from a device or network we do not recognize.', ['app' => $app]))
            ->line(__('Time: :time', ['time' => $this->loggedInAt->format('Y-m-d H:i:s T')]));

        $ipAddress = $this->displayValue($this->ipAddress);

        if ($ipAddress !== null) {
            $message->line(__('IP address: :ip', ['ip' => $ipAddress]));
        }

        $userAgent = $this->displayValue($this->userAgent);

        if ($userAgent !== null) {
            $message->line(__('Device: :device', ['device' => $userAgent]));
        }

        return $message
            ->line(__('If this was you, no action is needed.'))
            ->line(__('If it was not, someone else may have had access to your login link: review the recent activity of your account.'));
    }

    /**
     * Representation for array-based channels (e.g. database).
     *
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return [
            'email' => $this->link->email,
            'ip_address' => $this->ipAddress,
            'user_agent' => $this->userAgent,
            'unknown' => $this->unknown,
            'logged_in_at' => $this->loggedInAt->toIso8601String(),
        ];
    }

    /**
     * Make a client-provided value safe to show in a message: the user agent
     * is chosen by whoever opened the link, so markup characters are removed
     * and the value is shortened.
     */
    protected function displayValue(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $clean = preg_replace('/[^\p{L}\p{N} .,;:()\/_+\-]/u', '', $value) ?? '';
        $clean = mb_trim(mb_substr($clean, 0, 200));

        return $clean === '' ? null : $clean;
    }

    /**
     * Name of the application, as shown to the recipient.
     */
    protected function appName(): string
    {
        $name = config('app.name');

        return is_string($name) && $name !== '' ? $name : 'Laravel';
    }
}
