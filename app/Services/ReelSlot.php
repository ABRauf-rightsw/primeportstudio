<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;

final class ReelSlot
{
    private static function lock(int $account, string $job, int $ttl)
    {
        return Cache::store('database')->lock("reel-slot:$account", $ttl, $job);
    }

    public static function claim(int $account, string $job, int $ttl): void
    {
        abort_unless(self::lock($account, $job, $ttl)->get(), 409,
            'You already have a video processing. Finish or cancel it before starting another.');
    }

    public static function renew(int $account, string $job, int $ttl): bool
    {
        $lock = self::lock($account, $job, $ttl);

        // MySQL can report zero changes for two refreshes in the same second.
        return $lock->refresh() || $lock->isOwnedByCurrentProcess();
    }

    public static function release(int $account, string $job): void
    {
        self::lock($account, $job, 1)->release();
    }
}
