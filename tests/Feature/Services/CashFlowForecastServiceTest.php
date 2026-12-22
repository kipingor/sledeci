<?php

use App\Models\PurchaseOrder;
use App\Models\Supplier;
use Sledeci\Accounting\Services\CashFlowForecastService;

function makePurchaseOrder(string $status, int $daysFromToday, float $total): PurchaseOrder
{
    return PurchaseOrder::create([
        'number' => 'PO-'.uniqid(),
        'supplier_id' => Supplier::factory()->create()->id,
        'status' => $status,
        'expected_delivery_date' => now()->addDays($daysFromToday)->toDateString(),
        'currency' => 'KES',
        'total' => $total,
    ]);
}

it('counts open purchase orders by expected delivery date', function () {
    makePurchaseOrder('confirmed', 10, 1000);          // due in next 30 days
    makePurchaseOrder('sent', -5, 500);                // overdue
    makePurchaseOrder('draft', 10, 9999);              // not committed yet
    makePurchaseOrder('delivered', 10, 7777);          // already delivered

    $forecast = app(CashFlowForecastService::class)->build();

    expect($forecast['overdue_payables'])->toEqual(500.0)
        ->and($forecast['periods'][0]['outflows'])->toEqual(1000.0);
});
