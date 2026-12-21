<?php

namespace Sledeci\KenyaPayments\Services;

use App\Models\CompanySetting;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use RuntimeException;
use Sledeci\Accounting\Models\Invoice;
use Sledeci\Accounting\Models\Payment;

/**
 * Paystack hosted checkout for invoices: cards, M-Pesa and Airtel Money in Kenya.
 * The secret key comes from Company settings, or PAYSTACK_SECRET_KEY.
 */
class PaystackService
{
    private const BASE = 'https://api.paystack.co';

    public function __construct(private MobileMoneyService $payments) {}

    /** Start a checkout for the invoice's balance and return Paystack's payment page URL. */
    public function checkoutUrl(Invoice $invoice): string
    {
        $due = $invoice->amountDue();
        if ($due <= 0) {
            throw new RuntimeException('This invoice has nothing left to pay.');
        }

        $email = $invoice->client?->email ?: CompanySetting::current()->company_email;
        if (blank($email)) {
            throw new RuntimeException('The client has no email address, which Paystack needs.');
        }

        $res = $this->http()->post(self::BASE.'/transaction/initialize', [
            'email' => $email,
            'amount' => (int) round($due * 100), // Paystack takes the smallest unit (cents)
            'currency' => $invoice->currency,
            'reference' => 'INV'.$invoice->id.'-'.Str::lower(Str::random(10)),
            'callback_url' => route('pay.paystack.callback'),
            'metadata' => ['invoice_id' => $invoice->id, 'invoice_number' => $invoice->number],
        ]);

        if (! $res->successful() || ! $res->json('status')) {
            Log::warning('Paystack initialize failed', ['invoice' => $invoice->number, 'body' => $res->json()]);
            throw new RuntimeException($res->json('message') ?: 'Paystack could not start the payment.');
        }

        return $res->json('data.authorization_url');
    }

    /**
     * Ask Paystack about a reference and record the payment if it succeeded.
     * Safe to call repeatedly (callback and webhook both do): the reference is the idempotency key.
     */
    public function settle(string $reference): ?Payment
    {
        $res = $this->http()->get(self::BASE.'/transaction/verify/'.rawurlencode($reference));
        $data = $res->json('data') ?? [];

        if (! $res->successful() || ($data['status'] ?? null) !== 'success') {
            return null;
        }

        $invoice = Invoice::find(data_get($data, 'metadata.invoice_id'));
        if (! $invoice) {
            Log::warning('Paystack payment for unknown invoice', ['reference' => $reference]);

            return null;
        }

        if (strtoupper((string) ($data['currency'] ?? '')) !== strtoupper((string) $invoice->currency)) {
            Log::warning('Paystack currency mismatch', ['reference' => $reference, 'invoice' => $invoice->number]);

            return null;
        }

        return $this->payments->recordMobilePayment($invoice, [
            'channel' => $this->channel($data),
            'amount' => ((int) $data['amount']) / 100,
            'mobile_money_code' => $data['reference'],
            'mobile_money_phone' => data_get($data, 'customer.phone'),
            'mobile_money_payload' => $data,
            'reference' => 'Paystack '.$data['reference'],
        ]);
    }

    public function validSignature(string $payload, ?string $signature): bool
    {
        $secret = CompanySetting::current()->paystackSecretKey();

        return filled($secret) && filled($signature)
            && hash_equals(hash_hmac('sha512', $payload, $secret), $signature);
    }

    /** Map Paystack's channel to the payments.channel values the dashboards use. */
    private function channel(array $data): string
    {
        return match ($data['channel'] ?? null) {
            'card', 'apple_pay' => 'card',
            'bank', 'bank_transfer', 'pesalink' => 'bank',
            'mobile_money' => str_contains(strtolower((string) data_get($data, 'authorization.bank')), 'airtel')
                ? 'airtel_money' : 'mpesa',
            default => 'other',
        };
    }

    private function http()
    {
        return Http::withToken((string) CompanySetting::current()->paystackSecretKey())
            ->acceptJson()
            ->timeout(20);
    }
}
