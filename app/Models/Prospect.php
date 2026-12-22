<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A company the outreach agent found (or the owner added) that is not a lead yet. */
class Prospect extends Model
{
    public const STATUSES = ['researching', 'ready', 'contacted', 'replied', 'converted', 'dismissed', 'bounced', 'opted_out'];

    private const FREE_MAIL = ['gmail.com', 'googlemail.com', 'yahoo.com', 'yahoo.co.uk', 'ymail.com', 'hotmail.com', 'outlook.com', 'live.com', 'icloud.com', 'aol.com', 'proton.me', 'protonmail.com', 'zoho.com'];

    private const COMPANY_MAILBOX = '/^(info|hello|hi|contact|contacts|contactus|enquir(y|ies)|inquir(y|ies)|sales|marketing|office|admin|administration|support|help|reception|reservations?|bookings?|business|procurement|purchasing|partnerships?|customercare|customerservice|care|mail|team|media|communications?|hr|jobs|careers|accounts|finance|operations|management|general|headoffice|hq)([._-]?(ke|kenya|nairobi|desk|office|team))?\d*$/i';

    protected $guarded = ['id'];

    protected $casts = [
        'fit_score' => 'integer',
        'fit_reasons' => 'array',
        'signals' => 'array',
    ];

    protected $appends = ['personal_address'];

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    public function emails(): HasMany
    {
        return $this->hasMany(ProspectEmail::class)->orderBy('step');
    }

    /** True when the address looks like a named person's, which Kenyan law treats as personal data. */
    public function getPersonalAddressAttribute(): bool
    {
        return $this->email !== null && ! self::isCompanyMailbox($this->email);
    }

    public static function isCompanyMailbox(string $email): bool
    {
        return (bool) preg_match(self::COMPANY_MAILBOX, strstr($email, '@', true) ?: '');
    }

    public static function isFreeMail(string $domain): bool
    {
        return in_array(strtolower($domain), self::FREE_MAIL, true);
    }

    /** What to match a reply on: anyone at the company's own domain, or the exact free-mail address. */
    public static function senderKey(string $email): string
    {
        $email = strtolower($email);
        $domain = substr(strrchr($email, '@') ?: '', 1);

        return $domain === '' || self::isFreeMail($domain) ? $email : $domain;
    }

    /** Why this company must not be emailed, or null when it may be. */
    public static function blockedReason(string $company, string $domain, ?string $email): ?string
    {
        $profile = BusinessProfile::current();
        $names = array_filter([strtolower(trim($company)), strtolower($domain), strtolower((string) $email), $email ? self::senderKey($email) : null]);
        $listed = fn (?array $list) => array_intersect($names, array_map(fn ($v) => strtolower(ltrim(trim((string) $v), '@')), $list ?? [])) !== [];

        if ($listed($profile->do_not_contact)) {
            return 'On your do-not-contact list.';
        }
        if ($listed($profile->competitors)) {
            return 'Listed as a competitor.';
        }
        if (! $email) {
            return null;
        }

        $sameSender = function (Builder $q) use ($email) {
            $key = self::senderKey($email);
            str_contains($key, '@') ? $q->where('email', $key) : $q->where('email', 'like', '%@'.addcslashes($key, '%_\\'));
        };

        return match (true) {
            self::where('status', 'opted_out')->where($sameSender)->exists() => 'They asked not to be contacted.',
            User::where($sameSender)->exists() => 'Already a client or user in Sledeci.',
            Contact::where($sameSender)->exists() => 'Already in your contacts.',
            default => null,
        };
    }
}
