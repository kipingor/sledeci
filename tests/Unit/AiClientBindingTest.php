<?php

namespace Tests\Unit;

use App\Services\AI\AiClientInterface;
use App\Services\AI\AiProviderResolver;
use App\Services\AI\ClaudeAIClient;
use App\Services\AI\FallbackAiClient;
use App\Services\AI\GeminiAIClient;
use App\Services\AI\NullOpenAIClient;
use Tests\TestCase;

class AiClientBindingTest extends TestCase
{
    public function test_auto_order_is_anthropic_then_gemini_then_openai(): void
    {
        config([
            'ai.provider' => 'auto',
            'services.gemini.api_key' => 'test-gemini-key',
            'services.openai.api_key' => 'test-openai-key',
            'services.anthropic.api_key' => 'test-anthropic-key',
        ]);

        $client = (new AiProviderResolver)->resolve();

        $this->assertInstanceOf(FallbackAiClient::class, $client);
        $this->assertSame(['anthropic', 'gemini', 'openai'], array_keys($client->clients()));
        $this->assertInstanceOf(ClaudeAIClient::class, $client->clients()['anthropic']);
    }

    public function test_auto_skips_providers_without_a_key(): void
    {
        config([
            'ai.provider' => 'auto',
            'services.gemini.api_key' => 'test-gemini-key',
            'services.openai.api_key' => 'test-openai-key',
            'services.anthropic.api_key' => null,
            'ai.platform_keys' => ['gemini' => null, 'openai' => null, 'anthropic' => null],
        ]);

        $client = (new AiProviderResolver)->resolve();

        $this->assertSame(['gemini', 'openai'], array_keys($client->clients()));
    }

    public function test_single_key_returns_that_client_directly(): void
    {
        config([
            'ai.provider' => 'auto',
            'services.gemini.api_key' => 'test-gemini-key',
            'services.openai.api_key' => null,
            'services.anthropic.api_key' => null,
            'ai.platform_keys' => ['gemini' => null, 'openai' => null, 'anthropic' => null],
        ]);

        $client = (new AiProviderResolver)->resolve();

        $this->assertInstanceOf(GeminiAIClient::class, $client);
        $this->assertInstanceOf(AiClientInterface::class, $client);
    }

    public function test_explicit_provider_goes_first_then_auto_order(): void
    {
        config([
            'ai.provider' => 'openai',
            'services.gemini.api_key' => 'test-gemini-key',
            'services.openai.api_key' => 'test-openai-key',
            'services.anthropic.api_key' => 'test-anthropic-key',
        ]);

        $client = (new AiProviderResolver)->resolve();

        $this->assertSame(['openai', 'anthropic', 'gemini'], array_keys($client->clients()));
    }

    public function test_falls_back_to_null_client_without_keys(): void
    {
        config([
            'ai.provider' => 'auto',
            'services.gemini.api_key' => null,
            'services.openai.api_key' => null,
            'services.anthropic.api_key' => null,
            'ai.platform_keys' => ['gemini' => null, 'openai' => null, 'anthropic' => null],
        ]);

        $client = (new AiProviderResolver)->resolve();

        $this->assertInstanceOf(NullOpenAIClient::class, $client);
    }

    public function test_container_resolves_via_provider_resolver(): void
    {
        config([
            'services.gemini.api_key' => 'test-gemini-key',
            'services.openai.api_key' => null,
            'services.anthropic.api_key' => null,
        ]);

        $this->assertInstanceOf(AiClientInterface::class, $this->app->make(AiClientInterface::class));
    }
}
