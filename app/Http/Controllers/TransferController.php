<?php

namespace App\Http\Controllers;

use App\Models\Activity;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\TransferMethod;
use App\Services\Membership;
use App\Services\PaymentGatewayInterface;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class TransferController extends Controller
{
    public function checkout(Request $request, Plan $plan)
    {
        abort_unless($plan->active && $plan->id !== Plan::FREE, 404);
        if (Subscription::whereUserId($request->user()->id)->whereStatus('pending')->exists()) {
            return redirect('/billing')->with('notice', 'A payment is already under review.');
        }

        return view('checkout', ['plan' => $plan, 'methods' => TransferMethod::whereActive(true)->get()]);
    }

    public function submit(Request $r, PaymentGatewayInterface $gateway)
    {
        $d = $r->validate(['plan' => 'required|integer', 'method' => 'required|integer', 'amount' => 'required|integer', 'proof' => 'required|string|min:4|max:1000|regex:/[\pL\pN]/u']);
        Membership::locked($r->user(), function ($user) use ($gateway, $d) {
            $plan = Plan::lockForUpdate()->findOrFail($d['plan']);
            $method = TransferMethod::lockForUpdate()->findOrFail($d['method']);
            if (! $method->active || ! $plan->active || $plan->price != (int) $d['amount']) {
                throw ValidationException::withMessages(['method' => 'Payment details changed. Contact support if you have sent funds. Do not pay again.']);
            }
            $gateway->request($user, $plan, $method, $d['proof']);
        });

        return redirect('/billing')->with('notice', 'Payment submitted for review. Your current plan stays active until approval.');
    }

    public function configure(Request $r)
    {
        $method = $r->integer('id') ? TransferMethod::findOrFail($r->integer('id')) : new TransferMethod;
        $d = $r->validate(['name' => ['required', 'string', 'max:80', Rule::unique('transfer_methods')->ignore($method)], 'holder' => 'required|string|max:100', 'account' => 'required|string|min:5|max:90', 'instructions' => 'nullable|string|max:500']);
        DB::transaction(function () use ($method, $d, $r) {
            $method->fill($d + ['active' => $r->boolean('active')])->save();
            Activity::create(['user_id' => $r->user()->id, 'action' => "Updated transfer method #$method->id · $method->name · ".($method->active ? 'enabled' : 'disabled')]);
        });

        return redirect('/admin/methods')->with('notice', 'Payment method saved.');
    }
}
