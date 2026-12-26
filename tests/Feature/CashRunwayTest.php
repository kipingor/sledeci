<?php

namespace Tests\Feature;

use App\Models\CompanySetting;
use App\Models\MessageLog;
use App\Models\PurchaseOrder;
use App\Models\Supplier;
use App\Models\User;
use App\Services\Dashboard\CashRunwayService;
use App\Services\Dashboard\DailyBriefingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Sledeci\Accounting\Mail\InvoiceMail;
use Sledeci\Accounting\Models\Expense;
use Sledeci\Accounting\Models\Invoice;
use Sledeci\Accounting\Models\Payment;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class CashRunwayTest extends TestCase
{
    use RefreshDatabase;

    private function user(string $role): User
    {
        $user = User::factory()->create();
        $user->assignRole(Role::findOrCreate($role, 'web'));

        return $user;
    }

    private function invoice(array $over = []): Invoice
    {
        return Invoice::factory()->create($over + ['status' => 'issued', 'currency' => 'KES', 'total' => 1000, 'due_date' => today()->addDays(5)]);
    }

    private function runway(string $role = 'admin'): array
    {
        return app(CashRunwayService::class)->forUser($this->user($role));
    }

    public function test_only_people_who_may_see_invoices_get_the_money_timeline(): void
    {
        foreach (['accountant' => true, 'manager' => true, 'sales' => false] as $role => $visible) {
            $page = $this->actingAs($this->user($role))->get(route('web.dashboard'))->assertOk()->viewData('page');
            $this->assertSame($visible, $page['props']['showRunway']);
            $this->assertSame($visible, isset($page['deferredProps']['runway']), $role);
        }

        // Asking for it directly does not get around that.
        $response = $this->actingAs($this->user('sales'))->get(route('web.dashboard'), [
            'X-Inertia' => 'true', 'X-Inertia-Version' => $page['version'] ?? '',
            'X-Inertia-Partial-Component' => 'dashboard/index', 'X-Inertia-Partial-Data' => 'runway',
        ]);
        $this->assertStringNotContainsString('monthly_spending', $response->getContent());
    }

    public function test_only_people_who_may_see_invoices_get_the_financial_totals(): void
    {
        foreach (['admin' => 200, 'accountant' => 200, 'manager' => 200, 'sales' => 403] as $role => $status) {
            $this->actingAs($this->user($role))->getJson('/api/v1/dashboard/financial-pulse')->assertStatus($status);
        }

        $noRole = User::factory()->create();
        $this->actingAs($noRole)->getJson('/api/v1/dashboard/financial-pulse')->assertForbidden();
        // The page itself used to carry revenue and recent leads in its source for everyone.
        $props = $this->actingAs($noRole)->get(route('web.dashboard'))->assertOk()->viewData('page')['props'];
        $this->assertArrayNotHasKey('overview', $props);
        $this->assertArrayNotHasKey('metrics', $props);
        $this->assertArrayNotHasKey('recentLeads', $props);
    }

    public function test_it_lists_what_is_still_owed_with_the_days_from_today(): void
    {
        $part = $this->invoice(['due_date' => today()->subDays(3)]);
        Payment::factory()->create(['invoice_id' => $part->id, 'amount' => 400, 'currency' => 'KES']);
        $this->invoice(['due_date' => today()]);
        $this->invoice(['due_date' => today()->addDays(61)]);
        $this->invoice(['status' => 'draft']);
        $this->invoice(['status' => 'paid']);

        $invoices = $this->runway()['invoices'];

        $this->assertSame([[-3, 600.0], [0, 1000.0]], array_map(fn ($i) => [$i['day'], $i['amount']], $invoices));
    }

    public function test_late_invoices_also_need_attention_but_only_for_people_who_may_see_them(): void
    {
        $this->invoice(['due_date' => today()->subDay()]);
        $this->invoice(['due_date' => today()]);
        $keys = fn (string $role) => array_column(app(DailyBriefingService::class)->attention($this->user($role)), 'count', 'key');

        $this->assertSame(1, $keys('accountant')['late_invoices']);
        $this->assertArrayNotHasKey('late_invoices', $keys('sales'));
    }

    public function test_foreign_invoices_without_a_rate_are_left_out_and_counted(): void
    {
        Http::fake(['*' => Http::response('', 500)]);
        $this->invoice(['currency' => 'USD']);

        $runway = $this->runway();

        $this->assertSame([], $runway['invoices']);
        $this->assertSame(1, $runway['unconverted']);
    }

    public function test_bills_come_from_open_purchase_orders_and_late_ones_count_today(): void
    {
        $supplier = Supplier::factory()->create();
        foreach ([['sent', -4], ['confirmed', 9], ['draft', 9], ['sent', 90]] as $i => [$status, $day]) {
            PurchaseOrder::create(['number' => "PO-T-{$i}", 'supplier_id' => $supplier->id, 'status' => $status, 'currency' => 'KES', 'total' => 500, 'order_date' => today(), 'created_by' => $supplier->user_id ?? User::factory()->create()->id, 'subtotal' => 500, 'lines' => [], 'expected_delivery_date' => today()->addDays($day)]);
        }

        $this->assertSame([0, 9], collect($this->runway()['bills'])->pluck('day')->sort()->values()->all());
        $this->assertFalse($this->runway('manager')['payroll_included']);
    }

    public function test_usual_spending_is_a_monthly_average_of_the_last_90_days(): void
    {
        foreach ([80, 40, 2] as $ago) {
            Expense::factory()->create(['amount' => 2700, 'currency' => 'KES', 'incurred_at' => today()->subDays($ago)]);
        }
        Expense::factory()->create(['amount' => 99999, 'currency' => 'KES', 'incurred_at' => today()->subDays(120)]);

        $this->assertEqualsWithDelta(8100 / 81 * 30, $this->runway()['monthly_spending'], 0.01);
    }

    public function test_the_balance_is_unknown_until_the_books_have_one(): void
    {
        $this->assertNull($this->runway()['balance']);
    }

    public function test_a_reminder_goes_by_email_when_there_is_no_messaging_provider(): void
    {
        Mail::fake();
        config(['services.whatsapp.token' => null, 'services.africas_talking.api_key' => null]);
        $client = User::factory()->create(['email' => 'client@example.com']);
        // Still "issued": nobody has opened the invoice list since it fell due.
        $invoice = $this->invoice(['client_id' => $client->id, 'due_date' => today()->subDays(3)]);

        $this->actingAs($this->user('accountant'))->from('/dashboard')->post("/invoices/{$invoice->id}/reminder")
            ->assertRedirect('/dashboard')->assertSessionHas('success');

        Mail::assertQueued(InvoiceMail::class, fn ($mail) => $mail->hasTo('client@example.com') && str_contains($mail->message, '1,000.00 KES'));
        $this->assertSame(today()->toDateString(), $this->runway()['invoices'][0]['reminded_at']);
    }

    public function test_a_text_reminder_counts_the_days_and_leaves_out_the_private_link(): void
    {
        config(['services.whatsapp.token' => 'token', 'services.whatsapp.phone_number_id' => '1']);
        Http::fake(['graph.facebook.com/*' => Http::response(['messages' => [['id' => 'x']]])]);
        CompanySetting::current()->update(['company_name' => 'Jenga Solar']);
        $client = User::factory()->create();
        $client->forceFill(['phone' => '+254700000001'])->save();
        $invoice = $this->invoice(['client_id' => $client->id, 'status' => 'overdue', 'due_date' => today()->subDays(3)]);

        $this->actingAs($this->user('accountant'))->post("/invoices/{$invoice->id}/reminder")->assertSessionHas('success');

        $body = MessageLog::sole()->body;
        $this->assertStringContainsString('(3 days overdue)', $body);
        $this->assertStringContainsString('Jenga Solar', $body);
        $this->assertStringNotContainsString('/invoices/', $body);
    }

    public function test_invoices_that_are_not_late_cannot_be_reminded(): void
    {
        Mail::fake();
        foreach ([['due_date' => today()], ['status' => 'draft', 'due_date' => today()->subDay()]] as $over) {
            $this->actingAs($this->user('accountant'))->post('/invoices/'.$this->invoice($over)->id.'/reminder')->assertSessionHas('error');
        }
        $this->actingAs($this->user('auditor'))->post('/invoices/'.$this->invoice(['due_date' => today()->subDay()])->id.'/reminder')->assertForbidden();
        Mail::assertNothingOutgoing();
    }
}
