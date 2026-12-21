<?php

namespace Sledeci\KenyaPayments\Http\Controllers;

use App\Models\CompanySetting;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Sledeci\Accounting\Models\Invoice;
use Sledeci\Core\Http\Controller;
use Sledeci\KenyaPayments\Services\PaystackService;

/**
 * Public "Pay online" flow for invoices. The pay link is a signed URL put in invoice
 * emails and PDFs; the callback and webhook confirm with Paystack before recording.
 */
class PaystackController extends Controller
{
    public function __construct(private PaystackService $paystack) {}

    public function pay(Invoice $invoice)
    {
        abort_unless(CompanySetting::current()->paystackReady(), 404);

        if (in_array($invoice->status, ['paid', 'cancelled'], true) || $invoice->amountDue() <= 0) {
            return $this->result('Nothing to pay', "Invoice {$invoice->number} has no balance left to pay.", true);
        }

        try {
            return redirect()->away($this->paystack->checkoutUrl($invoice));
        } catch (RuntimeException $e) {
            return $this->result('Online payment unavailable', $e->getMessage(), false);
        }
    }

    public function callback(Request $request)
    {
        $reference = (string) ($request->query('reference') ?? $request->query('trxref', ''));
        $payment = $reference !== '' ? $this->paystack->settle($reference) : null;

        return $payment
            ? $this->result('Payment received', "Thank you. Your payment for invoice {$payment->invoice?->number} was received.", true)
            : $this->result('Payment not completed', 'We could not confirm this payment. If money left your account, please contact us with your receipt.', false);
    }

    public function webhook(Request $request)
    {
        if (! $this->paystack->validSignature($request->getContent(), $request->header('x-paystack-signature'))) {
            abort(401, 'Invalid signature.');
        }

        if ($request->input('event') === 'charge.success' && filled($ref = $request->input('data.reference'))) {
            try {
                $this->paystack->settle($ref);
            } catch (\Throwable $e) {
                Log::error('Paystack webhook failed', ['reference' => $ref, 'error' => $e->getMessage()]);

                return response()->json(['ok' => false], 500); // Paystack retries
            }
        }

        return response()->json(['ok' => true]);
    }

    private function result(string $title, string $message, bool $ok)
    {
        return response()->view('payments.result', [
            'title' => $title,
            'message' => $message,
            'ok' => $ok,
            'company' => CompanySetting::current()->documentCompany(),
        ]);
    }
}
