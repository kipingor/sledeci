<?php

use App\Models\PurchaseOrder;
use App\Models\Supplier;
use App\Services\CashFlowForecastService as AppCashFlowForecastService;
use Sledeci\Accounting\Services\CashFlowForecastService as PackageCashFlowForecastService;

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

dataset('forecast services', [
    'app' => AppCashFlowForecastService::class,
    'package' => PackageCashFlowForecastService::class,
]);

it('counts open purchase orders by expected delivery date', function (string $service) {
    makePurchaseOrder('confirmed', 10, 1000);          // due in next 30 days
    makePurchaseOrder('sent', -5, 500);                // overdue
    makePurchaseOrder('draft', 10, 9999);              // not committed yet
    makePurchaseOrder('delivered', 10, 7777);          // already delivered

    $forecast = app($service)->build();

    expect($forecast['overdue_payables'])->toEqual(500.0)
        ->and($forecast['periods'][0]['outflows'])->toEqual(1000.0);
})->with('forecast services');
