<?php

namespace App\Jobs;

use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\File;
use Symfony\Component\Process\Process;

class BuildReels implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public function __construct(public string $directory, public array $settings)
    {
        $this->onConnection('reels')->onQueue('reels');
    }

    public function handle(): void
    {
        $dir = $this->directory;
        if (! app()->environment('local') || ! is_dir($dir) || file_exists("$dir/cancel")) {
            return;
        }
        $process = new Process([config('services.youtube.python'), '-B', base_path('scripts/reels.py'), config('services.youtube.ffmpeg')], $dir);
        $process->setInput(json_encode($this->settings))->setTimeout(1800)->disableOutput();
        try {
            $process->run();
            if (! $process->isSuccessful()) {
                $this->failed();
            }
        } catch (\Throwable) {
            $this->failed();
        } finally {
            if (file_exists("$dir/cancel")) {
                File::deleteDirectory($dir);
            }
        }
    }

    public function failed(?\Throwable $exception = null): void
    {
        if (is_dir($this->directory)) {
            File::put($this->directory.'/status.json', json_encode(['stage' => 'failed', 'message' => 'Local worker stopped. Retry this recording or choose a shorter source.']), true);
        }
    }
}
