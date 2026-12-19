<?php

namespace Tests\Feature;

use App\Models\BusinessProfile;
use App\Models\CompanySetting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class OnboardingInterviewTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.gemini.api_key'    => null,
            'services.openai.api_key'    => null,
            'services.anthropic.api_key' => null,
        ]);

        Role::findOrCreate('admin');
        $this->admin = User::factory()->create();
        $this->admin->assignRole('admin');
    }

    public function test_page_says_when_ai_is_not_set_up(): void
    {
        $this->actingAs($this->admin)
            ->get(route('onboarding.show'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where('ai_available', false));
    }

    public function test_chat_without_ai_returns_conflict(): void
    {
        $this->actingAs($this->admin)
            ->postJson(route('onboarding.chat'), ['messages' => [['role' => 'user', 'content' => 'Hi']]])
            ->assertStatus(409);
    }

    public function test_chat_saves_only_valid_known_fields(): void
    {
        config(['services.gemini.api_key' => 'test-key']);

        $turn = json_encode([
            'reply'   => 'Thanks! Which regions do you serve?',
            'updates' => [
                'business_name'    => 'Acme Web',
                'services'         => ['Websites', 'SEO'],
                'pricing_currency' => 'SHILLINGS',
                'completed_by'     => 999,
            ],
        ]);

        Http::fake([
            'generativelanguage.googleapis.com/*' => Http::response([
                'candidates' => [['content' => ['parts' => [['text' => "```json\n{$turn}\n```"]]]]],
            ]),
        ]);

        $this->actingAs($this->admin)
            ->postJson(route('onboarding.chat'), ['messages' => [['role' => 'user', 'content' => 'We are Acme Web.']]])
            ->assertOk()
            ->assertJsonPath('reply', 'Thanks! Which regions do you serve?')
            ->assertJsonPath('profile.business_name', 'Acme Web');

        $profile = BusinessProfile::current()->fresh();
        $this->assertSame('Acme Web', $profile->business_name);
        $this->assertSame(['Websites', 'SEO'], $profile->services);
        $this->assertNotSame('SHILLINGS', $profile->pricing_currency);
        $this->assertNull($profile->completed_by);
    }

    public function test_bad_gemini_key_is_rejected_and_good_key_is_saved(): void
    {
        Http::fake([
            'generativelanguage.googleapis.com/*' => Http::sequence()
                ->push(['error' => ['message' => 'API key not valid']], 400)
                ->push(['models' => []]),
        ]);

        $this->actingAs($this->admin)
            ->post(route('onboarding.ai-key'), ['gemini_key' => 'bad'])
            ->assertSessionHasErrors('gemini_key');
        $this->assertNull(CompanySetting::current()->fresh()->ai_gemini_key);

        $this->actingAs($this->admin)
            ->post(route('onboarding.ai-key'), ['gemini_key' => ' good-key '])
            ->assertSessionHasNoErrors();
        $this->assertSame('good-key', CompanySetting::current()->fresh()->ai_gemini_key);
    }
}
