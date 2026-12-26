<?php

namespace Sledeci\Accounting\Mail;

use Sledeci\Accounting\Models\Invoice;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class InvoiceMail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public function __construct(
        public readonly Invoice $invoice,
        public readonly string  $message = '',
        public readonly bool    $reminder = false,
    ) {
    }

    public function envelope(): Envelope
    {
        $company = $this->documentCompany();
        $name = $company['name'] ?? config('app.name');
        $subject = (($this->reminder ?? false) ? 'Reminder: invoice' : 'Invoice')." {$this->invoice->number} from {$name}";

        return new Envelope(
            subject: $subject,
            replyTo: filled($company['email'] ?? null) ? [$company['email']] : [],
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.invoice',
            with: [
                'invoice'  => $this->invoice,
                'company'  => $this->documentCompany(),
                'customMessage'  => $this->message, // "$message" is reserved for the mail Message in views
            ],
        );
    }

    public function attachments(): array
    {
        // Generate the invoice PDF in memory and attach it
        $pdf = Pdf::loadView('pdf.invoice', [
            'invoice' => $this->invoice,
            'company' => $this->documentCompany(),
        ])->setPaper('a4', 'portrait');

        return [
            Attachment::fromData(
                fn () => $pdf->output(),
                "{$this->invoice->number}.pdf"
            )->withMime('application/pdf'),
        ];
    }

    /** @return array<string, mixed> */
    private function documentCompany(): array
    {
        return class_exists(\App\Models\CompanySetting::class)
            ? \App\Models\CompanySetting::current()->documentCompany()
            : config('company');
    }
}
