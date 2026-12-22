<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('transfer_methods', function (Blueprint $t) {
            $t->id();
            $t->string('name')->unique();
            $t->string('holder')->nullable();
            $t->string('account')->nullable();
            $t->text('instructions')->nullable();
            $t->boolean('active')->default(false);
            $t->timestamps();
        });
        Schema::table('payments', function (Blueprint $t) {
            $t->foreignId('transfer_method_id')->nullable()->constrained();
            $t->json('destination')->nullable();
            $t->text('proof')->nullable();
            $t->string('reference_key', 64)->nullable()->unique();
            $t->foreignId('reviewer_id')->nullable()->constrained('users');
            $t->string('review_note')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('payments', function (Blueprint $t) {
            $t->dropConstrainedForeignId('transfer_method_id');
            $t->dropConstrainedForeignId('reviewer_id');
            $t->dropUnique(['reference_key']);
            $t->dropColumn(['destination', 'proof', 'reference_key', 'review_note']);
        });
        Schema::dropIfExists('transfer_methods');
    }
};
