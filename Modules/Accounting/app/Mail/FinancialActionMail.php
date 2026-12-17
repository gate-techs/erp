<?php

namespace Modules\Accounting\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * Notification sent to the accountant (role: محاسب) for every financial action.
 *
 * The content is rendered by FinancialActionNotifier so that an administrator can
 * edit the wording from Settings → Email Templates, while delivery always goes
 * through this Mailable (so it is queued/testable and uses the project mail settings).
 */
class FinancialActionMail extends Mailable
{
    use Queueable, SerializesModels;

    /**
     * @param array<int, array{label: string, value: string}> $rows
     */
    public function __construct(
        public string $subjectLine,
        public string $bodyHtml,
        public array $rows = [],
        public ?string $actionUrl = null,
        public string $actionText = '',
        public string $recipientName = '',
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->subjectLine);
    }

    public function content(): Content
    {
        return new Content(view: 'accounting::emails.financial-action');
    }
}
