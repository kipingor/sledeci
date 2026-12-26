<?php

namespace App\Notifications;

/** The owner's 07:00 brief. */
class MorningBriefNotification extends TenderAgentNotification
{
    protected const AGENT = 'brief';

    protected const ACTION = 'Open your dashboard';

    public function __construct(string $subject, array $lines)
    {
        parent::__construct('daily', $subject, $lines, '/dashboard');
    }
}
