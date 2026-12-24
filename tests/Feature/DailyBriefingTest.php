<?php

namespace Tests\Feature;

use App\Models\ApprovalRequest;
use App\Models\BusinessProfile;
use App\Models\User;
use App\Services\Dashboard\DailyBriefingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class DailyBriefingTest extends TestCase
{
    use RefreshDatabase;

    private function service(): DailyBriefingService
    {
        return app(DailyBriefingService::class);
    }

    public function test_dashboard_defers_the_briefing_and_serves_it_on_partial_reload(): void
    {
        Http::fake(['*' => Http::response('', 500)]);
        Role::findOrCreate('admin');
        $user = User::factory()->create(['name' => 'Antony Kipingor']);
        $user->assignRole('admin');

        $page = $this->actingAs($user)->get(route('web.dashboard'))->assertOk();
        $this->assertArrayNotHasKey('briefing', $page->viewData('page')['props']);

        // Outside APIs all fail here, yet the briefing still loads with local data.
        $this->actingAs($user)->get(route('web.dashboard'), [
            'X-Inertia' => 'true',
            'X-Inertia-Version' => $page->viewData('page')['version'] ?? '',
            'X-Inertia-Partial-Component' => 'dashboard/index',
            'X-Inertia-Partial-Data' => 'briefing',
        ])->assertOk()
            ->assertJsonPath('props.briefing.weather', null)
            ->assertJsonPath('props.briefing.mail', null)
            ->assertJsonPath('props.briefing.news', []);
    }

    public function test_weather_uses_open_meteo_for_the_company_city(): void
    {
        Http::fake([
            'geocoding-api.open-meteo.com/*' => Http::response(['results' => [['name' => 'Nairobi', 'latitude' => -1.28, 'longitude' => 36.82]]]),
            'api.open-meteo.com/*' => Http::response([
                'current' => ['temperature_2m' => 23.6, 'apparent_temperature' => 24.1, 'weather_code' => 2, 'wind_speed_10m' => 11.2, 'relative_humidity_2m' => 60],
                'daily' => ['temperature_2m_max' => [26.4], 'temperature_2m_min' => [14.2], 'precipitation_probability_max' => [30]],
            ]),
        ]);

        $weather = $this->service()->weather();

        $this->assertSame('Nairobi', $weather['city']);
        $this->assertEquals(24, $weather['temperature']);
        $this->assertSame('Partly cloudy', $weather['condition']);
        $this->assertEquals(30, $weather['rain_chance']);
    }

    public function test_weather_labels_cover_rain_and_storms(): void
    {
        $this->assertSame('Rain', DailyBriefingService::weatherLabel(63));
        $this->assertSame('Rain', DailyBriefingService::weatherLabel(81));
        $this->assertSame('Snow', DailyBriefingService::weatherLabel(85));
        $this->assertSame('Thunderstorms', DailyBriefingService::weatherLabel(95));
    }

    public function test_news_feed_parsing_strips_source_suffix_and_unsafe_links(): void
    {
        $xml = <<<'XML'
<?xml version="1.0"?>
<rss version="2.0"><channel><title>Google News</title>
<item><title>CBK holds rate at 9% - Business Daily</title><link>https://example.com/a</link><pubDate>Sat, 19 Dec 2026 08:00:00 GMT</pubDate><source url="https://bd.co.ke">Business Daily</source></item>
<item><title>Bad</title><link>javascript:alert(1)</link></item>
</channel></rss>
XML;

        $items = DailyBriefingService::parseFeed($xml);

        $this->assertCount(1, $items);
        $this->assertSame('CBK holds rate at 9%', $items[0]['title']);
        $this->assertSame('Business Daily', $items[0]['source']);
        $this->assertSame([], DailyBriefingService::parseFeed('not xml'));
    }

    public function test_mail_is_skipped_without_zoho_credentials(): void
    {
        Http::fake();
        $this->assertNull($this->service()->mail(User::factory()->create()));
        Http::assertNothingSent();
    }

    public function test_mail_lists_unread_zoho_messages(): void
    {
        config(['services.zoho_mail' => [
            'client_id' => 'id', 'client_secret' => 'secret', 'refresh_token' => 'refresh', 'account_id' => '123',
            'accounts_url' => 'https://accounts.zoho.com', 'api_url' => 'https://mail.zoho.com',
        ]]);
        Http::fake([
            'accounts.zoho.com/*' => Http::response(['access_token' => 'tok']),
            'mail.zoho.com/api/accounts/123/messages/view*' => Http::response(['data' => [
                ['subject' => 'Quote request', 'sender' => 'Jane', 'summary' => 'Can you send...', 'receivedTime' => '1766131200000', 'flagid' => 'important'],
                ['subject' => 'Invoice', 'fromAddress' => 'billing@x.com', 'receivedTime' => '1766131200000'],
            ]]),
        ]);

        $owner = User::factory()->create();
        BusinessProfile::current()->forceFill(['completed_by' => $owner->id])->save();

        $mail = $this->service()->mail($owner);

        $this->assertSame(2, $mail['unread']);
        $this->assertTrue($mail['messages'][0]['important']);
        $this->assertSame('billing@x.com', $mail['messages'][1]['from']);
        $this->assertNull($this->service()->mail(User::factory()->create()), "Someone else's inbox must not show.");
        Http::assertSent(fn ($r) => $r->hasHeader('Authorization', 'Zoho-oauthtoken tok') && str_contains($r->url(), 'status=unread'));
    }

    public function test_attention_counts_pending_approvals(): void
    {
        $user = User::factory()->create();
        ApprovalRequest::create([
            'approvable_type' => User::class, 'approvable_id' => $user->id,
            'requested_by' => $user->id, 'status' => 'pending', 'action' => 'approve',
        ]);

        $items = collect($this->service()->attention($user))->keyBy('key');

        $this->assertSame(1, $items['approvals']['count']);
        $this->assertSame([], $this->service()->agentActivity());
    }
}
