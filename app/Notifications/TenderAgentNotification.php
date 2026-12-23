<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Everything the tender agent tells the owner: daily digest, reminders, pauses and failures.
 * Queued so each channel is its own job: a broken mail server must not stop the agent or hide the in-app alert.
 */
class TenderAgentNotification extends Notification implements ShouldQueue
{
    use Queueable;

    protected const AGENT = 'tender';

    protected const ACTION = 'Open tenders';

    /** @param list<string> $lines */
    public function __construct(
        public string $kind,
        public string $subject,
        public array $lines,
        public string $url = '/tenders',
    ) {}

    public function via(object $notifiable): array
    {
        return ['mail', 'database'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = (new MailMessage)->subject($this->subject)->greeting("Hello {$notifiable->name},");
        foreach ($this->lines as $line) {
            $mail->line($line);
        }

        return $mail->action(static::ACTION, url($this->url));
    }

    public function toArray(object $notifiable): array
    {
        return [
            'type' => static::AGENT.'_agent_'.$this->kind,
            'title' => $this->subject,
            'message' => implode("\n", $this->lines),
            'url' => $this->url,
        ];
    }
}
