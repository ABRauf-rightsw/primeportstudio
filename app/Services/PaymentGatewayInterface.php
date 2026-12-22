<?php

namespace App\Services;

use App\Models\Plan;
use App\Models\TransferMethod;
use App\Models\User;

interface PaymentGatewayInterface
{
    public function request(User $user, Plan $plan, TransferMethod $method, string $proof): void;
}
