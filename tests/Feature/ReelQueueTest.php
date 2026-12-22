<?php

namespace Tests\Feature;

use App\Jobs\BuildReels;
use App\Jobs\ExpireReels;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class ReelQueueTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    public function test_local_jobs_are_private_and_limited_to_the_plan(): void
    {
        Queue::fake();
        $owner = User::factory()->create();
        $this->actingAs($owner);
        $url = '/projects/youtube';
        $data = ['id' => 'abcdefghijk', 'maximum' => 2, 'shortest' => 5, 'longest' => 10, 'height' => 1080];
        $this->postJson($url, $data)->assertForbidden();
        $this->app->detectEnvironment(fn () => 'local');
        $this->withSession(['_token' => 'queue-test'])->withHeader('X-CSRF-TOKEN', 'queue-test');
        $this->postJson($url, ['height' => 2160] + $data)->assertUnprocessable();
        $this->postJson($url, ['id' => 'invalid'] + $data)->assertUnprocessable();
        $job = $this->postJson($url, $data)->assertAccepted()->json('job');
        $this->postJson($url, $data)->assertConflict();
        $dir = Queue::pushed(BuildReels::class)->first()->directory;
        try {
            Queue::assertPushed(BuildReels::class, fn ($work) => $work->settings['height'] === 720 && $work->queue === 'reels');
            Queue::assertPushed(ExpireReels::class);
            $path = "$url/$job";
            $this->getJson($path)->assertOk()->assertJsonPath('stage', 'queued');
            $this->getJson("$path/source")->assertNotFound();
            File::put("$dir/status.json", '{"stage":"ready"}');
            File::put("$dir/source.mp4", 'fixture');
            $this->get("$path/source")->assertOk();
            $this->actingAs(User::factory()->create());
            $this->getJson($path)->assertNotFound();
            $this->getJson("$path/source")->assertNotFound();
            $this->actingAs($owner)->deleteJson($path)->assertNoContent();
            $this->getJson($path)->assertNotFound();
            $this->assertDatabaseCount('daily_quotas', 0);
        } finally {
            File::deleteDirectory($dir);
        }
    }
}
