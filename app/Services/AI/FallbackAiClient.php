<?php

namespace App\Services\AI;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * Tries each provider in order and moves to the next when one throws
 * (bad key, out of credit, rate limit, outage). The last error is rethrown.
 */
class FallbackAiClient implements AiClientInterface
{
    /**
     * @param  array<string, AiClientInterface>  $clients  provider name => client, in priority order
     */
    public function __construct(protected array $clients) {}

    /** @return array<string, AiClientInterface> */
    public function clients(): array
    {
        return $this->clients;
    }

    public function chat($messages, array $options = []): string
    {
        return $this->attempt(fn (AiClientInterface $c, array $o) => $c->chat($messages, $o), $options);
    }

    public function chatStream($messages, callable $callback, array $options = []): void
    {
        $streamed = false;
        $tracking = function ($chunk) use ($callback, &$streamed) {
            $streamed = true;
            $callback($chunk);
        };

        // Once text reached the caller, switching provider would duplicate output.
        $this->attempt(
            fn (AiClientInterface $c, array $o) => $c->chatStream($messages, $tracking, $o),
            $options,
            function () use (&$streamed) {
                return ! $streamed;
            },
        );
    }

    public function embeddings($input, string $model = 'text-embedding-ada-002'): array
    {
        return $this->attempt(fn (AiClientInterface $c) => $c->embeddings($input, $model));
    }

    public function imageGeneration(string $prompt, array $options = []): array
    {
        return $this->attempt(fn (AiClientInterface $c, array $o) => $c->imageGeneration($prompt, $o), $options);
    }

    public function moderation(string $content): array
    {
        return $this->attempt(fn (AiClientInterface $c) => $c->moderation($content));
    }

    public function cachedChat(string $cacheKey, $messages, array $options = [], int $ttl = 3600): string
    {
        return Cache::remember($cacheKey, $ttl, fn () => $this->chat($messages, $options));
    }

    public function chatWithFunctions($messages, array $functions, array $options = []): array
    {
        return $this->attempt(fn (AiClientInterface $c, array $o) => $c->chatWithFunctions($messages, $functions, $o), $options);
    }

    public function countTokens(string $text): int
    {
        return $this->primary()->countTokens($text);
    }

    public function listModels(): array
    {
        return $this->primary()->listModels();
    }

    public function setDefaultModel(string $model): self
    {
        // Model names are provider-specific, so only the primary gets it.
        $this->primary()->setDefaultModel($model);

        return $this;
    }

    public function setTimeout(int $timeout): self
    {
        foreach ($this->clients as $client) {
            $client->setTimeout($timeout);
        }

        return $this;
    }

    protected function primary(): AiClientInterface
    {
        return reset($this->clients);
    }

    /**
     * @template T
     *
     * @param  callable(AiClientInterface, array): T  $call
     * @param  (callable(): bool)|null  $canFallBack
     * @return T
     */
    protected function attempt(callable $call, array $options = [], ?callable $canFallBack = null): mixed
    {
        $last = null;
        $first = true;

        foreach ($this->clients as $provider => $client) {
            try {
                // A caller-chosen model belongs to the primary provider; fallbacks use their own default.
                return $call($client, $first ? $options : array_diff_key($options, ['model' => true]));
            } catch (\Throwable $e) {
                if ($canFallBack && ! $canFallBack()) {
                    throw $e;
                }
                Log::warning('AI provider failed, trying next', ['provider' => $provider, 'error' => $e->getMessage()]);
                $last = $e;
                $first = false;
            }
        }

        throw $last ?? new \RuntimeException('No AI provider configured.');
    }
}
