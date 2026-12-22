<?php

namespace App\Http\Controllers;

use App\Http\Requests\StartProject;
use App\Models\DailyQuota;
use App\Models\Plan;
use App\Models\Preset;
use App\Models\Subscription;
use App\Services\Membership;
use App\Services\StudioAccess;
use Illuminate\Http\Request;

class StudioController extends Controller
{
    public function show(Request $r)
    {
        $u = $r->user();
        $sub = Membership::current($u);
        $data = Membership::usage($u) + ['u' => $u, 'sub' => $sub, 'plan' => $sub->plan];
        if ($r->is('create')) {
            $data['presets'] = Preset::all();
        }
        if ($r->is('billing')) {
            $data['plans'] = Plan::whereActive(true)->orderBy('price')->get();
            $orders = Subscription::whereUserId($u->id)->with('payment', 'plan')->latest('id');
            $data['pending'] = (clone $orders)->whereStatus('pending')->first();
            $data['orders'] = $orders->when(in_array($r->query('status'), ['active', 'pending', 'expired', 'failed', 'cancelled'], true), fn ($b) => $b->whereStatus($r->query('status')))->paginate(10)->withQueryString()->fragment('history');
        }

        return view($r->path(), $data);
    }

    public function check(StartProject $r, StudioAccess $access)
    {
        $plan = Membership::current($r->user())->plan;
        abort_if(DailyQuota::current($r->user())->videos >= $plan->videos, 403, 'Daily video allowance reached. Try again after midnight PKT.');

        return $access->settings($plan, $r->validated());
    }

    public function start(StartProject $r, StudioAccess $access)
    {
        $data = $r->validated() + $r->validate(['nonce' => 'required|uuid', 'count' => 'required|integer|min:1|max:30']);

        return response()->json(Membership::locked($r->user(), fn ($user, $sub) => $access->issue($user, $sub->plan, $data)), 201);
    }

    public function download(Request $r, StudioAccess $access)
    {
        $data = $r->validate(['permit' => 'required|string|max:4096', 'ids' => 'required|array|list|min:1|max:30', 'ids.*' => 'required|integer|distinct|min:1', 'zip' => 'required|boolean']);

        return Membership::locked($r->user(), fn ($user, $sub) => $access->export($user, $sub->plan, $data));
    }

    public function bulk(Request $request, string $operation, StudioAccess $access)
    {
        $data = $operation === 'zip' ? [] : $request->validate([
            'nonce' => 'required|uuid',
            'duration' => 'required|integer|min:1',
            'intro' => 'required|boolean',
            'outro' => 'required|boolean',
            'watermark' => 'required|boolean',
            'rights' => 'accepted',
        ]);

        return Membership::locked($request->user(), fn ($user, $sub) => $access->batchItem($user, $sub->plan, $operation, $data));
    }

    public function allowance(Request $r)
    {
        $plan = Membership::current($r->user())->plan;
        $quota = DailyQuota::current($r->user());

        return ['remaining' => max(0, $plan->downloads - $quota->downloads), 'day' => $quota->day, 'zip' => (bool) $plan->zip, 'videos' => max(0, $plan->videos - $quota->videos)];
    }
}
