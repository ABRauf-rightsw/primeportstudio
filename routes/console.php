<?php

use App\Models\DailyQuota;
use App\Models\User;
use App\Services\VideoSource;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

Artisan::command('studio:youtube-check {id?}', function (VideoSource $source) {
    $this->line('CLI PHP: '.$source->diagnostic());
    $this->line('Compare with YouTube import on the admin overview. Web PHP permissions may differ.');
    $id = $this->argument('id');
    if ($id === null) {
        return 0;
    }
    if (! preg_match('/^[A-Za-z0-9_-]{11}$/D', $id)) {
        $this->error('Enter the 11-character YouTube video ID.');

        return 1;
    }
    try {
        $tracks = $source->resolve($id, 720, 7200);
        foreach ($tracks as $track) {
            $source->read($track, 0);
        }
    } catch (HttpExceptionInterface $e) {
        $this->error($e->getMessage());

        return 1;
    }
    $this->info('First block received for all '.count($tracks).' media tracks.');

    return 0;
})->purpose('Check the YouTube importer and optionally sample a public recording without saving media');

Artisan::command('studio:admin {email}', function () {
    $user = User::whereEmail($this->argument('email'))->firstOrFail();
    if ($this->confirm("Grant administrator access to $user->email?")) {
        $user->admin = true;
        $user->save();
    }
});
Schedule::call(fn () => DailyQuota::where('day', '<', DailyQuota::todayKey())->delete())->hourly();
