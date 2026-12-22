<?php

namespace App\Jobs;

use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\File;

class ExpireReels implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public function __construct(public string $directory)
    {
        $this->onConnection('reels')->onQueue('reels');
    }

    public function handle(): void
    {
        if (app()->environment('local') && is_dir($this->directory) && ! is_link($this->directory)) {
            File::deleteDirectory($this->directory);
        }
    }
}
