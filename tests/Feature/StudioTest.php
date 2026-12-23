<?php

namespace Tests\Feature;

use App\Models\Plan;
use App\Models\Subscription;
use App\Models\TransferMethod;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Password;
use Tests\TestCase;

class StudioTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    public function test_password_recovery_and_profile()
    {
        $user = User::factory()->create();
        $token = Password::createToken($user);
        $data = ['email' => $user->email, 'password' => 'correct-horse-195', 'password_confirmation' => 'correct-horse-195', 'token' => $token];
        $this->get(route('password.reset', ['token' => $token, 'email' => $user->email]))->assertOk();
        $this->post('/reset-password', $data)->assertRedirect('/login');
        $this->post('/reset-password', $data)->assertSessionHasErrors();
        $this->post('/login', $data)->assertRedirect('/dashboard');
        $this->post('/settings', ['name' => 'Edited', 'current_password' => 'wrong', 'email' => $user->email])->assertSessionHasErrors('current_password');
        $this->post('/settings', ['name' => 'Edited', 'current_password' => $data['password'], 'email' => $user->email])->assertRedirect();
        $this->assertEquals('Edited', $user->refresh()->name);
    }

    public function test_admin_edits_and_declined_order()
    {
        $admin = User::factory()->create(['admin' => true]);
        $user = User::factory()->create();
        $plan = ['name' => 'Team', 'price' => 4000, 'videos' => 10, 'clips' => 15, 'seconds' => 1000, 'downloads' => 20, 'height' => 720, 'active' => 'on'];
        $this->actingAs($admin)->post('/admin/config', $plan)->assertRedirect();
        $this->assertDatabaseHas('plans', ['name' => 'Team', 'zip' => false]);
        $this->actingAs($user)->post('/billing', $this->transfer(4))->assertRedirect();
        $order = Subscription::whereStatus('pending')->firstOrFail();
        $this->postJson('/billing', $this->transfer(2))->assertConflict();
        $this->actingAs($admin)->post('/admin/'.$user->id, ['order' => $order->id, 'action' => 'failed'])->assertRedirect();
        $this->assertEquals('failed', $order->payment->status);
        $this->post('/admin/'.$user->id, ['action' => 'assign', 'plan' => 2])->assertRedirect();
        $this->actingAs($user)->postJson('/projects', ['intro' => true] + $this->source())->assertCreated();
        $this->post('/billing/cancel')->assertRedirect();
        $this->postJson('/projects', ['intro' => true] + $this->source())->assertForbidden();
    }

    public function test_pages_and_admin_controls()
    {
        foreach (['/', '/register', '/login', '/forgot-password', '/sitemap.xml', '/privacy'] as $path) {
            $this->get($path)->assertOk();
        }
        $u = User::factory()->create();
        $this->actingAs($u);
        foreach (['dashboard', 'billing', 'settings', 'create', 'projects'] as $path) {
            $this->get('/'.$path)->assertOk();
        }
        $this->post('/admin/config', ['id' => 1])->assertForbidden();
        $this->actingAs(User::factory()->create(['admin' => true]));
        $this->get('/admin')->assertOk();
        $this->get('/admin/'.$u->id)->assertOk();
        $this->post('/admin/'.$u->id, ['action' => 'toggle'])->assertRedirect();
        $this->actingAs($u->refresh())->get('/dashboard')->assertForbidden();
    }

    private function source()
    {
        return ['source' => 'file', 'count'=>4,'nonce'=>(string)\Illuminate\Support\Str::uuid(), 'rights' => true, 'duration' => 90, 'platforms' => [1], 'shortest' => 15, 'longest' => 30, 'minimum' => 1, 'maximum' => 4, 'branding' => 0, 'intro' => false, 'outro' => false];
    }

    public function test_signup()
    {
        $this->post('/register', ['name' => 'Test', 'email' => 'a@example.com', 'password' => 'password123', 'password_confirmation' => 'password123', 'admin' => 1])->assertRedirect('/dashboard');
        $this->assertAuthenticated();
        $this->assertFalse((bool) User::first()->admin);
        $signup = Subscription::sole();
        $this->assertEquals(Plan::CREATOR, $signup->plan_id);
        $this->assertSame('active', $signup->status);
        $this->assertSame(now()->addMonthNoOverflow()->toDateString(), $signup->ends_at->toDateString());
        $this->assertNull($signup->payment);
        $this->get('/dashboard')->assertOk()->assertSee('Creator');
        $this->get('/admin')->assertForbidden();
        $this->post('/logout');
        $this->assertGuest();
        $this->post('/login', ['email' => 'a@example.com', 'password' => 'password123'])->assertRedirect('/dashboard');
        $this->assertEquals($signup->id, Subscription::sole()->id);
        $this->travelTo($signup->ends_at->copy()->addSecond());
        $this->get('/dashboard')->assertOk()->assertSee('Basic');
    }

    public function test_short_video_uses_only_the_clips_that_fit()
    {
        $user = User::factory()->create();
        $this->actingAs($user);
        Subscription::whereUserId($user->id)->update(['plan_id' => Plan::CREATOR]);
        $request = ['source' => 'youtube', 'duration' => 49, 'minimum' => 10, 'maximum' => 10] + $this->source();
        $this->postJson('/projects/check', $request)->assertOk()
            ->assertJsonPath('clips.maximum', 3)->assertJsonPath('clips.minimum', 3);
        $this->postJson('/projects', $request)->assertUnprocessable();
        $this->postJson('/projects', ['count' => 3] + $request)->assertCreated();
        $short = ['duration' => 4, 'count' => 1, 'nonce' => (string) \Illuminate\Support\Str::uuid()] + $request;
        $this->postJson('/projects/check', $short)->assertOk()
            ->assertJsonPath('clips.shortest', 4)->assertJsonPath('clips.longest', 4)
            ->assertJsonPath('clips.maximum', 1);
        $this->postJson('/projects', $short)->assertCreated();
        $this->assertDatabaseHas('daily_quotas', ['user_id' => $user->id, 'videos' => 2]);
        $this->postJson('/projects/check', ['duration' => 200, 'longest' => 180, 'platforms' => [4], 'intro' => true, 'branding' => 8] + $request)
            ->assertOk()->assertJsonPath('clips.longest', 82);
    }

    public function test_limits()
    {
        $this->travelTo(now('UTC')->setTime(18,59,59));
        $this->actingAs(User::factory()->create());
        foreach(['intro'=>true,'outro'=>true,'maximum'=>25,'duration'=>2000] as $k=>$v){
            $this->postJson('/projects',[$k=>$v]+$this->source())->assertForbidden();
        }
        $this->postJson('/projects',['source'=>'unsupported']+$this->source())->assertUnprocessable();
        $source=['source'=>'youtube']+$this->source();
        $this->postJson('/projects/check',$source)->assertOk();
        $this->assertDatabaseCount('daily_quotas',0);
        $token=$this->postJson('/projects',$source)->assertCreated()->json('permit');
        $this->postJson('/projects',$source)->assertCreated();
        $this->assertDatabaseHas('daily_quotas',['videos'=>1]);
        $this->assertDatabaseCount('projects',0);
        $this->assertDatabaseCount('clips',0);
        $this->postJson('/projects',['plan_id'=>3]+$this->source())->assertForbidden();
        $this->travel(2)->seconds();
        $this->postJson('/projects',$this->source())->assertCreated();
        $this->travel(8)->days();
        $this->postJson('/projects/download',['permit'=>$token,'ids'=>[1],'zip'=>false])->assertStatus(410);
    }

    public function test_exports_and_upgrade()
    {
        $u=User::factory()->create();
        $a=User::factory()->create(['admin'=>true]);
        $token=$this->actingAs($u)->postJson('/projects',$this->source())->assertCreated()->json('permit');
        $url='/projects/download';
        $data=['permit'=>$token,'zip'=>true];
        $this->postJson($url,['ids'=>[1,2,3,4]]+$data)->assertForbidden();
        $this->postJson($url,['ids'=>[1,1]]+$data)->assertUnprocessable();
        $this->postJson($url,['ids'=>[5]]+$data)->assertForbidden();
        $this->postJson($url,['ids'=>[1],'permit'=>'fake']+$data)->assertForbidden();
        $this->postJson($url,['ids'=>[2,3,4]]+$data)->assertOk()->assertJson(['remaining'=>0]);
        $this->postJson($url,['ids'=>[4]]+$data)->assertOk();
        $this->postJson($url,['ids'=>[1]]+$data)->assertForbidden();
        $this->post('/billing',$this->transfer(2))->assertRedirect();
        $this->postJson($url,['ids'=>[1]]+$data)->assertForbidden();
        $this->actingAs($a)->postJson($url,['ids'=>[1]]+$data)->assertForbidden();
        $this->post('/admin/'.$u->id,['action'=>'paid','order'=>Subscription::whereStatus('pending')->first()->id])->assertRedirect();
        $this->actingAs($u)->postJson($url,['ids'=>[1]]+$data)->assertOk()->assertJson(['remaining'=>21]);
        $this->postJson('/projects',['intro'=>true]+$this->source())->assertCreated();
        Subscription::wherePlanId(2)->update(['ends_at'=>now()->subDay()]);
        $this->postJson('/projects',$this->source())->assertForbidden();
        $this->travel(1)->days();
        $this->postJson($url,['ids'=>[1]]+$data)->assertOk()->assertJson(['remaining'=>2]);
    }

    public function test_bank_configuration_amount_and_duplicate_proof()
    {
        $admin = User::factory()->create(['admin' => true]);
        $buyer = User::factory()->create();
        $other = User::factory()->create();
        $details = ['id' => 1, 'name' => 'Meezan Bank', 'holder' => 'Test recipient', 'account' => 'PK510000', 'active' => 'on'];
        $proof = ['plan' => 2, 'method' => 1, 'amount' => 1000, 'proof' => 'TID 00123'];
        $this->actingAs($buyer)->post('/admin/methods', $details)->assertForbidden();
        $this->get('/checkout/2')->assertDontSee('Meezan Bank');
        $this->postJson('/billing', $proof)->assertUnprocessable();
        $this->actingAs($admin)->post('/admin/methods', $details)->assertRedirect();
        $this->actingAs($buyer)->get('/checkout/2')->assertSee('PK510000');
        $this->postJson('/billing', ['amount' => 1] + $proof)->assertUnprocessable();
        $this->postJson('/billing', ['proof' => ''] + $proof)->assertUnprocessable();
        $this->post('/billing', $proof)->assertRedirect('/billing');
        $this->actingAs($other)->postJson('/billing', ['proof' => 'tid00123'] + $proof)->assertUnprocessable();
        $this->assertDatabaseCount('payments', 1);
        $this->assertEquals(1, Subscription::whereStatus('pending')->count());
        $this->actingAs($admin)->get('/admin')->assertSee('TID 00123');
        $id = Subscription::whereStatus('pending')->first()->id;
        $this->post('/admin/'.$buyer->id, ['order' => $id, 'action' => 'failed', 'note' => 'Check the ID'])->assertRedirect();
        $this->post('/admin/'.$buyer->id, ['order' => $id, 'action' => 'paid'])->assertNotFound();
        $this->actingAs($buyer)->get('/billing')->assertSee('Check the ID');
        $this->actingAs($other)->get('/billing')->assertDontSee('Check the ID');
    }

    private function transfer(int $plan): array
    {
        TransferMethod::findOrFail(1)->update(['active' => true, 'account' => '123456', 'holder' => 'Example']);

        return ['plan' => $plan, 'amount' => Plan::findOrFail($plan)->price, 'proof' => 'TID 781950127', 'method' => 1];
    }
}
