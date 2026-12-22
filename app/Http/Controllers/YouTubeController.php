<?php

namespace App\Http\Controllers;

use App\Jobs\BuildReels;
use App\Jobs\ExpireReels;
use App\Models\DailyQuota;
use App\Models\ReelTask;
use App\Services\Membership;
use App\Services\ReelSlot;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

class YouTubeController extends Controller
{
    private function hosted(): bool
    {
        return strlen((string) config('services.youtube.worker_token')) >= 40;
    }

    private function directory(Request $request, string $job): string
    {
        abort_unless(app()->environment('local') && in_array($request->ip(), ['127.0.0.1', '::1'], true)
            && in_array($request->getHost(), ['localhost', '127.0.0.1', '[::1]'], true), 403,
            'YouTube processing has not been configured. Please contact support.');
        $key = hash_hmac('sha256', $request->user()->id.':'.$job, config('app.key'));

        return sys_get_temp_dir().'/pps-reels-'.$key;
    }

    public function __invoke(Request $request)
    {
        $job = (string) Str::uuid();
        $hosted = $this->hosted();
        if (! $hosted) {
            $dir = $this->directory($request, $job);
        }
        $data = $request->validate([
            'id' => ['required', 'string', 'regex:/^[a-zA-Z0-9_-]{11}$/D'],
            'height' => 'required|integer|in:720,1080', 'maximum' => 'required|integer|between:1,30',
            'shortest' => 'required|integer|between:5,180', 'longest' => 'required|integer|gte:shortest|max:180',
        ]);
        $user = $request->user();
        $plan = Membership::current($user)->plan;
        abort_if(! $plan->active || DailyQuota::current($user)->videos >= $plan->videos, 403, 'No video credits left today.');
        abort_if($data['maximum'] > $plan->clips, 403, 'Choose fewer clips for your plan.');
        $settings = array_map('intval', $data);
        $settings['id'] = $data['id'];
        $settings['height'] = min($settings['height'], $plan->height);
        $settings['minimum'] = $settings['maximum'];
        $settings['seconds'] = $plan->seconds;
        if ($hosted) {
            ReelTask::sweep();

            return Membership::locked($user, function ($user) use ($job, $settings) {
                $existing = ReelTask::whereUserId($user->id)->lockForUpdate()->first();
                if ($existing && $existing->expires_at->isPast()) {
                    $existing->remove();
                    $existing = null;
                }
                if ($existing) {
                    return response()->json(['active_job'=>$existing->id, 'message'=>'A job is already open on your account. Finish it in the original tab or cancel it here.'],409);
                }
                abort_unless(Cache::store('database')->has('reel-worker-online'), 503, 'The video worker is offline. Please retry shortly.');
                ReelTask::create(['id' => $job, 'user_id' => $user->id, 'settings' => $settings, 'state' => 'queued',
                    'progress' => ['stage' => 'queued'], 'expires_at' => now()->addMinutes(30)]);

                return response()->json(['job' => $job, 'hosted' => true], 202);
            });
        }
        ReelSlot::claim($user->id, $job, 3600);
        try {
            File::makeDirectory($dir, 0700);
            File::put("$dir/status.json", '{"stage":"queued"}');
            ExpireReels::dispatch($dir)->delay(now()->addHour());
            BuildReels::dispatch($dir, $settings, $user->id, $job);
        } catch (\Throwable $e) {
            ReelSlot::release($user->id, $job);
            throw $e;
        }

        return response()->json(['job' => $job], 202);
    }

    private function state(string $dir): array
    {
        $path = "$dir/status.json";
        abort_unless(is_file($path) && ! is_file("$dir/cancel"), 404, 'Queue item expired. Start again.');

        return json_decode(File::get($path), true) ?: ['stage' => 'queued'];
    }

    public function status(Request $request, string $job)
    {
        if ($this->hosted()) {
            $task = $this->owned($request, $job);
            $progress = $task->progress;
            if ($task->state === 'queued') {
                $progress['position'] = 1 + ReelTask::whereState('queued')->where('created_at', '<', $task->created_at)->count();
            }

            return response()->json($progress)->header('Cache-Control', 'private, no-store');
        }

        return response()->json($this->state($this->directory($request, $job)))->header('Cache-Control', 'no-store');
    }

    private function owned(Request $request, string $job): ReelTask
    {
        $task = ReelTask::whereUserId($request->user()->id)->findOrFail($job);
        if ($task->expires_at->isPast()) {
            ReelTask::sweep();
            abort(410, 'Video job expired or the worker disconnected. Retry this video.');
        }

        return $task;
    }

    public function media(Request $request, string $job, string $file)
    {
        if ($this->hosted()) {
            $task = $this->owned($request, $job);
            abort_unless($task->state === 'ready', 404);
            $dir = $task->directory();
            abort_unless(is_file("$dir/$file.mp4"), 404);

            return response()->file("$dir/$file.mp4", ['Content-Type' => 'video/mp4', 'Cache-Control' => 'private, no-store']);
        }
        $dir = $this->directory($request, $job);
        abort_unless($this->state($dir)['stage'] === 'ready' && is_file("$dir/$file.mp4"), 404);

        return response()->file("$dir/$file.mp4", ['Content-Type' => 'video/mp4', 'Cache-Control' => 'private, no-store']);
    }

    public function cancel(Request $request, string $job)
    {
        if ($this->hosted()) {
            DB::transaction(fn () => ReelTask::whereUserId($request->user()->id)->lockForUpdate()->find($job)?->remove());

            return response()->noContent();
        }
        $dir = $this->directory($request, $job);
        ReelSlot::release($request->user()->id, $job);
        if (is_dir($dir)) {
            File::put("$dir/cancel", '1');
            ExpireReels::dispatch($dir)->delay(now()->addSeconds(5));
        }

        return response()->noContent();
    }
}
