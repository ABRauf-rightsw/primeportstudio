<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ReelQueueTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    public function test_php_import_accepts_a_single_public_mp4_and_handles_verification(): void
    {
        config(['services.youtube.php_only' => true]);
        $user = User::factory()->create();
        $job = $this->actingAs($user)->postJson('/projects/processing')->assertCreated()->json('job');
        $input = ['id' => 'abcdefghijk', 'job' => $job, 'height' => 720, 'maximum' => 2, 'shortest' => 5, 'longest' => 10];
        $player = [
            'playabilityStatus' => ['status' => 'OK'],
            'videoDetails' => ['videoId' => $input['id'], 'lengthSeconds' => '100', 'title' => 'Example } " {'],
            'streamingData' => ['formats' => [[
                'mimeType' => 'video/mp4; codecs="avc1.42001E, mp4a.40.2"',
                'url' => 'https://media.googlevideo.com/videoplayback?clen=2222',
                'height' => 360,
            ]]],
        ];
        Http::fakeSequence()
            ->push('ytInitialPlayerResponse = {"playabilityStatus":{"status":"LOGIN_REQUIRED"}};')
            ->push('window["ytInitialPlayerResponse"] = '.json_encode($player).';otherScript()');
        $this->postJson('/projects/youtube', $input)->assertStatus(503)->assertJsonFragment(['message' => 'YouTube asked this server to sign in. Public videos can be affected. Try later or choose a video file.']);
        $this->postJson('/projects/youtube', $input)->assertOk()->assertJsonPath('sizes', [2222]);
        $this->assertDatabaseMissing('daily_quotas', ['user_id' => $user->id, 'videos' => 1]);
    }

    public function test_sessions_are_exclusive_and_released_without_a_worker(): void
    {
        $endpoint = '/projects/processing';
        $one = User::factory()->create();
        $two = User::factory()->create();
        $job = $this->actingAs($one)->postJson($endpoint)->assertCreated()->json('job');
        $this->postJson($endpoint)->assertConflict();
        $this->actingAs($two)->postJson($endpoint)->assertCreated();
        $this->postJson("$endpoint/$job")->assertConflict();
        $this->deleteJson("$endpoint/$job")->assertNoContent();
        $this->actingAs($one)->postJson("$endpoint/$job")->assertNoContent();
        $this->deleteJson("$endpoint/$job")->assertNoContent();
        $this->postJson($endpoint)->assertCreated();
        $this->travel(4)->minutes();
        $this->postJson($endpoint)->assertCreated();
        $this->assertDatabaseCount('jobs', 0);
        $this->assertDatabaseCount('daily_quotas', 0);
        $this->postJson('/api/reel-worker/claim')->assertNotFound();
    }

    public function test_browser_import_is_bound_to_owner_and_rejects_outside_hosts(): void
    {
        $user = User::factory()->create();
        $job = $this->actingAs($user)->postJson('/projects/processing')->json('job');
        $input = ['id' => 'abcdefghijk', 'job' => $job, 'height' => 1080, 'maximum' => 2, 'shortest' => 5, 'longest' => 10];
        $url = '/projects/youtube';
        $this->postJson($url, ['id' => 'invalid'] + $input)->assertUnprocessable();
        $this->postJson($url, ['height' => 2160] + $input)->assertUnprocessable();
        Http::fake(['www.youtube.com/*' => Http::response('ytInitialPlayerResponse = '.json_encode([
            'videoDetails' => ['videoId' => $input['id'], 'lengthSeconds' => 100],
            'playabilityStatus' => ['status' => 'OK'],
            'streamingData' => ['adaptiveFormats' => [
                ['mimeType' => 'video/mp4; codecs="avc1"', 'url' => 'https://media.googlevideo.com/videoplayback?v=video', 'height' => 720, 'contentLength' => 2000],
                ['mimeType' => 'audio/mp4', 'url' => 'https://media.googlevideo.com/videoplayback?v=audio', 'bitrate' => 1000, 'contentLength' => 200],
            ]],
        ]).';</script>')]);
        config(['services.youtube.php_only' => true]);
        $ticket = $this->postJson($url, $input)->assertOk()->assertJsonPath('block', 1048576)->assertJsonPath('sizes', [2000, 200])->json('ticket');
        $body = ['ticket' => $ticket, 'offset' => 0, 'track' => 0];
        $this->postJson("$url/chunk", ['offset' => 100] + $body)->assertStatus(416);
        $this->postJson("$url/chunk", ['ticket' => 'invalid'] + $body)->assertForbidden();
        $this->actingAs(User::factory()->create())->postJson("$url/chunk", $body)->assertForbidden();
        $this->actingAs($user);
        $data = json_decode(Crypt::decryptString($ticket), true);
        $data['tracks'][0]['url'] = 'https://example.org/videoplayback?x=1';
        $this->postJson("$url/chunk", ['ticket' => Crypt::encryptString(json_encode($data))] + $body)->assertUnprocessable();
        $this->deleteJson("/projects/processing/$job");
        $this->postJson("$url/chunk", $body)->assertConflict();
    }
}
