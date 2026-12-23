<?php

namespace App\Services;

use App\Models\DailyQuota;
use App\Models\Plan;
use App\Models\Preset;
use App\Models\User;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;

class StudioAccess
{
    // Authorize one whole-video export under the same lock as Shorts.
    public function batchItem(User $user, Plan $plan, string $operation, array $data): array
    {
        abort_unless($plan->active, 403, 'Your plan is inactive.');
        if ($operation === 'zip') {
            abort_unless($plan->zip, 403, 'ZIP export is unavailable on your plan.');

            return ['zip' => true];
        }
        abort_if($data['duration'] > $plan->seconds, 422, 'This video exceeds your plan duration.');
        abort_if(($data['intro'] && ! $plan->intro) || ($data['outro'] && ! $plan->outro), 403, 'Your plan does not include this branding option.');
        abort_unless($data['intro'] || $data['outro'] || $data['watermark'], 422, 'Choose an intro, outro or watermark.');
        $quota = DailyQuota::current($user);
        $receipts = $quota->receipts;
        $key = hash('sha256', 'bulk:'.json_encode($data));
        if (! isset($receipts[$key])) {
            abort_if($quota->videos >= $plan->videos || $quota->downloads >= $plan->downloads, 403, 'Daily allowance reached. Resume after midnight PKT or upgrade.');
            if ($operation === 'export') {
                $receipts[$key] = true;
                $quota->receipts = $receipts;
                $quota->videos++;
                $quota->downloads++;
                $quota->save();
            }
        }

        return ['height' => $plan->height, 'videos' => max(0, $plan->videos - $quota->videos), 'downloads' => max(0, $plan->downloads - $quota->downloads)];
    }

    public function settings(Plan $plan, array $d): array
    {
        abort_if(! $plan->active || $d['duration'] > $plan->seconds || $d['maximum'] > $plan->clips || ($d['intro'] && ! $plan->intro) || ($d['outro'] && ! $plan->outro), 403, 'These settings exceed your current plan.');
        $targets = Preset::findMany($d['platforms']);
        $available = $targets->min('seconds') - $d['branding'];
        abort_if($available < 1, 422, 'Remove the intro or outro to leave room for the video.');
        $longest = min((int) $d['longest'], (int) $d['duration'], $available);
        $shortest = min((int) $d['shortest'], $longest);
        $maximum = min((int) $d['maximum'], intdiv((int) $d['duration'], $shortest));
        $minimum = min((int) $d['minimum'], $maximum);

        return ['height' => min($d['height'] ?? 1080, $plan->height, $targets->min('height')), 'targets' => $targets->pluck('name'),
            'clips' => compact('shortest', 'longest', 'minimum', 'maximum')];
    }

    // Always called under the account lock. A network retry must not spend a second video.
    public function issue(User $user, Plan $plan, array $d): array
    {
        $settings = $this->settings($plan, $d);
        $quota = DailyQuota::current($user);
        $receipts = $quota->receipts;
        $count = (int) $d['count'];
        abort_if($count > $settings['clips']['maximum'], 422, 'Invalid number of clips.');
        $expires = now('Asia/Karachi')->startOfDay()->addDays(7)->timestamp;
        $id = hash('sha256', json_encode([$user->id, $d['nonce'], $count, $settings['height'], (bool) $d['intro'], (bool) $d['outro'], $quota->day]));
        if (! isset($receipts[$id])) {
            abort_if($quota->videos >= $plan->videos, 403, 'Daily video allowance reached. Try again after midnight PKT.');
            $receipts[$id] = true;
            $quota->videos++;
            $quota->receipts = $receipts;
            $quota->save();
        }
        $permit = ['purpose' => 'clip-export', 'uid' => $user->id, 'id' => $id, 'count' => $count, 'expires' => $expires, 'height' => $settings['height'], 'intro' => $d['intro'], 'outro' => $d['outro']];

        return ['permit' => Crypt::encryptString(json_encode($permit)), 'expires' => $expires, 'remaining' => max(0, $plan->downloads - $quota->downloads), 'day' => $quota->day];
    }

    public function export(User $user, Plan $plan, array $d): array
    {
        try {
            $permit = json_decode(Crypt::decryptString($d['permit']), true);
        } catch (DecryptException) {
            abort(403, 'Invalid export access.');
        }
        abort_unless(($permit['purpose'] ?? null) === 'clip-export' && $permit['uid'] === $user->id, 403);
        abort_if($permit['expires'] <= now()->timestamp, 410, 'This local project has expired.');
        abort_if(! $plan->active || ($permit['intro'] && ! $plan->intro) || ($permit['outro'] && ! $plan->outro) || ($d['zip'] && ! $plan->zip) || (! $d['zip'] && count($d['ids']) !== 1), 403, 'This export is unavailable on your plan.');
        $quota = DailyQuota::current($user);
        $receipts = $quota->receipts;
        foreach ($d['ids'] as $index) {
            abort_if($index > $permit['count'] || $index > $plan->clips, 403, 'Invalid clip.');
            $key = hash('sha256', $permit['id'].'/'.(int) $index);
            if (! isset($receipts[$key])) {
                abort_if($quota->downloads >= $plan->downloads, 403, 'Daily download allowance reached. Select fewer clips or try again after midnight PKT.');
                $receipts[$key] = true;
                $quota->downloads++;
            }
        }
        $quota->receipts = $receipts;
        $quota->save();

        return ['remaining' => max(0, $plan->downloads - $quota->downloads), 'day' => $quota->day, 'height' => min($permit['height'],$plan->height)];
    }
}
