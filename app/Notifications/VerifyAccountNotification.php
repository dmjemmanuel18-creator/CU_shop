<?php

namespace App\Notifications;

use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Notifications\Messages\MailMessage;

class VerifyAccountNotification extends VerifyEmail
{
    protected function buildMailMessage($url): MailMessage
    {
        return (new MailMessage)
            ->subject('Activate your Campus Store account')
            ->greeting('Welcome to Campus Store!')
            ->line('Click the button below to verify your email address and activate your account.')
            ->action('Activate Account', $url)
            ->line('This activation link will expire in 60 minutes. If you did not create an account, you can safely ignore this email.');
    }
}
