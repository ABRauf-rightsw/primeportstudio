<?php

namespace App\Providers;

use App\Models\ReelTask;
use App\Models\User;
use App\Services\ManualGateway;
use App\Services\Membership;
use App\Services\PaymentGatewayInterface;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public $bindings = [PaymentGatewayInterface::class => ManualGateway::class];

    public function boot(): void
    {
        Gate::define('active', fn (User $u) => $u->active);
        Gate::define('admin', fn (User $u) => $u->active && $u->admin);
        // Also sweep abandoned transfers when the desktop worker is offline.
        if (! $this->app->runningInConsole() && config('services.youtube.worker_token')) {
            $this->app->terminating(function () {
                if (Cache::store('database')->add('reel-cleanup', true, 60)) {
                    ReelTask::sweep();
                }
            });
        }
        User::created(fn (User $u) => Membership::current($u));
    }
}
