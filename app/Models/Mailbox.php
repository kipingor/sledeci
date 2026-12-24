<?php

namespace App\Models;

use App\Services\Zoho\ZohoMailClient;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One user's own Zoho mailbox. Without a refresh token it stands for the mailbox in the server's
 * .env file, which belongs to the business owner: the person who completed onboarding.
 */
#[Hidden(['refresh_token'])]
class Mailbox extends Model
{
    protected $guarded = ['id'];

    protected $casts = [
        'refresh_token' => 'encrypted',
        'leads_enabled' => 'boolean',
        'leads_last_run' => 'array',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** The user's mailbox, not saved yet when it is the one in .env. */
    public static function for(User $user): ?self
    {
        $mailbox = static::firstWhere('user_id', $user->id) ?? new static(['user_id' => $user->id]);

        return $mailbox->exists || $mailbox->connected() ? $mailbox : null;
    }

    public function connected(): bool
    {
        return ZohoMailClient::for($this)->configured()
            && ($this->refresh_token !== null || BusinessProfile::current()->agentOwner()?->id === $this->user_id);
    }

    public function briefingCacheKey(): string
    {
        return "briefing:zoho-mail:{$this->user_id}";
    }
}
