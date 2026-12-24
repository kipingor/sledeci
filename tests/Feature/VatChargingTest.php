<?php

use App\Models\CompanySetting;
use App\Models\PosSale;
use App\Models\Product;
use App\Models\User;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Sledeci\Accounting\Models\Invoice;
use Sledeci\KenyaTax\Services\EtimsService;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    $this->user = User::factory()->create();
    $this->user->assignRole(Role::findOrCreate('super-admin', 'web'));
    $this->actingAs($this->user);
});

function vatRegistered(bool $registered, float $rate = 16): void
{
    CompanySetting::current()->update(['vat_registered' => $registered, 'default_vat_rate' => $rate]);
}

function vatInvoiceData(array $overrides = []): array
{
    return [
        'client_id' => test()->user->id,
        'issue_date' => '2026-12-01',
        'due_date' => '2026-12-31',
        'currency' => 'KES',
        'lines' => [['description' => 'Work', 'quantity' => 1, 'unit_price' => 1000]],
        ...$overrides,
    ];
}

function vatInvoice(float $tax, string $status, array $overrides = []): Invoice
{
    return Invoice::factory()->create([
        'client_id' => test()->user->id, 'project_id' => null, 'currency' => 'KES', 'status' => $status,
        'subtotal' => 1000, 'tax' => $tax, 'total' => 1000 + $tax,
        'lines' => [['description' => 'Work', 'quantity' => 1, 'unit_price' => 1000, 'amount' => 1000]],
        ...$overrides,
    ]);
}

test('new invoices charge VAT only when the company is VAT registered', function (bool $registered, array $input, float $tax) {
    vatRegistered($registered);

    $this->post('/invoices', vatInvoiceData($input))->assertSessionHasNoErrors();

    $invoice = Invoice::sole();
    expect((float) $invoice->tax)->toBe($tax)->and((float) $invoice->total)->toBe(1000 + $tax);
})->with([
    'not registered, rate sent anyway' => [false, ['tax_rate' => '16'], 0.0],
    'not registered, no rate sent' => [false, [], 0.0],
    'registered, default rate' => [true, [], 160.0],
    'registered, own rate' => [true, ['tax_rate' => '8'], 80.0],
    'registered, zero rate' => [true, ['tax_rate' => '0'], 0.0],
]);

test('the invoice form is told whether to charge VAT', function () {
    vatRegistered(false);
    $this->get('/invoices/create')->assertInertia(fn ($page) => $page->where('vat_registered', false)->where('vat_rate', 0));

    vatRegistered(true);
    $this->get('/invoices/create')->assertInertia(fn ($page) => $page->where('vat_registered', true)->where('vat_rate', 16));
});

test('editing an issued invoice keeps the VAT it went out with, editing a draft applies the setting', function () {
    vatRegistered(false);
    $issued = vatInvoice(160, 'issued');
    $draft = vatInvoice(160, 'draft');

    $this->put("/invoices/{$issued->id}", vatInvoiceData(['notes' => 'x']))->assertSessionHasNoErrors();
    $this->put("/invoices/{$draft->id}", vatInvoiceData(['notes' => 'x']))->assertSessionHasNoErrors();

    expect((float) $issued->fresh()->total)->toBe(1160.0)
        ->and((float) $draft->fresh()->total)->toBe(1000.0);
});

test('a draft that charges VAT cannot be sent by a company that is not VAT registered', function () {
    Mail::fake();
    vatRegistered(false);
    $draft = vatInvoice(160, 'draft');
    $send = ['send_whatsapp' => false, 'send_sms' => false];

    $this->post("/invoices/{$draft->id}/send", $send)->assertSessionHas('error');
    $this->postJson("/invoices/{$draft->id}/send-whatsapp", ['phone' => '0700000000'])->assertStatus(422);
    expect($draft->fresh()->status)->toBe('draft');

    vatRegistered(true);
    $this->post("/invoices/{$draft->id}/send", $send)->assertSessionHas('success');
    expect($draft->fresh()->status)->toBe('issued');
});

test('point of sale charges VAT only when registered, on the discounted price', function (bool $registered, float $tax) {
    vatRegistered($registered);
    $product = Product::create(['name' => 'Tea', 'sku' => 'TEA', 'unit_price' => 1000, 'unit_cost' => 1, 'currency' => 'KES', 'stock_qty' => 5, 'active' => true]);

    $this->postJson('/pos/checkout', [
        'items' => [['product_id' => $product->id, 'quantity' => 1, 'unit_price' => 1000]],
        'discount' => 100, 'tax_rate' => 16, 'payment_channel' => 'cash',
    ])->assertOk();

    $sale = PosSale::sole();
    expect((float) $sale->tax)->toBe($tax)->and((float) $sale->total)->toBe(900 + $tax);
})->with([[true, 144.0], [false, 0.0]]);

test('the invoice PDF shows the rate that was charged, not the current default', function () {
    vatRegistered(true, 16);
    $invoice = vatInvoice(80, 'issued');

    expect(view('pdf.invoice', ['invoice' => $invoice, 'company' => CompanySetting::current()->documentCompany()])->render())
        ->toContain('VAT (8%)');
});

test('the eTIMS payload reports the VAT on the invoice, adding up line by line', function (bool $registered, float $tax, string $type) {
    vatRegistered($registered);
    CompanySetting::current()->update(['etims_enabled' => true]);
    Http::fake(['*' => Http::response(['resultCd' => '000', 'data' => []])]);
    $line = ['description' => 'x', 'quantity' => 1, 'unit_price' => 33.33, 'amount' => 33.33];

    (new EtimsService)->submitInvoice(vatInvoice($tax, 'issued', [
        'subtotal' => 99.99, 'total' => 99.99 + $tax, 'lines' => [$line, $line, $line],
    ]));

    Http::assertSent(function ($request) use ($tax, $type) {
        $items = collect($request['itemList']);
        $total = round(99.99 + $tax, 2);

        return round($items->sum('taxAmt'), 2) === $tax
            && round($items->sum('totAmt'), 2) === $total
            && $items->every(fn ($i) => $i['taxTyCd'] === $type && $i['taxblAmt'] === $i['totAmt'])
            && (float) $request["taxblAmt{$type}"] === $total
            && (float) $request["taxAmt{$type}"] === $tax
            && (float) $request['totTaxAmt'] === $tax
            && (float) $request['totAmt'] === $total;
    });
})->with([
    'standard rate' => [true, 16.0, 'B'],
    'reduced rate' => [true, 8.0, 'E'],
    'zero rate' => [true, 0.0, 'C'],
    'not registered' => [false, 0.0, 'D'],
]);
