<?php

namespace App\Providers;

use App\Models\User;
use App\Services\ManualGateway;
use App\Services\Membership;
use App\Services\PaymentGatewayInterface;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public $bindings = [PaymentGatewayInterface::class => ManualGateway::class];

    public function boot(): void
    {
        Gate::define('active', fn (User $u) => $u->active);
        Gate::define('admin', fn (User $u) => $u->active && $u->admin);
        User::created(fn (User $u) => Membership::current($u));
    }
}
