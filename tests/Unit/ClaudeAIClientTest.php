<?php

namespace Tests\Unit;

use App\Services\AI\ClaudeAIClient;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ClaudeAIClientTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['services.anthropic.api_key' => 'a-key']);
        Http::fake(['api.anthropic.com/*' => Http::response(['content' => [
            ['type' => 'thinking', 'thinking' => ''],
            ['type' => 'text', 'text' => 'answer'],
        ]])]);
    }

    public function test_complex_work_uses_sonnet_without_sampling_params(): void
    {
        $this->assertSame('answer', (new ClaudeAIClient)->chat('hi', ['temperature' => 0.4, 'max_tokens' => 800]));

        Http::assertSent(fn ($r) => $r['model'] === 'claude-sonnet-5-5'
            && ! isset($r['temperature'])
            && $r['max_tokens'] >= 4096
            && $r['fallbacks'] === 'default');
    }

    public function test_fast_tier_uses_haiku(): void
    {
        (new ClaudeAIClient)->chat('hi', ['tier' => 'fast']);

        Http::assertSent(fn ($r) => $r['model'] === 'claude-haiku-5-5'
            && $r['output_config'] === ['effort' => 'low']
            && ! isset($r['fallbacks']));
    }
}
