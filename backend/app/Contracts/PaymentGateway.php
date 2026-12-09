<?php

namespace App\Contracts;

use App\Models\Payment;

interface PaymentGateway
{
    public function verify(Payment $payment): string;
}
