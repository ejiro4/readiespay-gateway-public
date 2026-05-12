<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Domain\Merchants\Models\Merchant;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

final class MerchantUserInvitation extends Notification
{
    use Queueable;

    public function __construct(
        public readonly string $token,
        public readonly Merchant $merchant,
        public readonly string $inviterEmail,
    ) {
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
        $merchantName = $this->merchant->business_name ?? 'a ReadiesPay merchant account';
        $portalBase = rtrim((string) env('PORTAL_URL', 'https://dashboard.readiespay.com'), '/');
        $url = sprintf(
            '%s/reset-password?token=%s&email=%s',
            $portalBase,
            $this->token,
            urlencode($notifiable->getEmailForPasswordReset()),
        );

        return (new MailMessage())
            ->subject("You've been invited to {$merchantName} on ReadiesPay")
            ->greeting('Welcome to ReadiesPay!')
            ->line("{$this->inviterEmail} has invited you to join {$merchantName} as a {$notifiable->role}.")
            ->line('Click the button below to set your password and sign in.')
            ->action('Set your password', $url)
            ->line('This invitation link expires in 60 minutes. If it has already expired, ask whoever invited you to send a new one.')
            ->salutation('— The ReadiesPay team');
    }
}
