<?php

use App\Http\Controllers\AccountController;
use App\Http\Controllers\AdminController;
use App\Http\Controllers\BlogController;
use App\Http\Controllers\StudioController;
use App\Http\Controllers\TransferController;
use App\Http\Controllers\YouTubeController;
use App\Models\Plan;
use App\Models\Post;
use App\Models\Subscription;
use App\Services\Membership;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

Route::get('/', fn () => view('home', ['plans' => Plan::whereActive(true)->orderBy('price')->get(), 'posts' => Post::published()->take(3)->get()]));
Route::get('/blog', [BlogController::class, 'index']);
Route::get('/blog/{slug}', [BlogController::class, 'article'])->name('article');
Route::get('/covers/{file}', [BlogController::class, 'cover'])->where('file', '[a-f0-9-]+\.webp')->name('cover');
Route::view('/contact', 'contact');
Route::post('/contact', function (Request $request) {
    $data = $request->validate(['email' => 'required|email|max:254', 'message' => 'required|string|min:10|max:2500']);
    DB::table('inquiries')->insert($data + ['created_at' => now(), 'updated_at' => now()]);

    return back()->with('notice', 'Your message is in the studio inbox.');
})->middleware('throttle:4,10,inquiry');
Route::get('/robots.txt', fn () => response("User-agent: *\nAllow: /\nSitemap: ".url('/sitemap.xml')."\n")->header('Content-Type', 'text/plain'));
Route::get('/ads.txt', function () {
    $publisher = config('studio.publisher');
    abort_unless($publisher, 404);

    return response("google.com, $publisher, DIRECT, f08c47fec0942fa0\n")->header('Content-Type', 'text/plain');
});
foreach (config('pages') as $slug => $page) {
    Route::view('/'.$slug, 'page', compact('page'));
}
Route::get('/sitemap.xml', fn () => response()->view('sitemap', ['posts' => Post::published()->get(['id', 'slug', 'updated_at'])])->header('Content-Type', 'application/xml'));
Route::middleware('guest')->group(function () {
    foreach (['login' => 'Welcome back', 'register' => 'Create your account', 'forgot-password' => 'Reset your password', 'reset-password/{token}' => 'Choose a password'] as $path => $title) {
        Route::view('/'.$path, 'auth', compact('title'))->name(str_contains($path, '{') ? 'password.reset' : $path);
        Route::post('/'.explode('/', $path)[0], [AccountController::class, 'submit'])->middleware('throttle:6,1');
    }
});
Route::post('/logout', [AccountController::class, 'logout'])->middleware('auth');
Route::post('/projects/youtube/chunk',[YouTubeController::class,'chunk'])->middleware(['auth','can:active','throttle:300,1,reel-part']);

Route::middleware(['auth', 'can:active', 'throttle:90,1'])->group(function () {
    foreach (['dashboard', 'projects', 'create', 'bulk', 'settings', 'billing'] as $page) {
        Route::get('/'.$page, [StudioController::class, 'show']);
    }
    Route::post('/settings', [AccountController::class, 'update'])->middleware('throttle:6,1,profile');
    Route::get('/allowance', [StudioController::class, 'allowance']);
    Route::post('/bulk/{operation}', [StudioController::class, 'bulk'])->whereIn('operation', ['check', 'export', 'zip']);
    Route::post('/projects/processing', [YouTubeController::class,'start']);
    Route::post('/projects/processing/{job}', [YouTubeController::class,'heartbeat'])->whereUuid('job');
    Route::delete('/projects/processing/{job}', [YouTubeController::class,'cancel'])->whereUuid('job');
    Route::post('/projects/youtube', [YouTubeController::class,'resolve'])->middleware('throttle:6,1,youtube-source');
    Route::post('/projects/check', [StudioController::class, 'check']);
    Route::post('/projects', [StudioController::class, 'start']);
    Route::post('/projects/download', [StudioController::class, 'download']);
    Route::get('/checkout/{plan}', [TransferController::class, 'checkout']);
    Route::post('/billing', [TransferController::class, 'submit'])->middleware('throttle:10,1,transfer');
    Route::post('/billing/cancel', function (Request $r) {
        Membership::locked($r->user(), function ($u) {
            abort_if(Subscription::whereUserId($u->id)->whereStatus('pending')->exists(), 409);
            Membership::activate($u, Plan::findOrFail(Plan::FREE));
        });

        return back()->with('notice', 'Returned to Basic.');
    });
    Route::middleware('can:admin')->group(function () {
        Route::get('/admin/blog', [BlogController::class, 'manage']);
        Route::get('/admin/blog/edit/{post?}', [BlogController::class, 'edit']);
        Route::post('/admin/blog/{post?}', [BlogController::class, 'save']);
        Route::delete('/admin/blog/{post}', [BlogController::class, 'destroy']);
        Route::get('/admin/{section}', [AdminController::class, 'section'])->whereIn('section', ['customers', 'payments', 'methods', 'plans', 'activity', 'inbox']);
        Route::delete('/admin/inbox/{id}', function (int $id) {
            DB::table('inquiries')->where('id', $id)->delete();

            return back()->with('notice', 'Message removed.');
        })->whereNumber('id');
        Route::post('/admin/methods', [TransferController::class, 'configure']);
        Route::get('/admin/{customer?}', [AdminController::class, 'index'])->whereNumber('customer');
        Route::post('/admin/config', [AdminController::class, 'save']);
        Route::post('/admin/{customer}', [AdminController::class, 'customer'])->whereNumber('customer');
    });
});
