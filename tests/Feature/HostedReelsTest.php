<?php

namespace Tests\Feature;

use App\Models\ReelTask;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class HostedReelsTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    private const BASE = '/projects/youtube';

    private const API = '/api/reel-worker';

    private const INPUT = ['id' => 'abcdefghijk', 'height' => 1080, 'maximum' => 2, 'shortest' => 5, 'longest' => 10];

    public function test_worker_authentication_exclusive_jobs_and_private_transfer(): void
    {
        $key = bin2hex(random_bytes(32));
        config(['services.youtube.worker_token' => $key]);
        $one = User::factory()->create();
        $two = User::factory()->create();
        $this->actingAs($one)->postJson(self::BASE, self::INPUT)->assertStatus(503);
        $this->postJson(self::API.'/claim')->assertForbidden();
        $this->withToken($key)->postJson(self::API.'/claim')->assertJsonPath('job', null);
        $id = $this->postJson(self::BASE, self::INPUT)->assertAccepted()->json('job');
        $this->postJson(self::BASE, self::INPUT)->assertConflict()->assertJsonPath('active_job', $id);
        $this->assertStringNotContainsString('abcdefghijk', DB::table('reel_tasks')->value('settings'));
        $work = $this->postJson(self::API.'/claim')->assertJsonPath('settings.height', 720)->assertJsonPath('job', $id)->json();
        $this->actingAs($two)->getJson(self::BASE.'/'.$id)->assertNotFound();
        $second = $this->postJson(self::BASE, self::INPUT)->assertAccepted()->json('job');
        $this->postJson(self::API.'/claim')->assertJsonPath('job', $second);
        $this->postJson(self::API.'/claim')->assertJsonPath('job', null);
        $this->postJson(self::API."/$id/progress", ['stage' => 'download'])->assertStatus(410);
        $this->withHeader('X-Reel-Lease', $work['lease']);
        $this->postJson(self::API."/$id/progress", ['stage' => 'analyze'])->assertOk();
        $dir = ReelTask::findOrFail($id)->directory();
        try {
            $upload = fn ($file, $offset, $bytes) => $this->call('POST', self::API."/$id/upload/$file", [], [], [], [
                'HTTP_AUTHORIZATION' => "Bearer $key", 'HTTP_X_REEL_LEASE' => $work['lease'],
                'HTTP_X_REEL_OFFSET' => (string) $offset, 'CONTENT_TYPE' => 'application/octet-stream', 'HTTP_ACCEPT' => 'application/json',
            ], $bytes);
            $upload('source', 0, 'abc')->assertOk();
            $upload('source', 0, 'abc')->assertOk();
            $upload('source', 5, 'def')->assertConflict();
            $upload('source', 3, 'def')->assertOk();
            $upload('0', 0, 'clip')->assertOk();
            $this->assertSame('abcdef', file_get_contents("$dir/source.mp4"));
            $this->postJson(self::API."/$id/progress", ['stage' => 'ready', 'rows' => [['start' => 0, 'length' => 5, 'score' => 92]], 'files' => ['source' => 6, '0' => 4]])->assertOk();
            $this->getJson(self::BASE."/$id/source")->assertNotFound();
            $this->actingAs($one)->get(self::BASE."/$id/source")->assertOk();
            $this->deleteJson(self::BASE."/$id")->assertNoContent();
            $this->assertDirectoryDoesNotExist($dir);
            $this->postJson(self::API."/$id/progress", ['stage' => 'connect'])->assertStatus(410);
            $this->postJson(self::BASE, self::INPUT)->assertAccepted();
            $this->travel(31)->minutes();
            ReelTask::sweep();
            $this->assertDatabaseCount('reel_tasks', 0);
            $this->assertDatabaseCount('daily_quotas', 0);
        } finally {
            ReelTask::find($id)?->remove();
        }
    }
}
