<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** The nightly monitoring digest: every domain with new mail-security issues, queued like the other system mails. */
class MailMonitorDigest extends Mailable implements ShouldQueue
{
    use Queueable;

    /**
     * @param  list<array{domain: string, url: string, score_before: float|null, score: float|null, issues: list<array{severity: string, title: string}>}>  $domains
     */
    public function __construct(
        public array $domains,
    ) {}

    public function envelope(): Envelope
    {
        $count = count($this->domains);

        return new Envelope(
            subject: $count === 1 ? "New mail-security issues on {$this->domains[0]['domain']}" : "New mail-security issues on {$count} domains",
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.mail-monitor',
            with: ['appName' => config('app.name')],
        );
    }
}
