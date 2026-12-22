<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', fn (Blueprint $t) => $t->string('avatar')->nullable());
        Schema::create('posts', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained();
            $t->string('slug')->unique();
            $t->string('title');
            $t->string('topic');
            $t->string('excerpt');
            $t->longText('body');
            $t->string('cover')->nullable()->index();
            $t->string('alt')->nullable();
            $t->timestamp('published_at')->nullable()->index();
            $t->timestamps();
        });
        Schema::create('inquiries', function (Blueprint $t) {
            $t->id();
            $t->string('email');
            $t->text('message');
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('inquiries');
        Schema::dropIfExists('posts');
        Schema::table('users', fn (Blueprint $t) => $t->dropColumn('avatar'));
    }
};
