<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

class LoyaltyCustomerDeviceRegistrationOtp extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public string $otp)
    {
    }

    public function build(): self
    {
        return $this->subject('Authorize a new device for your loyalty account')
            ->view('emails.loyalty-customer-device-registration-otp');
    }
}
