<?php

use App\Models\CompanySetting;
use App\Models\PosSale;
use App\Models\Product;
use App\Models\User;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    config(['services.mpesa' => ['consumer_key' => null, 'consumer_secret' => null, 'shortcode' => null, 'passkey' => null]]);
    CompanySetting::current()->update([
        'paystack_enabled' => true, 'paystack_secret_key' => 'sk_test_abc', 'default_currency' => 'KES', 'company_email' => 'shop@example.com',
    ]);

    $cashier = User::factory()->create();
    $cashier->assignRole('sales');
    $this->actingAs($cashier);

    $this->product = Product::create([
        'name' => 'Bulb', 'sku' => 'B-1', 'unit_price' => 100, 'currency' => 'KES', 'stock_qty' => 10, 'active' => true,
    ]);
});

function tillPaid(array $over = []): array
{
    return ['api.paystack.co/transaction/verify/*' => Http::response(['status' => true, 'data' => $over + [
        'status' => 'success', 'amount' => 100000, 'currency' => 'KES',
    ]])];
}

function tillCheckout($test, string $code = 'TILL-ABC')
{
    return $test->postJson('/pos/checkout', [
        'items' => [['product_id' => $test->product->id, 'quantity' => 1, 'unit_price' => 100]],
        'tax_rate' => 0, 'payment_channel' => 'mpesa', 'mobile_money_code' => $code,
    ]);
}

test('without Safaricom keys the till sends the prompt through Paystack', function () {
    Http::fake(['api.paystack.co/charge' => Http::response(['status' => true, 'data' => ['status' => 'pay_offline']])]);

    $reference = $this->postJson('/pos/mpesa-push', ['phone' => '0700000000', 'amount' => 99.5])
        ->assertOk()->json('paystack_reference');

    expect($reference)->toStartWith('TILL-');
    Http::assertSent(fn ($r) => $r['amount'] === 10000 && $r['currency'] === 'KES' && $r['reference'] === $reference
        && $r['mobile_money'] === ['phone' => '+254700000000', 'provider' => 'mpesa'] && $r['email'] === 'shop@example.com');
});

test('a refused prompt and a missing setup are explained', function () {
    Http::fake(['api.paystack.co/charge' => Http::response(['status' => false, 'message' => 'Invalid phone'], 400)]);
    $this->postJson('/pos/mpesa-push', ['phone' => '1', 'amount' => 10])->assertStatus(422)->assertJson(['error' => 'Invalid phone']);

    CompanySetting::current()->update(['paystack_enabled' => false]);
    $this->postJson('/pos/mpesa-push', ['phone' => '0700000000', 'amount' => 10])->assertStatus(422)->assertJsonPath('error', fn ($e) => str_contains($e, 'not set up'));
});

test('the till sees where the payment stands', function (string $paystack, string $till) {
    Http::fake(tillPaid(['status' => $paystack]));
    $this->getJson('/pos/mpesa-status/TILL-ABC')->assertOk()->assertJson(['status' => $till]);
    $this->getJson('/pos/mpesa-status/INV1-abc')->assertNotFound();
})->with([['success', 'paid'], ['failed', 'failed'], ['ongoing', 'pending'], ['abandoned', 'pending']]);

test('a confirmed payment completes one sale only', function () {
    Http::fake(tillPaid());

    tillCheckout($this)->assertOk();
    tillCheckout($this)->assertStatus(422)->assertJsonPath('error', 'This payment was already used for another sale.');

    expect(PosSale::count())->toBe(1)->and($this->product->fresh()->stock_qty)->toEqual(9);
});

test('an unpaid, short or foreign payment does not complete the sale', function (array $over) {
    Http::fake(tillPaid($over));

    tillCheckout($this)->assertStatus(422);

    expect(PosSale::count())->toBe(0)->and($this->product->fresh()->stock_qty)->toEqual(10);
})->with([[['status' => 'pending']], [['amount' => 5000]], [['currency' => 'USD']]]);
