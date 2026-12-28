<?php

namespace App\Mail;

use App\Models\Employee;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class EmployeeProfileCompletedMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public Employee $employee,
        public array $profile,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'Employee profile completed — '.$this->employee->full_name,
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.employee-profile-completed',
        );
    }
}
