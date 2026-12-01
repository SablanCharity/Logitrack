<?php

namespace App\Mail;

use App\Models\StudentCapstoneFileAccessRequest;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class StudentCapstoneFileAccessDecision extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public StudentCapstoneFileAccessRequest $accessRequest) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'File access request '.ucfirst($this->accessRequest->status),
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.student-capstone-file-access-decision',
            with: ['accessRequest' => $this->accessRequest],
        );
    }
}
