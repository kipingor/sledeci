<?php

namespace App\Mail;

use App\Models\CompanySetting;
use App\Models\Proposal;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class ProposalMail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public function __construct(
        public readonly Proposal $proposal,
        public readonly string   $message = '',
        public readonly ?string  $subjectLine = null,
    ) {
    }

    public function envelope(): Envelope
    {
        $company = CompanySetting::current()->documentCompany();
        $name = $company['name'] ?? config('app.name');
        $subject = $this->subjectLine ?: 'Proposal'.($this->proposal->title ? ": {$this->proposal->title}" : '')." — {$name}";

        return new Envelope(
            subject: $subject,
            replyTo: filled($company['email'] ?? null) ? [$company['email']] : [],
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.proposal',
            with: [
                'proposal' => $this->proposal,
                'company'  => CompanySetting::current()->documentCompany(),
                'customMessage'  => $this->message, // "$message" is reserved for the mail Message in views
            ],
        );
    }

    public function attachments(): array
    {
        $pdf = Pdf::loadView('pdf.proposal', [
            'proposal' => $this->proposal,
            'company'  => CompanySetting::current()->documentCompany(),
        ])->setPaper('a4', 'portrait');

        $filename = 'Proposal-' . (str($this->proposal->title)->slug()->value() ?: $this->proposal->id) . '.pdf';

        return [
            Attachment::fromData(
                fn () => $pdf->output(),
                $filename
            )->withMime('application/pdf'),
        ];
    }
}
