<?php

use App\Models\DailyQuota;
use App\Models\User;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('studio:admin {email}', function () {
    $user = User::whereEmail($this->argument('email'))->firstOrFail();
    if ($this->confirm("Grant administrator access to $user->email?")) {
        $user->admin = true;
        $user->save();
    }
});
Schedule::call(fn () => DailyQuota::where('day', '<', DailyQuota::todayKey())->delete())->hourly();

