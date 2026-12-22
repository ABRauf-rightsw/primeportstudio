<?php

namespace App\Services;

use App\Models\Plan;
use App\Models\Subscription;
use App\Models\TransferMethod;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Validation\ValidationException;

class ManualGateway implements PaymentGatewayInterface
{
    public function request(User $user, Plan $plan, TransferMethod $method, string $proof): void
    {
        abort_if(! $plan->active || $plan->id === Plan::FREE || ! $method->active, 422);
        abort_if(Subscription::whereUserId($user->id)->whereStatus('pending')->exists(), 409, 'Payment review already pending.');
        $order = Subscription::create(['user_id' => $user->id, 'plan_id' => $plan->id, 'status' => 'pending']);
        $key = hash('sha256', $method->id.'|'.mb_strtolower(preg_replace('/\s+/u', '', $proof)));
        try {
            $order->payment()->create(['amount' => $plan->price, 'provider' => 'manual', 'status' => 'pending', 'transfer_method_id' => $method->id, 'destination' => $method->destination(), 'proof' => $proof, 'reference_key' => $key]);
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['proof' => 'This reference was already submitted. Check your payment history.']);
        }
    }
}
