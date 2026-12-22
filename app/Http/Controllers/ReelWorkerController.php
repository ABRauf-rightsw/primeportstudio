<?php

namespace App\Http\Controllers;

use App\Models\ReelTask;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;

class ReelWorkerController extends Controller
{
    private function authenticate(Request $request): void
    {
        $token = (string) config('services.youtube.worker_token');
        abort_unless(strlen($token) >= 40 && hash_equals($token, (string) $request->bearerToken()), 403);
        Cache::store('database')->put('reel-worker-online', true, 90);
    }

    public function claim(Request $request)
    {
        $this->authenticate($request);
        ReelTask::sweep();

        return DB::transaction(function () {
            $task = ReelTask::whereState('queued')->where('expires_at', '>', now())
                ->oldest()->orderBy('id')->lockForUpdate()->first();
            if (! $task) {
                return response()->json(['job' => null]);
            }
            $lease = bin2hex(random_bytes(32));
            $task->update(['lease' => hash('sha256', $lease), 'state' => 'running',
                'expires_at' => now()->addMinutes(3), 'progress' => ['stage' => 'connect']]);

            return response()->json(['job' => $task->id, 'lease' => $lease, 'settings' => $task->settings])
                ->header('Cache-Control', 'no-store');
        }, 3);
    }

    private function updateTask(Request $request, string $job, callable $operation)
    {
        $this->authenticate($request);

        return DB::transaction(function () use ($request, $job, $operation) {
            $task = ReelTask::lockForUpdate()->find($job);
            abort_unless($task && $task->state === 'running' && $task->expires_at->isFuture()
                && hash_equals($task->lease, hash('sha256', (string) $request->header('X-Reel-Lease'))), 410);
            $task->expires_at = now()->addMinutes(3);
            $operation($task);
            $task->save();

            return response()->json(['ok' => true]);
        });
    }

    public function progress(Request $request, string $job)
    {
        return $this->updateTask($request, $job, function ($task) use ($request) {
            $data = $request->validate([
                'stage' => 'required|in:connect,retry,download,analyze,render,transfer,failed,ready',
                'size' => 'integer|min:0', 'total' => 'integer|min:0', 'percent' => 'integer|between:0,100',
                'phase' => 'in:scenes,audio', 'completed' => 'integer|between:0,30', 'count' => 'integer|between:1,30',
                'attempt' => 'integer|between:1,3', 'attempts' => 'integer|between:1,3',
                'message' => 'string|max:300',
                'rows' => 'required_if:stage,ready|array|list|min:1|max:30',
                'rows.*' => 'array:start,length,score', 'rows.*.start' => 'required|integer|min:0',
                'rows.*.length' => 'required|integer|between:5,180', 'rows.*.score' => 'required|integer|between:0,100',
            ]);
            if ($data['stage'] === 'ready') {
                $settings = $task->settings;
                abort_if(count($data['rows']) > $settings['maximum'], 422);
                foreach ($data['rows'] as $i => $row) {
                    abort_if($row['length'] < $settings['shortest'] || $row['length'] > $settings['longest']
                        || $settings['seconds'] < $row['start'] + $row['length'], 422);
                }
                $sizes = $request->validate(['files' => 'required|array', 'files.*' => 'integer|min:1'])['files'];
                foreach (['source', ...array_keys($data['rows'])] as $file) {
                    $path = $task->directory()."/$file.mp4";
                    abort_unless(is_file($path) && filesize($path) === ($sizes[$file] ?? 0), 422);
                }
            }
            if (in_array($data['stage'], ['ready', 'failed'], true)) {
                if ($data['stage'] === 'failed') {
                    $task->purge();
                }
                $task->state = $data['stage'];
                $task->settings = null;
                $task->lease = null;
                $task->expires_at = now()->addMinutes(15);
            }
            $task->progress = $data;
        });
    }

    public function upload(Request $request, string $job, string $file)
    {
        return $this->updateTask($request, $job, function ($task) use ($request, $file) {
            $offset = filter_var($request->header('X-Reel-Offset'), FILTER_VALIDATE_INT);
            abort_if($offset === false || $offset < 0 || (int) $request->header('Content-Length') > 1048576, 422);
            $bytes = $request->getContent();
            $length = strlen($bytes);
            abort_if(! $length || $length > 1048576 || $offset + $length > 500000000, 413);
            abort_unless($file === 'source' || ((string) (int) $file === $file && (int) $file < $task->settings['maximum']), 422);
            $dir = $task->directory();
            File::ensureDirectoryExists($dir, 0700);
            $path = "$dir/$file.mp4";
            $size = is_file($path) ? filesize($path) : 0;
            // A retried chunk may have been written before its response was lost.
            if ($offset + $length === $size && file_get_contents($path, false, null, $offset, $length) === $bytes) {
                return;
            }
            abort_unless($size === $offset, 409);
            if ($file !== 'source') {
                $used = 0;
                foreach (glob("$dir/[0-9]*.mp4") as $part) {
                    $used += filesize($part);
                }
                abort_if($used + $length > 300000000, 413);
            }
            abort_unless(file_put_contents($path,$bytes,FILE_APPEND | LOCK_EX) === $length,507);
        });
    }
}
