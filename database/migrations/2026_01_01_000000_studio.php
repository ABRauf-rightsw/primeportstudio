<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $t) {
            $t->boolean('admin')->default(false);
            $t->boolean('active')->default(true);
        });
        Schema::create('plans', function (Blueprint $t) {
            $t->id();
            $t->string('name')->unique();
            foreach (['price', 'videos', 'downloads', 'clips', 'seconds', 'height'] as $key) {
                $t->unsignedInteger($key);
            }
            foreach (['intro', 'outro', 'zip', 'active'] as $key) {
                $t->boolean($key)->default(true);
            }
            $t->timestamps();
        });
        Schema::create('presets', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('icon');
            $t->unsignedInteger('height');
            $t->unsignedInteger('seconds');
            $t->timestamps();
        });
        Schema::create('subscriptions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained();
            $t->foreignId('plan_id')->constrained();
            $t->string('status');
            $t->timestamp('ends_at')->nullable();
            $t->timestamps();
            $t->index(['user_id', 'status']);
        });
        Schema::create('payments', function (Blueprint $t) {
            $t->id();
            $t->foreignId('subscription_id')->unique()->constrained();
            $t->unsignedInteger('amount');
            $t->string('provider');
            $t->string('status');
            $t->timestamps();
        });
        Schema::create('projects', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained();
            $t->foreignId('plan_id')->constrained();
            $t->string('title');
            $t->string('status');
            $t->unsignedInteger('duration');
            $t->json('settings');
            $t->boolean('charged')->default(true);
            $t->timestamps();
            $t->index(['user_id', 'created_at']);
        });
        Schema::create('clips', function (Blueprint $t) {
            $t->id();
            $t->foreignId('project_id')->constrained();
            $t->unsignedInteger('start');
            $t->unsignedInteger('length');
            $t->unsignedInteger('score');
            $t->timestamp('downloaded_at')->nullable()->index();
            $t->unique(['project_id', 'start']);
            $t->timestamps();
        });
        Schema::create('activities', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained();
            $t->text('action');
            $t->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['activities', 'clips', 'projects', 'payments', 'subscriptions', 'presets', 'plans'] as $table) {
            Schema::dropIfExists($table);
        }
        Schema::table('users', fn (Blueprint $t) => $t->dropColumn(['admin', 'active']));
    }
};
