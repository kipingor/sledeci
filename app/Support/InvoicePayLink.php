<?php

namespace App\Support;

use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\URL;
use Sledeci\Accounting\Models\Invoice;

/** The signed "Pay online" link shown on invoice emails and PDFs, or null when it shouldn't show. */
class InvoicePayLink
{
    public static function for(Invoice $invoice, array $company): ?string
    {
        if (empty($company['paystack_enabled']) || ! Route::has('pay.invoice')
            || in_array($invoice->status, ['paid', 'cancelled'], true) || $invoice->amountDue() <= 0) {
            return null;
        }

        return URL::signedRoute('pay.invoice', ['invoice' => $invoice->id]);
    }
}
