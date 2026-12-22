<?php

namespace App\Notifications;

/** Everything the outreach agent tells the owner. */
class OutreachAgentNotification extends TenderAgentNotification
{
    protected const AGENT = 'outreach';

    protected const ACTION = 'Open prospects';

    public function __construct(string $kind, string $subject, array $lines, string $url = '/prospects')
    {
        parent::__construct($kind, $subject, $lines, $url);
    }
}
