<?php

namespace App\Http\Controllers;

use App\Models\DailyQuota;
use App\Services\Membership;
use App\Services\ReelSlot;
use App\Services\VideoSource;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Str;

class YouTubeController extends Controller
{
    private const TTL = 180;

    public function start(Request $request)
    {
        $job = (string) Str::uuid();
        ReelSlot::claim($request->user()->id, $job, self::TTL);

        return response()->json(['job' => $job], 201);
    }

    public function heartbeat(Request $request, string $job)
    {
        abort_unless(ReelSlot::renew($request->user()->id, $job, self::TTL), 409, 'Your editing session expired. Retry the video.');

        return response()->noContent();
    }

    public function cancel(Request $request, string $job)
    {
        ReelSlot::release($request->user()->id, $job);

        return response()->noContent();
    }

    public function resolve(Request $request, VideoSource $source)
    {
        $data = $request->validate([
            'id' => ['required', 'string', 'regex:/^[a-zA-Z0-9_-]{11}$/D'],
            'job' => 'required|uuid', 'height' => 'required|integer|in:720,1080',
            'maximum' => 'required|integer|between:1,30',
            'shortest' => 'required|integer|between:5,180', 'longest' => 'required|integer|gte:shortest|max:180',
        ]);
        $user = $request->user();
        $plan = Membership::current($user)->plan;
        abort_if(! $plan->active || DailyQuota::current($user)->videos >= $plan->videos, 403, 'No video credits left today.');
        abort_if($data['maximum'] > $plan->clips, 403, 'Choose fewer clips for your plan.');
        $this->heartbeat($request, $data['job']);
        $tracks = $source->resolve($data['id'], min($plan->height, (int) $data['height']), $plan->seconds);
        $ticket = Crypt::encryptString(json_encode(['purpose' => 'youtube', 'account' => $user->id, 'job' => $data['job'],
            'until' => now()->addHour()->timestamp, 'tracks' => $tracks], JSON_THROW_ON_ERROR));

        return response()->json(['ticket' => $ticket, 'sizes' => array_column($tracks, 'size'), 'block' => VideoSource::BLOCK])
            ->header('Cache-Control', 'private, no-store');
    }

    public function chunk(Request $request, VideoSource $source)
    {
        $data = $request->validate(['ticket' => 'required|string|max:65536', 'track' => 'required|integer|between:0,1', 'offset' => 'required|integer|min:0|max:500000000']);
        try {
            $ticket = json_decode(Crypt::decryptString($data['ticket']), true);
        } catch (DecryptException) {
            abort(403);
        }
        abort_unless(($ticket['purpose'] ?? null) === 'youtube' && $ticket['account'] === $request->user()->id, 403);
        abort_if($ticket['until'] < time(), 410);
        abort_unless(isset($ticket['tracks'][$data['track']]), 416);
        $this->heartbeat($request, $ticket['job']);
        $bytes = $source->read($ticket['tracks'][$data['track']], (int) $data['offset']);

        return response($bytes, 200, ['Content-Type' => 'application/octet-stream', 'Cache-Control' => 'private, no-store']);
    }
}
