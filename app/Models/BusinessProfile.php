<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * The single business profile that every agent reads before it acts.
 */
class BusinessProfile extends Model
{
    protected $guarded = ['id', 'onboarding_completed_at', 'completed_by'];

    /** Fields that must be filled before onboarding can be completed. */
    public const REQUIRED_FOR_ONBOARDING = [
        'business_name',
        'description',
        'services',
        'ideal_client',
        'target_regions',
        'tone_of_voice',
        'email_signature',
    ];

    /**
     * Fields each agent needs. Agent keys match the agent folder names.
     * Used by the scheduler: skip an agent while missingFor() is not empty.
     */
    public const AGENT_REQUIREMENTS = [
        'prospector' => ['business_name', 'services', 'ideal_client', 'target_regions'],
        'outreach'   => ['business_name', 'services', 'tone_of_voice', 'email_signature'],
        'follow-up'  => ['business_name', 'tone_of_voice', 'email_signature'],
        'proposals'  => ['business_name', 'description', 'services', 'tone_of_voice'],
        'marketing'  => ['business_name', 'description', 'services', 'ideal_client', 'tone_of_voice'],
        'tender'     => ['services', 'target_regions', 'tender_sources'],
    ];

    protected function casts(): array
    {
        return [
            'services'                => 'array',
            'target_industries'       => 'array',
            'target_regions'          => 'array',
            'do_not_contact'          => 'array',
            'competitors'             => 'array',
            'tender_sources'          => 'array',
            'certifications'          => 'array',
            'tenders_enabled'         => 'boolean',
            'tender_last_run'         => 'array',
            'outreach_enabled'        => 'boolean',
            'marketing_enabled'       => 'boolean',
            'proposals_enabled'       => 'boolean',
            'morning_brief_enabled'   => 'boolean',
            'morning_brief'           => 'array',
            'agents_off'              => 'array',
            'pricing_min'             => 'decimal:2',
            'pricing_max'             => 'decimal:2',
            'tender_min_value'        => 'decimal:2',
            'tender_max_value'        => 'decimal:2',
            'onboarding_completed_at' => 'datetime',
        ];
    }

    /** The one profile row, created empty on first access. */
    public static function current(): self
    {
        return static::query()->first() ?? static::create([]);
    }

    public static function onboarded(): bool
    {
        return static::query()->whereNotNull('onboarding_completed_at')->exists();
    }

    public function isOnboarded(): bool
    {
        return $this->onboarding_completed_at !== null;
    }

    /** Required fields that are still empty. */
    public function missingForOnboarding(): array
    {
        return $this->emptyAmong(self::REQUIRED_FOR_ONBOARDING);
    }

    /**
     * What an agent is still missing. Empty array means it may run.
     * "onboarding" is returned alone while the interview is incomplete.
     */
    public function missingFor(string $agent): array
    {
        if (! $this->isOnboarded()) {
            return ['onboarding'];
        }

        if ($agent === 'tender' && ! $this->tenders_enabled) {
            return ['tenders_enabled'];
        }

        if (in_array($agent, ['prospector', 'outreach'], true) && ! $this->outreach_enabled) {
            return ['outreach_enabled'];
        }

        return $this->emptyAmong(self::AGENT_REQUIREMENTS[$agent] ?? []);
    }

    public function readyFor(string $agent): bool
    {
        return $this->missingFor($agent) === [];
    }

    /** For agents without a switch of their own: on unless an administrator switched them off. */
    public function agentOn(string $key): bool
    {
        return ! in_array($key, $this->agents_off ?? [], true);
    }

    /** Who the agents work for and report to. */
    public function agentOwner(): ?User
    {
        return User::find($this->completed_by) ?? User::query()->orderBy('id')->first();
    }

    private function emptyAmong(array $fields): array
    {
        return array_values(array_filter($fields, function (string $field) {
            $value = $this->{$field};

            return $value === null || $value === '' || $value === [];
        }));
    }
}