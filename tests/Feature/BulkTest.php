<?php

namespace Tests\Feature;

use App\Models\Plan;
use App\Models\Subscription;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class BulkTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    public function test_bulk_allowance_and_retries(): void
    {
        $this->get('/bulk')->assertRedirect('/login');
        $user = User::factory()->create();
        $this->actingAs($user)->get('/bulk')->assertOk()->assertSee('Watermark');
        $item = ['nonce' => (string) Str::uuid(), 'intro' => false, 'outro' => false, 'watermark' => true, 'duration' => 14, 'rights' => true];
        $this->postJson('/bulk/export', ['rights' => false] + $item)->assertUnprocessable();
        $this->postJson('/bulk/export', ['watermark' => false] + $item)->assertUnprocessable();
        $this->postJson('/bulk/export', ['duration' => 999999] + $item)->assertUnprocessable();
        $this->postJson('/bulk/export', ['intro' => true] + $item)->assertForbidden();
        $this->postJson('/bulk/check', $item)->assertOk()->assertJson(['videos' => 1, 'downloads' => 3]);
        foreach ([1, 2] as $retry) {
            $this->postJson('/bulk/export', $item)->assertOk()->assertJson(['videos' => 0, 'downloads' => 2]);
        }
        $item['nonce'] = (string) Str::uuid();
        $this->postJson('/bulk/export', $item)->assertForbidden();
        Subscription::whereUserId($user->id)->update(['plan_id' => 2]);
        $item['intro'] = $item['outro'] = true;
        $this->postJson('/bulk/check', $item)->assertOk();
        $this->postJson('/bulk/zip')->assertOk();
        Plan::findOrFail(2)->update(['zip' => false, 'outro' => false]);
        $this->postJson('/bulk/export', $item)->assertForbidden();
        $this->postJson('/bulk/zip')->assertForbidden();
    }
}
