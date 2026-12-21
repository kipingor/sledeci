<?php

use App\Mail\ProposalMail;
use App\Models\BusinessProfile;
use App\Models\CompanySetting;
use App\Models\Proposal;
use App\Models\User;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\URL;
use Sledeci\Accounting\Mail\InvoiceMail;
use Sledeci\Accounting\Models\Invoice;
use Sledeci\Accounting\Models\Payment;

beforeEach(function () {
    Queue::fake();
    BusinessProfile::current()->forceFill(['onboarding_completed_at' => now()])->save();

    CompanySetting::current()->update([
        'paystack_enabled' => true,
        'paystack_secret_key' => 'sk_test_abc',
        'bank_name' => 'Equity Bank',
        'bank_account_no' => '0123456789',
    ]);

    $client = User::factory()->create(['email' => 'client@example.com']);
    $this->invoice = Invoice::factory()->create([
        'client_id' => $client->id, 'number' => 'INV-PS-1', 'total' => 1500, 'status' => 'issued', 'currency' => 'KES',
    ]);
});

function paystackVerified(Invoice $invoice, array $overrides = []): array
{
    return ['status' => true, 'data' => array_merge([
        'status' => 'success', 'reference' => 'INV'.$invoice->id.'-ref1', 'amount' => 150000,
        'currency' => 'KES', 'channel' => 'mobile_money', 'authorization' => ['bank' => 'M-PESA'],
        'metadata' => ['invoice_id' => $invoice->id],
    ], $overrides)];
}

test('pay link starts a Paystack checkout for the balance in cents', function () {
    Http::fake(['api.paystack.co/transaction/initialize' => Http::response([
        'status' => true, 'data' => ['authorization_url' => 'https://checkout.paystack.com/abc'],
    ])]);

    $this->get(URL::signedRoute('pay.invoice', ['invoice' => $this->invoice->id]))
        ->assertRedirect('https://checkout.paystack.com/abc');

    Http::assertSent(fn ($r) => $r['amount'] === 150000 && $r['currency'] === 'KES'
        && $r['email'] === 'client@example.com' && $r->hasHeader('Authorization', 'Bearer sk_test_abc'));
});

test('pay link must be signed and needs Paystack switched on', function () {
    $this->get(route('pay.invoice', ['invoice' => $this->invoice->id]))->assertForbidden();

    CompanySetting::current()->update(['paystack_enabled' => false]);
    $this->get(URL::signedRoute('pay.invoice', ['invoice' => $this->invoice->id]))->assertNotFound();
});

test('callback verifies with Paystack and records the payment once', function () {
    Http::fake(['api.paystack.co/transaction/verify/*' => Http::response(paystackVerified($this->invoice))]);
    $ref = 'INV'.$this->invoice->id.'-ref1';

    $this->get(route('pay.paystack.callback', ['reference' => $ref]))->assertOk()->assertSee('Payment received');
    $this->get(route('pay.paystack.callback', ['reference' => $ref]))->assertOk();

    expect(Payment::where('invoice_id', $this->invoice->id)->count())->toBe(1);
    $payment = Payment::where('invoice_id', $this->invoice->id)->first();
    expect((float) $payment->amount)->toBe(1500.0)
        ->and($payment->channel)->toBe('mpesa')
        ->and($this->invoice->fresh()->status)->toBe('paid');
});

test('failed or wrong-currency charges are not recorded', function (array $overrides) {
    Http::fake(['api.paystack.co/transaction/verify/*' => Http::response(paystackVerified($this->invoice, $overrides))]);

    $this->get(route('pay.paystack.callback', ['reference' => 'x']))->assertSee('Payment not completed');

    expect(Payment::count())->toBe(0);
})->with([[['status' => 'failed']], [['currency' => 'USD']]]);

test('webhook rejects a bad signature and records a signed charge.success', function () {
    Http::fake(['api.paystack.co/transaction/verify/*' => Http::response(paystackVerified($this->invoice, ['channel' => 'card']))]);
    $body = json_encode(['event' => 'charge.success', 'data' => ['reference' => 'INV'.$this->invoice->id.'-ref1']]);
    $post = fn (string $sig) => $this->call('POST', '/webhooks/paystack', [], [], [], [
        'CONTENT_TYPE' => 'application/json', 'HTTP_X_PAYSTACK_SIGNATURE' => $sig,
    ], $body);

    $post('wrong')->assertUnauthorized();
    expect(Payment::count())->toBe(0);

    $post(hash_hmac('sha512', $body, 'sk_test_abc'))->assertOk();
    expect(Payment::first()->channel)->toBe('card');
});

test('settings save bank details and keep the secret key when left empty', function () {
    $user = User::factory()->create();
    $user->assignRole('super-admin');

    $this->actingAs($user)->patch(route('settings.company.update'), [
        'bank_name' => 'KCB', 'bank_account_no' => '999', 'paystack_secret_key' => '',
    ])->assertSessionHasNoErrors();

    $settings = CompanySetting::current();
    expect($settings->bank_name)->toBe('KCB')
        ->and($settings->paystack_secret_key)->toBe('sk_test_abc')
        ->and($settings->toArray())->not->toHaveKey('paystack_secret_key')
        ->and($settings->documentCompany()['bank_account_no'])->toBe('999');
});

test('invoice email shows the Pay online button and bank details', function () {
    $html = (new InvoiceMail($this->invoice->load('client')))->render();

    expect($html)->toContain('Pay online')
        ->toContain('/pay/invoices/'.$this->invoice->id)
        ->toContain('0123456789');
});

test('invoice PDF renders with the payment box', function () {
    $html = view('pdf.invoice', [
        'invoice' => $this->invoice->load('client', 'project', 'payments'),
        'company' => CompanySetting::current()->documentCompany(),
    ])->render();

    expect($html)->toContain('Equity Bank')->toContain('Pay invoice INV-PS-1 online');
    expect(Pdf::loadHTML($html)->output())->toStartWith('%PDF');
});

test('proposal email includes the bank details', function () {
    $proposal = Proposal::create(['content' => 'Scope of work', 'status' => 'draft', 'generated_by_ai' => false]);

    expect((new ProposalMail($proposal, 'See attached.'))->render())
        ->toContain('0123456789')->toContain('See attached.');

    $pdf = Pdf::loadView('pdf.proposal', [
        'proposal' => $proposal, 'company' => CompanySetting::current()->documentCompany(),
    ]);
    expect($pdf->output())->toStartWith('%PDF');
});
