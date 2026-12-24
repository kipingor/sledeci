<?php

// Antony has no approval from these bodies, so the public pages must not name them.
test('public pages do not name tax bodies or payment integrations', function () {
    $files = [
        ...glob(resource_path('js/pages/site/*.tsx')),
        ...glob(resource_path('js/pages/careers/*.tsx')),
        ...glob(resource_path('js/components/site/*.tsx')),
        resource_path('js/pages/welcome.tsx'),
        config_path('site.php'),
    ];

    foreach ($files as $file) {
        expect(file_get_contents($file))->not->toMatch('/\bKRA\b|eTIMS|Kenya Revenue|M-Pesa|Airtel Money|MoMo|\bPAYE\b|\bNSSF\b|\bSHIF\b/i', $file);
    }
});

test('an invoice PDF is only titled a tax invoice when the company is VAT registered', function (bool $registered, string $title) {
    $invoice = \Sledeci\Accounting\Models\Invoice::factory()->create();
    $company = [...\App\Models\CompanySetting::current()->documentCompany(), 'vat_registered' => $registered];

    expect(view('pdf.invoice', compact('invoice', 'company'))->render())
        ->toContain('<div class="doc-label">'.$title.'</div>')
        ->not->toContain('pursuant to');
})->with([[true, 'Tax Invoice'], [false, 'Invoice']]);

test('eTIMS is not offered in the menu or on invoices, and the terms name the operating business', function () {
    foreach (['js/lib/navigation.ts', 'js/pages/invoices/show.tsx'] as $file) {
        expect(file_get_contents(resource_path($file)))->not->toContain('eTIMS');
    }

    $this->get('/terms')->assertInertia(fn ($page) => $page->where('legalName', 'Ota Development Solutions'));
});
