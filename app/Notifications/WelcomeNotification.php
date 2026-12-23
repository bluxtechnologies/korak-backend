<?php

namespace App\Notifications;

use App\Models\Customer;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class WelcomeNotification extends Notification implements ShouldQueue
{
    use Queueable;

    /**
     * Get the notification's delivery channels.
     *
     * @return list<string>
     */
    public function via(mixed $notifiable): array
    {
        return ['mail', 'database'];
    }

    /**
     * Build the mail representation of the notification.
     */
    public function toMail(mixed $notifiable): MailMessage
    {
        $frontendUrl = rtrim((string) config('app.frontend_url', 'https://korakdigital.com'), '/');
        $displayName = $this->resolveDisplayName($notifiable);
        $username = $notifiable instanceof Customer ? $notifiable->username : '';

        return (new MailMessage)
            ->subject('Welcome to Korak Digitals!')
            ->markdown('mail.auth.welcome', [
                'displayName' => $displayName,
                'username' => $username,
                'dashboardUrl' => $frontendUrl,
                'walletUrl' => $frontendUrl.'/wallet',
                'virtualNumbersUrl' => $frontendUrl.'/virtual-numbers',
            ]);
    }

    /**
     * Get the database representation of the notification.
     *
     * @return array<string, mixed>
     */
    public function toDatabase(mixed $notifiable): array
    {
        $displayName = $this->resolveDisplayName($notifiable);

        return [
            'title' => 'Welcome to Korak Digitals!',
            'message' => "Hi {$displayName}, your account is ready. Fund your wallet to start using Airtime, Data, Bills, and Virtual Numbers.",
            'category' => 'account',
        ];
    }

    /**
     * Resolve a friendly display name for the recipient.
     */
    protected function resolveDisplayName(mixed $notifiable): string
    {
        if ($notifiable instanceof Customer) {
            if (! empty($notifiable->first_name)) {
                return trim((string) $notifiable->first_name);
            }

            if (! empty($notifiable->username)) {
                return trim((string) $notifiable->username);
            }
        }

        return 'there';
    }
}
