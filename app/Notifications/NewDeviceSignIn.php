<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Models\LoginEvent;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Email to a user when their account signs in from a device/network not seen before.
 * Turn off in Settings > Security > "Email users about new devices".
 */
class NewDeviceSignIn extends Notification implements ShouldQueue
{
    use Queueable;

    /**
     * @param  string|null  $reviewUrl  where "Not you?" goes (default: admin profile > Security)
     */
    public function __construct(public LoginEvent $login, public ?string $reviewUrl = null) {}

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject(__('New sign-in to your :site account', ['site' => setting('site_name', config('app.name'))]))
            ->line(__('Your account was just used to sign in from a new device or location:'))
            ->line(__('**Device:** :device', ['device' => $this->login->device()]))
            ->line(__('**IP address:** :ip', ['ip' => $this->login->ip_address]))
            ->line(__('**Time:** :time (:timezone)', ['time' => $this->login->created_at?->translatedFormat('d M Y, H:i'), 'timezone' => config('app.timezone')]))
            ->line(__('If this was you, you can ignore this email.'))
            ->action(__('Not you? Review your account'), $this->reviewUrl ?? route('admin.profile.edit', ['tab' => 'security']))
            ->line(__('If you don\'t recognise it, change your password and sign out of other sessions right away.'));
    }
}
