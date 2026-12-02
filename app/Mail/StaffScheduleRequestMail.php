<?php
namespace App\Mail;
use Illuminate\Mail\Mailable;

class StaffScheduleRequestMail extends Mailable {
    public function __construct(public array $details) {}
    public function build(): self {
        return $this->subject('Staff schedule request: '.$this->details['status'].' | '.$this->details['name'])
            ->view('emails.staff-schedule-request');
    }
}
