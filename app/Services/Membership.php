<?php

namespace App\Services;

use App\Models\DailyQuota;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class Membership
{
    public static function register(array $data): User
    {
        return DB::transaction(function () use ($data) {
            $user = User::create($data);
            $creator = Plan::whereActive(true)->find(Plan::CREATOR);
            if ($creator) {
                // Reuse the initial subscription created by the User::created listener.
                self::current($user)->update([
                    'plan_id' => $creator->id,
                    'ends_at' => now()->addMonthNoOverflow(),
                ]);
            }

            return $user;
        });
    }

    public static function locked(User $user, callable $operation)
    {
        return DB::transaction(function () use ($user, $operation) {
            $u = User::lockForUpdate()->findOrFail($user->id);
            abort_unless($u->active, 403);

            return $operation($u, self::current($u));
        }, 3);
    }

    public static function current(User $u): Subscription
    {
        $sub = Subscription::whereUserId($u->id)->whereStatus('active')->latest('id')->first();
        if (! $sub || $sub->ends_at?->isPast() || ! $sub->plan->active) {
            return self::free($u);
        }

        return $sub;
    }

    private static function free(User $u)
    {
        return DB::transaction(function () use ($u) {
            User::lockForUpdate()->findOrFail($u->id);
            $s = Subscription::whereUserId($u->id)->whereStatus('active')->lockForUpdate()->first();
            if ($s && ! $s->ends_at?->isPast() && ($s->plan_id === Plan::FREE || $s->plan->active)) {
                return $s;
            }
            if ($s) {
                $s->update(['status' => 'expired']);
            }

            return Subscription::create(['user_id' => $u->id, 'plan_id' => Plan::FREE, 'status' => 'active']);
        });
    }

    public static function activate(User $user, Plan $plan, ?Subscription $order = null)
    {
        abort_unless($plan->active, 422, 'This plan is unavailable.');
        $start = now();
        if ($order) {
            $current = self::current($user);
            if ($current->plan_id === $plan->id && $current->ends_at?->isFuture()) {
                $start = $current->ends_at->copy();
            }
        }
        Subscription::whereUserId($user->id)->whereIn('status', ['active', 'pending'])->when($order, fn ($q) => $q->whereKeyNot($order->id))->get()->each(function ($s) {
            if ($s->status === 'pending') {
                $s->payment?->update(['status' => 'cancelled']);
            }
            $s->update(['status' => 'cancelled']);
        });
        $order ??= new Subscription(['plan_id' => $plan->id, 'user_id' => $user->id]);
        $order->status = 'active';
        $order->ends_at = $plan->id === Plan::FREE ? null : $start->addMonthNoOverflow();
        $order->save();
    }

    public static function usage(User $u)
    {
        $quota = DailyQuota::current($u);

        return ['used' => $quota->videos, 'taken' => $quota->downloads, 'day' => $quota->day];
    }
}
