<?php

namespace App\Notifications;

/** Asks the owner about emails that look like new business. */
class EmailLeadNotification extends TenderAgentNotification
{
    protected const AGENT = 'email_lead';

    protected const ACTION = 'Review emails';
}
