<?php

namespace Tests\Feature;

use App\Models\Post;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class EditorialTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    private function postData(): array
    {
        return ['title' => 'Framing a scene', 'topic' => 'Filming', 'body' => "## A heading\n\nHello\n\n<script>alert(1)</script>", 'excerpt' => 'Frame a strong opening shot.', 'status' => 'draft', 'alt' => 'Host'];
    }

    public function test_article_visibility_and_images()
    {
        Storage::fake('local');
        $admin = User::factory()->create(['admin' => true]);
        $buyer = User::factory()->create();
        $this->actingAs($buyer)->get('/admin/blog')->assertForbidden();
        $this->post('/admin/blog', $this->postData())->assertForbidden();
        $this->actingAs($admin)->get('/admin/blog/edit')->assertOk();
        $this->post('/admin/blog', ['cover' => UploadedFile::fake()->image('test.jpg', 2400, 1200)] + $this->postData())->assertRedirect();
        $p = Post::sole();
        $cover = $p->cover;
        $this->get($p->image())->assertOk();
        $this->get('/admin/blog')->assertSee('Draft');
        $this->get('/admin/blog/edit/'.$p->id)->assertOk();
        $disk = Storage::disk('local');
        $this->assertCount(1, $disk->allFiles());
        $this->assertEquals('image/webp', $disk->mimeType($cover));
        $this->assertEquals(1600, getimagesize($disk->path($cover))[0]);
        $this->actingAs($buyer)->get($p->image())->assertNotFound();
        $this->get($p->link())->assertNotFound();
        $this->get('/sitemap.xml')->assertDontSee($p->slug);
        $this->actingAs($admin)->post('/admin/blog/'.$p->id, ['status' => 'publish'] + $this->postData())->assertRedirect();
        $this->post('/logout');
        $this->get($p->link())->assertOk()->assertSee('BlogPosting')->assertSee('<h2>A heading</h2>', false)->assertDontSee('<script>alert', false);
        $this->get('/blog')->assertOk()->assertSee($p->title);
        $this->get('/')->assertSee($p->title);
        $this->get('/sitemap.xml')->assertSee($p->slug);
        $this->get($p->image())->assertOk();
        $this->actingAs($admin)->post('/admin/blog/'.$p->id, ['cover' => UploadedFile::fake()->image('new.png', 600, 400)] + $this->postData())->assertRedirect();
        $disk->assertMissing($cover);
        $this->delete('/admin/blog/'.$p->id)->assertRedirect();
        $this->assertCount(0, $disk->allFiles());
    }

    public function test_profile_photo_never_reaches_server()
    {
        $this->actingAs(User::factory()->create())->post('/avatar')->assertNotFound();
        $this->get('/settings')->assertSee('this browser only');
        $this->get('/avatar')->assertNotFound();
    }

    public function test_discovery_and_inbox()
    {
        $this->get('/robots.txt')->assertSee('sitemap.xml');
        $this->get('/login')->assertSee('noindex');
        $this->get('/about')->assertOk();
        $this->get('/blog?page=9')->assertNotFound();
        $this->get('/ads.txt')->assertNotFound();
        config(['studio.publisher' => 'pub-1234567890123456']);
        $this->get('/ads.txt')->assertSee('google.com, pub-1234567890123456');
        $this->get('/')->assertSee('ca-pub-1234567890123456');
        $this->get('/contact')->assertOk();
        $this->post('/contact', ['email' => 'example@example.org', 'message' => 'Hello there!'])->assertRedirect();
        $this->actingAs(User::factory()->create())->get('/admin/inbox')->assertForbidden();
        $this->actingAs(User::factory()->create(['admin' => true]))->get('/admin/inbox')->assertSee('Hello there!');
    }
}
