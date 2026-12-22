<?php

namespace App\Http\Controllers;

use App\Models\Activity;
use App\Models\DailyQuota;
use App\Models\Payment;
use App\Models\Plan;
use App\Models\Preset;
use App\Models\Subscription;
use App\Models\TransferMethod;
use App\Models\User;
use App\Services\Membership;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class AdminController extends Controller
{
    public function index(Request $r, ?User $customer = null)
    {
        if ($customer) {
            abort_if($customer->admin, 404);

            return view('admin', ['section' => 'customer', 'customer' => $customer, 'plans' => Plan::whereActive(true)->get(), 'orders' => Subscription::whereUserId($customer->id)->with('payment', 'plan')->latest('id')->paginate(10)->fragment('history')]);
        }
        $users = User::whereAdmin(false);
        $orders = Subscription::whereStatus('active')->whereRelation('user', 'admin', false)->where(fn ($q) => $q->whereNull('ends_at')->orWhere('ends_at', '>', now()));
        $today = DailyQuota::where('day', DailyQuota::todayKey())->selectRaw('sum(videos) as videos, sum(downloads) as downloads')->first();
        $start = now()->startOfDay()->subDays(6);
        $counts = (clone $users)->where('created_at', '>=', $start)->selectRaw('date(created_at) as joined, count(*) as total')->groupByRaw('date(created_at)')->pluck('total', 'joined');
        $week = collect(range(0, 6))->mapWithKeys(function ($i) use ($counts, $start) {
            $date = $start->copy()->addDays($i);

            return [$date->format('D') => $counts[$date->toDateString()] ?? 0];
        });

        return view('admin', [
            'section' => 'overview', 'week' => $week,
            'total' => (clone $users)->count(), 'active' => $users->whereActive(true)->count(),
            'basic' => (clone $orders)->wherePlanId(1)->count(), 'paid' => $orders->whereRelation('payment', 'status', 'paid')->count(),
            'revenue' => Payment::whereStatus('paid')->where('updated_at', '>=', now()->startOfMonth())->sum('amount'),
            'today' => $today,
            'pending' => Subscription::whereStatus('pending')->with('payment', 'plan', 'user')->oldest('id')->paginate(5),
        ]);
    }

    public function section(Request $r, string $section)
    {
        $query = trim($r->string('q')->limit(100, ''));
        $like = "%$query%";
        $status = $r->query('status');
        $size = in_array($r->integer('size'), [10, 25, 50], true) ? $r->integer('size') : 10;
        $sort = $r->query('sort') === 'oldest' ? 'asc' : 'desc';
        $page = fn ($builder) => $builder->paginate($size)->withQueryString();
        $data = match ($section) {
            'customers' => ['customers' => $page(User::whereAdmin(false)
                ->when($query !== '', fn ($b) => $b->where(fn ($b) => $b->where('email', 'like', $like)->orWhere('name', 'like', $like)))
                ->when(in_array($status, ['active', 'inactive'], true), fn ($b) => $b->whereActive($status === 'active'))
                ->when($r->query('sort') === 'name', fn ($b) => $b->orderBy('name'))->orderBy('id', $sort))],
            'payments' => ['pending' => $page(Subscription::with('user', 'payment', 'plan')->whereHas('payment', fn ($b) => $b->when($status !== 'all', fn ($b) => $b->whereStatus(in_array($status, ['paid', 'failed'], true) ? $status : 'pending')))
                ->when($query !== '', fn ($b) => $b->where(fn ($b) => $b->whereRelation('user', 'email', 'like', $like)->orWhereRelation('payment', 'proof', 'like', $like)->orWhere('id', ctype_digit($query) ? (int) $query : 0)))->orderBy('id', $sort))],
            'activity' => ['activities' => $page(Activity::when($query !== '', fn ($b) => $b->where('action', 'like', $like))->orderBy('id', $sort))],
            'methods' => ['methods' => $page(TransferMethod::orderBy('name')->orderBy('id'))],
            'plans' => ['plans' => $page(Plan::orderBy('price')->orderBy('id')), 'presets' => Preset::all()],
            'inbox' => ['messages' => $page(DB::table('inquiries')->when($query !== '', fn ($b) => $b->where(fn ($b) => $b->where('email', 'like', $like)->orWhere('message', 'like', $like)))->orderBy('id', $sort))],
        };

        return view($section === 'inbox' ? 'inbox' : 'admin', compact('section') + $data);
    }

    public function customer(Request $r, User $customer)
    {
        abort_if($customer->admin, 403);
        Membership::locked($r->user(), function () use ($customer, $r) {
            $u = User::lockForUpdate()->findOrFail($customer->id);
            $action = $r->validate(['action' => 'required|in:toggle,reset,assign,paid,failed'])['action'];
            $detail = '';
            if ($action === 'toggle') {
                $u->active = ! $u->active;
                $u->save();
                $detail = (int) $u->active;
            } elseif ($action === 'reset') {
                DailyQuota::whereKey($u->id)->where('day', DailyQuota::todayKey())->update(['videos' => 0]);
            } elseif ($action === 'assign') {
                $plan = Plan::findOrFail($r->integer('plan'));
                Membership::activate($u, $plan);
                $detail = $plan->id;
            } else {
                $order = Subscription::whereUserId($u->id)->whereStatus('pending')->findOrFail($r->integer('order'));
                if ($action === 'paid') {
                    Membership::activate($u, $order->plan, $order);
                } else {
                    $order->update(['status' => 'failed']);
                }
                $note = $r->validate(['note' => 'nullable|string|max:250']);
                $order->payment->update(['status' => $action, 'reviewer_id' => $r->user()->id, 'review_note' => $note['note'] ?? null]);
                $detail = $order->id;
            }
            $this->log("Customer $u->id · $action $detail");
        });

        return back()->with('notice', 'Customer updated.');
    }

    public function save(Request $r)
    {
        DB::transaction(function () use ($r) {
            if ($r->has('preset')) {
                $model = Preset::findOrFail($r->integer('preset'));
                $data = $r->validate(['seconds' => 'required|integer|between:5,180', 'height' => 'required|in:720,1080']);
            } else {
                $model = $r->integer('id') ? Plan::findOrFail($r->integer('id')) : new Plan;
                $data = $r->validate(['name' => ['required', 'string', 'max:40', Rule::unique('plans')->ignore($model)], 'price' => 'required|integer|between:0,10000000', 'videos' => 'required|integer|between:0,100000', 'clips' => 'required|integer|between:1,30', 'downloads' => 'required|integer|between:0,3000000', 'height' => 'required|in:720,1080', 'seconds' => 'required|integer|between:5,14400']);
                foreach (['intro', 'outro', 'zip', 'active'] as $key) {
                    $data[$key] = $r->boolean($key);
                }
                if ($model->id === Plan::FREE) {
                    $data['price'] = 0;
                }
            }
            $model->fill($data)->save();
            $this->log(class_basename($model)." $model->id ".json_encode($data));
        });

        return back()->with('notice', 'Configuration saved.');
    }

    private function log(string $action)
    {
        Activity::create(['user_id' => auth()->id(), 'action' => $action]);
    }
}
