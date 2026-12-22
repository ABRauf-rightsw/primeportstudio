<?php

namespace App\Http\Controllers;

use App\Jobs\BuildReels;
use App\Jobs\ExpireReels;
use App\Models\DailyQuota;
use App\Services\Membership;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

class YouTubeController extends Controller
{
    private function directory(Request $request, string $job): string
    {
        abort_unless(app()->environment('local') && in_array($request->ip(), ['127.0.0.1', '::1'], true)
            && in_array($request->getHost(), ['localhost', '127.0.0.1', '[::1]'], true), 403,
            'YouTube import needs the local desktop app.');
        $key = hash_hmac('sha256', $request->user()->id.':'.$job, config('app.key'));

        return sys_get_temp_dir().'/pps-reels-'.$key;
    }

    public function __invoke(Request $request)
    {
        $job = (string) Str::uuid();
        $dir = $this->directory($request, $job);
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
        File::makeDirectory($dir, 0700);
        File::put("$dir/status.json", '{"stage":"queued"}');
        ExpireReels::dispatch($dir)->delay(now()->addHour());
        BuildReels::dispatch($dir, $settings);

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
        return response()->json($this->state($this->directory($request, $job)))->header('Cache-Control', 'no-store');
    }

    public function media(Request $request, string $job, string $file)
    {
        $dir = $this->directory($request, $job);
        abort_unless($this->state($dir)['stage'] === 'ready' && is_file("$dir/$file.mp4"), 404);

        return response()->file("$dir/$file.mp4", ['Content-Type' => 'video/mp4', 'Cache-Control' => 'private, no-store']);
    }

    public function cancel(Request $request, string $job)
    {
        $dir = $this->directory($request, $job);
        if (is_dir($dir)) {
            File::put("$dir/cancel", '1');
            ExpireReels::dispatch($dir)->delay(now()->addSeconds(5));
        }

        return response()->noContent();
    }
}
