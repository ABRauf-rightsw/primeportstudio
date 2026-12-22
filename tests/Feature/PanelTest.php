<?php

namespace Tests\Feature;

use App\Models\Subscription;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PanelTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    public function test_admin_tables_preserve_filters_and_separate_access(): void
    {
        $customer = User::factory()->create();
        $admin = User::factory()->create(['admin' => true]);
        User::factory()->count(12)->create(['name' => 'Test Panel']);
        foreach (['customers', 'payments', 'methods', 'plans', 'activity', 'inbox', 'blog'] as $page) {
            $this->actingAs($customer)->get('/admin/'.$page)->assertForbidden();
            $this->actingAs($admin)->get('/admin/'.$page)->assertOk();
        }
        $this->get('/admin/customers?status=active&q=Test%20Panel&size=10&page=2')
            ->assertOk()->assertViewHas('customers', fn ($items) => $items->total() === 12 && $items->count() === 2 && str_contains($items->previousPageUrl(), 'status=active'));
        $this->get('/admin/payments?q=123&status=all')->assertOk();
    }

    public function test_billing_keeps_pending_notice_across_pages(): void
    {
        $user = User::factory()->create();
        foreach (range(1, 12) as $i) {
            Subscription::create(['user_id' => $user->id, 'plan_id' => 1, 'status' => 'expired']);
        }
        $pending = Subscription::create(['user_id' => $user->id, 'plan_id' => 2, 'status' => 'pending']);
        $pending->payment()->create(['provider' => 'manual', 'amount' => 1000, 'status' => 'pending']);
        $this->actingAs($user)->get('/billing?status=expired&page=2')->assertOk()
            ->assertSee('UNDER REVIEW')->assertViewHas('orders', fn ($orders) => $orders->count() === 2);
    }
}
