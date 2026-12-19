<?php

declare(strict_types=1);

namespace App\Mail;

use App\Models\Invoice;
use App\Support\MoneyFormatter;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Attachment;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use RaviStack\Ledger\Money\Money;

final class InvoiceMail extends Mailable
{
    use Queueable;

    public function __construct(
        public readonly Invoice $invoice,
        public readonly string $senderName,
        public readonly string $pdfPath,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: __('mail.invoice.subject', [
            'number' => $this->invoice->number,
            'sender' => $this->senderName,
        ]));
    }

    public function content(): Content
    {
        return new Content(text: 'mail.invoice', with: [
            'invoice' => $this->invoice,
            'sender' => $this->senderName,
            'total' => MoneyFormatter::format(Money::of($this->invoice->total_minor, $this->invoice->currency)),
        ]);
    }

    /**
     * @return list<Attachment>
     */
    public function attachments(): array
    {
        return [
            Attachment::fromStorageDisk((string) config('khata.documents_disk'), $this->pdfPath)
                ->as("{$this->invoice->number}.pdf")
                ->withMime('application/pdf'),
        ];
    }
}
