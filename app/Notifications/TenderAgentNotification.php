<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Everything the tender agent tells the owner: daily digest, reminders, pauses and failures. */
class TenderAgentNotification extends Notification
{
    use Queueable;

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

        return $mail->action('Open tenders', url($this->url));
    }

    public function toArray(object $notifiable): array
    {
        return [
            'type' => 'tender_agent_'.$this->kind,
            'title' => $this->subject,
            'message' => implode("\n", $this->lines),
            'url' => $this->url,
        ];
    }
}
