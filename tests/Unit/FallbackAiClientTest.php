<?php

namespace Tests\Unit;

use App\Services\AI\ClaudeAIClient;
use App\Services\AI\FallbackAiClient;
use App\Services\AI\GeminiAIClient;
use App\Services\AI\OpenAIClient;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class FallbackAiClientTest extends TestCase
{
    private function client(): FallbackAiClient
    {
        config([
            'services.anthropic.api_key' => 'a-key',
            'services.gemini.api_key' => 'g-key',
            'services.openai.api_key' => 'o-key',
        ]);

        return new FallbackAiClient([
            'anthropic' => new ClaudeAIClient,
            'gemini' => new GeminiAIClient,
            'openai' => new OpenAIClient,
        ]);
    }

    private function geminiOk(): array
    {
        return ['candidates' => [['content' => ['parts' => [['text' => 'from gemini']]]]]];
    }

    public function test_uses_anthropic_when_it_works(): void
    {
        Http::fake([
            'api.anthropic.com/*' => Http::response(['content' => [['type' => 'text', 'text' => 'from claude']]]),
            '*' => Http::response([], 500),
        ]);

        $this->assertSame('from claude', $this->client()->chat('hi'));
        Http::assertSentCount(1);
    }

    public function test_falls_through_to_gemini_when_anthropic_is_out_of_credit(): void
    {
        Http::fake([
            'api.anthropic.com/*' => Http::response(['error' => ['message' => 'Your credit balance is too low']], 400),
            'generativelanguage.googleapis.com/*' => Http::response($this->geminiOk()),
            '*' => Http::response([], 500),
        ]);

        $this->assertSame('from gemini', $this->client()->chat('hi', ['model' => 'claude-x']));
        Http::assertSent(fn ($r) => str_contains($r->url(), 'generativelanguage') && ! str_contains($r->url(), 'claude-x'));
    }

    public function test_falls_through_to_openai_last(): void
    {
        Http::fake([
            'api.anthropic.com/*' => Http::response([], 401),
            'generativelanguage.googleapis.com/*' => Http::response([], 429),
            'api.openai.com/*' => Http::response(['choices' => [['message' => ['content' => 'from openai']]]]),
        ]);

        $this->assertSame('from openai', $this->client()->chat('hi'));
    }

    public function test_rethrows_when_every_provider_fails(): void
    {
        Http::fake(['*' => Http::response([], 500)]);

        $this->expectException(\Exception::class);
        $this->client()->chat('hi');
    }
}
