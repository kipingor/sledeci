<?php

namespace App\Services\AI;

use App\Models\CompanySetting;

/**
 * Resolves which AI client to use based on company preference, BYOK,
 * platform subscription keys, then global env keys. With several keys
 * available it returns a FallbackAiClient so runtime failures fall through.
 */
class AiProviderResolver
{
    /** Auto mode priority. Each provider with a key is tried in turn; a failure falls through to the next. */
    public const AUTO_ORDER = ['anthropic', 'gemini', 'openai'];

    public function resolve(): AiClientInterface
    {
        $settings = null;
        try {
            $settings = CompanySetting::current();
        } catch (\Throwable) {
            // ignore
        }

        $preferred = $settings?->ai_provider ?: config('ai.provider', 'auto');

        $order = array_values(array_unique(array_filter([
            $preferred !== 'auto' ? $preferred : null,
            ...self::AUTO_ORDER,
        ])));

        $clients = [];
        foreach ($order as $provider) {
            $key = $this->keyFor($provider, $settings);
            if (! filled($key)) {
                continue;
            }

            $client = match ($provider) {
                'gemini' => $this->withConfig('services.gemini.api_key', $key, fn () => new GeminiAIClient),
                'openai' => $this->withConfig('services.openai.api_key', $key, fn () => new OpenAIClient),
                'anthropic' => $this->withConfig('services.anthropic.api_key', $key, fn () => new ClaudeAIClient),
                default => null,
            };
            if ($client) {
                $clients[$provider] = $client;
            }
        }

        return match (count($clients)) {
            0 => new NullOpenAIClient,
            1 => reset($clients),
            default => new FallbackAiClient($clients),
        };
    }

    protected function keyFor(string $provider, ?CompanySetting $settings): ?string
    {
        $byok = match ($provider) {
            'gemini' => $settings?->ai_gemini_key,
            'openai' => $settings?->ai_openai_key,
            'anthropic' => $settings?->ai_anthropic_key,
            default => null,
        };
        if (filled($byok)) {
            return $byok;
        }

        if ($settings?->hasActiveAiSubscription()) {
            $platform = config("ai.platform_keys.{$provider}");
            if (filled($platform)) {
                return $platform;
            }
        }

        return match ($provider) {
            'gemini' => config('services.gemini.api_key'),
            'openai' => config('services.openai.api_key'),
            'anthropic' => config('services.anthropic.api_key'),
            default => null,
        };
    }

    /**
     * @param  callable(): AiClientInterface  $factory
     */
    protected function withConfig(string $configKey, string $key, callable $factory): AiClientInterface
    {
        config([$configKey => $key]);

        return $factory();
    }
}
